<?php
/**
 * 配布 ZIP で導入済みの専用 WordPress に、模擬リリースの ZIP を適用する。
 *
 * @package OD_Admin_Manual
 */

use OleinDesign\AdminManual\Catalog;
use OleinDesign\AdminManual\Importer;
use OleinDesign\AdminManual\Markdown;
use OleinDesign\AdminManual\Package;
use OleinDesign\AdminManual\Store;

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

if ( 'local' !== wp_get_environment_type() || ! str_starts_with( home_url(), 'http://localhost:' ) ) {
	WP_CLI::error( '検証専用のローカル WordPress を使用してください。' );
}

$next_version = $args[0] ?? '';
if ( ! preg_match( '/^\d+\.\d+\.\d+$/D', $next_version )
	|| ! version_compare( $next_version, OleinDesign\AdminManual\VERSION, '>' ) ) {
	WP_CLI::error( '導入済みの版より新しいリリースタグを指定してください。' );
}

$directory  = WP_CONTENT_DIR . '/od-admin-manual-packages';
$asset_name = "od-admin-manual-$next_version.zip";
$next_zip   = "$directory/$asset_name";
if ( ! is_readable( $next_zip ) || ! is_readable( $directory . '/od-admin-manual-example.zip' ) ) {
	WP_CLI::error( 'サンプルと模擬リリースの ZIP が必要です。' );
}

$store    = new Store();
$package  = new Package( Package::defaults() );
$importer = new Importer( $store, $package, new Markdown() );
$draft    = $importer->stage( $package->archive( $directory . '/od-admin-manual-example.zip' ), true, 1 );
if ( ! $store->publish( $draft, 1 ) ) {
	WP_CLI::error( '検証用マニュアルを登録できませんでした。' );
}
update_option( Catalog::OPTION, array( 'title' => '更新検証用マニュアル' ) );
$settings = Catalog::settings();
$files    = $store->files( $draft );
$login_id = Package::id( 'basic/login.md' );
$asset_id = Package::id( 'images/login.png' );
$login    = $store->payload( $draft, $login_id );
$asset    = $store->payload( $draft, $asset_id );

$key         = 'od-admin-manual/od-admin-manual.php';
$release_url = 'https://api.github.com/repos/Olein-jp/od-admin-manual/releases/latest';
$content_url = "https://api.github.com/repos/Olein-jp/od-admin-manual/contents/od-admin-manual.php?ref=$next_version";
$zip_url     = "https://github.com/Olein-jp/od-admin-manual/releases/download/$next_version/$asset_name";

delete_site_transient( 'update_plugins' );
delete_transient( 'wp_github_plugin_updater_' . $key );
delete_transient( 'wp_github_plugin_updater_repository_data_' . $key );

add_filter(
	'pre_http_request',
	static function ( $result, $request, $url ) use ( $release_url, $content_url, $zip_url, $next_zip, $next_version, $asset_name ) {
		$body = '';
		if ( $release_url === $url ) {
			$body = wp_json_encode(
				array(
					'tag_name' => $next_version,
					'assets'   => array(
						array(
							'name'                 => $asset_name,
							'browser_download_url' => $zip_url,
						),
					),
				)
			);
		} elseif ( $content_url === $url ) {
			$body = wp_json_encode( array( 'content' => base64_encode( " * Requires at least: 7.2\n * Requires PHP: 8.3\n" ) ) );
		} elseif ( $zip_url === $url ) {
			if ( ! empty( $request['stream'] ) && ! copy( $next_zip, $request['filename'] ) ) {
				return new WP_Error( 'fixture_copy' );
			}
		} else {
			return $result;
		}
		return array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => $body );
	},
	10,
	3
);

set_site_transient( 'update_plugins', (object) array( 'response' => array(), 'no_update' => array() ) );
$update = get_site_transient( 'update_plugins' )->response[ $key ] ?? null;
if ( ! $update || $next_version !== $update->new_version || $zip_url !== $update->package ) {
	WP_CLI::error( '模擬リリースから更新を検出できませんでした。' );
}

$skin   = new WP_Ajax_Upgrader_Skin();
$result = ( new Plugin_Upgrader( $skin ) )->bulk_upgrade( array( $key ) );
if ( empty( $result[ $key ] ) || is_wp_error( $result[ $key ] )
	|| ! is_plugin_active( $key ) || $next_version !== get_plugin_data( WP_PLUGIN_DIR . '/' . $key )['Version'] ) {
	WP_CLI::error( '次版 ZIP を適用し、プラグインの有効状態を維持できませんでした。' );
}

if ( $draft !== $store->active() || $files !== $store->files( $draft ) || $settings !== Catalog::settings()
	|| $login !== $store->payload( $draft, $login_id ) || $asset !== $store->payload( $draft, $asset_id ) ) {
	WP_CLI::error( '更新前後でマニュアルの原本・画像・設定が一致しません。' );
}
WP_CLI::success( "$next_version を検出・適用し、原本・画像・権限情報と設定の一致を確認しました。" );
