<?php
/**
 * Creating a product on Shopee, against a small Shopee that can lose answers and refuse things: never two products,
 * never an unfinished one called done.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Catalog\CatalogJob;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Catalog\Matcher;
use Opalina\ShopeeSync\Catalog\ShopeeDraft;
use Opalina\ShopeeSync\Catalog\ShopeeStandard;
use Opalina\ShopeeSync\Catalog\ShopeeWriter;
use Opalina\ShopeeSync\Catalog\SkuMerge;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;
use Opalina\ShopeeSync\Tests\Support\FakeShopee;
use Opalina\ShopeeSync\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

final class CatalogJobTest extends TestCase {

	const SHOP = FakeShopee::SHOP;
	const ADD  = '/api/v2/product/add_item';
	const INIT = '/api/v2/product/init_tier_variation';

	/** @var SqliteWpdb */
	private $db;

	/** @var mixed */
	private $saved_wpdb;

	/** @var FakeShopee */
	private $shopee;

	/** @var Context */
	private $ctx;

	/** @var DraftRepository */
	private $drafts;

	/** @var array<int,array<string,mixed>> item_id => base info + models. */
	private $items = [];

	/** @var int */
	private $uploads = 0;

	/** @var int[] Attachments that do not meet the standard. */
	private $bad_pictures = [];

	/** @var callable|null fn( path, params ): ?array, answers instead of the fake shop. */
	private $on_call;

	protected function setUp(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'Cần pdo_sqlite.' );
		}
		$this->saved_wpdb            = $GLOBALS['wpdb'] ?? null;
		$this->db                    = new SqliteWpdb();
		$GLOBALS['wpdb']             = $this->db;
		$GLOBALS['opl_test_options'] = [ 'woocommerce_manage_stock' => 'yes' ];
		$GLOBALS['opl_test_mail']    = [];
		$GLOBALS['opl_test_meta']    = [];
		$this->db->create_tables( [ 'items', 'models', 'stock_sync', 'stock_moves', 'stock_log', 'stock_rules', 'catalog_drafts', 'log' ] );
		$this->db->exec( 'CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_type TEXT, post_parent INTEGER DEFAULT 0, post_status TEXT DEFAULT \'publish\')' );
		$this->db->exec( 'CREATE TABLE wp_wc_product_meta_lookup (product_id INTEGER PRIMARY KEY, sku TEXT COLLATE NOCASE DEFAULT \'\', stock_quantity REAL NULL)' );
		foreach ( [ 201 => [ 'OPL-PC-AME-6-MAT', 9 ], 202 => [ 'OPL-PC-AME-6-COMBO', 3 ] ] as $id => $unit ) {
			$this->db->insert( 'wp_posts', [ 'ID' => $id, 'post_type' => 'product_variation', 'post_parent' => 200 ] );
			$this->db->insert( 'wp_wc_product_meta_lookup', [ 'product_id' => $id, 'sku' => $unit[0], 'stock_quantity' => $unit[1] ] );
		}
		$this->shopee = new FakeShopee( [ $this, 'shopee' ] );
		$this->ctx    = $this->shopee->context();
		$this->drafts = new DraftRepository();
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb']             = $this->saved_wpdb;
		$GLOBALS['opl_test_options'] = [];
	}

	/** @param array<string,mixed> $change Changes to the data. */
	private function approved( array $change = [] ): int {
		$data           = ShopeeDraft::build(
			CatalogDraftTest::product(),
			ShopeeStandard::learn( CatalogDraftTest::base() ),
			CatalogDraftTest::rules(),
			[
				'price'   => 'sale',
				'percent' => 0,
				'weight'  => 100,
				'size'    => [ 1, 1, 1 ],
				'buffer'  => 1,
			]
		);
		$data['buffer'] = 1;
		$id             = $this->drafts->queue( self::SHOP, DraftRepository::TO_SHOPEE, 200, 'Mặt dây', [], 1 );
		CatalogJob::start( $this->drafts, [ 'id' => $id, 'data' => $change + $data ], DraftRepository::CREATE );
		return $id;
	}

	private function run_job( ?int $deadline = null ): ?int {
		$picture = function ( int $id ): array {
			if ( in_array( $id, $this->bad_pictures, true ) ) {
				throw new SyncException( 'Ảnh #' . $id . ': chỉ có 300×300 px.' );
			}
			return [ 'bytes' . $id, 'image/jpeg', 'anh-' . $id . '.jpg' ];
		};
		$writer  = new ShopeeWriter( $this->ctx, $this->drafts, $picture, 0 );
		return ( new CatalogJob( $this->ctx, new Settings(), $this->drafts, $writer ) )->run( $deadline ?? time() + 20 );
	}

	private function draft( int $id ): array {
		return (array) $this->drafts->get( self::SHOP, $id );
	}

	/** Pretend time went by. */
	private function wait( int $id, int $seconds ): void {
		$draft = $this->draft( $id );
		$draft['data']['progress']['adding_at'] -= $seconds;
		$this->drafts->save( $id, [ 'next_at' => 0 ], $draft['data'] );
	}

	public function test_a_product_is_created_hidden_with_its_variations(): void {
		$id = $this->approved();
		$this->assertNull( $this->run_job(), $this->draft( $id )['error'] );
		$draft = $this->draft( $id );
		$this->assertSame( DraftRepository::DONE, $draft['state'], $draft['error'] );
		$this->assertSame( [], $draft['issues'] );
		$this->assertSame( '1000', (string) $draft['target_id'] );
		$this->assertTrue( $draft['data']['hidden'] );
		$this->assertSame( 2, $this->uploads );

		$add = $this->shopee->calls_to( self::ADD );
		$this->assertCount( 1, $add );
		$this->assertSame( 'UNLIST', $add[0]['item_status'] );
		$this->assertSame( [ 'image_id_list' => [ 'img1', 'img2' ] ], $add[0]['image'] );
		$this->assertSame( [ [ 'stock' => 8 ] ], $add[0]['seller_stock'], 'Tồn Woo lúc tạo (9) trừ 1 giữ lại, không phải số lúc soạn.' );

		$init = $this->shopee->calls_to( self::INIT );
		$this->assertCount( 1, $init );
		$this->assertSame( [ 'OPL-PC-AME-6-MAT', 'OPL-PC-AME-6-COMBO' ], array_column( $init[0]['model'], 'model_sku' ) );
		$this->assertSame( [ [ 0 ], [ 1 ] ], array_column( $init[0]['model'], 'tier_index' ) );
		$this->assertSame( 2, $init[0]['model'][1]['seller_stock'][0]['stock'] );
		$this->assertSame( [ 'Mặt dây', 'Combo Mặt+Dây 42cm' ], array_column( $init[0]['standardise_tier_variation'][0]['variation_option_list'], 'variation_option_name' ) );

		// Hai bên đã nối: có trong danh sách sản phẩm và trong đồng bộ tồn kho.
		$this->assertSame( '2', $this->db->get_var( 'SELECT COUNT(*) FROM wp_opl_shopee_models WHERE item_id = 1000' ) );
		$this->assertSame( [ '1', '2' ], $this->db->get_col( 'SELECT model_id FROM wp_opl_shopee_stock_sync WHERE item_id = 1000 ORDER BY model_id' ) );
		$this->assertSame( '1000', $GLOBALS['opl_test_meta'][200]['_opl_shopee_item_id'] );

		$before = count( $this->shopee->calls );
		$this->assertNull( $this->run_job() );
		$this->assertCount( $before, $this->shopee->calls, 'Xong rồi thì không làm gì nữa.' );
	}

	/** Shopee tạo xong nhưng câu trả lời bị mất: lần sau phải tìm thấy sản phẩm đó, không tạo cái thứ hai. */
	public function test_a_lost_answer_never_makes_a_second_product(): void {
		$id            = $this->approved();
		$this->on_call = function ( string $path, array $params ): ?array {
			if ( self::ADD === $path ) {
				$this->add( $params );
				throw new ApiException( 'transport', 'timeout' );
			}
			return null;
		};
		$this->assertGreaterThan( 30, $this->run_job() );
		$this->assertSame( DraftRepository::WAIT, $this->draft( $id )['state'] );
		$this->assertCount( 1, $this->shopee->calls_to( self::ADD ) );

		$this->on_call = null;
		$this->wait( $id, 0 );
		$this->assertNull( $this->run_job() );
		$this->assertSame( DraftRepository::DONE, $this->draft( $id )['state'] );
		$this->assertCount( 1, $this->shopee->calls_to( self::ADD ) );
		$this->assertCount( 1, $this->items );
		$this->assertSame( 2, $this->uploads, 'Ảnh đã tải lên thì không tải lại.' );
	}

	/** Câu trả lời mất mà Shopee cũng chưa tạo: chờ cho chắc rồi mới gửi lại. */
	public function test_it_is_sent_again_only_after_waiting(): void {
		$id            = $this->approved();
		$this->on_call = static function ( string $path ): ?array {
			if ( self::ADD === $path ) {
				throw new ApiException( 'transport', 'timeout' );
			}
			return null;
		};
		$this->run_job();
		$this->on_call = null;
		$this->wait( $id, 10 );
		$this->run_job();
		$this->assertCount( 1, $this->shopee->calls_to( self::ADD ) );
		$this->assertStringContainsString( 'chưa rõ kết quả', $this->draft( $id )['error'] );
		// Người dùng không xếp lại từ đầu được khi kết quả chưa rõ.
		$this->assertSame( 0, $this->drafts->queue( self::SHOP, DraftRepository::TO_SHOPEE, 200, 'x', [], 1 ) );
		$this->wait( $id, ShopeeWriter::LOST_AFTER );
		$this->assertNull( $this->run_job() );
		$this->assertCount( 2, $this->shopee->calls_to( self::ADD ) );
		$this->assertSame( DraftRepository::DONE, $this->draft( $id )['state'] );
		$this->assertCount( 1, $this->items );
	}

	public function test_a_refusal_is_shown_and_can_be_tried_again(): void {
		$id            = $this->approved();
		$this->on_call = static function ( string $path ): ?array {
			return self::ADD === $path ? [
				'error'   => 'product.error_param',
				'message' => 'weight is wrong',
			] : null;
		};
		$this->assertNull( $this->run_job() );
		$draft = $this->draft( $id );
		$this->assertSame( DraftRepository::ERROR, $draft['state'] );
		$this->assertStringContainsString( 'weight is wrong', $draft['error'] );
		$this->assertFalse( DraftRepository::started( $draft['data'] ), 'Shopee trả lời rõ là không tạo.' );

		$this->on_call = null;
		CatalogJob::retry( $this->drafts, $draft );
		$this->assertNull( $this->run_job() );
		$this->assertSame( DraftRepository::DONE, $this->draft( $id )['state'] );
		$this->assertSame( 2, $this->uploads );
	}

	/** Phân loại bị từ chối sau khi sản phẩm đã có: làm tiếp trên sản phẩm đó. */
	/** Một ảnh hỏng không giữ cả sản phẩm lại, nhưng không có ảnh nào thì không tạo. */
	public function test_a_picture_below_the_standard_is_left_out(): void {
		$pictures           = CatalogDraftTest::product()['images'];
		$this->bad_pictures = [ $pictures[0] ];
		$id                 = $this->approved();
		$this->run_job();
		$draft = $this->draft( $id );
		$this->assertSame( DraftRepository::DONE, $draft['state'], $draft['error'] );
		$this->assertSame( [ 'img1' ], $this->shopee->calls_to( '/api/v2/product/add_item' )[0]['image']['image_id_list'] );
		$this->assertStringContainsString( 'Bỏ một ảnh không đạt chuẩn. Ảnh #' . $pictures[0], implode( ' ', array_column( $draft['issues'], 'text' ) ) );
	}

	public function test_no_good_picture_means_no_product(): void {
		$this->bad_pictures = CatalogDraftTest::product()['images'];
		$id                 = $this->approved();
		$this->run_job();
		$draft = $this->draft( $id );
		$this->assertSame( DraftRepository::ERROR, $draft['state'] );
		$this->assertStringContainsString( 'Không có ảnh nào gửi được lên Shopee', $draft['error'] );
		$this->assertSame( [], $this->shopee->calls_to( '/api/v2/product/add_item' ) );
	}

	public function test_variations_refused_continue_on_the_same_product(): void {
		$id            = $this->approved();
		$this->on_call = static function ( string $path ): ?array {
			return self::INIT === $path ? [
				'error'   => 'product.error_busi',
				'message' => 'price gap',
			] : null;
		};
		$this->run_job();
		$draft = $this->draft( $id );
		$this->assertSame( [ DraftRepository::ERROR, '1000' ], [ $draft['state'], (string) $draft['target_id'] ] );
		$this->assertTrue( DraftRepository::started( $draft['data'] ) );
		$this->on_call = null;
		CatalogJob::retry( $this->drafts, $draft );
		$this->run_job();
		$this->assertSame( DraftRepository::DONE, $this->draft( $id )['state'] );
		$this->assertCount( 1, $this->shopee->calls_to( self::ADD ) );
	}

	/** Shopee ghi phân loại chậm vài giây: đọc lại sau, không báo nhầm là thiếu và không tạo phân loại lần hai. */
	public function test_variations_that_appear_late_are_waited_for(): void {
		$id            = $this->approved();
		$late          = false;
		$this->on_call = static function ( string $path ) use ( &$late ): ?array {
			$late = $late || self::INIT === $path;
			return $late && '/api/v2/product/get_model_list' === $path ? self::ok( [ 'model' => [] ] ) : null;
		};
		$this->assertGreaterThan( 30, $this->run_job() );
		$draft = $this->draft( $id );
		$this->assertSame( DraftRepository::WAIT, $draft['state'] );
		$this->assertStringContainsString( 'chưa ghi xong phân loại', $draft['error'] );
		$this->on_call = null;
		$this->wait( $id, 0 );
		$this->assertNull( $this->run_job() );
		$this->assertSame( [ DraftRepository::DONE, [] ], [ $this->draft( $id )['state'], $this->draft( $id )['issues'] ] );
		$this->assertCount( 1, $this->shopee->calls_to( self::INIT ) );
		$this->assertCount( 1, $this->shopee->calls_to( self::ADD ) );
	}

	public function test_old_shops_get_the_old_kind_of_variations(): void {
		$id            = $this->approved();
		$this->on_call = static function ( string $path, array $params ): ?array {
			return self::INIT === $path && isset( $params['standardise_tier_variation'] ) ? [
				'error'   => 'product.error_param',
				'message' => 'unknown field',
			] : null;
		};
		$this->run_job();
		$this->assertSame( DraftRepository::DONE, $this->draft( $id )['state'], $this->draft( $id )['error'] );
		$this->assertSame( [ [ 'option' => 'Mặt dây' ], [ 'option' => 'Combo Mặt+Dây 42cm' ] ], $this->shopee->calls_to( self::INIT )[1]['tier_variation'][0]['option_list'] );
	}

	public function test_running_out_of_time_is_not_an_error(): void {
		$id = $this->approved();
		$this->assertSame( 0, $this->run_job( time() - 1 ) );
		$this->assertSame( 1, $this->uploads );
		$draft = $this->draft( $id );
		$this->assertSame( [ DraftRepository::WAIT, '' ], [ $draft['state'], $draft['error'] ] );
		$this->assertArrayNotHasKey( 'tries', $draft['data'] );
		$this->assertNull( $this->run_job() );
		$this->assertSame( 2, $this->uploads );
		$this->assertSame( DraftRepository::DONE, $this->draft( $id )['state'] );
	}

	/** Lượt chạy chết hẳn (máy chủ giết tiến trình) vẫn đếm là một lần thử, không lặp mãi. */
	public function test_a_run_that_dies_is_counted(): void {
		$id = $this->approved();
		for ( $i = 0; $i < CatalogJob::MAX_TRIES; $i++ ) {
			$this->assertNotNull( $this->drafts->take( self::SHOP, time(), 300 ) );
			$this->assertNull( $this->drafts->take( self::SHOP, time(), 300 ), 'Đang có người làm thì lượt khác không lấy.' );
			$this->drafts->save( $id, [ 'next_at' => 0 ] );
		}
		$this->run_job();
		$this->assertSame( DraftRepository::ERROR, $this->draft( $id )['state'] );
		$this->assertSame( [], $this->shopee->calls );
	}

	/* ---------- Ghép SKU ---------- */

	public function test_skus_are_written_only_where_they_differ(): void {
		$this->run_created();
		$this->shopee->calls = [];
		$merge               = new SkuMerge( $this->ctx );
		$this->assertSame( 0, $merge->to_shopee( 1000, [ 1 => 'OPL-PC-AME-6-MAT' ] ) );
		$this->assertSame( 1, $merge->to_shopee( 1000, [ 1 => 'OPL-PC-AME-6-MAT', 2 => 'MOI' ] ) );
		$this->assertSame(
			[
				[
					'item_id' => 1000,
					'model'   => [
						[
							'model_id'  => 2,
							'model_sku' => 'MOI',
						],
					],
				],
			],
			$this->shopee->calls_to( '/api/v2/product/update_model' )
		);
		$this->assertSame( 'MOI', $this->db->get_var( 'SELECT sku FROM wp_opl_shopee_models WHERE item_id = 1000 AND model_id = 2' ) );
		$this->expectExceptionMessage( 'trùng SKU' );
		$merge->to_shopee( 1000, [ 1 => 'moi' ] );
	}

	/** Gian hàng thật có sẵn nhiều phân loại trùng SKU: phải sửa được từng phần. */
	public function test_skus_that_are_already_doubled_can_be_repaired_in_parts(): void {
		$this->run_created();
		foreach ( [ 1, 2, 3, 4 ] as $id ) {
			$this->items[1000]['models'][ $id ]              = $this->items[1000]['models'][1];
			$this->items[1000]['models'][ $id ]['model_id']  = $id;
			$this->items[1000]['models'][ $id ]['model_sku'] = 'CHUNG';
		}
		$merge = new SkuMerge( $this->ctx );
		// Phân loại 1 và 2 là cùng một món trên Woo, 3 và 4 chưa rõ nên để nguyên.
		$this->assertSame( 2, $merge->to_shopee( 1000, [ 1 => 'MAT', 2 => 'MAT' ] ) );
		$this->assertSame( [ 'MAT', 'MAT', 'CHUNG', 'CHUNG' ], array_column( $this->items[1000]['models'], 'model_sku' ) );
		$this->expectExceptionMessage( 'trùng SKU' );
		$merge->to_shopee( 1000, [ 3 => 'mat' ] );
	}

	public function test_typed_skus_reach_the_listing_and_its_variations(): void {
		$this->run_created();
		$was                 = $this->items[1000]['base']['item_sku'];
		$merge               = new SkuMerge( $this->ctx );
		$this->shopee->calls = [];
		$this->assertSame( 0, $merge->typed( 1000, $was, [ 1 => 'OPL-PC-AME-6-MAT', 2 => '' ] ) );
		$this->assertSame( [ [], [] ], [ $this->shopee->calls_to( '/api/v2/product/update_item' ), $this->shopee->calls_to( '/api/v2/product/update_model' ) ], 'Ô không sửa hoặc để trống thì không ghi.' );
		$this->assertSame( 2, $merge->typed( 1000, ' OPL-PC-AME-9 ', [ 1 => 'OPL-PC-AME-6-MAT', 2 => 'OPL-PC-AME-6-C50' ] ) );
		$this->assertSame( [ [ 'item_id' => 1000, 'item_sku' => 'OPL-PC-AME-9' ] ], $this->shopee->calls_to( '/api/v2/product/update_item' ) );
		$this->assertSame( [ 'OPL-PC-AME-6-MAT', 'OPL-PC-AME-6-C50' ], array_column( $this->items[1000]['models'], 'model_sku' ) );
		$this->assertSame( 'OPL-PC-AME-9', $this->db->get_var( 'SELECT item_sku FROM wp_opl_shopee_items WHERE item_id = 1000' ), 'Bản lưu trong plugin theo ngay.' );
	}

	/** Gặp thật ngày 2026-12-26: Shopee nhận SKU xong thì báo gọi quá nhanh, plugin tưởng là chưa ghi. */
	public function test_shopee_being_busy_after_the_write_is_no_failure(): void {
		$this->run_created();
		$wrote         = false;
		$this->on_call = static function ( string $path ) use ( &$wrote ): ?array {
			$busy  = $wrote && '/api/v2/product/get_item_base_info' === $path;
			$wrote = $wrote || '/api/v2/product/update_model' === $path;
			return $busy ? [
				'error'   => 'error_rate_limit',
				'message' => 'Too fast.',
			] : null;
		};
		$merge         = new SkuMerge( $this->ctx );
		$this->assertSame( 1, $merge->to_shopee( 1000, [ 2 => 'MOI' ] ) );
		$sku           = 'SELECT sku FROM wp_opl_shopee_models WHERE item_id = 1000 AND model_id = 2';
		$this->assertNotSame( 'MOI', $this->db->get_var( $sku ) );
		$this->on_call = null;
		$this->assertSame( 0, $merge->to_shopee( 1000, [ 2 => 'MOI' ] ) );
		$this->assertSame( 'MOI', $this->db->get_var( $sku ), 'Bấm lại thì không ghi nữa, nhưng bản lưu trong plugin phải theo Shopee.' );
	}

	public function test_typed_skus_are_all_checked_before_the_first_is_written(): void {
		$this->run_created();
		$this->shopee->calls = [];
		foreach ( [ [ 'CÓ DẤU', [] ], [ '', [ 1 => 'OPL-A-B', 2 => 'mã có cách' ] ], [ '', [ 1 => 'opl-moi', 2 => 'OPL-MOI' ] ], [ '', [ 2 => 'opl-pc-ame-6-mat' ] ], [ '', [ 9 => 'OPL-A-B' ] ], [ str_repeat( 'A', 101 ), [] ] ] as [ $own, $skus ] ) {
			try {
				( new SkuMerge( $this->ctx ) )->typed( 1000, $own, $skus );
				$this->fail( 'Expected exception' );
			} catch ( SyncException $e ) {
				$this->assertSame( [ [], [] ], [ $this->shopee->calls_to( '/api/v2/product/update_item' ), $this->shopee->calls_to( '/api/v2/product/update_model' ) ] );
			}
		}
	}

	private function run_created(): void {
		$id = $this->approved();
		$this->run_job();
		$this->assertSame( DraftRepository::DONE, $this->draft( $id )['state'], $this->draft( $id )['error'] );
	}

	public function test_bad_skus_are_refused_before_asking_shopee_to_write(): void {
		$this->run_created();
		foreach ( [ [ 1 => '' ], [ 9 => 'A' ], [ 1 => str_repeat( 'A', 101 ) ] ] as $skus ) {
			try {
				( new SkuMerge( $this->ctx ) )->to_shopee( 1000, $skus );
				$this->fail( 'Expected exception' );
			} catch ( SyncException $e ) {
				$this->assertSame( [], $this->shopee->calls_to( '/api/v2/product/update_model' ) );
			}
		}
		$this->assertSame( Matcher::BAD, 'bad' );
	}

	/* ---------- Shopee giả lập ---------- */

	private function add( array $params ): int {
		$id                 = 1000 + count( $this->items );
		$this->items[ $id ] = [
			'base'   => [
				'item_id'       => $id,
				'item_name'     => $params['item_name'],
				'item_sku'      => $params['item_sku'],
				'item_status'   => $params['item_status'],
				'has_model'     => false,
				'create_time'   => time(),
				'update_time'   => time(),
				'stock_info_v2' => [ 'seller_stock' => $params['seller_stock'] ],
			],
			'tiers'  => [],
			'models' => [],
		];
		return $id;
	}

	/**
	 * @param array<string,mixed> $params Query or body.
	 * @return array<string,mixed>
	 */
	public function shopee( string $path, array $params ): array {
		$answer = $this->on_call ? call_user_func( $this->on_call, $path, $params ) : null;
		if ( null !== $answer ) {
			return $answer;
		}
		switch ( $path ) {
			case '/api/v2/media_space/upload_image':
				return self::ok( [ 'image_info' => [ 'image_id' => 'img' . ( ++$this->uploads ) ] ] );
			case self::ADD:
				return self::ok( [ 'item_id' => $this->add( $params ) ] );
			case '/api/v2/product/get_item_list':
				return self::ok( [ 'item' => array_map( static function ( $id ) { return [ 'item_id' => $id, 'item_status' => 'UNLIST' ]; }, array_keys( $this->items ) ) ] );
			case '/api/v2/product/get_item_base_info':
				return self::ok( [ 'item_list' => array_column( array_intersect_key( $this->items, array_flip( explode( ',', (string) $params['item_id_list'] ) ) ), 'base' ) ] );
			case '/api/v2/product/get_item_extra_info':
				return self::ok( [ 'item_list' => [] ] );
			case '/api/v2/product/get_model_list':
				$item = $this->items[ (int) $params['item_id'] ];
				return $item['models'] ? self::ok( [ 'tier_variation' => $item['tiers'], 'model' => array_values( $item['models'] ) ] ) : [ 'error' => 'product.error_not_exist', 'message' => 'no model' ];
			case self::INIT:
				$item = &$this->items[ (int) $params['item_id'] ];
				foreach ( $params['model'] as $i => $model ) {
					$item['models'][ $i + 1 ] = [
						'model_id'      => $i + 1,
						'tier_index'    => $model['tier_index'],
						'model_sku'     => $model['model_sku'],
						'stock_info_v2' => [ 'seller_stock' => $model['seller_stock'] ],
					];
				}
				$item['base']['has_model'] = true;
				return self::ok( [] );
			case '/api/v2/product/update_model':
				foreach ( $params['model'] as $model ) {
					$this->items[ (int) $params['item_id'] ]['models'][ $model['model_id'] ]['model_sku'] = $model['model_sku'];
				}
				return self::ok( [] );
			case '/api/v2/product/update_item':
				$this->items[ (int) $params['item_id'] ]['base']['item_sku'] = $params['item_sku'];
				return self::ok( [] );
		}
		$this->fail( 'API không mong đợi: ' . $path );
	}

	private static function ok( array $response ): array {
		return [
			'error'    => '',
			'response' => $response,
		];
	}
}
