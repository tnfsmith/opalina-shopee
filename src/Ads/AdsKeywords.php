<?php
/**
 * What people type on Shopee to find a product like ours, as Shopee tells it: how often each phrase was searched in the
 * last 30 days, how well the listing answers it, and what a click costs (pure functions).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Catalog\Text;

defined( 'ABSPATH' ) || exit;

final class AdsKeywords {

	const KEEP = 10;

	/** Số từ khóa nhiều nhất nêu ra là thiếu trong tên. */
	const MISSING = 5;

	/**
	 * The phrases searched most.
	 *
	 * @param mixed $rows suggested_keywords of the API.
	 * @return array<int,array{word:string,searches:int,quality:int,bid:int}>
	 */
	public static function read( $rows ): array {
		$out = [];
		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$word = is_array( $row ) && is_scalar( $row['keyword'] ?? null ) ? trim( (string) $row['keyword'] ) : '';
			if ( '' === $word ) {
				continue;
			}
			$out[] = [
				'word'     => mb_substr( $word, 0, 80 ),
				'searches' => max( 0, (int) ( $row['search_volume'] ?? 0 ) ),
				'quality'  => max( 0, (int) ( $row['quality_score'] ?? 0 ) ),
				'bid'      => max( 0, (int) round( (float) ( $row['suggested_bid'] ?? 0 ) ) ),
			];
		}
		usort(
			$out,
			static function ( array $a, array $b ): int {
				return $b['searches'] <=> $a['searches'];
			}
		);
		return array_slice( $out, 0, self::KEEP );
	}

	/**
	 * For the dossier: the phrases, and those the title does not hold.
	 *
	 * @param array<int,array<string,mixed>> $words read().
	 * @param string                         $title Name of the listing.
	 * @return array<string,mixed> keywords, not_in_title; [] = Shopee has none.
	 */
	public static function section( array $words, string $title ): array {
		if ( ! $words ) {
			return [];
		}
		$title   = ' ' . Text::fold( $title ) . ' ';
		$missing = [];
		foreach ( $words as $row ) {
			foreach ( preg_split( '/\s+/u', Text::fold( (string) $row['word'] ) ) as $part ) {
				if ( '' !== $part && false === strpos( $title, ' ' . $part . ' ' ) ) {
					if ( count( $missing ) < self::MISSING && (int) $row['searches'] > 0 ) {
						$missing[] = (string) $row['word'];
					}
					break;
				}
			}
		}
		return [ 'keywords' => array_values( $words ) ] + ( $missing ? [ 'not_in_title' => $missing ] : [] );
	}
}
