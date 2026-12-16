<?php
/**
 * What both platforms have, how fresh it is, one button to update it. The technical parts (every job, history, escrow,
 * log) are folded below.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Ads\AdsProbe;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Catalog\Matcher;
use Opalina\ShopeeSync\Catalog\ShopeeCatalog;
use Opalina\ShopeeSync\Catalog\WooCatalog;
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

	const ADS_TONES = [
		'ok'    => 'Đọc được',
		'muted' => 'Không có',
		'warn'  => 'Lỗi tạm thời',
		'bad'   => 'Chưa có quyền',
	];

	/** Dữ liệu chủ shop quan tâm => tên, dữ liệu đi đâu, trang xem. */
	const FLOWS = [
		Scheduler::H_ORDERS   => [ 'Đơn hàng', 'Shopee → website', 'opl-shopee-orders' ],
		Scheduler::H_PRODUCTS => [ 'Sản phẩm, giá, tồn kho Shopee', 'Shopee → website', 'opl-shopee-products' ],
		Scheduler::H_RETURNS  => [ 'Trả hàng, hoàn tiền', 'Shopee → website', 'opl-shopee-returns' ],
		Scheduler::H_ESCROW   => [ 'Tiền Shopee thanh toán', 'Shopee → website', 'opl-shopee-finance' ],
		Scheduler::H_STOCK    => [ 'Tồn kho', 'Woo ⇄ Shopee', StockPage::SLUG ],
		Scheduler::H_CATALOG  => [ 'Tạo sản phẩm còn thiếu', 'Woo ⇄ Shopee', CatalogPage::SLUG ],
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

		$this->overview();
		$this->flows( '' === $blocker );
		$this->ads( '' === $blocker );
		echo '<h2>Phần kỹ thuật</h2><p class="opl-muted">Chỉ cần mở khi có lỗi hoặc cần tải lại dữ liệu cũ.</p>';
		$this->jobs();
		$this->backfills();
		$this->escrow_requeue();
		$this->coverage();
		$this->log();
		Html::page_end();
	}

	/** Both platforms side by side. */
	private function overview(): void {
		$shop = $this->plugin->connected_shop();
		if ( ! $shop ) {
			return;
		}
		$items    = ( new ShopeeCatalog() )->items( (int) $shop['shop_id'] );
		$products = ( new WooCatalog() )->products();
		$groups   = Matcher::counts( Matcher::rows( $items, $products ) );
		$link     = static function ( string $group, int $count ): string {
			return '<a href="' . esc_url( Html::url( CatalogPage::SLUG, [ 'group' => $group ] ) ) . '">' . Html::number( $count ) . '</a>';
		};
		echo '<div class="opl-kpis opl-kpis--six">';
		Html::kpi( 'Sản phẩm trên Shopee', Html::number( count( $items ) ), self::sku_count( $items ) );
		Html::kpi( 'Sản phẩm trên Woo', Html::number( count( $products ) ), self::sku_count( $products ) );
		Html::kpi( 'Khớp cả hai sàn', $link( Matcher::LINKED, $groups[ Matcher::LINKED ] ), 'Cùng SKU ở cả hai bên' );
		Html::kpi( 'Chỉ có trên Shopee', $link( Matcher::SHOPEE, $groups[ Matcher::SHOPEE ] ), 'Bấm số để kéo về website' );
		Html::kpi( 'Chỉ có trên Woo', $link( Matcher::WOO, $groups[ Matcher::WOO ] ), 'Bấm số để đưa lên Shopee' );
		Html::kpi( 'SKU chưa khớp hết', $link( Matcher::PARTIAL, $groups[ Matcher::PARTIAL ] ), 'Thiếu phân loại hoặc SKU lệch' );
		echo '</div>';
	}

	/**
	 * @param array<int,array<string,mixed>> $list Items or products.
	 */
	private static function sku_count( array $list ): string {
		$units = 0;
		$empty = 0;
		foreach ( $list as $row ) {
			$units += count( $row['units'] );
			$empty += Matcher::without_sku( $row );
		}
		return number_format_i18n( $units ) . ' phân loại' . ( $empty ? ', ' . number_format_i18n( $empty ) . ' chưa có SKU' : '' );
	}

	/**
	 * @param bool $can_run Sync is not blocked.
	 */
	private function flows( bool $can_run ): void {
		$scheduler = $this->plugin->scheduler();
		$stock_on  = (bool) $this->plugin->settings()->get( 'stock_sync' );
		echo '<div class="opl-card"><h2>Dữ liệu hai sàn</h2><p>Dữ liệu tự cập nhật ở nền. Muốn có số mới nhất ngay thì bấm nút này.</p>';
		Html::form_start( 'opl_shopee_sync_all', 'opl-flows__all' );
		submit_button( 'Cập nhật tất cả ngay', 'primary', '', false, $can_run ? [] : [ 'disabled' => 'disabled' ] );
		echo '</form><table class="widefat striped opl-flows"><thead><tr><th>Dữ liệu</th><th>Hướng</th><th>Cập nhật xong lúc</th><th>Tình trạng</th><th></th></tr></thead><tbody>';
		foreach ( self::FLOWS as $hook => $flow ) {
			$status = $scheduler->status( $hook );
			$off    = Scheduler::H_STOCK === $hook && ! $stock_on;
			echo '<tr><td><a href="' . esc_url( Html::url( $flow[2] ) ) . '"><strong>' . esc_html( $flow[0] ) . '</strong></a></td><td>' . esc_html( $flow[1] ) . '</td>';
			echo '<td>' . ( empty( $status['last_ok'] ) ? '—' : Html::date( $status['last_ok'], 'd/m H:i' ) ) . '</td><td>' . wp_kses_post( self::flow_state( $hook, $status, $off ) ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( Scheduler::H_CATALOG === $hook ) {
				echo '<a class="button button-small" href="' . esc_url( Html::url( $flow[2] ) ) . '">Mở trang</a>';
			} elseif ( $can_run && ! $off ) {
				Html::form_start( 'opl_shopee_run_job', 'opl-inline' );
				echo '<input type="hidden" name="job" value="' . esc_attr( (string) array_search( $hook, Scheduler::JOBS, true ) ) . '">';
				submit_button( 'Cập nhật ngay', 'small', '', false );
				echo '</form>';
			}
			echo '</td></tr>';
		}
		$errors = $this->plugin->logger()->count_since( time() - DAY_IN_SECONDS );
		echo '</tbody></table><p>' . ( $errors ? '<a class="opl-bad" href="' . esc_url( Html::url( self::SLUG, [ 'level' => 'error' ] ) ) . '#opl-log">' . (int) $errors . ' lỗi trong 24 giờ qua</a>' : '<span class="opl-muted">Không có lỗi trong 24 giờ qua.</span>' ) . '</p></div>';
	}

	/**
	 * Which ads data this app may read. The ads pages themselves come later.
	 *
	 * @param bool $can_run Sync is not blocked.
	 */
	private function ads( bool $can_run ): void {
		$last = get_option( AdsProbe::OPTION, [] );
		$rows = is_array( $last ) && is_array( $last['rows'] ?? null ) ? $last['rows'] : [];
		echo '<div class="opl-card" id="opl-ads"><h2>Quảng cáo Shopee ' . wp_kses_post( Html::badge( 'Đang chuẩn bị', 'muted' ) ) . '</h2><p>Bước đầu của phần quản lý quảng cáo: kiểm tra app có được đọc số liệu Dịch vụ Hiển thị hay không. <strong>Chỉ đọc</strong>, không sửa chiến dịch và không tiêu tiền.</p>';
		if ( $rows ) {
			echo '<table class="widefat striped"><tbody>';
			foreach ( $rows as $row ) {
				echo '<tr><td>' . wp_kses_post( Html::badge( self::ADS_TONES[ $row['tone'] ] ?? '', (string) $row['tone'] ) ) . '</td><th scope="row">' . esc_html( $row['label'] ) . '</th><td>' . esc_html( $row['text'] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		Html::form_start( 'opl_shopee_ads_probe', 'opl-inline' );
		submit_button( $rows ? 'Kiểm tra lại' : 'Kiểm tra quyền quảng cáo', 'secondary', '', false, $can_run ? [] : [ 'disabled' => 'disabled' ] );
		echo '</form>';
		if ( $rows ) {
			echo ' <span class="opl-muted">Kiểm tra lúc ' . Html::date( (int) $last['at'] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $status Scheduler::status().
	 * @param bool                $off    The owner switched it off.
	 * @return string HTML.
	 */
	private static function flow_state( string $hook, array $status, bool $off ): string {
		if ( $off ) {
			return Html::badge( 'Đang tắt', 'muted' ) . ' <a href="' . esc_url( Html::url( StockPage::SLUG ) ) . '">Bật ở trang Tồn kho</a>';
		}
		switch ( $status['status'] ?? '' ) {
			case '':
				return Scheduler::H_CATALOG === $hook ? Html::badge( 'Chưa dùng', 'muted' ) : Html::badge( 'Chưa chạy', 'muted' );
			case 'error':
				return Html::badge( 'Lỗi', 'bad' ) . ' ' . esc_html( (string) $status['message'] );
			case 'partial':
				return Html::badge( 'Đang cập nhật tiếp', 'info' );
			case 'skipped':
				return Html::badge( 'Tạm dừng', 'warn' ) . ' ' . esc_html( (string) $status['message'] );
			case 'busy':
				return Html::badge( 'Đang chạy', 'info' );
		}
		$every = isset( Scheduler::RECURRING[ $hook ] ) ? Scheduler::RECURRING[ $hook ] : 0;
		if ( $every && ( $status['last_ok'] ?? 0 ) < time() - 6 * HOUR_IN_SECONDS ) {
			return Html::badge( 'Chậm', 'warn' ) . ' Hơn 6 giờ chưa cập nhật. Tác vụ nền của WordPress (WP-Cron) có thể đang bị tắt.';
		}
		return Html::badge( 'Bình thường', 'ok' );
	}

	/** Opening of a folded card. */
	private static function fold( string $title, bool $open = false, string $id = '' ): void {
		echo '<details class="opl-card"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . ( $open ? ' open' : '' ) . '><summary><strong>' . esc_html( $title ) . '</strong></summary>';
	}

	private function jobs(): void {
		$scheduler = $this->plugin->scheduler();
		self::fold( 'Từng tác vụ nền' );
		echo '<table class="widefat striped"><thead><tr><th>Tác vụ</th><th>Chu kỳ</th><th>Lần chạy gần nhất</th><th>Kết quả</th><th>Lần tới</th><th></th></tr></thead><tbody>';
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
		echo '</tbody></table><p class="opl-muted">"Chạy ngay" chạy tối đa khoảng 20 giây trong trình duyệt; phần còn lại tự chạy nền qua Action Scheduler (WooCommerce → Trạng thái → Tác vụ đã lên lịch, nhóm <code>opalina-shopee</code>).</p></details>';
	}

	private function backfills(): void {
		$shop = $this->plugin->connected_shop();
		if ( ! $shop ) {
			return;
		}
		self::fold( 'Tải dữ liệu lịch sử' );
		echo '<p class="opl-muted">Plugin quét ngược từng khoảng 15 ngày (giới hạn của Shopee) cho tới khi Shopee không còn trả dữ liệu.</p><table class="widefat striped"><tbody>';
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
		echo '</tbody></table></details>';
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
		self::fold( 'Lấy lại số liệu thanh toán (escrow) và chi tiết trả hàng' );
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
		echo '</form></details>';
	}

	private function coverage(): void {
		$c         = $this->queries()->coverage();
		$last_push = get_option( PushController::LAST_PUSH_OPTION );
		self::fold( 'Dữ liệu đã có' );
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
		echo '</details>';
	}

	private function log(): void {
		$level = isset( $_GET['level'] ) ? sanitize_key( wp_unslash( $_GET['level'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$level = in_array( $level, [ 'info', 'warning', 'error' ], true ) ? $level : '';
		$rows  = $this->plugin->logger()->recent( 200, $level );
		self::fold( 'Nhật ký', '' !== $level, 'opl-log' );
		echo '<p>';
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
		echo '</form></details>';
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
