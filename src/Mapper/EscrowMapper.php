<?php
/**
 * get_escrow_detail(_batch) -> order_income row.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Mapper;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class EscrowMapper {

	/** Các khoản tiền trong order_income được lưu thành cột riêng. */
	const MONEY_FIELDS = [
		'escrow_amount',
		'buyer_total_amount',
		'original_price',
		'order_original_price',
		'order_selling_price',
		'order_discounted_price',
		'seller_discount',
		'order_seller_discount',
		'shopee_discount',
		'original_shopee_discount',
		'voucher_from_seller',
		'voucher_from_shopee',
		'coins',
		'payment_promotion',
		'buyer_paid_shipping_fee',
		'buyer_transaction_fee',
		'estimated_shipping_fee',
		'final_shipping_fee',
		'actual_shipping_fee',
		'shopee_shipping_rebate',
		'shipping_fee_discount_from_3pl',
		'seller_shipping_discount',
		'reverse_shipping_fee',
		'final_return_to_seller_shipping_fee',
		'commission_fee',
		'service_fee',
		'seller_transaction_fee',
		'campaign_fee',
		'order_ams_commission_fee',
		'seller_coin_cash_back',
		'seller_return_refund',
		'drc_adjustable_refund',
		'seller_lost_compensation',
		'withholding_tax',
		'withholding_vat_tax',
		'withholding_pit_tax',
		'escrow_amount_after_adjustment',
	];

	/** Các khoản cộng lại thành "phí sàn" trong báo cáo. */
	const FEE_FIELDS = [
		'commission_fee',
		'service_fee',
		'seller_transaction_fee',
		'campaign_fee',
		'order_ams_commission_fee',
		'withholding_tax',
		'withholding_vat_tax',
		'withholding_pit_tax',
	];

	const LABELS = [
		'escrow_amount'                       => 'Tiền thực nhận (escrow)',
		'buyer_total_amount'                  => 'Người mua thanh toán',
		'original_price'                      => 'Giá gốc sản phẩm',
		'order_original_price'                => 'Giá gốc đơn hàng',
		'order_selling_price'                 => 'Giá bán',
		'order_discounted_price'              => 'Giá sau giảm',
		'seller_discount'                     => 'Giảm giá của shop',
		'order_seller_discount'               => 'Giảm giá shop (đơn)',
		'shopee_discount'                     => 'Giảm giá của Shopee',
		'original_shopee_discount'            => 'Trợ giá Shopee ban đầu',
		'voucher_from_seller'                 => 'Voucher của shop',
		'voucher_from_shopee'                 => 'Voucher của Shopee',
		'coins'                               => 'Xu Shopee',
		'payment_promotion'                   => 'Khuyến mãi thanh toán',
		'buyer_paid_shipping_fee'             => 'Phí vận chuyển người mua trả',
		'buyer_transaction_fee'               => 'Phí giao dịch người mua trả',
		'estimated_shipping_fee'              => 'Phí vận chuyển ước tính',
		'final_shipping_fee'                  => 'Phí vận chuyển shop chịu (cuối)',
		'actual_shipping_fee'                 => 'Phí vận chuyển thực tế',
		'shopee_shipping_rebate'              => 'Shopee trợ giá vận chuyển',
		'shipping_fee_discount_from_3pl'      => 'Giảm phí từ đơn vị vận chuyển',
		'seller_shipping_discount'            => 'Shop hỗ trợ phí vận chuyển',
		'reverse_shipping_fee'                => 'Phí vận chuyển trả hàng',
		'final_return_to_seller_shipping_fee' => 'Phí hoàn hàng về shop',
		'commission_fee'                      => 'Phí cố định (hoa hồng)',
		'service_fee'                         => 'Phí dịch vụ',
		'seller_transaction_fee'              => 'Phí thanh toán',
		'campaign_fee'                        => 'Phí chiến dịch',
		'order_ams_commission_fee'            => 'Hoa hồng tiếp thị liên kết',
		'seller_coin_cash_back'               => 'Xu hoàn của shop',
		'seller_return_refund'                => 'Hoàn tiền trả hàng',
		'drc_adjustable_refund'               => 'Hoàn tiền điều chỉnh',
		'seller_lost_compensation'            => 'Bồi thường thất lạc',
		'withholding_tax'                     => 'Thuế khấu trừ',
		'withholding_vat_tax'                 => 'Thuế GTGT khấu trừ',
		'withholding_pit_tax'                 => 'Thuế TNCN khấu trừ',
		'escrow_amount_after_adjustment'      => 'Thực nhận sau điều chỉnh',
	];

	/**
	 * @param array<string,mixed> $detail escrow_detail object (order_sn, order_income, ...).
	 * @return array<string,int|string|null>
	 * @throws SyncException When the payload is unusable.
	 */
	public static function map( array $detail, int $shop_id, int $now ): array {
		$sn = $detail['order_sn'] ?? null;
		if ( ! is_string( $sn ) || ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $sn ) ) {
			throw new SyncException( 'Escrow thiếu mã đơn hợp lệ.' );
		}
		$income = is_array( $detail['order_income'] ?? null ) ? $detail['order_income'] : null;
		if ( null === $income ) {
			throw new SyncException( 'Escrow của đơn ' . $sn . ' thiếu order_income.' );
		}
		$row = [
			'shop_id'  => $shop_id,
			'order_sn' => $sn,
		];
		foreach ( self::MONEY_FIELDS as $field ) {
			$row[ $field ] = Field::money( $income[ $field ] ?? null );
		}
		$returns                     = is_array( $detail['return_order_sn_list'] ?? null ) ? array_filter( $detail['return_order_sn_list'], 'is_string' ) : [];
		$row['buyer_payment_method'] = Field::str( $income['buyer_payment_method'] ?? '', 100 );
		$row['buyer_user_name']      = Field::str( $detail['buyer_user_name'] ?? '' );
		$row['return_order_sn_list'] = $returns ? implode( ',', $returns ) : '';
		$row['raw']                  = Field::json( $detail );
		$row['synced_at']            = $now;
		return $row;
	}
}
