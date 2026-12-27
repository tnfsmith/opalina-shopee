<?php
/**
 * Writing a changed set of variations: what is sent, what happens when Shopee refuses, is late or does not answer.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\VariationWriter;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Tests\Support\FakeShopee;
use Opalina\ShopeeSync\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

final class VariationWriterTest extends TestCase {

	const TIERS = '/api/v2/product/update_tier_variation';
	const ADD   = '/api/v2/product/add_model';

	/** @var SqliteWpdb */
	private $db;

	/** @var object|null */
	private $saved_wpdb;

	/** @var FakeShopee */
	private $shopee;

	/** @var array<int,array<string,mixed>> Models of the listing. */
	private $models;

	/** @var string[] Options of the listing. */
	private $options = [ 'Mặt dây', '50cm' ];

	/** @var array<int,array{0:string[],1:array<int,array<string,mixed>>}> What Shopee still shows, one for each time it is asked. */
	private $late = [];

	/** @var array<string,array<string,mixed>|string> path => answer instead of doing it. */
	private $answers = [];

	/** @var int Shopee chưa thấy lựa chọn mới chừng này lần thêm phân loại. */
	private $slow = 0;

	/** @var array<int,array<string,mixed>> Rows of get_item_promotion. */
	private $promos = [];

	protected function setUp(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'Cần pdo_sqlite.' );
		}
		$this->saved_wpdb            = $GLOBALS['wpdb'] ?? null;
		$this->db                    = new SqliteWpdb();
		$GLOBALS['wpdb']             = $this->db;
		$GLOBALS['opl_test_options'] = [ 'woocommerce_manage_stock' => 'yes' ];
		$GLOBALS['opl_test_meta']    = [];
		$this->db->create_tables( [ 'items', 'models', 'orders', 'order_items', 'stock_sync', 'stock_moves', 'stock_log', 'stock_rules', 'log' ] );
		$this->db->exec( 'CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_type TEXT, post_parent INTEGER DEFAULT 0, post_status TEXT DEFAULT \'publish\')' );
		$this->db->exec( 'CREATE TABLE wp_wc_product_meta_lookup (product_id INTEGER PRIMARY KEY, sku TEXT COLLATE NOCASE DEFAULT \'\', stock_quantity REAL NULL)' );
		foreach ( [ 201 => [ 'P-C42', 9 ], 202 => [ 'P-C', 1 ], 203 => [ 'P-X', null ] ] as $id => $unit ) {
			$this->db->insert( 'wp_posts', [ 'ID' => $id, 'post_type' => 'product_variation', 'post_parent' => 200 ] );
			$this->db->insert( 'wp_wc_product_meta_lookup', [ 'product_id' => $id, 'sku' => $unit[0], 'stock_quantity' => $unit[1] ] );
		}
		$this->models = [
			11 => self::model( 11, 0, 'P-M', 2149000, 5 ),
			12 => self::model( 12, 1, 'P-C50', 2900000, 3 ),
		];
		$this->shopee = new FakeShopee( [ $this, 'answer' ] );
		foreach ( [ 11, 12 ] as $id ) {
			$this->db->insert( 'wp_opl_shopee_stock_sync', [ 'shop_id' => FakeShopee::SHOP, 'item_id' => 5, 'model_id' => $id, 'since' => 1 ] );
		}
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb']             = $this->saved_wpdb;
		$GLOBALS['opl_test_options'] = [];
	}

	private static function model( int $id, int $index, string $sku, int $price, int $stock ): array {
		return [
			'model_id'      => $id,
			'tier_index'    => [ $index ],
			'model_sku'     => $sku,
			'price_info'    => [ [ 'original_price' => $price, 'current_price' => $price ] ],
			'stock_info_v2' => [
				'summary_info' => [ 'total_available_stock' => $stock, 'total_reserved_stock' => 0 ],
				'seller_stock' => [ [ 'location_id' => 'VNZ', 'stock' => $stock ] ],
			],
		];
	}

	/** Shopee giả. */
	public function answer( string $path, array $data ) {
		if ( isset( $this->answers[ $path ] ) ) {
			return $this->answers[ $path ];
		}
		switch ( $path ) {
			case '/api/v2/product/get_item_base_info':
				return [ 'response' => [ 'item_list' => [ [ 'item_id' => 5, 'item_name' => 'Mặt dây', 'item_status' => 'NORMAL', 'has_model' => true ] ] ] ];
			case '/api/v2/product/get_item_extra_info':
				return [ 'response' => [ 'item_list' => [] ] ];
			case '/api/v2/product/get_model_list':
				[ $options, $models ] = $this->late ? array_shift( $this->late ) : [ $this->options, $this->models ];
				$list                 = [];
				foreach ( $options as $name ) {
					$list[] = [ 'option' => $name ];
				}
				return [ 'response' => [ 'tier_variation' => [ [ 'name' => 'Loại', 'option_list' => $list ] ], 'model' => array_values( $models ) ] ];
			case self::TIERS:
				if ( isset( $data['standardise_tier_variation'] ) ) {
					return [ 'error' => 'product.error_param', 'message' => 'standardise_tier_variation is not supported' ];
				}
				$this->options = array_column( $data['tier_variation'][0]['option_list'], 'option' );
				$left          = [];
				foreach ( $data['model_list'] as $row ) {
					$left[ $row['model_id'] ] = [ 'tier_index' => $row['tier_index'] ] + $this->models[ $row['model_id'] ];
				}
				$this->models = $left;
				return [ 'response' => [] ];
			case '/api/v2/product/get_item_promotion':
				return [ 'response' => [ 'success_list' => [ [ 'item_id' => 5, 'promotion' => $this->promos ] ] ] ];
			case self::ADD:
				if ( $this->slow-- > 0 ) {
					return [ 'error' => 'product.error_param', 'message' => 'Model tier_index error. : model in position [1]' ];
				}
				foreach ( $data['model_list'] as $i => $row ) {
					$this->models[ 21 + $i ] = self::model( 21 + $i, $row['tier_index'][0], $row['model_sku'], $row['original_price'], $row['seller_stock'][0]['stock'] );
				}
				return [ 'response' => [] ];
		}
		return [ 'error' => 'error_not_found', 'message' => $path ];
	}

	private function writer(): VariationWriter {
		return new VariationWriter( $this->shopee->context(), 2, null, 0 );
	}

	/** @return array<string,mixed> */
	private static function unit( string $sku, string $name, int $price = 2548000 ): array {
		return [ 'id' => 201, 'name' => $name, 'sku' => $sku, 'price' => $price, 'stock' => 99, 'photo' => 0 ];
	}

	/** @return string[] SKUs chosen for the stock sync. */
	private function chosen(): array {
		return $this->db->get_col( 'SELECT model_id FROM wp_opl_shopee_stock_sync WHERE item_id = 5 ORDER BY model_id' );
	}

	public function test_an_option_goes_and_two_come(): void {
		$writer     = $this->writer();
		$live       = $writer->live( 5 );
		$this->late = [ [ $this->options, $this->models ], [ $this->options, $this->models ] ]; // Đọc trước khi ghi, rồi một lần Shopee còn trả danh sách cũ.
		$done       = $writer->apply( 5, $live['stamp'], [ '0:1' ], [ self::unit( 'P-C42', 'Combo 42cm' ), self::unit( 'P-C', 'Combo 45cm' ) ], true );
		$this->assertSame( [ 'removed' => 1, 'emptied' => 0, 'added' => 2, 'wrong' => [] ], $done );
		$this->assertCount( 2, $this->shopee->calls_to( self::TIERS ), 'Kiểu mới bị từ chối thì gửi kiểu cũ.' );
		$this->assertSame( [ [ 'model_id' => 11, 'tier_index' => [ 0 ] ] ], $this->shopee->calls_to( self::TIERS )[1]['model_list'] );
		$this->assertSame(
			[
				[ 'tier_index' => [ 1 ], 'original_price' => 2548000, 'model_sku' => 'P-C42', 'seller_stock' => [ [ 'stock' => 7, 'location_id' => 'VNZ' ] ] ],
				[ 'tier_index' => [ 2 ], 'original_price' => 2548000, 'model_sku' => 'P-C', 'seller_stock' => [ [ 'stock' => 0, 'location_id' => 'VNZ' ] ] ],
			],
			$this->shopee->calls_to( self::ADD )[0]['model_list'],
			'Tồn là số website có lúc ghi, trừ số giữ lại.'
		);
		$this->assertSame( [ '11', '21', '22' ], array_map( 'strval', $this->chosen() ), 'Phân loại đã gỡ thôi đồng bộ tồn, phân loại mới được chọn.' );
		$this->assertSame( [ '11', '21', '22' ], array_map( 'strval', $this->db->get_col( 'SELECT model_id FROM wp_opl_shopee_models WHERE item_id = 5 ORDER BY model_id' ) ) );
	}

	public function test_nothing_is_written_when_it_changed_or_the_website_does_not_know_the_stock(): void {
		$writer = $this->writer();
		$stamp  = $writer->live( 5 )['stamp'];
		foreach ( [
			[ 'cu', [ '0:1' ], [], 'đã khác lúc xem trước' ],
			[ $stamp, [], [], 'Chưa chọn gì' ],
			[ $stamp, [], [ self::unit( 'P-X', 'Lạ' ) ], 'chưa cho biết tồn' ],
			[ $stamp, [], [ self::unit( 'KHONG-CO', 'Lạ' ) ], 'chưa cho biết tồn' ],
			[ $stamp, [ '0:0', '0:1' ], [], 'ít nhất một lựa chọn' ],
		] as [ $seen, $gone, $new, $why ] ) {
			try {
				$writer->apply( 5, $seen, $gone, $new );
				$this->fail( $why );
			} catch ( SyncException $e ) {
				$this->assertStringContainsString( $why, $e->getMessage() );
			}
		}
		$this->assertSame( [], array_merge( $this->shopee->calls_to( self::TIERS ), $this->shopee->calls_to( self::ADD ) ) );
		$this->assertCount( 2, $this->chosen() );
	}

	public function test_what_shopee_refuses_is_explained(): void {
		$writer                       = $this->writer();
		$stamp                        = $writer->live( 5 )['stamp'];
		$this->answers[ self::TIERS ] = [ 'error' => 'product.error_cannt_delete_option_in_promotion', 'message' => 'x' ];
		$said                         = $this->said( $writer, $stamp );
		$this->assertStringContainsString( 'chưa có gì đổi', $said );
		$this->assertStringContainsString( 'Kênh Marketing', $said );
		$this->assertCount( 2, $this->chosen() );

		$this->answers = [ self::ADD => [ 'error' => 'product.error_busi', 'message' => 'Giá chênh quá nhiều' ] ];
		$said          = $this->said( $writer, $stamp );
		$this->assertStringContainsString( 'Đã gỡ 1 phân loại. Chưa thêm được phân loại mới. ', $said );
		$this->assertStringContainsString( 'Giá chênh quá nhiều', $said );
		$this->assertStringContainsString( 'đã được bỏ', $said );
		$this->assertSame( [ 'Mặt dây' ], $this->options, 'Không để lại lựa chọn trống.' );
		$this->assertSame( [ 11 ], array_keys( $this->models ) );
		$this->assertCount( 1, $this->shopee->calls_to( self::ADD ), 'Lý do khác thì không thử lại.' );
	}

	public function test_an_empty_option_left_behind_is_used_or_taken_away(): void {
		$this->options = [ 'Mặt dây', '50cm', 'Combo 42cm', 'Combo 45cm' ];
		$writer        = $this->writer();
		$done          = $writer->apply( 5, $writer->live( 5 )['stamp'], [ '0:3' ], [] );
		$this->assertSame( [ 'removed' => 0, 'emptied' => 1, 'added' => 0, 'wrong' => [] ], $done );
		$this->assertSame( [ 'Mặt dây', '50cm', 'Combo 42cm' ], $this->options );
		$this->assertCount( 2, $this->chosen() );

		$before = count( $this->shopee->calls_to( self::TIERS ) );
		$done   = $writer->apply( 5, $writer->live( 5 )['stamp'], [], [ self::unit( 'P-C42', 'Combo 42cm' ) ] );
		$this->assertSame( [ 0, 0, 1, [] ], array_values( $done ) );
		$this->assertCount( $before, $this->shopee->calls_to( self::TIERS ), 'Lựa chọn đã có sẵn, chỉ còn thêm phân loại.' );
	}

	public function test_shopee_gets_time_to_see_the_new_options(): void {
		$writer     = $this->writer();
		$stamp      = $writer->live( 5 )['stamp'];
		$this->slow = 2;
		$done       = $writer->apply( 5, $stamp, [], [ self::unit( 'P-C42', 'Combo 42cm' ) ] );
		$this->assertSame( [ 0, 0, 1, [] ], array_values( $done ) );
		$this->assertCount( 3, $this->shopee->calls_to( self::ADD ) );
		$this->assertSame( [ 11, 12, 21 ], array_keys( $this->models ) );
	}

	public function test_it_does_not_try_for_ever(): void {
		$writer     = $this->writer();
		$stamp      = $writer->live( 5 )['stamp'];
		$this->slow = 9;
		$said       = $this->said( $writer, $stamp );
		$this->assertStringContainsString( 'Các lựa chọn vừa tạo đã được bỏ', $said );
		$this->assertCount( VariationWriter::LOOKS, $this->shopee->calls_to( self::ADD ) );
		$this->assertSame( [ 'Mặt dây' ], $this->options );
	}

	public function test_promotions_that_run_or_will_run_are_told(): void {
		$row          = static function ( string $type, int $id, int $from, int $to, int $model ): array {
			return [ 'promotion_type' => $type, 'promotion_id' => $id, 'model_id' => $model, 'start_time' => $from, 'end_time' => $to ];
		};
		$this->promos = [ $row( 'Deep Discount', 3, 2000, 3000, 11 ), $row( 'Bundle Deal', 2, 500, 1500, 11 ), $row( 'Bundle Deal', 2, 500, 1500, 12 ), $row( 'Discount Promotions', 1, 100, 900, 11 ), $row( 'Voucher', 4, 500, 1500, 11 ) ];
		$this->assertSame(
			[
				[ 'name' => 'Combo khuyến mãi', 'from' => 500, 'to' => 1500, 'runs' => true ],
				[ 'name' => 'Giảm giá sâu (Deep Discount)', 'from' => 2000, 'to' => 3000, 'runs' => false ],
			],
			$this->writer()->promotions( 5, 1000 )
		);
		$this->promos = [];
		$this->assertSame( [], $this->writer()->promotions( 5, 1000 ) );
		$this->answers['/api/v2/product/get_item_promotion'] = [ 'error' => 'error_server', 'message' => 'x' ];
		$this->assertNull( $this->writer()->promotions( 5, 1000 ) );
	}

	public function test_a_lost_answer_is_not_called_a_refusal(): void {
		$writer                       = $this->writer();
		$stamp                        = $writer->live( 5 )['stamp'];
		$this->answers[ self::TIERS ] = '';
		$said                         = $this->said( $writer, $stamp );
		$this->assertStringContainsString( 'chưa rõ Shopee đã nhận chưa', $said );
		$this->assertStringNotContainsString( 'chưa có gì đổi', $said );
	}

	private function said( VariationWriter $writer, string $stamp ): string {
		try {
			$writer->apply( 5, $stamp, [ '0:1' ], [ self::unit( 'P-C42', 'Combo 42cm' ) ] );
		} catch ( SyncException $e ) {
			return $e->getMessage();
		}
		$this->fail( 'Phải báo lỗi.' );
	}

	public function test_orders_that_wait_for_a_variation_are_counted(): void {
		foreach ( [ 'A' => [ 'READY_TO_SHIP', 12 ], 'B' => [ 'COMPLETED', 12 ], 'C' => [ 'UNPAID', 11 ], 'D' => [ 'PROCESSED', 12 ] ] as $sn => $row ) {
			$this->db->insert( 'wp_opl_shopee_orders', [ 'shop_id' => FakeShopee::SHOP, 'order_sn' => $sn, 'order_status' => $row[0], 'create_time' => 1, 'update_time' => 1 ] );
			$this->db->insert( 'wp_opl_shopee_order_items', [ 'shop_id' => FakeShopee::SHOP, 'order_sn' => $sn, 'item_id' => 5, 'model_id' => $row[1] ] );
		}
		$this->assertSame( [ 12 => 2 ], VariationWriter::open_orders( FakeShopee::SHOP, 5, [ 12 ] ) );
		$this->assertSame( [], VariationWriter::open_orders( FakeShopee::SHOP, 5, [] ) );
	}
}
