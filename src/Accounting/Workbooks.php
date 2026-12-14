<?php
/**
 * Excel workbooks: the daily accounting report, an export for the accountant (several closed days) and the period
 * summary.
 *
 * Every sheet sent to the accountant lists goods one line per product, with the same block of columns as the
 * Seller Center order report: SKU sản phẩm, Tên sản phẩm, SKU phân loại hàng, Tên phân loại hàng, Giá gốc, Giá ưu
 * đãi, Số lượng, Tổng giá bán, Mã giảm giá của Shop, Giảm giá từ Combo của Shop.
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

	/** Cột hàng hóa chung của mọi trang gửi kế toán (theo báo cáo đơn hàng của Seller Center). */
	const ITEM_TITLES = [ 'SKU sản phẩm', 'Tên sản phẩm', 'SKU phân loại hàng', 'Tên phân loại hàng', 'Giá gốc', 'Giá ưu đãi', 'Số lượng', 'Tổng giá bán (sản phẩm)', 'Mã giảm giá của Shop', 'Giảm giá từ Combo của Shop' ];

	/** Thời điểm trong báo cáo: giờ phút giây ngày tháng năm, giờ Việt Nam (như bot Telegram). */
	const STAMP = 'H:i:s d/m/Y';

	/** Ghi chú cho sự kiện của đơn đặt trước ngày bắt đầu sổ. */
	const OUTSIDE_NOTE = 'Đơn đặt trước ngày bắt đầu sổ: kiểm tra đã xuất HĐ chưa.';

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
				self::col( 'Nghiệp vụ', 'text', 30 ),
				self::col( 'Số đơn / yêu cầu', 'int', 16 ),
				self::col( 'Số tiền', 'money' ),
				self::col( 'Việc cần làm', 'text', 70 ),
			],
			$rows,
			[
				[ 'Shop', $shop_label ],
				[ 'Ngày báo cáo', $date, 'date' ],
				[ 'Trạng thái', $state ],
				[ 'Sổ bắt đầu từ ngày', (string) $report['start_date'], 'date' ],
				[ 'Xuất lúc', $at, 'stamp' ],
				[ 'Nguồn số liệu', self::SOURCE_NOTE ],
				[ 'Mã giảm giá', self::VOUCHER_NOTE ],
			]
		);
		self::detail_sheets( $xlsx, $events, $with_buyer, false );
		return $xlsx;
	}

	/**
	 * Workbook of one export for the accountant: every closed day it holds, with the export's number, its time range
	 * to the second and the export it follows.
	 *
	 * @param array<string,mixed>            $export   Exports row.
	 * @param array<int,array<string,mixed>> $reports  Ledger::day_report() of each day, in order.
	 * @param array<string,mixed>|null       $previous The export before it.
	 * @param bool                           $copy     A copy downloaded again later.
	 */
	public static function export( array $export, array $reports, ?array $previous, string $shop_label, bool $with_buyer, bool $copy = false, ?int $at = null ): Xlsx {
		$at   = $at ?? time();
		$xlsx = new Xlsx( 'Xuất cho kế toán lần #' . (int) $export['no'] . ': ' . self::vn_date( (string) $export['from_date'] ) . ' – ' . self::vn_date( (string) $export['to_date'] ) );

		$rows   = [];
		$events = [];
		$totals = Ledger::summarize( [] );
		foreach ( $reports as $report ) {
			$s     = (array) $report['summary'];
			$cells = [ (string) $report['date'] ];
			foreach ( Rules::EVENTS as $event ) {
				$cells[]                     = (int) ( $s[ $event ]['count'] ?? 0 );
				$cells[]                     = (int) ( $s[ $event ]['amount'] ?? 0 );
				$totals[ $event ]['count']  += (int) ( $s[ $event ]['count'] ?? 0 );
				$totals[ $event ]['amount'] += (int) ( $s[ $event ]['amount'] ?? 0 );
			}
			$cells[] = (int) $report['closed_at'];
			$rows[]  = $cells;
			foreach ( (array) $report['events'] as $e ) {
				$e['report_date'] = (string) $report['date'];
				$events[]         = $e;
			}
		}
		$total = [ 'Tổng' ];
		foreach ( Rules::EVENTS as $event ) {
			$total[] = $totals[ $event ]['count'];
			$total[] = $totals[ $event ]['amount'];
		}
		$total[] = null;
		$rows[]  = [
			'cells' => $total,
			'bold'  => true,
		];

		$when  = (int) ( $export['exported_at'] ? $export['exported_at'] : $export['created_at'] );
		$after = null !== $previous
			? 'Lần #' . (int) $previous['no'] . ': ' . self::vn_date( (string) $previous['from_date'] ) . ' – ' . self::vn_date( (string) $previous['to_date'] ) . ', xuất lúc ' . Time::format( (int) $previous['exported_at'], self::STAMP )
			: 'Lần xuất đầu tiên của sổ.';
		if ( null !== $previous && (string) $export['from_date'] < (string) $previous['from_date'] ) {
			$after .= '. Lần này gồm các ngày cũ hơn, vào sổ sau khi lùi ngày bắt đầu sổ.';
		}
		$xlsx->add_sheet(
			'Tổng hợp',
			[
				self::col( 'Ngày sổ', 'date' ),
				self::col( 'Xuất HĐ (đơn)', 'int', 12 ),
				self::col( 'Tiền xuất HĐ', 'money' ),
				self::col( 'Hủy đơn', 'int', 10 ),
				self::col( 'Tiền hủy', 'money' ),
				self::col( 'Giao thất bại', 'int', 12 ),
				self::col( 'Tiền giao thất bại', 'money' ),
				self::col( 'Trả hàng (yêu cầu)', 'int', 14 ),
				self::col( 'Tiền hoàn', 'money' ),
				self::col( 'Chốt sổ lúc', 'stamp', 20 ),
			],
			$rows,
			[
				[ 'Shop', $shop_label ],
				[ 'Lần xuất', '#' . (int) $export['no'] . ( $copy ? ' (bản tải lại, nội dung như lần xuất)' : '' ) ],
				[ 'Từ', (int) $export['from_ts'], 'stamp' ],
				[ 'Đến', (int) $export['to_ts'], 'stamp' ],
				[ 'Số ngày sổ', count( (array) $export['days'] ) ],
				[ 'Xuất lúc', $when, 'stamp' ],
				[ 'Người xuất', (string) $export['actor_label'] . ' · ' . (string) $export['channel_label'] ],
				[ 'Tiếp nối', $after ],
				[ 'Lần xuất tiếp theo', 'Bắt đầu từ ' . Time::format( (int) $export['to_ts'] + 1, self::STAMP ) . ' (ngày sổ chưa xuất sớm nhất được xuất trước).' ],
				[ 'Cách tính', 'Chỉ gồm các ngày đã chốt sổ (số liệu cố định). Số tạm tính không bao giờ được tính là đã xuất.' ],
				[ 'Tải file lúc', $at, 'stamp' ],
				[ 'Nguồn số liệu', self::SOURCE_NOTE ],
				[ 'Mã giảm giá', self::VOUCHER_NOTE ],
			]
		);
		self::detail_sheets( $xlsx, $events, $with_buyer, true );
		return $xlsx;
	}

	/** Nguồn số liệu ghi ở đầu file. */
	const SOURCE_NOTE = 'Shopee Open API: giá, số lượng, SKU, voucher, combo theo get_escrow_detail như báo cáo đơn hàng trên Seller Center; đơn theo get_order_detail; trả hàng theo get_return_detail / get_return_list. Xem trang "Đối chiếu API Shopee".';

	/** Ghi chú mã giảm giá ở đầu file. */
	const VOUCHER_NOTE = 'Mã giảm giá của Shop và Giảm giá từ Combo của Shop do shop chịu. Mã giảm giá của Shopee và Shopee Xu do Shopee chịu (get_escrow_detail).';

	/**
	 * The three detail sheets and the API sheet.
	 *
	 * @param array<int,array<string,mixed>> $events Events (with report_date when $by_day).
	 */
	private static function detail_sheets( Xlsx $xlsx, array $events, bool $with_buyer, bool $by_day ): void {
		$xlsx->add_sheet( 'Xuất hóa đơn', self::with_buyer_columns( self::day_column( self::invoice_columns(), $by_day ), $with_buyer ), self::invoice_rows( $events, $with_buyer, $by_day ) );
		$xlsx->add_sheet( 'Hủy - Giao thất bại', self::with_buyer_columns( self::day_column( self::cancel_columns(), $by_day ), $with_buyer ), self::cancel_rows( $events, $with_buyer, $by_day ) );
		$xlsx->add_sheet( 'Trả hàng - Hoàn tiền', self::with_buyer_columns( self::day_column( self::return_columns(), $by_day ), $with_buyer ), self::return_rows( $events, $with_buyer, $by_day ) );
		$xlsx->add_sheet(
			'Đối chiếu API Shopee',
			[
				self::col( 'Cột trong file', 'text', 34 ),
				self::col( 'API Shopee', 'text', 30 ),
				self::col( 'Trường dữ liệu', 'text', 70 ),
			],
			self::API_FIELDS
		);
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
		[ 'Tên sản phẩm', 'v2.payment.get_escrow_detail', 'order_income.items[].item_name' ],
		[ 'SKU phân loại hàng', 'v2.payment.get_escrow_detail', 'order_income.items[].model_sku' ],
		[ 'Tên phân loại hàng', 'v2.payment.get_escrow_detail', 'order_income.items[].model_name' ],
		[ 'Giá gốc', 'v2.payment.get_escrow_detail', 'order_income.items[].original_price ÷ số lượng' ],
		[ 'Giá ưu đãi', 'v2.payment.get_escrow_detail', 'order_income.items[].discounted_price ÷ số lượng (Deal Price, FAQ 639)' ],
		[ 'Số lượng', 'v2.payment.get_escrow_detail', 'order_income.items[].quantity_purchased' ],
		[ 'Tổng giá bán (sản phẩm)', 'v2.payment.get_escrow_detail', 'order_income.items[].discounted_price' ],
		[ 'Mã giảm giá của Shop', 'v2.payment.get_escrow_detail', 'order_income.items[].discount_from_voucher_seller' ],
		[ 'Giảm giá từ Combo của Shop', 'v2.payment.get_escrow_detail', 'Dòng combo (items[].activity_type = bundle_deal): items[].selling_price − items[].discounted_price (selling_price là giá sau khuyến mãi sản phẩm, trước combo). Dòng thường: 0. Nếu combo có phần Shopee tài trợ, phần đó nằm trong items[].shopee_discount.' ],
		[ 'Mã voucher của Shop', 'v2.payment.get_escrow_detail', 'order_income.seller_voucher_code[]' ],
		[ 'Mã giảm giá của Shopee', 'v2.payment.get_escrow_detail', 'order_income.items[].discount_from_voucher_shopee' ],
		[ 'Shopee Xu', 'v2.payment.get_escrow_detail', 'order_income.items[].discount_from_coin; dòng combo (activity_type = bundle_deal) Shopee trả 0 nên để trống, Ghi chú nêu order_income.coins của cả đơn' ],
		[ 'Tiền hàng của đơn', 'Tính từ get_escrow_detail', 'Tổng các dòng "Tổng giá bán (sản phẩm)" của đơn' ],
		[ 'Tổng số tiền người mua thanh toán', 'v2.payment.get_escrow_detail', 'order_income.buyer_total_amount' ],
		[ 'Khi chưa có escrow', 'v2.order.get_order_detail', 'item_list[].item_sku, model_sku, item_name, model_name, model_quantity_purchased, model_original_price, model_discounted_price, promotion_type; total_amount. Không có Mã giảm giá của Shop và phần giảm của combo.' ],
		[ 'Hủy bởi, Lý do', 'v2.order.get_order_detail', 'cancel_by, cancel_reason, buyer_cancel_reason' ],
		[ 'Giao thất bại / hoàn về', 'v2.order.get_order_detail', 'pickup_done_time (đã giao cho đơn vị vận chuyển) hoặc lý do hủy' ],
		[ 'Hàng hóa của đơn hủy / giao thất bại', 'Sổ kế toán', 'Các dòng hàng của hóa đơn đã xuất (đơn ngoài sổ: theo get_escrow_detail / get_order_detail)' ],
		[ 'Mã yêu cầu trả hàng, Trạng thái', 'v2.returns.get_return_list', 'return_sn, status (ACCEPTED)' ],
		[ 'Tiền hoàn của yêu cầu', 'v2.returns.get_return_list', 'refund_amount' ],
		[ 'Trả hàng: SKU, Tên sản phẩm, Số lượng', 'v2.returns.get_return_detail / get_return_list', 'item[].item_sku, variation_sku, name, amount' ],
		[ 'Trả hàng: Tên phân loại, Giá gốc, Giá ưu đãi', 'Dòng hóa đơn của đơn', 'Dòng cùng item_id + model_id (hoặc cùng SKU) của đơn; không khớp thì Giá ưu đãi = item[].item_price' ],
		[ 'Trả hàng: Tổng giá bán, Mã giảm giá của Shop, Combo của Shop', 'Dòng hóa đơn của đơn', 'Phần của số lượng trả: giá trị trên dòng hóa đơn × SL trả ÷ SL mua (trả cả dòng thì đúng giá trị của dòng). Cùng sản phẩm, cùng phân loại ở hai dòng hóa đơn (combo và thường) thì gộp hai dòng' ],
		[ 'Trả hàng: Tiền hoàn theo dòng', 'v2.returns.get_return_detail', 'item[].refund_amount (shop trong chương trình trả một phần số lượng), combo: activity[].items[].refund_amount' ],
		[ 'Tên đăng nhập người mua', 'v2.order.get_order_detail', 'buyer_username' ],
		[ 'Người nhận, SĐT, Địa chỉ', 'v2.order.get_order_detail', 'recipient_address.name, phone, full_address' ],
	];

	/**
	 * Period summary workbook: each event on the day it happened, goods one line per product.
	 */
	public static function summary( Activity $activity, string $from, string $to, string $shop_label, bool $with_buyer ): Xlsx {
		[ $from_ts, $to_ts ] = Time::day_range( $from, $to );
		$daily               = $activity->daily( $from_ts, $to_ts );
		$totals              = Activity::totals( $daily );
		$xlsx                = new Xlsx( 'Báo cáo tổng hợp Shopee ' . self::vn_date( $from ) . ' – ' . self::vn_date( $to ) );

		$xlsx->add_sheet(
			'Tổng hợp',
			[
				self::col( 'Nghiệp vụ', 'text', 34 ),
				self::col( 'Số đơn / yêu cầu', 'int', 16 ),
				self::col( 'Số tiền', 'money' ),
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
				[ 'Hàng hóa', 'Các trang Đơn mới, Hủy, Trả hàng ghi mỗi sản phẩm một dòng (SKU, tên, phân loại, giá ưu đãi, số lượng, mã giảm giá và combo của Shop) theo get_escrow_detail; đơn chưa có escrow theo get_order_detail.' ],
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
				self::col( 'Ngày', 'date' ),
				self::col( 'Đơn mới', 'int' ),
				self::col( 'Giá trị đơn mới', 'money' ),
				self::col( 'Hủy trước giao', 'int' ),
				self::col( 'Giá trị hủy', 'money' ),
				self::col( 'Giao thất bại', 'int' ),
				self::col( 'Giá trị giao thất bại', 'money' ),
				self::col( 'Trả hàng', 'int' ),
				self::col( 'Tiền hoàn', 'money' ),
				self::col( 'Còn lại', 'money' ),
			],
			$day_rows
		);

		$new   = $activity->new_orders( $from_ts, $to_ts );
		$lines = $activity->lines( array_column( $new, 'order_sn' ) );
		$rows  = [];
		foreach ( $new as $o ) {
			$found = $lines[ (string) $o['order_sn'] ] ?? null;
			foreach ( self::lines_or_blank( null !== $found ? $found['lines'] : [] ) as $i => $line ) {
				$rows[] = array_merge(
					[ $o['order_sn'], (int) $o['create_time'], (int) $o['pay_time'], Queries::status_label( (string) $o['order_status'] ), Rules::payment_label( $o ) ],
					self::item_cells( $line ),
					[ 0 === $i ? $o['total_amount'] : null, 0 === $i && null !== $found ? $found['voucher_codes'] : '', self::source_label( $line, null !== $found ? $found['source'] : '' ) ],
					$with_buyer ? [ $o['buyer_username'], $o['recipient_name'] ] : []
				);
			}
		}
		$columns = array_merge(
			[
				self::col( 'Mã đơn', 'text', 18 ),
				self::col( 'Thời gian đặt', 'datetime' ),
				self::col( 'Thời gian thanh toán', 'datetime' ),
				self::col( 'Trạng thái hiện tại' ),
				self::col( 'Thanh toán' ),
			],
			self::item_columns(),
			[
				self::col( 'Người mua trả', 'money' ),
				self::col( 'Mã voucher của Shop', 'text', 18 ),
				self::col( 'Nguồn số liệu', 'text', 24 ),
			]
		);
		$xlsx->add_sheet( 'Đơn mới', $with_buyer ? array_merge( $columns, array_slice( self::BUYER_COLUMNS, 0, 2 ) ) : $columns, $rows );

		$cancels = $activity->cancellations( $from_ts, $to_ts );
		$lines   = $activity->lines( array_column( $cancels, 'order_sn' ) );
		$rows    = [];
		foreach ( $cancels as $o ) {
			$found = $lines[ (string) $o['order_sn'] ] ?? null;
			foreach ( self::lines_or_blank( null !== $found ? $found['lines'] : [] ) as $i => $line ) {
				$rows[] = array_merge(
					[ $o['order_sn'], Rules::LABELS[ $o['kind'] ], (int) $o['create_time'], (int) $o['update_time'], self::cancel_by( (string) $o['cancel_by'] ), self::reason( $o ) ],
					self::item_cells( $line ),
					[ 0 === $i ? $o['total_amount'] : null ],
					$with_buyer ? [ $o['buyer_username'], $o['recipient_name'] ] : []
				);
			}
		}
		$columns = array_merge(
			[
				self::col( 'Mã đơn', 'text', 18 ),
				self::col( 'Loại', 'text', 24 ),
				self::col( 'Thời gian đặt', 'datetime' ),
				self::col( 'Thời gian hủy', 'datetime' ),
				self::col( 'Hủy bởi' ),
				self::col( 'Lý do', 'text', 36 ),
			],
			self::item_columns(),
			[ self::col( 'Giá trị đơn', 'money' ) ]
		);
		$xlsx->add_sheet( 'Hủy - Giao thất bại', $with_buyer ? array_merge( $columns, array_slice( self::BUYER_COLUMNS, 0, 2 ) ) : $columns, $rows );

		$refunds = $activity->refunds( $from_ts, $to_ts );
		$lines   = $activity->lines( array_column( $refunds, 'order_sn' ) );
		$rows    = [];
		foreach ( $refunds as $r ) {
			$raw    = json_decode( (string) ( $r['raw'] ?? '' ), true );
			$full   = json_decode( (string) ( $r['detail_raw'] ?? '' ), true );
			$bought = $lines[ (string) $r['order_sn'] ]['lines'] ?? [];
			$items  = Rules::return_lines( is_array( $raw ) ? $raw : [], is_array( $full ) ? $full : [], $bought );
			foreach ( self::lines_or_blank( $items ) as $i => $line ) {
				$rows[] = array_merge(
					[ $r['return_sn'], $r['order_sn'], Queries::return_status_label( (string) $r['status'] ), self::return_reason( $r ), (int) $r['create_time'], (int) $r['changed'] ],
					self::item_cells( $line ),
					[ $line['refund'] ?? null, 0 === $i ? $r['refund_amount'] : null, (string) ( $line['note'] ?? '' ) ],
					$with_buyer ? [ $r['buyer_username'] ] : []
				);
			}
		}
		$columns = array_merge(
			[
				self::col( 'Mã yêu cầu trả hàng', 'text', 20 ),
				self::col( 'Mã đơn', 'text', 18 ),
				self::col( 'Trạng thái' ),
				self::col( 'Lý do', 'text', 36 ),
				self::col( 'Ngày yêu cầu', 'datetime' ),
				self::col( 'Ngày chấp nhận', 'datetime' ),
			],
			self::item_columns(),
			[
				self::col( 'Tiền hoàn theo dòng', 'money' ),
				self::col( 'Tiền hoàn của yêu cầu', 'money' ),
				self::col( 'Ghi chú', 'text', 40 ),
			]
		);
		$xlsx->add_sheet( 'Trả hàng - Hoàn tiền', $with_buyer ? array_merge( $columns, array_slice( self::BUYER_COLUMNS, 0, 1 ) ) : $columns, $rows );
		return $xlsx;
	}

	/* ------------------------------------------------------------------ */

	/**
	 * @return array{title:string,type:string,width?:float}
	 */
	private static function col( string $title, string $type = 'text', ?float $width = null ): array {
		$col = [
			'title' => $title,
			'type'  => $type,
		];
		if ( null !== $width ) {
			$col['width'] = $width;
		}
		return $col;
	}

	/**
	 * The goods columns shared by every sheet.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function item_columns(): array {
		return [
			self::col( 'SKU sản phẩm', 'text', 16 ),
			self::col( 'Tên sản phẩm', 'text', 40 ),
			self::col( 'SKU phân loại hàng', 'text', 16 ),
			self::col( 'Tên phân loại hàng', 'text', 18 ),
			self::col( 'Giá gốc', 'money' ),
			self::col( 'Giá ưu đãi', 'money' ),
			self::col( 'Số lượng', 'int', 8 ),
			self::col( 'Tổng giá bán (sản phẩm)', 'money' ),
			self::col( 'Mã giảm giá của Shop', 'money' ),
			self::col( 'Giảm giá từ Combo của Shop', 'money' ),
		];
	}

	/**
	 * Goods cells of a line (invoice, cancellation or return; lines frozen by older versions have fewer keys).
	 *
	 * @param array<string,mixed> $line Line.
	 * @return array<int,mixed>
	 */
	private static function item_cells( array $line ): array {
		$qty   = $line['qty'] ?? null;
		$price = $line['price'] ?? null;
		$total = $line['total'] ?? ( null !== $price && null !== $qty ? (int) $price * (int) $qty : null );
		return [
			(string) ( $line['item_sku'] ?? '' ),
			(string) ( $line['name'] ?? '' ),
			(string) ( isset( $line['model_sku'] ) && '' !== $line['model_sku'] ? $line['model_sku'] : ( isset( $line['item_sku'] ) ? '' : ( $line['sku'] ?? '' ) ) ),
			(string) ( $line['model'] ?? '' ),
			$line['original_price'] ?? null,
			$price,
			$qty,
			$total,
			$line['voucher_seller'] ?? null,
			$line['combo_seller'] ?? null,
		];
	}

	/**
	 * Lines to write: at least one (blank) so the event still has its row.
	 *
	 * @param mixed $lines Lines.
	 * @return array<int,array<string,mixed>>
	 */
	private static function lines_or_blank( $lines ): array {
		$out = [];
		foreach ( is_array( $lines ) ? $lines : [] as $line ) {
			if ( is_array( $line ) ) {
				$out[] = $line;
			}
		}
		return $out ? $out : [ [] ];
	}

	/**
	 * @param array<string,mixed> $line   Line.
	 * @param string              $source Order source ('escrow' | 'order' | '').
	 */
	private static function source_label( array $line, string $source ): string {
		$source = (string) ( $line['source'] ?? $source );
		if ( 'escrow' === $source ) {
			return 'get_escrow_detail';
		}
		return '' === $source ? '' : 'get_order_detail (chưa có escrow)';
	}

	/**
	 * Add the "Ngày sổ" column in front (export of several days).
	 *
	 * @param array<int,array<string,mixed>> $columns Columns.
	 * @return array<int,array<string,mixed>>
	 */
	private static function day_column( array $columns, bool $by_day ): array {
		return $by_day ? array_merge( [ self::col( 'Ngày sổ', 'date' ) ], $columns ) : $columns;
	}

	/**
	 * @param array<string,mixed> $e Event.
	 * @return array<int,mixed>
	 */
	private static function day_cell( array $e, bool $by_day ): array {
		return $by_day ? [ (string) ( $e['report_date'] ?? '' ) ] : [];
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function invoice_columns(): array {
		return array_merge(
			[
				self::col( 'STT đơn', 'int', 8 ),
				self::col( 'Mã đơn hàng', 'text', 18 ),
				self::col( 'Ngày đặt hàng', 'datetime' ),
				self::col( 'Thời gian đơn hàng được thanh toán', 'datetime' ),
				self::col( 'Phương thức thanh toán' ),
			],
			self::item_columns(),
			[
				self::col( 'Mã giảm giá của Shopee', 'money' ),
				self::col( 'Shopee Xu', 'money' ),
				self::col( 'Tiền hàng của đơn', 'money' ),
				self::col( 'Tổng số tiền người mua thanh toán', 'money' ),
				self::col( 'Mã voucher của Shop', 'text', 18 ),
				self::col( 'Nguồn số liệu', 'text', 24 ),
				self::col( 'Ghi chú', 'text', 40 ),
			]
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $events Events.
	 * @return array<int,array<int,mixed>>
	 */
	private static function invoice_rows( array $events, bool $with_buyer, bool $by_day ): array {
		$rows = [];
		$no   = 0;
		foreach ( $events as $e ) {
			if ( Rules::INVOICE !== $e['event'] ) {
				continue;
			}
			++$no;
			$d = (array) $e['detail'];
			foreach ( self::lines_or_blank( $d['lines'] ?? [] ) as $i => $line ) {
				$rows[] = array_merge(
					self::day_cell( $e, $by_day ),
					[
						$no,
						$e['order_sn'],
						(int) ( $d['create_time'] ?? 0 ),
						(int) ( $d['pay_time'] ?? 0 ),
						Rules::payment_label( $d ),
					],
					self::item_cells( $line ),
					[
						$line['voucher_shopee'] ?? null,
						$line['coins'] ?? null,
						$e['amount'],
						$d['buyer_total'] ?? ( $d['total_amount'] ?? null ),
						0 === $i ? (string) ( $d['voucher_codes'] ?? '' ) : '',
						self::source_label( $line, (string) ( $d['source'] ?? 'order' ) ),
						trim( ( 0 === $i ? (string) ( $d['note'] ?? '' ) : '' ) . ' ' . (string) ( $line['note'] ?? '' ) ),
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
		return array_merge(
			[
				self::col( 'Mã đơn', 'text', 18 ),
				self::col( 'Loại', 'text', 24 ),
				self::col( 'Ngày đã xuất HĐ', 'date', 14 ),
				self::col( 'Thời gian đặt', 'datetime' ),
				self::col( 'Thời gian hủy', 'datetime' ),
				self::col( 'Hủy bởi' ),
				self::col( 'Lý do', 'text', 36 ),
			],
			self::item_columns(),
			[
				self::col( 'Giá trị HĐ', 'money' ),
				self::col( 'Ghi chú', 'text', 40 ),
			]
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $events Events.
	 * @return array<int,array<int,mixed>>
	 */
	private static function cancel_rows( array $events, bool $with_buyer, bool $by_day ): array {
		$rows = [];
		foreach ( $events as $e ) {
			if ( ! in_array( $e['event'], [ Rules::CANCEL, Rules::FAILED ], true ) ) {
				continue;
			}
			$d = (array) $e['detail'];
			foreach ( self::lines_or_blank( $d['lines'] ?? [] ) as $i => $line ) {
				$rows[] = array_merge(
					self::day_cell( $e, $by_day ),
					[
						$e['order_sn'],
						Rules::LABELS[ $e['event'] ],
						$e['invoice_date'] ?? ( $e['invoice_date_now'] ?? null ),
						(int) ( $d['create_time'] ?? 0 ),
						$e['event_time'],
						self::cancel_by( (string) ( $d['cancel_by'] ?? '' ) ),
						self::reason( $d ),
					],
					self::item_cells( $line ),
					[
						0 === $i ? $e['amount'] : null,
						0 === $i ? self::outside_note( $e ) : '',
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
	private static function return_columns(): array {
		return array_merge(
			[
				self::col( 'Mã yêu cầu trả hàng', 'text', 20 ),
				self::col( 'Mã đơn', 'text', 18 ),
				self::col( 'Ngày đã xuất HĐ', 'date', 14 ),
				self::col( 'Thời gian chấp nhận', 'datetime' ),
				self::col( 'Phạm vi', 'text', 28 ),
				self::col( 'Lý do', 'text', 30 ),
			],
			self::item_columns(),
			[
				self::col( 'Tiền hoàn theo dòng', 'money' ),
				self::col( 'Tiền hoàn của yêu cầu', 'money' ),
				self::col( 'Ghi chú', 'text', 40 ),
			]
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $events Events.
	 * @return array<int,array<int,mixed>>
	 */
	private static function return_rows( array $events, bool $with_buyer, bool $by_day ): array {
		$rows = [];
		foreach ( $events as $e ) {
			if ( Rules::REFUND !== $e['event'] ) {
				continue;
			}
			$d    = (array) $e['detail'];
			$note = self::outside_note( $e );
			foreach ( self::lines_or_blank( $d['lines'] ?? [] ) as $i => $line ) {
				$rows[] = array_merge(
					self::day_cell( $e, $by_day ),
					[
						$e['ref_sn'],
						$e['order_sn'],
						$e['invoice_date'] ?? ( $e['invoice_date_now'] ?? null ),
						$e['event_time'],
						Rules::scope_label( (string) ( $d['scope'] ?? '' ) ),
						self::return_reason( $d ),
					],
					self::item_cells( $line ),
					[
						$line['refund'] ?? null,
						0 === $i ? $e['amount'] : null,
						trim( ( 0 === $i ? $note : '' ) . ' ' . (string) ( $line['note'] ?? '' ) ),
					],
					self::buyer_cells( $e, $with_buyer )
				);
			}
		}
		return $rows;
	}

	/**
	 * Note for an event of an order the ledger had not invoiced when the day was closed.
	 *
	 * @param array<string,mixed> $e Event.
	 */
	private static function outside_note( array $e ): string {
		if ( empty( $e['detail']['outside_ledger'] ) ) {
			return '';
		}
		if ( ! empty( $e['invoice_date_now'] ) ) {
			return 'Lúc chốt, đơn đặt trước ngày bắt đầu sổ; sau khi lùi ngày bắt đầu sổ, đơn đã vào sổ với HĐ ngày ' . self::vn_date( (string) $e['invoice_date_now'] ) . '.';
		}
		return self::OUTSIDE_NOTE;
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
