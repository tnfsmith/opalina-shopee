<?php
/**
 * Runs the ledger's real SQL on SQLite: closing days, late payments, failed
 * delivery, cancellations of orders from before the ledger, returns.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Accounting\Activity;
use Opalina\ShopeeSync\Accounting\Ledger;
use Opalina\ShopeeSync\Accounting\Rules;
use Opalina\ShopeeSync\Accounting\Workbooks;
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
		$this->db->exec( "CREATE TABLE {$p}orders (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id INTEGER, order_sn TEXT, order_status TEXT, currency TEXT DEFAULT 'VND', total_amount INTEGER, cod INTEGER DEFAULT 0, payment_method TEXT DEFAULT '', create_time INTEGER, update_time INTEGER, pay_time INTEGER, pickup_done_time INTEGER, cancel_by TEXT DEFAULT '', cancel_reason TEXT DEFAULT '', buyer_cancel_reason TEXT DEFAULT '', buyer_username TEXT DEFAULT '', recipient_name TEXT DEFAULT '', recipient_phone TEXT DEFAULT '', recipient_full_address TEXT DEFAULT '', item_count INTEGER DEFAULT 0, escrow_dirty INTEGER DEFAULT 0, escrow_attempts INTEGER DEFAULT 0)" );
		$this->db->exec( "CREATE TABLE {$p}order_items (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id INTEGER, order_sn TEXT, line_no INTEGER, item_name TEXT, item_sku TEXT DEFAULT '', model_name TEXT DEFAULT '', model_sku TEXT DEFAULT '', sku TEXT DEFAULT '', quantity INTEGER, original_price INTEGER, discounted_price INTEGER)" );
		$this->db->exec( "CREATE TABLE {$p}order_income (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id INTEGER, order_sn TEXT, buyer_total_amount INTEGER, raw TEXT, UNIQUE (shop_id, order_sn))" );
		$this->db->exec( "CREATE TABLE {$p}returns (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id INTEGER, return_sn TEXT, order_sn TEXT, status TEXT, reason TEXT DEFAULT '', text_reason TEXT DEFAULT '', refund_amount INTEGER, create_time INTEGER, update_time INTEGER, item_count INTEGER DEFAULT 0, buyer_username TEXT DEFAULT '', raw TEXT)" );
		$this->db->exec( "CREATE TABLE {$p}ledger (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id INTEGER, report_date TEXT, event TEXT, order_sn TEXT, ref_sn TEXT DEFAULT '', event_time INTEGER, amount INTEGER NULL, invoice_date TEXT NULL, detail TEXT, created_at INTEGER, UNIQUE (shop_id, event, order_sn, ref_sn))" );
		$this->db->exec( "CREATE TABLE {$p}closings (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id INTEGER, report_date TEXT, closed_at INTEGER, closed_by INTEGER, summary TEXT, UNIQUE (shop_id, report_date))" );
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

		$result = $ledger->close_until( '2026-12-10' );
		$this->assertSame( '', $result['blocked'], $result['reason'] );
		$this->assertCount( 10, $result['closed'] ); // 01/12 → 10/12.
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

		// Đóng lại lần nữa không sinh thêm dòng; ngày bắt đầu sổ bị khóa.
		$rows = (int) $this->db->get_var( 'SELECT COUNT(*) FROM wp_opl_shopee_ledger' );
		$this->assertSame( [], $ledger->close_until( '2026-12-12' )['closed'] );
		$this->assertSame( $rows, (int) $this->db->get_var( 'SELECT COUNT(*) FROM wp_opl_shopee_ledger' ) );
		$this->assertSame( '2026-12-12', $ledger->last_closed() );
		try {
			$ledger->set_start_date( '2026-11-01' );
			$this->fail( 'Phải khóa ngày bắt đầu sổ sau khi đã chốt.' );
		} catch ( SyncException $e ) {
			$this->assertStringContainsString( 'không đổi được', $e->getMessage() );
		}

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

	/* ------------------------------------------------------------------ */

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

	/**
	 * @param array<string,mixed> $set Columns.
	 */
	private function update( string $sn, array $set ): void {
		$this->db->update( 'wp_opl_shopee_orders', $set, [ 'order_sn' => $sn ] );
	}

	private function item( string $sn, string $sku, int $qty, int $original, int $discounted ): void {
		$line = 1 + (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM wp_opl_shopee_order_items WHERE order_sn = %s', $sn ) );
		$this->db->insert(
			'wp_opl_shopee_order_items',
			[
				'shop_id'          => self::SHOP,
				'order_sn'         => $sn,
				'line_no'          => $line,
				'item_name'        => $sku,
				'sku'              => $sku,
				'quantity'         => $qty,
				'original_price'   => $original,
				'discounted_price' => $discounted,
			]
		);
		$this->db->exec( "UPDATE wp_opl_shopee_orders SET item_count = item_count + {$qty} WHERE order_sn = '{$sn}'" );
	}

	private function ret( string $return_sn, string $sn, string $when, int $refund, int $qty, string $status = 'ACCEPTED' ): void {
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
						'item' => [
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
}
