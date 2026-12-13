<?php
/**
 * PSR-4 autoloader for the plugin namespace.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync;

defined( 'ABSPATH' ) || exit;

final class Autoloader {

	const PREFIX = 'Opalina\\ShopeeSync\\';

	/** @var string */
	private static $base = '';

	public static function register( string $base_dir ): void {
		self::$base = rtrim( $base_dir, '/\\' ) . '/';
		spl_autoload_register( [ self::class, 'load' ] );
	}

	public static function load( string $class_name ): void {
		if ( strpos( $class_name, self::PREFIX ) !== 0 ) {
			return;
		}
		$relative = substr( $class_name, strlen( self::PREFIX ) );
		$file     = self::$base . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
