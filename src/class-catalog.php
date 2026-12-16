<?php
/**
 * 閲覧権限とマニュアルの表示順を一元化する。
 *
 * @package OD_Admin_Manual
 */

namespace OleinDesign\AdminManual;

final class Catalog {

	public const OPTION        = 'od_admin_manual_settings';
	public const PAGE          = 'od-admin-manual';
	public const SETTINGS_PAGE = 'od-admin-manual-settings';

	public static function settings(): array {
		return array_merge(
			array(
				'menu'       => '',
				'title'      => '',
				'capability' => 'edit_posts',
				'toc'        => true,
				'navigation' => true,
				'search'     => true,
				'updated'    => true,
				'uninstall'  => false,
			),
			(array) get_option( self::OPTION, array() )
		);
	}

	public static function visible( array $files, string $capability ): array {
		if ( ! current_user_can( $capability ) ) {
			return array();
		}
		return self::ordered(
			array_filter(
				$files,
				static fn( $file ) => isset( $file['document'] )
					&& ! $file['document']['denied']
					&& ( '' === $file['document']['capability'] || current_user_can( $file['document']['capability'] ) )
			)
		);
	}

	public static function ordered( array $documents ): array {
		$categories = self::category_orders( $documents );
		uasort(
			$documents,
			static function ( array $left, array $right ) use ( $categories ): int {
				$a = $left['document'];
				$b = $right['document'];
				if ( $a['category'] !== $b['category'] ) {
					return ( ( '' !== $a['category'] ) <=> ( '' !== $b['category'] ) )
						?: self::compare_order( $categories[ $a['category'] ] ?? null, $categories[ $b['category'] ] ?? null )
						?: strcmp( $a['category'], $b['category'] );
				}
				return self::compare_order( $a['order'], $b['order'] ) ?: strcmp( $left['path'], $right['path'] );
			}
		);
		return $documents;
	}

	public static function category_orders( array $documents ): array {
		$result = array();
		foreach ( $documents as $file ) {
			$category = $file['document']['category'];
			$order    = $file['document']['category_order'];
			if ( '' !== $category && null !== $order ) {
				$result[ $category ] = min( $order, $result[ $category ] ?? $order );
			}
		}
		return $result;
	}

	private static function compare_order( ?int $left, ?int $right ): int {
		return ( ( null === $left ) <=> ( null === $right ) ) ?: ( $left <=> $right );
	}

	public static function url( string $id = '' ): string {
		$query = array( 'page' => self::PAGE );
		if ( '' !== $id ) {
			$query['doc'] = $id;
		}
		return add_query_arg( $query, admin_url( 'admin.php' ) );
	}

	public static function referenced_image( string $id, array $documents ): bool {
		foreach ( $documents as $file ) {
			foreach ( $file['document']['images'] as $url ) {
				$reference = Package::reference( $file['path'], $url );
				if ( null !== $reference && Package::id( $reference[0] ) === $id ) {
					return true;
				}
			}
		}
		return false;
	}
}
