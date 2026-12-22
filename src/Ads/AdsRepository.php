<?php
/**
 * Tables of the ads.
 *
 * - ads_campaigns: the campaigns as they are set now.
 * - ads_changes: every change of a setting the plugin noticed, so a jump in the numbers can be explained later.
 * - ads_daily, ads_hourly: numbers per campaign; campaign_id 0 is the whole shop.
 * - ads_items: the shop-wide GMV Max campaign per product, as totals of the last 7 and 30 days, taken once a day;
 *   item_id 0 is the whole campaign. Shopee gives no daily numbers for it.
 * - ads_periods: totals of a month per campaign from files the owner downloaded, for the time before the API's 6 months.
 * - ads_promos (AdsPromos), ads_reports and ads_advice (AdviceRepository) have their own classes.
 *
 * Shopee forgets ads numbers after 6 months, so these rows are never deleted with the other synced data.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Db\Db;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Mapper\Field;
use Opalina\ShopeeSync\Support\Money;

defined( 'ABSPATH' ) || exit;

final class AdsRepository {

	/** Dòng của cả shop trong ads_daily và ads_hourly. */
	const SHOP = 0;

	/** Số liệu theo giờ của từng chiến dịch chỉ cần cho gần đây; của cả shop thì giữ mãi. */
	const KEEP_HOURS_DAYS = 60;

	/** Cài đặt được theo dõi thay đổi => tên cho chủ shop. */
	const WATCHED = [
		'name'        => 'Tên',
		'status'      => 'Trạng thái',
		'budget'      => 'Ngân sách mỗi ngày',
		'roas_target' => 'ROAS mục tiêu',
		'bidding'     => 'Cách đặt giá',
		'placement'   => 'Vị trí',
		'end_at'      => 'Ngày kết thúc',
		'items'       => 'Sản phẩm',
		'keywords'    => 'Từ khóa',
	];

	const GONE = 'deleted';

	/**
	 * @param array<string,mixed> $raw One campaign of get_product_level_campaign_setting_info.
	 * @return array<string,int|string|null> Columns of ads_campaigns.
	 */
	public static function row( array $raw ): array {
		$common   = is_array( $raw['common_info'] ?? null ) ? $raw['common_info'] : [];
		$manual   = is_array( $raw['manual_bidding_info'] ?? null ) ? $raw['manual_bidding_info'] : [];
		$target   = $raw['auto_bidding_info']['roas_target'] ?? null;
		$items    = array_map( 'intval', is_array( $common['item_id_list'] ?? null ) ? $common['item_id_list'] : [] );
		$keywords = [];
		foreach ( is_array( $manual['selected_keywords'] ?? null ) ? $manual['selected_keywords'] : [] as $word ) {
			if ( is_array( $word ) && 'deleted' !== ( $word['status'] ?? '' ) ) {
				$keywords[] = Field::str( $word['keyword'] ?? '' ) . ' (' . Field::str( $word['match_type'] ?? '', 10 ) . ', ' . Money::format( Money::minor_or_null( $word['bid_price_per_click'] ?? null ) ) . ')';
			}
		}
		sort( $items );
		sort( $keywords );
		return [
			'ad_type'     => Field::str( $common['ad_type'] ?? '', 16 ),
			'name'        => Field::str( $common['ad_name'] ?? '', 255 ),
			'status'      => Field::str( $common['campaign_status'] ?? '', 16 ),
			'bidding'     => Field::str( $common['bidding_method'] ?? '', 16 ),
			'placement'   => Field::str( $common['campaign_placement'] ?? '', 16 ),
			'budget'      => Money::minor_or_null( $common['campaign_budget'] ?? null ),
			'roas_target' => is_numeric( $target ) && $target > 0 ? number_format( (float) $target, 2, '.', '' ) : null,
			'start_at'    => (int) Field::ts( $common['campaign_duration']['start_time'] ?? null ),
			'end_at'      => (int) Field::ts( $common['campaign_duration']['end_time'] ?? null ),
			'items'       => implode( ',', $items ),
			'keywords'    => implode( '; ', $keywords ),
			'raw'         => Field::json( $raw ),
		];
	}

	/**
	 * Save a campaign and note what is different from last time.
	 *
	 * @param array<string,int|string|null> $row row().
	 * @return int Changes noted.
	 */
	public function save_campaign( int $shop_id, int $campaign_id, array $row, int $now ): int {
		global $wpdb;
		$table = Tables::name( 'ads_campaigns' );
		$old   = $this->campaign( $shop_id, $campaign_id );
		$noted = 0;
		if ( $old ) {
			foreach ( array_intersect_key( self::WATCHED, $row ) as $field => $unused ) {
				if ( ! self::same( $old[ $field ], $row[ $field ] ) ) {
					Db::check(
						$wpdb->insert(
							Tables::name( 'ads_changes' ),
							[
								'shop_id'     => $shop_id,
								'campaign_id' => $campaign_id,
								'changed_at'  => $now,
								'field'       => $field,
								'old_value'   => (string) $old[ $field ],
								'new_value'   => (string) $row[ $field ],
							]
						)
					);
					++$noted;
				}
			}
		}
		Db::upsert(
			$table,
			[
				'shop_id'     => $shop_id,
				'campaign_id' => $campaign_id,
				'first_at'    => $old ? (int) $old['first_at'] : $now,
				'synced_at'   => $now,
			] + $row,
			[ 'shop_id', 'campaign_id' ]
		);
		return $noted;
	}

	/**
	 * @param mixed $old Value of the database.
	 * @param mixed $now New value.
	 */
	private static function same( $old, $now ): bool {
		return is_numeric( $old ) && is_numeric( $now ) ? abs( (float) $old - (float) $now ) < 0.005 : (string) $old === (string) $now;
	}

	/**
	 * Campaigns Shopee no longer lists.
	 *
	 * @param int[] $ids Listed now.
	 */
	public function mark_gone( int $shop_id, array $ids, int $now ): void {
		foreach ( $this->campaigns( $shop_id ) as $id => $campaign ) {
			if ( ! in_array( $id, $ids, true ) && self::GONE !== $campaign['status'] ) {
				$this->save_campaign( $shop_id, $id, [ 'status' => self::GONE ], $now );
			}
		}
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function campaign( int $shop_id, int $campaign_id ): ?array {
		global $wpdb;
		$table = Tables::name( 'ads_campaigns' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE shop_id = %d AND campaign_id = %d", $shop_id, $campaign_id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * @return array<int,array<string,mixed>> campaign_id => row without raw.
	 */
	public function campaigns( int $shop_id ): array {
		global $wpdb;
		$table = Tables::name( 'ads_campaigns' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT campaign_id, ad_type, name, status, bidding, placement, budget, roas_target, start_at, end_at, items, keywords, first_at, synced_at FROM {$table} WHERE shop_id = %d ORDER BY campaign_id DESC", $shop_id ), ARRAY_A );
		$out   = [];
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['campaign_id'] ] = $row;
		}
		return $out;
	}

	/**
	 * @return array<int,array<string,mixed>> Newest first.
	 */
	public function changes( int $shop_id, int $campaign_id, int $limit = 100 ): array {
		global $wpdb;
		$table = Tables::name( 'ads_changes' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT changed_at, field, old_value, new_value FROM {$table} WHERE shop_id = %d AND campaign_id = %d ORDER BY id DESC LIMIT %d", $shop_id, $campaign_id, $limit ), ARRAY_A );
	}

	/**
	 * @param string[] $fields Settings, keys of WATCHED.
	 * @return array<int,int> campaign_id => when one of them last changed.
	 */
	public function last_changes( int $shop_id, array $fields ): array {
		global $wpdb;
		$table = Tables::name( 'ads_changes' );
		$in    = Db::placeholders( $fields );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT campaign_id, MAX(changed_at) AS at FROM {$table} WHERE shop_id = %d AND field IN ({$in}) GROUP BY campaign_id", array_merge( [ $shop_id ], array_values( $fields ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
		return array_map( 'intval', array_column( (array) $rows, 'at', 'campaign_id' ) );
	}

	/**
	 * @param string[] $from Statuses a campaign rested in.
	 * @return array<int,int> campaign_id => when it last ran again after one of them.
	 */
	public function last_restarts( int $shop_id, array $from ): array {
		global $wpdb;
		$table = Tables::name( 'ads_changes' );
		$in    = Db::placeholders( $from );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT campaign_id, MAX(changed_at) AS at FROM {$table} WHERE shop_id = %d AND field = 'status' AND new_value = 'ongoing' AND old_value IN ({$in}) GROUP BY campaign_id", array_merge( [ $shop_id ], array_values( $from ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
		return array_map( 'intval', array_column( (array) $rows, 'at', 'campaign_id' ) );
	}

	/**
	 * @return array<int,string> campaign_id => first day with numbers, Y-m-d.
	 */
	public function first_days( int $shop_id ): array {
		global $wpdb;
		$table = Tables::name( 'ads_daily' );
		return array_column( (array) $wpdb->get_results( $wpdb->prepare( "SELECT campaign_id, MIN(day) AS first FROM {$table} WHERE shop_id = %d GROUP BY campaign_id", $shop_id ), ARRAY_A ), 'first', 'campaign_id' );
	}

	/**
	 * @param array<string,int> $metrics AdsMetrics::from_api().
	 */
	public function save_day( int $shop_id, int $campaign_id, string $day, array $metrics, int $now ): void {
		Db::upsert(
			Tables::name( 'ads_daily' ),
			[
				'shop_id'     => $shop_id,
				'campaign_id' => $campaign_id,
				'day'         => $day,
				'synced_at'   => $now,
			] + $metrics,
			[ 'shop_id', 'campaign_id', 'day' ]
		);
	}

	/**
	 * @param array<string,int> $metrics AdsMetrics::from_api().
	 */
	public function save_hour( int $shop_id, int $campaign_id, string $day, int $hour, array $metrics ): void {
		Db::upsert(
			Tables::name( 'ads_hourly' ),
			[
				'shop_id'     => $shop_id,
				'campaign_id' => $campaign_id,
				'day'         => $day,
				'hour'        => $hour,
			] + $metrics,
			[ 'shop_id', 'campaign_id', 'day', 'hour' ]
		);
	}

	/**
	 * @param int               $days    Length of the window that ends on $day.
	 * @param int               $item_id 0 = the whole campaign.
	 * @param array<string,int> $metrics AdsMetrics::from_api().
	 */
	public function save_item( int $shop_id, string $day, int $days, int $item_id, array $metrics ): void {
		Db::upsert(
			Tables::name( 'ads_items' ),
			[
				'shop_id' => $shop_id,
				'day'     => $day,
				'days'    => $days,
				'item_id' => $item_id,
			] + $metrics,
			[ 'shop_id', 'day', 'days', 'item_id' ]
		);
	}

	private static function sums(): string {
		return implode(
			', ',
			array_map(
				static function ( string $field ): string {
					return "SUM({$field}) AS {$field}";
				},
				AdsMetrics::FIELDS
			)
		);
	}

	/**
	 * @return array<int,array<string,int>> campaign_id => sums over the days; campaign 0 = the shop.
	 */
	public function totals( int $shop_id, string $from, string $to ): array {
		global $wpdb;
		$table = Tables::name( 'ads_daily' );
		$sums  = self::sums();
		$out   = [];
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT campaign_id, {$sums} FROM {$table} WHERE shop_id = %d AND day BETWEEN %s AND %s GROUP BY campaign_id", $shop_id, $from, $to ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed column names.
			$out[ (int) $row['campaign_id'] ] = array_map( 'intval', $row );
		}
		return $out;
	}

	/**
	 * Every day of the range, also the ones without ads.
	 *
	 * @return array<string,array<string,int>> Y-m-d => FIELDS.
	 */
	public function days( int $shop_id, int $campaign_id, string $from, string $to ): array {
		global $wpdb;
		$table = Tables::name( 'ads_daily' );
		$rows  = array_column( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE shop_id = %d AND campaign_id = %d AND day BETWEEN %s AND %s", $shop_id, $campaign_id, $from, $to ), ARRAY_A ), null, 'day' );
		$out   = [];
		for ( $day = $from, $i = 0; $day <= $to && $i < 1500; $day = AdsMetrics::shift( $day, 1 ), $i++ ) {
			foreach ( AdsMetrics::FIELDS as $field ) {
				$out[ $day ][ $field ] = (int) ( $rows[ $day ][ $field ] ?? 0 );
			}
		}
		return $out;
	}

	/**
	 * @return array<int,array<string,int>> 0 to 23 => sums over the days.
	 */
	public function hours( int $shop_id, int $campaign_id, string $from, string $to ): array {
		global $wpdb;
		$table = Tables::name( 'ads_hourly' );
		$sums  = self::sums();
		$rows  = array_column( (array) $wpdb->get_results( $wpdb->prepare( "SELECT hour, {$sums} FROM {$table} WHERE shop_id = %d AND campaign_id = %d AND day BETWEEN %s AND %s GROUP BY hour", $shop_id, $campaign_id, $from, $to ), ARRAY_A ), null, 'hour' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed column names.
		$out   = [];
		for ( $hour = 0; $hour < 24; $hour++ ) {
			foreach ( AdsMetrics::FIELDS as $field ) {
				$out[ $hour ][ $field ] = (int) ( $rows[ $hour ][ $field ] ?? 0 );
			}
		}
		return $out;
	}

	/**
	 * The newest totals of the shop-wide GMV Max campaign.
	 *
	 * @return array{day:string,rows:array<int,array<string,int>>} item_id => FIELDS, 0 = the whole campaign; day '' = never.
	 */
	public function items( int $shop_id, int $days ): array {
		global $wpdb;
		$table = Tables::name( 'ads_items' );
		$day   = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(day) FROM {$table} WHERE shop_id = %d AND days = %d", $shop_id, $days ) );
		$out   = [];
		foreach ( '' === $day ? [] : (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE shop_id = %d AND days = %d AND day = %s ORDER BY expense DESC", $shop_id, $days, $day ), ARRAY_A ) as $row ) {
			$out[ (int) $row['item_id'] ] = array_map( 'intval', array_intersect_key( $row, array_flip( AdsMetrics::FIELDS ) ) );
		}
		return [
			'day'  => $day,
			'rows' => $out,
		];
	}

	/**
	 * @return array{from:string,to:string} First and last day with numbers of the shop, '' = none.
	 */
	public function coverage( int $shop_id ): array {
		global $wpdb;
		$table = Tables::name( 'ads_daily' );
		$row   = (array) $wpdb->get_row( $wpdb->prepare( "SELECT MIN(day) AS a, MAX(day) AS b FROM {$table} WHERE shop_id = %d AND campaign_id = 0", $shop_id ), ARRAY_A );
		return [
			'from' => (string) ( $row['a'] ?? '' ),
			'to'   => (string) ( $row['b'] ?? '' ),
		];
	}

	/**
	 * @param int[] $item_ids Items.
	 * @return array<int,array<string,mixed>> item_id => item_name, image_url, stock_total, price_min.
	 */
	public function products( int $shop_id, array $item_ids ): array {
		global $wpdb;
		if ( ! $item_ids ) {
			return [];
		}
		$table = Tables::name( 'items' );
		$in    = Db::placeholders( $item_ids, '%d' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT item_id, item_name, image_url, stock_total, price_min FROM {$table} WHERE shop_id = %d AND item_id IN ({$in})", array_merge( [ $shop_id ], array_values( $item_ids ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
		return array_column( (array) $rows, null, 'item_id' );
	}

	/**
	 * Products on sale, the best sellers first.
	 *
	 * @return int[]
	 */
	public function live_items( int $shop_id ): array {
		global $wpdb;
		$table = Tables::name( 'items' );
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT item_id FROM {$table} WHERE shop_id = %d AND item_status = 'NORMAL' ORDER BY COALESCE(sale,0) DESC, item_id DESC", $shop_id ) ) );
	}

	/**
	 * Everything the plugin knows about the products on sale, and the ones that have a campaign.
	 *
	 * @param int[] $more Products to add even when they are not on sale.
	 * @return array<int,array<string,mixed>> item_id => row of the table without raw.
	 */
	public function goods( int $shop_id, array $more = [] ): array {
		global $wpdb;
		$table = Tables::name( 'items' );
		$more  = $more ? array_map( 'intval', $more ) : [ 0 ];
		$in    = Db::placeholders( $more, '%d' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT item_id, item_name, item_sku, item_status, price_min, price_max, stock_total, sale, views, likes, rating_star, comment_count, image_url, create_time FROM {$table} WHERE shop_id = %d AND (item_status = 'NORMAL' OR item_id IN ({$in})) ORDER BY COALESCE(sale,0) DESC, item_id DESC", array_merge( [ $shop_id ], array_values( $more ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
		return array_column( (array) $rows, null, 'item_id' );
	}

	/**
	 * How complete the Shopee pages of some products are, ListingAudit::read(). Kept for a day and read again only for
	 * products that changed, since the stored item data is large.
	 *
	 * @param int[] $ids Item ids.
	 * @return array<int,array<string,mixed>> item_id => audit.
	 */
	public function listings( int $shop_id, array $ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return [];
		}
		$table = Tables::name( 'items' );
		$in    = Db::placeholders( $ids, '%d' );
		$times = $wpdb->get_results( $wpdb->prepare( "SELECT item_id, COALESCE(update_time,0) AS changed, synced_at FROM {$table} WHERE shop_id = %d AND item_id IN ({$in})", array_merge( [ $shop_id ], $ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
		$key   = 'opl_shopee_listings_' . $shop_id;
		$kept  = get_transient( $key );
		$kept  = is_array( $kept ) ? $kept : [];
		$stale = [];
		foreach ( (array) $times as $row ) {
			$id    = (int) $row['item_id'];
			$stamp = (int) $row['changed'] . '/' . (int) $row['synced_at'];
			if ( ( $kept[ $id ]['stamp'] ?? '' ) !== $stamp ) {
				$stale[ $id ] = $stamp;
			}
		}
		foreach ( array_chunk( array_keys( $stale ), 20 ) as $chunk ) {
			$in   = Db::placeholders( $chunk, '%d' );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT item_id, raw FROM {$table} WHERE shop_id = %d AND item_id IN ({$in})", array_merge( [ $shop_id ], $chunk ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
			foreach ( (array) $rows as $row ) {
				$raw                           = json_decode( (string) $row['raw'], true );
				$kept[ (int) $row['item_id'] ] = [
					'stamp' => $stale[ (int) $row['item_id'] ],
					'audit' => ListingAudit::read( is_array( $raw ) ? $raw : [] ),
				];
			}
		}
		if ( $stale ) {
			set_transient( $key, $kept, DAY_IN_SECONDS );
		}
		$out = [];
		foreach ( $ids as $id ) {
			if ( isset( $kept[ $id ]['audit'] ) ) {
				$out[ $id ] = $kept[ $id ]['audit'];
			}
		}
		return $out;
	}

	/**
	 * Files the owner imported, as totals of their period.
	 *
	 * @return array<int,array<string,int|string>> day_from, day_to, campaigns, imported_at, FIELDS; oldest first.
	 */
	public function periods( int $shop_id ): array {
		global $wpdb;
		$table = Tables::name( 'ads_periods' );
		$sums  = self::sums();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT day_from, day_to, COUNT(*) AS campaigns, MAX(imported_at) AS imported_at, {$sums} FROM {$table} WHERE shop_id = %d GROUP BY day_from, day_to ORDER BY day_from", $shop_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed column names.
	}

	/**
	 * Ads numbers of a product in the imported files.
	 *
	 * @return array<int,array<string,int>> item_id => sums.
	 */
	public function period_items( int $shop_id ): array {
		global $wpdb;
		$table = Tables::name( 'ads_periods' );
		$sums  = self::sums();
		$out   = [];
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT item_id, {$sums} FROM {$table} WHERE shop_id = %d AND item_id > 0 GROUP BY item_id", $shop_id ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed column names.
			$out[ (int) $row['item_id'] ] = array_map( 'intval', $row );
		}
		return $out;
	}

	/** Forget one imported file. */
	public function forget_period( int $shop_id, string $from, string $to ): int {
		global $wpdb;
		$table = Tables::name( 'ads_periods' );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE shop_id = %d AND day_from = %s AND day_to = %s", $shop_id, $from, $to ) );
	}

	public static function prune( string $today ): int {
		global $wpdb;
		$table = Tables::name( 'ads_hourly' );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE campaign_id <> 0 AND day < %s", AdsMetrics::shift( $today, -self::KEEP_HOURS_DAYS ) ) );
	}
}
