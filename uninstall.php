<?php
/**
 * 明示設定がある場合に限り、マニュアルのデータを削除する。
 *
 * @package OD_Admin_Manual
 */

use OleinDesign\AdminManual\Catalog;
use OleinDesign\AdminManual\Store;

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/class-catalog.php';
require_once __DIR__ . '/src/class-store.php';

wp_clear_scheduled_hook( Store::CLEANUP_HOOK );
if ( Catalog::settings()['uninstall'] ) {
	( new Store() )->drop();
	delete_option( Catalog::OPTION );
}
