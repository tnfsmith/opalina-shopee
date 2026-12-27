<?php
/**
 * Drafts in both directions: what is built from the other platform, what the form may change, what blocks creation.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Catalog\DraftInput;
use Opalina\ShopeeSync\Catalog\Matcher;
use Opalina\ShopeeSync\Catalog\PriceRule;
use Opalina\ShopeeSync\Catalog\ShopeeDraft;
use Opalina\ShopeeSync\Catalog\ShopeeStandard;
use Opalina\ShopeeSync\Catalog\Text;
use Opalina\ShopeeSync\Catalog\WooDraft;
use Opalina\ShopeeSync\Catalog\WooStandard;
use PHPUnit\Framework\TestCase;

final class CatalogDraftTest extends TestCase {

	/* ---------- Dữ liệu mẫu ---------- */

	public static function base(): array {
		return [
			'item_id'          => 900,
			'item_name'        => '[OPALINA] Mặt Dây Garnet 6 Li Bạc S925 Xi Bạch Kim',
			'item_sku'         => '',
			'item_status'      => 'NORMAL',
			'has_model'        => true,
			'category_id'      => 100,
			'description_type' => 'extended',
			'description_info' => [
				'extended_description' => [
					'field_list' => [
						[
							'field_type' => 'text',
							'text'       => "Mặt dây Garnet 6 li bạc S925 xi bạch kim, sáng và bền màu, hợp đeo hằng ngày hay làm quà.\nTHÔNG TIN\n- Đá Garnet tự nhiên",
						],
						[
							'field_type' => 'image',
							'image_info' => [ 'image_id' => 'x' ],
						],
						[
							'field_type' => 'text',
							'text'       => 'Liên hệ 0901234567',
						],
					],
				],
			],
			'attribute_list'   => [
				[
					'attribute_id'            => 1,
					'original_attribute_name' => 'Chất liệu',
					'attribute_value_list'    => [
						[
							'value_id'            => 11,
							'original_value_name' => 'Bạc',
						],
					],
				],
			],
			'image'            => [ 'image_url_list' => [ 'https://cf.shopee.vn/file/a', 'https://cf.shopee.vn/file/b' ] ],
			'brand'            => [
				'brand_id'            => 77,
				'original_brand_name' => 'Opalina',
			],
			'weight'           => '0.05',
			'dimension'        => [
				'package_length' => 10,
				'package_width'  => 8,
				'package_height' => 4,
			],
			'logistic_info'    => [
				[
					'logistic_id' => 5001,
					'enabled'     => true,
				],
				[
					'logistic_id' => 5002,
					'enabled'     => false,
				],
			],
		];
	}

	public static function models(): array {
		$model = static function ( int $id, int $index, string $sku, int $original, int $current, int $stock ): array {
			return [
				'model_id'      => $id,
				'tier_index'    => [ $index ],
				'model_sku'     => $sku,
				'price_info'    => [
					[
						'currency'       => 'VND',
						'original_price' => $original,
						'current_price'  => $current,
					],
				],
				'stock_info_v2' => [
					'summary_info' => [ 'total_available_stock' => $stock ],
					'seller_stock' => [ [ 'stock' => $stock ] ],
				],
			];
		};
		return [
			'tier_variation' => [
				[
					'name'        => 'Lựa chọn',
					'option_list' => [
						[
							'option' => 'Mặt dây',
							'image'  => [ 'image_url' => 'https://cf.shopee.vn/file/mat' ],
						],
						[ 'option' => 'Combo' ],
					],
				],
			],
			'model'          => [ $model( 11, 0, 'OPL-PC-GAR-6-MAT', 500000, 450000, 3 ), $model( 12, 1, 'OPL-PC-GAR-6-COMBO', 700000, 700000, 2 ) ],
		];
	}

	private static function standard(): array {
		return array_merge(
			WooStandard::blank(),
			[
				'product_id' => 50,
				'categories' => [ 37 ],
				'tags'       => [ 'Garnet', 'Bạc S925' ],
				'sections'   => [
					[
						'title' => 'Cam kết từ Opalina',
						'html'  => '<h3>Cam kết từ Opalina</h3><p>Bạc chuẩn.</p>',
					],
				],
				'attributes' => [
					'pa_chat-lieu' => [
						'label' => 'Chất liệu',
						'term'  => 3,
					],
					'pa_giac-cat'  => [
						'label' => 'Giác cắt',
						'term'  => 0,
					],
				],
			]
		);
	}

	public static function product(): array {
		return [
			'id'          => 200,
			'name'        => 'Mặt Dây Cỏ Bốn Lá Amethyst 6 Li – Bạc S925 Xi Bạch Kim',
			'sku'         => 'OPL-PC-AME-6',
			'status'      => 'publish',
			'short'       => 'Mặt dây cỏ bốn lá.',
			'description' => '<p>Mặt dây cỏ bốn lá đính đá Amethyst 6 li, bạc S925 xi bạch kim sáng bóng, hợp đeo mỗi ngày.</p><h3>Thông số sản phẩm</h3><ul><li>Chất liệu: Bạc S925</li><li>Đá chủ: Amethyst 6 li</li></ul><h3>Cam kết từ Opalina</h3><ul><li>Miễn phí vận chuyển toàn quốc</li><li>Bảo hành xi trọn đời cho sản phẩm bạc</li></ul><h3>Liên hệ</h3><p>Xem thêm tại <a href="https://opalina.vn">opalina.vn</a></p><p><em>#opalina #amethyst</em></p>',
			'images'      => [ 301, 302 ],
			'tags'        => [ 'mặt dây amethyst', 'bạc S925' ],
			'attributes'  => [
				[
					'name'   => 'Chất liệu',
					'values' => [ 'Bạc S925 xi bạch kim' ],
				],
				[
					'name'   => 'Đá chủ',
					'values' => [ 'Amethyst' ],
				],
			],
			'weight'      => null,
			'size'        => [ 0.0, 0.0, 0.0 ],
			'tiers'       => [
				[
					'name'    => 'Phân loại',
					'options' => [ 'Mặt dây', 'Combo (Mặt + Dây 42cm)', 'Không dùng' ],
				],
			],
			'units'       => [
				[
					'id'      => 201,
					'sku'     => 'OPL-PC-AME-6-MAT',
					'options' => [ 'Mặt dây' ],
					'price'   => 450000.0,
					'regular' => 600000.0,
					'stock'   => 5,
					'image'   => 0,
				],
				[
					'id'      => 202,
					'sku'     => 'OPL-PC-AME-6-COMBO',
					'options' => [ 'Combo (Mặt + Dây 42cm)' ],
					'price'   => 651000.0,
					'regular' => 800000.0,
					'stock'   => null,
					'image'   => 0,
				],
			],
		];
	}

	public static function rules( array $limit = [] ): array {
		$tree = [
			[
				'attribute_id'         => 1,
				'mandatory'            => true,
				'name'                 => 'Material',
				'multi_lang'           => [
					[
						'language' => 'vn',
						'value'    => 'Chất liệu',
					],
				],
				'attribute_value_list' => [
					[
						'value_id' => 11,
						'name'     => 'Silver',
						'multi_lang' => [
							[
								'language' => 'vi',
								'value'    => 'Bạc',
							],
						],
					],
					[
						'value_id' => 12,
						'name'     => 'Vàng',
					],
				],
				'attribute_info'       => [
					'input_type'      => 1,
					'max_value_count' => 1,
				],
			],
			[
				'attribute_id'   => 2,
				'mandatory'      => false,
				'name'           => 'Đá',
				'attribute_info' => [ 'input_type' => 3 ],
			],
		];
		$channels = [
			[
				'logistics_channel_id'   => 5001,
				'logistics_channel_name' => 'Nhanh',
				'enabled'                => true,
				'weight_limit'           => [ 'item_max_weight' => 20 ],
			],
			[
				'logistics_channel_id'   => 5002,
				'logistics_channel_name' => 'Hỏa tốc',
				'enabled'                => true,
				'force_enable'           => true,
			],
			[
				'logistics_channel_id' => 5003,
				'enabled'              => true,
				'mask_channel_id'      => 5001,
			],
			[
				'logistics_channel_id' => 5004,
				'enabled'              => false,
			],
		];
		return ShopeeStandard::shape(
			100,
			[
				'name' => 'Trang sức › Mặt dây',
				'leaf' => true,
			],
			$limit + [
				'item_name_length_limit'        => [
					'min_limit' => 10,
					'max_limit' => 120,
				],
				'item_description_length_limit' => [
					'min_limit' => 100,
					'max_limit' => 3000,
				],
				'price_limit'                   => [
					'min_limit' => 1000,
					'max_limit' => 120000000,
				],
			],
			$tree,
			[
				'brands'    => [
					0  => 'NoBrand',
					77 => 'Opalina',
				],
				'mandatory' => true,
			],
			$channels
		);
	}

	private static function settings( array $more = [] ): array {
		return $more + [
			'price'   => 'sale',
			'percent' => 0,
			'weight'  => 100,
			'size'    => [ 12, 10, 5 ],
			'buffer'  => 1,
		];
	}

	private static function texts( array $issues, string $level = '' ): string {
		$out = '';
		foreach ( $issues as $issue ) {
			$out .= '' === $level || $level === $issue['level'] ? $issue['text'] . "\n" : '';
		}
		return $out;
	}

	/* ---------- Shopee → Woo ---------- */

	public function test_a_woo_draft_from_a_shopee_item(): void {
		$data = WooDraft::build( self::base(), self::models(), self::standard() );
		$this->assertSame( 'Mặt Dây Garnet 6 Li Bạc S925 Xi Bạch Kim', $data['name'] );
		$this->assertSame( 'OPL-PC-GAR-6', $data['sku'], 'SKU cha là phần chung của các SKU phân loại.' );
		$this->assertSame( 'Phân loại', $data['tiers'][0]['name'], 'Một nhóm phân loại thì gọi theo tên website đang dùng.' );
		$this->assertSame(
			[
				'id'         => 11,
				'sku'        => 'OPL-PC-GAR-6-MAT',
				'shopee_sku' => 'OPL-PC-GAR-6-MAT',
				'options'    => [ 'Mặt dây' ],
				'regular'    => 500000,
				'sale'       => 450000,
				'on_shopee'  => [ 500000, 450000 ],
				'stock'      => 3,
				'image'      => 'https://cf.shopee.vn/file/mat',
			],
			$data['units'][0]
		);
		$this->assertNull( $data['units'][1]['sale'] );
		$this->assertStringContainsString( '<li>Đá Garnet tự nhiên</li>', $data['description'] );
		$this->assertStringContainsString( '<strong>Chất liệu:</strong> Bạc', $data['description'] );
		$this->assertStringContainsString( 'Cam kết từ Opalina', $data['description'] );
		$this->assertStringNotContainsString( '0901234567', $data['description'] );
		$this->assertStringStartsWith( 'Mặt dây Garnet 6 li bạc S925', $data['short'] );
		$issues = WooDraft::check( $data );
		$this->assertFalse( WooDraft::blocked( $issues ), self::texts( $issues ) );
		$this->assertStringContainsString( 'Giác cắt', self::texts( $issues, Matcher::WARN ) );
	}

	public function test_prices_from_shopee_lose_the_percent_of_the_category(): void {
		$rule = new PriceRule( 0.0, [ 7 => 25.0, 8 => 10.0 ] );
		$data = WooDraft::price( WooDraft::build( self::base(), self::models(), self::standard() ), $rule, [ 7 ] );
		$this->assertSame( [ 400000, 360000 ], [ $data['units'][0]['regular'], $data['units'][0]['sale'] ] );
		$this->assertSame( [ 500000, 450000 ], $data['units'][0]['on_shopee'], 'Giá Shopee vẫn còn đó để tính lại.' );
		$this->assertSame( 25.0, $data['percent'] );
		$data['categories'] = [ 7 ];
		$this->assertSame( $data, WooDraft::reprice( $data, $rule ), 'Không đổi danh mục thì không đổi giá.' );
		$data['categories']          = [ 8 ];
		$data['units'][1]['regular'] = 123000;
		$new                         = WooDraft::reprice( $data, $rule );
		$this->assertSame( [ 454000, 409000 ], [ $new['units'][0]['regular'], $new['units'][0]['sale'] ], 'Đổi danh mục thì tính lại theo mức mới.' );
		$this->assertSame( 123000, $new['units'][1]['regular'], 'Giá đã gõ tay thì giữ.' );
		unset( $data['percent'] );
		$this->assertSame( $data, WooDraft::reprice( $data, $rule ), 'Bản nháp cũ không đổi giá.' );
	}

	public function test_missing_skus_are_made_from_the_parent(): void {
		$base             = self::base();
		$base['item_sku'] = 'OPL-PC-GAR-6';
		$models           = self::models();
		unset( $models['model'][1]['model_sku'] );
		$data = WooDraft::build( $base, $models, self::standard() );
		$this->assertSame( 'OPL-PC-GAR-6-COMBO', $data['units'][1]['sku'] );
		$this->assertStringContainsString( 'trống', self::texts( WooDraft::check( $data ), Matcher::WARN ) );
		$this->assertSame( '', WooDraft::common_sku( [ 'A-1', 'A-1-2' ] ) );
		$this->assertSame( '', WooDraft::common_sku( [ 'ABC' ] ) );
	}

	public function test_a_simple_item_without_sku_is_blocked(): void {
		$base               = self::base();
		$base['has_model']  = false;
		$base['price_info'] = [ [ 'original_price' => 100000, 'current_price' => 100000 ] ];
		$data               = WooDraft::build( $base, null, WooStandard::blank() );
		$this->assertSame( [], $data['tiers'] );
		$bad = self::texts( WooDraft::check( $data ), Matcher::BAD );
		$this->assertStringContainsString( 'chưa có SKU', $bad );
		$this->assertStringContainsString( 'danh mục', $bad );
	}

	public function test_the_form_of_a_woo_draft(): void {
		$data = WooDraft::build( self::base(), self::models(), self::standard() );
		$new  = DraftInput::woo(
			$data,
			[
				'name'        => ' Mặt Dây Garnet Tròn 6 Li – Bạc S925 ',
				'sku'         => 'OPL-X',
				'short'       => 'Ngắn',
				'description' => '<p>Dài</p>',
				'tags'        => 'a, b, a,, c',
				'categories'  => [ '37', 'x', '24' ],
				'attributes'  => [ 'pa_giac-cat' => '9', 'pa_la' => '1' ],
				'has_images'  => '1',
				'images'      => [ '1' ],
				'options'     => [ [ 'Mặt', 'Combo' ] ],
				'units'       => [
					11 => [
						'sku'     => ' OPL-X-MAT ',
						'regular' => '520.000',
						'sale'    => '',
					],
					99 => [ 'sku' => 'HACK' ],
				],
				'seo_title'   => 'SEO',
				'images_url'  => 'https://evil.test/x.jpg',
				'link_stock'  => '1',
			]
		);
		$this->assertSame( 'Mặt Dây Garnet Tròn 6 Li – Bạc S925', $new['name'] );
		$this->assertSame( [ 'a', 'b', 'c' ], $new['tags'] );
		$this->assertSame( [ 37, 24 ], $new['categories'] );
		$this->assertSame( [ 'https://cf.shopee.vn/file/b' ], $new['images'] );
		$this->assertSame( 9, $new['attributes']['pa_giac-cat']['term'] );
		$this->assertArrayNotHasKey( 'pa_la', $new['attributes'] );
		$this->assertSame( [ 'Mặt', 'Combo' ], $new['tiers'][0]['options'] );
		$this->assertSame( [ 'Mặt' ], $new['units'][0]['options'] );
		$this->assertSame( [ 'OPL-X-MAT', 520000, null ], [ $new['units'][0]['sku'], $new['units'][0]['regular'], $new['units'][0]['sale'] ] );
		$this->assertSame( $data['units'][1], $new['units'][1] );
		$this->assertCount( 2, $new['units'] );
		$this->assertSame( 'SEO', $new['seo']['title'] );
		$this->assertFalse( $new['write_skus'] );
		$this->assertTrue( $new['link_stock'] );
	}

	/* ---------- Woo → Shopee ---------- */

	public function test_a_shopee_draft_from_a_woo_product(): void {
		$data = ShopeeDraft::build( self::product(), ShopeeStandard::learn( self::base() ), self::rules(), self::settings() );
		$this->assertSame( 'Mặt Dây Cỏ Bốn Lá Amethyst 6 Li – Bạc S925 Xi Bạch Kim', $data['name'] );
		$this->assertSame( 0.05, $data['weight'], 'Cân nặng lấy từ sản phẩm tương tự của shop.' );
		$this->assertSame( [ 10, 8, 4 ], $data['size'] );
		$this->assertSame( [ 5001 ], $data['channels'] );
		$this->assertSame( 77, $data['brand']['id'] );
		$this->assertSame( [ 11 ], $data['attributes'][1]['values'], '"Bạc S925 xi bạch kim" trên web là "Bạc" trong danh sách của Shopee.' );
		$this->assertSame( 'woo', $data['attributes'][1]['from'] );
		$this->assertSame( 'Amethyst', $data['attributes'][2]['text'] );
		$this->assertSame( [ 'Mặt dây', 'Combo Mặt+Dây 42cm' ], $data['tiers'][0]['labels'] );
		$this->assertSame( [ 450000, 651000 ], array_column( $data['units'], 'price' ) );
		$this->assertSame( [ 4, 0 ], array_column( $data['units'], 'stock' ), 'Trừ 1 sản phẩm giữ lại.' );
		$this->assertStringNotContainsString( 'opalina.vn', $data['description'] );
		$this->assertStringNotContainsString( 'vận chuyển', $data['description'] );
		$this->assertStringNotContainsString( 'Liên hệ', $data['description'] );
		$this->assertStringContainsString( 'Bảo hành xi trọn đời', $data['description'] );
		$this->assertStringEndsWith( '#MặtDâyAmethyst #BạcS925', $data['description'] );
		$issues = ShopeeDraft::check( $data );
		$this->assertFalse( WooDraft::blocked( $issues ), self::texts( $issues ) );
		$this->assertStringContainsString( 'rút gọn thành "Combo Mặt+Dây 42cm"', self::texts( $issues ) );
		$this->assertStringContainsString( 'chưa quản lý số lượng tồn', self::texts( $issues ) );
	}

	/** Thương hiệu shop đang dùng có thể nằm ngoài phần danh sách đã tải. */
	public function test_the_brand_of_the_shop_is_kept(): void {
		$rules           = self::rules();
		$rules['brands'] = [ 5 => 'Hãng khác' ];
		$data            = ShopeeDraft::build( self::product(), ShopeeStandard::learn( self::base() ), $rules, self::settings() );
		$this->assertSame( [ 'id' => 77, 'name' => 'Opalina' ], $data['brand'] );
		$rules['category_id'] = 101;
		$this->assertSame( 0, ShopeeDraft::for_category( $data, $rules )['brand']['id'], 'Đổi ngành mà ngành mới không có thương hiệu này.' );
	}

	public function test_prices_for_shopee(): void {
		$data = ShopeeDraft::build( self::product(), ShopeeStandard::learn( null ), self::rules(), self::settings( [ 'price' => 'regular' ] ) );
		$this->assertSame( [ 600000, 800000 ], array_column( $data['units'], 'price' ) );
		$this->assertSame( [ 600000, 800000 ], array_column( $data['units'], 'woo_price' ) );
		$more = ShopeeDraft::build( self::product(), ShopeeStandard::learn( null ), self::rules(), self::settings( [ 'price' => 'regular', 'percent' => 33.4 ] ) );
		$this->assertSame( [ 801000, 1068000 ], array_column( $more['units'], 'price' ) );
		$this->assertSame( [ 600000, 800000 ], array_column( $more['units'], 'woo_price' ), 'Bản nháp vẫn nhớ giá website.' );
		$this->assertSame( 0.1, $data['weight'] );
		$this->assertTrue( $data['guessed'] );
		$this->assertSame( [ 5001, 5002 ], $data['channels'] );
		$this->assertSame( 'Opalina', $data['brand']['name'], 'Không có sản phẩm tương tự thì tìm thương hiệu Opalina trong danh sách.' );
	}

	public function test_a_long_description_is_cut_by_whole_sections(): void {
		$product                = self::product();
		$product['tags']        = [];
		$product['description'] = '<p>' . str_repeat( 'Mở đầu dài. ', 10 ) . '</p><h3>Câu hỏi thường gặp</h3><p>' . str_repeat( 'Hỏi đáp dài. ', 30 ) . '</p><h3>Thông số sản phẩm</h3><ul><li>Chất liệu bạc S925 và đá Amethyst</li></ul>';
		$text                   = ShopeeDraft::description( $product, 300 );
		$this->assertLessThanOrEqual( 300, mb_strlen( $text ) );
		$this->assertStringContainsString( 'Mở đầu dài.', $text );
		$this->assertStringContainsString( 'Chất liệu bạc S925', $text );
		$this->assertStringNotContainsString( 'Hỏi đáp', $text );
	}

	public function test_what_blocks_a_shopee_draft(): void {
		$product = self::product();
		unset( $product['attributes'] );
		$product['attributes']             = [];
		$product['units'][1]['sku']        = 'opl-pc-ame-6-mat';
		$product['units'][1]['price']      = 100.0;
		$product['units'][1]['options']    = [ 'Mặt dây' ];
		$product['images']                 = [];
		$rules                             = self::rules( [ 'dimension_limit' => [ 'dimension_mandatory' => true ], 'gtin_limit' => [ 'gtin_validation_rule' => 'Mandatory' ] ] );
		$rules['leaf']                     = false;
		$data                              = ShopeeDraft::build( $product, ShopeeStandard::learn( null ), $rules, self::settings( [ 'size' => [ 0, 0, 0 ] ] ) );
		$data['name']                      = 'Mặt dây hot hit giảm giá';
		$bad                               = self::texts( ShopeeDraft::check( $data ), Matcher::BAD );
		foreach ( [ 'ngành hàng cuối cùng', 'giảm giá', 'Có 0 ảnh', 'kích thước gói', '"Chất liệu" chưa có giá trị', 'GTIN', 'bị trùng', 'giá 100 nằm ngoài', '2 biến thể nhưng các nhóm phân loại tạo ra 1' ] as $text ) {
			$this->assertStringContainsString( $text, $bad );
		}
	}

	public function test_payload(): void {
		$data = ShopeeDraft::build( self::product(), ShopeeStandard::learn( self::base() ), self::rules( [ 'gtin_limit' => [ 'gtin_validation_rule' => 'Flexible' ] ] ), self::settings() );
		$body = ShopeeDraft::payload( $data, [ 'img1', 'img2' ] );
		$this->assertSame( 'UNLIST', $body['item_status'], 'Sản phẩm mới luôn được tạo ở trạng thái ẩn.' );
		$this->assertSame( 'OPL-PC-AME-6', $body['item_sku'] );
		$this->assertSame( 450000, $body['original_price'] );
		$this->assertSame( [ [ 'stock' => 4 ] ], $body['seller_stock'] );
		$this->assertSame( [ 'image_id_list' => [ 'img1', 'img2' ] ], $body['image'] );
		$this->assertSame(
			[
				[
					'logistic_id' => 5001,
					'enabled'     => true,
				],
				[
					'logistic_id' => 5002,
					'enabled'     => true,
				],
			],
			$body['logistic_info'],
			'Kênh Shopee bắt buộc luôn bật.'
		);
		$this->assertSame(
			[
				[
					'attribute_id'         => 1,
					'attribute_value_list' => [
						[
							'value_id'            => 11,
							'original_value_name' => 'Bạc',
						],
					],
				],
				[
					'attribute_id'         => 2,
					'attribute_value_list' => [
						[
							'value_id'            => 0,
							'original_value_name' => 'Amethyst',
						],
					],
				],
			],
			$body['attribute_list']
		);
		$this->assertSame(
			[
				'brand_id'            => 77,
				'original_brand_name' => 'Opalina',
			],
			$body['brand']
		);
		$this->assertSame( '00', $body['gtin_code'] );
		$this->assertArrayNotHasKey( 'pre_order', $body );
	}

	public function test_the_form_of_a_shopee_draft(): void {
		$data = ShopeeDraft::build( self::product(), ShopeeStandard::learn( null ), self::rules(), self::settings() );
		$new  = DraftInput::shopee(
			$data,
			[
				'name'        => 'Tên mới của mặt dây',
				'description' => "Dòng 1\r\nDòng 2",
				'weight'      => '80',
				'length'      => '9',
				'brand'       => '12345',
				'channels'    => [ '5001', '666' ],
				'days'        => '7',
				'attributes'  => [
					1 => [
						'sent'   => '1',
						'values' => [ '12', '999' ],
						'text'   => 'không được nhập chữ',
					],
					2 => [
						'sent' => '1',
						'text' => '',
					],
				],
				'options'     => [ [ 'Mặt', 'Cả bộ' ] ],
				'units'       => [ 201 => [ 'price' => '460.000' ] ],
			]
		);
		$this->assertSame( "Dòng 1\nDòng 2", $new['description'] );
		$this->assertSame( 0.08, $new['weight'] );
		$this->assertFalse( $new['guessed'] );
		$this->assertSame( [ 9, 10, 5 ], $new['size'] );
		$this->assertSame( 0, $new['brand']['id'], 'Thương hiệu ngoài danh sách thì về No Brand.' );
		$this->assertSame( [ 5001 ], $new['channels'] );
		$this->assertSame( 7, $new['days'] );
		$this->assertSame(
			[
				'values' => [ 12 ],
				'text'   => '',
				'unit'   => '',
				'from'   => 'user',
			],
			$new['attributes'][1]
		);
		$this->assertArrayNotHasKey( 2, $new['attributes'] );
		$this->assertSame( [ 'Mặt', 'Cả bộ' ], $new['tiers'][0]['labels'] );
		$this->assertSame( [ 'Mặt dây', 'Combo (Mặt + Dây 42cm)' ], $new['tiers'][0]['options'] );
		$this->assertSame( [ 'Mặt', 'Cả bộ' ], array_column( $new['units'], 'label' ) );
		$this->assertSame( [ 460000, 651000 ], array_column( $new['units'], 'price' ) );
		// SKU đi theo Woo, biểu mẫu không đổi được.
		$this->assertSame( array_column( $data['units'], 'sku' ), array_column( $new['units'], 'sku' ) );
	}

	public function test_recognise_terms(): void {
		$terms = [
			1 => [
				'name'  => 'Bạc S925',
				'count' => 30,
			],
			2 => [
				'name'  => 'Bạc S925 Xi Bạch Kim',
				'count' => 3,
			],
		];
		$this->assertSame( 2, WooStandard::recognise( $terms, 'Nhẫn bạc S925 xi bạch kim', '' ) );
		$this->assertSame( 1, WooStandard::recognise( $terms, 'Nhẫn ngọc trai', '' ), 'Gần như sản phẩm nào cũng có thì là mặc định.' );
		$sizes = [
			5 => [
				'name'  => '6 Li',
				'count' => 10,
			],
			6 => [
				'name'  => '8 Li (8mm)',
				'count' => 9,
			],
		];
		$this->assertSame( 6, WooStandard::recognise( $sizes, 'Mặt dây Garnet 8mm', '' ) );
		$this->assertSame( 0, WooStandard::recognise( $sizes, 'Mặt dây Garnet', '' ) );
		$this->assertSame( '', Text::escape( '' ) );
	}
}
