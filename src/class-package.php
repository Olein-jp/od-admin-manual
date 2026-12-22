<?php
/**
 * インポートファイルとマニュアル内のパスを検証する。
 *
 * @package OD_Admin_Manual
 */

namespace OleinDesign\AdminManual;

use DomainException;
use finfo;
use ZipArchive;

final class Package {

	public const MARKDOWN     = array( 'md', 'markdown' );
	private const IMAGE_TYPES = array(
		'png'  => 'image/png',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'gif'  => 'image/gif',
		'webp' => 'image/webp',
		'avif' => 'image/avif',
	);

	public function __construct( public readonly array $limits ) {}

	public static function defaults(): array {
		return array(
			'zip'      => 20 * 1024 * 1024,
			'total'    => 100 * 1024 * 1024,
			'count'    => 500,
			'markdown' => 1024 * 1024,
			'image'    => 10 * 1024 * 1024,
			'depth'    => 12,
		);
	}

	public static function extension( string $path ): string {
		$name   = substr( $path, (int) strrpos( '/' . $path, '/' ) );
		$suffix = strrchr( $name, '.' );
		return false === $suffix ? '' : strtolower( substr( $suffix, 1 ) );
	}

	public static function is_markdown( string $path ): bool {
		return in_array( self::extension( $path ), self::MARKDOWN, true );
	}

	public static function id( string $path ): string {
		return hash( 'sha256', $path );
	}

	public function file_path( string $path ): string {
		$parts = explode( '/', $path );
		if ( count( $parts ) > $this->limits['depth']
			|| mb_strlen( $path ) > 512
			|| ! mb_check_encoding( $path, 'UTF-8' )
			|| preg_match( '~[\x00-\x1f\x7f:\\\\]~', $path )
			|| array_intersect( array( '', '.', '..' ), $parts ) ) {
			throw new DomainException( 'path' );
		}
		return $path;
	}

	public static function reference( string $from, string $url ): ?array {
		// 参照先はパッケージのルートを越えないものに限る。
		if ( str_starts_with( $url, '/' ) || preg_match( '/^[a-z][a-z0-9+.-]*:/i', $url ) ) {
			return null;
		}
		$parts = explode( '#', $url, 2 );
		$path  = rawurldecode( $parts[0] );
		if ( str_starts_with( $path, '/' ) || preg_match( '~[\x00-\x1f\x7f:\\\\]~', $path ) ) {
			return null;
		}
		if ( '' === $path ) {
			return array( $from, rawurldecode( $parts[1] ?? '' ) );
		}

		$segments = explode( '/', $from );
		array_pop( $segments );
		foreach ( explode( '/', $path ) as $part ) {
			if ( '..' === $part ) {
				if ( ! $segments ) {
					return null;
				}
				array_pop( $segments );
			} elseif ( '' !== $part && '.' !== $part ) {
				$segments[] = $part;
			}
		}
		return array( implode( '/', $segments ), rawurldecode( $parts[1] ?? '' ) );
	}

	public function markdown_file( string $name, string $temporary ): array {
		$this->file_path( $name );
		if ( str_contains( $name, '/' ) || ! self::is_markdown( $name ) ) {
			throw new DomainException( 'format' );
		}
		$stream = fopen( $temporary, 'rb' );
		if ( false === $stream ) {
			throw new DomainException( 'read' );
		}
		try {
			return $this->read_file( $name, $stream );
		} finally {
			fclose( $stream );
		}
	}

	public static function download_payload( string $temporary, string $format, int $limit ): string {
		$payload = file_get_contents( $temporary, false, null, 0, $limit + 1 );
		if ( false === $payload || '' === $payload || strlen( $payload ) > $limit ) {
			throw new DomainException( 'download_upload' );
		}
		if ( 'zip' === $format && str_starts_with( $payload, "PK\x03\x04" ) ) {
			$zip = new ZipArchive();
			if ( true === $zip->open( $temporary, ZipArchive::RDONLY | ZipArchive::CHECKCONS ) ) {
				$zip->close();
				return $payload;
			}
		}
		if ( 'pdf' === $format
			&& preg_match( '/\A%PDF-[12]\.[0-9](?:\r|\n)/', $payload )
			&& str_ends_with( rtrim( $payload, "\x00\t\n\f\r " ), '%%EOF' )
			&& 'application/pdf' === ( new finfo( FILEINFO_MIME_TYPE ) )->buffer( $payload ) ) {
			return $payload;
		}
		throw new DomainException( 'download_format' );
	}

	public function archive( string $temporary ): \Generator {
		if ( filesize( $temporary ) > $this->limits['zip'] ) {
			throw new DomainException( 'size' );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $temporary, ZipArchive::RDONLY | ZipArchive::CHECKCONS ) ) {
			throw new DomainException( 'archive' );
		}

