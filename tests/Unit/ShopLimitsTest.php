<?php
/**
 * Most pictures and characters: what the owner declares for the kind of shop, and what Shopee says for a category.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\ShopLimits;
use Opalina\ShopeeSync\Support\Settings;
use PHPUnit\Framework\TestCase;

final class ShopLimitsTest extends TestCase {

	public function test_the_kind_of_shop_decides(): void {
		$settings = new Settings();
		$clean    = $settings->sanitize( [] + $settings->all() );
		$this->assertSame( [ 'mall', 9, 5000, 9, 3000 ], [ $clean['shop_kind'], $clean['mall_images'], $clean['mall_description'], $clean['normal_images'], $clean['normal_description'] ] );
		$odd = $settings->sanitize( [ 'shop_kind' => 'la', 'mall_images' => '99', 'mall_description' => '10', 'normal_images' => '', 'normal_description' => 'x' ] + $settings->all() );
		$this->assertSame( [ 'mall', 20, 500, 9, 3000 ], [ $odd['shop_kind'], $odd['mall_images'], $odd['mall_description'], $odd['normal_images'], $odd['normal_description'] ] );
	}

	public function test_the_smaller_number_wins(): void {
		$declared = [
			'images'      => 9,
			'description' => 5000,
		];
		$cap = ShopLimits::cap( [ 'item_image_count_limit' => [ 'min_limit' => 1, 'max_limit' => 12 ], 'item_description_length_limit' => [ 'min_limit' => 100, 'max_limit' => 3000 ] ], $declared );
		$this->assertSame( [ 9, 1, 3000, 100 ], [ $cap['item_image_count_limit']['max_limit'], $cap['item_image_count_limit']['min_limit'], $cap['item_description_length_limit']['max_limit'], $cap['item_description_length_limit']['min_limit'] ] );
		$none = ShopLimits::cap( [], $declared );
		$this->assertSame( [ 9, 5000 ], [ $none['item_image_count_limit']['max_limit'], $none['item_description_length_limit']['max_limit'] ], 'Shopee không trả lời thì dùng mức đã khai báo.' );
	}
}
