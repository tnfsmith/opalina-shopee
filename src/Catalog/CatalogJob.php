<?php
/**
 * Background work of the "Ghép 2 sàn" page: prepare a draft, let the AI write it, create the product once the owner
 * approved it. One draft's failure never stops the others.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Ai\AiBudget;
use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;

defined( 'ABSPATH' ) || exit;

final class CatalogJob {

	/** Lượt chạy chết giữa chừng thì sau chừng này giây mới thử lại. Lượt hỏi AI thì chờ theo longest_chat(). */
	const RETRY_AFTER = 300;

	const MAX_TRIES = 4;

	/** AI hỏng thì không giữ bản nháp lại mãi. */
	const MAX_AI_TRIES = 2;

	/** @var Context */
	private $ctx;

	/** @var Settings */
	private $settings;

	/** @var DraftRepository */
	private $drafts;

	/** @var Drafter */
	private $drafter;

	/** @var ShopeeWriter */
	private $shopee_writer;

	/** @var SyncWriter */
	private $sync_writer;

	public function __construct( Context $ctx, Settings $settings, ?DraftRepository $drafts = null, ?ShopeeWriter $shopee_writer = null, ?SyncWriter $sync_writer = null ) {
		$this->ctx           = $ctx;
		$this->settings      = $settings;
		$this->drafts        = $drafts ?? new DraftRepository();
		$this->drafter       = new Drafter( $ctx, $settings );
		$this->shopee_writer = $shopee_writer ?? new ShopeeWriter( $ctx, $this->drafts );
		$this->sync_writer   = $sync_writer ?? new SyncWriter( $ctx, $this->drafts );
	}

	/**
	 * @return int|null Seconds until there is work again, null when nothing waits.
	 */
	public function run( int $deadline ): ?int {
		do {
			$draft = $this->drafts->take( $this->ctx->shop_id, time(), self::RETRY_AFTER, self::longest_chat( $this->settings ) );
			if ( ! $draft ) {
				break;
			}
			$this->work( $draft, $deadline );
		} while ( time() < $deadline );
		return $this->drafts->next_in( $this->ctx->shop_id, time() );
	}

	/** Seconds one question to the AI can take at the chosen reasoning level, asked twice at most. */
	public static function longest_chat( Settings $settings ): int {
		return 2 * ( new AiBudget( (string) $settings->get( 'ai_reasoning' ) ) )->timeout() + 60;
	}

	/**
	 * @param array<string,mixed> $draft Taken draft.
	 */
	private function work( array $draft, int $deadline ): void {
		$id = (int) $draft['id'];
		if ( (int) $draft['data']['tries'] > self::MAX_TRIES ) {
			$this->stop( $draft, 'Đã thử nhiều lần mà lượt chạy đều bị ngắt giữa chừng. Kiểm tra giới hạn thời gian chạy PHP của máy chủ, rồi bấm Thử lại.' );
			return;
		}
		try {
			switch ( $draft['task'] ) {
				case DraftRepository::PREPARE:
					$asked = $draft['data'];
					$data  = $this->drafter->prepare( $draft );
					$ai    = ! empty( $asked['ai'] ) && WooDraft::ADD_VARIATIONS !== ( $data['mode'] ?? '' ) && ( new AiConfig( $this->settings ) )->ready();
					$this->ready( $draft, $data, $ai );
					return;
				case DraftRepository::WRITE:
					if ( DraftRepository::AUDIT === $draft['direction'] ) {
						$issues = $this->drafter->audit( $draft );
						$this->drafts->save( $id, self::columns( DraftRepository::DONE ), [ 'ai_model' => ( new AiConfig( $this->settings ) )->model() ], $issues );
						return;
					}
					$this->ready( $draft, $this->drafter->write( $draft ), false );
					return;
				case DraftRepository::CREATE:
					$sync = in_array( $draft['direction'], DraftRepository::WRITES, true );
					if ( $sync || DraftRepository::OPTION === $draft['direction'] ) {
						$wait = $sync ? $this->sync_writer->run( $draft, $deadline ) : ( new OptionWriter( $this->ctx, $this->drafts ) )->run( $draft, $deadline );
						if ( null !== $wait ) {
							$this->pause( $draft, $wait );
						}
						return;
					}
					$done = DraftRepository::TO_WOO === $draft['direction'] ? ( new WooWriter( $this->ctx, $this->drafts ) )->run( $draft, $deadline ) : $this->shopee_writer->run( $draft, $deadline );
					if ( ! $done ) {
						$this->pause( $draft, 0 );
					}
					return;
			}
			$this->stop( $draft, 'Việc không hợp lệ: ' . $draft['task'] );
		} catch ( \Throwable $e ) {
			$this->failed( $draft, $e );
		}
	}

	/**
	 * A prepared or rewritten draft waits for the owner, or goes on to the AI.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param array<string,mixed> $data  New data.
	 */
	private function ready( array $draft, array $data, bool $ai ): void {
		unset( $data['tries'] );
		$columns = $ai ? [
			'state'   => DraftRepository::WAIT,
			'task'    => DraftRepository::WRITE,
			'next_at' => 0,
			'error'   => '',
		] : self::columns( DraftRepository::DRAFT );
		if ( '' !== (string) ( $data['name'] ?? '' ) ) {
			$columns['title'] = $data['name'];
		}
		$this->drafts->save( (int) $draft['id'], $columns, $data, $this->drafter->issues( $draft, $data ) );
	}

	/**
	 * @return array<string,int|string>
	 */
	private static function columns( string $state, string $error = '' ): array {
		return [
			'state'   => $state,
			'task'    => '',
			'next_at' => 0,
			'error'   => $error,
		];
	}

	/**
	 * @param array<string,mixed> $draft Draft.
	 */
	private function failed( array $draft, \Throwable $e ): void {
		$message   = $e->getMessage();
		$retryable = $e instanceof SyncException && $e->is_retryable();
		$tries     = (int) $draft['data']['tries'];
		$context   = [
			'draft' => (int) $draft['id'],
			'type'  => get_class( $e ),
		];
		if ( ! $e instanceof SyncException ) {
			$context['at'] = basename( $e->getFile() ) . ':' . $e->getLine();
		}
		$this->ctx->log->warning( 'catalog', DraftRepository::DIRECTIONS[ $draft['direction'] ] . ' "' . $draft['title'] . '": ' . $message, $context );

		if ( $retryable && $tries < ( DraftRepository::WRITE === $draft['task'] ? self::MAX_AI_TRIES : self::MAX_TRIES ) ) {
			$this->later( $draft, 60 * $tries, $message );
			return;
		}
		if ( DraftRepository::WRITE === $draft['task'] && DraftRepository::AUDIT !== $draft['direction'] ) {
			// AI không viết được thì bản nháp soạn theo mẫu vẫn dùng được.
			$data             = $draft['data'];
			$data['ai_notes'] = [ 'không viết lại được, bản nháp đang theo mẫu của plugin. ' . $message ];
			$this->ready( $draft, $data, false );
			return;
		}
		$this->stop( $draft, $message );
	}

	/**
	 * Try again later; the progress saved meanwhile is kept.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private function later( array $draft, int $seconds, string $error ): void {
		$this->drafts->save(
			(int) $draft['id'],
			[
				'next_at' => time() + $seconds,
				'error'   => $error,
			]
		);
	}

	/**
	 * It is going well, only out of time or waiting for Shopee: go on later, and do not count this as a failed try.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private function pause( array $draft, int $seconds ): void {
		$fresh = $this->drafts->get( $this->ctx->shop_id, (int) $draft['id'] );
		if ( ! $fresh ) {
			return;
		}
		unset( $fresh['data']['tries'] );
		$this->drafts->save(
			(int) $draft['id'],
			[
				'next_at' => $seconds ? time() + $seconds : 0,
				'error'   => '',
			],
			$fresh['data']
		);
	}

	/**
	 * Give up until the owner presses "Thử lại".
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private function stop( array $draft, string $error ): void {
		$fresh = $this->drafts->get( $this->ctx->shop_id, (int) $draft['id'] );
		if ( ! $fresh ) {
			return;
		}
		unset( $fresh['data']['tries'] );
		$fresh['data']['failed_task'] = $draft['task'];
		$this->drafts->save( (int) $draft['id'], self::columns( DraftRepository::ERROR, $error ), $fresh['data'] );
	}

	/**
	 * "Thử lại" of a failed draft.
	 *
	 * @param array<string,mixed> $draft Draft in state ERROR.
	 */
	public static function retry( DraftRepository $drafts, array $draft ): void {
		$task = (string) ( $draft['data']['failed_task'] ?? DraftRepository::PREPARE );
		self::start( $drafts, $draft, $task );
	}

	/**
	 * Queue the next step of a draft.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	public static function start( DraftRepository $drafts, array $draft, string $task ): void {
		unset( $draft['data']['tries'], $draft['data']['failed_task'] );
		$drafts->save(
			(int) $draft['id'],
			[
				'state'   => DraftRepository::WAIT,
				'task'    => $task,
				'next_at' => 0,
				'error'   => '',
			],
			$draft['data']
		);
	}
}
