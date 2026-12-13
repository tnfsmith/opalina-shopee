<?php
/**
 * Per-order income breakdown.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Tables;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Reports\Queries;

defined( 'ABSPATH' ) || exit;

final class FinanceTable extends BaseTable {

	public function get_columns() {
		return [
			'order_sn'            => 'Mã đơn',
			'create_time'         => 'Ngày đặt',
			'order_status'        => 'Trạng thái',
			'buyer_total_amount'  => 'Người mua trả',
			'order_selling_price' => 'Giá bán',
			'discounts'           => 'Shop giảm giá / voucher',
			'fees'                => 'Phí sàn',
			'shipping'            => 'Phí vận chuyển shop chịu',
			'refund'              => 'Hoàn tiền',
			'escrow_amount'       => 'Thực nhận',
		];
	}

	protected function get_sortable_columns() {
		return [
			'create_time'        => [ 'create_time', true ],
			'buyer_total_amount' => [ 'buyer_total', false ],
			'fees'               => [ 'fees', false ],
			'escrow_amount'      => [ 'escrow_amount', false ],
		];
	}

	protected function get_primary_column_name() {
		return 'order_sn';
	}

	public function prepare_items(): void {
		$args = $this->request_args();
		$this->set_result( $this->queries->finance( $args ), (int) $args['per_page'] );
	}

	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		echo '<div class="alignleft actions">';
		$this->select( 'status', Queries::ORDER_STATUSES, 'Mọi trạng thái' );
		submit_button( 'Lọc', '', 'filter_action', false );
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_order_sn( $item ): string {
		return $this->order_link( (string) $item['order_sn'] );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_create_time( $item ): string {
		return Html::date( $item['create_time'] );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_order_status( $item ): string {
		return Html::status( (string) $item['order_status'] );
	}

	/**
	 * @param array<string,mixed> $item        Row.
	 * @param string              $column_name Column.
	 */
	protected function column_default( $item, $column_name ) {
		if ( array_key_exists( $column_name, $item ) ) {
			return Html::money( $item[ $column_name ], (string) $item['currency'] );
		}
		return '';
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_discounts( $item ): string {
		$sum = (int) $item['seller_discount'] + (int) $item['voucher_from_seller'];
		return Html::money( $sum, (string) $item['currency'] );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_shipping( $item ): string {
		return Html::money( $item['final_shipping_fee'], (string) $item['currency'] );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_refund( $item ): string {
		return null === $item['seller_return_refund'] || 0 === (int) $item['seller_return_refund'] ? '' : Html::money( $item['seller_return_refund'], (string) $item['currency'] );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_escrow_amount( $item ): string {
		$html = '<strong>' . Html::money( $item['escrow_amount'], (string) $item['currency'] ) . '</strong>';
		if ( null !== $item['escrow_amount_after_adjustment'] && (int) $item['escrow_amount_after_adjustment'] !== (int) $item['escrow_amount'] ) {
			$html .= '<br><small class="opl-muted">Sau điều chỉnh: ' . Html::money( $item['escrow_amount_after_adjustment'], (string) $item['currency'] ) . '</small>';
		}
		return $html;
	}
}
