<?php
/**
 * Asks the AI what to do with the ads, and takes in its answer, or the same answer from an outside agent. Nothing here
 * changes an ad: every proposal is checked by AdviceGuard, kept, and waits for the owner.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Ai\AiBudget;
use Opalina\ShopeeSync\Ai\AiClient;
use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Ai\AiPrompts;
use Opalina\ShopeeSync\Ai\AiWriter;
use Opalina\ShopeeSync\Ai\WebTools;
use Opalina\ShopeeSync\Costs\CostBook;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Reports\Queries;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AdsAdvisor {

	/** Trạng thái của tác vụ AI phân tích. */
	const STATE = 'ads_advisor';

	const AI    = 'ai';
	const AGENT = 'agent';
	const OWNER = 'owner';

	/** Câu trả lời đầy đủ, có gốc rễ, đời từng chiến dịch và trang bán, dài khoảng 6.000–10.000 token. */
	const ANSWER_TOKENS = 16000;

	/** Viết dài hơn một bài đăng nên được chờ thêm, giây. */
	const MORE_SECONDS = 180;

	/** Số mục tối đa giữ lại của từng phần trong câu trả lời. */
	const MAX_CAUSES   = 5;
	const MAX_CAMPAIGN = 8;
	const MAX_PRODUCT  = 6;
	const MAX_NEXT     = 6;
	const MAX_ANGLES   = 8;

	/** Nhận định cho một chiến dịch, theo thứ tự nên đọc. */
	const VERDICTS = [
		'more' => [ 'Thêm tiền', 'ok' ],
		'keep' => [ 'Giữ', 'ok' ],
		'fix'  => [ 'Sửa', 'warn' ],
		'wait' => [ 'Chờ số', 'info' ],
		'stop' => [ 'Dừng', 'bad' ],
		'off'  => [ 'Để nghỉ', 'muted' ],
	];

	/** What each verdict asks the owner to do, said in full. */
	const VERDICT_MEANINGS = [
		'more' => 'Thêm tiền: tăng ngân sách vì chiến dịch đang có lãi.',
		'keep' => 'Giữ: để nguyên cài đặt, theo dõi tiếp.',
		'fix'  => 'Sửa: sửa trang bán hoặc cài đặt rồi chạy tiếp.',
		'wait' => 'Chờ số: chưa đủ số liệu để kết luận, chờ thêm rồi xét lại.',
		'stop' => 'Dừng: tạm dừng chiến dịch vì đang lỗ.',
		'off'  => 'Để nghỉ: chiến dịch đã tắt, nên để tắt, không chạy lại.',
	];

	/** Nên chạy quảng cáo cho sản phẩm hay không. */
	const DECISIONS = [
		'run'  => [ 'Chạy ngay', 'ok' ],
		'fix'  => [ 'Sửa trang rồi chạy', 'warn' ],
		'wait' => [ 'Chờ dịp', 'info' ],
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
	];

	const MAX_ACTIONS = 12;

	/** Bớt dần khi hồ sơ dài hơn context: số sản phẩm giữ lại. */
	const PRODUCT_STEPS = [ 40, 25, 12 ];

	/** The dossier of the shop the reports are about. */
	public static function dossier( Plugin $plugin, ?int $now = null ): AdsDossier {
		$shop_id = $plugin->report_shop_id();
		$shop    = $plugin->connected_shop();
		$state   = static function ( string $job ) use ( $plugin, $shop, $shop_id ): array {
			return $shop && $shop['shop_id'] === $shop_id ? $plugin->state()->get( $shop['env'], $shop_id, $job ) : [];
		};
		return new AdsDossier( $shop_id, new Queries( $shop_id ), CostBook::load(), $plugin->settings(), $state( AdsSync::STATE ), $state( AdsExtras::STATE ), $now );
	}

	/** AI chỉ phân tích từ giờ này trong ngày, khi số của hôm qua đã đủ. */
	const HOUR = 6;

	/** Hỏng chừng này lần trong ngày thì đợi hôm sau. */
	const TRIES = 3;

	/**
	 * Is an analysis running, or asked for a moment ago?
	 *
	 * @param array<string,mixed> $state STATE.
	 */
	public static function busy( Plugin $plugin, array $state, int $now ): bool {
		if ( (int) ( $state['started_at'] ?? 0 ) > $now - self::longest( $plugin ) ) {
			return true;
		}
		$asked = (int) ( $state['asked_at'] ?? 0 );
		return $asked > $now - 300 && (int) ( $state['ended_at'] ?? 0 ) < $asked;
	}

	/**
	 * Should the AI look at the ads now? Once a day, after the numbers of the day have come in.
	 */
	public static function due( Plugin $plugin, int $now ): bool {
		$shop = $plugin->connected_shop();
		if ( ! $shop || ! $plugin->settings()->get( 'ads_ai' ) || ! $plugin->settings()->get( 'ads_sync' ) || ! $plugin->ai()->ready() ) {
			return false;
		}
		$today = Time::format( $now, 'Y-m-d' );
		$state = $plugin->state()->get( $shop['env'], $shop['shop_id'], self::STATE );
		$tries = ( $state['try_day'] ?? '' ) === $today ? (int) ( $state['tries'] ?? 0 ) : 0;
		return ! self::busy( $plugin, $state, $now ) && ( $state['done_day'] ?? '' ) !== $today && $tries < self::TRIES && (int) Time::format( $now, 'G' ) >= self::HOUR
			&& ( $plugin->state()->get( $shop['env'], $shop['shop_id'], AdsExtras::STATE )['done_day'] ?? '' ) === $today;
	}

	/**
	 * The background job: ask the AI and keep its analysis. Never throws: asking costs money, so the job must not be
	 * repeated by itself.
	 */
	public static function run( Plugin $plugin, int $now ): void {
		$ctx   = $plugin->context();
		$today = Time::format( $now, 'Y-m-d' );
		$state = $ctx->state( self::STATE );

		$state['tries']      = ( $state['try_day'] ?? '' ) === $today ? (int) ( $state['tries'] ?? 0 ) + 1 : 1;
		$state['try_day']    = $today;
		$state['started_at'] = $now;
		$ctx->save_state( self::STATE, $state );
		try {
			$client  = $plugin->ai()->client();
			$dossier = self::full( $plugin, $now, $client );
			$answer  = self::ask( $client, $dossier );
			$report  = $client->report();
			$taken   = self::take( $ctx->shop_id, $answer, $dossier, self::AI, '' !== $report['model'] ? $report['model'] : $plugin->ai()->model(), $now );

			$state['done_day'] = $today;
			$state['error']    = '';
			$ctx->log->info( 'ads', 'AI đã phân tích quảng cáo: ' . $taken['accepted'] . ' đề xuất, ' . count( $taken['rejected'] ) . ' bị loại, ' . round( $report['seconds'] ) . ' giây.' );
			self::announce( $plugin, $taken['accepted'], $now );
		} catch ( SyncException $e ) {
			$state['error'] = $e->getMessage();
			$ctx->log->warning( 'ads', 'AI chưa phân tích được quảng cáo: ' . $e->getMessage() );
		} catch ( \Throwable $e ) {
			// Lỗi của plugin: ghi lại, không để tác vụ tự chạy lại và hỏi AI thêm nhiều lần.
			$state['error'] = 'Lỗi trong plugin, xem Nhật ký.';
			$ctx->log->error( 'ads', 'Phân tích quảng cáo lỗi: ' . $e->getMessage(), [ 'at' => basename( $e->getFile() ) . ':' . $e->getLine() ] );
		}
		$state['started_at'] = 0;
		$state['ended_at']   = time();
		$ctx->save_state( self::STATE, $state );
	}

	/**
	 * The dossier with the look at the market: searched now when a client is given, else today's search if there was one.
	 *
	 * @return array<string,mixed>
	 */
	public static function full( Plugin $plugin, int $now, ?AiClient $client = null ): array {
		$dossier = self::dossier( $plugin, $now )->build();
		if ( $client ) {
			WebTools::detect( $client, $plugin->ai()->url(), $now );
		}
		$market   = $client ? AdsMarket::for_dossier( $plugin, $client, $dossier, $now ) : AdsMarket::kept( $plugin, $now );
		$research = $client ? AdsResearch::for_dossier( $plugin, $dossier, $now ) : AdsResearch::kept( $plugin, $now );
		if ( $research ) {
			$market['research'] = $research;
		}
		if ( $market ) {
			$dossier['market'] = $market;
		}
		return $dossier;
	}

	/** Seconds the AI may need: the web search and the research, then the gateway asked up to three times. */
	public static function longest( Plugin $plugin ): int {
		return AdsMarket::SECONDS + AdsResearch::wait( $plugin ) + 3 * ( self::MORE_SECONDS + AiConfig::budget( $plugin->ai()->model(), $plugin->ai()->context(), $plugin->ai()->reasoning() )->timeout() );
	}

	/** Tell the owner the analysis is ready; an email only when there is something to decide. */
	public static function announce( Plugin $plugin, int $count, int $now ): void {
		$plugin->notifier()->alert(
			'ads_advice',
			'AI đã phân tích xong quảng cáo Shopee lúc ' . Time::format( $now, 'H:i d/m/Y' ) . ( $count > 0 ? ': ' . $count . ' đề xuất mới chờ duyệt' : ': không có đề xuất mới, xem nhận xét' ) . ' ở Shopee Sync → Quảng cáo → Đề xuất.',
			$count > 0
		);
	}

	/** What the AI is told before the data. */
	public static function instructions(): string {
		return AiPrompts::full( AiPrompts::ADS );
	}

	/**
	 * Ask the model.
	 *
	 * @param array<string,mixed> $dossier AdsDossier::build().
	 * @return array<string,mixed> Its answer, not checked yet.
	 * @throws SyncException When there is no usable answer.
	 */
	public static function ask( AiClient $client, array $dossier ): array {
		$system = self::instructions();
		$room   = $client->budget()->context() - $client->budget()->thinking() - self::ANSWER_TOKENS - AiBudget::RESERVE - AiBudget::tokens( $system );
		$ask    = "Phân tích quảng cáo của shop theo hồ sơ dưới đây rồi trả về JSON đúng cấu trúc.\n\n<du_lieu>\n" . self::pack( $dossier, $room ) . "\n</du_lieu>";
		return AiWriter::json( $client->chat( $system, $ask, self::ANSWER_TOKENS, $client->budget()->timeout() + self::MORE_SECONDS ) );
	}

	/**
	 * The dossier as text, with the least useful parts left out until it fits.
	 *
	 * @param array<string,mixed> $dossier Dossier.
	 * @param int                 $tokens  Tokens it may take.
	 */
	public static function pack( array $dossier, int $tokens ): string {
		$text = self::json( $dossier );
		if ( AiBudget::tokens( $text ) <= $tokens ) {
			return $text;
		}
		foreach ( self::PRODUCT_STEPS as $keep ) {
			$kept = 0;
			foreach ( $dossier['products'] as $id => $product ) {
				if ( empty( $product['campaigns'] ) && ++$kept > $keep ) {
					unset( $dossier['products'][ $id ] );
				}
			}
			$text = self::json( $dossier );
			if ( AiBudget::tokens( $text ) <= $tokens ) {
				return $text;
			}
		}
		// Bớt tiếp, phần ít cần trước: dãy tuần, rồi chi tiết của chiến dịch đã dừng, rồi đoạn đầu mô tả sản phẩm.
		$steps = [
			static function ( array $dossier ): array {
				foreach ( $dossier['campaigns'] as $id => $campaign ) {
					unset( $dossier['campaigns'][ $id ]['weeks'] );
					if ( ! in_array( $campaign['status'], [ 'ongoing', 'paused' ], true ) ) {
						unset( $dossier['campaigns'][ $id ]['changes'], $dossier['campaigns'][ $id ]['d90'], $dossier['campaigns'][ $id ]['phases'] );
					}
				}
				return $dossier;
			},
			static function ( array $dossier ): array {
				foreach ( $dossier['products'] as $id => $product ) {
					unset( $dossier['products'][ $id ]['listing']['description_start'] );
				}
				foreach ( $dossier['campaigns'] as $id => $campaign ) {
					if ( ! in_array( $campaign['status'], [ 'ongoing', 'paused' ], true ) ) {
						$dossier['campaigns'][ $id ]['lifetime'] = array_diff_key( (array) ( $campaign['lifetime'] ?? [] ), array_flip( [ 'best_week', 'worst_week', 'first_4_weeks', 'last_4_weeks' ] ) );
					}
				}
				unset( $dossier['hours'], $dossier['weekdays'] );
				return $dossier;
			},
			static function ( array $dossier ): array {
				foreach ( [ 'products', 'trends', 'events' ] as $kind ) {
					foreach ( (array) ( $dossier['market'][ $kind ] ?? [] ) as $key => $row ) {
						$dossier['market'][ $kind ][ $key ]['sources'] = array_slice( (array) ( $row['sources'] ?? [] ), 0, 2 );
					}
				}
				return $dossier;
			},
		];
		foreach ( $steps as $step ) {
			$dossier = $step( $dossier );
			$text    = self::json( $dossier );
			if ( AiBudget::tokens( $text ) <= $tokens ) {
				return $text;
			}
		}
		return $text; // Vẫn dài quá thì AiBudget báo chọn context lớn hơn.
	}

	/**
	 * @param array<string,mixed> $data Data.
	 */
	private static function json( array $data ): string {
		return (string) wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION );
	}

	/**
	 * Check an answer and keep it.
	 *
	 * @param array<string,mixed> $answer  headline, summary, strategy, actions, events, missing.
	 * @param array<string,mixed> $dossier The dossier it is about.
	 * @param string              $source  ai|agent.
	 * @param string              $author  Model or agent.
	 * @return array{report_id:int,accepted:int,rejected:array<int,array{title:string,problem:string}>}
	 * @throws SyncException When there is nothing in it.
	 */
	public static function take( int $shop_id, array $answer, array $dossier, string $source, string $author, int $now ): array {
		$accepted = [];
		$rejected = [];
		$seen     = [];
		foreach ( array_slice( self::rows( $answer['actions'] ?? null ), 0, 40 ) as $row ) {
			$made  = self::advice( $row, $dossier );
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
		$web    = AdsMarket::urls( is_array( $dossier['market'] ?? null ) ? $dossier['market'] : [] );
		$events = [];
		foreach ( array_slice( self::rows( $answer['events'] ?? null ), 0, 8 ) as $row ) {
			$events[] = [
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
		$market = is_array( $answer['market'] ?? null ) ? $answer['market'] : [];
		$body   = [
			'headline'    => self::text( $answer['headline'] ?? '', 300 ),
			'summary'     => self::texts( $answer['summary'] ?? null, 6, 500 ),
			'root_causes' => self::causes( $answer['root_causes'] ?? null, $dossier ),
			'campaigns'   => self::campaign_reviews( $answer['campaign_reviews'] ?? null, $dossier ),
			'next_ads'    => self::next_ads( $answer['next_ads'] ?? null, $dossier ),
			'angles'      => self::angles( $answer['angles'] ?? null, $dossier, $web ),
			'products'    => self::product_reviews( $answer['product_reviews'] ?? null, $dossier, $web ),
			'market'      => array_filter(
				[
					'now'       => self::text( $market['now'] ?? '', 1000 ),
					'next_year' => self::text( $market['next_year'] ?? '', 1000 ),
					'sources'   => self::sources( $market['sources'] ?? null, $web ),
				]
			),
			'strategy'    => self::text( $answer['strategy'] ?? '', 3000 ),
			'events'      => $events,
			'missing'     => self::texts( $answer['missing'] ?? null, 8, 300 ),
			'rejected'    => $rejected,
			'coverage'    => $dossier['coverage'] ?? [],
		];
		if ( '' === $body['headline'] && ! $body['summary'] && '' === $body['strategy'] && ! $body['root_causes'] && ! $accepted ) {
			throw new SyncException( 'Bản phân tích trống: không có nhận xét và không có đề xuất nào dùng được.' . ( $rejected ? ' Lý do đầu tiên: ' . $rejected[0]['problem'] : '' ) );
		}
		$prose = array_merge( [ $body['headline'], $body['strategy'] ], $body['summary'] );
		foreach ( $body['root_causes'] as $cause ) {
			$prose[] = $cause['problem'] . ' ' . $cause['detail'] . ' ' . $cause['fix'];
		}
		foreach ( $body['campaigns'] as $review ) {
			$prose[] = $review['story'] . ' ' . $review['do'] . ' ' . $review['watch'] . ' ' . $review['lesson'];
		}
		foreach ( $body['next_ads'] as $plan ) {
			$prose[] = $plan['why'] . ' ' . $plan['stop_when'] . ' ' . implode( ' ', $plan['before'] );
		}
		foreach ( $body['angles'] as $angle ) {
			$prose[] = $angle['finding'] . ' ' . $angle['lesson'] . ' ' . $angle['action'];
		}
		foreach ( $body['products'] as $review ) {
			$prose[] = $review['listing'] . ' ' . $review['market'] . ' ' . $review['fix'];
		}
		foreach ( $events as $event ) {
			$prose[] = $event['advice'];
		}
		$body['doubts'] = AdsEvidence::unknown_numbers( implode( ' ', $prose ), $dossier );

		$store     = new AdviceRepository();
		$report_id = $store->add_report( $shop_id, $source, $author, $body, $now );
		foreach ( $accepted as $made ) {
			$store->add( $shop_id, $report_id, $made['action'], $made['campaign_id'], $made['item_id'], $made['body'], $now );
		}
		$store->expire( $shop_id, $report_id, $now );
		return [
			'report_id' => $report_id,
			'accepted'  => count( $accepted ),
			'rejected'  => $rejected,
		];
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
	 * The story of each campaign, only of campaigns in the dossier.
	 *
	 * @param mixed               $value   Answer.
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array<int,array{campaign_id:int,name:string,story:string,verdict:string,do:string,watch:string,lesson:string,check_on:string,evidence:array<int,array{path:string,text:string}>}>
	 */
	public static function campaign_reviews( $value, array $dossier ): array {
		$out  = [];
		$seen = [];
		foreach ( self::rows( $value ) as $row ) {
			$id    = self::id( $row['campaign_id'] ?? 0 );
			$story = self::text( $row['story'] ?? '', 1500 );
			if ( ! isset( $dossier['campaigns'][ $id ] ) || isset( $seen[ $id ] ) || '' === $story || count( $out ) >= self::MAX_CAMPAIGN ) {
				continue;
			}
			$seen[ $id ] = true;
			$out[]       = [
				'campaign_id' => $id,
				'name'        => (string) ( $dossier['campaigns'][ $id ]['name'] ?? '' ),
				'story'       => $story,
				'verdict'     => self::verdict( $row['verdict'] ?? '' ),
				'do'          => self::text( $row['do'] ?? '', 800 ),
				'watch'       => self::text( $row['watch'] ?? '', 500 ),
				'lesson'      => self::text( $row['lesson'] ?? '', 400 ),
				'check_on'    => self::day( $row['check_on'] ?? null ),
				'evidence'    => AdsEvidence::collect( $dossier, $row['evidence'] ?? null, [ $id ] ),
			];
		}
		return $out;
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
	 * Which products to advertise next, and how: only products in the dossier.
	 *
	 * @param mixed               $value   Answer.
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array<int,array{item_id:int,name:string,decision:string,why:string,before:string[],budget:int,roas:float,from:string,to:string,stop_when:string,confidence:string,evidence:array<int,array{path:string,text:string}>}>
	 */
	public static function next_ads( $value, array $dossier ): array {
		$out  = [];
		$seen = [];
		foreach ( self::rows( $value ) as $row ) {
			$id       = self::id( $row['item_id'] ?? 0 );
			$decision = self::decision( $row['decision'] ?? '' );
			$why      = self::text( $row['why'] ?? '', 800 );
			if ( ! isset( $dossier['products'][ $id ] ) || isset( $seen[ $id ] ) || '' === $decision || '' === $why || count( $out ) >= self::MAX_NEXT ) {
				continue;
			}
			$seen[ $id ] = true;
			$out[]       = [
				'item_id'    => $id,
				'name'       => (string) ( $dossier['products'][ $id ]['name'] ?? '' ),
				'decision'   => $decision,
				'why'        => $why,
				'before'     => self::texts( $row['before'] ?? null, 4, 300 ),
				'budget'     => is_numeric( $row['budget'] ?? null ) ? max( 0, (int) $row['budget'] ) : 0,
				'roas'       => is_numeric( $row['roas'] ?? null ) ? max( 0.0, round( (float) $row['roas'], 2 ) ) : 0.0,
				'from'       => self::day( $row['from'] ?? null ),
				'to'         => self::day( $row['to'] ?? null ),
				'stop_when'  => self::text( $row['stop_when'] ?? '', 500 ),
				'confidence' => self::confidence( $row['confidence'] ?? null ),
				'evidence'   => AdsEvidence::collect( $dossier, $row['evidence'] ?? null, [ $id ] ),
			];
		}
		return $out;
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
