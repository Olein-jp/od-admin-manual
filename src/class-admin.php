<?php
/**
 * WordPress 管理画面と管理用リクエストを処理する。
 *
 * @package OD_Admin_Manual
 */

namespace OleinDesign\AdminManual;

use DomainException;
use ZipArchive;

final class Admin {

	private const DOWNLOAD_LIMIT = 10 * 1024 * 1024;

	private array $screen_hooks = array();

	public function __construct( private Store $store, private string $plugin_file ) {}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_od_admin_manual_import', array( $this, 'import' ) );
		add_action( 'admin_post_od_admin_manual_confirm', array( $this, 'confirm' ) );
		add_action( 'admin_post_od_admin_manual_export', array( $this, 'export' ) );
		add_action( 'admin_post_od_admin_manual_delete', array( $this, 'delete' ) );
		add_action( 'admin_post_od_admin_manual_save_download', array( $this, 'save_download' ) );
		add_action( 'admin_post_od_admin_manual_delete_download', array( $this, 'delete_download' ) );
		add_action( 'admin_post_od_admin_manual_download', array( $this, 'download' ) );
		add_action( 'admin_post_nopriv_od_admin_manual_download', array( $this, 'missing_resource' ) );
		add_action( 'admin_post_od_admin_manual_image', array( $this, 'image' ) );
		add_action( 'admin_post_nopriv_od_admin_manual_image', array( $this, 'missing_resource' ) );
	}

	public function register_settings(): void {
		register_setting(
			'od_admin_manual',
			Catalog::OPTION,
			array( 'sanitize_callback' => array( $this, 'sanitize_settings' ) )
		);
		if ( current_user_can( 'manage_options' ) ) {
			$this->store->install();
		}
	}

	public function sanitize_settings( $values ): array {
		$current = Catalog::settings();
		$values  = is_array( $values ) ? $values : array();
		foreach ( array( 'menu', 'title' ) as $name ) {
			$current[ $name ] = is_string( $values[ $name ] ?? null ) ? sanitize_text_field( $values[ $name ] ) : '';
		}
		foreach ( array( 'toc', 'navigation', 'search', 'updated', 'uninstall' ) as $name ) {
			$current[ $name ] = '1' === (string) ( $values[ $name ] ?? '' );
		}
		$capability = $values['capability'] ?? '';
		if ( is_string( $capability ) && Markdown::valid_capability( $capability ) ) {
			$current['capability'] = $capability;
		} else {
			add_settings_error( Catalog::OPTION, 'invalid_capability', __( 'Enter a valid capability name. The previous viewing capability was kept.', 'od-admin-manual' ) );
		}
		return $current;
	}

	public function menus(): void {
		$settings             = Catalog::settings();
		$label                = $settings['menu'] ?: __( 'Site Manual', 'od-admin-manual' );
		$access               = current_user_can( $settings['capability'] ) ? $settings['capability'] : 'manage_options';
		$this->screen_hooks[] = add_menu_page( $label, $label, $access, Catalog::PAGE, array( $this, 'viewer' ), 'dashicons-book-alt' );
		$this->screen_hooks[] = add_submenu_page( Catalog::PAGE, $label, __( 'Manual', 'od-admin-manual' ), $access, Catalog::PAGE, array( $this, 'viewer' ) );
		$this->screen_hooks[] = add_submenu_page( Catalog::PAGE, __( 'Manual Settings', 'od-admin-manual' ), __( 'Settings', 'od-admin-manual' ), 'manage_options', Catalog::SETTINGS_PAGE, array( $this, 'settings' ) );
	}

	public function assets( string $screen ): void {
		if ( in_array( $screen, $this->screen_hooks, true ) ) {
			wp_enqueue_style( 'od-admin-manual', plugins_url( 'assets/admin.css', $this->plugin_file ), array(), VERSION );
		}
	}

	public function viewer(): void {
		$settings      = Catalog::settings();
		$can_view      = current_user_can( $settings['capability'] );
		$title         = $settings['title'] ?: ( $settings['menu'] ?: __( 'Site Manual', 'od-admin-manual' ) );
		$package       = $this->store->active();
		$files         = $can_view ? $this->store->files( $package ) : array();
		$visible       = Catalog::visible( $files, $settings['capability'] );
		$id            = self::request( $_GET, 'doc' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 閲覧のみ。
		$id            = '' === $id ? ( array_key_first( $visible ) ?? '' ) : $id;
		$query         = $settings['search'] ? mb_substr( sanitize_text_field( self::request( $_GET, 'manual_search' ) ), 0, 100 ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 検索は読み取り専用。
		$document      = $visible[ $id ] ?? null;
		$results       = array();
		$view          = null;
		$previous      = null;
		$next          = null;
		$show_settings = current_user_can( 'manage_options' );
		$download      = $can_view ? $this->store->download() : null;
		$markdown      = new Markdown();

		if ( '' !== $query ) {
			$results = $this->search( $package, $visible, $query, $markdown );
		} elseif ( $document ) {
			$source = $this->store->payload( $package, $id );
			if ( null !== $source ) {
				$path = $document['path'];
				$view = $markdown->render(
					$source,
					$document['document']['title'],
					static function ( string $url ) use ( $path, $visible ): ?string {
						$reference = Package::reference( $path, $url );
						$target    = null === $reference ? '' : Package::id( $reference[0] );
						if ( ! isset( $visible[ $target ] ) ) {
							return null;
						}
						return Catalog::url( $target ) . ( '' === $reference[1] ? '' : '#' . rawurlencode( Markdown::anchor( $reference[1] ) ) );
					},
					static function ( string $url ) use ( $path, $files ): ?string {
						$reference = Package::reference( $path, $url );
						$target    = null === $reference ? '' : Package::id( $reference[0] );
						if ( ! isset( $files[ $target ] ) || isset( $files[ $target ]['document'] ) ) {
							return null;
						}
						return add_query_arg(
							array(
								'action' => 'od_admin_manual_image',
								'id'     => $target,
							),
							admin_url( 'admin-post.php' )
						);
					}
				);
			}
			$ids      = array_keys( $visible );
			$position = array_search( $id, $ids, true );
			$previous = $ids[ $position - 1 ] ?? null;
			$next     = $ids[ $position + 1 ] ?? null;
		}
		require dirname( $this->plugin_file ) . '/templates/viewer.php';
	}

	private function search( string $package, array $files, string $query, Markdown $markdown ): array {
		$results = array();
		foreach ( $files as $id => $file ) {
			$document = $file['document'];
			$source   = $this->store->payload( $package, $id ) ?? '';
			$fields   = array( $markdown->plain( $source ), $document['description'], $document['title'], $document['category'] );
			foreach ( $fields as $field ) {
				$position = mb_stripos( $field, $query );
				if ( false !== $position ) {
					$start          = max( 0, $position - 30 );
					$text           = mb_substr( $field, $start, 100 );
					$results[ $id ] = array(
						'document' => $document,
						'excerpt'  => ( $start ? '…' : '' ) . $text . ( mb_strlen( $field ) > $start + 100 ? '…' : '' ),
					);
					break;
				}
			}
		}
		return $results;
	}

	public function settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot manage this manual.', 'od-admin-manual' ), '', array( 'response' => 403 ) );
		}
		$settings       = Catalog::settings();
		$package        = $this->store->active();
		$files          = $this->store->files( $package );
		$pages          = count( array_filter( $files, static fn( $file ) => isset( $file['document'] ) ) );
		$images         = count( $files ) - $pages;
		$updated        = $pages ? $this->store->updated( $package ) : 0;
		$draft          = self::request( $_GET, 'preview' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 確定前のプレビューは読み取り専用。
		$preview        = '' === $draft ? null : $this->store->preview( $draft, get_current_user_id() );
		$message        = self::request( $_GET, 'manual_status' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 定義済みの文言を選ぶキー。
		$limit          = min( wp_max_upload_size(), $this->limits()['zip'] );
		$download       = $this->store->download();
		$download_limit = $this->download_limit();
		require dirname( $this->plugin_file ) . '/templates/settings.php';
	}

	public function import(): void {
		$this->authorize( 'import' );
		try {
			$package  = new Package( $this->limits() );
			$uploads  = $this->uploads( $package );
			$replace  = 1 === count( $uploads ) && 'zip' === Package::extension( $uploads[0]['name'] );
			$input    = $replace ? $package->archive( $uploads[0]['tmp'] ) : $this->markdown_uploads( $package, $uploads );
			$importer = new Importer( $this->store, $package, new Markdown() );
			$draft    = $importer->stage( $input, $replace, get_current_user_id() );
		} catch ( DomainException $error ) {
			$this->redirect( array( 'manual_status' => $error->getMessage() ) );
		}
		$this->redirect( array( 'preview' => $draft ) );
	}

	public function confirm(): void {
		$this->authorize( 'confirm' );
		try {
			$success = $this->store->publish( self::request( $_POST, 'draft' ), get_current_user_id() ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize() で検証済み。
		} catch ( DomainException $error ) {
			$this->redirect( array( 'manual_status' => $error->getMessage() ) );
		}
		$this->redirect( array( 'manual_status' => $success ? 'imported' : 'stale' ) );
	}

	public function delete(): void {
		$this->authorize( 'delete' );
		if ( '1' !== self::request( $_POST, 'confirm_delete' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize() で検証済み。
			$this->redirect( array( 'manual_status' => 'confirm_delete' ) );
		}
		try {
			$draft = $this->store->begin( $this->store->active() );
			$this->store->finish( $draft, get_current_user_id(), array() );
			$success = $this->store->publish( $draft, get_current_user_id() );
		} catch ( DomainException $error ) {
			$this->redirect( array( 'manual_status' => $error->getMessage() ) );
		}
		$this->redirect( array( 'manual_status' => $success ? 'deleted' : 'stale' ) );
	}

	public function save_download(): void {
		$this->authorize( 'save_download' );
		$upload    = $_FILES['manual_download'] ?? array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- authorize() の後に各フィールドを検証する。
		$temporary = $upload['tmp_name'] ?? null;
		$name      = self::request( $upload, 'name' );
		if ( UPLOAD_ERR_OK !== ( $upload['error'] ?? null ) || ! is_string( $temporary ) || ! is_uploaded_file( $temporary ) ) {
			$this->redirect( array( 'manual_status' => 'download_upload' ) );
		}
		$format = Package::extension( $name );
		try {
			$payload = Package::download_payload( $temporary, $format, $this->download_limit() );
		} catch ( DomainException $error ) {
			$this->redirect( array( 'manual_status' => $error->getMessage() ) );
		}
		$name    = sanitize_file_name( $name );
		$name    = Package::extension( $name ) === $format && strlen( $name ) <= 255 ? $name : 'manual.' . $format;
		$success = $this->store->save_download( $name, $format, $payload );
		$this->redirect( array( 'manual_status' => $success ? 'download_saved' : 'download_storage' ) );
	}

	public function delete_download(): void {
		$this->authorize( 'delete_download' );
		$success = $this->store->delete_download();
		$this->redirect( array( 'manual_status' => $success ? 'download_deleted' : 'download_storage' ) );
	}

	public function download(): void {
		if ( ! current_user_can( Catalog::settings()['capability'] ) ) {
			$this->missing_resource();
		}
		$download = $this->store->download( true );
		if ( null === $download ) {
			$this->missing_resource();
		}
		$format = $download['format'];
		nocache_headers();
		header( 'Cache-Control: private, no-store' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Type: ' . ( 'pdf' === $format ? 'application/pdf' : 'application/zip' ) );
		header( 'Content-Disposition: attachment; filename="manual.' . $format . '"; filename*=UTF-8\'\'' . rawurlencode( $download['name'] ) );
		header( 'Content-Length: ' . strlen( $download['payload'] ) );
		echo $download['payload']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 認可と実形式確認を済ませた配布ファイルのバイト列。
		exit;
	}

	public function image(): void {
		$id      = self::request( $_GET, 'id' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 閲覧権限で制御する読み取り専用の画像配信。
		$package = $this->store->active();
		$files   = $this->store->files( $package );
		$image   = $files[ $id ] ?? null;
		if ( ! $image || isset( $image['document'] ) || ! Catalog::referenced_image( $id, Catalog::visible( $files, Catalog::settings()['capability'] ) ) ) {
			$this->missing_resource();
		}
		$payload = $this->store->payload( $package, $id );
		if ( null === $payload ) {
			$this->missing_resource();
		}
		nocache_headers();
		header( 'Cache-Control: private, no-store' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Type: ' . $image['mime'] );
		header( 'Content-Length: ' . strlen( $payload ) );
		echo $payload; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 認可と実形式確認を済ませた画像バイト列。
		exit;
	}

	public function missing_resource(): never {
		nocache_headers();
		status_header( 404 );
		exit;
	}

	public function export(): void {
		$this->authorize( 'export' );
		$package = $this->store->active();
		$files   = $this->store->files( $package );
		if ( ! $files ) {
			$this->redirect( array( 'manual_status' => 'empty' ) );
		}
		$root = realpath( sys_get_temp_dir() );
		$web  = realpath( self::request( $_SERVER, 'DOCUMENT_ROOT' ) ?: ABSPATH );
		if ( false === $root || ( $web && str_starts_with( $root . '/', rtrim( $web, '/' ) . '/' ) ) ) {
			$this->redirect( array( 'manual_status' => 'export' ) );
		}
		$directory = $root . '/od-admin-manual-' . bin2hex( random_bytes( 16 ) );
		if ( ! mkdir( $directory, 0700 ) ) {
			$this->redirect( array( 'manual_status' => 'export' ) );
		}
		$zip    = new ZipArchive();
		$output = $directory . '/manual.zip';
		$open   = false;
		$failed = false;

		try {
			$open = true === $zip->open( $output, ZipArchive::CREATE | ZipArchive::OVERWRITE );
			if ( ! $open ) {
				throw new DomainException( 'export' );
			}
			foreach ( $files as $id => $file ) {
				$payload = $this->store->payload( $package, $id );
				$name    = 'manual/' . $file['path'];
				$path    = $directory . '/' . $id;
				if ( null === $payload || strlen( $payload ) !== file_put_contents( $path, $payload )
					|| ! $zip->addFile( $path, $name )
					|| ! $zip->setExternalAttributesName( $name, ZipArchive::OPSYS_UNIX, 0100644 << 16 ) ) {
					throw new DomainException( 'export' );
				}
			}
			$closed = $zip->close();
			$open   = false;
			if ( ! $closed ) {
				throw new DomainException( 'export' );
			}
			nocache_headers();
			header( 'Cache-Control: private, no-store' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Content-Type: application/zip' );
			header( 'Content-Disposition: attachment; filename="manual.zip"' );
			header( 'Content-Length: ' . filesize( $output ) );
			readfile( $output );
		} catch ( DomainException $error ) {
			$failed = true;
		} finally {
			if ( $open ) {
				$zip->close();
			}
			foreach ( glob( $directory . '/*' ) ?: array() as $path ) {
				wp_delete_file( $path );
			}
			rmdir( $directory );
		}
		if ( $failed ) {
			$this->redirect( array( 'manual_status' => 'export' ) );
		}
		exit;
	}

	private function authorize( string $action ): void {
		if ( 'POST' !== self::request( $_SERVER, 'REQUEST_METHOD' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot manage this manual.', 'od-admin-manual' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'od_admin_manual_' . $action );
	}

	private function limits(): array {
		$defaults = Package::defaults();
		$values   = (array) apply_filters( 'od_admin_manual_import_limits', $defaults );
		foreach ( $defaults as $key => $value ) {
			$values[ $key ] = max( 1, (int) ( $values[ $key ] ?? $value ) );
		}
		return $values;
	}

	private function download_limit(): int {
		return min( wp_max_upload_size(), self::DOWNLOAD_LIMIT );
	}

	private function uploads( Package $package ): array {
		$entry = $_FILES['manual_files'] ?? array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- authorize() の後に各フィールドを検証する。
		$names = $entry['name'] ?? null;
		if ( ! is_array( $names ) || ! $names || count( $names ) > $package->limits['count'] ) {
			throw new DomainException( 'upload' );
		}
		$uploads = array();
		foreach ( $names as $index => $name ) {
			$temporary = $entry['tmp_name'][ $index ] ?? '';
			if ( UPLOAD_ERR_OK !== ( $entry['error'][ $index ] ?? null ) || ! is_string( $temporary ) || ! is_uploaded_file( $temporary ) || ! is_string( $name ) ) {
				throw new DomainException( 'upload' );
			}
			$uploads[] = array(
				'name' => wp_unslash( $name ),
				'tmp'  => $temporary,
			);
		}
		return $uploads;
	}

	private function markdown_uploads( Package $package, array $uploads ): \Generator {
		foreach ( $uploads as $upload ) {
			yield $package->markdown_file( $upload['name'], $upload['tmp'] );
		}
	}

	private function redirect( array $query ): never {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => Catalog::SETTINGS_PAGE ), $query ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function request( array $input, string $key ): string {
		return is_string( $input[ $key ] ?? null ) ? wp_unslash( $input[ $key ] ) : '';
	}
}
