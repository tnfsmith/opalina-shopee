<?php
/**
 * Uninstall: removes data only when "Xóa toàn bộ bảng dữ liệu và cấu hình"
 * was enabled in the plugin settings.
 *
 * @package OpalinaShopeeSync
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Clean one site.
 */
function opl_shopee_uninstall_site() {
	global $wpdb;

	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', array(), 'opalina-shopee' );
	}

	$settings = get_option( 'opl_shopee_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['delete_data_on_uninstall'] ) ) {
		return;
	}

	foreach ( array( 'shops', 'items', 'models', 'orders', 'order_items', 'order_income', 'returns', 'log', 'ledger', 'closings', 'exports', 'stock_sync', 'stock_moves', 'stock_log', 'stock_rules', 'catalog_drafts', 'pictures', 'decor', 'decor_sets', 'ads_campaigns', 'ads_changes', 'ads_daily', 'ads_hourly', 'ads_items', 'ads_periods', 'ads_promos', 'ads_reports', 'ads_advice', 'waybills' ) as $table ) {
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'opl_shopee_' . $table ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange -- fixed names.
	}
	foreach ( array( 'opl_shopee_', '_opl_shopee_', '_transient_opl_shopee_', '_transient_timeout_opl_shopee_', '_site_transient_opl_shopee_', '_site_transient_timeout_opl_shopee_' ) as $prefix ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
	}
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN (%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s)", '_opl_shopee_make', '_opl_shopee_make_auto', '_opl_shopee_build', '_opl_shopee_kept', '_opl_shopee_more', '_opl_shopee_cut', '_opl_shopee_cut_wait', '_opl_shopee_words', '_opl_shopee_role', '_opl_shopee_canva', '_opl_shopee_look', '_opl_shopee_image', '_opl_shopee_same', '_opl_shopee_decor' ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key IN (%s,%s,%s,%s,%s)", 'opl_shopee_canva_oauth', 'opl_shopee_oauth', 'opl_shopee_catalog_per_page', 'opl_shopee_stock_per_page', 'opl_shopee_products_per_page' ) );

	$made = trailingslashit( wp_upload_dir()['basedir'] ) . 'opl-shopee-make'; // Ảnh AI vẽ còn chờ duyệt.
	foreach ( (array) glob( $made . '/*' ) as $file ) {
		wp_delete_file( $file );
	}
	if ( is_dir( $made ) ) {
		rmdir( $made ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- thư mục của plugin, đã trống.
	}

	foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
		$role = get_role( $role_name );
		if ( $role ) {
			$role->remove_cap( 'opl_shopee_view_reports' );
			$role->remove_cap( 'opl_shopee_view_buyer' );
		}
	}
	wp_cache_flush();
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $opl_shopee_site_id ) {
		switch_to_blog( $opl_shopee_site_id );
		opl_shopee_uninstall_site();
		restore_current_blog();
	}
} else {
	opl_shopee_uninstall_site();
}
