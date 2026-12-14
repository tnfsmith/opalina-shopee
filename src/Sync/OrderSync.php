<?php
/**
 * Orders: backfill (backwards by create_time, down to what Shopee still
 * returns), incremental (forwards by update_time) and targeted refresh.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Sync;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class OrderSync {

	/** Lấy chồng 30 phút lên khoảng trước để không sót đơn cập nhật muộn. */
	const OVERLAP = 1800;

	/** Số lần thử một cửa sổ backfill lỗi trước khi bỏ qua. */
	const WINDOW_ATTEMPTS = 3;

	/** Số cửa sổ liên tiếp bị Shopee từ chối thì coi như đã chạm giới hạn lịch sử. */
	const MAX_REJECTED_WINDOWS = 6;

	/** @var Context */
	private $ctx;

	public function __construct( Context $ctx ) {
		$this->ctx = $ctx;
	}

	/**
	 * @return bool true when the backfill is finished.
	 * @throws ApiException On retryable API errors (caller reschedules).
	 */
	public function backfill( int $deadline ): bool {
		$s = $this->ctx->state( 'orders_backfill' ) + self::backfill_defaults( $this->ctx->connected_at );
		if ( ! empty( $s['done'] ) ) {
			return true;
		}
		while ( time() < $deadline ) {
			[ $from, $to ] = Time::window_before( (int) $s['window_to'] );
			try {
				$page              = $this->ctx->api->order_list( 'create_time', $from, $to, (string) $s['cursor'] );
				$s['attempts']     = 0;
				$s['error_streak'] = 0;
			} catch ( ApiException $e ) {
				if ( $e->is_retryable() ) {
					$this->ctx->save_state( 'orders_backfill', $s );
					throw $e;
				}
				$s['attempts'] = (int) $s['attempts'] + 1;
				$this->ctx->log->warning( 'orders', 'Backfill: Shopee từ chối cửa sổ ' . Time::format( $from, 'd/m/Y' ) . ' – ' . Time::format( $to, 'd/m/Y' ) . ': ' . $e->getMessage(), $e->context() );
				if ( $s['attempts'] < self::WINDOW_ATTEMPTS ) {
					$this->ctx->save_state( 'orders_backfill', $s );
					return false;
				}
				// Bỏ qua cửa sổ này.
				$s    = self::skip_window( $s, $to );
				$page = [
					'sns'         => [],
					'more'        => false,
					'next_cursor' => '',
					'warning'     => '',
				];
				if ( ! empty( $s['done'] ) ) {
					$this->ctx->save_state( 'orders_backfill', $s );
					$this->ctx->log->info( 'orders', 'Backfill đơn hàng dừng: ' . $s['stop_reason'] );
					return true;
				}
			}

			$stored     = $this->store( $page['sns'] );
			$s['found'] = (int) $s['found'] + $stored;
			if ( '' !== $page['warning'] ) {
				$this->ctx->log->warning( 'orders', 'Shopee cảnh báo: ' . $page['warning'] );
			}
			if ( $page['more'] ) {
				$s['cursor'] = $page['next_cursor'];
			} else {
				$s['cursor']    = '';
				$s['windows']   = (int) $s['windows'] + 1;
				$s['window_to'] = $from - 1;
				if ( $from <= Time::BACKFILL_FLOOR ) {
					$s['done']        = true;
					$s['finished_at'] = time();
					$s['stop_reason'] = 'Đã quét tới mốc ' . Time::format( Time::BACKFILL_FLOOR, 'd/m/Y' ) . '.';
				}
			}
			$this->ctx->save_state( 'orders_backfill', $s );
			if ( ! empty( $s['done'] ) ) {
				$this->ctx->log->info( 'orders', 'Backfill đơn hàng hoàn tất: ' . $s['found'] . ' đơn. ' . $s['stop_reason'] );
				return true;
			}
		}
		return false;
	}

	/**
	 * @return bool true when caught up with "now".
	 */
	public function incremental( int $deadline ): bool {
		$s   = $this->ctx->state( 'orders_incremental' ) + [
			'last_to' => 0,
			'from'    => 0,
			'to'      => 0,
			'cursor'  => '',
		];
		$now = time();
		while ( time() < $deadline ) {
			if ( ! $s['from'] ) {
				$last = $s['last_to'] ? (int) $s['last_to'] : $this->ctx->connected_at;
				if ( $last >= $now - 60 ) {
					return true;
				}
				[ $s['from'], $s['to'] ] = Time::window_after( max( 1, $last - self::OVERLAP ), $now );
				$s['cursor']             = '';
			}
			$page = $this->ctx->api->order_list( 'update_time', (int) $s['from'], (int) $s['to'], (string) $s['cursor'] );
			$this->store( $page['sns'] );
			if ( $page['more'] ) {
				$s['cursor'] = $page['next_cursor'];
			} else {
				$s['last_to'] = (int) $s['to'];
				$s['from']    = 0;
				$s['to']      = 0;
				$s['cursor']  = '';
			}
			$this->ctx->save_state( 'orders_incremental', $s );
			if ( ! $s['from'] && (int) $s['last_to'] >= $now - 60 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Re-fetch specific orders (push notifications, manual refresh).
	 *
	 * @param string[] $order_sns Order numbers.
	 */
	public function refresh( array $order_sns ): int {
		return $this->store( $order_sns );
	}

	/**
	 * @param string[] $order_sns Order numbers.
	 */
	private function store( array $order_sns ): int {
		$stored = 0;
		foreach ( array_chunk( array_values( array_unique( $order_sns ) ), 50 ) as $chunk ) {
			$orders = $this->ctx->api->order_detail( $chunk );
			if ( count( $orders ) < count( $chunk ) ) {
				$this->ctx->log->warning( 'orders', 'Shopee trả thiếu chi tiết ' . ( count( $chunk ) - count( $orders ) ) . ' đơn.' );
			}
			$stored += $this->ctx->orders->save_orders( $orders, $this->ctx->shop_id );
		}
		return $stored;
	}

	/**
	 * Backfill state after Shopee refused a window WINDOW_ATTEMPTS times: the window is skipped and `rejected_to`
	 * keeps the end of the newest window skipped (the backfill walks back in time, so it is the first one). Data at or
	 * before `rejected_to` may be missing, so the accounting ledger does not let its start date go back that far
	 * (Ledger::history_floor). After MAX_REJECTED_WINDOWS refused windows in a row the backfill stops; its
	 * stop_reason starts with "Shopee không trả dữ liệu trước", which Ledger::history_stops looks for.
	 *
	 * @param array<string,mixed> $s  Backfill state.
	 * @param int                 $to End of the refused window (Unix time).
	 * @return array<string,mixed>
	 */
	public static function skip_window( array $s, int $to, ?int $now = null ): array {
		$s['attempts']     = 0;
		$s['error_streak'] = (int) ( $s['error_streak'] ?? 0 ) + 1;
		$s['rejected_to']  = max( (int) ( $s['rejected_to'] ?? 0 ), $to );
		if ( $s['error_streak'] >= self::MAX_REJECTED_WINDOWS ) {
			$s['done']        = true;
			$s['finished_at'] = $now ?? time();
			$s['stop_reason'] = 'Shopee không trả dữ liệu trước ' . Time::format( (int) $s['rejected_to'], 'd/m/Y' ) . '.';
		}
		return $s;
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function backfill_defaults( int $start ): array {
		return [
			'window_to'    => $start > 0 ? $start : time(),
			'cursor'       => '',
			'done'         => false,
			'found'        => 0,
			'windows'      => 0,
			'attempts'     => 0,
			'error_streak' => 0,
			'started_at'   => time(),
			'stop_reason'  => '',
		];
	}
}
