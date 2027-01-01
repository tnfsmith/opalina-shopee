<?php
/**
 * Checks an analysis against the data before it is shown (pure functions). A model asked to check itself mostly agrees
 * with itself; the plugin instead names each mistake exactly (a campaign left out, a verdict the numbers do not allow,
 * a number that belongs to another campaign, a setting under break-even), the AI puts it right once, and what is still
 * wrong is overruled by the plugin's own finding.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

defined( 'ABSPATH' ) || exit;

final class AdsAnswer {

	/** Chiến dịch đã kết thúc phải được nhắc lại: những cái tốn nhiều tiền nhất. */
	const ENDED = 4;

	/** Đã tiêu ít hơn chừng này thì chiến dịch đã kết thúc không đáng kể lại, đồng. */
	const ENDED_SPENT = 200000;

	/** Ngày xem lại và ngày bắt đầu không xa quá chừng này ngày. */
	const FAR_DAYS = 90;

	/** Danh sách có dòng, sửa được từng dòng. */
	const LISTS = [ 'root_causes', 'campaign_reviews', 'flagships', 'next_ads', 'audience', 'events', 'angles', 'product_reviews', 'actions' ];

	/** Tên các phần, để viết cho người đọc. */
	const PARTS = [
		'headline'         => 'Kết luận',
		'summary'          => 'Tóm tắt',
		'root_causes'      => 'Gốc rễ',
		'campaign_reviews' => 'Đánh giá chiến dịch',
		'flagships'        => 'Sản phẩm chủ lực',
		'next_ads'         => 'Món nên chạy',
		'audience'         => 'Khách mục tiêu',
		'events'           => 'Các dịp',
		'angles'           => 'Phân tích đa chiều',
		'product_reviews'  => 'Trang bán',
		'market'           => 'Thị trường',
		'strategy'         => 'Chiến lược',
		'actions'          => 'Đề xuất',
	];

	/** Các ô chữ của một dòng. */
	const TEXTS = [ 'problem', 'detail', 'fix', 'why', 'do', 'watch', 'lesson', 'story', 'goal', 'stop_when', 'before', 'who', 'hook', 'buys', 'worry', 'reach', 'advice', 'finding', 'action', 'listing', 'market', 'title', 'steps', 'risk' ];

	/**
	 * Campaigns the analysis has to say something about: every live one, and the ended ones that cost most.
	 *
	 * @param array<string,mixed> $dossier Dossier.
	 * @return int[]
	 */
	public static function campaigns( array $dossier ): array {
		$live  = [];
		$ended = [];
		foreach ( (array) ( $dossier['campaigns'] ?? [] ) as $id => $row ) {
			$spent = (int) ( $row['all']['spent'] ?? $row['d90']['spent'] ?? 0 );
			if ( in_array( $row['status'] ?? '', AdsDiagnosis::LIVE, true ) ) {
				$live[ $id ] = $spent;
			} elseif ( $spent >= self::ENDED_SPENT ) {
				$ended[ $id ] = $spent;
			}
		}
		arsort( $live );
		arsort( $ended );
		return array_map( 'intval', array_merge( array_keys( $live ), array_slice( array_keys( $ended ), 0, self::ENDED ) ) );
	}

	/**
	 * Every mistake the plugin can prove.
	 *
	 * @param array<string,mixed> $answer  Answer of the AI, not cleaned yet.
	 * @param array<string,mixed> $dossier Dossier.
	 * @param string[]            $parts   Keys of the answer that were asked for.
	 * @return array<int,array{part:string,no:int,text:string}> no: number of the row from 1, 0 = the whole part.
	 */
	public static function errors( array $answer, array $dossier, array $parts ): array {
		$out = [];
		foreach ( $parts as $part ) {
			if ( in_array( $part, self::LISTS, true ) ) {
				foreach ( self::rows( $answer[ $part ] ?? null ) as $i => $row ) {
					foreach ( self::row_errors( $part, $row, $answer, $dossier ) as $text ) {
						$out[] = [
							'part' => $part,
							'no'   => $i + 1,
							'text' => $text,
						];
					}
				}
				foreach ( self::gaps( $part, $answer, $dossier ) as $text ) {
					$out[] = [
						'part' => $part,
						'no'   => 0,
						'text' => $text,
					];
				}
				continue;
			}
			$text = self::flat( $answer[ $part ] ?? '' );
			if ( '' === $text ) {
				if ( in_array( $part, [ 'headline', 'summary', 'strategy' ], true ) ) {
					$out[] = [
						'part' => $part,
						'no'   => 0,
						'text' => 'Để trống.',
					];
				}
				continue;
			}
			foreach ( 'missing' === $part ? [] : self::number_errors( $text, $dossier, $dossier, self::asked( $answer, 0, 0 ) ) as $problem ) {
				$out[] = [
					'part' => $part,
					'no'   => 0,
					'text' => $problem,
				];
			}
		}
		return $out;
	}

	/**
	 * What the list as a whole lacks.
	 *
	 * @param array<string,mixed> $answer  Answer.
	 * @param array<string,mixed> $dossier Dossier.
	 * @return string[]
	 */
	private static function gaps( string $part, array $answer, array $dossier ): array {
		$out = [];
		if ( 'campaign_reviews' === $part ) {
			$said = array_map( 'intval', array_column( self::rows( $answer[ $part ] ?? null ), 'campaign_id' ) );
			foreach ( array_diff( self::campaigns( $dossier ), $said ) as $id ) {
				$out[] = 'Thiếu chiến dịch "' . (string) ( $dossier['campaigns'][ $id ]['name'] ?? '' ) . '" (campaign_id ' . $id . ').';
			}
		}
		if ( 'flagships' === $part ) {
			$said = array_map( 'intval', array_column( self::rows( $answer[ $part ] ?? null ), 'item_id' ) );
			foreach ( (array) ( $dossier['flagships'] ?? [] ) as $row ) {
				if ( ! in_array( (int) $row['item_id'], $said, true ) ) {
					$out[] = 'Thiếu sản phẩm chủ lực "' . $row['name'] . '" (item_id ' . $row['item_id'] . ') do chủ shop chọn.';
				}
			}
		}
		if ( 'actions' === $part ) {
			foreach ( self::rows( $answer['campaign_reviews'] ?? null ) as $row ) {
				$id       = (int) ( is_numeric( $row['campaign_id'] ?? null ) ? $row['campaign_id'] : 0 );
				$campaign = $dossier['campaigns'][ $id ] ?? [];
				$need     = self::need( AdsReport::verdict( $row['verdict'] ?? '' ), (array) ( $campaign['check'] ?? [] ) );
				if ( ! $need || '' !== AdviceGuard::check(
					[
						'action'      => $need[0],
						'campaign_id' => $id,
					] + $need[2],
					$dossier
				)['problem'] || ! in_array( AdsReport::verdict( $row['verdict'] ?? '' ), (array) ( $campaign['check']['verdicts'] ?? [] ), true ) ) {
					continue;
				}
				$found = false;
				foreach ( self::rows( $answer['actions'] ?? null ) as $action ) {
					$found = $found || ( $need[0] === ( $action['action'] ?? '' ) && (int) ( $action['campaign_id'] ?? 0 ) === $id );
				}
				if ( ! $found ) {
					$out[] = 'Chiến dịch "' . (string) ( $campaign['name'] ?? '' ) . '" (campaign_id ' . $id . ') được nhận định "' . AdsReport::VERDICTS[ AdsReport::verdict( $row['verdict'] ) ][0] . '" nhưng không có đề xuất ' . $need[1] . ' đi kèm.';
				}
			}
		}
		return $out;
	}

	/**
	 * The proposal that has to come with a verdict: a verdict that asks for a click needs the button.
	 *
	 * @param array<string,mixed> $check AdsDiagnosis::campaign().
	 * @return array{0:string,1:string,2:array<string,float|int>}|null Action, its name, its values.
	 */
	private static function need( string $verdict, array $check ): ?array {
		if ( 'stop' === $verdict ) {
			return [ AdviceGuard::PAUSE, 'tạm dừng (pause)', [] ];
		}
		if ( 'again' === $verdict ) {
			return [ AdviceGuard::RESUME, 'chạy lại (resume)', [] ];
		}
		if ( 'fix' === $verdict && ! empty( $check['target_low'] ) && ! empty( $check['roas_next'] ) ) {
			return [ AdviceGuard::ROAS, 'đổi ROAS mục tiêu thành ' . AdsEvidence::show( (float) $check['roas_next'] ) . ' (roas)', [ 'roas' => (float) $check['roas_next'] ] ];
		}
		if ( 'more' === $verdict && ! empty( $check['budget_next'] ) ) {
			return [ AdviceGuard::BUDGET, 'tăng ngân sách lên ' . AdsEvidence::show( (int) $check['budget_next'], '₫' ) . ' (budget)', [ 'budget' => (int) $check['budget_next'] ] ];
		}
		return null;
	}

	/**
	 * @param array<string,mixed> $row     One row of a list.
	 * @param array<string,mixed> $answer  The whole answer.
	 * @param array<string,mixed> $dossier Dossier.
	 * @return string[]
	 */
	private static function row_errors( string $part, array $row, array $answer, array $dossier ): array {
		$campaign = (int) ( is_numeric( $row['campaign_id'] ?? null ) ? $row['campaign_id'] : 0 );
		$item     = (int) ( is_numeric( $row['item_id'] ?? null ) ? $row['item_id'] : 0 );
		$out      = [];
		if ( 'campaign_reviews' === $part ) {
			$known = $dossier['campaigns'][ $campaign ] ?? null;
			if ( ! is_array( $known ) ) {
				return [ 'campaign_id ' . $campaign . ' không có trong hồ sơ.' ];
			}
			$out  = self::verdict_errors( $row, $known );
			$live = in_array( $known['status'] ?? '', AdsDiagnosis::LIVE, true );
			if ( $live ) {
				$out = array_merge( $out, self::review_day_errors( $row, (array) ( $known['check'] ?? [] ), $dossier ) );
				foreach ( [ 'do', 'watch', 'why' ] as $key ) {
					if ( '' === self::flat( $row[ $key ] ?? '' ) ) {
						$out[] = 'Thiếu "' . $key . '".';
					}
				}
			}
		}
		foreach ( [ 'do', 'watch', 'stop_when', 'steps' ] as $key ) {
			if ( self::counts_cancelled_twice( implode( "\n", array_map( [ self::class, 'flat' ], (array) ( $row[ $key ] ?? [] ) ) ) ) ) {
				$out[] = 'Mức hòa vốn đã gồm phần đơn bị hủy, nên mốc giữ, dừng hay thêm tiền trong "' . $key . '" phải so với ROAS Shopee ghi, không so với ROAS sau khi bỏ đơn hủy. Muốn nhắc đơn hủy thì viết thành câu riêng: đơn của món này lại bị hủy hết thì tạm dừng.';
			}
		}
		if ( 'next_ads' === $part || 'flagships' === $part || 'product_reviews' === $part ) {
			if ( ! isset( $dossier['products'][ $item ] ) ) {
				return [ 'item_id ' . $item . ' không có trong hồ sơ.' ];
			}
		}
		if ( 'next_ads' === $part ) {
			$out = array_column( self::setup_errors( $row, (array) $dossier['products'][ $item ], $dossier ), 1 );
		}
		if ( 'actions' === $part ) {
			$checked = AdviceGuard::check( $row, $dossier );
			if ( '' !== $checked['problem'] ) {
				$out[] = $checked['problem'];
			}
			$out = array_merge( $out, self::against_review( $row, $campaign, $answer ), self::against_plan( $row, $item, $answer ) );
		}
		if ( 'cao' === mb_strtolower( self::flat( $row['confidence'] ?? '' ) ) && ! self::may_be_sure( $campaign, $item, $dossier ) ) {
			$out[] = 'Độ tin cậy "cao" nhưng chưa có giá vốn hoặc chưa đủ số liệu: ghi "vừa" hoặc "thấp".';
		}
		if ( 'audience' !== $part || ! empty( $row['evidence'] ) ) {
			$out = array_merge( $out, self::evidence_errors( $row['evidence'] ?? null, $part, $campaign, $item, $dossier ) );
		}
		return array_merge( $out, self::number_errors( self::row_text( $row ), self::scope( $row, $campaign, $item, $dossier ), $dossier, array_merge( self::asked( $answer, $campaign, $item ), self::own( $row ) ) ) );
	}

	/**
	 * The day to look back has to leave enough days Shopee has finished counting since the last change of the settings.
	 *
	 * @param array<string,mixed> $row     Review.
	 * @param array<string,mixed> $check   AdsDiagnosis::campaign().
	 * @param array<string,mixed> $dossier Dossier.
	 * @return string[]
	 */
	private static function review_day_errors( array $row, array $check, array $dossier ): array {
		$day = self::flat( $row['check_on'] ?? '' );
		$out = self::day_errors( 'check_on', $day, $dossier, true );
		if ( ! $out && AdsDiagnosis::too_early( AdsReport::verdict( $row['verdict'] ?? '' ), $check, $day ) ) {
			$from  = AdsEvidence::date( (string) $check['review_from'] );
			$out[] = 'Ngày "check_on" ' . AdsEvidence::date( $day ) . ' quá sớm: chiến dịch mới chạy hoặc vừa đổi cài đặt, tới ' . $from . ' mới có đủ 14 ngày Shopee đã chốt số. Ghi ' . $from . ' hoặc muộn hơn, sửa cả ngày trong "do" và "watch".';
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $row      Review.
	 * @param array<string,mixed> $campaign Campaign of the dossier.
	 * @return string[]
	 */
	private static function verdict_errors( array $row, array $campaign ): array {
		$may     = (array) ( $campaign['check']['verdicts'] ?? [] );
		$verdict = AdsReport::verdict( $row['verdict'] ?? '' );
		if ( ! $may || in_array( $verdict, $may, true ) ) {
			return [];
		}
		return [ ( '' === $verdict ? 'Chưa chọn nhận định' : 'Nhận định "' . $verdict . '" trái với số liệu' ) . ': ' . (string) ( $campaign['check']['result_text'] ?? '' ) . ' Chỉ được chọn: ' . implode( ', ', $may ) . '.' ];
	}

	/**
	 * Does a rule for the days to come measure the ROAS without cancelled orders? The ROAS to break even holds the share of
	 * orders that are cancelled already, so that would count them twice and stop a campaign that earns.
	 */
	public static function counts_cancelled_twice( string $text ): bool {
		$less = '(?:loại|bỏ|trừ|tách)(?: đi| hết| ra)?(?: các| những| phần)?';
		foreach ( (array) preg_split( '/\n|(?<=[.;!?])\s+/u', $text ) as $sentence ) {
			if ( 1 === preg_match( '/ROAS[^.;]{0,30}' . $less . ' đơn[^.;]{0,20}hủy|' . $less . ' đơn[^.;]{0,20}hủy[^.;]{0,30}ROAS/iu', (string) $sentence ) && 1 === preg_match( '/(?:dưới|từ|trên|đạt|≥|<|>)[^.;]{0,40}\b(?:dừng|giữ|tăng|thêm|nghỉ)/iu', (string) $sentence ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What is wrong with a decision and its settings.
	 *
	 * @param array<string,mixed> $row     Row of next_ads.
	 * @param array<string,mixed> $product Product of the dossier.
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array<int,array{0:string,1:string}> Which field, and why.
	 */
	public static function setup_errors( array $row, array $product, array $dossier ): array {
		$plan     = (array) ( $product['plan'] ?? [] );
		$can      = (string) ( $plan['can'] ?? '' );
		$decision = AdsReport::decision( $row['decision'] ?? '' );
		$why      = implode( ' ', (array) ( $plan['reasons'] ?? [] ) );
		$out      = [];
		if ( '' === $decision ) {
			return [ [ 'decision', 'Chưa chọn quyết định (run, fix, wait, skip).' ] ];
		}
		if ( ! $plan ) {
			return [];
		}
		if ( in_array( $can, [ 'running', 'paused' ], true ) ) {
			return [ [ 'decision', 'Món này đã có chiến dịch: bỏ dòng này, nói ở phần đánh giá chiến dịch.' ] ];
		}
		if ( 'run' === $decision && 'run' !== $can ) {
			$out[] = [ 'decision', 'Quyết định "run" trái với số liệu, plugin xét là "' . $can . '": ' . $why ];
		} elseif ( 'skip' === $can && 'skip' !== $decision ) {
			$out[] = [ 'decision', 'Món này không chạy được: ' . $why . ' Quyết định phải là "skip".' ];
		}
		if ( 'skip' === $decision || 'skip' === $can || empty( $plan['roas_break_even'] ) ) {
			return $out;
		}
		$budget = AdviceGuard::round_budget( $row['budget'] ?? 0 );
		$roas   = AdviceGuard::round_roas( $row['roas'] ?? 0 );
		$max    = (int) ( $dossier['limits']['budget_max'] ?? 0 );
		$auto   = 'auto' === ( $row['bidding'] ?? '' );
		if ( $auto && 'gmv_max_auto' !== ( $plan['bidding'] ?? '' ) ) {
			$out[] = [ 'bidding', 'Món này đã có số liệu hoặc đăng quá 30 ngày: đặt ROAS mục tiêu (bidding "roas"), để tự động là tiêu hết ngân sách dù lỗ.' ];
		}
		if ( 'run' === $decision && $budget < 1 ) {
			$out[] = [ 'budget', 'Thiếu ngân sách mỗi ngày.' ];
		} elseif ( $budget > 0 && $budget < (int) $plan['budget_min'] ) {
			$out[] = [ 'budget', 'Ngân sách dưới mức thấp nhất ' . AdsEvidence::show( (int) $plan['budget_min'], '₫' ) . '.' ];
		} elseif ( $max > 0 && $budget > $max ) {
			$out[] = [ 'budget', 'Ngân sách vượt hạn mức ' . AdsEvidence::show( $max, '₫' ) . ' mỗi chiến dịch.' ];
		}
		$high = (float) ( $product['shopee_roas']['high'] ?? 0 );
		if ( ! $auto && 'run' === $decision && $roas <= 0 ) {
			$out[] = [ 'roas', 'Thiếu ROAS mục tiêu.' ];
		} elseif ( $roas > 0 && $roas < (float) $plan['roas_safe'] - 0.05 ) {
			$out[] = [ 'roas', 'ROAS mục tiêu ' . AdsEvidence::show( $roas ) . ' dưới mức an toàn ' . AdsEvidence::show( (float) $plan['roas_safe'] ) . ': Shopee thường chỉ đạt 80–120% mục tiêu nên dễ lỗ.' ];
		} elseif ( $roas > 0 && $high > 0 && $roas > $high * AdsFit::TOO_HIGH ) {
			$out[] = [ 'roas', 'ROAS mục tiêu cao hơn 125% mức cao nhất Shopee gợi ý (' . AdsEvidence::show( $high ) . '), quảng cáo sẽ gần như không hiện.' ];
		}
		if ( 'run' === $decision || ! empty( $row['from'] ) ) {
			foreach ( self::day_errors( 'from', $row['from'] ?? null, $dossier, false ) as $text ) {
				$out[] = [ 'from', $text ];
			}
		}
		if ( ! empty( $row['to'] ) && ! empty( $row['from'] ) && (string) self::flat( $row['to'] ) <= (string) self::flat( $row['from'] ) ) {
			$out[] = [ 'to', 'Ngày kết thúc phải sau ngày bắt đầu.' ];
		}
		return $out;
	}

	/**
	 * A proposal that says the opposite of the review of the same campaign.
	 *
	 * @param array<string,mixed> $row    Proposal.
	 * @param array<string,mixed> $answer Answer.
	 * @return string[]
	 */
	private static function against_review( array $row, int $campaign, array $answer ): array {
		foreach ( self::rows( $answer['campaign_reviews'] ?? null ) as $review ) {
			if ( ! $campaign || (int) ( $review['campaign_id'] ?? 0 ) !== $campaign ) {
				continue;
			}
			$verdict = AdsReport::verdict( $review['verdict'] ?? '' );
			$action  = (string) ( $row['action'] ?? '' );
			if ( AdviceGuard::PAUSE === $action && in_array( $verdict, [ 'more', 'keep', 'wait' ], true ) ) {
				return [ 'Đề xuất tạm dừng, nhưng phần đánh giá lại ghi "' . AdsReport::VERDICTS[ $verdict ][0] . '".' ];
			}
			if ( AdviceGuard::RESUME === $action && 'off' === $verdict ) {
				return [ 'Đề xuất chạy lại, nhưng phần đánh giá lại ghi "Để nghỉ".' ];
			}
			if ( in_array( $action, [ AdviceGuard::BUDGET, AdviceGuard::ROAS ], true ) && in_array( $verdict, [ 'keep', 'wait', 'stop' ], true ) ) {
				return [ 'Đề xuất chỉnh cài đặt, nhưng phần đánh giá lại ghi "' . AdsReport::VERDICTS[ $verdict ][0] . '".' ];
			}
		}
		return [];
	}

	/**
	 * A new campaign with other settings than the same answer chose for that product.
	 *
	 * @param array<string,mixed> $row    Proposal.
	 * @param array<string,mixed> $answer Answer.
	 * @return string[]
	 */
	private static function against_plan( array $row, int $item, array $answer ): array {
		if ( AdviceGuard::CREATE !== ( $row['action'] ?? '' ) ) {
			return [];
		}
		foreach ( self::rows( $answer['next_ads'] ?? null ) as $plan ) {
			if ( ! $item || (int) ( is_numeric( $plan['item_id'] ?? null ) ? $plan['item_id'] : 0 ) !== $item ) {
				continue;
			}
			$decision = AdsReport::decision( $plan['decision'] ?? '' );
			if ( 'run' !== $decision ) {
				return '' === $decision ? [] : [ 'Đề xuất mở chiến dịch, nhưng phần chọn món lại ghi "' . AdsReport::DECISIONS[ $decision ][0] . '".' ];
			}
			if ( AdviceGuard::round_budget( $row['budget'] ?? 0 ) !== AdviceGuard::round_budget( $plan['budget'] ?? 0 ) || abs( AdviceGuard::round_roas( $row['roas'] ?? 0 ) - AdviceGuard::round_roas( $plan['roas'] ?? 0 ) ) > 0.05 ) {
				return [ 'Ngân sách hoặc ROAS mục tiêu khác với phần chọn món: hai chỗ phải giống nhau.' ];
			}
			return [];
		}
		return [];
	}

	/**
	 * @param mixed               $value   Date.
	 * @param array<string,mixed> $dossier Dossier.
	 * @param bool                $later   It has to be after today.
	 * @return string[]
	 */
	private static function day_errors( string $key, $value, array $dossier, bool $later ): array {
		$day   = self::flat( $value );
		$today = (string) ( $dossier['date'] ?? '' );
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $day, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return [ 'Thiếu ngày "' . $key . '" dạng YYYY-MM-DD.' ];
		}
		if ( '' !== $today && ( $day < $today || ( $later && $day === $today ) || AdsMetrics::between( $today, $day ) > self::FAR_DAYS ) ) {
			return [ 'Ngày "' . $key . '" ' . AdsEvidence::date( $day ) . ' không hợp lý: hôm nay là ' . AdsEvidence::date( $today ) . '.' ];
		}
		return [];
	}

	/**
	 * May an answer about this campaign or product be called sure?
	 *
	 * @param array<string,mixed> $dossier Dossier.
	 */
	private static function may_be_sure( int $campaign, int $item, array $dossier ): bool {
		$check = $dossier['campaigns'][ $campaign ]['check'] ?? null;
		if ( is_array( $check ) ) {
			return 'đủ' === ( $check['data'] ?? '' ) || AdsDiagnosis::LOSS === ( $check['result'] ?? '' );
		}
		$product = $dossier['products'][ $item ] ?? null;
		return ! is_array( $product ) || isset( $product['break_even_roas'] ) || ! empty( $product['loses_without_ads'] ) || 'skip' === ( $product['plan']['can'] ?? '' );
	}

	/**
	 * @param mixed               $paths   Evidence.
	 * @param array<string,mixed> $dossier Dossier.
	 * @return string[]
	 */
	private static function evidence_errors( $paths, string $part, int $campaign, int $item, array $dossier ): array {
		$bad  = [];
		$good = [];
		foreach ( is_array( $paths ) ? $paths : [] as $path ) {
			$path = is_array( $path ) ? ( $path['path'] ?? '' ) : $path;
			$path = is_string( $path ) ? trim( $path ) : '';
			if ( null === AdsEvidence::at( $dossier, $path ) ) {
				$bad[] = $path;
			} else {
				$good[] = $path;
			}
		}
		$out = [];
		if ( $bad ) {
			$out[] = 'Đường dẫn không có trong hồ sơ: ' . implode( ', ', array_slice( $bad, 0, 5 ) ) . '.';
		}
		if ( ! $good ) {
			$out[] = 'Không có căn cứ nào dùng được trong "evidence".';
			return $out;
		}
		$own = [];
		if ( 'campaign_reviews' === $part ) {
			$own = [ 'campaigns.' . $campaign . '.' ];
		} elseif ( $item && in_array( $part, [ 'next_ads', 'flagships', 'product_reviews' ], true ) ) {
			$own = [ 'products.' . $item . '.', 'market.products.' . $item . '.', 'market.facts.products.' . $item . '.' ];
			foreach ( (array) ( $dossier['products'][ $item ]['campaigns'] ?? [] ) as $id ) {
				$own[] = 'campaigns.' . $id . '.';
			}
		}
		foreach ( $own as $start ) {
			foreach ( $good as $path ) {
				if ( 0 === strpos( $path, $start ) ) {
					return $out;
				}
			}
		}
		if ( $own ) {
			$out[] = 'Căn cứ không có con số nào của chính ' . ( 'campaign_reviews' === $part ? 'chiến dịch' : 'sản phẩm' ) . ' này.';
		}
		return $out;
	}

	/* ---------- Đối chiếu số ---------- */

	/**
	 * The part of the dossier a row may take its numbers from: its own campaign and product, the shop as a whole, and
	 * whatever it cites or calls by name.
	 *
	 * @param array<string,mixed> $row     Row.
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array<string,mixed>
	 */
	private static function scope( array $row, int $campaign, int $item, array $dossier ): array {
		if ( ! $campaign && ! $item ) {
			return $dossier;
		}
		$scope = array_diff_key( $dossier, array_flip( [ 'campaigns', 'products', 'market', 'advice' ] ) );
		$item  = $item ? $item : (int) ( $dossier['campaigns'][ $campaign ]['item_id'] ?? 0 );
		$add   = static function ( string $kind, int $id ) use ( &$scope, $dossier ): void {
			if ( isset( $dossier[ $kind ][ $id ] ) ) {
				$scope[ $kind ][ $id ] = $dossier[ $kind ][ $id ];
			}
		};
		$add( 'campaigns', $campaign );
		$add( 'products', $item );
		foreach ( (array) ( $dossier['products'][ $item ]['campaigns'] ?? [] ) as $id ) {
			$add( 'campaigns', (int) $id );
		}
		foreach ( is_array( $row['evidence'] ?? null ) ? $row['evidence'] : [] as $path ) {
			$keys = explode( '.', is_string( $path ) ? $path : '' );
			if ( in_array( $keys[0], [ 'campaigns', 'products' ], true ) && isset( $keys[1] ) ) {
				$add( $keys[0], (int) $keys[1] );
			}
		}
		$text = mb_strtolower( self::row_text( $row ) );
		foreach ( [ 'campaigns', 'products' ] as $kind ) {
			foreach ( (array) ( $dossier[ $kind ] ?? [] ) as $id => $other ) {
				$name = mb_strtolower( mb_substr( (string) ( $other['name'] ?? '' ), 0, 18 ) );
				if ( mb_strlen( $name ) >= 6 && false !== mb_strpos( $text, $name ) ) {
					$add( $kind, (int) $id );
				}
			}
		}
		$market = (array) ( $dossier['market'] ?? [] );
		if ( $market ) {
			$own = $market;
			foreach ( [ 'products' => $market['products'] ?? [], 'facts' => $market['facts']['products'] ?? [] ] as $kind => $rows ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- short map.
				$mine = isset( $rows[ $item ] ) ? [ $item => $rows[ $item ] ] : [];
				if ( 'facts' === $kind ) {
					$own['facts']['products'] = $mine;
				} else {
					$own['products'] = $mine;
				}
			}
			$scope['market'] = $own;
		}
		return $scope;
	}

	/**
	 * Numbers of a text that are not in the data, or belong to something else.
	 *
	 * @param array<string,mixed> $scope   Data the text is about.
	 * @param array<string,mixed> $dossier All data.
	 * @param array<int,float>    $more    Other numbers it may use: the settings it proposes.
	 * @return string[]
	 */
	private static function number_errors( string $text, array $scope, array $dossier, array $more ): array {
		if ( '' === trim( $text ) ) {
			return [];
		}
		$more = array_values( $more );
		$out  = [];
		$here = AdsEvidence::unknown_numbers( $text, $scope, array_merge( $more, self::written( $scope ) ) );
		if ( $here ) {
			$none  = $scope === $dossier ? $here : AdsEvidence::unknown_numbers( $text, $dossier, array_merge( $more, self::written( $dossier ) ) );
			$other = array_diff( $here, $none );
			if ( $none ) {
				$out[] = 'Số không có trong hồ sơ: ' . implode( ', ', array_slice( $none, 0, 6 ) ) . '.';
			}
			if ( $other ) {
				$out[] = 'Số là của chiến dịch hoặc sản phẩm khác: ' . implode( ', ', array_slice( $other, 0, 6 ) ) . '.';
			}
		}
		$wrong = self::wrong_roas( $text, $scope, $more );
		if ( $wrong ) {
			$out[] = 'Không có mức ROAS nào là ' . implode( ', ', array_slice( $wrong, 0, 4 ) ) . ' trong số liệu của phần này; mốc phải lấy từ mức hòa vốn hoặc mức an toàn.';
		}
		return $out;
	}

	/**
	 * "ROAS 5,2" where no ROAS is 5.2.
	 *
	 * @param array<string,mixed> $scope Data.
	 * @param array<int,float>    $more  Numbers it proposes.
	 * @return string[]
	 */
	public static function wrong_roas( string $text, array $scope, array $more = [] ): array {
		$known = $more;
		unset( $scope['shopee_rules'], $scope['market']['policy'], $scope['market']['facts']['policy'], $scope['market']['research']['ads_rules'], $scope['market']['research']['fees'], $scope['market']['research']['news'] ); // "ROAS … 25 đơn", "… 7 ngày" trong quy định không phải mức ROAS của shop.
		self::collect_roas( $scope, false, $known );
		$out = [];
		preg_match_all( '/\bROAS\b([^\d.;\n]{0,40}?)(\d{1,3}(?:[.,]\d{1,2})?)(?![\d.,]*\d|\s*(?:%|₫|đ|đơn|ngày|nghìn|triệu|tr\b|k\b|lượt|tuần|tháng|lần|\/))/iu', $text, $found, PREG_SET_ORDER );
		foreach ( $found as $m ) {
			if ( 1 === preg_match( '/\p{L}\s*$/u', $m[1] ) && 1 === preg_match( '/(ngày|sau|trong|tuần|tháng)\s*$/iu', $m[1] ) ) {
				continue; // "ROAS sau 14 ngày".
			}
			$value = (float) str_replace( ',', '.', $m[2] );
			$near  = false;
			foreach ( $known as $number ) {
				$near = $near || abs( $number - $value ) <= max( 0.051, 0.01 * $value );
			}
			if ( ! $near ) {
				$out[] = $m[2];
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * @param mixed      $data  Data.
	 * @param bool       $roas  Inside something about ROAS.
	 * @param array<int,float> $out   Numbers found.
	 */
	private static function collect_roas( $data, bool $roas, array &$out ): void {
		foreach ( is_array( $data ) ? $data : [] as $key => $value ) {
			$here = $roas || ( is_string( $key ) && false !== strpos( $key, 'roas' ) );
			if ( is_array( $value ) ) {
				$change = isset( $value['what'] ) && 'roas_target' === $value['what'];
				self::collect_roas( $value, $here || $change, $out );
			} elseif ( $here && is_numeric( $value ) ) {
				$out[] = (float) $value;
			} elseif ( is_string( $value ) && false !== stripos( $value, 'ROAS' ) ) {
				// Câu do plugin viết sẵn ("ROAS 2,10 với 25 đơn…") cũng là số có thật.
				// Tiền ("4.836 ₫"), ngày tháng, phần trăm và số đơn thì không phải mức ROAS.
				preg_match_all( '/(?<![\d.,\/])\d{1,3}(?:[.,]\d{1,2})?(?![.,\/]?\d)(?!\s*(?:%|₫|đ\b|đơn\b))/u', $value, $found );
				foreach ( $found[0] as $number ) {
					$out[] = (float) str_replace( ',', '.', $number );
				}
			}
		}
	}

	/**
	 * Numbers inside sentences the plugin wrote itself, prices found on the web and dates left aside.
	 *
	 * @param array<string,mixed> $scope Data.
	 * @return array<int,float>
	 */
	public static function written( array $scope ): array {
		$text = [];
		$bare = [];
		$take = static function ( $value ) use ( &$text, &$bare ): void {
			if ( is_string( $value ) && is_numeric( $value ) ) {
				$bare[] = (float) $value; // Giá trị cũ, mới của một lần đổi cài đặt.
			} elseif ( is_string( $value ) && '' !== $value ) {
				$text[] = $value;
			}
		};
		foreach ( [ 'campaigns', 'products' ] as $kind ) {
			foreach ( (array) ( $scope[ $kind ] ?? [] ) as $row ) {
				$part = [ $row['check'] ?? [], $row['plan'] ?? [], $row['fit']['points'] ?? [], $row['name'] ?? '', $row['product'] ?? '', $row['best_options'] ?? [], $row['listing'] ?? [], $row['search'] ?? [], $row['changes'] ?? [], $row['phases'] ?? [] ];
				array_walk_recursive( $part, $take );
			}
		}
		$rest = [ $scope['market'] ?? [], $scope['events'] ?? [], $scope['advice'] ?? [], $scope['shopee_rules'] ?? [], $scope['shop']['profit_unknown'] ?? '' ];
		array_walk_recursive( $rest, $take );
		return array_map( 'floatval', array_merge( $bare, AdsMarketFacts::numbers( implode( "\n", $text ) ), self::fractions( implode( "\n", $text ) ) ) );
	}

	/**
	 * @return array<int,float> "4,29" → 4.29.
	 */
	private static function fractions( string $text ): array {
		preg_match_all( '/(?<![\d.,])\d{1,3},\d{1,2}(?![\d.,]*\d)/', $text, $found );
		return array_map(
			static function ( string $number ): float {
				return (float) str_replace( ',', '.', $number );
			},
			array_values( array_unique( $found[0] ) )
		);
	}

	/**
	 * Settings the answer itself proposes for a campaign or product: they are new numbers, not wrong ones.
	 *
	 * @param array<string,mixed> $answer Answer.
	 * @return array<int,float>
	 */
	private static function asked( array $answer, int $campaign, int $item ): array {
		$out = [];
		foreach ( [ 'actions', 'next_ads', 'events' ] as $part ) {
			foreach ( self::rows( $answer[ $part ] ?? null ) as $row ) {
				if ( ( ! $campaign && ! $item ) || ( $campaign && (int) ( $row['campaign_id'] ?? 0 ) === $campaign ) || ( $item && (int) ( $row['item_id'] ?? 0 ) === $item ) ) {
					$out = array_merge( $out, self::own( $row ) );
				}
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $row Row.
	 * @return array<int,float>
	 */
	private static function own( array $row ): array {
		$out = [];
		foreach ( [ 'budget', 'roas', 'check_days' ] as $key ) {
			if ( is_numeric( $row[ $key ] ?? null ) && $row[ $key ] > 0 ) {
				$out[] = (float) $row[ $key ];
			}
		}
		return $out;
	}

	/* ---------- Sửa ---------- */

	/**
	 * The mistakes as the AI reads them: the wrong rows with their numbers, and what is wrong with each.
	 *
	 * @param array<int,array{part:string,no:int,text:string}> $errors errors().
	 * @param array<string,mixed>                              $answer Answer.
	 * @return array{loi:array<int,string>,dong:array<string,array<int,array<string,mixed>>>}
	 */
	public static function order( array $errors, array $answer ): array {
		$out = [
			'loi'  => [],
			'dong' => [],
		];
		foreach ( $errors as $error ) {
			$out['loi'][] = $error['part'] . ( $error['no'] ? ' dòng ' . $error['no'] : '' ) . ': ' . $error['text'];
			if ( ! in_array( $error['part'], self::LISTS, true ) ) {
				$out['dong'][ $error['part'] ] = [ [ 'text' => $answer[ $error['part'] ] ?? '' ] ];
				continue;
			}
			$row = self::rows( $answer[ $error['part'] ] ?? null )[ $error['no'] - 1 ] ?? null;
			if ( $row ) {
				$out['dong'][ $error['part'] ][ $error['no'] ] = [ 'no' => $error['no'] ] + $row;
			}
		}
		$out['dong'] = array_map( 'array_values', $out['dong'] );
		return $out;
	}

	/**
	 * The mistakes for people to read: which part, about what, without the keys of the answer.
	 *
	 * @param array<int,array{part:string,no:int,text:string}> $errors  errors().
	 * @param array<string,mixed>                              $answer  Answer.
	 * @param array<string,mixed>                              $dossier Dossier.
	 * @return string[]
	 */
	public static function said( array $errors, array $answer, array $dossier ): array {
		$out = [];
		foreach ( $errors as $error ) {
			$part  = $error['part'];
			$row   = $error['no'] ? ( self::rows( $answer[ $part ] ?? null )[ $error['no'] - 1 ] ?? [] ) : [];
			$about = self::flat( $row['title'] ?? $row['problem'] ?? $row['who'] ?? $row['name'] ?? '' );
			if ( 'actions' !== $part ) {
				$campaign = is_numeric( $row['campaign_id'] ?? null ) ? (int) $row['campaign_id'] : 0;
				$item     = is_numeric( $row['item_id'] ?? null ) ? (int) $row['item_id'] : 0;
				$about    = (string) ( $dossier['campaigns'][ $campaign ]['name'] ?? $dossier['products'][ $item ]['name'] ?? $about );
			}
			$out[] = ( self::PARTS[ $part ] ?? 'Phần khác' ) . ( '' !== $about ? ' "' . mb_strimwidth( $about, 0, 60, '…' ) . '"' : '' ) . ': ' . self::plain( $error['text'], $part );
		}
		return array_values( array_unique( $out ) );
	}

	/** One mistake without the keys of the answer. */
	public static function plain( string $text, string $part ): string {
		$labels = [
			'flagships' => AdsReport::READY,
			'next_ads'  => AdsReport::DECISIONS,
		][ $part ] ?? AdsReport::VERDICTS;
		$label  = static function ( string $key ) use ( $labels ): string {
			return $labels[ $key ][0] ?? $key;
		};
		$text   = (string) preg_replace( [ '/ \((?:campaign_id|item_id) \d+\)/', '/ \((?:pause|resume|roas|budget|bidding "roas"|run, fix, wait, skip)\)/', '/ trong "evidence"/' ], '', $text );
		$text   = (string) preg_replace( '/^campaign_id \d+ /', 'Chiến dịch này ', $text );
		$text   = (string) preg_replace( '/^item_id \d+ /', 'Sản phẩm này ', $text );
		$text   = (string) preg_replace( '/^Đường dẫn không có trong hồ sơ: .*$/us', 'Có căn cứ trỏ tới số không tồn tại, đã bỏ.', $text );
		$text   = (string) preg_replace_callback(
			'/"([a-z_]+)"/',
			static function ( array $m ) use ( $label ): string {
				$fields = [
					'do'        => 'việc cần làm',
					'watch'     => 'mốc quyết định',
					'why'       => 'lý do',
					'check_on'  => 'xem lại',
					'from'      => 'bắt đầu',
					'to'        => 'kết thúc',
					'stop_when' => 'điều kiện dừng',
					'steps'     => 'các bước',
				];
				return $fields[ $m[1] ] ?? '"' . $label( $m[1] ) . '"';
			},
			$text
		);
		return (string) preg_replace_callback(
			'/Chỉ được chọn: ([a-z, ]+)\./u',
			static function ( array $m ) use ( $label ): string {
				return 'Chỉ được chọn: ' . implode( ', ', array_map( $label, explode( ', ', $m[1] ) ) ) . '.';
			},
			$text
		);
	}

	/**
	 * Put the corrected rows in, each only when it has fewer mistakes than before.
	 *
	 * @param array<string,mixed> $answer  Answer.
	 * @param array<string,mixed> $fixed   Answer of the second look.
	 * @param array<string,mixed> $dossier Dossier.
	 * @param string[]            $parts   Keys that were asked for.
	 * @return array<string,mixed> The better answer.
	 */
	public static function merge( array $answer, array $fixed, array $dossier, array $parts ): array {
		foreach ( $parts as $part ) {
			if ( ! array_key_exists( $part, $fixed ) ) {
				continue;
			}
			if ( ! in_array( $part, self::LISTS, true ) ) {
				$next = [ $part => $fixed[ $part ] ] + $answer;
				if ( '' !== self::flat( $fixed[ $part ] ) && count( self::errors( $next, $dossier, [ $part ] ) ) < count( self::errors( $answer, $dossier, [ $part ] ) ) ) {
					$answer = $next;
				}
				continue;
			}
			$rows = self::rows( $answer[ $part ] ?? null );
			$drop = [];
			foreach ( self::rows( $fixed[ $part ] ) as $row ) {
				$no = is_numeric( $row['no'] ?? null ) ? (int) $row['no'] - 1 : -1;
				$no = isset( $rows[ $no ] ) ? $no : self::same( $part, $row, $rows );
				if ( ! empty( $row['drop'] ) ) {
					if ( 'actions' === $part && $no >= 0 ) {
						$drop[] = $no;
					}
					continue;
				}
				unset( $row['no'], $row['drop'] );
				if ( $no < 0 ) {
					$rows[] = $row;
				} elseif ( count( self::row_errors( $part, $row + $rows[ $no ], $answer, $dossier ) ) < count( self::row_errors( $part, $rows[ $no ], $answer, $dossier ) ) ) {
					$rows[ $no ] = $row + $rows[ $no ];
				}
			}
			$answer[ $part ] = array_values( array_diff_key( $rows, array_flip( $drop ) ) );
		}
		return $answer;
	}

	/**
	 * The row about the same campaign or product.
	 *
	 * @param array<string,mixed>            $row  Corrected row.
	 * @param array<int,array<string,mixed>> $rows Rows there are.
	 * @return int -1 = none.
	 */
	private static function same( string $part, array $row, array $rows ): int {
		$key = 'campaign_reviews' === $part ? 'campaign_id' : ( in_array( $part, [ 'next_ads', 'flagships', 'product_reviews' ], true ) ? 'item_id' : '' );
		if ( '' === $key || empty( $row[ $key ] ) ) {
			return -1;
		}
		foreach ( $rows as $i => $other ) {
			if ( (int) ( $other[ $key ] ?? 0 ) === (int) $row[ $key ] ) {
				return $i;
			}
		}
		return -1;
	}

	/* ---------- Đọc câu trả lời ---------- */

	/**
	 * @param mixed $value Value.
	 * @return array<int,array<string,mixed>>
	 */
	private static function rows( $value ): array {
		return is_array( $value ) ? array_values( array_filter( $value, 'is_array' ) ) : [];
	}

	/**
	 * @param array<string,mixed> $row Row.
	 */
	private static function row_text( array $row ): string {
		$out = [];
		foreach ( self::TEXTS as $key ) {
			if ( 'action' === $key && isset( AdviceGuard::ACTIONS[ is_string( $row[ $key ] ?? null ) ? $row[ $key ] : '' ] ) ) {
				continue;
			}
			$out[] = self::flat( $row[ $key ] ?? '' );
		}
		return implode( ' . ', array_filter( $out ) );
	}

	/**
	 * @param mixed $value Text, or a list of texts.
	 */
	private static function flat( $value ): string {
		if ( is_array( $value ) ) {
			$out = [];
			array_walk_recursive(
				$value,
				static function ( $text, $key ) use ( &$out ): void {
					if ( is_scalar( $text ) && 0 !== strpos( (string) $text, 'http' ) && 'sources' !== $key ) {
						$out[] = (string) $text;
					}
				}
			);
			return implode( ' . ', $out );
		}
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}
}
