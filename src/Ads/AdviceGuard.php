<?php
/**
 * What may be done with the owner's ads, whoever proposes it (pure functions). Fixed rules, checked when an advice comes
 * in and again with fresh numbers just before it is sent to Shopee.
 *
 * Shopee's own advice is built in: leave a campaign alone while it learns (7 days), never change more than 20% at once.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class AdviceGuard {

	const PAUSE  = 'pause';
	const RESUME = 'resume';
	const BUDGET = 'budget';
	const ROAS   = 'roas';
	const CREATE = 'create';
	const NOTE   = 'note';

	const ACTIONS = [
		self::PAUSE  => 'Tạm dừng',
		self::RESUME => 'Chạy lại',
		self::BUDGET => 'Đổi ngân sách',
		self::ROAS   => 'Đổi ROAS mục tiêu',
		self::CREATE => 'Mở chiến dịch mới',
		self::NOTE   => 'Việc cần làm',
	];

	/** Mỗi lần đổi không quá chừng này phần trăm. */
	const MAX_CHANGE = 20;

	/** Đổi xong phải để yên chừng này ngày. */
	const REST_DAYS = 7;

	/** Ngân sách làm tròn tới 1.000 ₫; Shopee chỉ giữ một số lẻ của ROAS. */
	const BUDGET_STEP = 1000;

	/** Nhận định mà với nó thì không được tiêu thêm tiền. */
	const LOSING = [ 'Đang lỗ', 'Đốt tiền', 'Không nên chạy' ];

	/**
	 * Limits the owner set, 0 = none.
	 *
	 * @return array<string,int|float>
	 */
	public static function limits( Settings $settings ): array {
		return [
			'budget_min' => (int) $settings->get( 'ads_budget_min' ),
			'budget_max' => (int) $settings->get( 'ads_budget_max' ),
			'roas_min'   => (float) $settings->get( 'ads_roas_min' ),
			'roas_max'   => (float) $settings->get( 'ads_roas_max' ),
			'day_cap'    => (int) $settings->get( 'ads_cap_day' ),
			'month_cap'  => (int) $settings->get( 'ads_cap_month' ),
		];
	}

	/**
	 * @param array<string,mixed> $ask     action, campaign_id, item_id, budget, roas, start_date, end_date.
	 * @param array<string,mixed> $dossier AdsDossier::build().
	 * @return array{problem:string,warnings:string[],old:array<string,mixed>,new:array<string,mixed>} problem '' = allowed;
	 *         old, new: status, budget, roas (and item_id, start_date, end_date of a new campaign).
	 */
	public static function check( array $ask, array $dossier ): array {
		$action = (string) ( $ask['action'] ?? '' );
		if ( self::NOTE === $action ) {
			return self::answer( '' );
		}
		if ( ! isset( self::ACTIONS[ $action ] ) ) {
			return self::answer( 'Không có loại việc này.' );
		}
		return self::CREATE === $action ? self::create( $ask, $dossier ) : self::edit( $action, $ask, $dossier );
	}

	/**
	 * @param string[]            $warnings Warnings.
	 * @param array<string,mixed> $old      Values now.
	 * @param array<string,mixed> $next     Values after.
	 * @return array{problem:string,warnings:string[],old:array<string,mixed>,new:array<string,mixed>}
	 */
	private static function answer( string $problem, array $warnings = [], array $old = [], array $next = [] ): array {
		return [
			'problem'  => $problem,
			'warnings' => $warnings,
			'old'      => $old,
			'new'      => $next,
		];
	}

	/**
	 * @param array<string,mixed> $ask     Proposal.
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array{problem:string,warnings:string[],old:array<string,mixed>,new:array<string,mixed>}
	 */
	private static function edit( string $action, array $ask, array $dossier ): array {
		$campaign = $dossier['campaigns'][ (int) ( $ask['campaign_id'] ?? 0 ) ] ?? null;
		if ( ! is_array( $campaign ) ) {
			return self::answer( 'Không có chiến dịch này.' );
		}
		if ( 'auto' === ( $campaign['ad_type'] ?? '' ) ) {
			return self::answer( 'Đây là quảng cáo tự chọn sản phẩm, loại Shopee sắp bỏ. Chỉ chỉnh được trong Kênh Marketing.' );
		}
		$old = [
			'status' => (string) $campaign['status'],
			'budget' => $campaign['budget'] ?? null,
			'roas'   => $campaign['roas_target'] ?? null,
		];
		if ( self::PAUSE === $action ) {
			if ( 'ongoing' !== $old['status'] ) {
				return self::answer( 'Chiến dịch không đang chạy.' );
			}
			return self::answer( '', ! empty( $campaign['learning'] ) ? [ 'Chiến dịch đang trong 7 ngày học, số liệu chưa ổn định.' ] : [], $old, [ 'status' => 'paused' ] + $old );
		}
		if ( self::RESUME === $action ) {
			return self::resume( $campaign, $old, $dossier );
		}
		if ( ! in_array( $old['status'], [ 'ongoing', 'paused' ], true ) ) {
			return self::answer( 'Chiến dịch đã kết thúc, không chỉnh được nữa.' );
		}
		if ( ! empty( $campaign['learning'] ) ) {
			return self::answer( 'Chiến dịch đang trong ' . AdsVerdict::LEARNING_DAYS . ' ngày học. Chỉnh bây giờ là máy học lại từ đầu.' );
		}
		if ( ( $campaign['days_since_change'] ?? self::REST_DAYS ) < self::REST_DAYS ) {
			return self::answer( 'Mới chỉnh ' . $campaign['days_since_change'] . ' ngày trước. Để yên đủ ' . self::REST_DAYS . ' ngày rồi hãy chỉnh tiếp.' );
		}
		return self::BUDGET === $action ? self::budget( $ask, $campaign, $old, $dossier ) : self::roas( $ask, $campaign, $old, $dossier );
	}

	/**
	 * @param array<string,mixed> $campaign Campaign.
	 * @param array<string,mixed> $old      Values now.
	 * @param array<string,mixed> $dossier  Dossier.
	 * @return array{problem:string,warnings:string[],old:array<string,mixed>,new:array<string,mixed>}
	 */
	private static function resume( array $campaign, array $old, array $dossier ): array {
		if ( 'paused' !== $old['status'] ) {
			return self::answer( 'Chiến dịch không đang tạm dừng.' );
		}
		$product = $dossier['products'][ (int) ( $campaign['item_id'] ?? 0 ) ] ?? [];
		$problem = self::unfit( $product );
		$problem = '' !== $problem ? $problem : self::over( (int) $old['budget'], $dossier );
		return self::answer( $problem, self::unknown_profit( $campaign ), $old, [ 'status' => 'ongoing' ] + $old );
	}

	/**
	 * @param array<string,mixed> $ask      Proposal.
	 * @param array<string,mixed> $campaign Campaign.
	 * @param array<string,mixed> $old      Values now.
	 * @param array<string,mixed> $dossier  Dossier.
	 * @return array{problem:string,warnings:string[],old:array<string,mixed>,new:array<string,mixed>}
	 */
	private static function budget( array $ask, array $campaign, array $old, array $dossier ): array {
		$budget = self::round_budget( $ask['budget'] ?? 0 );
		$before = (int) $old['budget'];
		if ( $before < 1 ) {
			return self::answer( 'Chiến dịch này không đặt ngân sách mỗi ngày. Đặt lần đầu trong Kênh Marketing.' );
		}
		if ( $budget === $before ) {
			return self::answer( 'Ngân sách mới giống ngân sách cũ.' );
		}
		// Ngân sách cũ dưới mức thấp nhất của Shopee thì chỉ còn cách nâng thẳng lên mức đó.
		$lift = $before < $budget && $budget === (int) ( $dossier['limits']['shopee_budget_min'] ?? 0 );
		if ( ! $lift && self::too_far( $before, $budget, self::BUDGET_STEP ) ) {
			return self::answer( 'Mỗi lần chỉ đổi tối đa ' . self::MAX_CHANGE . '%.' );
		}
		$hints   = $dossier['products'][ (int) ( $campaign['item_id'] ?? 0 ) ]['shopee_budget'] ?? [];
		$problem = self::budget_range( $budget, $dossier, (int) ( $hints['min'] ?? 0 ) );
		if ( '' === $problem && $budget > $before ) {
			foreach ( self::LOSING as $label ) {
				if ( 0 === strpos( (string) ( $campaign['rule_verdict'] ?? '' ), $label ) ) {
					$problem = 'Chiến dịch này "' . $label . '" theo số liệu, không tăng ngân sách.';
				}
			}
			if ( ! empty( $campaign['check']['stop_hit'] ) ) {
				$problem = 'Chiến dịch này đã tới mốc dừng khẩn, không tăng ngân sách.';
			}
			$problem = '' !== $problem || 'ongoing' !== $old['status'] ? $problem : self::over( $budget - $before, $dossier );
		}
		return self::answer( $problem, $budget > $before ? self::unknown_profit( $campaign ) : [], $old, [ 'budget' => $budget ] + $old );
	}

	/**
	 * @param array<string,mixed> $ask      Proposal.
	 * @param array<string,mixed> $campaign Campaign.
	 * @param array<string,mixed> $old      Values now.
	 * @param array<string,mixed> $dossier  Dossier.
	 * @return array{problem:string,warnings:string[],old:array<string,mixed>,new:array<string,mixed>}
	 */
	private static function roas( array $ask, array $campaign, array $old, array $dossier ): array {
		if ( 0 !== strpos( (string) ( $campaign['bidding'] ?? '' ), 'gmv_max' ) ) {
			return self::answer( 'Chiến dịch này đặt giá thầu bằng tay, không có ROAS mục tiêu.' );
		}
		$roas = self::round_roas( $ask['roas'] ?? 0 );
		if ( null !== $old['roas'] && abs( $roas - (float) $old['roas'] ) < 0.05 ) {
			return self::answer( 'ROAS mục tiêu mới giống mức cũ.' );
		}
		if ( null !== $old['roas'] && self::too_far( (float) $old['roas'], $roas, 0.1 ) ) {
			return self::answer( 'Mỗi lần chỉ đổi tối đa ' . self::MAX_CHANGE . '%.' );
		}
		$problem = self::roas_range( $roas, AdsDiagnosis::bar( $campaign, (array) ( $dossier['shop'] ?? [] ) ), $dossier['products'][ (int) ( $campaign['item_id'] ?? 0 ) ] ?? [], $dossier );
		return self::answer( $problem, self::unknown_profit( $campaign ), $old, [ 'roas' => $roas ] + $old );
	}

	/**
	 * @param array<string,mixed> $ask     Proposal.
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array{problem:string,warnings:string[],old:array<string,mixed>,new:array<string,mixed>}
	 */
	private static function create( array $ask, array $dossier ): array {
		$item    = (int) ( $ask['item_id'] ?? 0 );
		$product = $dossier['products'][ $item ] ?? null;
		if ( ! is_array( $product ) ) {
			return self::answer( 'Không có sản phẩm này trên Shopee.' );
		}
		foreach ( $product['campaigns'] ?? [] as $id ) {
			$status = $dossier['campaigns'][ $id ]['status'] ?? '';
			if ( in_array( $status, [ 'ongoing', 'scheduled', 'paused' ], true ) ) {
				return self::answer( 'paused' === $status ? 'Sản phẩm này đã có một chiến dịch đang tạm dừng. Nên chạy lại chiến dịch đó, vì máy đã học sẵn.' : 'Sản phẩm này đang có chiến dịch chạy.' );
			}
		}
		$budget = self::round_budget( $ask['budget'] ?? 0 );
		$roas   = self::round_roas( $ask['roas'] ?? 0 );
		$today  = (string) $dossier['date'];
		$from   = self::date( $ask['start_date'] ?? '', $today );
		$to     = self::date( $ask['end_date'] ?? '', '' );
		// Hẹn trong mấy ngày đề xuất còn chờ duyệt thì coi như chạy ngay khi duyệt.
		$late = '' === $to && $from > $today && AdsMetrics::between( $today, $from ) > AdviceRepository::FRESH_DAYS ? $from : '';
		if ( '' === $to ) {
			$from = $today; // Shopee: không đặt ngày kết thúc thì phải bắt đầu hôm nay.
		}
		$plan    = (array) ( $product['plan'] ?? [] );
		$reasons = implode( ' ', (array) ( $plan['reasons'] ?? [] ) );
		$problem = self::unfit( $product );
		if ( '' === $problem && in_array( $plan['can'] ?? '', [ 'wait', 'skip' ], true ) ) {
			$problem = 'Số liệu cho thấy chưa nên mở: ' . $reasons;
		}
		if ( '' === $problem && '' !== $late ) {
			$problem = 'Hẹn bắt đầu ' . AdsEvidence::date( $late ) . ' thì phải có ngày kết thúc: không có ngày kết thúc, Shopee cho chạy ngay hôm nay.';
		}
		if ( '' === $problem && ( $from < $today || ( '' !== $to && $to <= $from ) ) ) {
			$problem = 'Ngày bắt đầu hoặc kết thúc không hợp lệ.';
		}
		if ( '' === $problem ) {
			$problem = self::budget_range( $budget, $dossier, (int) ( $product['shopee_budget']['min'] ?? 0 ) );
		}
		if ( '' === $problem ) {
			$problem = self::roas_range( $roas, AdsDiagnosis::bar( $product, (array) ( $dossier['shop'] ?? [] ) ), $product, $dossier );
		}
		if ( '' === $problem ) {
			$problem = self::over( $budget, $dossier );
		}
		return self::answer(
			$problem,
			array_merge( 'fix' === ( $plan['can'] ?? '' ) ? [ 'Nên sửa trước khi mở: ' . $reasons ] : [], self::unknown_profit( $product ) ),
			[],
			[
				'status'     => $from > $today ? 'scheduled' : 'ongoing',
				'budget'     => $budget,
				'roas'       => $roas,
				'item_id'    => $item,
				'start_date' => $from,
				'end_date'   => $to,
			]
		);
	}

	/* ---------- Từng điều kiện ---------- */

	/**
	 * Is this more than MAX_CHANGE percent away? One rounding step is forgiven.
	 *
	 * @param int|float $before Value now.
	 * @param int|float $after  Value after.
	 * @param int|float $step   Rounding step.
	 */
	private static function too_far( $before, $after, $step ): bool {
		return abs( $after - $before ) > $before * self::MAX_CHANGE / 100 + $step / 2;
	}

	/**
	 * @param array<string,mixed> $product Product, [] = unknown.
	 */
	private static function unfit( array $product ): string {
		if ( false === ( $product['on_sale'] ?? true ) ) {
			return 'Sản phẩm không còn đăng bán.';
		}
		if ( isset( $product['stock'] ) && $product['stock'] < 1 ) {
			return 'Sản phẩm đã hết hàng.';
		}
		return empty( $product['loses_without_ads'] ) ? '' : 'Giá bán trừ giá vốn và phí sàn đã không còn lãi, chạy quảng cáo chỉ lỗ thêm.';
	}

	/**
	 * @param array<string,mixed> $dossier Dossier.
	 * @param int                 $least   Smallest budget Shopee takes, 0 = unknown.
	 */
	private static function budget_range( int $budget, array $dossier, int $least ): string {
		$min = max( (int) ( $dossier['limits']['budget_min'] ?? 0 ), (int) ( $dossier['limits']['shopee_budget_min'] ?? 0 ), $least );
		$max = (int) ( $dossier['limits']['budget_max'] ?? 0 );
		if ( $budget < self::BUDGET_STEP ) {
			return 'Thiếu ngân sách mỗi ngày.';
		}
		if ( $min > 0 && $budget < $min ) {
			return 'Ngân sách thấp hơn mức thấp nhất ' . AdsEvidence::show( $min, '₫' ) . '.';
		}
		return $max > 0 && $budget > $max ? 'Ngân sách vượt hạn mức ' . AdsEvidence::show( $max, '₫' ) . ' mỗi chiến dịch.' : '';
	}

	/**
	 * @param float               $even    AdsDiagnosis::bar(), 0 = unknown.
	 * @param array<string,mixed> $product Product, [] = unknown.
	 * @param array<string,mixed> $dossier Dossier.
	 */
	private static function roas_range( float $roas, float $even, array $product, array $dossier ): string {
		$min  = (float) ( $dossier['limits']['roas_min'] ?? 0 );
		$max  = (float) ( $dossier['limits']['roas_max'] ?? 0 );
		$high = AdsFit::reach( $product );
		if ( $roas <= 0 ) {
			return 'Thiếu ROAS mục tiêu.';
		}
		if ( $roas < $even ) {
			return 'ROAS mục tiêu ' . AdsEvidence::show( $roas ) . ' thấp hơn mức hòa vốn ' . AdsEvidence::show( $even ) . ', càng ra đơn càng lỗ.';
		}
		if ( $min > 0 && $roas < $min ) {
			return 'ROAS mục tiêu thấp hơn hạn mức ' . AdsEvidence::show( $min ) . '.';
		}
		if ( $max > 0 && $roas > $max ) {
			return 'ROAS mục tiêu cao hơn hạn mức ' . AdsEvidence::show( $max ) . '.';
		}
		return $high > 0 && $roas > $high * AdsFit::TOO_HIGH ? 'ROAS mục tiêu cao hơn 125% mức cao nhất Shopee gợi ý (' . AdsEvidence::show( $high ) . '), quảng cáo sẽ gần như không hiện.' : '';
	}

	/**
	 * Would the shop be able to spend more than the owner allows?
	 *
	 * @param int                 $more    More budget per day.
	 * @param array<string,mixed> $dossier Dossier.
	 */
	private static function over( int $more, array $dossier ): string {
		$cap = (int) ( $dossier['limits']['day_cap'] ?? 0 );
		$sum = (int) ( $dossier['account']['daily_budget_of_all_ads'] ?? 0 ) + $more;
		if ( $cap > 0 && $sum > $cap ) {
			return 'Tổng ngân sách mỗi ngày sẽ là ' . AdsEvidence::show( $sum, '₫' ) . ', vượt trần ' . AdsEvidence::show( $cap, '₫' ) . '.';
		}
		$month = (int) ( $dossier['limits']['month_cap'] ?? 0 );
		return $month > 0 && (int) ( $dossier['account']['spent_this_month'] ?? 0 ) >= $month ? 'Đã tiêu hết trần của tháng này.' : '';
	}

	/**
	 * @param array<string,mixed> $row Campaign or product.
	 * @return string[]
	 */
	private static function unknown_profit( array $row ): array {
		return empty( $row['profit_unknown'] ) ? [] : [ 'Chưa tính được lãi lỗ: ' . $row['profit_unknown'] . '.' ];
	}

	/**
	 * @param mixed $value Amount in đồng.
	 */
	public static function round_budget( $value ): int {
		return is_numeric( $value ) ? max( 0, (int) round( (float) $value / self::BUDGET_STEP ) ) * self::BUDGET_STEP : 0;
	}

	/**
	 * @param mixed $value ROAS.
	 */
	public static function round_roas( $value ): float {
		return is_numeric( $value ) ? max( 0.0, round( (float) $value, 1 ) ) : 0.0;
	}

	/**
	 * @param mixed $value Y-m-d.
	 */
	private static function date( $value, string $fallback ): string {
		$value = is_string( $value ) ? trim( $value ) : '';
		return preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $value : $fallback;
	}
}
