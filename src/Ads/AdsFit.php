<?php
/**
 * Is a product worth advertising? A score out of 100 from fixed rules, each reason with its points, and how far the
 * score can be trusted (pure functions). It orders the list; it does not decide.
 *
 * Profit and what earlier ads of the product did weigh most; how it sells, its reviews, stock and its page on Shopee
 * less; Shopee's own "worth advertising" label least, since Shopee is paid for the ads.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Support\Money;

defined( 'ABSPATH' ) || exit;

final class AdsFit {

	/** ROAS hòa vốn cao hơn mức cao nhất Shopee gợi ý quá chừng này lần thì chạy thế nào cũng lỗ. */
	const TOO_HIGH = 1.25;

	/** Đã tiêu từ chừng này đồng mà không ra đơn nào thì trừ điểm. */
	const WASTED = 200000;

	/** Từ chừng này lượt bấm mới so tỷ lệ mua với cả shop. */
	const CLICKS = 100;

	/** Quảng cáo cũ đã chứng minh là lỗ thì điểm không vượt mức này, dù các mặt khác đẹp tới đâu. */
	const LOSING = 30;

	const HIGH = 'high';
	const MID  = 'mid';
	const LOW  = 'low';

	/** Tình trạng bài trên Shopee (chữ thường, theo Queries::ITEM_STATUSES) => vì sao chưa chạy quảng cáo được. */
	const OFF_SALE = [
		'đang duyệt' => 'Shopee đang duyệt bài, chờ duyệt xong',
		'đã ẩn'      => 'Bài đang ẩn trên Shopee',
		'bị khóa'    => 'Bài đang bị Shopee khóa',
	];

	const CONFIDENCE = [
		self::HIGH => [ 'Cao', 'ok' ],
		self::MID  => [ 'Vừa', 'warn' ],
		self::LOW  => [ 'Thấp', 'bad' ],
	];

	/**
	 * Why a listing that is not on sale cannot be advertised: "Shopee đang duyệt lại bài" passes by itself, a deleted one does not.
	 *
	 * @param array<string,mixed> $product One product of AdsDossier with on_sale false.
	 */
	public static function off_sale( array $product ): string {
		return self::OFF_SALE[ (string) ( $product['listing_state'] ?? '' ) ] ?? 'Không còn đăng bán';
	}

	/**
	 * @param array<string,mixed> $product One product of AdsDossier.
	 * @param array<string,mixed> $shop    order_rate: orders per 100 ad clicks of the whole shop.
	 * @return array{score:int,confidence:string,points:array<int,array{0:int,1:string}>}
	 */
	public static function score( array $product, array $shop = [] ): array {
		if ( false === ( $product['on_sale'] ?? true ) || ( isset( $product['stock'] ) && $product['stock'] < 1 ) ) {
			return [
				'score'      => 0,
				'confidence' => self::HIGH,
				'points'     => [ [ -50, false === ( $product['on_sale'] ?? true ) ? self::off_sale( $product ) : 'Hết hàng' ] ],
			];
		}
		$points = [];
		$even   = $product['break_even_roas'] ?? null;
		$floor  = null === $even && ! empty( $product['break_even_roas_at_least'] ) ? (float) $product['break_even_roas_at_least'] : null;
		$bar    = null !== $even ? (float) $even : $floor; // Chưa biết giá vốn: ít nhất phải qua mức hòa vốn khi vốn bằng 0.
		$high   = self::reach( $product );
		$past   = self::real( self::past( $product ), $product );
		$lost   = $past ? self::lost( $past, $bar, AdsDiagnosis::price( $product ) ) : '';
		if ( ! empty( $product['loses_without_ads'] ) ) {
			$points[] = [ -50, 'Giá bán trừ giá vốn và phí sàn đã không còn lãi' ];
		} elseif ( null === $even ) {
			$why      = (string) ( $product['profit_unknown'] ?? '' );
			$points[] = [ 0, 'Chưa tính được lãi' . ( '' !== $why ? ': ' . $why : '' ) . ( null !== $floor ? '. Tạm lấy mức hòa vốn thấp nhất có thể của món này, coi như giá vốn bằng 0: ROAS ' . self::number( $floor ) : '' ) ];
			if ( null !== $floor && $high > 0 && $floor > $high ) {
				$points[] = [ -20, 'Mức Shopee làm được cao nhất (ROAS ' . self::number( $high ) . ') còn dưới mức hòa vốn thấp nhất có thể của món này' ];
			}
		} elseif ( $high > 0 && $even > $high * self::TOO_HIGH ) {
			$points[] = [ -35, 'ROAS hòa vốn ' . self::number( $even ) . ' cao hơn hẳn mức Shopee làm được (' . self::number( $high ) . ')' ];
		} elseif ( '' === $lost && $even <= (float) ( $product['shopee_roas']['mid'] ?? $product['shopee_roas']['high'] ?? 0 ) ) {
			$points[] = [ 15, 'ROAS hòa vốn ' . self::number( $even ) . ' nằm trong tầm Shopee gợi ý' ]; // Đã chạy và lỗ thì lời gợi ý không còn đáng tin.
		}

		if ( $past ) {
			$points[] = self::past_points( $past, $bar );
			$rate     = $past['order_rate'] ?? null;
			$shop_cr  = isset( $shop['order_rate'] ) ? (float) $shop['order_rate'] : 0.0;
			if ( null !== $rate && $shop_cr > 0 && (int) ( $past['clicks'] ?? 0 ) >= self::CLICKS ) {
				if ( $rate < $shop_cr / 2 ) {
					$points[] = [ -10, 'Khách bấm quảng cáo nhưng ít mua: ' . self::number( (float) $rate ) . ' đơn mỗi 100 lượt bấm, cả shop ' . self::number( $shop_cr ) . '. Xem lại ảnh, giá, mô tả' ];
				} elseif ( $rate >= $shop_cr * 1.5 ) {
					$points[] = [ 8, 'Khách bấm thì hay mua: ' . self::number( (float) $rate ) . ' đơn mỗi 100 lượt bấm, cả shop ' . self::number( $shop_cr ) ];
				}
			}
		}

		$sold = (int) ( $product['sold_90'] ?? 0 );
		if ( $sold >= 3 ) {
			$points[] = [ $sold >= 10 ? 15 : 8, 'Bán được ' . $sold . ' món trong 90 ngày, tính cả không quảng cáo' ];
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
		foreach ( (array) ( $product['listing']['problems'] ?? [] ) as $problem ) {
			$points[] = [ -4, 'Trang bán: ' . $problem ];
		}
		if ( isset( $product['listing'] ) && empty( $product['listing']['problems'] ) ) {
			$points[] = [ 5, 'Trang bán đủ ảnh, video, mô tả' ];
		}
		if ( ! empty( $product['shopee_tags'] ) ) {
			$points[] = [ 4, 'Shopee gắn nhãn nên chạy (chỉ tham khảo: Shopee hưởng tiền quảng cáo)' ];
		}

		$score = 50 + (int) array_sum( array_column( $points, 0 ) );
		if ( '' !== $lost && $score > self::LOSING ) {
			$points[] = [ self::LOSING - $score, $lost . ': điểm không quá ' . self::LOSING . ' cho tới khi sửa được nguyên nhân' ];
			$score    = self::LOSING;
		}
		return [
			'score'      => max( 0, min( 100, $score ) ),
			'confidence' => self::confidence( $product, $past, null !== $floor ),
			'points'     => $points,
		];
	}

	/**
	 * Highest ROAS Shopee thinks this product can reach.
	 *
	 * @param array<string,mixed> $product Product.
	 * @return float 0 = no limit to go by: Shopee says nothing, or the product's own ads, with enough orders, already did
	 *               better than Shopee thinks possible.
	 */
	public static function reach( array $product ): float {
		$high = (float) ( $product['shopee_roas']['high'] ?? 0 );
		$past = $high > 0 ? self::real( self::past( $product ), $product ) : [];
		return (int) ( $past['orders'] ?? 0 ) >= AdsDiagnosis::FULL_ORDERS && (float) ( $past['roas'] ?? 0 ) > $high ? 0.0 : $high;
	}

	/**
	 * Did earlier ads prove that this product loses money, the error of few orders included? The same test as
	 * AdsDiagnosis::campaign().
	 *
	 * @param array<string,mixed> $past  real().
	 * @param float|null          $bar   ROAS to break even, null = unknown.
	 * @param int                 $price Price of the product in đồng, 0 = unknown.
	 * @return string Why, '' = not proved.
	 */
	private static function lost( array $past, ?float $bar, int $price ): string {
		$orders = (int) ( $past['orders'] ?? 0 );
		$spent  = (int) ( $past['spent'] ?? 0 );
		if ( null === $bar || $bar <= 0 ) {
			return '';
		}
		if ( 0 === $orders ) {
			return $price > 0 && $spent >= AdsDiagnosis::BURN * $price / $bar ? 'Quảng cáo cũ đã tiêu gấp ' . self::number( $spent * $bar / $price ) . ' lần số tiền được phép tốn cho một đơn mà không bán được món này' : '';
		}
		$error = min( 1, AdsDiagnosis::SPREAD / sqrt( $orders ) );
		if ( $orders < AdsDiagnosis::MIN_ORDERS || (float) ( $past['roas'] ?? 0 ) * ( 1 + $error ) >= $bar ) {
			return '';
		}
		return 'Quảng cáo cũ đã đủ số liệu để kết luận là lỗ (' . $orders . ' đơn, cộng cả sai số ' . (int) round( $error * 100 ) . '% vẫn dưới mức hòa vốn ' . self::number( $bar ) . ')';
	}

	/**
	 * The longest stretch of ads the product has had.
	 *
	 * @param array<string,mixed> $product Product.
	 * @return array<string,mixed>
	 */
	private static function past( array $product ): array {
		foreach ( [ 'ads_all', 'ads_90' ] as $key ) {
			if ( ! empty( $product[ $key ]['spent'] ) ) {
				return [ 'period' => $key ] + (array) $product[ $key ];
			}
		}
		return [];
	}

	/**
	 * The ad orders the product really sold. Shopee gives an ad every order placed within days of a click, whatever was
	 * bought in the shop and even when it was cancelled later, so an ad can show orders for a product that never sold.
	 * The product's own sales of the same stretch (every source, cancelled orders left out) are the most it can have sold
	 * through the ad: the orders, the ROAS and the order rate are cut to that share.
	 *
	 * @param array<string,mixed> $past    past().
	 * @param array<string,mixed> $product Product.
	 * @return array<string,mixed> With "reported" and "reported_roas" when cut.
	 */
	private static function real( array $past, array $product ): array {
		$orders = (int) ( $past['orders'] ?? 0 );
		$name   = 'ads_90' === ( $past['period'] ?? '' ) ? 'sold_90' : 'sold_365';
		if ( $orders < 1 || ! isset( $product[ $name ] ) || (int) $product[ $name ] >= $orders ) {
			return $past;
		}
		$sold  = max( 0, (int) $product[ $name ] );
		$share = $sold / $orders;
		$past  = [
			'reported'      => $orders,
			'reported_roas' => (float) ( $past['roas'] ?? 0 ),
			'orders'        => $sold,
			'roas'          => round( (float) ( $past['roas'] ?? 0 ) * $share, 2 ),
		] + $past;
		if ( isset( $past['order_rate'] ) ) {
			$past['order_rate'] = round( (float) $past['order_rate'] * $share, 2 );
		}
		return $past;
	}

	/**
	 * What earlier ads earned against what they had to earn.
	 *
	 * @param array<string,mixed> $past Numbers of AdsDossier::numbers().
	 * @param float|null          $bar  ROAS to break even, null = unknown.
	 * @return array{0:int,1:string}
	 */
	private static function past_points( array $past, ?float $bar ): array {
		$orders = (int) ( $past['orders'] ?? 0 );
		$spent  = (int) ( $past['spent'] ?? 0 );
		$roas   = (float) ( $past['roas'] ?? 0 );
		$said   = 'Đã chạy: tiêu ' . Money::number( $spent ) . ' ₫, ' . $orders . ' đơn, ROAS ' . self::number( $roas );
		if ( isset( $past['reported'] ) ) {
			$said = 'Đã chạy: tiêu ' . Money::number( $spent ) . ' ₫, Shopee báo ' . (int) $past['reported'] . ' đơn, ROAS ' . self::number( (float) $past['reported_roas'] )
				. ', nhưng ' . ( 'ads_90' === ( $past['period'] ?? '' ) ? '90 ngày qua' : 'cả năm' ) . ' món này chỉ bán được ' . $orders . ' món (không tính đơn hủy): số đơn còn lại là món khác trong shop hoặc đơn đã hủy. Tính lại: '
				. $orders . ' đơn, ROAS khoảng ' . self::number( $roas );
		}
		if ( 0 === $orders ) {
			return $spent >= self::WASTED ? [ -20, $said . ( isset( $past['reported'] ) ? '' : ', chưa ra đơn nào' ) ] : [ 0, $said . ', còn ít để kết luận' ];
		}
		$line = null === $bar ? 'mức doanh số bằng tiền quảng cáo (ROAS 1)' : 'mức hòa vốn ' . self::number( $bar );
		$bar  = $bar ?? 1.0; // Không biết gì thêm thì ít nhất doanh số phải bằng tiền quảng cáo.
		if ( $orders < AdsDiagnosis::MIN_ORDERS ) {
			return $roas < $bar ? [ -10, $said . ', dưới ' . $line . ' (ít đơn, chưa chắc)' ] : [ 5, $said . ', trên ' . $line . ' (ít đơn, chưa chắc)' ];
		}
		if ( $roas < $bar / 2 ) {
			return [ -30, $said . ', chưa bằng nửa ' . $line ];
		}
		return $roas >= $bar ? [ 20, $said . ', trên ' . $line ] : [ -20, $said . ', dưới ' . $line ];
	}

	/**
	 * Cao: profit known and enough sales or ad orders to compare. Vừa: one of the two. Thấp: neither.
	 *
	 * @param array<string,mixed> $product Product.
	 * @param array<string,mixed> $past    past().
	 */
	private static function confidence( array $product, array $past, bool $floor ): string {
		$profit = null !== ( $product['break_even_roas'] ?? null ) || ! empty( $product['loses_without_ads'] );
		$proof  = (int) ( $past['orders'] ?? 0 ) >= AdsDiagnosis::MIN_ORDERS || (int) ( $product['sold_90'] ?? 0 ) >= 10 || ( $floor && (int) ( $past['spent'] ?? 0 ) >= self::WASTED );
		if ( $profit && $proof ) {
			return self::HIGH;
		}
		return $profit || $proof ? self::MID : self::LOW;
	}

	private static function number( float $value ): string {
		return Money::number( $value, 2 );
	}
}
