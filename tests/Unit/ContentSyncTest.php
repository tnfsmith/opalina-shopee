<?php
/**
 * Pictures and texts of a product that is on both platforms: what is the same, what would be written, what must not be.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\ContentCompare;
use Opalina\ShopeeSync\Catalog\ContentSync;
use Opalina\ShopeeSync\Catalog\Kinds;
use Opalina\ShopeeSync\Catalog\Matcher;
use Opalina\ShopeeSync\Catalog\PictureLook;
use Opalina\ShopeeSync\Catalog\ShopeeMedia;
use Opalina\ShopeeSync\Catalog\ShopeeStandard;
use Opalina\ShopeeSync\Catalog\ShopeeVideo;
use PHPUnit\Framework\TestCase;

final class ContentSyncTest extends TestCase {

	const TEXT = 'Mặt dây garnet tròn 6 li được gia công từ bạc S925 xi bạch kim, viên đá đỏ sâu và trong, ổ chấu ôm chắc quanh viên đá nên đeo hằng ngày không lo rơi. Mặt nhỏ, hợp với dây mảnh 42 hoặc 45 cm, đi làm hay đi tiệc đều gọn gàng. Garnet là đá sinh của người sinh tháng một, thường được chọn làm quà sinh nhật hoặc quà kỷ niệm. Khi không đeo, cất riêng trong túi vải để bạc lâu xỉn màu.';

	/** A look without a picture: one colour per letter. "A" and "a" are one photo, the small letter is the framed copy. */
	private static function look( string $letter, int $width = 1200, int $height = 0 ): array {
		$n    = 3 * PictureLook::CELLS * PictureLook::CELLS;
		$cell = chr( 37 * ord( $letter ) % 256 ) . chr( 91 * ord( $letter ) % 256 ) . chr( 153 * ord( $letter ) % 256 );
		$data = base64_encode( str_repeat( $cell, intdiv( $n, 3 ) ) );
		return [
			'w'      => $width,
			'h'      => $height ? $height : $width,
			'whole'  => $data,
			'centre' => $data,
			'shape'  => 1.0,
			'key'    => $letter,
		];
	}

	/** PictureLooks::same() for these looks; "?" was not compared yet. */
	private static function match(): callable {
		return static function ( array $a, array $b ) {
			if ( '?' === $a['key'] || '?' === $b['key'] ) {
				return null;
			}
			return strtoupper( $a['key'] ) !== strtoupper( $b['key'] ) ? false : [
				'score' => 1.0,
				'frame' => $a['key'] !== $b['key'],
			];
		};
	}

	/**
	 * @param string[]            $images Shopee ids.
	 * @param array<string,mixed> $change Changes.
	 */
	private static function base( array $images, array $change = [] ): array {
		return $change + [
			'item_id'          => 900,
			'item_name'        => 'Mặt Dây Garnet 6 Li Bạc S925',
			'item_status'      => 'NORMAL',
			'category_id'      => 100,
			'description_type' => 'normal',
			'description'      => self::TEXT,
			'image'            => [
				'image_id_list'  => $images,
				'image_url_list' => array_map(
					static function ( string $id ): string {
						return 'https://cf.shopee.vn/file/' . $id;
					},
					$images
				),
				'image_ratio'    => '1:1',
			],
		];
	}

	/**
	 * @param int[]               $images Attachments.
	 * @param array<string,mixed> $change Changes.
	 */
	private static function woo( array $images, array $change = [] ): array {
		return $change + [
			'id'          => 200,
			'name'        => 'Mặt Dây Garnet Tròn 6 Li – Bạc S925 Xi Bạch Kim',
			'sku'         => 'OPL-PC-GAR-6',
			'status'      => 'publish',
			'short'       => 'Mặt dây garnet.',
			'description' => '<p>' . self::TEXT . '</p>',
			'tags'        => [],
			'categories'  => [],
			'images'      => $images,
			'videos'      => [],
		];
	}

	/**
	 * @param array<string,string> $looks  image_id => letter.
	 * @param array<int,string>    $own    attachment => letter.
	 * @param array<string,mixed>  $change Changes of the Shopee item.
	 * @param array<string,mixed>  $woo    Changes of the Woo product.
	 */
	private static function plan( array $looks, array $own, array $change = [], array $woo = [], array $videos = [], string $prefer = 'auto', array $wide = [] ): array {
		return ContentSync::plan(
			ContentSync::shopee( self::base( array_keys( $looks ), $change ), $wide ),
			[ self::woo( array_keys( $own ), $woo ) ],
			array_map( [ self::class, 'look' ], $looks ),
			array_map( [ self::class, 'look' ], $own ),
			[],
			self::match(),
			ShopeeStandard::limits( [] ),
			'<p>bài từ Shopee</p>',
			$videos,
			[],
			$prefer
		);
	}

	private static function state( array $looks, array $own, array $change = [], array $woo = [], array $agreed = [], array $wide = [] ): array {
		return ContentSync::state( ContentSync::shopee( self::base( array_keys( $looks ), $change ), $wide ), [ self::woo( array_keys( $own ), $woo ) ], array_map( [ self::class, 'look' ], $looks ), array_map( [ self::class, 'look' ], $own ), [], self::match(), $agreed );
	}

	public function test_the_shopee_side_is_read_with_everything_it_shows(): void {
		$side = ContentSync::shopee(
			self::base(
				[ 'a', 'b' ],
				[
					'description_type' => 'extended',
					'description_info' => [
						'extended_description' => [
							'field_list' => [
								[ 'field_type' => 'text', 'text' => "Dòng một  \r\nDòng hai" ],
								[ 'field_type' => 'image', 'image_info' => [ 'image_id' => 'giua' ] ],
							],
						],
					],
					'video_info'       => [ [ 'video_url' => 'https://cvf.shopee.vn/file/vid1', 'duration' => 21 ] ],
				]
			)
		);
		$this->assertSame( "Dòng một\nDòng hai", $side['text'] );
		$this->assertSame( [ true, [ 'giua' ], 21 ], [ $side['extended'], $side['kept'], $side['video']['seconds'] ] );
		$this->assertSame( [ 'a', 'b' ], array_column( $side['images'], 'image' ) );
		$this->assertSame( [ 'sg-11-abc', 'sg-11-abc', 'x' ], [ ShopeeMedia::id( 'https://cf.shopee.vn/file/sg-11-abc_tn' ), ShopeeMedia::id( 'https://down-vn.img.susercontent.com/file/sg-11-abc.webp' ), ShopeeMedia::id( 'https://cf.shopee.vn/file/x?v=2' ) ] );
		$this->assertTrue( ShopeeMedia::is_shopee( 'https://down-vn.img.susercontent.com/file/a' ) );
		foreach ( [ 'http://cf.shopee.vn/file/a', 'https://cf.shopee.vn.evil.com/a', 'https://evilshopee.vn/a', 'https://192.168.1.1/a' ] as $url ) {
			$this->assertFalse( ShopeeMedia::is_shopee( $url ), $url );
		}
	}

	public function test_same_order_and_different_pictures(): void {
		$this->assertSame( ContentSync::SAME, self::state( [ 'a' => 'A', 'b' => 'B' ], [ 11 => 'A', 12 => 'B' ] )['images'] );
		$this->assertSame( ContentSync::ORDER, self::state( [ 'a' => 'A', 'b' => 'B' ], [ 12 => 'B', 11 => 'A' ] )['images'] );
		$state = self::state( [ 'a' => 'A', 'b' => 'B', 'c' => 'C' ], [ 11 => 'A', 14 => 'D' ] );
		$this->assertSame( [ ContentSync::DIFFER, 2, 1, false ], [ $state['images'], $state['only_shopee'], $state['only_woo'], $state['ok'] ] );
		// Ảnh chưa xem thì chưa kết luận là khác.
		$shopee = ContentSync::shopee( self::base( [ 'a' ] ) );
		$this->assertSame( ContentSync::WAIT, ContentSync::state( $shopee, [ self::woo( [ 11 ] ) ], [], [], [], self::match() )['images'] );
		// Tệp đã gửi lên Shopee thì biết ngay, không cần nhìn; nhưng tệp bị thay ảnh khác thì không còn đúng.
		$this->assertSame( ContentSync::SAME, ContentSync::state( $shopee, [ self::woo( [ 11 ] ) ], [], [], [ 'a' => [ 11 ] ], self::match() )['images'] );
		$this->assertSame( [], ContentSync::pairs( [ 'a' ], [ 11 ], [ 'a' => self::look( 'A' ) ], [ 11 => self::look( 'K' ) ], [ 'a' => [ 11 ] ], self::match() ) );
		$this->assertSame( ContentSync::WAIT, self::state( [ 'a' => '?' ], [ 11 => 'A' ] )['images'], 'Đã xem nhưng chưa so với nhau.' );
		$state = ContentSync::state( ContentSync::shopee( self::base( [ 'a', 'b' ] ) ), [ self::woo( [ 11, 12 ] ) ], [ 'a' => self::look( 'A' ), 'b' => [] ], [ 11 => self::look( 'A' ), 12 => [] ], [], self::match() );
		$this->assertSame( [ ContentSync::DIFFER, 2 ], [ $state['images'], $state['unread'] ], 'Ảnh hỏng thì nói là không đọc được, không nói là bên kia thiếu.' );
		$this->assertSame( 3, self::state( [ 'a' => 'A' ], array_combine( range( 1, 12 ), str_split( 'ABCDEFGHIJKL' ) ) )['only_woo'] - 8, 'Đếm đủ mọi ảnh thiếu, không chỉ 9 ảnh đầu.' );
	}

	public function test_a_file_stands_for_one_picture_only(): void {
		$looks = array_map( [ self::class, 'look' ], [ 'a' => 'A', 'a2' => 'A' ] );
		$this->assertSame( [ 'a' => 11 ], ContentSync::pairs( [ 'a', 'a2' ], [ 11 ], $looks, [ 11 => self::look( 'A' ) ], [], self::match() ) );
	}

	public function test_texts_with_the_same_content_are_the_same(): void {
		$this->assertSame( ContentSync::SAME, self::state( [], [] )['text'] );
		$state = self::state( [], [], [ 'description' => 'Hàng đẹp giá tốt, mua ngay kẻo hết, giao nhanh toàn quốc.' ] );
		$this->assertSame( ContentSync::DIFFER, $state['text'] );
		$this->assertLessThan( 20, $state['alike'] );
	}

	/** Người quản trị đã duyệt là khớp thì không nhắc nữa, cho tới khi một bên bị sửa. */
	public function test_what_was_agreed_holds_until_a_side_changes(): void {
		$text   = [ 'description' => 'Bài khác hẳn, nhưng chủ shop thấy ổn.' ];
		$shopee = ContentSync::shopee( self::base( [ 'a', 'b' ], $text ) );
		$agreed = ContentSync::prints( $shopee, self::woo( [ 14, 11 ] ) );
		$looks  = [ 'a' => 'A', 'b' => 'B' ];
		$this->assertFalse( self::state( $looks, [ 14 => 'D', 11 => 'A' ], $text )['ok'] );
		$state = self::state( $looks, [ 14 => 'D', 11 => 'A' ], $text, [], $agreed );
		$this->assertSame( [ true, [ 'images', 'text' ], ContentSync::SAME, ContentSync::SAME ], [ $state['ok'], $state['agreed'], $state['images'], $state['text'] ] );
		$same = self::state( [ 'a' => 'A' ], [ 11 => 'A' ], [], [], ContentSync::prints( ContentSync::shopee( self::base( [ 'a' ] ) ), self::woo( [ 11 ] ) ) );
		$this->assertSame( [ true, [] ], [ $same['ok'], $same['agreed'] ], 'Giống thật thì không gọi là đã duyệt.' );
		$this->assertFalse( self::state( $looks, [ 14 => 'D', 11 => 'A', 15 => 'E' ], $text, [], $agreed )['ok'], 'Website thêm ảnh.' );
		$this->assertFalse( self::state( $looks, [ 14 => 'D', 11 => 'A' ], [ 'description' => 'Bài vừa sửa trên Shopee.' ], [], $agreed )['ok'], 'Shopee sửa bài.' );
	}

	/** Chủ shop đã duyệt hai bài khác chữ thì mở lại để làm việc khác cũng không chọn sẵn ghi đè. */
	public function test_what_was_agreed_is_not_proposed_again(): void {
		$shopee = ContentSync::shopee( self::base( [ 'a' ], [ 'description' => 'Bài khác hẳn, nhưng chủ shop thấy ổn.' ] ) );
		$woo    = self::woo( [ 14 ] );
		$plan   = static function ( array $agreed ) use ( $shopee, $woo ): array {
			return ContentSync::plan( $shopee, [ $woo ], [ 'a' => self::look( 'A' ) ], [ 14 => self::look( 'D' ) ], [], self::match(), ShopeeStandard::limits( [] ), '', [], $agreed );
		};
		$this->assertSame( [ 'shopee_text' ], array_keys( ContentSync::wants( $plan( [] ) ) ), 'Hai bộ ảnh khác hẳn nhau thì để người quản trị chọn bên.' );
		$this->assertSame( [], ContentSync::wants( $plan( ContentSync::prints( $shopee, $woo ) ) ) );
	}

	public function test_a_plan_puts_all_pictures_in_one_order(): void {
		$data = self::plan( [ 'c' => 'C', 'a' => 'A' ], [ 11 => 'A', 12 => 'B' ] );
		$this->assertSame( [ 'both', 'woo' ], [ $data['lead'], $data['sharp'] ] );
		$this->assertSame( [ [ 11, 'a' ], [ 12, '' ], [ 0, 'c' ] ], array_map( static function ( array $p ): array { return [ $p['id'], $p['image'] ]; }, $data['pictures'] ) );
		$this->assertSame( [ true, true ], [ $data['to_shopee'], $data['to_woo'] ] );
		$this->assertSame( [ 0, 1, 2 ], array_keys( $data['pictures'] ) );
		$wants = ContentSync::wants( $data );
		$this->assertSame( [ [ 'image' => 'a' ], [ 'id' => 12 ], [ 'image' => 'c' ] ], $wants['shopee_images'] );
		$this->assertSame( [ [ 'id' => 11 ], [ 'id' => 12 ], [ 'url' => 'https://cf.shopee.vn/file/c', 'image' => 'c' ] ], $wants['woo_images'] );
		$this->assertSame( [ 'shopee_images', 'woo_images' ], array_keys( $wants ), 'Mô tả đã giống thì không ghi.' );
		$this->assertSame( [ 'c', 'a', '' ], array_column( ContentSync::arrange( $data['pictures'], 'shopee' ), 'image' ) );
	}

	public function test_nothing_is_written_when_both_sides_are_the_same(): void {
		$data = self::plan( [ 'a' => 'A', 'b' => 'B' ], [ 11 => 'A', 12 => 'B' ] );
		$this->assertTrue( $data['state']['ok'] );
		$this->assertSame( [], ContentSync::wants( $data ) );
		$this->assertSame( [], ContentSync::wants( ContentSync::input( $data, [ 'has_pictures' => '1', 'on' => [ '0', '1' ], 'pos' => [ '1', '2' ], 'to_shopee' => '1', 'to_woo' => '1' ] ) ) );
		$this->assertSame( [ Matcher::INFO ], array_unique( array_column( ContentSync::check( $data ), 'level' ) ) );
	}

	public function test_the_form_orders_and_drops_pictures(): void {
		$data = self::plan( [ 'c' => 'C', 'a' => 'A' ], [ 11 => 'A', 12 => 'B' ] );
		$data = ContentSync::input( $data, [ 'has_pictures' => '1', 'on' => [ '0', '2' ], 'pos' => [ '3', '2', '1' ], 'to_shopee' => '1' ] );
		$this->assertSame( [ 'c', '', 'a' ], array_column( $data['pictures'], 'image' ) );
		$this->assertSame( [ true, false, true ], array_column( $data['pictures'], 'on' ) );
		$this->assertSame( [], ContentSync::wants( $data ), 'Đúng ảnh và thứ tự Shopee đang có, website không chọn.' );
		// Ô bị xóa trống hay gõ chữ thì ảnh đó xuống cuối, không làm hỏng danh sách.
		$data = ContentSync::input( $data, [ 'has_pictures' => '1', 'pos' => [ 'abc', '', '1' ] ] );
		$this->assertCount( 3, $data['pictures'] );
		$this->assertContains( 'Chưa đánh dấu ảnh nào.', array_column( ContentSync::check( [ 'to_woo' => true ] + $data ), 'text' ) );
	}

	/** Ảnh quá nhỏ không gửi; ảnh Shopee mờ mà website có bản nét thì gửi lại bản nét; ảnh quá số lượng chỉ ở website. */
	public function test_only_good_pictures_go_to_shopee(): void {
		$looks = [ 'a' => self::look( 'A', 600 ), 'b' => self::look( 'B', 1000 ) ];
		$own   = [ 11 => self::look( 'A', 1500 ), 12 => self::look( 'B', 1040 ), 13 => self::look( 'D', 300 ) ];
		for ( $i = 0; $i < 9; $i++ ) {
			$own[ 20 + $i ] = self::look( chr( 71 + $i ) );
		}
		$data = ContentSync::plan( ContentSync::shopee( self::base( [ 'a', 'b' ] ) ), [ self::woo( array_keys( $own ) ) ], $looks, $own, [], self::match(), ShopeeStandard::limits( [] ), '', [] );
		$list = ContentSync::for_shopee( $data );
		$this->assertCount( 9, $list );
		$this->assertSame( [ [ 'id' => 11 ], [ 'image' => 'b' ], [ 'id' => 20 ] ], array_slice( $list, 0, 3 ) );
		$text = implode( ' ', array_column( ContentSync::check( $data ), 'text' ) );
		$this->assertStringContainsString( 'Ảnh thứ 3 nhỏ hơn 500 px', $text );
		$this->assertStringContainsString( 'tối đa 9 ảnh', $text );
		$this->assertStringContainsString( 'Ảnh bìa trên Shopee sẽ đổi', $text );
	}

	/** Shopee tự thu nhỏ ảnh đã nhận thì không gửi lại mãi, cũng không báo ảnh kém nét. */
	public function test_a_picture_shopee_made_smaller_is_not_sent_again(): void {
		$side = ContentSync::shopee( self::base( [ 'a' ] ) );
		$web  = [ self::woo( [ 11 ] ) ];
		$look = [ 'a' => self::look( 'A', 800 ) ];
		$own  = [ 11 => self::look( 'A', 2000 ) ];
		$data = ContentSync::plan( $side, $web, $look, $own, [], self::match(), ShopeeStandard::limits( [] ), '', [] );
		$this->assertSame( [ [ [ 'id' => 11 ] ], 1 ], [ ContentSync::for_shopee( $data ), $data['state']['small'] ] );
		$data = ContentSync::plan( $side, $web, $look, $own, [ 'a' => [ 11 ] ], self::match(), ShopeeStandard::limits( [] ), '', [] );
		$this->assertSame( [ [ [ 'image' => 'a' ] ], 0 ], [ ContentSync::for_shopee( $data ), $data['state']['small'] ] );
		// Tệp tải từ Shopee về thì vẫn là ảnh kém nét.
		$this->assertSame( 1, ContentSync::state( $side, $web, $look, [ 11 => self::look( 'A', 800 ) ], [ 'a' => [ 11 ] ], self::match() )['small'] );
	}

	/** Không tải được ảnh nào về xem thì không tự chọn ghi, kẻo hai bên có ảnh trùng. */
	public function test_pictures_that_cannot_be_read_are_left_to_the_owner(): void {
		$data = ContentSync::plan( ContentSync::shopee( self::base( [ 'a' ] ) ), [ self::woo( [ 11 ] ) ], [ 'a' => [] ], [ 11 => self::look( 'A' ) ], [], self::match(), ShopeeStandard::limits( [] ), '', [] );
		$this->assertSame( [ ContentSync::DIFFER, false, false ], [ $data['state']['images'], $data['to_shopee'], $data['to_woo'] ] );
		$this->assertStringContainsString( 'Chưa đọc được 1 ảnh', self::said( ContentSync::lead( $data, 'both' ) ) );
	}

	/** Ngược lại: ảnh website quá nhỏ mà Shopee có bản lớn thì website nhận bản lớn. */
	public function test_the_website_gets_the_bigger_file(): void {
		$data = ContentSync::plan( ContentSync::shopee( self::base( [ 'a' ] ) ), [ self::woo( [ 11 ] ) ], [ 'a' => self::look( 'A', 1000 ) ], [ 11 => self::look( 'A', 300 ) ], [], self::match(), ShopeeStandard::limits( [] ), '', [] );
		$this->assertSame( [], ContentSync::wants( $data ) );
		$wants = ContentSync::wants( [ 'to_woo' => true, 'to_shopee' => true ] + $data );
		$this->assertSame( [ 'woo_images' => [ [ 'url' => 'https://cf.shopee.vn/file/a', 'image' => 'a' ] ] ], $wants );
	}

	/** Ảnh website cắt vuông, đóng khung rồi mới đăng Shopee: vẫn là một ảnh, nhưng lấy bản nào thì phải để người quản trị chọn. */
	public function test_framed_photos_count_as_one_and_wait_for_a_choice(): void {
		$state = self::state( [ 'a' => 'a', 'b' => 'b' ], [ 11 => 'A', 12 => 'B' ] );
		$this->assertSame( [ ContentSync::FRAME, 2, 0, 0, false ], [ $state['images'], $state['framed'], $state['only_shopee'], $state['only_woo'], $state['ok'] ] );
		$this->assertTrue( ContentCompare::is( $state, 'images' ) );
		$data = self::plan( [ 'b' => 'b', 'a' => 'a' ], [ 11 => 'A', 12 => 'B', 13 => 'C' ] );
		$this->assertSame( [ 'woo', false, false ], [ $data['lead'], $data['to_shopee'], $data['to_woo'] ] );
		$this->assertCount( 3, $data['pictures'], 'Không ảnh nào hiện hai lần.' );
		$this->assertSame( [], ContentSync::wants( $data ), 'Chưa chọn thì chưa ghi gì.' );

		$ours = ContentSync::lead( $data, 'woo' );
		$this->assertSame( [ 'shopee_images' => [ [ 'id' => 11 ], [ 'id' => 12 ], [ 'id' => 13 ] ] ], ContentSync::wants( $ours ), 'Shopee nhận bản của website.' );
		$this->assertStringContainsString( 'Shopee sẽ thay 2 ảnh bằng bản của website.', self::said( $ours ) );

		$theirs = ContentSync::lead( $data, 'shopee' );
		$this->assertSame( [ 'woo_images' ], array_keys( ContentSync::wants( $theirs ) ) );
		$this->assertSame( [ 'b', 'a' ], array_column( ContentSync::wants( $theirs )['woo_images'], 'image' ), 'Website nhận bản của Shopee, đúng thứ tự Shopee.' );
		$this->assertStringContainsString( 'Website sẽ thay 2 ảnh bằng bản của Shopee và bỏ 1 ảnh đang có.', self::said( $theirs ) );
		$this->assertStringContainsString( 'Google Mua sắm', self::said( $theirs ) );

		$both = ContentSync::lead( $data, 'both' );
		$this->assertSame( [ 'shopee_images' => [ [ 'image' => 'a' ], [ 'image' => 'b' ], [ 'id' => 13 ] ] ], ContentSync::wants( $both ), 'Gộp thì mỗi bên giữ bản của mình.' );
	}

	/** Hai bên chỉ chung một tấm (bảng size chẳng hạn) thì chưa phải là cùng bộ ảnh: không tự gộp. */
	public function test_one_common_picture_is_not_a_common_set(): void {
		$data = self::plan( [ 's' => 'S', 'b' => 'B', 'c' => 'C' ], [ 11 => 'S', 12 => 'E', 13 => 'F' ] );
		$this->assertSame( [ 'woo', [] ], [ $data['lead'], ContentSync::wants( $data ) ] );
		$data = self::plan( [ 's' => 'S', 'b' => 'B', 'c' => 'C' ], [ 11 => 'S', 12 => 'B', 13 => 'F' ] );
		$this->assertSame( [ 'both', true, true ], [ $data['lead'], $data['to_shopee'], $data['to_woo'] ] );
	}

	/** Bản có khung không được ghép trước bản giống hệt, và bản thừa thì không dùng. */
	public function test_the_identical_copy_is_paired_first(): void {
		$looks = array_map( [ self::class, 'look' ], [ 'khung' => 'a', 'goc' => 'A' ] );
		$pairs = ContentSync::pairs( [ 'khung', 'goc' ], [ 11 ], $looks, [ 11 => self::look( 'A' ) ], [], self::match() );
		$this->assertSame( [ 'goc' => 11 ], $pairs );
		$this->assertSame( [], ContentSync::framed( $pairs, $looks, [ 11 => self::look( 'A' ) ], [], self::match() ) );
		$data = self::plan( [ 'khung' => 'a', 'goc' => 'A' ], [ 11 => 'A', 12 => 'B' ] );
		$this->assertSame( [ 'both', [ true, true, false ], [ false, false, true ] ], [ $data['lead'], array_column( $data['pictures'], 'on' ), array_column( $data['pictures'], 'twin' ) ] );
	}

	/** Một ảnh đăng hai lần ở mỗi bên: ghép theo chỗ đứng, không theo số của tệp, nên hai bên vẫn là cùng thứ tự. */
	public function test_a_picture_shown_twice_keeps_its_place(): void {
		$looks = array_map( [ self::class, 'look' ], [ 'p1' => 'A', 'p2' => 'B', 'p3' => 'C', 'p4' => 'B' ] );
		$own   = array_map( [ self::class, 'look' ], [ 40 => 'A', 30 => 'B', 20 => 'C', 10 => 'B' ] );
		$this->assertSame( [ 'p1' => 40, 'p2' => 30, 'p3' => 20, 'p4' => 10 ], ContentSync::pairs( array_keys( $looks ), array_keys( $own ), $looks, $own, [], self::match() ) );
		$state = ContentSync::state( ContentSync::shopee( self::base( array_keys( $looks ) ) ), [ self::woo( array_keys( $own ) ) ], $looks, $own, [], self::match() );
		$this->assertSame( ContentSync::SAME, $state['images'] );
	}

	/** Ảnh plugin tự gửi lên hay tải về thì không gọi là khác khung, dù Shopee hiện nó với nền thêm vào. */
	public function test_a_file_the_plugin_sent_is_not_framed(): void {
		$looks = [ 'a' => self::look( 'a' ) ];
		$own   = [ 11 => self::look( 'a' ) ];
		$this->assertSame( ContentSync::SAME, ContentSync::state( ContentSync::shopee( self::base( [ 'a' ] ) ), [ self::woo( [ 11 ] ) ], $looks, $own, [ 'a' => [ 11 ] ], self::match() )['images'] );
	}

	public function test_the_owner_can_set_one_side_as_the_standard(): void {
		$looks = [ 'a' => 'a', 'c' => 'C' ];
		$own   = [ 11 => 'A', 12 => 'B' ];
		$data  = self::plan( $looks, $own, [], [], [], 'shopee' );
		$this->assertSame( [ 'shopee', false, true ], [ $data['lead'], $data['to_shopee'], $data['to_woo'] ] );
		$this->assertSame( [ 'a', 'c' ], array_column( ContentSync::wants( $data )['woo_images'], 'image' ) );
		$data = self::plan( $looks, $own, [], [], [], 'woo' );
		$this->assertSame( [ 'woo', true, false ], [ $data['lead'], $data['to_shopee'], $data['to_woo'] ] );
		$this->assertSame( [ [ 'id' => 11 ], [ 'id' => 12 ] ], ContentSync::wants( $data )['shopee_images'] );
		// Bên chuẩn chưa có ảnh nào thì lấy bên kia, không xóa trắng.
		$this->assertSame( [ 'shopee', [ 'woo_images' ] ], [ self::plan( $looks, [], [], [], [], 'woo' )['lead'], array_keys( ContentSync::wants( self::plan( $looks, [], [], [], [], 'woo' ) ) ) ] );
	}

	/** Bài Shopee bán sáu loại đá, website chỉ ghép được một: không đề xuất ghi ảnh, bài, video nào vào sản phẩm đó. */
	public function test_a_listing_that_sells_more_is_never_poured_into_one_product(): void {
		$video = [ 'video_info' => [ [ 'video_url' => 'https://cvf.shopee.vn/file/v', 'duration' => 20 ] ], 'description' => 'Bài chung cho sáu loại đá.' ];
		foreach ( [ 'auto', 'shopee', 'woo', 'both' ] as $prefer ) {
			$data = self::plan( [ 'a' => 'A', 'c' => 'C' ], [ 11 => 'A' ], $video, [], [], $prefer, [ 'Garnet', 'Citrine' ] );
			$this->assertSame( [ ContentSync::WIDE, ContentSync::BUNDLE, false ], [ $data['state']['images'], $data['state']['text'], $data['state']['ok'] ], $prefer );
			$this->assertSame( [], ContentSync::wants( $data ), $prefer );
			$this->assertFalse( ContentSync::lead( $data, 'shopee' )['to_woo'] );
			$this->assertFalse( ContentSync::lead( $data, 'woo' )['to_shopee'], 'Ảnh của một loại không được thay ảnh của cả sáu.' );
			$this->assertStringContainsString( 'bán cả Garnet, Citrine', self::said( $data ) );
		}
		$agreed = ContentSync::prints( ContentSync::shopee( self::base( [ 'a', 'c' ] ) ), self::woo( [ 11 ] ) );
		$this->assertTrue( self::state( [ 'a' => 'A', 'c' => 'C' ], [ 11 => 'A' ], [], [], $agreed, [ 'Garnet' ] )['ok'], 'Người quản trị đã xem và thấy đúng.' );
	}

	/** Đổi ảnh trang trí riêng cho website không phải là đã xem bài Shopee. */
	public function test_decorating_one_side_does_not_clear_a_listing_that_has_to_be_looked_at(): void {
		$made   = [ 'decor' => [ 11 => [ 'style' => 'chin' ] ] ];
		$looks  = [ 'a' => 'A', 'c' => 'C' ];
		$agreed = ContentSync::prints( ContentSync::shopee( self::base( [ 'a', 'c' ] ) ), self::woo( [ 11, 12 ] ) );
		$this->assertSame( ContentSync::WIDE, self::state( $looks, [ 11 => 'A', 12 => 'B' ], [], $made, $agreed, [ 'Garnet' ] )['images'], 'Bài bán nhiều loại hơn website.' );
		$this->assertSame( ContentSync::ODD, self::state( $looks, [ 11 => 'D', 12 => 'B' ], [], $made, $agreed )['images'], 'Hai bên không chung ảnh nào.' );
		$this->assertSame( ContentSync::SAME, self::state( $looks, [ 11 => 'A', 12 => 'B' ], [], $made, $agreed )['images'], 'Cùng một món thì vẫn tính là đã duyệt.' );
	}

	public function test_which_stones_a_listing_sells(): void {
		$units = static function ( array $names ): array {
			return array_map( static function ( $name, $sku ) { return [ 'name' => $name, 'sku' => is_string( $sku ) ? $sku : '' ]; }, $names, array_keys( $names ) );
		};
		$web   = static function ( string $name, array $names = [ '' ] ) use ( $units ): array {
			return [ [ 'name' => $name, 'units' => $units( $names ) ] ];
		};
		$six   = $units( [ 'Amethyst', 'Moissanite trắng', 'Moissanite Xanh lá', 'Đá Garnet đỏ', 'Citrine vàng' ] );
		$this->assertSame( [ 'Amethyst', 'trắng', 'Garnet', 'Citrine' ], Kinds::missing( $six, $web( 'Bông Tai Nụ Moissanite Xanh Lá 4 Li – Bạc S925 Xi Bạch Kim' ) ) );
		$this->assertSame( [], Kinds::missing( $six, $web( 'Bông Tai Nụ', [ 'Amethyst', 'Garnet', 'Citrine', 'Trắng', 'Xanh lá' ] ) ) );
		$this->assertSame( [], Kinds::missing( $units( [ 'Garnet, 12', 'Garnet, 13' ] ), $web( 'Nhẫn Amethyst' ) ), 'Chỉ bán một loại: ghép nhầm chứ không phải bán nhiều loại.' );
		$this->assertSame( [], Kinds::missing( $units( [ 'Trắng', 'Xanh lá' ] ), $web( 'Nhẫn Moissanite 5 Li' ) ), 'Website không ghi màu thì không kết luận.' );
		$this->assertSame( [], Kinds::missing( $units( [ 'Bạc xi vàng', 'Bạc xi bạch kim', 'Vàng 18K' ] ), $web( 'Dây Chuyền Ngọc Trai Trắng' ) ), 'Lớp xi không phải màu đá.' );
		$green = 'Bông Tai Nụ Moissanite Xanh Lá 4 Li – Bạc S925 Xi Bạch Kim , 1 đôi 4 li';
		$this->assertSame( [ true, false, true, false ], array_map( static function ( string $unit ) use ( $green ): bool { return Kinds::apart( $unit, $green ); }, [ '1 đôi trắng 4 li', '1 đôi xanh lá 4 li', '1 đôi Garnet 4li', '1 đôi 4 li' ] ), 'Chỉ khác khi cả hai tên cùng nói rõ.' );
		$this->assertSame( [ 'Citrine' ], Kinds::missing( $units( [ 'OPL-1' => 'Thạch anh tím', 'OPL-2' => 'Thạch anh vàng', 'OPL-3' => 'Topaz xanh' ] ), $web( 'Nhẫn Amethyst', [ 'OPL-3' => 'Cỡ 12' ] ) ), 'SKU đã khớp thì là có.' );
	}

	/** Nhẫn Citrine trên Shopee mang SKU của nhẫn Amethyst: không được đề xuất đưa ảnh, bài, video của món này sang món kia. */
	public function test_products_without_a_common_photo_may_be_linked_by_mistake(): void {
		$video = [ [ 'video_url' => 'https://cvf.shopee.vn/file/vid1', 'duration' => 21 ] ];
		foreach ( [ 'auto', 'shopee', 'woo', 'both' ] as $prefer ) {
			$data = self::plan( [ 'c' => 'C', 'd' => 'D' ], [ 11 => 'A', 12 => 'B' ], [ 'video_info' => $video, 'description' => 'Nhẫn citrine.' ], [], [], $prefer );
			$this->assertSame( ContentSync::ODD, $data['state']['images'], $prefer );
			$this->assertSame( [ false, false, false, false, false, false ], [ $data['to_shopee'], $data['to_woo'], $data['texts']['shopee']['on'], $data['texts']['woo']['on'], $data['video']['to_shopee'], $data['video']['to_woo'] ], $prefer );
			$this->assertStringContainsString( 'có thể SKU đang ghép nhầm', self::said( $data ) );
		}
		$this->assertTrue( ContentCompare::is( $data['state'], 'odd' ) && ! ContentCompare::is( $data['state'], 'images' ) && ContentCompare::is( $data['state'], 'todo' ) );
		$this->assertSame( ContentSync::DIFFER, self::state( [ 'c' => 'C' ], [ 11 => 'A', 12 => 'B' ] )['images'], 'Một tấm thì chưa đủ để nghi.' );
		$this->assertSame( ContentSync::DIFFER, self::state( [ 'c' => 'C', 'a' => 'a' ], [ 11 => 'A', 12 => 'B' ] )['images'], 'Chung một ảnh, dù khác khung, là cùng một món.' );
		$this->assertSame( ContentSync::WIDE, self::state( [ 'c' => 'C', 'd' => 'D' ], [ 11 => 'A', 12 => 'B' ], [], [], [], [ 'Citrine' ] )['images'] );
	}

	/** Bản so sánh soạn bằng 0.29.0 có thể nhầm ảnh: mở được, nhưng phải so lại mới ghi. */
	public function test_an_old_comparison_must_be_made_again(): void {
		$data = self::plan( [ 'a' => 'A', 'c' => 'C' ], [ 11 => 'A' ] );
		$this->assertStringNotContainsString( 'cách cũ', self::said( $data ) );
		unset( $data['looks'], $data['sharp'], $data['current']['shopee']['wide'], $data['state']['framed'], $data['state']['wide'] );
		foreach ( $data['pictures'] as &$picture ) {
			unset( $picture['group'], $picture['frame'] );
		}
		unset( $picture );
		$this->assertStringContainsString( 'theo cách cũ', self::said( $data ) );
		$this->assertStringContainsString( 'theo cách cũ', self::said( ContentSync::lead( $data, 'shopee' ) ) );
	}

	/** @param array<string,mixed> $data Draft data. */
	private static function said( array $data ): string {
		return implode( ' ', array_column( ContentSync::check( $data ), 'text' ) );
	}

	public function test_the_same_picture_twice_is_unticked(): void {
		$data = self::plan( [ 'a' => 'A' ], [ 11 => 'A', 12 => 'A', 13 => 'B' ] );
		$this->assertSame( [ [ 11, true ], [ 12, false ], [ 13, true ] ], array_map( static function ( array $p ): array { return [ $p['id'], $p['on'] ]; }, $data['pictures'] ) );
	}

	/** Bài Shopee trống trải thì mặc định lấy bài của website; bài website quá ngắn thì ngược lại. */
	public function test_the_better_text_is_proposed(): void {
		$data = self::plan( [], [], [ 'description' => 'Mặt dây đẹp.' ] );
		$this->assertSame( [ true, false ], [ $data['texts']['shopee']['on'], $data['texts']['woo']['on'] ] );
		$this->assertSame( [ 'text', 'kept' ], array_keys( ContentSync::wants( $data )['shopee_text'] ) );
		$data = self::plan( [], [], [], [ 'description' => '<p>Mặt dây.</p>', 'short' => '' ] );
		$this->assertSame( [ false, true ], [ $data['texts']['shopee']['on'], $data['texts']['woo']['on'] ] );
		$this->assertSame( [ 'woo_text' => '<p>bài từ Shopee</p>' ], ContentSync::wants( $data ) );
	}

	public function test_a_text_shopee_punishes_is_stopped(): void {
		$data = self::plan( [ 'a' => 'A' ], [ 11 => 'A' ] );
		$post = [ 'use_text_shopee' => '1', 'name_shopee' => $data['names']['shopee'], 'name_woo' => $data['names']['woo'] ];
		$bad  = static function ( array $post ) use ( $data ): string {
			$issues = array_filter( ContentSync::check( ContentSync::input( $data, $post ) ), static function ( array $i ): bool { return Matcher::BAD === $i['level']; } );
			return implode( ' ', array_column( $issues, 'text' ) );
		};
		$this->assertStringContainsString( 'liên kết, số điện thoại', $bad( [ 'text_shopee' => self::TEXT . ' Gọi 0901234567.' ] + $post ) );
		$this->assertStringContainsString( 'cần từ 100 đến 3000', $bad( [ 'text_shopee' => 'ngắn' ] + $post ) );
		$this->assertSame( '', $bad( [ 'text_shopee' => self::TEXT . "\n\n\n\nThêm  một   dòng." ] + $post ), 'Thừa khoảng trắng không phải lỗi.' );
		$this->assertNotSame( '', $bad( [ 'text_shopee' => self::TEXT, 'name_shopee' => 'ngắn' ] + $post ) );
	}

	/** Mô tả Shopee có ảnh xen giữa: ảnh được giữ lại. */
	public function test_pictures_inside_a_description_are_kept(): void {
		$fields = [ [ 'field_type' => 'text', 'text' => 'Mặt dây đẹp.' ], [ 'field_type' => 'image', 'image_info' => [ 'image_id' => 'giua' ] ] ];
		$data   = self::plan( [], [], [ 'description_type' => 'extended', 'description_info' => [ 'extended_description' => [ 'field_list' => $fields ] ] ] );
		$this->assertSame( [ 'giua' ], ContentSync::wants( $data )['shopee_text']['kept'] );
		$this->assertNull( ContentSync::wants( self::plan( [], [], [ 'description' => 'Mặt dây đẹp.' ] ) )['shopee_text']['kept'] );
	}

	public function test_a_bundle_only_offers_shopee_the_pictures(): void {
		$data = ContentSync::plan(
			ContentSync::shopee( self::base( [ 'a' ] ) ),
			[ self::woo( [ 11 ] ), self::woo( [ 12 ], [ 'id' => 201, 'name' => 'Mặt Dây Citrine 6 Li' ] ) ],
			[ 'a' => self::look( 'A' ) ],
			[ 11 => self::look( 'A' ), 12 => self::look( 'B' ) ],
			[],
			self::match(),
			ShopeeStandard::limits( [] ),
			'',
			[]
		);
		$this->assertSame( [ ContentSync::BUNDLE, ContentSync::SAME ], [ $data['state']['text'], $data['state']['images'] ] );
		$this->assertSame( [ 200, 201 ], $data['products'] );
		$this->assertSame( [], ContentSync::wants( $data ) );
		$this->assertStringContainsString( 'bán 2 sản phẩm', implode( ' ', array_column( ContentSync::check( $data ), 'text' ) ) );
	}

	public function test_videos_must_meet_the_standard(): void {
		$good  = [ 'id' => 31, 'name' => 'a.mp4', 'url' => '', 'bytes' => 5000000, 'seconds' => 20, 'w' => 1080, 'h' => 1080, 'mime' => 'video/mp4' ];
		$this->assertSame( [], ShopeeVideo::problems( $good ) );
		$bad   = [ 'id' => 32, 'name' => 'b.mov', 'bytes' => 40000000, 'seconds' => 75, 'w' => 1080, 'h' => 1920, 'mime' => 'video/quicktime' ] + $good;
		$this->assertCount( 4, ShopeeVideo::problems( $bad ) );
		$videos = [ $good + [ 'problems' => [] ], $bad + [ 'problems' => ShopeeVideo::problems( $bad ) ] ];
		$data   = self::plan( [ 'a' => 'A' ], [ 11 => 'A' ], [], [ 'videos' => [ 31 ] ], $videos );
		$this->assertSame( 'woo', $data['state']['video'] );
		$this->assertSame( [ 'shopee_video' => 31 ], ContentSync::wants( $data ) );
		$data = ContentSync::input( $data, [ 'has_video' => '1', 'video' => '32', 'video_to_shopee' => '1' ] );
		$this->assertStringContainsString( 'chưa đạt chuẩn Shopee', implode( ' ', array_column( ContentSync::check( $data ), 'text' ) ) );
		$this->assertSame( 0, ContentSync::input( $data, [ 'has_video' => '1', 'video' => '999', 'video_to_shopee' => '1' ] )['video']['id'], 'Chỉ nhận video trong danh sách.' );
	}

	/** Khôi phục lấy lần ghi gần nhất thật sự đổi được gì, và chỉ những phần đã ghi. */
	public function test_the_last_write_that_can_be_put_back(): void {
		$this->assertSame( [], ContentSync::last_write( [] ) );
		$entry = static function ( array $done ): array {
			return [ 'at' => 5, 'done' => $done, 'want' => [ 'woo_name' => 'cũ', 'woo_text' => 'cũ' ] ];
		};
		$last = ContentSync::last_write( [ 'history' => [ $entry( [] ), $entry( [ 'woo_name', 'shopee_video' ] ) ] ] );
		$this->assertSame( [ 'woo_name' => 'cũ' ], $last['want'] );
	}

	/** Bản chỉ ghi website mà báo "Đã xong" làm người xem tưởng Shopee cũng đã đổi. */
	public function test_a_finished_draft_says_which_platform_was_written(): void {
		$only = [ 'history' => [ [ 'done' => [ 'woo_images' ] ] ], 'before' => [ 'woo_images' => [ 1 ] ] ];
		$this->assertSame( [ 'undone' => false, 'wrote' => [ 'woo_images' ], 'shopee' => false ], ContentSync::told( $only ) );
		$this->assertTrue( ContentSync::told( [ 'before' => [ 'shopee_images' => [ 'a' ] ] ] + $only )['shopee'], 'Shopee đã đổi ở một lần trước.' );
		$this->assertTrue( ContentSync::told( [ 'history' => [ [ 'done' => [ 'woo_images' ] ], [ 'done' => [ 'shopee_images' ] ] ] ] )['shopee'] );
		$this->assertSame( [ 'undone' => false, 'wrote' => [], 'shopee' => false ], ContentSync::told( [] ) );
		$this->assertSame( 'Shopee: ảnh, mô tả; website: ảnh', ContentSync::sides_of( [ 'woo_images', 'shopee_text', 'shopee_images' ] ) );
		$this->assertSame( '', ContentSync::sides_of( [] ) );
	}

	/**
	 * Bấm khôi phục lần hai là đảo ngược lần một: nút phải biết mình đang ở bên nào, kể cả với bản ghi từ trước 0.30.1.
	 *
	 * @dataProvider histories
	 * @param array<int,array<string,mixed>> $history Newest first.
	 */
	public function test_putting_back_twice_brings_the_sync_back( array $history, bool $undone, int $synced ): void {
		$history = array_map(
			static function ( array $entry ): array {
				return $entry + [ 'done' => [ 'woo_images' ], 'want' => [ 'woo_images' => [ [ 'id' => 1 ] ] ] ];
			},
			$history
		);
		$last = ContentSync::last_write( [ 'history' => $history ] );
		$this->assertSame( [ $undone, $synced ], [ $last['undone'], $last['synced'] ] );
		$this->assertSame( $undone, ContentSync::undone( [ 'history' => $history, 'undo' => true ] ) );
		$this->assertFalse( ContentSync::undone( [ 'history' => $history ] ), 'So lại hoặc duyệt lại sau đó thì không còn là "đã khôi phục"' );
	}

	/** @return array<string,array{0:array<int,array<string,mixed>>,1:bool,2:int}> */
	public static function histories(): array {
		$sync = [ 'at' => 10, 'undo' => false ];
		$old  = static function ( int $at ): array {
			return [ 'at' => $at, 'undo' => true ];
		};
		$new  = static function ( int $at, bool $undone ): array {
			return [ 'at' => $at, 'undo' => true, 'undone' => $undone, 'synced' => 10 ];
		};
		return [
			'vừa đồng bộ'                       => [ [ $sync ], false, 10 ],
			'bản cũ, khôi phục một lần'         => [ [ $old( 20 ), $sync ], true, 10 ],
			'bản cũ, bấm hai lần'               => [ [ $old( 30 ), $old( 20 ), $sync ], false, 10 ],
			'bản cũ, bấm ba lần'                => [ [ $old( 40 ), $old( 30 ), $old( 20 ), $sync ], true, 10 ],
			'bản mới, khôi phục'                => [ [ $new( 20, true ), $sync ], true, 10 ],
			'bản mới, hoàn tác'                 => [ [ $new( 30, false ), $new( 20, true ), $sync ], false, 10 ],
			'bản mới, lần đồng bộ đã bị cắt đi' => [ [ $new( 70, true ), $new( 60, false ) ], true, 10 ],
			'lần ghi hỏng không tính'           => [ [ [ 'at' => 50, 'undo' => true, 'done' => [] ], $old( 20 ), $sync ], true, 10 ],
			'đồng bộ lại sau khi khôi phục'     => [ [ [ 'at' => 90, 'undo' => false, 'undone' => false, 'synced' => 90 ], $old( 20 ), $sync ], false, 90 ],
		];
	}

	public function test_totals_count_what_needs_work(): void {
		$rows   = [
			[ 'state' => self::state( [ 'a' => 'A' ], [ 11 => 'A' ] ) ],
			[ 'state' => self::state( [ 'a' => 'A' ], [ 11 => 'B' ], [ 'description' => 'khác' ] ) ],
			[ 'state' => self::state( [ 'a' => 'A' ], [ 11 => 'A' ], [], [ 'videos' => [ 31 ] ] ) ],
		];
		$totals = ContentCompare::totals( $rows );
		$this->assertSame( [ 3, 1, 1, 1, 1 ], [ $totals['total'], $totals['ok'], $totals['images'], $totals['text'], $totals['video'] ] );
	}
}
