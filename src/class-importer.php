<?php
/**
 * 取り込み内容を検証し、確定前のパッケージを組み立てる。
 *
 * @package OD_Admin_Manual
 */

namespace OleinDesign\AdminManual;

use DomainException;

final class Importer {

	public function __construct(
		private Store $store,
		private Package $package,
		private Markdown $markdown
	) {}

	public function stage( iterable $input, bool $replace, int $user ): string {
		$base        = $this->store->active();
		$previous    = $this->store->files( $base );
		$draft       = $this->store->begin( $base );
		$incoming    = array();
		$total       = 0;
		$input_count = 0;
		try {
			if ( ! $replace ) {
				$this->store->copy_files( $base, $draft );
			}
			foreach ( $input as $file ) {
				++$input_count;
				$total += $file['size'];
				if ( $input_count > $this->package->limits['count'] || $total > $this->package->limits['total'] ) {
					throw new DomainException( 'size' );
				}
				$id = Package::id( $file['path'] );
				if ( isset( $incoming[ $id ] ) ) {
					throw new DomainException( 'path' );
				}
				$incoming[ $id ] = true;
				if ( Package::is_markdown( $file['path'] ) ) {
					$file['document'] = $this->markdown->describe( $file['path'], $file['payload'] );
				}
				$this->store->put( $draft, $file );
			}

			$files     = $this->store->files( $draft );
			$documents = array_filter( $files, static fn( $file ) => isset( $file['document'] ) );
			if ( ! $input_count || ! $documents ) {
				throw new DomainException( 'empty' );
			}
			if ( count( $files ) > $this->package->limits['count'] || array_sum( array_column( $files, 'size' ) ) > $this->package->limits['total'] ) {
				throw new DomainException( 'size' );
			}
			foreach ( $files as $file ) {
				for ( $parent = dirname( $file['path'] ); '.' !== $parent; $parent = dirname( $parent ) ) {
					if ( isset( $files[ Package::id( $parent ) ] ) ) {
						throw new DomainException( 'path' );
					}
				}
			}
			$summary = $this->summary( $files, $previous, Catalog::ordered( $documents ) );
			$this->store->finish( $draft, $user, $summary );
			return $draft;
		} catch ( \Throwable $error ) {
			$this->store->discard( $draft );
			throw $error;
		}
	}

	private function summary( array $files, array $previous, array $documents ): array {
		$before   = array_filter( $previous, static fn( $file ) => isset( $file['document'] ) );
		$changed  = 0;
		$warnings = array();
		$orders   = Catalog::category_orders( $documents );
		foreach ( $documents as $id => $file ) {
			$document = $file['document'];
			if ( isset( $before[ $id ] ) && $before[ $id ]['hash'] !== $file['hash'] ) {
				++$changed;
			}
			foreach ( $document['warnings'] as $type ) {
				$warnings[] = array( $file['path'], $type );
			}
			$category = $document['category'];
			if ( isset( $orders[ $category ] ) && null !== $document['category_order'] && $document['category_order'] !== $orders[ $category ] ) {
				$warnings[] = array( $file['path'], 'category_conflict' );
			}

			foreach ( array( 'images', 'links' ) as $group ) {
				foreach ( $document[ $group ] as $url ) {
					$reference = Package::reference( $file['path'], $url );
					$target    = null === $reference ? null : ( $files[ Package::id( $reference[0] ) ] ?? null );
					if ( ! $target || ( ( 'links' === $group ) !== isset( $target['document'] ) )
						|| ( 'links' === $group && '' !== $reference[1] && isset( $target['document']['anchors'] )
							&& ! in_array( Markdown::anchor( $reference[1] ), $target['document']['anchors'], true ) ) ) {
						$warnings[] = array( $file['path'], $group );
						break;
					}
				}
			}
		}

		return array(
			'added'   => count( array_diff_key( $documents, $before ) ),
			'changed' => $changed,
			'deleted' => count( array_diff_key( $before, $documents ) ),
			'paths'   => array_column( $documents, 'path' ),
			'warning' => $warnings,
		);
	}
}
