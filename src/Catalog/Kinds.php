<?php
/**
 * Which stones and colours a listing sells (pure functions). One listing on Shopee may sell six stones while the website
 * has a product for each: as long as the variations are not linked, its pictures are not those of the one product.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Stock\WooStock;

defined( 'ABSPATH' ) || exit;

final class Kinds {

	/** Đá gọi theo tên: màu ghi kèm không nói thêm gì. */
	const STONES = [
		'Amethyst'       => 'amethyst|thạch anh tím',
		'Citrine'        => 'citrine|thạch anh vàng',
		'thạch anh hồng' => 'thạch anh hồng',
		'Garnet'         => 'garnet|ngọc hồng lựu',
		'Topaz'          => 'topaz',
		'Peridot'        => 'peridot',
		'Ruby'           => 'ruby',
		'Sapphire'       => 'sapphire',
		'Emerald'        => 'emerald|ngọc lục bảo',
	];

	/** Moissanite, ngọc trai thì phân biệt bằng màu. */
	const COLOURS = [
		'xanh lá'    => 'xanh lá|xanh lục',
		'xanh dương' => 'xanh dương|xanh biển|xanh da trời',
		'trắng'      => 'trắng',
		'đỏ'         => 'đỏ',
		'tím'        => 'tím',
		'hồng'       => 'hồng',
		'đen'        => 'đen',
		'vàng'       => 'vàng',
	];

	/** Lớp xi, tuổi vàng: là màu của bạc, không phải của đá. */
	const PLATING = '/(?<!\p{L})(?:(?:xi|mạ|bọc|vỏ)\s+(?:vàng(?:\s+(?:hồng|trắng))?|bạch kim|trắng)|vàng(?:\s+(?:hồng|trắng))?\s*\d+\s*k)(?!\p{L})/u';

	/**
	 * @return array{stones:string[],colours:string[]}
	 */
	public static function of( string $text ): array {
		$text = (string) preg_replace( self::PLATING, ' ', mb_strtolower( $text ) );
		$out  = [];
		foreach ( [
			'stones'  => self::STONES,
			'colours' => self::COLOURS,
		] as $sort => $words ) {
			$out[ $sort ] = [];
			foreach ( $words as $kind => $pattern ) {
				$text = (string) preg_replace( '/(?<!\p{L})(?:' . $pattern . ')(?!\p{L})/u', ' ', $text, -1, $count ); // Bỏ chữ đã nhận ra: "thạch anh tím" không phải là màu tím.
				if ( $count ) {
					$out[ $sort ][] = $kind;
				}
			}
		}
		return $out;
	}

	/** Do two names clearly speak of different stones or colours? Silent whenever one of them does not say. */
	public static function apart( string $one, string $other ): bool {
		$a    = self::of( $one );
		$b    = self::of( $other );
		$sort = $a['stones'] ? 'stones' : 'colours';
		return $a[ $sort ] && ( $b[ $sort ] || ( 'stones' === $sort && $b['colours'] ) ) && ! array_intersect( $a[ $sort ], $b[ $sort ] );
	}

	/**
	 * Stones or colours the listing sells and the linked products of the website do not have. A
	 * variation whose SKU is linked is there, whatever it is called. Silent whenever the names do not say enough.
	 *
	 * @param array<int,array<string,mixed>> $units    Units of the Shopee item, with name and sku.
	 * @param array<int,array<string,mixed>> $products WooCatalog::products() that are linked to it.
	 * @return string[]
	 */
	public static function missing( array $units, array $products ): array {
		$there = [
			'stones'  => [],
			'colours' => [],
		];
		$skus  = [];
		foreach ( $products as $product ) {
			$skus  = array_merge( $skus, array_column( $product['units'], 'sku' ) );
			$found = self::of( implode( ' , ', array_merge( [ $product['name'] ], array_column( $product['units'], 'name' ) ) ) );
			$there = [
				'stones'  => array_merge( $there['stones'], $found['stones'] ),
				'colours' => array_merge( $there['colours'], $found['colours'] ),
			];
		}
		$skus = array_flip( Text::filled( array_map( [ WooStock::class, 'key' ], $skus ) ) );
		$sold = [];
		$gone = [];
		foreach ( $units as $unit ) {
			$found = self::of( (string) $unit['name'] );
			$sort  = $found['stones'] ? 'stones' : 'colours';
			$sold  = array_merge( $sold, $found[ $sort ] );
			$known = $there[ $sort ] || ( 'stones' === $sort && $there['colours'] ); // "Moissanite xanh lá" chỉ ghi màu, nhưng rõ ràng không phải Garnet.
			if ( $known && ! isset( $skus[ WooStock::key( (string) $unit['sku'] ) ] ) && ! array_intersect( $found[ $sort ], $there[ $sort ] ) ) {
				$gone = array_merge( $gone, $found[ $sort ] );
			}
		}
		return count( array_unique( $sold ) ) > 1 ? array_values( array_unique( $gone ) ) : [];
	}
}
