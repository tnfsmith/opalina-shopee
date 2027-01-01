<?php
/**
 * Watching the chosen style and the ready-made covers.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Admin\Pages\CatalogDecor;
use Opalina\ShopeeSync\Admin\Pages\DecorCovers;
use Opalina\ShopeeSync\Admin\Pages\DecorRenew;
use Opalina\ShopeeSync\Catalog\Decor\Composer;
use Opalina\ShopeeSync\Catalog\Decor\CoverPack;
use Opalina\ShopeeSync\Catalog\Decor\DecorConfig;
use Opalina\ShopeeSync\Catalog\Decor\DecorPlan;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\DecorStore;
use Opalina\ShopeeSync\Catalog\Decor\Frames;
use Opalina\ShopeeSync\Catalog\Decor\Redrawn;
use Opalina\ShopeeSync\Catalog\Decor\StyleWatch;
use Opalina\ShopeeSync\Catalog\Health;
use Opalina\ShopeeSync\Catalog\Picture;
use PHPUnit\Framework\TestCase;

final class StyleWatchTest extends TestCase {

	/** Các bài thử này nói về mẫu plugin tự ghép: tắt "Chỉ nhận ảnh theo chuẩn". */
	protected function setUp(): void {
		$GLOBALS['opl_test_options'][ DecorConfig::OPTION ]['strict'] = false;
	}

	protected function tearDown(): void {
		unset( $GLOBALS['opl_test_options'][ DecorConfig::OPTION ]['strict'] );
	}

	public function test_only_what_one_press_can_change_is_counted_as_open(): void {
		$one    = static function ( string $state ): array {
			return [
				'state' => $state,
				'why'   => '',
			];
		};
		$counts = StyleWatch::counts(
			[
				1 => [ 'shopee' => $one( StyleWatch::OK ), 'woo' => $one( StyleWatch::NEW ) ],
				2 => [ 'shopee' => $one( StyleWatch::OLD ) ],
				3 => [ 'shopee' => $one( StyleWatch::LOOK ), 'woo' => $one( StyleWatch::OLD ) ],
				4 => [ 'shopee' => $one( StyleWatch::BUSY ) ],
				5 => [],
			]
		);
		$this->assertSame( [ 1, 1, 1, 1, 0 ], [ $counts['shopee'][ StyleWatch::OK ], $counts['shopee'][ StyleWatch::OLD ], $counts['shopee'][ StyleWatch::LOOK ], $counts['shopee'][ StyleWatch::BUSY ], $counts['shopee'][ StyleWatch::NEW ] ] );
		$this->assertSame( [ 'shopee' => 1, 'woo' => 2 ], StyleWatch::todo( $counts ), 'Món phải xem riêng thì không tính vào nút đổi hàng loạt.' );
		$this->assertSame( [], StyleWatch::counts( [ 1 => [] ] ), 'Chưa chọn mẫu thì không có gì để đếm.' );
		$this->assertSame( [], StyleWatch::todo( [ 'lạ' => [ StyleWatch::NEW => 3 ] ] ) );
	}

	public function test_a_product_with_two_listings_is_one_product_on_the_website(): void {
		$row  = static function ( array $products, string $skip = '' ): array {
			return [
				'products' => array_map(
					static function ( int $id ): array {
						return [ 'id' => $id ];
					},
					$products
				),
				'skip'     => $skip,
			];
		};
		$rows = [
			11 => $row( [ 5 ], 'có thể SKU ghép nhầm' ),
			12 => $row( [ 5 ] ),
			13 => $row( [ 6 ] ),
			14 => $row( [ 6 ] ),
			15 => $row( [ 7, 8 ] ),
			16 => $row( [ 9 ], 'có thể SKU ghép nhầm' ),
		];
		$this->assertSame( [ 12, 13, 16 ], array_keys( DecorRows::alone( $rows ) ), 'Ưu tiên bài không có nghi vấn, rồi tới bài đứng trước.' );
		$this->assertSame(
			[
				5 => $rows[12],
				6 => $rows[13],
				9 => $rows[16],
			],
			DecorRows::by_product( $rows ),
			'Tìm theo mã sản phẩm website, không theo mã bài Shopee.'
		);
	}

	public function test_what_is_newer_in_a_style_that_is_used_already(): void {
		$made = [ 'deco' => [ 'style' => 'chin' ] ];
		$want = [
			'shopee_images' => [ [ 'image' => 'a' ], $made, $made ],
			'woo_images'    => [ [ 'id' => 3 ], $made, [ 'id' => 4 ] ],
		];
		$this->assertSame( [ 2, 1, 0 ], [ CatalogDecor::newer( $want ), CatalogDecor::newer( array_slice( $want, 1 ) ), CatalogDecor::newer( [] ) ] );
	}

	public function test_a_doubt_about_the_listing_does_not_hold_back_the_website(): void {
		$row = [
			'skip' => 'hai bên không chung ảnh nào, có thể SKU ghép nhầm',
			'only' => '',
			'held' => '',
		];
		$this->assertSame( '', DecorRows::why_not( $row, 'woo', false ) );
		$this->assertSame( $row['skip'], DecorRows::why_not( $row, 'shopee', true ) );
		$this->assertSame( $row['skip'], DecorRows::why_not( $row, 'both', false ) );
	}

	/** Bài bán nhiều sản phẩm hoặc dùng ảnh dọc: khung bọc từng ảnh thì phải xem riêng, còn Bộ 9 Ảnh làm mới cả bộ nên đổi được. */
	public function test_the_set_of_nine_fits_listings_other_styles_do_not(): void {
		$row = [
			'skip' => '',
			'only' => 'một bài Shopee bán 2 sản phẩm website',
			'held' => '',
		];
		$this->assertSame( [ '', $row['only'], '' ], [ DecorRows::why_not( $row, 'shopee', true ), DecorRows::why_not( $row, 'shopee', false ), DecorRows::why_not( $row, 'woo', false ) ] );
	}

	public function test_the_health_page_tells_about_the_style(): void {
		$state = [
			'blocker'      => '',
			'manage_stock' => true,
			'currency'     => 'VND',
			'synced_at'    => 1000000,
			'stock_sync'   => true,
			'chosen'       => 0,
			'ruled'        => 0,
			'template'     => 5,
			'ai_ready'     => true,
		];
		$look  = static function ( array $more ) use ( $state ): array {
			$by = array_column( Health::check( [], $state + $more, 1000100 ), null, 'label' );
			return isset( $by['Mẫu trang trí'] ) ? [ $by['Mẫu trang trí']['level'], $by['Mẫu trang trí']['fix'] ] : [];
		};
		$this->assertSame( [], $look( [] ) );
		$this->assertSame( [ Health::WARN, 'watch' ], $look( [ 'style' => null ] ) );
		$this->assertSame( [ Health::WARN, 'watch' ], $look( [ 'style' => [ 'shopee' => 0, 'woo' => 2 ] ] ) );
		$this->assertSame( [ Health::OK, '' ], $look( [ 'style' => [ 'shopee' => 0, 'woo' => 0 ] ] ) );
		$look = static function ( array $more ) use ( $state ): array {
			$by = array_column( Health::check( [], $state + $more, 1000100 ), null, 'label' );
			return isset( $by['Bản vẽ của mẫu'] ) ? [ $by['Bản vẽ của mẫu']['level'], $by['Bản vẽ của mẫu']['fix'] ] : [];
		};
		$this->assertSame( [], $look( [] ) );
		$this->assertSame( [], $look( [ 'late' => [ 'shopee' => 0, 'woo' => 0 ] ] ), 'Không còn bài cũ thì không cần nói.' );
		$this->assertSame( [ Health::WARN, 'renew' ], $look( [ 'late' => [ 'shopee' => 3, 'woo' => 0 ] ] ) );
	}

	public function test_which_picture_takes_the_place_of_which(): void {
		$frames = new Frames();
		$drawn  = $frames->kind( 'chin', Frames::CARE, 'da' )['at'];
		$spec   = static function ( string $kind, array $sources ): array {
			return [
				'deco' => [
					'key'     => 'mới',
					'style'   => 'chin',
					'kind'    => $kind,
					'sources' => $sources,
				],
			];
		};
		$live   = static function ( string $kind, array $sources, int $at ): array {
			return [
				'key'     => 'cũ',
				'style'   => 'chin',
				'kind'    => $kind,
				'sources' => $sources,
				'at'      => $at,
			];
		};
		$list   = [ [ 'image' => 'bia' ], $spec( Frames::VIEW, [ 2 ] ), $spec( Frames::VIEW, [ 3 ] ), $spec( Frames::CARE, [ 1 ] ), $spec( Frames::SIZE, [ 1 ] ) ];
		$found  = Redrawn::pictures(
			$frames,
			$list,
			[
				'bia' => $live( Frames::COVER, [ 1 ], 1 ),
				'g3'  => $live( Frames::VIEW, [ 3 ], $drawn - 60 ),
				'g9'  => $live( Frames::VIEW, [ 9 ], $drawn - 60 ),
				'bh'  => $live( Frames::CARE, [ 1 ], $drawn - 60 ),
			],
			'da'
		);
		$this->assertSame( [ 'g9', 'g3', 'bh', '' ], array_column( $found, 'before' ), 'Cùng ảnh gốc trước, rồi mới tới cùng loại.' );
		$this->assertSame( [ Redrawn::CONTENT, Redrawn::CONTENT, Redrawn::DESIGN, Redrawn::ADDED ], array_column( $found, 'why' ) );
		$this->assertStringContainsString( 'DOJILAB', $found[2]['note'] );
		$after = Redrawn::pictures( $frames, [ $spec( Frames::CARE, [ 1 ] ) ], [ 'bh' => $live( Frames::CARE, [ 1 ], $drawn + 60 ) ], 'da' );
		$this->assertSame( [ Redrawn::CONTENT ], array_column( $after, 'why' ), 'Làm sau ngày vẽ lại mà vẫn khác thì do ảnh hoặc chữ đã đổi.' );
		$this->assertSame( [], Redrawn::pictures( $frames, [ [ 'image' => 'bia' ], [ 'id' => 5 ] ], [ 'bia' => $live( Frames::COVER, [ 1 ], 1 ) ], 'da' ), 'Không có tấm nào phải làm lại.' );
		$two  = [
			'bia' => $live( Frames::COVER, [ 1 ], 1 ),
			'cd'  => $live( Frames::SIZE, [ 1 ], $drawn + 60 ),
		];
		$gone = Redrawn::pictures( $frames, [ [ 'image' => 'bia' ] ], $two, 'da' );
		$this->assertSame( [ [ Frames::SIZE, 'cd', [], Redrawn::DROPPED ] ], array_map( static function ( array $one ): array { return [ $one['kind'], $one['before'], $one['after'], $one['why'] ]; }, $gone ), 'Bài chỉ thừa một tấm cũng phải báo.' );
		$this->assertSame( [], Redrawn::pictures( $frames, [], $two, 'da' ), 'Không có gì phải ghi thì không tấm nào bị bỏ.' );
	}

	public function test_what_one_press_updates(): void {
		$one   = static function ( string $style, string $look ): array {
			return [
				'style' => $style,
				'look'  => $look,
			];
		};
		$board = [
			7 => [
				'shopee' => $one( 'chin', '' ),
				'woo'    => $one( 'vong', '' ),
			],
			8 => [
				'shopee' => $one( 'chin', 'có thể SKU ghép nhầm' ),
				'woo'    => $one( 'vong', '' ),
			],
		];
		$this->assertSame(
			[
				'shopee' => [ 'chin' => 1 ],
				'woo'    => [ 'vong' => 2 ],
			],
			Redrawn::counts( $board )
		);
		$this->assertSame( [ 'shopee', 'woo' ], array_keys( DecorRenew::ready( $board[7], 'both' ) ) );
		$this->assertSame( [ 'shopee' ], array_keys( DecorRenew::ready( $board[7], 'shopee' ) ) );
		$this->assertSame( [ 'woo' ], array_keys( DecorRenew::ready( $board[8], 'both' ) ), 'Bài nghi ghép nhầm thì chừa lại.' );
		$this->assertSame( [], DecorRenew::ready( $board[8], 'shopee' ) );
		$this->assertSame( [ 'both', 'both', 'woo' ], [ DecorRenew::to( null ), DecorRenew::to( 'lạ' ), DecorRenew::to( 'woo' ) ] );
	}

	public function test_the_news_say_what_was_drawn_again(): void {
		$news = Redrawn::news( new Frames() );
		$this->assertSame( [ 'chin care', 'chin gift', 'vong cover' ], [ $news[0]['style'] . ' ' . $news[0]['kind'], $news[1]['style'] . ' ' . $news[1]['kind'], $news[2]['style'] . ' ' . $news[2]['kind'] ] );
		$days = array_column( $news, 'at' );
		rsort( $days );
		$this->assertSame( $days, array_column( $news, 'at' ) );
	}

	public function test_an_update_keeps_how_the_style_was_used(): void {
		$this->assertSame(
			[
				'trio'   => false,
				'frames' => true,
				'old'    => false,
				'more'   => false,
			],
			DecorRows::wish(
				[
					'trio' => '0',
					'old'  => '0',
				],
				true
			)
		);
		$this->assertSame( [ true, false ], [ DecorRows::wish( [ 'old' => '2' ], true )['old'], DecorRows::wish( [ 'old' => '2' ], true )['more'] ] );
		$this->assertSame( DecorRows::wish( [], false ), DecorRows::wish( [ 'old' => '2' ], false ), 'Chỉ Bộ 9 Ảnh có cách dùng ảnh cũ này.' );
		$this->assertSame( DecorRows::wish( [], true ), DecorRows::wish( [ 'old' => [ 'x' ] ], true ) );
	}

	public function test_every_cover_is_complete(): void {
		$covers = Frames::covers();
		$this->assertSame( [ 'lua', 'bien', 'ngoc', 'da', 'tet', 'mai', 'hong', 'oai', 'dem', 'khuya', 'suong', 'than', 'cham', 'su', 'lam', 'phan', 'kem', 'reu', 'vang', 'tim', 'luoi', 'giay' ], array_keys( $covers ) );
		$this->assertCount( 22, array_unique( array_column( $covers, 'name' ) ) );
		$files = [];
		foreach ( $covers as $id => $cover ) {
			$flat = ! empty( $cover['flat'] );
			$this->assertSame( [ 1, 2, 3 ], array_keys( Frames::shots( $cover ) ), $id . ': mỗi chỗ có ba ảnh' );
			foreach ( Frames::shots( $cover ) as $n => $shot ) {
				$this->assertSame( array_keys( DecorCovers::KINDS ), array_keys( $shot['kinds'] ), $id . $n );
				$this->assertGreaterThanOrEqual( 3, count( $shot['banner'] ) );
				$this->assertLessThanOrEqual( $flat ? count( DecorPlan::BANNER ) : 3, count( $shot['banner'] ) );
				$this->assertSame( '', implode( '', array_keys( array_slice( $shot['banner'], DecorConfig::TITLES ), '', true ) ), 'Nhãn của món nào cũng có chữ sẵn' );
				foreach ( $shot['banner'] as $words ) {
					$this->assertLessThanOrEqual( DecorConfig::MAX_BANNER, mb_strlen( $words ) );
				}
				foreach ( DecorCovers::PLACES as $place ) {
					$kind = $place['kind'];
					$file = Frames::folder() . '/' . $shot['kinds'][ $kind ]['file'];
					$real = (array) getimagesize( $file . '.webp' );
					$this->assertGreaterThanOrEqual( $place['w'], $real[0], 'Không phóng to hình có sẵn: ' . $file );
					$this->assertSame( $place['h'], (int) round( $place['w'] * $real[1] / $real[0] ), $file );
					$this->assertFileExists( $file . '-s.webp' );
					$keys = array_column( $shot['kinds'][ $kind ]['texts'], 'k' );
					$this->assertSame( [], array_diff( $keys, array_slice( DecorPlan::BANNER, 0, count( $shot['banner'] ) ) ), 'Chỗ nào cũng có lời: ' . $file );
					$this->assertSame( $keys, array_unique( $keys ) );
					$this->assertSame( Frames::SHOP === $kind ? [] : [ 'h1', 'h2', 'sub' ], array_slice( $keys, 0, 3 ), 'Ảnh bìa shop không có chữ: Shopee đè tên shop lên đó.' );
					$files[ $file ] = md5_file( $file . '.webp' );
				}
			}
		}
		$this->assertCount( 22 * 3 * 4, array_unique( $files ), 'Không ảnh nào lặp lại ảnh khác' );
	}

	public function test_no_ready_word_is_left_out_of_a_picture(): void {
		foreach ( Frames::covers() as $id => $cover ) {
			foreach ( Frames::shots( $cover ) as $i => $shot ) {
				$words = array_combine( array_slice( DecorPlan::BANNER, 0, count( $shot['banner'] ) ), $shot['banner'] );
				foreach ( DecorCovers::PLACES as $place ) {
					$kind  = $shot['kinds'][ $place['kind'] ];
					$scale = $place['w'] / $kind['w'];
					foreach ( $kind['texts'] as $spot ) {
						$line = $words[ $spot['k'] ] ?? '';
						$said = Composer::fit( $line, Frames::font( $spot['f'] ), $spot['s'] * $scale, $spot['w'] * $scale );
						$this->assertSame( $line, $said[1], "$id, ảnh " . ( $i + 1 ) . ", {$place['w']} px: chữ dài hơn chỗ dành sẵn" );
						$this->assertGreaterThan( 0.85, $said[0] / ( $spot['s'] * $scale ), "$id, ảnh " . ( $i + 1 ) . ': chữ bị thu nhỏ quá' );
					}
				}
			}
		}
	}

	public function test_long_words_get_smaller_before_they_are_cut(): void {
		$font = Frames::font( 'serif-bold' );
		foreach ( [ 'thêm món này', 'thêm chút xanh', 'đêm cuối năm' ] as $line ) {
			foreach ( [ 34, 68, 113.33 ] as $size ) {
				[ $small, $said ] = Composer::fit( $line, $font, $size, $size * 5.2 );
				$this->assertSame( $line, $said );
				$this->assertLessThanOrEqual( $size, $small );
			}
		}
		$this->assertNotSame( 'Một câu dài hơn hẳn chỗ dành sẵn', Composer::fit( 'Một câu dài hơn hẳn chỗ dành sẵn', $font, 68, 200 )[1] );
	}

	public function test_the_first_picture_keeps_the_words_saved_before(): void {
		$this->assertSame( [ 'bia-lua', 'bia-lua-2', 'bia-lua-3' ], [ Frames::cover_key( 'lua', 1 ), Frames::cover_key( 'lua', 2 ), Frames::cover_key( 'lua', 3 ) ] );
		$this->assertSame( [ 'tet', DecorCovers::season( (int) gmdate( 'n', time() + 7 * 3600 ) ) ], [ DecorCovers::opened( 'tet' ), DecorCovers::opened( 'khong-co' ) ] );
	}

	public function test_the_whole_set_comes_in_one_file(): void {
		$cover = Frames::covers()['phan'];
		$this->assertSame( 'opalina-phan-ngoc.zip', CoverPack::zip_name( $cover['name'] ) );
		$zip   = CoverPack::build( $cover, [ 2 => [ 'MỘT', 'VIÊN', 'Lời mới' ] + $cover['more'][0]['banner'] ], [ 'shop' => DecorCovers::PLACES['shop'], 'card' => DecorCovers::PLACES['card'] ] );
		$path  = tempnam( sys_get_temp_dir(), 'opl' );
		file_put_contents( $path, $zip );
		$open = new \ZipArchive();
		$this->assertTrue( $open->open( $path ) );
		$names = [];
		for ( $i = 0; $i < $open->numFiles; $i++ ) {
			$names[] = (string) $open->getNameIndex( $i );
		}
		$this->assertSame(
			[
				'anh-bia/opalina-phan-ngoc-anh-bia-1-1200x518.jpg',
				'tab-san-pham/opalina-phan-ngoc-tab-san-pham-1-720x1108.jpg',
				'anh-bia/opalina-phan-ngoc-anh-bia-2-1200x518.jpg',
				'tab-san-pham/opalina-phan-ngoc-tab-san-pham-2-720x1108.jpg',
				'anh-bia/opalina-phan-ngoc-anh-bia-3-1200x518.jpg',
				'tab-san-pham/opalina-phan-ngoc-tab-san-pham-3-720x1108.jpg',
				'doc-truoc.txt',
			],
			$names
		);
		foreach ( array_slice( $names, 0, 6 ) as $name ) {
			$bytes = (string) $open->getFromName( $name );
			$place = DecorCovers::PLACES[ 0 === strpos( $name, 'anh-bia' ) ? 'shop' : 'card' ];
			$about = (array) getimagesizefromstring( $bytes );
			$this->assertSame( [ $place['w'], $place['h'], 'image/jpeg' ], [ $about[0], $about[1], $about['mime'] ], $name );
			$this->assertLessThanOrEqual( $place['most'], strlen( $bytes ), $name );
		}
		$this->assertStringContainsString( 'tab-san-pham, cỡ 720x1108', (string) $open->getFromName( 'doc-truoc.txt' ) );
		$open->close();
		unlink( $path );
	}

	public function test_the_names_of_the_pieces_are_never_empty(): void {
		$ready = [ 'Một', 'Hai', 'Nhỏ', '', 'Garnet', 'Citrine' ];
		$this->assertSame( [ 'A', '', '', '', 'Garnet', 'Topaz' ], DecorConfig::labels( [ 'A', '', '', '', '', 'Topaz' ], $ready ) );
		$this->assertSame( [ 'A', 'B', 'C', '', 'Garnet', 'Citrine' ], DecorConfig::labels( [ 'A', 'B', 'C' ], $ready ), 'Lời lưu từ bản trước chỉ có ba dòng' );
		$config = new DecorConfig();
		$config->save_banner( 'cover-suong', [ 'A', '', '', '', '', 'Topaz' ] );
		$this->assertSame( [ 'A', '', '', '', 'Garnet', 'Topaz' ], ( new DecorConfig() )->banner( 'cover-suong', [ 'banner' => $ready ] ) );
		$config->save_banner( 'cover-suong', [ '', '', '', '', 'Garnet', 'Topaz' ] );
		$this->assertSame( $ready, ( new DecorConfig() )->banner( 'cover-suong', [ 'banner' => $ready ] ), 'Xóa ba ô đầu là lấy lại lời có sẵn' );
		$frame = Frames::covers()['suong']['kinds'][ Frames::CARD ];
		$words = DecorPlan::words( $frame, [], '', Frames::covers()['suong']['banner'] )[0];
		$this->assertSame( [ 'MỖI NGÀY', 'Topaz', 'Moissanite xanh' ], [ $words['h1'], $words['m1'], $words['m6'] ] );
		$this->assertArrayNotHasKey( 'goc', $words, 'Banner đứng không có dòng ở góc' );
	}

	public function test_every_label_wears_the_colour_of_its_stone(): void {
		$colour = [];
		foreach ( Frames::shots( Frames::covers()['suong'] ) as $shot ) {
			$labels = array_slice( $shot['banner'], DecorConfig::TITLES );
			foreach ( [ Frames::WIDE, Frames::SQUARE, Frames::CARD ] as $kind ) {
				$ink = array_column( $shot['kinds'][ $kind ]['texts'], 'c', 'k' );
				foreach ( $labels as $i => $name ) {
					if ( isset( $ink[ 'm' . ( $i + 1 ) ] ) ) { // Kiểu ảnh hẹp không bày đủ mọi món.
						$this->assertNotSame( $ink['h1'], $ink[ 'm' . ( $i + 1 ) ], 'Nhãn không còn dùng chung màu với tiêu đề: ' . $kind );
						$colour[ $name ][] = $ink[ 'm' . ( $i + 1 ) ];
					}
				}
			}
		}
		$this->assertCount( 6, $colour );
		$this->assertCount( 6, array_unique( array_column( $colour, 0 ) ), 'Sáu loại đá, sáu màu' );
		foreach ( $colour as $name => $seen ) {
			$this->assertCount( 1, array_unique( $seen ), $name . ': một loại đá một màu, ở ảnh nào cũng vậy' );
		}
	}

	public function test_there_is_a_cover_for_every_month(): void {
		$picks = array_map( [ DecorCovers::class, 'season' ], range( 1, 12 ) );
		$this->assertSame( [ 'tet', 'tet', 'hong', 'lua', 'lua', 'bien', 'bien', 'lua', 'dem', 'hong', 'dem', 'dem' ], $picks );
	}

	public function test_a_cover_with_words_is_what_shopee_takes(): void {
		foreach ( DecorCovers::PLACES as $place ) {
			$bytes = DecorStore::cover( Frames::covers()['tet']['kinds'][ $place['kind'] ], [ 'Lộc xuân', 'trao tay', 'Garnet và Citrine, bạc S925' ], $place['w'], $place['most'] );
			$about = (array) getimagesizefromstring( $bytes );
			$this->assertSame( [ $place['w'], $place['h'], 'image/jpeg' ], [ $about[0], $about[1], $about['mime'] ] );
			$this->assertLessThanOrEqual( $place['most'], strlen( $bytes ) );
		}
		$this->assertSame( [ 300000, Picture::MAX_BYTES ], [ DecorCovers::PLACES['card']['most'], DecorCovers::PLACES['shop']['most'] ] );
	}
}
