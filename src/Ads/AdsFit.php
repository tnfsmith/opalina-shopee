<?php
/**
 * Is a product worth advertising? A score out of 100 from fixed rules, with the reasons (pure functions). It orders the
 * list; it does not decide.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

defined( 'ABSPATH' ) || exit;

final class AdsFit {

	/** ROAS hòa vốn cao hơn mức cao nhất Shopee gợi ý quá chừng này lần thì chạy thế nào cũng lỗ. */
	const TOO_HIGH = 1.25;

	/**
	 * @param array<string,mixed> $product One product of AdsDossier.
	 * @return array{score:int,for:string[],against:string[]}
	 */
	public static function score( array $product ): array {
		if ( false === ( $product['on_sale'] ?? true ) || ( isset( $product['stock'] ) && $product['stock'] < 1 ) ) {
			return [
				'score'   => 0,
				'for'     => [],
				'against' => [ false === ( $product['on_sale'] ?? true ) ? 'Không còn đăng bán' : 'Hết hàng' ],
			];
		}
		$points = [];
		$even   = $product['break_even_roas'] ?? null;
		$high   = (float) ( $product['shopee_roas']['high'] ?? 0 );
		if ( ! empty( $product['loses_without_ads'] ) ) {
			$points[] = [ -50, 'Giá bán trừ giá vốn và phí sàn đã không còn lãi' ];
		} elseif ( null === $even ) {
			$points[] = [ 0, 'Chưa biết giá vốn nên chưa biết có lãi không' ];
		} elseif ( $high > 0 && $even > $high * self::TOO_HIGH ) {
			$points[] = [ -35, 'ROAS hòa vốn ' . self::number( $even ) . ' cao hơn hẳn mức Shopee làm được (' . self::number( $high ) . ')' ];
		} elseif ( $high > 0 && $even <= (float) ( $product['shopee_roas']['mid'] ?? $high ) ) {
			$points[] = [ 15, 'ROAS hòa vốn ' . self::number( $even ) . ' nằm trong tầm Shopee gợi ý' ];
		}

		$past = $product['ads_90'] ?? $product['ads_all'] ?? null;
		if ( $past && null !== $even && ( $past['orders'] ?? 0 ) >= AdsVerdict::MIN_ORDERS ) {
			$good     = ( $past['roas'] ?? 0 ) >= $even;
			$points[] = [ $good ? 20 : -20, 'Đã chạy: ROAS ' . self::number( (float) ( $past['roas'] ?? 0 ) ) . ( $good ? ', trên hòa vốn' : ', dưới hòa vốn' ) ];
		}

		$sold = (int) ( $product['sold_90'] ?? 0 );
		if ( $sold >= 3 ) {
			$points[] = [ $sold >= 10 ? 15 : 8, 'Bán được ' . $sold . ' món trong 90 ngày' ];
		} elseif ( 0 === $sold ) {
			$points[] = [ -10, 'Chưa bán được món nào trong 90 ngày' ];
		}
		$reviews = (int) ( $product['reviews'] ?? 0 );
		$rating  = (float) ( $product['rating'] ?? 0 );
		if ( $reviews < 3 ) {
			$points[] = [ -8, 'Mới có ' . $reviews . ' đánh giá, khách khó tin' ];
		} elseif ( $rating > 0 && $rating < 4.5 ) {
			$points[] = [ -12, 'Điểm đánh giá chỉ ' . self::number( $rating ) ];
		} elseif ( $reviews >= 10 && $rating >= 4.7 ) {
			$points[] = [ 10, $reviews . ' đánh giá, trung bình ' . self::number( $rating ) ];
		}
		if ( isset( $product['stock'] ) && $product['stock'] < 5 ) {
			$points[] = [ -12, 'Chỉ còn ' . (int) $product['stock'] . ' món' ];
		}
		if ( ! empty( $product['shopee_tags'] ) ) {
			$points[] = [ 8, 'Shopee gợi ý chạy' ];
		}

		$out = [
			'score'   => max( 0, min( 100, 50 + array_sum( array_column( $points, 0 ) ) ) ),
			'for'     => [],
			'against' => [],
		];
		foreach ( $points as [ $worth, $why ] ) {
			$out[ $worth > 0 ? 'for' : 'against' ][] = $why;
		}
		return $out;
	}

	private static function number( float $value ): string {
		return number_format_i18n( $value, 2 );
	}
}
