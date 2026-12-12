<?php
namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Auth\TokenManager;
use Opalina\ShopeeSync\Mapper\EscrowMapper;
use Opalina\ShopeeSync\Mapper\ItemMapper;
use Opalina\ShopeeSync\Mapper\OrderMapper;
use Opalina\ShopeeSync\Mapper\ReturnMapper;
use Opalina\ShopeeSync\Support\SyncException;
use PHPUnit\Framework\TestCase;

final class MapperTest extends TestCase {

	public function test_order_mapping(): void {
		$result = OrderMapper::map(
			[
				'order_sn'          => '240101ABCDEF12',
				'order_status'      => 'completed',
				'currency'          => 'VND',
				'total_amount'      => 259000,
				'cod'               => true,
				'create_time'       => 1704067200,
				'update_time'       => 1704153600,
				'buyer_username'    => 'khach123',
				'recipient_address' => [
					'name'         => 'N****n',
					'phone'        => '******89',
					'city'         => 'Quận 1',
					'state'        => 'TP. Hồ Chí Minh',
					'full_address' => '***, Quận 1, TP. Hồ Chí Minh',
				],
				'item_list'         => [
					[
						'item_id'                  => 111,
						'model_id'                 => 0,
						'item_name'                => 'Nến thơm',
						'item_sku'                 => 'NEN',
						'model_sku'                => '',
						'model_quantity_purchased' => 2,
						'model_original_price'     => 150000,
						'model_discounted_price'   => 129500,
					],
					[
						'item_id'                  => 222,
						'model_id'                 => 333,
						'item_name'                => 'Tinh dầu',
						'item_sku'                 => 'TD',
						'model_sku'                => 'TD-50',
						'model_quantity_purchased' => 1,
					],
				],
			],
			9,
			1700000000
		);
		$order = $result['order'];
		$this->assertSame( 'COMPLETED', $order['order_status'] );
		$this->assertSame( 25900000, $order['total_amount'] );
		$this->assertSame( 1, $order['cod'] );
		$this->assertSame( 3, $order['item_count'] );
		$this->assertSame( 'N****n', $order['recipient_name'] );
		$this->assertCount( 2, $result['items'] );
		$this->assertSame( 'NEN', $result['items'][0]['sku'] );
		$this->assertSame( 'TD-50', $result['items'][1]['sku'] );
		$this->assertSame( 12950000, $result['items'][0]['discounted_price'] );
		$this->assertSame( 1, $result['items'][1]['line_no'] );
	}

	public function test_order_without_valid_sn_is_rejected(): void {
		$this->expectException( SyncException::class );
		OrderMapper::map(
			[
				'order_sn'    => "x' OR 1=1",
				'create_time' => 1,
			],
			1,
			1
		);
	}

	public function test_item_with_models(): void {
		$result = ItemMapper::map(
			[
				'item_id'     => 777,
				'item_name'   => 'Áo',
				'item_sku'    => 'AO',
				'item_status' => 'NORMAL',
				'has_model'   => true,
				'image'       => [ 'image_url_list' => [ 'https://cf.shopee.vn/file/a' ] ],
			],
			[
				'item_id'     => 777,
				'sale'        => 12,
				'rating_star' => 4.856,
			],
			[
				'tier_variation' => [
					[ 'option_list' => [ [ 'option' => 'Đỏ' ], [ 'option' => 'Xanh' ] ] ],
					[ 'option_list' => [ [ 'option' => 'M' ], [ 'option' => 'L' ] ] ],
				],
				'model'          => [
					[
						'model_id'      => 1,
						'model_sku'     => 'AO-DO-L',
						'tier_index'    => [ 0, 1 ],
						'price_info'    => [
							[
								'currency'       => 'VND',
								'current_price'  => 99000,
								'original_price' => 120000,
							],
						],
						'stock_info_v2' => [ 'summary_info' => [ 'total_available_stock' => 5 ] ],
					],
					[
						'model_id'      => 2,
						'model_sku'     => '',
						'tier_index'    => [ 1, 0 ],
						'price_info'    => [
							[
								'currency'      => 'VND',
								'current_price' => 89000,
							],
						],
						'stock_info_v2' => [ 'summary_info' => [ 'total_available_stock' => 3 ] ],
					],
				],
			],
			9,
			1700000000
		);
		$item = $result['item'];
		$this->assertSame( 8900000, $item['price_min'] );
		$this->assertSame( 9900000, $item['price_max'] );
		$this->assertSame( 8, $item['stock_total'] );
		$this->assertSame( '4.86', $item['rating_star'] );
		$this->assertSame( 'https://cf.shopee.vn/file/a', $item['image_url'] );
		$this->assertSame( 'Đỏ, L', $result['models'][0]['model_name'] );
		$this->assertSame( 'Xanh, M', $result['models'][1]['model_name'] );
		$this->assertSame( 'AO', $result['models'][1]['sku'] );
	}

	public function test_item_without_models_gets_one_row(): void {
		$result = ItemMapper::map(
			[
				'item_id'    => 5,
				'item_sku'   => 'X',
				'price_info' => [
					[
						'currency'      => 'VND',
						'current_price' => 1000,
					],
				],
			],
			null,
			null,
			1,
			1
		);
		$this->assertCount( 1, $result['models'] );
		$this->assertSame( 0, $result['models'][0]['model_id'] );
		$this->assertSame( 'X', $result['models'][0]['sku'] );
		$this->assertNull( $result['item']['sale'] );
	}

	public function test_escrow_mapping(): void {
		$row = EscrowMapper::map(
			[
				'order_sn'     => '240101ABCDEF12',
				'buyer_user_name' => 'khach123',
				'order_income' => [
					'escrow_amount'      => 210500,
					'buyer_total_amount' => 259000,
					'commission_fee'     => 10360,
					'service_fee'        => 15540,
				],
			],
			9,
			1
		);
		$this->assertSame( 21050000, $row['escrow_amount'] );
		$this->assertSame( 1036000, $row['commission_fee'] );
		$this->assertNull( $row['campaign_fee'] );
	}

	public function test_return_mapping(): void {
		$row = ReturnMapper::map(
			[
				'return_sn'     => 2401010001,
				'order_sn'      => '240101ABCDEF12',
				'status'        => 'requested',
				'refund_amount' => 129500,
				'item'          => [
					[ 'amount' => 1 ],
					[ 'amount' => 2 ],
				],
				'user'          => [ 'username' => 'khach123' ],
			],
			9,
			1
		);
		$this->assertSame( '2401010001', $row['return_sn'] );
		$this->assertSame( 'REQUESTED', $row['status'] );
		$this->assertSame( 3, $row['item_count'] );
		$this->assertSame( 'khach123', $row['buyer_username'] );
	}

	public function test_token_parsing(): void {
		$tokens = TokenManager::parse_tokens(
			[
				'access_token'  => 'a',
				'refresh_token' => 'r',
				'expire_in'     => 14400,
				'shop_id_list'  => [ 9 ],
			],
			9
		);
		$this->assertSame( 'a', $tokens['access_token'] );
		$this->assertGreaterThan( time(), $tokens['expires_at'] );

		$this->expectException( SyncException::class );
		TokenManager::parse_tokens(
			[
				'access_token'  => 'a',
				'refresh_token' => 'r',
				'expire_in'     => 14400,
				'shop_id'       => 10,
			],
			9
		);
	}
}
