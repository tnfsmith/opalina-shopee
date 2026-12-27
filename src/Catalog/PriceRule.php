<?php
/**
 * One rule for prices between the two platforms (pure functions): a percentage is added on the way to Shopee, by category
 * of the website, and taken off on the way back, so the same product always ends at the same two prices. A pendant sold
 * with its chain costs the pendant plus the price of a chain on that platform.
 *
 * Only used for what is new: a draft, a variation that is added. The prices of products already on sale are never written.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Stock\WooStock;
use Opalina\ShopeeSync\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class PriceRule {

	const MAX_PERCENT = 100;

	const MAX_CHAIN = 100000000;

	const SALE    = 'sale';
	const REGULAR = 'regular';

	/** @var float */
	private $general;

	/** @var array<int,float> */
	private $rates;

	/** @var array<int,int> */
	private $parents;

	/** @var string */
	private $base;

	/** @var int */
	private $chain;

	/** @var int */
	private $woo_chain;

	/**
	 * @param float            $general   Percent for products without a category of their own rate.
	 * @param array<int,float> $rates     Category of the website => percent.
	 * @param array<int,int>   $parents   Category => its parent, 0 = none.
	 * @param string           $base      sale|regular: which price of the website goes to Shopee.
	 * @param int              $chain     Price of a chain inside a combo on Shopee, 0 = no rule.
	 * @param int              $woo_chain The same on the website.
	 */
	public function __construct( float $general = 0.0, array $rates = [], array $parents = [], string $base = self::SALE, int $chain = 0, int $woo_chain = 0 ) {
		$this->general   = $general;
		$this->rates     = $rates;
		$this->parents   = $parents;
		$this->base      = $base;
		$this->chain     = $chain;
		$this->woo_chain = $woo_chain;
	}

	public static function load( Settings $settings ): self {
		return new self(
			(float) $settings->get( 'shopee_price_percent' ),
			(array) $settings->get( 'shopee_price_categories' ),
			array_map(
				static function ( array $term ): int {
					return $term['parent'];
				},
				WooStandard::terms( 'product_cat' )
			),
			(string) $settings->get( 'shopee_price' ),
			(int) $settings->get( 'shopee_chain_price' ),
			(int) $settings->get( 'woo_chain_price' )
		);
	}

	/**
	 * Percent of a product. A category without a rate follows the category above it. The rate of a category stands in
	 * for the one above it, also when the product is filed under both; categories next to each other give the highest
	 * rate, so that no fee is left uncovered.
	 *
	 * @param int[] $categories Categories of the product.
	 */
	public function percent( array $categories ): float {
		$found = array_filter( array_map( [ $this, 'source' ], $categories ) );
		foreach ( $found as $id ) {
			$found = array_diff( $found, $this->above( $id ) );
		}
		return $found ? max( array_intersect_key( $this->rates, array_flip( $found ) ) ) : $this->general;
	}

	/**
	 * @return int[] The categories above this one, the nearest first.
	 */
	public function above( int $category ): array {
		$out = [];
		$id  = $this->parents[ $category ] ?? 0;
		while ( $id > 0 && $id !== $category && ! in_array( $id, $out, true ) ) {
			$out[] = $id;
			$id    = $this->parents[ $id ] ?? 0;
		}
		return $out;
	}

	/** The category a rate comes from: this one or the nearest above it. 0 = the general rate. */
	public function source( int $category ): int {
		for ( $i = 0; $i < 20 && $category > 0; $i++ ) {
			if ( isset( $this->rates[ $category ] ) ) {
				return $category;
			}
			$category = $this->parents[ $category ] ?? 0;
		}
		return 0;
	}

	public function base(): string {
		return $this->base;
	}

	public function chain(): int {
		return $this->chain;
	}

	/**
	 * The website price this rule starts from.
	 *
	 * @param array{price:?int,regular?:?int} $unit Unit of WooCatalog::products().
	 * @return int In the unit it came in.
	 */
	public function start( array $unit ): int {
		return (int) ( self::REGULAR === $this->base && ! empty( $unit['regular'] ) ? $unit['regular'] : $unit['price'] );
	}

	/**
	 * What has to be added so that the start price is left after Shopee kept its share: 20 % kept needs 25 %.
	 *
	 * @param float $share 0–1 of the selling price.
	 * @return float Percent, one decimal, rounded up.
	 */
	public static function cover( float $share ): float {
		return $share <= 0 ? 0.0 : ( $share >= 0.5 ? (float) self::MAX_PERCENT : ceil( round( 1000 * $share / ( 1 - $share ), 4 ) ) / 10 );
	}

	/** Website price → Shopee price: percent added, rounded up to the next thousand. 0 % changes nothing. */
	public static function up( float $price, float $percent ): int {
		return $percent <= 0 ? (int) round( $price ) : (int) ( ceil( round( $price * ( 100 + $percent ) / 100, 2 ) / 1000 ) * 1000 );
	}

	/** Shopee price → website price: exactly the price up() started from, when that was in whole thousands. */
	public static function down( float $price, float $percent ): int {
		$out = $percent <= 0 ? (int) round( $price ) : (int) ( floor( round( $price * 100 / ( 100 + $percent ), 2 ) / 1000 ) * 1000 );
		return $out > 0 ? $out : (int) round( $price );
	}

	/**
	 * The SKU of the pendant inside a combo: OPL-PF-CIT-4-C42 and -C hold OPL-PF-CIT-4-M, OPL-PC-MSW-5-C4 holds
	 * OPL-PC-MSW-5-M4 (docs/SKU.md).
	 *
	 * @return string '' = not a combo.
	 */
	public static function pendant( string $sku ): string {
		return preg_match( '/^(.+)-C(\d\d?)?$/iD', trim( $sku ), $m ) ? $m[1] . '-M' . ( 1 === strlen( $m[2] ?? '' ) ? $m[2] : '' ) : '';
	}

	/**
	 * What the units of one product should cost on Shopee.
	 *
	 * @param array<int|string,array{sku:string,price:float}> $units   Website prices. price 0 = none.
	 * @param array<string,int>                               $pendants Shopee prices that are known already: SKU key => price.
	 * @return array<int|string,int> The same keys. 0 = no price.
	 */
	public function to_shopee( array $units, float $percent, array $pendants = [] ): array {
		$out = [];
		foreach ( $units as $key => $unit ) {
			$out[ $key ] = $unit['price'] > 0 ? self::up( $unit['price'], $percent ) : 0;
			if ( $out[ $key ] ) {
				$pendants += [ WooStock::key( $unit['sku'] ) => $out[ $key ] ];
			}
		}
		foreach ( $this->chain > 0 ? $units : [] as $key => $unit ) {
			$pendant = $pendants[ WooStock::key( self::pendant( $unit['sku'] ) ) ] ?? 0;
			if ( $pendant && '' !== self::pendant( $unit['sku'] ) ) {
				$out[ $key ] = $pendant + $this->chain;
			}
		}
		return $out;
	}

	/**
	 * What the units of one listing should cost on the website. A combo that costs exactly a pendant and a chain on
	 * Shopee becomes a pendant and a chain of the website; one with a price of its own is only taken down by the percent.
	 *
	 * @param array<int|string,array{sku:string,regular:?int,sale:?int}> $units    Shopee prices.
	 * @param array<string,array{regular:int,sale:?int}>                 $pendants Website prices that are known already: SKU key => prices.
	 * @return array<int|string,array{regular:?int,sale:?int}> The same keys.
	 */
	public function to_woo( array $units, float $percent, array $pendants = [] ): array {
		$out  = [];
		$live = [];
		foreach ( $units as $key => $unit ) {
			$out[ $key ] = [
				'regular' => $unit['regular'] ? self::down( $unit['regular'], $percent ) : null,
				'sale'    => $unit['sale'] ? self::down( $unit['sale'], $percent ) : null,
			];
			$sku         = WooStock::key( $unit['sku'] );
			if ( $unit['regular'] && '' !== $sku && ! isset( $live[ $sku ] ) ) {
				$live[ $sku ] = $unit['regular'];
				$pendants    += [ $sku => $out[ $key ] ];
			}
		}
		foreach ( $this->chain > 0 && $this->woo_chain > 0 ? $units : [] as $key => $unit ) {
			$sku = self::pendant( $unit['sku'] );
			$sku = '' === $sku ? '' : WooStock::key( $sku );
			if ( '' === $sku || ! isset( $live[ $sku ] ) || $unit['regular'] !== $live[ $sku ] + $this->chain ) {
				continue;
			}
			$out[ $key ] = [
				'regular' => $pendants[ $sku ]['regular'] + $this->woo_chain,
				'sale'    => $pendants[ $sku ]['sale'] ? $pendants[ $sku ]['sale'] + $this->woo_chain : null,
			];
		}
		foreach ( $out as $key => $price ) {
			if ( $price['sale'] && $price['sale'] >= (int) $price['regular'] ) {
				$out[ $key ]['sale'] = null; // Làm tròn xong có thể bằng nhau.
			}
		}
		return $out;
	}

	/**
	 * A percent somebody typed: "33,3" or "33.3".
	 *
	 * @param mixed $value Field.
	 * @return float|null null = left empty or not a number.
	 */
	public static function clean( $value ): ?float {
		$text = is_scalar( $value ) ? str_replace( [ ',', '%', ' ' ], [ '.', '', '' ], (string) $value ) : '';
		return is_numeric( $text ) ? round( max( 0.0, min( (float) self::MAX_PERCENT, (float) $text ) ), 1 ) : null;
	}

	public static function is_percent( string $text ): bool {
		$text = str_replace( [ ',', '%', ' ' ], [ '.', '', '' ], $text );
		return is_numeric( $text ) && (float) $text >= 0 && (float) $text <= self::MAX_PERCENT;
	}

	/** "33,3" for a page. */
	public static function text( float $percent ): string {
		return str_replace( '.', ',', (string) round( $percent, 1 ) );
	}
}
