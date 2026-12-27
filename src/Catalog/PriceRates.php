<?php
/**
 * What the owner needs to choose a rate for each category (pure function): how far the prices on Shopee are above the
 * website now, and which share of the selling price Shopee keeps. Only numbers to look at, no rate is set by them.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

defined( 'ABSPATH' ) || exit;

final class PriceRates {

	/** Ít hơn từng này lượt bán thì chưa đủ để nói Shopee giữ lại bao nhiêu. */
	const MIN_SOLD = 10;

	/**
	 * @param array<int,array<string,mixed>>                          $rows     Matcher::rows().
	 * @param array<int,array<string,mixed>>                          $products WooCatalog::products().
	 * @param array<int,array{sold:int,revenue:int,received:int}> $received Queries::received_by_item().
	 * @return array<int,array{units:int,gap:?float,sold:int,kept:?float,cover:?float}> Category => facts of its products
	 *         and of those in the categories under it; 0 = the whole shop. units = variations on sale on both platforms,
	 *         gap = the percent in the middle of them, kept = share (0–1) Shopee keeps, cover = the rate that makes up for it.
	 */
	public static function facts( array $rows, array $products, PriceRule $rule, array $received ): array {
		$gaps = [];
		$sums = [];
		foreach ( $rows as $row ) {
			if ( ! $row['item'] || ! $row['products'] ) {
				continue;
			}
			$shelves = [];
			foreach ( $row['products'] as $id ) {
				$shelves += self::shelves( $products[ $id ]['categories'] ?? [], $rule );
			}
			$sum = $received[ $row['item']['id'] ] ?? null;
			foreach ( $sum ? $shelves : [] as $category => $yes ) {
				foreach ( $sum as $key => $value ) {
					$sums[ $category ][ $key ] = ( $sums[ $category ][ $key ] ?? 0 ) + $value;
				}
			}
			foreach ( $row['prices'] as $price ) {
				if ( null !== $price['gap'] ) {
					foreach ( self::shelves( $products[ $price['product'] ]['categories'] ?? [], $rule ) as $category => $yes ) {
						$gaps[ $category ][] = $price['gap'];
					}
				}
			}
		}
		$out = [];
		foreach ( array_keys( $gaps + $sums ) as $category ) {
			$sum              = $sums[ $category ] ?? null;
			$kept             = $sum && $sum['sold'] >= self::MIN_SOLD && $sum['revenue'] > 0 ? max( 0.0, 1 - $sum['received'] / $sum['revenue'] ) : null;
			$out[ $category ] = [
				'units' => count( $gaps[ $category ] ?? [] ),
				'gap'   => self::middle( $gaps[ $category ] ?? [] ),
				'sold'  => $sum['sold'] ?? 0,
				'kept'  => $kept,
				'cover' => null === $kept ? null : PriceRule::cover( $kept ),
			];
		}
		return $out;
	}

	/**
	 * @param int[] $categories Categories of a product.
	 * @return array<int,bool> These, everything above them, and 0.
	 */
	private static function shelves( array $categories, PriceRule $rule ): array {
		$out = [ 0 => true ];
		foreach ( $categories as $id ) {
			$out += [ $id => true ] + array_fill_keys( $rule->above( $id ), true );
		}
		return $out;
	}

	/**
	 * @param float[] $list Numbers.
	 */
	private static function middle( array $list ): ?float {
		if ( ! $list ) {
			return null;
		}
		sort( $list );
		return $list[ intdiv( count( $list ) - 1, 2 ) ];
	}
}
