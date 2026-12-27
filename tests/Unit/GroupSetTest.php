<?php
namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\Decor\DecorConfig;
use Opalina\ShopeeSync\Catalog\Decor\DecorPlan;
use Opalina\ShopeeSync\Catalog\Decor\Frames;
use Opalina\ShopeeSync\Catalog\Decor\GroupSet;
use Opalina\ShopeeSync\Catalog\Decor\NineSet;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Catalog\Matcher;
use PHPUnit\Framework\TestCase;

/** Bộ 9 Ảnh cho bài Shopee bán nhiều sản phẩm website. Tên và số liệu như gian hàng thật. */
final class GroupSetTest extends TestCase {

	/** @return array<string,array<string,mixed>> */
	private static function kinds( string ...$without ): array {
		return array_diff_key( ( new Frames() )->styles()['chin']['kinds'], array_flip( $without ) );
	}

	/** @param array<int,array{kind:string,sources:int[]}> $set Set. */
	private static function said( array $set ): array {
		return array_map(
			static function ( array $step ): string {
				return $step['kind'] . ' ' . implode( '+', $step['sources'] );
			},
			$set
		);
	}

	public function test_names(): void {
		[ $name, $labels ] = GroupSet::names(
			[
				1538 => 'Mặt Dây 4 Cánh Hoa Moissanite Xanh Lá 6 Li',
				1536 => 'Mặt Dây 4 Cánh Hoa Moissanite Trắng 6 Li',
			],
			'x'
		);
		$this->assertSame( 'Mặt Dây 4 Cánh Hoa Moissanite 6 Li', $name );
		$this->assertSame( [ 1538 => 'Xanh Lá', 1536 => 'Trắng' ], $labels );

		[ $name, $labels ] = GroupSet::names( [ 1 => 'Bông Tai 3 Cánh Hoa Moissanite Trắng 4 Li', 2 => 'Bông tai 3 cánh hoa Citrine 4 Li', 3 => 'Bông Tai 3 Cánh Hoa Garnet 4 Li' ], 'x' );
		$this->assertSame( [ 'Bông Tai 3 Cánh Hoa 4 Li', [ 1 => 'Moissanite Trắng', 2 => 'Citrine', 3 => 'Garnet' ] ], [ $name, $labels ] );

		// Cỡ đá khác nhau thì cỡ nằm ở nhãn, không để lại chữ "Li" trơ trọi trong tên chung.
		[ $name, $labels ] = GroupSet::names( [ 1 => 'Mặt Dây Moissanite Xanh Lá 5 Li', 2 => 'Mặt Dây Garnet 4 Li' ], 'Mặt Dây Chuyền Bạc S925' );
		$this->assertSame( [ 'Mặt Dây Chuyền Bạc S925', [ 1 => 'Moissanite Xanh Lá 5 Li', 2 => 'Garnet 4 Li' ] ], [ $name, $labels ] );
		$this->assertSame( [ 1 => 'Mặt Dây Garnet', 2 => 'Mặt Dây Garnet' ], GroupSet::names( [ 1 => 'Mặt Dây Garnet', 2 => 'Mặt Dây Garnet' ], '' )[1], 'Hai tên giống hệt thì ghi cả tên.' );
		$this->assertSame( [ 'x', [] ], GroupSet::names( [], 'x' ) );
	}

	public function test_a_name_for_products_with_little_in_common(): void {
		$names = [
			'Mặt Dây Moissanite Xanh Lá 5 Li (Kèm GRA) – Bạc S925 Xi Bạch Kim',
			'Mặt Dây Moissanite Trắng 5 Li – Bạc S925, Xi Bạch Kim',
			'Mặt Dây Garnet Thiên Nhiên 4 Li – Bạc S925 Xi Bạch Kim',
		];
		$this->assertSame( 'Mặt Dây Bạc S925 Xi Bạch Kim', GroupSet::shared( $names, 'Tên dài của bài Shopee' ), 'Tên ngắn chỉ giống nhau chữ "Mặt Dây": mượn chất liệu chung.' );
		$this->assertSame( 'x', GroupSet::shared( [ 'Mặt Dây Garnet', 'Mặt Dây Topaz – Bạc S925' ], 'x' ), 'Chất liệu không chung thì không nói thay món kia.' );
		$this->assertSame( 'x', GroupSet::shared( [], 'x' ) );
	}

	public function test_promises_of_mixed_stones(): void {
		$this->assertSame( 'moi', GroupSet::line( [ 'moi', 'moi' ] ) );
		$this->assertSame( DecorConfig::MIXED, GroupSet::line( [ 'moi', 'da', 'da' ] ), 'GRA chỉ dành cho Moissanite: ảnh phải nói rõ loại nào có giấy gì.' );
		$this->assertSame( 'chung', GroupSet::line( [ 'da', 'ngoc' ] ) );
		$this->assertSame( DecorPlan::NO_LINE, GroupSet::line( [ 'moi', DecorPlan::NO_LINE ] ), 'Một món không rõ chất liệu thì không hứa thay nó.' );
		$this->assertSame( '', DecorConfig::product( 0 )['line'] );
	}

	public function test_facts_have_to_hold_for_every_product(): void {
		$fact  = static function ( string $name, string ...$values ): array {
			return [ 'name' => $name, 'values' => $values ];
		};
		$facts = GroupSet::facts(
			[
				[ $fact( 'Chất liệu', 'Bạc S925' ), $fact( 'Màu đá', 'Trắng' ), $fact( 'Kiểm định', 'GRA' ), $fact( 'Kiểu cắt', 'Round Cut' ) ],
				[ $fact( 'Màu đá', 'Xanh lá' ), $fact( 'Chất liệu', 'Bạc S925' ), $fact( 'Kiểu cắt', 'Giác tròn thật nhiều mặt và rất sáng' ) ],
			]
		);
		$this->assertSame( [ $fact( 'Chất liệu', 'Bạc S925' ), $fact( 'Màu đá', 'Trắng', 'Xanh lá' ) ], $facts, 'Kiểm định chỉ một món có, kiểu cắt gộp lại thì quá dài: bỏ cả hai.' );
		$this->assertSame( [], GroupSet::facts( [] ) );
	}

