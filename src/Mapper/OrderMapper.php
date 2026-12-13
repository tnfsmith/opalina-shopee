<?php
/**
 * get_order_detail payload -> orders / order_items rows.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Mapper;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class OrderMapper {

	/**
	 * @param array<string,mixed> $o Order from get_order_detail.
	 * @return array{order:array<string,int|string|null>,items:array<int,array<string,int|string|null>>}
	 * @throws SyncException When mandatory fields are invalid.
	 */
	public static function map( array $o, int $shop_id, int $now ): array {
		$sn = $o['order_sn'] ?? null;
		if ( ! is_string( $sn ) || ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $sn ) ) {
			throw new SyncException( 'Mã đơn Shopee không hợp lệ.' );
		}
		$create = Field::ts( $o['create_time'] ?? null );
		if ( null === $create ) {
			throw new SyncException( 'Đơn ' . $sn . ' thiếu thời gian tạo.' );
		}
		$address = is_array( $o['recipient_address'] ?? null ) ? $o['recipient_address'] : [];

		$items = [];
		$qty   = 0;
		$line  = 0;
		foreach ( (array) ( $o['item_list'] ?? [] ) as $it ) {
			if ( ! is_array( $it ) ) {
				continue;
			}
			$quantity  = (int) ( Field::int( $it['model_quantity_purchased'] ?? null ) ?? 0 );
			$qty      += $quantity;
			$item_sku  = Field::str( $it['item_sku'] ?? '' );
			$model_sku = Field::str( $it['model_sku'] ?? '' );
			$items[]   = [
				'shop_id'            => $shop_id,
				'order_sn'           => $sn,
				'line_no'            => $line++,
				'order_item_id'      => Field::id( $it['order_item_id'] ?? null ),
				'item_id'            => (int) ( Field::id( $it['item_id'] ?? null ) ?? 0 ),
				'model_id'           => (int) ( Field::id( $it['model_id'] ?? null ) ?? 0 ),
				'item_name'          => Field::str( $it['item_name'] ?? '', 2000 ),
				'item_sku'           => $item_sku,
				'model_name'         => Field::str( $it['model_name'] ?? '', 255 ),
				'model_sku'          => $model_sku,
				'sku'                => '' !== $model_sku ? $model_sku : $item_sku,
				'quantity'           => $quantity,
				'original_price'     => Field::money( $it['model_original_price'] ?? null ),
				'discounted_price'   => Field::money( $it['model_discounted_price'] ?? null ),
				'promotion_type'     => Field::str( $it['promotion_type'] ?? '', 64 ),
				'promotion_id'       => Field::id( $it['promotion_id'] ?? null ),
				'promotion_group_id' => Field::id( $it['promotion_group_id'] ?? null ),
				'is_add_on_deal'     => Field::bool( $it['add_on_deal'] ?? false ),
				'is_main_item'       => Field::bool( $it['main_item'] ?? false ),
				'add_on_deal_id'     => Field::id( $it['add_on_deal_id'] ?? null ),
				'image_url'          => Field::str( Field::dig( $it, [ 'image_info', 'image_url' ] ) ?? '', 1000 ),
			];
		}

		$order = [
			'shop_id'                   => $shop_id,
			'order_sn'                  => $sn,
			'order_status'              => strtoupper( Field::str( $o['order_status'] ?? '', 40 ) ),
			'region'                    => Field::str( $o['region'] ?? '', 8 ),
			'currency'                  => strtoupper( Field::str( $o['currency'] ?? '', 3 ) ),
			'total_amount'              => Field::money( $o['total_amount'] ?? null ),
			'cod'                       => Field::bool( $o['cod'] ?? false ),
			'payment_method'            => Field::str( $o['payment_method'] ?? '', 100 ),
			'shipping_carrier'          => Field::str( $o['shipping_carrier'] ?? '' ),
			'checkout_shipping_carrier' => Field::str( $o['checkout_shipping_carrier'] ?? '' ),
			'estimated_shipping_fee'    => Field::money( $o['estimated_shipping_fee'] ?? null ),
			'actual_shipping_fee'       => Field::money( $o['actual_shipping_fee'] ?? null ),
			'days_to_ship'              => Field::int( $o['days_to_ship'] ?? null ),
			'ship_by_date'              => Field::ts( $o['ship_by_date'] ?? null ),
			'create_time'               => $create,
			'update_time'               => Field::ts( $o['update_time'] ?? null ) ?? $create,
			'pay_time'                  => Field::ts( $o['pay_time'] ?? null ),
			'pickup_done_time'          => Field::ts( $o['pickup_done_time'] ?? null ),
			'cancel_by'                 => Field::str( $o['cancel_by'] ?? '', 32 ),
			'cancel_reason'             => Field::str( $o['cancel_reason'] ?? '', 255 ),
			'buyer_cancel_reason'       => Field::str( $o['buyer_cancel_reason'] ?? '', 255 ),
			'buyer_user_id'             => Field::id( $o['buyer_user_id'] ?? null ),
			'buyer_username'            => Field::str( $o['buyer_username'] ?? '' ),
			'recipient_name'            => Field::str( $address['name'] ?? '', 255 ),
			'recipient_phone'           => Field::str( $address['phone'] ?? '', 64 ),
			'recipient_town'            => Field::str( $address['town'] ?? '' ),
			'recipient_district'        => Field::str( $address['district'] ?? '' ),
			'recipient_city'            => Field::str( $address['city'] ?? '' ),
			'recipient_state'           => Field::str( $address['state'] ?? '' ),
			'recipient_region'          => Field::str( $address['region'] ?? '', 8 ),
			'recipient_zipcode'         => Field::str( $address['zipcode'] ?? '', 32 ),
			'recipient_full_address'    => Field::str( $address['full_address'] ?? '', 2000 ),
			'message_to_seller'         => Field::str( $o['message_to_seller'] ?? '', 5000 ),
			'note'                      => Field::str( $o['note'] ?? '', 5000 ),
			'fulfillment_flag'          => Field::str( $o['fulfillment_flag'] ?? '', 64 ),
			'item_count'                => $qty,
			'raw'                       => Field::json( $o ),
			'synced_at'                 => $now,
		];

		return [
			'order' => $order,
			'items' => $items,
		];
	}
}
