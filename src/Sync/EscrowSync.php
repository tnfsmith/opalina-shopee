<?php
/**
 * Order income (escrow) for orders that are new or changed.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Sync;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class EscrowSync {

	/** Shopee khuyến nghị 1–20 đơn mỗi lần gọi batch. */
	const BATCH = 20;

	/** @var Context */
	private $ctx;

	public function __construct( Context $ctx ) {
		$this->ctx = $ctx;
	}

	/**
	 * @return bool true when the queue is empty.
	 */
	public function run( int $deadline ): bool {
		while ( time() < $deadline ) {
			$sns = $this->ctx->orders->escrow_queue( $this->ctx->shop_id, self::BATCH );
			if ( ! $sns ) {
				return true;
			}
			try {
				$entries = $this->ctx->api->escrow_detail_batch( $sns );
			} catch ( \Throwable $e ) {
				// Cả lô lỗi (quyền API, mạng, Shopee bảo trì...) vẫn tính là một lần thử: sổ kế toán chỉ chờ escrow
				// tối đa OrderRepository::MAX_ESCROW_ATTEMPTS lần, sau đó chốt ngày theo get_order_detail.
				$this->ctx->orders->escrow_failed( $sns, $this->ctx->shop_id );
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
}
