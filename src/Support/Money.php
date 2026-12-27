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
	 * A number the Vietnamese way, whatever the language of the user: "1.234.567" and "4,25". Text that is kept, such as
	 * the reasons of an advice, reads the same for everyone.
	 *
	 * @param int|float $value    Number.
	 * @param int|null  $decimals null = two places for a fraction, none for a whole number.
	 */
	public static function number( $value, ?int $decimals = null ): string {
		$value = (float) $value;
		if ( null === $decimals ) {
			$decimals = floor( $value ) !== $value ? 2 : 0;
		}
		$text = number_format( $value, max( 0, $decimals ), ',', '.' );
		return '-0' === $text ? '0' : $text;
	}

	/** Size of a file the Vietnamese way: "1,3 MB", "9 KB". Reads the same in the log and on the pages. */
	public static function bytes( int $bytes ): string {
		$units = [ 'B', 'KB', 'MB', 'GB', 'TB' ];
		$value = (float) max( 0, $bytes );
		$last  = count( $units ) - 1;
		for ( $i = 0; $value >= 1024 && $i < $last; $i++ ) {
			$value /= 1024;
		}
		$value = round( $value, 1 );
		return self::number( $value, floor( $value ) === $value ? 0 : 1 ) . ' ' . $units[ $i ];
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
