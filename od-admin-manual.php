<?php
/**
 * Plugin Name: OD Admin Manual
 * Description: Publish a private Markdown manual in the WordPress dashboard.
 * Version: 1.1.1
 * Requires at least: 7.2
 * Requires PHP: 8.3
 * Author: Koji Kuno
 * Author URI: https://olein-design.com
 * Update URI: https://github.com/Olein-jp/od-admin-manual
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: od-admin-manual
 * Domain Path: /languages
 *
 * @package OD_Admin_Manual
 */

namespace OleinDesign\AdminManual;

use OleinDesign\AdminManual\Vendor\Inc2734\WP_GitHub_Plugin_Updater\Bootstrap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const VERSION = '1.1.1';

$autoload = __DIR__ . '/vendor-scoped/autoload.php';
if ( ! is_readable( $autoload ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'OD Admin Manual is missing its Composer dependencies.', 'od-admin-manual' ) . '</p></div>';
			}
		}
	);
	return;
}

require_once $autoload;

/**
 * GitHub Releases を WordPress のプラグイン更新先として登録します。
 */
function register_updater(): void {
	new Bootstrap(
		plugin_basename( __FILE__ ),
		'Olein-jp',
		'od-admin-manual',
		array(
			'homepage' => 'https://github.com/Olein-jp/od-admin-manual',
			'sections' => array(
				'description' => esc_html__( 'Publish a private Markdown manual in the WordPress dashboard.', 'od-admin-manual' ),
			),
		)
	);
}
add_action( 'init', __NAMESPACE__ . '\register_updater' );

add_action(
	'init',
	static function (): void {
		load_plugin_textdomain( 'od-admin-manual', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	},
	0
);

if ( is_admin() ) {
	( new Admin( new Store(), __FILE__ ) )->register();
}

register_activation_hook(
	__FILE__,
	static function (): void {
		if ( ! extension_loaded( 'zip' ) || ! extension_loaded( 'mbstring' ) || ! extension_loaded( 'fileinfo' ) ) {
			wp_die( esc_html__( 'OD Admin Manual requires the zip, mbstring, and fileinfo PHP extensions.', 'od-admin-manual' ) );
		}
		if ( ! ( new Store() )->install() ) {
			wp_die( esc_html__( 'OD Admin Manual could not create its database table.', 'od-admin-manual' ) );
		}
	}
);

register_deactivation_hook( __FILE__, static fn() => wp_clear_scheduled_hook( Store::CLEANUP_HOOK ) );
add_action( Store::CLEANUP_HOOK, static fn() => ( new Store() )->cleanup() );
