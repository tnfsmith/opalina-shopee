<?php
/**
 * How many pictures and characters a listing may have. The owner declares it for a normal shop and for a Mall shop;
 * Shopee may allow less in one category, and the smaller number counts, so nothing too long or too much is ever sent.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class ShopLimits {

	const KINDS = [
		'mall'   => 'Shopee Mall',
		'normal' => 'Shop thường',
	];

	/** Mức khai báo sẵn. */
	const DEFAULTS = [
		'mall'   => [
			'images'      => 9,
			'description' => 5000,
		],
		'normal' => [
			'images'      => 9,
			'description' => 3000,
		],
	];

	/** Khoảng được phép khai báo. */
	const RANGE = [
		'images'      => [ 1, 20 ],
		'description' => [ 500, 20000 ],
	];

	/** Số Shopee trả cho từng ngành hàng, nhớ một ngày. */
	const CACHE = 'opl_shopee_limits';

	/** @param mixed $value Raw value. */
	public static function kind( $value ): string {
		return is_string( $value ) && isset( self::KINDS[ $value ] ) ? $value : 'mall';
	}

	/**
	 * @param mixed  $value Raw value.
	 * @param string $what  images|description.
	 */
	public static function number( $value, string $kind, string $what ): int {
		$number = is_numeric( $value ) ? (int) $value : 0;
		return $number > 0 ? max( self::RANGE[ $what ][0], min( self::RANGE[ $what ][1], $number ) ) : self::DEFAULTS[ $kind ][ $what ];
	}

	/**
	 * What the owner declared for the kind of shop this is.
	 *
	 * @return array{images:int,description:int}
	 */
	public static function declared( Settings $settings ): array {
		$kind = (string) $settings->get( 'shop_kind' );
		return [
			'images'      => (int) $settings->get( $kind . '_images' ),
			'description' => (int) $settings->get( $kind . '_description' ),
		];
	}

	/**
	 * @param array<string,mixed>               $limit    get_item_limit, [] = Shopee said nothing.
	 * @param array{images:int,description:int} $declared declared().
	 * @return array<string,mixed> The same with the smaller of both numbers.
	 */
	public static function cap( array $limit, array $declared ): array {
		foreach ( [
			'images'      => 'item_image_count_limit',
			'description' => 'item_description_length_limit',
		] as $what => $key ) {
			$given         = is_array( $limit[ $key ] ?? null ) ? $limit[ $key ] : [];
			$most          = (int) ( $given['max_limit'] ?? 0 );
			$limit[ $key ] = [ 'max_limit' => $most > 0 ? min( $most, $declared[ $what ] ) : $declared[ $what ] ] + $given;
		}
		return $limit;
	}

	/**
	 * @param array<string,mixed> $limit get_item_limit of this category.
	 */
	public static function remember( int $category_id, array $limit ): void {
		$known = get_transient( self::CACHE );
		$known = is_array( $known ) ? $known : [];
		$most  = (int) ( $limit['item_image_count_limit']['max_limit'] ?? 0 );
		if ( $category_id && ( $known[ $category_id ] ?? -1 ) !== $most ) {
			$known[ $category_id ] = $most;
			set_transient( self::CACHE, $known, DAY_IN_SECONDS );
		}
	}

	/** Most pictures of a listing in this category, as far as Shopee told us. */
	public static function images( Settings $settings, int $category_id ): int {
		$known = get_transient( self::CACHE );
		$most  = is_array( $known ) ? (int) ( $known[ $category_id ] ?? 0 ) : 0;
		$ours  = self::declared( $settings )['images'];
		return $most > 0 ? min( $most, $ours ) : $ours;
	}
}
