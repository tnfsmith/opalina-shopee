<?php
/**
 * Watching the chosen style and the ready-made covers.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Admin\Pages\CatalogDecor;
use Opalina\ShopeeSync\Admin\Pages\DecorCovers;
use Opalina\ShopeeSync\Catalog\Decor\DecorConfig;
use Opalina\ShopeeSync\Catalog\Decor\DecorPlan;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\DecorStore;
use Opalina\ShopeeSync\Catalog\Decor\Frames;
use Opalina\ShopeeSync\Catalog\Decor\StyleWatch;
use Opalina\ShopeeSync\Catalog\Health;
use Opalina\ShopeeSync\Catalog\Picture;
use PHPUnit\Framework\TestCase;

final class StyleWatchTest extends TestCase {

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
			'held' => '',
		];
		$this->assertSame( '', DecorRows::why_not( $row, 'woo' ) );
		$this->assertSame( $row['skip'], DecorRows::why_not( $row, 'shopee' ) );
		$this->assertSame( $row['skip'], DecorRows::why_not( $row, 'both' ) );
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
	}

	public function test_every_cover_is_complete(): void {
		$covers = Frames::covers();
		$this->assertSame( [ 'lua', 'ngoc', 'tet', 'hong', 'dem', 'suong', 'than', 'su', 'phan', 'reu', 'vang', 'luoi', 'giay' ], array_keys( $covers ) );
		foreach ( $covers as $id => $cover ) {
			$this->assertSame( array_keys( DecorCovers::KINDS ), array_keys( $cover['kinds'] ), $id );
			$flat = ! empty( $cover['flat'] );
			$this->assertGreaterThanOrEqual( 3, count( $cover['banner'] ) );
			$this->assertLessThanOrEqual( $flat ? count( DecorPlan::BANNER ) : 3, count( $cover['banner'] ) );
			$this->assertSame( '', implode( '', array_keys( array_slice( $cover['banner'], DecorConfig::TITLES ), '', true ) ), 'Nhãn của món nào cũng có chữ sẵn' );
			foreach ( $cover['banner'] as $words ) {
				$this->assertLessThanOrEqual( DecorConfig::MAX_BANNER, mb_strlen( $words ) );
			}
			foreach ( DecorCovers::PLACES as $place ) {
				$kind = $place['kind'];
				$file = Frames::folder() . '/' . $cover['kinds'][ $kind ]['file'];
				$real = (array) getimagesize( $file . '.webp' );
				$this->assertGreaterThanOrEqual( $place['w'], $real[0], 'Không phóng to hình có sẵn: ' . $file );
				$this->assertSame( $place['h'], (int) round( $place['w'] * $real[1] / $real[0] ), $file );
				$this->assertFileExists( $file . '-s.webp' );
				$keys = array_column( $cover['kinds'][ $kind ]['texts'], 'k' );
				$this->assertSame( [], array_diff( $keys, array_slice( DecorPlan::BANNER, 0, count( $cover['banner'] ) ) ), 'Chỗ nào cũng có lời: ' . $file );
				$this->assertSame( $keys, array_unique( $keys ) );
				$this->assertSame( Frames::SHOP === $kind ? [] : [ 'h1', 'h2', 'sub' ], array_slice( $keys, 0, 3 ), 'Ảnh bìa shop không có chữ: Shopee đè tên shop lên đó.' );
			}
		}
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
		$cover = Frames::covers()['suong'];
		$seen  = [];
		foreach ( [ Frames::WIDE, Frames::SQUARE, Frames::CARD ] as $kind ) {
			$ink = array_column( $cover['kinds'][ $kind ]['texts'], 'c', 'k' );
			$own = array_intersect_key( $ink, array_flip( [ 'm1', 'm2', 'm3', 'm4', 'm5', 'm6' ] ) );
			ksort( $own );
			$this->assertCount( 6, array_unique( $own ), $kind );
			$this->assertNotContains( $ink['h1'], $own, 'Nhãn không còn dùng chung màu với tiêu đề: ' . $kind );
			$seen[] = $own;
		}
		$this->assertSame( $seen[0], $seen[1], 'Một loại đá một màu, ở kiểu ảnh nào cũng vậy' );
		$this->assertSame( $seen[0], $seen[2] );
	}

	public function test_there_is_a_cover_for_every_month(): void {
		$picks = array_map( [ DecorCovers::class, 'season' ], range( 1, 12 ) );
		$this->assertSame( [ 'tet', 'tet', 'hong', 'lua', 'lua', 'lua', 'lua', 'lua', 'dem', 'hong', 'dem', 'dem' ], $picks );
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
