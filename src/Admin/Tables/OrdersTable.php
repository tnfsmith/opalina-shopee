<?php
/**
 * Orders list.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Tables;

use Opalina\ShopeeSync\Admin\Actions;
use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Db\WaybillRepository;
use Opalina\ShopeeSync\Reports\Queries;

defined( 'ABSPATH' ) || exit;

final class OrdersTable extends BaseTable {

	/** @var int|null Shop whose shipping labels are shown; null = column hidden. */
	private $waybill_shop;

	/** @var array<string,array{status:string,error:string,tries:int,bytes:int,fetched_at:int,expires_at:int}> */
	private $waybills = [];

	/** Show the "Phiếu in" column (labels kept for this shop). Only for people who may see buyers. */
	public function with_waybills( int $shop_id ): void {
		$this->waybill_shop = Caps::can_view_buyer() ? $shop_id : null;
	}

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
		if ( null !== $this->waybill_shop ) {
			$columns['waybill'] = 'Phiếu in';
		}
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
		if ( null !== $this->waybill_shop ) {
			$this->waybills = ( new WaybillRepository() )->states( $this->waybill_shop, array_column( (array) $this->items, 'order_sn' ) );
		}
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

	/**
	 * @param array<string,mixed> $item Row.
	 */
	protected function column_waybill( $item ): string {
		$sn    = (string) $item['order_sn'];
		$state = $this->waybills[ $sn ] ?? null;
		if ( null === $state ) {
			$fresh = (int) $item['create_time'] >= time() - WaybillRepository::DAYS * DAY_IN_SECONDS;
			return $fresh && in_array( (string) $item['order_status'], WaybillRepository::PRINTABLE, true ) ? '<span class="opl-muted">Đang chờ lấy</span>' : '';
		}
		if ( WaybillRepository::READY === $state['status'] ) {
			if ( $state['expires_at'] <= time() ) {
				return '<span class="opl-muted">Đã xóa sau ' . (int) WaybillRepository::DAYS . ' ngày</span>';
			}
			return '<a class="button button-small" href="' . esc_url( Actions::waybill_url( $sn ) ) . '">Tải PDF</a><br><small class="opl-muted">Giữ đến ' . esc_html( wp_date( 'd/m/Y', $state['expires_at'] ) ) . '</small>';
		}
		[ $label, $tone ] = WaybillRepository::STATUSES[ $state['status'] ] ?? [ $state['status'], 'muted' ];
		$html             = Html::badge( $label, $tone );
		if ( WaybillRepository::ERROR === $state['status'] && '' !== $state['error'] ) {
			$html .= '<br><small class="opl-muted">' . esc_html( $state['error'] ) . '</small>';
		}
		return $html;
	}
}
