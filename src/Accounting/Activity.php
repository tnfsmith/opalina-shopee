<?php
/**
 * General report for a period: each business event counted on the day it
 * happened (new purchase on its creation day, cancellation / failed delivery
 * on the cancel day, refund on the day the return was accepted).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Accounting;

use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class Activity {

	/** Giới hạn số dòng mỗi danh sách khi xuất Excel. */
	const LIST_LIMIT = 50000;

	/** @var int */
	private $shop_id;

	public function __construct( int $shop_id ) {
		$this->shop_id = $shop_id;
	}

	public function shop_id(): int {
		return $this->shop_id;
	}

	/**
	 * Item lines (SKU, variation, deal price, quantity, shop voucher, combo)
	 * of the given orders, from the escrow detail when synced, else from the
	 * order items.
	 *
	 * @param array<int,string> $order_sns Order numbers.
	 * @return array<string,array{lines:array<int,array<string,mixed>>,source:string,buyer_total:?int,coins:?int,voucher_codes:string}>
	 */
	public function lines( array $order_sns ): array {
		return OrderLines::for_orders( $this->shop_id, $order_sns );
	}

	/**
	 * Zero-filled rows per local day.
	 *
	 * @return array<int,array{date:string,new_count:int,new_value:int,cancel_count:int,cancel_value:int,failed_count:int,failed_value:int,refund_count:int,refund_value:int,net_value:int}>
	 */
	public function daily( int $from, int $to ): array {
		global $wpdb;
		$o       = Tables::name( 'orders' );
		$r       = Tables::name( 'returns' );
		$offset  = Time::offset( $to );
		$bought  = Rules::purchased_sql( 'o' );
		$failed  = Rules::failed_sql( 'o' );
		$no_ret  = Rules::not_refunded_sql( 'o', $r );
		$refunds = "'" . implode( "','", Rules::REFUND_STATUSES ) . "'";

		$sql_new = "SELECT FLOOR((o.create_time + %d) / 86400) AS d, COUNT(*) AS n, SUM(COALESCE(o.total_amount,0)) AS v
			FROM {$o} o WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND {$bought} GROUP BY d";
		$new     = $wpdb->get_results( $wpdb->prepare( $sql_new, $offset, $this->shop_id, $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql_new chỉ chứa tên bảng và hằng số.

		$sql_cancel = "SELECT FLOOR((o.update_time + %d) / 86400) AS d, {$failed} AS failed, COUNT(*) AS n, SUM(COALESCE(o.total_amount,0)) AS v
			FROM {$o} o WHERE o.shop_id = %d AND o.order_status = 'CANCELLED' AND o.update_time BETWEEN %d AND %d AND (o.cod = 1 OR COALESCE(o.pay_time,0) > 0) AND {$no_ret} GROUP BY d, failed";
		$cancel     = $wpdb->get_results( $wpdb->prepare( $sql_cancel, $offset, $this->shop_id, $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql_cancel chỉ chứa tên bảng và hằng số.

		$sql_refund = "SELECT FLOOR((COALESCE(r.update_time, r.create_time) + %d) / 86400) AS d, COUNT(*) AS n, SUM(COALESCE(r.refund_amount,0)) AS v
			FROM {$r} r WHERE r.shop_id = %d AND r.status IN ({$refunds}) AND COALESCE(r.update_time, r.create_time) BETWEEN %d AND %d GROUP BY d";
		$refund     = $wpdb->get_results( $wpdb->prepare( $sql_refund, $offset, $this->shop_id, $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql_refund chỉ chứa tên bảng và hằng số.

		$days  = [];
		$first = intdiv( $from + $offset, DAY_IN_SECONDS );
		$last  = min( intdiv( $to + $offset, DAY_IN_SECONDS ), $first + 799 );
		for ( $d = $first; $d <= $last; $d++ ) {
			$days[ $d ] = [
				'date'         => gmdate( 'Y-m-d', $d * DAY_IN_SECONDS ),
				'new_count'    => 0,
				'new_value'    => 0,
				'cancel_count' => 0,
				'cancel_value' => 0,
				'failed_count' => 0,
				'failed_value' => 0,
				'refund_count' => 0,
				'refund_value' => 0,
				'net_value'    => 0,
			];
		}
		$days = self::accumulate( $days, (array) $new, 'new_count', 'new_value' );
		$days = self::accumulate( $days, (array) $cancel, 'cancel_count', 'cancel_value', false );
		$days = self::accumulate( $days, (array) $cancel, 'failed_count', 'failed_value', true );
		$days = self::accumulate( $days, (array) $refund, 'refund_count', 'refund_value' );
		foreach ( array_keys( $days ) as $d ) {
			$days[ $d ]['net_value'] = (int) $days[ $d ]['new_value'] - (int) $days[ $d ]['cancel_value'] - (int) $days[ $d ]['failed_value'] - (int) $days[ $d ]['refund_value'];
		}
		return array_values( $days );
	}

	/**
	 * Add grouped SQL rows (d, n, v[, failed]) into the day buckets.
	 *
	 * @param array<int,array<string,int|string>> $days   Buckets keyed by day number.
	 * @param array<int,mixed>                    $rows   SQL rows.
	 * @param bool|null                           $failed Only rows with this "failed" flag.
	 * @return array<int,array<string,int|string>>
	 */
	private static function accumulate( array $days, array $rows, string $count, string $value, ?bool $failed = null ): array {
		foreach ( $rows as $row ) {
			$row = (array) $row;
			$d   = (int) ( $row['d'] ?? -1 );
			if ( ! isset( $days[ $d ] ) || ( null !== $failed && (bool) (int) ( $row['failed'] ?? 0 ) !== $failed ) ) {
				continue;
			}
			$days[ $d ][ $count ] = (int) $days[ $d ][ $count ] + (int) ( $row['n'] ?? 0 );
			$days[ $d ][ $value ] = (int) $days[ $d ][ $value ] + (int) ( $row['v'] ?? 0 );
		}
		return $days;
	}

	/**
	 * @param array<int,array<string,mixed>> $daily Rows from daily().
	 * @return array<string,int>
	 */
	public static function totals( array $daily ): array {
		$keys = [ 'new_count', 'new_value', 'cancel_count', 'cancel_value', 'failed_count', 'failed_value', 'refund_count', 'refund_value', 'net_value' ];
		$out  = array_fill_keys( $keys, 0 );
		foreach ( $daily as $row ) {
			foreach ( $keys as $key ) {
				$out[ $key ] += (int) ( $row[ $key ] ?? 0 );
			}
		}
		return $out;
	}

	/**
	 * New purchases created in the period.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function new_orders( int $from, int $to ): array {
		global $wpdb;
		$o      = Tables::name( 'orders' );
		$bought = Rules::purchased_sql( 'o' );
		$sql    = "SELECT o.order_sn, o.create_time, o.pay_time, o.order_status, o.payment_method, o.cod, o.item_count, o.total_amount, o.buyer_username, o.recipient_name
			FROM {$o} o WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND {$bought} ORDER BY o.create_time, o.id LIMIT %d";
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $this->shop_id, $from, $to, self::LIST_LIMIT ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql chỉ chứa tên bảng và hằng số.
	}

	/**
	 * Purchases cancelled in the period, with the kind (cancel / failed delivery).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function cancellations( int $from, int $to ): array {
		global $wpdb;
		$o    = Tables::name( 'orders' );
		$ok   = Rules::not_refunded_sql( 'o', Tables::name( 'returns' ) );
		$sql  = "SELECT o.order_sn, o.create_time, o.update_time, o.cancel_by, o.cancel_reason, o.buyer_cancel_reason, o.pickup_done_time, o.total_amount, o.buyer_username, o.recipient_name
			FROM {$o} o WHERE o.shop_id = %d AND o.order_status = 'CANCELLED' AND o.update_time BETWEEN %d AND %d AND (o.cod = 1 OR COALESCE(o.pay_time,0) > 0) AND {$ok}
			ORDER BY o.update_time, o.id LIMIT %d";
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $this->shop_id, $from, $to, self::LIST_LIMIT ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql chỉ chứa tên bảng và hằng số.
		foreach ( $rows as &$row ) {
			$row['kind'] = Rules::cancel_event( $row );
		}
		unset( $row );
		return $rows;
	}

	/**
	 * Returns accepted (refunded) in the period.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function refunds( int $from, int $to ): array {
		global $wpdb;
		$r       = Tables::name( 'returns' );
		$refunds = "'" . implode( "','", Rules::REFUND_STATUSES ) . "'";
		$sql     = "SELECT r.return_sn, r.order_sn, r.status, r.reason, r.text_reason, r.create_time, COALESCE(r.update_time, r.create_time) AS changed, r.item_count, r.refund_amount, r.buyer_username, r.raw, r.detail_raw
			FROM {$r} r WHERE r.shop_id = %d AND r.status IN ({$refunds}) AND COALESCE(r.update_time, r.create_time) BETWEEN %d AND %d
			ORDER BY changed, r.id LIMIT %d";
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $this->shop_id, $from, $to, self::LIST_LIMIT ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql chỉ chứa tên bảng và hằng số.
	}
}
