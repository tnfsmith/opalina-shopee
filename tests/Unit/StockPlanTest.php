<?php
/**
 * Pure rules of the stock sync, and how Shopee's stock_info_v2 is read.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Mapper\ItemMapper;
use Opalina\ShopeeSync\Stock\StockPlan;
use Opalina\ShopeeSync\Stock\StockRule;
use PHPUnit\Framework\TestCase;

final class StockPlanTest extends TestCase {

	private static function live( ?int $seller, int $reserved = 0, int $shopee = 0, array $locations = [ '' ] ): array {
		return [
			'seller'    => $seller,
			'shopee'    => $shopee,
			'reserved'  => $reserved,
			'available' => $seller,
			'locations' => $locations,
		];
	}

	public function test_decide(): void {
		$this->assertSame( [ StockPlan::WRITE, 8 ], self::short( StockPlan::decide( 10, 2, self::live( 5 ) ) ) );
		$this->assertSame( [ StockPlan::SAME, 8 ], self::short( StockPlan::decide( 10, 2, self::live( 8 ) ) ) );
		// Tồn Woo âm hoặc ít hơn số giữ lại: Shopee về 0, không âm.
		$this->assertSame( [ StockPlan::WRITE, 0 ], self::short( StockPlan::decide( -3, 0, self::live( 1 ) ) ) );
		$this->assertSame( [ StockPlan::SAME, 0 ], self::short( StockPlan::decide( 1, 2, self::live( 0 ) ) ) );
		$this->assertSame( [ StockPlan::WRITE, StockPlan::MAX_STOCK ], self::short( StockPlan::decide( 5000000, 0, self::live( 1 ) ) ) );
	}

	public function test_a_model_can_have_its_own_rule(): void {
		$want = static function ( string $mode, int $value, int $woo = 10 ): array {
			return self::short( StockPlan::decide( $woo, 2, self::live( 1 ), StockRule::sanitize( $mode, $value ) ) );
		};
		$this->assertSame( [ StockPlan::WRITE, 8 ], $want( '', 5 ) );
		$this->assertSame( [ StockPlan::WRITE, 7 ], $want( 'keep', 3 ) );
		$this->assertSame( [ StockPlan::WRITE, 0 ], $want( 'keep', 30 ) );
		$this->assertSame( [ StockPlan::WRITE, 15 ], $want( 'more', 5 ) );
		$this->assertSame( [ StockPlan::WRITE, 5 ], $want( 'more', 5, -2 ) );
		$this->assertSame( [ StockPlan::WRITE, 3 ], $want( 'percent', 35 ) );
		$this->assertSame( [ StockPlan::WRITE, 10 ], $want( 'percent', 500 ) );
		$this->assertSame( [ StockPlan::WRITE, 20 ], $want( 'fixed', 20, 0 ) );
		$this->assertSame( [ StockPlan::SKIP, 1 ], $want( 'free', 0 ) );
		$this->assertSame( [ StockPlan::WRITE, 8 ], $want( 'la-lam', 5 ) );
		foreach ( array_keys( StockRule::LABELS ) as $mode ) {
			$this->assertSame( '' === $mode, '' === StockRule::describe( StockRule::sanitize( $mode, 3 ) ) );
		}
	}

	public function test_never_goes_below_what_a_promotion_holds(): void {
		$plan = StockPlan::decide( 2, 0, self::live( 9, 5 ) );
		$this->assertSame( [ StockPlan::WRITE, 5 ], self::short( $plan ) );
		$this->assertStringContainsString( 'khuyến mãi', $plan['note'] );
		// Phần giữ nằm ở kho Shopee không tính vào tồn của shop.
		$this->assertSame( [ StockPlan::WRITE, 3 ], self::short( StockPlan::decide( 2, 0, self::live( 9, 5, 2 ) ) ) );
		$this->assertSame( '', StockPlan::decide( 7, 0, self::live( 9, 5 ) )['note'] );
	}

	public function test_leaves_alone_what_it_cannot_split(): void {
		$this->assertSame( StockPlan::SKIP, StockPlan::decide( 3, 0, self::live( null, 0, 4, [] ) )['action'] );
		$this->assertSame( StockPlan::SKIP, StockPlan::decide( 3, 0, self::live( 9, 0, 0, [ 'VN1', 'VN2' ] ) )['action'] );
		$this->assertSame( StockPlan::WRITE, StockPlan::decide( 3, 0, self::live( 9, 0, 0, [ 'VN1' ] ) )['action'] );
	}

	public function test_which_orders_hold_stock(): void {
		foreach ( [ 'UNPAID', 'READY_TO_SHIP', 'PROCESSED', 'SHIPPED', 'COMPLETED', 'IN_CANCEL', 'TO_RETURN' ] as $status ) {
			$this->assertTrue( StockPlan::holds_stock( [ 'order_status' => $status ] ), $status );
		}
		$this->assertFalse( StockPlan::holds_stock( [ 'order_status' => 'CANCELLED' ] ) );
		$this->assertFalse(
			StockPlan::holds_stock(
				[
					'order_status'     => 'CANCELLED',
					'cancel_reason'    => 'Buyer changed mind',
					'pickup_done_time' => null,
				]
			)
		);
		// Hàng đã rời kho: chờ nhận và kiểm hàng, không tự cộng lại.
		$this->assertTrue(
			StockPlan::holds_stock(
				[
					'order_status'     => 'CANCELLED',
					'pickup_done_time' => 1797300000,
				]
			)
		);
		$this->assertTrue(
			StockPlan::holds_stock(
				[
					'order_status'  => 'CANCELLED',
					'cancel_reason' => 'Failed Delivery',
				]
			)
		);
		$this->assertTrue( StockPlan::holds_stock( [ 'order_status' => 'CANCELLED' ], true ) );
		// Hàng ở kho Shopee: không liên quan tồn của shop.
		$this->assertFalse(
			StockPlan::holds_stock(
				[
					'order_status'     => 'SHIPPED',
					'fulfillment_flag' => 'fulfilled_by_shopee',
				]
			)
		);
	}

	public function test_backoff_grows_and_stops_growing(): void {
		$this->assertSame( [ 300, 900, 2700, 8100, 21600, 21600 ], array_map( [ StockPlan::class, 'backoff' ], [ 1, 2, 3, 4, 5, 50 ] ) );
	}

	public function test_live_stock_reads_the_number_update_stock_sets(): void {
		$stock = ItemMapper::live_stock(
			[
				'stock_info_v2' => [
					'summary_info' => [
						'total_reserved_stock'  => 4,
						'total_available_stock' => 6,
					],
					'seller_stock' => [
						[
							'location_id' => 'VNZ',
							'stock'       => 10,
						],
					],
					'shopee_stock' => [ [ 'stock' => 3 ] ],
				],
			]
		);
		$this->assertSame( self::live( 10, 4, 3, [ 'VNZ' ] )['seller'], $stock['seller'] );
		$this->assertSame( [ 3, 4, 6, [ 'VNZ' ] ], [ $stock['shopee'], $stock['reserved'], $stock['available'], $stock['locations'] ] );

		$none = ItemMapper::live_stock( [] );
		$this->assertNull( $none['seller'] );
		$this->assertNull( $none['available'] );
	}

	public function test_error_auth_is_not_always_the_token(): void {
		$this->assertTrue( ( new ApiException( 'error_auth', 'Invalid access_token' ) )->is_token_error() );
		$this->assertTrue( ( new ApiException( 'invalid_acceess_token', '' ) )->is_token_error() );
		$this->assertFalse( ( new ApiException( 'product.error_auth', 'Total stock must be more than reserved stock' ) )->is_token_error() );
		$this->assertFalse( ( new ApiException( 'error_param', 'access_token' ) )->is_token_error() );
	}

	/**
	 * @param array{action:string,stock:int,note:string} $plan Plan.
	 */
	private static function short( array $plan ): array {
		return [ $plan['action'], $plan['stock'] ];
	}
}
