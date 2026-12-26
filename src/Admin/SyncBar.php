<?php
/**
 * The line at the top of a page that says how fresh its Shopee data is, with a button that gets the newest data right
 * there, so the owner does not have to go to the "Đồng bộ" page first.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Admin\Pages\AdsPage;
use Opalina\ShopeeSync\Admin\Pages\CatalogPage;
use Opalina\ShopeeSync\Admin\Pages\FinancePage;
use Opalina\ShopeeSync\Admin\Pages\OrdersPage;
use Opalina\ShopeeSync\Admin\Pages\ProductsPage;
use Opalina\ShopeeSync\Admin\Pages\ReportsPage;
use Opalina\ShopeeSync\Admin\Pages\ReturnsPage;
use Opalina\ShopeeSync\Admin\Pages\SettingsPage;
use Opalina\ShopeeSync\Admin\Pages\StockPage;
use Opalina\ShopeeSync\Admin\Pages\SyncPage;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class SyncBar {

	/** Tên dữ liệu chủ shop đọc được, như ở trang Đồng bộ. */
	const NAMES = [
		Scheduler::H_ORDERS         => 'Đơn hàng',
		Scheduler::H_ESCROW         => 'Tiền Shopee thanh toán',
		Scheduler::H_PRODUCTS       => 'Sản phẩm, giá, tồn kho Shopee',
		Scheduler::H_PRODUCTS_FULL  => 'Danh sách sản phẩm Shopee',
		Scheduler::H_RETURNS        => 'Trả hàng, hoàn tiền',
		Scheduler::H_RETURN_DETAILS => 'Chi tiết trả hàng',
		Scheduler::H_STOCK          => 'Tồn kho Woo → Shopee',
		Scheduler::H_ADS            => 'Quảng cáo',
		Scheduler::H_WAYBILLS       => 'Phiếu in đơn hàng',
	];

	/** Trang => slug của trang và dữ liệu trang đó dùng, theo thứ tự cập nhật. */
	const PAGES = [
		'dashboard' => [ Admin::SLUG, [ Scheduler::H_ORDERS, Scheduler::H_ESCROW, Scheduler::H_RETURNS, Scheduler::H_PRODUCTS ] ],
		'reports'   => [ ReportsPage::SLUG, [ Scheduler::H_ORDERS, Scheduler::H_ESCROW ] ],
		'orders'    => [ OrdersPage::SLUG, [ Scheduler::H_ORDERS, Scheduler::H_WAYBILLS ] ],
		'products'  => [ ProductsPage::SLUG, [ Scheduler::H_PRODUCTS ] ],
		'catalog'   => [ CatalogPage::SLUG, [ Scheduler::H_PRODUCTS_FULL ] ],
		'stock'     => [ StockPage::SLUG, [ Scheduler::H_STOCK ] ],
		'ads'       => [ AdsPage::SLUG, [ Scheduler::H_ADS ] ],
		'finance'   => [ FinancePage::SLUG, [ Scheduler::H_ORDERS, Scheduler::H_ESCROW ] ],
		'returns'   => [ ReturnsPage::SLUG, [ Scheduler::H_RETURNS, Scheduler::H_RETURN_DETAILS ] ],
	];

	/** Dữ liệu chạy định kỳ chưa cập nhật quá chừng này (giây), hoặc quá hai chu kỳ nếu chu kỳ dài hơn, thì báo chậm. */
	const SLOW = 21600;

	/**
	 * @param string $bar Key of PAGES.
	 */
	public static function render( Plugin $plugin, string $bar ): void {
		if ( ! isset( self::PAGES[ $bar ] ) ) {
			return;
		}
		$scheduler = $plugin->scheduler();
		$now       = time();
		$items     = [];
		$runnable  = 0;
		foreach ( self::PAGES[ $bar ][1] as $hook ) {
			$off = self::off( $plugin, $hook );
			if ( ! $off ) {
				++$runnable;
			}
			$status  = $scheduler->status( $hook );
			$when    = empty( $status['last_ok'] ) ? 'chưa cập nhật lần nào' : 'cập nhật lúc ' . Html::date( $status['last_ok'], 'd/m H:i' ) . ' <span class="opl-muted">(' . esc_html( self::ago( (int) $status['last_ok'], $now ) ) . ')</span>';
			$items[] = '<span class="opl-syncbar__item"><strong>' . esc_html( self::NAMES[ $hook ] ) . '</strong> ' . ( $off ? self::off_note( $hook, $bar ) : $when . ' ' . self::state( $hook, $status, $now, self::every( $plugin, $hook ) ) ) . '</span>';
		}
		echo '<div class="opl-syncbar"><span class="opl-syncbar__title">Dữ liệu từ Shopee</span> ' . implode( ' ', $items ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- các phần đã escape.
		if ( Caps::can_manage() && $runnable ) {
			$blocker = $plugin->sync_blocker();
			if ( '' !== $blocker ) {
				echo ' <span class="opl-syncbar__item opl-muted">Chưa cập nhật được: ' . esc_html( $blocker ) . '</span>';
			} else {
				Html::form_start( 'opl_shopee_refresh', 'opl-syncbar__go' );
				echo '<input type="hidden" name="bar" value="' . esc_attr( $bar ) . '">';
				submit_button( 'Cập nhật ngay', 'secondary small', '', false, [ 'title' => 'Lấy dữ liệu mới nhất của trang này từ Shopee' ] );
				echo '</form>';
			}
		}
		if ( Caps::can_manage() ) {
			echo ' <a class="opl-syncbar__all" href="' . esc_url( Html::url( SyncPage::SLUG ) ) . '">Mọi dữ liệu đồng bộ</a>';
		}
		echo '</div>';
	}

	/** The owner switched this data off. */
	public static function off( Plugin $plugin, string $hook ): bool {
		return ( Scheduler::H_STOCK === $hook && ! $plugin->settings()->get( 'stock_sync' ) )
			|| ( Scheduler::H_ADS === $hook && ! $plugin->settings()->get( 'ads_sync' ) )
			|| ( Scheduler::H_WAYBILLS === $hook && ! $plugin->settings()->get( 'waybills' ) );
	}

	/**
	 * Where it is switched on, said on the page that shows it.
	 *
	 * @return string HTML.
	 */
	private static function off_note( string $hook, string $bar ): string {
		$badge = Html::badge( 'Đang tắt', 'muted' );
		if ( Scheduler::H_ADS === $hook ) {
			return $badge . ' <a href="' . esc_url( Html::url( AdsPage::SLUG, [ 'view' => 'setup' ] ) ) . '">Bật ở tab Thiết lập</a>';
		}
		if ( Scheduler::H_WAYBILLS === $hook ) {
			return $badge . ( Caps::can_manage() ? ' <a href="' . esc_url( SettingsPage::tab_url( SettingsPage::SYNC ) ) . '">Bật ở trang Cài đặt</a>' : '' );
		}
		return $badge . ( 'stock' === $bar ? ' Bật ở phần bên dưới.' : ' <a href="' . esc_url( Html::url( StockPage::SLUG ) ) . '">Bật ở trang Tồn kho</a>' );
	}

	/** Minutes between two runs of a recurring job, 0 for a job that only runs when needed. */
	public static function every( Plugin $plugin, string $hook ): int {
		return isset( Scheduler::RECURRING[ $hook ] ) ? $plugin->scheduler()->interval( $hook ) : 0;
	}

	/**
	 * How the last run went.
	 *
	 * @param array<string,mixed> $status Scheduler::status().
	 * @param int                 $every  self::every().
	 * @return string HTML.
	 */
	public static function state( string $hook, array $status, int $now, int $every ): string {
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
		$slow = self::slow( $every );
		if ( $slow && (int) ( $status['last_ok'] ?? 0 ) < $now - $slow ) {
			return Html::badge( 'Chậm', 'warn' ) . ' Hơn ' . (int) round( $slow / 3600 ) . ' giờ chưa cập nhật. Tác vụ nền của WordPress (WP-Cron) có thể đang bị tắt.';
		}
		return Html::badge( 'Bình thường', 'ok' );
	}

	/** Seconds without an update after which a job of this period is late; 0 = never late. */
	public static function slow( int $every ): int {
		return $every > 0 ? max( self::SLOW, 2 * $every * 60 ) : 0;
	}

	/** "12 phút trước". */
	public static function ago( int $then, int $now ): string {
		$seconds = max( 0, $now - $then );
		if ( $seconds < MINUTE_IN_SECONDS ) {
			return 'vừa xong';
		}
		if ( $seconds < HOUR_IN_SECONDS ) {
			return (int) floor( $seconds / MINUTE_IN_SECONDS ) . ' phút trước';
		}
		if ( $seconds < DAY_IN_SECONDS ) {
			return (int) floor( $seconds / HOUR_IN_SECONDS ) . ' giờ trước';
		}
		return (int) floor( $seconds / DAY_IN_SECONDS ) . ' ngày trước';
	}

	/**
	 * The page to go back to: the one the button was pressed on, with its tab and filters, when it is the page of the bar.
	 *
	 * @param string $bar     Key of PAGES.
	 * @param string $referer wp_get_referer().
	 */
	public static function back( string $bar, string $referer ): string {
		$slug  = self::PAGES[ $bar ][0];
		$query = (string) wp_parse_url( $referer, PHP_URL_QUERY );
		parse_str( $query, $args );
		if ( '' !== $referer && false !== strpos( $referer, 'admin.php' ) && isset( $args['page'] ) && $slug === $args['page'] ) {
			return $referer;
		}
		return Html::url( $slug );
	}
}
