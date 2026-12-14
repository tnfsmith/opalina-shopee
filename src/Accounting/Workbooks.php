<?php
/**
 * Excel workbooks: the daily accounting report and the period summary.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Accounting;

use Opalina\ShopeeSync\Export\Xlsx;
use Opalina\ShopeeSync\Reports\Queries;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class Workbooks {

	const BUYER_COLUMNS = [
		[
			'title' => 'Tên đăng nhập người mua',
			'width' => 20,
		],
		[
			'title' => 'Người nhận',
			'width' => 20,
		],
		[
			'title' => 'SĐT người nhận',
			'width' => 14,
		],
		[
			'title' => 'Địa chỉ người nhận',
			'width' => 40,
		],
	];

	/** Thời điểm trong báo cáo: giờ phút giây ngày tháng năm, giờ Việt Nam (như bot Telegram). */
	const STAMP = 'H:i:s d/m/Y';

	/**
	 * A provisional file is the book at the moment it was counted ($at), so its name carries that time (HHMMSS).
	 */
	public static function accounting_filename( string $date, bool $provisional, int $at = 0 ): string {
		$time = $provisional && $at > 0 ? '-' . Time::format( $at, 'His' ) : '';
		return 'shopee-ke-toan-' . $date . ( $provisional ? '-tam-tinh' . $time : '' ) . '.xlsx';
	}

	public static function summary_filename( string $from, string $to ): string {
		return 'shopee-tong-hop-' . $from . '_' . $to . '.xlsx';
	}

	/**
	 * Daily accounting workbook. A provisional day is the book as it stood when it was counted ($at, default now): the
	 * status line and "Xuất lúc" give that moment to the second.
	 *
	 * @param array<string,mixed> $report Ledger::day_report().
	 * @param int|null            $at     When the report was counted (Unix time).
	 */
	public static function accounting( array $report, string $shop_label, bool $with_buyer, ?int $at = null ): Xlsx {
		$at     = $at ?? time();
		$date   = (string) $report['date'];
		$events = (array) $report['events'];
		$xlsx   = new Xlsx( 'Báo cáo kế toán Shopee ngày ' . self::vn_date( $date ) );

		$state = 'closed' === $report['status']
			? 'Đã chốt sổ lúc ' . Time::format( (int) $report['closed_at'], self::STAMP )
			: 'TẠM TÍNH lúc ' . Time::format( $at, self::STAMP ) . ', chưa chốt sổ. ' . (string) $report['reason'];
		$rows  = [];
		foreach ( Rules::EVENTS as $event ) {
			$sum    = $report['summary'][ $event ] ?? [
				'count'  => 0,
				'amount' => 0,
			];
			$rows[] = [ Rules::LABELS[ $event ], $sum['count'], $sum['amount'], Rules::TODO[ $event ] ];
		}
		$xlsx->add_sheet(
			'Tổng hợp',
			[
				[
					'title' => 'Nghiệp vụ',
					'width' => 30,
				],
				[
					'title' => 'Số đơn / yêu cầu',
					'type'  => 'int',
					'width' => 16,
				],
				[
					'title' => 'Số tiền',
					'type'  => 'money',
				],
				[
					'title' => 'Việc cần làm',
					'width' => 70,
				],
			],
			$rows,
			[
				[ 'Shop', $shop_label ],
				[ 'Ngày báo cáo', $date, 'date' ],
				[ 'Trạng thái', $state ],
				[ 'Sổ bắt đầu từ ngày', (string) $report['start_date'], 'date' ],
				[ 'Xuất lúc', $at, 'stamp' ],
				[ 'Nguồn số liệu', 'Shopee Open API: giá, số lượng, SKU theo get_escrow_detail như báo cáo đơn hàng trên Seller Center; đơn theo get_order_detail; trả hàng theo get_return_list. Xem trang "Đối chiếu API Shopee".' ],
				[ 'Mã giảm giá', 'Mã giảm giá của Shop do shop chịu. Mã giảm giá của Shopee và Shopee Xu do Shopee chịu (get_escrow_detail).' ],
			]
		);

		$xlsx->add_sheet( 'Xuất hóa đơn', self::with_buyer_columns( self::invoice_columns(), $with_buyer ), self::invoice_rows( $events, $with_buyer ) );
		$xlsx->add_sheet( 'Hủy - Giao thất bại', self::with_buyer_columns( self::cancel_columns(), $with_buyer ), self::cancel_rows( $events, $with_buyer ) );
		$xlsx->add_sheet( 'Trả hàng - Hoàn tiền', self::with_buyer_columns( self::return_columns(), $with_buyer ), self::return_rows( $events, $with_buyer ) );
		$xlsx->add_sheet(
			'Đối chiếu API Shopee',
			[
				[
					'title' => 'Cột trong file',
					'width' => 34,
				],
				[
					'title' => 'API Shopee',
					'width' => 30,
				],
				[
					'title' => 'Trường dữ liệu',
					'width' => 60,
				],
			],
			self::API_FIELDS
		);
		return $xlsx;
	}

	/**
	 * Where each column comes from in Shopee Open API v2. Prices follow Shopee's own mapping of the Seller Center
	 * order report (Open Platform FAQ 639).
	 */
	const API_FIELDS = [
		[ 'Mã đơn hàng', 'v2.order.get_order_detail', 'order_sn' ],
		[ 'Ngày đặt hàng', 'v2.order.get_order_detail', 'create_time' ],
		[ 'Thời gian đơn hàng được thanh toán', 'v2.order.get_order_detail', 'pay_time' ],
		[ 'Phương thức thanh toán', 'v2.order.get_order_detail', 'payment_method, cod' ],
		[ 'SKU sản phẩm', 'v2.payment.get_escrow_detail', 'order_income.items[].item_sku' ],
		[ 'SKU phân loại hàng', 'v2.payment.get_escrow_detail', 'order_income.items[].model_sku' ],
		[ 'Tên sản phẩm', 'v2.payment.get_escrow_detail', 'order_income.items[].item_name' ],
		[ 'Tên phân loại hàng', 'v2.payment.get_escrow_detail', 'order_income.items[].model_name' ],
		[ 'Số lượng', 'v2.payment.get_escrow_detail', 'order_income.items[].quantity_purchased' ],
		[ 'Giá gốc', 'v2.payment.get_escrow_detail', 'order_income.items[].original_price ÷ số lượng' ],
		[ 'Giá ưu đãi', 'v2.payment.get_escrow_detail', 'order_income.items[].discounted_price ÷ số lượng' ],
		[ 'Tổng giá bán (sản phẩm)', 'v2.payment.get_escrow_detail', 'order_income.items[].discounted_price' ],
		[ 'Mã giảm giá của Shop', 'v2.payment.get_escrow_detail', 'order_income.items[].discount_from_voucher_seller' ],
		[ 'Mã giảm giá của Shopee', 'v2.payment.get_escrow_detail', 'order_income.items[].discount_from_voucher_shopee' ],
		[ 'Shopee Xu', 'v2.payment.get_escrow_detail', 'order_income.items[].discount_from_coin; dòng combo (activity_type = bundle_deal) Shopee trả 0 nên để trống, Ghi chú nêu order_income.coins của cả đơn' ],
		[ 'Tiền hàng của đơn', 'Tính từ get_escrow_detail', 'Tổng các dòng "Tổng giá bán (sản phẩm)" của đơn' ],
		[ 'Tổng số tiền người mua thanh toán', 'v2.payment.get_escrow_detail', 'order_income.buyer_total_amount' ],
		[ 'Khi chưa có escrow', 'v2.order.get_order_detail', 'item_list[].item_sku, model_sku, item_name, model_name, model_quantity_purchased, model_original_price, model_discounted_price; total_amount' ],
		[ 'Hủy bởi, Lý do', 'v2.order.get_order_detail', 'cancel_by, cancel_reason, buyer_cancel_reason' ],
		[ 'Giao thất bại / hoàn về', 'v2.order.get_order_detail', 'pickup_done_time (đã giao cho đơn vị vận chuyển) hoặc lý do hủy' ],
		[ 'Mã yêu cầu trả hàng, Trạng thái', 'v2.returns.get_return_list', 'return_sn, status (ACCEPTED)' ],
		[ 'Tiền hoàn của yêu cầu', 'v2.returns.get_return_list', 'refund_amount' ],
		[ 'SKU, Tên hàng, SL trả, Đơn giá (trả hàng)', 'v2.returns.get_return_list', 'item[].variation_sku | item_sku, name, amount, item_price' ],
		[ 'Tên đăng nhập người mua', 'v2.order.get_order_detail', 'buyer_username' ],
		[ 'Người nhận, SĐT, Địa chỉ', 'v2.order.get_order_detail', 'recipient_address.name, phone, full_address' ],
	];

	/**
	 * Period summary workbook.
	 */
	public static function summary( Activity $activity, string $from, string $to, string $shop_label, bool $with_buyer ): Xlsx {
		[ $from_ts, $to_ts ] = Time::day_range( $from, $to );
		$daily               = $activity->daily( $from_ts, $to_ts );
		$totals              = Activity::totals( $daily );
		$xlsx                = new Xlsx( 'Báo cáo tổng hợp Shopee ' . self::vn_date( $from ) . ' – ' . self::vn_date( $to ) );

		$xlsx->add_sheet(
			'Tổng hợp',
			[
				[
					'title' => 'Nghiệp vụ',
					'width' => 34,
				],
				[
					'title' => 'Số đơn / yêu cầu',
					'type'  => 'int',
					'width' => 16,
				],
				[
					'title' => 'Số tiền',
					'type'  => 'money',
				],
			],
			[
				[ 'Đơn mua mới (người mua trả)', $totals['new_count'], $totals['new_value'] ],
				[ 'Hủy đơn trước khi giao', $totals['cancel_count'], $totals['cancel_value'] ],
				[ 'Giao thất bại / hoàn về', $totals['failed_count'], $totals['failed_value'] ],
				[ 'Trả hàng / hoàn tiền (đã chấp nhận)', $totals['refund_count'], $totals['refund_value'] ],
				[
					'cells' => [ 'Còn lại (mới − hủy − giao thất bại − hoàn tiền)', null, $totals['net_value'] ],
					'bold'  => true,
				],
			],
			[
				[ 'Shop', $shop_label ],
				[ 'Từ ngày', $from, 'date' ],
				[ 'Đến ngày', $to, 'date' ],
				[ 'Cách tính', 'Mỗi nghiệp vụ tính vào ngày phát sinh: đơn mới theo ngày đặt, hủy/giao thất bại theo ngày hủy, hoàn tiền theo ngày Shopee chấp nhận.' ],
				[ 'Xuất lúc', time(), 'stamp' ],
			]
		);

		$day_rows = [];
		foreach ( $daily as $d ) {
			$day_rows[] = [ $d['date'], $d['new_count'], $d['new_value'], $d['cancel_count'], $d['cancel_value'], $d['failed_count'], $d['failed_value'], $d['refund_count'], $d['refund_value'], $d['net_value'] ];
		}
		$day_rows[] = [
			'cells' => [ 'Tổng', $totals['new_count'], $totals['new_value'], $totals['cancel_count'], $totals['cancel_value'], $totals['failed_count'], $totals['failed_value'], $totals['refund_count'], $totals['refund_value'], $totals['net_value'] ],
			'bold'  => true,
		];
		$xlsx->add_sheet(
			'Theo ngày',
			[
				[
					'title' => 'Ngày',
					'type'  => 'date',
				],
				[
					'title' => 'Đơn mới',
					'type'  => 'int',
				],
				[
					'title' => 'Giá trị đơn mới',
					'type'  => 'money',
				],
				[
					'title' => 'Hủy trước giao',
					'type'  => 'int',
				],
				[
					'title' => 'Giá trị hủy',
					'type'  => 'money',
				],
				[
					'title' => 'Giao thất bại',
					'type'  => 'int',
				],
				[
					'title' => 'Giá trị giao thất bại',
					'type'  => 'money',
				],
				[
					'title' => 'Trả hàng',
					'type'  => 'int',
				],
				[
					'title' => 'Tiền hoàn',
					'type'  => 'money',
				],
				[
					'title' => 'Còn lại',
					'type'  => 'money',
				],
			],
			$day_rows
		);

		$rows = [];
		foreach ( $activity->new_orders( $from_ts, $to_ts ) as $o ) {
			$rows[] = array_merge(
				[ $o['order_sn'], (int) $o['create_time'], (int) $o['pay_time'], Queries::status_label( (string) $o['order_status'] ), Rules::payment_label( $o ), (int) $o['item_count'], $o['total_amount'] ],
				$with_buyer ? [ $o['buyer_username'], $o['recipient_name'] ] : []
			);
		}
		$columns = [
			[
				'title' => 'Mã đơn',
				'width' => 18,
			],
			[
				'title' => 'Thời gian đặt',
				'type'  => 'datetime',
			],
			[
				'title' => 'Thời gian thanh toán',
				'type'  => 'datetime',
			],
			[ 'title' => 'Trạng thái hiện tại' ],
			[ 'title' => 'Thanh toán' ],
			[
				'title' => 'Số SP',
				'type'  => 'int',
			],
			[
				'title' => 'Người mua trả',
				'type'  => 'money',
			],
		];
		$xlsx->add_sheet( 'Đơn mới', $with_buyer ? array_merge( $columns, array_slice( self::BUYER_COLUMNS, 0, 2 ) ) : $columns, $rows );

		$rows = [];
		foreach ( $activity->cancellations( $from_ts, $to_ts ) as $o ) {
			$rows[] = array_merge(
				[ $o['order_sn'], Rules::LABELS[ $o['kind'] ], (int) $o['create_time'], (int) $o['update_time'], self::cancel_by( (string) $o['cancel_by'] ), self::reason( $o ), $o['total_amount'] ],
				$with_buyer ? [ $o['buyer_username'], $o['recipient_name'] ] : []
			);
		}
		$columns = [
			[
				'title' => 'Mã đơn',
				'width' => 18,
			],
			[
				'title' => 'Loại',
				'width' => 24,
			],
			[
				'title' => 'Thời gian đặt',
				'type'  => 'datetime',
			],
			[
				'title' => 'Thời gian hủy',
				'type'  => 'datetime',
			],
			[ 'title' => 'Hủy bởi' ],
			[
				'title' => 'Lý do',
				'width' => 36,
			],
			[
				'title' => 'Giá trị đơn',
				'type'  => 'money',
			],
		];
		$xlsx->add_sheet( 'Hủy - Giao thất bại', $with_buyer ? array_merge( $columns, array_slice( self::BUYER_COLUMNS, 0, 2 ) ) : $columns, $rows );

		$rows = [];
		foreach ( $activity->refunds( $from_ts, $to_ts ) as $r ) {
			$rows[] = array_merge(
				[ $r['return_sn'], $r['order_sn'], Queries::return_status_label( (string) $r['status'] ), self::return_reason( $r ), (int) $r['create_time'], (int) $r['changed'], (int) $r['item_count'], $r['refund_amount'] ],
				$with_buyer ? [ $r['buyer_username'] ] : []
			);
		}
		$columns = [
			[
				'title' => 'Mã yêu cầu trả hàng',
				'width' => 20,
			],
			[
				'title' => 'Mã đơn',
				'width' => 18,
			],
			[ 'title' => 'Trạng thái' ],
			[
				'title' => 'Lý do',
				'width' => 36,
			],
			[
				'title' => 'Ngày yêu cầu',
				'type'  => 'datetime',
			],
			[
				'title' => 'Ngày chấp nhận',
				'type'  => 'datetime',
			],
			[
				'title' => 'SL trả',
				'type'  => 'int',
			],
			[
				'title' => 'Tiền hoàn',
				'type'  => 'money',
			],
		];
		$xlsx->add_sheet( 'Trả hàng - Hoàn tiền', $with_buyer ? array_merge( $columns, array_slice( self::BUYER_COLUMNS, 0, 1 ) ) : $columns, $rows );
		return $xlsx;
	}

	/* ------------------------------------------------------------------ */

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function invoice_columns(): array {
		return [
			[
				'title' => 'STT đơn',
				'type'  => 'int',
				'width' => 8,
			],
			[
				'title' => 'Mã đơn hàng',
				'width' => 18,
			],
			[
				'title' => 'Ngày đặt hàng',
				'type'  => 'datetime',
			],
			[
				'title' => 'Thời gian đơn hàng được thanh toán',
				'type'  => 'datetime',
			],
			[ 'title' => 'Phương thức thanh toán' ],
			[
				'title' => 'SKU sản phẩm',
				'width' => 16,
			],
			[
				'title' => 'SKU phân loại hàng',
				'width' => 16,
			],
			[
				'title' => 'Tên sản phẩm',
				'width' => 40,
			],
			[
				'title' => 'Tên phân loại hàng',
				'width' => 18,
			],
			[
				'title' => 'Số lượng',
				'type'  => 'int',
				'width' => 8,
			],
			[
				'title' => 'Giá gốc',
				'type'  => 'money',
			],
			[
				'title' => 'Giá ưu đãi',
				'type'  => 'money',
			],
			[
				'title' => 'Tổng giá bán (sản phẩm)',
				'type'  => 'money',
			],
			[
				'title' => 'Mã giảm giá của Shop',
				'type'  => 'money',
			],
			[
				'title' => 'Mã giảm giá của Shopee',
				'type'  => 'money',
			],
			[
				'title' => 'Shopee Xu',
				'type'  => 'money',
			],
			[
				'title' => 'Tiền hàng của đơn',
				'type'  => 'money',
			],
			[
				'title' => 'Tổng số tiền người mua thanh toán',
				'type'  => 'money',
			],
			[
				'title' => 'Nguồn số liệu',
				'width' => 24,
			],
			[
				'title' => 'Ghi chú',
				'width' => 40,
			],
		];
	}

	/**
	 * @param array<int,array<string,mixed>> $events Events.
	 * @return array<int,array<int,mixed>>
	 */
	private static function invoice_rows( array $events, bool $with_buyer ): array {
		$rows = [];
		$no   = 0;
		foreach ( $events as $e ) {
			if ( Rules::INVOICE !== $e['event'] ) {
				continue;
			}
			++$no;
			$d     = (array) $e['detail'];
			$lines = (array) ( $d['lines'] ?? [] );
			$lines = $lines ? $lines : [ [] ];
			foreach ( $lines as $line ) {
				$source = (string) ( $line['source'] ?? ( $d['source'] ?? 'order' ) );
				$rows[] = array_merge(
					[
						$no,
						$e['order_sn'],
						(int) ( $d['create_time'] ?? 0 ),
						(int) ( $d['pay_time'] ?? 0 ),
						Rules::payment_label( $d ),
						$line['item_sku'] ?? '',
						$line['model_sku'] ?? ( $line['sku'] ?? '' ),
						$line['name'] ?? '',
						$line['model'] ?? '',
						$line['qty'] ?? null,
						$line['original_price'] ?? null,
						$line['price'] ?? null,
						$line['total'] ?? null,
						$line['voucher_seller'] ?? null,
						$line['voucher_shopee'] ?? null,
						$line['coins'] ?? null,
						$e['amount'],
						$d['buyer_total'] ?? ( $d['total_amount'] ?? null ),
						'escrow' === $source ? 'get_escrow_detail' : 'get_order_detail (chưa có escrow)',
						$line['note'] ?? '',
					],
					self::buyer_cells( $e, $with_buyer )
				);
			}
		}
		return $rows;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function cancel_columns(): array {
		return [
			[
				'title' => 'Mã đơn',
				'width' => 18,
			],
			[
				'title' => 'Loại',
				'width' => 24,
			],
			[
				'title' => 'Ngày đã xuất HĐ',
				'type'  => 'date',
				'width' => 14,
			],
			[
				'title' => 'Thời gian đặt',
				'type'  => 'datetime',
			],
			[
				'title' => 'Thời gian hủy',
				'type'  => 'datetime',
			],
			[ 'title' => 'Hủy bởi' ],
			[
				'title' => 'Lý do',
				'width' => 36,
			],
			[
				'title' => 'Giá trị HĐ',
				'type'  => 'money',
			],
			[
				'title' => 'Ghi chú',
				'width' => 40,
			],
		];
	}

	/**
	 * @param array<int,array<string,mixed>> $events Events.
	 * @return array<int,array<int,mixed>>
	 */
	private static function cancel_rows( array $events, bool $with_buyer ): array {
		$rows = [];
		foreach ( $events as $e ) {
			if ( ! in_array( $e['event'], [ Rules::CANCEL, Rules::FAILED ], true ) ) {
				continue;
			}
			$d      = (array) $e['detail'];
			$rows[] = array_merge(
				[
					$e['order_sn'],
					Rules::LABELS[ $e['event'] ],
					$e['invoice_date'],
					(int) ( $d['create_time'] ?? 0 ),
					$e['event_time'],
					self::cancel_by( (string) ( $d['cancel_by'] ?? '' ) ),
					self::reason( $d ),
					$e['amount'],
					! empty( $d['outside_ledger'] ) ? 'Đơn đặt trước ngày bắt đầu sổ: kiểm tra đã xuất HĐ chưa.' : '',
				],
				self::buyer_cells( $e, $with_buyer )
			);
		}
		return $rows;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function return_columns(): array {
		return [
			[
				'title' => 'Mã yêu cầu trả hàng',
				'width' => 20,
			],
			[
				'title' => 'Mã đơn',
				'width' => 18,
			],
			[
				'title' => 'Ngày đã xuất HĐ',
				'type'  => 'date',
				'width' => 14,
			],
			[
				'title' => 'Thời gian chấp nhận',
				'type'  => 'datetime',
			],
			[
				'title' => 'Phạm vi',
				'width' => 28,
			],
			[
				'title' => 'Lý do',
				'width' => 30,
			],
			[
				'title' => 'SKU',
				'width' => 16,
			],
			[
				'title' => 'Tên hàng',
				'width' => 40,
			],
			[
				'title' => 'SL trả',
				'type'  => 'int',
				'width' => 7,
			],
			[
				'title' => 'Đơn giá',
				'type'  => 'money',
			],
			[
				'title' => 'Tiền hoàn của yêu cầu',
				'type'  => 'money',
			],
			[
				'title' => 'Ghi chú',
				'width' => 40,
			],
		];
	}

	/**
	 * @param array<int,array<string,mixed>> $events Events.
	 * @return array<int,array<int,mixed>>
	 */
	private static function return_rows( array $events, bool $with_buyer ): array {
		$rows = [];
		foreach ( $events as $e ) {
			if ( Rules::REFUND !== $e['event'] ) {
				continue;
			}
			$d     = (array) $e['detail'];
			$lines = (array) ( $d['lines'] ?? [] );
			$lines = $lines ? $lines : [ [] ];
			$note  = ! empty( $d['outside_ledger'] ) ? 'Đơn đặt trước ngày bắt đầu sổ: kiểm tra HĐ đã xuất.' : '';
			foreach ( $lines as $i => $line ) {
				$rows[] = array_merge(
					[
						$e['ref_sn'],
						$e['order_sn'],
						$e['invoice_date'],
						$e['event_time'],
						Rules::scope_label( (string) ( $d['scope'] ?? '' ) ),
						self::return_reason( $d ),
						$line['sku'] ?? '',
						$line['name'] ?? '',
						$line['qty'] ?? null,
						$line['price'] ?? null,
						0 === $i ? $e['amount'] : null,
						0 === $i ? $note : '',
					],
					self::buyer_cells( $e, $with_buyer )
				);
			}
		}
		return $rows;
	}

	/**
	 * @param array<int,array<string,mixed>> $columns Columns.
	 * @return array<int,array<string,mixed>>
	 */
	private static function with_buyer_columns( array $columns, bool $with_buyer ): array {
		return $with_buyer ? array_merge( $columns, self::BUYER_COLUMNS ) : $columns;
	}

	/**
	 * @param array<string,mixed> $e Event.
	 * @return array<int,mixed>
	 */
	private static function buyer_cells( array $e, bool $with_buyer ): array {
		if ( ! $with_buyer ) {
			return [];
		}
		$o = (array) ( $e['order'] ?? [] );
		return [ $o['buyer_username'] ?? '', $o['recipient_name'] ?? '', $o['recipient_phone'] ?? '', $o['recipient_full_address'] ?? '' ];
	}

	private static function cancel_by( string $by ): string {
		$labels = [
			'buyer'  => 'Người mua',
			'seller' => 'Người bán',
			'system' => 'Hệ thống',
			'ops'    => 'Shopee',
		];
		return $labels[ strtolower( $by ) ] ?? $by;
	}

	/**
	 * @param array<string,mixed> $row Order row or cancel detail.
	 */
	private static function reason( array $row ): string {
		$parts = array_filter( [ (string) ( $row['cancel_reason'] ?? '' ), (string) ( $row['buyer_cancel_reason'] ?? '' ) ] );
		return implode( ' – ', array_unique( $parts ) );
	}

	/**
	 * @param array<string,mixed> $row Return row or detail.
	 */
	private static function return_reason( array $row ): string {
		$parts = array_filter( [ (string) ( $row['reason'] ?? '' ), (string) ( $row['text_reason'] ?? '' ) ] );
		return implode( ' – ', $parts );
	}

	private static function vn_date( string $date ): string {
		$d = Time::parse_date( $date );
		return $d ? $d->format( 'd/m/Y' ) : $date;
	}
}
