<?php
/**
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Accounting\Rules;
use PHPUnit\Framework\TestCase;

final class RulesTest extends TestCase {

	public function test_cancel_before_shipping(): void {
		$order = [
			'pickup_done_time' => 0,
			'cancel_reason'    => 'Out of Stock',
		];
		$this->assertFalse( Rules::is_failed_delivery( $order ) );
		$this->assertSame( Rules::CANCEL, Rules::cancel_event( $order ) );
		$this->assertSame( Rules::CANCEL, Rules::cancel_event( [] ) );
	}

	public function test_failed_delivery_by_pickup_or_reason(): void {
		$this->assertSame( Rules::FAILED, Rules::cancel_event( [ 'pickup_done_time' => 1767200400 ] ) );
		$this->assertSame( Rules::FAILED, Rules::cancel_event( [ 'cancel_reason' => 'Failed Delivery' ] ) );
		$this->assertSame( Rules::FAILED, Rules::cancel_event( [ 'cancel_reason' => 'Parcel is Lost' ] ) );
		$this->assertSame( Rules::FAILED, Rules::cancel_event( [ 'cancel_reason' => 'FAILED_DELIVERY' ] ) );
	}

	public function test_failed_sql_escapes_percent_for_prepare(): void {
		$sql = Rules::failed_sql( 'o' );
		$this->assertStringContainsString( 'COALESCE(o.pickup_done_time,0) > 0', $sql );
		$this->assertStringContainsString( "LIKE '%%failed delivery%%'", $sql );
		$this->assertSame( 0, preg_match( '/(?<!%)%(?!%)/', $sql ), 'Mọi dấu % phải được nhân đôi.' );
	}

	public function test_invoice_lines_use_discounted_price(): void {
		$lines = Rules::invoice_lines(
			[
				[
					'sku'              => 'SERUM-30',
					'item_name'        => 'Serum',
					'model_name'       => '30ml',
					'quantity'         => 2,
					'original_price'   => 25000000,
					'discounted_price' => 19900000,
				],
				[
					'sku'              => 'KEM',
					'item_name'        => 'Kem',
					'quantity'         => 1,
					'original_price'   => 15000000,
					'discounted_price' => 0,
				],
				[
					'item_name' => 'Quà tặng',
					'quantity'  => 1,
				],
			]
		);
		$this->assertCount( 3, $lines );
		$this->assertSame( 19900000, $lines[0]['price'] );
		$this->assertSame( 39800000, $lines[0]['total'] );
		$this->assertSame( '30ml', $lines[0]['model'] );
		$this->assertSame( 15000000, $lines[1]['price'] );
		$this->assertSame( 15000000, $lines[1]['total'] );
		$this->assertNull( $lines[2]['price'] );
		$this->assertNull( $lines[2]['total'] );
		$this->assertSame( 54800000, Rules::lines_total( $lines ) );
		$this->assertSame( 4, Rules::lines_qty( $lines ) );
		$this->assertNull( Rules::lines_total( [] ) );
		// Giá ưu đãi 0 là hàng combo: get_order_detail không chia giá, dòng ghi chú.
		$this->assertSame( Rules::BUNDLE_NOTE, $lines[1]['note'] );
		$this->assertSame( '', $lines[0]['note'] );
		$this->assertSame( 'order', $lines[0]['source'] );
	}

	public function test_escrow_lines_follow_the_seller_center_order_report(): void {
		// order_income.items[] của get_escrow_detail: giá là tổng của dòng (đã nhân số lượng), kể cả combo.
		$lines = Rules::escrow_lines(
			[
				[
					'item_name'                    => 'Serum',
					'item_sku'                     => 'SERUM',
					'model_name'                   => '30ml',
					'model_sku'                    => 'SERUM-30',
					'quantity_purchased'           => 2,
					'original_price'               => 500000.0,
					'discounted_price'             => 398000.0,
					'discount_from_voucher_seller' => 20000.0,
					'discount_from_voucher_shopee' => 10000.0,
					'discount_from_coin'           => 0.0,
				],
				[
					'item_name'          => 'Kem',
					'item_sku'           => 'KEM',
					'model_sku'          => '',
					'quantity_purchased' => 3,
					'original_price'     => 450000,
					'discounted_price'   => 400000,
				],
				'không phải dòng hàng',
			]
		);
		$this->assertCount( 2, $lines );
		$this->assertSame( [ 'SERUM-30', 'SERUM', 'SERUM-30', 2 ], [ $lines[0]['sku'], $lines[0]['item_sku'], $lines[0]['model_sku'], $lines[0]['qty'] ] );
		$this->assertSame( [ 25000000, 19900000, 39800000 ], [ $lines[0]['original_price'], $lines[0]['price'], $lines[0]['total'] ] );
		$this->assertSame( [ 2000000, 1000000, 0 ], [ $lines[0]['voucher_seller'], $lines[0]['voucher_shopee'], $lines[0]['coins'] ] );
		$this->assertSame( 'escrow', $lines[0]['source'] );
		// Combo 3 hũ 400.000: đơn giá chia đều, tổng giữ đúng số Shopee trả.
		$this->assertSame( [ 'KEM', 15000000, 13333333, 40000000 ], [ $lines[1]['sku'], $lines[1]['original_price'], $lines[1]['price'], $lines[1]['total'] ] );
		$this->assertNull( $lines[1]['voucher_seller'] );
		$this->assertSame( 79800000, Rules::lines_total( $lines ) );
	}

	public function test_bundle_deal_line_leaves_coins_to_the_order(): void {
		// Shopee: discount_from_coin của sản phẩm combo luôn là 0; Xu của cả đơn ở order_income.coins.
		$item  = [
			'item_name'          => 'Son',
			'item_sku'           => 'SON',
			'activity_type'      => ' bundle_deal',
			'quantity_purchased' => 1,
			'original_price'     => 200000,
			'discounted_price'   => 170000,
			'discount_from_coin' => 0,
		];
		$lines = Rules::escrow_lines( [ $item, array_merge( $item, [ 'activity_type' => 'add_on_deal' ] ) ], 1500000 );
		$this->assertNull( $lines[0]['coins'] );
		$this->assertStringContainsString( '15.000 ₫', $lines[0]['note'] );
		$this->assertStringContainsString( 'order_income.coins', $lines[0]['note'] );
		$this->assertSame( [ 0, '' ], [ $lines[1]['coins'], $lines[1]['note'] ] );
		$this->assertSame( 17000000, $lines[0]['total'] );
		// Đơn không dùng Xu: ghi chú không nêu số tiền.
		$this->assertStringNotContainsString( '₫', Rules::escrow_lines( [ $item ], 0 )[0]['note'] );
	}

	public function test_return_lines_from_api_entry(): void {
		$lines = Rules::return_lines(
			[
				'item' => [
					[
						'name'          => 'Serum',
						'item_sku'      => 'SERUM',
						'variation_sku' => 'SERUM-30',
						'amount'        => 1,
						'item_price'    => 199000,
						'refund_amount' => '199000.00',
					],
					[
						'name'     => 'Kem',
						'item_sku' => 'KEM',
						'amount'   => 2,
					],
					'bad',
				],
			]
		);
		$this->assertCount( 2, $lines );
		$this->assertSame( 'SERUM-30', $lines[0]['sku'] );
		$this->assertSame( 19900000, $lines[0]['price'] );
		$this->assertSame( 19900000, $lines[0]['refund'] );
		$this->assertSame( 'KEM', $lines[1]['sku'] );
		$this->assertSame( 2, $lines[1]['qty'] );
		$this->assertNull( $lines[1]['refund'] );
		$this->assertSame( [], Rules::return_lines( [] ) );
	}

	public function test_return_scope(): void {
		$this->assertSame( Rules::SCOPE_FULL, Rules::return_scope( 3, 3 ) );
		$this->assertSame( Rules::SCOPE_PARTIAL, Rules::return_scope( 1, 3 ) );
		// Không có số lượng: so số tiền hoàn với giá trị hóa đơn.
		$this->assertSame( Rules::SCOPE_PARTIAL, Rules::return_scope( 0, 3, 100, 500 ) );
		$this->assertSame( Rules::SCOPE_FULL, Rules::return_scope( 0, 0, 500, 500 ) );
		// Không đủ dữ liệu: coi như trả toàn bộ để kế toán kiểm lại.
		$this->assertSame( Rules::SCOPE_FULL, Rules::return_scope( 0, 0 ) );
		$this->assertStringContainsString( 'điều chỉnh', Rules::scope_label( Rules::SCOPE_PARTIAL ) );
	}

	public function test_payment_label(): void {
		$this->assertSame( 'COD', Rules::payment_label( [ 'cod' => 1 ] ) );
		$this->assertSame( 'Cash on Delivery', Rules::payment_label( [ 'cod' => 1, 'payment_method' => 'Cash on Delivery' ] ) );
		$this->assertSame( 'ShopeePay', Rules::payment_label( [ 'cod' => 0, 'payment_method' => 'ShopeePay' ] ) );
	}
}
