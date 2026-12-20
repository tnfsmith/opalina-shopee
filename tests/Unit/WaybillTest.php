<?php
/**
 * Shipping labels: which orders are fetched, the steps sent to Shopee, the 30 days they are kept.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Api\Client;
use Opalina\ShopeeSync\Db\WaybillRepository;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\WaybillSync;
use Opalina\ShopeeSync\Tests\Support\FakeShopee;
use Opalina\ShopeeSync\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

final class WaybillTest extends TestCase {

	const PDF = "%PDF-1.4\nphieu gui hang";

	/** @var mixed */
	private $saved_wpdb;

	/** @var SqliteWpdb */
	private $db;

	/** @var int */
	private $sleeps = 0;

	protected function setUp(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'Cần pdo_sqlite.' );
		}
		$this->saved_wpdb            = $GLOBALS['wpdb'] ?? null;
		$this->db                    = new SqliteWpdb();
		$GLOBALS['wpdb']             = $this->db;
		$GLOBALS['opl_test_options'] = [];
		$this->db->create_tables( [ 'orders', 'waybills', 'log' ] );
		$this->sleeps = 0;
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb']             = $this->saved_wpdb;
		$GLOBALS['opl_test_options'] = [];
	}

	private function order( string $sn, string $status, int $age = 3600 ): void {
		$this->db->insert(
			'wp_opl_shopee_orders',
			[
				'shop_id'      => FakeShopee::SHOP,
				'order_sn'     => $sn,
				'order_status' => $status,
				'create_time'  => time() - $age,
				'update_time'  => time() - $age,
				'raw'          => (string) json_encode( [ 'package_list' => [ [ 'package_number' => 'PKG-' . $sn ] ] ] ),
			]
		);
	}

	/**
	 * A shop where order A prints, B is not arranged yet, E is refused and F stays in Shopee's queue.
	 */
	private function shopee(): FakeShopee {
		return new FakeShopee(
			static function ( string $path, array $params ) {
				$sn = (string) ( $params['order_sn'] ?? ( $params['order_list'][0]['order_sn'] ?? '' ) );
				switch ( $path ) {
					case '/api/v2/logistics/get_tracking_number':
						return [ 'response' => [ 'tracking_number' => 'B' === $sn ? '' : 'SPXVN' . $sn ] ];
					case '/api/v2/logistics/get_shipping_document_parameter':
						if ( 'E' === $sn ) {
							return [
								'response' => [
									'result_list' => [
										[
											'order_sn'     => $sn,
											'fail_error'   => 'logistics.order_status_error',
											'fail_message' => 'Order status does not support',
										],
									],
								],
							];
						}
						return [
							'response' => [
								'result_list' => [
									[
										'order_sn'                          => $sn,
										'suggest_shipping_document_type'    => 'THERMAL_AIR_WAYBILL',
										'selectable_shipping_document_type' => [ 'NORMAL_AIR_WAYBILL', 'THERMAL_AIR_WAYBILL' ],
									],
								],
							],
						];
					case '/api/v2/logistics/create_shipping_document':
						return [ 'response' => [ 'result_list' => [ [ 'order_sn' => $sn ] ] ] ];
					case '/api/v2/logistics/get_shipping_document_result':
						return [
							'response' => [
								'result_list' => [
									[
										'order_sn' => $sn,
										'status'   => 'F' === $sn ? 'PROCESSING' : 'READY',
									],
								],
							],
						];
					case '/api/v2/logistics/download_shipping_document':
						return self::PDF;
				}
				return [ 'error' => 'error_not_found' ];
			}
		);
	}

	/**
	 * @param string[] $values Values.
	 * @return string[]
	 */
	private static function sorted( array $values ): array {
		sort( $values );
		return $values;
	}

	private function sync( FakeShopee $shopee ): WaybillSync {
		return new WaybillSync(
			$shopee->context(),
			null,
			function (): void {
				++$this->sleeps;
			}
		);
	}

	public function test_fetches_the_labels_of_arranged_orders_and_keeps_them_encrypted(): void {
		$this->order( 'A', 'READY_TO_SHIP' );
		$this->order( 'B', 'READY_TO_SHIP' );
		$this->order( 'C', 'UNPAID' );
		$this->order( 'D', 'READY_TO_SHIP', 40 * DAY_IN_SECONDS );
		$this->order( 'E', 'PROCESSED' );
		$this->order( 'F', 'READY_TO_SHIP', 60 );
		$shopee = $this->shopee();

		$this->assertTrue( $this->sync( $shopee )->run( time() + 20 ) );

		// Chỉ hỏi đơn đã chuẩn bị hàng trong 30 ngày: không hỏi đơn chưa thanh toán hay đơn quá cũ.
		$asked = array_column( $shopee->calls_to( '/api/v2/logistics/get_tracking_number' ), 'order_sn' );
		sort( $asked );
		$this->assertSame( [ 'A', 'B', 'E', 'F' ], $asked );
		$this->assertSame( [ 'PKG-A', 'PKG-B', 'PKG-E', 'PKG-F' ], self::sorted( array_column( $shopee->calls_to( '/api/v2/logistics/get_tracking_number' ), 'package_number' ) ) );

		// Mỗi bước chỉ gửi đúng các trường Shopee cần.
		$param = $shopee->calls_to( '/api/v2/logistics/get_shipping_document_parameter' );
		foreach ( $param as $body ) {
			$this->assertSame( [ 'order_sn', 'package_number' ], array_keys( $body['order_list'][0] ) );
		}
		$create = $shopee->calls_to( '/api/v2/logistics/create_shipping_document' );
		$this->assertCount( 2, $create ); // A và F; E bị từ chối từ bước đầu.
		$this->assertSame(
			[
				'order_sn'               => 'A',
				'package_number'         => 'PKG-A',
				'tracking_number'        => 'SPXVNA',
				'shipping_document_type' => 'THERMAL_AIR_WAYBILL',
			],
			array_values(
				array_filter(
					array_column( $create, 'order_list' ),
					static function ( array $list ): bool {
						return 'A' === $list[0]['order_sn'];
					}
				)
			)[0][0]
		);
		$download = $shopee->calls_to( '/api/v2/logistics/download_shipping_document' );
		$this->assertCount( 1, $download );
		$this->assertSame( 'THERMAL_AIR_WAYBILL', $download[0]['shipping_document_type'] );
		$this->assertSame( [ 'order_sn', 'package_number' ], array_keys( $download[0]['order_list'][0] ) );

		$store = new WaybillRepository();
		$this->assertSame( self::PDF, $store->file( FakeShopee::SHOP, 'A', time() ) );
		$raw = (string) $this->db->get_var( "SELECT doc FROM wp_opl_shopee_waybills WHERE order_sn = 'A'" );
		$this->assertStringNotContainsString( 'phieu gui hang', $raw ); // Lưu đã mã hóa.
		$this->assertStringNotContainsString( base64_encode( self::PDF ), $raw );

		$states = $store->states( FakeShopee::SHOP, [ 'A', 'B', 'E', 'F', 'C' ] );
		$this->assertSame( WaybillRepository::READY, $states['A']['status'] );
		$this->assertSame( strlen( self::PDF ), $states['A']['bytes'] );
		$this->assertSame( WaybillRepository::WAIT, $states['B']['status'] );
		$this->assertSame( WaybillRepository::ERROR, $states['E']['status'] );
		$this->assertStringContainsString( 'order_status_error', $states['E']['error'] );
		$this->assertSame( 1, $states['E']['tries'] );
		$this->assertSame( WaybillRepository::CREATING, $states['F']['status'] );
		$this->assertArrayNotHasKey( 'C', $states );
		$this->assertSame( WaybillSync::POLLS - 1, $this->sleeps ); // Chờ Shopee tạo phiếu F giữa các lần hỏi.
		$this->assertSame(
			[
				'count' => 1,
				'bytes' => strlen( self::PDF ),
			],
			$store->totals( FakeShopee::SHOP )
		);

		// Chạy lại ngay: không hỏi lại đơn đã có phiếu, đang chờ hay vừa lỗi.
		$again = $this->shopee();
		$this->assertTrue( $this->sync( $again )->run( time() + 20 ) );
		$this->assertSame( [], $again->calls );

		// Phiếu đang tạo: lần sau chỉ hỏi kết quả, không tạo lại.
		$this->db->query( "UPDATE wp_opl_shopee_waybills SET checked_at = checked_at - 120 WHERE order_sn = 'F'" );
		$later = $this->shopee();
		$this->sync( $later )->run( time() + 20 );
		$this->assertSame( [], $later->calls_to( '/api/v2/logistics/create_shipping_document' ) );
		$this->assertNotSame( [], $later->calls_to( '/api/v2/logistics/get_shipping_document_result' ) );
		$this->assertSame( 'THERMAL_AIR_WAYBILL', $later->calls_to( '/api/v2/logistics/get_shipping_document_result' )[0]['order_list'][0]['shipping_document_type'] );
	}

	public function test_labels_are_deleted_after_thirty_days(): void {
		$store = new WaybillRepository();
		$now   = time();
		$store->keep( FakeShopee::SHOP, 'A', self::PDF, 'THERMAL_AIR_WAYBILL', $now );
		$store->mark( FakeShopee::SHOP, 'B', [ 'status' => WaybillRepository::WAIT ], $now );
		$this->assertSame( self::PDF, $store->file( FakeShopee::SHOP, 'A', $now + 29 * DAY_IN_SECONDS ) );
		$this->assertSame( '', $store->file( FakeShopee::SHOP, 'A', $now + 30 * DAY_IN_SECONDS ) ); // Hết hạn thì không tải được, kể cả khi chưa dọn.
		$this->assertSame( 0, $store->purge( $now + 29 * DAY_IN_SECONDS ) );
		$this->assertSame( 2, $store->purge( $now + 31 * DAY_IN_SECONDS ) );
		$this->assertSame( '0', $this->db->get_var( 'SELECT COUNT(*) FROM wp_opl_shopee_waybills' ) );
	}

	public function test_the_suggested_label_type_comes_first(): void {
		$this->assertSame( 'THERMAL_AIR_WAYBILL', WaybillSync::type( [ 'suggest_shipping_document_type' => 'THERMAL_AIR_WAYBILL' ] ) );
		$this->assertSame( 'NORMAL_JOB_AIR_WAYBILL', WaybillSync::type( [ 'selectable_shipping_document_type' => [ 'NORMAL_JOB_AIR_WAYBILL' ] ] ) );
		$this->assertSame( WaybillSync::DEFAULT_TYPE, WaybillSync::type( [] ) );
	}

	public function test_the_client_only_sends_label_calls_and_fields(): void {
		$sent   = [];
		$client = new Client(
			'live',
			1000001,
			'key',
			static function ( string $method, string $url, ?string $body ) use ( &$sent ): array {
				$sent[] = (string) parse_url( $url, PHP_URL_PATH );
				return false !== strpos( $url, 'download_shipping_document' ) ? [ 200, '{"error":"logistics.package_can_not_print","message":"no"}' ] : [ 200, '{"response":{}}' ];
			}
		);
		$order  = [
			[
				'order_sn'       => 'A',
				'package_number' => 'P',
			],
		];
		foreach ( [ '/api/v2/logistics/ship_order', '/api/v2/order/cancel_order', '/api/v2/logistics/update_shipping_order' ] as $path ) {
			try {
				$client->waybill( $path, [ 'order_list' => $order ], FakeShopee::SHOP, 'tok' );
				$this->fail( 'Phải từ chối ' . $path );
			} catch ( SyncException $e ) {
				$this->assertStringContainsString( 'không nằm trong danh sách', $e->getMessage() );
			}
		}
		try {
			$client->waybill( '/api/v2/logistics/create_shipping_document', [ 'order_list' => [ [ 'order_sn' => 'A', 'pickup' => [ 'address_id' => 1 ] ] ] ], FakeShopee::SHOP, 'tok' );
			$this->fail( 'Phải từ chối trường lạ.' );
		} catch ( SyncException $e ) {
			$this->assertStringContainsString( 'pickup', $e->getMessage() );
		}
		$this->assertSame( [], $sent );

		// Shopee trả lỗi thay vì tệp: báo đúng lỗi đó.
		try {
			$client->waybill(
				'/api/v2/logistics/download_shipping_document',
				[
					'shipping_document_type' => 'NORMAL_AIR_WAYBILL',
					'order_list'             => $order,
				],
				FakeShopee::SHOP,
				'tok'
			);
			$this->fail( 'Phải báo lỗi.' );
		} catch ( ApiException $e ) {
			$this->assertSame( 'logistics.package_can_not_print', $e->error_code() );
		}
	}
}
