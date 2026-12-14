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

	/** Ghi chú cho dòng combo có giá khi chưa có escrow. */
	const BUNDLE_ORDER_NOTE = 'Combo khuyến mãi: chưa có escrow nên chưa tách được "Giảm giá từ Combo của Shop" và Mã giảm giá của Shop. Đối chiếu Seller Center.';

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
			$zero     = 0 === $price && null !== $original && $original > 0;
			$bundle   = $zero || self::BUNDLE_DEAL === strtolower( trim( (string) ( $item['promotion_type'] ?? '' ) ) );
			$price    = null !== $price && $price > 0 ? $price : $original;
			$lines[]  = [
				'sku'            => (string) ( $item['sku'] ?? '' ),
				'item_id'        => self::id_or_null( $item['item_id'] ?? null ),
				'model_id'       => self::id_or_null( $item['model_id'] ?? null ),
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
				// Không có escrow thì không biết phần giảm của combo; sản phẩm thường thì không có combo.
				'combo_seller'   => $bundle ? null : 0,
				'activity'       => $bundle ? self::BUNDLE_DEAL : '',
				'source'         => 'order',
				'note'           => $zero ? self::BUNDLE_NOTE : ( $bundle ? self::BUNDLE_ORDER_NOTE : '' ),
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
			$selling   = Money::minor_or_null( $item['selling_price'] ?? null );
			$total     = Money::minor_or_null( $item['discounted_price'] ?? null );
			$item_sku  = (string) ( $item['item_sku'] ?? '' );
			$model_sku = (string) ( $item['model_sku'] ?? '' );
			$activity  = is_string( $item['activity_type'] ?? null ) ? strtolower( trim( $item['activity_type'] ) ) : '';
			$bundle    = self::BUNDLE_DEAL === $activity;
			$combo     = self::combo_discount( $bundle, $selling, $total );
			$note      = $bundle ? self::bundle_coins_note( $order_coins ) : '';
			if ( $bundle && null === $combo ) {
				$note .= ' ' . self::COMBO_UNKNOWN_NOTE;
			}
			$lines[] = [
				'sku'            => '' !== $model_sku ? $model_sku : $item_sku,
				'item_id'        => self::id_or_null( $item['item_id'] ?? null ),
				'model_id'       => self::id_or_null( $item['model_id'] ?? null ),
				'item_sku'       => $item_sku,
				'model_sku'      => $model_sku,
				'name'           => (string) ( $item['item_name'] ?? '' ),
				'model'          => (string) ( $item['model_name'] ?? '' ),
				'qty'            => $qty,
				'original_price' => self::unit( $original, $qty ),
				'selling_price'  => self::unit( $selling, $qty ),
				'price'          => self::unit( $total, $qty ),
				'total'          => $total,
				'voucher_seller' => Money::minor_or_null( $item['discount_from_voucher_seller'] ?? null ),
				'voucher_shopee' => Money::minor_or_null( $item['discount_from_voucher_shopee'] ?? null ),
				'coins'          => $bundle ? null : Money::minor_or_null( $item['discount_from_coin'] ?? null ),
				'combo_seller'   => $combo,
				'activity'       => $activity,
				'source'         => 'escrow',
				'note'           => $note,
			];
		}
		return $lines;
	}

	/** Ghi chú khi Shopee không trả selling_price cho dòng combo. */
	const COMBO_UNKNOWN_NOTE = 'Shopee không trả selling_price nên chưa tách được "Giảm giá từ Combo của Shop" (đối chiếu Seller Center).';

	/**
	 * "Giảm giá từ Combo của Shop" of an escrow line (subtotal, minor units). Shopee gives selling_price as the price
	 * after the item's own promotion but before the bundle deal, and discounted_price after it, so the bundle took
	 * selling_price − discounted_price. A line outside a bundle has no combo discount (0); null when it cannot be told.
	 */
	public static function combo_discount( bool $bundle, ?int $selling, ?int $discounted ): ?int {
		if ( ! $bundle ) {
			return null === $discounted ? null : 0;
		}
		if ( null === $selling || null === $discounted ) {
			return null;
		}
		return max( 0, $selling - $discounted );
	}

	/**
	 * Seller voucher codes of an order (order_income.seller_voucher_code of get_escrow_detail). A code is the shop's own
	 * text and is kept as it comes, an all-digit one too (only empty values and non-scalars are left out).
	 *
	 * @param mixed $codes List of codes (or one code).
	 */
	public static function voucher_codes( $codes ): string {
		$codes = is_array( $codes ) ? $codes : ( is_string( $codes ) ? [ $codes ] : [] );
		$out   = [];
		foreach ( $codes as $code ) {
			$code = is_scalar( $code ) ? trim( (string) $code ) : '';
			if ( '' !== $code ) {
				$out[] = mb_substr( $code, 0, 64 );
			}
		}
		return implode( ', ', array_unique( $out ) );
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
	 * Lines of a return, with what the accountant needs to cancel or adjust the invoice: the return's own items
	 * (get_return_detail when it has been fetched, else the get_return_list entry) matched with the order's invoice
	 * lines by item_id + model_id (else by SKU), so each line carries the variation name, the deal price, and the
	 * returned share of the shop voucher and of the shop's combo discount.
	 *
	 * Refund per line: get_return_detail item[].refund_amount (shops in Shopee's partial-quantity programme) or the
	 * bundle deal's activity[].items[].refund_amount; otherwise empty (the request's refund_amount is the total).
	 *
	 * @param array<string,mixed>            $raw         get_return_list entry.
	 * @param array<string,mixed>            $detail      get_return_detail response ([] when not fetched).
	 * @param array<int,array<string,mixed>> $order_lines Invoice lines of the order (escrow_lines / invoice_lines).
	 * @return array<int,array<string,mixed>>
	 */
	public static function return_lines( array $raw, array $detail = [], array $order_lines = [] ): array {
		$detailed = is_array( $detail['item'] ?? null ) && $detail['item'];
		$items    = $detailed ? $detail['item'] : (array) ( $raw['item'] ?? [] );
		$activity = self::activity_refunds( $detail );
		$lines    = [];
		$used     = [];
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$item_id   = self::id_or_null( $item['item_id'] ?? null );
			$model_id  = self::id_or_null( $item['model_id'] ?? ( $item['variation_id'] ?? null ) );
			$item_sku  = (string) ( $item['item_sku'] ?? '' );
			$model_sku = (string) ( $item['variation_sku'] ?? '' );
			$qty       = (int) ( $item['amount'] ?? ( $item['quantity'] ?? 0 ) );
			$match     = self::match_line( $order_lines, $item_id, $model_id, $item_sku, $model_sku, $used );
			$line      = null === $match ? [] : $order_lines[ $match ];
			if ( null !== $match ) {
				$used[] = $match;
				// Shopee gộp vào một dòng trả hàng cùng sản phẩm, cùng phân loại nằm ở hai dòng hóa đơn (dòng combo và dòng thường).
				if ( $qty > (int) ( $line['qty'] ?? 0 ) && null !== $item_id ) {
					foreach ( $order_lines as $j => $other ) {
						if ( $j !== $match && ! in_array( $j, $used, true ) && isset( $other['item_id'] ) && (int) $other['item_id'] === $item_id && (int) ( $other['model_id'] ?? 0 ) === (int) $model_id ) {
							$line   = self::merge_lines( $line, $other );
							$used[] = $j;
						}
					}
				}
			}
			$line_qty = (int) ( $line['qty'] ?? 0 );
			$share    = static function ( $value ) use ( $qty, $line_qty ): ?int {
				if ( null === $value || $line_qty <= 0 ) {
					return null;
				}
				return (int) round( (int) $value * min( $qty, $line_qty ) / $line_qty );
			};
			$price    = isset( $line['price'] ) ? (int) $line['price'] : Money::minor_or_null( $item['item_price'] ?? null );
			$refund   = Money::minor_or_null( $item['refund_amount'] ?? null );
			if ( null === $refund && null !== $item_id ) {
				$refund = $activity[ $item_id . ':' . (int) $model_id ] ?? null;
			}
			// Trả cả dòng thì tổng đúng bằng tổng của dòng hóa đơn: giá đơn vị đã làm tròn nhân lại có thể lệch vài đồng
			// (100.000 / 3 = 33.333 × 3 = 99.999). Trả một phần thì chia theo số lượng.
			$total = isset( $line['total'] ) ? $share( $line['total'] ) : ( null === $price ? null : $price * $qty );
			$notes = [];
			if ( null === $match && $order_lines ) {
				$notes[] = self::RETURN_UNMATCHED_NOTE;
			} elseif ( null !== $match && $qty > $line_qty ) {
				$notes[] = self::RETURN_OVER_NOTE;
			}
			$item_sku  = '' !== $item_sku ? $item_sku : (string) ( $line['item_sku'] ?? '' );
			$model_sku = '' !== $model_sku ? $model_sku : (string) ( $line['model_sku'] ?? '' );
			$lines[]   = [
				'sku'            => '' !== $model_sku ? $model_sku : $item_sku,
				'item_id'        => $item_id,
				'model_id'       => $model_id,
				'item_sku'       => $item_sku,
				'model_sku'      => $model_sku,
				'name'           => (string) ( $item['name'] ?? ( $item['item_name'] ?? ( $line['name'] ?? '' ) ) ),
				'model'          => (string) ( $line['model'] ?? '' ),
				'qty'            => $qty,
				'original_price' => isset( $line['original_price'] ) ? (int) $line['original_price'] : null,
				'price'          => $price,
				'total'          => $total,
				'voucher_seller' => $share( $line['voucher_seller'] ?? null ),
				'combo_seller'   => $share( $line['combo_seller'] ?? null ),
				'refund'         => $refund,
				'source'         => $detailed ? 'return_detail' : 'return_list',
				'note'           => implode( ' ', $notes ),
			];
		}
		return $lines;
	}

	/** Ghi chú khi dòng trả hàng không khớp dòng hóa đơn nào. */
	const RETURN_UNMATCHED_NOTE = 'Không khớp được dòng hóa đơn: giá theo item_price của yêu cầu trả hàng.';

	/** Ghi chú khi số lượng trả nhiều hơn dòng hóa đơn khớp được. */
	const RETURN_OVER_NOTE = 'Số lượng trả nhiều hơn dòng hóa đơn khớp được: Mã giảm giá và Giảm giá từ Combo của Shop tính theo cả dòng hóa đơn. Đối chiếu Seller Center.';

	/**
	 * Two invoice lines of the same product and variation as one, for a return line Shopee merged.
	 *
	 * @param array<string,mixed> $a Invoice line.
	 * @param array<string,mixed> $b Invoice line.
	 * @return array<string,mixed>
	 */
	private static function merge_lines( array $a, array $b ): array {
		$sum = static function ( $x, $y ): ?int {
			return null === $x && null === $y ? null : (int) $x + (int) $y;
		};

		$out                   = $a;
		$out['qty']            = (int) ( $a['qty'] ?? 0 ) + (int) ( $b['qty'] ?? 0 );
		$out['total']          = $sum( $a['total'] ?? null, $b['total'] ?? null );
		$out['voucher_seller'] = $sum( $a['voucher_seller'] ?? null, $b['voucher_seller'] ?? null );
		$out['combo_seller']   = $sum( $a['combo_seller'] ?? null, $b['combo_seller'] ?? null );
		if ( null !== $out['total'] && $out['qty'] > 0 ) {
			$out['price'] = (int) round( $out['total'] / $out['qty'] );
		}
		return $out;
	}

	/**
	 * Refund per (item_id:model_id) of bundle deal items in get_return_detail activity[].
	 *
	 * @param array<string,mixed> $detail get_return_detail response.
	 * @return array<string,int>
	 */
	private static function activity_refunds( array $detail ): array {
		$out = [];
		foreach ( (array) ( $detail['activity'] ?? [] ) as $act ) {
			foreach ( is_array( $act ) ? (array) ( $act['items'] ?? [] ) : [] as $item ) {
				$item_id = is_array( $item ) ? self::id_or_null( $item['item_id'] ?? null ) : null;
				$refund  = is_array( $item ) ? Money::minor_or_null( $item['refund_amount'] ?? null ) : null;
				if ( null !== $item_id && null !== $refund ) {
					$out[ $item_id . ':' . (int) self::id_or_null( $item['variation_id'] ?? ( $item['model_id'] ?? null ) ) ] = $refund;
				}
			}
		}
		return $out;
	}

	/**
	 * Index of the invoice line a returned item belongs to: same item_id and model_id, else same variation SKU, else
	 * same product SKU. Lines already matched are tried last.
	 *
	 * @param array<int,array<string,mixed>> $lines Invoice lines.
	 * @param int[]                          $used  Indexes already matched.
	 */
	private static function match_line( array $lines, ?int $item_id, ?int $model_id, string $item_sku, string $model_sku, array $used ): ?int {
		$tests = [];
		if ( null !== $item_id ) {
			$tests[] = static function ( array $l ) use ( $item_id, $model_id ): bool {
				return isset( $l['item_id'] ) && (int) $l['item_id'] === $item_id && (int) ( $l['model_id'] ?? 0 ) === (int) $model_id;
			};
		}
		if ( '' !== $model_sku ) {
			$tests[] = static function ( array $l ) use ( $model_sku ): bool {
				return $model_sku === (string) ( $l['model_sku'] ?? '' ) || $model_sku === (string) ( $l['sku'] ?? '' );
			};
		}
		if ( '' !== $item_sku ) {
			$tests[] = static function ( array $l ) use ( $item_sku, $model_sku ): bool {
				return $item_sku === (string) ( $l['item_sku'] ?? '' ) && ( '' === $model_sku || '' === (string) ( $l['model_sku'] ?? '' ) );
			};
		}
		foreach ( $tests as $test ) {
			$later = null;
			foreach ( $lines as $i => $line ) {
				if ( ! is_array( $line ) || ! $test( $line ) ) {
					continue;
				}
				if ( ! in_array( $i, $used, true ) ) {
					return $i;
				}
				$later = $later ?? $i;
			}
			if ( null !== $later ) {
				return $later;
			}
		}
		return null;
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

	/**
	 * Positive integer id, or null.
	 *
	 * @param mixed $value Value.
	 */
	private static function id_or_null( $value ): ?int {
		if ( is_string( $value ) && ctype_digit( $value ) ) {
			$value = (int) $value;
		}
		if ( is_float( $value ) ) {
			$value = (int) $value;
		}
		return is_int( $value ) && $value > 0 ? $value : null;
	}
}
