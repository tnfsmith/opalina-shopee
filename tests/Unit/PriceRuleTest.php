<?php
/**
 * Prices between the two platforms: percent by category, there and back, and the chain inside a combo.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\PriceCheck;
use Opalina\ShopeeSync\Catalog\PriceRule;
use Opalina\ShopeeSync\Support\Settings;
use PHPUnit\Framework\TestCase;

final class PriceRuleTest extends TestCase {

	/** 1 Trang sức > 2 Nhẫn > 3 Nhẫn Moissanite; 4 Mặt dây; 5 Bộ sưu tập. */
	private static function rule( array $rates, float $general = 10.0, int $chain = 399000, int $woo_chain = 266000 ): PriceRule {
		$parents = [
			1 => 0,
			2 => 1,
			3 => 2,
			4 => 0,
			5 => 0,
		];
		return new PriceRule( $general, $rates, $parents, PriceRule::SALE, $chain, $woo_chain );
	}

	public function test_percent_follows_the_category_then_its_parents_then_the_general_rate(): void {
		$rule = self::rule(
			[
				1 => 20.0,
				3 => 33.4,
				4 => 0.0,
			]
		);
		$this->assertSame( 33.4, $rule->percent( [ 3 ] ) );
		$this->assertSame( 20.0, $rule->percent( [ 2 ] ), 'Danh mục chưa có mức riêng thì theo danh mục cha.' );
		$this->assertSame( 33.4, $rule->percent( [ 2, 3 ] ), 'Nhiều danh mục thì lấy mức cao nhất.' );
		$this->assertSame( 0.0, $rule->percent( [ 4 ] ), 'Mức 0 % cũng là mức riêng.' );
		$this->assertSame( 0.0, $rule->percent( [ 4, 5 ] ), 'Danh mục không có mức riêng không kéo mức chung vào.' );
		$this->assertSame( 10.0, $rule->percent( [ 5 ] ) );
		$this->assertSame( 10.0, $rule->percent( [] ), 'Không có danh mục thì theo mức chung.' );
		$this->assertSame( 10.0, $rule->percent( [ 99 ] ) );
		$this->assertSame( [ 1, 3, 0 ], [ $rule->source( 2 ), $rule->source( 3 ), $rule->source( 5 ) ] );
	}

	public function test_a_circle_of_categories_ends(): void {
		$rule = new PriceRule(
			7.0,
			[ 9 => 5.0 ],
			[
				1 => 2,
				2 => 1,
			]
		);
		$this->assertSame( 7.0, $rule->percent( [ 1 ] ) );
	}

	public function test_a_price_that_goes_to_shopee_and_back_is_the_same(): void {
		$this->assertSame( 450000, PriceRule::up( 450000, 0 ) );
		$this->assertSame( 495000, PriceRule::up( 450000, 10 ) );
		$this->assertSame( 717000, PriceRule::up( 651000, 10 ) );
		$this->assertSame( 651000, PriceRule::down( 717000, 10 ) );
		$this->assertSame( 700, PriceRule::down( 700, 50 ), 'Giá quá nhỏ không thành 0.' );
		foreach ( [ 0.0, 0.1, 5.0, 12.5, 25.0, 33.3, 33.4, 42.9, 99.9, 100.0 ] as $percent ) {
			for ( $price = 1000; $price <= 5000000; $price += 7000 ) {
				$there = PriceRule::up( $price, $percent );
				$this->assertSame( $price, PriceRule::down( $there, $percent ), $price . ' với ' . $percent . ' %' );
				$this->assertGreaterThanOrEqual( $price, $there );
			}
		}
	}

	public function test_which_pendant_is_in_a_combo(): void {
		$this->assertSame( 'OPL-PF-CIT-4-M', PriceRule::pendant( 'OPL-PF-CIT-4-C42' ) );
		$this->assertSame( 'OPL-PF-CIT-4-M', PriceRule::pendant( 'OPL-PF-CIT-4-C' ) );
		$this->assertSame( 'OPL-PC-MSW-5-M4', PriceRule::pendant( 'OPL-PC-MSW-5-C4' ) );
		foreach ( [ 'OPL-PF-CIT-4-M', 'OPL-E3-GAR-4-CHIEC4', 'OPL-CH-MXCB', 'OPL-RG-CIT-7-S8', 'C42', '' ] as $sku ) {
			$this->assertSame( '', PriceRule::pendant( $sku ), $sku );
		}
	}

	public function test_a_combo_on_shopee_is_the_pendant_and_a_chain(): void {
		$units = [
			'c42' => [
				'sku'   => 'OPL-PF-CIT-4-C42',
				'price' => 709000.0,
			],
			'm'   => [
				'sku'   => 'OPL-PF-CIT-4-M',
				'price' => 443000.0,
			],
			'd'   => [
				'sku'   => 'OPL-PF-CIT-4-D',
				'price' => 266000.0,
			],
			'x'   => [
				'sku'   => 'OPL-PF-GAR-4-C',
				'price' => 700000.0,
			],
			'0'   => [
				'sku'   => '',
				'price' => 0.0,
			],
		];
		$this->assertSame(
			[
				'c42' => 554000 + 399000,
				'm'   => 554000,
				'd'   => 333000,
				'x'   => 875000,
				0     => 0,
			],
			self::rule( [] )->to_shopee( $units, 25 ),
			'Combo không thấy mặt dây thì tính theo phần trăm.'
		);
		$this->assertSame( 887000, self::rule( [], 0.0, 0 )->to_shopee( $units, 25 )['c42'], 'Tắt giá dây thì theo phần trăm.' );
		$this->assertSame( 2149000 + 399000, self::rule( [] )->to_shopee( $units, 25, [ 'opl-pf-cit-4-m' => 2149000 ] )['c42'], 'Mặt dây đang bán trên Shopee thì lấy đúng giá đó.' );
	}

	public function test_a_combo_comes_back_with_the_chain_of_the_website(): void {
		$rule  = self::rule( [] );
		$units = [
			[
				'sku'     => 'OPL-PF-CIT-4-M',
				'regular' => 554000,
				'sale'    => 500000,
			],
			[
				'sku'     => 'OPL-PF-CIT-4-C',
				'regular' => 953000,
				'sale'    => 860000,
			],
			[
				'sku'     => 'OPL-PF-CIT-4-C42',
				'regular' => 900000,
				'sale'    => null,
			],
			[
				'sku'     => 'OPL-PF-CIT-4-D',
				'regular' => null,
				'sale'    => null,
			],
		];
		$this->assertSame(
			[
				[
					'regular' => 443000,
					'sale'    => 400000,
				],
				[
					'regular' => 443000 + 266000,
					'sale'    => 400000 + 266000,
				],
				[
					'regular' => 720000,
					'sale'    => null,
				],
				[
					'regular' => null,
					'sale'    => null,
				],
			],
			$rule->to_woo( $units, 25 ),
			'Combo có giá riêng, không phải mặt dây cộng dây, thì chỉ trừ phần trăm.'
		);
		$own = [
			'opl-pf-cit-4-m' => [
				'regular' => 460000,
				'sale'    => null,
			],
		];
		$this->assertSame(
			[
				'regular' => 726000,
				'sale'    => null,
			],
			$rule->to_woo( $units, 25, $own )[1],
			'Website đã bán mặt dây thì combo theo giá mặt dây của website.'
		);
		$near = [
			'sku'     => 'A',
			'regular' => 125900,
			'sale'    => 125500,
		];
		$this->assertSame(
			[
				'regular' => 100000,
				'sale'    => null,
			],
			$rule->to_woo( [ $near ], 25 )[0],
			'Làm tròn xong hai giá bằng nhau thì không còn là giảm giá.'
		);
	}

	public function test_typed_percents(): void {
		$this->assertSame( [ 33.3, 33.3, 25.0, 0.0, 100.0, null, null, null ], array_map( [ PriceRule::class, 'clean' ], [ '33,3', '33.34', ' 25 %', '0', 250, '', 'hai', [] ] ) );
		$this->assertSame( [ true, true, false, false ], array_map( [ PriceRule::class, 'is_percent' ], [ '33,3', '0', '101', 'abc' ] ) );
		$this->assertSame( [ '33,3', '25', '0' ], array_map( [ PriceRule::class, 'text' ], [ 33.3, 25.0, 0.0 ] ) );
		$saved = ( new Settings() )->sanitize(
			[
				'shopee_price_percent'    => '12,5',
				'shopee_price_categories' => [
					7     => '33,4',
					8     => '',
					9     => 0,
					'bad' => 5,
				],
				'woo_chain_price'         => -5,
			]
		);
		$this->assertSame( 12.5, $saved['shopee_price_percent'] );
		$this->assertSame(
			[
				7 => 33.4,
				9 => 0.0,
			],
			$saved['shopee_price_categories']
		);
		$this->assertSame( [ 399000, 0 ], [ $saved['shopee_chain_price'], $saved['woo_chain_price'] ] );
	}

	/** Money in minor units, as the two catalogues give it. */
	private static function pair( string $sku, int $list, int $now, int $regular, int $web ): array {
		return [
			[
				'sku'   => $sku,
				'name'  => 'Phân loại',
				'price' => 100 * $list,
				'now'   => 100 * $now,
			],
			[
				'price'   => 100 * $web,
				'regular' => 100 * $regular,
			],
			[
				'id'         => 5,
				'categories' => [ 2 ],
			],
		];
	}

	public function test_prices_on_sale_next_to_the_rule(): void {
		$check = static function ( array $pair, float $percent ): array {
			$row = PriceCheck::pairs( [ $pair ], self::rule( [ 2 => $percent ] ) )[0];
			return [ $row['want'], $row['diff'], $row['state'], $row['agreed'] ];
		};
		$this->assertSame( [ 1050000, 0, PriceCheck::OK, true ], $check( self::pair( 'A', 1863000, 1050000, 1863000, 1050000 ), 0.0 ) );
		$this->assertSame( [ 1313000, -263000, PriceCheck::LOW, false ], $check( self::pair( 'A', 1863000, 1050000, 1863000, 1050000 ), 25.0 ) );
		$this->assertSame( [ 1050000, 813000, PriceCheck::HIGH, true ], $check( self::pair( 'A', 1863000, 1863000, 1863000, 1050000 ), 0.0 ), 'Hết chương trình giảm giá thì giá gốc vẫn đúng tiêu chuẩn, không phải lỗi.' );
		$this->assertSame( [ 1050000, 500, PriceCheck::OK, true ], $check( self::pair( 'A', 1050500, 1050500, 1863000, 1050000 ), 0.0 ) );
	}

	public function test_a_combo_on_sale_is_measured_the_way_it_is_priced(): void {
		$rule = self::rule( [], 0.0 );
		$rows = PriceCheck::pairs(
			[
				self::pair( 'OPL-PF-CIT-4-C', 2548000, 2548000, 2415000, 709000 ),
				self::pair( 'OPL-PF-CIT-4-M', 2149000, 443000, 2149000, 443000 ),
				self::pair( 'OPL-PF-CIT-4-C42', 2415000, 709000, 2415000, 709000 ),
				[
					[
						'sku'   => 'B',
						'name'  => '',
						'price' => null,
						'now'   => null,
					],
					[ 'price' => 100 ],
					[ 'id' => 5 ],
				],
			],
			$rule
		);
		$this->assertCount( 3, $rows, 'Chưa có giá thì không so.' );
		$this->assertSame( [ 443000 + 399000, 443000, 709000 ], array_column( $rows, 'want' ) );
		$this->assertSame( [ true, true, true ], array_column( $rows, 'agreed' ) );
		$table = PriceCheck::table(
			[
				[
					'item'   => [ 'id' => 1 ],
					'prices' => $rows,
				],
				[
					'item'   => null,
					'prices' => [],
				],
			]
		);
		$this->assertSame( [ 0, 0, 1706000 ], array_column( $table, 'diff' ) );
		$this->assertSame( 1, $table[0]['item']['id'] );
	}
}
