<?php
/**
 * How the prices of what is on sale on both platforms stand next to the rule of PriceRule (pure functions). Only tells:
 * the plugin never writes the price of a product that is on sale.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Stock\WooStock;

defined( 'ABSPATH' ) || exit;

final class PriceCheck {

	const LOW  = 'low';
	const HIGH = 'high';
	const OK   = 'ok';

	const STATES = [
		self::LOW  => 'Shopee thấp hơn tiêu chuẩn',
		self::HIGH => 'Shopee cao hơn tiêu chuẩn',
		self::OK   => 'Đúng tiêu chuẩn',
	];

	/** Lệch tới mức này là do làm tròn nghìn đồng. */
	const NEAR = 1000;

	public static function near( int $diff ): bool {
		return abs( $diff ) <= self::NEAR;
	}

	/**
	 * A rule that starts from the regular price of the website is about the price Shopee crosses out: what a promotion
	 * takes off is no part of it. One that starts from the price on the website now is about what buyers pay.
	 *
	 * @param array<int,array{0:array<string,mixed>,1:array<string,mixed>,2:array<string,mixed>}> $pairs Shopee unit, the
	 *        Woo unit with the same SKU, its Woo product; all of one listing.
	 * @return array<int,array{sku:string,name:string,product:int,percent:float,web:int,want:int,now:int,list:int,have:int,diff:int,gap:?float,state:string,agreed:bool}>
	 *         In whole đồng: web = website price the rule starts from, want = what Shopee should ask for it, now = what
	 *         buyers pay on Shopee, list = its price before discounts, have = the one of these two the rule is about.
	 *         gap = percent have is above the website, a chain added to a pendant left out. agreed = the list price
	 *         follows the rule, discounts aside.
	 */
	public static function pairs( array $pairs, PriceRule $rule ): array {
		$pendants = [];
		foreach ( $pairs as [ $unit, $woo ] ) {
			if ( null !== $unit['price'] && null !== $woo['price'] ) {
				$pendants += [ WooStock::key( $unit['sku'] ) => [ self::whole( $unit['price'] ), $woo ] ];
			}
		}
		$regular = PriceRule::REGULAR === $rule->base();
		$out     = [];
		foreach ( $pairs as [ $unit, $woo, $product ] ) {
			if ( null === $unit['price'] || null === $woo['price'] ) {
				continue;
			}
			$percent = $rule->percent( $product['categories'] ?? [] );
			$list    = self::whole( $unit['price'] );
			$now     = self::whole( $unit['now'] ?? $unit['price'] );
			$extra   = 0;
			$from    = $woo;
			$pendant = $pendants[ WooStock::key( PriceRule::pendant( $unit['sku'] ) ) ] ?? null;
			if ( $pendant && $rule->chain() && $list === $pendant[0] + $rule->chain() ) {
				[ , $from ] = $pendant; // Combo đang bán đúng bằng mặt dây cộng dây: so theo cách đó.
				$extra      = $rule->chain();
			}
			$start = self::whole( $rule->start( $from ) );
			$want  = PriceRule::up( $start, $percent ) + $extra;
			$full  = PriceRule::up( self::whole( $from['regular'] ?? $from['price'] ), $percent ) + $extra;
			$have  = $regular ? $list : $now;
			$diff  = $have - $want;
			$out[] = [
				'sku'     => (string) $unit['sku'],
				'name'    => (string) $unit['name'],
				'product' => (int) $product['id'],
				'percent' => $percent,
				'web'     => self::whole( $rule->start( $woo ) ),
				'want'    => $want,
				'now'     => $now,
				'list'    => $list,
				'have'    => $have,
				'diff'    => $diff,
				'gap'     => $start > 0 ? round( 100 * ( $have - $extra ) / $start - 100, 1 ) : null,
				'state'   => self::near( $diff ) ? self::OK : ( $diff < 0 ? self::LOW : self::HIGH ),
				'agreed'  => self::near( $diff ) || ( ! $regular && ( self::near( $list - $want ) || self::near( $list - $full ) ) ),
			];
		}
		return $out;
	}

	private static function whole( int $minor ): int {
		return intdiv( $minor, 100 );
	}

	/**
	 * Every unit on sale on both platforms once, those furthest below the rule first.
	 *
	 * @param array<int,array<string,mixed>> $rows Matcher::rows().
	 * @return array<int,array<string,mixed>> pairs() with item.
	 */
	public static function table( array $rows ): array {
		$out = [];
		foreach ( $rows as $row ) {
			foreach ( $row['prices'] as $price ) {
				$out[] = $price + [ 'item' => $row['item'] ];
			}
		}
		usort(
			$out,
			static function ( array $a, array $b ): int {
				return [ $a['diff'], $a['sku'] ] <=> [ $b['diff'], $b['sku'] ];
			}
		);
		return $out;
	}
}
