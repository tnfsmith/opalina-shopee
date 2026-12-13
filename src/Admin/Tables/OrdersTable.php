<?php
/**
 * Orders list.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Tables;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Reports\Queries;

defined( 'ABSPATH' ) || exit;

final class OrdersTable extends BaseTable {

	public function get_columns() {
		$columns = [
			'order_sn'      => 'Mã đơn',
			'create_time'   => 'Ngày đặt',
			'order_status'  => 'Trạng thái',
			'total_amount'  => 'Tổng tiền',
			'escrow_amount' => 'Thực nhận',
			'fees'          => 'Phí sàn',
			'item_count'    => 'SL',
		];
		if ( Caps::can_view_buyer() ) {
			$columns['buyer'] = 'Người mua / nhận';
		}
		$columns['shipping_carrier'] = 'Vận chuyển';
		$columns['payment_method']   = 'Thanh toán';
		return $columns;
	}

	protected function get_sortable_columns() {
		return [
			'create_time'   => [ 'create_time', true ],
			'order_status'  => [ 'order_status', false ],
			'total_amount'  => [ 'total_amount', false ],
			'escrow_amount' => [ 'escrow_amount', false ],
		];
	}

	protected function get_primary_column_name() {
		return 'order_sn';
	}

	public function prepare_items(): void {
		$args                 = $this->request_args();
		$args['search_buyer'] = Caps::can_view_buyer();
		$this->set_result( $this->queries->orders( $args ), (int) $args['per_page'] );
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
		$html = $this->order_link( (string) $item['order_sn'] );
		if ( ! empty( $item['cod'] ) ) {
			$html .= ' ' . Html::badge( 'COD', 'muted' );
		}
		return $html;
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
		$html = Html::status( (string) $item['order_status'] );
		if ( '' !== (string) $item['cancel_reason'] ) {
			$html .= '<br><small>' . esc_html( (string) $item['cancel_reason'] ) . '</small>';
		}
		return $html;
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_total_amount( $item ): string {
		return Html::money( $item['total_amount'], (string) $item['currency'] );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_escrow_amount( $item ): string {
		if ( empty( $item['income_id'] ) ) {
			return '<span class="opl-muted" title="Chưa có dữ liệu thanh toán từ Shopee">…</span>';
		}
		return Html::money( $item['escrow_amount'], (string) $item['currency'] );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_fees( $item ): string {
		return empty( $item['income_id'] ) ? '' : Html::money( $item['fees'], (string) $item['currency'] );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_buyer( $item ): string {
		if ( ! empty( $item['buyer_purged'] ) ) {
			return '<span class="opl-muted">Đã ẩn (hết hạn lưu)</span>';
		}
		$parts = array_filter(
			[
				(string) $item['buyer_username'],
				(string) $item['recipient_name'],
				(string) $item['recipient_phone'],
				trim( (string) $item['recipient_city'] . ', ' . (string) $item['recipient_state'], ', ' ),
			]
		);
		return esc_html( implode( ' · ', $parts ) );
	}
}
