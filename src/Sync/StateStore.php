<?php
/**
 * Resumable job state (cursor, window, offset), one non-autoloaded option per
 * environment + shop + job so state never leaks between shops.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Sync;

defined( 'ABSPATH' ) || exit;

final class StateStore {

	const PREFIX = 'opl_shopee_state_';

	/**
	 * @return array<string,mixed>
	 */
	public function get( string $env, int $shop_id, string $job ): array {
		$value = get_option( self::key( $env, $shop_id, $job ), [] );
		return is_array( $value ) ? $value : [];
	}

	/**
	 * @param array<string,mixed> $state State.
	 */
	public function set( string $env, int $shop_id, string $job, array $state ): void {
		update_option( self::key( $env, $shop_id, $job ), $state, false );
	}

	public function delete( string $env, int $shop_id, string $job ): void {
		delete_option( self::key( $env, $shop_id, $job ) );
	}

	private static function key( string $env, int $shop_id, string $job ): string {
		return self::PREFIX . $env . '_' . $shop_id . '_' . sanitize_key( $job );
	}

	/** Remove every saved state (uninstall / purge). */
	public static function delete_all(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) );
		wp_cache_flush_group( 'options' );
	}
}
