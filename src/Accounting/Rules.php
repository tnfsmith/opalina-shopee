<?php
/**
 * Accounting rules for the daily invoice report (pure functions).
 *
 * - An order is a purchase once it has left UNPAID and is not (being) cancelled.
 * - Each order is listed for invoicing once, on the first day it is closed as a
 *   purchase.
 * - A cancelled order that had been invoiced needs its invoice cancelled. It is
 *   a failed delivery when it had been handed to the carrier or Shopee gives a
 *   delivery reason; otherwise it is a cancellation before shipping.
 * - An ACCEPTED return/refund on an invoiced order needs the invoice cancelled
 *   (whole order returned) or adjusted (part of it).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Accounting;

use Opalina\ShopeeSync\Support\Money;

defined( 'ABSPATH' ) || exit;

final class Rules {

	const INVOICE = 'invoice';
	const CANCEL  = 'cancel';
	const FAILED  = 'failed_delivery';
	const REFUND  = 'return';

	const EVENTS = [ self::INVOICE, self::CANCEL, self::FAILED, self::REFUND ];

	const LABELS = [
		self::INVOICE => 'Xuất hóa đơn',
		self::CANCEL  => 'Hủy đơn (trước khi giao)',
		self::FAILED  => 'Giao thất bại / hoàn về',
		self::REFUND  => 'Trả hàng / hoàn tiền',
	];

	/** Việc kế toán cần làm cho từng nghiệp vụ. */
	const TODO = [
		self::INVOICE => 'Xuất hóa đơn cho các đơn ở trang "Xuất hóa đơn".',
		self::CANCEL  => 'Hủy hóa đơn đã xuất (xem cột "Ngày đã xuất HĐ").',
		self::FAILED  => 'Hủy hóa đơn đã xuất (xem cột "Ngày đã xuất HĐ").',
		self::REFUND  => 'Trả toàn bộ: hủy hóa đơn. Trả một phần: lập hóa đơn điều chỉnh giảm.',
	];

	/** Trạng thái chưa phải (hoặc không còn là) đơn mua. */
	const NOT_PURCHASED = [ 'UNPAID', 'CANCELLED', 'IN_CANCEL' ];

	/** Trạng thái yêu cầu trả hàng đã được chấp nhận hoàn tiền. */
	const REFUND_STATUSES = [ 'ACCEPTED' ];

	/** Lý do hủy (chữ thường) cho biết hàng đã đi giao. */
	const FAILED_REASONS = [ 'failed delivery', 'failed_delivery', 'parcel is lost', 'parcel_is_lost', 'parcel lost', 'lost parcel' ];

	const SCOPE_FULL    = 'full';
	const SCOPE_PARTIAL = 'partial';

	/**
	 * @param array<string,mixed> $order Order row.
	 */
	public static function is_failed_delivery( array $order ): bool {
		if ( (int) ( $order['pickup_done_time'] ?? 0 ) > 0 ) {
			return true;
		}
		$reason = strtolower( (string) ( $order['cancel_reason'] ?? '' ) );
		foreach ( self::FAILED_REASONS as $needle ) {
			if ( false !== strpos( $reason, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<string,mixed> $order Cancelled order row.
	 */
	public static function cancel_event( array $order ): string {
		return self::is_failed_delivery( $order ) ? self::FAILED : self::CANCEL;
	}

	/**
	 * SQL condition "failed delivery" for an orders alias. Percent signs are
	 * doubled because the condition goes through $wpdb->prepare().
	 */
	public static function failed_sql( string $alias ): string {
		$parts = [ "COALESCE({$alias}.pickup_done_time,0) > 0" ];
		foreach ( self::FAILED_REASONS as $needle ) {
			$parts[] = "LOWER({$alias}.cancel_reason) LIKE '%%" . $needle . "%%'";
		}
		return '(' . implode( ' OR ', $parts ) . ')';
	}

	/**
	 * SQL condition: the order has no accepted return. An order handled as a
	 * return is not also reported as a cancellation, so its invoice is never
	 * cancelled twice.
	 */
	public static function not_refunded_sql( string $alias, string $returns_table ): string {
		$status = "'" . implode( "','", self::REFUND_STATUSES ) . "'";
		return "NOT EXISTS (SELECT 1 FROM {$returns_table} rr WHERE rr.shop_id = {$alias}.shop_id AND rr.order_sn = {$alias}.order_sn AND rr.status IN ({$status}))";
	}

	/** SQL condition: the order was really bought (paid, or cash on delivery). */
	public static function purchased_sql( string $alias ): string {
		return "({$alias}.cod = 1 OR COALESCE({$alias}.pay_time,0) > 0 OR {$alias}.order_status NOT IN ('UNPAID','CANCELLED','IN_CANCEL',''))";
	}

	/** order_income.items[].activity_type của sản phẩm trong combo khuyến mãi. */
	const BUNDLE_DEAL = 'bundle_deal';

	/** Ghi chú cho dòng combo khi chưa có escrow. */
	const BUNDLE_NOTE = 'Combo khuyến mãi: get_order_detail không chia giá theo sản phẩm (trả 0), tạm lấy giá gốc. Đối chiếu Seller Center.';

	/**
	 * Invoice lines from order_items rows (get_order_detail item_list, money in minor units), used while the order's
	 * escrow has not come. Shopee gives model_discounted_price 0 for a bundle deal item: its price is not split per
	 * item, so the line keeps the original price and says so.
	 *
	 * @param array<int,array<string,mixed>> $items Items.
	 * @return array<int,array<string,mixed>>
	 */
	public static function invoice_lines( array $items ): array {
		$lines = [];
		foreach ( $items as $item ) {
			$qty      = (int) ( $item['quantity'] ?? 0 );
			$original = self::int_or_null( $item['original_price'] ?? null );
			$price    = self::int_or_null( $item['discounted_price'] ?? null );
			$bundle   = 0 === $price && null !== $original && $original > 0;
			$price    = null !== $price && $price > 0 ? $price : $original;
			$lines[]  = [
				'sku'            => (string) ( $item['sku'] ?? '' ),
				'item_sku'       => (string) ( $item['item_sku'] ?? '' ),
				'model_sku'      => (string) ( $item['model_sku'] ?? '' ),
				'name'           => (string) ( $item['item_name'] ?? '' ),
				'model'          => (string) ( $item['model_name'] ?? '' ),
				'qty'            => $qty,
				'original_price' => $original,
				'price'          => $price,
				'total'          => null === $price ? null : $price * $qty,
				'voucher_seller' => null,
				'voucher_shopee' => null,
				'coins'          => null,
				'source'         => 'order',
				'note'           => $bundle ? self::BUNDLE_NOTE : '',
			];
		}
		return $lines;
	}

	/**
	 * Invoice lines from get_escrow_detail order_income.items[], the source Shopee gives for the Seller Center order
	 * report (Open Platform FAQ 639: Original Price, Deal Price, Quantity, SKU, names). original_price,
	 * discounted_price and the discounts are the line's subtotals; unit prices are derived. Money in minor units.
	 *
	 * Shopee gives discount_from_coin 0 for a bundle deal item (its coins are not split per item), so such a line
	 * leaves Shopee Xu empty and notes the order's coins (order_income.coins, the field FAQ 639 maps to the report).
	 *
	 * @param array<int,mixed> $items       order_income.items.
	 * @param int|null         $order_coins order_income.coins in minor units.
	 * @return array<int,array<string,mixed>>
	 */
	public static function escrow_lines( array $items, ?int $order_coins = null ): array {
		$lines = [];
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$qty       = max( 0, (int) ( $item['quantity_purchased'] ?? 0 ) );
			$original  = Money::minor_or_null( $item['original_price'] ?? null );
			$total     = Money::minor_or_null( $item['discounted_price'] ?? null );
			$item_sku  = (string) ( $item['item_sku'] ?? '' );
			$model_sku = (string) ( $item['model_sku'] ?? '' );
			$bundle    = is_string( $item['activity_type'] ?? null ) && self::BUNDLE_DEAL === strtolower( trim( $item['activity_type'] ) );
			$lines[]   = [
				'sku'            => '' !== $model_sku ? $model_sku : $item_sku,
				'item_sku'       => $item_sku,
				'model_sku'      => $model_sku,
				'name'           => (string) ( $item['item_name'] ?? '' ),
				'model'          => (string) ( $item['model_name'] ?? '' ),
				'qty'            => $qty,
				'original_price' => self::unit( $original, $qty ),
				'price'          => self::unit( $total, $qty ),
				'total'          => $total,
				'voucher_seller' => Money::minor_or_null( $item['discount_from_voucher_seller'] ?? null ),
				'voucher_shopee' => Money::minor_or_null( $item['discount_from_voucher_shopee'] ?? null ),
				'coins'          => $bundle ? null : Money::minor_or_null( $item['discount_from_coin'] ?? null ),
				'source'         => 'escrow',
				'note'           => $bundle ? self::bundle_coins_note( $order_coins ) : '',
			];
		}
		return $lines;
	}

	/** Ghi chú Shopee Xu cho dòng combo (escrow). */
	public static function bundle_coins_note( ?int $order_coins ): string {
		$note = 'Combo khuyến mãi: Shopee không chia Shopee Xu theo sản phẩm (discount_from_coin = 0).';
		if ( null !== $order_coins && 0 !== $order_coins ) {
			$note .= ' Shopee Xu cả đơn: ' . Money::format( $order_coins ) . ' (order_income.coins).';
		}
		return $note;
	}

	/** Unit price from a line's subtotal. */
	private static function unit( ?int $subtotal, int $qty ): ?int {
		if ( null === $subtotal ) {
			return null;
		}
		return $qty > 1 ? (int) round( $subtotal / $qty ) : $subtotal;
	}

	/**
	 * Lines of a return, from the raw get_return_list entry.
	 *
	 * @param array<string,mixed> $raw Return entry.
	 * @return array<int,array{sku:string,name:string,qty:int,price:int|null,refund:int|null}>
	 */
	public static function return_lines( array $raw ): array {
		$lines = [];
		foreach ( (array) ( $raw['item'] ?? [] ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$sku     = (string) ( $item['variation_sku'] ?? '' );
			$sku     = '' !== $sku ? $sku : (string) ( $item['item_sku'] ?? '' );
			$lines[] = [
				'sku'    => $sku,
				'name'   => (string) ( $item['name'] ?? ( $item['item_name'] ?? '' ) ),
				'qty'    => (int) ( $item['amount'] ?? ( $item['quantity'] ?? 0 ) ),
				'price'  => Money::minor_or_null( $item['item_price'] ?? null ),
				'refund' => Money::minor_or_null( $item['refund_amount'] ?? null ),
			];
		}
		return $lines;
	}

	/**
	 * @param array<int,array<string,mixed>> $lines Lines with a "total" key.
	 */
	public static function lines_total( array $lines ): ?int {
		$sum = null;
		foreach ( $lines as $line ) {
			if ( isset( $line['total'] ) ) {
				$sum = (int) $sum + (int) $line['total'];
			}
		}
		return $sum;
	}

	/**
	 * @param array<int,array<string,mixed>> $lines Lines with a "qty" key.
	 */
	public static function lines_qty( array $lines ): int {
		$sum = 0;
		foreach ( $lines as $line ) {
			$sum += (int) ( $line['qty'] ?? 0 );
		}
		return $sum;
	}

	/** Whole order returned, or only part of it. */
	public static function return_scope( int $returned_qty, int $invoiced_qty, ?int $refund = null, ?int $invoiced_amount = null ): string {
		if ( $invoiced_qty > 0 && $returned_qty > 0 ) {
			return $returned_qty >= $invoiced_qty ? self::SCOPE_FULL : self::SCOPE_PARTIAL;
		}
		if ( null !== $refund && null !== $invoiced_amount && $invoiced_amount > 0 ) {
			return $refund >= $invoiced_amount ? self::SCOPE_FULL : self::SCOPE_PARTIAL;
		}
		return self::SCOPE_FULL;
	}

	public static function scope_label( string $scope ): string {
		return self::SCOPE_PARTIAL === $scope ? 'Một phần → HĐ điều chỉnh giảm' : 'Toàn bộ → hủy HĐ';
	}

	/**
	 * @param array<string,mixed> $order Order row or snapshot.
	 */
	public static function payment_label( array $order ): string {
		$method = (string) ( $order['payment_method'] ?? '' );
		if ( ! empty( $order['cod'] ) ) {
			return '' !== $method ? $method : 'COD';
		}
		return $method;
	}

	/**
	 * @param mixed $value Value.
	 */
	private static function int_or_null( $value ): ?int {
		return null === $value || '' === $value ? null : (int) $value;
	}
}
