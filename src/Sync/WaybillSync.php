<?php
/**
 * Gets the shipping label (phiếu gửi hàng) of each Shopee order the shop has arranged, and keeps it for 30 days.
 * Printing a label does not change the order or its shipment: Shopee only makes a PDF of what is already there.
 * Only runs when the owner turned it on in Cài đặt.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Sync;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Db\WaybillRepository;

defined( 'ABSPATH' ) || exit;

final class WaybillSync {

	const BATCH = 10;

	/** Khi Shopee chưa đưa ra loại phiếu nên dùng. */
	const DEFAULT_TYPE = 'NORMAL_AIR_WAYBILL';

	/** Số lần hỏi xem phiếu đã tạo xong chưa trong một lượt, cách nhau 2 giây. */
	const POLLS = 4;

	/** @var Context */
	private $ctx;

	/** @var WaybillRepository */
	private $store;

	/** @var callable(int):void */
	private $sleep;

	/**
	 * @param callable|null $sleep fn(seconds), for tests.
	 */
	public function __construct( Context $ctx, ?WaybillRepository $store = null, ?callable $sleep = null ) {
		$this->ctx   = $ctx;
		$this->store = $store ?? new WaybillRepository();
		$this->sleep = $sleep ?? 'sleep';
	}

	/**
	 * @return bool true when no order is waiting for its label in this run.
	 * @throws ApiException On token, rate-limit, network or server errors (the scheduler retries later).
	 */
	public function run( int $deadline ): bool {
		$this->store->purge( time() );
		$tried = [];
		$got   = 0;
		$fails = [];
		try {
			while ( time() < $deadline ) {
				$rows = $this->store->queue( $this->ctx->shop_id, time(), self::BATCH, $tried );
				if ( ! $rows ) {
					return true;
				}
				foreach ( $rows as $row ) {
					if ( time() >= $deadline ) {
						return false;
					}
					$tried[] = $row['order_sn'];
					$error   = $this->one( $row, $deadline );
					if ( null === $error ) {
						++$got;
					} elseif ( '' !== $error ) {
						$fails[ $row['order_sn'] ] = $error;
					}
				}
			}
			return false;
		} finally {
			if ( $got > 0 ) {
				$this->ctx->log->info( 'waybills', 'Đã lấy ' . $got . ' phiếu gửi hàng từ Shopee.' );
			}
			if ( $fails ) {
				$this->ctx->log->warning( 'waybills', 'Chưa lấy được phiếu gửi hàng của ' . count( $fails ) . ' đơn.', [ 'orders' => array_slice( $fails, 0, 20, true ) ] );
			}
		}
	}

	/**
	 * Take one order as far as it goes now.
	 *
	 * @param array{order_sn:string,package_number:string,status:string,tracking_number:string,doc_type:string,tries:int} $row WaybillRepository::queue().
	 * @return string|null null = got the label; '' = not ready yet; else why it failed.
	 * @throws ApiException On errors that are not about this order.
	 */
	private function one( array $row, int $deadline ): ?string {
		$sn    = $row['order_sn'];
		$order = [
			'order_sn'       => $sn,
			'package_number' => $row['package_number'],
		];
		$keep  = [ 'package_number' => $row['package_number'] ];
		try {
			$tracking = $row['tracking_number'];
			if ( '' === $tracking ) {
				$tracking = $this->ctx->api->tracking_number( $sn, $row['package_number'] );
				if ( '' === $tracking ) {
					$this->store->mark( $this->ctx->shop_id, $sn, $keep + [ 'status' => WaybillRepository::WAIT ], time() );
					return '';
				}
			}
			$order['tracking_number'] = $tracking;
			$type                     = $row['doc_type'];
			if ( WaybillRepository::CREATING !== $row['status'] || '' === $type ) {
				$type                            = self::type( $this->ctx->api->waybill_step( 'get_shipping_document_parameter', $order ) );
				$order['shipping_document_type'] = $type;
				$this->ctx->api->waybill_step( 'create_shipping_document', $order );
			}
			$order['shipping_document_type'] = $type;
			for ( $i = 0; $i < self::POLLS; $i++ ) {
				$result = $this->ctx->api->waybill_step( 'get_shipping_document_result', $order );
				$status = strtoupper( is_scalar( $result['status'] ?? null ) ? (string) $result['status'] : '' );
				if ( 'READY' === $status ) {
					$pdf = $this->ctx->api->waybill_file( $order, $type );
					if ( '' === $pdf ) {
						throw new ApiException( 'not_pdf', 'Shopee không trả tệp PDF của phiếu.' );
					}
					$this->store->keep( $this->ctx->shop_id, $sn, $pdf, $type, time() );
					return null;
				}
				if ( 'FAILED' === $status ) {
					throw new ApiException( 'document_failed', 'Shopee báo không tạo được phiếu.' );
				}
				if ( $i + 1 >= self::POLLS || time() + 3 >= $deadline ) {
					break;
				}
				call_user_func( $this->sleep, 2 );
			}
			$this->store->mark(
				$this->ctx->shop_id,
				$sn,
				$keep + [
					'status'          => WaybillRepository::CREATING,
					'tracking_number' => $tracking,
					'doc_type'        => $type,
				],
				time()
			);
			return '';
		} catch ( ApiException $e ) {
			if ( EscrowSync::LASTING !== EscrowSync::failure_kind( $e ) ) {
				throw $e;
			}
			$why = trim( $e->short_code() . ': ' . $e->getMessage(), ': ' );
			$this->store->mark(
				$this->ctx->shop_id,
				$sn,
				$keep + [
					'status' => WaybillRepository::ERROR,
					'error'  => $why,
					'tries'  => $row['tries'] + 1,
				],
				time()
			);
			return $why;
		}
	}

	/**
	 * The label type Shopee suggests, else one it allows.
	 *
	 * @param array<string,mixed> $row Line of get_shipping_document_parameter.
	 */
	public static function type( array $row ): string {
		$suggested = is_scalar( $row['suggest_shipping_document_type'] ?? null ) ? trim( (string) $row['suggest_shipping_document_type'] ) : '';
		if ( '' !== $suggested ) {
			return $suggested;
		}
		$allowed = is_array( $row['selectable_shipping_document_type'] ?? null ) ? array_values( array_filter( $row['selectable_shipping_document_type'], 'is_string' ) ) : [];
		return $allowed[0] ?? self::DEFAULT_TYPE;
	}
}
