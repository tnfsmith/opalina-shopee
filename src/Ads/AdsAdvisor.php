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
use Opalina\ShopeeSync\Ai\AiPrompts;
use Opalina\ShopeeSync\Ai\AiWriter;
use Opalina\ShopeeSync\Costs\CostBook;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Reports\Queries;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class AdsAdvisor {

	/** Trạng thái của tác vụ AI phân tích. */
	const STATE = 'ads_advisor';

	const AI    = 'ai';
	const AGENT = 'agent';
	const OWNER = 'owner';

	/** Câu trả lời đầy đủ dài khoảng 3.000–5.000 token. */
	const ANSWER_TOKENS = 9000;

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
		return AiWriter::json( $client->chat( $system, $ask, self::ANSWER_TOKENS ) );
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
		foreach ( $dossier['campaigns'] as $id => $campaign ) {
			unset( $dossier['campaigns'][ $id ]['weeks'] );
			if ( ! in_array( $campaign['status'], [ 'ongoing', 'paused' ], true ) ) {
				unset( $dossier['campaigns'][ $id ]['changes'], $dossier['campaigns'][ $id ]['d90'] );
			}
		}
		unset( $dossier['hours'], $dossier['weekdays'] );
		return self::json( $dossier ); // Vẫn dài quá thì AiBudget báo chọn context lớn hơn.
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
		$events = [];
		foreach ( array_slice( self::rows( $answer['events'] ?? null ), 0, 8 ) as $row ) {
			$events[] = [
				'name'     => self::text( $row['name'] ?? '', 160 ),
				'advice'   => self::text( $row['advice'] ?? '', 800 ),
				'evidence' => AdsEvidence::collect( $dossier, $row['evidence'] ?? null ),
			];
		}
		$body = [
			'headline' => self::text( $answer['headline'] ?? '', 300 ),
			'summary'  => self::texts( $answer['summary'] ?? null, 6, 500 ),
			'strategy' => self::text( $answer['strategy'] ?? '', 3000 ),
			'events'   => $events,
			'missing'  => self::texts( $answer['missing'] ?? null, 8, 300 ),
			'rejected' => $rejected,
			'coverage' => $dossier['coverage'] ?? [],
		];
		if ( '' === $body['headline'] && ! $body['summary'] && '' === $body['strategy'] && ! $accepted ) {
			throw new SyncException( 'Bản phân tích trống: không có nhận xét và không có đề xuất nào dùng được.' . ( $rejected ? ' Lý do đầu tiên: ' . $rejected[0]['problem'] : '' ) );
		}
		$body['doubts'] = AdsEvidence::unknown_numbers( implode( ' ', array_merge( [ $body['headline'], $body['strategy'] ], $body['summary'] ) ), $dossier );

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
		$evidence = AdsEvidence::collect( $dossier, $row['evidence'] ?? null );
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
				'risk'       => self::text( $row['risk'] ?? '', 600 ),
				'check_days' => max( 1, min( 30, (int) ( is_numeric( $row['check_days'] ?? null ) ? $row['check_days'] : 7 ) ) ),
				'old'        => $checked['old'],
				'new'        => $checked['new'],
				'evidence'   => $evidence,
				'warnings'   => $warnings,
			],
		];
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
