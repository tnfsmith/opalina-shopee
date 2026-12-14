<?php
/**
 * get_return_detail for returns that are new or changed: per-line refund_amount, activity[] (bundle deals),
 * partial-quantity and adjusted-refund flags, negotiation, seller compensation.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Sync;

use Opalina\ShopeeSync\Api\ApiException;

defined( 'ABSPATH' ) || exit;

final class ReturnDetailSync {

	const BATCH = 20;

	/** @var Context */
	private $ctx;

	public function __construct( Context $ctx ) {
		$this->ctx = $ctx;
	}

	/**
	 * @return bool true when no return is waiting.
	 * @throws ApiException On token, rate-limit, network or server errors (the scheduler retries later).
	 */
	public function run( int $deadline ): bool {
		$tried  = [];
		$failed = [];
		try {
			while ( time() < $deadline ) {
				$sns = $this->ctx->returns->detail_queue( $this->ctx->shop_id, self::BATCH, $tried );
				if ( ! $sns ) {
					return true;
				}
				foreach ( $sns as $sn ) {
					if ( time() >= $deadline ) {
						return false;
					}
					$tried[] = $sn;
					try {
						$detail = $this->ctx->api->return_detail( $sn );
					} catch ( ApiException $e ) {
						$kind = EscrowSync::failure_kind( $e );
						if ( EscrowSync::LASTING !== $kind ) {
							// Lỗi token / tạm thời: dừng lượt này, Scheduler thử lại sau.
							if ( EscrowSync::TRANSIENT === $kind ) {
								$this->ctx->returns->detail_failed( [ $sn ], $this->ctx->shop_id, false );
							}
							throw $e;
						}
						$this->ctx->returns->detail_failed( [ $sn ], $this->ctx->shop_id );
						$failed[ $sn ] = $e->getMessage();
						continue;
					}
					$got = $detail['return_sn'] ?? $sn;
					if ( ! $detail || ( is_scalar( $got ) && (string) $got !== $sn ) ) {
						$this->ctx->returns->detail_failed( [ $sn ], $this->ctx->shop_id );
						$failed[ $sn ] = 'Shopee không trả chi tiết của yêu cầu này.';
						continue;
					}
					$this->ctx->returns->save_detail( $this->ctx->shop_id, $sn, $detail );
				}
			}
			return false;
		} finally {
			if ( $failed ) {
				$this->ctx->log->warning( 'returns', 'Không lấy được chi tiết của ' . count( $failed ) . ' yêu cầu trả hàng.', [ 'returns' => array_slice( $failed, 0, 20, true ) ] );
			}
		}
	}
}
