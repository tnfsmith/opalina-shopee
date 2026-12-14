<?php
/**
 * get_return_list entry -> returns row.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Mapper;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class ReturnMapper {

	/**
	 * Trường của get_return_detail không lưu: thông tin liên hệ, địa chỉ lấy hàng, ảnh/video và lời nhắn của người
	 * mua. Số liệu (dòng hàng, refund_amount, activity, thương lượng, bồi thường) giữ nguyên nên không cần xóa theo
	 * thời hạn lưu thông tin người mua.
	 */
	const DETAIL_PRIVATE = [ 'user', 'return_pickup_address', 'virtual_contact_number', 'image', 'buyer_videos', 'text_reason' ];

	/**
	 * get_return_detail response -> JSON for returns.detail_raw, without the buyer's personal data.
	 *
	 * @param array<string,mixed> $detail Response.
	 */
	public static function detail( array $detail ): string {
		foreach ( self::DETAIL_PRIVATE as $key ) {
			unset( $detail[ $key ] );
		}
		return Field::json( $detail );
	}

	/**
	 * @param array<string,mixed> $r Return entry.
	 * @return array<string,int|string|null>
	 * @throws SyncException When the return number is invalid.
	 */
	public static function map( array $r, int $shop_id, int $now ): array {
		$sn = $r['return_sn'] ?? null;
		if ( is_int( $sn ) ) {
			$sn = (string) $sn;
		}
		if ( ! is_string( $sn ) || ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $sn ) ) {
			throw new SyncException( 'Mã yêu cầu trả hàng không hợp lệ.' );
		}
		$items = is_array( $r['item'] ?? null ) ? $r['item'] : [];
		$count = 0;
		foreach ( $items as $item ) {
			$count += is_array( $item ) ? (int) ( Field::int( $item['amount'] ?? 0 ) ?? 0 ) : 0;
		}
		$user = is_array( $r['user'] ?? null ) ? $r['user'] : [];
		return [
			'shop_id'                    => $shop_id,
			'return_sn'                  => $sn,
			'order_sn'                   => Field::str( $r['order_sn'] ?? '', 64 ),
			'status'                     => strtoupper( Field::str( $r['status'] ?? '', 40 ) ),
			'reason'                     => Field::str( $r['reason'] ?? '', 64 ),
			'text_reason'                => Field::str( $r['text_reason'] ?? '', 5000 ),
			'refund_amount'              => Field::money( $r['refund_amount'] ?? null ),
			'amount_before_discount'     => Field::money( $r['amount_before_discount'] ?? null ),
			'currency'                   => strtoupper( Field::str( $r['currency'] ?? '', 3 ) ),
			'create_time'                => Field::ts( $r['create_time'] ?? null ),
			'update_time'                => Field::ts( $r['update_time'] ?? null ),
			'due_date'                   => Field::ts( $r['due_date'] ?? null ),
			'needs_logistics'            => Field::bool( $r['needs_logistics'] ?? false ),
			'tracking_number'            => Field::str( $r['tracking_number'] ?? '', 100 ),
			'negotiation_status'         => Field::str( $r['negotiation_status'] ?? '', 40 ),
			'seller_proof_status'        => Field::str( $r['seller_proof_status'] ?? '', 40 ),
			'seller_compensation_status' => Field::str( $r['seller_compensation_status'] ?? '', 40 ),
			'return_refund_type'         => Field::str( $r['return_refund_type'] ?? '', 16 ),
			'return_solution'            => Field::int( $r['return_solution'] ?? null ),
			'buyer_username'             => Field::str( $user['username'] ?? '' ),
			'buyer_email'                => Field::str( $user['email'] ?? '' ),
			'item_count'                 => $count,
			'raw'                        => Field::json( $r ),
			'synced_at'                  => $now,
		];
	}
}
