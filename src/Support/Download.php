<?php
/**
 * File downloads: nothing but the file's own bytes may reach the browser or the bot.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Support;

defined( 'ABSPATH' ) || exit;

final class Download {

	/**
	 * Drop what is waiting in PHP's output buffers (a notice, a stray space or a BOM from another plugin or the
	 * theme) so it does not land in front of the file: one extra byte and Excel calls an .xlsx broken. Buffers
	 * that may not be removed are left alone.
	 */
	public static function clean_buffers(): void {
		$needed = PHP_OUTPUT_HANDLER_REMOVABLE | PHP_OUTPUT_HANDLER_CLEANABLE;
		foreach ( array_reverse( ob_get_status( true ) ) as $buffer ) {
			$flags = (int) ( $buffer['flags'] ?? 0 );
			if ( ( $flags & $needed ) !== $needed || ! ob_end_clean() ) {
				return;
			}
		}
	}

	/**
	 * Send a file and stop.
	 *
	 * @param string $how attachment or inline.
	 * @return never
	 */
	public static function send( string $bytes, string $name, string $type, string $how ): void {
		/** Only for the tests, which cannot take a file. */
		do_action( 'opl_shopee_file', $bytes, $name );
		self::clean_buffers();
		nocache_headers();
		header( 'Content-Type: ' . $type );
		header( 'Content-Length: ' . strlen( $bytes ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: ' . $how . '; filename="' . sanitize_file_name( $name ) . '"' );
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- nội dung tệp nhị phân.
		exit;
	}
}
