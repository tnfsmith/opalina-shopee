<?php
/**
 * Rules of the stock sync WooCommerce -> Shopee (pure functions).
 *
 * WooCommerce holds the real stock. Shopee lowers its own seller_stock as soon as an order is placed and gives it
 * back when the order is cancelled, so the same has to happen in WooCommerce before its number may be written to
 * Shopee: otherwise every write would put back what Shopee has just sold.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Stock;

use Opalina\ShopeeSync\Accounting\Rules;

defined( 'ABSPATH' ) || exit;

final class StockPlan {

	const WRITE = 'write';
	const SAME  = 'same';
	const SKIP  = 'skip';

	/** Trạng thái sản phẩm Shopee cho sửa tồn. */
	const WRITABLE_STATUSES = [ 'NORMAL', 'UNLIST' ];

	/** Trạng thái đơn cho biết hàng đã rời kho (kể cả khi thiếu pickup_done_time). */
	const SHIPPED_STATUSES = [ 'SHIPPED', 'TO_CONFIRM_RECEIVE', 'COMPLETED', 'TO_RETURN' ];

	/** Đơn do kho Shopee giao: hàng lấy từ kho Shopee, không đụng tồn của shop. */
	const SHOPEE_WAREHOUSE = 'fulfilled_by_shopee';

	const MAX_STOCK = 999999;

	/** Chờ trước lần thử tiếp theo (giây), theo số lần lỗi liên tiếp. */
	const BACKOFF = [ 300, 900, 2700, 8100, 21600 ];

	/**
	 * What to do with one Shopee model.
	 *
	 * @param int                                                                                       $woo    Woo quantity.
	 * @param int                                                                                       $buffer Units kept back.
	 * @param array{seller:?int,shopee:int,reserved:int,available:?int,locations:array<int,string>} $live   ItemMapper::live_stock().
	 * @param array{mode:string,value:int}|null                                                         $rule   StockRule::of(), null = the shared rule.
	 * @return array{action:string,stock:int,note:string}
	 */
	public static function decide( int $woo, int $buffer, array $live, ?array $rule = null ): array {
		$want = StockRule::want( $woo, $buffer, $rule ?? StockRule::sanitize( '', 0 ) );
		if ( null === $want ) {
			return self::result( self::SKIP, (int) $live['seller'], '' );
		}
		$want = min( self::MAX_STOCK, $want );
		if ( null === $live['seller'] ) {
			return self::result( self::SKIP, $want, 'Shopee không trả tồn kho do shop quản lý cho phân loại này.' );
		}
		if ( count( $live['locations'] ) > 1 ) {
			return self::result( self::SKIP, $want, 'Phân loại này có nhiều kho trên Shopee, plugin không tự chia tồn. Sửa ở Seller Center.' );
		}
		// Shopee không nhận tồn thấp hơn phần đang giữ cho khuyến mãi (trừ phần nằm ở kho Shopee).
		$floor = max( 0, $live['reserved'] - $live['shopee'] );
		$stock = max( $want, $floor );
		$note  = $stock > $want ? 'Shopee đang giữ ' . $floor . ' cho khuyến mãi nên không ghi thấp hơn được (cần ' . $want . ').' : '';
		return self::result( $stock === $live['seller'] ? self::SAME : self::WRITE, $stock, $note );
	}

	/**
	 * Has the order left the warehouse (now or at any earlier time)?
	 *
	 * @param array<string,mixed> $order       Order row.
	 * @param bool                $was_shipped Already seen as shipped.
	 */
	public static function shipped( array $order, bool $was_shipped = false ): bool {
		return $was_shipped
			|| in_array( (string) ( $order['order_status'] ?? '' ), self::SHIPPED_STATUSES, true )
			|| (int) ( $order['pickup_done_time'] ?? 0 ) > 0;
	}

	/**
	 * Does this order keep its units out of the Woo stock? Every order does from the moment it is placed (Shopee
	 * counts it the same way). A cancelled order gives them back only when the goods never left the warehouse: after a
	 * failed delivery the staff add them back once the parcel has arrived and been checked.
	 *
	 * @param array<string,mixed> $order       Order row.
	 * @param bool                $was_shipped Already seen as shipped.
	 */
	public static function holds_stock( array $order, bool $was_shipped = false ): bool {
		if ( self::SHOPEE_WAREHOUSE === strtolower( (string) ( $order['fulfillment_flag'] ?? '' ) ) ) {
			return false;
		}
		if ( 'CANCELLED' !== (string) ( $order['order_status'] ?? '' ) ) {
			return true;
		}
		return self::shipped( $order, $was_shipped ) || Rules::is_failed_delivery( $order );
	}

	/** Seconds to wait after the nth failure in a row. */
	public static function backoff( int $attempts ): int {
		return self::BACKOFF[ max( 0, min( count( self::BACKOFF ), $attempts ) - 1 ) ];
	}

	/**
	 * @return array{action:string,stock:int,note:string}
	 */
	private static function result( string $action, int $stock, string $note ): array {
		return [
			'action' => $action,
			'stock'  => $stock,
			'note'   => $note,
		];
	}
}
