<?php
/**
 * Orders list and order detail.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\SyncBar;
use Opalina\ShopeeSync\Admin\Tables\OrdersTable;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Mapper\EscrowMapper;
use Opalina\ShopeeSync\Reports\Queries;

defined( 'ABSPATH' ) || exit;

final class OrdersPage extends BasePage {

	const SLUG = 'opl-shopee-orders';

	public function render(): void {
		$this->guard();
		$order_sn = isset( $_GET['order_sn'] ) ? sanitize_text_field( wp_unslash( $_GET['order_sn'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $order_sn ) {
			$this->detail( $order_sn );
			return;
		}
		Html::page_start( 'Shopee – Đơn hàng' );
		if ( $this->empty_state() ) {
			Html::page_end();
			return;
		}
		SyncBar::render( $this->plugin, 'orders' );
		$range = Html::range();
		Html::date_filter( self::SLUG, $range );
		$table = new OrdersTable( $this->queries(), $range, self::SLUG, 'order', 'orders' );
		if ( $this->plugin->settings()->get( 'waybills' ) ) {
			$table->with_waybills( $this->plugin->report_shop_id() );
		}
		$table->prepare_items();
		echo '<form method="get">';
		$table->hidden_fields();
		$table->search_box( Caps::can_view_buyer() ? 'Tìm mã đơn / người mua / SĐT' : 'Tìm mã đơn', 'opl-order-search' );
		$table->display();
		echo '</form>';
		$this->export_links( $range, [ 'orders', 'order_items' ] );
		Html::page_end();
	}

	private function detail( string $order_sn ): void {
		$q     = $this->queries();
		$order = $q->order( $order_sn );
		Html::page_start( 'Đơn hàng ' . $order_sn );
		echo '<p><a href="' . esc_url( Html::url( self::SLUG ) ) . '">← Danh sách đơn hàng</a></p>';
		if ( ! $order ) {
			echo '<div class="notice notice-warning inline"><p>Không tìm thấy đơn này trong dữ liệu đã đồng bộ.</p></div>';
			Html::page_end();
			return;
		}
		$cur = (string) $order['currency'];

		echo '<div class="opl-grid">';
		echo '<div class="opl-card"><h2>Thông tin đơn</h2>';
		Html::kv(
			[
				'Trạng thái'             => Html::status( (string) $order['order_status'] ),
				'Ngày đặt'               => Html::date( $order['create_time'] ),
				'Thanh toán lúc'         => Html::date( $order['pay_time'] ),
				'Cập nhật'               => Html::date( $order['update_time'] ),
				'Hạn giao cho ĐVVC'      => Html::date( $order['ship_by_date'] ),
				'Lấy hàng xong'          => Html::date( $order['pickup_done_time'] ),
				'Tổng tiền'              => Html::money( $order['total_amount'], $cur ),
				'Phương thức thanh toán' => Html::text( $order['payment_method'] ) . ( ! empty( $order['cod'] ) ? ' ' . Html::badge( 'COD', 'muted' ) : '' ),
				'Đơn vị vận chuyển'      => Html::text( $order['shipping_carrier'] ),
				'Phí ship ước tính'      => Html::money( $order['estimated_shipping_fee'], $cur ),
				'Phí ship thực tế'       => Html::money( $order['actual_shipping_fee'], $cur ),
				'Hủy bởi / lý do'        => Html::text( trim( $order['cancel_by'] . ' ' . $order['cancel_reason'] . ' ' . $order['buyer_cancel_reason'] ) ),
				'Đồng bộ lúc'            => Html::date( $order['synced_at'] ),
			]
		);
		echo '</div>';

		if ( Caps::can_view_buyer() ) {
			echo '<div class="opl-card"><h2>Người mua &amp; người nhận</h2>';
			if ( ! empty( $order['buyer_purged'] ) ) {
				echo '<p class="opl-muted">Thông tin cá nhân của đơn này đã được xóa theo thời hạn lưu giữ.</p>';
			} else {
				Html::kv(
					[
						'Người mua (Shopee)' => Html::text( $order['buyer_username'] ) . ( $order['buyer_user_id'] ? ' <span class="opl-muted">#' . esc_html( (string) $order['buyer_user_id'] ) . '</span>' : '' ),
						'Người nhận'         => Html::text( $order['recipient_name'] ),
						'Điện thoại'         => Html::text( $order['recipient_phone'] ),
						'Địa chỉ'            => Html::text( $order['recipient_full_address'] ),
						'Khu vực'            => Html::text( implode( ', ', array_filter( [ $order['recipient_town'], $order['recipient_district'], $order['recipient_city'], $order['recipient_state'] ] ) ) ),
						'Lời nhắn'           => Html::text( $order['message_to_seller'] ),
						'Ghi chú của shop'   => Html::text( $order['note'] ),
					]
				);
				echo '<p class="opl-muted">Shopee che bớt một phần tên, số điện thoại và địa chỉ người nhận với ứng dụng bên ngoài.</p>';
			}
			echo '</div>';
		}
		echo '</div>';

		echo '<div class="opl-card"><h2>Sản phẩm</h2><table class="widefat striped"><thead><tr><th>Sản phẩm</th><th>SKU</th><th class="num">SL</th><th class="num">Giá gốc</th><th class="num">Giá bán</th><th>Khuyến mãi</th></tr></thead><tbody>';
		foreach ( $q->order_items( $order_sn ) as $item ) {
			echo '<tr><td>' . esc_html( (string) $item['item_name'] ) . ( '' !== (string) $item['model_name'] ? '<br><span class="opl-muted">' . esc_html( (string) $item['model_name'] ) . '</span>' : '' ) . '</td>';
			echo '<td>' . Html::text( $item['sku'] ) . '</td><td class="num">' . Html::number( $item['quantity'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<td class="num">' . Html::money( $item['original_price'], $cur ) . '</td><td class="num">' . Html::money( $item['discounted_price'], $cur ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::money() escapes.
			echo '<td>' . Html::text( $item['promotion_type'] ) . ( ! empty( $item['is_add_on_deal'] ) ? ' ' . Html::badge( 'Mua kèm', 'muted' ) : '' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table></div>';

		$income = $q->income( $order_sn );
		echo '<div class="opl-card"><h2>Doanh thu &amp; phí (escrow)</h2>';
		if ( ! $income ) {
			echo '<p class="opl-muted">Chưa có số liệu thanh toán. Shopee có số liệu sau khi đơn được thanh toán; plugin sẽ tự lấy.</p>';
		} else {
			$rows = [];
			foreach ( EscrowMapper::MONEY_FIELDS as $field ) {
				if ( null !== $income[ $field ] && 0 !== (int) $income[ $field ] ) {
					$rows[ EscrowMapper::LABELS[ $field ] ] = Html::money( $income[ $field ], $cur );
				}
			}
			$rows['Phương thức thanh toán'] = Html::text( $income['buyer_payment_method'] );
			$rows['Cập nhật lúc']           = Html::date( $income['synced_at'] );
			Html::kv( $rows );
		}
		echo '</div>';

		$returns = $q->order_returns( $order_sn );
		if ( $returns ) {
			echo '<div class="opl-card"><h2>Trả hàng / hoàn tiền</h2><table class="widefat striped"><thead><tr><th>Mã yêu cầu</th><th>Trạng thái</th><th>Lý do</th><th class="num">Hoàn tiền</th><th>Ngày tạo</th></tr></thead><tbody>';
			foreach ( $returns as $r ) {
				echo '<tr><td>' . esc_html( (string) $r['return_sn'] ) . '</td><td>' . esc_html( Queries::return_status_label( (string) $r['status'] ) ) . '</td><td>' . esc_html( (string) $r['reason'] ) . '</td><td class="num">' . Html::money( $r['refund_amount'], $cur ) . '</td><td>' . Html::date( $r['create_time'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</tbody></table></div>';
		}

		if ( Caps::can_manage() && Caps::can_view_buyer() && ! empty( $order['raw'] ) ) {
			$raw = json_decode( (string) $order['raw'], true );
			echo '<details class="opl-card"><summary>Dữ liệu gốc từ Shopee (JSON)</summary><pre class="opl-raw">' . esc_html( (string) wp_json_encode( $raw, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . '</pre></details>';
		}
		Html::page_end();
	}
}
