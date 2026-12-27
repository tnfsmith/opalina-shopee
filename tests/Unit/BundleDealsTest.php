<?php
/**
 * The shop's bundle deal list through the real API client: the path must be
 * allowed, and no failure may stop the shop-info job.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Api\Client;
use Opalina\ShopeeSync\Sync\BundleDeals;
use Opalina\ShopeeSync\Tests\Support\FakeShopee;
use Opalina\ShopeeSync\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

final class BundleDealsTest extends TestCase {

	/** @var mixed */
	private $saved_wpdb;

	/** @var SqliteWpdb */
	private $db;

	protected function setUp(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'Cần pdo_sqlite.' );
		}
		$this->saved_wpdb            = $GLOBALS['wpdb'] ?? null;
		$this->db                    = new SqliteWpdb();
		$GLOBALS['wpdb']             = $this->db;
		$GLOBALS['opl_test_options'] = [];
		$this->db->exec( 'CREATE TABLE wp_opl_shopee_log (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at INTEGER, level TEXT, channel TEXT, message TEXT, context TEXT)' );
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb']             = $this->saved_wpdb;
		$GLOBALS['opl_test_options'] = [];
	}

	public function test_refresh_reads_the_list_through_the_client(): void {
		$shopee = new FakeShopee(
			static function () {
				return [
					'error'    => '',
					'response' => [
						'bundle_deal_list' => [
							[
								'bundle_deal_id' => 1111432,
								'name'           => 'Combo 2',
								'start_time'     => 1,
								'end_time'       => 2,
							],
						],
						'more'             => false,
					],
				];
			}
		);
		$ctx    = $shopee->context();
		$this->assertNull( BundleDeals::is_shop_deal( 'live', FakeShopee::SHOP, 1111432 ) );
		BundleDeals::refresh( $ctx, 1000 );
		$this->assertCount( 1, $shopee->calls_to( '/api/v2/bundle_deal/get_bundle_deal_list' ) );
		$this->assertTrue( BundleDeals::is_shop_deal( 'live', FakeShopee::SHOP, 1111432 ) );
		$this->assertFalse( BundleDeals::is_shop_deal( 'live', FakeShopee::SHOP, 5 ) );
	}

	public function test_a_refused_call_is_kept_and_does_not_throw(): void {
		$shopee = new FakeShopee(
			static function () {
				return [
					'error'   => 'error_permission',
					'message' => 'No permission',
				];
			}
		);
		BundleDeals::refresh( $shopee->context(), 1000 );
		$saved = BundleDeals::get( 'live', FakeShopee::SHOP );
		$this->assertStringContainsString( 'error_permission', $saved['error'] );
		$this->assertSame( 1000 + BundleDeals::RETRY_DENIED, $saved['next_at'] );
		$this->assertSame( '1', $this->db->get_var( "SELECT COUNT(*) FROM wp_opl_shopee_log WHERE level = 'warning'" ) );
	}

	/** Every Shopee path used in ShopApi must be in one of the client's lists, or the call is refused at run time. */
	public function test_every_shop_api_path_is_allowed(): void {
		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/Api/ShopApi.php' );
		preg_match_all( "#'(/api/v2/[a-z0-9_/]+)'#", $source, $found );
		$paths = array_unique( $found[1] );
		$this->assertGreaterThan( 8, count( $paths ) );
		$this->assertSame( [], array_values( array_diff( $paths, Client::READ_GET_PATHS, Client::READ_POST_PATHS, Client::WRITE_PATHS, array_keys( Client::CATALOG_PATHS ), array_keys( Client::VARIATION_PATHS ), array_keys( Client::ADS_PATHS ), Client::WAYBILL_PATHS ) ) );
	}
}
