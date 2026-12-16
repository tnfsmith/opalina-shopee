<?php
/**
 * What Shopee says about the shop's listings and ads, read through the real API client.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Ads\AdsProbe;
use Opalina\ShopeeSync\Catalog\ListingCheck;
use Opalina\ShopeeSync\Catalog\Matcher;
use Opalina\ShopeeSync\Catalog\ShopeeDraft;
use Opalina\ShopeeSync\Catalog\ShopeeStandard;
use Opalina\ShopeeSync\Catalog\WooDraft;
use Opalina\ShopeeSync\Tests\Support\FakeShopee;
use PHPUnit\Framework\TestCase;

final class ShopeeAdviceTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['opl_test_options'] = [];
	}

	protected function tearDown(): void {
		$GLOBALS['opl_test_options'] = [];
	}

	private static function ok( array $response ): array {
		return [
			'error'    => '',
			'response' => $response,
		];
	}

	public function test_the_quality_of_the_listings(): void {
		$asked  = [];
		$shopee = new FakeShopee(
			static function ( $path, $params, $method ) use ( &$asked ) {
				$asked[] = [ $method, basename( $path ), $params['item_id_list'] ];
				if ( 'get_item_violation_info' === basename( $path ) ) {
					return self::ok(
						[
							'item_list' => [
								[
									'item_id'         => 3,
									'item_status'     => 'NORMAL',
									'deboost'         => true,
									'deboost_details' => [ [ 'violation_type' => 'Spam', 'violation_reason' => 'Sai ngành', 'suggestion' => 'Đổi ngành', 'fix_deadline_time' => 1705202227 ] ],
								],
							],
						]
					);
				}
				return self::ok(
					[
						'success_item_list' => [
							[ 'item_id' => 1, 'quality_level' => 3 ],
							[ 'item_id' => 2, 'quality_level' => 1, 'unfinished_task' => [ [ 'issue_type' => 1 ], [ 'issue_type' => 10 ] ] ],
							[ 'item_id' => 3, 'quality_level' => 2, 'unfinished_task' => [ [ 'issue_type' => 99 ] ] ],
						],
					]
				);
			}
		);
		$rows   = ListingCheck::ask( $shopee->context()->api, range( 1, 50 ) );
		$this->assertCount( 50, $rows );
		$this->assertSame( [ 'POST', 'GET', 'POST', 'GET' ], array_column( $asked, 0 ), 'Mỗi lần tối đa 48 sản phẩm.' );
		$this->assertSame( [ 3, 1, 2, 0 ], [ $rows[1]['level'], $rows[2]['level'], $rows[3]['level'], $rows[4]['level'] ] );
		$this->assertSame( [ 1, 10 ], $rows[2]['tasks'] );
		$this->assertTrue( $rows[3]['deboost'] );
		$this->assertSame( 'Sai ngành', $rows[3]['problems'][0]['reason'] );
		uasort( $rows, static function ( $a, $b ) { return ListingCheck::rank( $a ) <=> ListingCheck::rank( $b ); } );
		$this->assertSame( [ 3, 2, 1 ], array_slice( array_keys( $rows ), 0, 3 ), 'Vi phạm trước, rồi bài yếu nhất.' );

		ListingCheck::save( 7, $rows );
		$this->assertCount( 50, ListingCheck::last( 7 )['rows'] );
		$this->assertSame( [ 'at' => 0, 'rows' => [] ], ListingCheck::last( 8 ), 'Không lẫn sang shop khác.' );
	}

	public function test_what_the_app_may_read_about_ads(): void {
		$shopee = new FakeShopee(
			static function ( $path, $params ) {
				switch ( basename( $path ) ) {
					case 'get_total_balance':
						return self::ok( [ 'total_balance' => 250000.0 ] );
					case 'get_product_level_campaign_id_list':
						return self::ok( [ 'campaign_list' => [ [ 'campaign_id' => 11 ], [ 'campaign_id' => 12 ] ], 'has_next_page' => false ] );
					case 'get_product_level_campaign_setting_info':
						return self::ok( [ 'campaign_list' => [ [ 'campaign_id' => 11, 'common_info' => [ 'campaign_status' => 'ongoing' ] ], [ 'campaign_id' => 12, 'common_info' => [ 'campaign_status' => 'paused' ] ] ] ] );
					case 'get_all_cpc_ads_daily_performance':
						TestCase::assertSame( [ '09-12-2026', '16-12-2026' ], [ $params['start_date'], $params['end_date'] ] );
						return self::ok( [ [ 'expense' => 100000, 'broad_gmv' => 450000, 'broad_order' => 1 ], [ 'expense' => 50000, 'broad_gmv' => 0, 'broad_order' => 0 ] ] );
				}
				return [ 'error' => 'ads_error_not_whitelisted_for_product_gms', 'message' => 'This shop is not whitelisted' ];
			}
		);
		$rows   = AdsProbe::run( $shopee->context()->api, 1797400800 );
		$this->assertSame( [ 'ok', 'ok', 'ok', 'muted' ], array_column( $rows, 'tone' ), implode( "\n", array_column( $rows, 'text' ) ) );
		$this->assertStringContainsString( '250.000 ₫', $rows[0]['text'] );
		$this->assertStringContainsString( '2 chiến dịch: 1 đang chạy, 1 tạm dừng', $rows[1]['text'] );
		$this->assertStringContainsString( 'Tiêu 150.000 ₫, ra 1 đơn, doanh số 450.000 ₫, ROAS 3,00', $rows[2]['text'] );

		$denied = new FakeShopee(
			static function () {
				return [ 'error' => 'error_permission', 'message' => 'App has no permission for this API' ];
			}
		);
		$rows   = AdsProbe::run( $denied->context()->api, 1797400800 );
		$this->assertSame( [ 'bad' ], array_column( $rows, 'tone' ), 'Không có quyền thì hỏi một lần là đủ.' );
	}

	/** Shopee đặt gtin_limit bên ngoài "response". */
	public function test_the_barcode_rule_is_found(): void {
		$shopee = new FakeShopee(
			static function () {
				return self::ok( [ 'price_limit' => [ 'min_limit' => 1000 ] ] ) + [ 'gtin_limit' => [ 'gtin_validation_rule' => 'Flexible' ] ];
			}
		);
		$limit  = $shopee->context()->api->item_limit( 100 );
		$this->assertSame( 'Flexible', $limit['gtin_limit']['gtin_validation_rule'] );
		$this->assertSame( 1000, $limit['price_limit']['min_limit'] );
	}

	public function test_suggested_attributes_fill_what_is_empty(): void {
		$shopee = new FakeShopee(
			static function () {
				return self::ok( [ 'attribute_list' => [ [ 'attribute_id' => 1, 'attribute_value_list' => [ [ 'value_id' => 999 ], [ 'value_id' => 12 ], [ 'value_id' => 11 ] ] ], [ 'attribute_id' => 2, 'attribute_value_list' => [ [ 'value_id' => 0 ] ] ] ] ] );
			}
		);
		$hints  = $shopee->context()->api->recommend_attributes( 'Mặt dây', 100 );
		$this->assertSame( [ 1 => [ 999, 12, 11 ] ], $hints );

		$product  = CatalogDraftTest::product();
		$settings = [ 'price' => 'sale', 'percent' => 0, 'weight' => 100, 'size' => [ 1, 1, 1 ], 'buffer' => 0 ];
		$data     = ShopeeDraft::build( $product, ShopeeStandard::learn( null ), CatalogDraftTest::rules(), $settings, $hints );
		$this->assertSame( 'woo', $data['attributes'][1]['from'], 'Website đã ghi thì không lấy gợi ý.' );
		$product['attributes'] = [];
		$data                  = ShopeeDraft::build( $product, ShopeeStandard::learn( null ), CatalogDraftTest::rules(), $settings, $hints );
		$this->assertSame( [ [ 12 ], 'suggest' ], [ $data['attributes'][1]['values'], $data['attributes'][1]['from'] ], 'Chỉ lấy giá trị có trong danh sách, đúng số lượng cho phép.' );
		$this->assertStringContainsString( 'theo gợi ý của Shopee', implode( ' ', array_column( ShopeeDraft::check( $data ), 'text' ) ) );
	}

	public function test_the_size_chart_stays_in_its_category(): void {
		$base     = CatalogDraftTest::base() + [ 'size_chart_id' => 555 ];
		$settings = [ 'price' => 'sale', 'percent' => 0, 'weight' => 100, 'size' => [ 1, 1, 1 ], 'buffer' => 0 ];
		$rules    = CatalogDraftTest::rules( [ 'size_chart_limit' => [ 'size_chart_mandatory' => true ] ] );
		$data     = ShopeeDraft::build( CatalogDraftTest::product(), ShopeeStandard::learn( $base ), $rules, $settings );
		$this->assertSame( [ 'size_chart_id' => 555 ], ShopeeDraft::payload( $data, [ 'a' ] )['size_chart_info'] );
		$this->assertFalse( WooDraft::blocked( ShopeeDraft::check( $data ) ) );

		$rules['category_id'] = 101;
		$data                 = ShopeeDraft::for_category( $data, $rules );
		$this->assertArrayNotHasKey( 'size_chart_info', ShopeeDraft::payload( $data, [ 'a' ] ) );
		$bad = array_filter( ShopeeDraft::check( $data ), static function ( $issue ) { return Matcher::BAD === $issue['level']; } );
		$this->assertStringContainsString( 'bảng size', implode( ' ', array_column( $bad, 'text' ) ) );
		unset( $data['size_chart'], $data['suggested'], $data['rules']['size_chart'] );
		$this->assertArrayNotHasKey( 'size_chart_info', ShopeeDraft::payload( $data, [ 'a' ] ), 'Bản nháp soạn từ bản cũ vẫn dùng được.' );
	}
}
