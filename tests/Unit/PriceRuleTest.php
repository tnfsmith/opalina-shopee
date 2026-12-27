<?php
/**
 * Prices between the two platforms: percent by category, there and back, and the chain inside a combo.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\PriceCheck;
use Opalina\ShopeeSync\Catalog\PriceRates;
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

	/** WooCommerce thường đánh dấu cả danh mục cha lẫn danh mục con. */
	public function test_a_category_stands_in_for_those_above_it(): void {
		$rule = self::rule(
			[
				1 => 50.0,
				3 => 10.0,
				4 => 20.0,
			]
		);
		$this->assertSame( [ 2, 1 ], $rule->above( 3 ) );
		$this->assertSame( 10.0, $rule->percent( [ 1, 3 ] ), 'Mức của danh mục con thay cho mức của danh mục cha, dù thấp hơn.' );
		$this->assertSame( 10.0, $rule->percent( [ 3, 2, 1 ] ) );
		$this->assertSame( 20.0, $rule->percent( [ 1, 3, 4 ] ), 'Các danh mục ngang nhau thì lấy mức cao nhất.' );
		$this->assertSame( 50.0, $rule->percent( [ 1, 4 ] ) );
	}

	public function test_what_makes_up_for_the_fee(): void {
		$this->assertSame( [ 0.0, 0.0, 25.0, 33.4, 42.9, 100.0, 100.0 ], array_map( [ PriceRule::class, 'cover' ], [ -0.1, 0.0, 0.2, 0.25, 0.3, 0.5, 0.9 ] ) );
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
		$this->assertSame( [ 2 ], $rule->above( 1 ) );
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
		$this->assertSame( [ 1050000, -1000, PriceCheck::OK, true ], $check( self::pair( 'A', 1049000, 1049000, 1863000, 1050000 ), 0.0 ), 'Lệch đúng 1.000 đ cũng là do làm tròn.' );
		$this->assertSame( [ 1050000, -1001, PriceCheck::LOW, false ], $check( self::pair( 'A', 1048999, 1048999, 1863000, 1050000 ), 0.0 ) );
	}

	public function test_a_rule_from_the_regular_price_looks_at_the_regular_price(): void {
		$check = static function ( array $pair, float $percent ): array {
			$rule = new PriceRule( $percent, [], [], PriceRule::REGULAR, 399000 );
			$row  = PriceCheck::pairs( [ $pair ], $rule )[0];
			return [ $row['web'], $row['want'], $row['have'], $row['now'], $row['diff'], $row['gap'], $row['state'] ];
		};
		$this->assertSame( [ 1863000, 1863000, 1863000, 1050000, 0, 0.0, PriceCheck::OK ], $check( self::pair( 'A', 1863000, 1050000, 1863000, 1050000 ), 0.0 ), 'Đang giảm giá không phải là bán thấp hơn tiêu chuẩn.' );
		$this->assertSame( [ 1863000, 2050000, 1863000, 1863000, -187000, 0.0, PriceCheck::LOW ], $check( self::pair( 'A', 1863000, 1863000, 1863000, 1050000 ), 10.0 ) );
		$this->assertSame( [ 1863000, 1863000, 1050000, 1050000, -813000, -43.6, PriceCheck::LOW ], $check( self::pair( 'A', 1050000, 1050000, 1863000, 1050000 ), 0.0 ) );
		$rule = new PriceRule( 0.0, [], [], PriceRule::REGULAR, 399000 );
		$this->assertSame( [ 5, 7, 5 ], [ $rule->start( [ 'price' => 5, 'regular' => null ] ), $rule->start( [ 'price' => 5, 'regular' => 7 ] ), ( new PriceRule() )->start( [ 'price' => 5, 'regular' => 7 ] ) ] );
		$rows = PriceCheck::pairs( [ self::pair( 'OPL-PF-CIT-4-C', 2548000, 2548000, 2415000, 709000 ), self::pair( 'OPL-PF-CIT-4-M', 2149000, 2149000, 2149000, 443000 ) ], $rule );
		$this->assertSame( [ [ 2548000, 2149000 ], [ 0.0, 0.0 ] ], [ array_column( $rows, 'want' ), array_column( $rows, 'gap' ) ], 'Tiền dây trong combo không tính vào mức Shopee hơn website.' );
	}

	public function test_facts_to_choose_a_rate_by(): void {
		$rule     = new PriceRule( 0.0, [], [ 3 => 2 ], PriceRule::REGULAR );
		$products = [
			5 => [ 'categories' => [ 3 ] ],
			6 => [ 'categories' => [ 4 ] ],
		];
		$price    = static function ( int $product, ?float $gap ): array {
			return [
				'product' => $product,
				'gap'     => $gap,
			];
		};
		$rows     = [
			[
				'item'     => [ 'id' => 1 ],
				'products' => [ 5 ],
				'prices'   => [ $price( 5, 0.0 ), $price( 5, 66.7 ), $price( 5, 25.0 ), $price( 5, null ) ],
			],
			[
				'item'     => [ 'id' => 2 ],
				'products' => [ 5, 6 ],
				'prices'   => [ $price( 6, 10.0 ) ],
			],
			[
				'item'     => null,
				'products' => [ 7 ],
				'prices'   => [],
			],
		];
		$facts    = PriceRates::facts(
			$rows,
			$products,
			$rule,
			[
				1 => [
					'sold'     => 8,
					'revenue'  => 8000,
					'received' => 6000,
				],
				2 => [
					'sold'     => 2,
					'revenue'  => 2000,
					'received' => 2000,
				],
			]
		);
		ksort( $facts );
		$this->assertSame( [ 0, 2, 3, 4 ], array_keys( $facts ), 'Cả shop, danh mục của món và danh mục cha.' );
		$this->assertSame( [ 25.0, 3, 10, 25.0 ], [ $facts[3]['gap'], $facts[3]['units'], $facts[3]['sold'], $facts[3]['cover'] ] );
		$this->assertEqualsWithDelta( 0.2, $facts[3]['kept'], 0.0001 );
		$this->assertSame( $facts[3], $facts[2] );
		$this->assertSame( [ 10.0, 4 ], [ $facts[0]['gap'], $facts[0]['units'] ], 'Lấy mức ở giữa.' );
		$this->assertSame( [ 2, null, null ], [ $facts[4]['sold'], $facts[4]['kept'], $facts[4]['cover'] ], 'Ít lượt bán thì không nói gì về phí.' );
		$this->assertSame( [], PriceRates::facts( [], [], $rule, [] ) );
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
