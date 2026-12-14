<?php
/**
 * Sync status, history progress, manual runs and log.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Db\OrderRepository;
use Opalina\ShopeeSync\Db\ReturnRepository;
use Opalina\ShopeeSync\Push\PushController;
use Opalina\ShopeeSync\Support\Time;
use Opalina\ShopeeSync\Sync\PushQueue;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class SyncPage extends BasePage {

	const SLUG = 'opl-shopee-sync';

	const STATUS_TONES = [
		'ok'      => 'ok',
		'partial' => 'info',
		'error'   => 'bad',
		'skipped' => 'muted',
		'busy'    => 'warn',
	];

	const STATUS_LABELS = [
		'ok'      => 'Xong',
		'partial' => 'Đang chạy tiếp',
		'error'   => 'Lỗi',
		'skipped' => 'Bỏ qua',
		'busy'    => 'Đang bận',
	];

	public function render(): void {
		$this->guard( Caps::MANAGE );
		Html::page_start( 'Shopee – Đồng bộ' );

		$blocker = $this->plugin->sync_blocker();
		if ( '' !== $blocker ) {
			echo '<div class="notice notice-warning inline"><p><strong>Đồng bộ chưa chạy:</strong> ' . esc_html( $blocker ) . ' <a href="' . esc_url( Html::url( 'opl-shopee-settings' ) ) . '">Mở cài đặt</a></p></div>';
		}
		if ( ! Scheduler::available() ) {
			echo '<div class="notice notice-error inline"><p>Không tìm thấy Action Scheduler (đi kèm WooCommerce). Đồng bộ nền không thể chạy.</p></div>';
		}

		$this->jobs();
		$this->backfills();
		$this->escrow_requeue();
		$this->coverage();
		$this->log();
		Html::page_end();
	}

	private function jobs(): void {
		$scheduler = $this->plugin->scheduler();
		echo '<div class="opl-card"><h2>Tác vụ</h2><table class="widefat striped"><thead><tr><th>Tác vụ</th><th>Chu kỳ</th><th>Lần chạy gần nhất</th><th>Kết quả</th><th>Lần tới</th><th></th></tr></thead><tbody>';
		foreach ( Scheduler::JOBS as $job => $hook ) {
			$status = $scheduler->status( $hook );
			$next   = $scheduler->next_run( $hook );
			$every  = isset( Scheduler::RECURRING[ $hook ] ) ? self::minutes( $scheduler->interval( $hook ) ) : 'Khi cần';
			$result = '';
			if ( ! empty( $status['status'] ) ) {
				$result = Html::badge( self::STATUS_LABELS[ $status['status'] ] ?? (string) $status['status'], self::STATUS_TONES[ $status['status'] ] ?? '' );
				if ( ! empty( $status['message'] ) ) {
					$result .= '<br><small>' . esc_html( (string) $status['message'] ) . '</small>';
				}
				if ( ! empty( $status['fails'] ) ) {
					$result .= '<br><small class="opl-bad">Lỗi liên tiếp: ' . (int) $status['fails'] . '</small>';
				}
			}
			echo '<tr><td><strong>' . esc_html( Scheduler::LABELS[ $hook ] ) . '</strong></td><td>' . esc_html( $every ) . '</td>';
			echo '<td>' . ( empty( $status['last_run'] ) ? '—' : Html::date( $status['last_run'], 'd/m H:i:s' ) . ' <span class="opl-muted">(' . esc_html( (string) $status['duration'] ) . 's)</span>' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<td>' . wp_kses_post( $result ) . '</td><td>' . ( $next ? Html::date( $next, 'd/m H:i' ) : '—' ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			Html::form_start( 'opl_shopee_run_job', 'opl-inline' );
			echo '<input type="hidden" name="job" value="' . esc_attr( $job ) . '">';
			submit_button( 'Chạy ngay', 'small', '', false );
			echo '</form></td></tr>';
		}
		echo '</tbody></table><p class="opl-muted">"Chạy ngay" chạy tối đa khoảng 20 giây trong trình duyệt; phần còn lại tự chạy nền qua Action Scheduler (WooCommerce → Trạng thái → Tác vụ đã lên lịch, nhóm <code>opalina-shopee</code>).</p></div>';
	}

	private function backfills(): void {
		$shop = $this->plugin->connected_shop();
		if ( ! $shop ) {
			return;
		}
		echo '<div class="opl-card"><h2>Tải dữ liệu lịch sử</h2><p class="opl-muted">Plugin quét ngược từng khoảng 15 ngày (giới hạn của Shopee) cho tới khi Shopee không còn trả dữ liệu.</p><table class="widefat striped"><tbody>';
		foreach ( [
			'orders'  => [ 'orders_backfill', 'Đơn hàng', 'đơn' ],
			'returns' => [ 'returns_backfill', 'Trả hàng / hoàn tiền', 'yêu cầu' ],
		] as $what => $info ) {
			$s = $this->plugin->state()->get( $shop['env'], $shop['shop_id'], $info[0] );
			if ( ! $s ) {
				$text = 'Chưa bắt đầu.';
			} elseif ( ! empty( $s['done'] ) ) {
				$text = 'Hoàn tất lúc ' . Html::date( $s['finished_at'] ?? 0 ) . ' – ' . number_format_i18n( (int) ( $s['found'] ?? 0 ) ) . ' ' . $info[2] . '. ' . esc_html( (string) ( $s['stop_reason'] ?? '' ) );
			} else {
				$text = 'Đang chạy: đã quét tới ' . Html::date( $s['window_to'] ?? 0, 'd/m/Y' ) . ', ' . number_format_i18n( (int) ( $s['windows'] ?? 0 ) ) . ' khoảng, ' . number_format_i18n( (int) ( $s['found'] ?? 0 ) ) . ' ' . $info[2] . '.';
			}
			echo '<tr><th scope="row">' . esc_html( $info[1] ) . '</th><td>' . wp_kses_post( $text ) . '</td><td>';
			Html::form_start( 'opl_shopee_restart_backfill', 'opl-inline' );
			echo '<input type="hidden" name="what" value="' . esc_attr( $what ) . '">';
			submit_button( 'Quét lại từ đầu', 'small', '', false, [ 'onclick' => "return confirm('Quét lại toàn bộ lịch sử? Dữ liệu hiện có được giữ và cập nhật.');" ] );
			echo '</form></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private function escrow_requeue(): void {
		$shop = $this->plugin->connected_shop();
		if ( ! $shop ) {
			return;
		}
		$shop_id   = (int) $shop['shop_id'];
		$exhausted = ( new OrderRepository( $this->plugin->logger() ) )->escrow_exhausted( $shop_id );
		$details   = ( new ReturnRepository( $this->plugin->logger() ) )->detail_stats( $shop_id );
		$today     = new \DateTimeImmutable( 'now', Time::tz() );
		echo '<div class="opl-card"><h2>Lấy lại số liệu thanh toán (escrow) và chi tiết trả hàng</h2>';
		echo '<p>Dùng khi mở rộng sổ kế toán về những ngày cũ, hoặc khi Shopee từng không trả escrow hay chi tiết trả hàng. Đơn và yêu cầu trả hàng đặt hoặc có thay đổi trong khoảng ngày được xếp lại, với đủ lượt thử mới. Ngày chưa chốt sẽ chờ các đơn này (tối đa vài giờ nếu Shopee vẫn từ chối) rồi mới chốt theo giá escrow. Ngày đã chốt không thay đổi.</p>';
		Html::kv(
			[
				'Đơn hết lượt lấy escrow' => Html::number( $exhausted ) . ( $exhausted ? ' <span class="opl-muted">(sổ đã dùng giá get_order_detail cho các đơn này)</span>' : '' ),
				'Chi tiết trả hàng'       => Html::number( $details['synced'] ) . ' / ' . Html::number( $details['total'] ) . ' yêu cầu đã lấy' . ( $details['pending'] ? ', ' . Html::number( $details['pending'] ) . ' đang chờ' : '' ) . ( $details['exhausted'] ? ', <span class="opl-bad">' . Html::number( $details['exhausted'] ) . ' hết lượt thử</span>' : '' ),
			]
		);
		Html::form_start( 'opl_shopee_requeue_escrow', 'opl-actions' );
		echo '<label>Từ <input type="date" name="from" value="' . esc_attr( $today->format( 'Y-m-01' ) ) . '" required></label> ';
		echo '<label>đến <input type="date" name="to" value="' . esc_attr( $today->format( 'Y-m-d' ) ) . '" required></label> ';
		echo '<label><input type="checkbox" name="all" value="1"> Lấy lại cả phần đã có</label> ';
		submit_button( 'Xếp lại và lấy lại', 'secondary', '', false );
		echo '</form></div>';
	}

	private function coverage(): void {
		$c         = $this->queries()->coverage();
		$last_push = get_option( PushController::LAST_PUSH_OPTION );
		echo '<div class="opl-card"><h2>Dữ liệu đã có</h2>';
		Html::kv(
			[
				'Đơn hàng'                  => Html::number( $c['orders'] ) . ' <span class="opl-muted">(' . Html::date( $c['oldest_order'], 'd/m/Y' ) . ' → ' . Html::date( $c['newest_order'], 'd/m/Y' ) . ')</span>',
				'Dòng sản phẩm trong đơn'   => Html::number( $c['order_items'] ),
				'Đơn có số liệu thanh toán' => Html::number( $c['order_income'] ) . ( $c['escrow_pending'] ? ' <span class="opl-muted">(' . (int) $c['escrow_pending'] . ' đơn đang chờ lấy)</span>' : '' ),
				'Sản phẩm / phân loại'      => Html::number( $c['items'] ) . ' / ' . Html::number( $c['models'] ),
				'Yêu cầu trả hàng'          => Html::number( $c['returns'] ),
				'Push URL (Shopee Console)' => '<code>' . esc_html( PushController::url() ) . '</code>',
				'Push gần nhất'             => is_array( $last_push ) ? Html::date( $last_push['time'] ?? 0, 'd/m/Y H:i:s' ) . ' (mã ' . (int) ( $last_push['code'] ?? 0 ) . ')' : 'Chưa nhận',
				'Hàng đợi push'             => Html::number( PushQueue::size() ),
			]
		);
		echo '</div>';
	}

	private function log(): void {
		$level = isset( $_GET['level'] ) ? sanitize_key( wp_unslash( $_GET['level'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$level = in_array( $level, [ 'info', 'warning', 'error' ], true ) ? $level : '';
		$rows  = $this->plugin->logger()->recent( 200, $level );
		echo '<div class="opl-card"><h2>Nhật ký</h2><p>';
		foreach ( [
			''        => 'Tất cả',
			'error'   => 'Lỗi',
			'warning' => 'Cảnh báo',
			'info'    => 'Thông tin',
		] as $value => $label ) {
			$url = Html::url( self::SLUG, '' === $value ? [] : [ 'level' => $value ] );
			echo '<a href="' . esc_url( $url ) . '"' . ( $value === $level ? ' class="current"' : '' ) . '>' . esc_html( $label ) . '</a> | ';
		}
		echo '</p><table class="widefat striped opl-log"><thead><tr><th>Thời gian</th><th>Mức</th><th>Nhóm</th><th>Nội dung</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="4">Chưa có nhật ký.</td></tr>';
		}
		foreach ( $rows as $row ) {
			$tone = 'error' === $row['level'] ? 'bad' : ( 'warning' === $row['level'] ? 'warn' : 'muted' );
			echo '<tr><td>' . Html::date( $row['created_at'], 'd/m/Y H:i:s' ) . '</td><td>' . Html::badge( (string) $row['level'], $tone ) . '</td><td>' . esc_html( (string) $row['channel'] ) . '</td><td>' . esc_html( (string) $row['message'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( ! empty( $row['context'] ) && '[]' !== $row['context'] ) {
				echo '<details><summary>Chi tiết</summary><pre>' . esc_html( (string) $row['context'] ) . '</pre></details>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		Html::form_start( 'opl_shopee_clear_log' );
		submit_button( 'Xóa nhật ký', 'delete small', '', false, [ 'onclick' => "return confirm('Xóa toàn bộ nhật ký?');" ] );
		echo '</form></div>';
	}

	private static function minutes( int $minutes ): string {
		if ( $minutes >= 1440 && 0 === $minutes % 1440 ) {
			return ( $minutes / 1440 ) . ' ngày';
		}
		if ( $minutes >= 60 && 0 === $minutes % 60 ) {
			return ( $minutes / 60 ) . ' giờ';
		}
		return $minutes . ' phút';
	}
}
