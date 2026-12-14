<?php
/**
 * Item lines of orders, as the accountant needs them: Shopee's prices from get_escrow_detail (the source of the
 * Seller Center order report), or get_order_detail's while the escrow has not come.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Accounting;

use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Support\Money;

defined( 'ABSPATH' ) || exit;

final class OrderLines {

	/**
	 * Lines of each order, keyed by order number. Orders without any item row are missing.
	 *
	 * @param string[] $order_sns Order numbers.
	 * @return array<string,array{lines:array<int,array<string,mixed>>,source:string,buyer_total:int|null,coins:int|null,voucher_codes:string}>
	 */
	public static function for_orders( int $shop_id, array $order_sns ): array {
		$items  = self::items_for( $shop_id, $order_sns );
		$income = self::income_for( $shop_id, $order_sns );
		$out    = [];
		foreach ( array_unique( array_merge( array_keys( $items ), array_keys( $income ) ) ) as $sn ) {
			$sn     = (string) $sn;
			$paid   = $income[ $sn ] ?? null;
			$escrow = null !== $paid && [] !== $paid['items'];
			$lines  = $escrow ? Rules::escrow_lines( $paid['items'], $paid['coins'] ) : Rules::invoice_lines( $items[ $sn ] ?? [] );
			if ( ! $lines ) {
				continue;
			}
			$out[ $sn ] = [
				'lines'         => $lines,
				'source'        => $escrow ? 'escrow' : 'order',
				'buyer_total'   => null !== $paid ? $paid['buyer_total'] : null,
				'coins'         => null !== $paid ? $paid['coins'] : null,
				'voucher_codes' => null !== $paid ? $paid['voucher_codes'] : '',
			];
		}
		return $out;
	}

	/**
	 * Escrow of these orders: order_income.items[] of get_escrow_detail, what the buyer paid, the order's Shopee Xu
	 * (order_income.coins) and the seller voucher codes (order_income.seller_voucher_code).
	 *
	 * @param string[] $order_sns Order numbers.
	 * @return array<string,array{items:array<int,mixed>,buyer_total:int|null,coins:int|null,voucher_codes:string}>
	 */
	public static function income_for( int $shop_id, array $order_sns ): array {
		global $wpdb;
		$oi  = Tables::name( 'order_income' );
		$out = [];
		foreach ( array_chunk( array_values( array_unique( $order_sns ) ), 500 ) as $chunk ) {
			$in   = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$sql  = "SELECT order_sn, buyer_total_amount, raw FROM {$oi} WHERE shop_id = %d AND order_sn IN ({$in})";
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( [ $shop_id ], $chunk ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- danh sách %s sinh theo số phần tử.
			foreach ( (array) $rows as $row ) {
				$sn         = (string) $row['order_sn'];
				$raw        = json_decode( (string) $row['raw'], true );
				$income     = is_array( $raw ) && is_array( $raw['order_income'] ?? null ) ? $raw['order_income'] : [];
				$items      = is_array( $income['items'] ?? null ) ? array_values( array_filter( $income['items'], 'is_array' ) ) : [];
				$out[ $sn ] = [
					'items'         => $items,
					'buyer_total'   => null === $row['buyer_total_amount'] ? null : (int) $row['buyer_total_amount'],
					'coins'         => Money::minor_or_null( $income['coins'] ?? null ),
					'voucher_codes' => Rules::voucher_codes( $income['seller_voucher_code'] ?? null ),
				];
			}
		}
		return $out;
	}

	/**
	 * order_items rows (get_order_detail item_list) of these orders, in line order.
	 *
	 * @param string[] $order_sns Order numbers.
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	public static function items_for( int $shop_id, array $order_sns ): array {
		global $wpdb;
		$oi  = Tables::name( 'order_items' );
		$out = [];
		foreach ( array_chunk( array_values( array_unique( $order_sns ) ), 500 ) as $chunk ) {
			$in   = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$sql  = "SELECT order_sn, item_id, model_id, sku, item_sku, model_sku, item_name, model_name, quantity, original_price, discounted_price, promotion_type FROM {$oi} WHERE shop_id = %d AND order_sn IN ({$in}) ORDER BY order_sn, line_no";
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( [ $shop_id ], $chunk ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- danh sách %s sinh theo số phần tử.
			foreach ( (array) $rows as $row ) {
				$out[ (string) $row['order_sn'] ][] = $row;
			}
		}
		return $out;
	}
}
