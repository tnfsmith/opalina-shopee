<?php
/**
 * What the lists of "Ghép 2 sàn" have in common: 20 rows unless another number is asked for, and which product a draft
 * is about on both platforms.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Admin\Pages\CatalogPage;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use PHPUnit\Framework\TestCase;

final class CatalogPageTest extends TestCase {

	protected function tearDown(): void {
		$_GET = [];
	}

	/**
	 * @param array<string,string> $get Query string.
	 * @return int[] Rows shown, first key, page, pages, total.
	 */
	private static function shown( int $total, array $get ): array {
		$_GET = $get;
		$list = CatalogPage::slice( array_fill( 100, $total, [ 'x' => 1 ] ) );
		return [ count( $list['rows'] ), (int) key( $list['rows'] ), $list['page'], $list['pages'], $list['total'] ];
	}

	public function test_every_list_opens_with_twenty_rows(): void {
		$this->assertSame( [ 20, 100, 1, 3, 45 ], self::shown( 45, [] ) );
		$this->assertSame( [ 5, 140, 3, 3, 45 ], self::shown( 45, [ 'paged' => '3' ] ) );
		$this->assertSame( [ 5, 140, 3, 3, 45 ], self::shown( 45, [ 'paged' => '99' ] ), 'Quá trang cuối thì về trang cuối' );
		$this->assertSame( [ 30, 100, 1, 2, 45 ], self::shown( 45, [ 'per' => '30' ] ) );
		$this->assertSame( [ 20, 100, 1, 3, 45 ], self::shown( 45, [] ), 'Lần mở sau vẫn là 20' );
		$this->assertSame( [ 20, 100, 1, 3, 45 ], self::shown( 45, [ 'per' => '9999' ] ), 'Số lạ thì là 20' );
		$this->assertSame( [ 20, 100, 1, 1, 20 ], self::shown( 20, [] ) );
	}

	public function test_a_draft_knows_its_product_on_both_platforms(): void {
		$index = [
			'sold'   => [
				900 => [ 11, 12, 13 ],
				910 => [],
			],
			'listed' => [
				11 => 900,
				12 => 900,
				13 => 900,
			],
			'status' => [
				900 => 'NORMAL',
				910 => 'UNLIST',
			],
		];
		$draft = static function ( string $direction, int $source, int $target ): array {
			return [
				'direction' => $direction,
				'source_id' => (string) $source,
				'target_id' => (string) $target,
			];
		};
		$this->assertSame( [ 900, [ 12, 11, 13 ], 'NORMAL' ], CatalogPage::pair( $draft( DraftRepository::SYNC, 900, 12 ), $index ), 'Sản phẩm đang so đứng đầu' );
		$this->assertSame( [ 900, [ 11, 12, 13 ], 'NORMAL' ], CatalogPage::pair( $draft( DraftRepository::TO_WOO, 900, 0 ), $index ), 'Thêm phân loại vào sản phẩm đã có' );
		$this->assertSame( [ 910, [], 'UNLIST' ], CatalogPage::pair( $draft( DraftRepository::TO_WOO, 910, 0 ), $index ), 'Website chưa có' );
		$this->assertSame( [ 0, [ 50 ], '' ], CatalogPage::pair( $draft( DraftRepository::TO_SHOPEE, 50, 0 ), $index ), 'Shopee chưa có' );
		$this->assertSame( [ 1000, [ 50 ], '' ], CatalogPage::pair( $draft( DraftRepository::TO_SHOPEE, 50, 1000 ), $index ), 'Vừa tạo, danh sách Shopee chưa kịp cập nhật' );
	}
}
