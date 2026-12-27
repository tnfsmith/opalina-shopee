<?php
/**
 * Read-only report queries over the synced tables (one shop).
 *
 * Revenue figures exclude UNPAID and CANCELLED orders. Dates are order
 * create_time, grouped by the site's local day.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Reports;

use Opalina\ShopeeSync\Db\Db;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Mapper\EscrowMapper;
use Opalina\ShopeeSync\Stock\WooStock;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class Queries {

	/** Đơn không tính vào doanh thu. */
	const EXCLUDED_STATUSES = [ 'UNPAID', 'CANCELLED' ];

	/** Một tài khoản hủy từng này đơn trở lên mà không mua đơn nào thì không phải khách thật. */
	const REPEAT_CANCELS = 3;

	const ORDER_STATUSES = [
		'UNPAID'             => 'Chờ thanh toán',
		'READY_TO_SHIP'      => 'Chờ lấy hàng',
		'PROCESSED'          => 'Đã xử lý',
		'RETRY_SHIP'         => 'Giao lại',
		'SHIPPED'            => 'Đang giao',
		'TO_CONFIRM_RECEIVE' => 'Chờ xác nhận nhận hàng',
		'COMPLETED'          => 'Hoàn thành',
		'IN_CANCEL'          => 'Đang hủy',
		'CANCELLED'          => 'Đã hủy',
		'TO_RETURN'          => 'Trả hàng',
		'INVOICE_PENDING'    => 'Chờ hóa đơn',
	];

	/** Lý do hủy Shopee ghi bằng tiếng Anh (chữ thường, gạch dưới thành dấu cách) => cách gọi. */
	const CANCEL_REASONS = [
		'need to modify order'                           => 'cần sửa đơn',
		'modify existing order (colour, size, address, voucher, etc.)' => 'cần sửa đơn (màu, cỡ, địa chỉ, mã giảm giá…)',
		'modify existing order (color, size, address, voucher, etc.)' => 'cần sửa đơn (màu, cỡ, địa chỉ, mã giảm giá…)',
		'need to change delivery address'                => 'cần đổi địa chỉ nhận hàng',
		'need to input / change voucher code'            => 'cần nhập hoặc đổi mã giảm giá',
		'need to input/change voucher code'              => 'cần nhập hoặc đổi mã giảm giá',
		'need to input voucher code'                     => 'cần nhập mã giảm giá',
		'need to change voucher code'                    => 'cần đổi mã giảm giá',
		'payment procedure too troublesome'              => 'thanh toán rắc rối',
		'payment procedure is troublesome'               => 'thanh toán rắc rối',
		'found cheaper elsewhere'                        => 'tìm được chỗ rẻ hơn',
		"don't want to buy anymore"                      => 'không muốn mua nữa',
		'do not want to buy anymore'                     => 'không muốn mua nữa',
		'change of mind'                                 => 'đổi ý',
		'buyer changed mind'                             => 'đổi ý',
		'others / change of mind'                        => 'đổi ý hoặc lý do khác',
		'other / change of mind'                         => 'đổi ý hoặc lý do khác',
		'seller is not responsive to buyer\'s inquiries' => 'shop không trả lời khách',
		'seller is not responsive to my inquiries'       => 'shop không trả lời khách',
		'seller did not ship'                            => 'shop không gửi hàng',
		'delivery time is too long'                      => 'thời gian giao quá lâu',
		'customer request'                               => 'khách yêu cầu hủy',
		"buyer's request to cancel"                      => 'khách yêu cầu hủy',
		'buyer requested to cancel'                      => 'khách yêu cầu hủy',
		'out of stock'                                   => 'hết hàng',
		'undeliverable area'                             => 'không giao được tới nơi nhận',
		'cod not supported'                              => 'nơi nhận không hỗ trợ trả tiền khi nhận',
		'failed delivery'                                => 'giao không thành công',
		'parcel is lost'                                 => 'thất lạc hàng',
		'lost parcel'                                    => 'thất lạc hàng',
		'unpaid order'                                   => 'khách không thanh toán',
		'buyer did not pay'                              => 'khách không thanh toán',
		'failed fraud check'                             => 'Shopee nghi đơn gian lận',
		'others'                                         => 'lý do khác',
		'other'                                          => 'lý do khác',
	];

	const RETURN_STATUSES = [
		'REQUESTED'      => 'Yêu cầu mới',
		'ACCEPTED'       => 'Đã chấp nhận',
		'CANCELLED'      => 'Đã hủy',
		'JUDGING'        => 'Shopee đang xem xét',
		'CLOSED'         => 'Đã đóng',
		'PROCESSING'     => 'Đang xử lý',
		'SELLER_DISPUTE' => 'Shop khiếu nại',
	];

	const ITEM_STATUSES = [
		'NORMAL'        => 'Đang bán',
		'UNLIST'        => 'Đã ẩn',
		'BANNED'        => 'Bị khóa',
		'REVIEWING'     => 'Đang duyệt',
		'SELLER_DELETE' => 'Shop đã xóa',
		'SHOPEE_DELETE' => 'Shopee đã xóa',
		'MISSING'       => 'Không còn thấy',
	];

	/** Trạng thái đơn Woo được tính là "đã bán" khi đối chiếu. */
	const WOO_SOLD_STATUSES = [ 'wc-processing', 'wc-completed', 'wc-on-hold' ];

	/** Sản phẩm website còn dùng: bảng tra cứu của WooCommerce giữ cả sản phẩm trong thùng rác. */
	const LIVE = "p.post_type IN ('product','product_variation') AND p.post_status NOT IN ('trash','auto-draft')";

	/** @var int */
	private $shop_id;

	public function __construct( int $shop_id ) {
		$this->shop_id = $shop_id;
	}

	public function shop_id(): int {
		return $this->shop_id;
	}

	public static function status_label( string $status ): string {
		return self::ORDER_STATUSES[ $status ] ?? ( '' !== $status ? $status : '—' );
	}

	public static function return_status_label( string $status ): string {
		return self::RETURN_STATUSES[ $status ] ?? ( '' !== $status ? $status : '—' );
	}

	/** Reason of a cancelled order, in Vietnamese as far as Shopee's wording is known. */
	public static function cancel_reason_label( string $reason ): string {
		$reason = trim( $reason );
		return self::CANCEL_REASONS[ strtolower( str_replace( [ '_', '’' ], [ ' ', "'" ], $reason ) ) ] ?? ( '' !== $reason ? $reason : 'không ghi' );
	}

	/** SQL list of excluded statuses (constants only). */
	private static function excluded_sql(): string {
		return "'" . implode( "','", self::EXCLUDED_STATUSES ) . "'";
	}

	/** SUM(...) expression of platform fees. */
	private static function fees_sql( string $alias = 'i' ): string {
		return implode(
			' + ',
			array_map(
				static function ( $field ) use ( $alias ) {
					return "COALESCE({$alias}.{$field},0)";
				},
				EscrowMapper::FEE_FIELDS
			)
		);
	}

	/**
	 * KPI summary for a period.
	 *
	 * @return array<string,int|float>
	 */
	public function summary( int $from, int $to ): array {
		global $wpdb;
		$o   = Tables::name( 'orders' );
		$i   = Tables::name( 'order_income' );
		$oi  = Tables::name( 'order_items' );
		$r   = Tables::name( 'returns' );
		$ex  = self::excluded_sql();
		$fee = self::fees_sql();

		$row     = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS orders_all,
					SUM(o.order_status NOT IN ({$ex})) AS orders_valid,
					SUM(o.order_status = 'CANCELLED' OR o.order_status = 'IN_CANCEL') AS orders_cancelled,
					SUM(o.order_status = 'COMPLETED') AS orders_completed,
					SUM(o.order_status IN ('READY_TO_SHIP','PROCESSED','RETRY_SHIP')) AS orders_to_ship,
					SUM(o.order_status IN ('SHIPPED','TO_CONFIRM_RECEIVE')) AS orders_shipping,
					SUM(CASE WHEN o.order_status NOT IN ({$ex}) THEN COALESCE(o.total_amount,0) ELSE 0 END) AS gross,
					SUM(CASE WHEN o.order_status NOT IN ({$ex}) THEN COALESCE(i.escrow_amount,0) ELSE 0 END) AS escrow,
					SUM(CASE WHEN o.order_status NOT IN ({$ex}) AND i.escrow_amount IS NOT NULL THEN COALESCE(o.total_amount,0) ELSE 0 END) AS gross_settled,
					SUM(CASE WHEN o.order_status NOT IN ({$ex}) THEN {$fee} ELSE 0 END) AS fees,
					SUM(CASE WHEN o.order_status NOT IN ({$ex}) AND i.id IS NULL THEN 1 ELSE 0 END) AS escrow_missing,
					COUNT(DISTINCT CASE WHEN o.order_status NOT IN ({$ex}) THEN o.buyer_user_id END) AS buyers
				FROM {$o} o LEFT JOIN {$i} i ON i.shop_id = o.shop_id AND i.order_sn = o.order_sn
				WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d",
				$this->shop_id,
				$from,
				$to
			),
			ARRAY_A
		);
		$units   = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(oi.quantity),0) FROM {$oi} oi JOIN {$o} o ON o.shop_id = oi.shop_id AND o.order_sn = oi.order_sn
				WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND o.order_status NOT IN ({$ex})",
				$this->shop_id,
				$from,
				$to
			)
		);
		$returns = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS returns_count, COALESCE(SUM(refund_amount),0) AS refund FROM {$r} WHERE shop_id = %d AND create_time BETWEEN %d AND %d AND status <> 'CANCELLED'",
				$this->shop_id,
				$from,
				$to
			),
			ARRAY_A
		);
		$row     = is_array( $row ) ? $row : [];
		$valid   = (int) ( $row['orders_valid'] ?? 0 );
		$gross   = (int) ( $row['gross'] ?? 0 );
		return [
			'orders_all'       => (int) ( $row['orders_all'] ?? 0 ),
			'orders_valid'     => $valid,
			'orders_cancelled' => (int) ( $row['orders_cancelled'] ?? 0 ),
			'orders_completed' => (int) ( $row['orders_completed'] ?? 0 ),
			'orders_to_ship'   => (int) ( $row['orders_to_ship'] ?? 0 ),
			'orders_shipping'  => (int) ( $row['orders_shipping'] ?? 0 ),
			'gross'            => $gross,
			'escrow'           => (int) ( $row['escrow'] ?? 0 ),
			'gross_settled'    => (int) ( $row['gross_settled'] ?? 0 ),
			'fees'             => (int) ( $row['fees'] ?? 0 ),
			'escrow_missing'   => (int) ( $row['escrow_missing'] ?? 0 ),
			'buyers'           => (int) ( $row['buyers'] ?? 0 ),
			'units'            => $units,
			'aov'              => $valid > 0 ? (int) round( $gross / $valid ) : 0,
			'returns'          => (int) ( $returns['returns_count'] ?? 0 ),
			'refund'           => (int) ( $returns['refund'] ?? 0 ),
		];
	}

	/**
	 * Orders and revenue per local day (every day in range, zero-filled).
	 *
	 * @return array<int,array{date:string,orders:int,gross:int,escrow:int}>
	 */
	public function daily( int $from, int $to ): array {
		global $wpdb;
		$o      = Tables::name( 'orders' );
		$i      = Tables::name( 'order_income' );
		$ex     = self::excluded_sql();
		$offset = Time::offset( $to );
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT FLOOR((o.create_time + %d) / 86400) AS d, COUNT(*) AS orders, SUM(COALESCE(o.total_amount,0)) AS gross, SUM(COALESCE(i.escrow_amount,0)) AS escrow
				FROM {$o} o LEFT JOIN {$i} i ON i.shop_id = o.shop_id AND i.order_sn = o.order_sn
				WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND o.order_status NOT IN ({$ex})
				GROUP BY d ORDER BY d",
				$offset,
				$this->shop_id,
				$from,
				$to
			),
			ARRAY_A
		);
		$by_day = [];
		foreach ( (array) $rows as $row ) {
			$by_day[ (int) $row['d'] ] = $row;
		}
		$out   = [];
		$first = intdiv( $from + $offset, DAY_IN_SECONDS );
		$last  = intdiv( $to + $offset, DAY_IN_SECONDS );
		$last  = min( $last, $first + 799 );
		for ( $d = $first; $d <= $last; $d++ ) {
			$out[] = [
				'date'   => gmdate( 'Y-m-d', $d * DAY_IN_SECONDS ),
				'orders' => (int) ( $by_day[ $d ]['orders'] ?? 0 ),
				'gross'  => (int) ( $by_day[ $d ]['gross'] ?? 0 ),
				'escrow' => (int) ( $by_day[ $d ]['escrow'] ?? 0 ),
			];
		}
		return $out;
	}

	/**
	 * @return array<int,array{status:string,orders:int,amount:int}>
	 */
	public function status_breakdown( int $from, int $to ): array {
		global $wpdb;
		$o    = Tables::name( 'orders' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT order_status AS status, COUNT(*) AS orders, SUM(COALESCE(total_amount,0)) AS amount FROM {$o} WHERE shop_id = %d AND create_time BETWEEN %d AND %d GROUP BY order_status ORDER BY orders DESC",
				$this->shop_id,
				$from,
				$to
			),
			ARRAY_A
		);
		return array_map(
			static function ( $row ) {
				return [
					'status' => (string) $row['status'],
					'orders' => (int) $row['orders'],
					'amount' => (int) $row['amount'],
				];
			},
			(array) $rows
		);
	}

	/**
	 * Best sellers by units in the period.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function top_products( int $from, int $to, int $limit = 10 ): array {
		global $wpdb;
		$o    = Tables::name( 'orders' );
		$oi   = Tables::name( 'order_items' );
		$ex   = self::excluded_sql();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT oi.item_id, oi.model_id, MAX(oi.item_name) AS item_name, MAX(oi.model_name) AS model_name, MAX(oi.sku) AS sku,
					SUM(oi.quantity) AS units, SUM(COALESCE(oi.discounted_price,0) * oi.quantity) AS revenue, COUNT(DISTINCT oi.order_sn) AS orders
				FROM {$oi} oi JOIN {$o} o ON o.shop_id = oi.shop_id AND o.order_sn = oi.order_sn
				WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND o.order_status NOT IN ({$ex})
				GROUP BY oi.item_id, oi.model_id ORDER BY units DESC, revenue DESC LIMIT %d",
				$this->shop_id,
				$from,
				$to,
				max( 1, min( 100, $limit ) )
			),
			ARRAY_A
		);
		return (array) $rows;
	}

	/**
	 * What became of the orders of a period: how many were cancelled, and what Shopee paid out for the goods.
	 *
	 * @param int[] $skip_buyers Buyers whose orders do not count, see repeat_cancellers().
	 * @return array{orders:int,cancelled:int,revenue:int,placed_revenue:int,paid_out:int,settled:int,settled_revenue:int} Amounts in minor
	 *         units; revenue is the price of the goods that were not cancelled, placed_revenue of every order.
	 */
	public function order_economics( int $from, int $to, array $skip_buyers = [] ): array {
		global $wpdb;
		$o    = Tables::name( 'orders' );
		$i    = Tables::name( 'order_income' );
		$oi   = Tables::name( 'order_items' );
		$gone = "o.order_status IN ('CANCELLED','IN_CANCEL')";
		$ids  = array_filter( array_map( 'intval', $skip_buyers ) );
		$skip = $ids ? ' AND (o.buyer_user_id IS NULL OR o.buyer_user_id NOT IN (' . implode( ',', $ids ) . '))' : '';
		$row  = (array) $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS orders,
					SUM(CASE WHEN {$gone} THEN 1 ELSE 0 END) AS cancelled,
					SUM(CASE WHEN {$gone} THEN 0 ELSE COALESCE(x.revenue,0) END) AS revenue,
					SUM(COALESCE(x.revenue,0)) AS placed_revenue,
					SUM(CASE WHEN {$gone} OR i.escrow_amount IS NULL THEN 0 ELSE i.escrow_amount END) AS paid_out,
					SUM(CASE WHEN {$gone} OR i.escrow_amount IS NULL THEN 0 ELSE 1 END) AS settled,
					SUM(CASE WHEN {$gone} OR i.escrow_amount IS NULL THEN 0 ELSE COALESCE(x.revenue,0) END) AS settled_revenue,
					SUM(CASE WHEN {$gone} THEN 0 ELSE ABS(COALESCE(i.withholding_tax,0)) + ABS(COALESCE(i.withholding_vat_tax,0)) + ABS(COALESCE(i.withholding_pit_tax,0)) END) AS withheld
				FROM {$o} o LEFT JOIN {$i} i ON i.shop_id = o.shop_id AND i.order_sn = o.order_sn
				LEFT JOIN (SELECT order_sn, SUM(COALESCE(discounted_price,0) * quantity) AS revenue FROM {$oi} WHERE shop_id = %d GROUP BY order_sn) x ON x.order_sn = o.order_sn
				WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND o.order_status <> 'UNPAID'{$skip}",
				$this->shop_id,
				$this->shop_id,
				$from,
				$to
			),
			ARRAY_A
		);
		return [
			'orders'          => (int) ( $row['orders'] ?? 0 ),
			'cancelled'       => (int) ( $row['cancelled'] ?? 0 ),
			'revenue'         => (int) ( $row['revenue'] ?? 0 ),
			'placed_revenue'  => (int) ( $row['placed_revenue'] ?? 0 ),
			'paid_out'        => (int) ( $row['paid_out'] ?? 0 ),
			'settled'         => (int) ( $row['settled'] ?? 0 ),
			'settled_revenue' => (int) ( $row['settled_revenue'] ?? 0 ),
			'withheld'        => (int) ( $row['withheld'] ?? 0 ),
		];
	}

	/**
	 * How much of what each product sold was cancelled, UNPAID orders left out.
	 *
	 * @param int[] $skip_buyers Accounts left out, see repeat_cancellers().
	 * @return array<int,array{orders:int,cancelled:int,revenue:int,cancelled_revenue:int}> item_id => sums, revenue in minor units.
	 */
	public function cancelled_by_item( int $from, int $to, array $skip_buyers = [] ): array {
		global $wpdb;
		$o    = Tables::name( 'orders' );
		$oi   = Tables::name( 'order_items' );
		$gone = "o.order_status IN ('CANCELLED','IN_CANCEL')";
		$ids  = array_filter( array_map( 'intval', $skip_buyers ) );
		$skip = $ids ? ' AND (o.buyer_user_id IS NULL OR o.buyer_user_id NOT IN (' . implode( ',', $ids ) . '))' : '';
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT oi.item_id, COUNT(DISTINCT oi.order_sn) AS orders, COUNT(DISTINCT CASE WHEN {$gone} THEN oi.order_sn END) AS cancelled,
					SUM(COALESCE(oi.discounted_price,0) * oi.quantity) AS revenue, SUM(CASE WHEN {$gone} THEN COALESCE(oi.discounted_price,0) * oi.quantity ELSE 0 END) AS cancelled_revenue
				FROM {$oi} oi JOIN {$o} o ON o.shop_id = oi.shop_id AND o.order_sn = oi.order_sn
				WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND o.order_status <> 'UNPAID'{$skip} GROUP BY oi.item_id",
				$this->shop_id,
				$from,
				$to
			),
			ARRAY_A
		);
		$out  = [];
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['item_id'] ] = [
				'orders'            => (int) $row['orders'],
				'cancelled'         => (int) $row['cancelled'],
				'revenue'           => (int) $row['revenue'],
				'cancelled_revenue' => (int) $row['cancelled_revenue'],
			];
		}
		return $out;
	}

	/**
	 * What the shop got for each product in settled orders. The payout of an order with several products is shared out
	 * by their prices.
	 *
	 * @return array<int,array{sold:int,revenue:int,received:int}> item_id => orders it was in, its selling price and the
	 *         payout for it in minor units.
	 */
	public function received_by_item( int $from, int $to ): array {
		global $wpdb;
		$o    = Tables::name( 'orders' );
		$oi   = Tables::name( 'order_items' );
		$i    = Tables::name( 'order_income' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT oi.item_id, COUNT(DISTINCT oi.order_sn) AS sold, SUM(COALESCE(oi.discounted_price,0) * oi.quantity) AS revenue,
					SUM(COALESCE(oi.discounted_price,0) * oi.quantity * i.escrow_amount / x.total) AS received
				FROM {$oi} oi JOIN {$o} o ON o.shop_id = oi.shop_id AND o.order_sn = oi.order_sn
				JOIN {$i} i ON i.shop_id = o.shop_id AND i.order_sn = o.order_sn
				JOIN (SELECT order_sn, SUM(COALESCE(discounted_price,0) * quantity) AS total FROM {$oi} WHERE shop_id = %d GROUP BY order_sn) x ON x.order_sn = o.order_sn
				WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND o.order_status = 'COMPLETED' AND i.escrow_amount > 0 AND x.total > 0 GROUP BY oi.item_id",
				$this->shop_id,
				$this->shop_id,
				$from,
				$to
			),
			ARRAY_A
		);
		$out  = [];
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['item_id'] ] = [
				'sold'     => (int) $row['sold'],
				'revenue'  => (int) $row['revenue'],
				'received' => (int) round( (float) $row['received'] ),
			];
		}
		return $out;
	}

	/**
	 * Buyers who cancelled at least REPEAT_CANCELS orders in a period and have no order that was not cancelled: not demand that
	 * ads or prices can win. Their orders would make the shop look as if most of what it sells gets cancelled.
	 *
	 * @return array<int,array{username:string,orders:int,revenue:int,first:int,last:int,order_sns:string[]}> buyer_user_id => orders,
	 *         most money first; revenue in minor units.
	 */
	public function repeat_cancellers( int $from, int $to ): array {
		global $wpdb;
		$o    = Tables::name( 'orders' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT buyer_user_id, buyer_username, order_sn, order_status, COALESCE(total_amount,0) AS total, create_time FROM {$o}
				WHERE shop_id = %d AND order_status <> 'UNPAID' AND buyer_user_id IN (
					SELECT buyer_user_id FROM {$o} WHERE shop_id = %d AND create_time BETWEEN %d AND %d AND buyer_user_id > 0 AND order_status IN ('CANCELLED','IN_CANCEL')
					GROUP BY buyer_user_id HAVING COUNT(*) >= %d
				) ORDER BY create_time",
				$this->shop_id,
				$this->shop_id,
				$from,
				$to,
				self::REPEAT_CANCELS
			),
			ARRAY_A
		);
		$out  = [];
		$kept = [];
		foreach ( (array) $rows as $row ) {
			$id = (int) $row['buyer_user_id'];
			if ( ! in_array( $row['order_status'], [ 'CANCELLED', 'IN_CANCEL' ], true ) ) {
				$kept[ $id ] = true; // Từng nhận hàng, lúc nào cũng được: khách thật.
				continue;
			}
			if ( (int) $row['create_time'] < $from || (int) $row['create_time'] > $to ) {
				continue;
			}
			$out[ $id ]                = $out[ $id ] ?? [
				'username'  => (string) $row['buyer_username'],
				'orders'    => 0,
				'revenue'   => 0,
				'first'     => (int) $row['create_time'],
				'last'      => 0,
				'order_sns' => [],
			];
			$out[ $id ]['orders']     += 1;
			$out[ $id ]['revenue']    += (int) $row['total'];
			$out[ $id ]['last']        = (int) $row['create_time'];
			$out[ $id ]['order_sns'][] = (string) $row['order_sn'];
		}
		$out = array_diff_key( $out, $kept );
		uasort(
			$out,
			static function ( array $a, array $b ): int {
				return $b['revenue'] <=> $a['revenue'];
			}
		);
		return $out;
	}

	/**
	 * Cancelled orders of accounts that never took an order from the shop, oldest first. The shop's own cancellations
	 * (out of stock and such) are left out: they say nothing about the buyer. For FraudReport only; never for the AI.
	 *
	 * @return array<int,array{buyer:int,username:string,order_sn:string,total:int,time:int,cod:bool,reason:string}>
	 */
	public function cancel_only( int $from, int $to ): array {
		global $wpdb;
		$o    = Tables::name( 'orders' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT buyer_user_id, buyer_username, order_sn, COALESCE(total_amount,0) AS total, create_time, cod, COALESCE(NULLIF(cancel_reason,''), buyer_cancel_reason) AS reason
				FROM {$o} WHERE shop_id = %d AND create_time BETWEEN %d AND %d AND order_status IN ('CANCELLED','IN_CANCEL') AND buyer_user_id > 0 AND cancel_by <> 'seller'
				AND buyer_user_id NOT IN ( SELECT buyer_user_id FROM {$o} WHERE shop_id = %d AND buyer_user_id > 0 AND order_status NOT IN ('CANCELLED','IN_CANCEL','UNPAID') )
				ORDER BY create_time, id",
				$this->shop_id,
				$from,
				$to,
				$this->shop_id
			),
			ARRAY_A
		);
		$out  = [];
		foreach ( (array) $rows as $row ) {
			$out[] = [
				'buyer'    => (int) $row['buyer_user_id'],
				'username' => (string) $row['buyer_username'],
				'order_sn' => (string) $row['order_sn'],
				'total'    => (int) $row['total'],
				'time'     => (int) $row['create_time'],
				'cod'      => ! empty( $row['cod'] ),
				'reason'   => (string) $row['reason'],
			];
		}
		return $out;
	}

	/** Average value of the orders that were not cancelled, in minor units; 0 = none. */
	public function kept_order_value( int $from, int $to ): int {
		global $wpdb;
		$o = Tables::name( 'orders' );
		return (int) round( (float) $wpdb->get_var( $wpdb->prepare( "SELECT AVG(total_amount) FROM {$o} WHERE shop_id = %d AND create_time BETWEEN %d AND %d AND total_amount > 0 AND order_status NOT IN ('CANCELLED','IN_CANCEL','UNPAID')", $this->shop_id, $from, $to ) ) );
	}

	/**
	 * Why orders were cancelled: who cancelled and the reason Shopee gives. Nothing about the buyer.
	 *
	 * @return array<int,array{by:string,reason:string,orders:int,revenue:int}> Most orders first.
	 */
	public function cancellations( int $from, int $to ): array {
		global $wpdb;
		$o    = Tables::name( 'orders' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT cancel_by, COALESCE(NULLIF(cancel_reason,''), buyer_cancel_reason) AS reason, COUNT(*) AS orders, SUM(COALESCE(total_amount,0)) AS revenue
				FROM {$o} WHERE shop_id = %d AND create_time BETWEEN %d AND %d AND order_status IN ('CANCELLED','IN_CANCEL') GROUP BY cancel_by, reason ORDER BY orders DESC LIMIT 12",
				$this->shop_id,
				$from,
				$to
			),
			ARRAY_A
		);
		$out  = [];
		foreach ( (array) $rows as $row ) {
			$out[] = [
				'by'      => (string) $row['cancel_by'],
				'reason'  => (string) $row['reason'],
				'orders'  => (int) $row['orders'],
				'revenue' => (int) $row['revenue'],
			];
		}
		return $out;
	}

	/**
	 * Units and sales of every variation in a period.
	 *
	 * @return array<int,array<string,mixed>> item_id, model_id, item_name, model_name, sku, units, revenue.
	 */
	public function models_sold( int $from, int $to ): array {
		global $wpdb;
		$o  = Tables::name( 'orders' );
		$oi = Tables::name( 'order_items' );
		$ex = self::excluded_sql();
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT oi.item_id, oi.model_id, MAX(oi.item_name) AS item_name, MAX(oi.model_name) AS model_name, MAX(oi.sku) AS sku, SUM(oi.quantity) AS units, SUM(COALESCE(oi.discounted_price,0) * oi.quantity) AS revenue
				FROM {$oi} oi JOIN {$o} o ON o.shop_id = oi.shop_id AND o.order_sn = oi.order_sn
				WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND o.order_status NOT IN ({$ex}) GROUP BY oi.item_id, oi.model_id",
				$this->shop_id,
				$from,
				$to
			),
			ARRAY_A
		);
	}

	/**
	 * Variations on sale now, for the cost of products nobody bought lately or that sell at another price now.
	 *
	 * @return array<int,array<string,mixed>> item_id, model_id, item_name, model_name, sku, price: what the buyer pays now, in minor units.
	 */
	public function models_offered(): array {
		global $wpdb;
		$i = Tables::name( 'items' );
		$m = Tables::name( 'models' );
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT m.item_id, m.model_id, i.item_name, m.model_name, m.sku, COALESCE(m.current_price, m.original_price) AS price
				FROM {$m} m JOIN {$i} i ON i.shop_id = m.shop_id AND i.item_id = m.item_id
				WHERE m.shop_id = %d AND i.item_status = 'NORMAL' AND COALESCE(m.current_price, m.original_price) > 0",
				$this->shop_id
			),
			ARRAY_A
		);
	}

	/**
	 * Orders of every product per day, and how many of them were not cancelled, UNPAID orders left out. An order of two
	 * products counts for both.
	 *
	 * @return array<int,array<string,array{placed:int,kept:int}>> item_id => Y-m-d => orders.
	 */
	public function order_days( int $from, int $to ): array {
		global $wpdb;
		$o    = Tables::name( 'orders' );
		$oi   = Tables::name( 'order_items' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT oi.item_id, o.order_sn, o.create_time, o.order_status
				FROM {$oi} oi JOIN {$o} o ON o.shop_id = oi.shop_id AND o.order_sn = oi.order_sn
				WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND o.order_status <> 'UNPAID'",
				$this->shop_id,
				$from,
				$to
			),
			ARRAY_A
		);
		$out  = [];
		foreach ( (array) $rows as $row ) {
			$id  = (int) $row['item_id'];
			$day = Time::format( (int) $row['create_time'], 'Y-m-d' );
			$sum = $out[ $id ][ $day ] ?? [
				'placed' => 0,
				'kept'   => 0,
			];
			++$sum['placed'];
			$sum['kept']       += in_array( $row['order_status'], [ 'CANCELLED', 'IN_CANCEL' ], true ) ? 0 : 1;
			$out[ $id ][ $day ] = $sum;
		}
		return $out;
	}

	/**
	 * What every product sold, whatever brought the buyer.
	 *
	 * @return array<int,array{orders:int,units:int,revenue:int}> item_id => sums.
	 */
	public function sales_by_item( int $from, int $to ): array {
		global $wpdb;
		$o    = Tables::name( 'orders' );
		$oi   = Tables::name( 'order_items' );
		$ex   = self::excluded_sql();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT oi.item_id, COUNT(DISTINCT oi.order_sn) AS orders, SUM(oi.quantity) AS units, SUM(COALESCE(oi.discounted_price,0) * oi.quantity) AS revenue
				FROM {$oi} oi JOIN {$o} o ON o.shop_id = oi.shop_id AND o.order_sn = oi.order_sn
				WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND o.order_status NOT IN ({$ex}) GROUP BY oi.item_id",
				$this->shop_id,
				$from,
				$to
			),
			ARRAY_A
		);
		$out  = [];
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['item_id'] ] = [
				'orders'  => (int) $row['orders'],
				'units'   => (int) $row['units'],
				'revenue' => (int) $row['revenue'],
			];
		}
		return $out;
	}

	/**
	 * Orders and units of some products, day by day.
	 *
	 * @param int[] $item_ids Products.
	 * @return array<int,array<string,array{orders:int,units:int,revenue:int}>> item_id => Y-m-d at the shop => sums.
	 */
	public function item_days( array $item_ids, int $from, int $to ): array {
		global $wpdb;
		if ( ! $item_ids ) {
			return [];
		}
		$o    = Tables::name( 'orders' );
		$oi   = Tables::name( 'order_items' );
		$ex   = self::excluded_sql();
		$in   = Db::placeholders( $item_ids, '%d' );
		$args = array_merge( [ Time::offset( $to ), $this->shop_id, $from, $to ], array_map( 'intval', array_values( $item_ids ) ) );
		$sql  = "SELECT oi.item_id, FLOOR((o.create_time + %d) / 86400) AS d, COUNT(DISTINCT oi.order_sn) AS orders, SUM(oi.quantity) AS units, SUM(COALESCE(oi.discounted_price,0) * oi.quantity) AS revenue
			FROM {$oi} oi JOIN {$o} o ON o.shop_id = oi.shop_id AND o.order_sn = oi.order_sn
			WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND o.order_status NOT IN ({$ex}) AND oi.item_id IN ({$in}) GROUP BY oi.item_id, d";
		$out  = [];
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed table names and dynamic placeholders.
			$out[ (int) $row['item_id'] ][ gmdate( 'Y-m-d', (int) $row['d'] * DAY_IN_SECONDS ) ] = [
				'orders'  => (int) $row['orders'],
				'units'   => (int) $row['units'],
				'revenue' => (int) $row['revenue'],
			];
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $args from,to,status,search,search_buyer,orderby,order,page,per_page.
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public function orders( array $args ): array {
		global $wpdb;
		$o                  = Tables::name( 'orders' );
		$i                  = Tables::name( 'order_income' );
		[ $where, $params ] = $this->order_filters( $args, 'o' );

		$orderby            = in_array( $args['orderby'] ?? '', [ 'create_time', 'update_time', 'total_amount', 'order_status', 'escrow_amount' ], true ) ? $args['orderby'] : 'create_time';
		$orderby            = 'escrow_amount' === $orderby ? 'i.escrow_amount' : 'o.' . $orderby;
		$order              = 'asc' === strtolower( (string) ( $args['order'] ?? '' ) ) ? 'ASC' : 'DESC';
		[ $limit, $offset ] = self::paging( $args );
		$fee                = self::fees_sql();

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$o} o WHERE {$where}", $params ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders live in the WHERE fragment.
		$rows  = $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
				"SELECT o.order_sn, o.order_status, o.create_time, o.update_time, o.pay_time, o.total_amount, o.currency, o.cod, o.payment_method,
					o.shipping_carrier, o.item_count, o.buyer_username, o.recipient_name, o.recipient_phone, o.recipient_city, o.recipient_state,
					o.message_to_seller, o.cancel_reason, o.buyer_purged, i.escrow_amount, i.buyer_total_amount, ({$fee}) AS fees, i.id AS income_id
				FROM {$o} o LEFT JOIN {$i} i ON i.shop_id = o.shop_id AND i.order_sn = o.order_sn
				WHERE {$where} ORDER BY {$orderby} {$order}, o.id DESC LIMIT %d OFFSET %d",
				array_merge( $params, [ $limit, $offset ] )
			),
			ARRAY_A
		);
		return [
			'rows'  => (array) $rows,
			'total' => $total,
		];
	}

	/**
	 * @param array<string,mixed> $args Filters.
	 * @return array{0:string,1:array<int,int|string>}
	 */
	private function order_filters( array $args, string $alias ): array {
		global $wpdb;
		$where  = [ "{$alias}.shop_id = %d" ];
		$params = [ $this->shop_id ];
		if ( ! empty( $args['from'] ) && ! empty( $args['to'] ) ) {
			$where[]  = "{$alias}.create_time BETWEEN %d AND %d";
			$params[] = (int) $args['from'];
			$params[] = (int) $args['to'];
		}
		if ( ! empty( $args['status'] ) && isset( self::ORDER_STATUSES[ $args['status'] ] ) ) {
			$where[]  = "{$alias}.order_status = %s";
			$params[] = (string) $args['status'];
		}
		$search = trim( (string) ( $args['search'] ?? '' ) );
		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			if ( ! empty( $args['search_buyer'] ) ) {
				$where[] = "({$alias}.order_sn LIKE %s OR {$alias}.buyer_username LIKE %s OR {$alias}.recipient_name LIKE %s OR {$alias}.recipient_phone LIKE %s)";
				array_push( $params, $like, $like, $like, $like );
			} else {
				$where[]  = "{$alias}.order_sn LIKE %s";
				$params[] = $like;
			}
		}
		return [ implode( ' AND ', $where ), $params ];
	}

	/**
	 * @param array<string,mixed> $args page, per_page.
	 * @return array{0:int,1:int}
	 */
	private static function paging( array $args ): array {
		$per_page = max( 1, min( 500, (int) ( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		return [ $per_page, ( $page - 1 ) * $per_page ];
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function order( string $order_sn ): ?array {
		global $wpdb;
		$o   = Tables::name( 'orders' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$o} WHERE shop_id = %d AND order_sn = %s", $this->shop_id, $order_sn ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public function order_items( string $order_sn ): array {
		global $wpdb;
		$oi = Tables::name( 'order_items' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$oi} WHERE shop_id = %d AND order_sn = %s ORDER BY line_no", $this->shop_id, $order_sn ), ARRAY_A );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function income( string $order_sn ): ?array {
		global $wpdb;
		$i   = Tables::name( 'order_income' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$i} WHERE shop_id = %d AND order_sn = %s", $this->shop_id, $order_sn ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public function order_returns( string $order_sn ): array {
		global $wpdb;
		$r = Tables::name( 'returns' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$r} WHERE shop_id = %d AND order_sn = %s ORDER BY create_time", $this->shop_id, $order_sn ), ARRAY_A );
	}

	/**
	 * Shopee variants with their Woo match (by SKU) and units sold on both channels.
	 *
	 * @param array<string,mixed> $args from,to,search,status,match(matched|unmatched|nosku),orderby,order,page,per_page.
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public function products( array $args ): array {
		global $wpdb;
		$m      = Tables::name( 'models' );
		$it     = Tables::name( 'items' );
		$lookup = Tables::woo( 'wc_product_meta_lookup' );

		$where  = [ 'm.shop_id = %d' ];
		$params = [ $this->shop_id ];
		$status = (string) ( $args['status'] ?? '' );
		if ( '' === $status ) {
			$where[] = "i.item_status NOT IN ('MISSING','SELLER_DELETE','SHOPEE_DELETE')";
		} elseif ( preg_match( '/^[A-Z_]{1,32}$/', $status ) ) {
			$where[]  = 'i.item_status = %s';
			$params[] = $status;
		}
		$search = trim( (string) ( $args['search'] ?? '' ) );
		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = '(i.item_name LIKE %s OR m.model_name LIKE %s OR m.sku LIKE %s OR i.item_id = %d)';
			array_push( $params, $like, $like, $like, (int) $search );
		}
		$match = (string) ( $args['match'] ?? '' );
		if ( 'nosku' === $match ) {
			$where[] = "m.sku = ''";
		} elseif ( '' !== $lookup && in_array( $match, [ 'matched', 'unmatched' ], true ) ) {
			$where[] = "m.sku <> '' AND " . ( 'matched' === $match ? '' : 'NOT ' ) . "EXISTS (SELECT 1 FROM {$lookup} l JOIN {$wpdb->posts} p ON p.ID = l.product_id WHERE l.sku = m.sku AND " . self::LIVE . ')';
		}
		$sorts              = [
			'name'  => 'i.item_name',
			'sku'   => 'm.sku',
			'price' => 'm.current_price',
			'stock' => 'm.stock_available',
			'sale'  => 'i.sale',
		];
		$orderby            = $sorts[ $args['orderby'] ?? '' ] ?? 'i.item_name';
		$order              = 'desc' === strtolower( (string) ( $args['order'] ?? '' ) ) ? 'DESC' : 'ASC';
		[ $limit, $offset ] = self::paging( $args );
		$where_sql          = implode( ' AND ', $where );

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$m} m JOIN {$it} i ON i.shop_id = m.shop_id AND i.item_id = m.item_id WHERE {$where_sql}", $params ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders live in the WHERE fragment.
		$rows  = (array) $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
				"SELECT m.item_id, m.model_id, m.sku, m.model_name, m.model_status, m.current_price, m.original_price, m.stock_available, m.currency, m.synced_at,
					i.item_name, i.item_status, i.image_url, i.sale, i.views, i.rating_star, i.has_model
				FROM {$m} m JOIN {$it} i ON i.shop_id = m.shop_id AND i.item_id = m.item_id
				WHERE {$where_sql} ORDER BY {$orderby} {$order}, m.item_id, m.model_id LIMIT %d OFFSET %d",
				array_merge( $params, [ $limit, $offset ] )
			),
			ARRAY_A
		);
		return [
			'rows'  => $this->attach_channels( $rows, (int) ( $args['from'] ?? 0 ), (int) ( $args['to'] ?? 0 ) ),
			'total' => $total,
		];
	}

	/**
	 * Add Woo product (by SKU) and units sold on Shopee / Woo in [from, to].
	 *
	 * @param array<int,array<string,mixed>> $rows Model rows.
	 * @return array<int,array<string,mixed>>
	 */
	private function attach_channels( array $rows, int $from, int $to ): array {
		global $wpdb;
		if ( ! $rows ) {
			return $rows;
		}
		$skus = array_values( array_unique( array_filter( array_column( $rows, 'sku' ) ) ) );
		$woo  = $this->woo_by_sku( $skus );

		$shopee_sold = [];
		if ( $from && $to ) {
			$o     = Tables::name( 'orders' );
			$oi    = Tables::name( 'order_items' );
			$ex    = self::excluded_sql();
			$items = array_values( array_unique( array_map( 'intval', array_column( $rows, 'item_id' ) ) ) );
			$sold  = (array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT oi.item_id, oi.model_id, SUM(oi.quantity) AS units FROM {$oi} oi JOIN {$o} o ON o.shop_id = oi.shop_id AND o.order_sn = oi.order_sn
					WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND o.order_status NOT IN ({$ex}) AND oi.item_id IN (" . implode( ',', array_fill( 0, count( $items ), '%d' ) ) . ')
					GROUP BY oi.item_id, oi.model_id', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
					array_merge( [ $this->shop_id, $from, $to ], $items )
				),
				ARRAY_A
			);
			foreach ( $sold as $s ) {
				$shopee_sold[ $s['item_id'] . ':' . $s['model_id'] ] = (int) $s['units'];
			}
		}
		$woo_sold = $from && $to ? $this->woo_units( array_column( $woo, 'product_id' ), $from, $to ) : [];

		foreach ( $rows as &$row ) {
			$match               = $woo[ WooStock::key( (string) $row['sku'] ) ] ?? null;
			$row['woo_id']       = $match ? (int) $match['product_id'] : 0;
			$row['woo_stock']    = $match && null !== $match['stock_quantity'] ? (int) $match['stock_quantity'] : null;
			$row['woo_price']    = $match && null !== $match['max_price'] ? (string) $match['max_price'] : null;
			$row['woo_matches']  = $match ? (int) $match['matches'] : 0;
			$row['shopee_units'] = $shopee_sold[ $row['item_id'] . ':' . $row['model_id'] ] ?? 0;
			$row['woo_units']    = $match ? ( $woo_sold[ (int) $match['product_id'] ] ?? 0 ) : 0;
		}
		unset( $row );
		return $rows;
	}

	/**
	 * Website products with these SKUs. A variation without a quantity of its own shows its parent's, as the stock sync does.
	 *
	 * @param string[] $skus SKUs.
	 * @return array<string,array{product_id:int,stock_quantity:mixed,max_price:mixed,matches:int}> keyed by WooStock::key().
	 */
	public function woo_by_sku( array $skus ): array {
		global $wpdb;
		$lookup = Tables::woo( 'wc_product_meta_lookup' );
		if ( ! $skus || '' === $lookup ) {
			return [];
		}
		$live = self::LIVE;
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.sku, MIN(l.product_id) AS product_id, MAX(COALESCE(l.stock_quantity, h.stock_quantity)) AS stock_quantity, MAX(l.max_price) AS max_price, COUNT(*) AS matches
				FROM {$lookup} l JOIN {$wpdb->posts} p ON p.ID = l.product_id
				LEFT JOIN {$lookup} h ON h.product_id = p.post_parent AND p.post_type = 'product_variation'
				WHERE l.sku IN (" . implode( ',', array_fill( 0, count( $skus ), '%s' ) ) . ") AND {$live} GROUP BY l.sku", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				$skus
			),
			ARRAY_A
		);
		// Tắt quản lý kho chung của WooCommerce thì bảng tra cứu vẫn còn số cũ.
		$managed = 'yes' === get_option( 'woocommerce_manage_stock' );
		$out     = [];
		foreach ( $rows as $row ) {
			$out[ WooStock::key( (string) $row['sku'] ) ] = [
				'product_id'     => (int) $row['product_id'],
				'stock_quantity' => $managed ? $row['stock_quantity'] : null,
				'max_price'      => $row['max_price'],
				'matches'        => (int) $row['matches'],
			];
		}
		return $out;
	}

	/**
	 * Woo units sold per product/variation id in [from, to] (site local time).
	 *
	 * @param int[] $product_ids Product or variation ids.
	 * @return array<int,int>
	 */
	public function woo_units( array $product_ids, int $from, int $to ): array {
		global $wpdb;
		$product_ids = array_values( array_unique( array_filter( array_map( 'intval', $product_ids ) ) ) );
		$lookup      = Tables::woo( 'wc_order_product_lookup' );
		$stats       = Tables::woo( 'wc_order_stats' );
		if ( ! $product_ids || '' === $lookup || '' === $stats ) {
			return [];
		}
		$in       = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );
		$statuses = "'" . implode( "','", self::WOO_SOLD_STATUSES ) . "'";
		$rows     = (array) $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
				"SELECT IF(l.variation_id > 0, l.variation_id, l.product_id) AS pid, SUM(l.product_qty) AS units
				FROM {$lookup} l JOIN {$stats} s ON s.order_id = l.order_id
				WHERE s.status IN ({$statuses}) AND s.date_created BETWEEN %s AND %s
					AND (l.product_id IN ({$in}) OR l.variation_id IN ({$in}))
				GROUP BY pid", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				array_merge( [ Time::local_datetime( $from ), Time::local_datetime( $to ) ], $product_ids, $product_ids )
			),
			ARRAY_A
		);
		$out      = [];
		foreach ( $rows as $row ) {
			$out[ (int) $row['pid'] ] = (int) $row['units'];
		}
		return $out;
	}

	/**
	 * @return array<string,int> item status => items.
	 */
	public function product_status_counts(): array {
		global $wpdb;
		$it   = Tables::name( 'items' );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT item_status, COUNT(*) AS n FROM {$it} WHERE shop_id = %d GROUP BY item_status", $this->shop_id ), ARRAY_A );
		$out  = [];
		foreach ( $rows as $row ) {
			$out[ (string) $row['item_status'] ] = (int) $row['n'];
		}
		return $out;
	}

	/**
	 * Orders with their income breakdown.
	 *
	 * @param array<string,mixed> $args from,to,status,search,orderby,order,page,per_page.
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public function finance( array $args ): array {
		global $wpdb;
		$o                  = Tables::name( 'orders' );
		$i                  = Tables::name( 'order_income' );
		[ $where, $params ] = $this->order_filters( $args, 'o' );
		$sorts              = [
			'create_time'   => 'o.create_time',
			'escrow_amount' => 'i.escrow_amount',
			'fees'          => 'fees',
			'buyer_total'   => 'i.buyer_total_amount',
		];
		$orderby            = $sorts[ $args['orderby'] ?? '' ] ?? 'o.create_time';
		$order              = 'asc' === strtolower( (string) ( $args['order'] ?? '' ) ) ? 'ASC' : 'DESC';
		[ $limit, $offset ] = self::paging( $args );
		$fee                = self::fees_sql();

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$o} o JOIN {$i} i ON i.shop_id = o.shop_id AND i.order_sn = o.order_sn WHERE {$where}", $params ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders live in the WHERE fragment.
		$rows  = (array) $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
				"SELECT o.order_sn, o.order_status, o.create_time, o.total_amount, o.currency, i.buyer_total_amount, i.order_selling_price, i.voucher_from_seller,
					i.seller_discount, i.shopee_discount, i.voucher_from_shopee, i.coins, i.commission_fee, i.service_fee, i.seller_transaction_fee,
					i.final_shipping_fee, i.actual_shipping_fee, i.shopee_shipping_rebate, i.buyer_paid_shipping_fee, i.reverse_shipping_fee,
					i.seller_return_refund, i.escrow_amount, i.escrow_amount_after_adjustment, ({$fee}) AS fees
				FROM {$o} o JOIN {$i} i ON i.shop_id = o.shop_id AND i.order_sn = o.order_sn
				WHERE {$where} ORDER BY {$orderby} {$order}, o.id DESC LIMIT %d OFFSET %d",
				array_merge( $params, [ $limit, $offset ] )
			),
			ARRAY_A
		);
		return [
			'rows'  => $rows,
			'total' => $total,
		];
	}

	/**
	 * Sum of every income field for orders created in the period.
	 *
	 * @return array<string,int> field => total (+ orders, fees).
	 */
	public function finance_totals( int $from, int $to ): array {
		global $wpdb;
		$o    = Tables::name( 'orders' );
		$i    = Tables::name( 'order_income' );
		$sums = [];
		foreach ( EscrowMapper::MONEY_FIELDS as $field ) {
			$sums[] = "SUM(COALESCE(i.{$field},0)) AS {$field}";
		}
		$fee     = self::fees_sql();
		$sum_sql = implode( ', ', $sums );
		$row     = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS orders, SUM({$fee}) AS fees, {$sum_sql}
				FROM {$o} o JOIN {$i} i ON i.shop_id = o.shop_id AND i.order_sn = o.order_sn
				WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d",
				$this->shop_id,
				$from,
				$to
			),
			ARRAY_A
		);
		return array_map( 'intval', is_array( $row ) ? $row : [] );
	}

	/**
	 * @param array<string,mixed> $args from,to,status,search,search_buyer,page,per_page,orderby,order.
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public function returns( array $args ): array {
		global $wpdb;
		$r      = Tables::name( 'returns' );
		$where  = [ 'shop_id = %d' ];
		$params = [ $this->shop_id ];
		if ( ! empty( $args['from'] ) && ! empty( $args['to'] ) ) {
			$where[]  = 'create_time BETWEEN %d AND %d';
			$params[] = (int) $args['from'];
			$params[] = (int) $args['to'];
		}
		if ( ! empty( $args['status'] ) && preg_match( '/^[A-Z_]{1,40}$/', (string) $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = (string) $args['status'];
		}
		$search = trim( (string) ( $args['search'] ?? '' ) );
		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			if ( ! empty( $args['search_buyer'] ) ) {
				$where[] = '(return_sn LIKE %s OR order_sn LIKE %s OR buyer_username LIKE %s)';
				array_push( $params, $like, $like, $like );
			} else {
				$where[] = '(return_sn LIKE %s OR order_sn LIKE %s)';
				array_push( $params, $like, $like );
			}
		}
		$sorts              = [
			'create_time'   => 'create_time',
			'update_time'   => 'update_time',
			'refund_amount' => 'refund_amount',
			'due_date'      => 'due_date',
		];
		$orderby            = $sorts[ $args['orderby'] ?? '' ] ?? 'create_time';
		$order              = 'asc' === strtolower( (string) ( $args['order'] ?? '' ) ) ? 'ASC' : 'DESC';
		[ $limit, $offset ] = self::paging( $args );
		$where_sql          = implode( ' AND ', $where );

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$r} WHERE {$where_sql}", $params ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders live in the WHERE fragment.
		$rows  = (array) $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
				"SELECT return_sn, order_sn, status, reason, text_reason, refund_amount, amount_before_discount, currency, create_time, update_time, due_date,
					tracking_number, negotiation_status, return_refund_type, buyer_username, item_count
				FROM {$r} WHERE {$where_sql} ORDER BY {$orderby} {$order}, id DESC LIMIT %d OFFSET %d",
				array_merge( $params, [ $limit, $offset ] )
			),
			ARRAY_A
		);
		return [
			'rows'  => $rows,
			'total' => $total,
		];
	}

	/**
	 * Data coverage for the sync page.
	 *
	 * @return array<string,int>
	 */
	public function coverage(): array {
		global $wpdb;
		$out = [];
		foreach ( [ 'orders', 'order_items', 'order_income', 'items', 'models', 'returns' ] as $table ) {
			$name          = Tables::name( $table );
			$out[ $table ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$name} WHERE shop_id = %d", $this->shop_id ) );
		}
		$o                      = Tables::name( 'orders' );
		$row                    = $wpdb->get_row( $wpdb->prepare( "SELECT MIN(create_time) AS oldest, MAX(create_time) AS newest, MAX(synced_at) AS last_sync, SUM(escrow_dirty = 1 AND escrow_attempts < 5 AND order_status NOT IN ('UNPAID')) AS escrow_pending FROM {$o} WHERE shop_id = %d", $this->shop_id ), ARRAY_A );
		$out['oldest_order']    = (int) ( $row['oldest'] ?? 0 );
		$out['newest_order']    = (int) ( $row['newest'] ?? 0 );
		$out['last_order_sync'] = (int) ( $row['last_sync'] ?? 0 );
		$out['escrow_pending']  = (int) ( $row['escrow_pending'] ?? 0 );
		return $out;
	}

	/**
	 * Rows for CSV export, streamed in chunks.
	 *
	 * @param string $type orders|order_items|finance|products|returns.
	 * @return \Generator<int,array<string,mixed>>
	 */
	public function export( string $type, int $from, int $to, bool $with_buyer ): \Generator {
		global $wpdb;
		$o     = Tables::name( 'orders' );
		$chunk = 500;
		$last  = 0;
		$fee   = self::fees_sql();
		do {
			switch ( $type ) {
				case 'order_items':
					$oi  = Tables::name( 'order_items' );
					$sql = $wpdb->prepare(
						"SELECT oi.id AS _id, o.order_sn, o.create_time, o.order_status, oi.line_no, oi.item_id, oi.model_id, oi.item_name, oi.model_name, oi.sku, oi.quantity, oi.original_price, oi.discounted_price, oi.promotion_type, oi.is_add_on_deal
						FROM {$oi} oi JOIN {$o} o ON o.shop_id = oi.shop_id AND o.order_sn = oi.order_sn
						WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND oi.id > %d ORDER BY oi.id LIMIT %d",
						$this->shop_id,
						$from,
						$to,
						$last,
						$chunk
					);
					break;
				case 'finance':
					$i      = Tables::name( 'order_income' );
					$fields = implode(
						', ',
						array_map(
							static function ( $f ) {
								return 'i.' . $f;
							},
							EscrowMapper::MONEY_FIELDS
						)
					);
					$sql    = $wpdb->prepare(
						"SELECT i.id AS _id, o.order_sn, o.create_time, o.order_status, ({$fee}) AS platform_fees, {$fields}
						FROM {$i} i JOIN {$o} o ON o.shop_id = i.shop_id AND o.order_sn = i.order_sn
						WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND i.id > %d ORDER BY i.id LIMIT %d",
						$this->shop_id,
						$from,
						$to,
						$last,
						$chunk
					);
					break;
				case 'products':
					$m   = Tables::name( 'models' );
					$it  = Tables::name( 'items' );
					$sql = $wpdb->prepare(
						"SELECT m.id AS _id, m.item_id, m.model_id, i.item_name, m.model_name, m.sku, i.item_status, m.model_status, m.current_price, m.original_price, m.stock_available, i.sale, i.views, i.likes, i.rating_star, i.comment_count
						FROM {$m} m JOIN {$it} i ON i.shop_id = m.shop_id AND i.item_id = m.item_id
						WHERE m.shop_id = %d AND m.id > %d ORDER BY m.id LIMIT %d",
						$this->shop_id,
						$last,
						$chunk
					);
					break;
				case 'returns':
					$r     = Tables::name( 'returns' );
					$buyer = $with_buyer ? ', buyer_username' : '';
					$sql   = $wpdb->prepare(
						"SELECT id AS _id, return_sn, order_sn, status, reason, text_reason, refund_amount, amount_before_discount, create_time, update_time, due_date, tracking_number, negotiation_status, return_refund_type, item_count{$buyer}
						FROM {$r} WHERE shop_id = %d AND create_time BETWEEN %d AND %d AND id > %d ORDER BY id LIMIT %d",
						$this->shop_id,
						$from,
						$to,
						$last,
						$chunk
					);
					break;
				default:
					$i     = Tables::name( 'order_income' );
					$buyer = $with_buyer ? ', o.buyer_username, o.recipient_name, o.recipient_phone, o.recipient_full_address, o.message_to_seller' : '';
					$sql   = $wpdb->prepare(
						"SELECT o.id AS _id, o.order_sn, o.order_status, o.create_time, o.pay_time, o.update_time, o.total_amount, o.currency, o.cod, o.payment_method, o.shipping_carrier, o.item_count,
							o.recipient_city, o.recipient_state, o.cancel_by, o.cancel_reason, i.escrow_amount, i.buyer_total_amount, ({$fee}) AS platform_fees{$buyer}
						FROM {$o} o LEFT JOIN {$i} i ON i.shop_id = o.shop_id AND i.order_sn = o.order_sn
						WHERE o.shop_id = %d AND o.create_time BETWEEN %d AND %d AND o.id > %d ORDER BY o.id LIMIT %d",
						$this->shop_id,
						$from,
						$to,
						$last,
						$chunk
					);
			}
			$rows = (array) $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
			foreach ( $rows as $row ) {
				$last = (int) $row['_id'];
				unset( $row['_id'] );
				yield $row;
			}
			$fetched = count( $rows );
		} while ( $fetched === $chunk );
	}
}
