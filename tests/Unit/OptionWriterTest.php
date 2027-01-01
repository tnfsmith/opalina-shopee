<?php
/**
 * Pictures of variations: what is sent to Shopee, what stays as it is, and what happens when Shopee refuses, is late,
 * does not answer, or shows something else than the owner saw.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\Decor\OptionPhotos;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Catalog\OptionRows;
use Opalina\ShopeeSync\Catalog\OptionWriter;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Tests\Support\FakeShopee;
use Opalina\ShopeeSync\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

final class OptionWriterTest extends TestCase {

	const TIERS  = '/api/v2/product/update_tier_variation';
	const UPLOAD = '/api/v2/media_space/upload_image';

	/** @var mixed */
	private $was;

	/** @var FakeShopee */
	private $shopee;

	/** @var array<string,string> Option => picture on Shopee. */
	private $images = [
		'Mặt dây'    => 'cu-1',
		'Combo 42cm' => 'cu-2',
		'Combo 45cm' => 'cu-3',
	];

	/** @var array<int,array<string,string>> What Shopee still shows, one for each time it is asked. */
	private $late = [];

	/** @var string[] Answers instead of doing it, "ghi" = do it but answer with a lost connection. */
	private $refuse = [];

	/** @var int */
	private $sent = 0;

	/** @var int */
	private $price = 700000;

	protected function setUp(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'Cần pdo_sqlite.' );
		}
		$this->was                   = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb']             = new SqliteWpdb();
		$GLOBALS['opl_test_options'] = [];
		$GLOBALS['opl_test_meta']    = [];
		$GLOBALS['wpdb']->create_tables( [ 'items', 'models', 'catalog_drafts', 'decor_sets', 'log' ] );
		foreach ( [ 'mat', 'combo' ] as $name ) {
			$GLOBALS['wpdb']->insert(
				Tables::name( 'decor_sets' ),
				[ 'style' => OptionPhotos::STYLE, 'item_id' => 0, 'slot' => $name, 'made_key' => md5( $name . 'k' ), 'hash' => md5( $name ), 'bytes' => 9, 'path' => 'anh-phan-loai/' . $name . '.jpg', 'store' => 'kho', 'stored_at' => 1 ]
			);
		}
		OptionPhotos::forget();
		ReadySet::forget();
		$this->shopee = new FakeShopee( [ $this, 'answer' ] );
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb']             = $this->was;
		$GLOBALS['opl_test_options'] = [];
		OptionPhotos::forget();
		ReadySet::forget();
	}

	/** Shopee giả. */
	public function answer( string $path, array $data ) {
		switch ( $path ) {
			case '/api/v2/product/get_item_base_info':
				return [ 'response' => [ 'item_list' => [ [ 'item_id' => 5, 'item_name' => 'Mặt dây', 'item_status' => 'NORMAL', 'has_model' => true ] ] ] ];
			case '/api/v2/product/get_item_extra_info':
				return [ 'response' => [ 'item_list' => [] ] ];
			case '/api/v2/product/get_model_list':
				$images  = $this->late ? array_shift( $this->late ) : $this->images;
				$options = [];
				$models  = [];
				foreach ( $images as $name => $image ) {
					$models[]  = [ 'model_id' => 11 + count( $models ), 'tier_index' => [ count( $models ) ], 'model_sku' => 'P-' . count( $models ), 'price_info' => [ [ 'original_price' => $this->price, 'current_price' => $this->price ] ] ];
					$options[] = [ 'variation_option_id' => 70 + count( $options ), 'variation_option_name' => $name, 'image_id' => $image ];
				}
				return [ 'response' => [ 'standardise_tier_variation' => [ [ 'variation_id' => 7, 'variation_group_id' => 0, 'variation_name' => 'Loại', 'variation_option_list' => $options ] ], 'model' => $models ] ];
			case self::UPLOAD:
				return [ 'response' => [ 'image_info' => [ 'image_id' => 'moi-' . ++$this->sent ] ] ];
			case self::TIERS:
				$no = $this->refuse ? array_shift( $this->refuse ) : '';
				if ( '' === $no || 'ghi' === $no ) {
					$this->images = array_column( $data['standardise_tier_variation'][0]['variation_option_list'], 'image_id', 'variation_option_name' );
				}
				return '' === $no ? [ 'response' => [] ] : ( 'ghi' === $no ? [ 'error' => 'error_server', 'message' => 'timeout' ] : [ 'error' => $no, 'message' => 'Item is in promotion.' ] );
		}
		return [ 'error' => 'error_not_found', 'message' => $path ];
	}

	/** The owner presses the button on what is there now. */
	private function press( bool $back = false ): array {
		$now = [];
		foreach ( $this->images as $name => $image ) {
			$now[ $name ] = [ $name, $image ];
		}
		$drafts = new DraftRepository();
		$row    = OptionRows::row( 'shopee', 5, 'Mặt dây', 'NORMAL', $now, [ 'Mặt dây' => 'mat', 'Combo 42cm' => 'combo', 'Combo 45cm' => 'combo' ], $drafts->options( FakeShopee::SHOP )[5] ?? null, '' );
		self::assertTrue( ( new OptionRows( FakeShopee::SHOP ) )->queue( $row, $back, 1 ) );
		return (array) $drafts->find( FakeShopee::SHOP, DraftRepository::OPTION, 5 );
	}

	private function run_it( array $draft ): ?int {
		$writer = new OptionWriter(
			$this->shopee->context(),
			new DraftRepository(),
			static function ( string $name ): string {
				return 'tệp ' . $name;
			}
		);
		return $writer->run( (array) ( new DraftRepository() )->get( FakeShopee::SHOP, (int) $draft['id'] ), time() + 60 );
	}

	private static function saved(): array {
		return (array) ( new DraftRepository() )->find( FakeShopee::SHOP, DraftRepository::OPTION, 5 );
	}

	public function test_only_pictures_change_and_the_old_ones_come_back(): void {
		self::assertNull( $this->run_it( $this->press() ) );
		self::assertSame( [ 'Mặt dây' => 'moi-1', 'Combo 42cm' => 'moi-2', 'Combo 45cm' => 'moi-2' ], $this->images, 'Hai phân loại chung một ảnh thì chỉ gửi một lần' );
		$body = $this->shopee->calls_to( self::TIERS )[0];
		self::assertSame( [ 'item_id', 'model_list', 'standardise_tier_variation' ], array_keys( $body ) );
		self::assertSame( [ [ 'model_id' => 11, 'tier_index' => [ 0 ] ], [ 'model_id' => 12, 'tier_index' => [ 1 ] ], [ 'model_id' => 13, 'tier_index' => [ 2 ] ] ], $body['model_list'], 'Mọi phân loại đều được giữ' );
		self::assertSame( [ 70, 71, 72 ], array_column( $body['standardise_tier_variation'][0]['variation_option_list'], 'variation_option_id' ) );
		$draft = self::saved();
		self::assertSame( [ DraftRepository::DONE, [] ], [ $draft['state'], $draft['issues'] ] );

		$row = OptionRows::row( 'shopee', 5, '', 'NORMAL', [ 'Mặt dây' => [ 'Mặt dây', 'moi-1' ], 'Khác' => [ 'Khác', 'x' ] ], [ 'Mặt dây' => 'mat', 'Đã gỡ' => 'mat' ], $draft, '' );
		self::assertSame( [ 0, 1, true ], [ $row['todo'], $row['back'], $row['options']['Mặt dây']['done'] ], 'Đổi rồi thì không đòi đổi lại' );
		self::assertCount( 2, $row['notes'], 'Nói rõ phân loại chưa gán và phân loại không còn' );

		self::assertNull( $this->run_it( $this->press( true ) ) );
		self::assertSame( [ 'cu-1', 'cu-2', 'cu-3' ], array_values( $this->images ) );
		self::assertSame( [ [], [], true ], [ self::saved()['data']['before'], self::saved()['data']['mine'], self::saved()['data']['undone'] ] );
	}

	public function test_shopee_shows_the_old_pictures_for_a_while(): void {
		$old        = $this->images;
		$draft      = $this->press();
		$this->late = [ $old, $old, $old ];
		self::assertSame( OptionWriter::PAUSE, $this->run_it( $draft ), 'Ghi xong mà còn thấy ảnh cũ thì chờ' );
		self::assertNull( $this->run_it( $draft ) );
		self::assertCount( 1, $this->shopee->calls_to( self::TIERS ), 'Chờ thì không ghi lại' );
		self::assertSame( [], self::saved()['issues'] );
	}

	public function test_refused_because_of_a_promotion(): void {
		$this->refuse = [ 'product.error_cannt_edit_in_promotion' ];
		$draft        = $this->press();
		try {
			$this->run_it( $draft );
			self::fail( 'Phải báo lỗi' );
		} catch ( SyncException $e ) {
			self::assertStringContainsString( 'chưa có gì đổi', $e->getMessage() );
			self::assertStringContainsString( 'Kênh Marketing', $e->getMessage() );
			self::assertFalse( $e->is_retryable() );
		}
		self::assertSame( 'cu-1', $this->images['Mặt dây'] );
		$row = OptionRows::row( 'shopee', 5, '', 'NORMAL', [ 'Mặt dây' => [ 'Mặt dây', 'cu-1' ] ], [ 'Mặt dây' => 'mat' ], [ 'state' => DraftRepository::ERROR ] + self::saved(), '' );
		self::assertSame( [ 1, 0 ], [ $row['todo'], $row['back'] ], 'Vẫn cần đổi, và không có gì để khôi phục' );
	}

	public function test_a_lost_answer_is_not_written_twice(): void {
		$this->refuse = [ 'ghi' ];
		$draft        = $this->press();
		try {
			$this->run_it( $draft );
			self::fail( 'Phải báo lỗi' );
		} catch ( SyncException $e ) {
			self::assertTrue( $e->is_retryable() );
		}
		self::assertNull( $this->run_it( $draft ) );
		self::assertCount( 1, $this->shopee->calls_to( self::TIERS ) );
		self::assertCount( 2, $this->shopee->calls_to( self::UPLOAD ) );
		self::assertSame( [ 'cu-1', 'cu-2', 'cu-3' ], array_values( self::saved()['data']['before'] ), 'Ảnh cũ vẫn được nhớ' );
	}

	public function test_nothing_is_written_when_it_changed_since(): void {
		$draft                   = $this->press();
		$this->images['Mặt dây'] = 'tay';
		try {
			$this->run_it( $draft );
			self::fail( 'Phải báo lỗi' );
		} catch ( SyncException $e ) {
			self::assertStringContainsString( 'đã khác lúc xem trước', $e->getMessage() );
		}
		self::assertSame( [ [], [] ], [ $this->shopee->calls_to( self::UPLOAD ), $this->shopee->calls_to( self::TIERS ) ] );
	}

	public function test_every_option_needs_a_picture(): void {
		$draft                = $this->press();
		$this->images['Mới'] = '';
		$this->expectExceptionMessage( 'mọi phân loại đều có ảnh' );
		$this->run_it( $draft );
	}

	public function test_the_list_of_the_owner(): void {
		self::assertSame( [ 1, 1 ], OptionPhotos::assign( '{"shopee":{"5":{"Mặt dây":"mat"}},"website":{"30":{"31":"combo"}},"alt":{"mat":"Mặt dây"}}' ) );
		foreach ( [ '', '[]', '{"shopee":{"5":{"Mặt dây":"../x"}}}', '{"website":{"30":{"abc":"mat"}}}' ] as $bad ) {
			try {
				OptionPhotos::assign( $bad );
				self::fail( 'Không được nhận ' . $bad );
			} catch ( SyncException $e ) {
				self::assertSame( [ 5 => [ 'Mặt dây' => 'mat' ] ], OptionPhotos::assigned()['shopee'], 'Bảng cũ còn nguyên' );
			}
		}
		self::assertSame( 'mat-1530', OptionPhotos::parse( 'mat-1530.jpg' ) );
		foreach ( [ 'mat-1530.png', 'Mat.jpg', '1530-01.jpg', 'bia-1520.jpg', 'mat 1530.jpg' ] as $bad ) {
			try {
				OptionPhotos::parse( $bad );
				self::fail( 'Không được nhận ' . $bad );
			} catch ( SyncException $e ) {
				self::assertStringContainsString( 'Tên tệp', $e->getMessage() );
			}
		}
		self::assertNull( OptionPhotos::find( 'bia-1520' ), 'Chưa có bộ đã duyệt thì chưa có ảnh bìa' );
		self::assertSame( [], ( new DraftRepository() )->all( FakeShopee::SHOP ) );
	}

	public function test_not_shown_among_the_drafts(): void {
		$this->press();
		self::assertSame( [], ( new DraftRepository() )->all( FakeShopee::SHOP ) );
		self::assertNotNull( ( new DraftRepository() )->next_in( FakeShopee::SHOP, time() ), 'Vẫn được làm ở nền' );
	}

	public function test_a_space_too_many_is_still_the_same_option(): void {
		$list = [
			'1 đôi xanh lá 4 li' => 'doi-4',
			'1 đôi đỏ 4 li'      => 'do-4',
			'Hộp quà'            => 'hop',
		];
		$this->assertSame(
			[
				'1 đôi đỏ 4 li'       => 'do-4',
				'Hộp quà'             => 'hop',
				'1 đôi xanh lá  4 li' => 'doi-4',
			],
			OptionRows::named( $list, [ '1 đôi xanh lá  4 li', '1 đôi đỏ 4 li' ] ),
			'Tên trên Shopee có hai dấu cách vẫn nhận ảnh; tên Shopee không có thì để nguyên để trang báo.'
		);
		$two = [ '1 đôi xanh lá  4 li', "1 đôi xanh lá\u{00a0}4 li" ];
		$this->assertSame( $list, OptionRows::named( $list, $two ), 'Hai tên cùng giống thì không đoán.' );
	}
}
