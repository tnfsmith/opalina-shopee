<?php
/**
 * Ads numbers through the real API client into real tables. The fake Shopee refuses what the real one refuses: a
 * range longer than a month, one that starts and ends on the same day, and days older than 6 months.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Ads\AdsMetrics;
use Opalina\ShopeeSync\Ads\AdsRepository;
use Opalina\ShopeeSync\Ads\AdsSync;
use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Api\Client;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Tests\Support\FakeShopee;
use Opalina\ShopeeSync\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

final class AdsSyncTest extends TestCase {

	/** 16/12/2026 13:00 giờ Việt Nam. */
	const NOW = 1797400800;

	/** @var mixed */
	private $saved_wpdb;

	/** @var SqliteWpdb */
	private $db;

	/** @var array<int,array<string,mixed>> campaign_id => common_info fields. */
	private $campaigns = [];

	/** @var bool */
	private $gmv_max = true;

	/** @var bool */
	private $denied = false;

	/** @var float */
	private $balance = 500000.0;

	/** @var int Số lần hỏi còn được trả lời, -1 = không giới hạn. */
	private $quota = -1;

	protected function setUp(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'Cần pdo_sqlite.' );
		}
		$this->saved_wpdb            = $GLOBALS['wpdb'] ?? null;
		$this->db                    = new SqliteWpdb();
		$GLOBALS['wpdb']             = $this->db;
		$GLOBALS['opl_test_options'] = [];
		$GLOBALS['opl_test_mail']    = [];
		$this->db->create_tables( [ 'log', 'ads_campaigns', 'ads_changes', 'ads_daily', 'ads_hourly', 'ads_items' ] );
		$this->campaigns = [
			11 => [
				'ad_name'         => 'Nhẫn Garnet',
				'campaign_status' => 'ongoing',
				'campaign_budget' => 100000.0,
				'roas_target'     => 6.5,
				'item_id_list'    => [ 900 ],
			],
			12 => [
				'ad_name'         => 'Bông tai',
				'campaign_status' => 'paused',
				'campaign_budget' => 0,
				'roas_target'     => 0,
				'item_id_list'    => [ 901, 902 ],
			],
		];
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb']             = $this->saved_wpdb;
		$GLOBALS['opl_test_options'] = [];
		$GLOBALS['opl_test_mail']    = [];
	}

	private static function settings( array $more = [] ): Settings {
		$settings = new Settings();
		$settings->update( $more + [ 'ads_sync' => true ] );
		return $settings;
	}

	private function shopee(): FakeShopee {
		return new FakeShopee(
			function ( string $path, array $params ): array {
				if ( $this->denied ) {
					return [ 'error' => 'error_permission', 'message' => 'no permission' ];
				}
				if ( 0 === $this->quota ) {
					return [ 'error' => 'ads_rate_limit_shop_api', 'message' => '' ];
				}
				--$this->quota;
				$response = $this->answer( basename( $path ), $params );
				return isset( $response['error'] ) ? $response : [ 'error' => '', 'response' => $response ];
			}
		);
	}

	/** Số của một ngày: chiến dịch 11 tiêu 10.000 ₫ mỗi ngày, chiến dịch 12 không chạy. */
	private static function metrics( string $date, int $spent, array $more = [] ): array {
		return $more + [ 'date' => $date, 'impression' => 1000, 'clicks' => 50, 'expense' => $spent, 'broad_gmv' => $spent * 4, 'broad_order' => 1, 'broad_order_amount' => 2, 'direct_gmv' => $spent * 3, 'direct_order' => 1, 'direct_order_amount' => 1 ];
	}

	private function answer( string $name, array $params ): array {
		$days = [];
		if ( isset( $params['start_date'] ) ) {
			$from = AdsMetrics::day( $params['start_date'] );
			$to   = AdsMetrics::day( $params['end_date'] );
			if ( $from === $to ) {
				return [ 'error' => 'ads.performance.error_same_start_end_dates' ];
			}
			if ( $from < '2026-06-16' || $to > '2026-12-16' ) {
				return [ 'error' => 'ads.performance.error_date_too_old' ];
			}
			for ( $day = $from; $day <= $to; $day = AdsMetrics::shift( $day, 1 ) ) {
				$days[] = AdsMetrics::api_day( $day );
			}
			if ( count( $days ) > 28 ) {
				return [ 'error' => 'ads.performance.error_date_range_too_long' ];
			}
		}
		switch ( $name ) {
			case 'get_total_balance':
				return [ 'total_balance' => $this->balance ];
			case 'get_shop_toggle_info':
				return [ 'auto_top_up' => false, 'campaign_surge' => true ];
			case 'get_product_level_campaign_id_list':
				return [ 'campaign_list' => array_map( static function ( $id ) { return [ 'campaign_id' => $id ]; }, array_keys( $this->campaigns ) ), 'has_next_page' => false ];
			case 'get_product_level_campaign_setting_info':
				$list = [];
				foreach ( $this->campaigns as $id => $info ) {
					$list[] = [ 'campaign_id' => $id, 'common_info' => $info + [ 'ad_type' => 'manual', 'bidding_method' => 'auto', 'campaign_placement' => 'all', 'campaign_duration' => [ 'start_time' => self::NOW, 'end_time' => 0 ] ], 'auto_bidding_info' => [ 'roas_target' => $info['roas_target'] ] ];
				}
				return [ 'campaign_list' => $list ];
			case 'get_all_cpc_ads_daily_performance':
				return array_map( static function ( $day ) { return self::metrics( $day, 10000 ); }, $days );
			case 'get_product_campaign_daily_performance':
				$rows = array_map( static function ( $day ) { return self::metrics( $day, 10000 ); }, $days );
				return [ [ 'shop_id' => 1, 'campaign_list' => [ [ 'campaign_id' => 11, 'metrics_list' => $rows ], [ 'campaign_id' => 12, 'metrics_list' => array_map( static function ( $day ) { return [ 'date' => $day, 'impression' => 0, 'expense' => 0 ]; }, $days ) ] ] ] ];
			case 'get_all_cpc_ads_hourly_performance':
				return [ self::metrics( $params['performance_date'], 4000, [ 'hour' => 9 ] ), self::metrics( $params['performance_date'], 6000, [ 'hour' => 21 ] ), [ 'hour' => 3, 'expense' => 0 ] ];
			case 'get_product_campaign_hourly_performance':
				TestCase::assertSame( '11', $params['campaign_id_list'], 'Chỉ hỏi giờ của chiến dịch có chạy hôm đó.' );
				return [ [ 'campaign_list' => [ [ 'campaign_id' => 11, 'metrics_list' => [ self::metrics( $params['performance_date'], 4000, [ 'hour' => 9 ] ) ] ] ] ] ];
			case 'get_gms_campaign_performance':
				return $this->gmv_max ? [ 'campaign_id' => 77, 'report' => [ 'expense' => 30000, 'broad_gmv' => 90000, 'direct_roi' => 2.0 ] ] : [ 'error' => 'ads_error_product_gms_campaign_not_found' ];
			case 'get_gms_item_performance':
				return [ 'result_list' => [ [ 'item_id' => 900, 'report' => [ 'expense' => 30000, 'broad_gmv' => 90000, 'clicks' => 30, 'broad_order' => 2 ] ] ], 'has_next_page' => false ];
		}
		return [ 'error' => 'lạ: ' . $name ];
	}

	public function test_the_three_shapes_of_a_report(): void {
		$campaign = AdsMetrics::from_api( self::metrics( '16-12-2026', 1000 ) );
		$this->assertSame( [ 'views' => 1000, 'clicks' => 50, 'expense' => 100000, 'gmv' => 400000, 'direct_gmv' => 300000, 'orders' => 1, 'direct_orders' => 1, 'units' => 2, 'direct_units' => 1 ], $campaign );
		$this->assertSame( [ 3, 2 ], [ AdsMetrics::from_api( [ 'broad_item_sold' => 3 ] )['units'], AdsMetrics::from_api( [ 'direct_item_sold' => '2' ] )['direct_units'] ], 'Báo cáo cả shop gọi tên khác.' );
		$this->assertSame( 2500, AdsMetrics::from_api( [ 'expense' => 10, 'direct_roi' => 2.5 ] )['direct_gmv'], 'GMV Max chỉ có ROAS trực tiếp.' );
		$rates = AdsMetrics::rates( $campaign );
		$this->assertSame( [ 5.0, 2.0, 2000, 100000, 4.0, 3.0 ], array_map( static function ( $v ) { return is_float( $v ) ? round( $v, 4 ) : $v; }, array_values( [ 'ctr' => (float) $rates['ctr'], 'cr' => (float) $rates['cr'], 'cpc' => $rates['cpc'], 'cpa' => $rates['cpa'], 'roas' => (float) $rates['roas'], 'direct' => (float) $rates['direct_roas'] ] ) ) );
		$this->assertSame( [ null, null, null ], [ AdsMetrics::rates( [] )['roas'], AdsMetrics::rates( [] )['cpa'], AdsMetrics::rates( [] )['ctr'] ] );
		$this->assertSame( [ '2026-12-16', '', '' ], [ AdsMetrics::day( '16-12-2026' ), AdsMetrics::day( '31-02-2026' ), AdsMetrics::day( null ) ] );
		$this->assertSame( [ '2026-03-01', '2025-12-31' ], [ AdsMetrics::shift( '2026-02-28', 1 ), AdsMetrics::shift( '2026-01-01', -1 ) ] );
	}

	public function test_one_run_reads_everything(): void {
		$shopee = $this->shopee();
		$ctx    = $shopee->context();
		$ads    = new AdsRepository();
		$this->assertTrue( ( new AdsSync( $ctx, self::settings(), self::NOW ) )->run() );

		$state = $ctx->state( AdsSync::STATE );
		$this->assertSame( [ 50000000, true, true, self::NOW ], [ $state['balance'], $state['campaign_surge'], $state['gmv_max'], $state['synced_at'] ] );
		$saved = $ads->campaign( 1, 11 );
		$this->assertSame( [ 'Nhẫn Garnet', 'ongoing', '10000000', 6.5, '900' ], [ $saved['name'], $saved['status'], $saved['budget'], (float) $saved['roas_target'], $saved['items'] ] );
		$this->assertNull( $ads->campaign( 1, 12 )['roas_target'], 'ROAS 0 là không đặt mục tiêu.' );
		$totals = $ads->totals( 1, '2026-12-01', '2026-12-16' );
		$this->assertSame( [ 9 * 1000000, 9 * 1000000 ], [ $totals[0]['expense'], $totals[11]['expense'] ], 'Hôm nay và 8 ngày trước.' );
		$this->assertArrayNotHasKey( 12, $totals );
		$this->assertSame( [ 1200000, 1800000, 0 ], [ $ads->hours( 1, 0, '2026-12-08', '2026-12-16' )[9]['expense'], $ads->hours( 1, 0, '2026-12-08', '2026-12-16' )[21]['expense'], $ads->hours( 1, 0, '2026-12-08', '2026-12-16' )[3]['expense'] ], 'Hôm nay, hôm qua và ngày vừa hết hạn tính đơn.' );
		$items = $ads->items( 1, 28 );
		$this->assertSame( [ '2026-12-15', 3000000, 6000000, 3000000 ], [ $items['day'], $items['rows'][0]['expense'], $items['rows'][0]['direct_gmv'], $items['rows'][900]['expense'] ] );

		// Lượt sau trong ngày không đọc lại phần chỉ cần mỗi ngày một lần; chạy lại không cộng đôi.
		$before = count( $shopee->calls_to( '/api/v2/ads/get_all_cpc_ads_hourly_performance' ) );
		( new AdsSync( $ctx, self::settings(), self::NOW + 3600 ) )->run();
		$this->assertCount( $before + 1, $shopee->calls_to( '/api/v2/ads/get_all_cpc_ads_hourly_performance' ) );
		$this->assertCount( 2, $shopee->calls_to( '/api/v2/ads/get_gms_item_performance' ) );
		$this->assertSame( $totals, $ads->totals( 1, '2026-12-01', '2026-12-16' ) );
		$this->assertSame( [], $ads->changes( 1, 11 ), 'Không có gì đổi thì không ghi.' );
		foreach ( $shopee->calls as $call ) {
			$this->assertStringContainsString( '/ads/get_', $call['path'], 'Chỉ đọc.' );
		}
	}

	public function test_changes_of_a_campaign_are_kept(): void {
		$ctx = $this->shopee()->context();
		$ads = new AdsRepository();
		( new AdsSync( $ctx, self::settings(), self::NOW ) )->run();
		$this->campaigns[11]['campaign_budget'] = 150000.0;
		$this->campaigns[11]['roas_target']     = 5.5;
		unset( $this->campaigns[12] );
		( new AdsSync( $ctx, self::settings(), self::NOW + 3600 ) )->run();
		$this->assertSame(
			[ 'roas_target' => [ 6.5, 5.5 ], 'budget' => [ 10000000.0, 15000000.0 ] ],
			array_map( static function ( $c ) { return [ (float) $c['old_value'], (float) $c['new_value'] ]; }, array_column( $ads->changes( 1, 11 ), null, 'field' ) )
		);
		$gone = $ads->campaign( 1, 12 );
		$this->assertSame( [ AdsRepository::GONE, 'Bông tai' ], [ $gone['status'], $gone['name'] ], 'Chiến dịch bị xóa vẫn giữ tên và số liệu.' );
		$this->assertSame( (string) self::NOW, (string) $gone['first_at'] );
	}

	public function test_six_months_of_history(): void {
		$this->gmv_max = false;
		$shopee        = $this->shopee();
		$ctx           = $shopee->context();
		$settings      = self::settings();
		$ads           = new AdsRepository();
		( new AdsSync( $ctx, $settings, self::NOW ) )->run();
		$this->assertFalse( $ctx->state( AdsSync::STATE )['gmv_max'], 'Không dùng GMV Max toàn shop thì thôi, không phải lỗi.' );
		$runs = 0;
		while ( ! ( new AdsSync( $ctx, $settings, self::NOW ) )->backfill( 0 ) ) {
			$this->assertLessThan( 400, ++$runs );
		}
		$this->assertGreaterThan( 100, $runs, 'Hết giờ thì dừng sau mỗi bước và làm tiếp ở lượt sau.' );
		$this->assertSame( [ 'from' => '2026-06-19', 'to' => '2026-12-16' ], $ads->coverage( 1 ) );
		$this->assertSame( 181 * 1000000, $ads->totals( 1, '2026-01-01', '2026-12-31' )[0]['expense'], 'Không ngày nào thiếu, không ngày nào cộng đôi.' );
		$this->assertSame( 181 * 400000, $ads->hours( 1, 0, '2026-01-01', '2026-12-31' )[9]['expense'] );
		$asked = count( $shopee->calls );
		$this->assertTrue( ( new AdsSync( $ctx, $settings, self::NOW ) )->backfill( time() + 60 ) );
		$this->assertCount( $asked, $shopee->calls, 'Xong rồi thì không hỏi lại.' );

		AdsRepository::prune( '2026-12-16' );
		$this->assertSame( 181 * 400000, $ads->hours( 1, 0, '2026-01-01', '2026-12-31' )[9]['expense'], 'Giờ của cả shop giữ mãi.' );
	}

	/** Shopee chỉ trả lời vài câu rồi chặn: phần đã lấy được giữ, lượt sau đi tiếp, không làm lại từ đầu. */
	public function test_a_limit_on_questions_only_slows_it_down(): void {
		$shopee   = $this->shopee();
		$ctx      = $shopee->context();
		$settings = self::settings();
		$ads      = new AdsRepository();
		$pauses   = [];
		$runs     = 0;
		do {
			$this->quota = 4;
			$sync        = new AdsSync( $ctx, $settings, self::NOW + 60 * $runs );
			$done        = $sync->run();
			$pauses[]    = $sync->pause();
			$this->assertLessThan( 20, ++$runs );
		} while ( ! $done );
		$state = $ctx->state( AdsSync::STATE );
		$this->assertSame( [ '2026-12-16', true, 9 * 1000000 ], [ $state['full_day'], $state['gmv_max'], $ads->totals( 1, '2026-12-01', '2026-12-16' )[11]['expense'] ] );
		$this->assertArrayNotHasKey( 'resume_at', $state, 'Đã đi tiếp được thì thôi báo đang chờ.' );
		$this->assertSame( 0, end( $pauses ) );
		$this->assertCount( 1, $shopee->calls_to( '/api/v2/ads/get_total_balance' ), 'Bước đã xong không làm lại.' );

		// Chặn hẳn: mỗi lần chờ lâu gấp đôi, tối đa 30 phút.
		$this->quota = 0;
		$waits       = [];
		for ( $i = 0; $i < 7; $i++ ) {
			$sync = new AdsSync( $ctx, $settings, self::NOW + 86400 );
			$this->assertFalse( $sync->run() );
			$waits[] = $sync->pause();
		}
		$this->assertSame( [ 60, 120, 240, 480, 960, 1800, 1800 ], $waits );
		$this->assertGreaterThan( time(), $ctx->state( AdsSync::STATE )['resume_at'] );

		$sync = new AdsSync( $ctx, $settings, self::NOW );
		$this->assertFalse( $sync->backfill( time() + 60 ) );
		$this->assertSame( 60, $sync->pause(), 'Lịch sử cũng chờ rồi đi tiếp.' );
		$this->quota = -1;
		$this->assertTrue( ( new AdsSync( $ctx, $settings, self::NOW ) )->backfill( time() + 60 ) );
		$this->assertSame( 181 * 1000000, $ads->totals( 1, '2026-01-01', '2026-12-31' )[0]['expense'] );
	}

	public function test_long_ranges_become_weeks_and_months(): void {
		$days = static function ( int $count ): array {
			$out = [];
			for ( $i = $count - 1; $i >= 0; $i-- ) {
				$out[ AdsMetrics::shift( '2026-12-16', -$i ) ] = [ 'expense' => 100, 'orders' => 1 ];
			}
			return $out;
		};
		$this->assertSame( [ 'day', 90 ], [ AdsMetrics::buckets( $days( 90 ) )['unit'], count( AdsMetrics::buckets( $days( 90 ) )['rows'] ) ] );
		$weeks = AdsMetrics::buckets( $days( 365 ) );
		$last  = end( $weeks['rows'] );
		$this->assertSame( [ 'week', '2026-12-14', '2026-12-16', 300 ], [ $weeks['unit'], $last['label'], $last['last'], $last['sum']['expense'] ], 'Tuần bắt đầu từ thứ Hai.' );
		$months = AdsMetrics::buckets( $days( 730 ) );
		$this->assertSame( [ 'month', '12/2024', '12/2026' ], [ $months['unit'], $months['rows'][0]['label'], end( $months['rows'] )['label'] ] );
		foreach ( [ $weeks, $months ] as $i => $set ) {
			$this->assertSame( [ 36500, 73000 ][ $i ], array_sum( array_column( array_column( $set['rows'], 'sum' ), 'expense' ) ), 'Không mất ngày nào.' );
		}
		$this->assertSame( [], AdsMetrics::buckets( [] )['rows'] );
	}

	public function test_without_permission_it_switches_itself_off(): void {
		$this->denied = true;
		$settings     = self::settings();
		$shopee       = $this->shopee();
		$ctx          = $shopee->context();
		$this->assertTrue( ( new AdsSync( $ctx, $settings, self::NOW ) )->run() );
		$this->assertFalse( $settings->get( 'ads_sync' ) );
		$this->assertArrayHasKey( 'ads_permission', $ctx->notifier->all() );
		$asked = count( $shopee->calls );
		( new AdsSync( $ctx, $settings, self::NOW ) )->run();
		$this->assertCount( $asked, $shopee->calls, 'Đã tắt thì không hỏi nữa.' );
	}

	public function test_the_owner_is_told_once(): void {
		$this->balance = 15000.0;
		$settings      = self::settings( [ 'ads_cap_day' => 9000, 'ads_cap_month' => 200000 ] );
		$ctx           = $this->shopee()->context();
		( new AdsSync( $ctx, $settings, self::NOW ) )->run();
		$alerts = $ctx->notifier->all();
		$this->assertSame( [ 'ads_balance', 'ads_cap_day' ], array_keys( $alerts ), 'Mỗi ngày tiêu 10.000 ₫, số dư 15.000 ₫, tháng mới 90.000 ₫.' );
		$this->assertStringContainsString( 'hạn mức ngày 9.000 ₫', $alerts['ads_cap_day']['message'] );
		$this->assertCount( 2, $GLOBALS['opl_test_mail'] );
		( new AdsSync( $ctx, $settings, self::NOW + 3600 ) )->run();
		$this->assertCount( 2, $GLOBALS['opl_test_mail'], 'Cùng một chuyện thì không gửi email lại mỗi giờ.' );
		$this->balance = 900000.0;
		$settings->update( [ 'ads_cap_day' => 0 ] );
		( new AdsSync( $ctx, $settings, self::NOW + 7200 ) )->run();
		$this->assertSame( [], $ctx->notifier->all() );
	}

	/** Ngoài ads_write() (xem AdsAdviceTest), không có đường nào khác để sửa quảng cáo hay tiêu tiền. */
	public function test_no_other_path_can_write_ads(): void {
		$paths = array_merge( Client::READ_GET_PATHS, Client::READ_POST_PATHS, Client::WRITE_PATHS, array_keys( Client::CATALOG_PATHS ) );
		$this->assertSame( [], preg_grep( '#/ads/(?!get_)#', $paths ) );
		foreach ( [ 'ads.rate_limit.exceed_shop_api', 'ads_rate_limit_shop_api', 'error_too_many_request' ] as $code ) {
			$this->assertTrue( ( new ApiException( $code, '' ) )->is_rate_limited(), $code );
		}
		$this->assertFalse( ( new ApiException( 'ads.campaign.error_daily_budget_range', '' ) )->is_rate_limited() );
	}
}
