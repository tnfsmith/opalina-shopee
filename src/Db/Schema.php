<?php
/**
 * Database schema (dbDelta).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Db;

use Opalina\ShopeeSync\Ads\AdsMetrics;
use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Catalog\Decor\StoreFiles;
use Opalina\ShopeeSync\Mapper\EscrowMapper;
use Opalina\ShopeeSync\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class Schema {

	const VERSION = '15';

	const OPTION = 'opl_shopee_db_version';

	public static function maybe_upgrade(): void {
		if ( get_option( self::OPTION ) !== self::VERSION ) {
			self::install();
		}
	}

	public static function install(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( self::sql() as $statement ) {
			dbDelta( $statement );
		}
		StoreFiles::settle();
		Caps::add_to_roles();
		if ( (int) get_option( self::OPTION, 0 ) < 15 ) {
			AiConfig::renew_image_model( new Settings() );
		}
		update_option( self::OPTION, self::VERSION, true );
	}

	/**
	 * @return string[]
	 */
	public static function sql(): array {
		global $wpdb;
		$collate = $wpdb->get_charset_collate();

		$shops        = Tables::name( 'shops' );
		$items        = Tables::name( 'items' );
		$models       = Tables::name( 'models' );
		$orders       = Tables::name( 'orders' );
		$order_items  = Tables::name( 'order_items' );
		$order_income = Tables::name( 'order_income' );
		$returns      = Tables::name( 'returns' );
		$log          = Tables::name( 'log' );
		$ledger       = Tables::name( 'ledger' );
		$closings     = Tables::name( 'closings' );
		$exports      = Tables::name( 'exports' );
		$stock_sync   = Tables::name( 'stock_sync' );
		$stock_moves  = Tables::name( 'stock_moves' );
		$stock_log    = Tables::name( 'stock_log' );
		$stock_rules  = Tables::name( 'stock_rules' );
		$pictures     = Tables::name( 'pictures' );
		$decor        = Tables::name( 'decor' );
		$decor_sets   = Tables::name( 'decor_sets' );
		$drafts       = Tables::name( 'catalog_drafts' );
		$ads          = Tables::name( 'ads_campaigns' );
		$ads_changes  = Tables::name( 'ads_changes' );
		$ads_daily    = Tables::name( 'ads_daily' );
		$ads_hourly   = Tables::name( 'ads_hourly' );
		$ads_items    = Tables::name( 'ads_items' );
		$ads_periods  = Tables::name( 'ads_periods' );
		$ads_promos   = Tables::name( 'ads_promos' );
		$ads_reports  = Tables::name( 'ads_reports' );
		$ads_advice   = Tables::name( 'ads_advice' );
		$waybills     = Tables::name( 'waybills' );

		$money = '';
		foreach ( EscrowMapper::MONEY_FIELDS as $field ) {
			$money .= "\t{$field} bigint(20) DEFAULT NULL,\n";
		}
		$metrics = '';
		foreach ( AdsMetrics::FIELDS as $field ) {
			$metrics .= "\t{$field} bigint(20) NOT NULL DEFAULT 0,\n";
		}

		return [
			"CREATE TABLE {$shops} (
	shop_id bigint(20) unsigned NOT NULL,
	env varchar(10) NOT NULL DEFAULT 'live',
	shop_name varchar(255) NOT NULL DEFAULT '',
	region varchar(8) NOT NULL DEFAULT '',
	status varchar(32) NOT NULL DEFAULT '',
	is_cb tinyint(1) NOT NULL DEFAULT 0,
	auth_time int(10) unsigned DEFAULT NULL,
	expire_time int(10) unsigned DEFAULT NULL,
	raw longtext,
	synced_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (shop_id)
) {$collate};",

			"CREATE TABLE {$items} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	item_id bigint(20) unsigned NOT NULL,
	item_name text,
	item_sku varchar(191) NOT NULL DEFAULT '',
	item_status varchar(32) NOT NULL DEFAULT '',
	category_id bigint(20) unsigned DEFAULT NULL,
	brand_name varchar(255) NOT NULL DEFAULT '',
	has_model tinyint(1) NOT NULL DEFAULT 0,
	currency varchar(3) NOT NULL DEFAULT '',
	price_min bigint(20) DEFAULT NULL,
	price_max bigint(20) DEFAULT NULL,
	stock_total int(11) DEFAULT NULL,
	sale int(11) DEFAULT NULL,
	views int(11) DEFAULT NULL,
	likes int(11) DEFAULT NULL,
	rating_star decimal(4,2) DEFAULT NULL,
	comment_count int(11) DEFAULT NULL,
	image_url text,
	create_time int(10) unsigned DEFAULT NULL,
	update_time int(10) unsigned DEFAULT NULL,
	raw longtext,
	synced_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY shop_item (shop_id,item_id),
	KEY item_sku (item_sku),
	KEY item_status (item_status)
) {$collate};",

			"CREATE TABLE {$models} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	item_id bigint(20) unsigned NOT NULL,
	model_id bigint(20) unsigned NOT NULL DEFAULT 0,
	model_sku varchar(191) NOT NULL DEFAULT '',
	sku varchar(191) NOT NULL DEFAULT '',
	model_name varchar(255) NOT NULL DEFAULT '',
	model_status varchar(32) NOT NULL DEFAULT '',
	currency varchar(3) NOT NULL DEFAULT '',
	current_price bigint(20) DEFAULT NULL,
	original_price bigint(20) DEFAULT NULL,
	stock_available int(11) DEFAULT NULL,
	stock_reserved int(11) DEFAULT NULL,
	stock_seller int(11) DEFAULT NULL,
	raw longtext,
	synced_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY shop_item_model (shop_id,item_id,model_id),
	KEY sku (sku)
) {$collate};",

			"CREATE TABLE {$orders} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	order_sn varchar(64) NOT NULL,
	order_status varchar(40) NOT NULL DEFAULT '',
	region varchar(8) NOT NULL DEFAULT '',
	currency varchar(3) NOT NULL DEFAULT '',
	total_amount bigint(20) DEFAULT NULL,
	cod tinyint(1) NOT NULL DEFAULT 0,
	payment_method varchar(100) NOT NULL DEFAULT '',
	shipping_carrier varchar(191) NOT NULL DEFAULT '',
	checkout_shipping_carrier varchar(191) NOT NULL DEFAULT '',
	estimated_shipping_fee bigint(20) DEFAULT NULL,
	actual_shipping_fee bigint(20) DEFAULT NULL,
	days_to_ship int(11) DEFAULT NULL,
	ship_by_date int(10) unsigned DEFAULT NULL,
	create_time int(10) unsigned NOT NULL,
	update_time int(10) unsigned NOT NULL,
	pay_time int(10) unsigned DEFAULT NULL,
	pickup_done_time int(10) unsigned DEFAULT NULL,
	cancel_by varchar(32) NOT NULL DEFAULT '',
	cancel_reason varchar(255) NOT NULL DEFAULT '',
	buyer_cancel_reason varchar(255) NOT NULL DEFAULT '',
	buyer_user_id bigint(20) unsigned DEFAULT NULL,
	buyer_username varchar(191) NOT NULL DEFAULT '',
	recipient_name varchar(255) NOT NULL DEFAULT '',
	recipient_phone varchar(64) NOT NULL DEFAULT '',
	recipient_town varchar(191) NOT NULL DEFAULT '',
	recipient_district varchar(191) NOT NULL DEFAULT '',
	recipient_city varchar(191) NOT NULL DEFAULT '',
	recipient_state varchar(191) NOT NULL DEFAULT '',
	recipient_region varchar(8) NOT NULL DEFAULT '',
	recipient_zipcode varchar(32) NOT NULL DEFAULT '',
	recipient_full_address text,
	message_to_seller text,
	note text,
	fulfillment_flag varchar(64) NOT NULL DEFAULT '',
	item_count int(11) NOT NULL DEFAULT 0,
	raw longtext,
	escrow_dirty tinyint(1) NOT NULL DEFAULT 1,
	escrow_attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
	escrow_failed_at int(10) unsigned NOT NULL DEFAULT 0,
	escrow_synced_at int(10) unsigned DEFAULT NULL,
	buyer_purged tinyint(1) NOT NULL DEFAULT 0,
	stock_dirty tinyint(1) NOT NULL DEFAULT 0,
	synced_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY shop_order (shop_id,order_sn),
	KEY shop_create (shop_id,create_time),
	KEY shop_update (shop_id,update_time),
	KEY order_status (order_status),
	KEY buyer_user_id (buyer_user_id),
	KEY escrow_dirty (shop_id,escrow_dirty),
	KEY stock_dirty (shop_id,stock_dirty)
) {$collate};",

			"CREATE TABLE {$order_items} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	order_sn varchar(64) NOT NULL,
	line_no smallint(5) unsigned NOT NULL DEFAULT 0,
	order_item_id bigint(20) unsigned DEFAULT NULL,
	item_id bigint(20) unsigned NOT NULL DEFAULT 0,
	model_id bigint(20) unsigned NOT NULL DEFAULT 0,
	item_name text,
	item_sku varchar(191) NOT NULL DEFAULT '',
	model_name varchar(255) NOT NULL DEFAULT '',
	model_sku varchar(191) NOT NULL DEFAULT '',
	sku varchar(191) NOT NULL DEFAULT '',
	quantity int(11) NOT NULL DEFAULT 0,
	original_price bigint(20) DEFAULT NULL,
	discounted_price bigint(20) DEFAULT NULL,
	promotion_type varchar(64) NOT NULL DEFAULT '',
	promotion_id bigint(20) unsigned DEFAULT NULL,
	promotion_group_id bigint(20) unsigned DEFAULT NULL,
	is_add_on_deal tinyint(1) NOT NULL DEFAULT 0,
	is_main_item tinyint(1) NOT NULL DEFAULT 0,
	add_on_deal_id bigint(20) unsigned DEFAULT NULL,
	image_url text,
	PRIMARY KEY  (id),
	KEY shop_order (shop_id,order_sn),
	KEY item_model (item_id,model_id),
	KEY sku (sku)
) {$collate};",

			"CREATE TABLE {$order_income} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	order_sn varchar(64) NOT NULL,
{$money}	buyer_payment_method varchar(100) NOT NULL DEFAULT '',
	buyer_user_name varchar(191) NOT NULL DEFAULT '',
	return_order_sn_list text,
	raw longtext,
	synced_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY shop_order (shop_id,order_sn)
) {$collate};",

			"CREATE TABLE {$returns} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	return_sn varchar(64) NOT NULL,
	order_sn varchar(64) NOT NULL DEFAULT '',
	status varchar(40) NOT NULL DEFAULT '',
	reason varchar(64) NOT NULL DEFAULT '',
	text_reason text,
	refund_amount bigint(20) DEFAULT NULL,
	amount_before_discount bigint(20) DEFAULT NULL,
	currency varchar(3) NOT NULL DEFAULT '',
	create_time int(10) unsigned DEFAULT NULL,
	update_time int(10) unsigned DEFAULT NULL,
	due_date int(10) unsigned DEFAULT NULL,
	needs_logistics tinyint(1) NOT NULL DEFAULT 0,
	tracking_number varchar(100) NOT NULL DEFAULT '',
	negotiation_status varchar(40) NOT NULL DEFAULT '',
	seller_proof_status varchar(40) NOT NULL DEFAULT '',
	seller_compensation_status varchar(40) NOT NULL DEFAULT '',
	return_refund_type varchar(16) NOT NULL DEFAULT '',
	return_solution tinyint(3) DEFAULT NULL,
	buyer_username varchar(191) NOT NULL DEFAULT '',
	buyer_email varchar(191) NOT NULL DEFAULT '',
	item_count int(11) NOT NULL DEFAULT 0,
	raw longtext,
	detail_raw longtext,
	detail_dirty tinyint(1) NOT NULL DEFAULT 1,
	detail_attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
	detail_failed_at int(10) unsigned NOT NULL DEFAULT 0,
	detail_synced_at int(10) unsigned NOT NULL DEFAULT 0,
	synced_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY shop_return (shop_id,return_sn),
	KEY order_sn (order_sn),
	KEY shop_create (shop_id,create_time),
	KEY detail_dirty (shop_id,detail_dirty)
) {$collate};",

			"CREATE TABLE {$ledger} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	report_date date NOT NULL,
	event varchar(20) NOT NULL,
	order_sn varchar(64) NOT NULL,
	ref_sn varchar(64) NOT NULL DEFAULT '',
	event_time int(10) unsigned NOT NULL DEFAULT 0,
	amount bigint(20) DEFAULT NULL,
	invoice_date date DEFAULT NULL,
	detail longtext,
	created_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY event_key (shop_id,event,order_sn,ref_sn),
	KEY shop_date (shop_id,report_date)
) {$collate};",

			"CREATE TABLE {$closings} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	report_date date NOT NULL,
	closed_at int(10) unsigned NOT NULL DEFAULT 0,
	closed_by bigint(20) unsigned NOT NULL DEFAULT 0,
	summary longtext,
	PRIMARY KEY  (id),
	UNIQUE KEY shop_date (shop_id,report_date)
) {$collate};",

			"CREATE TABLE {$exports} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	export_no int(10) unsigned NOT NULL DEFAULT 0,
	state varchar(10) NOT NULL DEFAULT 'reserved',
	channel varchar(10) NOT NULL DEFAULT '',
	actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
	actor_label varchar(191) NOT NULL DEFAULT '',
	request_id varchar(64) NOT NULL DEFAULT '',
	from_date date NOT NULL,
	to_date date NOT NULL,
	days longtext,
	from_ts int(10) unsigned NOT NULL DEFAULT 0,
	to_ts int(10) unsigned NOT NULL DEFAULT 0,
	summary longtext,
	file_name varchar(191) NOT NULL DEFAULT '',
	created_at int(10) unsigned NOT NULL DEFAULT 0,
	exported_at int(10) unsigned NOT NULL DEFAULT 0,
	voided_at int(10) unsigned NOT NULL DEFAULT 0,
	voided_by bigint(20) unsigned NOT NULL DEFAULT 0,
	void_reason varchar(255) NOT NULL DEFAULT '',
	PRIMARY KEY  (id),
	UNIQUE KEY shop_request (shop_id,request_id),
	KEY shop_state (shop_id,state)
) {$collate};",

			"CREATE TABLE {$stock_sync} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	item_id bigint(20) unsigned NOT NULL,
	model_id bigint(20) unsigned NOT NULL DEFAULT 0,
	since int(10) unsigned NOT NULL DEFAULT 0,
	woo_id bigint(20) unsigned NOT NULL DEFAULT 0,
	stock_id bigint(20) unsigned NOT NULL DEFAULT 0,
	dirty tinyint(1) NOT NULL DEFAULT 0,
	next_at int(10) unsigned NOT NULL DEFAULT 0,
	attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
	last_error varchar(255) NOT NULL DEFAULT '',
	note varchar(255) NOT NULL DEFAULT '',
	pushed_stock int(11) DEFAULT NULL,
	pushed_at int(10) unsigned NOT NULL DEFAULT 0,
	checked_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY shop_item_model (shop_id,item_id,model_id),
	KEY woo_id (woo_id),
	KEY stock_id (stock_id),
	KEY shop_dirty (shop_id,dirty)
) {$collate};",

			"CREATE TABLE {$stock_moves} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	order_sn varchar(64) NOT NULL,
	item_id bigint(20) unsigned NOT NULL,
	model_id bigint(20) unsigned NOT NULL DEFAULT 0,
	woo_id bigint(20) unsigned NOT NULL DEFAULT 0,
	qty int(11) NOT NULL DEFAULT 0,
	shipped tinyint(1) NOT NULL DEFAULT 0,
	created_at int(10) unsigned NOT NULL DEFAULT 0,
	updated_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY shop_order_model (shop_id,order_sn,item_id,model_id)
) {$collate};",

			"CREATE TABLE {$stock_log} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	created_at int(10) unsigned NOT NULL DEFAULT 0,
	kind varchar(10) NOT NULL DEFAULT '',
	item_id bigint(20) unsigned NOT NULL DEFAULT 0,
	model_id bigint(20) unsigned NOT NULL DEFAULT 0,
	woo_id bigint(20) unsigned NOT NULL DEFAULT 0,
	sku varchar(191) NOT NULL DEFAULT '',
	order_sn varchar(64) NOT NULL DEFAULT '',
	old_qty int(11) DEFAULT NULL,
	new_qty int(11) DEFAULT NULL,
	note varchar(255) NOT NULL DEFAULT '',
	PRIMARY KEY  (id),
	KEY created_at (created_at),
	KEY sku (sku),
	KEY order_sn (order_sn)
) {$collate};",

			"CREATE TABLE {$stock_rules} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	item_id bigint(20) unsigned NOT NULL,
	model_id bigint(20) unsigned NOT NULL DEFAULT 0,
	rule_mode varchar(10) NOT NULL DEFAULT '',
	rule_value int(11) NOT NULL DEFAULT 0,
	rule_note varchar(255) NOT NULL DEFAULT '',
	updated_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY shop_item_model (shop_id,item_id,model_id)
) {$collate};",

			"CREATE TABLE {$drafts} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	direction varchar(10) NOT NULL,
	source_id bigint(20) unsigned NOT NULL,
	target_id bigint(20) unsigned NOT NULL DEFAULT 0,
	state varchar(10) NOT NULL DEFAULT '',
	task varchar(10) NOT NULL DEFAULT '',
	next_at int(10) unsigned NOT NULL DEFAULT 0,
	title text,
	data longtext,
	issues longtext,
	error text,
	user_id bigint(20) unsigned NOT NULL DEFAULT 0,
	created_at int(10) unsigned NOT NULL DEFAULT 0,
	updated_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY shop_source (shop_id,direction,source_id),
	KEY shop_task (shop_id,task)
) {$collate};",

			"CREATE TABLE {$pictures} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	image_id varchar(150) NOT NULL,
	look text,
	seen_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY image_id (image_id)
) {$collate};",

			"CREATE TABLE {$decor} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	image_id varchar(150) NOT NULL DEFAULT '',
	attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
	made_key char(32) NOT NULL,
	style varchar(32) NOT NULL DEFAULT '',
	kind varchar(16) NOT NULL DEFAULT '',
	sources varchar(191) NOT NULL DEFAULT '',
	made_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	KEY image_id (image_id),
	KEY attachment_id (attachment_id),
	KEY made_key (made_key)
) {$collate};",

			"CREATE TABLE {$decor_sets} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	style varchar(32) NOT NULL DEFAULT '',
	item_id bigint(20) unsigned NOT NULL DEFAULT 0,
	slot varchar(40) NOT NULL DEFAULT '',
	made_key char(32) NOT NULL DEFAULT '',
	hash char(32) NOT NULL DEFAULT '',
	bytes int(10) unsigned NOT NULL DEFAULT 0,
	path varchar(191) NOT NULL DEFAULT '',
	store char(32) NOT NULL DEFAULT '',
	stored_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY place (style,item_id,slot),
	KEY made_key (made_key),
	KEY store (store)
) {$collate};",

			"CREATE TABLE {$ads} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	campaign_id bigint(20) unsigned NOT NULL,
	ad_type varchar(16) NOT NULL DEFAULT '',
	name varchar(255) NOT NULL DEFAULT '',
	status varchar(16) NOT NULL DEFAULT '',
	bidding varchar(16) NOT NULL DEFAULT '',
	placement varchar(16) NOT NULL DEFAULT '',
	budget bigint(20) DEFAULT NULL,
	roas_target decimal(8,2) DEFAULT NULL,
	start_at int(10) unsigned NOT NULL DEFAULT 0,
	end_at int(10) unsigned NOT NULL DEFAULT 0,
	items longtext,
	keywords longtext,
	raw longtext,
	first_at int(10) unsigned NOT NULL DEFAULT 0,
	synced_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY shop_campaign (shop_id,campaign_id)
) {$collate};",

			"CREATE TABLE {$ads_changes} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	campaign_id bigint(20) unsigned NOT NULL,
	changed_at int(10) unsigned NOT NULL DEFAULT 0,
	field varchar(20) NOT NULL DEFAULT '',
	old_value longtext,
	new_value longtext,
	PRIMARY KEY  (id),
	KEY shop_campaign (shop_id,campaign_id)
) {$collate};",

			"CREATE TABLE {$ads_daily} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
	day date NOT NULL,
{$metrics}	synced_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY shop_campaign_day (shop_id,campaign_id,day),
	KEY shop_day (shop_id,day)
) {$collate};",

			"CREATE TABLE {$ads_hourly} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
	day date NOT NULL,
	hour tinyint(3) unsigned NOT NULL DEFAULT 0,
{$metrics}	PRIMARY KEY  (id),
	UNIQUE KEY shop_campaign_hour (shop_id,campaign_id,day,hour)
) {$collate};",

			"CREATE TABLE {$ads_items} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	day date NOT NULL,
	days smallint(5) unsigned NOT NULL DEFAULT 0,
	item_id bigint(20) unsigned NOT NULL DEFAULT 0,
{$metrics}	PRIMARY KEY  (id),
	UNIQUE KEY shop_day_item (shop_id,day,days,item_id)
) {$collate};",

			"CREATE TABLE {$ads_periods} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	day_from date NOT NULL,
	day_to date NOT NULL,
	ref char(32) NOT NULL DEFAULT '',
	item_id bigint(20) unsigned NOT NULL DEFAULT 0,
	name varchar(255) NOT NULL DEFAULT '',
{$metrics}	imported_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY shop_period_ref (shop_id,day_from,day_to,ref)
) {$collate};",

			"CREATE TABLE {$ads_promos} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	source varchar(16) NOT NULL DEFAULT '',
	promo_id varchar(32) NOT NULL DEFAULT '',
	item_id bigint(20) unsigned NOT NULL DEFAULT 0,
	kind varchar(40) NOT NULL DEFAULT '',
	by_shopee tinyint(1) NOT NULL DEFAULT 0,
	name varchar(255) NOT NULL DEFAULT '',
	price bigint(20) DEFAULT NULL,
	start_at int(10) unsigned NOT NULL DEFAULT 0,
	end_at int(10) unsigned NOT NULL DEFAULT 0,
	first_at int(10) unsigned NOT NULL DEFAULT 0,
	seen_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY shop_promo_item (shop_id,source,promo_id,item_id),
	KEY shop_end (shop_id,end_at)
) {$collate};",

			"CREATE TABLE {$ads_reports} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	created_at int(10) unsigned NOT NULL DEFAULT 0,
	source varchar(16) NOT NULL DEFAULT '',
	author varchar(150) NOT NULL DEFAULT '',
	body longtext,
	PRIMARY KEY  (id),
	KEY shop_created (shop_id,created_at)
) {$collate};",

			"CREATE TABLE {$ads_advice} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	report_id bigint(20) unsigned NOT NULL DEFAULT 0,
	created_at int(10) unsigned NOT NULL DEFAULT 0,
	action varchar(16) NOT NULL DEFAULT '',
	campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
	item_id bigint(20) unsigned NOT NULL DEFAULT 0,
	status varchar(16) NOT NULL DEFAULT '',
	body longtext,
	result text,
	decided_by bigint(20) unsigned NOT NULL DEFAULT 0,
	decided_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	KEY shop_status (shop_id,status),
	KEY shop_campaign (shop_id,campaign_id)
) {$collate};",

			"CREATE TABLE {$waybills} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	shop_id bigint(20) unsigned NOT NULL,
	order_sn varchar(64) NOT NULL,
	package_number varchar(64) NOT NULL DEFAULT '',
	tracking_number varchar(100) NOT NULL DEFAULT '',
	doc_type varchar(40) NOT NULL DEFAULT '',
	status varchar(16) NOT NULL DEFAULT '',
	error varchar(255) NOT NULL DEFAULT '',
	tries tinyint(3) unsigned NOT NULL DEFAULT 0,
	bytes int(10) unsigned NOT NULL DEFAULT 0,
	doc longtext,
	checked_at int(10) unsigned NOT NULL DEFAULT 0,
	fetched_at int(10) unsigned NOT NULL DEFAULT 0,
	expires_at int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY  (id),
	UNIQUE KEY shop_order (shop_id,order_sn),
	KEY expires_at (expires_at)
) {$collate};",

			"CREATE TABLE {$log} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	created_at int(10) unsigned NOT NULL,
	level varchar(10) NOT NULL DEFAULT 'info',
	channel varchar(40) NOT NULL DEFAULT '',
	message text,
	context longtext,
	PRIMARY KEY  (id),
	KEY created_at (created_at),
	KEY level (level)
) {$collate};",
		];
	}

	public static function drop_all(): void {
		global $wpdb;
		foreach ( Tables::ALL as $table ) {
			$name = Tables::name( $table );
			$wpdb->query( "DROP TABLE IF EXISTS {$name}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange -- fixed table names.
		}
		delete_option( self::OPTION );
	}

	/**
	 * Xóa dữ liệu đã đồng bộ (giữ cấu trúc bảng, nhật ký, sổ kế toán đã chốt và các lần xuất cho kế toán).
	 * Giữ cả các bảng stock_*: xóa stock_moves thì đơn tải lại sẽ bị trừ tồn Woo lần thứ hai. Giữ catalog_drafts: mất
	 * bản nháp đang tạo dở thì lần sau sẽ tạo trùng sản phẩm. Giữ pictures: chỉ là hình dạng ảnh, tải lại mất công. Giữ ads_*: Shopee chỉ cho lấy lại 6 tháng gần nhất.
	 */
	public static function truncate_data(): void {
		global $wpdb;
		foreach ( [ 'shops', 'items', 'models', 'orders', 'order_items', 'order_income', 'returns', 'waybills' ] as $table ) {
			$name = Tables::name( $table );
			$wpdb->query( "DELETE FROM {$name}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed table names.
		}
	}
}
