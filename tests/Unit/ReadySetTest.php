<?php
/**
 * Sets the owner approved: a file is only taken for the picture its name says, only a complete set is used, and the
 * sentences about the photos change with the pictures and nothing else does.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\Decor\DecorConfig;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\Frames;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Catalog\Decor\ReadyWords;
use Opalina\ShopeeSync\Catalog\Decor\StoreFiles;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

final class ReadySetTest extends TestCase {

	/** Câu thật trong các bài Shopee, ba cách viết. */
	const SHOPEE = [
		'Ảnh do shop tự chụp trên mẫu thật, màu có thể chênh nhẹ tùy màn hình.',
		'Ảnh do shop tự chụp trên mẫu thật, màu sắc có thể chênh nhẹ tùy ánh sáng và màn hình.',
		'Toàn bộ ảnh do Opalina tự chụp trên mẫu thật, màu hiển thị có thể chênh nhẹ tùy màn hình.',
	];

	/** @var mixed */
	private $was;

	protected function setUp(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'Cần pdo_sqlite.' );
		}
		$this->was       = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = new SqliteWpdb();
		$GLOBALS['wpdb']->create_tables( [ 'decor_sets' ] );
		ReadySet::forget();
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->was;
		ReadySet::forget();
	}

	/** @param int[] $slots Numbers. */
	private static function has( int $id, array $slots, string $style = ReadySet::STYLE ): void {
		foreach ( $slots as $slot ) {
			$hash = md5( $id . '-' . $slot );
			$GLOBALS['wpdb']->insert(
				Tables::name( 'decor_sets' ),
				[
					'style'     => $style,
					'item_id'   => $id,
					'slot'      => ReadySet::number( $slot ),
					'made_key'  => ReadySet::key( $hash, $id ),
					'hash'      => $hash,
					'bytes'     => 1000,
					'path'      => 'bo-anh-duyet/' . $id . '/' . $slot . '.jpg',
					'store'     => 'kho',
					'stored_at' => 1,
				]
			);
		}
		ReadySet::forget();
	}

	private static function row( int $item, int ...$products ): array {
		$list = array_map(
			static function ( int $id ): array {
				return [ 'id' => $id ];
			},
			$products
		);
		return [
			'item'     => [ 'id' => $item ],
			'products' => $list,
			'members'  => count( $list ) > 1 ? $list : [],
			'web'      => $item === $products[0],
			'photos'   => [ 11, 12, 13 ],
		];
	}

	public function test_file_names(): void {
		foreach ( [
			'1525-01.jpg'                  => [ 1525, 1 ],
			'1525-1.jpg'                   => [ 1525, 1 ],
			'1525_09-bao-hanh.jpg'         => [ 1525, 9 ],
			'1525-10-bang-size.jpg'        => [ 1525, 10 ],
			'54863586985-02 (1).jpg'       => [ 54863586985, 2 ],
		] as $name => $found ) {
			$this->assertSame( $found, ReadySet::parse( $name ), $name );
		}
		foreach ( [ '01.jpg', 'bong-tai-1525-01.jpg', '1525.jpg', '1525-00.jpg', '1525-11.jpg', '1525-011.jpg', '1525-T78.zip' ] as $name ) {
			try {
				ReadySet::parse( $name );
				$this->fail( $name );
			} catch ( SyncException $e ) {
				$this->assertStringContainsString( 'ví dụ 1525-01.jpg', $e->getMessage() );
			}
		}
	}

	public function test_only_a_complete_set_is_used(): void {
		self::has( 1525, range( 1, 8 ) );
		$this->assertSame( 'thiếu tấm 09', ReadySet::lacks( ReadySet::all()[1525] ) );
		$this->assertSame( 0, ReadySet::of( self::row( 900, 1525 ), 'woo' ) );
		self::has( 1525, [ 9 ] );
		$this->assertSame( '', ReadySet::lacks( ReadySet::all()[1525] ) );
		$this->assertSame( [ 1525, 1525 ], [ ReadySet::of( self::row( 900, 1525 ), 'woo' ), ReadySet::of( self::row( 900, 1525 ), 'shopee' ) ] );
		$twice            = ReadySet::all()[1525];
		$twice[5]['hash'] = $twice[3]['hash'];
		$this->assertSame( 'tấm 05 giống hệt tấm 03', ReadySet::lacks( $twice ) );
		self::has( 1526, range( 1, 9 ), 'chin' );
		$this->assertArrayNotHasKey( 1526, ReadySet::all(), 'Ảnh plugin ghép không phải ảnh đã duyệt.' );
	}

	/** Bài bán nhiều sản phẩm không được mượn bộ của một món: khách sẽ tưởng chỉ bán món đó. */
	public function test_whose_set_a_side_shows(): void {
		self::has( 1525, range( 1, 10 ) );
		$group = self::row( 900, 1525, 1526 );
		$this->assertSame( [ 0, false ], [ ReadySet::of( $group, 'shopee' ), ReadySet::whole( $group ) ] );
		self::has( 900, range( 1, 9 ) );
		$this->assertSame( [ 900, true ], [ ReadySet::of( $group, 'shopee' ), ReadySet::whole( $group ) ] );
		$this->assertSame( [ 900, 1525 ], [ ReadySet::of( self::row( 900, 1525 ), 'shopee' ), ReadySet::of( self::row( 900, 1525 ), 'woo' ) ], 'Bài Shopee có bộ riêng thì dùng bộ đó.' );
		$web = self::row( 1525, 1525 );
		$this->assertSame( [ 1525, true ], [ ReadySet::of( $web, 'woo' ), ReadySet::whole( $web ) ] );
		$this->assertFalse( ReadySet::whole( self::row( 901, 1527 ) ) );
	}

	public function test_without_an_approved_set_nothing_is_drawn_in_its_place(): void {
		self::has( 1525, range( 1, 9 ) );
		$none = 'chưa có Bộ 9 Ảnh đã duyệt';
		$this->assertSame( '', DecorRows::below( self::row( 900, 1525 ), 'both', true ) );
		$this->assertSame( $none, DecorRows::below( self::row( 901, 1526 ), 'both', true ) );
		$this->assertSame( $none, DecorRows::below( self::row( 1526, 1526 ), 'shopee', true ), 'Sản phẩm chỉ có trên website thì xét bộ của website.' );
		$this->assertSame( $none, DecorRows::below( self::row( 900, 1525, 1526 ), 'shopee', true ), 'Bài bán hai sản phẩm phải có bộ riêng.' );
		$this->assertSame( [ 901 ], array_keys( ReadySet::missing( [ 900 => self::row( 900, 1525 ), 901 => self::row( 901, 1526 ) ] ) ) );
	}

	public function test_the_size_chart_stays_on_the_website(): void {
		self::has( 1525, range( 1, 10 ) );
		$row    = self::row( 900, 1525 );
		$shopee = ReadySet::specs( $row, 'chin', 'shopee' );
		$woo    = ReadySet::specs( $row, 'chin', 'woo' );
		$this->assertCount( 9, $shopee );
		$this->assertCount( 10, $woo );
		$this->assertSame( [ Frames::COVER, Frames::VIEW, Frames::CLOSE, Frames::SPEC, Frames::VIEW, Frames::VIEW, Frames::VIEW, Frames::GIFT, Frames::CARE, Frames::SIZE ], array_column( $woo, 'kind' ) );
		$this->assertSame( array_column( $shopee, 'key' ), array_slice( array_column( $woo, 'key' ), 0, 9 ), 'Hai sàn dùng cùng tệp.' );
		$this->assertCount( 10, array_unique( array_column( $woo, 'key' ) ) );
		$this->assertNotSame( ReadySet::key( 'x', 1525 ), ReadySet::key( 'x', 1526 ), 'Tấm gói quà giống nhau của hai món vẫn là hai ảnh, không lẫn ảnh gốc.' );
		$this->assertSame( [ [ 11, 12, 13 ], [ 12, 13, 11 ], [ 13, 11, 12 ], [ 11, 12, 13 ] ], array_slice( array_column( $woo, 'sources' ), 0, 4 ), 'Tấm nào cũng nhớ đủ ảnh gốc.' );
		$this->assertSame( [], ReadySet::turned( [], 3 ) );
	}

	public function test_a_picture_has_to_fit_both_sides_as_it_is(): void {
		$jpg = static function ( int $width, int $height, string $type = 'jpeg' ): string {
			ob_start();
			call_user_func( 'image' . $type, imagecreatetruecolor( $width, $height ) );
			return (string) ob_get_clean();
		};
		ReadySet::check( $jpg( 2000, 2000 ) );
		foreach ( [
			'không phải ảnh JPG' => $jpg( 2000, 2000, 'png' ),
			'2000 × 1500'        => $jpg( 2000, 1500 ),
			'800 × 800'          => $jpg( 800, 800 ),
			'2100 × 2100'        => $jpg( 2100, 2100 ),
			'nặng hơn 2 MB'      => $jpg( 2000, 2000 ) . str_repeat( ' ', 2100000 ),
		] as $why => $bytes ) {
			try {
				ReadySet::check( $bytes );
				$this->fail( $why );
			} catch ( SyncException $e ) {
				$this->assertStringContainsString( $why, $e->getMessage() );
			}
		}
	}

	public function test_the_book_of_the_bucket_knows_them(): void {
		$audit = [
			'files'  => 9,
			'bytes'  => 9000,
			'again'  => 0,
			'photos' => [],
			'extra'  => 0,
		];
		$this->assertStringContainsString( 'Đủ, không thiếu tệp nào', StoreFiles::said( $audit ), 'Kết quả kiểm kê của bản cũ vẫn đọc được.' );
		$said = StoreFiles::said( $audit + [ 'healed' => 2, 'ready' => [ '#1525 tấm 03' ] ] );
		$this->assertStringContainsString( 'Thiếu 2 ảnh đã duyệt, đã cất lại từ Thư viện website.', $said );
		$this->assertStringContainsString( 'Mất ảnh đã duyệt #1525 tấm 03, cần tải lên lại.', $said );
		$this->assertStringNotContainsString( 'Đủ', $said );
	}

	public function test_sentences_on_shopee(): void {
		foreach ( self::SHOPEE as $sentence ) {
			$text = "Giao hàng: Nội thành 1-2 ngày, các tỉnh 2-4 ngày. {$sentence}\nCảm ơn bạn.";
			$new  = ReadyWords::shopee( $text, 'moi', 5000 );
			$this->assertSame( "Giao hàng: Nội thành 1-2 ngày, các tỉnh 2-4 ngày. Ảnh trong bài là ảnh minh họa, dựng theo mẫu thật. Màu có thể chênh nhẹ tùy ánh sáng và màn hình. Món trong ảnh gói quà chỉ minh họa cách gói.\nCảm ơn bạn.", $new );
			$this->assertSame( [ true, false, true, false ], [ ReadyWords::wrong( $text ), ReadyWords::wrong( $new ), ReadyWords::told( $new ), ReadyWords::told( $text ) ] );
			$this->assertSame( $new, ReadyWords::shopee( $new, 'moi', 5000 ), 'Chạy lại không đổi gì.' );
		}
	}

	/** Hai bài gộp đang dài hơn 5.000 ký tự: câu mới không được làm bài dài thêm. */
	public function test_a_text_that_is_full_does_not_grow(): void {
		foreach ( self::SHOPEE as $sentence ) {
			foreach ( [ 'da', 'moi', DecorConfig::MIXED ] as $line ) {
				$text = str_repeat( 'a', 5000 ) . ' ' . $sentence;
				$new  = ReadyWords::shopee( $text, $line, mb_strlen( $text ) );
				$this->assertLessThanOrEqual( mb_strlen( $text ) + 20, mb_strlen( $new ) );
				$this->assertTrue( ReadyWords::told( $new ) );
			}
		}
	}

	public function test_sentences_on_the_website(): void {
		$html = '<li>Sản phẩm y hình, do Opalina tự chụp trên mẫu thật.</li><p>Toàn bộ ảnh trên trang là ảnh do Opalina tự chụp trên mẫu thật, không dùng ảnh dựng. Màu sắc hiển thị có thể chênh nhẹ tùy màn hình của mỗi thiết bị. Opalina cam kết giao đúng sản phẩm như mô tả và hình ảnh.</p><iframe src="x"></iframe>';
		$new  = ReadyWords::woo( $html, 'Bông Tai Nụ Citrine 4 Li', 'da' );
		$this->assertSame( '<li>Giao đúng mẫu bông tai trong ảnh. Ảnh trên trang là ảnh minh họa, dựng theo mẫu thật.</li><p>Ảnh trên trang là ảnh minh họa, dựng theo mẫu thật. Đá thiên nhiên mỗi viên một sắc, nên màu có thể chênh nhẹ so với ảnh và tùy màn hình. Món trong ảnh gói quà chỉ minh họa cách gói. Opalina cam kết giao đúng mẫu bông tai như mô tả.</p><iframe src="x"></iframe>', $new );
		$this->assertFalse( ReadyWords::wrong( $new ) );
		$this->assertSame( $new, ReadyWords::woo( $new, 'Bông Tai Nụ Citrine 4 Li', 'da' ) );
		$this->assertStringContainsString( 'mẫu sản phẩm trong ảnh', ReadyWords::woo( $html, 'Quà tặng', 'moi' ) );
		$this->assertSame( '<p>Bài khác.</p>', ReadyWords::woo( '<p>Bài khác.</p>', 'Nhẫn', 'moi' ), 'Không có câu quen thì không đụng tới.' );
	}
}
