<?php
/**
 * What the numbers already say, worked out by the plugin before any AI reads them (pure functions): is a campaign
 * measured well enough to judge, does it lose or earn even with the error of few orders, where do buyers drop off, and
 * with which settings may a product be advertised at all.
 *
 * The AI explains and chooses; it never does this arithmetic, and it may not contradict it (AdsAnswer).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

defined( 'ABSPATH' ) || exit;

final class AdsDiagnosis {

	/** Từ 05/01/2026 Shopee chỉ nhận ngân sách mỗi ngày từ chừng này, cho mọi loại chiến dịch. */
	const MIN_BUDGET = 100000;

	/** Tuần qua tiêu từ chừng này phần trăm ngân sách thì thêm tiền mới có tác dụng. */
	const BUDGET_FULL = 80;

	/** Shopee: ROAS đạt được thường bằng 80–120% ROAS mục tiêu. Đặt mục tiêu sao cho 80% của nó vẫn hòa vốn. */
	const SAFE = 0.8;

	/** Shopee khuyên chờ ít nhất 14 ngày rồi mới đánh giá một chiến dịch. */
	const TEST_DAYS = 14;

	/** Số ngày Shopee để máy học, không nên chỉnh gì. */
	const LEARNING_DAYS = 7;

	/** Kỳ để kết luận: 14 ngày, kết thúc trước 8 ngày, khi Shopee đã tính xong đơn. */
	const CLOSED_FROM = 21;
	const CLOSED_TO   = 8;

	/** Tiêu gấp chừng này lần số tiền được phép cho một đơn mà không có đơn nào thì dừng. */
	const BURN = 3;

	/** Ít đơn hơn thì chưa nói gì về ROAS. */
	const MIN_ORDERS = 3;

	/** ROAS mục tiêu dưới chừng này phần của mức hòa vốn là đặt lỗ; sát hơn thì chỉ là mức hòa vốn xê dịch mỗi ngày. */
	const NEAR = 0.97;

	/** Tồn không đủ bán chừng này ngày thì đừng thêm tiền quảng cáo. */
	const STOCK_DAYS = 7;

	/** Khi quảng cáo ít hiện mà không còn ROAS mục tiêu để hạ. */
	const LOOK = 'xem lại ảnh bìa, giá và từ khóa trong tên sản phẩm.';

	/** Chừng này đơn thì ROAS đáng tin; ít hơn thì chỉ tạm. */
	const FULL_ORDERS = 10;

	/** Chừng này lượt bấm mới biết khách có mua hay không. */
	const CLICKS = 100;

	/** Chừng này lượt xem mới so được tỷ lệ bấm. */
	const VIEWS = 1000;

	/** Khoảng sai số một phía 90%: số đơn dao động cỡ căn bậc hai của nó. */
	const SPREAD = 1.28;

	/** Kém trung bình của shop quá mức này mới gọi là yếu. */
	const WEAK = 0.7;

	/** Dưới chừng này phần của mức hòa vốn thì đừng chạy thử. */
	const HOPELESS = 0.6;

	/** Sản phẩm mới của Shopee: đăng chưa quá 30 ngày. */
	const NEW_DAYS = 30;

	/** Điểm nên chạy (AdsFit) từ đây mới đáng chạy thử. */
	const WORTH = 45;

	const LIVE = [ 'ongoing', 'paused', 'scheduled' ];

	const RAISE = 'Nên nâng lên ';

	/** Nhận định còn phải xem lại sau. */
	const WATCHED = [ 'more', 'keep', 'fix', 'wait', 'again' ];

	/** Mức đủ số liệu => màu. */
	const DATA = [
		'đủ'     => 'ok',
		'tạm đủ' => 'warn',
		'thiếu'  => 'bad',
	];

	const LOSS    = 'lỗ';
	const PROFIT  = 'lãi';
	const UNSURE  = 'chưa chắc';
	const UNKNOWN = 'chưa rõ';

	/** Kết luận => màu. */
	const RESULTS = [
		self::LOSS    => 'bad',
		self::PROFIT  => 'ok',
		self::UNSURE  => 'warn',
		self::UNKNOWN => 'muted',
	];

	/** Chỗ rơi khách trên đường từ thấy quảng cáo tới nhận hàng. */
	const POINTS = [
		'views'  => 'Ít người thấy',
		'click'  => 'Thấy mà không bấm',
		'cost'   => 'Mỗi lượt bấm đắt',
		'buy'    => 'Bấm mà không mua',
		'value'  => 'Đơn giá trị thấp',
		'cancel' => 'Đặt rồi hủy',
	];

	/** Nên làm gì với một sản phẩm, theo số liệu. */
	const CAN = [
		'run'     => [ 'Chạy được', 'ok' ],
		'fix'     => [ 'Sửa trước đã', 'warn' ],
		'wait'    => [ 'Chưa nên', 'info' ],
		'skip'    => [ 'Không chạy', 'muted' ],
		'running' => [ 'Đang chạy', 'ok' ],
		'paused'  => [ 'Đang tạm dừng', 'warn' ],
	];

	/** Kỳ số liệu => cách gọi trong câu; "since" có số ngày, xem period(). */
	const PERIODS = [
		'closed14' => '14 ngày đã chốt số',
		'd90'      => '90 ngày qua',
		'all'      => 'cả thời gian đã chạy',
	];

	/**
	 * The shop's own averages of the last 90 days: what a campaign or a product is compared with.
	 *
	 * @param array<string,mixed> $shop Section "shop" of AdsDossier.
	 * @return array<string,int|float> ctr, order_rate, cost_per_click, ads_order_value, cancel_percent; what is unknown is left out.
	 */
	public static function benchmark( array $shop ): array {
		$sum    = (array) ( $shop['d90'] ?? [] );
		$clicks = (int) ( $sum['clicks'] ?? 0 );
		$orders = (int) ( $sum['orders'] ?? 0 );
		return self::known(
			[
				'ctr'             => (int) ( $sum['views'] ?? 0 ) >= self::VIEWS ? ( $sum['ctr'] ?? null ) : null,
				'order_rate'      => $clicks >= self::CLICKS ? ( $sum['order_rate'] ?? null ) : null,
				'cost_per_click'  => $clicks >= self::CLICKS ? (int) round( (int) ( $sum['spent'] ?? 0 ) / $clicks ) : null,
				'ads_order_value' => $orders >= self::MIN_ORDERS ? (int) round( (int) ( $sum['sales'] ?? 0 ) / $orders ) : null,
				'cancel_percent'  => isset( $shop['kept_share'] ) ? round( ( 1 - (float) $shop['kept_share'] ) * 100, 1 ) : null,
			]
		);
	}

	/**
	 * ROAS to break even: of the product when its cost is known, else the lowest it can have, with goods that cost nothing.
	 *
	 * @param array<string,mixed> $row  Campaign or product.
	 * @param array<string,mixed> $shop Section "shop".
	 * @return float 0 = not known.
	 */
	public static function bar( array $row, array $shop ): float {
		return (float) ( $row['break_even_roas'] ?? $row['break_even_roas_at_least'] ?? $shop['break_even_roas_at_least'] ?? 0 );
	}

	/** ROAS goal at which 80% of it, the least Shopee usually reaches, still breaks even. One decimal, rounded up. */
	public static function safe_roas( float $bar ): float {
		return $bar > 0 ? ceil( round( $bar / self::SAFE * 10, 4 ) ) / 10 : 0.0;
	}

	/**
	 * Numbers of a window without the orders Shopee still shows although all of them were cancelled.
	 *
	 * @param array<string,mixed> $sum Numbers of AdsDossier, "cancelled_orders" when there are such orders.
	 * @return array<string,mixed>
	 */
	private static function real( array $sum ): array {
		$lost = min( (int) ( $sum['orders'] ?? 0 ), (int) ( $sum['cancelled_orders'] ?? 0 ) );
		if ( $lost < 1 ) {
			return $sum;
		}
		$orders = $sum['orders'] - $lost;
		$sales  = $orders > 0 ? max( 0, (int) ( $sum['sales'] ?? 0 ) - (int) ( $sum['cancelled_sales'] ?? 0 ) ) : 0;
		$new    = [
			'orders'            => $orders,
			'sales'             => $sales,
			'roas'              => ! empty( $sum['spent'] ) ? round( $sales / $sum['spent'], 2 ) : 0.0,
			'roas_same_product' => 0.0,
			'order_rate'        => ! empty( $sum['clicks'] ) ? round( $orders * 100 / $sum['clicks'], 2 ) : 0.0,
		];
		return $new + $sum;
	}

	/**
	 * Is a loss proved, the error few orders carry included? Money in any unit, the same for both.
	 *
	 * @param int   $orders  Orders that were kept.
	 * @param float $bar     ROAS to break even, 0 = unknown.
	 * @param int   $allowed Ads money one order may cost, 0 = unknown.
	 */
	public static function loses( int $spent, int $orders, float $roas, float $bar, int $allowed ): bool {
		if ( $bar <= 0 ) {
			return false;
		}
		return $orders > 0 ? $roas * ( 1 + min( 1, self::SPREAD / sqrt( $orders ) ) ) < $bar : $allowed > 0 && $spent >= self::BURN * $allowed;
	}

	/**
	 * What one unit of a product brings in from now on, in đồng.
	 *
	 * @param array<string,mixed> $product Product of the dossier.
	 * @param int                 $none    When the product has no price.
	 */
	public static function price( array $product, int $none = 0 ): int {
		return (int) ( $product['price_now'] ?? $product['price_sold'] ?? $product['price_min'] ?? $none );
	}

	/* ---------- Một chiến dịch ---------- */

	/**
	 * Is this campaign measured well enough, does it earn, and where do buyers drop off?
	 *
	 * @param array<string,mixed> $row     Campaign of AdsDossier.
	 * @param array<string,mixed> $product Its product, [] = several or unknown.
	 * @param array<string,mixed> $shop    Section "shop" with "benchmark".
	 * @param array<string,mixed> $limits  Section "limits".
	 * @return array<string,mixed> data, missing, result, result_text and the numbers behind them.
	 */
	public static function campaign( array $row, array $product, array $shop, string $today, array $limits = [] ): array {
		$live  = in_array( $row['status'] ?? '', self::LIVE, true );
		$basis = self::basis( $row, $live );
		$bar   = self::bar( $row, $shop );
		$earns = empty( $row['loses_without_ads'] );
		$unfit = $live && $product ? AdviceGuard::unfit( [ 'loses_without_ads' => false ] + $product ) : '';
		$unfit = '' !== $unfit ? $unfit : null;
		if ( '' === $basis ) {
			$value   = self::price( $product, (int) ( $shop['benchmark']['ads_order_value'] ?? 0 ) );
			$allowed = $bar > 0 && $value > 0 ? (int) round( $value / $bar ) : 0;
			$result  = $earns ? self::UNSURE : self::LOSS;
			$out     = self::known(
				[
					'data'                   => 'thiếu',
					'missing'                => [ 'Chưa tiêu tiền nên chưa có số nào để đo.' ],
					'result'                 => $result,
					'result_text'            => $earns ? 'Chưa có số liệu.' : 'Giá bán trừ giá vốn và phí sàn đã không còn lãi: có đơn cũng lỗ.',
					'cost_per_order_allowed' => $earns && $allowed > 0 ? $allowed : null,
					'roas_break_even'        => $earns && $bar > 0 ? round( $bar, 2 ) : null,
					'roas_safe'              => $bar > 0 ? self::safe_roas( $bar ) : null,
					'review_from'            => $live && '' !== $today ? AdsMetrics::shift( max( $today, (string) ( $row['start_date'] ?? '' ) ), self::CLOSED_FROM ) : null, // Sớm nhất cũng từ hôm nay mới có số.
					'unfit'                  => $unfit,
				]
			) + self::target( $row, $product, $bar, $result, $limits ) + self::stop_mark( $row, $result, $allowed, $today );
			return $out + [ 'verdicts' => self::verdicts( $row, $out ) ];
		}
		$told    = (array) $row[ $basis ];
		$sum     = self::real( $told );
		$lost    = (int) ( $told['orders'] ?? 0 ) - (int) ( $sum['orders'] ?? 0 );
		$mark    = (array) ( $shop['benchmark'] ?? [] );
		$spent   = (int) ( $sum['spent'] ?? 0 );
		$sales   = (int) ( $sum['sales'] ?? 0 );
		$orders  = (int) ( $sum['orders'] ?? 0 );
		$clicks  = (int) ( $sum['clicks'] ?? 0 );
		$roas    = (float) ( $sum['roas'] ?? 0 );
		$value   = $orders >= self::MIN_ORDERS ? (int) round( $sales / $orders ) : self::price( $product, (int) ( $mark['ads_order_value'] ?? 0 ) );
		$allowed = $bar > 0 && $value > 0 ? (int) round( $value / $bar ) : 0;
		$error   = $orders > 0 ? self::SPREAD / sqrt( $orders ) : null;
		$rate    = $clicks > 0 ? round( $orders * 100 / $clicks, 2 ) : null;
		$click   = $clicks > 0 ? (int) round( $spent / $clicks ) : null;

		[ $result, $said ] = self::result( $row, self::period( $row, $basis, $today ), $spent, $orders, $roas, $bar, $allowed, $lost > 0 );
		if ( $lost > 0 ) {
			$said = self::undone( $orders + $lost, (float) ( $told['roas'] ?? 0 ), $orders, $lost ) . ( $orders > 0 && $earns ? 'Bỏ ' . ( $lost > 1 ? 'các đơn đó' : 'đơn đó' ) . ': ' : '' ) . $said;
		}
		if ( 'ongoing' === ( $row['status'] ?? '' ) && $earns && in_array( $result, [ self::LOSS, self::PROFIT ], true ) ) {
			$said .= self::settings( $row, $result );
		}
		$missing = self::missing( $row, self::period( $row, $basis, $today ), $clicks, $orders, $live, $today, $bar );
		$same    = $roas > 0 && ! $lost && isset( $sum['roas_same_product'] ) ? min( 100, (int) round( (float) $sum['roas_same_product'] * 100 / $roas ) ) : null;
		$proved  = self::LOSS === $result;
		$likely  = self::UNSURE === $result && $orders >= self::MIN_ORDERS && $roas < $bar; // Chưa chứng minh được, nhưng nghiêng về lỗ.
		$out     = self::known(
			[
				'data'                   => ! $missing ? 'đủ' : ( ! $proved && $orders < self::MIN_ORDERS ? 'thiếu' : 'tạm đủ' ),
				'basis'                  => self::period( $row, $basis, $today ),
				'missing'                => $missing ? $missing : null,
				'result'                 => $result,
				'result_text'            => $said,
				'likely_loss'            => $likely ? true : null,
				'hold'                   => self::PROFIT === $result ? self::fading( $row, $basis, $bar ) ?? ( 'ongoing' === ( $row['status'] ?? '' ) ? self::young( $row, $today ) : null ) : null,
				'unfit'                  => $unfit,
				'cancelled_orders'       => $lost > 0 ? $lost : null,
				'error_percent'          => null === $error ? null : (int) round( min( 1, $error ) * 100 ),
				'back_per_100'           => $bar > 0 && $spent > 0 ? (int) round( $roas * 100 / $bar ) : null,
				'cost_per_order'         => $orders > 0 ? (int) round( $spent / $orders ) : null,
				'cost_per_order_allowed' => $allowed > 0 ? $allowed : null,
				'cost_per_click'         => $click,
				'cost_per_click_allowed' => $allowed > 0 && null !== $rate && $clicks >= self::CLICKS ? (int) round( $allowed * $rate / 100 ) : null,
				'order_rate'             => $rate,
				'order_rate_needed'      => $allowed > 0 && null !== $click ? round( $click * 100 / $allowed, 2 ) : null,
				'budget_used_percent'    => self::used( $row, $today ),
				'same_product_percent'   => $orders >= self::MIN_ORDERS ? $same : null,
				'cancel_percent'         => $product['cancel_percent'] ?? null,
				'roas_break_even'        => $earns && $bar > 0 ? round( $bar, 2 ) : null,
				'roas_safe'              => $bar > 0 ? self::safe_roas( $bar ) : null,
				'review_from'            => $live ? self::review_from( $row, $today ) : null,
			]
		) + self::target( $row, $product, $bar, $result, $limits ) + self::stop_mark( $row, $result, $allowed, $today );
		$signals = self::funnel( $row, $sum, $out, $product, $mark, $value );
		if ( $signals ) {
			$out['weak_point'] = self::POINTS[ $signals[0][0] ];
			$out['signals']    = array_column( $signals, 2 );
		}
		$trend = self::trend( $row );
		if ( '' !== $trend ) {
			$out['trend'] = $trend;
		}
		$out['verdicts'] = self::verdicts( $row, $out );
		return $out;
	}

	/**
	 * The stretch of days to judge by: 14 days Shopee has finished counting when they hold enough orders, else the days
	 * since the settings changed when those are enough by themselves, else 90 days; a campaign that ended is judged by its
	 * whole life. Orders that were all cancelled prove nothing by their number: when
	 * the 90 days hold no other ones either, the longer stretch shows better what the money brought.
	 *
	 * @param array<string,mixed> $row Campaign.
	 * @return string Key of PERIODS, '' = nothing spent.
	 */
	private static function basis( array $row, bool $live ): string {
		$gone = ! empty( $row['closed14']['cancelled_orders'] ) && ! empty( $row['d90']['cancelled_orders'] );
		if ( $live && ! $gone && (int) ( $row['closed14']['orders'] ?? 0 ) >= self::FULL_ORDERS ) {
			return 'closed14';
		}
		foreach ( $live ? [ 'since', 'd90', 'all' ] : [ 'all', 'd90' ] as $name ) {
			if ( ! empty( $row[ $name ]['spent'] ) ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * What the stretch judged is called in a sentence.
	 *
	 * @param array<string,mixed> $row   Campaign.
	 * @param string              $basis basis().
	 */
	private static function period( array $row, string $basis, string $today ): string {
		$from = (string) ( $row['settings_since'] ?? '' );
		if ( 'since' !== $basis ) {
			return self::PERIODS[ $basis ];
		}
		return '' !== $from && '' !== $today ? max( 1, AdsMetrics::between( $from, $today ) ) . ' ngày từ lúc đổi cài đặt' : 'thời gian từ lúc đổi cài đặt';
	}

	/**
	 * Which settings the numbers belong to, when a conclusion was drawn from them.
	 *
	 * @param array<string,mixed> $row    Campaign that runs.
	 * @param string              $result LOSS or PROFIT.
	 */
	private static function settings( array $row, string $result ): string {
		$days  = (int) ( $row['new_settings_days'] ?? 0 );
		$many  = (int) ( $row['trial_changes'] ?? 0 );
		$spell = (int) ( $row['trial_days'] ?? 0 );
		if ( self::on_trial( $row ) ) {
			$new = $days > 0 ? 'cài đặt mới chạy được ' . $days . ' ngày' : 'cài đặt mới chạy từ hôm nay';
			$out = self::LOSS === $result ? ' Đây là kết quả của cài đặt cũ; ' . $new . ', chưa đủ để biết có khá hơn không.' : ' Đây là kết quả của cài đặt cũ; ' . $new . ', chưa biết có còn lãi không.';
			return $out . ( $many > 1 ? ' Đã đổi cài đặt ' . $many . ' lần ' . ( $spell > 0 ? 'trong ' . $spell . ' ngày' : 'trong một ngày' ) . ', mỗi lần đổi là máy học lại từ đầu: đừng đổi nữa.' : '' );
		}
		if ( self::LOSS !== $result ) {
			return '';
		}
		if ( $many > 1 ) {
			return ' Đã đổi cài đặt ' . $many . ' lần trong ' . $spell . ' ngày mà vẫn lỗ, nên không chờ thêm nữa.';
		}
		return ! empty( $row['same_settings'] ) ? ' Chiến dịch chạy lại với đúng cài đặt cũ, nên kết luận này vẫn dùng được.' : '';
	}

	/**
	 * A campaign that earned over a longer stretch and no longer does in the last weeks: no reason to give it more money.
	 *
	 * @param array<string,mixed> $row   Campaign.
	 * @param string              $basis Stretch it was judged by.
	 * @param float               $bar   ROAS to break even.
	 * @return string|null null = nothing of the kind.
	 */
	private static function fading( array $row, string $basis, float $bar ): ?string {
		foreach ( 'closed14' === $basis ? [] : [
			'closed14' => self::MIN_ORDERS,
			'd28'      => 5,
		] as $name => $least ) {
			$sum = self::real( (array) ( $row[ $name ] ?? [] ) );
			if ( (int) ( $sum['orders'] ?? 0 ) >= $least && (float) ( $sum['roas'] ?? 0 ) < $bar ) {
				return 'ROAS ' . ( 'd28' === $name ? '28 ngày qua' : self::PERIODS[ $name ] ) . ' chỉ còn ' . self::number( (float) $sum['roas'] ) . ', dưới mức hòa vốn ' . self::number( $bar ) . '.';
			}
		}
		return null;
	}

	/**
	 * A campaign that has not run two weeks yet: Shopee says to wait that long before judging it.
	 *
	 * @param array<string,mixed> $row Campaign.
	 * @return string|null null = it has.
	 */
	private static function young( array $row, string $today ): ?string {
		$day = (string) ( $row['first_day'] ?? '' );
		$ran = '' !== $day && '' !== $today ? AdsMetrics::between( $day, $today ) : self::TEST_DAYS;
		return $ran < self::TEST_DAYS ? 'Chiến dịch mới chạy ' . max( 1, $ran ) . ' ngày; Shopee khuyên chờ đủ ' . self::TEST_DAYS . ' ngày rồi mới đánh giá.' : null;
	}

	/**
	 * Is the ROAS goal set so that the campaign may earn at all, and which goal comes next when it is not?
	 *
	 * @param array<string,mixed> $row     Campaign.
	 * @param array<string,mixed> $product Its product, [] = unknown.
	 * @param float               $bar     ROAS to break even, 0 = unknown.
	 * @param string              $result  One of RESULTS.
	 * @param array<string,mixed> $limits  Section "limits".
	 * @return array<string,float|string|bool> target_low, target_text and roas_next (a goal AdviceGuard takes); [] = nothing to say.
	 */
	private static function target( array $row, array $product, float $bar, string $result, array $limits ): array {
		$goal = (float) ( $row['roas_target'] ?? 0 );
		$auto = 'gmv_max_auto' === ( $row['bidding'] ?? '' );
		if ( $bar <= 0 || ! empty( $row['loses_without_ads'] ) || ! in_array( $row['status'] ?? '', self::LIVE, true ) || ( $goal <= 0 && ! $auto ) ) {
			return [];
		}
		$safe = self::safe_roas( $bar );
		$low  = $goal > 0 && $goal < self::NEAR * $bar;
		if ( ! $low && ( self::PROFIT === $result || $goal > $safe - 0.05 || ( $goal <= 0 && self::LOSS !== $result ) ) ) {
			return [];
		}
		$high = AdsFit::reach( $product );
		$tops = array_filter( [ $high > 0 ? floor( round( $high * AdsFit::TOO_HIGH * 10, 4 ) ) / 10 : 0.0, (float) ( $limits['roas_max'] ?? 0 ) ] );
		$top  = $tops ? (float) min( $tops ) : INF;
		$next = $low || $goal <= 0 ? $safe : min( $safe, AdviceGuard::round_roas( $goal * ( 1 + AdviceGuard::MAX_CHANGE / 100 ) ) );
		$next = max( min( $next, $top ), (float) ( $limits['roas_min'] ?? 0 ) );
		$fits = $next <= $top && $next >= $bar && $next > $goal + 0.05;
		$text = '';
		if ( $low ) {
			$text = 'ROAS mục tiêu đang đặt ' . self::number( $goal ) . ', thấp hơn mức hòa vốn ' . self::number( $bar ) . ': chạy đúng mục tiêu cũng lỗ. ' . ( $fits
				? self::RAISE . self::number( $next ) . '.'
				: 'Muốn không lỗ phải đặt từ ' . self::number( $safe ) . ', cao hơn mức ' . ( $high > 0 && $high * AdsFit::TOO_HIGH <= $top + 0.1 ? 'quảng cáo còn hiện được (Shopee gợi ý cao nhất ' . self::number( $high ) . ')' : 'cao nhất được phép đặt (' . self::number( $top ) . ')' ) . '.' );
		} elseif ( $goal > 0 ) {
			$text = 'ROAS mục tiêu đang đặt ' . self::number( $goal ) . ( $goal * self::NEAR > $bar ? ' trên mức hòa vốn ' : ' sát mức hòa vốn ' ) . self::number( $bar ) . ' nhưng dưới mức an toàn ' . self::number( $safe ) . ': Shopee thường chỉ đạt 80–120% mục tiêu, nên vẫn có thể lỗ. Đừng hạ thêm.';
		}
		return self::known(
			[
				'target_low'  => $low ? true : null,
				'target_text' => '' !== $text ? $text : null,
				'roas_next'   => $fits ? $next : null,
			]
		);
	}

	/**
	 * What to say of the ROAS goal next to a verdict: a campaign that has to stop is not told to raise its goal, only what
	 * the goal must be when it runs again.
	 *
	 * @param array<string,mixed> $check   "check" of the campaign.
	 * @param string              $verdict Key of AdsReport::VERDICTS.
	 */
	public static function goal_text( array $check, string $verdict ): string {
		$text = (string) ( $check['target_text'] ?? '' );
		return in_array( $verdict, [ 'stop', 'off' ], true ) ? str_replace( self::RAISE, 'Khi chạy lại phải đặt từ ', $text ) : str_replace( 'Khi chạy lại phải đặt từ ', self::RAISE, $text );
	}

	/**
	 * Losing, earning, or not to be said yet, with the error few orders carry.
	 *
	 * @param array<string,mixed> $row     Campaign.
	 * @param string              $when    period().
	 * @param float               $bar     ROAS to break even, 0 = unknown.
	 * @param int                 $allowed Ads money one order may cost, 0 = unknown.
	 * @return array{0:string,1:string} One of RESULTS, and why.
	 */
	private static function result( array $row, string $when, int $spent, int $orders, float $roas, float $bar, int $allowed, bool $lost ): array {
		if ( ! empty( $row['loses_without_ads'] ) ) {
			return [ self::LOSS, 'Giá bán trừ giá vốn và phí sàn đã không còn lãi: quảng cáo càng ra đơn càng lỗ.' ];
		}
		if ( $bar <= 0 ) {
			return [ self::UNKNOWN, 'Chưa tính được mức hòa vốn nên chưa nói được lãi hay lỗ.' ];
		}
		$known = isset( $row['break_even_roas'] );
		$line  = 'mức hòa vốn ' . self::number( $bar );
		if ( ! $known ) {
			$line .= ' (mức thấp nhất có thể, coi như giá vốn bằng 0)';
		} elseif ( ! empty( $row['cost_by_list_price'] ) ) {
			$line .= ' (tính theo giá đang bán, vì chưa có đơn nào để lấy giá bán thực tế)';
		} elseif ( isset( $row['price_now'], $row['price_sold'] ) ) {
			$line .= ' (tính theo giá đang bán ' . self::money( (int) $row['price_now'] ) . ', vì mới bán được ít món, lúc đó giá trung bình ' . self::money( (int) $row['price_sold'] ) . ')';
		}
		if ( 0 === $orders ) {
			if ( self::loses( $spent, 0, 0.0, $bar, $allowed ) ) {
				return [ self::LOSS, 'Đã tiêu ' . self::money( $spent ) . ' trong ' . $when . ( $lost ? ' mà không giữ được đơn nào' : ' mà không có đơn nào' ) . ', gấp ' . self::number( $spent / $allowed, 1 ) . ' lần số tiền được phép tốn cho một đơn (' . self::money( $allowed ) . ').' ];
			}
			return [ self::UNSURE, 'Đã tiêu ' . self::money( $spent ) . ' trong ' . $when . ( $lost ? ', chưa giữ được đơn nào' : ', chưa có đơn' ) . ', còn ít để kết luận.' ];
		}
		$error = min( 1, self::SPREAD / sqrt( $orders ) );
		$said  = 'ROAS ' . self::number( $roas ) . ' với ' . $orders . ' đơn trong ' . $when . ', sai số khoảng ' . (int) round( $error * 100 ) . '%';
		if ( self::loses( $spent, $orders, $roas, $bar, $allowed ) ) {
			return [ self::LOSS, $said . ': cộng cả sai số vẫn dưới ' . $line . '.' ];
		}
		if ( $roas * ( 1 - $error ) >= $bar ) {
			return $known
				? [ self::PROFIT, $said . ': trừ cả sai số vẫn trên ' . $line . '.' ]
				: [ self::UNKNOWN, $said . ': trên ' . $line . ', nhưng chưa có giá vốn nên chưa biết lãi thật.' ];
		}
		return [ self::UNSURE, $said . ': còn lẫn quanh ' . $line . ', chưa chắc lãi hay lỗ.' ];
	}

	/**
	 * What Shopee shows of orders that were cancelled.
	 *
	 * @param int $shown Orders Shopee shows.
	 * @param int $kept  Orders left without those of the product, which were all cancelled.
	 * @param int $lost  Orders of the product.
	 */
	private static function undone( int $shown, float $roas, int $kept, int $lost ): string {
		$out = 'Shopee ghi ' . $shown . ' đơn, ROAS ' . self::number( $roas ) . ', nhưng ';
		if ( $kept > 0 ) {
			return $out . ( $lost > 1 ? 'cả ' . $lost . ' đơn' : '1 đơn' ) . ' của chính món này đã bị hủy. ';
		}
		return $out . ( $lost > 1 ? 'tất cả đều bị hủy. ' : 'đơn đó đã bị hủy. ' );
	}

	/** Orders Shopee shows since the count for the emergency stop began, all cancelled. */
	private static function gone( int $orders ): string {
		return $orders < 1 ? '' : ' (Shopee ghi ' . $orders . ' đơn nhưng ' . ( $orders > 1 ? 'đều bị hủy' : 'đã bị hủy' ) . ')';
	}

	/**
	 * What is still needed before the numbers can be trusted.
	 *
	 * @param array<string,mixed> $row  Campaign.
	 * @param string              $when period().
	 * @return string[]
	 */
	private static function missing( array $row, string $when, int $clicks, int $orders, bool $live, string $today, float $bar ): array {
		$out = [];
		$day = (string) ( $row['first_day'] ?? '' );
		$ran = '' !== $day ? AdsMetrics::between( $day, $today ) : null;
		if ( $live && null !== $ran && $ran < self::CLOSED_FROM ) {
			$out[] = ( $ran > 0 ? 'Mới chạy ' . $ran . ' ngày' : 'Mới chạy hôm nay' ) . '; cần ' . self::CLOSED_FROM . ' ngày để có đủ 14 ngày Shopee đã chốt số.';
		}
		$changed = $row['days_since_change'] ?? null;
		if ( $live && null !== $changed && $changed < self::CLOSED_FROM && ( null === $ran || $changed < $ran ) ) {
			$out[] = 'Mới đổi cài đặt ' . self::past( (int) $changed ) . ', số liệu còn lẫn trước và sau khi đổi.';
		}
		if ( $clicks < self::CLICKS ) {
			$out[] = ( $clicks > 0 ? 'Mới có ' . $clicks . ' lượt bấm' : 'Chưa có lượt bấm nào' ) . ' trong ' . $when . '; cần khoảng ' . self::CLICKS . ' để biết khách có mua hay không.';
		}
		if ( $orders < self::FULL_ORDERS ) {
			$out[] = ( $orders > 0 ? 'Mới có ' . $orders . ' đơn' : 'Chưa có đơn nào' ) . ' trong ' . $when . '; cần ít nhất ' . self::FULL_ORDERS . ' đơn thì ROAS mới đáng tin.';
		}
		if ( ! isset( $row['break_even_roas'] ) && empty( $row['loses_without_ads'] ) ) {
			$out[] = 'Chưa có giá vốn (' . ( $row['profit_unknown'] ?? 'chưa rõ' ) . ')' . ( $bar > 0 ? ': chỉ biết chắc là lỗ khi ROAS dưới ' . self::number( $bar ) . '.' : '.' );
		}
		return $out;
	}

	/**
	 * First day a look back says something about the settings of today: 14 days Shopee has finished counting have to have
	 * passed since the campaign started, ran again after a rest, or its settings changed.
	 *
	 * @param array<string,mixed> $row Campaign.
	 * @return string|null Y-m-d, null = there is nothing to wait for.
	 */
	private static function review_from( array $row, string $today ): ?string {
		$day  = (string) ( $row['first_day'] ?? '' );
		$ran  = array_filter(
			[ $row['days_since_change'] ?? null, $row['restarted_days'] ?? null, '' !== $day && '' !== $today ? AdsMetrics::between( $day, $today ) : null ],
			static function ( $days ): bool {
				return null !== $days;
			}
		);
		$left = $ran && '' !== $today ? self::CLOSED_FROM - (int) min( $ran ) : 0;
		return $left > 0 ? AdsMetrics::shift( $today, $left ) : null;
	}

	/**
	 * The emergency stop of a campaign that runs, or is about to, and has not proved to earn: so much spent since its last
	 * order without another one, and it stops, whatever day it was to be looked at again. A campaign that rests only
	 * remembers that it had come that far.
	 *
	 * @param array<string,mixed> $row     Campaign, with "no_orders" of AdsLifecycle::without_orders().
	 * @param int                 $allowed Ads money one order may cost, 0 = unknown.
	 * @return array<string,int|string|bool> stop_spend, stop_from, stop_spent and stop_hit, or burnt; [] = no such mark.
	 */
	private static function stop_mark( array $row, string $result, int $allowed, string $today ): array {
		if ( $allowed < 1 || '' === $today || self::PROFIT === $result || ! empty( $row['loses_without_ads'] ) || ! in_array( $row['status'] ?? '', self::LIVE, true ) ) {
			return [];
		}
		$mark  = self::burn( $allowed );
		$spent = (int) ( $row['no_orders']['spent'] ?? 0 );
		if ( 'paused' === $row['status'] ) {
			return $spent >= $mark ? [ 'burnt' => true ] : [];
		}
		$out = [
			'stop_spend' => $mark,
			'stop_from'  => (string) ( $row['no_orders']['from'] ?? max( $today, (string) ( $row['start_date'] ?? '' ) ) ),
			'stop_spent' => $spent,
		];
		if ( ! empty( $row['no_orders']['cancelled'] ) ) {
			$out['stop_cancelled'] = (int) $row['no_orders']['cancelled'];
		}
		return $spent >= $mark ? $out + [ 'stop_hit' => true ] : $out;
	}

	/** Money to spend without an order before stopping, in whole thousands. */
	private static function burn( int $allowed ): int {
		return max( 1000, (int) round( self::BURN * $allowed, -3 ) );
	}

	/**
	 * The emergency stop in one sentence.
	 *
	 * @param array<string,mixed> $check campaign().
	 * @return string '' = the campaign has none.
	 */
	public static function stop_text( array $check ): string {
		if ( empty( $check['stop_spend'] ) || empty( $check['stop_from'] ) ) {
			return '';
		}
		$from  = AdsEvidence::date( (string) $check['stop_from'] );
		$mark  = self::money( (int) $check['stop_spend'] );
		$spent = (int) ( $check['stop_spent'] ?? 0 );
		$gone  = self::gone( (int) ( $check['stop_cancelled'] ?? 0 ) );
		if ( ! empty( $check['stop_hit'] ) ) {
			return 'Từ ' . $from . ' đã tiêu ' . self::money( $spent ) . ' mà không có đơn nào' . $gone . ', tới mốc ' . $mark . '. Tạm dừng ngay, không đợi ngày xem lại.';
		}
		return ( $spent > 0 ? 'Từ ' . $from . ' đã tiêu ' . self::money( $spent ) . ', chưa có đơn' . $gone . '. Tới ' . $mark . ' mà vẫn chưa có' : 'Tính từ ' . $from . ', tiêu tới ' . $mark . ' mà không có' ) . ' đơn nào thì tạm dừng ngay, không đợi ngày xem lại.';
	}

	/**
	 * Does this campaign run with new settings that the finished numbers do not show yet? Changing them over and over does
	 * not make a trial longer.
	 *
	 * @param array<string,mixed> $row Campaign.
	 */
	private static function on_trial( array $row ): bool {
		return isset( $row['new_settings_days'] ) && max( $row['new_settings_days'], $row['trial_days'] ?? 0 ) < self::CLOSED_FROM;
	}

	/** Days ago, in words. */
	private static function past( int $days ): string {
		return $days > 0 ? $days . ' ngày trước' : 'hôm nay';
	}

	/**
	 * Share of the budget really spent last week, of a campaign that ran the whole week.
	 *
	 * @param array<string,mixed> $row Campaign.
	 */
	private static function used( array $row, string $today ): ?int {
		$budget = (int) ( $row['budget'] ?? 0 );
		$day    = (string) ( $row['first_day'] ?? '' );
		if ( 'ongoing' !== ( $row['status'] ?? '' ) || $budget < 1 || '' === $day || AdsMetrics::between( $day, $today ) < 7 || ( $row['restarted_days'] ?? 7 ) < 7 ) {
			return null; // Tuần qua có ngày nghỉ: không tiêu vì không chạy, không phải vì ít người thấy.
		}
		return (int) round( (int) ( $row['d7']['spent'] ?? 0 ) * 100 / ( $row['d7_budget'] ?? 7 * $budget ) );
	}

	/**
	 * Where this campaign loses buyers compared with the shop's own average, the worst first.
	 *
	 * @param array<string,mixed>     $row     Campaign.
	 * @param array<string,mixed>     $sum     Its numbers in the stretch judged.
	 * @param array<string,mixed>     $check   Numbers worked out so far.
	 * @param array<string,mixed>     $product Product.
	 * @param array<string,int|float> $mark    benchmark().
	 * @param int                     $value   Value of one order.
	 * @return array<int,array{0:string,1:float,2:string}> Key of POINTS, how far below the mark, sentence.
	 */
	private static function funnel( array $row, array $sum, array $check, array $product, array $mark, int $value ): array {
		$out  = [];
		$used = $check['budget_used_percent'] ?? null;
		$high = (float) ( $product['shopee_roas']['high'] ?? 0 );
		if ( null !== $used && $used < 50 ) {
			$goal  = (float) ( $row['roas_target'] ?? 0 );
			$why   = $high > 0 && $goal > $high ? ' ROAS mục tiêu ' . self::number( $goal ) . ' đang cao hơn mức cao nhất Shopee gợi ý (' . self::number( $high ) . ').' : '';
			$way   = $goal > 0 && ! empty( $check['roas_safe'] ) && empty( $check['target_low'] ) && self::LOSS !== $check['result'] && empty( $check['likely_loss'] ) && ! self::on_trial( $row ) ? ' Muốn hiện nhiều hơn: ' . self::slow( $goal, (float) $check['roas_safe'] ) : ''; // Đang lỗ thì hiện nhiều hơn chỉ lỗ nhiều hơn.
			$out[] = [ 'views', $used / 100, 'Tuần qua chỉ tiêu ' . $used . '% ngân sách: quảng cáo ít được hiện, không phải thiếu tiền.' . $why . $way ];
		}
		$enough = (int) ( $sum['clicks'] ?? 0 ) >= self::CLICKS;
		if ( (int) ( $sum['views'] ?? 0 ) >= self::VIEWS && ! empty( $mark['ctr'] ) && (float) ( $sum['ctr'] ?? 0 ) < self::WEAK * $mark['ctr'] ) {
			$out[] = [ 'click', (float) ( $sum['ctr'] ?? 0 ) / $mark['ctr'], 'Cứ 100 lượt xem có ' . self::number( (float) ( $sum['ctr'] ?? 0 ) ) . ' lượt bấm, cả shop ' . self::number( (float) $mark['ctr'] ) . ': ảnh bìa, giá hoặc tên chưa đủ kéo khách bấm, hoặc quảng cáo hiện cho người không cần.' ];
		}
		if ( $enough && ! empty( $mark['cost_per_click'] ) && ! empty( $check['cost_per_click'] ) && $check['cost_per_click'] * self::WEAK > $mark['cost_per_click'] ) {
			$out[] = [ 'cost', $mark['cost_per_click'] / $check['cost_per_click'], 'Mỗi lượt bấm tốn ' . self::money( $check['cost_per_click'] ) . ', cả shop ' . self::money( (int) $mark['cost_per_click'] ) . ': đang tranh chỗ với nhiều đối thủ, hoặc ROAS mục tiêu thấp nên máy trả giá cao.' ];
		}
		$lost = ! empty( $check['cancelled_orders'] ); // Khách có đặt rồi hủy: không phải vào xem rồi bỏ.
		if ( $enough && ! $lost && ! empty( $mark['order_rate'] ) && (float) ( $check['order_rate'] ?? 0 ) < self::WEAK * $mark['order_rate'] ) {
			$out[] = [ 'buy', (float) ( $check['order_rate'] ?? 0 ) / $mark['order_rate'], 'Cứ 100 lượt bấm ra ' . self::number( (float) ( $check['order_rate'] ?? 0 ) ) . ' đơn, cả shop ' . self::number( (float) $mark['order_rate'] ) . ': khách vào xem rồi bỏ, thường vì giá, ảnh trong bài, ít đánh giá hoặc thiếu kích cỡ.' ];
		}
		if ( ! empty( $mark['ads_order_value'] ) && $value > 0 && $value < self::WEAK * $mark['ads_order_value'] ) {
			$out[] = [ 'value', $value / $mark['ads_order_value'], 'Mỗi đơn khoảng ' . self::money( $value ) . ', cả shop ' . self::money( (int) $mark['ads_order_value'] ) . ': đơn nhỏ nên khó gánh tiền quảng cáo; nên bán theo bộ hoặc mua kèm.' ];
		}
		if ( $lost ) {
			$out[] = [ 'cancel', -1.0, 'Shopee ghi ' . $check['cancelled_orders'] . ' đơn của chính món này nhưng ' . ( $check['cancelled_orders'] > 1 ? 'tất cả đều' : 'đơn đó đã' ) . ' bị hủy: doanh số và ROAS Shopee báo không có thật.' ];
		} elseif ( isset( $product['cancel_percent'], $mark['cancel_percent'] ) && $product['cancel_percent'] >= $mark['cancel_percent'] + 10 ) {
			$out[] = [ 'cancel', ( 100 - $product['cancel_percent'] ) / max( 1, 100 - $mark['cancel_percent'] ), self::number( (float) $product['cancel_percent'] ) . '% tiền đơn của món này bị hủy, cả shop ' . self::number( (float) $mark['cancel_percent'] ) . '%.' ];
		}
		usort(
			$out,
			static function ( array $a, array $b ): int {
				return $a[1] <=> $b[1];
			}
		);
		return $out;
	}

	/**
	 * Is it getting better or worse?
	 *
	 * @param array<string,mixed> $row Campaign.
	 */
	private static function trend( array $row ): string {
		$new = (float) ( $row['d28']['roas'] ?? 0 );
		$old = (float) ( $row['d90']['roas'] ?? 0 );
		if ( ! empty( $row['d28']['cancelled_orders'] ) || ! empty( $row['d90']['cancelled_orders'] ) || (int) ( $row['d28']['orders'] ?? 0 ) < 5 || $old <= 0 || (int) ( $row['d90']['spent'] ?? 0 ) <= (int) ( $row['d28']['spent'] ?? 0 ) || abs( $new / $old - 1 ) < 0.25 ) {
			return '';
		}
		return 'ROAS 28 ngày qua ' . self::number( $new ) . ', ' . ( $new > $old ? 'tốt lên' : 'kém đi' ) . ' so với 90 ngày ' . self::number( $old ) . '.';
	}

	/**
	 * Verdicts the numbers allow (keys of AdsReport::VERDICTS), the best one first: the AI chooses among them and says why,
	 * the plugin takes the first one. allow() then drops what AdviceGuard would refuse.
	 *
	 * @param array<string,mixed> $row   Campaign.
	 * @param array<string,mixed> $check campaign().
	 * @return string[]
	 */
	public static function verdicts( array $row, array $check ): array {
		$status = (string) ( $row['status'] ?? '' );
		$result = (string) ( $check['result'] ?? self::UNSURE );
		$loss   = self::LOSS === $result;
		$low    = ! empty( $check['target_low'] );
		$never  = ! empty( $row['loses_without_ads'] ); // Có đơn cũng lỗ: cài đặt nào cũng vô ích.
		$likely = ! empty( $check['likely_loss'] );
		$trial  = self::on_trial( $row );
		if ( ! in_array( $status, self::LIVE, true ) ) {
			return [ 'off' ];
		}
		if ( 'paused' === $status ) {
			$new = ! empty( $row['changed_at_rest'] ); // Đã sửa trong lúc nghỉ thì đáng thử lại.
			if ( $never || ! empty( $check['unfit'] ) || ( $low && empty( $check['roas_next'] ) ) ) {
				return [ 'off', 'fix' ];
			}
			if ( $low ) {
				return $loss && ! $new ? [ 'off', 'fix' ] : [ 'fix', 'off' ];
			}
			if ( ( $loss || $likely || ! empty( $check['burnt'] ) ) && ! $new ) {
				return [ 'off', 'fix' ];
			}
			// Mới có một hai đơn mà ROAS dưới hòa vốn: chưa kết luận được, nhưng cũng chưa có lý do để bật lại.
			$behind = isset( $check['cost_per_order'] ) && self::PROFIT !== $result && ( $check['back_per_100'] ?? 100 ) < 100;
			return ( $behind || ! empty( $check['hold'] ) ) && ! $new ? [ 'off', 'again', 'fix' ] : [ 'again', 'off', 'fix' ]; // "hold": trước kia lãi, gần đây dưới hòa vốn.
		}
		if ( ! empty( $check['unfit'] ) ) {
			return 'ongoing' === $status ? [ 'stop' ] : [ 'fix', 'stop' ];
		}
		if ( $never || ! empty( $check['stop_hit'] ) ) {
			return $never ? [ 'stop', 'fix' ] : [ 'stop' ];
		}
		if ( $low && ( self::PROFIT !== $result || $trial ) ) {
			// Mục tiêu dưới hòa vốn thì chờ thêm chỉ lỗ thêm, kể cả khi máy đang học.
			return $loss && empty( $check['roas_next'] ) ? [ 'stop', 'fix' ] : [ 'fix', 'stop' ];
		}
		if ( $loss ) {
			// Chạy lại với cài đặt cũ, hoặc đổi mãi vẫn lỗ, thì học thêm cũng vô ích. Cài đặt mới thì được thử tới mốc dừng khẩn.
			$learns = ! empty( $row['learning'] ) && empty( $row['same_settings'] ) && empty( $row['trial_changes'] );
			return $trial || $learns ? [ 'wait', 'stop', 'fix' ] : [ 'stop', 'fix' ];
		}
		if ( 'scheduled' === $status ) {
			return [ 'wait', 'fix' ];
		}
		if ( ! empty( $row['learning'] ) ) {
			return [ 'wait' ];
		}
		if ( $likely ) {
			return $trial ? [ 'wait', 'fix', 'stop' ] : [ 'fix', 'stop', 'wait' ];
		}
		if ( self::PROFIT !== $result ) {
			return [ 'keep', 'wait', 'fix' ];
		}
		if ( $trial ) {
			return [ 'keep', 'wait', 'fix' ]; // Lãi là của cài đặt cũ.
		}
		if ( $low || ! empty( $check['hold'] ) ) {
			return [ 'keep', 'fix' ];
		}
		// Tiền đang có còn chưa tiêu hết thì thêm ngân sách chưa đổi được gì.
		return ( $check['budget_used_percent'] ?? 100 ) < self::BUDGET_FULL ? [ 'keep', 'more', 'fix' ] : [ 'more', 'keep', 'fix' ];
	}

	/**
	 * Drop the verdicts nobody could follow: more money that the owner's limits, the stock or AdviceGuard refuse, a paused
	 * campaign that may not run, a ROAS goal that may not be set today. The reason stays in "hold".
	 *
	 * @param array<string,mixed> $dossier date, limits, account, shop, campaigns (with "check") and products of AdsDossier.
	 * @return array<int,array<string,mixed>> Campaigns.
	 */
	public static function allow( array $dossier ): array {
		$rows = (array) ( $dossier['campaigns'] ?? [] );
		foreach ( $rows as $id => $row ) {
			$check   = (array) ( $row['check'] ?? [] );
			$product = (array) ( $dossier['products'][ $row['item_id'] ?? 0 ] ?? [] );
			$drop    = [];
			$ask     = static function ( array $what ) use ( $row, $id, $dossier ): string {
				// Loại tự chọn sản phẩm và chiến dịch hẹn giờ chỉ chỉnh được trong Kênh Marketing: vẫn khuyên, người bán tự bấm bên đó.
				return 'auto' === ( $row['ad_type'] ?? '' ) || 'scheduled' === ( $row['status'] ?? '' ) ? '' : AdviceGuard::check( $what + [ 'campaign_id' => $id ], $dossier )['problem'];
			};
			if ( in_array( 'more', $check['verdicts'] ?? [], true ) ) {
				$next = self::budget_next( $row, (array) ( $dossier['limits'] ?? [] ), (array) ( $dossier['account'] ?? [] ) );
				$why  = self::short_stock( $product );
				$why  = '' !== $why || $next < 1 ? $why : $ask(
					[
						'action' => AdviceGuard::BUDGET,
						'budget' => $next,
					]
				);
				if ( '' !== $why || $next < 1 ) {
					$drop[]        = 'more';
					$check['hold'] = '' !== $why ? $why : 'Ngân sách đã tới hạn mức đang đặt.';
				} else {
					$check['budget_next'] = $next;
				}
			}
			if ( in_array( 'again', $check['verdicts'] ?? [], true ) ) {
				$why = $ask( [ 'action' => AdviceGuard::RESUME ] );
				if ( '' !== $why ) {
					$drop[]        = 'again';
					$check['hold'] = $why;
				}
			}
			if ( isset( $check['roas_next'] ) ) {
				$why = $ask(
					[
						'action' => AdviceGuard::ROAS,
						'roas'   => $check['roas_next'],
					]
				);
				if ( '' !== $why ) {
					unset( $check['roas_next'] );
				}
			}
			if ( $drop ) {
				$check['verdicts'] = array_values( array_diff( $check['verdicts'], $drop ) );
			}
			if ( isset( $check['target_text'] ) ) {
				$check['target_text'] = self::goal_text( $check, (string) ( $check['verdicts'][0] ?? '' ) );
			}
			$rows[ $id ]['check'] = $check;
		}
		return $rows;
	}

	/**
	 * The budget one step up, within the owner's limits.
	 *
	 * @param array<string,mixed> $row     Campaign.
	 * @param array<string,mixed> $limits  Section "limits".
	 * @param array<string,mixed> $account Section "account".
	 * @return int Đồng, 0 = there is no step up worth making.
	 */
	private static function budget_next( array $row, array $limits, array $account ): int {
		$budget = (int) ( $row['budget'] ?? 0 );
		$next   = max( self::MIN_BUDGET, AdviceGuard::round_budget( $budget * ( 1 + AdviceGuard::MAX_CHANGE / 100 ) ) );
		$next   = ! empty( $limits['budget_max'] ) ? min( $next, (int) $limits['budget_max'] ) : $next;
		$room   = isset( $account['room_per_day'] ) ? $budget + (int) $account['room_per_day'] : $next;
		$next   = min( $next, intdiv( max( 0, $room ), AdviceGuard::BUDGET_STEP ) * AdviceGuard::BUDGET_STEP );
		return $budget > 0 && $next >= $budget * 1.05 ? $next : 0;
	}

	/**
	 * @param array<string,mixed> $product Product, [] = unknown.
	 * @return string '' = enough in stock, or not known.
	 */
	private static function short_stock( array $product ): string {
		$daily = (int) ( $product['sold_28'] ?? 0 ) / 28;
		if ( ! isset( $product['stock'] ) || $daily <= 0 || $product['stock'] >= self::STOCK_DAYS * $daily ) {
			return '';
		}
		$days = (int) floor( $product['stock'] / $daily );
		return 'Tồn chỉ đủ ' . ( $days > 0 ? 'khoảng ' . $days . ' ngày bán' : 'chưa tới một ngày bán' ) . ': nhập thêm hàng trước khi tăng ngân sách.';
	}

	/**
	 * Is this day too early to look back at the campaign?
	 *
	 * @param string              $verdict Key of AdsReport::VERDICTS.
	 * @param array<string,mixed> $check   campaign().
	 */
	public static function too_early( string $verdict, array $check, string $day ): bool {
		return in_array( $verdict, self::WATCHED, true ) && '' !== $day && $day < (string) ( $check['review_from'] ?? '' );
	}

	/**
	 * What a verdict means for this campaign in numbers, when the AI gave none that may be used.
	 *
	 * @param string              $verdict Key of AdsReport::VERDICTS.
	 * @param array<string,mixed> $row     Campaign with "check".
	 * @return array{do:string,watch:string,check_on:string}
	 */
	public static function order( string $verdict, array $row, string $today ): array {
		$check    = (array) ( $row['check'] ?? [] );
		$status   = (string) ( $row['status'] ?? '' );
		$budget   = (int) ( $row['budget'] ?? 0 );
		$safe     = (float) ( $check['roas_safe'] ?? 0 );
		$even     = (float) ( $row['break_even_roas'] ?? $check['roas_break_even'] ?? $safe * self::SAFE );
		$next     = (int) ( $check['budget_next'] ?? max( self::MIN_BUDGET, AdviceGuard::round_budget( $budget * 1.2 ) ) );
		$loss     = self::LOSS === ( $check['result'] ?? '' );
		$hold     = ! empty( $check['hold'] ) ? ' ' . $check['hold'] : '';
		$do       = [
			'more'  => $budget > 0 ? 'Tăng ngân sách lên ' . self::money( $next ) . ' mỗi ngày' . ( $next > $budget * 1.21 ? ', mức thấp nhất của Shopee.' : ' (mỗi lần thêm tối đa 20%).' ) : 'Tăng ngân sách tối đa 20%.',
			'keep'  => 'Giữ nguyên cài đặt' . ( $budget > 0 ? ' và ngân sách ' . self::money( $budget ) . ' mỗi ngày' : '' ) . '.' . ( '' !== $hold ? ' Chưa tăng ngân sách.' . $hold : '' ),
			'fix'   => self::mend( $row, $check ),
			'wait'  => ( 'scheduled' === $status && ! empty( $row['start_date'] ) ? 'Để chiến dịch tự chạy từ ' . AdsEvidence::date( (string) $row['start_date'] ) . ', không chỉnh' : 'Để yên, không chỉnh' ) . ( $loss ? ' và không thêm tiền; tới mốc dừng khẩn thì dừng.' : '.' ) . ( ! empty( $check['missing'][0] ) ? ' ' . $check['missing'][0] : '' ),
			'stop'  => ( 'scheduled' === $status ? 'Đừng để chiến dịch này tự chạy: tắt nó trước ngày bắt đầu.' : 'Tạm dừng chiến dịch này để khỏi lỗ thêm.' ) . ( ! empty( $check['unfit'] ) ? ' ' . $check['unfit'] : '' ),
			'again' => self::rerun( $row, $check ),
			'off'   => 'paused' === $status && '' !== $hold ? 'Để nghỉ, chưa chạy lại.' . $hold : 'Để nghỉ, không chạy lại với cài đặt cũ.',
		];
		$watched  = in_array( $verdict, self::WATCHED, true );
		$check_on = '';
		if ( $watched && '' !== $today ) {
			// Đổi cài đặt hôm nay thì phải đợi đủ 14 ngày đã chốt số tính từ hôm nay.
			$changed  = in_array( $verdict, [ 'more', 'again' ], true ) || ( 'fix' === $verdict && ! empty( $check['roas_next'] ) );
			$check_on = max( AdsMetrics::shift( $today, $changed ? self::CLOSED_FROM : self::TEST_DAYS ), (string) ( $check['review_from'] ?? '' ) );
		}
		$watch = $watched && $even > 0 ? 'ROAS 14 ngày đã chốt số dưới ' . self::number( $even ) . ' thì tạm dừng; từ ' . self::number( $safe ) . ' trở lên thì có thể thêm tối đa 20% ngân sách.' . ( ! empty( $check['cancelled_orders'] ) ? ' Đơn của món này lại bị hủy hết thì tạm dừng, dù ROAS Shopee ghi cao.' : '' ) : '';
		if ( 'fix' === $verdict && 'paused' === $status && '' !== $watch ) {
			$watch = 'Bật lại rồi thì theo dõi: ' . $watch;
		}
		return [
			'do'       => $do[ $verdict ] ?? '',
			'watch'    => $watch,
			'check_on' => $check_on,
		];
	}

	/**
	 * What to put right: the ROAS goal when it is too low, then where buyers drop off.
	 *
	 * @param array<string,mixed> $row   Campaign.
	 * @param array<string,mixed> $check Its "check".
	 */
	private static function mend( array $row, array $check ): string {
		$rests = 'ongoing' !== ( $row['status'] ?? '' );
		$goal  = (float) ( $row['roas_target'] ?? 0 );
		$next  = (float) ( $check['roas_next'] ?? 0 );
		$weak  = (string) ( $check['signals'][0] ?? '' );
		if ( ! empty( $row['loses_without_ads'] ) ) {
			return 'Tính lại giá bán và giá vốn trước: bán món này đã lỗ, chưa kể tiền quảng cáo.';
		}
		if ( ! empty( $check['unfit'] ) ) {
			return $check['unfit'] . ' Xử lý xong rồi mới chạy quảng cáo.';
		}
		$out = '';
		if ( $next > 0 ) {
			$out = ( $goal > 0 ? 'Nâng ROAS mục tiêu từ ' . self::number( $goal ) . ' lên ' . self::number( $next ) : 'Đặt ROAS mục tiêu ' . self::number( $next ) . ' thay cho kiểu Shopee tự đặt giá' ) . ( $rests ? ' rồi mới chạy lại.' : ', rồi để yên.' );
		} elseif ( ! empty( $check['target_low'] ) ) {
			$out = (string) $check['target_text'];
		}
		if ( '' === $weak ) {
			return '' !== $out ? $out . ( $rests ? '' : ' Chưa thêm tiền.' ) : ( $rests ? 'Xem lại ảnh bìa, giá và bài đăng rồi mới chạy lại.' : 'Chưa thêm tiền; xem lại ảnh bìa, giá và bài đăng trước.' );
		}
		return ltrim( $out . ( $rests ? ' Sửa chỗ yếu nhất trước khi chạy lại. ' : ' Chưa thêm tiền; sửa chỗ yếu nhất trước. ' ) . $weak );
	}

	/**
	 * How to run a paused campaign again.
	 *
	 * @param array<string,mixed> $row   Campaign.
	 * @param array<string,mixed> $check Its "check".
	 */
	private static function rerun( array $row, array $check ): string {
		$goal = (float) ( $row['roas_target'] ?? 0 );
		$next = (float) ( $check['roas_next'] ?? 0 );
		$with = 'Bật lại' . ( $goal > 0 ? ' với ROAS mục tiêu ' . self::number( $goal ) . ' như đang đặt' : '' );
		if ( $next > 0 ) {
			$with = ( $goal > 0 ? 'Nâng ROAS mục tiêu lên ' : 'Đặt ROAS mục tiêu ' ) . self::number( $next ) . ' rồi bật lại';
		}
		return $with . ', theo dõi tới khi có đủ 14 ngày đã chốt số.';
	}

	/* ---------- Một sản phẩm ---------- */

	/**
	 * May this product be advertised, and with which settings?
	 *
	 * @param array<string,mixed>            $product   Product of AdsDossier, with "fit".
	 * @param array<int,array<string,mixed>> $campaigns Campaigns of the dossier.
	 * @param array<string,mixed>            $shop      Section "shop" with "benchmark".
	 * @param array<string,mixed>            $limits    Section "limits".
	 * @return array<string,mixed> can: key of CAN; reasons; the settings when it may run.
	 */
	public static function plan( array $product, array $campaigns, array $shop, array $limits ): array {
		foreach ( [ 'ongoing', 'scheduled', 'paused' ] as $status ) {
			foreach ( (array) ( $product['campaigns'] ?? [] ) as $id ) {
				if ( $status === ( $campaigns[ $id ]['status'] ?? '' ) ) {
					return [
						'can'         => 'paused' === $status ? 'paused' : 'running',
						'campaign_id' => (int) $id,
						'reasons'     => [ 'paused' === $status ? 'Đã có chiến dịch đang tạm dừng: nếu chạy thì bật lại chiến dịch đó, đừng mở mới.' : 'Đang có chiến dịch: chỉnh chiến dịch đó, đừng mở thêm (mỗi sản phẩm chỉ nên nằm trong một chiến dịch).' ],
					];
				}
			}
		}
		$bar   = self::bar( $product, $shop );
		$price = self::price( $product );
		$high  = AdsFit::reach( $product );
		$no    = self::never( $product, $bar, $high );
		if ( $no ) {
			return [
				'can'     => 'skip',
				'reasons' => $no,
			] + ( $bar > 0 ? [ 'roas_break_even' => $bar ] : [] ); // Để lần sau biết mức hòa vốn đã đổi.
		}
		$out = $bar > 0 && $price > 0 ? self::setup( $product, $shop, $limits, $bar, $price ) : [];

		$fix  = self::repairs( $product, $bar );
		$wait = [];
		if ( ! $out ) {
			$wait[] = 'Chưa tính được mức hòa vốn hoặc giá bán nên chưa đặt được ROAS mục tiêu.';
		} else {
			if ( $high > 0 && $out['roas_safe'] > $high * AdsFit::TOO_HIGH ) {
				$wait[] = 'Để không lỗ phải đặt ROAS mục tiêu từ ' . self::number( $out['roas_safe'] ) . ', cao hơn hẳn mức cao nhất Shopee gợi ý (' . self::number( $high ) . '): quảng cáo sẽ gần như không hiện.';
			}
			if ( isset( $out['roas_expected'] ) && $out['roas_expected'] < self::HOPELESS * $bar ) {
				$wait[] = 'Theo ' . $out['expected_from'] . ', ROAS chỉ khoảng ' . self::number( $out['roas_expected'] ) . ', xa mức hòa vốn ' . self::number( $bar ) . '.';
			}
		}
		if ( (int) ( $product['fit']['score'] ?? 100 ) < self::WORTH ) {
			$wait[] = 'Điểm nên chạy ' . (int) $product['fit']['score'] . '/100, thấp hơn mức đáng chạy thử (' . self::WORTH . ').';
		}
		$can = $wait ? 'wait' : ( $fix ? 'fix' : 'run' );
		return self::known(
			[
				'can'     => $can,
				'reasons' => $wait || $fix ? array_slice( array_merge( $wait, $fix ), 0, 6 ) : null,
			]
		) + $out;
	}

	/**
	 * Reasons no setting can make up for.
	 *
	 * @param array<string,mixed> $product Product.
	 * @param float               $high    AdsFit::reach().
	 * @return string[]
	 */
	private static function never( array $product, float $bar, float $high ): array {
		if ( false === ( $product['on_sale'] ?? true ) ) {
			return [ AdsFit::off_sale( $product ) . '.' ];
		}
		if ( isset( $product['stock'] ) && $product['stock'] < 1 ) {
			return [ 'Hết hàng.' ];
		}
		if ( ! empty( $product['loses_without_ads'] ) ) {
			return [ 'Giá bán trừ giá vốn và phí sàn đã không còn lãi.' ];
		}
		if ( $bar > 0 && $high > 0 && $bar > $high * AdsFit::TOO_HIGH ) {
			return [ 'Mức hòa vốn ROAS ' . self::number( $bar ) . ' cao hơn hẳn mức cao nhất Shopee gợi ý (' . self::number( $high ) . '): chạy kiểu nào cũng lỗ.' ];
		}
		return [];
	}

	/**
	 * What to put right before spending on ads.
	 *
	 * @param array<string,mixed> $product Product.
	 * @return string[]
	 */
	private static function repairs( array $product, float $bar ): array {
		$out = [];
		if ( isset( $product['stock'] ) && $product['stock'] < 5 ) {
			$out[] = 'Chỉ còn ' . (int) $product['stock'] . ' món: thêm hàng trước, vì hết hàng giữa chừng là mất công máy học.';
		}
		$told = (array) ( ! empty( $product['ads_all']['spent'] ) ? $product['ads_all'] : ( $product['ads_90'] ?? [] ) );
		$past = self::real( $told );
		if ( ! empty( $told['cancelled_orders'] ) ) {
			$out[] = 'Lần trước chạy ' . self::money( (int) $told['spent'] ) . ', Shopee ghi ' . (int) $told['cancelled_orders'] . ' đơn của món này nhưng ' . ( $told['cancelled_orders'] > 1 ? 'tất cả đều' : 'đơn đó đã' ) . ' bị hủy: tìm hiểu vì sao trước khi chạy lại.';
		} elseif ( $bar > 0 && (int) ( $past['orders'] ?? 0 ) >= self::MIN_ORDERS && (float) ( $past['roas'] ?? 0 ) < $bar ) {
			$out[] = 'Lần trước chạy ' . self::money( (int) $past['spent'] ) . ' được ' . (int) $past['orders'] . ' đơn, ROAS ' . self::number( (float) $past['roas'] ) . ', dưới mức hòa vốn ' . self::number( $bar ) . ': phải sửa nguyên nhân rồi mới chạy lại.';
		}
		if ( (int) ( $product['reviews'] ?? 0 ) >= 3 && (float) ( $product['rating'] ?? 5 ) < 4.5 ) {
			$out[] = 'Điểm đánh giá ' . self::number( (float) $product['rating'] ) . ': xem khách chê gì và sửa trước.';
		}
		$problems = (array) ( $product['listing']['problems'] ?? [] );
		if ( count( $problems ) >= 2 ) {
			$out[] = 'Trang bán: ' . implode( ', ', $problems ) . '.';
		}
		return $out;
	}

	/**
	 * Settings for a new campaign and what to expect of them. Amounts are đồng.
	 *
	 * @param array<string,mixed> $product Product.
	 * @param array<string,mixed> $shop    Section "shop".
	 * @param array<string,mixed> $limits  Section "limits".
	 * @return array<string,mixed>
	 */
	private static function setup( array $product, array $shop, array $limits, float $bar, int $price ): array {
		$hint    = (array) ( $product['shopee_roas'] ?? [] );
		$money   = (array) ( $product['shopee_budget'] ?? [] );
		$safe    = self::safe_roas( $bar );
		$roas    = max( $safe, round( (float) ( $hint['low'] ?? 0 ), 1 ), (float) ( $limits['roas_min'] ?? 0 ) );
		$roas    = ! empty( $limits['roas_max'] ) && $roas > $limits['roas_max'] ? max( $safe, (float) $limits['roas_max'] ) : $roas;
		$least   = max( self::MIN_BUDGET, (int) ( $money['min'] ?? 0 ), (int) ( $limits['budget_min'] ?? 0 ) );
		$most    = (int) ( $limits['budget_max'] ?? 0 );
		$budget  = max( $least, (int) ceil( $price / $roas / 10000 ) * 10000 ); // Đủ cho khoảng một đơn mỗi ngày ở ROAS mục tiêu.
		$budget  = $most > 0 ? max( $least, min( $budget, $most ) ) : $budget;
		$allowed = (int) round( $price / $bar );
		$past    = (array) ( ! empty( $product['ads_90']['clicks'] ) && $product['ads_90']['clicks'] >= self::CLICKS ? $product['ads_90'] : ( $product['ads_all'] ?? [] ) );
		$past    = self::real( $past );
		$own     = (int) ( $past['clicks'] ?? 0 ) >= self::CLICKS;
		$mark    = (array) ( $shop['benchmark'] ?? [] );
		$click   = $own ? (int) round( (int) $past['spent'] / $past['clicks'] ) : (int) ( $mark['cost_per_click'] ?? 0 );
		$rate    = $own ? (float) ( $past['order_rate'] ?? 0 ) : (float) ( $mark['order_rate'] ?? 0 );
		$expect  = $own ? round( (float) ( $past['roas'] ?? 0 ), 2 ) : ( $click > 0 && $rate > 0 ? round( $rate / 100 * $price / $click, 2 ) : null );
		$new     = isset( $product['days_on_shopee'] ) && $product['days_on_shopee'] <= self::NEW_DAYS && empty( $past['spent'] );
		return self::known(
			[
				'bidding'                => $new ? 'gmv_max_auto' : 'gmv_max_roas',
				'roas_break_even'        => $bar,
				'roas_is_floor'          => isset( $product['break_even_roas'] ) ? null : true,
				'roas_safe'              => $safe,
				'roas_suggest'           => $roas,
				'budget_min'             => $least,
				'budget_suggest'         => $budget,
				'cost_per_order_allowed' => $allowed,
				'stop_spend'             => self::burn( $allowed ),
				'test_days'              => self::TEST_DAYS,
				'test_cost'              => self::TEST_DAYS * $budget,
				'orders_needed'          => (int) ceil( self::TEST_DAYS * $budget / max( 1, $allowed ) ),
				'order_rate_needed'      => $click > 0 && $allowed > 0 ? round( $click * 100 / $allowed, 2 ) : null,
				'roas_expected'          => $expect,
				'expected_from'          => null === $expect ? null : ( $own ? 'số cũ của chính món này' : 'tỷ lệ mua và giá mỗi lượt bấm trung bình của shop' ),
			]
		);
	}

	/**
	 * What to look at after 3, 7 and 14 days, and what to do then, in numbers of the plan.
	 *
	 * @param array<string,mixed> $plan   plan().
	 * @param int                 $budget Budget chosen, 0 = the suggested one.
	 * @param float               $roas   ROAS goal chosen, 0 = the suggested one.
	 * @param bool                $auto   Shopee sets the bid by itself: there is no ROAS goal to lower.
	 * @return array<int,array{day:int,text:string}>
	 */
	public static function checkpoints( array $plan, int $budget = 0, float $roas = 0.0, bool $auto = false ): array {
		if ( empty( $plan['roas_break_even'] ) || empty( $plan['cost_per_order_allowed'] ) ) {
			return [];
		}
		$budget  = $budget > 0 ? $budget : (int) $plan['budget_suggest'];
		$roas    = $roas > 0 ? $roas : (float) $plan['roas_suggest'];
		$allowed = (int) $plan['cost_per_order_allowed'];
		$stop    = (int) $plan['stop_spend'];
		$orders  = (int) ceil( self::TEST_DAYS * $budget / $allowed );
		$safe    = (float) $plan['roas_safe'];
		$slow    = $auto ? self::LOOK : self::slow( $roas, $safe );
		return [
			[
				'day'  => 3,
				'text' => 'Chỉ xem quảng cáo có hiện và có tiêu tiền không. Không chỉnh gì: máy đang học.',
			],
			[
				'day'  => 7,
				'text' => 'Đã tiêu từ ' . self::money( $stop ) . ' mà không có đơn nào thì tạm dừng. Tiêu chưa tới nửa ngân sách thì ' . $slow,
			],
			[
				'day'  => self::TEST_DAYS,
				'text' => 'Tiêu khoảng ' . self::money( self::TEST_DAYS * $budget ) . ' thì cần từ ' . $orders . ' đơn (mỗi đơn tốn không quá ' . self::money( $allowed ) . ') mới hòa vốn. ROAS dưới ' . self::number( (float) $plan['roas_break_even'] ) . ' thì dừng; đạt từ ' . self::number( $safe ) . ' thì tăng ngân sách tối đa 20%.',
			],
		];
	}

	/**
	 * What to do with an ad that is hardly shown: a lower ROAS goal shows it more, but never below the one that is safe.
	 *
	 * @param float $roas ROAS goal it has.
	 */
	private static function slow( float $roas, float $safe ): string {
		if ( $roas > $safe + 0.05 ) {
			return 'hạ ROAS mục tiêu tối đa ' . AdviceGuard::MAX_CHANGE . '%, nhưng không dưới ' . self::number( $safe ) . '.';
		}
		return 'đừng hạ ROAS mục tiêu, vì ' . self::number( $safe ) . ' đã là mức thấp nhất để không lỗ; ' . self::LOOK;
	}

	/* ---------- Dùng chung ---------- */

	/**
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed> Without what is not known.
	 */
	private static function known( array $row ): array {
		return array_filter(
			$row,
			static function ( $value ): bool {
				return null !== $value;
			}
		);
	}

	private static function number( float $value, int $decimals = 2 ): string {
		return \Opalina\ShopeeSync\Support\Money::number( $value, $decimals );
	}

	private static function money( int $value ): string {
		return AdsEvidence::show( $value, '₫' );
	}
}
