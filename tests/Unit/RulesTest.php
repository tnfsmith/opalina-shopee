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

	public function test_combo_discount_and_voucher_codes(): void {
		// Dòng combo: selling_price (sau khuyến mãi sản phẩm, trước combo) − discounted_price (sau combo).
		$this->assertSame( 3000000, Rules::combo_discount( true, 20000000, 17000000 ) );
		$this->assertSame( 0, Rules::combo_discount( true, 17000000, 17000000 ) );
		$this->assertNull( Rules::combo_discount( true, null, 17000000 ) );
		// Dòng thường: không có combo.
		$this->assertSame( 0, Rules::combo_discount( false, null, 17000000 ) );
		$this->assertNull( Rules::combo_discount( false, null, null ) );

		$this->assertSame( 'SHOPTEST1, SHOPTEST2, 12345', Rules::voucher_codes( [ ' SHOPTEST1 ', 'SHOPTEST2', 'SHOPTEST1', '', 12345, [ 'x' ] ] ) );
		$this->assertSame( 'SHOPTEST1', Rules::voucher_codes( 'SHOPTEST1' ) );
		$this->assertSame( '', Rules::voucher_codes( null ) );

		$item  = [
			'item_id'            => 5,
			'model_id'           => 6,
			'item_name'          => 'Son',
			'item_sku'           => 'SON',
			'model_name'         => 'Đỏ',
			'model_sku'          => 'SON-DO',
			'activity_type'      => 'bundle_deal',
			'quantity_purchased' => 2,
			'original_price'     => 400000,
			'selling_price'      => 360000,
			'discounted_price'   => 300000,
		];
		$lines = Rules::escrow_lines( [ $item, array_diff_key( $item, [ 'selling_price' => 1 ] ) ] );
		$this->assertSame( [ 5, 6, 6000000, 'bundle_deal' ], [ $lines[0]['item_id'], $lines[0]['model_id'], $lines[0]['combo_seller'], $lines[0]['activity'] ] );
		$this->assertSame( 18000000, $lines[0]['selling_price'] );
		$this->assertNull( $lines[1]['combo_seller'] );
		$this->assertStringContainsString( Rules::COMBO_UNKNOWN_NOTE, $lines[1]['note'] );
		// get_order_detail: không biết phần combo của dòng combo, dòng thường là 0.
		$order = Rules::invoice_lines(
			[
				[
					'item_id'          => '7',
					'model_id'         => '0',
					'sku'              => 'KEM',
					'quantity'         => 1,
					'original_price'   => 15000000,
					'discounted_price' => 12000000,
					'promotion_type'   => 'bundle_deal',
				],
				[
					'sku'              => 'MASK',
					'quantity'         => 1,
					'original_price'   => 10000000,
					'discounted_price' => 9000000,
				],
			]
		);
		$this->assertSame( [ 7, null, null, Rules::BUNDLE_ORDER_NOTE ], [ $order[0]['item_id'], $order[0]['model_id'], $order[0]['combo_seller'], $order[0]['note'] ] );
		$this->assertSame( 0, $order[1]['combo_seller'] );
	}

	public function test_return_lines_take_the_invoice_line(): void {
		$invoice = Rules::escrow_lines(
			[
				[
					'item_id'                      => 11,
					'model_id'                     => 21,
					'item_name'                    => 'Serum',
					'item_sku'                     => 'SERUM',
					'model_name'                   => '30ml',
					'model_sku'                    => 'SERUM-30',
					'quantity_purchased'           => 2,
					'original_price'               => 500000,
					'selling_price'                => 400000,
					'discounted_price'             => 400000,
					'discount_from_voucher_seller' => 20000,
				],
				[
					'item_id'            => 12,
					'model_id'           => 0,
					'item_name'          => 'Kem',
					'item_sku'           => 'KEM',
					'activity_type'      => 'bundle_deal',
					'quantity_purchased' => 1,
					'original_price'     => 150000,
					'selling_price'      => 150000,
					'discounted_price'   => 120000,
				],
			]
		);
		$list    = [
			'item' => [
				[
					'item_id'       => 11,
					'model_id'      => 21,
					'name'          => 'Serum',
					'item_sku'      => 'SERUM',
					'variation_sku' => 'SERUM-30',
					'amount'        => 1,
					'item_price'    => 200000,
				],
				[
					'item_id'    => 12,
					'model_id'   => 0,
					'name'       => 'Kem',
					'item_sku'   => 'KEM',
					'amount'     => 1,
					'item_price' => 150000,
				],
			],
		];
		// get_return_list: lấy phân loại, giá ưu đãi, phần voucher và combo của Shop từ dòng hóa đơn.
		$lines = Rules::return_lines( $list, [], $invoice );
		$this->assertSame( [ '30ml', 20000000, 20000000, 1000000, 0, null, 'return_list', '' ], [ $lines[0]['model'], $lines[0]['price'], $lines[0]['total'], $lines[0]['voucher_seller'], $lines[0]['combo_seller'], $lines[0]['refund'], $lines[0]['source'], $lines[0]['note'] ] );
		$this->assertSame( [ 12000000, 3000000 ], [ $lines[1]['price'], $lines[1]['combo_seller'] ] );

		// get_return_detail: tiền hoàn theo dòng; dòng combo lấy ở activity[].
		$detail = [
			'item'     => [
				array_merge( $list['item'][0], [ 'refund_amount' => 190000 ] ),
				$list['item'][1],
			],
			'activity' => [
				[
					'activity_id'   => 99,
					'activity_type' => 'bundle_deal',
					'items'         => [
						[
							'item_id'       => 12,
							'variation_id'  => 0,
							'refund_amount' => 115000,
						],
					],
				],
			],
		];
		$lines  = Rules::return_lines( $list, $detail, $invoice );
		$this->assertSame( [ 19000000, 11500000, 'return_detail' ], [ $lines[0]['refund'], $lines[1]['refund'], $lines[1]['source'] ] );

		// Không khớp dòng hóa đơn nào: giá theo item_price, có ghi chú.
		$other = Rules::return_lines(
			[
				'item' => [
					[
						'item_sku'   => 'KHAC',
						'amount'     => 1,
						'item_price' => 50000,
					],
				],
			],
			[],
			$invoice
		);
		$this->assertSame( [ 5000000, Rules::RETURN_UNMATCHED_NOTE ], [ $other[0]['price'], $other[0]['note'] ] );
	}

	public function test_return_lines_keep_the_invoice_total_and_take_lines_shopee_merged(): void {
		// 100.000 đ cho 3 sản phẩm: giá đơn vị làm tròn, nhưng trả cả dòng thì tổng đúng bằng tổng của dòng hóa đơn.
		$invoice = Rules::escrow_lines(
			[
				[
					'item_id'            => 31,
					'model_id'           => 41,
					'item_name'          => 'Son',
					'quantity_purchased' => 3,
					'original_price'     => 100000,
					'selling_price'      => 100000,
					'discounted_price'   => 100000,
				],
			]
		);

		$returned = static function ( int $qty ): array {
			return [
				'item' => [
					[
						'item_id'  => 31,
						'model_id' => 41,
						'amount'   => $qty,
					],
				],
			];
		};

		$all = Rules::return_lines( $returned( 3 ), [], $invoice );
		$one = Rules::return_lines( $returned( 1 ), [], $invoice );
		$this->assertSame( [ 3333333, 10000000, 3333333, '' ], [ $all[0]['price'], $all[0]['total'], $one[0]['total'], $all[0]['note'] ] );

		// Cùng sản phẩm, cùng phân loại ở hai dòng hóa đơn (dòng combo và dòng thường), Shopee trả về một dòng: gộp hai dòng.
		$split = Rules::escrow_lines(
			[
				[
					'item_id'            => 31,
					'model_id'           => 41,
					'activity_type'      => 'bundle_deal',
					'quantity_purchased' => 1,
					'original_price'     => 150000,
					'selling_price'      => 150000,
					'discounted_price'   => 120000,
				],
				[
					'item_id'                      => 31,
					'model_id'                     => 41,
					'quantity_purchased'           => 1,
					'original_price'               => 150000,
					'selling_price'                => 150000,
					'discounted_price'             => 150000,
					'discount_from_voucher_seller' => 10000,
				],
			]
		);

		$both = Rules::return_lines( $returned( 2 ), [], $split );
		$this->assertSame(
			[ 2, 13500000, 27000000, 1000000, 3000000, '' ],
			[ $both[0]['qty'], $both[0]['price'], $both[0]['total'], $both[0]['voucher_seller'], $both[0]['combo_seller'], $both[0]['note'] ]
		);
		$more = Rules::return_lines( $returned( 3 ), [], $split );
		$this->assertSame( [ 27000000, Rules::RETURN_OVER_NOTE ], [ $more[0]['total'], $more[0]['note'] ] );

		// Chi tiết trả hàng không có dòng sản phẩm: số liệu vẫn từ get_return_list.
		$list = Rules::return_lines(
			$returned( 1 ),
			[
				'item'     => [],
				'activity' => [],
			],
			$invoice
		);
		$this->assertSame( 'return_list', $list[0]['source'] );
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
