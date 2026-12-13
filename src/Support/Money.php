<?php
/**
 * Money helpers. Amounts are stored as integers in minor units (x100) so that
 * sums are exact; VND has no decimals but other currencies may.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Support;

defined( 'ABSPATH' ) || exit;

final class Money {

	/** Largest absolute amount accepted (in major units). */
	const MAX_MAJOR = 900000000000000;

	/**
	 * Convert an amount from the Shopee API into minor units.
	 *
	 * @param mixed $value int|float|numeric-string|null.
	 * @throws \InvalidArgumentException When the value is not a valid amount.
	 */
	public static function minor( $value ): ?int {
		if ( null === $value || '' === $value ) {
			return null;
		}
		if ( is_bool( $value ) ) {
			throw new \InvalidArgumentException( 'Số tiền không hợp lệ.' );
		}
		if ( is_int( $value ) ) {
			if ( abs( $value ) > self::MAX_MAJOR ) {
				throw new \InvalidArgumentException( 'Số tiền vượt giới hạn.' );
			}
			return $value * 100;
		}
		if ( is_float( $value ) ) {
			if ( ! is_finite( $value ) || abs( $value ) > self::MAX_MAJOR ) {
				throw new \InvalidArgumentException( 'Số tiền không hợp lệ.' );
			}
			return (int) round( $value * 100 );
		}
		if ( is_string( $value ) ) {
			$value = trim( $value );
			if ( ! preg_match( '/^(-)?(\d{1,15})(?:\.(\d+))?$/D', $value, $m ) ) {
				throw new \InvalidArgumentException( 'Số tiền không hợp lệ.' );
			}
			$decimals = isset( $m[3] ) ? $m[3] : '';
			$cents    = (int) substr( str_pad( $decimals, 2, '0' ), 0, 2 );
			$minor    = (int) $m[2] * 100 + $cents;
			// Làm tròn half-up theo chữ số thập phân thứ ba.
			if ( strlen( $decimals ) > 2 && (int) $decimals[2] >= 5 ) {
				++$minor;
			}
			return '-' === $m[1] ? -$minor : $minor;
		}
		throw new \InvalidArgumentException( 'Số tiền không hợp lệ.' );
	}

	/**
	 * Like minor() but returns null instead of throwing.
	 *
	 * @param mixed $value Value.
	 */
	public static function minor_or_null( $value ): ?int {
		try {
			return self::minor( $value );
		} catch ( \InvalidArgumentException $e ) {
			return null;
		}
	}

	/** Currencies shown without decimals. */
	const ZERO_DECIMAL = [ 'VND', 'IDR', 'TWD', 'JPY', 'KRW', 'CLP', 'COP' ];

	/**
	 * Plain-text formatted amount (not escaped).
	 */
	public static function format( ?int $minor, string $currency = 'VND' ): string {
		if ( null === $minor ) {
			return '—';
		}
		$currency = strtoupper( $currency ? $currency : 'VND' );
		$negative = $minor < 0;
		$abs      = abs( $minor );
		if ( in_array( $currency, self::ZERO_DECIMAL, true ) ) {
			$text = number_format( (float) round( $abs / 100 ), 0, ',', '.' );
		} else {
			$text = number_format( intdiv( $abs, 100 ), 0, ',', '.' ) . ',' . str_pad( (string) ( $abs % 100 ), 2, '0', STR_PAD_LEFT );
		}
		$symbol = 'VND' === $currency ? '₫' : $currency;
		return ( $negative ? '-' : '' ) . $text . ' ' . $symbol;
	}

	/**
	 * Major-unit number for exports / REST (float with at most 2 decimals).
	 */
	public static function major( ?int $minor ) {
		if ( null === $minor ) {
			return null;
		}
		return 0 === $minor % 100 ? intdiv( $minor, 100 ) : round( $minor / 100, 2 );
	}
}
