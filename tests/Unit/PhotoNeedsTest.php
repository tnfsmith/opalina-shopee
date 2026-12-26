<?php
/**
 * Photos a product still needs: what to call the files, and that a name never leads to the wrong product.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\Decor\PhotoNeeds;
use PHPUnit\Framework\TestCase;

final class PhotoNeedsTest extends TestCase {

	const CODES = [ 'OPL-RG-GAR-7' => 10, 'OPL-NK-01' => 11, 'OPL-CHUNG' => 0, 'OPL-RG-GAR-7-S12' => 10, 'OPL_EA_02' => 12 ];

	const PRODUCTS = [ 10, 11, 12, 13 ];

	protected function setUp(): void {
		$GLOBALS['opl_test_meta'] = [];
	}

	/** Like "10 deo-that". */
	private static function goes( string $name ): string {
		$found = PhotoNeeds::find( $name, self::CODES, self::PRODUCTS );
		return trim( $found['product'] . ' ' . $found['place'] );
	}

	public function test_a_name_leads_to_its_product(): void {
		foreach ( [
			'OPL-RG-GAR-7_deo-that.jpg'            => '10 deo-that',
			'opl-rg-gar-7_DEO-THAT.JPG'            => '10 deo-that',
			'OPL-RG-GAR-7_deo-that (1).jpg'        => '10 deo-that',
			'OPL-RG-GAR-7_deo-that - Copy.jpg'     => '10 deo-that',
			'OPL-RG-GAR-7_deo-that - Copy (2).png' => '10 deo-that',
			'OPL-RG-GAR-7_deo-that-2.jpg'          => '10 deo-that',
			'OPL-RG-GAR-7_goc-2.jpg'               => '10 goc-2',
			'OPL-RG-GAR-7_goc-3.webp'              => '10 goc-3',
			'OPL-RG-GAR-7_goc-5.webp'              => '10 goc-3',
			'OPL-RG-GAR-7_goc.jpg'                 => '10 goc-2',
			'OPL-RG-GAR-7-S12_can-canh.jpg'        => '10 can-canh',
			'OPL_EA_02_nen-trang.png'              => '12 nen-trang',
			'W13_trong-hop.jpg'                    => '13 trong-hop',
			'C:\\anh\\w13_kiem-dinh.jpg'           => '13 kiem-dinh',
			' OPL-NK-01 _ phoi-bo .jpg'            => '11 phoi-bo',
		] as $name => $goes ) {
			$this->assertSame( $goes, self::goes( $name ), $name );
			$this->assertSame( '', PhotoNeeds::find( $name, self::CODES, self::PRODUCTS )['why'], $name );
		}
	}

	public function test_a_name_that_is_not_clear_is_never_guessed(): void {
		foreach ( [
			'IMG_2034.jpg'               => [ '0', 'Không có sản phẩm' ],
			'OPL-RG-GAR-7.jpg'           => [ '10', 'chưa ghi ảnh này để làm gì' ],
			'OPL-RG-GAR-7_mat-sau.jpg'   => [ '10', 'chưa ghi ảnh này để làm gì' ],
			'OPL-RG-GAR_deo-that.jpg'    => [ '0 deo-that', 'Không có sản phẩm nào mang mã OPL-RG-GAR.' ],
			'OPL-CHUNG_deo-that.jpg'     => [ '0 deo-that', 'nhiều sản phẩm' ],
			'W99_deo-that.jpg'           => [ '0 deo-that', 'Không có sản phẩm' ],
			'W10abc_deo-that.jpg'        => [ '0 deo-that', 'Không có sản phẩm' ],
			'_deo-that.jpg'              => [ '0 deo-that', 'Không có sản phẩm nào mang mã này.' ],
			''                           => [ '0', 'Không có sản phẩm' ],
		] as $name => [ $goes, $why ] ) {
			$this->assertSame( $goes, self::goes( (string) $name ), (string) $name );
			$this->assertStringContainsString( $why, PhotoNeeds::find( (string) $name, self::CODES, self::PRODUCTS )['why'], (string) $name );
		}
	}

	public function test_every_name_given_out_comes_back_to_the_same_place(): void {
		$codes = PhotoNeeds::codes( [ [ 10, 'OPL-RG-GAR-7' ], [ 10, 'opl-rg-gar-7' ], [ 11, 'Mặt dây 01' ], [ 12, 'TRUNG' ], [ 13, 'trung' ], [ 14, 'W10' ], [ 15, '' ] ] );
		$this->assertSame( [ 'OPL-RG-GAR-7' => 10, 'TRUNG' => 0 ], $codes, 'SKU có dấu, giống mã website hoặc để trống thì không dùng làm tên tệp.' );
		foreach ( [ 10 => 'OPL-RG-GAR-7', 11 => 'Mặt dây 01', 12 => 'TRUNG', 14 => 'W10', 15 => '' ] as $product => $sku ) {
			foreach ( array_keys( PhotoNeeds::PLACES ) as $place ) {
				$name  = PhotoNeeds::file( $product, $sku, $place, $codes );
				$found = PhotoNeeds::find( $name, $codes, [ 10, 11, 12, 13, 14, 15 ] );
				$this->assertSame( [ $product, $place, '' ], [ $found['product'], $found['place'], $found['why'] ], $name );
			}
		}
		$this->assertSame( [ 'OPL-RG-GAR-7_deo-that.jpg', 'W12_deo-that.jpg' ], [ PhotoNeeds::file( 10, 'OPL-RG-GAR-7', 'deo-that', $codes ), PhotoNeeds::file( 12, 'TRUNG', 'deo-that', $codes ) ] );
	}

	public function test_which_photos_are_still_needed(): void {
		$lacks = [ 'worn' => '', 'close' => '' ];
		$this->assertSame( [ 'deo-that', 'can-canh', 'nen-trang', 'goc-2', 'goc-3', 'phoi-bo' ], PhotoNeeds::places( $lacks, false, 1, true, 3 ) );
		$this->assertSame( [ 'goc-2', 'goc-3', 'phoi-bo' ], PhotoNeeds::places( [], true, 1, false, 6 ), 'Chỉ nhắc ảnh có thì tốt khi còn chỗ.' );
		$this->assertSame( [], PhotoNeeds::places( [], true, 3, true, 9 ) );
		$this->assertSame( [ 'phoi-bo', 'trong-hop', 'kiem-dinh' ], PhotoNeeds::places( [], true, 3, true, 5 ) );
		$this->assertSame( [ 'phoi-bo', 'trong-hop' ], PhotoNeeds::places( [], true, 3, false, 5 ), 'Món không kèm kiểm định thì không đòi giấy.' );
	}

	public function test_a_copied_product_does_not_get_the_photos(): void {
		$GLOBALS['opl_test_meta'][10][ PhotoNeeds::META ] = [ 'of' => 10, 'photos' => [ 5, 6 ] ];
		$GLOBALS['opl_test_meta'][20][ PhotoNeeds::META ] = $GLOBALS['opl_test_meta'][10][ PhotoNeeds::META ];
		$this->assertSame( [ [ 5, 6 ], [], [] ], [ PhotoNeeds::added( 10 ), PhotoNeeds::added( 20 ), PhotoNeeds::added( 30 ) ] );
		$this->assertSame( [ true, [ 6 ], false ], [ PhotoNeeds::drop( 10, 5 ), PhotoNeeds::added( 10 ), PhotoNeeds::drop( 10, 5 ) ] );
		$this->assertSame( [ true, [] ], [ PhotoNeeds::drop( 10, 6 ), PhotoNeeds::added( 10 ) ] );
	}
}
