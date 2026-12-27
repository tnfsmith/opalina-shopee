<?php
/**
 * Taking options away from a listing on Shopee and adding variations of the website: what is kept, dropped and added.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\PriceRule;
use Opalina\ShopeeSync\Catalog\VariationPlan;
use Opalina\ShopeeSync\Stock\WooStock;
use Opalina\ShopeeSync\Support\SyncException;
use PHPUnit\Framework\TestCase;

final class VariationPlanTest extends TestCase {

	/**
	 * @param string[][]             $tiers Option names of each tier.
	 * @param array<string,string>   $skus  "0,2" => SKU.
	 * @param array<string,int>      $price "0,2" => list price.
	 * @param array<string,string>   $images Option name => image.
	 */
	private static function live( array $tiers, array $skus, array $price = [], array $images = [] ): array {
		$groups = [];
		foreach ( $tiers as $t => $options ) {
			$list = [];
			foreach ( $options as $o => $name ) {
				$list[] = [
					'variation_option_id'   => 100 * ( $t + 1 ) + $o,
					'variation_option_name' => $name,
				] + ( isset( $images[ $name ] ) ? [ 'image_id' => $images[ $name ] ] : [] );
			}
			$groups[] = [
				'variation_id'          => $t + 1,
				'variation_group_id'    => 0,
				'variation_name'        => $t ? 'Độ dài dây' : 'Loại',
				'variation_option_list' => $list,
			];
		}
		$models = [];
		$id     = 9000;
		foreach ( $skus as $index => $sku ) {
			$models[] = [
				'model_id'      => ++$id,
				'tier_index'    => array_map( 'intval', explode( ',', (string) $index ) ),
				'model_sku'     => $sku,
				'price_info'    => [ [ 'original_price' => $price[ $index ] ?? 500000, 'current_price' => 400000 ] ],
				'stock_info_v2' => [
					'summary_info' => [ 'total_reserved_stock' => 1 ],
					'seller_stock' => [ [ 'location_id' => 'VNZ', 'stock' => 7 ] ],
				],
			];
		}
		return VariationPlan::read(
			[ 'item_id' => 5, 'item_name' => 'Mặt dây', 'item_status' => 'NORMAL' ],
			[ 'standardise_tier_variation' => $groups, 'model' => $models ]
		);
	}

	private static function pendant(): array {
		return self::live(
			[ [ 'Mặt', 'Combo' ], [ '42cm', '45cm', '50cm' ] ],
			[
				'0,0' => 'P-M',
				'0,1' => 'P-M',
				'0,2' => 'P-M',
				'1,0' => 'P-C42',
				'1,1' => 'P-C',
				'1,2' => 'P-C50',
			]
		);
	}

	public function test_what_shopee_has_is_read(): void {
		$live = self::pendant();
		$this->assertSame( 5, $live['item'] );
		$this->assertCount( 6, $live['models'] );
		$this->assertSame(
			[
				'id'       => 9006,
				'index'    => [ 1, 2 ],
				'sku'      => 'P-C50',
				'name'     => 'Combo, 50cm',
				'price'    => 500000,
				'now'      => 400000,
				'stock'    => 7,
				'reserved' => 1,
				'location' => 'VNZ',
				'promo'    => false,
			],
			$live['models'][9006]
		);
		$this->assertCount( 2, VariationPlan::inside( $live, 1, 2 ) );
		$this->assertNotSame( $live['stamp'], self::live( [ [ 'Mặt', 'Combo' ], [ '42cm', '45cm' ] ], [ '0,0' => 'P-M' ] )['stamp'] );
		$old = VariationPlan::read(
			[ 'item_id' => 5 ],
			[
				'tier_variation' => [ [ 'name' => 'Loại', 'option_list' => [ [ 'option' => 'Mặt', 'image' => [ 'image_id' => 'a' ] ] ] ] ],
				'model'          => [ [ 'model_id' => 1, 'tier_index' => [ 0 ] ] ],
			]
		);
		$this->assertSame( [ 'id' => 0, 'name' => 'Mặt', 'image' => 'a' ], $old['tiers'][0]['options'][0] );
		$this->assertSame( [], VariationPlan::read( [ 'item_id' => 5 ], null )['tiers'] );
	}

	public function test_taking_an_option_away_keeps_the_other_models_in_place(): void {
		$plan = VariationPlan::after( self::pendant(), [ '1:2' ], [] );
		$this->assertSame( [ 9003, 9006 ], $plan['drop'] );
		$this->assertSame( [ 9001 => [ 0, 0 ], 9002 => [ 0, 1 ], 9004 => [ 1, 0 ], 9005 => [ 1, 1 ] ], $plan['keep'] );
		$this->assertSame( [ '42cm', '45cm' ], array_column( $plan['tiers'][1]['options'], 'name' ) );
		$this->assertSame( [ 200, 201 ], array_column( $plan['tiers'][1]['options'], 'id' ) );
		$this->assertTrue( $plan['changed'] );
		// Gỡ lựa chọn ở giữa thì các lựa chọn sau dời lên một chỗ.
		$plan = VariationPlan::after( self::pendant(), [ '1:0' ], [] );
		$this->assertSame( [ 9002 => [ 0, 0 ], 9003 => [ 0, 1 ], 9005 => [ 1, 0 ], 9006 => [ 1, 1 ] ], $plan['keep'] );
	}

	/** @return array<string,array{0:string[],1:array<int,array<string,mixed>>,2:string}> */
	public function refused(): array {
		$unit = [ 'name' => 'Combo 42cm', 'sku' => 'P-C42', 'price' => 900000 ];
		return [
			'gỡ hết một nhóm'    => [ [ '0:0' ], [], 'ít nhất một lựa chọn' ],
			'lựa chọn không có'  => [ [ '0:4' ], [], 'không còn trên Shopee' ],
			'chữ lạ'             => [ [ 'x' ], [ $unit ], 'không còn trên Shopee' ],
			'tên trùng'          => [ [], [ [ 'name' => 'mặt dây' ] + $unit ], 'đã có phân loại' ],
			'tên trống'          => [ [], [ [ 'name' => ' ' ] + $unit ], '20 ký tự' ],
			'tên dài'            => [ [], [ [ 'name' => str_repeat( 'ộ', 21 ) ] + $unit ], '20 ký tự' ],
			'không SKU'          => [ [], [ [ 'sku' => '' ] + $unit ], 'chưa có SKU' ],
			'SKU đã có'          => [ [], [ [ 'sku' => 'p-m' ] + $unit ], 'đã có trong bài' ],
			'SKU thêm hai lần'   => [ [], [ $unit, [ 'name' => 'Khác' ] + $unit ], 'đã có trong bài' ],
			'chưa có giá'        => [ [], [ [ 'price' => 0 ] + $unit ], 'chưa có giá' ],
			'quá 50 phân loại'   => [ [], array_map( static function ( $i ) { return [ 'name' => 'Loại ' . $i, 'sku' => 'K' . $i, 'price' => 5000 ]; }, range( 1, 50 ) ), 'chỉ cho 50' ],
		];
	}

	/**
	 * @dataProvider refused
	 */
	public function test_what_shopee_would_not_take_is_refused_before_sending( array $gone, array $new, string $why ): void {
		$this->expectException( SyncException::class );
		$this->expectExceptionMessage( $why );
		VariationPlan::after( self::live( [ [ 'Mặt dây' ] ], [ '0' => 'P-M' ] ), $gone, $new );
	}

	public function test_two_groups_are_not_extended_and_an_item_without_groups_neither(): void {
		$unit = [ 'name' => 'Mới', 'sku' => 'N', 'price' => 900000 ];
		foreach ( [ self::pendant(), VariationPlan::read( [ 'item_id' => 5 ], null ) ] as $live ) {
			try {
				VariationPlan::after( $live, [], [ $unit ] );
				$this->fail( 'Phải từ chối.' );
			} catch ( SyncException $e ) {
				$this->assertStringContainsString( 'Kênh Người Bán', $e->getMessage() );
			}
		}
	}

	public function test_new_variations_come_after_the_ones_that_stay(): void {
		$live = self::live( [ [ 'Mặt dây', 'Cũ', 'Trống' ] ], [ '0' => 'P-M', '1' => 'P-X' ] );
		$plan = VariationPlan::after(
			$live,
			[ '0:1' ],
			[
				[ 'name' => ' Combo 42cm ', 'sku' => 'P-C42', 'price' => 2548000, 'photo' => 77 ],
				[ 'name' => 'trống', 'sku' => 'P-C', 'price' => 2548000 ],
			]
		);
		$this->assertSame( [ 'Mặt dây', 'Trống', 'Combo 42cm' ], array_column( $plan['tiers'][0]['options'], 'name' ) );
		$this->assertSame( [ [ 2 ], [ 1 ] ], array_column( $plan['add'], 'index' ), 'Lựa chọn chưa có phân loại nào thì dùng lại.' );
		$this->assertSame( 'Combo 42cm', $plan['add'][0]['name'] );
		$this->assertSame( 77, $plan['tiers'][0]['options'][2]['photo'] );
		$this->assertSame( [ 9001 => [ 0 ] ], $plan['keep'] );
		$this->assertSame( [ 9002 ], $plan['drop'] );
		// Gỡ rồi thêm lại đúng SKU đó cũng được.
		$plan = VariationPlan::after( $live, [ '0:1' ], [ [ 'name' => 'Cũ', 'sku' => 'P-X', 'price' => 5000 ] ] );
		$this->assertCount( 1, $plan['add'] );
	}

	public function test_only_an_empty_option_is_filled_without_touching_the_options(): void {
		$live = self::live( [ [ 'Mặt dây', 'Combo 42cm' ] ], [ '0' => 'P-M' ] );
		$plan = VariationPlan::after( $live, [], [ [ 'name' => 'Combo 42cm', 'sku' => 'P-C42', 'price' => 5000 ] ] );
		$this->assertFalse( $plan['changed'], 'Lần trước đã thêm lựa chọn mà chưa thêm được phân loại: lần này chỉ thêm phân loại.' );
		$this->assertSame( [ 1 ], $plan['add'][0]['index'] );
	}

	public function test_the_result_is_compared_with_the_plan(): void {
		$before = self::pendant();
		$plan   = VariationPlan::after( $before, [ '1:2' ], [] );
		$now    = $before;
		unset( $now['models'][9003], $now['models'][9006] );
		$this->assertSame( [], VariationPlan::differences( $before, $plan, $now ) );
		$now['models'][9001]['price'] = 450000;
		$now['models'][9006]          = $before['models'][9006];
		unset( $now['models'][9002] );
		$wrong = implode( '; ', VariationPlan::differences( $before, $plan, $now ) );
		$this->assertStringContainsString( 'giá của "Mặt, 42cm" đổi từ 500000 thành 450000', $wrong );
		$this->assertStringContainsString( '"Mặt, 45cm" (P-M) không còn', $wrong );
		$this->assertStringContainsString( '"Combo, 50cm" vẫn còn', $wrong );
		$plan['add'] = [ [ 'name' => 'Mới', 'sku' => 'N' ] ];
		$this->assertStringContainsString( 'chưa thấy phân loại mới "Mới" (N)', implode( '; ', VariationPlan::differences( $before, $plan, $now ) ) );
	}

	/** Mặt dây đá quý: trên Shopee mới bán mặt, website có thêm combo 42 và 45 cm. */
	public function test_missing_combos_cost_the_pendant_on_shopee_plus_a_chain(): void {
		$product = [
			'id'         => 1540,
			'name'       => 'Mặt Dây',
			'categories' => [ 4 ],
			'units'      => [
				self::unit( 11, 'OPL-PF-CIT-4-M', 'Mặt dây', 44300000 ),
				self::unit( 12, 'OPL-PF-CIT-4-C42', 'Combo (Mặt + Dây 42cm)', 70900000 ),
				self::unit( 13, 'OPL-PF-CIT-4-C', 'Combo (Mặt + Dây 45cm)', 70900000 ) + [ 'skip' => true ],
				self::unit( 14, 'OPL-CH-1', 'Dây 45cm', 26600000 ),
				self::unit( 15, 'OPL-CH-2', '', 30000000 ),
			],
		];
		$live    = self::live( [ [ 'Mặt dây' ] ], [ '0' => 'OPL-PF-CIT-4-M' ], [ '0' => 2149000 ] );
		$rule    = new PriceRule( 10.0, [ 4 => 25.0 ], [ 4 => 0 ], PriceRule::SALE, 399000, 266000 );
		$offers  = VariationPlan::offers( $live, [ $product ], array_flip( array_map( [ WooStock::class, 'key' ], [ 'OPL-PF-CIT-4-M', 'OPL-CH-1' ] ) ), $rule );
		$this->assertSame( [ 'OPL-PF-CIT-4-C42', 'OPL-PF-CIT-4-C', 'OPL-CH-2' ], array_column( $offers, 'sku' ), 'Đã bán ở bài khác thì không báo thiếu.' );
		$this->assertSame( [ 2548000, 2548000, 375000 ], array_column( $offers, 'price' ) );
		$this->assertSame( [ true, true, false ], array_column( $offers, 'combo' ) );
		$this->assertSame( [ false, true, false ], array_column( $offers, 'skip' ) );
		$this->assertSame( [ 'Combo Mặt+Dây 42cm', 'Combo Mặt+Dây 45cm', 'Mặt Dây' ], array_column( $offers, 'name' ) );
		$this->assertSame( 709000, $offers[0]['web'] );
		$this->assertSame( 709000, $offers[0]['list'] );
		$this->assertSame( 1540, $offers[0]['owner'] );
	}

	/** Bài đăng theo giá gốc rồi giảm bằng chương trình của Shopee: phân loại mới cũng theo giá gốc. */
	public function test_a_listing_that_shows_regular_prices_gets_regular_prices(): void {
		$product = [
			'id'         => 1,
			'name'       => 'Nhẫn',
			'categories' => [],
			'units'      => [
				[ 'regular' => 90000000 ] + self::unit( 1, 'R-6', '6', 60000000 ),
				[ 'regular' => 95000000 ] + self::unit( 2, 'R-7', '7', 65000000 ),
			],
		];
		$rule    = new PriceRule( 0.0, [], [], PriceRule::SALE );
		$price   = function ( int $list ) use ( $product, $rule ): int {
			$offer = VariationPlan::offers( self::live( [ [ '6' ] ], [ '0' => 'R-6' ], [ '0' => $list ] ), [ $product ], [ WooStock::key( 'R-6' ) => 1 ], $rule )[0];
			$this->assertSame( [ 650000, $offer['price'] ], [ $offer['web'], $offer['list'] ], 'Giá bắt đầu từ giá gốc thì trang nói rõ.' );
			return $offer['price'];
		};
		$this->assertSame( 950000, $price( 900000 ) );
		$this->assertSame( 650000, $price( 600000 ) );
	}

	private static function unit( int $id, string $sku, string $name, int $price ): array {
		return [
			'id'      => $id,
			'sku'     => $sku,
			'name'    => $name,
			'price'   => $price,
			'regular' => $price,
			'stock'   => 20,
		];
	}
}
