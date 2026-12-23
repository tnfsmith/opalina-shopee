<?php
/**
 * An answer of the AI, or of an outside agent, made into the report the owner reads (pure functions). Only campaigns and
 * products of the dossier, only numbers the plugin can look up, only pages that were found. Where the answer goes
 * against the numbers the plugin's own finding takes its place, and the report says so.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

defined( 'ABSPATH' ) || exit;

final class AdsReport {

	/**
	 * Cách tính lãi lỗ mà bản phân tích dựa vào; tăng lên khi đổi cách tính, để trang nhắc phân tích lại.
	 * 2: mức hòa vốn theo tỷ lệ đơn hủy của từng món, không lấy của cả shop.
	 */
	const FORMULA = 2;

	/** Mức hòa vốn đổi từ chừng này phần thì nhắc phân tích lại; ít hơn là dao động mỗi ngày của tỷ lệ hủy. */
	const MOVED = 0.05;

	/** Chiến dịch đang tiêu tiền hoặc sắp tiêu tiền. */
	const RUNNING = [ 'ongoing', 'scheduled' ];

	/** Ai viết dòng này. */
	const BY_AI   = 'ai';
	const BY_RULE = 'rule';

	/** Số mục tối đa giữ lại của từng phần trong câu trả lời. */
	const MAX_CAUSES   = 5;
	const MAX_CAMPAIGN = 24;
	const MAX_PRODUCT  = 6;
	const MAX_NEXT     = 10;
	const MAX_AUDIENCE = 4;
	const MAX_ANGLES   = 9;

	/** Nhận định cho một chiến dịch, theo thứ tự nên đọc. */
	const VERDICTS = [
		'more'  => [ 'Thêm tiền', 'ok' ],
		'keep'  => [ 'Giữ', 'ok' ],
		'fix'   => [ 'Sửa', 'warn' ],
		'wait'  => [ 'Chờ số', 'info' ],
		'stop'  => [ 'Dừng', 'bad' ],
		'again' => [ 'Chạy lại', 'ok' ],
		'off'   => [ 'Để nghỉ', 'muted' ],
	];

	/** Việc phải làm ngay đứng trước, việc để yên đứng sau. */
	const URGENT = [ 'stop', 'fix', 'again', 'more', 'wait', 'keep', 'off' ];

	/** What each verdict asks the owner to do, said in full. */
	const VERDICT_MEANINGS = [
		'more'  => 'Thêm tiền: tăng ngân sách vì chiến dịch đang có lãi.',
		'keep'  => 'Giữ: để nguyên cài đặt, theo dõi tiếp.',
		'fix'   => 'Sửa: sửa trang bán hoặc cài đặt rồi chạy tiếp.',
		'wait'  => 'Chờ số: chưa đủ số liệu để kết luận, chờ thêm rồi xét lại.',
		'stop'  => 'Dừng: tạm dừng chiến dịch vì đang lỗ, hoặc vì món này chưa bán được.',
		'again' => 'Chạy lại: bật lại chiến dịch đang tạm dừng, vì số cũ chưa thấy lỗ.',
		'off'   => 'Để nghỉ: chiến dịch đã tắt, nên để tắt, không chạy lại.',
	];

	/** Nên chạy quảng cáo cho sản phẩm hay không. */
	const DECISIONS = [
		'run'  => [ 'Chạy ngay', 'ok' ],
		'fix'  => [ 'Sửa trang rồi chạy', 'warn' ],
		'wait' => [ 'Chưa chạy vội', 'info' ],
		'skip' => [ 'Không chạy', 'muted' ],
	];

	/** Các góc nhìn của phần phân tích đa chiều. */
	const ANGLES = [
		'ads'     => 'Quảng cáo',
		'organic' => 'Bán tự nhiên',
		'listing' => 'Trang bán',
		'price'   => 'Giá và đối thủ',
		'trust'   => 'Đánh giá và lòng tin',
		'cancel'  => 'Hủy đơn',
		'timing'  => 'Thời điểm và dịp',
		'stock'   => 'Tồn kho và sản xuất',
		'policy'  => 'Chính sách và tin tức',
	];

	const MAX_ACTIONS = 12;

	/** Món chủ lực đã sẵn sàng đẩy chưa. */
	const READY = [
		'yes' => [ 'Đẩy được', 'ok' ],
		'fix' => [ 'Sửa rồi đẩy', 'warn' ],
		'no'  => [ 'Chưa xứng', 'bad' ],
	];

	/** Vai của một sản phẩm trong kế hoạch quảng cáo. */
	const ROLES = [
		'main'    => 'Chủ lực',
		'support' => 'Hỗ trợ',
		'season'  => 'Theo dịp',
		'test'    => 'Chạy thử',
	];

	/** Loại chiến dịch trong Kênh Marketing. */
	const TYPES = [
		'single' => 'Một sản phẩm',
		'group'  => 'Nhóm sản phẩm',
		'shop'   => 'Toàn shop',
	];

	/**
	 * @param array<string,mixed> $answer  Answer.
	 * @param array<string,mixed> $dossier The dossier it is about.
	 * @return array{body:array<string,mixed>,actions:array<int,array<string,mixed>>}
	 */
	public static function build( array $answer, array $dossier ): array {
		$accepted = [];
		$rejected = [];
		$seen     = [];
		foreach ( array_slice( self::rows( $answer['actions'] ?? null ), 0, 40 ) as $row ) {
			$made  = self::advice( self::dated( $row, $answer, (string) ( $dossier['date'] ?? '' ) ), $dossier );
			$title = $made['body']['title'];
			$key   = $made['action'] . '|' . $made['campaign_id'] . '|' . $made['item_id'] . '|' . ( AdviceGuard::NOTE === $made['action'] ? $title : '' );
			if ( '' !== $made['problem'] ) {
				$rejected[] = [
					'title'   => $title,
					'problem' => $made['problem'],
				];
			} elseif ( ! isset( $seen[ $key ] ) && count( $accepted ) < self::MAX_ACTIONS ) {
				$seen[ $key ] = true;
				$accepted[]   = $made;
			}
		}
		$pages  = AdsMarket::urls( is_array( $dossier['market'] ?? null ) ? $dossier['market'] : [] );
		$web    = $pages + AdsPolicy::urls();
		$market = is_array( $answer['market'] ?? null ) ? $answer['market'] : [];
		$body   = [
			'headline'    => self::text( $answer['headline'] ?? '', 300 ),
			'summary'     => self::texts( $answer['summary'] ?? null, 6, 500 ),
			'root_causes' => self::causes( $answer['root_causes'] ?? null, $dossier ),
			'campaigns'   => self::campaign_reviews( $answer['campaign_reviews'] ?? null, $dossier ),
			'flagships'   => self::flagships( $answer['flagships'] ?? null, $dossier, $web ),
			'next_ads'    => self::next_ads( $answer['next_ads'] ?? null, $dossier ),
			'audience'    => self::audience( $answer['audience'] ?? null, $dossier, $web ),
			'angles'      => self::angles( $answer['angles'] ?? null, $dossier, $web ),
			'products'    => self::product_reviews( $answer['product_reviews'] ?? null, $dossier, $web ),
			'market'      => array_filter(
				[
					'now'       => self::text( $market['now'] ?? '', 1000 ),
					'next_year' => self::text( $market['next_year'] ?? '', 1000 ),
					'sources'   => self::sources( $market['sources'] ?? null, $web ),
				]
			),
			'facts'       => (array) ( $dossier['market']['facts'] ?? [] ),
			'pages'       => array_slice( $pages, 0, 80, true ),
			'strategy'    => self::text( $answer['strategy'] ?? '', 3000 ),
			'events'      => self::events( $answer['events'] ?? null, $dossier, $web ),
			'missing'     => self::texts( $answer['missing'] ?? null, 8, 300 ),
			'rejected'    => $rejected,
			'coverage'    => $dossier['coverage'] ?? [],
		];

		$body['doubts'] = AdsEvidence::unknown_numbers( self::prose( $body ), $dossier, AdsAnswer::written( $dossier ) );
		return [
			'body'    => $body,
			'actions' => $accepted,
		];
	}

	/**
	 * Was this report written with an older way to work out profit and loss?
	 *
	 * @param array<string,mixed> $body Body of the report.
	 */
	public static function is_outdated( array $body ): bool {
		return (int) ( $body['formula'] ?? 1 ) < self::FORMULA;
	}

	/**
	 * Campaigns and products to advertise whose ROAS to break even is no longer what the report was written with, because a
	 * cost was entered or the share of cancelled orders changed.
	 *
	 * @param array<string,mixed> $body    Body of the report.
	 * @param array<string,mixed> $dossier The dossier of now.
	 * @return array<int,array{name:string,safe:bool,from:float,to:float}> safe = the safe ROAS goal moved, for a report that
	 *         did not keep the ROAS to break even; to 0 = loses money on every order now.
	 */
	public static function moved( array $body, array $dossier ): array {
		$pairs = [];
		foreach ( self::rows( $body['campaigns'] ?? null ) as $row ) {
			$now = (array) ( $dossier['campaigns'][ (int) ( $row['campaign_id'] ?? 0 ) ] ?? [] );
			if ( in_array( $now['status'] ?? '', AdsDiagnosis::LIVE, true ) ) {
				$pairs[] = [ $row, (array) ( $row['check'] ?? [] ), (array) ( $now['check'] ?? [] ), $now ];
			}
		}
		foreach ( self::rows( $body['next_ads'] ?? null ) as $row ) {
			$now     = (array) ( $dossier['products'][ (int) ( $row['item_id'] ?? 0 ) ] ?? [] );
			$pairs[] = [ $row, (array) ( $row['plan'] ?? [] ), [ 'roas_break_even' => $now['break_even_roas'] ?? $now['break_even_roas_at_least'] ?? 0 ], $now ];
		}
		$out = [];
		foreach ( $pairs as [ $row, $old, $new, $now ] ) {
			$name = (string) ( $row['name'] ?? '' );
			$safe = ! isset( $old['roas_break_even'] );
			$key  = $safe ? 'roas_safe' : 'roas_break_even';
			$from = (float) ( $old[ $key ] ?? 0 );
			$to   = empty( $now['loses_without_ads'] ) ? (float) ( $new[ $key ] ?? 0 ) : 0.0;
			if ( $from <= 0 || ( $to <= 0 && ( $safe || empty( $now['loses_without_ads'] ) ) ) || abs( $to / $from - 1 ) < self::MOVED ) {
				continue;
			}
			$out[ $name ] = $out[ $name ] ?? [
				'name' => $name,
				'safe' => $safe,
				'from' => $from,
				'to'   => $to,
			];
		}
		return array_values( $out );
	}

	/**
	 * Was this campaign at rest when it was analysed, and is it spending again now? Then what was written about it no longer
	 * holds, unless the advice was to run it again.
	 *
	 * @param array<string,mixed> $review Row of the report; "status" is the status it had then.
	 * @param string              $status Status now.
	 */
	public static function reopened( array $review, string $status ): bool {
		$then = (string) ( $review['status'] ?? '' );
		return '' !== $then && ! in_array( $then, self::RUNNING, true ) && in_array( $status, self::RUNNING, true ) && 'again' !== self::verdict( $review['verdict'] ?? '' );
	}

	/**
	 * Campaigns that spend money now and did not when the shop was analysed: opened or run again since.
	 *
	 * @param array<string,mixed> $body    Body of the report.
	 * @param array<string,mixed> $dossier The dossier of now.
	 * @return array<int,array{campaign_id:int,name:string,budget:int,was:string,verdict:string}> was = status then, '' = not in
	 *         the report; verdict = what the numbers of today say, key of VERDICTS.
	 */
	public static function started( array $body, array $dossier ): array {
		$old = array_column( self::rows( $body['campaigns'] ?? null ), null, 'campaign_id' );
		$old = count( array_column( $old, 'status' ) ) === count( $old ) ? $old : []; // Bản trước 0.27.0 không ghi trạng thái và có thể bỏ sót chiến dịch.
		$out = [];
		foreach ( $old ? (array) ( $dossier['campaigns'] ?? [] ) : [] as $id => $now ) {
			$status = (string) ( $now['status'] ?? '' );
			if ( isset( $old[ $id ] ) ? self::reopened( $old[ $id ], $status ) : in_array( $status, self::RUNNING, true ) ) {
				$out[] = [
					'campaign_id' => (int) $id,
					'name'        => (string) ( $now['name'] ?? '' ),
					'budget'      => (int) ( $now['budget'] ?? 0 ),
					'was'         => (string) ( $old[ $id ]['status'] ?? '' ),
					'verdict'     => (string) ( $now['check']['verdicts'][0] ?? '' ),
				];
			}
		}
		return $out;
	}

	/**
	 * Settings a review was written about, to know later what changed since.
	 *
	 * @param array<string,mixed> $campaign Campaign.
	 * @return array<string,int|float|string>
	 */
	private static function settings( array $campaign ): array {
		return [
			'roas_target' => (float) ( $campaign['roas_target'] ?? 0 ),
			'budget'      => (int) ( $campaign['budget'] ?? 0 ),
			'bidding'     => (string) ( $campaign['bidding'] ?? '' ),
		];
	}

	/**
	 * What changed in a campaign since it was analysed. A new budget alone does not make the words of the AI wrong, for
	 * Shopee raises budgets by itself on sale days.
	 *
	 * @param array<string,mixed> $review Row of the report; one made before 0.27.6 only knows the status.
	 * @param array<string,mixed> $now    Campaign as it is now.
	 * @return array{what:string[],budget:string,told:bool} what: "ROAS mục tiêu 8,10 → 6,30", the budget left out; told: all of it
	 *         is what the report asked for.
	 */
	public static function changed( array $review, array $now ): array {
		$what    = [];
		$told    = [];
		$then    = (string) ( $review['status'] ?? '' );
		$status  = (string) ( $now['status'] ?? '' );
		$verdict = self::verdict( $review['verdict'] ?? '' );
		// Chiến dịch hẹn giờ tới ngày thì tự chạy, không ai đổi gì.
		if ( '' !== $then && '' !== $status && $then !== $status && [ 'scheduled', 'ongoing' ] !== [ $then, $status ] ) {
			$what[] = 'trạng thái ' . AdsEvidence::show( $then ) . ' → ' . AdsEvidence::show( $status );
			$told[] = in_array( $status, self::RUNNING, true ) ? 'again' === $verdict : 'stop' === $verdict;
		}
		$old = is_array( $review['settings'] ?? null ) ? $review['settings'] : null;
		if ( null === $old ) {
			return [
				'what'   => $what,
				'budget' => '',
				'told'   => [ true ] === $told,
			];
		}
		$new  = self::settings( $now );
		$goal = static function ( float $roas ): string {
			return $roas > 0 ? AdsEvidence::show( $roas ) : 'tự động';
		};
		$from = (float) ( $old['roas_target'] ?? 0 );
		if ( abs( $new['roas_target'] - $from ) >= 0.05 ) {
			$what[] = 'ROAS mục tiêu ' . $goal( $from ) . ' → ' . $goal( $new['roas_target'] );
			$told[] = in_array( $verdict, [ 'fix', 'again' ], true ) && $new['roas_target'] > $from && empty( $now['check']['target_low'] ) && $new['roas_target'] >= (float) ( $review['check']['roas_next'] ?? 0 ) - 0.05;
		} elseif ( $new['bidding'] !== (string) ( $old['bidding'] ?? '' ) ) {
			$what[] = 'cách đặt giá';
			$told[] = false;
		}
		$was    = (int) ( $old['budget'] ?? 0 );
		$budget = $new['budget'] !== $was ? 'ngân sách ' . AdsEvidence::show( $was, '₫' ) . ' → ' . AdsEvidence::show( $new['budget'], '₫' ) : '';
		if ( ! $what && '' !== $budget ) {
			$told[] = 'more' === $verdict && $new['budget'] > $was;
		}
		return [
			'what'   => $what,
			'budget' => $budget,
			'told'   => $told && ! in_array( false, $told, true ),
		];
	}

	/**
	 * Campaigns whose settings or status changed since the analysis, other than by doing what it said: the owner should know
	 * that the AI wrote about something else. Those that run again are told by started().
	 *
	 * @param array<string,mixed> $body    Body of the report.
	 * @param array<string,mixed> $dossier The dossier of now.
	 * @return array<int,array{campaign_id:int,name:string,what:string[],low:bool}> low = the ROAS goal is now below break-even.
	 */
	public static function altered( array $body, array $dossier ): array {
		$out = [];
		foreach ( self::rows( $body['campaigns'] ?? null ) as $row ) {
			$id  = (int) ( $row['campaign_id'] ?? 0 );
			$now = (array) ( $dossier['campaigns'][ $id ] ?? [] );
			if ( ! $now || self::reopened( $row, (string) ( $now['status'] ?? '' ) ) ) {
				continue;
			}
			$change = self::changed( $row, $now );
			if ( $change['what'] && ! $change['told'] ) {
				$out[] = [
					'campaign_id' => $id,
					'name'        => (string) ( $now['name'] ?? '' ),
					'what'        => array_values( array_filter( array_merge( $change['what'], [ $change['budget'] ] ) ) ),
					'low'         => ! empty( $now['check']['target_low'] ),
				];
			}
		}
		return $out;
	}

	/**
	 * The report with the numbers of now. What the plugin wrote by itself is written again. The AI's word on a campaign
	 * stays only while it still holds: when the campaign was run again, stopped or set otherwise since, or when the numbers
	 * of today no longer allow that verdict, the plugin's own finding takes its place and says why. A campaign the report
	 * does not know is added, and each product to advertise takes its plan of today.
	 *
	 * @param array<string,mixed> $body    Body of the report.
	 * @param array<string,mixed> $dossier The dossier of now.
	 * @return array<string,mixed>
	 */
	public static function renewed( array $body, array $dossier ): array {
		if ( ! $body ) {
			return [];
		}
		$rows  = [];
		$seen  = [];
		$today = (string) ( $dossier['date'] ?? '' );
		foreach ( self::rows( $body['campaigns'] ?? null ) as $row ) {
			$id          = (int) ( $row['campaign_id'] ?? 0 );
			$now         = (array) ( $dossier['campaigns'][ $id ] ?? [] );
			$seen[ $id ] = true;

			$rows['campaigns'][] = empty( $now['check']['verdicts'] ) ? $row : self::review_now( $row, $id, $now, $today );
		}
		foreach ( (array) ( $dossier['campaigns'] ?? [] ) as $id => $now ) {
			if ( ! isset( $seen[ $id ] ) && ! empty( $now['check']['verdicts'] ) && in_array( $now['status'] ?? '', AdsDiagnosis::LIVE, true ) ) {
				$rows['campaigns'][] = [ 'note' => 'Bản phân tích gần nhất chưa có chiến dịch này; đây là kết luận plugin tính từ số liệu.' ] + self::by_rule_now( (int) $id, $now, $today, '' );
			}
		}
		foreach ( self::rows( $body['next_ads'] ?? null ) as $row ) {
			$plan = (array) ( $dossier['products'][ (int) ( $row['item_id'] ?? 0 ) ]['plan'] ?? [] );
			if ( ! empty( $plan['campaign_id'] ) ) {
				$row['campaign_id'] = (int) $plan['campaign_id']; // Đã có chiến dịch từ sau lần phân tích: đừng mở thêm.
			} elseif ( $plan ) {
				$row = self::next_now( $row, $plan );
			}
			$rows['next_ads'][] = $row;
		}
		return $rows + $body;
	}

	/**
	 * One row of renewed().
	 *
	 * @param array<string,mixed> $row Row of the report.
	 * @param array<string,mixed> $now Campaign as it is now, with "check".
	 * @return array<string,mixed>
	 */
	private static function review_now( array $row, int $id, array $now, string $today ): array {
		$ai     = self::BY_RULE !== ( $row['by'] ?? '' );
		$live   = in_array( $now['status'] ?? '', AdsDiagnosis::LIVE, true );
		$again  = self::reopened( $row, (string) ( $now['status'] ?? '' ) );
		$change = self::changed( $row, $now );
		$said   = self::verdict( $row['verdict'] ?? '' );
		$holds  = in_array( $said, (array) $now['check']['verdicts'], true );
		if ( ! $change['what'] && ( $live ? $ai && $holds : true ) ) {
			if ( $live && '' !== $change['budget'] ) {
				$row['note'] = trim( ( $row['note'] ?? '' ) . ' Sau lần phân tích đã đổi ' . $change['budget'] . ( $change['told'] ? ', đúng như bản phân tích khuyên' : '' ) . '.' );
			}
			return $row;
		}
		$new = self::by_rule_now( $id, $now, $today, (string) ( $row['check_on'] ?? '' ) );
		if ( $again || $change['what'] || ( $ai && ! $holds ) ) {
			$end  = ' là kết luận plugin tính từ số hôm nay.';
			$what = $again ? array_filter( array_merge( array_slice( $change['what'], 1 ), [ $change['budget'] ] ) ) : $change['what'];
			if ( $again ) {
				$new['note'] = 'Chiến dịch được chạy lại sau lần phân tích' . ( $what ? ', đã đổi ' . implode( ', ', $what ) : '' ) . '. ' . ( $ai ? 'Lời AI viết lúc chiến dịch còn nghỉ nên không dùng nữa; đây' : 'Đây' ) . $end;
			} elseif ( $what ) {
				$new['note'] = 'Sau lần phân tích đã đổi ' . implode( ', ', $what ) . ( $change['told'] ? ', đúng như bản phân tích khuyên' : '' ) . ( '' !== $change['budget'] ? '; ' . $change['budget'] : '' ) . '. ' . ( $ai ? 'Lời AI viết trước khi đổi nên không dùng nữa; đây' : 'Đây' ) . $end;
			} else {
				$new['note'] = ( '' !== $change['budget'] ? 'Sau lần phân tích đã đổi ' . $change['budget'] . ( $change['told'] ? ', đúng như bản phân tích khuyên' : '' ) . '. ' : '' ) . ( '' !== $said ? 'Lúc phân tích AI ghi "' . self::VERDICTS[ $said ][0] . '", số liệu hôm nay đã khác. Đây' : 'Đây' ) . $end;
			}
			$new['lesson']   = (string) ( $row['lesson'] ?? '' );
			$new['story']    = (string) ( $row['story'] ?? '' );
			$new['evidence'] = (array) ( $row['evidence'] ?? [] );
		}
		return $new;
	}

	/**
	 * A product of next_ads with the plan of today. One that may not run any more is not told to run, and one that was out
	 * of the question and is not now says so.
	 *
	 * @param array<string,mixed> $row  Row of the report.
	 * @param array<string,mixed> $plan AdsDiagnosis::plan() of today.
	 * @return array<string,mixed>
	 */
	private static function next_now( array $row, array $plan ): array {
		$never = 'skip' === ( $plan['can'] ?? '' );
		$said  = (string) ( $row['decision'] ?? '' );
		$note  = '';
		if ( $never && 'skip' !== $said && isset( self::DECISIONS[ $said ] ) ) {
			$note = 'Lúc phân tích ghi "' . self::DECISIONS[ $said ][0] . '", nhưng theo số hôm nay thì không nên chạy món này.';
		} elseif ( ! $never && 'skip' === $said && 'skip' === ( $row['plan']['can'] ?? '' ) ) {
			$note = 'Lúc phân tích, plugin xếp món này vào nhóm không chạy được; theo số hôm nay thì không còn như vậy. Bấm Phân tích ngay để AI xét lại.';
		}
		$new = [ 'plan' => $plan ] + ( '' !== $note ? [ 'note' => $note ] : [] );
		return $new + ( $never ? [ 'decision' => 'skip' ] : [] ) + $row;
	}

	/**
	 * Is there anything in it from the one who answered?
	 *
	 * @param array<string,mixed>            $body    Body of build().
	 * @param array<int,array<string,mixed>> $actions Proposals of build().
	 */
	public static function is_empty( array $body, array $actions ): bool {
		return '' === $body['headline'] && ! $body['summary'] && '' === $body['strategy'] && ! $body['root_causes'] && ! $actions;
	}

	/**
	 * What the AI wrote, in one text.
	 *
	 * @param array<string,mixed> $body Body.
	 */
	private static function prose( array $body ): string {
		$out  = array_merge( [ $body['headline'], $body['strategy'] ], $body['summary'] );
		$keys = [
			'root_causes' => [ 'problem', 'detail', 'fix' ],
			'campaigns'   => [ 'why', 'story', 'do', 'watch', 'lesson' ],
			'flagships'   => [ 'why', 'do', 'goal' ],
			'next_ads'    => [ 'why', 'stop_when', 'before', 'who', 'hook' ],
			'audience'    => [ 'who', 'buys', 'worry', 'reach' ],
			'angles'      => [ 'finding', 'lesson', 'action' ],
			'products'    => [ 'listing', 'market', 'fix' ],
			'events'      => [ 'advice' ],
		];
		foreach ( $keys as $part => $names ) {
			foreach ( $body[ $part ] as $row ) {
				foreach ( self::BY_RULE === ( $row['by'] ?? '' ) ? [] : $names as $name ) {
					$out[] = is_array( $row[ $name ] ) ? implode( ' . ', $row[ $name ] ) : $row[ $name ];
				}
			}
		}
		return implode( ' . ', $out );
	}

	/**
	 * @param mixed                $value   Answer.
	 * @param array<string,mixed>  $dossier Dossier.
	 * @param array<string,string> $web     AdsMarket::urls().
	 * @return array<int,array<string,mixed>>
	 */
	private static function events( $value, array $dossier, array $web ): array {
		$out = [];
		foreach ( array_slice( self::rows( $value ), 0, 8 ) as $row ) {
			$out[] = [
				'name'       => self::text( $row['name'] ?? '', 160 ),
				'from'       => self::day( $row['from'] ?? null ),
				'to'         => self::day( $row['to'] ?? null ),
				'items'      => self::items( $row['items'] ?? null, $dossier ),
				'budget'     => is_numeric( $row['budget'] ?? null ) ? max( 0, (int) $row['budget'] ) : 0,
				'advice'     => self::text( $row['advice'] ?? '', 1200 ),
				'confidence' => self::confidence( $row['confidence'] ?? null ),
				'evidence'   => AdsEvidence::collect( $dossier, $row['evidence'] ?? null ),
				'sources'    => self::sources( $row['sources'] ?? null, $web ),
			];
		}
		return $out;
	}

	/**
	 * One proposal, checked.
	 *
	 * @param array<string,mixed> $row     Proposal.
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array{problem:string,action:string,campaign_id:int,item_id:int,body:array<string,mixed>}
	 */
	private static function advice( array $row, array $dossier ): array {
		$action   = is_string( $row['action'] ?? null ) ? sanitize_key( $row['action'] ) : '';
		$campaign = AdviceGuard::CREATE === $action ? 0 : self::id( $row['campaign_id'] ?? 0 );
		$item     = self::id( $row['item_id'] ?? 0 );
		$item     = $item ? $item : (int) ( $dossier['campaigns'][ $campaign ]['item_id'] ?? 0 );
		$checked  = AdviceGuard::check( [ 'action' => $action ] + $row, $dossier );
		$evidence = AdsEvidence::collect( $dossier, $row['evidence'] ?? null, array_filter( [ $campaign, $item ] ) );
		$title    = self::text( $row['title'] ?? '', 200 );
		$why      = self::text( $row['why'] ?? '', 1500 );
		$name     = $dossier['campaigns'][ $campaign ]['name'] ?? $dossier['products'][ $item ]['name'] ?? '';
		$title    = '' !== $title ? $title : trim( ( AdviceGuard::ACTIONS[ $action ] ?? $action ) . ': ' . $name, ': ' );
		$problem  = $checked['problem'];
		if ( '' === $problem && AdviceGuard::NOTE !== $action && ! $evidence ) {
			$problem = 'Không chỉ ra số liệu nào làm căn cứ.';
		}
		if ( '' === $problem && '' === $why ) {
			$problem = 'Không có lý do.';
		}
		$more     = array_filter( array_merge( array_values( $checked['new'] ), [ $row['budget'] ?? null, $row['roas'] ?? null ] ), 'is_numeric' );
		$doubts   = AdsEvidence::unknown_numbers( $why, $dossier, array_map( 'floatval', array_values( $more ) ) );
		$warnings = $checked['warnings'];
		if ( $doubts ) {
			$warnings[] = 'Lời giải thích có số không thấy trong dữ liệu: ' . implode( ', ', array_slice( $doubts, 0, 5 ) ) . '. Hãy tin phần Căn cứ.';
		}
		return [
			'problem'     => $problem,
			'action'      => $action,
			'campaign_id' => $campaign,
			'item_id'     => $item,
			'body'        => [
				'title'      => $title,
				'name'       => (string) $name,
				'why'        => $why,
				'steps'      => self::texts( $row['steps'] ?? null, 6, 300 ),
				'risk'       => self::text( $row['risk'] ?? '', 600 ),
				'confidence' => self::confidence( $row['confidence'] ?? null ),
				'check_days' => max( 1, min( 30, (int) ( is_numeric( $row['check_days'] ?? null ) ? $row['check_days'] : 7 ) ) ),
				'old'        => $checked['old'],
				'new'        => $checked['new'],
				'evidence'   => $evidence,
				'warnings'   => $warnings,
			],
		];
	}

	/**
	 * A new campaign without dates runs on the days the same answer planned for that product.
	 *
	 * @param array<string,mixed> $row    Proposal.
	 * @param array<string,mixed> $answer Answer.
	 * @return array<string,mixed> Proposal.
	 */
	private static function dated( array $row, array $answer, string $today ): array {
		if ( AdviceGuard::CREATE !== ( $row['action'] ?? '' ) || ! empty( $row['start_date'] ) || ! empty( $row['end_date'] ) ) {
			return $row;
		}
		foreach ( self::rows( $answer['next_ads'] ?? null ) as $plan ) {
			$from = self::day( $plan['from'] ?? null );
			if ( self::id( $plan['item_id'] ?? 0 ) !== self::id( $row['item_id'] ?? 0 ) || $from < $today ) {
				continue;
			}
			$to                = self::day( $plan['to'] ?? null );
			$row['start_date'] = $from;
			$row['end_date']   = $to > $from ? $to : null;
			break;
		}
		return $row;
	}

	/**
	 * Root causes: what is really wrong, with the numbers that show it.
	 *
	 * @param mixed               $value   Answer.
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array<int,array{problem:string,detail:string,fix:string,evidence:array<int,array{path:string,text:string}>}>
	 */
	private static function causes( $value, array $dossier ): array {
		$out = [];
		foreach ( self::rows( $value ) as $row ) {
			$problem = self::text( $row['problem'] ?? '', 300 );
			if ( '' === $problem || count( $out ) >= self::MAX_CAUSES ) {
				continue;
			}
			$out[] = [
				'problem'  => $problem,
				'detail'   => self::text( $row['detail'] ?? '', 1200 ),
				'fix'      => self::text( $row['fix'] ?? '', 800 ),
				'evidence' => AdsEvidence::collect( $dossier, $row['evidence'] ?? null ),
			];
		}
		return $out;
	}

	/**
	 * What to do with each campaign and why, in the order that matters. A verdict the numbers do not allow is replaced;
	 * a live campaign the AI forgot gets the plugin's own finding.
	 *
	 * @param mixed               $value   Answer.
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array<int,array<string,mixed>> campaign_id, name, status, settings, by, verdict, why, do, watch, lesson, story, check_on, note, check, evidence.
	 */
	public static function campaign_reviews( $value, array $dossier ): array {
		$made = [];
		foreach ( self::rows( $value ) as $row ) {
			$id       = self::id( $row['campaign_id'] ?? 0 );
			$campaign = $dossier['campaigns'][ $id ] ?? null;
			$story    = self::text( $row['story'] ?? '', 1500 );
			$why      = self::text( $row['why'] ?? '', 900 );
			if ( ! is_array( $campaign ) || isset( $made[ $id ] ) || ( '' === $story && '' === $why ) || count( $made ) >= self::MAX_CAMPAIGN ) {
				continue;
			}
			$verdict = self::verdict( $row['verdict'] ?? '' );
			$entry   = [
				'campaign_id' => $id,
				'name'        => (string) ( $campaign['name'] ?? '' ),
				'status'      => (string) ( $campaign['status'] ?? '' ),
				'settings'    => self::settings( $campaign ),
				'by'          => self::BY_AI,
				'verdict'     => $verdict,
				'why'         => $why,
				'do'          => self::text( $row['do'] ?? '', 800 ),
				'watch'       => self::text( $row['watch'] ?? '', 500 ),
				'lesson'      => self::text( $row['lesson'] ?? '', 400 ),
				'story'       => $story,
				'check_on'    => self::day( $row['check_on'] ?? null ),
				'note'        => '',
				'check'       => (array) ( $campaign['check'] ?? [] ),
				'evidence'    => AdsEvidence::collect( $dossier, $row['evidence'] ?? null, [ $id ] ),
			];
			$may     = (array) ( $campaign['check']['verdicts'] ?? [] );
			if ( $may && ! in_array( $verdict, $may, true ) ) {
				$rule  = AdsDiagnosis::order( $may[0], $campaign, (string) ( $dossier['date'] ?? '' ) );
				$entry = [
					'verdict' => $may[0],
					'do'      => $rule['do'],
					'watch'   => $rule['watch'],
					'note'    => '' === $verdict ? 'AI không chọn nhận định, plugin ghi theo số liệu.' : 'AI ghi "' . self::VERDICTS[ $verdict ][0] . '", nhưng số liệu không cho phép nên plugin đổi thành "' . self::VERDICTS[ $may[0] ][0] . '".',
				] + $entry;
			} elseif ( AdsAnswer::counts_cancelled_twice( $entry['watch'] ) ) {
				$entry['watch'] = AdsDiagnosis::order( $verdict, $campaign, (string) ( $dossier['date'] ?? '' ) )['watch'];
				$entry['note']  = 'AI đặt mốc xem lại theo ROAS sau khi bỏ đơn hủy; mức hòa vốn đã gồm đơn hủy nên plugin viết lại mốc theo ROAS Shopee ghi.';
			}
			$made[ $id ] = self::review_day( $entry, $campaign, (string) ( $dossier['date'] ?? '' ) );
		}
		$out = [];
		foreach ( AdsAnswer::campaigns( $dossier ) as $id ) {
			$campaign = $dossier['campaigns'][ $id ];
			if ( isset( $made[ $id ] ) ) {
				$out[] = $made[ $id ];
				unset( $made[ $id ] );
			} elseif ( ! empty( $campaign['check']['verdicts'] ) ) {
				$out[] = self::by_rule( $id, $campaign, (string) ( $dossier['date'] ?? '' ) );
			}
		}
		$out   = array_merge( $out, array_values( $made ) );
		$first = array_flip( self::URGENT );
		$keys  = [];
		foreach ( $out as $i => $row ) {
			$keys[] = ( $first[ $row['verdict'] ] ?? count( $first ) ) * 1000 + $i; // Cùng mức thì giữ thứ tự: tốn nhiều tiền đứng trước.
		}
		array_multisort( $keys, $out );
		return $out;
	}

	/**
	 * A live campaign always gets a day to look back, and never one before there is something new to see.
	 *
	 * @param array<string,mixed> $entry    Review.
	 * @param array<string,mixed> $campaign Campaign.
	 * @return array<string,mixed> The review.
	 */
	private static function review_day( array $entry, array $campaign, string $today ): array {
		$check = (array) ( $campaign['check'] ?? [] );
		if ( ! in_array( $campaign['status'] ?? '', AdsDiagnosis::LIVE, true ) ) {
			$entry['check_on'] = ''; // Đã kết thúc thì không còn gì để xem lại.
		} elseif ( '' === $entry['check_on'] ) {
			$entry['check_on'] = $check ? AdsDiagnosis::order( $entry['verdict'], $campaign, $today )['check_on'] : '';
		} elseif ( AdsDiagnosis::too_early( $entry['verdict'], $check, $entry['check_on'] ) ) {
			$entry['note']     = trim( $entry['note'] . ' AI hẹn xem lại ngày ' . AdsEvidence::date( $entry['check_on'] ) . '; plugin dời sang ' . AdsEvidence::date( (string) $check['review_from'] ) . ', ngày đầu tiên có đủ 14 ngày Shopee đã chốt số kể từ khi chạy hoặc đổi cài đặt.' );
			$entry['check_on'] = (string) $check['review_from'];
		}
		return $entry;
	}

	/**
	 * Every campaign as the numbers of now put it, for a shop that was never analysed.
	 *
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array<int,array<string,mixed>> Like campaign_reviews().
	 */
	public static function by_numbers( array $dossier ): array {
		$out = [];
		foreach ( (array) ( $dossier['campaigns'] ?? [] ) as $id => $campaign ) {
			if ( ! empty( $campaign['check']['verdicts'] ) && in_array( $campaign['status'] ?? '', AdsDiagnosis::LIVE, true ) ) {
				$out[] = [ 'note' => '' ] + self::by_rule( (int) $id, $campaign, (string) ( $dossier['date'] ?? '' ) );
			}
		}
		return $out;
	}

	/**
	 * A campaign the answer says nothing about, as the numbers alone put it.
	 *
	 * @param array<string,mixed> $campaign Campaign.
	 * @return array<string,mixed>
	 */
	private static function by_rule( int $id, array $campaign, string $today ): array {
		$check   = (array) $campaign['check'];
		$verdict = (string) $check['verdicts'][0];
		$rule    = AdsDiagnosis::order( $verdict, $campaign, $today );
		return [
			'campaign_id' => $id,
			'name'        => (string) ( $campaign['name'] ?? '' ),
			'status'      => (string) ( $campaign['status'] ?? '' ),
			'settings'    => self::settings( $campaign ),
			'by'          => self::BY_RULE,
			'verdict'     => $verdict,
			'why'         => (string) ( $check['result_text'] ?? '' ),
			'do'          => $rule['do'],
			'watch'       => $rule['watch'],
			'lesson'      => '',
			'story'       => '',
			'check_on'    => $rule['check_on'],
			'note'        => 'AI không viết về chiến dịch này; đây là kết luận plugin tính từ số liệu.',
			'check'       => $check,
			'evidence'    => [],
		];
	}

	/**
	 * by_rule() for a page opened on any later day: the day to look back stays where it was, or is the first day there is
	 * something new to see, instead of moving on every day.
	 *
	 * @param array<string,mixed> $campaign Campaign as it is now.
	 * @param string              $day      Day set before, '' = none.
	 * @return array<string,mixed>
	 */
	private static function by_rule_now( int $id, array $campaign, string $today, string $day ): array {
		$out = self::by_rule( $id, $campaign, $today );
		if ( '' !== $out['check_on'] ) {
			$set             = max( $day, (string) ( $campaign['check']['review_from'] ?? '' ) );
			$out['check_on'] = '' !== $set ? $set : $today;
		}
		return $out;
	}

	/**
	 * The products the owner chose to push, or those the AI would choose.
	 *
	 * @param mixed                $value   Answer.
	 * @param array<string,mixed>  $dossier Dossier.
	 * @param array<string,string> $web     AdsMarket::urls().
	 * @return array<int,array<string,mixed>> item_id, name, chosen, by, ready, why, do, goal, evidence, sources.
	 */
	public static function flagships( $value, array $dossier, array $web ): array {
		$chosen = array_map( 'intval', array_column( (array) ( $dossier['flagships'] ?? [] ), 'item_id' ) );
		$made   = [];
		foreach ( self::rows( $value ) as $row ) {
			$id  = self::id( $row['item_id'] ?? 0 );
			$why = self::text( $row['why'] ?? '', 900 );
			if ( ! isset( $dossier['products'][ $id ] ) || isset( $made[ $id ] ) || '' === $why ) {
				continue;
			}
			$ready       = self::text( $row['ready'] ?? '', 10 );
			$ready       = isset( self::READY[ $ready ] ) ? $ready : '';
			$can         = (string) ( $dossier['products'][ $id ]['plan']['can'] ?? '' );
			$ready       = 'skip' === $can ? 'no' : ( 'yes' === $ready && in_array( $can, [ 'fix', 'wait' ], true ) ? 'fix' : $ready );
			$made[ $id ] = [
				'item_id'  => $id,
				'name'     => (string) ( $dossier['products'][ $id ]['name'] ?? '' ),
				'chosen'   => in_array( $id, $chosen, true ),
				'by'       => self::BY_AI,
				'ready'    => $ready,
				'why'      => $why,
				'do'       => self::texts( $row['do'] ?? null, 6, 300 ),
				'goal'     => self::text( $row['goal'] ?? '', 400 ),
				'evidence' => AdsEvidence::collect( $dossier, $row['evidence'] ?? null, [ $id ] ),
				'sources'  => self::sources( $row['sources'] ?? null, $web ),
			];
		}
		$out = [];
		foreach ( $chosen as $id ) {
			if ( isset( $made[ $id ] ) ) {
				$out[] = $made[ $id ];
				unset( $made[ $id ] );
			} elseif ( ! empty( $dossier['products'][ $id ]['plan'] ) ) {
				$plan  = (array) $dossier['products'][ $id ]['plan'];
				$out[] = [
					'item_id'  => $id,
					'name'     => (string) ( $dossier['products'][ $id ]['name'] ?? '' ),
					'chosen'   => true,
					'by'       => self::BY_RULE,
					'ready'    => [
						'run'     => 'yes',
						'running' => 'yes',
						'skip'    => 'no',
					][ $plan['can'] ?? '' ] ?? 'fix',
					'why'      => implode( ' ', (array) ( $plan['reasons'] ?? [ 'Số liệu cho phép chạy quảng cáo.' ] ) ),
					'do'       => [],
					'goal'     => '',
					'evidence' => [],
					'sources'  => [],
				];
			}
		}
		return array_merge( $out, array_slice( array_values( $made ), 0, max( 0, 3 - count( $out ) ) ) );
	}

	/**
	 * Which products to advertise next, and how: only products in the dossier, with settings that do not lose money by
	 * themselves. What is not allowed is replaced by the plugin's own setting, and "fixed" says so.
	 *
	 * @param mixed               $value   Answer.
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array<int,array<string,mixed>>
	 */
	public static function next_ads( $value, array $dossier ): array {
		$web  = AdsMarket::urls( is_array( $dossier['market'] ?? null ) ? $dossier['market'] : [] ) + AdsPolicy::urls();
		$out  = [];
		$seen = [];
		foreach ( self::rows( $value ) as $row ) {
			$id       = self::id( $row['item_id'] ?? 0 );
			$decision = self::decision( $row['decision'] ?? '' );
			$why      = self::text( $row['why'] ?? '', 900 );
			$product  = $dossier['products'][ $id ] ?? null;
			if ( ! is_array( $product ) || isset( $seen[ $id ] ) || '' === $decision || '' === $why || count( $out ) >= self::MAX_NEXT ) {
				continue;
			}
			$plan = (array) ( $product['plan'] ?? [] );
			if ( in_array( $plan['can'] ?? '', [ 'running', 'paused' ], true ) ) {
				continue; // Đã có chiến dịch: nằm ở phần đánh giá chiến dịch.
			}
			$seen[ $id ] = true;
			$entry       = [
				'item_id'    => $id,
				'name'       => (string) ( $product['name'] ?? '' ),
				'by'         => self::BY_AI,
				'role'       => self::one_of( $row['role'] ?? '', self::ROLES ),
				'decision'   => $decision,
				'why'        => $why,
				'before'     => self::texts( $row['before'] ?? null, 5, 300 ),
				'type'       => self::one_of( $row['type'] ?? '', self::TYPES ),
				'bidding'    => 'auto' === ( $row['bidding'] ?? '' ) ? 'auto' : 'roas',
				'budget'     => is_numeric( $row['budget'] ?? null ) ? max( 0, (int) $row['budget'] ) : 0,
				'roas'       => is_numeric( $row['roas'] ?? null ) ? max( 0.0, round( (float) $row['roas'], 2 ) ) : 0.0,
				'from'       => self::day( $row['from'] ?? null ),
				'to'         => self::day( $row['to'] ?? null ),
				'who'        => self::text( $row['who'] ?? '', 500 ),
				'words'      => self::texts( $row['words'] ?? null, 8, 60 ),
				'hook'       => self::text( $row['hook'] ?? '', 400 ),
				'stop_when'  => self::text( $row['stop_when'] ?? '', 500 ),
				'confidence' => self::confidence( $row['confidence'] ?? null ),
				'fixed'      => [],
				'plan'       => $plan,
				'evidence'   => AdsEvidence::collect( $dossier, $row['evidence'] ?? null, [ $id ] ),
				'sources'    => self::sources( $row['sources'] ?? null, $web ),
			];
			$out[]       = self::settle( $entry, $row, $product, $dossier );
		}
		return $out ? $out : self::next_by_rule( $dossier );
	}

	/**
	 * Settings that break a rule, replaced by the plugin's own.
	 *
	 * @param array<string,mixed> $entry   Row being made.
	 * @param array<string,mixed> $row     Row of the answer.
	 * @param array<string,mixed> $product Product.
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array<string,mixed>
	 */
	private static function settle( array $entry, array $row, array $product, array $dossier ): array {
		$plan = (array) $entry['plan'];
		foreach ( AdsAnswer::setup_errors( $row, $product, $dossier ) as [ $field, $text ] ) {
			switch ( $field ) {
				case 'decision':
					$entry['decision'] = (string) $plan['can'];
					$entry['from']     = '';
					$entry['to']       = '';
					break;
				case 'bidding':
					$entry['bidding'] = 'roas';
					break;
				case 'budget':
					$entry['budget'] = (int) ( $plan['budget_suggest'] ?? 0 );
					break;
				case 'roas':
					$entry['roas'] = (float) ( $plan['roas_suggest'] ?? 0 );
					break;
				case 'from':
					$entry['from'] = '';
					break;
				case 'to':
					$entry['to'] = '';
			}
			if ( 'from' !== $field && 'to' !== $field ) {
				$entry['fixed'][] = AdsAnswer::plain( $text, 'next_ads' );
			}
		}
		if ( 'skip' !== $entry['decision'] && ! empty( $plan['roas_break_even'] ) ) {
			$entry['budget'] = $entry['budget'] > 0 ? $entry['budget'] : (int) $plan['budget_suggest'];
			$entry['roas']   = $entry['roas'] > 0 || 'auto' === $entry['bidding'] ? $entry['roas'] : (float) $plan['roas_suggest'];
		}
		if ( 'skip' === $entry['decision'] ) {
			$entry['budget'] = 0;
			$entry['roas']   = 0.0;
		}
		return $entry;
	}

	/**
	 * With nothing usable from the AI: the products the numbers allow, best score first.
	 *
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array<int,array<string,mixed>>
	 */
	private static function next_by_rule( array $dossier ): array {
		$scores = [];
		foreach ( (array) ( $dossier['products'] ?? [] ) as $id => $product ) {
			if ( 'run' === ( $product['plan']['can'] ?? '' ) ) {
				$scores[ $id ] = (int) ( $product['fit']['score'] ?? 0 );
			}
		}
		arsort( $scores );
		$out = [];
		foreach ( array_slice( array_keys( $scores ), 0, 3 ) as $id ) {
			$product = (array) $dossier['products'][ $id ];
			$plan    = (array) $product['plan'];
			$out[]   = [
				'item_id'    => (int) $id,
				'name'       => (string) ( $product['name'] ?? '' ),
				'by'         => self::BY_RULE,
				'role'       => '',
				'decision'   => 'run',
				'why'        => 'Điểm nên chạy ' . $scores[ $id ] . '/100: ' . implode( '; ', array_slice( array_column( (array) ( $product['fit']['points'] ?? [] ), 1 ), 0, 3 ) ) . '.',
				'before'     => [],
				'type'       => 'single',
				'bidding'    => 'gmv_max_auto' === ( $plan['bidding'] ?? '' ) ? 'auto' : 'roas',
				'budget'     => (int) ( $plan['budget_suggest'] ?? 0 ),
				'roas'       => (float) ( $plan['roas_suggest'] ?? 0 ),
				'from'       => '',
				'to'         => '',
				'who'        => '',
				'words'      => [],
				'hook'       => '',
				'stop_when'  => '',
				'confidence' => AdsFit::LOW,
				'fixed'      => [],
				'plan'       => $plan,
				'evidence'   => [],
				'sources'    => [],
			];
		}
		return $out;
	}

	/**
	 * Who to reach, and how.
	 *
	 * @param mixed                $value   Answer.
	 * @param array<string,mixed>  $dossier Dossier.
	 * @param array<string,string> $web     AdsMarket::urls().
	 * @return array<int,array<string,mixed>> who, buys, worry, reach, items, evidence, sources.
	 */
	public static function audience( $value, array $dossier, array $web ): array {
		$out = [];
		foreach ( self::rows( $value ) as $row ) {
			$who   = self::text( $row['who'] ?? '', 300 );
			$reach = self::text( $row['reach'] ?? '', 700 );
			if ( '' === $who || '' === $reach || count( $out ) >= self::MAX_AUDIENCE ) {
				continue;
			}
			$out[] = [
				'who'      => $who,
				'buys'     => self::text( $row['buys'] ?? '', 500 ),
				'worry'    => self::text( $row['worry'] ?? '', 400 ),
				'reach'    => $reach,
				'items'    => self::items( $row['items'] ?? null, $dossier ),
				'evidence' => AdsEvidence::collect( $dossier, $row['evidence'] ?? null ),
				'sources'  => self::sources( $row['sources'] ?? null, $web ),
			];
		}
		return $out;
	}

	/**
	 * @param mixed                      $value   Word of the answer.
	 * @param array<string,array|string> $allowed Keys that count.
	 */
	private static function one_of( $value, array $allowed ): string {
		$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';
		return isset( $allowed[ $value ] ) ? $value : '';
	}

	/**
	 * What to do with a campaign, as one of VERDICTS: the AI writes "giữ", "dừng", "thêm tiền"…
	 *
	 * @param mixed $value Verdict.
	 * @return string Key of VERDICTS, or '' when unclear.
	 */
	public static function verdict( $value ): string {
		$word = is_scalar( $value ) ? mb_strtolower( trim( (string) $value ) ) : '';
		if ( isset( self::VERDICTS[ $word ] ) ) {
			return $word;
		}
		// Theo chữ đầu: "giữ nghỉ" trước "giữ", để "giữ, không tăng" không thành thêm tiền.
		$words = [
			'giữ nghỉ'  => 'off',
			'để nghỉ'   => 'off',
			'nghỉ'      => 'off',
			'chạy lại'  => 'again',
			'bật lại'   => 'again',
			'tạm dừng'  => 'stop',
			'dừng'      => 'stop',
			'thêm tiền' => 'more',
			'tăng'      => 'more',
			'chờ'       => 'wait',
			'sửa'       => 'fix',
			'giữ'       => 'keep',
		];
		foreach ( $words as $text => $key ) {
			if ( 0 === mb_strpos( $word, $text ) ) {
				return $key;
			}
		}
		return '';
	}

	/**
	 * @param mixed $value run | fix | wait | skip, or the Vietnamese words.
	 * @return string Key of DECISIONS, or ''.
	 */
	public static function decision( $value ): string {
		$word = is_scalar( $value ) ? mb_strtolower( trim( (string) $value ) ) : '';
		if ( isset( self::DECISIONS[ $word ] ) ) {
			return $word;
		}
		foreach ( [
			'không' => 'skip',
			'sửa'   => 'fix',
			'chờ'   => 'wait',
			'chạy'  => 'run',
		] as $text => $key ) {
			if ( 0 === mb_strpos( $word, $text ) ) {
				return $key;
			}
		}
		return '';
	}

	/**
	 * The same shop seen from several sides, each with what it teaches and what to do.
	 *
	 * @param mixed                $value   Answer.
	 * @param array<string,mixed>  $dossier Dossier.
	 * @param array<string,string> $web     AdsMarket::urls().
	 * @return array<int,array{angle:string,label:string,finding:string,lesson:string,action:string,evidence:array<int,array{path:string,text:string}>,sources:array<int,array{url:string,title:string}>}>
	 */
	public static function angles( $value, array $dossier, array $web ): array {
		$out  = [];
		$seen = [];
		foreach ( self::rows( $value ) as $row ) {
			$raw     = is_scalar( $row['angle'] ?? null ) ? mb_strtolower( trim( (string) $row['angle'] ) ) : '';
			$angle   = isset( self::ANGLES[ $raw ] ) ? $raw : (string) array_search( $raw, array_map( 'mb_strtolower', self::ANGLES ), true );
			$label   = '' !== $angle ? self::ANGLES[ $angle ] : self::text( $row['angle'] ?? '', 60 );
			$finding = self::text( $row['finding'] ?? '', 700 );
			$key     = '' !== $angle ? $angle : $label;
			if ( '' === $label || '' === $finding || isset( $seen[ $key ] ) || count( $out ) >= self::MAX_ANGLES ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = [
				'angle'    => $angle,
				'label'    => $label,
				'finding'  => $finding,
				'lesson'   => self::text( $row['lesson'] ?? '', 400 ),
				'action'   => self::text( $row['action'] ?? '', 500 ),
				'evidence' => AdsEvidence::collect( $dossier, $row['evidence'] ?? null ),
				'sources'  => self::sources( $row['sources'] ?? null, $web ),
			];
		}
		return $out;
	}

	/**
	 * The listing of each product next to the market, only of products in the dossier.
	 *
	 * @param mixed                $value   Answer.
	 * @param array<string,mixed>  $dossier Dossier.
	 * @param array<string,string> $web     AdsMarket::urls().
	 * @return array<int,array{item_id:int,name:string,listing:string,market:string,fix:string,evidence:array<int,array{path:string,text:string}>,sources:array<int,array{url:string,title:string}>}>
	 */
	private static function product_reviews( $value, array $dossier, array $web ): array {
		$out  = [];
		$seen = [];
		foreach ( self::rows( $value ) as $row ) {
			$id   = self::id( $row['item_id'] ?? 0 );
			$text = [
				'listing' => self::text( $row['listing'] ?? '', 800 ),
				'market'  => self::text( $row['market'] ?? '', 800 ),
				'fix'     => self::text( $row['fix'] ?? '', 800 ),
			];
			if ( ! isset( $dossier['products'][ $id ] ) || isset( $seen[ $id ] ) || ! array_filter( $text ) || count( $out ) >= self::MAX_PRODUCT ) {
				continue;
			}
			$seen[ $id ] = true;
			$out[]       = [
				'item_id' => $id,
				'name'    => (string) ( $dossier['products'][ $id ]['name'] ?? '' ),
			] + $text + [
				'evidence' => AdsEvidence::collect( $dossier, $row['evidence'] ?? null, [ $id ] ),
				'sources'  => self::sources( $row['sources'] ?? null, $web ),
			];
		}
		return $out;
	}

	/**
	 * Web pages cited: only those the search found, so the AI cannot send the owner anywhere else.
	 *
	 * @param mixed                $value List of addresses.
	 * @param array<string,string> $web   AdsMarket::urls().
	 * @return array<int,array{url:string,title:string}>
	 */
	private static function sources( $value, array $web ): array {
		$out = [];
		foreach ( is_array( $value ) ? $value : [ $value ] as $url ) {
			$url = is_array( $url ) ? ( $url['url'] ?? '' ) : $url;
			$url = is_string( $url ) ? trim( $url ) : '';
			if ( isset( $web[ $url ] ) && ! isset( $out[ $url ] ) && count( $out ) < 5 ) {
				$out[ $url ] = [
					'url'   => $url,
					'title' => $web[ $url ],
				];
			}
		}
		return array_values( $out );
	}

	/**
	 * @param mixed $value cao | vừa | thấp, or high | mid | low.
	 * @return string AdsFit::HIGH, MID, LOW or ''.
	 */
	private static function confidence( $value ): string {
		$value = is_string( $value ) ? mb_strtolower( trim( $value ) ) : '';
		$map   = [
			'cao'        => AdsFit::HIGH,
			'high'       => AdsFit::HIGH,
			'vừa'        => AdsFit::MID,
			'trung bình' => AdsFit::MID,
			'mid'        => AdsFit::MID,
			'medium'     => AdsFit::MID,
			'thấp'       => AdsFit::LOW,
			'low'        => AdsFit::LOW,
		];
		return $map[ $value ] ?? '';
	}

	/**
	 * @param mixed $value YYYY-MM-DD.
	 */
	private static function day( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';
		return 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
	}

	/**
	 * @param mixed               $value   Item ids.
	 * @param array<string,mixed> $dossier Dossier.
	 * @return int[] Only products in the dossier.
	 */
	private static function items( $value, array $dossier ): array {
		$out = [];
		foreach ( is_array( $value ) ? $value : [] as $id ) {
			$id = self::id( $id );
			if ( isset( $dossier['products'][ $id ] ) && ! in_array( $id, $out, true ) && count( $out ) < 10 ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * @param mixed $value Value.
	 */
	private static function id( $value ): int {
		return is_numeric( $value ) && $value > 0 ? (int) $value : 0;
	}

	/**
	 * @param mixed $value Value.
	 * @return array<int,array<string,mixed>>
	 */
	private static function rows( $value ): array {
		return is_array( $value ) ? array_values( array_filter( $value, 'is_array' ) ) : [];
	}

	/**
	 * @param mixed $value Value.
	 */
	private static function text( $value, int $max ): string {
		return is_scalar( $value ) ? mb_substr( trim( sanitize_textarea_field( (string) $value ) ), 0, $max ) : '';
	}

	/**
	 * @param mixed $value List, or one text.
	 * @return string[]
	 */
	private static function texts( $value, int $count, int $max ): array {
		$out = [];
		foreach ( is_array( $value ) ? $value : [ $value ] as $line ) {
			$line = self::text( $line, $max );
			if ( '' !== $line && count( $out ) < $count ) {
				$out[] = $line;
			}
		}
		return $out;
	}
}
