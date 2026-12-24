<?php
/**
 * Table name whitelist.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Db;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class Tables {

	const ALL = [ 'shops', 'items', 'models', 'orders', 'order_items', 'order_income', 'returns', 'log', 'ledger', 'closings', 'exports', 'stock_sync', 'stock_moves', 'stock_log', 'stock_rules', 'catalog_drafts', 'pictures', 'decor', 'decor_sets', 'ads_campaigns', 'ads_changes', 'ads_daily', 'ads_hourly', 'ads_items', 'ads_periods', 'ads_promos', 'ads_reports', 'ads_advice', 'waybills' ];

	/**
	 * @throws SyncException For unknown tables.
	 */
	public static function name( string $table ): string {
		global $wpdb;
		if ( ! in_array( $table, self::ALL, true ) ) {
			throw new SyncException( 'Bảng dữ liệu không hợp lệ.' );
		}
		return $wpdb->prefix . 'opl_shopee_' . $table;
	}

	/**
	 * WooCommerce lookup table, or '' when it does not exist.
	 */
	public static function woo( string $table ): string {
		global $wpdb;
		static $exists = [];
		if ( ! in_array( $table, [ 'wc_product_meta_lookup', 'wc_order_product_lookup', 'wc_order_stats' ], true ) ) {
			return '';
		}
		$name = $wpdb->prefix . $table;
		if ( ! isset( $exists[ $name ] ) ) {
			$suppress        = $wpdb->suppress_errors( true );
			$found           = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) );
			$exists[ $name ] = ( $found === $name );
			$wpdb->suppress_errors( $suppress );
		}
		return $exists[ $name ] ? $name : '';
	}
}
