<?php
/**
 * How this website names its SKUs, learned from its own products (pure functions): "OPL-RG-GAR-7-S8" is prefix, kind,
 * stone, size, option. Used to show the AI what exists, to judge what it proposes, and to name an option the way the
 * website already does.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

defined( 'ABSPATH' ) || exit;

final class SkuGuide {

	const MAX_PRODUCTS = 300;

	/** @var array<int,array<string,mixed>> */
	private $products;

	/** @var string First part shared by the website's SKUs, '' = no common style. */
	private $prefix;

	/**
	 * @param array<int,array<string,mixed>> $products WooCatalog::products().
	 */
	public function __construct( array $products ) {
		$this->products = $products;
		$first          = [];
		foreach ( $products as $product ) {
			$part = strtoupper( (string) strtok( $product['sku'], '-' ) );
			if ( false !== strpos( $product['sku'], '-' ) && '' !== $part ) {
				$first[ $part ] = ( $first[ $part ] ?? 0 ) + 1;
			}
		}
		arsort( $first );
		$best         = (string) key( $first );
		$this->prefix = $first && reset( $first ) >= 2 && 2 * reset( $first ) > array_sum( $first ) ? $best : '';
	}

	/** Upper case, no accents, only letters, digits and dashes. */
	public static function clean( string $sku ): string {
		return substr( strtoupper( str_replace( ' ', '-', Text::fold( str_replace( '-', ' ', $sku ) ) ) ), 0, SkuMerge::MAX_SKU );
	}

	/** Written the way the website writes its SKUs? */
	public function fits( string $sku ): bool {
		$pattern = '' !== $this->prefix ? '/^' . preg_quote( $this->prefix, '/' ) . '(?:-[A-Z0-9]{1,10}){2,5}$/D' : '/^[A-Z0-9]{1,10}(?:-[A-Z0-9]{1,10}){1,5}$/D';
		return 1 === preg_match( $pattern, $sku );
	}

	/**
	 * Endings the website uses for its options.
	 *
	 * @return array<string,string> Text::fold( option ) => ending, such as "size 8" => "S8".
	 */
	public function endings(): array {
		$seen = [];
		foreach ( $this->products as $product ) {
			if ( ! $product['variable'] || '' === $product['sku'] ) {
				continue;
			}
			foreach ( $product['units'] as $unit ) {
				$option = Text::fold( $unit['name'] );
				if ( '' !== $option && 0 === strpos( $unit['sku'], $product['sku'] . '-' ) ) {
					$ending                     = substr( $unit['sku'], strlen( $product['sku'] ) + 1 );
					$seen[ $option ][ $ending ] = ( $seen[ $option ][ $ending ] ?? 0 ) + 1;
				}
			}
		}
		$out = [];
		foreach ( $seen as $option => $endings ) {
			arsort( $endings );
			$out[ (string) $option ] = (string) key( $endings );
		}
		return $out;
	}

	/** The SKUs in use, as the AI gets them. */
	public function table(): string {
		$lines = [];
		$names = [];
		foreach ( array_slice( $this->products, 0, self::MAX_PRODUCTS ) as $product ) {
			if ( '' !== $product['sku'] ) {
				$lines[] = $product['sku'] . ' = ' . $product['name'];
			}
			foreach ( $product['variable'] ? $product['units'] : [] as $unit ) {
				$names[ Text::fold( $unit['name'] ) ] = $unit['name'];
			}
		}
		sort( $lines );
		$endings = [];
		foreach ( $this->endings() as $option => $ending ) {
			$endings[] = '-' . $ending . ' = ' . ( $names[ $option ] ?? $option );
		}
		return implode( "\n", $lines ) . ( $endings ? "\nĐuôi phân loại đang dùng: " . implode( '; ', $endings ) : '' );
	}

	/**
	 * Put proposed SKUs into a draft. A SKU from Shopee that already follows the website's style is kept; the proposal is
	 * then only shown beside it.
	 *
	 * @param array<string,mixed> $data  WooDraft data.
	 * @param string              $sku   Proposed SKU of the product.
	 * @param array<int,string>   $units Position of the unit (from 0) => proposed SKU.
	 * @return array<string,mixed>
	 */
	public function apply( array $data, string $sku, array $units ): array {
		$sku   = self::clean( $sku );
		$times = array_count_values( array_column( $data['units'], 'sku' ) );
		if ( ! $data['tiers'] ) {
			$units = [ 0 => $sku ];
		} elseif ( $this->fits( $sku ) ) {
			$data['ai_sku'] = $sku;
			if ( ! $this->fits( $data['sku'] ) ) {
				$data['sku'] = $sku;
			}
		}
		foreach ( $data['units'] as $i => $unit ) {
			$proposed = self::clean( $units[ $i ] ?? '' );
			if ( ! $this->fits( $proposed ) ) {
				continue;
			}
			$data['units'][ $i ]['ai_sku'] = $proposed;
			if ( '' === $unit['shopee_sku'] || ! $this->fits( $unit['sku'] ) || $times[ $unit['sku'] ] > 1 ) {
				$data['units'][ $i ]['sku'] = $proposed;
			}
		}
		if ( ! $data['tiers'] ) {
			$data['sku'] = $data['units'][0]['sku'];
		}
		return $data;
	}
}
