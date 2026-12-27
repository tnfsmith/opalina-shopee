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

	/** The set of these photos, filled up. */
	private static function filled( array $roles, array $kinds, array $more, int $max = 9 ): string {
		$frames = array_fill_keys( $kinds, [] );
		$photos = array_keys( $roles );
		$more  += [
			'scene' => false,
			'close' => [],
			'again' => [],
		];
		return implode(
			' ',
			array_map(
				static function ( array $step ): string {
					return $step['kind'] . ':' . implode( ',', $step['sources'] );
				},
				NineSet::fill( NineSet::arrange( $photos, $roles, $frames, $more['close'][0] ?? 0, $max ), $photos, $roles, $frames, $more, $max )
			)
		);
	}

	public function test_a_short_set_gets_other_views_of_the_same_photos(): void {
		$two  = [
			1 => 'item',
			2 => 'worn',
		];
		$have = array_diff( self::KINDS, [ 'size' ] );
		$more = [
			'close' => [ 1, 2 ],
			'scene' => true,
		];
		$this->assertSame( 'cover:1 view:2 close:1 pair:1,2 spec:1 gift:1 close:2 view:1 care:1', self::filled( $two, $have, $more ), 'Hai ảnh thật cũng đủ chín tấm, bảo hành vẫn đứng cuối.' );
		$this->assertSame( 'cover:1 view:2 close:1 spec:1 gift:1 care:1', self::said( $two, $have, 1 ), 'Không thêm thì chỉ có sáu.' );
		$this->assertSame( 'cover:1 view:2 close:1 spec:1 gift:1 care:1', self::filled( $two, $have, $more, 6 ), 'Shop chỉ được sáu ảnh thì không thêm.' );
		$this->assertSame( 'cover:1 view:2 close:1 spec:1 gift:1 close:2 care:1', self::filled( $two, $have, $more, 7 ), 'Còn một chỗ thì thêm một.' );
	}

	public function test_a_filled_set_repeats_nothing(): void {
		$names = [ 'item', 'worn', 'item', 'set', 'other', 'box' ];
		foreach ( range( 1, 8 ) as $many ) {
			$roles = [];
			foreach ( range( 1, $many ) as $i ) {
				$roles[ $i ] = $names[ ( $i * 5 + $many ) % count( $names ) ];
			}
			$list = explode(
				' ',
				self::filled(
					$roles,
					self::KINDS,
					[
						'close' => array_keys( $roles ),
						'scene' => true,
						'again' => $many > 2 ? [ $many ] : [],
					]
				)
			);
			$this->assertSame( array_unique( $list ), $list, 'Không tấm nào lặp lại với ' . $many . ' ảnh.' );
			$this->assertLessThanOrEqual( 9, count( $list ) );
			$this->assertStringStartsWith( 'cover:', $list[0] );
			$this->assertStringStartsWith( 'care:', end( $list ) );
			$this->assertLessThanOrEqual( 1 + NineSet::MORE_CLOSE, count( preg_grep( '/^close:/', $list ) ) );
		}
		$this->assertSame( 'cover:1 gift:1 care:1', self::filled( [ 1 => 'item' ], [ 'cover', 'gift', 'care' ], [] ), 'Không có gì để thêm thì thôi.' );
		$this->assertSame( [ 'Cận cảnh khi đeo', 'Cận cảnh viên đá' ], [ NineSet::caption( 'close', 'worn', self::RING, '', true )['t'], NineSet::caption( 'close', 'worn', self::RING, '' )['t'] ] );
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

		$combos = [ 'Mặt dây', 'Combo (Mặt + Dây 42cm)', 'Combo (Mặt + Dây 45cm)' ];
		$this->assertSame( [], NineSet::measures( 'Mặt Dây Garnet', $combos, [ 'Mặt dây' ] ), 'Bài Shopee chỉ bán mặt dây thì không nói tới dây.' );
		$this->assertSame( [], NineSet::measures( 'Mặt Dây Garnet', $combos, [ '' ] ), 'Bài không có phân loại cũng vậy.' );
		$this->assertSame( [ 'chain' ], NineSet::measures( 'Mặt Dây Garnet', $combos, $combos ), 'Bài bán kèm cả hai cỡ dây thì có.' );
		$this->assertSame( [ 'size' ], NineSet::measures( self::RING, [ 'Size 8', 'Size 9', 'Size 10' ], [ '8', '9' ] ), 'Bảng đo size nhẫn không tùy cách ghi phân loại trên Shopee.' );
	}

	public function test_a_longer_chain_has_a_drawing_with_three_lengths(): void {
		$two   = [ 'Mặt dây', 'Combo (Mặt + Dây 42cm)', 'Combo (Mặt + Dây 45cm)' ];
		$three = array_merge( $two, [ 'Combo (Mặt + Dây 50 cm)' ] );
		$this->assertSame( [ '', '50', '', '50' ], [ NineSet::lengths( $two ), NineSet::lengths( $three ), NineSet::lengths( $three, $two ), NineSet::lengths( $two, $three ) ], 'Ảnh trên Shopee theo phân loại của bài Shopee.' );
		$this->assertSame( '', NineSet::lengths( [ 'Size 8', 'Dây 150cm' ] ) );

		$frames = new Frames();
		$this->assertFileExists( $frames->overlay( 'chin', Frames::CHAIN, '50' ) );
		$this->assertNotSame( $frames->overlay( 'chin', Frames::CHAIN ), $frames->overlay( 'chin', Frames::CHAIN, '50' ) );
		$this->assertNotSame( $frames->version( 'chin', Frames::CHAIN ), $frames->version( 'chin', Frames::CHAIN, '50' ), 'Chỉ bài bán dây 50 cm phải đổi lại ảnh.' );
		$this->assertSame( $frames->kind( 'chin', Frames::CHAIN )['photos'], $frames->kind( 'chin', Frames::CHAIN, '50' )['photos'] );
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
		$at   = NineSet::zoom( 2400, 2400, [ 0.5, 0.4, 0.2 ], null, $slot );
		$this->assertNotNull( $at );
		$this->assertEqualsWithDelta( 2.1, $at[2], 0.01, 'Viên đá rộng 20% ảnh, phóng tới 42% khung.' );
		$this->assertEqualsWithDelta( 50.0, $at[0], 0.1 );
		$this->assertLessThan( 50.0, $at[1], 'Viên đá ở phía trên thì nhìn lên trên.' );
		$this->assertNull( NineSet::zoom( 900, 900, [ 0.5, 0.5, 0.1 ], null, $slot ), 'Ảnh nhỏ thì phóng vào chỉ thấy vỡ.' );
		$this->assertNull( NineSet::zoom( 2400, 2400, [ 0.5, 0.5, 0.9 ], null, $slot ), 'Viên đá đã chiếm gần hết ảnh.' );
		$this->assertNull( NineSet::zoom( 0, 0, [ 0.5, 0.5, 0.2 ], null, $slot ) );
		$this->assertNull( NineSet::zoom( 2400, 2400, null, null, $slot ) );
	}

	/**
	 * What the frame shows, as parts of the photo: left, top, right, bottom.
	 *
	 * @param array{0:float,1:float,2:float} $at NineSet::zoom().
	 * @return float[]
	 */
	private static function seen( int $width, int $height, array $at ): array {
		$side = min( $width, $height ) / $at[2];
		$left = $at[0] / 100 * ( $width - $side ) / $width;
		$top  = $at[1] / 100 * ( $height - $side ) / $height;
		return [ $left, $top, $left + $side / $width, $top + $side / $height ];
	}

	public function test_a_close_picture_shows_all_of_it_in_the_middle(): void {
		$slot = [ 'w' => 1000, 'h' => 1000 ];
		foreach ( [
			'đôi bông tai nằm ngang'  => [ 2400, 2400, [ 0.32, 0.5, 0.1 ], [ 0.22, 0.38, 0.72, 0.62 ] ],
			'món hàng nằm lệch trái'  => [ 2400, 2400, [ 0.3, 0.5, 0.1 ], [ 0.12, 0.35, 0.5, 0.65 ] ],
			'ảnh đứng, vật ở phía trên' => [ 1600, 2400, [ 0.5, 0.3, 0.15 ], [ 0.3, 0.18, 0.7, 0.44 ] ],
			'chỉ biết khung'          => [ 2400, 1800, null, [ 0.4, 0.4, 0.6, 0.65 ] ],
		] as $what => [ $width, $height, $spot, $box ] ) {
			$at = NineSet::zoom( $width, $height, $spot, $box, $slot );
			$this->assertNotNull( $at, $what );
			$seen = self::seen( $width, $height, $at );
			$this->assertTrue( $seen[0] <= $box[0] && $seen[1] <= $box[1] && $seen[2] >= $box[2] && $seen[3] >= $box[3], $what . ': thấy trọn' );
			foreach ( [ 0, 1 ] as $axis ) {
				$this->assertEqualsWithDelta( ( $box[ $axis ] + $box[ $axis + 2 ] ) / 2, ( $seen[ $axis ] + $seen[ $axis + 2 ] ) / 2, NineSet::OFF * ( $seen[ $axis + 2 ] - $seen[ $axis ] ) + 0.001, $what . ': nằm giữa' );
			}
		}
		$this->assertNull( NineSet::zoom( 2400, 2400, [ 0.07, 0.5, 0.1 ], [ 0.0, 0.42, 0.15, 0.58 ], $slot ), 'Sát mép ảnh thì không căn giữa được, nên không làm.' );
		$this->assertNull( NineSet::zoom( 2400, 2400, [ 0.5, 0.5, 0.1 ], [ 0.05, 0.1, 0.95, 0.9 ], $slot ), 'Món hàng đã đầy ảnh.' );
		$this->assertNull( NineSet::zoom( 2400, 2400, [ 0.5, 0.5, 0.04 ], null, $slot ), 'Viên đá quá nhỏ, phóng hết cỡ vẫn không rõ.' );
	}

	public function test_one_earring_is_not_a_pair(): void {
		$this->assertTrue( NineSet::both( [ 0.32, 0.5, 0.1 ], [ 0.22, 0.38, 0.72, 0.62 ] ) );
		$this->assertFalse( NineSet::both( [ 0.32, 0.5, 0.2 ], [ 0.2, 0.38, 0.44, 0.62 ] ), 'Khung chỉ ôm một viên.' );
		$this->assertFalse( NineSet::both( [ 0.32, 0.5, 0.1 ], null ) );
		$this->assertTrue( NineSet::both( null, [ 0.22, 0.38, 0.72, 0.62 ] ) );
	}

	public function test_the_page_says_what_is_missing(): void {
		$this->assertSame( [], NineSet::missing( [ 'cover', 'view', 'close', 'angles', 'spec', 'size' ], [ 1 => 'item', 2 => 'worn' ], self::RING ) );
		$lack = implode( ' ', NineSet::missing( [ 'cover', 'gift' ], [ 1 => 'item' ], self::RING ) );
		foreach ( [ 'Đeo thật', 'Cận cảnh', 'Nhiều góc', 'Thông số', 'Bảng size' ] as $what ) {
			$this->assertStringContainsString( $what, $lack );
		}
		$this->assertStringNotContainsString( 'Độ dài dây', $lack, 'Nhẫn thì không cần dây.' );
		$this->assertSame( [ 'worn', 'close', 'angles', 'spec', 'size' ], array_keys( NineSet::missing( [ 'cover', 'gift' ], [ 1 => 'item' ], self::RING ) ) );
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
		$this->assertSame( [ 'role' => 'worn', 'spot' => [ 0.5, 0.4, 0.1 ], 'box' => null, 'by' => 'ai', 'asked' => PhotoRole::ASKED ], PhotoRole::saved( 7 ) );
		PhotoRole::set( 7, '' );
		$this->assertSame( 'worn', PhotoRole::of( 7, true ), 'Để trống thì điều AI thấy vẫn còn.' );
		PhotoRole::set( 7, 'set' );
		PhotoRole::learn( 7, 'box', null );
		$this->assertSame( [ 'set', 'me' ], [ PhotoRole::saved( 7 )['role'], PhotoRole::saved( 7 )['by'] ] );
		$GLOBALS['opl_test_files'][7] = [ '/a/anh-khac.jpg' ];
		$this->assertNull( PhotoRole::saved( 7 ), 'Tệp khác dưới cùng mã là ảnh khác.' );
		$this->assertNull( PhotoRole::spot( [ 0.5, 1.2, 0.1 ] ) );
		$this->assertSame( [ 0.0, 0.1, 1.0, 0.9 ], PhotoRole::box( [ -0.02, 0.1, 1.01, 0.9 ] ), 'Lố mép một chút thì kéo về mép.' );
		$this->assertNull( PhotoRole::box( [ 0.5, 0.5, 0.4, 0.9 ] ) );
	}

	public function test_a_photo_is_looked_at_again_when_there_is_more_to_ask(): void {
		$GLOBALS['opl_test_files'][8] = [ '/a/bong-tai.jpg' ];
		$this->assertTrue( PhotoRole::unread( 8 ) );
		update_post_meta( 8, PhotoRole::META, [ 'of' => 'bong-tai.jpg', 'role' => 'item', 'spot' => [ 0.3, 0.5, 0.1 ], 'by' => 'me' ] );
		$this->assertTrue( PhotoRole::unread( 8 ), 'Bản cũ chưa hỏi khung ôm trọn món hàng.' );
		PhotoRole::learn( 8, 'worn', [ 0.3, 0.5, 0.1 ], [ 0.2, 0.4, 0.7, 0.6 ] );
		$this->assertSame( [ 'item', 'me', [ 0.2, 0.4, 0.7, 0.6 ] ], [ PhotoRole::saved( 8 )['role'], PhotoRole::saved( 8 )['by'], PhotoRole::saved( 8 )['box'] ], 'Điều chủ shop đã chọn vẫn giữ.' );
		$this->assertFalse( PhotoRole::unread( 8 ) );
		PhotoRole::passed_over( 8 );
		$this->assertSame( [ 'item', [ 0.2, 0.4, 0.7, 0.6 ] ], [ PhotoRole::saved( 8 )['role'], PhotoRole::saved( 8 )['box'] ] );
		$GLOBALS['opl_test_files'][9] = [ '/a/la.jpg' ];
		PhotoRole::passed_over( 9 );
		$this->assertSame( [ 'other', false ], [ PhotoRole::saved( 9 )['role'], PhotoRole::unread( 9 ) ], 'AI bỏ qua thì không hỏi mãi.' );
	}

	public function test_gift_and_care_are_drawn_for_each_line(): void {
		$frames = new Frames();
		foreach ( [
			'moi'   => '-moi',
			'da'    => '-the',
			'ngoc'  => '-the',
			'chung' => '',
			''      => '',
		] as $line => $file ) {
			foreach ( [ Frames::GIFT, Frames::CARE ] as $kind ) {
				$this->assertSame( $kind . $file . '.webp', basename( $frames->overlay( 'chin', $kind, $line ) ) );
				$this->assertFileExists( $frames->overlay( 'chin', $kind, $line ) );
				$this->assertFileExists( str_replace( '.webp', '-s.webp', $frames->overlay( 'chin', $kind, $line ) ) );
				$this->assertSame( $frames->kind( 'chin', $kind )['texts'], $frames->kind( 'chin', $kind, $line )['texts'] );
			}
		}
		$this->assertNotSame( $frames->kind( 'chin', Frames::CARE )['photos'], $frames->kind( 'chin', Frames::CARE, 'moi' )['photos'], 'Có giấy GRA thì ảnh tròn nhỏ lại.' );
		$this->assertSame( $frames->kind( 'vong', Frames::COVER ), $frames->kind( 'vong', Frames::COVER, 'moi' ) );
	}

	public function test_a_drawing_for_one_line_has_a_number_of_its_own(): void {
		$frames = new Frames();
		$this->assertSame( $frames->version( 'chin', Frames::GIFT ), $frames->version( 'chin', Frames::GIFT, 'moi' ), 'Ảnh gói quà của Moissanite không đổi thì không phải làm lại.' );
		$this->assertSame( $frames->version( 'chin', Frames::CARE ), $frames->version( 'chin', Frames::CARE, 'moi' ), 'Phí phiếu DOJILAB chỉ ghi ở đá quý và ngọc trai.' );
		foreach ( [ Frames::GIFT, Frames::CARE ] as $kind ) {
			$this->assertNotSame( $frames->version( 'chin', $kind ), $frames->version( 'chin', $kind, 'da' ) );
			$this->assertSame( $frames->version( 'chin', $kind, 'da' ), $frames->version( 'chin', $kind, 'ngoc' ) );
		}
		$this->assertStringContainsString( ' chin7', Frames::drawn(), 'Kho R2 cũng biết phải ghép lại.' );
		foreach ( $frames->styles() as $id => $style ) {
			foreach ( $style['kinds'] as $kind => $frame ) {
				foreach ( array_merge( [ $frame ], array_values( $frame['for'] ?? [] ) ) as $one ) {
					$this->assertSame( isset( $one['v'] ), isset( $one['at'] ), "$id $kind: tăng v thì phải ghi ngày vẽ lại (pack.py)." );
				}
			}
		}
	}
}
