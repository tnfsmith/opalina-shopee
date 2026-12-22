<?php
/**
 * One word about a campaign, and why: fixed rules on numbers that no longer change (pure functions). Not a job for the
 * AI: the same numbers must always give the same answer.
 *
 * Shopee's own advice is built in: 7 days of learning without touching anything, changes of at most 20%.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Costs\ShopEconomics;
use Opalina\ShopeeSync\Support\Money;

defined( 'ABSPATH' ) || exit;

final class AdsVerdict {

	const LEARNING_DAYS = 7;

	const LEARNING = 'Đang học';

	/** Kỳ để kết luận: 14 ngày, kết thúc trước 8 ngày, khi Shopee đã tính xong đơn. */
	const CLOSED_FROM = 21;
	const CLOSED_TO   = 8;

	/** Kỳ để nhận ra chiến dịch không ra đơn nào. */
	const RECENT_DAYS = 28;

	/** Tiêu gấp chừng này lần số tiền được phép cho một đơn mà không có đơn nào thì dừng. */
	const BURN = 3;

	/** Ít đơn hơn thì chưa kết luận. */
	const MIN_ORDERS = 3;

	/** Ít lượt xem hơn trong 7 ngày là gần như không hiển thị. */
	const MIN_VIEWS = 200;

	const LOW_STOCK_DAYS = 7;

	/**
	 * @param array{status:string,age:int,restarted?:?int,budget:?int,target:?float,margin:?float,best?:?float,missing:string,price:int,closed:array<string,int>,recent:array<string,int>,cancelled?:int,week:array<string,int>,stock_days:?float} $in
	 *        age = days since it started or its bidding changed; restarted = days since it ran again after a rest;
	 *        closed, recent, week = sums of AdsMetrics::FIELDS, cancelled = orders left out of recent, see AdsMetrics::kept();
	 *        price = average price of one unit in minor units; margin = ShopEconomics::margin().
	 * @return array{label:string,tone:string,text:string} label '' = nothing to say.
	 */
	public static function judge( array $in ): array {
		if ( 'ongoing' !== $in['status'] ) {
			return self::say( '', 'muted', '' );
		}
		$stock = null !== $in['stock_days'] && $in['stock_days'] < self::LOW_STOCK_DAYS ? ' Tồn chỉ đủ khoảng ' . number_format_i18n( max( 0, floor( $in['stock_days'] ) ) ) . ' ngày bán.' : '';
		if ( $in['age'] < self::LEARNING_DAYS ) {
			return self::say( self::LEARNING, 'info', 'Mới chạy hoặc vừa đổi cách đặt giá ' . $in['age'] . ' ngày. Để yên đủ ' . self::LEARNING_DAYS . ' ngày rồi hãy chỉnh.' . $stock );
		}

		$recent  = $in['recent'];
		$margin  = $in['margin'];
		$allowed = null !== $margin && $margin > 0 ? (int) round( $in['price'] * $margin ) : $in['price']; // Chưa có giá vốn thì lấy cả giá bán làm mốc.
		if ( 0 === $recent['orders'] && $allowed > 0 && $recent['expense'] >= ( null !== $margin && $margin > 0 ? self::BURN : 1 ) * $allowed ) {
			return self::say( 'Đốt tiền', 'bad', 'Tiêu ' . Money::format( $recent['expense'] ) . ' trong ' . self::RECENT_DAYS . ' ngày mà ' . ( ! empty( $in['cancelled'] ) ? 'cả ' . $in['cancelled'] . ' đơn của món này đều bị hủy' : 'chưa có đơn nào' ) . '. Nên dừng, xem lại ảnh, giá và bài đăng.' . $stock );
		}
		$rested = null !== ( $in['restarted'] ?? null ) && $in['restarted'] < self::LEARNING_DAYS;
		$early  = self::say( self::LEARNING, 'info', 'Mới chạy lại ' . (int) ( $in['restarted'] ?? 0 ) . ' ngày, chưa đủ số để kết luận. Để yên đủ ' . self::LEARNING_DAYS . ' ngày rồi hãy chỉnh.' . $stock );
		if ( $rested && $in['week']['views'] < self::MIN_VIEWS ) {
			return $early;
		}
		if ( $in['week']['views'] < self::MIN_VIEWS ) {
			return self::say( 'Ít hiển thị', 'warn', 'Tuần qua chỉ ' . number_format_i18n( $in['week']['views'] ) . ' lượt xem. ' . ( null !== $in['target'] ? 'Thử hạ ROAS mục tiêu tối đa 20%.' : 'Xem lại ngân sách và giá thầu.' ) . $stock );
		}
		if ( null === $margin ) {
			$best   = $in['best'] ?? null;
			$closed = $in['closed'];
			if ( null !== $best && $best > 0 && $closed['orders'] >= self::MIN_ORDERS && $closed['expense'] > 0 && $closed['gmv'] / $closed['expense'] < 1 / $best ) {
				return self::say( 'Đang lỗ', 'bad', 'ROAS ' . self::number( $closed['gmv'] / $closed['expense'] ) . ' (14 ngày đã chốt số), dưới ' . self::number( 1 / $best ) . ': mức hòa vốn kể cả khi giá vốn bằng 0, vì đơn hủy và phí sàn. ' . self::way_out( $in['target'], 1 / $best * ShopEconomics::TARGET ) . $stock );
			}
			return self::say( 'Chưa rõ lãi lỗ', 'muted', 'Không tính được: ' . $in['missing'] . '.' . ( null !== $best && $best > 0 ? ' Hòa vốn ít nhất ' . self::number( 1 / $best ) . '.' : '' ) . $stock );
		}
		$even = (float) ShopEconomics::break_even( $margin );
		if ( is_infinite( $even ) ) {
			return self::say( 'Không nên chạy', 'bad', 'Giá bán trừ giá vốn và phí sàn đã không còn lãi, quảng cáo càng ra đơn càng lỗ.' );
		}

		$closed = $in['closed'];
		if ( $closed['orders'] < self::MIN_ORDERS || $closed['expense'] <= 0 ) {
			return $rested ? $early : self::say( 'Chưa đủ dữ liệu', 'muted', 'Mới có ' . number_format_i18n( $closed['orders'] ) . ' đơn trong 14 ngày đã chốt số, chưa kết luận được.' . $stock );
		}
		$roas    = $closed['gmv'] / $closed['expense'];
		$numbers = 'ROAS ' . self::number( $roas ) . ', hòa vốn ' . self::number( $even ) . ' (14 ngày đã chốt số).';
		if ( $roas < $even ) {
			return self::say( 'Đang lỗ', 'bad', $numbers . ' ' . self::way_out( $in['target'], $even * ShopEconomics::TARGET ) . $stock );
		}
		if ( $roas < $even * ShopEconomics::TARGET ) {
			return self::say( 'Gần hòa vốn', 'warn', $numbers . ' Lãi rất mỏng, chưa nên tăng ngân sách.' . $stock );
		}
		$full = $in['budget'] > 0 && $in['week']['expense'] >= 7 * 0.9 * $in['budget'];
		if ( '' !== $stock ) {
			return self::say( 'Có lãi', 'ok', $numbers . $stock . ' Nhập thêm hàng trước khi tăng ngân sách.' );
		}
		return self::say( 'Có lãi', 'ok', $numbers . ( $full ? ' Đang tiêu gần hết ngân sách: có thể tăng tối đa 20%, lên ' . Money::format( (int) round( $in['budget'] * 1.2 / 100000 ) * 100000 ) . ' mỗi ngày.' : ' Giữ nguyên.' ) );
	}

	/** What to do with a campaign that loses money. */
	private static function way_out( ?float $target, float $wanted ): string {
		if ( null === $target ) {
			return 'Giảm giá thầu hoặc dừng.';
		}
		if ( $target >= $wanted ) {
			return 'ROAS mục tiêu đã đủ cao mà không đạt: nên dừng, hoặc sửa ảnh, giá rồi chạy lại.';
		}
		return 'Nâng ROAS mục tiêu lên ' . self::number( min( $target * 1.2, $wanted ) ) . ' (mỗi lần tối đa 20%), chờ 7 ngày; vẫn lỗ thì dừng.';
	}

	/**
	 * @return array{label:string,tone:string,text:string}
	 */
	private static function say( string $label, string $tone, string $text ): array {
		return [
			'label' => $label,
			'tone'  => $tone,
			'text'  => $text,
		];
	}

	private static function number( float $value ): string {
		return number_format_i18n( $value, 2 );
	}
}
