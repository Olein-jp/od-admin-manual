<?php
/**
 * 非公開のデータベースにパッケージの原本を保存する。
 *
 * @package OD_Admin_Manual
 */

namespace OleinDesign\AdminManual;

use DomainException;

final class Store {

	public const SCHEMA_OPTION   = 'od_admin_manual_schema';
	public const CLEANUP_HOOK    = 'od_admin_manual_cleanup';
	public const PREVIEW_SECONDS = 1800;

	private const DOWNLOAD_PACKAGE = 'distribution';

	private string $table;

	public function __construct() {
		global $wpdb;
		$this->table = $wpdb->prefix . 'od_admin_manual_files';
	}

	public function install(): bool {
		global $wpdb;
		if ( '1' === get_option( self::SCHEMA_OPTION ) ) {
			$this->schedule_cleanup();
			return true;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$collation = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$this->table} (
				package char(32) NOT NULL,
				file_id char(64) NOT NULL,
				base_id char(32) NOT NULL DEFAULT '',
				owner bigint unsigned NOT NULL DEFAULT 0,
				expires bigint unsigned NOT NULL DEFAULT 0,
				details longblob NOT NULL,
				payload longblob NOT NULL,
				PRIMARY KEY  (package,file_id),
				KEY cleanup (file_id,expires)
			) ENGINE=InnoDB $collation;"
		);

