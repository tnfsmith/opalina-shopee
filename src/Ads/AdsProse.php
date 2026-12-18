<?php
/**
 * Makes what the AI writes read like a person wrote it (pure functions): money with dots, dates as 24/12/2026, names
 * instead of campaign and product numbers, plain words instead of the keys of the data.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Support\Money;

defined( 'ABSPATH' ) || exit;

final class AdsProse {

	/** Tên dài hơn chừng này ký tự thì cắt bớt. */
	const NAME_WIDTH = 60;

	/**
	 * @param array<int|string,string> $names Campaign and product id => name.
	 */
	public static function tidy( string $text, array $names = [] ): string {
		if ( '' === $text ) {
			return '';
		}
		// 2026-12-24 → 24/12/2026, cả khi có giờ đi kèm.
		$text = (string) preg_replace( '/(?<![\d\/-])(20\d{2})-(\d{2})-(\d{2})(?![\d-])/u', '$3/$2/$1', $text );
		// Số chiến dịch, số sản phẩm → tên. Đã có tên trong ngoặc ngay sau thì giữ nguyên.
		if ( $names ) {
			$text = (string) preg_replace_callback(
				'/(?<![\w.,])(\d{6,})(?![\w.,])(\s*\()?/u',
				static function ( array $m ) use ( $names ): string {
					if ( ! empty( $m[2] ) || ! isset( $names[ $m[1] ] ) || '' === $names[ $m[1] ] ) {
						return $m[0];
					}
					return '“' . mb_strimwidth( $names[ $m[1] ], 0, self::NAME_WIDTH, '…' ) . '”';
				},
				$text
			);
		}
		// 11690005 đồng → 11.690.005 đồng. Chỉ số đứng trước đơn vị tiền, để không đụng mã đơn hay năm.
		$text = (string) preg_replace_callback(
			'/(?<![\w.,])(\d{4,})(?:([.,])(\d{1,2}))?(?=\s?(?:₫|đồng|đ(?!\p{L})|VND|VNĐ|vnđ))/u',
			static function ( array $m ): string {
				return Money::number( (int) $m[1] );
			},
			$text
		);
		// kept_share → phần tiền đơn không bị hủy.
		return (string) preg_replace_callback(
			'/(?<![\w.])([a-z][a-z0-9]*(?:_[a-z0-9]+)+)(?![\w])/',
			static function ( array $m ): string {
				$name = AdsEvidence::NAMES[ $m[1] ][0] ?? AdsEvidence::PLACES[ $m[1] ] ?? null;
				if ( null === $name || preg_match( '/^\p{Lu}{2}/u', $name ) ) {
					return $name ?? $m[0]; // "ROAS…" giữ chữ hoa.
				}
				return mb_strtolower( mb_substr( $name, 0, 1 ) ) . mb_substr( $name, 1 );
			},
			$text
		);
	}

	/**
	 * Names of the campaigns and products in a dossier.
	 *
	 * @param array<string,mixed> $dossier AdsDossier::build().
	 * @return array<int|string,string>
	 */
	public static function names( array $dossier ): array {
		$out = [];
		foreach ( [ 'products', 'campaigns' ] as $part ) {
			foreach ( (array) ( $dossier[ $part ] ?? [] ) as $id => $row ) {
				if ( is_array( $row ) && isset( $row['name'] ) && '' !== (string) $row['name'] ) {
					$out[ (string) $id ] = (string) $row['name'];
				}
			}
		}
		return $out;
	}
}
