<?php
/**
 * Streaming CSV export (UTF-8 with BOM so Excel shows Vietnamese correctly).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Mapper\EscrowMapper;
use Opalina\ShopeeSync\Support\Download;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class Csv {

	const MONEY_COLUMNS = [ 'total_amount', 'escrow_amount', 'buyer_total_amount', 'platform_fees', 'original_price', 'discounted_price', 'current_price', 'refund_amount', 'amount_before_discount', 'estimated_shipping_fee', 'actual_shipping_fee' ];

	const TIME_COLUMNS = [ 'create_time', 'update_time', 'pay_time', 'due_date', 'pickup_done_time', 'ship_by_date' ];

	/**
	 * @param iterable<array<string,mixed>> $rows Rows.
	 */
	public static function stream( string $filename, iterable $rows ): void {
		Download::clean_buffers();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		$out = fopen( 'php://output', 'w' );
		if ( false === $out ) {
			return;
		}
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$money  = array_flip( array_merge( self::MONEY_COLUMNS, EscrowMapper::MONEY_FIELDS ) );
		$times  = array_flip( self::TIME_COLUMNS );
		$header = false;
		$count  = 0;
		foreach ( $rows as $row ) {
			if ( ! $header ) {
				fputcsv( $out, array_keys( $row ) );
				$header = true;
			}
			$line = [];
			foreach ( $row as $key => $value ) {
				if ( isset( $money[ $key ] ) ) {
					$value = Money::major( null === $value ? null : (int) $value );
				} elseif ( isset( $times[ $key ] ) ) {
					$value = $value ? Time::local_datetime( (int) $value ) : '';
				}
				$line[] = self::cell( $value );
			}
			fputcsv( $out, $line );
			++$count;
			if ( 0 === $count % 1000 ) {
				flush();
			}
		}
		if ( ! $header ) {
			fputcsv( $out, [ 'Không có dữ liệu trong khoảng đã chọn' ] );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	}

	/**
	 * Neutralize spreadsheet formulas in text cells.
	 *
	 * @param mixed $value Value.
	 */
	public static function cell( $value ): string {
		if ( null === $value ) {
			return '';
		}
		$value = (string) $value;
		if ( '' !== $value && ! is_numeric( $value ) && in_array( $value[0], [ '=', '+', '-', '@', "\t", "\r" ], true ) ) {
			return "'" . $value;
		}
		return $value;
	}
}
