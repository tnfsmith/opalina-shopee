<?php
/**
 * One-shot admin notices carried across a redirect (per user).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

defined( 'ABSPATH' ) || exit;

final class Notice {

	public static function add( string $type, string $message ): void {
		$key       = self::key();
		$notices   = get_transient( $key );
		$notices   = is_array( $notices ) ? $notices : [];
		$notices[] = [
			'type'    => in_array( $type, [ 'success', 'error', 'warning', 'info' ], true ) ? $type : 'info',
			'message' => $message,
		];
		set_transient( $key, array_slice( $notices, -5 ), 5 * MINUTE_IN_SECONDS );
	}

	public static function render(): void {
		$key     = self::key();
		$notices = get_transient( $key );
		if ( ! is_array( $notices ) || ! $notices ) {
			return;
		}
		delete_transient( $key );
		foreach ( $notices as $notice ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( (string) $notice['type'] ),
				esc_html( (string) $notice['message'] )
			);
		}
	}

	private static function key(): string {
		return 'opl_shopee_notice_' . get_current_user_id();
	}
}