	public function test_the_set_of_two_colours(): void {
		$photos = [ 1538 => [ 11, 12, 13 ], 1536 => [ 21, 22 ] ];
		$roles  = [ 12 => PhotoRole::WORN, 22 => PhotoRole::WORN ];
		$this->assertSame(
			[ 'cover 11', 'mix 11+21', 'view 12', 'close 11', 'view 22', 'spec 11', 'chain 11', 'gift 11', 'care 11' ],
			self::said( GroupSet::arrange( $photos, $roles, self::kinds( Frames::SIZE ), [ 11 ], [], true, 9 ) ),
			'Đủ chín tấm, món thứ hai có tấm đeo thật của riêng nó.'
		);
		$this->assertSame(
			[ 'cover 11', 'mix 11+21', 'view 12', 'close 11', 'spec 11' ],
			self::said( GroupSet::arrange( $photos, $roles, self::kinds( Frames::SIZE ), [ 11 ], [], true, 5 ) ),
			'Shop chỉ được ít ảnh thì tấm chọn mẫu vẫn còn.'
		);
		$less = self::said( GroupSet::arrange( $photos, $roles, self::kinds( Frames::SIZE, Frames::CHAIN, Frames::SPEC ), [], [ 13 ], true, 0 ) );
		$this->assertSame( [ 'cover 11', 'mix 11+21', 'view 12', 'view 22', 'view 21', 'gift 11', 'care 11' ], $less, 'Ảnh gần như trùng thì không bày thêm.' );
		$this->assertSame( [ 'cover 11', 'mix 11+21', 'view 12', 'gift 11', 'care 11' ], self::said( GroupSet::arrange( $photos, $roles, self::kinds( Frames::SIZE, Frames::CHAIN, Frames::SPEC ), [], [], false, 0 ) ) );
		$this->assertSame( [], GroupSet::arrange( [ 1 => [] ], [], self::kinds(), [], [], true, 9 ) );
	}

	public function test_many_products_share_two_pictures(): void {
		$photos = [];
		foreach ( range( 1, 7 ) as $i ) {
			$photos[ $i ] = [ 10 * $i, 10 * $i + 1 ];
		}
		$set = GroupSet::arrange( $photos, [], self::kinds( Frames::SIZE, Frames::CHAIN ), [ 10 ], [], true, 9 );
		$this->assertCount( NineSet::WHOLE, $set );
		$this->assertSame( [ 'cover 10', 'mix 10+20+30+40', 'mix 50+60+70' ], array_slice( self::said( $set ), 0, 3 ), 'Không để một món đứng một mình.' );
		$this->assertSame( [ 'view 20', 'view 30' ], array_slice( self::said( $set ), 4, 2 ), 'Các món khác lần lượt có ảnh riêng.' );
	}

	/** Bài 57913555765 mang SKU của mặt dây xanh lá nhưng mặt dây trắng có nhiều phân loại khớp hơn. */
	public function test_the_product_the_listing_is_named_after_leads(): void {
		$unit = static function ( int $id, string $sku, string $name = '' ): array {
			return [ 'id' => $id, 'sku' => $sku, 'own_sku' => $sku, 'name' => $name, 'price' => null, 'stock' => 1 ];
		};
		$item = [
			'id'     => 57913555765,
			'name'   => 'Mặt Dây 4 Cánh Hoa Moissanite Xanh Lá 6 Li',
			'status' => 'NORMAL',
			'image'  => '',
			'sku'    => 'OPL-PC-MSG-6',
			'units'  => [ $unit( 1, 'OPL-PC-MSW-6-M' ), $unit( 2, 'OPL-PC-MSW-6-C42' ), $unit( 3, 'OPL-PC-MSG-6-M' ), $unit( 4, 'OPL-PC-MSG-6-C50', 'Combo 50cm' ), $unit( 5, 'OPL-PC-MSW-6-C50', 'Trắng,Combo 50cm' ), $unit( 6, 'OPL-PC-GAR-6-M', 'Garnet,Mặt dây' ) ],
		];
		$product = static function ( int $id, string $name, string $sku, array $units ): array {
			return [ 'id' => $id, 'name' => $name, 'status' => 'publish', 'sku' => $sku, 'variable' => true, 'units' => $units ];
		};
		$row = Matcher::rows(
			[ 57913555765 => $item ],
			[
				1536 => $product( 1536, 'Mặt Dây 4 Cánh Hoa Moissanite Trắng 6 Li', 'OPL-PC-MSW-6', [ $unit( 11, 'OPL-PC-MSW-6-M' ), $unit( 12, 'OPL-PC-MSW-6-C42' ) ] ),
				1538 => $product( 1538, 'Mặt Dây 4 Cánh Hoa Moissanite Xanh Lá 6 Li', 'OPL-PC-MSG-6', [ $unit( 21, 'OPL-PC-MSG-6-M' ) ] ),
			]
		)[0];
		$this->assertSame( [ 1538, 1536 ], $row['products'] );
		$this->assertSame( [ 4 => 1538, 5 => 1536 ], array_column( $row['addable'], 'product', 'id' ), 'Phân loại mới về đúng sản phẩm của nó, mặt dây Garnet không phải biến thể của Moissanite.' );
	}
}
