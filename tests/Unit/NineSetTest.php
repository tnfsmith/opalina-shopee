<?php
/**
 * The set of nine: which photo answers which question, and never a word the product does not say of itself.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\Decor\DecorConfig;
use Opalina\ShopeeSync\Catalog\Decor\DecorPlan;
use Opalina\ShopeeSync\Catalog\Decor\Frames;
use Opalina\ShopeeSync\Catalog\Decor\NineSet;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use PHPUnit\Framework\TestCase;

final class NineSetTest extends TestCase {

	const RING  = 'Nhẫn Moissanite Trắng 7 Li (Kèm GRA) – Bạc S925 Xi Bạch Kim';
	const KINDS = [ 'cover', 'view', 'close', 'pair', 'angles', 'spec', 'size', 'gift', 'care' ];

	protected function setUp(): void {
		delete_option( DecorConfig::OPTION );
		$GLOBALS['opl_test_meta']  = [];
		$GLOBALS['opl_test_files'] = [];
	}

	/** Like "cover:1 view:2". */
	private static function said( array $roles, array $kinds, int $close = 0, int $max = 9 ): string {
		return implode(
			' ',
			array_map(
				static function ( array $step ): string {
					return $step['kind'] . ':' . implode( ',', $step['sources'] );
				},
				NineSet::arrange( array_keys( $roles ), $roles, array_fill_keys( $kinds, [] ), $close, $max )
			)
		);
	}

	public function test_a_product_with_every_photo(): void {
		$roles = [ 1 => 'item', 2 => 'item', 3 => 'worn', 4 => 'set', 5 => 'box' ];
		$this->assertSame( 'cover:1 view:3 close:1 pair:1,2 view:4 spec:1 size:1 gift:1 care:1', str_replace( 'angles:1,2,3', 'pair:1,2', self::said( $roles, self::KINDS, 1 ) ) );
		$this->assertStringContainsString( 'angles:1,2,3', self::said( $roles, self::KINDS, 1 ), 'Hai ảnh món hàng thì thêm ảnh đeo cho đủ ba góc.' );
		$this->assertStringContainsString( 'gift:1 view:5 care:1', self::said( $roles, self::KINDS, 1, 0 ), 'Ảnh chụp trong hộp của món hàng đứng riêng, ngay sau gói quà.' );
	}

	public function test_what_is_missing_is_left_out(): void {
		$this->assertSame( 'cover:1 gift:1 care:1', self::said( [ 1 => 'item' ], [ 'cover', 'view', 'pair', 'angles', 'gift', 'care' ] ) );
		$this->assertSame( 'cover:1', self::said( [ 1 => 'other' ], [ 'cover' ] ) );
		$this->assertSame( '', self::said( [], self::KINDS ) );
	}

	public function test_never_more_than_allowed_and_nothing_lost_without_a_limit(): void {
		$names = array_keys( PhotoRole::LABELS );
		foreach ( range( 1, 12 ) as $many ) {
			$roles = [];
			foreach ( range( 1, $many ) as $i ) {
				$roles[ $i ] = $names[ ( $i * 7 + $many ) % count( $names ) ];
			}
			foreach ( range( 1, 12 ) as $max ) {
				$list = NineSet::arrange( array_keys( $roles ), $roles, array_fill_keys( self::KINDS, [] ), 1, $max );
				$this->assertLessThanOrEqual( $max, count( $list ), "$many ảnh, tối đa $max" );
				$this->assertSame( 'cover', $list[0]['kind'] );
			}
			$all   = NineSet::arrange( array_keys( $roles ), $roles, array_fill_keys( self::KINDS, [] ), 1, 0 );
			$shown = array_unique( array_merge( ...array_column( $all, 'sources' ) ) );
			sort( $shown );
			$this->assertSame( array_keys( $roles ), $shown, 'Website: ảnh nào cũng phải được bày.' );
			// Website giữ thứ tự của lần trước: xếp lại từ các ảnh gốc lấy theo đúng thứ tự đó thì không đổi gì nữa.
			$order = array_values( array_unique( array_merge( ...array_column( $all, 'sources' ) ) ) );
			$once  = NineSet::arrange( $order, $roles, array_fill_keys( self::KINDS, [] ), 1, 0 );
			$order = array_values( array_unique( array_merge( ...array_column( $once, 'sources' ) ) ) );
			$this->assertSame( $once, NineSet::arrange( $order, $roles, array_fill_keys( self::KINDS, [] ), 1, 0 ), "$many ảnh: xếp lại lần nữa phải y nguyên." );
		}
	}

	public function test_words_say_what_the_photo_shows(): void {
		foreach ( [
			'Nhẫn Moissanite Trắng'            => 'Đeo thật trên tay',
			'Mặt Dây Garnet 4 Li'              => 'Đeo thật trên cổ',
			'Lắc Tay Cỏ 4 Lá'                  => 'Đeo thật trên cổ tay',
			'Bông Tai Ngọc Trai (mẫu 2 nhẫn)'  => 'Đeo thật trên tai',
			'Hộp Nhung'                        => 'Đeo thật',
		] as $name => $title ) {
			$this->assertSame( $title, NineSet::caption( Frames::VIEW, PhotoRole::WORN, $name, 'x' )['t'], $name );
		}
		$this->assertSame( 'Cận cảnh viên đá', NineSet::caption( Frames::CLOSE, '', self::RING, 'x' )['t'] );
		$this->assertSame( 'Cận cảnh ngọc trai', NineSet::caption( Frames::CLOSE, '', 'Mặt Dây Ngọc Trai Biển', 'x' )['t'] );
		$this->assertSame( 'Cận cảnh chi tiết', NineSet::caption( Frames::CLOSE, '', 'Dây Chuyền Bạc Trơn', 'x' )['t'] );
	}

	public function test_the_table_only_has_facts_of_the_product(): void {
		$line  = ( new DecorConfig() )->lines()['moi'];
		$facts = [
			[ 'name' => 'Chất liệu', 'values' => [ 'Bạc S925 xi bạch kim' ] ],
			[ 'name' => 'Đá chủ', 'values' => [ 'Moissanite Trắng' ] ],
			[ 'name' => 'Nguồn gốc đá', 'values' => [ 'Đá nhân tạo trong phòng thí nghiệm (Lab-created, có GRA)' ] ],
			[ 'name' => 'Giác cắt', 'values' => [ 'Round Cut' ] ],
		];
		$table = NineSet::table( $facts, $line );
		$this->assertSame( [ 'Chất liệu', 'Bạc S925 xi bạch kim', 'Đá chủ', 'Moissanite Trắng' ], [ $table['n0'], $table['v0'], $table['n1'], $table['v1'] ] );
		$this->assertContains( 'Tròn (Round Cut)', $table );
		$this->assertCount( 2 * NineSet::ROWS, $table );
		$this->assertSame( [], NineSet::table( array_slice( $facts, 0, 2 ), $line ), 'Hai thuộc tính thì không đủ để làm bảng.' );
		foreach ( $table as $words ) {
			$this->assertLessThanOrEqual( NineSet::MAX_VALUE, mb_strlen( $words ) );
		}
	}

	public function test_sizes_only_for_what_can_be_ordered(): void {
		$this->assertSame( [ 'size' ], NineSet::measures( self::RING, [ 'Size 8', 'Size 9', 'Size 10' ] ) );
		$this->assertSame( [], NineSet::measures( self::RING, [ 'Size 8' ] ) );
		$this->assertSame( [ 'chain' ], NineSet::measures( 'Mặt Dây Garnet', [ 'Combo (Mặt + Dây 42cm)', 'Combo (Mặt + Dây 45cm)' ] ) );
		$this->assertSame( [], NineSet::measures( 'Mặt Dây Garnet', [ 'Dây 42cm' ] ) );
		$this->assertSame( [], NineSet::measures( 'Lắc Tay', [ 'Dây 42cm', 'Dây 45cm' ] ) );
	}

	public function test_the_fourth_promise_is_not_said_twice(): void {
		foreach ( ( new DecorConfig() )->lines() as $id => $line ) {
			$four = NineSet::promises( $line );
			$this->assertCount( 4, $four, $id );
			$this->assertCount( 4, array_unique( array_column( $four, 1 ) ), $id );
		}
		$this->assertSame( [], NineSet::promises( [] ) );
	}

	public function test_the_stone_fills_the_picture_from_nearby(): void {
		$slot = [ 'w' => 1000, 'h' => 1000 ];
		$at   = NineSet::zoom( 2400, 2400, [ 0.5, 0.25, 0.2 ], $slot );
		$this->assertNotNull( $at );
		$this->assertEqualsWithDelta( 2.1, $at[2], 0.01, 'Viên đá rộng 20% ảnh, phóng tới 42% khung.' );
		$this->assertEqualsWithDelta( 50.0, $at[0], 0.1 );
		$this->assertLessThan( 10.0, $at[1], 'Viên đá ở phía trên thì nhìn lên trên.' );
		$this->assertNull( NineSet::zoom( 900, 900, [ 0.5, 0.5, 0.1 ], $slot ), 'Ảnh nhỏ thì phóng vào chỉ thấy vỡ.' );
		$this->assertNull( NineSet::zoom( 2400, 2400, [ 0.5, 0.5, 0.9 ], $slot ), 'Viên đá đã chiếm gần hết ảnh.' );
		$this->assertNull( NineSet::zoom( 0, 0, [ 0.5, 0.5, 0.2 ], $slot ) );
	}

	public function test_the_page_says_what_is_missing(): void {
		$this->assertSame( [], NineSet::missing( [ 'cover', 'view', 'close', 'angles', 'spec', 'size' ], [ 1 => 'item', 2 => 'worn' ], self::RING ) );
		$lack = implode( ' ', NineSet::missing( [ 'cover', 'gift' ], [ 1 => 'item' ], self::RING ) );
		foreach ( [ 'Đeo thật', 'Cận cảnh', 'Nhiều góc', 'Thông số', 'Bảng size' ] as $what ) {
			$this->assertStringContainsString( $what, $lack );
		}
		$this->assertStringNotContainsString( 'Độ dài dây', $lack, 'Nhẫn thì không cần dây.' );
	}

	public function test_pictures_of_the_set_stand_for_their_photos(): void {
		$made = [
			'c' => [ 'kind' => 'cover', 'sources' => [ 1 ] ],
			'v' => [ 'kind' => 'view', 'sources' => [ 3 ] ],
			'a' => [ 'kind' => 'angles', 'sources' => [ 1, 2, 3 ] ],
			's' => [ 'kind' => 'spec', 'sources' => [ 1 ] ],
		];
		$this->assertSame( [ 'c' => 1, 'v' => 3, 'a' => 2, 's' => 0 ], DecorPlan::stands( $made, [ 'c', 'v', 'a', 's' ] ) );
		$this->assertSame( [ 's' ], DecorPlan::extras( $made, [ 'c', 'v', 'a', 's' ], [] ) );
		$this->assertSame( [ 1, 3, 2 ], DecorPlan::inside( $made ) );
		$this->assertSame( [], DecorPlan::inside( [ 'c' => $made['c'], 't' => [ 'kind' => 'trio', 'sources' => [ 1, 2, 3 ] ] ] ), 'Sáu mẫu còn lại như cũ.' );
	}

	public function test_the_owner_has_the_last_word_on_a_photo(): void {
		$GLOBALS['opl_test_files'][7] = [ '/a/nhan.jpg' ];
		$this->assertSame( [ 'item', 'other' ], [ PhotoRole::of( 7, true ), PhotoRole::of( 7, false ) ] );
		PhotoRole::learn( 7, 'worn', [ 0.5, 0.4, 0.1 ] );
		$this->assertSame( [ 'role' => 'worn', 'spot' => [ 0.5, 0.4, 0.1 ], 'by' => 'ai' ], PhotoRole::saved( 7 ) );
		PhotoRole::set( 7, '' );
		$this->assertSame( 'worn', PhotoRole::of( 7, true ), 'Để trống thì điều AI thấy vẫn còn.' );
		PhotoRole::set( 7, 'set' );
		PhotoRole::learn( 7, 'box', null );
		$this->assertSame( [ 'set', 'me' ], [ PhotoRole::saved( 7 )['role'], PhotoRole::saved( 7 )['by'] ] );
		$GLOBALS['opl_test_files'][7] = [ '/a/anh-khac.jpg' ];
		$this->assertNull( PhotoRole::saved( 7 ), 'Tệp khác dưới cùng mã là ảnh khác.' );
		$this->assertNull( PhotoRole::spot( [ 0.5, 1.2, 0.1 ] ) );
	}
}