		try {
			$count = $zip->numFiles; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- ZipArchive のプロパティ。
			if ( $count > $this->limits['count'] ) {
				throw new DomainException( 'size' );
			}
			$entries = array();
			$files   = array();
			$total   = 0;
			for ( $i = 0; $i < $count; ++$i ) {
				$stat = $zip->statIndex( $i );
				if ( false === $stat ) {
					throw new DomainException( 'archive' );
				}
				$directory = str_ends_with( $stat['name'], '/' );
				$path      = $this->file_path( $directory ? substr( $stat['name'], 0, -1 ) : $stat['name'] );
				if ( str_starts_with( $path . '/', '__MACOSX/' ) || '.DS_Store' === substr( $path, (int) strrpos( '/' . $path, '/' ) ) ) {
					continue;
				}
				if ( isset( $entries[ $path ] ) || ! $zip->getExternalAttributesIndex( $i, $system, $attributes ) ) {
					throw new DomainException( 'path' );
				}
				if ( ZipArchive::OPSYS_UNIX === $system ) {
					$mode = $attributes >> 16;
					$type = $mode & 0170000;
					if ( ( $type && ( $directory ? 0040000 : 0100000 ) !== $type ) || ( ! $directory && ( $mode & 0111 ) ) ) {
						throw new DomainException( 'format' );
					}
				}
				$entries[ $path ] = $directory;
				if ( ! $directory ) {
					$limit  = $this->file_limit( $path );
					$total += $stat['size'];
					if ( $stat['size'] > $limit || $total > $this->limits['total'] ) {
						throw new DomainException( 'size' );
					}
					$files[ $path ] = $i;
				}
			}

			foreach ( array_keys( $entries ) as $path ) {
				for ( $parent = dirname( (string) $path ); '.' !== $parent; $parent = dirname( $parent ) ) {
					if ( false === ( $entries[ $parent ] ?? true ) ) {
						throw new DomainException( 'path' );
					}
				}
			}

			$roots = array_unique( array_map( static fn( $path ) => explode( '/', $path )[0], array_keys( $files ) ) );
			$root  = 1 === count( $roots ) ? reset( $roots ) : '';
			$strip = '' !== $root && ! isset( $files[ $root ] );
			$total = 0;
			foreach ( $files as $path => $index ) {
				$stream = $zip->getStreamIndex( $index );
				if ( false === $stream ) {
					throw new DomainException( 'read' );
				}
				try {
					$file   = $this->read_file( $strip ? substr( $path, strlen( $root ) + 1 ) : $path, $stream );
					$stat   = $zip->statIndex( $index );
					$total += strlen( $file['payload'] );
					if ( strlen( $file['payload'] ) !== $stat['size'] || hash( 'crc32b', $file['payload'] ) !== sprintf( '%08x', $stat['crc'] ) ) {
						throw new DomainException( 'archive' );
					}
					if ( $total > $this->limits['total'] ) {
						throw new DomainException( 'size' );
					}
					yield $file;
				} finally {
					fclose( $stream );
				}
			}
		} finally {
			$zip->close();
		}
	}

	private function file_limit( string $path ): int {
		if ( self::is_markdown( $path ) ) {
			return $this->limits['markdown'];
		}
		if ( isset( self::IMAGE_TYPES[ self::extension( $path ) ] ) ) {
			return $this->limits['image'];
		}
		throw new DomainException( 'format' );
	}

	private function read_file( string $path, $stream ): array {
		$limit   = $this->file_limit( $path );
		$payload = stream_get_contents( $stream, $limit + 1 );
		if ( false === $payload || strlen( $payload ) > $limit || ! feof( $stream ) ) {
			throw new DomainException( 'size' );
		}
		$mime = 'text/markdown';
		if ( self::is_markdown( $path ) ) {
			if ( ! mb_check_encoding( $payload, 'UTF-8' ) || str_contains( $payload, "\0" ) ) {
				throw new DomainException( 'format' );
			}
		} else {
			$mime     = self::IMAGE_TYPES[ self::extension( $path ) ];
			$detected = ( new \finfo( FILEINFO_MIME_TYPE ) )->buffer( $payload );
			if ( $detected !== $mime ) {
				throw new DomainException( 'format' );
			}
			$image = @getimagesizefromstring( $payload ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- 壊れたアップロードは検証エラーに統一する。
			if ( false === $image || $image['mime'] !== $mime ) {
				throw new DomainException( 'format' );
			}
		}
		return array(
			'path'    => $path,
			'mime'    => $mime,
			'payload' => $payload,
			'hash'    => hash( 'sha256', $payload ),
			'size'    => strlen( $payload ),
		);
	}
}
