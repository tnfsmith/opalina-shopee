<?php
/**
 * Returns / refunds list.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Tables;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Reports\Queries;

defined( 'ABSPATH' ) || exit;

final class ReturnsTable extends BaseTable {

	public function get_columns() {
		$columns = [
			'return_sn'     => 'Mã yêu cầu',
			'order_sn'      => 'Mã đơn',
			'create_time'   => 'Ngày tạo',
			'status'        => 'Trạng thái',
			'reason'        => 'Lý do',
			'refund_amount' => 'Hoàn tiền',
			'item_count'    => 'SL',
			'due_date'      => 'Hạn xử lý',
		];
		if ( Caps::can_view_buyer() ) {
			$columns['buyer_username'] = 'Người mua';
		}
		$columns['tracking_number'] = 'Mã vận đơn trả';
		return $columns;
	}

	protected function get_sortable_columns() {
		return [
			'create_time'   => [ 'create_time', true ],
			'refund_amount' => [ 'refund_amount', false ],
			'due_date'      => [ 'due_date', false ],
		];
	}

	protected function get_primary_column_name() {
		return 'return_sn';
	}

	public function prepare_items(): void {
		$args                 = $this->request_args();
		$args['search_buyer'] = Caps::can_view_buyer();
		$this->set_result( $this->queries->returns( $args ), (int) $args['per_page'] );
	}

	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		echo '<div class="alignleft actions">';
		$this->select( 'status', Queries::RETURN_STATUSES, 'Mọi trạng thái' );
		submit_button( 'Lọc', '', 'filter_action', false );
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_return_sn( $item ): string {
		return '<strong>' . esc_html( (string) $item['return_sn'] ) . '</strong>';
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_order_sn( $item ): string {
		return '' === (string) $item['order_sn'] ? '—' : $this->order_link( (string) $item['order_sn'] );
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
	protected function column_due_date( $item ): string {
		return Html::date( $item['due_date'] );
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_status( $item ): string {
		$status = (string) $item['status'];
		$tone   = in_array( $status, [ 'REQUESTED', 'PROCESSING', 'JUDGING', 'SELLER_DISPUTE' ], true ) ? 'warn' : ( 'ACCEPTED' === $status ? 'bad' : 'muted' );
		$html   = Html::badge( Queries::return_status_label( $status ), $tone );
		if ( '' !== (string) $item['negotiation_status'] ) {
			$html .= '<br><small class="opl-muted">' . esc_html( (string) $item['negotiation_status'] ) . '</small>';
		}
		return $html;
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_reason( $item ): string {
		$html = esc_html( (string) $item['reason'] );
		if ( '' !== (string) $item['text_reason'] ) {
			$html .= '<br><small>' . esc_html( wp_trim_words( (string) $item['text_reason'], 20 ) ) . '</small>';
		}
		return $html;
	}

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_refund_amount( $item ): string {
		return Html::money( $item['refund_amount'], (string) $item['currency'] );
	}
}
