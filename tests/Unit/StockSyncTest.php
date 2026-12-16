<?php
/**
 * The stock sync end to end: the real job, SQL and API client against a small Shopee shop (orders lower its stock,
 * update_stock sets it) and a small WooCommerce (lookup table + stock hook).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Mapper\ItemMapper;
use Opalina\ShopeeSync\Stock\StockList;
use Opalina\ShopeeSync\Stock\StockRepository;
use Opalina\ShopeeSync\Stock\StockRule;
use Opalina\ShopeeSync\Stock\StockSync;
use Opalina\ShopeeSync\Stock\WooStock;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;
use Opalina\ShopeeSync\Tests\Support\FakeShopee;
use Opalina\ShopeeSync\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

final class StockSyncTest extends TestCase {

	const SHOP   = FakeShopee::SHOP;
	const UPDATE = '/api/v2/product/update_stock';

	/** @var SqliteWpdb */
	private $db;

	/** @var mixed */
	private $saved_wpdb;

	/** @var FakeShopee */
	private $shopee;

	/** @var Context */
	private $ctx;

	/** @var Settings */
	private $settings;

	/** @var StockRepository */
	private $repo;

	/** @var array<string,array<string,mixed>> "item:model" => seller, reserved, locations, status. */
	private $live = [];

	/** @var callable|null fn( item_id, stock_list ): ?array, answers update_stock instead of the fake shop. */
	private $on_update;

	/** @var int Times the orders were synced. */
	private $order_syncs = 0;

	protected function setUp(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'Cần pdo_sqlite.' );
		}
		$this->saved_wpdb            = $GLOBALS['wpdb'] ?? null;
		$this->db                    = new SqliteWpdb();
		$GLOBALS['wpdb']             = $this->db;
		$GLOBALS['opl_test_options'] = [ 'woocommerce_manage_stock' => 'yes' ];
		$GLOBALS['opl_test_mail']    = [];
		$this->db->create_tables( [ 'items', 'models', 'orders', 'order_items', 'stock_sync', 'stock_moves', 'stock_log', 'stock_rules', 'log' ] );
		$this->db->exec( 'CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_type TEXT, post_parent INTEGER DEFAULT 0, post_status TEXT DEFAULT \'publish\')' );
		$this->db->exec( 'CREATE TABLE wp_wc_product_meta_lookup (product_id INTEGER PRIMARY KEY, sku TEXT COLLATE NOCASE DEFAULT \'\', stock_quantity REAL NULL)' );

		$this->shopee   = new FakeShopee( [ $this, 'shopee' ] );
		$this->ctx      = $this->shopee->context();
		$this->settings = new Settings();
		$this->settings->update( [ 'stock_sync' => true ] );
		$this->repo = new StockRepository();
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb']             = $this->saved_wpdb;
		$GLOBALS['opl_test_options'] = [];
	}

	/* ---------- Tests ---------- */

	public function test_off_does_nothing(): void {
		$this->woo( 101, 'SERUM', 10 );
		$this->model( 500, 0, 'SERUM', 3 );
		$this->repo->enable( self::SHOP, [ [ 500, 0 ] ], time() - 100 );
		$this->order( 'A', 'READY_TO_SHIP', [ [ 500, 0, 'SERUM', 1 ] ] );
		$this->settings->update( [ 'stock_sync' => false ] );

		$this->assertTrue( $this->run_job() );
		$this->assertFalse( $this->job()->has_work() );
		$this->assertSame( [], $this->shopee->calls );
		$this->assertSame( 10, $this->woo_qty( 101 ) );
	}

	public function test_only_chosen_models_are_written(): void {
		$this->woo( 101, 'SERUM', 10 );
		$this->woo( 102, 'KEM', 7 );
		$this->model( 500, 0, 'SERUM', 3 );
		$this->model( 501, 0, 'KEM', 1 );
		$this->repo->enable( self::SHOP, [ [ 500, 0 ] ], time() - 100 );
		$this->settings->update( [ 'stock_buffer' => 2 ] );

		$this->assertTrue( $this->run_job() );
		$this->assertSame(
			[
				[
					'item_id'    => 500,
					'stock_list' => [
						[
							'model_id'     => 0,
							'seller_stock' => [ [ 'stock' => 8 ] ],
						],
					],
				],
			],
			$this->shopee->calls_to( self::UPDATE )
		);
		$this->assertSame( 8, $this->live['500:0']['seller'] );
		$this->assertSame( 1, $this->live['501:0']['seller'] );
		$this->assertSame( [ [ 'push', '3', '8' ] ], $this->history() );
		$this->assertSame( '8', $this->db->get_var( 'SELECT stock_seller FROM wp_opl_shopee_models WHERE item_id = 500' ) );
		$this->assertSame( '8', $this->db->get_var( 'SELECT stock_total FROM wp_opl_shopee_items WHERE item_id = 500' ) );

		// Đã đúng thì không gọi Shopee nữa.
		$before = count( $this->shopee->calls );
		$this->assertTrue( $this->run_job() );
		$this->assertCount( $before, $this->shopee->calls );
	}

	/** Lỗi bán trùng kinh điển: Shopee đã bán 1, Woo chưa biết, đẩy tồn Woo lên là trả lại hàng đã bán. */
	public function test_a_shopee_sale_is_never_pushed_back(): void {
		$this->woo( 101, 'SERUM', 5 );
		$this->model( 500, 0, 'SERUM', 5 );
		$this->repo->enable( self::SHOP, [ [ 500, 0 ] ], time() - 100 );
		$this->assertTrue( $this->run_job() );
		$this->assertSame( [], $this->shopee->calls_to( self::UPDATE ) );

		$this->order( 'A', 'UNPAID', [ [ 500, 0, 'SERUM', 1 ] ] );
		$this->assertSame( 4, $this->live['500:0']['seller'] );
		$this->assertTrue( $this->job()->has_work() );
		$this->assertTrue( $this->run_job() );
		$this->assertSame( 4, $this->woo_qty( 101 ) );
		$this->assertSame( 4, $this->live['500:0']['seller'] );
		$this->assertSame( [], $this->shopee->calls_to( self::UPDATE ), 'Hai bên đã bằng nhau, không cần ghi.' );

		// Web bán 1: Woo còn 3, Shopee phải theo.
		$this->woo_change( 101, -1 );
		$this->assertTrue( $this->run_job() );
		$this->assertSame( 3, $this->live['500:0']['seller'] );
		$this->assertSame( [ [ 'order', '5', '4' ], [ 'push', '4', '3' ] ], $this->history() );
	}

	public function test_an_order_is_counted_once_and_given_back_when_cancelled_before_shipping(): void {
		$this->woo( 101, 'SERUM', 10 );
		$this->model( 500, 0, 'SERUM', 10 );
		$this->repo->enable( self::SHOP, [ [ 500, 0 ] ], time() - 100 );

		// Cùng SKU ở 2 dòng (combo): cộng lại.
		$this->order( 'A', 'UNPAID', [ [ 500, 0, 'SERUM', 1 ], [ 500, 0, 'SERUM', 2 ] ] );
		$this->run_job();
		$this->assertSame( 7, $this->woo_qty( 101 ) );
		foreach ( [ 'READY_TO_SHIP', 'PROCESSED', 'IN_CANCEL' ] as $status ) {
			$this->order_status( 'A', $status );
			$this->run_job();
			$this->assertSame( 7, $this->woo_qty( 101 ), $status );
		}
		$this->order_status( 'A', 'CANCELLED', [ 'cancel_reason' => 'Buyer changed mind' ] );
		$this->run_job();
		$this->run_job();
		$this->assertSame( 10, $this->woo_qty( 101 ) );
		$this->assertSame( [ [ 'order', '10', '7' ], [ 'restore', '7', '10' ] ], $this->history() );
		$this->assertSame( 10, $this->live['500:0']['seller'] );
	}

	public function test_goods_that_left_are_not_given_back_by_themselves(): void {
		$this->woo( 101, 'SERUM', 10 );
		$this->model( 500, 0, 'SERUM', 10 );
		$this->repo->enable( self::SHOP, [ [ 500, 0 ] ], time() - 100 );
		$this->order( 'A', 'READY_TO_SHIP', [ [ 500, 0, 'SERUM', 1 ] ] );
		$this->order( 'B', 'READY_TO_SHIP', [ [ 500, 0, 'SERUM', 1 ] ] );
		$this->run_job();
		$this->order_status( 'A', 'SHIPPED' );
		$this->run_job();
		// A: thiếu pickup_done_time nhưng plugin đã thấy đơn ở trạng thái đang giao. B: Shopee ghi lý do giao thất bại.
		$this->order_status( 'A', 'CANCELLED' );
		$this->order_status( 'B', 'CANCELLED', [ 'cancel_reason' => 'Failed Delivery' ] );
		$this->run_job();
		$this->assertSame( 8, $this->woo_qty( 101 ) );
		$this->assertSame( 8, $this->live['500:0']['seller'], 'Shopee tự cộng lại khi hủy, plugin ghi về đúng tồn Woo.' );
	}

	public function test_orders_from_before_the_start_never_count(): void {
		$this->woo( 101, 'SERUM', 10 );
		$this->model( 500, 0, 'SERUM', 10 );
		$this->order( 'OLD', 'READY_TO_SHIP', [ [ 500, 0, 'SERUM', 2 ] ], time() - 500 );
		$this->repo->enable( self::SHOP, [ [ 500, 0 ] ], time() - 100 );
		$this->live['500:0']['seller'] = 10;
		$this->run_job();
		$this->assertSame( [], $this->history() );
		$this->assertFalse( $this->job()->has_work() );

		// Đơn cũ bị hủy: Woo không đổi, Shopee tự cộng 2 nên phải ghi lại theo Woo.
		$this->order_status( 'OLD', 'CANCELLED' );
		$this->assertSame( 12, $this->live['500:0']['seller'] );
		$this->assertTrue( $this->job()->has_work() );
		$this->run_job();
		$this->assertSame( 10, $this->woo_qty( 101 ) );
		$this->assertSame( 10, $this->live['500:0']['seller'] );
		$this->assertSame( [ [ 'push', '12', '10' ] ], $this->history() );
		$this->assertFalse( $this->job()->has_work() );

		// Tắt rồi bật lại: đơn đã trừ ở lần bật trước không được cộng lại nữa (tồn đã kiểm lại lúc bật).
		$this->order( 'A', 'READY_TO_SHIP', [ [ 500, 0, 'SERUM', 1 ] ], time() - 50 );
		$this->run_job();
		$this->assertSame( 9, $this->woo_qty( 101 ) );
		$this->repo->restart( self::SHOP, time() );
		$this->order_status( 'A', 'CANCELLED' );
		$this->run_job();
		$this->assertSame( 9, $this->woo_qty( 101 ) );
		$this->assertSame( 9, $this->live['500:0']['seller'] );
	}

	/** Đơn đặt đúng lúc plugin đang ghi tồn (số Shopee vừa trừ bị ghi đè), rồi hủy trước khi plugin kịp thấy. */
	public function test_an_order_cancelled_before_it_was_seen_still_compares_again(): void {
		$this->woo( 101, 'SERUM', 5 );
		$this->model( 500, 0, 'SERUM', 5 );
		$this->repo->enable( self::SHOP, [ [ 500, 0 ] ], time() - 100 );
		$this->run_job();
		$this->order( 'A', 'UNPAID', [ [ 500, 0, 'SERUM', 1 ] ] );
		$this->live['500:0']['seller'] = 5;
		$this->order_status( 'A', 'CANCELLED' );
		$this->assertSame( 6, $this->live['500:0']['seller'] );
		$this->run_job();
		$this->assertSame( 5, $this->woo_qty( 101 ) );
		$this->assertSame( 5, $this->live['500:0']['seller'] );
	}

	public function test_nothing_is_written_when_woocommerce_does_not_manage_stock(): void {
		$this->woo( 101, 'SERUM', 5 );
		$this->model( 500, 0, 'SERUM', 2 );
		$this->repo->enable( self::SHOP, [ [ 500, 0 ] ], time() - 100 );
		$GLOBALS['opl_test_options']['woocommerce_manage_stock'] = 'no';
		$this->assertTrue( $this->run_job() );
		$this->assertSame( [], $this->shopee->calls_to( self::UPDATE ) );
		$this->assertSame( WooStock::PROBLEMS['unmanaged'], $this->db->get_var( 'SELECT note FROM wp_opl_shopee_stock_sync' ) );
	}

	/** Đơn vừa đặt trên Shopee mà chưa đồng bộ về: phải lấy đơn trước rồi mới được ghi tồn. */
	public function test_the_newest_orders_are_synced_before_any_write(): void {
		$this->woo( 101, 'SERUM', 5 );
		$this->model( 500, 0, 'SERUM', 2 );
		$this->repo->enable( self::SHOP, [ [ 500, 0 ] ], time() - 100 );
		$this->ctx->save_state( 'orders_incremental', [ 'last_to' => time() - 600 ] );

		$done = $this->job()->run(
			time() + 20,
			function () {
				++$this->order_syncs;
				$this->assertSame( [], $this->shopee->calls_to( self::UPDATE ) );
				$this->order( 'A', 'UNPAID', [ [ 500, 0, 'SERUM', 1 ] ] );
				$this->ctx->save_state( 'orders_incremental', [ 'last_to' => time() ] );
				return true;
			}
		);
		$this->assertTrue( $done );
		$this->assertSame( 1, $this->order_syncs );
		$this->assertSame( 4, $this->woo_qty( 101 ) );
		$this->assertSame( 4, $this->live['500:0']['seller'] );
	}

	public function test_nothing_is_written_when_orders_cannot_be_synced(): void {
		$this->woo( 101, 'SERUM', 5 );
		$this->model( 500, 0, 'SERUM', 2 );
		$this->repo->enable( self::SHOP, [ [ 500, 0 ] ], time() - 100 );
		$this->ctx->save_state( 'orders_incremental', [ 'last_to' => time() - 600 ] );
		$this->assertFalse(
			$this->job()->run(
				time() + 20,
				static function () {
					return false;
				}
			)
		);
		try {
			$this->job()->run(
				time() + 20,
				static function () {
					throw new SyncException( 'Không đồng bộ được đơn', true );
				}
			);
			$this->fail( 'Expected exception' );
		} catch ( SyncException $e ) {
			$this->assertTrue( $e->is_retryable() );
		}
		$this->assertSame( [], $this->shopee->calls_to( self::UPDATE ) );
		$this->assertSame( 2, $this->live['500:0']['seller'] );
	}

	public function test_a_woo_change_during_the_push_is_not_lost(): void {
		$this->woo( 101, 'SERUM', 5 );
		$this->model( 500, 0, 'SERUM', 2 );
		$this->repo->enable( self::SHOP, [ [ 500, 0 ] ], time() - 100 );
		$times           = 0;
		$this->on_update = function () use ( &$times ) {
			if ( 1 === ++$times ) {
				$this->woo_change( 101, -2 ); // Khách mua trên web đúng lúc đang gọi Shopee.
			}
			return null;
		};
		$this->assertTrue( $this->run_job() );
		$this->assertSame( 2, $times );
		$this->assertSame( 3, $this->live['500:0']['seller'] );
	}

	public function test_variations_locations_and_parent_stock(): void {
		// Biến thể 202 theo tồn của sản phẩm cha 200.
		$this->woo( 200, '', 6 );
		$this->woo( 201, 'SON-DO', 4, 'product_variation', 200 );
		$this->woo( 202, 'SON-HONG', null, 'product_variation', 200 );
		$this->model( 600, 11, 'son-do', 1, [ 'locations' => [ 'VNZ' ] ] );
		$this->model( 600, 12, 'SON-HONG', 1, [ 'locations' => [ 'VNZ' ] ] );
		$this->repo->enable( self::SHOP, [ [ 600, 11 ], [ 600, 12 ] ], time() - 100 );
		$this->run_job();
		$sent = $this->shopee->calls_to( self::UPDATE );
		$this->assertCount( 1, $sent, 'Một lệnh cho cả sản phẩm.' );
		$this->assertSame(
			[
				[
					'model_id'     => 11,
					'seller_stock' => [
						[
							'stock'       => 4,
							'location_id' => 'VNZ',
						],
					],
				],
				[
					'model_id'     => 12,
					'seller_stock' => [
						[
							'stock'       => 6,
							'location_id' => 'VNZ',
						],
					],
				],
			],
			$sent[0]['stock_list']
		);
		// Đổi tồn ở sản phẩm cha thì biến thể theo tồn cha được ghi lại.
		$this->woo_change( 200, -1 );
		$this->run_job();
		$this->assertSame( 5, $this->live['600:12']['seller'] );
		$this->assertSame( 4, $this->live['600:11']['seller'] );
	}

	/** SKU đặc thù: "luôn hiện 20" cho hàng đặt làm, "cho lệch" thì plugin không ghi gì lên Shopee. */
	public function test_some_models_have_their_own_rule(): void {
		$this->woo( 101, 'DAT-LAM', 0 );
		$this->woo( 102, 'TU-DO', 10 );
		$this->woo( 103, 'THUONG', 10 );
		$this->model( 1, 0, 'DAT-LAM', 5 );
		$this->model( 2, 0, 'TU-DO', 3 );
		$this->model( 3, 0, 'THUONG', 10 );
		$this->repo->enable( self::SHOP, [ [ 1, 0 ], [ 2, 0 ], [ 3, 0 ] ], time() - 100 );
		$this->settings->update( [ 'stock_buffer' => 1 ] );
		$this->repo->set_rule( self::SHOP, [ [ 1, 0 ] ], StockRule::sanitize( 'fixed', 20 ), 'Hàng đặt làm', time() );
		$this->repo->set_rule( self::SHOP, [ [ 2, 0 ] ], StockRule::sanitize( 'free', 7 ), '', time() );
		$this->assertTrue( $this->run_job() );
		$this->assertSame( 20, $this->live['1:0']['seller'] );
		$this->assertSame( 3, $this->live['2:0']['seller'] );
		$this->assertSame( 9, $this->live['3:0']['seller'] );
		$this->assertFalse( $this->job()->has_work() );

		$list = new StockList( $this->repo );
		$rows = [];
		foreach ( $list->rows( self::SHOP, 1 ) as $row ) {
			$rows[ $row['sku'] ] = $row;
		}
		$this->assertSame( [ false, false, false ], [ $rows['DAT-LAM']['differs'], $rows['TU-DO']['differs'], $rows['THUONG']['differs'] ] );
		$this->assertSame( 20, $rows['DAT-LAM']['target'] );
		$this->assertNull( $rows['TU-DO']['target'] );
		$this->assertSame( 'Hàng đặt làm', $rows['DAT-LAM']['rule_note'] );

		// Đơn Shopee của SKU "cho lệch" vẫn trừ tồn Woo, tồn Shopee để nguyên.
		$this->order( 'A', 'UNPAID', [ [ 2, 0, 'TU-DO', 1 ] ] );
		$this->run_job();
		$this->assertSame( 9, $this->woo_qty( 102 ) );
		$this->assertSame( 2, $this->live['2:0']['seller'] );

		// Bỏ quy tắc riêng: theo Woo trở lại.
		$this->repo->set_rule( self::SHOP, [ [ 1, 0 ], [ 2, 0 ] ], StockRule::sanitize( '', 0 ), '', time() );
		$this->assertSame( '0', (string) $this->db->get_var( 'SELECT COUNT(*) FROM wp_opl_shopee_stock_rules' ) );
		$this->run_job();
		$this->assertSame( 0, $this->live['1:0']['seller'] );
		$this->assertSame( 8, $this->live['2:0']['seller'] );
	}

	public function test_what_cannot_be_synced_is_explained_and_left_alone(): void {
		$this->woo( 101, 'TRUNG', 5 );
		$this->woo( 102, 'TRUNG', 5 );
		$this->woo( 103, 'KHONG-QL', null );
		$this->woo( 104, 'KHO2', 5 );
		$this->woo( 105, 'KHOA', 5 );
		$this->woo( 106, 'RAC', 5, 'product', 0, 'trash' );
		$this->model( 1, 0, 'TRUNG', 9 );
		$this->model( 2, 0, 'KHONG-QL', 9 );
		$this->model( 3, 0, 'KHO2', 9, [ 'locations' => [ 'A', 'B' ] ] );
		$this->model( 4, 0, 'KHOA', 9, [ 'status' => 'BANNED' ] );
		$this->model( 5, 0, 'RAC', 9 );
		$this->model( 6, 0, '', 9 );
		$this->repo->enable( self::SHOP, [ [ 1, 0 ], [ 2, 0 ], [ 3, 0 ], [ 4, 0 ], [ 5, 0 ], [ 6, 0 ] ], time() - 100 );
		$this->assertTrue( $this->run_job() );
		$this->assertSame( [], $this->shopee->calls_to( self::UPDATE ) );
		$notes = $this->db->get_col( 'SELECT note FROM wp_opl_shopee_stock_sync ORDER BY item_id' );
		$this->assertSame( WooStock::PROBLEMS['many'], $notes[0] );
		$this->assertSame( WooStock::PROBLEMS['unmanaged'], $notes[1] );
		$this->assertStringContainsString( 'nhiều kho', $notes[2] );
		$this->assertStringContainsString( 'BANNED', $notes[3] );
		$this->assertSame( WooStock::PROBLEMS['missing'], $notes[4] );
		$this->assertSame( WooStock::PROBLEMS['no_sku'], $notes[5] );
		$this->assertFalse( $this->job()->has_work() );

		// Đơn của SKU không khớp: ghi lý do một lần, không đụng tồn Woo.
		$this->order( 'A', 'UNPAID', [ [ 1, 0, 'TRUNG', 1 ] ] );
		$this->run_job();
		$this->order_status( 'A', 'READY_TO_SHIP' );
		$this->run_job();
		$this->assertSame( [ [ 'skip', null, null ] ], $this->history() );
		$this->assertSame( 5, $this->woo_qty( 101 ) );
	}

	public function test_refusals_wait_longer_each_time_and_raise_an_alert(): void {
		$this->woo( 101, 'SERUM', 5 );
		$this->model( 500, 0, 'SERUM', 2 );
		$this->repo->enable( self::SHOP, [ [ 500, 0 ] ], time() - 100 );
		$this->on_update = static function () {
			return [
				'error'    => '',
				'response' => [
					'failure_list' => [
						[
							'model_id'      => 0,
							'failed_reason' => 'in holiday mode',
						],
					],
				],
			];
		};
		for ( $i = 1; $i <= 3; $i++ ) {
			$this->assertTrue( $this->run_job() );
			$row = $this->db->get_row( 'SELECT * FROM wp_opl_shopee_stock_sync' );
			$this->assertSame( (string) $i, $row['attempts'] );
			$this->assertStringContainsString( 'in holiday mode', $row['last_error'] );
			$this->assertGreaterThan( time() + 200, (int) $row['next_at'] );
			$this->assertTrue( $this->run_job() );
			$this->assertCount( $i, $this->shopee->calls_to( self::UPDATE ), 'Chưa tới giờ thì không thử lại.' );
			$this->db->query( 'UPDATE wp_opl_shopee_stock_sync SET next_at = 0' );
		}
		$this->assertArrayHasKey( StockSync::ALERT, $this->ctx->notifier->all() );

		$this->on_update = null;
		$this->run_job();
		$this->assertSame( 5, $this->live['500:0']['seller'] );
		$this->assertArrayNotHasKey( StockSync::ALERT, $this->ctx->notifier->all() );
		$this->assertSame( '0', $this->db->get_var( 'SELECT attempts FROM wp_opl_shopee_stock_sync' ) );
	}

	/** "error_auth" của update_stock thường là lỗi nghiệp vụ: không được đốt refresh token (chỉ dùng một lần). */
	public function test_a_business_error_auth_does_not_refresh_the_token(): void {
		$pairs = [];
		for ( $i = 1; $i <= 5; $i++ ) {
			$this->woo( 100 + $i, 'SKU' . $i, 5 );
			$this->model( $i, 0, 'SKU' . $i, 2 );
			$pairs[] = [ $i, 0 ];
		}
		$this->repo->enable( self::SHOP, $pairs, time() - 100 );
		$this->on_update = static function () {
			return [
				'error'   => 'product.error_auth',
				'message' => 'No permission to edit',
			];
		};
		try {
			$this->run_job();
			$this->fail( 'Expected exception' );
		} catch ( SyncException $e ) {
			$this->assertNotInstanceOf( ApiException::class, $e );
			$this->assertFalse( $e->is_retryable() );
		}
		$this->assertCount( StockSync::MAX_SAME_ERRORS, $this->shopee->calls_to( self::UPDATE ), 'Cùng một lỗi liên tiếp thì dừng.' );
		$this->assertSame( [], $this->shopee->calls_to( '/api/v2/auth/access_token/get' ) );
		// Hai SKU chưa kịp thử vẫn còn trong hàng đợi.
		$this->assertTrue( $this->job()->has_work() );
		$this->on_update = null;
		$this->assertTrue( $this->run_job() );
		$this->assertSame( [ 2, 2, 2, 5, 5 ], array_column( array_values( $this->live ), 'seller' ) );
	}

	public function test_network_errors_stop_the_run_and_keep_the_work(): void {
		$this->woo( 101, 'SERUM', 5 );
		$this->model( 500, 0, 'SERUM', 2 );
		$this->repo->enable( self::SHOP, [ [ 500, 0 ] ], time() - 100 );
		$this->on_update = static function () {
			return [
				'error'   => 'error_too_many_request',
				'message' => 'Too many requests',
			];
		};
		try {
			$this->run_job();
			$this->fail( 'Expected exception' );
		} catch ( ApiException $e ) {
			$this->assertTrue( $e->is_rate_limited() );
		}
		$this->assertSame( '0', $this->db->get_var( 'SELECT attempts FROM wp_opl_shopee_stock_sync' ) );
		$this->on_update = null;
		$this->assertTrue( $this->run_job() );
		$this->assertSame( 5, $this->live['500:0']['seller'] );
	}

	public function test_reconcile_finds_changes_made_elsewhere(): void {
		$this->woo( 101, 'SERUM', 5 );
		$this->woo( 102, 'KEM', 5 );
		$this->model( 500, 0, 'SERUM', 5 );
		$this->model( 501, 0, 'KEM', 5 );
		$this->repo->enable( self::SHOP, [ [ 500, 0 ], [ 501, 0 ] ], time() - 100 );
		$this->run_job();
		$this->assertSame( 0, $this->job()->reconcile() );

		// Sửa tay ở Seller Center, plugin thấy ở lần quét sản phẩm sau.
		$this->live['500:0']['seller'] = 99;
		$this->db->query( 'UPDATE wp_opl_shopee_models SET stock_seller = 99 WHERE item_id = 500' );
		// Import ghi thẳng bảng Woo, không phát hook.
		$this->db->query( 'UPDATE wp_wc_product_meta_lookup SET stock_quantity = 8 WHERE product_id = 102' );
		$this->assertSame( 2, $this->job()->reconcile() );
		$this->run_job();
		$this->assertSame( 5, $this->live['500:0']['seller'] );
		$this->assertSame( 8, $this->live['501:0']['seller'] );
	}

	public function test_a_promotion_floor_is_not_hammered(): void {
		$this->woo( 101, 'SERUM', 1 );
		$this->model( 500, 0, 'SERUM', 9, [ 'reserved' => 4 ] );
		$this->repo->enable( self::SHOP, [ [ 500, 0 ] ], time() - 100 );
		$this->run_job();
		$this->assertSame( 4, $this->live['500:0']['seller'] );
		$this->assertStringContainsString( 'khuyến mãi', (string) $this->db->get_var( 'SELECT note FROM wp_opl_shopee_stock_sync' ) );
		$this->assertSame( 0, $this->job()->reconcile() );
		// Hết khuyến mãi, tồn Woo đổi: ghi ngay, không chờ.
		$this->live['500:0']['reserved'] = 0;
		$this->woo_change( 101, 1 );
		$this->run_job();
		$this->assertSame( 2, $this->live['500:0']['seller'] );
	}

	public function test_saving_an_order_marks_it_for_the_stock_sync_only_when_it_changed(): void {
		$raw = [
			'order_sn'     => '261216ABC',
			'order_status' => 'UNPAID',
			'create_time'  => time() - 10,
			'update_time'  => time() - 10,
			'currency'     => 'VND',
			'item_list'    => [
				[
					'item_id'                  => 500,
					'model_id'                 => 0,
					'item_name'                => 'Serum',
					'item_sku'                 => 'SERUM',
					'model_quantity_purchased' => 2,
				],
			],
		];
		$this->ctx->orders->save_orders( [ $raw ], self::SHOP );
		$this->assertSame( [ '1' ], $this->db->get_col( 'SELECT stock_dirty FROM wp_opl_shopee_orders' ) );
		$this->assertSame( 2, $this->repo->order_lines( self::SHOP, [ '261216ABC' ] )['261216ABC']['500:0']['qty'] );
		$this->db->query( 'UPDATE wp_opl_shopee_orders SET stock_dirty = 0' );
		$this->ctx->orders->save_orders( [ $raw ], self::SHOP );
		$this->assertSame( [ '0' ], $this->db->get_col( 'SELECT stock_dirty FROM wp_opl_shopee_orders' ) );
		$raw['order_status'] = 'READY_TO_SHIP';
		$this->ctx->orders->save_orders( [ $raw ], self::SHOP );
		$this->assertSame( [ '1' ], $this->db->get_col( 'SELECT stock_dirty FROM wp_opl_shopee_orders' ) );
	}

	public function test_product_sync_keeps_the_seller_stock(): void {
		$base = [
			'item_id'       => 700,
			'item_name'     => 'Toner',
			'item_sku'      => 'TONER',
			'item_status'   => 'NORMAL',
			'has_model'     => false,
			'stock_info_v2' => [
				'summary_info' => [
					'total_reserved_stock'  => 3,
					'total_available_stock' => 3,
				],
				'seller_stock' => [ [ 'stock' => 20 ] ],
			],
		];
		$this->ctx->products->save_item( $base, null, null, self::SHOP );
		$row = $this->db->get_row( 'SELECT stock_seller, stock_available, stock_reserved FROM wp_opl_shopee_models WHERE item_id = 700' );
		$this->assertSame( [ '20', '3', '3' ], array_values( (array) $row ) );
		$this->assertSame( 20, StockSync::known_stock( (array) $row )['seller'] );
		$this->assertSame( 3, StockSync::known_stock( [ 'stock_available' => '3' ] )['seller'] );
	}

	public function test_comparison_list(): void {
		$this->woo( 101, 'SERUM', 5 );
		$this->woo( 102, 'KEM', 7 );
		$this->model( 500, 0, 'SERUM', 5 );
		$this->model( 501, 0, 'KEM', 1 );
		$this->model( 502, 0, 'LA', 1 );
		$this->repo->enable( self::SHOP, [ [ 500, 0 ] ], time() );
		$rows = ( new StockList() )->rows( self::SHOP, 1 );
		$this->assertCount( 3, $rows );
		$by = array_column( $rows, null, 'sku' );
		$this->assertTrue( $by['SERUM']['on'] );
		$this->assertSame( [ 5, 5, 4, true ], [ $by['SERUM']['woo_qty'], $by['SERUM']['shopee'], $by['SERUM']['target'], $by['SERUM']['differs'] ] );
		$this->assertFalse( $by['KEM']['on'] );
		$this->assertSame( WooStock::PROBLEMS['missing'], $by['LA']['problem'] );
		$this->assertNull( $by['LA']['target'] );
		$this->assertSame( [ 'KEM' ], array_column( StockList::filter( $rows, 'off' ), 'sku' ) );
		$this->assertSame( [ 'LA' ], array_column( StockList::filter( $rows, 'problem' ), 'sku' ) );
		$this->assertSame( [ 'KEM' ], array_column( StockList::filter( $rows, '', 'kem' ), 'sku' ) );
		$this->assertCount( 2, StockList::filter( $rows, 'diff' ) );
		$this->assertSame( [], $this->shopee->calls );
	}

	/* ---------- Shopee giả lập ---------- */

	/**
	 * @param array<string,mixed> $params Query or body.
	 * @return array<string,mixed>
	 */
	public function shopee( string $path, array $params ): array {
		if ( '/api/v2/product/get_item_base_info' === $path ) {
			$list = [];
			foreach ( explode( ',', (string) $params['item_id_list'] ) as $item_id ) {
				$models = $this->models_of( (int) $item_id );
				if ( ! $models ) {
					continue;
				}
				$has_model = ! isset( $models[0] );
				$base      = [
					'item_id'     => (int) $item_id,
					'item_status' => reset( $models )['status'],
					'has_model'   => $has_model,
				];
				$list[]    = $has_model ? $base : $base + [ 'stock_info_v2' => self::stock_info( $models[0] ) ];
			}
			return self::ok( [ 'item_list' => $list ] );
		}
		if ( '/api/v2/product/get_model_list' === $path ) {
			$list = [];
			foreach ( $this->models_of( (int) $params['item_id'] ) as $model_id => $live ) {
				$list[] = [
					'model_id'      => $model_id,
					'stock_info_v2' => self::stock_info( $live ),
				];
			}
			return self::ok( [ 'model' => $list ] );
		}
		if ( self::UPDATE === $path ) {
			$answer = $this->on_update ? call_user_func( $this->on_update, $params['item_id'], $params['stock_list'] ) : null;
			if ( null !== $answer ) {
				return $answer;
			}
			foreach ( $params['stock_list'] as $row ) {
				$this->live[ $params['item_id'] . ':' . $row['model_id'] ]['seller'] = $row['seller_stock'][0]['stock'];
			}
			return self::ok( [ 'failure_list' => [] ] );
		}
		$this->fail( 'API không mong đợi: ' . $path );
	}

	private static function ok( array $response ): array {
		return [
			'error'    => '',
			'response' => $response,
		];
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function models_of( int $item_id ): array {
		$out = [];
		foreach ( $this->live as $key => $live ) {
			[ $item, $model ] = array_map( 'intval', explode( ':', $key ) );
			if ( $item === $item_id ) {
				$out[ $model ] = $live;
			}
		}
		return $out;
	}

	private static function stock_info( array $live ): array {
		$seller = [];
		foreach ( $live['locations'] as $i => $location ) {
			$seller[] = [
				'location_id' => $location,
				'stock'       => 0 === $i ? $live['seller'] : 0,
			];
		}
		return [
			'summary_info' => [
				'total_reserved_stock'  => $live['reserved'],
				'total_available_stock' => max( 0, $live['seller'] - $live['reserved'] ),
			],
			'seller_stock' => $seller,
		];
	}

	/* ---------- Dữ liệu ---------- */

	private function job(): StockSync {
		return new StockSync( $this->ctx, $this->settings, new WooStock( [ $this, 'woo_change' ] ) );
	}

	private function run_job(): bool {
		$this->ctx->save_state( 'orders_incremental', [ 'last_to' => time() ] );
		return $this->job()->run(
			time() + 20,
			function () {
				$this->fail( 'Đơn đang mới, không cần đồng bộ lại.' );
			}
		);
	}

	private function woo( int $id, string $sku, ?int $qty, string $type = 'product', int $parent = 0, string $status = 'publish' ): void {
		$this->db->insert( 'wp_posts', [ 'ID' => $id, 'post_type' => $type, 'post_parent' => $parent, 'post_status' => $status ] );
		$this->db->insert( 'wp_wc_product_meta_lookup', [ 'product_id' => $id, 'sku' => $sku, 'stock_quantity' => $qty ] );
	}

	/**
	 * What wc_update_product_stock() does: change the quantity, then fire the stock hook.
	 *
	 * @return array{old:int,new:int}|null
	 */
	public function woo_change( int $id, int $delta ): ?array {
		$old = $this->woo_qty( $id );
		if ( null === $old ) {
			return null;
		}
		$this->db->query( "UPDATE wp_wc_product_meta_lookup SET stock_quantity = stock_quantity + {$delta} WHERE product_id = {$id}" );
		$this->repo->mark_woo( $id );
		return [
			'old' => $old,
			'new' => $old + $delta,
		];
	}

	private function woo_qty( int $id ): ?int {
		$qty = $this->db->get_var( "SELECT stock_quantity FROM wp_wc_product_meta_lookup WHERE product_id = {$id}" );
		return null === $qty ? null : (int) $qty;
	}

	private function model( int $item_id, int $model_id, string $sku, int $seller, array $extra = [] ): void {
		$live                                   = array_merge(
			[
				'seller'    => $seller,
				'reserved'  => 0,
				'locations' => [ '' ],
				'status'    => 'NORMAL',
			],
			$extra
		);
		$this->live[ "{$item_id}:{$model_id}" ] = $live;
		$stock                                  = ItemMapper::live_stock( [ 'stock_info_v2' => self::stock_info( $live ) ] );
		if ( ! $this->db->get_var( "SELECT COUNT(*) FROM wp_opl_shopee_items WHERE item_id = {$item_id}" ) ) {
			$this->db->insert( 'wp_opl_shopee_items', [ 'shop_id' => self::SHOP, 'item_id' => $item_id, 'item_name' => 'SP ' . $item_id, 'item_status' => $live['status'] ] );
		}
		$this->db->insert(
			'wp_opl_shopee_models',
			[
				'shop_id'         => self::SHOP,
				'item_id'         => $item_id,
				'model_id'        => $model_id,
				'sku'             => $sku,
				'stock_seller'    => $stock['seller'],
				'stock_available' => $stock['available'],
				'stock_reserved'  => $stock['reserved'],
			]
		);
	}

	/**
	 * A new order: Shopee lowers its stock at once, like the real one.
	 *
	 * @param array<int,array{0:int,1:int,2:string,3:int}> $lines item, model, SKU, quantity.
	 */
	private function order( string $sn, string $status, array $lines, ?int $created = null ): void {
		$created = $created ?? time();
		$this->db->insert( 'wp_opl_shopee_orders', [ 'shop_id' => self::SHOP, 'order_sn' => $sn, 'order_status' => $status, 'create_time' => $created, 'update_time' => $created, 'synced_at' => time(), 'stock_dirty' => 1 ] );
		foreach ( $lines as $i => $line ) {
			$this->db->insert( 'wp_opl_shopee_order_items', [ 'shop_id' => self::SHOP, 'order_sn' => $sn, 'line_no' => $i, 'item_id' => $line[0], 'model_id' => $line[1], 'sku' => $line[2], 'quantity' => $line[3] ] );
			$this->live[ $line[0] . ':' . $line[1] ]['seller'] -= $line[3];
		}
	}

	/**
	 * @param array<string,mixed> $data More columns.
	 */
	private function order_status( string $sn, string $status, array $data = [] ): void {
		$this->db->update(
			'wp_opl_shopee_orders',
			array_merge(
				$data,
				[
					'order_status' => $status,
					'update_time'  => time() + 1,
					'stock_dirty'  => 1,
				]
			),
			[ 'order_sn' => $sn ]
		);
		if ( 'CANCELLED' === $status ) {
			foreach ( $this->db->get_results( "SELECT item_id, model_id, quantity FROM wp_opl_shopee_order_items WHERE order_sn = '{$sn}'" ) as $line ) {
				$this->live[ $line['item_id'] . ':' . $line['model_id'] ]['seller'] += (int) $line['quantity'];
			}
		}
	}

	/**
	 * @return array<int,array{0:string,1:?string,2:?string}> kind, old, new; oldest first.
	 */
	private function history(): array {
		$out = [];
		foreach ( $this->db->get_results( 'SELECT kind, old_qty, new_qty FROM wp_opl_shopee_stock_log ORDER BY id' ) as $row ) {
			$out[] = [ $row['kind'], $row['old_qty'], $row['new_qty'] ];
		}
		return $out;
	}
}
