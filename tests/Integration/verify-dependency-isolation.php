<?php
/**
 * 併用プラグインと両方を有効にした隔離環境で確認する。
 *
 * @package OD_Admin_Manual
 */

use OleinDesign\AdminManual\Markdown;

require_once ABSPATH . 'wp-admin/includes/plugin.php';

$key          = 'od-admin-manual/od-admin-manual.php';
$peer         = 'dependency-peer/dependency-peer.php';
$active       = get_option( 'active_plugins' );
$plugin_root  = realpath( dirname( WP_PLUGIN_DIR . '/' . $key ) );
$peer_root    = realpath( dirname( WP_PLUGIN_DIR . '/' . $peer ) );
$release_url  = 'https://api.github.com/repos/Olein-jp/od-admin-manual/releases/latest';
$content_url  = 'https://api.github.com/repos/Olein-jp/od-admin-manual/contents/od-admin-manual.php';
$next_version = ( (int) OleinDesign\AdminManual\VERSION + 1 ) . '.0.0';
$zip_url      = 'https://github.com/Olein-jp/od-admin-manual/releases/download/' . $next_version . "/od-admin-manual-$next_version.zip";
$required_php = '8.3';

if ( 'local' !== wp_get_environment_type() || ! str_starts_with( home_url(), 'http://localhost:' )
	|| ! in_array( $key, $active, true ) || ! in_array( $peer, $active, true ) ) {
	WP_CLI::error( '両方のプラグインを有効にした検証専用サイトを使用してください。' );
}

add_filter(
	'pre_http_request',
	static function ( $result, $request, $url ) use ( $release_url, $content_url, $zip_url, $next_version, &$required_php ) {
		if ( $release_url === $url ) {
			$body = array(
				'tag_name' => $next_version,
				'assets'   => array( array( 'browser_download_url' => $zip_url ) ),
			);
		} elseif ( in_array( $url, array( $content_url, $content_url . '?ref=' . $next_version ), true ) ) {
			$body = array( 'content' => base64_encode( " * Requires at least: 7.2\n * Requires PHP: $required_php\n" ) );
		} elseif ( $zip_url === $url ) {
			$body = array();
		} else {
			return $result;
		}
		return array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => wp_json_encode( $body ) );
	},
	10,
	3
);

$read_update = static function () use ( $key ) {
	delete_transient( 'wp_github_plugin_updater_' . $key );
	delete_transient( 'wp_github_plugin_updater_repository_data_' . $key );
	delete_site_transient( 'update_plugins' );
	set_site_transient( 'update_plugins', (object) array( 'response' => array(), 'no_update' => array() ) );
	return get_site_transient( 'update_plugins' );
};

$compatible = $read_update()->response[ $key ] ?? null;
if ( ! $compatible || $next_version !== $compatible->new_version || $zip_url !== $compatible->package ) {
	WP_CLI::error( '互換リリースの更新を検出できませんでした。' );
}
$required_php = '99.0';
$incompatible = $read_update();
if ( isset( $incompatible->response[ $key ] ) || '99.0' !== ( $incompatible->no_update[ $key ]->requires_php ?? null ) ) {
	WP_CLI::error( '非互換のリリースが更新候補から除外されませんでした。' );
}
WP_CLI::success( '互換リリースを検出し、PHP 要件を満たさないリリースを除外しました。' );

foreach ( array( 'League\\CommonMark\\Environment\\Environment', 'Symfony\\Component\\Yaml\\Yaml', 'Inc2734\\WP_GitHub_Plugin_Updater\\Bootstrap', 'Parsedown' ) as $class ) {
	$peer_file   = ( new ReflectionClass( $class ) )->getFileName();
	$plugin_file = ( new ReflectionClass( 'OleinDesign\\AdminManual\\Vendor\\' . $class ) )->getFileName();
	if ( ! str_starts_with( $peer_file, $peer_root . '/vendor/' ) || ! str_starts_with( $plugin_file, $plugin_root . '/vendor-scoped/' ) ) {
		WP_CLI::error( "読み込み元が想定と異なります。 $class" );
	}
}

$source   = "---\ntitle: Peer test\norder: 0\n---\n\n## Heading\n\n- [x] Item";
$markdown = new Markdown();
$metadata = $markdown->describe( 'index.md', $source );
$rendered = $markdown->render( $source, 'Peer test', static fn() => null, static fn() => null );
if ( 'Peer test' !== $metadata['title'] || 0 !== $metadata['order'] || ! str_contains( $rendered['html'], 'type="checkbox"' ) ) {
	WP_CLI::error( 'Front Matter または GFM の解析に失敗しました。' );
}
WP_CLI::success( '両プラグインのクラスの読み込み元、Front Matter と GFM の解析を確認しました。' );
