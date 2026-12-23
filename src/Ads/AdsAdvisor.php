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
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class AdsAdvisor {

	/** Trạng thái của tác vụ AI phân tích. */
	const STATE = 'ads_advisor';

	const AI    = 'ai';
	const AGENT = 'agent';
	const OWNER = 'owner';

	/** Câu trả lời của một bước dài tối đa chừng này token. */
	const ANSWER_TOKENS = 14000;

	/** Viết dài hơn một bài đăng nên được chờ thêm, giây. */
	const MORE_SECONDS = 180;

	/**
	 * Các bước, mỗi bước một lượt tác vụ nền: hỏi một lần cho tất cả thì AI lướt qua, và một lượt không được chạy quá
	 * lâu. Bước hỏng thì lần sau làm lại từ đúng bước đó.
	 */
	const STEPS = [
		'market'    => 'Tra cứu thị trường và rút ý có nguồn',
		'campaigns' => 'Đánh giá từng chiến dịch',
		'plan'      => 'Chọn sản phẩm, cài đặt và khách mục tiêu',
		'check'     => 'Đối chiếu với số liệu và sửa chỗ sai',
	];

	/** Phần đang làm dở, cất giữa hai bước. */
	const WORK = 'opl_shopee_ads_work_';

	/** Làm dở quá chừng này giây thì số đã cũ, làm lại từ đầu. */
	const STALE = 7200;

	/** Giữa hai bước mà quá chừng này giây không ai làm tiếp thì coi như đứt. */
	const GAP = 600;

	/** Số lỗi nhiều nhất gửi lại cho AI sửa. */
	const MAX_ERRORS = 80;

	/** Bớt dần khi hồ sơ dài hơn context: số sản phẩm giữ lại. */
	const PRODUCT_STEPS = [ 40, 25, 12 ];

	/** @var bool Đang ở giữa một bước: PHP dừng lúc này thì phải ghi lại. */
	private static $open = false;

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
	 * Is an analysis running, between two steps, or asked for a moment ago?
	 *
	 * @param array<string,mixed> $state STATE.
	 */
	public static function busy( Plugin $plugin, array $state, int $now ): bool {
		if ( ! empty( $state['started_at'] ) ) {
			if ( ! self::died( $plugin, $state, $now ) ) {
				return true;
			}
		} elseif ( '' !== (string) ( $state['step'] ?? '' ) && '' === (string) ( $state['error'] ?? '' ) && (int) ( $state['ran_at'] ?? 0 ) > $now - self::GAP ) {
			return true; // Vừa xong một bước, chờ tác vụ nền làm bước sau.
		}
		$asked = (int) ( $state['asked_at'] ?? 0 );
		return $asked > $now - 300 && max( (int) ( $state['ended_at'] ?? 0 ), (int) ( $state['ran_at'] ?? 0 ) ) < $asked;
	}

	/**
	 * Was the step that is marked as running cut off? Its process holds the lock of the job, so a free lock means the
	 * process is gone; where that cannot be told, the longest time the step may take decides.
	 *
	 * @param array<string,mixed> $state STATE, with started_at.
	 */
	private static function died( Plugin $plugin, array $state, int $now ): bool {
		return (int) $state['started_at'] <= $now - self::limit( $plugin, (string) ( $state['step'] ?? '' ) )
			|| ( ! empty( $state['watched'] ) && $plugin->lock()->is_free( Scheduler::lock_name( Scheduler::H_ADS_ADVICE ) ) );
	}

	/**
	 * Why an analysis that was begun is not going on, when nothing recorded an error.
	 *
	 * @param array<string,mixed> $state STATE.
	 * @return string '' when it goes on, is done, or has its own error.
	 */
	public static function broken( Plugin $plugin, array $state, int $now ): string {
		$step = self::progress( $state );
		if ( '' === $step || '' !== (string) ( $state['error'] ?? '' ) || self::busy( $plugin, $state, $now ) ) {
			return '';
		}
		return $step . ( empty( $state['started_at'] ) ? ': chưa có tác vụ nền nào làm tiếp.' : ': tác vụ nền bị ngắt giữa chừng, thường do website đang cập nhật plugin, khởi động lại hoặc giới hạn thời gian chạy.' )
			. ' Bấm "Phân tích ngay" để chạy tiếp; các bước đã xong trong ' . ( self::STALE / 3600 ) . ' giờ gần đây không phải làm lại.';
	}

	/**
	 * Which step is on, for the page.
	 *
	 * @param array<string,mixed> $state STATE.
	 * @return string "Bước 2/4: Đánh giá từng chiến dịch", '' = not started yet.
	 */
	public static function progress( array $state ): string {
		$step = (string) ( $state['step'] ?? '' );
		$at   = array_search( $step, array_keys( self::STEPS ), true );
		return false === $at ? '' : 'Bước ' . ( $at + 1 ) . '/' . count( self::STEPS ) . ': ' . self::STEPS[ $step ];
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
		if ( $tries >= self::TRIES || self::busy( $plugin, $state, $now ) ) {
			return false;
		}
		if ( max( (int) ( $state['started_at'] ?? 0 ), (int) ( $state['ran_at'] ?? 0 ) ) > $now - self::STALE && '' !== self::broken( $plugin, $state, $now ) ) {
			return true; // Đứt giữa chừng thì làm tiếp, kể cả lượt do người bấm.
		}
		return ( $state['done_day'] ?? '' ) !== $today && (int) Time::format( $now, 'G' ) >= self::HOUR
			&& ( $plugin->state()->get( $shop['env'], $shop['shop_id'], AdsExtras::STATE )['done_day'] ?? '' ) === $today;
	}

	/**
	 * The background job: one step of the analysis. Never throws: asking costs money, so a step that failed must not be
	 * repeated by itself; the next try takes up from it.
	 *
	 * @return bool false = the next step is waiting.
	 */
	public static function run( Plugin $plugin, int $now ): bool {
		$ctx   = $plugin->context();
		$today = Time::format( $now, 'Y-m-d' );
		$state = $ctx->state( self::STATE );
		$work  = get_option( self::WORK . $ctx->shop_id, [] );
		$step  = (string) ( $state['step'] ?? '' );
		$fresh = ! isset( self::STEPS[ $step ] ) || ! is_array( $work ) || (int) ( $work['at'] ?? 0 ) < $now - self::STALE || OPL_SHOPEE_VERSION !== ( $work['version'] ?? '' ) || ( 'market' !== $step && empty( $work['dossier'] ) );
		if ( $fresh ) {
			$step = 'market';
			$work = [
				'at'      => $now,
				'version' => OPL_SHOPEE_VERSION, // Bản mới có thể đổi cấu trúc hồ sơ và câu trả lời.
				'answer'  => [],
				'notes'   => [],
				'seconds' => 0,
			];
		}
		if ( $fresh || '' !== (string) ( $state['error'] ?? '' ) || ! empty( $state['started_at'] ) ) {
			$state['tries']   = ( $state['try_day'] ?? '' ) === $today ? (int) ( $state['tries'] ?? 0 ) + 1 : 1;
			$state['try_day'] = $today;
		}
		$state['step']       = $step;
		$state['error']      = '';
		$state['started_at'] = $now;
		$state['watched']    = ! $plugin->lock()->is_free( Scheduler::lock_name( Scheduler::H_ADS_ADVICE ) ) && $plugin->lock()->outlasts( self::limit( $plugin, $step ) );
		$ctx->save_state( self::STATE, $state );
		self::$open = true;
		register_shutdown_function(
			static function () use ( $ctx, $state ): void {
				if ( ! self::$open ) {
					return;
				}
				$last                = (string) ( ( error_get_last() ?? [] )['message'] ?? '' );
				$state['error']      = self::progress( $state ) . ' bị PHP dừng giữa chừng' . ( '' === $last ? '' : ': ' . mb_substr( (string) strtok( $last, "\n" ), 0, 200 ) ) . '. Bấm "Phân tích ngay" để chạy tiếp.';
				$state['started_at'] = 0;
				$state['ran_at']     = time();
				$state['ended_at']   = time();
				$ctx->save_state( self::STATE, $state );
				$ctx->log->error( 'ads', 'AI chưa phân tích xong quảng cáo. ' . $state['error'] );
			}
		);
		try {
			$work = self::step( $plugin, $step, $work, $now );
			$next = (string) ( array_keys( self::STEPS )[ (int) array_search( $step, array_keys( self::STEPS ), true ) + 1 ] ?? '' );

			$state['step'] = $next;
			if ( '' === $next ) {
				delete_option( self::WORK . $ctx->shop_id );
				$state['done_day'] = $today;
				$ctx->log->info( 'ads', 'AI đã phân tích quảng cáo: ' . $work['taken']['accepted'] . ' đề xuất, ' . count( $work['taken']['rejected'] ) . ' bị loại, plugin đối chiếu thấy ' . $work['found'] . ' chỗ sai, còn ' . $work['taken']['left'] . ' sau khi sửa, ' . round( $work['seconds'] ) . ' giây.' );
				self::announce( $plugin, $work['taken']['accepted'], $now );
			} else {
				update_option( self::WORK . $ctx->shop_id, $work, false );
			}
		} catch ( SyncException $e ) {
			$state['error'] = $e->getMessage();
			$ctx->log->warning( 'ads', 'AI chưa phân tích được quảng cáo (' . self::progress( $state ) . '): ' . $e->getMessage() );
		} catch ( \Throwable $e ) {
			// Lỗi của plugin: ghi lại, không để tác vụ tự chạy lại và hỏi AI thêm nhiều lần.
			$state['error'] = 'Lỗi trong plugin, xem Nhật ký.';
			$ctx->log->error( 'ads', 'Phân tích quảng cáo lỗi: ' . $e->getMessage(), [ 'at' => basename( $e->getFile() ) . ':' . $e->getLine() ] );
		}
		self::$open          = false;
		$state['started_at'] = 0;
		$state['ran_at']     = time();
		$done                = '' === $state['step'] || '' !== $state['error'];
		if ( $done ) {
			$state['ended_at'] = time();
		}
		$ctx->save_state( self::STATE, $state );
		return $done;
	}

	/**
	 * @param array<string,mixed> $work What earlier steps made: dossier, answer, notes, seconds, found.
	 * @return array<string,mixed> The same with this step added.
	 * @throws SyncException When the step cannot be done.
	 */
	private static function step( Plugin $plugin, string $step, array $work, int $now ): array {
		$client  = $plugin->ai()->client();
		$shop_id = $plugin->report_shop_id();
		if ( 'market' === $step ) {
			$work['dossier'] = self::full( $plugin, $now, $client );
			if ( ! empty( $work['dossier']['market'] ) ) {
				try {
					$facts = AdsMarketFacts::for_dossier( $client, $shop_id, $work['dossier'], $now );
					if ( $facts ) {
						$work['dossier']['market']['facts'] = $facts;
					}
				} catch ( SyncException $e ) {
					// Không có phần này thì AI đọc thẳng kết quả tìm kiếm như trước.
					$work['notes'][] = 'AI chưa rút được ý từ kết quả tra cứu: ' . $e->getMessage();
					$plugin->logger()->warning( 'ads', 'AI chưa rút được ý từ kết quả tra cứu thị trường: ' . $e->getMessage() );
				}
			}
		} elseif ( 'check' === $step ) {
			$fixed         = self::repair( $client, $work['answer'], $work['dossier'] );
			$work['found'] = $fixed['found'];
			if ( '' !== $fixed['note'] ) {
				$work['notes'][] = $fixed['note'];
				$plugin->logger()->warning( 'ads', $fixed['note'] );
			}
			$work['answer'] = $fixed['answer'];
			$model          = (string) ( $work['model'] ?? $plugin->ai()->model() );
			$work['taken']  = self::take(
				$shop_id,
				$fixed['answer'],
				$work['dossier'],
				self::AI,
				$model,
				$now,
				[
					'found' => $fixed['found'],
					'notes' => $work['notes'],
				]
			);
		} else {
			$answer         = self::ask( $client, $step, $work['dossier'], $work['answer'] );
			$work['answer'] = self::join( $work['answer'], $answer, AdsPrompt::PARTS[ $step ] );
		}
		$report           = $client->report();
		$work['seconds'] += (float) $report['seconds'];
		if ( '' !== $report['model'] ) {
			$work['model'] = $report['model'];
		}
		return $work;
	}

	/**
	 * Add the answer of a step to the answers before it: only the parts it was asked for, proposals one after another.
	 *
	 * @param array<string,mixed> $answer Answer so far.
	 * @param array<string,mixed> $more   Answer of the step.
	 * @param string[]            $parts  Parts it was asked for.
	 * @return array<string,mixed>
	 */
	public static function join( array $answer, array $more, array $parts ): array {
		foreach ( $parts as $part ) {
			if ( ! array_key_exists( $part, $more ) ) {
				continue;
			}
			$answer[ $part ] = 'actions' === $part && is_array( $answer[ $part ] ?? null ) && is_array( $more[ $part ] ) ? array_merge( array_values( $answer[ $part ] ), array_values( $more[ $part ] ) ) : $more[ $part ];
		}
		return $answer;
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
		$facts = $market && ! $client ? AdsMarketFacts::kept( $plugin->report_shop_id(), $dossier ) : [];
		if ( $facts ) {
			$dossier['market']['facts'] = $facts;
		}
		return $dossier;
	}

	/** Seconds the longest step may take. */
	public static function longest( Plugin $plugin ): int {
		return self::limit( $plugin, 'market' );
	}

	/**
	 * Seconds one step may take: the model asked once, or twice when a proxy may cut an answer that is not streamed;
	 * the first step searches the web before that.
	 */
	public static function limit( Plugin $plugin, string $step ): int {
		$budget = AiConfig::budget( $plugin->ai()->model(), $plugin->ai()->context(), $plugin->ai()->reasoning() );
		$asked  = ( in_array( $budget->effort(), AiClient::STREAMED, true ) ? 1 : 2 ) * ( self::MORE_SECONDS + $budget->timeout() );
		return $asked + 90 + ( 'market' === $step ? AdsMarket::SECONDS + AdsResearch::wait( $plugin ) : 0 );
	}

	/** Tell the owner the analysis is ready; an email only when there is something to decide. */
	public static function announce( Plugin $plugin, int $count, int $now ): void {
		$plugin->notifier()->alert(
			'ads_advice',
			'AI đã phân tích xong quảng cáo Shopee lúc ' . Time::format( $now, 'H:i d/m/Y' ) . ( $count > 0 ? ': ' . $count . ' đề xuất mới chờ duyệt' : ': không có đề xuất mới, xem nhận xét' ) . ' ở Shopee Sync → Quảng cáo → Đề xuất.',
			$count > 0
		);
	}

	/** What an outside agent is told: the owner's instructions, the rules and the whole answer. */
	public static function instructions(): string {
		return AiPrompts::full( AiPrompts::ADS );
	}

	/**
	 * Ask the model for one part of the analysis.
	 *
	 * @param string              $part    AdsPrompt::CAMPAIGNS or PLAN.
	 * @param array<string,mixed> $dossier Dossier.
	 * @param array<string,mixed> $before  Answers of the steps before.
	 * @return array<string,mixed> Its answer, not checked yet.
	 * @throws SyncException When there is no usable answer.
	 */
	public static function ask( AiClient $client, string $part, array $dossier, array $before = [] ): array {
		$system = AiPrompts::text( AiPrompts::ADS ) . "\n\n" . AdsPrompt::part( $part );
		if ( AdsPrompt::CAMPAIGNS === $part ) {
			$ask = "Đánh giá các chiến dịch theo hồ sơ dưới đây rồi trả về JSON đúng cấu trúc.\nCác campaign_id phải có trong \"campaign_reviews\": " . implode( ', ', AdsAnswer::campaigns( $dossier ) ) . '.';
		} else {
			$chosen = array_column( (array) ( $dossier['flagships'] ?? [] ), 'item_id' );
			$ask    = "Chọn sản phẩm, cài đặt chiến dịch, khách mục tiêu và kế hoạch 30 ngày theo hồ sơ dưới đây rồi trả về JSON đúng cấu trúc.\n"
				. ( $chosen ? 'Các item_id chủ lực phải có trong "flagships": ' . implode( ', ', $chosen ) . '.' : 'Chủ shop chưa chọn sản phẩm chủ lực: hãy đề xuất.' )
				. "\n\n<ket_luan_chien_dich>\n" . self::json( self::digest( $before ) ) . "\n</ket_luan_chien_dich>";
		}
		$room = self::room( $client, $system . $ask );
		return AiWriter::json( $client->chat( $system, $ask . "\n\n<du_lieu>\n" . self::pack( self::slice( $part, $dossier ), $room ) . "\n</du_lieu>", self::ANSWER_TOKENS, $client->budget()->timeout() + self::MORE_SECONDS ) );
	}

	/**
	 * Check the answer and let the AI put right what is wrong, once. Never throws: an answer with mistakes marked is
	 * better than none.
	 *
	 * @param array<string,mixed> $answer  Answer of all steps.
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array{answer:array<string,mixed>,found:int,note:string} found: mistakes before correcting.
	 */
	public static function repair( AiClient $client, array $answer, array $dossier ): array {
		$parts  = array_keys( AdsPrompt::SHAPES );
		$errors = AdsAnswer::errors( $answer, $dossier, $parts );
		$out    = [
			'answer' => $answer,
			'found'  => count( $errors ),
			'note'   => '',
		];
		if ( ! $errors ) {
			return $out;
		}
		$errors = array_slice( $errors, 0, self::MAX_ERRORS );
		$keys   = array_values( array_unique( array_column( $errors, 'part' ) ) );
		$order  = AdsAnswer::order( $errors, $answer );
		$system = AdsPrompt::repair( $keys );
		$ask    = "Sửa các lỗi dưới đây rồi trả về JSON chỉ gồm những dòng đã sửa hoặc thêm.\n\n<loi>\n- " . implode( "\n- ", $order['loi'] ) . "\n</loi>\n\n<dong_can_sua>\n" . self::json( $order['dong'] ) . "\n</dong_can_sua>";
		try {
			$data          = self::pack( self::slice_for( $dossier, $order ), self::room( $client, $system . $ask ) );
			$fixed         = AiWriter::json( $client->chat( $system, $ask . "\n\n<du_lieu>\n" . $data . "\n</du_lieu>", self::ANSWER_TOKENS, $client->budget()->timeout() + self::MORE_SECONDS ) );
			$out['answer'] = AdsAnswer::merge( $answer, $fixed, $dossier, $keys );
		} catch ( SyncException $e ) {
			$out['note'] = 'AI chưa sửa được ' . $out['found'] . ' chỗ plugin thấy sai: ' . $e->getMessage() . ' Plugin tự thay những chỗ trái số liệu.';
		}
		return $out;
	}

	/** Tokens left for the dossier. */
	private static function room( AiClient $client, string $said ): int {
		return $client->budget()->context() - $client->budget()->thinking() - self::ANSWER_TOKENS - AiBudget::RESERVE - AiBudget::tokens( $said );
	}

	/**
	 * What the first look at the campaigns found, short.
	 *
	 * @param array<string,mixed> $answer Answer.
	 * @return array<string,mixed>
	 */
	private static function digest( array $answer ): array {
		$out = [ 'root_causes' => [] ];
		foreach ( is_array( $answer['root_causes'] ?? null ) ? $answer['root_causes'] : [] as $row ) {
			$out['root_causes'][] = is_array( $row ) ? array_intersect_key( $row, array_flip( [ 'problem', 'fix' ] ) ) : $row;
		}
		foreach ( is_array( $answer['campaign_reviews'] ?? null ) ? $answer['campaign_reviews'] : [] as $row ) {
			if ( is_array( $row ) ) {
				$out['campaign_reviews'][] = array_intersect_key( $row, array_flip( [ 'campaign_id', 'verdict', 'why', 'do', 'lesson' ] ) );
			}
		}
		foreach ( is_array( $answer['actions'] ?? null ) ? $answer['actions'] : [] as $row ) {
			if ( is_array( $row ) ) {
				$out['actions'][] = array_filter( array_intersect_key( $row, array_flip( [ 'action', 'campaign_id', 'item_id', 'budget', 'roas', 'title' ] ) ) );
			}
		}
		return $out;
	}

	/**
	 * The sections one step needs: less to read, less to mix up. Paths stay the same as in the whole dossier.
	 *
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array<string,mixed>
	 */
	public static function slice( string $part, array $dossier ): array {
		$dossier = self::light_market( $dossier );
		if ( AdsPrompt::CAMPAIGNS === $part ) {
			foreach ( (array) $dossier['products'] as $id => $product ) {
				if ( empty( $product['campaigns'] ) && empty( $product['flagship'] ) ) {
					unset( $dossier['products'][ $id ], $dossier['market']['facts']['products'][ $id ], $dossier['market']['products'][ $id ] );
				} else {
					unset( $dossier['products'][ $id ]['plan'], $dossier['products'][ $id ]['fit'] );
				}
			}
			return $dossier;
		}
		foreach ( (array) $dossier['campaigns'] as $id => $campaign ) {
			$dossier['campaigns'][ $id ] = array_diff_key( $campaign, array_flip( [ 'weeks', 'phases', 'changes', 'lifetime', 'd7', 'd28' ] ) );
		}
		unset( $dossier['hours'], $dossier['weekdays'] );
		return $dossier;
	}

	/**
	 * For correcting: the short dossier, with everything about the campaigns and products in question.
	 *
	 * @param array<string,mixed>                                                                      $dossier Dossier.
	 * @param array{loi:array<int,string>,dong:array<string,array<int,array<string,mixed>>>} $order   AdsAnswer::order().
	 * @return array<string,mixed>
	 */
	private static function slice_for( array $dossier, array $order ): array {
		$out = self::slice( AdsPrompt::PLAN, $dossier );
		preg_match_all( '/campaign_id\D{0,4}(\d+)/', implode( ' ', $order['loi'] ) . ' ' . self::json( $order['dong'] ), $found );
		foreach ( array_unique( array_map( 'intval', $found[1] ) ) as $id ) {
			if ( isset( $dossier['campaigns'][ $id ] ) ) {
				$out['campaigns'][ $id ] = $dossier['campaigns'][ $id ];
			}
		}
		return $out;
	}

	/**
	 * With the facts drawn from the pages, the pages themselves only need their address and title.
	 *
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array<string,mixed>
	 */
	private static function light_market( array $dossier ): array {
		if ( empty( $dossier['market']['facts'] ) ) {
			return $dossier;
		}
		foreach ( AdsMarket::KINDS as $kind ) {
			foreach ( (array) ( $dossier['market'][ $kind ] ?? [] ) as $key => $row ) {
				foreach ( (array) ( $row['sources'] ?? [] ) as $i => $source ) {
					unset( $dossier['market'][ $kind ][ $key ]['sources'][ $i ]['snippet'] );
				}
			}
		}
		return $dossier;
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
				if ( empty( $product['campaigns'] ) && empty( $product['flagship'] ) && ++$kept > $keep ) {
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
				foreach ( AdsMarket::KINDS as $kind ) {
					foreach ( (array) ( $dossier['market'][ $kind ] ?? [] ) as $key => $row ) {
						$dossier['market'][ $kind ][ $key ]['sources'] = array_slice( (array) ( $row['sources'] ?? [] ), 0, 2 );
					}
				}
				return $dossier;
			},
			static function ( array $dossier ): array {
				if ( ! empty( $dossier['market']['research'] ) ) {
					$dossier['market']['research'] = AdsResearch::shorter( $dossier['market']['research'], 1200 );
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
	 * @param array<string,mixed> $answer  Answer, all parts.
	 * @param array<string,mixed> $dossier The dossier it is about.
	 * @param string              $source  ai|agent.
	 * @param string              $author  Model or agent.
	 * @param array<string,mixed> $review  found: mistakes before they were corrected; notes: what went wrong on the way.
	 * @return array{report_id:int,accepted:int,rejected:array<int,array{title:string,problem:string}>,left:int,problems:string[]}
	 * @throws SyncException When there is nothing in it.
	 */
	public static function take( int $shop_id, array $answer, array $dossier, string $source, string $author, int $now, array $review = [] ): array {
		$made = AdsReport::build( $answer, $dossier );
		$body = $made['body'];
		if ( AdsReport::is_empty( $body, $made['actions'] ) ) {
			throw new SyncException( 'Bản phân tích trống: không có nhận xét và không có đề xuất nào dùng được.' . ( $body['rejected'] ? ' Lý do đầu tiên: ' . $body['rejected'][0]['problem'] : '' ) );
		}
		$parts    = array_values(
			array_filter(
				array_keys( AdsPrompt::SHAPES ),
				static function ( string $part ) use ( $answer ): bool {
					return ! empty( $answer[ $part ] );
				}
			)
		);
		$errors   = AdsAnswer::errors( $answer, $dossier, $parts );
		$problems = AdsAnswer::order( $errors, $answer )['loi'];
		$proof    = 0;
		foreach ( [ 'root_causes', 'campaigns', 'flagships', 'next_ads', 'audience', 'angles', 'products', 'events' ] as $part ) {
			$proof += (int) array_sum( array_map( 'count', array_column( $body[ $part ], 'evidence' ) ) );
		}
		$body['formula'] = AdsReport::FORMULA;
		$body['checked'] = [
			'found' => (int) ( $review['found'] ?? count( $errors ) ),
			'left'  => count( $errors ),
			'proof' => $proof + (int) array_sum(
				array_map(
					static function ( array $action ): int {
						return count( $action['body']['evidence'] );
					},
					$made['actions']
				)
			),
			'rest'  => AdsAnswer::said( array_slice( $errors, 0, 20 ), $answer, $dossier ),
			'notes' => array_values( (array) ( $review['notes'] ?? [] ) ),
		];

		$store     = new AdviceRepository();
		$report_id = $store->add_report( $shop_id, $source, $author, $body, $now );
		foreach ( $made['actions'] as $action ) {
			$store->add( $shop_id, $report_id, $action['action'], $action['campaign_id'], $action['item_id'], $action['body'], $now );
		}
		$store->expire( $shop_id, $report_id, $now );
		return [
			'report_id' => $report_id,
			'accepted'  => count( $made['actions'] ),
			'rejected'  => $body['rejected'],
			'left'      => count( $errors ),
			'problems'  => array_slice( $problems, 0, 40 ),
		];
	}
}
