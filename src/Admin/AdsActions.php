<?php
/**
 * Buttons of the page "Quảng cáo" (all nonce + capability checked). None of them changes anything on Shopee.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Admin\Pages\AdsPage;
use Opalina\ShopeeSync\Ads\AdsProbe;
use Opalina\ShopeeSync\Costs\CostBook;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class AdsActions extends FormHandler {

	public function register(): void {
		foreach ( [ 'ads_probe', 'ads_settings', 'ads_refresh', 'costs' ] as $action ) {
			add_action( 'admin_post_opl_shopee_' . $action, [ $this, $action ] );
		}
	}

	private static function setup_url(): string {
		return Html::url( AdsPage::SLUG, [ 'view' => 'setup' ] );
	}

	/**
	 * Ask Shopee for every kind of ads data once.
	 *
	 * @return string What is wrong, '' = everything can be read.
	 * @throws SyncException When the shop cannot be asked.
	 */
	private function probe(): string {
		$blocker = $this->plugin->sync_blocker();
		if ( '' !== $blocker ) {
			throw new SyncException( $blocker );
		}
		$rows = AdsProbe::run( $this->plugin->context()->api, time() );
		update_option(
			AdsProbe::OPTION,
			[
				'at'   => time(),
				'rows' => $rows,
			],
			false
		);
		$tones = array_column( $rows, 'tone' );
		if ( in_array( AdsProbe::NO_PERMISSION, $tones, true ) ) {
			return 'App chưa có quyền đọc quảng cáo. Xem cách xử lý bên dưới.';
		}
		return in_array( 'warn', $tones, true ) ? 'Shopee chưa trả đủ dữ liệu quảng cáo lần này, hãy thử lại sau ít phút.' : '';
	}

	public function ads_probe(): void {
		$this->guard( 'opl_shopee_ads_probe' );
		try {
			$problem = $this->probe();
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), self::setup_url() );
		}
		$this->back_to( '' === $problem ? 'success' : 'error', '' === $problem ? 'App đọc được dữ liệu quảng cáo của shop.' : $problem, self::setup_url() );
	}

	/** Switch the sync on or off, or save the limits. */
	public function ads_settings(): void {
		$this->guard( 'opl_shopee_ads_settings' );
		$post = (array) wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce trước; từng trường được làm sạch bên dưới.
		$go   = is_scalar( $post['go'] ?? null ) ? sanitize_key( (string) $post['go'] ) : '';
		if ( 'off' === $go ) {
			$this->switch_off();
		}
		if ( 'on' === $go ) {
			$this->switch_on();
		}
		$caps = [];
		foreach ( [ 'ads_cap_day', 'ads_cap_month' ] as $key ) {
			$caps[ $key ] = (int) preg_replace( '/\D/', '', is_scalar( $post[ $key ] ?? null ) ? (string) $post[ $key ] : '' );
		}
		$this->plugin->settings()->update( $caps );
		$this->back_to( 'success', 'Đã lưu hạn mức.', self::setup_url() );
	}

	/**
	 * @return never
	 */
	private function switch_off(): void {
		$this->plugin->settings()->update( [ 'ads_sync' => false ] );
		foreach ( [ 'ads_balance', 'ads_cap_day', 'ads_cap_month', 'ads_permission' ] as $alert ) {
			$this->plugin->notifier()->clear( $alert );
		}
		$this->plugin->scheduler()->ensure_schedules();
		$this->plugin->logger()->info( 'ads', 'Người dùng #' . get_current_user_id() . ' đã tắt đồng bộ quảng cáo.' );
		$this->back_to( 'success', 'Đã tắt đồng bộ quảng cáo. Số liệu đã lấy vẫn giữ.', self::setup_url() );
	}

	/**
	 * @return never
	 */
	private function switch_on(): void {
		try {
			$problem = $this->probe();
		} catch ( SyncException $e ) {
			$problem = $e->getMessage();
		}
		if ( '' !== $problem ) {
			$this->back_to( 'error', 'Chưa bật. ' . $problem, self::setup_url() );
		}
		$this->plugin->settings()->update( [ 'ads_sync' => true ] );
		$this->plugin->notifier()->clear( 'ads_permission' );
		$this->plugin->scheduler()->ensure_schedules();
		$this->plugin->scheduler()->run_soon( Scheduler::H_ADS );
		$this->plugin->logger()->info( 'ads', 'Người dùng #' . get_current_user_id() . ' đã bật đồng bộ quảng cáo (chỉ đọc).' );
		$this->back_to( 'success', 'Đã bật. Số liệu hiện sau ít phút; lịch sử 6 tháng được lấy dần ở nền.', Html::url( AdsPage::SLUG ) );
	}

	/** Cost prices per group of products. */
	public function costs(): void {
		$this->guard( 'opl_shopee_costs' );
		$post  = (array) wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce trước; CostBook::save() chỉ nhận số và phần trăm.
		$wrong = CostBook::save( (array) ( $post['cost'] ?? [] ), (array) ( $post['group'] ?? [] ), $post['packing'] ?? '' );
		$url   = Html::url( AdsPage::SLUG, [ 'view' => 'costs' ] );
		$this->plugin->logger()->info( 'ads', 'Người dùng #' . get_current_user_id() . ' đã sửa giá vốn.' );
		if ( $wrong ) {
			$this->back_to( 'error', 'Đã lưu, trừ ' . count( $wrong ) . ' ô viết chưa rõ nên giữ số cũ: ' . implode( ', ', array_slice( array_map( 'sanitize_text_field', $wrong ), 0, 8 ) ) . '. Viết số tiền như 250.000 hoặc 250k, phần trăm như 40%.', $url );
		}
		$this->back_to( 'success', 'Đã lưu giá vốn. Xem lại từng sản phẩm ở cuối trang.', $url );
	}

	public function ads_refresh(): void {
		$this->guard( 'opl_shopee_ads_refresh' );
		$done   = $this->plugin->scheduler()->run( Scheduler::H_ADS );
		$status = $this->plugin->scheduler()->status( Scheduler::H_ADS );
		if ( null === $done ) {
			$this->back_to( 'error', 'Chưa lấy được số mới: ' . ( $status['message'] ?? 'không rõ lý do.' ), self::setup_url() );
		}
		if ( ! $done ) {
			$pause = $this->plugin->scheduler()->pause();
			$this->back_to( 'success', $pause > 0 ? 'Shopee đang giới hạn số lần hỏi. Plugin giữ phần đã lấy và tự lấy tiếp sau khoảng ' . max( 1, (int) round( $pause / 60 ) ) . ' phút.' : 'Đã lấy một phần, phần còn lại đang lấy ở nền.', self::setup_url() );
		}
		$this->back_to( 'success', 'Đã lấy số mới nhất từ Shopee.', Html::url( AdsPage::SLUG ) );
	}
}
