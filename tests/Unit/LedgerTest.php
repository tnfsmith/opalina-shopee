<?php
/**
 * Runs the ledger's real SQL on SQLite: closing days, late payments, failed
 * delivery, cancellations of orders from before the ledger, returns, moving
 * the start date earlier, and the exports for the accountant.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Accounting\Activity;
use Opalina\ShopeeSync\Accounting\CloseWebhook;
use Opalina\ShopeeSync\Accounting\Exports;
use Opalina\ShopeeSync\Accounting\Ledger;
use Opalina\ShopeeSync\Accounting\Rules;
use Opalina\ShopeeSync\Accounting\Workbooks;
use Opalina\ShopeeSync\Db\OrderRepository;
use Opalina\ShopeeSync\Support\Lock;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;
use Opalina\ShopeeSync\Sync\StateStore;
use Opalina\ShopeeSync\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

final class LedgerTest extends TestCase {

	const SHOP = 1;

	/** @var SqliteWpdb */
	private $db;

	/** @var mixed */
	private $saved_wpdb;

	protected function setUp(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'Cần pdo_sqlite.' );
		}
		$this->saved_wpdb         = $GLOBALS['wpdb'] ?? null;
		$this->db                 = new SqliteWpdb();
		$GLOBALS['wpdb']          = $this->db;
		$GLOBALS['opl_test_options'] = [];
		$p                        = 'wp_opl_shopee_';
		$this->db->exec( "CREATE TABLE {$p}orders (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id INTEGER, order_sn TEXT, order_status TEXT, currency TEXT DEFAULT 'VND', total_amount INTEGER, cod INTEGER DEFAULT 0, payment_method TEXT DEFAULT '', create_time INTEGER, update_time INTEGER, pay_time INTEGER, pickup_done_time INTEGER, cancel_by TEXT DEFAULT '', cancel_reason TEXT DEFAULT '', buyer_cancel_reason TEXT DEFAULT '', buyer_username TEXT DEFAULT '', recipient_name TEXT DEFAULT '', recipient_phone TEXT DEFAULT '', recipient_full_address TEXT DEFAULT '', item_count INTEGER DEFAULT 0, escrow_dirty INTEGER DEFAULT 0, escrow_attempts INTEGER DEFAULT 0, escrow_failed_at INTEGER DEFAULT 0)" );
		$this->db->exec( "CREATE TABLE {$p}order_items (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id INTEGER, order_sn TEXT, line_no INTEGER, item_id INTEGER DEFAULT 0, model_id INTEGER DEFAULT 0, item_name TEXT, item_sku TEXT DEFAULT '', model_name TEXT DEFAULT '', model_sku TEXT DEFAULT '', sku TEXT DEFAULT '', quantity INTEGER, original_price INTEGER, discounted_price INTEGER, promotion_type TEXT DEFAULT '')" );
		$this->db->exec( "CREATE TABLE {$p}order_income (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id INTEGER, order_sn TEXT, buyer_total_amount INTEGER, raw TEXT, UNIQUE (shop_id, order_sn))" );
		$this->db->exec( "CREATE TABLE {$p}returns (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id INTEGER, return_sn TEXT, order_sn TEXT, status TEXT, reason TEXT DEFAULT '', text_reason TEXT DEFAULT '', refund_amount INTEGER, create_time INTEGER, update_time INTEGER, item_count INTEGER DEFAULT 0, buyer_username TEXT DEFAULT '', raw TEXT, detail_raw TEXT, detail_dirty INTEGER DEFAULT 0, detail_attempts INTEGER DEFAULT 0, detail_failed_at INTEGER DEFAULT 0, detail_synced_at INTEGER DEFAULT 0)" );
		$this->db->exec( "CREATE TABLE {$p}ledger (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id INTEGER, report_date TEXT, event TEXT, order_sn TEXT, ref_sn TEXT DEFAULT '', event_time INTEGER, amount INTEGER NULL, invoice_date TEXT NULL, detail TEXT, created_at INTEGER, UNIQUE (shop_id, event, order_sn, ref_sn))" );
		$this->db->exec( "CREATE TABLE {$p}closings (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id INTEGER, report_date TEXT, closed_at INTEGER, closed_by INTEGER, summary TEXT, UNIQUE (shop_id, report_date))" );
		$this->db->exec( "CREATE TABLE {$p}exports (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id INTEGER, export_no INTEGER DEFAULT 0, state TEXT DEFAULT 'reserved', channel TEXT DEFAULT '', actor_id INTEGER DEFAULT 0, actor_label TEXT DEFAULT '', request_id TEXT DEFAULT '', from_date TEXT, to_date TEXT, days TEXT, from_ts INTEGER DEFAULT 0, to_ts INTEGER DEFAULT 0, summary TEXT, file_name TEXT DEFAULT '', created_at INTEGER DEFAULT 0, exported_at INTEGER DEFAULT 0, voided_at INTEGER DEFAULT 0, voided_by INTEGER DEFAULT 0, void_reason TEXT DEFAULT '', UNIQUE (shop_id, request_id))" );
		$this->db->exec( "CREATE TABLE {$p}log (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at INTEGER, level TEXT, channel TEXT, message TEXT, context TEXT)" );

		// Đồng bộ đã chạy qua hiện tại, lịch sử đã tải xong.
		foreach ( [ 'orders', 'returns' ] as $job ) {
			$GLOBALS['opl_test_options'][ 'opl_shopee_state_live_1_' . $job . '_incremental' ] = [ 'last_to' => time() + 3600 ];
			$GLOBALS['opl_test_options'][ 'opl_shopee_state_live_1_' . $job . '_backfill' ]    = [ 'done' => true ];
		}
		$GLOBALS['opl_test_options'][ Ledger::START_OPTION ] = [ self::SHOP => '2026-12-01' ];
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb']             = $this->saved_wpdb;
		$GLOBALS['opl_test_options'] = [];
	}

	public function test_closing_days_end_to_end(): void {
		$ledger = new Ledger( self::SHOP, 'live', new StateStore(), new Lock(), new Logger() );

		// Ngày 10/12: A, C, F, G đã thanh toán; B chưa thanh toán; D (COD) hủy ngay trong ngày.
		$this->order( 'A', '2026-12-10 10:00', 'READY_TO_SHIP', [ 'pay_time' => self::ts( '2026-12-10 10:05' ), 'total_amount' => 52800000 ] );
		$this->item( 'A', 'SERUM-30', 2, 25000000, 19900000 );
		$this->item( 'A', 'KEM', 1, 15000000, 0 );
		$this->order( 'B', '2026-12-10 23:50', 'UNPAID', [ 'total_amount' => 9900000 ] );
		$this->item( 'B', 'SON', 1, 9900000, 0 );
		$this->order( 'C', '2026-12-10 09:00', 'SHIPPED', [ 'pay_time' => self::ts( '2026-12-10 09:01' ) ] );
		$this->item( 'C', 'SERUM-30', 1, 25000000, 19900000 );
		$this->order( 'D', '2026-12-10 11:00', 'CANCELLED', [ 'cod' => 1, 'update_time' => self::ts( '2026-12-10 12:00' ) ] );
		$this->item( 'D', 'KEM', 1, 15000000, 0 );
		$this->order( 'F', '2026-12-10 08:00', 'COMPLETED', [ 'pay_time' => self::ts( '2026-12-10 08:01' ) ] );
		$this->item( 'F', 'MASK', 3, 10000000, 0 );
		$this->order( 'G', '2026-12-10 08:30', 'COMPLETED', [ 'pay_time' => self::ts( '2026-12-10 08:31' ) ] );
		$this->item( 'G', 'TONER', 1, 20000000, 0 );

		$GLOBALS['opl_test_actions'] = [];
		$result                      = $ledger->close_until( '2026-12-10' );
		$this->assertSame( '', $result['blocked'], $result['reason'] );
		$this->assertCount( 10, $result['closed'] ); // 01/12 → 10/12.
		// Báo n8n một lần cho cả lượt chốt, sau khi nhả khóa.
		$this->assertSame( [ [ CloseWebhook::HOOK, [ $result['closed'], self::SHOP, '2026-12-10' ] ] ], $GLOBALS['opl_test_actions'] );
		$day10 = $ledger->events( '2026-12-10' );
		$this->assertSame( [ 'F', 'G', 'C', 'A' ], array_column( $day10, 'order_sn' ) );
		$this->assertSame( [ Rules::INVOICE ], array_values( array_unique( array_column( $day10, 'event' ) ) ) );
		$this->assertSame( 54800000, $day10[3]['amount'] );
		$this->assertCount( 2, $day10[3]['detail']['lines'] );

		// Ngày 11/12: B thanh toán sau nửa đêm; C giao thất bại; E (đặt trước ngày bắt đầu sổ) bị hủy.
		$this->update( 'B', [ 'order_status' => 'READY_TO_SHIP', 'pay_time' => self::ts( '2026-12-11 00:10' ), 'update_time' => self::ts( '2026-12-11 00:10' ) ] );
		$this->update( 'C', [ 'order_status' => 'CANCELLED', 'update_time' => self::ts( '2026-12-11 15:00' ), 'pickup_done_time' => self::ts( '2026-12-11 08:00' ), 'cancel_reason' => 'Failed Delivery', 'cancel_by' => 'system' ] );
		$this->order( 'E', '2026-11-20 10:00', 'CANCELLED', [ 'pay_time' => self::ts( '2026-11-20 10:01' ), 'update_time' => self::ts( '2026-12-11 16:00' ), 'cancel_by' => 'buyer', 'total_amount' => 30000000 ] );

		$this->assertSame( [ '2026-12-11' ], $ledger->close_until( '2026-12-11' )['closed'] );
		$day11 = self::by_order( $ledger->events( '2026-12-11' ) );
		$this->assertSame( Rules::INVOICE, $day11['B']['event'] );
		$this->assertSame( Rules::FAILED, $day11['C']['event'] );
		$this->assertSame( '2026-12-10', $day11['C']['invoice_date'] );
		$this->assertSame( 19900000, $day11['C']['amount'] );
		$this->assertSame( Rules::CANCEL, $day11['E']['event'] );
		$this->assertNull( $day11['E']['invoice_date'] );
		$this->assertTrue( $day11['E']['detail']['outside_ledger'] );
		$this->assertSame( 30000000, $day11['E']['amount'] );

		// Ngày 12/12: F trả 1/3 sản phẩm; G trả toàn bộ và Shopee chuyển đơn sang Đã hủy; H là đơn mới.
		$this->ret( 'R1', 'F', '2026-12-12 10:00', 10000000, 1 );
		$this->ret( 'R2', 'G', '2026-12-12 11:00', 20000000, 1 );
		$this->ret( 'R3', 'A', '2026-12-12 11:30', 19900000, 1, 'REQUESTED' );
		$this->update( 'G', [ 'order_status' => 'CANCELLED', 'update_time' => self::ts( '2026-12-12 12:00' ) ] );
		$this->order( 'H', '2026-12-12 10:00', 'READY_TO_SHIP', [ 'pay_time' => self::ts( '2026-12-12 10:01' ) ] );
		$this->item( 'H', 'KEM', 2, 15000000, 0 );

		$this->assertSame( [ '2026-12-12' ], $ledger->close_until( '2026-12-12' )['closed'] );
		$day12 = $ledger->events( '2026-12-12' );
		$this->assertSame( [ Rules::INVOICE, Rules::REFUND, Rules::REFUND ], array_column( $day12, 'event' ) );
		$this->assertSame( [ 'H', 'F', 'G' ], array_column( $day12, 'order_sn' ) );
		$this->assertSame( Rules::SCOPE_PARTIAL, $day12[1]['detail']['scope'] );
		$this->assertSame( '2026-12-10', $day12[1]['invoice_date'] );
		$this->assertSame( 'R1', $day12[1]['ref_sn'] );
		$this->assertSame( Rules::SCOPE_FULL, $day12[2]['detail']['scope'] );

		// Đóng lại lần nữa không sinh thêm dòng; đã chốt thì không dời ngày bắt đầu sổ về sau.
		$rows = (int) $this->db->get_var( 'SELECT COUNT(*) FROM wp_opl_shopee_ledger' );
		$this->assertSame( [], $ledger->close_until( '2026-12-12' )['closed'] );
		$this->assertSame( $rows, (int) $this->db->get_var( 'SELECT COUNT(*) FROM wp_opl_shopee_ledger' ) );
		$this->assertSame( '2026-12-12', $ledger->last_closed() );
		$this->assertSame( '2026-12-12', $ledger->closed_through() );
		try {
			$ledger->set_start_date( '2026-12-02' );
			$this->fail( 'Đã chốt sổ thì không dời ngày bắt đầu về sau.' );
		} catch ( SyncException $e ) {
			$this->assertStringContainsString( 'chỉ lùi', $e->getMessage() );
		}
		$this->assertSame( '2026-12-01', $ledger->start_date() );

		// Báo cáo ngày đã chốt kèm thông tin đơn, dựng được file Excel.
		$report = $ledger->day_report( '2026-12-11' );
		$this->assertSame( Ledger::STATUS_CLOSED, $report['status'] );
		$this->assertSame( 1, $report['summary'][ Rules::FAILED ]['count'] );
		$this->assertSame( 'CANCELLED', self::by_order( $report['events'] )['C']['order']['order_status'] );
		$this->assertNotSame( '', Workbooks::accounting( $report, 'Opalina', true )->build() );
		$days = $ledger->days( '2026-11-30', '2026-12-12' );
		$this->assertSame( Ledger::STATUS_BEFORE_START, $days[0]['status'] );
		$this->assertTrue( Ledger::has_activity( $days[12]['summary'] ) );
		$this->assertFalse( Ledger::has_activity( $days[1]['summary'] ) );

		// Báo cáo tổng hợp theo ngày phát sinh: G có trả hàng nên không tính thêm là đơn hủy.
		[ $from, $to ] = Time::day_range( '2026-12-10', '2026-12-12' );
		$daily         = ( new Activity( self::SHOP ) )->daily( $from, $to );
		$this->assertSame( [ '2026-12-10', '2026-12-11', '2026-12-12' ], array_column( $daily, 'date' ) );
		$this->assertSame( [ 6, 0, 1 ], array_map( 'intval', array_column( $daily, 'new_count' ) ) );
		$this->assertSame( [ 1, 1, 0 ], array_map( 'intval', array_column( $daily, 'cancel_count' ) ) );
		$this->assertSame( [ 0, 1, 0 ], array_map( 'intval', array_column( $daily, 'failed_count' ) ) );
		$this->assertSame( [ 0, 0, 2 ], array_map( 'intval', array_column( $daily, 'refund_count' ) ) );
	}

	public function test_day_waits_for_escrow_then_uses_shopee_prices(): void {
		$ledger = new Ledger( self::SHOP, 'live', new StateStore(), new Lock(), new Logger() );
		// Combo 2 sản phẩm: get_order_detail trả giá ưu đãi 0, escrow chưa về.
		$this->order( 'K', '2026-12-03 09:00', 'READY_TO_SHIP', [ 'pay_time' => self::ts( '2026-12-03 09:01' ), 'total_amount' => 35000000, 'escrow_dirty' => 1 ] );
		$this->item( 'K', 'KEM', 1, 20000000, 0 );
		$this->item( 'K', 'SON', 1, 20000000, 0 );
		$result = $ledger->close_until( '2026-12-05' );
		$this->assertSame( [ '2026-12-01', '2026-12-02' ], $result['closed'] );
		$this->assertSame( '2026-12-03', $result['blocked'] );
		$this->assertStringContainsString( 'escrow', $result['reason'] );

		$this->db->insert(
			'wp_opl_shopee_order_income',
			[
				'shop_id'            => self::SHOP,
				'order_sn'           => 'K',
				'buyer_total_amount' => 35000000,
				'raw'                => (string) json_encode(
					[
						'order_sn'     => 'K',
						'order_income' => [
							'buyer_total_amount' => 350000,
							'items'              => [
								[
									'item_name'                    => 'Kem',
									'item_sku'                     => 'KEM',
									'model_sku'                    => 'KEM-50',
									'quantity_purchased'           => 1,
									'original_price'               => 200000,
									'discounted_price'             => 180000,
									'discount_from_voucher_seller' => 10000,
								],
								[
									'item_name'          => 'Son',
									'item_sku'           => 'SON',
									'quantity_purchased' => 1,
									'original_price'     => 200000,
									'discounted_price'   => 180000,
								],
							],
						],
					]
				),
			]
		);
		$result = $ledger->close_until( '2026-12-05' );
		$this->assertSame( [ '2026-12-03', '2026-12-04', '2026-12-05' ], $result['closed'] );
		$day3 = $ledger->day_report( '2026-12-03' );
		$this->assertSame( 36000000, $day3['summary'][ Rules::INVOICE ]['amount'] );
		$event = $day3['events'][0];
		$this->assertSame( 'escrow', $event['detail']['source'] );
		$this->assertSame( 35000000, $event['detail']['buyer_total'] );
		$this->assertSame( [ 'KEM-50', 18000000, 1000000 ], [ $event['detail']['lines'][0]['sku'], $event['detail']['lines'][0]['price'], $event['detail']['lines'][0]['voucher_seller'] ] );

		// Hết lượt thử escrow thì ngày không chờ nữa: dòng combo theo giá gốc, có ghi chú.
		$this->order( 'L', '2026-12-06 09:00', 'READY_TO_SHIP', [ 'pay_time' => self::ts( '2026-12-06 09:01' ), 'escrow_dirty' => 1, 'escrow_attempts' => 5 ] );
		$this->item( 'L', 'KEM', 1, 20000000, 0 );
		$this->assertSame( [ '2026-12-06' ], $ledger->close_until( '2026-12-06' )['closed'] );
		$line = $ledger->day_report( '2026-12-06' )['events'][0]['detail']['lines'][0];
		$this->assertSame( [ 'order', 20000000, Rules::BUNDLE_NOTE ], [ $line['source'], $line['price'], $line['note'] ] );
	}

	/**
	 * Issue #7: escrow attempts count by time, not by calls. Ten passing errors in half an hour (rate limit, 5xx) are
	 * one attempt, so the day keeps waiting for Shopee's prices; a lasting error (missing permission) still lets the
	 * day close on get_order_detail after about four hours.
	 */
	public function test_escrow_attempts_count_by_time(): void {
		$ledger = new Ledger( self::SHOP, 'live', new StateStore(), new Lock(), new Logger() );
		$repo   = new OrderRepository( new Logger() );
		$this->order( 'W', '2026-12-03 09:00', 'READY_TO_SHIP', [ 'pay_time' => self::ts( '2026-12-03 09:01' ), 'escrow_dirty' => 1 ] );
		$this->item( 'W', 'KEM', 1, 20000000, 0 );
		$t0 = self::ts( '2026-12-04 00:05' );

		for ( $i = 0; $i < 10; $i++ ) {
			$repo->escrow_failed( [ 'W' ], self::SHOP, false, $t0 + $i * 180 );
		}
		$repo->escrow_failed( [ 'W' ], self::SHOP, true, $t0 + 1800 );
		$this->assertSame( 1, $this->attempts( 'W' ) );
		$result = $ledger->close_until( '2026-12-03' );
		$this->assertSame( '2026-12-03', $result['blocked'] );
		$this->assertStringContainsString( 'escrow', $result['reason'] );

		// Lỗi bền: một lượt mỗi giờ. Đủ 5 lượt (khoảng 4 giờ) thì ngày chốt theo get_order_detail.
		foreach ( [ 3600, 3600 + 1800, 7200, 10800 ] as $after ) {
			$repo->escrow_failed( [ 'W' ], self::SHOP, true, $t0 + $after );
		}
		$this->assertSame( 4, $this->attempts( 'W' ) );
		$this->assertSame( '2026-12-03', $ledger->close_until( '2026-12-03' )['blocked'] );
		$repo->escrow_failed( [ 'W' ], self::SHOP, true, $t0 + 14400 );
		$this->assertSame( 5, $this->attempts( 'W' ) );
		$this->assertSame( [ '2026-12-03' ], $ledger->close_until( '2026-12-03' )['closed'] );
		$this->assertSame( 'order', $ledger->day_report( '2026-12-03' )['events'][0]['detail']['source'] );

		// Lỗi tạm thời: một lượt mỗi 6 giờ.
		$this->order( 'V', '2026-12-04 09:00', 'READY_TO_SHIP', [ 'pay_time' => self::ts( '2026-12-04 09:01' ), 'escrow_dirty' => 1 ] );
		$t1 = self::ts( '2026-12-05 00:05' );
		$repo->escrow_failed( [ 'V' ], self::SHOP, false, $t1 );
		$repo->escrow_failed( [ 'V' ], self::SHOP, false, $t1 + 3 * 3600 );
		$this->assertSame( 1, $this->attempts( 'V' ) );
		$repo->escrow_failed( [ 'V' ], self::SHOP, false, $t1 + 6 * 3600 );
		$this->assertSame( 2, $this->attempts( 'V' ) );
	}

	/**
	 * The escrow queue takes orders never failed first (newest first), then those that failed longest ago, and skips
	 * the orders already tried in the same run.
	 */
	public function test_escrow_queue_order(): void {
		$repo = new OrderRepository( new Logger() );
		$this->order( 'X1', '2026-12-05 08:00', 'READY_TO_SHIP', [ 'pay_time' => self::ts( '2026-12-05 08:01' ), 'escrow_dirty' => 1, 'escrow_attempts' => 2, 'escrow_failed_at' => self::ts( '2026-12-05 12:00' ) ] );
		$this->order( 'X2', '2026-12-05 09:00', 'READY_TO_SHIP', [ 'pay_time' => self::ts( '2026-12-05 09:01' ), 'escrow_dirty' => 1, 'escrow_attempts' => 1, 'escrow_failed_at' => self::ts( '2026-12-05 10:00' ) ] );
		$this->order( 'X3', '2026-12-05 07:00', 'READY_TO_SHIP', [ 'pay_time' => self::ts( '2026-12-05 07:01' ), 'escrow_dirty' => 1 ] );
		$this->order( 'X4', '2026-12-05 11:00', 'READY_TO_SHIP', [ 'pay_time' => self::ts( '2026-12-05 11:01' ), 'escrow_dirty' => 1 ] );
		$this->order( 'X5', '2026-12-05 06:00', 'READY_TO_SHIP', [ 'pay_time' => self::ts( '2026-12-05 06:01' ), 'escrow_dirty' => 1, 'escrow_attempts' => 5, 'escrow_failed_at' => self::ts( '2026-12-05 09:00' ) ] );
		$this->order( 'X6', '2026-12-05 12:00', 'UNPAID', [ 'escrow_dirty' => 1 ] );

		$this->assertSame( [ 'X4', 'X3', 'X2', 'X1' ], $repo->escrow_queue( self::SHOP, 20 ) );
		$this->assertSame( [ 'X4', 'X3' ], $repo->escrow_queue( self::SHOP, 2 ) );
		$this->assertSame( [ 'X2', 'X1' ], $repo->escrow_queue( self::SHOP, 20, [ 'X4', 'X3' ] ) );
	}

	/**
	 * The Excel files of a realistic book: escrow prices with vouchers and Shopee Xu, a bundle deal, a COD order
	 * whose escrow never came, a failed delivery and a partial return. Every part of each file must be well-formed
	 * and no cell may fall outside its table. With OPL_XLSX_SAMPLES set (CI), the files are written there so they
	 * can be opened in Excel.
	 */
	public function test_sample_workbooks(): void {
		if ( ! class_exists( \ZipArchive::class ) || ! class_exists( \DOMDocument::class ) ) {
			$this->markTestSkipped( 'Cần ZipArchive và DOM.' );
		}
		$ledger = new Ledger( self::SHOP, 'live', new StateStore(), new Lock(), new Logger() );

		$this->order( 'A1', '2026-12-10 09:00', 'READY_TO_SHIP', [ 'pay_time' => self::ts( '2026-12-10 09:02' ), 'payment_method' => 'ShopeePay', 'total_amount' => 37800000, 'recipient_name' => 'N***n A', 'recipient_phone' => '******89' ] );
		$this->item(
			'A1',
			'SERUM-30',
			2,
			25000000,
			19900000,
			[
				'item_id'    => 101,
				'model_id'   => 201,
				'item_sku'   => 'SERUM',
				'model_sku'  => 'SERUM-30',
				'model_name' => '30ml',
			]
		);
		$this->escrow(
			'A1',
			[
				'buyer_total_amount'  => 378000.0,
				'coins'               => 5000.0,
				'seller_voucher_code' => [ 'TESTSHOP10' ],
				'items'               => [
					[
						'item_id'                      => 101,
						'model_id'                     => 201,
						'item_name'                    => 'Serum dưỡng ẩm',
						'item_sku'                     => 'SERUM',
						'model_name'                   => '30ml',
						'model_sku'                    => 'SERUM-30',
						'activity_type'                => '',
						'quantity_purchased'           => 2,
						'original_price'               => 500000.0,
						'selling_price'                => 398000.0,
						'discounted_price'             => 398000.0,
						'discount_from_voucher_seller' => 20000.0,
						'discount_from_voucher_shopee' => 10000.0,
						'discount_from_coin'           => 5000.0,
					],
				],
			]
		);
		$this->order( 'A2', '2026-12-10 10:00', 'SHIPPED', [ 'pay_time' => self::ts( '2026-12-10 10:01' ), 'payment_method' => 'Thẻ tín dụng', 'total_amount' => 29450000 ] );
		$this->item( 'A2', 'SON', 1, 20000000, 0 );
		$this->item( 'A2', 'KEM', 1, 15000000, 0 );
		$this->escrow(
			'A2',
			[
				'buyer_total_amount' => 294500,
				'coins'              => 3000,
				'items'              => [
					[
						'item_name'          => 'Son lì',
						'item_sku'           => 'SON',
						'activity_type'      => 'bundle_deal',
						'quantity_purchased' => 1,
						'original_price'     => 200000,
						'selling_price'      => 200000,
						'discounted_price'   => 170000,
						'discount_from_coin' => 0,
					],
					[
						'item_name'          => 'Kem "chống nắng" <SPF50>',
						'item_sku'           => 'KEM',
						'activity_type'      => 'bundle_deal',
						'quantity_purchased' => 1,
						'original_price'     => 150000,
						'selling_price'      => 150000,
						'discounted_price'   => 127500,
						'discount_from_coin' => 0,
					],
				],
			]
		);
		$this->order( 'A3', '2026-12-10 11:00', 'READY_TO_SHIP', [ 'cod' => 1, 'payment_method' => 'Thanh toán khi nhận hàng', 'total_amount' => 30000000, 'escrow_dirty' => 1, 'escrow_attempts' => 5 ] );
		$this->item( 'A3', 'MASK', 3, 10000000, 0 );

		$this->assertSame( '', $ledger->close_until( '2026-12-10' )['blocked'] );
		$this->ret(
			'R1',
			'A1',
			'2026-12-11 10:00',
			18900000,
			1,
			'ACCEPTED',
			[
				[
					'item_id'       => 101,
					'model_id'      => 201,
					'name'          => 'Serum dưỡng ẩm',
					'item_sku'      => 'SERUM',
					'variation_sku' => 'SERUM-30',
					'amount'        => 1,
					'item_price'    => 199000,
				],
			]
		);
		$this->update( 'A2', [ 'order_status' => 'CANCELLED', 'update_time' => self::ts( '2026-12-11 15:00' ), 'pickup_done_time' => self::ts( '2026-12-10 16:00' ), 'cancel_reason' => 'Failed Delivery', 'cancel_by' => 'system' ] );
		$this->assertSame( [ '2026-12-11' ], $ledger->close_until( '2026-12-11' )['closed'] );

		$exports = new Exports( $ledger, new Lock(), new Logger() );
		$export  = $exports->export_now( 'web', 1, 'Chủ shop' );
		$files   = [
			Workbooks::accounting_filename( '2026-12-10', false ) => Workbooks::accounting( $ledger->day_report( '2026-12-10' ), 'Opalina (#1)', true )->build(),
			Workbooks::accounting_filename( '2026-12-11', false ) => Workbooks::accounting( $ledger->day_report( '2026-12-11' ), 'Opalina (#1)', false )->build(),
			Workbooks::accounting_filename( '2026-12-12', true ) => Workbooks::accounting( $ledger->day_report( '2026-12-12' ), 'Opalina (#1)', false )->build(),
			Workbooks::summary_filename( '2026-12-10', '2026-12-11' ) => Workbooks::summary( new Activity( self::SHOP ), '2026-12-10', '2026-12-11', 'Opalina (#1)', true )->build(),
			Exports::filename( $export ) => Workbooks::export( $export, $exports->reports( $export ), $exports->previous( $export ), 'Opalina (#1)', true )->build(),
		];
		$parts = [];
		foreach ( $files as $name => $bytes ) {
			$parts[ $name ] = self::check_workbook( $name, $bytes );
		}

		// Trang "Xuất hóa đơn" ngày 10/12: tên cột theo báo cáo đơn hàng Seller Center, mỗi sản phẩm một dòng.
		$invoice = $parts['shopee-ke-toan-2026-12-10.xlsx'][1];
		$this->assertSame(
			array_merge(
				[ 'STT đơn', 'Mã đơn hàng', 'Ngày đặt hàng', 'Thời gian đơn hàng được thanh toán', 'Phương thức thanh toán' ],
				self::ITEMS,
				[ 'Mã giảm giá của Shopee', 'Shopee Xu', 'Tiền hàng của đơn', 'Tổng số tiền người mua thanh toán', 'Mã voucher của Shop', 'Nguồn số liệu', 'Ghi chú', 'Tên đăng nhập người mua', 'Người nhận', 'SĐT người nhận', 'Địa chỉ người nhận' ]
			),
			self::header( $invoice )
		);
		$this->assertSame( 4, self::data_rows( $invoice ) );
		$this->assertStringContainsString( 'TESTSHOP10', $invoice ); // order_income.seller_voucher_code.
		$this->assertStringContainsString( '<v>30000</v>', $invoice ); // Combo của Shop, Son: 200.000 − 170.000.
		$this->assertStringContainsString( '<v>22500</v>', $invoice ); // Combo của Shop, Kem: 150.000 − 127.500.
		$this->assertStringContainsString( '<v>250000</v>', $invoice ); // Giá gốc A1 = 500.000 / 2.
		$this->assertStringContainsString( '<v>199000</v>', $invoice ); // Giá ưu đãi A1 = 398.000 / 2.
		$this->assertStringContainsString( '<v>378000</v>', $invoice ); // buyer_total_amount A1.
		$this->assertStringContainsString( 'Shopee Xu cả đơn: 3.000 ₫', $invoice );
		$this->assertStringContainsString( 'get_order_detail (chưa có escrow)', $invoice );
		$this->assertStringContainsString( Rules::BUNDLE_NOTE, $invoice );
		$this->assertStringContainsString( 'Kem &quot;chống nắng&quot; &lt;SPF50&gt;', $invoice );
		$this->assertStringContainsString( '******89', $invoice );

		// Ngày 11/12: A2 giao thất bại (hủy HĐ 297.500), A1 trả 1/2 (HĐ điều chỉnh giảm 189.000).
		// Mỗi sản phẩm một dòng, kèm cột hàng hóa của hóa đơn đã xuất (SKU, phân loại, giá ưu đãi, voucher, combo).
		$day11 = $parts['shopee-ke-toan-2026-12-11.xlsx'];
		$this->assertSame( 2, self::data_rows( $day11[2] ) );
		$this->assertStringContainsString( '<v>297500</v>', $day11[2] );
		$this->assertStringContainsString( '<v>30000</v>', $day11[2] );
		$this->assertStringContainsString( 'Giao thất bại', $day11[2] );
		$this->assertSame( array_merge( [ 'Mã đơn', 'Loại', 'Ngày đã xuất HĐ', 'Thời gian đặt', 'Thời gian hủy', 'Hủy bởi', 'Lý do' ], self::ITEMS, [ 'Giá trị HĐ', 'Ghi chú' ] ), self::header( $day11[2] ) );
		$this->assertSame( 1, self::data_rows( $day11[3] ) );
		$this->assertStringContainsString( 'điều chỉnh giảm', $day11[3] );
		$this->assertSame( array_merge( [ 'Mã yêu cầu trả hàng', 'Mã đơn', 'Ngày đã xuất HĐ', 'Thời gian chấp nhận', 'Phạm vi', 'Lý do' ], self::ITEMS, [ 'Tiền hoàn theo dòng', 'Tiền hoàn của yêu cầu', 'Ghi chú' ] ), self::header( $day11[3] ) );
		$this->assertStringContainsString( '30ml', $day11[3] ); // Tên phân loại lấy từ dòng hóa đơn khớp item_id + model_id.
		$this->assertStringContainsString( '<v>10000</v>', $day11[3] ); // Mã giảm giá của Shop: 20.000 × 1/2.
		$this->assertStringNotContainsString( '******89', implode( '', $day11 ) );

		// Ngày chưa chốt: file tạm tính.
		$this->assertStringContainsString( 'TẠM TÍNH', $parts['shopee-ke-toan-2026-12-12-tam-tinh.xlsx'][0] );

		// Tổng hợp: đơn mới tính theo tiền người mua trả (total_amount): 378.000 + 294.500 + 300.000.
		$summary = $parts['shopee-tong-hop-2026-12-10_2026-12-11.xlsx'];
		$this->assertCount( 5, $summary );
		$this->assertStringContainsString( '<v>972500</v>', $summary[0] );
		$this->assertSame( array_merge( [ 'Mã đơn', 'Thời gian đặt', 'Thời gian thanh toán', 'Trạng thái hiện tại', 'Thanh toán' ], self::ITEMS, [ 'Người mua trả', 'Mã voucher của Shop', 'Nguồn số liệu', 'Tên đăng nhập người mua', 'Người nhận' ] ), self::header( $summary[2] ) );
		$this->assertSame( 4, self::data_rows( $summary[2] ) );
		$this->assertSame( 2, self::data_rows( $summary[3] ) );
		$this->assertSame( 1, self::data_rows( $summary[4] ) );
		$this->assertStringContainsString( '<v>22500</v>', $summary[3] );

		// Lần xuất cho kế toán: mọi ngày đã chốt từ ngày bắt đầu sổ, cột "Ngày sổ" ở đầu mỗi trang chi tiết.
		$this->assertSame( [ 1, '2026-12-01', '2026-12-11', 11 ], [ $export['no'], $export['from_date'], $export['to_date'], count( $export['days'] ) ] );
		$book = $parts[ Exports::filename( $export ) ];
		$this->assertCount( 5, $book );
		$this->assertStringContainsString( 'Lần xuất đầu tiên của sổ.', $book[0] );
		$this->assertSame( 12, self::data_rows( $book[0] ) ); // 11 ngày + dòng tổng.
		$this->assertSame( array_merge( [ 'Ngày sổ' ], array_slice( self::header( $invoice ), 0, 22 ) ), array_slice( self::header( $book[1] ), 0, 23 ) );
		$this->assertSame( 4, self::data_rows( $book[1] ) );
		$this->assertSame( 2, self::data_rows( $book[2] ) );
		$this->assertSame( 1, self::data_rows( $book[3] ) );

		$dir = (string) getenv( 'OPL_XLSX_SAMPLES' );
		if ( '' !== $dir && is_dir( $dir ) ) {
			foreach ( $files as $name => $bytes ) {
				file_put_contents( $dir . '/' . $name, $bytes );
			}
		}
	}

	/**
	 * "Hôm nay · tạm tính" and an open day: the next day to close is counted as closing it now would freeze it, so an
	 * older order paid late is in its provisional file. A later day, while an earlier one is open, shows its own day.
	 */
	public function test_provisional_next_day_counts_like_closing(): void {
		$ledger = new Ledger( self::SHOP, 'live', new StateStore(), new Lock(), new Logger() );
		$this->order( 'P', '2026-12-10 23:50', 'UNPAID', [ 'total_amount' => 9900000 ] );
		$this->item( 'P', 'SON', 1, 9900000, 9900000 );
		$this->assertSame( '', $ledger->close_until( '2026-12-10' )['blocked'] );
		$this->assertSame( [], $ledger->events( '2026-12-10' ) );

		$this->update( 'P', [ 'order_status' => 'READY_TO_SHIP', 'pay_time' => self::ts( '2026-12-11 00:10' ), 'update_time' => self::ts( '2026-12-11 00:10' ) ] );
		$this->order( 'Q', '2026-12-11 09:00', 'READY_TO_SHIP', [ 'pay_time' => self::ts( '2026-12-11 09:01' ) ] );
		$this->item( 'Q', 'KEM', 1, 15000000, 15000000 );
		$this->order( 'S', '2026-12-12 09:00', 'READY_TO_SHIP', [ 'pay_time' => self::ts( '2026-12-12 09:01' ) ] );
		$this->item( 'S', 'MASK', 1, 10000000, 10000000 );

		$next = $ledger->day_report( '2026-12-11' );
		$this->assertTrue( $next['provisional'] );
		$this->assertSame( [ 'P', 'Q' ], array_column( $next['events'], 'order_sn' ) );
		$this->assertSame( 24900000, $next['summary'][ Rules::INVOICE ]['amount'] );
		$this->assertSame( [ 'S' ], array_column( $ledger->day_report( '2026-12-12' )['events'], 'order_sn' ) );

		$this->assertSame( [ '2026-12-11' ], $ledger->close_until( '2026-12-11' )['closed'] );
		$this->assertSame( array_column( $next['events'], 'order_sn' ), array_column( $ledger->events( '2026-12-11' ), 'order_sn' ) );
		$this->assertSame( [ 'S' ], array_column( $ledger->day_report( '2026-12-12' )['events'], 'order_sn' ) );
	}

	public function test_synced_to(): void {
		$GLOBALS['opl_test_options']['opl_shopee_state_live_1_returns_incremental'] = [ 'last_to' => 1797140000 ];
		unset( $GLOBALS['opl_test_options']['opl_shopee_state_live_1_orders_incremental'] );
		$ledger = new Ledger( self::SHOP, 'live', new StateStore(), new Lock(), new Logger() );
		$this->assertSame(
			[
				'orders'  => null,
				'returns' => 1797140000,
			],
			$ledger->synced_to()
		);
	}

	public function test_day_waits_for_sync(): void {
		$GLOBALS['opl_test_options']['opl_shopee_state_live_1_returns_incremental'] = [ 'last_to' => self::ts( '2026-12-05 12:00' ) ];
		$ledger = new Ledger( self::SHOP, 'live', new StateStore(), new Lock(), new Logger() );
		$result = $ledger->close_until( '2026-12-10' );
		$this->assertSame( [ '2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04' ], $result['closed'] );
		$this->assertSame( '2026-12-05', $result['blocked'] );
		$this->assertStringContainsString( 'trả hàng', $result['reason'] );

		$paused = new Ledger( self::SHOP, '', new StateStore(), new Lock(), new Logger() );
		$this->assertTrue( $paused->auto_close() );
		$this->assertSame( '2026-12-04', $paused->last_closed() );
	}

	/**
	 * The start date moved earlier after days were closed: the older days are closed first, in order, the days already
	 * closed stay as they are, and an order whose cancellation was recorded "outside the ledger" gets its invoice on the
	 * day it was placed, with a note naming the day of the cancellation.
	 */
	public function test_moving_start_earlier_closes_old_days_first(): void {
		if ( ! class_exists( \ZipArchive::class ) || ! class_exists( \DOMDocument::class ) ) {
			$this->markTestSkipped( 'Cần ZipArchive và DOM.' );
		}
		$GLOBALS['opl_test_options'][ Ledger::START_OPTION ] = [ self::SHOP => '2026-12-05' ];

		$ledger = new Ledger( self::SHOP, 'live', new StateStore(), new Lock(), new Logger() );
		$this->order( 'M', '2026-12-02 09:00', 'COMPLETED', [ 'pay_time' => self::ts( '2026-12-02 09:01' ) ] );
		$this->item( 'M', 'KEM', 1, 15000000, 15000000 );
		$this->order( 'E', '2026-12-03 10:00', 'CANCELLED', [ 'pay_time' => self::ts( '2026-12-03 10:01' ), 'update_time' => self::ts( '2026-12-06 09:00' ), 'cancel_by' => 'buyer', 'total_amount' => 30000000 ] );
		$this->item( 'E', 'SON', 2, 15000000, 15000000 );
		$this->order( 'N', '2026-12-06 11:00', 'READY_TO_SHIP', [ 'pay_time' => self::ts( '2026-12-06 11:01' ) ] );
		$this->item( 'N', 'MASK', 1, 10000000, 10000000 );

		$this->assertSame( [ '2026-12-05', '2026-12-06' ], $ledger->close_until( '2026-12-06' )['closed'] );
		$this->assertTrue( self::by_order( $ledger->events( '2026-12-06' ) )['E']['detail']['outside_ledger'] );
		$this->assertSame( '2026-12-06', $ledger->closed_through() );
		$this->assertSame( Ledger::STATUS_BEFORE_START, $ledger->day_report( '2026-12-02' )['status'] );

		$ledger->set_start_date( '2026-12-01' );
		$this->assertSame( '2026-12-01', $ledger->next_to_close() );
		$this->assertNull( $ledger->closed_through() );
		$this->assertSame( Ledger::STATUS_OPEN, $ledger->day_report( '2026-12-02' )['status'] );

		// Ngày cũ chốt trước, rồi tới ngày mới chưa chốt (07/12); 05/12 và 06/12 giữ nguyên.
		$this->assertSame( [ '2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-07' ], $ledger->close_until( '2026-12-07' )['closed'] );
		$this->assertSame( '2026-12-07', $ledger->closed_through() );
		$this->assertSame( [ 'M' ], array_column( $ledger->events( '2026-12-02' ), 'order_sn' ) );
		$day3 = $ledger->events( '2026-12-03' );
		$this->assertSame(
			[ [ 'E', Rules::INVOICE, 30000000 ] ],
			array_map(
				static function ( array $e ): array {
					return [ $e['order_sn'], $e['event'], $e['amount'] ];
				},
				$day3
			)
		);
		$this->assertStringContainsString( '06/12/2026', $day3[0]['detail']['note'] );
		$day6 = self::by_order( $ledger->day_report( '2026-12-06' )['events'] );
		$this->assertNull( $day6['E']['invoice_date'] );
		$this->assertSame( '2026-12-03', $day6['E']['invoice_date_now'] );
		$this->assertSame( Rules::INVOICE, $day6['N']['event'] );

		$six   = $this->check_workbook( 'ngày 06/12', Workbooks::accounting( $ledger->day_report( '2026-12-06' ), 'Opalina', false )->build() );
		$three = $this->check_workbook( 'ngày 03/12', Workbooks::accounting( $ledger->day_report( '2026-12-03' ), 'Opalina', false )->build() );
		$this->assertStringContainsString( 'HĐ ngày 03/12/2026', $six[2] );
		$this->assertStringContainsString( 'phần hủy HĐ có trong sổ ngày 06/12/2026', $three[1] );
	}

	/**
	 * Issue #10: a day waits for get_return_detail of the returns it would take, then the return lines carry the
	 * invoice line's variation and the refund per line. After MAX_DETAIL_ATTEMPTS the return list is used.
	 */
	public function test_day_waits_for_return_detail(): void {
		$ledger = new Ledger( self::SHOP, 'live', new StateStore(), new Lock(), new Logger() );
		$this->order( 'F', '2026-12-02 08:00', 'COMPLETED', [ 'pay_time' => self::ts( '2026-12-02 08:01' ) ] );
		$this->item(
			'F',
			'MASK-L',
			3,
			10000000,
			10000000,
			[
				'item_id'    => 111,
				'model_id'   => 222,
				'item_sku'   => 'MASK',
				'model_sku'  => 'MASK-L',
				'model_name' => 'Hộp lớn',
			]
		);
		$this->ret( 'R9', 'F', '2026-12-03 10:00', 9500000, 1 );
		$this->ret( 'R8', 'F', '2026-12-04 10:00', 9500000, 1 );
		$this->db->update( 'wp_opl_shopee_returns', [ 'detail_dirty' => 1 ], [ 'return_sn' => 'R9' ] );
		$this->db->update(
			'wp_opl_shopee_returns',
			[
				'detail_dirty'    => 1,
				'detail_attempts' => 5,
			],
			[ 'return_sn' => 'R8' ]
		);

		$result = $ledger->close_until( '2026-12-04' );
		$this->assertSame( [ '2026-12-01', '2026-12-02' ], $result['closed'] );
		$this->assertSame( '2026-12-03', $result['blocked'] );
		$this->assertStringContainsString( 'chi tiết', $result['reason'] );

		$this->db->update(
			'wp_opl_shopee_returns',
			[
				'detail_dirty' => 0,
				'detail_raw'   => (string) json_encode(
					[
						'item' => [
							[
								'item_id'       => 111,
								'model_id'      => 222,
								'name'          => 'Mặt nạ',
								'item_sku'      => 'MASK',
								'variation_sku' => 'MASK-L',
								'amount'        => 1,
								'item_price'    => 100000,
								'refund_amount' => 95000,
							],
						],
					]
				),
			],
			[ 'return_sn' => 'R9' ]
		);
		$this->assertSame( [ '2026-12-03', '2026-12-04' ], $ledger->close_until( '2026-12-04' )['closed'] );
		$r9 = $ledger->events( '2026-12-03' )[0];
		$this->assertSame( Rules::SCOPE_PARTIAL, $r9['detail']['scope'] );
		$line = $r9['detail']['lines'][0];
		$this->assertSame( [ 'MASK', 'MASK-L', 'Hộp lớn', 1, 10000000, 9500000, 'return_detail' ], [ $line['item_sku'], $line['model_sku'], $line['model'], $line['qty'], $line['price'], $line['refund'], $line['source'] ] );
		// R8 hết lượt chờ chi tiết: theo get_return_list.
		$this->assertSame( 'return_list', $ledger->events( '2026-12-04' )[0]['detail']['lines'][0]['source'] );
	}

	/**
	 * Exports for the accountant: each export takes the earliest closed days not exported yet; the bot reserves, sends,
	 * commits (or releases); a retry with the same request id never makes a second export; a late commit is taken while
	 * nobody else holds the days; voiding the latest export puts its days back; days added by moving the start date
	 * earlier form their own export.
	 */
	public function test_exports_follow_the_closed_days(): void {
		if ( ! class_exists( \ZipArchive::class ) || ! class_exists( \DOMDocument::class ) ) {
			$this->markTestSkipped( 'Cần ZipArchive và DOM.' );
		}
		$ledger  = new Ledger( self::SHOP, 'live', new StateStore(), new Lock(), new Logger() );
		$exports = new Exports( $ledger, new Lock(), new Logger() );
		$this->order( 'A', '2026-12-02 09:00', 'READY_TO_SHIP', [ 'pay_time' => self::ts( '2026-12-02 09:01' ) ] );
		$this->item( 'A', 'KEM', 1, 15000000, 15000000 );
		$this->assertSame( [], $exports->pending() );
		$this->assert_export_error(
			'Không còn ngày',
			static function () use ( $exports ) {
				$exports->reserve( 'bot', 0, 'Bot Telegram', 'req-00000001' );
			}
		);
		$this->assert_export_error(
			'không hợp lệ',
			static function () use ( $exports ) {
				$exports->reserve( 'bot', 0, 'Bot Telegram', 'x' );
			}
		);

		$ledger->close_until( '2026-12-05' );
		$this->assertSame(
			[
				[
					'from' => '2026-12-01',
					'to'   => '2026-12-05',
					'days' => 5,
				],
			],
			$exports->runs()
		);

		// Bot giữ chỗ; gọi lại cùng mã yêu cầu thì nhận đúng lần đó, lần khác phải chờ.
		$first = $exports->reserve( 'bot', 0, 'Bot Telegram', 'req-00000001' );
		$this->assertSame( [ 1, Exports::STATE_RESERVED, '2026-12-01', '2026-12-05', 5 ], [ $first['no'], $first['state'], $first['from_date'], $first['to_date'], count( $first['days'] ) ] );
		$this->assertSame( [ self::ts( '2026-12-01 00:00:00' ), self::ts( '2026-12-05 23:59:59' ) ], [ $first['from_ts'], $first['to_ts'] ] );
		$this->assertSame( 1, $first['summary'][ Rules::INVOICE ]['count'] );
		$this->assertSame( 'shopee-ke-toan-lan-001_2026-12-01_2026-12-05.xlsx', $first['file_name'] );
		$this->assertSame( $first['id'], $exports->reserve( 'bot', 0, 'Bot Telegram', 'req-00000001' )['id'] );
		$this->assertSame( $first['id'], $exports->active()['id'] );
		$this->assert_export_error(
			'chờ xác nhận',
			static function () use ( $exports ) {
				$exports->reserve( 'web', 7, 'Chủ shop', 'req-00000002' );
			}
		);
		$this->assert_export_error(
			'Không tìm thấy',
			static function () use ( $exports, $first ) {
				$exports->commit( $first['id'], 'req-00000009' );
			}
		);

		// Xác nhận hai lần vẫn là một lần xuất; đã gửi thì không bỏ được.
		$done = $exports->commit( $first['id'], 'req-00000001' );
		$this->assertSame( Exports::STATE_DONE, $done['state'] );
		$this->assertSame( $done['exported_at'], $exports->commit( $first['id'], 'req-00000001' )['exported_at'] );
		$this->assert_export_error(
			'không bỏ được',
			static function () use ( $exports, $first ) {
				$exports->release( $first['id'], 'req-00000001' );
			}
		);
		$this->assertSame( [], $exports->pending() );
		$this->assertSame( 1, $exports->last()['no'] );
		$this->assertNull( $exports->active() );

		// Bot gửi lỗi: bỏ chỗ, các ngày vẫn chờ xuất, số thứ tự dùng lại.
		$ledger->close_until( '2026-12-07' );
		$second = $exports->reserve( 'bot', 0, 'Bot Telegram', 'req-00000003' );
		$this->assertSame( [ 2, '2026-12-06', '2026-12-07' ], [ $second['no'], $second['from_date'], $second['to_date'] ] );
		$this->assertSame( Exports::STATE_RELEASED, $exports->release( $second['id'], 'req-00000003', 'Telegram lỗi' )['state'] );
		$this->assert_export_error(
			'đã bị bỏ',
			static function () use ( $exports, $second ) {
				$exports->commit( $second['id'], 'req-00000003' );
			}
		);
		$this->assertSame( [ '2026-12-06', '2026-12-07' ], $exports->pending() );
		$web = $exports->export_now( 'web', 7, 'Chủ shop' );
		$this->assertSame( [ 2, Exports::STATE_DONE, 'web', 'Website' ], [ $web['no'], $web['state'], $web['channel'], $web['channel_label'] ] );
		$this->assertSame( 1, $exports->previous( $web )['no'] );

		// Hủy lần gần nhất (phải có lý do): các ngày chờ xuất lại, số thứ tự không dùng lại.
		$this->assert_export_error(
			'lý do',
			static function () use ( $exports ) {
				$exports->void_last( 7, ' ' );
			}
		);
		$this->assertSame( Exports::STATE_VOID, $exports->void_last( 7, 'Gửi nhầm' )['state'] );
		$this->assertSame( [ '2026-12-06', '2026-12-07' ], $exports->pending() );
		$this->assertSame( 1, $exports->last()['no'] );

		// Chỗ giữ quá 15 phút tự bỏ; bot gửi xong muộn vẫn được nhận khi chưa ai giữ các ngày này.
		$late = $exports->reserve( 'bot', 0, 'Bot Telegram', 'req-00000004' );
		$this->assertSame( 3, $late['no'] );
		$this->db->exec( 'UPDATE wp_opl_shopee_exports SET created_at = created_at - 1000 WHERE id = ' . (int) $late['id'] );
		$this->assertNull( $exports->active() );
		$this->assertSame( Exports::STATE_DONE, $exports->commit( $late['id'], 'req-00000004' )['state'] );
		$this->assertSame( [], $exports->pending() );

		// Quá hạn và đã có lần khác giữ các ngày: không nhận nữa.
		$ledger->close_until( '2026-12-08' );
		$stale = $exports->reserve( 'bot', 0, 'Bot Telegram', 'req-00000005' );
		$this->db->exec( 'UPDATE wp_opl_shopee_exports SET created_at = created_at - 1000 WHERE id = ' . (int) $stale['id'] );
		$other = $exports->export_now( 'manual', 7, 'Chủ shop' );
		$this->assertSame( [ 4, '2026-12-08', 'manual' ], [ $other['no'], $other['from_date'], $other['channel'] ] );
		$this->assert_export_error(
			'Hãy xuất lại',
			static function () use ( $exports, $stale ) {
				$exports->commit( $stale['id'], 'req-00000005' );
			}
		);

		// Lùi ngày bắt đầu sổ: các ngày cũ thành một đợt riêng, xuất trước; "until" giới hạn ngày cuối.
		$ledger->set_start_date( '2026-11-28' );
		$ledger->close_until( '2026-12-09' );
		$this->assertSame( [ '2026-11-28', '2026-11-29', '2026-11-30', '2026-12-09' ], $exports->pending() );
		$this->assertCount( 2, $exports->runs() );
		$this->assertSame( [ '2026-11-28', '2026-11-29' ], $exports->next_days( '2026-11-29' ) );
		$old = $exports->export_now( 'web', 7, 'Chủ shop' );
		$this->assertSame( [ 5, '2026-11-28', '2026-11-30' ], [ $old['no'], $old['from_date'], $old['to_date'] ] );
		$this->assertSame( [ '2026-12-09' ], $exports->pending() );
		$this->assertSame( [ 5, 4, 3, 2, 1 ], array_column( $exports->history(), 'no' ) );
		$status = $exports->status();
		$this->assertSame( [ 1, '2026-12-09', '2026-12-09' ], [ $status['pending']['count'], $status['pending']['next']['from'], $status['pending']['next']['to'] ] );

		$book = $this->check_workbook( 'lần 5', Workbooks::export( $old, $exports->reports( $old ), $exports->previous( $old ), 'Opalina', false )->build() );
		$this->assertStringContainsString( 'các ngày cũ hơn', $book[0] );
		$copy = $this->check_workbook( 'lần 1', Workbooks::export( $done, $exports->reports( $done ), null, 'Opalina', false, true )->build() );
		$this->assertStringContainsString( 'bản tải lại', $copy[0] );
	}

	/* ------------------------------------------------------------------ */

	/** Cột hàng hóa chung của các trang gửi kế toán. */
	const ITEMS = [ 'SKU sản phẩm', 'Tên sản phẩm', 'SKU phân loại hàng', 'Tên phân loại hàng', 'Giá gốc', 'Giá ưu đãi', 'Số lượng', 'Tổng giá bán (sản phẩm)', 'Mã giảm giá của Shop', 'Giảm giá từ Combo của Shop' ];

	public function test_returns_of_cancelled_orders_and_history_shopee_refused(): void {
		$ledger = new Ledger( self::SHOP, 'live', new StateStore(), new Lock(), new Logger() );

		// Yêu cầu trả hàng chờ chi tiết giữ ngày lại...
		$this->order( 'H', '2026-12-01 08:00', 'CANCELLED' );
		$this->ret( 'R7', 'H', '2026-12-02 10:00', 9500000, 1 );
		$this->db->update( 'wp_opl_shopee_returns', [ 'detail_dirty' => 1 ], [ 'return_sn' => 'R7' ] );
		$this->assertStringContainsString( 'chi tiết', $ledger->readiness( '2026-12-02' ) );
		// ...trừ khi sổ đã có đơn đó bị hủy: yêu cầu trả hàng của đơn hủy không bao giờ vào sổ (như refunds()).
		$this->db->insert(
			'wp_opl_shopee_ledger',
			[
				'shop_id'      => self::SHOP,
				'report_date'  => '2026-12-01',
				'event'        => Rules::CANCEL,
				'order_sn'     => 'H',
				'ref_sn'       => '',
				'event_time'   => self::ts( '2026-12-01 09:00' ),
				'amount'       => 0,
				'invoice_date' => '2026-12-01',
				'detail'       => '{}',
				'created_at'   => time(),
			]
		);
		$this->assertStringNotContainsString( 'chi tiết', $ledger->readiness( '2026-12-02' ) );

		// Shopee từ chối lịch sử đơn hàng tới hết 30/11: sổ không bắt đầu sớm hơn 01/12 được, và lý do dừng được báo.
		$GLOBALS['opl_test_options']['opl_shopee_state_live_1_orders_backfill'] = [
			'done'        => true,
			'rejected_to' => self::ts( '2026-12-01 00:00' ) - 1,
			'stop_reason' => 'Shopee không trả dữ liệu trước 30/11/2026.',
		];
		$this->assertSame( [ 'Đơn hàng: Shopee không trả dữ liệu trước 30/11/2026.' ], $ledger->history_stops() );
		$this->assertSame( self::ts( '2026-12-01 00:00' ) - 1, $ledger->history_floor()['to'] ?? null );
		$this->assert_export_error(
			'Shopee không trả đủ lịch sử đơn hàng đến ngày 30/11/2026, nên sổ chỉ bắt đầu được từ ngày 01/12/2026',
			static function () use ( $ledger ) {
				$ledger->set_start_date( '2026-11-30' );
			}
		);
		$ledger->set_start_date( '2026-12-01' );
		$this->assertSame( '2026-12-01', $ledger->start_date() );

		// Khoảng bị bỏ kết thúc giữa ngày: chính ngày đó cũng thiếu đơn.
		$GLOBALS['opl_test_options']['opl_shopee_state_live_1_orders_backfill']['rejected_to'] = self::ts( '2026-12-01 14:00' );
		$this->assert_export_error(
			'nên sổ chỉ bắt đầu được từ ngày 02/12/2026',
			static function () use ( $ledger ) {
				$ledger->set_start_date( '2026-12-01' );
			}
		);
		$ledger->set_start_date( '2026-12-02' );
		$this->assertSame( '2026-12-02', $ledger->start_date() );
	}

	private function assert_export_error( string $text, callable $call ): void {
		try {
			$call();
			$this->fail( 'Phải báo lỗi: ' . $text );
		} catch ( SyncException $e ) {
			$this->assertStringContainsString( $text, $e->getMessage() );
		}
	}

	private static function ts( string $local ): int {
		return ( new \DateTimeImmutable( $local, new \DateTimeZone( 'Asia/Ho_Chi_Minh' ) ) )->getTimestamp();
	}

	/**
	 * @param array<string,mixed> $over Column overrides.
	 */
	private function order( string $sn, string $created, string $status, array $over = [] ): void {
		$this->db->insert(
			'wp_opl_shopee_orders',
			array_merge(
				[
					'shop_id'          => self::SHOP,
					'order_sn'         => $sn,
					'order_status'     => $status,
					'create_time'      => self::ts( $created ),
					'update_time'      => self::ts( $created ),
					'pay_time'         => 0,
					'pickup_done_time' => 0,
					'buyer_username'   => 'buyer_' . strtolower( $sn ),
				],
				$over
			)
		);
	}

	private function attempts( string $sn ): int {
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT escrow_attempts FROM wp_opl_shopee_orders WHERE order_sn = %s', $sn ) );
	}

	/**
	 * @param array<string,mixed> $set Columns.
	 */
	private function update( string $sn, array $set ): void {
		$this->db->update( 'wp_opl_shopee_orders', $set, [ 'order_sn' => $sn ] );
	}

	/**
	 * @param array<string,mixed> $over Column overrides (item_id, model_id, item_sku, model_sku, model_name…).
	 */
	private function item( string $sn, string $sku, int $qty, int $original, int $discounted, array $over = [] ): void {
		$line = 1 + (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM wp_opl_shopee_order_items WHERE order_sn = %s', $sn ) );
		$this->db->insert(
			'wp_opl_shopee_order_items',
			array_merge(
				[
					'shop_id'          => self::SHOP,
					'order_sn'         => $sn,
					'line_no'          => $line,
					'item_name'        => $sku,
					'sku'              => $sku,
					'quantity'         => $qty,
					'original_price'   => $original,
					'discounted_price' => $discounted,
				],
				$over
			)
		);
		$this->db->exec( "UPDATE wp_opl_shopee_orders SET item_count = item_count + {$qty} WHERE order_sn = '{$sn}'" );
	}

	/**
	 * @param array<int,array<string,mixed>>|null $items get_return_list item[] (default: one line of the order).
	 */
	private function ret( string $return_sn, string $sn, string $when, int $refund, int $qty, string $status = 'ACCEPTED', ?array $items = null ): void {
		$this->db->insert(
			'wp_opl_shopee_returns',
			[
				'shop_id'       => self::SHOP,
				'return_sn'     => $return_sn,
				'order_sn'      => $sn,
				'status'        => $status,
				'reason'        => 'DAMAGED',
				'refund_amount' => $refund,
				'create_time'   => self::ts( $when ) - 86400,
				'update_time'   => self::ts( $when ),
				'item_count'    => $qty,
				'raw'           => (string) json_encode(
					[
						'item' => $items ?? [
							[
								'item_sku'   => $sn . '-SKU',
								'name'       => 'Hàng ' . $sn,
								'amount'     => $qty,
								'item_price' => $refund / 100 / $qty,
							],
						],
					]
				),
			]
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $events Events.
	 * @return array<string,array<string,mixed>>
	 */
	private static function by_order( array $events ): array {
		$out = [];
		foreach ( $events as $e ) {
			$out[ $e['order_sn'] ] = $e;
		}
		return $out;
	}

	/**
	 * Store an order's get_escrow_detail as EscrowMapper does (raw JSON, buyer total in minor units).
	 *
	 * @param array<string,mixed> $income order_income.
	 */
	private function escrow( string $sn, array $income ): void {
		$this->db->insert(
			'wp_opl_shopee_order_income',
			[
				'shop_id'            => self::SHOP,
				'order_sn'           => $sn,
				'buyer_total_amount' => (int) round( (float) $income['buyer_total_amount'] * 100 ),
				'raw'                => (string) json_encode(
					[
						'order_sn'     => $sn,
						'order_income' => $income,
					]
				),
			]
		);
	}

	/**
	 * Open an .xlsx, check that every part is well-formed XML and that no cell lies right of its sheet's header.
	 *
	 * @return array<int,string> Sheet XML in order.
	 */
	private function check_workbook( string $name, string $bytes ): array {
		$file = (string) tempnam( sys_get_temp_dir(), 'xlsx' );
		file_put_contents( $file, $bytes );
		$zip = new \ZipArchive();
		$this->assertTrue( true === $zip->open( $file ), $name );
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$dom = new \DOMDocument();
			$this->assertTrue( $dom->loadXML( (string) $zip->getFromIndex( $i ) ), $name . ': ' . $zip->getNameIndex( $i ) );
		}
		$sheets = [];
		for ( $n = 1; false !== $zip->locateName( 'xl/worksheets/sheet' . $n . '.xml' ); $n++ ) {
			$sheets[] = (string) $zip->getFromName( 'xl/worksheets/sheet' . $n . '.xml' );
		}
		$this->assertSame( count( $sheets ), substr_count( (string) $zip->getFromName( 'xl/workbook.xml' ), '<sheet ' ), $name );
		$zip->close();
		unlink( $file );
		foreach ( $sheets as $k => $xml ) {
			$rows  = self::rows( $xml );
			$head  = self::header_index( $rows );
			$width = $head < 0 ? 2 : count( $rows[ $head ] );
			foreach ( $rows as $cells ) {
				foreach ( $cells as $cell ) {
					$this->assertLessThanOrEqual( $width, self::col_index( $cell['r'] ), $name . ', trang ' . ( $k + 1 ) . ', ô ' . $cell['r'] );
				}
			}
		}
		return $sheets;
	}

	/**
	 * @return array<int,array<int,array{r:string,s:string,text:string}>>
	 */
	private static function rows( string $xml ): array {
		$dom = new \DOMDocument();
		$dom->loadXML( $xml );
		$out = [];
		foreach ( $dom->getElementsByTagName( 'row' ) as $row ) {
			$cells = [];
			foreach ( $row->getElementsByTagName( 'c' ) as $c ) {
				$cells[] = [
					'r'    => $c->getAttribute( 'r' ),
					's'    => $c->getAttribute( 's' ),
					'text' => $c->textContent,
				];
			}
			$out[] = $cells;
		}
		return $out;
	}

	/**
	 * The table's header row: the first row in the header style.
	 *
	 * @param array<int,array<int,array{r:string,s:string,text:string}>> $rows Rows.
	 */
	private static function header_index( array $rows ): int {
		foreach ( $rows as $i => $cells ) {
			if ( $cells && '1' === $cells[0]['s'] ) {
				return $i;
			}
		}
		return -1;
	}

	/**
	 * @return string[]
	 */
	private static function header( string $xml ): array {
		$rows = self::rows( $xml );
		$i    = self::header_index( $rows );
		return $i < 0 ? [] : array_column( $rows[ $i ], 'text' );
	}

	private static function data_rows( string $xml ): int {
		$rows = self::rows( $xml );
		$i    = self::header_index( $rows );
		return $i < 0 ? 0 : count( $rows ) - $i - 1;
	}

	/** 1-based column of a cell reference ("A1" → 1, "AA7" → 27). */
	private static function col_index( string $ref ): int {
		$n = 0;
		foreach ( str_split( (string) preg_replace( '/\d+/', '', $ref ) ) as $ch ) {
			$n = $n * 26 + ord( $ch ) - 64;
		}
		return $n;
	}
}
