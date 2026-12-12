<?php
/**
 * Time helpers. Timestamps are stored as UTC Unix seconds and shown in the
 * site time zone (Asia/Ho_Chi_Minh for opalina.vn).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Support;

defined( 'ABSPATH' ) || exit;

final class Time {

	/** Shopee cho tối đa 15 ngày mỗi lần truy vấn; chừa 1 giờ an toàn. */
	const WINDOW = 1292400;

	/** Mốc thấp nhất khi backfill (Shopee ra đời năm 2015). */
	const BACKFILL_FLOOR = 1420070400;

	const DAY = 86400;

	public static function tz(): \DateTimeZone {
		return function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'Asia/Ho_Chi_Minh' );
	}

	/**
	 * Offset (seconds) of the site time zone at the given moment, used to group
	 * rows by local day in SQL.
	 */
	public static function offset( ?int $timestamp = null ): int {
		$moment = new \DateTimeImmutable( '@' . ( $timestamp ?? time() ) );
		return self::tz()->getOffset( $moment );
	}

	public static function parse_date( string $value ): ?\DateTimeImmutable {
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, self::tz() );
		if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
			return null;
		}
		return $date;
	}

	/**
	 * Inclusive local-day range to [from_ts, to_ts].
	 *
	 * @return array{0:int,1:int}
	 * @throws SyncException When the dates are invalid.
	 */
	public static function day_range( string $from, string $to ): array {
		$a = self::parse_date( $from );
		$b = self::parse_date( $to );
		if ( ! $a || ! $b || $a > $b ) {
			throw new SyncException( 'Khoảng ngày không hợp lệ.' );
		}
		$end = $b->modify( '+1 day' )->getTimestamp() - 1;
		return [ $a->getTimestamp(), $end ];
	}

	/**
	 * Default report range: last N days including today.
	 *
	 * @return array{0:string,1:string}
	 */
	public static function default_dates( int $days = 30 ): array {
		$today = new \DateTimeImmutable( 'now', self::tz() );
		return [ $today->modify( '-' . ( $days - 1 ) . ' days' )->format( 'Y-m-d' ), $today->format( 'Y-m-d' ) ];
	}

	public static function format( ?int $timestamp, string $format = 'd/m/Y H:i' ): string {
		if ( ! $timestamp ) {
			return '—';
		}
		return function_exists( 'wp_date' ) ? (string) wp_date( $format, $timestamp, self::tz() ) : gmdate( $format, $timestamp );
	}

	/** Local "Y-m-d H:i:s" (for WooCommerce DATETIME columns). */
	public static function local_datetime( int $timestamp ): string {
		return ( new \DateTimeImmutable( '@' . $timestamp ) )->setTimezone( self::tz() )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Previous backfill window ending at $to: [max(floor, to - WINDOW), to].
	 *
	 * @return array{0:int,1:int}
	 */
	public static function window_before( int $to ): array {
		return [ max( self::BACKFILL_FLOOR, $to - self::WINDOW ), $to ];
	}

	/**
	 * Next forward window starting at $from, capped at $now.
	 *
	 * @return array{0:int,1:int}
	 */
	public static function window_after( int $from, int $now ): array {
		return [ $from, min( $from + self::WINDOW, $now ) ];
	}

	/**
	 * Accept int timestamps (or numeric strings) within a sane range.
	 *
	 * @param mixed $value Value.
	 */
	public static function ts( $value ): ?int {
		if ( is_string( $value ) && ctype_digit( $value ) ) {
			$value = (int) $value;
		}
		if ( ! is_int( $value ) || $value < 1 || $value > 4102444800 ) {
			return null;
		}
		return $value;
	}
}
