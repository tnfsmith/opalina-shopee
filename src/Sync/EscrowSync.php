<?php
/**
 * Order income (escrow) for orders that are new or changed.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Sync;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class EscrowSync {

	/** Shopee khuyến nghị 1–20 đơn mỗi lần gọi batch. */
	const BATCH = 20;

	const LASTING   = 'lasting';
	const TRANSIENT = 'transient';

	/** @var Context */
	private $ctx;

	public function __construct( Context $ctx ) {
		$this->ctx = $ctx;
	}

	/**
	 * @return bool true when the queue is empty.
	 */
	public function run( int $deadline ): bool {
		// Đơn có hoàn tiền đã được 1 ngày: lấy escrow thêm một lần (khoản hoàn có thể vào escrow muộn).
		$this->ctx->orders->requeue_after_refunds( $this->ctx->shop_id );
		$tried = [];
		while ( time() < $deadline ) {
			// Mỗi đơn tối đa một lần trong một lượt chạy: đơn lỗi không bị gọi lại ngay trong vài giây.
			$sns = $this->ctx->orders->escrow_queue( $this->ctx->shop_id, self::BATCH, $tried );
			if ( ! $sns ) {
				return true;
			}
			$tried = array_merge( $tried, $sns );
			try {
				$entries = $this->ctx->api->escrow_detail_batch( $sns );
			} catch ( \Throwable $e ) {
				// Cả lô lỗi: tính là một lượt thử của mỗi đơn, nhưng mỗi đơn tối đa một lượt mỗi giờ (lỗi bền như thiếu
				// quyền API) hoặc mỗi 6 giờ (lỗi tạm thời: giới hạn tốc độ, mạng, Shopee bảo trì). Lỗi token không tính:
				// khi đó đồng bộ đơn cũng dừng nên sổ kế toán vẫn chờ.
				$kind = self::failure_kind( $e );
				if ( '' !== $kind ) {
					$this->ctx->orders->escrow_failed( $sns, $this->ctx->shop_id, self::LASTING === $kind );
				}
				throw $e;
			}
			$ok     = [];
			$failed = [];
			foreach ( $entries as $entry ) {
				$detail = is_array( $entry['escrow_detail'] ?? null ) ? $entry['escrow_detail'] : $entry;
				$sn     = $detail['order_sn'] ?? ( $entry['order_sn'] ?? '' );
				$sn     = is_string( $sn ) ? $sn : '';
				if ( ! empty( $entry['fail_error'] ) || ! is_array( $detail['order_income'] ?? null ) ) {
					if ( '' !== $sn ) {
						$failed[ $sn ] = is_scalar( $entry['fail_error'] ?? null ) ? (string) $entry['fail_error'] : 'missing_income';
					}
					continue;
				}
				try {
					$ok[] = $this->ctx->orders->save_income( $detail, $this->ctx->shop_id );
				} catch ( SyncException $e ) {
					$failed[ $sn ] = $e->getMessage();
				}
			}
			$not_returned = array_diff( $sns, $ok, array_keys( $failed ) );
			$retry        = array_merge( array_keys( $failed ), $not_returned );
			$this->ctx->orders->escrow_failed( array_values( array_intersect( $retry, $sns ) ), $this->ctx->shop_id );
			if ( $failed ) {
				$this->ctx->log->warning( 'escrow', 'Không lấy được escrow của ' . count( $failed ) . ' đơn.', [ 'orders' => array_slice( $failed, 0, 20, true ) ] );
			}
			if ( ! $ok && count( $retry ) === count( $sns ) ) {
				// Cả lô đều lỗi: dừng lượt này để tránh gọi lặp vô ích.
				return true;
			}
		}
		return false;
	}

	/**
	 * How a failure of a whole batch counts toward the escrow attempts: LASTING (wrong permission, bad request...),
	 * TRANSIENT (rate limit, network, 5xx, maintenance) or '' for a token error, which stops the orders sync too.
	 */
	public static function failure_kind( \Throwable $e ): string {
		if ( $e instanceof ApiException && $e->is_auth_error() ) {
			return '';
		}
		return $e instanceof SyncException && $e->is_retryable() ? self::TRANSIENT : self::LASTING;
	}
}