		// 行がすでにあれば、有効パッケージの参照を保持する。
		$result = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (package,file_id,details,payload) VALUES ('','','','')", $this->table ) );
		if ( false === $result ) {
			return false;
		}
		update_option( self::SCHEMA_OPTION, '1' );
		$this->schedule_cleanup();
		return true;
	}

	private function schedule_cleanup(): void {
		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CLEANUP_HOOK );
		}
	}

	public function active(): string {
		global $wpdb;
		if ( '1' !== get_option( self::SCHEMA_OPTION ) ) {
			return '';
		}
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT payload FROM %i WHERE package = '' AND file_id = ''", $this->table ) );
	}

	public function begin( string $base ): string {
		global $wpdb;
		$id = bin2hex( random_bytes( 16 ) );
		if ( ! $wpdb->insert(
			$this->table,
			array(
				'package' => $id,
				'file_id' => '',
				'base_id' => $base,
				'expires' => time() + self::PREVIEW_SECONDS,
				'details' => '',
				'payload' => '',
			)
		) ) {
			throw new DomainException( 'storage' );
		}
		return $id;
	}

	public function copy_files( string $from, string $to ): void {
		global $wpdb;
		if ( '' !== $from && false === $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (package, file_id, details, payload)
				 SELECT %s, file_id, details, payload FROM %i WHERE package = %s AND file_id <> ''",
				$this->table,
				$to,
				$this->table,
				$from
			)
		) ) {
			throw new DomainException( 'storage' );
		}
	}

	public function put( string $package, array $file ): void {
		global $wpdb;
		$payload = $file['payload'];
		unset( $file['payload'] );
		if ( ! $wpdb->replace(
			$this->table,
			array(
				'package' => $package,
				'file_id' => Package::id( $file['path'] ),
				'details' => self::encode( $file ),
				'payload' => $payload,
			)
		) ) {
			throw new DomainException( 'storage' );
		}
	}

	public function finish( string $package, int $user, array $summary ): void {
		global $wpdb;
		if ( ! $wpdb->update(
			$this->table,
			array(
				'owner'   => $user,
				'details' => self::encode( $summary ),
				'expires' => time() + self::PREVIEW_SECONDS,
			),
			array(
				'package' => $package,
				'file_id' => '',
			)
		) ) {
			throw new DomainException( 'storage' );
		}
	}

	public function preview( string $package, int $user ): ?array {
		global $wpdb;
		$json = $wpdb->get_var(
			$wpdb->prepare( "SELECT details FROM %i WHERE package = %s AND file_id = '' AND owner = %d AND expires > %d", $this->table, $package, $user, time() )
		);
		return is_string( $json ) ? json_decode( $json, true ) : null;
	}

	public function publish( string $package, int $user ): bool {
		global $wpdb;
		// 参照先、プレビューの消費、旧版の猶予期間を1文で更新する。
		$changed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i AS current
				 JOIN %i AS draft ON draft.package = %s AND draft.file_id = ''
				 LEFT JOIN %i AS previous ON previous.package = current.payload AND previous.file_id = '' AND previous.package <> ''
				 SET current.payload = draft.package, current.owner = %d, draft.owner = 0, draft.expires = 0, previous.expires = %d
				 WHERE current.package = '' AND current.file_id = '' AND current.payload = draft.base_id
				 AND draft.owner = %d AND draft.expires > %d",
				$this->table,
				$this->table,
				$package,
				$this->table,
				time(),
				time() + self::PREVIEW_SECONDS,
				$user,
				time()
			)
		);
		if ( false === $changed ) {
			throw new DomainException( 'storage' );
		}
		return $changed > 0;
	}

	public function discard( string $package ): void {
		global $wpdb;
		// 確定済みのパッケージは破棄の対象にしない。
		$wpdb->query(
			$wpdb->prepare(
				"DELETE files FROM %i AS files
				 JOIN %i AS draft ON draft.package = files.package AND draft.file_id = ''
				 WHERE files.package = %s AND draft.expires > 0",
				$this->table,
				$this->table,
				$package
			)
		);
	}

	public function cleanup(): void {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"DELETE files FROM %i AS files
				 JOIN %i AS expired ON expired.package = files.package AND expired.file_id = ''
				 WHERE expired.expires > 0 AND expired.expires <= %d",
				$this->table,
				$this->table,
				time()
			)
		);
	}

	public function files( string $package ): array {
		if ( '' === $package ) {
			return array();
		}

		global $wpdb;
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT file_id, details FROM %i WHERE package = %s AND file_id <> ''", $this->table, $package ),
			ARRAY_A
		);
		$files = array();
		foreach ( $rows as $row ) {
			$files[ $row['file_id'] ] = json_decode( $row['details'], true, 512, JSON_THROW_ON_ERROR );
		}
		return $files;
	}

	public function payload( string $package, string $file ): ?string {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SELECT payload FROM %i WHERE package = %s AND file_id = %s', $this->table, $package, $file ) );
	}

	public function download( bool $include_payload = false ): ?array {
		if ( '1' !== get_option( self::SCHEMA_OPTION ) ) {
			return null;
		}
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT details, IF(%d, payload, NULL) AS payload FROM %i WHERE package = %s AND file_id = ''",
				(int) $include_payload,
				$this->table,
				self::DOWNLOAD_PACKAGE
			),
			ARRAY_A
		);
		if ( null === $row ) {
			return null;
		}
		return json_decode( $row['details'], true, 512, JSON_THROW_ON_ERROR ) + array( 'payload' => $row['payload'] );
	}

	public function save_download( string $name, string $format, string $payload ): bool {
		global $wpdb;
		// 保存失敗時に、配布ファイルの内容を含む SQL をエラーログへ出さない。
		$previous = $wpdb->suppress_errors( true );
		try {
			return false !== $wpdb->replace(
				$this->table,
				array(
					'package' => self::DOWNLOAD_PACKAGE,
					'file_id' => '',
					'details' => self::encode(
						array(
							'name'   => $name,
							'format' => $format,
						)
					),
					'payload' => $payload,
				)
			);
		} finally {
			$wpdb->suppress_errors( $previous );
		}
	}

	public function delete_download(): bool {
		global $wpdb;
		return false !== $wpdb->delete(
			$this->table,
			array(
				'package' => self::DOWNLOAD_PACKAGE,
				'file_id' => '',
			)
		);
	}

	public function updated( string $package ): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT owner FROM %i WHERE package = '' AND file_id = '' AND payload = %s", $this->table, $package )
		);
	}

	public function drop(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $this->table ) );
		delete_option( self::SCHEMA_OPTION );
	}

	private static function encode( array $value ): string {
		return wp_json_encode( $value, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE );
	}
}
