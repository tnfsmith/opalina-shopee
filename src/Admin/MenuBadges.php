<?php
/**
 * The small counts next to the Shopee Sync menu items, like WordPress shows waiting comments: what is new since the
 * user last opened that page, or what waits for a decision.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Admin\Pages\AdsPage;
use Opalina\ShopeeSync\Admin\Pages\CatalogPage;
use Opalina\ShopeeSync\Admin\Pages\StockPage;
use Opalina\ShopeeSync\Ads\AdviceRepository;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Catalog\Decor\MakeStore;
use Opalina\ShopeeSync\Catalog\Decor\StyleWatch;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Plugin;

defined( 'ABSPATH' ) || exit;

final class MenuBadges {

	/** User meta: trang => lúc người này mở trang đó lần cuối. */
	const SEEN = 'opl_shopee_seen';

	/** Đếm lại sau chừng này giây. */
	const TTL = 120;

	/** Trang nào đếm cái mới từ lần mở trước. */
	const SINCE = [ Admin::SLUG . '-orders', Admin::SLUG . '-returns', Admin::SLUG . '-sync' ];

	/** Thông báo nào thuộc trang nào. */
	const ALERTS = [
		'ads_balance'    => AdsPage::SLUG,
		'ads_cap_day'    => AdsPage::SLUG,
		'ads_cap_month'  => AdsPage::SLUG,
		'ads_permission' => AdsPage::SLUG,
		'ads_write'      => AdsPage::SLUG,
		'auth'           => Admin::SLUG . '-settings',
		'auth_expiry'    => Admin::SLUG . '-settings',
		'updater'        => Admin::SLUG . '-settings',
		'stock_sync'     => StockPage::SLUG,
	];

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Page slug => count, for the current user.
	 *
	 * @param string $open The page being opened now: what is on it is seen.
	 * @return array<string,int>
	 */
	public function counts( string $open = '' ): array {
		$user = get_current_user_id();
		if ( ! $user || ! Caps::can_view() ) {
			return [];
		}
		$key = 'opl_shopee_badges_' . $user;
		if ( in_array( $open, self::SINCE, true ) ) {
			$seen          = $this->seen( $user );
			$seen[ $open ] = time();
			update_user_meta( $user, self::SEEN, $seen );
			delete_transient( $key );
		}
		$counts = get_transient( $key );
		if ( ! is_array( $counts ) ) {
			try {
				$counts = $this->count( $user );
			} catch ( \Throwable $e ) {
				$counts = []; // Bảng chưa có, hay lỗi đọc: menu vẫn phải hiện.
			}
			set_transient( $key, $counts, self::TTL );
		}
		if ( in_array( $open, [ AdsPage::SLUG, CatalogPage::SLUG ], true ) ) {
			delete_transient( $key ); // Quyết định ở trang này thì số phải đổi ngay ở lần tải sau.
		}
		return array_map( 'intval', $counts );
	}

	/** The WordPress bubble. */
	public static function bubble( int $count ): string {
		return $count > 0 ? ' <span class="awaiting-mod count-' . $count . '"><span class="pending-count">' . esc_html( $count > 99 ? '99+' : (string) $count ) . '</span></span>' : '';
	}

	/**
	 * @return array<string,int>
	 */
	private function seen( int $user ): array {
		$seen = get_user_meta( $user, self::SEEN, true );
		return is_array( $seen ) ? array_map( 'intval', $seen ) : [];
	}

	/**
	 * @return array<string,int>
	 */
	private function count( int $user ): array {
		global $wpdb;
		$shop_id = $this->plugin->report_shop_id();
		$seen    = $this->seen( $user );
		$fresh   = false;
		foreach ( self::SINCE as $slug ) {
			if ( empty( $seen[ $slug ] ) ) {
				$seen[ $slug ] = time(); // Lần đầu: không báo cả nghìn đơn cũ là mới.
				$fresh         = true;
			}
		}
		if ( $fresh ) {
			update_user_meta( $user, self::SEEN, $seen );
		}
		$out = [];
		if ( $shop_id > 0 ) {
			$orders                          = Tables::name( 'orders' );
			$returns                         = Tables::name( 'returns' );
			$out[ Admin::SLUG . '-orders' ]  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$orders} WHERE shop_id = %d AND create_time > %d", $shop_id, $seen[ Admin::SLUG . '-orders' ] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$out[ Admin::SLUG . '-returns' ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$returns} WHERE shop_id = %d AND create_time > %d", $shop_id, $seen[ Admin::SLUG . '-returns' ] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		}
		if ( Caps::can_manage() ) {
			$log                          = Tables::name( 'log' );
			$advice                       = Tables::name( 'ads_advice' );
			$drafts                       = Tables::name( 'catalog_drafts' );
			$out[ Admin::SLUG . '-sync' ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$log} WHERE level = 'error' AND created_at > %d", $seen[ Admin::SLUG . '-sync' ] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$out[ AdsPage::SLUG ]         = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$advice} WHERE shop_id = %d AND status = %s", $shop_id, AdviceRepository::FRESH ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$out[ CatalogPage::SLUG ]     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$drafts} WHERE shop_id = %d AND state = %s", $shop_id, DraftRepository::DRAFT ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$out[ CatalogPage::SLUG ]    += StyleWatch::open() + MakeStore::waiting();
			foreach ( array_keys( $this->plugin->notifier()->all() ) as $type ) {
				$page = self::ALERTS[ $type ] ?? '';
				if ( '' !== $page ) {
					$out[ $page ] = ( $out[ $page ] ?? 0 ) + 1;
				}
			}
		}
		return array_filter( $out );
	}
}
