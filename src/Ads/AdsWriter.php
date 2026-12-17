<?php
/**
 * Puts an approved proposal into Shopee Ads. This spends the owner's money, so nothing is taken for granted:
 *
 * 1. the campaign is read from Shopee again; changed since the proposal means no;
 * 2. AdviceGuard checks the proposal once more with fresh numbers and limits;
 * 3. one request, with a reference that makes Shopee refuse the same change twice;
 * 4. the campaign is read back and compared; only then it counts as applied.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;
use Opalina\ShopeeSync\Sync\Context;

defined( 'ABSPATH' ) || exit;

final class AdsWriter {

	const LOCK = 'ads_write';

	/** Đọc lại chừng này lần, cách nhau chừng này giây, vì Shopee có thể cập nhật chậm. */
	const READS = 3;
	const GAP   = 2;

	/** Quá chừng này giây mà Shopee vẫn chưa có thay đổi thì coi là không thành. */
	const GIVE_UP = 10800;

	/** Việc => edit_action của Shopee. */
	const EDITS = [
		AdviceGuard::PAUSE  => 'pause',
		AdviceGuard::RESUME => 'resume',
		AdviceGuard::BUDGET => 'change_budget',
		AdviceGuard::ROAS   => 'change_roas_target',
	];

	/** Lý do Shopee từ chối => cách nói cho chủ shop. */
	const REFUSALS = [
		'error_daily_budget_range' => 'Shopee không nhận mức ngân sách này.',
		'error_date_setting'       => 'Ngày bắt đầu hoặc kết thúc không được chấp nhận.',
		'invalid_start_date'       => 'Chiến dịch không có ngày kết thúc phải bắt đầu hôm nay.',
		'invalid_action'           => 'Việc này không làm được với trạng thái hiện tại của chiến dịch.',
		'blocked_for_promotion'    => 'Shopee chặn sản phẩm này chạy quảng cáo.',
		'sold_out'                 => 'Sản phẩm đã hết hàng trên Shopee.',
		'in_holiday_mode'          => 'Shop đang bật chế độ tạm nghỉ.',
		'invalid_status'           => 'Tài khoản quảng cáo hoặc sản phẩm không ở trạng thái chạy được.',
		'status_not_normal'        => 'Shop hoặc tài khoản quảng cáo đang bị hạn chế.',
	];

	/** @var Plugin */
	private $plugin;

	/** @var Context */
	private $ctx;

	/** @var AdsRepository */
	private $ads;

	/** @var AdviceRepository */
	private $store;

	/** @var int */
	private $now;

	public function __construct( Plugin $plugin, ?int $now = null ) {
		$this->plugin = $plugin;
		$this->ctx    = $plugin->context();
		$this->ads    = new AdsRepository();
		$this->store  = new AdviceRepository();
		$this->now    = $now ?? time();
	}

	/**
	 * Apply a proposal.
	 *
	 * @return string What happened, for the owner.
	 * @throws SyncException When it was not applied, with the reason.
	 */
	public function apply( int $id, int $user ): string {
		return $this->locked(
			function () use ( $id, $user ): string {
				$advice = $this->store->find( $this->ctx->shop_id, $id );
				if ( ! $advice || AdviceRepository::FRESH !== $advice['status'] || AdviceGuard::NOTE === $advice['action'] ) {
					throw new SyncException( 'Đề xuất này không còn chờ áp dụng.' );
				}
				if ( $advice['created_at'] < $this->now - AdviceRepository::FRESH_DAYS * DAY_IN_SECONDS ) {
					$this->store->decide( $id, AdviceRepository::EXPIRED, '', $user, $this->now );
					throw new SyncException( 'Đề xuất đã quá ' . AdviceRepository::FRESH_DAYS . ' ngày, số liệu đã khác. Hãy phân tích lại.' );
				}
				$body = $this->recheck( $advice );
				return $this->send( $advice, $body, $user );
			}
		);
	}

	/**
	 * Put the old value back.
	 *
	 * @return string What happened, for the owner.
	 * @throws SyncException When it cannot be done, with the reason.
	 */
	public function undo( int $id, int $user ): string {
		return $this->locked(
			function () use ( $id, $user ): string {
				$advice = $this->store->find( $this->ctx->shop_id, $id );
				$back   = $advice ? self::reverse( $advice ) : null;
				if ( ! $advice || ! $back ) {
					throw new SyncException( 'Việc này không trả về số cũ được từ plugin. Hãy chỉnh trong Kênh Marketing.' );
				}
				$row = $this->refresh( $advice['campaign_id'] );
				if ( ! self::matches( $row, $advice['action'], $advice['body']['new'] ) ) {
					throw new SyncException( 'Chiến dịch đã được đổi tiếp sau đó, nên plugin không tự trả về số cũ.' );
				}
				$body   = [
					'title'      => 'Trả về số cũ: ' . ( $advice['body']['title'] ?? '' ),
					'name'       => (string) ( $advice['body']['name'] ?? '' ),
					'why'        => 'Người quản trị bấm trả về số cũ.',
					'risk'       => '',
					'check_days' => 7,
					'old'        => $advice['body']['new'],
					'new'        => $back['new'],
					'evidence'   => [],
					'warnings'   => [],
				];
				$new_id = $this->store->add( $this->ctx->shop_id, $advice['report_id'], $back['action'], $advice['campaign_id'], $advice['item_id'], $body, $this->now );
				try {
					$message = $this->send( (array) $this->store->find( $this->ctx->shop_id, $new_id ), $body, $user );
				} catch ( ApiException $e ) {
					$this->store->decide( $new_id, AdviceRepository::EXPIRED, '', 0, $this->now ); // Bấm lại thì tạo lần trả về khác.
					throw $e;
				}
				$this->store->decide( $id, AdviceRepository::UNDONE, $advice['result'], 0, $this->now );
				return $message;
			}
		);
	}

	/**
	 * How to take an applied change back.
	 *
	 * @param array<string,mixed> $advice Row.
	 * @return array{action:string,new:array<string,mixed>}|null null = cannot be taken back here.
	 */
	public static function reverse( array $advice ): ?array {
		$old = $advice['body']['old'] ?? [];
		$new = $advice['body']['new'] ?? [];
		if ( AdviceRepository::APPLIED !== $advice['status'] || ! $advice['campaign_id'] ) {
			return null;
		}
		switch ( $advice['action'] ) {
			case AdviceGuard::PAUSE:
				return [
					'action' => AdviceGuard::RESUME,
					'new'    => [ 'status' => 'ongoing' ] + $new,
				];
			case AdviceGuard::RESUME:
			case AdviceGuard::CREATE:
				return [
					'action' => AdviceGuard::PAUSE,
					'new'    => [ 'status' => 'paused' ] + $new,
				];
			case AdviceGuard::BUDGET:
				return ! empty( $old['budget'] ) ? [
					'action' => AdviceGuard::BUDGET,
					'new'    => [ 'budget' => $old['budget'] ] + $new,
				] : null;
			case AdviceGuard::ROAS:
				return ! empty( $old['roas'] ) ? [
					'action' => AdviceGuard::ROAS,
					'new'    => [ 'roas' => $old['roas'] ] + $new,
				] : null;
		}
		return null;
	}

	/**
	 * Changes Shopee had not shown yet when they were sent.
	 */
	public function settle(): void {
		foreach ( $this->store->with_status( $this->ctx->shop_id, [ AdviceRepository::CHECKING ] ) as $advice ) {
			$campaign = $advice['campaign_id'];
			if ( ! $campaign && AdviceGuard::CREATE === $advice['action'] ) {
				$campaign = $this->created( $advice );
			}
			$row = $campaign ? $this->ads->campaign( $this->ctx->shop_id, $campaign ) : null;
			if ( $row && self::matches( $row, $advice['action'], $advice['body']['new'] ) ) {
				$this->store->rewrite( $advice['id'], $advice['body'], $campaign );
				$this->store->decide( $advice['id'], AdviceRepository::APPLIED, 'Đã đối chiếu: Shopee đã có đúng thay đổi này.', 0, $this->now );
			} elseif ( $advice['decided_at'] < $this->now - self::GIVE_UP ) {
				$this->store->decide( $advice['id'], AdviceRepository::FAILED, 'Sau ' . intdiv( self::GIVE_UP, 3600 ) . ' giờ Shopee vẫn chưa có thay đổi này. ' . $advice['result'], 0, $this->now );
				$this->ctx->notifier->alert( 'ads_write', 'Một thay đổi quảng cáo chưa vào Shopee. Xem Shopee Sync → Quảng cáo → Đề xuất.' );
			}
		}
	}

	/**
	 * @param callable():string $work Work.
	 * @throws SyncException When another change is being made.
	 */
	private function locked( callable $work ): string {
		if ( ! $this->plugin->settings()->get( 'ads_write' ) ) {
			throw new SyncException( 'Chưa cho phép plugin ghi lên Dịch vụ Hiển thị. Bật ở Quảng cáo → Thiết lập.' );
		}
		if ( ! $this->plugin->lock()->acquire( self::LOCK, 120 ) ) {
			throw new SyncException( 'Đang có một thay đổi khác được gửi lên Shopee. Thử lại sau ít giây.' );
		}
		try {
			return $work();
		} catch ( ApiException $e ) {
			if ( $e->is_rate_limited() ) {
				throw new SyncException( 'Shopee đang giới hạn số lần gọi nên chưa đổi gì. Thử lại sau vài phút.' );
			}
			throw $e;
		} finally {
			$this->plugin->lock()->release( self::LOCK );
		}
	}

	/**
	 * Read one campaign from Shopee and keep it.
	 *
	 * @return array<string,mixed> Row of ads_campaigns.
	 * @throws SyncException When Shopee does not know it.
	 */
	private function refresh( int $campaign_id ): array {
		$raw = $this->ctx->api->ads_settings( [ $campaign_id ] )[ $campaign_id ] ?? null;
		if ( ! is_array( $raw ) ) {
			throw new SyncException( 'Shopee không còn chiến dịch này.' );
		}
		$this->ads->save_campaign( $this->ctx->shop_id, $campaign_id, AdsRepository::row( $raw ), $this->now );
		return (array) $this->ads->campaign( $this->ctx->shop_id, $campaign_id );
	}

	/**
	 * Is the proposal still right with what Shopee says now?
	 *
	 * @param array<string,mixed> $advice Row.
	 * @return array<string,mixed> Its body with fresh old and new values.
	 * @throws SyncException When not, with the reason. The advice is closed then.
	 */
	private function recheck( array $advice ): array {
		$body = $advice['body'];
		if ( $advice['campaign_id'] ) {
			$row = $this->refresh( $advice['campaign_id'] );
			foreach ( [ AdviceGuard::BUDGET, AdviceGuard::ROAS, AdviceGuard::PAUSE ] as $field ) {
				if ( ! self::matches( $row, $field, $body['old'], true ) ) {
					$this->store->decide( $advice['id'], AdviceRepository::EXPIRED, 'Chiến dịch đã được chỉnh từ lúc có đề xuất.', get_current_user_id(), $this->now );
					throw new SyncException( 'Chiến dịch đã được chỉnh từ lúc có đề xuất này, nên plugin không áp dụng. Hãy phân tích lại.' );
				}
			}
		}
		$dossier = AdsAdvisor::dossier( $this->plugin, $this->now )->build();
		$checked = AdviceGuard::check(
			[
				'action'      => $advice['action'],
				'campaign_id' => $advice['campaign_id'],
				'item_id'     => $advice['item_id'],
				'budget'      => $body['new']['budget'] ?? null,
				'roas'        => $body['new']['roas'] ?? null,
				'start_date'  => max( (string) ( $body['new']['start_date'] ?? '' ), Time::format( $this->now, 'Y-m-d' ) ),
				'end_date'    => $body['new']['end_date'] ?? '',
			],
			$dossier
		);
		if ( '' !== $checked['problem'] ) {
			$this->store->decide( $advice['id'], AdviceRepository::FAILED, $checked['problem'], get_current_user_id(), $this->now );
			throw new SyncException( 'Chưa áp dụng: ' . $checked['problem'] );
		}
		return [
			'old' => $checked['old'],
			'new' => $checked['new'],
		] + $body;
	}

	/**
	 * @param array<string,mixed> $advice Row.
	 * @param array<string,mixed> $body   Body to send.
	 * @return string What happened.
	 * @throws SyncException When Shopee refused.
	 */
	private function send( array $advice, array $body, int $user ): string {
		$id        = (int) $advice['id'];
		$campaign  = (int) $advice['campaign_id'];
		$action    = (string) $advice['action'];
		$new       = $body['new'];
		$reference = 'opl-' . $this->ctx->shop_id . '-' . $id . '-' . substr( md5( $action . wp_json_encode( $new ) ), 0, 10 );
		$this->store->rewrite( $id, $body, $campaign );
		$this->store->decide( $id, AdviceRepository::CHECKING, '', $user, $this->now );
		$this->ctx->log->info( 'ads', 'Người dùng #' . $user . ' áp dụng đề xuất #' . $id . ': ' . self::describe( $action, $body ), [ 'campaign_id' => $campaign ] );
		try {
			if ( AdviceGuard::CREATE === $action ) {
				$campaign = $this->ctx->api->ads_create( (int) $new['item_id'], (int) $new['budget'], (float) $new['roas'], AdsMetrics::api_day( (string) $new['start_date'] ), '' === (string) $new['end_date'] ? '' : AdsMetrics::api_day( (string) $new['end_date'] ), $reference );
			} else {
				$values = AdviceGuard::BUDGET === $action ? [ 'budget' => (int) $new['budget'] ] : ( AdviceGuard::ROAS === $action ? [ 'roas_target' => (float) $new['roas'] ] : [] );
				$this->ctx->api->ads_edit( $campaign, self::EDITS[ $action ], $values, $reference );
			}
		} catch ( ApiException $e ) {
			if ( $e->is_rate_limited() ) {
				$this->store->decide( $id, AdviceRepository::FRESH, '', 0, $this->now ); // Chưa có gì xảy ra: bấm lại được.
				throw $e;
			}
			if ( ! $e->is_retryable() ) {
				$reason = trim( ( self::REFUSALS[ $e->short_code() ] ?? '' ) . ' ' . $e->getMessage() );
				$this->store->decide( $id, AdviceRepository::FAILED, $reason, 0, $this->now );
				$this->ctx->log->warning( 'ads', 'Shopee không nhận thay đổi quảng cáo của đề xuất #' . $id . ': ' . $e->getMessage(), $e->context() );
				throw new SyncException( 'Shopee không nhận thay đổi này, quảng cáo vẫn như cũ. ' . $reason );
			}
			// Không rõ Shopee đã làm hay chưa: đọc lại mới biết, không gửi lại.
			$this->ctx->log->warning( 'ads', 'Shopee trả lời không rõ khi áp dụng đề xuất #' . $id . ': ' . $e->getMessage(), $e->context() );
		}
		if ( $campaign ) {
			$this->store->rewrite( $id, $body, $campaign );
			if ( $this->read_back( $campaign, $action, $new ) ) {
				$this->store->decide( $id, AdviceRepository::APPLIED, 'Đã đối chiếu: Shopee đã có đúng thay đổi này.', 0, $this->now );
				$this->ctx->notifier->clear( 'ads_write' );
				return 'Đã áp dụng và đối chiếu lại với Shopee: ' . self::describe( $action, $body ) . '.';
			}
		}
		return 'Đã gửi lên Shopee nhưng chưa thấy thay đổi. Plugin sẽ tự đối chiếu lại trong ' . intdiv( self::GIVE_UP, 3600 ) . ' giờ tới và báo kết quả ở trang Đề xuất. Không cần bấm lại.';
	}

	/**
	 * @param array<string,mixed> $wanted New values.
	 */
	private function read_back( int $campaign_id, string $action, array $wanted ): bool {
		for ( $i = 0; $i < self::READS; $i++ ) {
			if ( $i > 0 ) {
				sleep( (int) apply_filters( 'opl_shopee_ads_gap', self::GAP ) );
			}
			try {
				if ( self::matches( $this->refresh( $campaign_id ), $action, $wanted ) ) {
					return true;
				}
			} catch ( SyncException $e ) {
				$this->ctx->log->warning( 'ads', 'Chưa đọc lại được chiến dịch ' . $campaign_id . ': ' . $e->getMessage() );
			}
		}
		return false;
	}

	/**
	 * Does the campaign have the values of a change?
	 *
	 * @param array<string,mixed> $row    Row of ads_campaigns.
	 * @param string              $action Which value matters.
	 * @param array<string,mixed> $values status, budget, roas, item_id.
	 * @param bool                $strict Compare the status exactly.
	 */
	public static function matches( array $row, string $action, array $values, bool $strict = false ): bool {
		$budget = abs( (int) ( $row['budget'] ?? 0 ) / 100 - (float) ( $values['budget'] ?? 0 ) ) < 1;
		$roas   = abs( (float) ( $row['roas_target'] ?? 0 ) - (float) ( $values['roas'] ?? 0 ) ) < 0.06; // Shopee giữ một số lẻ: 5,5 và 5,6 là hai mức khác nhau.
		switch ( $action ) {
			case AdviceGuard::BUDGET:
				return $budget;
			case AdviceGuard::ROAS:
				return $roas;
			case AdviceGuard::CREATE:
				return $budget && $roas && (string) $row['items'] === (string) ( $values['item_id'] ?? '' ) && in_array( $row['status'], [ 'ongoing', 'scheduled' ], true );
		}
		if ( $strict || 'paused' === ( $values['status'] ?? '' ) ) {
			return (string) $row['status'] === (string) ( $values['status'] ?? '' );
		}
		return in_array( $row['status'], [ 'ongoing', 'scheduled' ], true );
	}

	/**
	 * Find the campaign of a creation Shopee never confirmed.
	 *
	 * @param array<string,mixed> $advice Row.
	 */
	private function created( array $advice ): int {
		foreach ( $this->ads->campaigns( $this->ctx->shop_id ) as $id => $row ) {
			if ( (int) $row['first_at'] >= $advice['decided_at'] && self::matches( $row, AdviceGuard::CREATE, $advice['body']['new'] ) ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * "ngân sách mỗi ngày 100.000 ₫ → 120.000 ₫".
	 *
	 * @param array<string,mixed> $body Body.
	 */
	public static function describe( string $action, array $body ): string {
		$old = $body['old'] ?? [];
		$new = $body['new'] ?? [];
		switch ( $action ) {
			case AdviceGuard::BUDGET:
				return 'ngân sách mỗi ngày ' . AdsEvidence::show( $old['budget'] ?? null, '₫' ) . ' → ' . AdsEvidence::show( $new['budget'] ?? null, '₫' );
			case AdviceGuard::ROAS:
				return 'ROAS mục tiêu ' . AdsEvidence::show( $old['roas'] ?? null ) . ' → ' . AdsEvidence::show( $new['roas'] ?? null );
			case AdviceGuard::CREATE:
				return 'chiến dịch mới, ngân sách ' . AdsEvidence::show( $new['budget'] ?? null, '₫' ) . ' mỗi ngày, ROAS mục tiêu ' . AdsEvidence::show( $new['roas'] ?? null );
		}
		return mb_strtolower( AdviceGuard::ACTIONS[ $action ] ?? $action ) . ' chiến dịch';
	}
}
