<?php
/**
 * 同梱依存の名前空間を分離する。
 *
 * @package OD_Admin_Manual
 */

return array(
	'prefix'                  => 'OleinDesign\\AdminManual\\Vendor',
	'exclude-classes'         => array( 'WP_Error' ),
	// ネイティブ関数を補う Symfony のガード付き定義は既存の規約を保つ。
	'exclude-namespaces'      => array( 'Symfony\\Polyfill\\Ctype', 'Symfony\\Polyfill\\Php80' ),
	'exclude-functions'       => array( 'trigger_deprecation' ),
	'expose-global-classes'   => false,
	'expose-global-functions' => false,
	'expose-global-constants' => false,
	'patchers'                => array(
		static function ( string $path, string $prefix, string $contents ): string {
			if ( ! str_ends_with( $path, '/composer/installed.json' ) ) {
				return $contents;
			}

			$installed = json_decode( $contents, true, flags: JSON_THROW_ON_ERROR );
			foreach ( $installed['packages'] as &$package ) {
				if ( 'erusev/parsedown' === $package['name']
					&& isset( $package['autoload']['psr-4'][ $prefix . '\\Parsedown\\' ] ) ) {
					// 単一ファイルの旧 PSR-0 定義は変換後に PSR-4 で解決できない。
					$package['autoload'] = array( 'classmap' => array( 'Parsedown.php' ) );
				}
			}
			return json_encode( $installed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ) . "\n";
		},
	),
);
