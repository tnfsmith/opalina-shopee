<?php
/**
 * The products the owner has chosen to push: they are looked at first in the market search, in the questions to Shopee
 * and by the AI, which must say something about each of them.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

defined( 'ABSPATH' ) || exit;

final class AdsFocus {

	const OPTION = 'opl_shopee_ads_focus_';

	/** Nhiều hơn thì không còn là chủ lực. */
	const MAX = 8;

	/**
	 * @return int[] Item ids in the order the owner chose them.
	 */
	public static function ids( int $shop_id ): array {
		return self::clean( get_option( self::OPTION . $shop_id, [] ) );
	}

	/**
	 * @param mixed $ids Item ids.
	 * @return int[] What is kept.
	 */
	public static function save( int $shop_id, $ids ): array {
		$ids = self::clean( $ids );
		update_option( self::OPTION . $shop_id, $ids, false );
		return $ids;
	}

	/**
	 * @param mixed $ids Item ids.
	 * @return int[] At most MAX, each once (pure).
	 */
	public static function clean( $ids ): array {
		$out = [];
		foreach ( is_array( $ids ) ? $ids : [] as $id ) {
			$id = is_numeric( $id ) ? (int) $id : 0;
			if ( $id > 0 && ! in_array( $id, $out, true ) && count( $out ) < self::MAX ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * Products worth being chosen, when the owner has not chosen yet (pure): those the numbers allow to run or that run
	 * already, best score first.
	 *
	 * @param array<int,array<string,mixed>> $products Section "products" of AdsDossier.
	 * @return int[]
	 */
	public static function ideas( array $products, int $count = 3 ): array {
		$scores = [];
		foreach ( $products as $id => $product ) {
			if ( in_array( $product['plan']['can'] ?? '', [ 'run', 'running', 'fix', 'paused' ], true ) && (int) ( $product['sold_90'] ?? 0 ) > 0 ) {
				$scores[ $id ] = (int) ( $product['fit']['score'] ?? 0 );
			}
		}
		arsort( $scores );
		return array_slice( array_keys( $scores ), 0, $count );
	}
}
