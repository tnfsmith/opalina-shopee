<?php
/**
 * How the website names its SKUs, with its real products as data.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\SkuGuide;
use Opalina\ShopeeSync\Catalog\WooDraft;
use PHPUnit\Framework\TestCase;

final class CatalogSkuTest extends TestCase {

	/** A part of the products of opalina.vn (December 2026). */
	public static function products(): array {
		$product = static function ( int $id, string $sku, string $name, array $units = [] ): array {
			$rows = [];
			foreach ( $units as $ending => $option ) {
				$rows[] = [
					'id'    => $id * 100 + count( $rows ),
					'sku'   => $sku . '-' . $ending,
					'name'  => $option,
					'price' => 1,
					'stock' => 1,
				];
			}
			return [
				'id'       => $id,
				'name'     => $name,
				'status'   => 'publish',
				'sku'      => $sku,
				'variable' => (bool) $rows,
				'units'    => $rows ? $rows : [ [ 'id' => $id, 'sku' => $sku, 'name' => '', 'price' => 1, 'stock' => 1 ] ],
			];
		};
		$pendant = [ 'M' => 'Mặt dây', 'D' => 'Dây', 'C42' => 'Combo (Mặt + Dây 42cm)', 'C' => 'Combo (Mặt + Dây 45cm)' ];
		return [
			1 => $product( 1, 'OPL-RG-GAR-7', 'Nhẫn Garnet Thiên Nhiên 7 Li – Bạc S925 Xi Bạch Kim', [ 'S8' => 'Size 8', 'S9' => 'Size 9' ] ),
			2 => $product( 2, 'OPL-PC-GAR-6', 'Mặt Dây 4 Cánh Hoa Garnet Thiên Nhiên 6 Li – Bạc S925', $pendant ),
			3 => $product( 3, 'OPL-PF-MSW-4', 'Mặt Dây 3 Cánh Hoa Moissanite Trắng 4 Li – Bạc S925', $pendant ),
			4 => $product( 4, 'OPL-E3-MSG-4', 'Bông Tai Nụ Moissanite Xanh Lá 4 Li – Bạc S925', [ 'DOI4' => '1 đôi 4 li', 'CHIEC4' => '1 chiếc 4 li' ] ),
			5 => $product( 5, 'OPL-NK-PRL-1', 'Dây Chuyền Xuyên Tâm Ngọc Trai Biển Cao Cấp – Bạc S925' ),
		];
	}

	public function test_the_style_is_learned(): void {
		$guide = new SkuGuide( self::products() );
		foreach ( [ 'OPL-RG-GAR-7', 'OPL-RG-GAR-7-S8', 'OPL-CH-MXCB', 'OPL-CH-CB-45', 'OPL-E3-MSG-4-CHIEC4' ] as $sku ) {
			$this->assertTrue( $guide->fits( $sku ), $sku );
		}
		foreach ( [ '', 'OPL', 'OPL-RG', 'HACK', 'ABC-RG-GAR-7', 'opl-rg-gar-7', 'OPL-RG-GAR-7-', 'OPL-RG-GAR 7', "OPL-RG-GAR-7\n" ] as $sku ) {
			$this->assertFalse( $guide->fits( $sku ), $sku );
		}
		$this->assertSame( 'OPL-RG-GAR-7-S8', SkuGuide::clean( ' opl-rg-gar-7–s8 ' ) );
		$this->assertSame( 'OPL-NGOC-TRAI', SkuGuide::clean( 'OPL-Ngọc-Trai' ) );
		// Cửa hàng không có kiểu chung thì chỉ cần trông giống một mã.
		$free = new SkuGuide( [] );
		$this->assertTrue( $free->fits( 'ABC-1' ) );
		$this->assertFalse( $free->fits( 'ABC' ) );
	}

	public function test_endings_are_reused_for_the_same_options(): void {
		$endings = ( new SkuGuide( self::products() ) )->endings();
		$this->assertSame( 'M', $endings['mat day'] );
		$this->assertSame( 'OPL-PC-AME-6-C42', WooDraft::unit_sku( 'OPL-PC-AME-6', [ 'Combo (Mặt + Dây 42cm)' ], $endings ) );
		$this->assertSame( 'OPL-E3-AME-4-DOI4', WooDraft::unit_sku( 'OPL-E3-AME-4', [ '1 Đôi 4 Li' ], $endings ) );
		$this->assertSame( 'OPL-RG-AME-7-S17', WooDraft::unit_sku( 'OPL-RG-AME-7', [ 'Size 17' ], $endings ), 'Size chưa từng có vẫn theo kiểu S + số.' );
		$this->assertSame( 'OPL-RG-AME-7-XANH-LA', WooDraft::unit_sku( 'OPL-RG-AME-7', [ 'Xanh lá' ] ) );
	}

	public function test_the_table_for_the_ai(): void {
		$table = ( new SkuGuide( self::products() ) )->table();
		$this->assertStringContainsString( "OPL-NK-PRL-1 = Dây Chuyền Xuyên Tâm Ngọc Trai Biển Cao Cấp – Bạc S925\n", $table );
		$this->assertStringContainsString( '-C42 = Combo (Mặt + Dây 42cm)', $table );
		$this->assertStringContainsString( '-S8 = Size 8', $table );
	}

	public function test_what_a_proposal_may_replace(): void {
		$guide = new SkuGuide( self::products() );
		$unit  = static function ( string $sku, ?string $shopee = null ): array {
			return [ 'id' => 1, 'sku' => $sku, 'shopee_sku' => $shopee ?? $sku, 'options' => [ 'x' ] ];
		};
		$data  = [
			'tiers' => [ [ 'name' => 'Phân loại', 'options' => [ 'x' ] ] ],
			'sku'   => '',
			'units' => [ $unit( 'OPL-PC-GAR-6' ), $unit( 'OPL-PC-GAR-6' ), $unit( 'MA-CU-01' ), $unit( 'OPL-PC-GAR-6-D' ), $unit( 'TU-DAT', '' ) ],
		];
		$new   = $guide->apply( $data, 'OPL-PC-GAR-6', [ 'OPL-PC-GAR-6-M', 'OPL-PC-GAR-6-C', 'OPL-PC-GAR-6-C42', 'OPL-PC-GAR-6-DAY', 'linh tinh' ] );
		$this->assertSame( 'OPL-PC-GAR-6', $new['sku'] );
		$this->assertSame( [ 'OPL-PC-GAR-6-M', 'OPL-PC-GAR-6-C', 'OPL-PC-GAR-6-C42', 'OPL-PC-GAR-6-D', 'TU-DAT' ], array_column( $new['units'], 'sku' ) );
		$this->assertSame( 'OPL-PC-GAR-6-DAY', $new['units'][3]['ai_sku'], 'SKU đúng kiểu được giữ, đề xuất chỉ hiện bên cạnh.' );
		$this->assertArrayNotHasKey( 'ai_sku', $new['units'][4] );

		$simple = $guide->apply( [ 'tiers' => [], 'sku' => '', 'units' => [ $unit( '' ) ] ], 'OPL-NK-PRL-4', [] );
		$this->assertSame( [ 'OPL-NK-PRL-4', 'OPL-NK-PRL-4' ], [ $simple['sku'], $simple['units'][0]['sku'] ] );
	}

	/** Thứ tự như mọi bài của website: Cam kết và Bảo quản đứng trước Câu hỏi thường gặp, Phong thủy nằm trong khung riêng. */
	public function test_the_layout_of_the_website(): void {
		$fixed = [
			[ 'title' => 'Cam kết từ Opalina', 'html' => '<h3>Cam kết từ Opalina</h3><p>a</p>' ],
			[ 'title' => 'Hướng dẫn bảo quản', 'html' => '<h3>Hướng dẫn bảo quản</h3><p>b</p>' ],
		];
		$html  = WooDraft::layout( '<p>Mở.</p><h3>Phong thủy</h3><p>c</p><h3>Câu hỏi thường gặp về nhẫn</h3><h4>d?</h4>', $fixed, true );
		$this->assertSame( "<p>Mở.</p>\n<div class=\"opl-fengshui\">\n<h3>Phong thủy</h3><p>c</p>\n</div>\n<h3>Cam kết từ Opalina</h3><p>a</p>\n<h3>Hướng dẫn bảo quản</h3><p>b</p>\n<h3>Câu hỏi thường gặp về nhẫn</h3><h4>d?</h4>", $html );
		$this->assertStringEndsWith( '<p>b</p>', WooDraft::layout( '<p>Mở.</p>', $fixed ) );
		$this->assertSame( 1, substr_count( WooDraft::layout( '<h3>Cam kết của shop</h3><p>x</p>', $fixed ), 'Cam kết' ) );
	}
}
