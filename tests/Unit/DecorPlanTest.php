<?php
/**
 * Decorated pictures: which photo gets which frame, what may be written on it, and never more than the shop may have.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Admin\Pages\CatalogDecor;
use Opalina\ShopeeSync\Catalog\ContentSync;
use Opalina\ShopeeSync\Catalog\Decor\DecorConfig;
use Opalina\ShopeeSync\Catalog\Decor\DecorPlan;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\Frames;
use Opalina\ShopeeSync\Catalog\Decor\GroupSet;
use PHPUnit\Framework\TestCase;

final class DecorPlanTest extends TestCase {

	const WISH = [
		'trio'   => true,
		'frames' => true,
	];

	protected function setUp(): void {
		delete_option( DecorConfig::OPTION );
	}

	/** Like "cover:1 trio:1,2,3 clean:4". */
	private static function said( array $photos, array $kinds, array $wish, int $max ): string {
		return implode(
			' ',
			array_map(
				static function ( array $step ): string {
					return $step['kind'] . ':' . implode( ',', $step['sources'] );
				},
				DecorPlan::arrange( $photos, array_fill_keys( $kinds, [] ), $wish, $max )
			)
		);
	}

	public function test_the_order_of_a_listing(): void {
		$all = [ 'cover', 'photo', 'trio' ];
		$this->assertSame( 'cover:1 trio:1,2,3 photo:2 photo:3 photo:4 clean:5', self::said( [ 1, 2, 3, 4, 5 ], $all, self::WISH, 9 ) );
		$this->assertSame( 'cover:1 photo:2 photo:3 clean:4', self::said( [ 1, 2, 3, 4 ], $all, [ 'trio' => false ] + self::WISH, 9 ) );
		$this->assertSame( 'cover:1 trio:1,2,3 clean:2 clean:3', self::said( [ 1, 2, 3 ], $all, [ 'frames' => false ] + self::WISH, 9 ) );
		$this->assertSame( 'cover:1 clean:2', self::said( [ 1, 2 ], $all, self::WISH, 9 ), 'Hai ảnh thì không ghép ba góc.' );
		$this->assertSame( 'cover:1 clean:1', self::said( [ 1 ], $all, self::WISH, 9 ), 'Một ảnh thì vẫn còn một tấm không khung.' );
		$this->assertSame( 'photo:1 photo:2 clean:3', self::said( [ 1, 2, 3 ], [ 'photo' ], self::WISH, 9 ), 'Không có cam kết thì dùng khung mỏng.' );
		$this->assertSame( 'cover:1 clean:2 clean:3', self::said( [ 1, 2, 3 ], [ 'cover' ], self::WISH, 9 ), 'Khung tự tải lên chỉ dùng cho ảnh đại diện.' );
		$this->assertSame( 'clean:1 clean:2', self::said( [ 1, 2, 3 ], [], self::WISH, 2 ) );
		$this->assertSame( '', self::said( [], $all, self::WISH, 9 ) );
	}

	public function test_never_more_than_allowed_and_always_a_real_photo(): void {
		foreach ( range( 1, 14 ) as $photos ) {
			foreach ( range( 1, 12 ) as $max ) {
				foreach ( [ true, false ] as $trio ) {
					$list = DecorPlan::arrange( range( 1, $photos ), array_fill_keys( [ 'cover', 'photo', 'trio' ], [] ), [ 'trio' => $trio ] + self::WISH, $max );
					$this->assertLessThanOrEqual( $max, count( $list ), "$photos ảnh, tối đa $max" );
					$this->assertSame( 'cover', $list[0]['kind'] );
					if ( $max > 1 ) {
						$this->assertSame( Frames::CLEAN, end( $list )['kind'], "$photos ảnh, tối đa $max: tấm cuối là ảnh thật" );
					}
				}
			}
		}
	}

	public function test_only_what_the_product_says_is_promised(): void {
		foreach ( [
			[ 'moi', 'Nhẫn Moissanite Xanh Lá 5 Li – Bạc S925', '' ],
			[ 'moi', 'Mặt Dây Moissanite Trắng, viền đá CZ', 'Bạc S925 xi bạch kim' ],
			[ 'da', 'Mặt Dây 3 Cánh Hoa Garnet Thiên Nhiên 4 Li – Bạc S925 Xi Bạch Kim Viền Đá CZ', '' ],
			[ 'da', 'Bông Tai Amethyst 6 Li Viền Moissanite – Bạc S925', '' ],
			[ 'ngoc', 'Dây Chuyền Ngọc Trai Biển 8 Li', 'Dây bạc S925' ],
			[ 'chung', 'Dây Chuyền Ngọc Trai Nước Ngọt 8 Li', 'Bạc S925. Khác ngọc trai biển.' ],
			[ 'chung', 'Dây Bạc Trơn 42 cm', '' ],
			[ 'chung', 'Mặt Dây Sapphire Nhân Tạo', 'Bạc 925' ],
			[ DecorPlan::NO_LINE, 'Hộp quà nhung', 'Hộp đựng quà.' ],
			[ DecorPlan::NO_LINE, 'Nhẫn Moissanite 5 Li', 'Vàng 10K' ],
		] as [ $line, $name, $text ] ) {
			$this->assertSame( $line, DecorPlan::line( $name, $text ), $name );
		}
	}

	public function test_gra_comes_with_moissanite_only(): void {
		$lines = ( new DecorConfig() )->lines();
		$this->assertContains( [ 'cert', 'Moissanite', 'kiểm định GRA' ], $lines['moi'] );
		$this->assertContains( [ 'cert', 'Kiểm định', 'theo yêu cầu' ], $lines['da'] );
		foreach ( [ 'da', 'ngoc', 'chung' ] as $line ) {
			$this->assertStringNotContainsString( 'GRA', (string) json_encode( $lines[ $line ] ) );
		}
		$config = new DecorConfig();
		$config->save_lines(
			[
				'da'  => [ 1 => [ 'cert', 'Kiểm định GRA', 'theo yêu cầu' ] ],
				'moi' => [ 1 => [ 'cert', 'Kiểm định GRA', 'kèm trong hộp' ] ],
			]
		);
		$lines = ( new DecorConfig() )->lines();
		$this->assertSame( [ [ 'cert', 'Kiểm định', 'theo yêu cầu' ], [ 'cert', 'Kiểm định GRA', 'kèm trong hộp' ] ], [ $lines['da'][1], $lines['moi'][1] ], 'Lời cũ của đá quý đã lỡ lưu thì cũng đổi theo, lời tự viết của Moissanite thì giữ.' );
	}

	public function test_the_wrong_certificate_is_noticed(): void {
		foreach ( [
			[ true, 'da', 'moi' ],
			[ true, 'moi', 'ngoc' ],
			[ true, 'ngoc', 'da' ],
			[ false, '', 'moi' ],
			[ false, 'da', 'da' ],
			[ false, 'da', 'chung' ],
			[ false, DecorPlan::NO_LINE, 'moi' ],
			[ false, 'chung', 'ngoc' ],
		] as [ $wrong, $chosen, $auto ] ) {
			$this->assertSame( $wrong, DecorPlan::mixed_up( $chosen, $auto ), "$chosen, $auto" );
		}
	}

	public function test_words_go_where_the_frame_has_a_place(): void {
		$frames = new Frames();
		$lines  = ( new DecorConfig() )->lines();
		[ $texts, $icons ] = DecorPlan::words( (array) $frames->kind( 'lua', 'trio' ), $lines['moi'], 'Nhẫn Sao Mai' );
		$this->assertSame( [ 'gem', 'cert', 'shield' ], $icons );
		$this->assertSame( [ 'Nhẫn Sao Mai', 'Moissanite', 'kiểm định GRA' ], [ $texts['name'], $texts['a1'], $texts['b1'] ] );
		$white = (array) $frames->kind( 'trang', 'cover' );
		$this->assertSame( [ [ 'name' => 'Nhẫn Sao Mai', 'all' => 'Bạc S925 cao cấp · Moissanite kiểm định GRA · Bảo hành 12 tháng' ], [] ], DecorPlan::words( $white, $lines['moi'], 'Nhẫn Sao Mai' ), 'Cả ba cam kết nằm trên một dòng.' );
		$this->assertSame( 'Nhẫn', implode( '', DecorPlan::words( $white, [], 'Nhẫn' )[0] ), 'Không rõ chất liệu thì chỉ có tên.' );
		$this->assertSame( [ [], [] ], DecorPlan::words( (array) $frames->kind( 'lua', 'photo' ), $lines['moi'], 'Nhẫn' ), 'Khung mỏng không có chữ.' );
		$this->assertSame( [ 'h1' => 'Một', 'sub' => 'ba' ], DecorPlan::words( (array) $frames->kind( 'dem', 'wide' ), [], '', [ 'Một', '', 'ba' ] )[0] );
		$this->assertSame( 'Mặt Dây Garnet 4 Li', DecorPlan::short_name( 'Mặt Dây Garnet 4 Li (Kèm hộp) – Bạc S925 Xi Bạch Kim' ) );
		$this->assertSame( 'Dây A – Bạc S925', DecorPlan::short_name( 'Dây A – Bạc S925' ), 'Phần đầu quá ngắn thì giữ cả tên.' );
	}

	public function test_a_strange_focus_becomes_a_useful_one(): void {
		$this->assertSame( [ 50.0, 50.0, 1.0 ], DecorPlan::focus( 'lạ' ) );
		$this->assertSame( [ 0.0, 100.0, 3.0 ], DecorPlan::focus( [ '-5', '900', '99' ] ) );
		$this->assertSame( [ 30.0, 50.0, 1.5 ], DecorPlan::focus( [ '30', 'x', '1.5' ] ) );
	}

	public function test_the_promises_can_be_changed_but_not_broken(): void {
		$config = new DecorConfig();
		$config->save_lines( [ 'da' => [ [ 'la', str_repeat( 'dài ', 20 ), [ 'mảng' ] ], [ [ 'mảng' ], '' ] ], 'x' => 'lạ' ] );
		$lines = ( new DecorConfig() )->lines();
		$this->assertSame( DecorConfig::LINES['moi'][1], $lines['moi'] );
		$this->assertSame( [ 'gem', DecorConfig::MAX_WORDS ], [ $lines['da'][0][0], mb_strlen( $lines['da'][0][1] ) ] );
		$this->assertSame( DecorConfig::LINES['da'][1][1], $lines['da'][1], 'Để trống thì lấy lại lời có sẵn.' );
		$config->save_banner( 'dem', [ 'Mùa lễ', '', '' ] );
		$this->assertSame( [ 'Mùa lễ', '', '' ], ( new DecorConfig() )->banner( 'dem', [ 'banner' => [ 'a', 'b', 'c' ] ] ) );
		$config->save_banner( 'dem', [ ' ', '', '' ] );
		$this->assertSame( [ 'a', 'b', 'c' ], ( new DecorConfig() )->banner( 'dem', [ 'banner' => [ 'a', 'b', 'c' ] ] ) );
	}

	public function test_pictures_without_a_partner_are_left_out_of_the_comparison(): void {
		$made = [
			'x1' => [
				'kind'    => 'cover',
				'sources' => [ 11 ],
			],
			'x2' => [
				'kind'    => 'trio',
				'sources' => [ 11, 12, 13 ],
			],
			'x3' => [
				'kind'    => 'photo',
				'sources' => [ 12 ],
			],
		];
		$this->assertSame( [ 'x2' ], DecorPlan::extras( $made, [ 'x1', 'x2', 'x3', 'x4' ], [ 'x4' => [ 13 ] ] ) );
		$this->assertSame( [ 'x4' ], DecorPlan::extras( $made, [ 'x1', 'x4' ], [ 'x4' => [ 11 ] ] ), 'Cùng một ảnh, một tấm có khung một tấm không.' );
		$this->assertSame( [], DecorPlan::extras( $made, [ 'x4', 'x5' ], [ 'x4' => [ 11 ], 'x5' => [ 11 ] ] ), 'Bài không trang trí thì để như cũ.' );
		// Ảnh ghép ở lại Shopee khi gửi, không bao giờ sang website.
		$shopee = [
			'images' => [ [ 'image' => 'x1' ], [ 'image' => 'x2' ] ],
			'extras' => [ 'x2' ],
		];
		$this->assertSame( [ 11 ], ContentSync::attachments( [ [ 'images' => [ 11, 21 ], 'extras' => [ 21 ] ] ] ) );
		$this->assertSame( [ 'x2' ], $shopee['extras'] );
	}

	public function test_what_is_written_depends_on_where_to(): void {
		$row  = [ 'products' => [ [ 'id' => 1 ] ] ];
		$plan = [
			'shopee' => [ [ 'image' => 'a' ] ],
			'woo'    => [ [ 'id' => 5 ] ],
			'same'   => [
				'shopee' => false,
				'woo'    => false,
			],
		];
		$this->assertSame( [ 'shopee_images' ], array_keys( DecorRows::want( $row, $plan, 'shopee' ) ) );
		$this->assertSame( [ 'shopee_images', 'woo_images' ], array_keys( DecorRows::want( $row, $plan, 'both' ) ) );
		$this->assertSame( [ 'woo_images' ], array_keys( DecorRows::want( $row, $plan, 'woo' ) ) );
		$row['products'][] = [ 'id' => 2 ];
		$this->assertSame( [], DecorRows::want( $row, $plan, 'woo' ), 'Bài gồm nhiều sản phẩm thì không ghi vào website.' );
		$this->assertTrue( DecorRows::shopee_only( $row, 'woo' ) );
		$plan['same']['shopee'] = true;
		$this->assertSame( [], DecorRows::want( $row, $plan, 'shopee' ) );
	}

	public function test_every_style_is_complete(): void {
		$frames = new Frames();
		$this->assertSame( [ 'vong', 'lua', 'dem', 'xuan', 'trang', 'tach', 'chin' ], array_keys( $frames->styles() ) );
		foreach ( $frames->styles() as $id => $style ) {
			$this->assertNotSame( '', $style['name'] . $style['when'], $id );
			$this->assertCount( 3, $style['banner'], $id );
			$nine = $frames->nine( $id );
			$this->assertSame( [], array_diff( $nine ? [ 'cover', 'view', 'close', 'pair', 'angles', 'mix', 'spec', 'size', 'chain', 'gift', 'care', 'shop', 'wide' ] : [ 'cover', 'photo', 'trio', 'shop', 'wide' ], array_keys( $style['kinds'] ) ), $id );
			foreach ( $style['kinds'] as $kind => $frame ) {
				$this->assertFileExists( $frames->overlay( $id, $kind ) );
				$this->assertFileExists( str_replace( '.webp', '-s.webp', $frames->overlay( $id, $kind ) ) );
				$this->assertCount( [ 'trio' => 3, 'angles' => 3, 'pair' => 2, 'mix' => 2, 'gift' => 0 ][ $kind ] ?? 1, $frame['photos'], $id . ' ' . $kind );
				foreach ( $frame['texts'] as $text ) {
					$this->assertFileExists( Frames::font( $text['f'] ) );
				}
				if ( $frame['icons'] ) {
					$this->assertFileExists( $frames->icons( $id ) );
				}
			}
			$this->assertSame( $nine ? 13 : ( in_array( $id, [ 'trang', 'tach' ], true ) ? 5 : 0 ), count( array_filter( array_column( $style['kinds'], 'white' ) ) ), $id . ': chỉ trang trắng mới đặt trọn ảnh nền trắng' );
			$cover = $style['kinds']['cover']['photos'][0];
			$this->assertGreaterThanOrEqual( 0.4, $cover['w'] * $cover['h'] / 1440000, $id . ': Shopee muốn sản phẩm chiếm từ 40% ảnh' );
		}
		$this->assertSame( [ 'tach', 'chin' ], array_values( array_filter( array_keys( $frames->styles() ), [ $frames, 'cuts' ] ) ) );
		$this->assertSame( [ $frames->overlay( 'chin', 'view' ), $frames->overlay( 'trang', 'wide' ) ], [ $frames->overlay( 'chin', 'close' ), $frames->overlay( 'chin', 'wide' ) ], 'Cận cảnh dùng khung của ảnh thật, banner dùng của Nền Trắng.' );
		$this->assertSame( [ $frames->overlay( 'trang', 'cover' ), $frames->kind( 'trang', 'trio' ) ], [ $frames->overlay( 'tach', 'cover' ), $frames->kind( 'tach', 'trio' ) ], 'Mẫu tách nền dùng đúng khung của Nền Trắng.' );
		foreach ( range( 2, GroupSet::MOST ) as $count ) {
			$mix = $frames->kind( 'chin', Frames::MIX, Frames::drawing( Frames::MIX, 'moi', $count ) );
			$this->assertCount( $count, $mix['photos'], 'Mỗi món một ô.' );
			$this->assertSame( array_merge( [ 'name' ], array_map( static function ( int $i ): string { return 'm' . $i; }, range( 0, $count - 1 ) ) ), array_column( $mix['texts'], 'k' ) );
		}
		foreach ( [ Frames::GIFT, Frames::CARE ] as $kind ) {
			$this->assertStringEndsWith( $kind . '-pha.webp', $frames->overlay( 'chin', $kind, DecorConfig::MIXED ) );
			$this->assertFileExists( $frames->overlay( 'chin', $kind, DecorConfig::MIXED ) );
		}
		$own = new Frames( [ 'own9' => [ 'name' => 'Riêng', 'when' => '', 'file' => 9, 'slot' => [ 'x' => 0, 'y' => 0, 'w' => 1200, 'h' => 1200 ] ] ] );
		$this->assertSame( [ true, 'Riêng', null, 'f9' ], [ $own->has( 'own9' ), $own->name( 'own9' ), $own->kind( 'own9', 'trio' ), $own->version( 'own9' ) ] );
		$this->assertSame( [ true, false, 'Mẫu đã xóa' ], [ $own->has( Frames::PLAIN ), $own->has( 'own8' ), $own->name( 'own8' ) ] );
	}

	public function test_the_choices_of_the_page(): void {
		$frames = new Frames();
		$usual  = [ 'style' => 'vong', 'wish' => self::WISH + [ 'old' => true, 'more' => true ], 'to' => 'shopee' ];
		$this->assertSame( $usual, CatalogDecor::choice( [], $frames ), 'Không chọn gì thì chỉ ghi Shopee.' );
		$this->assertSame( $usual, CatalogDecor::choice( [ 'style' => [ 'x' ], 'to' => 'x', 'trio' => '1' ], $frames ) );
		$choice = CatalogDecor::choice( [ 'style' => 'none', 'to' => 'both', 'trio' => '0', 'frames' => '0', 'old' => '0' ], $frames );
		$this->assertFalse( $choice['wish']['old'] );
		$this->assertSame( $choice, CatalogDecor::choice( CatalogDecor::args( $choice ), $frames ) );
		foreach ( [
			'1' => [ false, true ],
			'2' => [ true, false ],
			'0' => [ false, false ],
		] as $old => $wish ) {
			$choice = CatalogDecor::choice(
				[
					'style' => 'chin',
					'old'   => (string) $old,
				],
				$frames
			);
			$this->assertSame( $wish, [ $choice['wish']['old'], $choice['wish']['more'] ], 'Bộ 9 Ảnh: thêm góc nhìn, dùng lại ảnh cũ, hoặc để trống.' );
			$this->assertSame( $choice, CatalogDecor::choice( CatalogDecor::args( $choice ), $frames ) );
		}
		$this->assertTrue( CatalogDecor::choice( [ 'style' => 'chin', 'old' => '2', 'to' => 'woo' ], $frames )['wish']['more'], 'Website không có ảnh cũ của Shopee để dùng lại.' );
		$this->assertTrue( CatalogDecor::choice( [ 'style' => 'vong', 'old' => '2' ], $frames )['wish']['old'] );
		$this->assertSame( [ 'xuan', 'dem', 'vong' ], array_map( [ CatalogDecor::class, 'season' ], [ 2, 12, 6 ] ) );
	}

	public function test_a_photo_moves_only_when_the_product_would_be_cut(): void {
		$slot = [ 'w' => 1200, 'h' => 900 ];
		$this->assertSame( DecorPlan::FOCUS, DecorPlan::aim( 2000, 2000, [ 0.3, 0.35, 0.7, 0.75 ], $slot ), 'Đã nằm gọn thì giữ nguyên, ảnh cũ không phải làm lại.' );
		$this->assertSame( [ 50.0, 0.0, 1.0 ], DecorPlan::aim( 2000, 2000, [ 0.3, 0.05, 0.7, 0.4 ], $slot ), 'Món hàng ở sát mép trên thì dời khung lên.' );
		$this->assertSame( [ 50.0, 100.0, 1.0 ], DecorPlan::aim( 2000, 2000, [ 0.3, 0.7, 0.7, 0.98 ], $slot ) );
		$this->assertSame( [ 10.0, 50.0, 1.0 ], DecorPlan::aim( 2000, 1000, [ 0.2, 0.3, 0.4, 0.6 ], [ 'w' => 500, 'h' => 500 ] ), 'Ảnh ngang trong ô vuông thì dời sang bên.' );
		$this->assertSame( DecorPlan::FOCUS, DecorPlan::aim( 0, 0, [ 0.3, 0.05, 0.7, 0.4 ], $slot ) );
	}
}
