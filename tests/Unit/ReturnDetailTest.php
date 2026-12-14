<?php
/**
 * Issue #10, sync side, on SQLite: which returns need get_return_detail, the detail queue and its attempts,
 * escrow fetched again when a return changes or a refund is a day old, escrow requeued for a range of days,
 * buyer data left out of the stored detail, the shop's bundle deals.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Db\OrderRepository;
use Opalina\ShopeeSync\Db\ReturnRepository;
use Opalina\ShopeeSync\Mapper\ReturnMapper;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Sync\BundleDeals;
use Opalina\ShopeeSync\Sync\Scheduler;
use Opalina\ShopeeSync\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

final class ReturnDetailTest extends TestCase {

	const SHOP = 1;

	const NOW = 1797000000;

	/** @var SqliteWpdb */
	private $db;

	/** @var mixed */
	private $saved_wpdb;

	protected function setUp(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'Cần pdo_sqlite.' );
		}
		$this->saved_wpdb            = $GLOBALS['wpdb'] ?? null;
		$this->db                    = new SqliteWpdb();
		$GLOBALS['wpdb']             = $this->db;
		$GLOBALS['opl_test_options'] = [];
		$p                           = 'wp_opl_shopee_';
		$this->db->exec( "CREATE TABLE {$p}orders (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id INTEGER, order_sn TEXT, order_status TEXT, create_time INTEGER, update_time INTEGER, pay_time INTEGER NULL, escrow_dirty INTEGER DEFAULT 1, escrow_attempts INTEGER DEFAULT 0, escrow_failed_at INTEGER DEFAULT 0, escrow_synced_at INTEGER NULL)" );
		$this->db->exec( "CREATE TABLE {$p}returns (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_id INTEGER, return_sn TEXT, order_sn TEXT DEFAULT '', status TEXT, create_time INTEGER, update_time INTEGER, detail_raw TEXT, detail_dirty INTEGER DEFAULT 1, detail_attempts INTEGER DEFAULT 0, detail_failed_at INTEGER DEFAULT 0, detail_synced_at INTEGER DEFAULT 0)" );
		$this->db->exec( "CREATE TABLE {$p}log (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at INTEGER, level TEXT, channel TEXT, message TEXT, context TEXT)" );
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb']             = $this->saved_wpdb;
		$GLOBALS['opl_test_options'] = [];
	}

	public function test_changes_pick_returns_for_detail_and_orders_for_escrow(): void {
		$known  = [
			'R1' => [
				'status'      => 'REQUESTED',
				'update_time' => 100,
			],
			'R2' => [
				'status'      => 'ACCEPTED',
				'update_time' => 200,
			],
			'R4' => [
				'status'      => 'REQUESTED',
				'update_time' => 300,
			],
		];
		$mapped = [
			'R1' => self::row( 'O1', 'ACCEPTED', 150 ),  // Đổi trạng thái.
			'R2' => self::row( 'O2', 'ACCEPTED', 200 ),  // Không đổi (lấy chồng khoảng thời gian).
			'R3' => self::row( 'O3', 'REQUESTED', 400 ), // Mới.
			'R4' => self::row( 'O4', 'REQUESTED', 310 ), // Chỉ đổi update_time (vd. thương lượng).
			'R5' => self::row( '', 'REQUESTED', 500 ),   // Mới, chưa có mã đơn.
		];
		$changes = ReturnRepository::changes( $known, $mapped );
		$this->assertSame( [ 'R1', 'R3', 'R4', 'R5' ], $changes['detail'] );
		$this->assertSame( [ 'O1', 'O3' ], $changes['orders'], 'Escrow lấy lại khi yêu cầu mới hoặc đổi trạng thái.' );
	}

	public function test_detail_queue_attempts_and_save(): void {
		$repo = new ReturnRepository( new Logger() );
		$now  = self::NOW;
		$this->ret( 'R1', 'O1', 'ACCEPTED', 1000 );
		$this->ret( 'R2', 'O2', 'REQUESTED', 2000 );
		$this->ret( 'R3', 'O3', 'ACCEPTED', 3000, [ 'detail_dirty' => 0 ] );
		$this->ret( 'R4', 'O4', 'ACCEPTED', 4000, [ 'detail_attempts' => ReturnRepository::MAX_DETAIL_ATTEMPTS ] );
		$this->ret( 'R9', 'O9', 'ACCEPTED', 9000, [ 'shop_id' => 2 ] );

		$this->assertSame( [ 'R1', 'R2' ], $repo->detail_queue( self::SHOP, 10, [], $now ), 'Yêu cầu đã chấp nhận hoàn tiền trước (sổ kế toán chờ), dù cập nhật cũ hơn; bỏ yêu cầu đã có chi tiết, hết lượt, shop khác.' );
		$this->assertSame( [ 'R2' ], $repo->detail_queue( self::SHOP, 10, [ 'R1' ], $now ) );
		$this->assertSame( [ 'R1' ], $repo->detail_queue( self::SHOP, 1, [], $now ) );
		$this->assertSame( 2, $repo->details_due( self::SHOP, $now ) );

		// Lỗi bền: tính một lượt, chờ 1 giờ mới gọi lại, trong giờ đó lỗi nữa cũng không tính.
		$repo->detail_failed( [ 'R1' ], self::SHOP, true, $now );
		$this->assertSame( 1, $this->detail( 'R1', 'detail_attempts' ) );
		$this->assertSame( [ 'R2' ], $repo->detail_queue( self::SHOP, 10, [], $now + 60 ) );
		$this->assertSame( 1, $repo->details_due( self::SHOP, $now + 60 ) );
		$repo->detail_failed( [ 'R1' ], self::SHOP, true, $now + 60 );
		$this->assertSame( 1, $this->detail( 'R1', 'detail_attempts' ) );
		$this->assertSame( [ 'R2', 'R1' ], $repo->detail_queue( self::SHOP, 10, [], $now + 3600 ), 'Sau 1 giờ được gọi lại, xếp sau yêu cầu chưa lỗi.' );

		// Lỗi tạm thời: chỉ tính lại sau 6 giờ.
		$repo->detail_failed( [ 'R1' ], self::SHOP, false, $now + 3600 );
		$this->assertSame( 1, $this->detail( 'R1', 'detail_attempts' ) );
		$repo->detail_failed( [ 'R1' ], self::SHOP, false, $now + 21600 );
		$this->assertSame( 2, $this->detail( 'R1', 'detail_attempts' ) );

		// Lưu chi tiết: bỏ thông tin người mua, giữ số liệu, hết chờ.
		$repo->save_detail(
			self::SHOP,
			'R2',
			[
				'return_sn'             => 'R2',
				'update_time'           => 2000,
				'user'                  => [ 'username' => 'buyer' ],
				'return_pickup_address' => [ 'phone' => '0900000000' ],
				'item'                  => [
					[
						'item_id'       => 7,
						'model_id'      => 8,
						'amount'        => 1,
						'refund_amount' => 12.34,
					],
				],
				'is_partial_quantity_return' => true,
			],
			$now + 100
		);
		$this->assertSame( 0, $this->detail( 'R2', 'detail_dirty' ) );
		$this->assertSame( $now + 100, $this->detail( 'R2', 'detail_synced_at' ) );
		$raw = json_decode( (string) $this->db->get_var( "SELECT detail_raw FROM wp_opl_shopee_returns WHERE return_sn = 'R2'" ), true );
		$this->assertArrayNotHasKey( 'user', $raw );
		$this->assertArrayNotHasKey( 'return_pickup_address', $raw );
		$this->assertSame( 12.34, $raw['item'][0]['refund_amount'] );
		$this->assertTrue( $raw['is_partial_quantity_return'] );

		// Chi tiết cũ hơn yêu cầu đã lưu (Shopee vừa cập nhật lại): giữ chi tiết nhưng vẫn chờ, và tính một lượt.
		$repo->save_detail(
			self::SHOP,
			'R1',
			[
				'return_sn'   => 'R1',
				'update_time' => 900,
			],
			$now + 30000
		);
		$this->assertSame( 1, $this->detail( 'R1', 'detail_dirty' ) );
		$this->assertSame( 3, $this->detail( 'R1', 'detail_attempts' ) );
		$this->assertSame( $now + 30000, $this->detail( 'R1', 'detail_failed_at' ) );
		$this->assertNotNull( $this->db->get_var( "SELECT detail_raw FROM wp_opl_shopee_returns WHERE return_sn = 'R1'" ) );

		$this->assertSame(
			[
				'total'     => 4,
				'synced'    => 2,
				'pending'   => 1,
				'exhausted' => 1,
			],
			$repo->detail_stats( self::SHOP )
		);
	}

	public function test_escrow_fetched_again_after_refunds(): void {
		$repo = new OrderRepository( new Logger() );
		$now  = self::NOW;
		$day  = 86400;
		$this->order( 'O1', [ 'escrow_synced_at' => $now - 3 * $day ] );
		$this->order( 'O2', [ 'escrow_synced_at' => $now - 3 * $day ] );
		$this->order( 'O3', [ 'escrow_dirty' => 1, 'escrow_attempts' => OrderRepository::MAX_ESCROW_ATTEMPTS ] );
		$this->order( 'O4', [ 'escrow_synced_at' => $now - $day ] );
		$this->order( 'O5', [ 'escrow_synced_at' => $now - 3 * $day ] );
		$this->order( 'O6', [ 'escrow_synced_at' => $now - 30 * $day ] );
		$this->ret( 'R1', 'O1', 'ACCEPTED', $now - 2 * $day );  // Hoàn được 2 ngày, escrow lấy trước đó: lấy lại.
		$this->ret( 'R2', 'O2', 'ACCEPTED', $now - 3 * 3600 );  // Mới hoàn 3 giờ: chờ đủ 1 ngày.
		$this->ret( 'R3', 'O3', 'ACCEPTED', $now - 2 * $day );  // Đơn đang chờ / hết lượt: để nguyên.
		$this->ret( 'R4', 'O4', 'ACCEPTED', $now - 3 * $day );  // Escrow đã lấy sau mốc 1 ngày.
		$this->ret( 'R5', 'O5', 'REQUESTED', $now - 2 * $day ); // Chưa hoàn tiền.
		$this->ret( 'R6', 'O6', 'ACCEPTED', $now - 20 * $day ); // Ngoài 14 ngày.

		$this->assertSame( 1, $repo->requeue_after_refunds( self::SHOP, $now ) );
		$this->assertSame( [ 'O1', 'O3' ], $this->dirty() );
		$this->assertSame( OrderRepository::MAX_ESCROW_ATTEMPTS, $this->order_value( 'O3', 'escrow_attempts' ), 'O3 vẫn hết lượt.' );

		// Lấy xong escrow của O1: không lấy lại lần nữa.
		$this->db->exec( "UPDATE wp_opl_shopee_orders SET escrow_dirty = 0, escrow_synced_at = {$now} WHERE order_sn = 'O1'" );
		$this->assertSame( 0, $repo->requeue_after_refunds( self::SHOP, $now + 3600 ) );

		// Yêu cầu trả hàng đổi trạng thái: escrow của đơn lấy lại ngay, đủ lượt thử mới.
		$repo->refresh_escrow( [ 'O3', 'O5' ], self::SHOP );
		$this->assertSame( [ 'O3', 'O5' ], $this->dirty() );
		$this->assertSame( 0, $this->order_value( 'O3', 'escrow_attempts' ) );
	}

	public function test_requeue_escrow_for_a_range_of_days(): void {
		$repo    = new OrderRepository( new Logger() );
		$from    = self::NOW;
		$to      = self::NOW + 10 * 86400;
		$in      = $from + 86400;
		$out     = $from - 30 * 86400;
		$missing = [
			'escrow_dirty'     => 1,
			'escrow_attempts'  => OrderRepository::MAX_ESCROW_ATTEMPTS,
			'escrow_synced_at' => null,
		];
		$this->order( 'A', [ 'create_time' => $in, 'update_time' => $in, 'escrow_synced_at' => $in ] );            // Đã có escrow.
		$this->order( 'B', [ 'create_time' => $in, 'update_time' => $in ] + $missing );                            // Hết lượt.
		$this->order( 'C', [ 'create_time' => $in, 'update_time' => $in, 'order_status' => 'UNPAID' ] + $missing ); // Không có escrow.
		$this->order( 'D', [ 'create_time' => $in, 'update_time' => $in, 'order_status' => 'CANCELLED', 'pay_time' => null ] + $missing );
		$this->order( 'E', [ 'create_time' => $in, 'update_time' => $in, 'order_status' => 'CANCELLED' ] + $missing );
		$this->order( 'F', [ 'create_time' => $out, 'update_time' => $in ] + $missing );                         // Đặt trước, đổi trong khoảng.
		$this->order( 'G', [ 'create_time' => $out, 'update_time' => $out ] + $missing );                        // Ngoài khoảng.

		$this->assertSame( 3, $repo->requeue_escrow( self::SHOP, $from, $to ) );
		$this->assertSame( 0, $this->order_value( 'B', 'escrow_attempts' ) );
		$this->assertSame( 0, $this->order_value( 'E', 'escrow_attempts' ) );
		$this->assertSame( 0, $this->order_value( 'F', 'escrow_attempts' ) );
		$this->assertSame( OrderRepository::MAX_ESCROW_ATTEMPTS, $this->order_value( 'G', 'escrow_attempts' ) );
		$this->assertSame( OrderRepository::MAX_ESCROW_ATTEMPTS, $this->order_value( 'C', 'escrow_attempts' ) );
		$this->assertSame( 0, $this->order_value( 'A', 'escrow_dirty' ) );
		$this->assertSame( 4, $repo->requeue_escrow( self::SHOP, $from, $to, true ) );
		$this->assertSame( 1, $this->order_value( 'A', 'escrow_dirty' ) );
		$this->assertSame( 3, $repo->escrow_exhausted( self::SHOP ), 'Còn C, D, G hết lượt.' );
	}

	public function test_requeue_return_details_for_a_range_of_days(): void {
		$repo  = new ReturnRepository( new Logger() );
		$from  = self::NOW;
		$to    = self::NOW + 10 * 86400;
		$spent = [ 'detail_attempts' => ReturnRepository::MAX_DETAIL_ATTEMPTS ];
		$this->ret( 'X1', 'O1', 'ACCEPTED', $from + 86400, $spent );                         // Hết lượt, trong khoảng.
		$this->ret( 'X2', 'O2', 'ACCEPTED', $from + 2 * 86400, [ 'detail_dirty' => 0 ] );    // Đã có chi tiết.
		$this->ret( 'X3', 'O3', 'ACCEPTED', $from - 30 * 86400, $spent );                    // Ngoài khoảng.

		$this->assertSame( 1, $repo->requeue_details( self::SHOP, $from, $to ) );
		$this->assertSame( 0, $this->detail( 'X1', 'detail_attempts' ) );
		$this->assertSame( ReturnRepository::MAX_DETAIL_ATTEMPTS, $this->detail( 'X3', 'detail_attempts' ) );
		$this->assertSame( 0, $this->detail( 'X2', 'detail_dirty' ) );
		$this->assertSame( 2, $repo->requeue_details( self::SHOP, $from, $to, true ) );
		$this->assertSame( 1, $this->detail( 'X2', 'detail_dirty' ) );
		$this->assertSame( [ 'X2', 'X1' ], $repo->detail_queue( self::SHOP, 10, [], $to ) );
	}

	public function test_stored_detail_has_no_buyer_data(): void {
		$json = ReturnMapper::detail(
			[
				'return_sn'              => 'R1',
				'user'                   => [ 'email' => 'a@b.c' ],
				'return_pickup_address'  => [ 'name' => 'A' ],
				'virtual_contact_number' => '123',
				'image'                  => [ 'https://x' ],
				'buyer_videos'           => [ [ 'video_url' => 'https://y' ] ],
				'text_reason'            => 'Gọi tôi số …',
				'activity'               => [
					[
						'activity_type' => 'bundle_deal',
						'refund_amount' => '1.5',
					],
				],
				'negotiation'            => [ 'latest_offer_amount' => 10.0 ],
				'seller_compensation'    => [ 'compensation_amount' => 5.0 ],
			]
		);
		$data = json_decode( $json, true );
		$this->assertSame( [ 'return_sn', 'activity', 'negotiation', 'seller_compensation' ], array_keys( $data ) );
	}

	public function test_bundle_deals(): void {
		$deals = BundleDeals::parse(
			[
				[
					'bundle_deal_id' => 1111432,
					'name'           => 'Combo serum',
					'start_time'     => 1655654412,
					'end_time'       => 1658246412,
				],
				[ 'name' => 'Không có id' ],
				[ 'bundle_deal_id' => 0 ],
			]
		);
		$this->assertSame( [ 1111432 ], array_keys( $deals ) );
		$this->assertSame( 'Combo serum', $deals[1111432]['name'] );
		$this->assertSame( 1658246412, $deals[1111432]['end_time'] );

		$this->assertNull( BundleDeals::is_shop_deal( 'live', self::SHOP, 1111432 ), 'Chưa lấy danh sách: không biết.' );
		update_option(
			BundleDeals::option( 'live', self::SHOP ),
			[
				'synced_at' => self::NOW,
				'next_at'   => self::NOW + 86400,
				'error'     => '',
				'deals'     => $deals,
			]
		);
		$this->assertTrue( BundleDeals::is_shop_deal( 'live', self::SHOP, 1111432 ) );
		$this->assertFalse( BundleDeals::is_shop_deal( 'live', self::SHOP, 999 ) );
		$this->assertNull( BundleDeals::is_shop_deal( 'sandbox', self::SHOP, 1111432 ), 'Mỗi môi trường một danh sách.' );
	}

	public function test_return_details_job_is_registered(): void {
		$this->assertSame( Scheduler::H_RETURN_DETAILS, Scheduler::JOBS['return-details'] );
		$this->assertContains( Scheduler::H_RETURN_DETAILS, Scheduler::CHAINED );
		$this->assertArrayHasKey( Scheduler::H_RETURN_DETAILS, Scheduler::LABELS );
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function row( string $order_sn, string $status, int $update_time ): array {
		return [
			'order_sn'    => $order_sn,
			'status'      => $status,
			'update_time' => $update_time,
		];
	}

	/**
	 * @param array<string,mixed> $over Columns.
	 */
	private function ret( string $return_sn, string $order_sn, string $status, int $update_time, array $over = [] ): void {
		$this->db->insert(
			'wp_opl_shopee_returns',
			array_merge(
				[
					'shop_id'     => self::SHOP,
					'return_sn'   => $return_sn,
					'order_sn'    => $order_sn,
					'status'      => $status,
					'create_time' => $update_time - 3600,
					'update_time' => $update_time,
				],
				$over
			)
		);
	}

	/**
	 * Order whose escrow was fetched (not dirty) unless $over says otherwise.
	 *
	 * @param array<string,mixed> $over Columns.
	 */
	private function order( string $sn, array $over = [] ): void {
		$this->db->insert(
			'wp_opl_shopee_orders',
			array_merge(
				[
					'shop_id'          => self::SHOP,
					'order_sn'         => $sn,
					'order_status'     => 'COMPLETED',
					'create_time'      => self::NOW - 10 * 86400,
					'update_time'      => self::NOW - 10 * 86400,
					'pay_time'         => self::NOW - 10 * 86400,
					'escrow_dirty'     => 0,
					'escrow_attempts'  => 0,
					'escrow_synced_at' => self::NOW - 10 * 86400,
				],
				$over
			)
		);
	}

	private function detail( string $return_sn, string $column ): int {
		return (int) $this->db->get_var( $this->db->prepare( "SELECT {$column} FROM wp_opl_shopee_returns WHERE return_sn = %s", $return_sn ) );
	}

	private function order_value( string $sn, string $column ): int {
		return (int) $this->db->get_var( $this->db->prepare( "SELECT {$column} FROM wp_opl_shopee_orders WHERE order_sn = %s", $sn ) );
	}

	/**
	 * @return string[]
	 */
	private function dirty(): array {
		return array_map( 'strval', $this->db->get_col( 'SELECT order_sn FROM wp_opl_shopee_orders WHERE escrow_dirty = 1 ORDER BY order_sn' ) );
	}
}
