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
	 * Products worth being chosen, when the owner has not chosen yet (pure): those that sell the most and can be sold at a
	 * profit. The score only settles a tie: it is about running ads today, and a flagship may need its page put right first.
	 *
	 * @param array<int,array<string,mixed>> $products Section "products" of AdsDossier.
	 * @return int[]
	 */
	public static function ideas( array $products, int $count = 3 ): array {
		$sold = [];
		foreach ( $products as $id => $product ) {
			$never = 'skip' === ( $product['plan']['can'] ?? '' ) || ! empty( $product['loses_without_ads'] ) || ( isset( $product['stock'] ) && $product['stock'] < 1 );
			if ( ! $never && (int) ( $product['sold_90'] ?? 0 ) > 0 ) {
				$sold[ $id ] = [ (int) $product['sold_90'], (int) ( $product['fit']['score'] ?? 0 ) ];
			}
		}
		arsort( $sold );
		return array_slice( array_keys( $sold ), 0, $count );
	}
}
