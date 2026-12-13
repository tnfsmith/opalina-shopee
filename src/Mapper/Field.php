<?php
/**
 * Defensive field readers for API payloads.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Mapper;

use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class Field {

	/**
	 * @param mixed $value Value.
	 */
	public static function str( $value, int $max = 191 ): string {
		if ( is_bool( $value ) ) {
			$value = $value ? '1' : '0';
		}
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = trim( (string) $value );
		if ( function_exists( 'wp_check_invalid_utf8' ) ) {
			$value = wp_check_invalid_utf8( $value, true );
		}
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}

	/**
	 * @param mixed $value Value.
	 */
	public static function int( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) && preg_match( '/^-?\d{1,19}$/D', $value ) ) {
			return (int) $value;
		}
		if ( is_float( $value ) && is_finite( $value ) && floor( $value ) === $value ) {
			return (int) $value;
		}
		return null;
	}

	/**
	 * Positive id (unsigned) or null.
	 *
	 * @param mixed $value Value.
	 */
	public static function id( $value ): ?int {
		$int = self::int( $value );
		return null !== $int && $int > 0 ? $int : null;
	}

	/**
	 * @param mixed $value Value.
	 */
	public static function bool( $value ): int {
		return ( true === $value || 1 === $value || '1' === $value || 'true' === $value ) ? 1 : 0;
	}

	/**
	 * @param mixed $value Value.
	 */
	public static function money( $value ): ?int {
		return Money::minor_or_null( $value );
	}

	/**
	 * @param mixed $value Value.
	 */
	public static function ts( $value ): ?int {
		return Time::ts( $value );
	}

	/**
	 * @param mixed $value Value.
	 */
	public static function json( $value ): string {
		return (string) wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * @param array<int|string,mixed> $data Data.
	 * @param array<int,int|string>   $path Keys.
	 * @return mixed
	 */
	public static function dig( array $data, array $path ) {
		foreach ( $path as $key ) {
			if ( ! is_array( $data ) || ! array_key_exists( $key, $data ) ) {
				return null;
			}
			$data = $data[ $key ];
		}
		return $data;
	}
}
