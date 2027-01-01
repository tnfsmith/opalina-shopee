<?php

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Ads\AdsAgenda;
use Opalina\ShopeeSync\Ads\AdsAnswer;
use Opalina\ShopeeSync\Ads\AdsDiagnosis;
use Opalina\ShopeeSync\Ads\AdsEvidence;
use Opalina\ShopeeSync\Ads\AdsFit;
use Opalina\ShopeeSync\Ads\AdsFocus;
use Opalina\ShopeeSync\Ads\AdsKeywords;
use Opalina\ShopeeSync\Ads\AdsLifecycle;
use Opalina\ShopeeSync\Ads\AdsMarketFacts;
use Opalina\ShopeeSync\Ads\AdsPolicy;
use Opalina\ShopeeSync\Ads\AdsMetrics;
use Opalina\ShopeeSync\Ads\AdsPrompt;
use Opalina\ShopeeSync\Ads\AdsReport;
use Opalina\ShopeeSync\Ads\AdviceGuard;
use PHPUnit\Framework\TestCase;

/** Plugin tự tính, rồi đối chiếu câu trả lời của AI với chính những con số đó. */
final class AdsDiagnosisTest extends TestCase {

	const TODAY = '2026-12-22';

	private static function shop(): array {
		$shop              = [
			'kept_share'               => 0.4,
			'break_even_roas_at_least' => 4.0,
			'd90'                      => [ 'spent' => 10000000, 'sales' => 42000000, 'orders' => 140, 'views' => 500000, 'clicks' => 10000, 'ctr' => 2.0, 'order_rate' => 1.4, 'roas' => 4.2 ],
		];
		$shop['benchmark'] = AdsDiagnosis::benchmark( $shop );
		return $shop;
	}

	private static function campaign( array $more = [] ): array {
		return $more + [
			'name'            => 'Nhẫn Garnet',
			'status'          => 'ongoing',
			'item_id'         => 900,
			'budget'          => 200000,
			'roas_target'     => 6.0,
			'first_day'       => '2026-08-01',
			'break_even_roas' => 5.0,
			'd7'              => [ 'spent' => 1300000 ],
			'closed14'        => [ 'spent' => 2600000, 'sales' => 23400000, 'orders' => 60, 'views' => 100000, 'clicks' => 2000, 'ctr' => 2.0, 'order_rate' => 3.0, 'roas' => 9.0, 'roas_same_product' => 6.3 ],
		];
	}

	public function test_the_average_of_the_shop(): void {
		$this->assertSame( [ 'ctr' => 2.0, 'order_rate' => 1.4, 'cost_per_click' => 1000, 'ads_order_value' => 300000, 'cancel_percent' => 60.0 ], self::shop()['benchmark'] );
		$this->assertSame( [], AdsDiagnosis::benchmark( [ 'd90' => [ 'clicks' => 20, 'orders' => 1, 'order_rate' => 5.0 ] ] ), 'Ít số quá thì không có trung bình để so.' );
	}

	public function test_a_campaign_that_earns(): void {
		$check = AdsDiagnosis::campaign( self::campaign(), [ 'price_sold' => 390000 ], self::shop(), self::TODAY );
		$this->assertSame( [ 'đủ', AdsDiagnosis::PROFIT ], [ $check['data'], $check['result'] ] );
		$this->assertSame( [ 180, 43333, 78000, 6.3 ], [ $check['back_per_100'], $check['cost_per_order'], $check['cost_per_order_allowed'], $check['roas_safe'] ], 'ROAS an toàn: 80% của mục tiêu vẫn trên hòa vốn 5,0.' );
		$this->assertSame( [ 1300, 2340, 1.67 ], [ $check['cost_per_click'], $check['cost_per_click_allowed'], $check['order_rate_needed'] ] );
		$this->assertSame( [ 93, 70 ], [ $check['budget_used_percent'], $check['same_product_percent'] ] );
		$this->assertSame( [ 'more', 'keep', 'fix' ], $check['verdicts'] );
		$this->assertArrayNotHasKey( 'missing', $check );
	}

	public function test_few_orders_are_not_a_proof(): void {
		$few = [ 'spent' => 900000, 'sales' => 1200000, 'orders' => 4, 'views' => 30000, 'clicks' => 600, 'ctr' => 2.0, 'order_rate' => 0.67, 'roas' => 1.33 ];
		$row = self::campaign( [ 'closed14' => $few, 'd90' => $few, 'days_since_change' => 9 ] );
		$sum = AdsDiagnosis::campaign( $row, [], self::shop(), self::TODAY );
		$this->assertSame( AdsDiagnosis::LOSS, $sum['result'], 'ROAS 1,33 với 4 đơn: cộng sai số 64% vẫn dưới 5.' );
		$this->assertSame( 64, $sum['error_percent'] );
		$this->assertSame( 'tạm đủ', $sum['data'] );
		$this->assertStringContainsString( 'Mới đổi cài đặt 9 ngày trước', implode( ' ', $sum['missing'] ) );
		$this->assertStringContainsString( 'Mới có 4 đơn', implode( ' ', $sum['missing'] ) );
		$this->assertSame( [ 'stop', 'fix' ], $sum['verdicts'] );

		$row['d90']['roas'] = 3.9;
		$near               = AdsDiagnosis::campaign( $row, [], self::shop(), self::TODAY );
		$this->assertSame( AdsDiagnosis::UNSURE, $near['result'], 'ROAS 3,9 với 4 đơn có thể vẫn trên 5.' );
		$this->assertNotContains( 'more', $near['verdicts'] );

		$row['d90'] = [ 'spent' => 60000, 'sales' => 0, 'orders' => 0, 'clicks' => 30, 'roas' => 0.0 ];
		$start      = AdsDiagnosis::campaign( $row, [ 'price_sold' => 390000 ], self::shop(), self::TODAY );
		$this->assertSame( [ 'thiếu', AdsDiagnosis::UNSURE ], [ $start['data'], $start['result'] ] );
		$row['d90']['spent'] = 300000;
		$burn                = AdsDiagnosis::campaign( $row, [ 'price_sold' => 390000 ], self::shop(), self::TODAY );
		$this->assertSame( AdsDiagnosis::LOSS, $burn['result'], 'Tiêu quá 3 lần mức cho một đơn (78.000 ₫) mà không có đơn nào.' );
	}

	/** Như shop thật: đổi ROAS mục tiêu ngày 22/12 mà hẹn xem lại 05/01, khi 14 ngày đã chốt số còn lẫn trước lúc đổi. */
	public function test_the_day_to_look_back(): void {
		$row          = self::campaign( [ 'days_since_change' => 0 ] );
		$row['check'] = AdsDiagnosis::campaign( $row, [], self::shop(), self::TODAY );
		$this->assertSame( '2027-01-12', $row['check']['review_from'] );
		$this->assertSame( '2027-01-12', AdsDiagnosis::order( 'keep', $row, self::TODAY )['check_on'] );
		$this->assertSame( '', AdsDiagnosis::order( 'stop', $row, self::TODAY )['check_on'] );

		$late = self::campaign( [ 'days_since_change' => 15 ] );
		$this->assertSame( '2026-12-28', AdsDiagnosis::campaign( $late, [], self::shop(), self::TODAY )['review_from'] );
		$late['check'] = AdsDiagnosis::campaign( $late, [], self::shop(), self::TODAY );
		$this->assertSame( '2027-01-05', AdsDiagnosis::order( 'keep', $late, self::TODAY )['check_on'], 'Vẫn để yên ít nhất 14 ngày.' );
		$this->assertSame( '2027-01-12', AdsDiagnosis::order( 'more', $late, self::TODAY )['check_on'], 'Thêm tiền hôm nay là đổi cài đặt hôm nay.' );

		$old          = self::campaign( [ 'days_since_change' => 40 ] );
		$old['check'] = AdsDiagnosis::campaign( $old, [], self::shop(), self::TODAY );
		$this->assertArrayNotHasKey( 'review_from', $old['check'] );
		$this->assertArrayNotHasKey( 'review_from', AdsDiagnosis::campaign( [ 'status' => 'ended' ] + $row, [], self::shop(), self::TODAY ) );

		$new          = self::campaign(
			[
				'status'            => 'scheduled',
				'first_day'         => null,
				'd7'                => [],
				'closed14'          => [],
			]
		);
		$new['check'] = AdsDiagnosis::campaign( $new, [], self::shop(), self::TODAY );
		$this->assertSame( '2027-01-12', $new['check']['review_from'], 'Chưa chạy thì sớm nhất cũng từ hôm nay mới có số.' );
		$this->assertSame( 'Chưa có số liệu.', $new['check']['result_text'] );
		$this->assertSame( '2027-01-22', AdsDiagnosis::campaign( [ 'start_date' => '2027-01-01' ] + $new, [], self::shop(), self::TODAY )['review_from'], 'Hẹn giờ thì đếm từ ngày bắt đầu.' );
		$this->assertSame( '2027-01-12', AdsDiagnosis::order( 'wait', $new, self::TODAY )['check_on'] );
		$this->assertArrayNotHasKey( 'review_from', AdsDiagnosis::campaign( [ 'status' => 'ended' ] + $new, [], self::shop(), self::TODAY ) );

		$dossier = [
			'date'      => self::TODAY,
			'campaigns' => [ 21 => $row ],
			'products'  => [],
			'shop'      => self::shop(),
		];
		$review  = [
			'campaign_id' => 21,
			'verdict'     => 'keep',
			'why'         => 'Đang có lãi.',
			'do'          => 'Giữ nguyên.',
			'watch'       => 'Xem ROAS.',
			'check_on'    => '2027-01-05',
			'evidence'    => [ 'campaigns.21.closed14.roas' ],
		];
		$wrong   = AdsAnswer::errors( [ 'campaign_reviews' => [ $review ] ], $dossier, [ 'campaign_reviews' ] );
		$this->assertStringContainsString( '05/01/2027 quá sớm', (string) wp_json_encode( $wrong, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		$this->assertSame( [], AdsAnswer::errors( [ 'campaign_reviews' => [ [ 'check_on' => '2027-01-13' ] + $review ] ], $dossier, [ 'campaign_reviews' ] ) );
		$kept = AdsReport::campaign_reviews( [ $review ], $dossier )[0];
		$this->assertSame( '2027-01-12', $kept['check_on'], 'AI không sửa thì plugin dời ngày và nói rõ.' );
		$this->assertStringContainsString( 'AI hẹn xem lại ngày 05/01/2027; plugin dời sang 12/01/2027', $kept['note'] );
		$this->assertSame( '2027-01-12', AdsReport::campaign_reviews( [ [ 'check_on' => '' ] + $review ], $dossier )[0]['check_on'], 'AI quên hẹn thì plugin hẹn.' );
	}

	/** Như shop thật: chiến dịch chứng minh là lỗ, vừa hạ ROAS nên còn đang học: "Chờ số" 21 ngày mà không có mốc nào ở giữa. */
	public function test_the_emergency_stop(): void {
		$sum = [ 'spent' => 2600000, 'sales' => 7410000, 'orders' => 19, 'views' => 100000, 'clicks' => 2000, 'ctr' => 2.0, 'order_rate' => 0.95, 'roas' => 2.85 ];
		$row = self::campaign(
			[
				'closed14'          => $sum,
				'd90'               => $sum,
				'break_even_roas'   => 5.18,
				'days_since_change' => 0,
				'learning'          => true,
				'no_orders'         => [ 'from' => '2026-12-23', 'spent' => 0 ],
			]
		);
		$new = AdsDiagnosis::campaign( $row, [], self::shop(), self::TODAY );
		$this->assertSame( [ AdsDiagnosis::LOSS, [ 'wait', 'stop', 'fix' ], '2027-01-12', 5.18 ], [ $new['result'], $new['verdicts'], $new['review_from'], $new['roas_break_even'] ] );
		$this->assertSame( [ 75290, 226000, '2026-12-23', 0 ], [ $new['cost_per_order_allowed'], $new['stop_spend'], $new['stop_from'], $new['stop_spent'] ], 'Ba lần tiền tối đa cho một đơn.' );
		$this->assertArrayNotHasKey( 'stop_hit', $new );
		$this->assertSame( 'Tính từ 23/12/2026, tiêu tới 226.000 ₫ mà không có đơn nào thì tạm dừng ngay, không đợi ngày xem lại.', AdsDiagnosis::stop_text( $new ) );

		$row['no_orders']['spent'] = 150000;
		$this->assertSame( 'Từ 23/12/2026 đã tiêu 150.000 ₫, chưa có đơn. Tới 226.000 ₫ mà vẫn chưa có đơn nào thì tạm dừng ngay, không đợi ngày xem lại.', AdsDiagnosis::stop_text( AdsDiagnosis::campaign( $row, [], self::shop(), '2026-12-24' ) ) );

		$row['no_orders']['spent'] = 230000;
		$hit                       = AdsDiagnosis::campaign( $row, [], self::shop(), '2026-12-25' );
		$this->assertSame( [ true, [ 'stop' ] ], [ $hit['stop_hit'], $hit['verdicts'] ], 'Tới mốc thì chỉ còn dừng, dù đang học.' );
		$this->assertStringContainsString( 'đã tiêu 230.000 ₫ mà không có đơn nào, tới mốc 226.000 ₫. Tạm dừng ngay', AdsDiagnosis::stop_text( $hit ) );

		$this->assertSame( '', AdsDiagnosis::stop_text( AdsDiagnosis::campaign( self::campaign( [ 'no_orders' => [ 'from' => '2026-12-01', 'spent' => 900000 ] ] ), [], self::shop(), self::TODAY ) ), 'Đã chứng minh có lãi thì vài ngày vắng đơn không phải lý do để dừng.' );
		$this->assertSame( '', AdsDiagnosis::stop_text( AdsDiagnosis::campaign( [ 'status' => 'paused' ] + $row, [], self::shop(), self::TODAY ) ) );
		$never = AdsDiagnosis::campaign( [ 'loses_without_ads' => true ] + $row, [], self::shop(), self::TODAY );
		$this->assertSame( [ '', [ 'stop', 'fix' ] ], [ AdsDiagnosis::stop_text( $never ), $never['verdicts'] ], 'Có đơn cũng lỗ thì không chờ gì nữa.' );
		$this->assertArrayNotHasKey( 'roas_break_even', $never );

		$ahead = [ 'name' => 'Chưa chạy', 'status' => 'scheduled', 'item_id' => 900, 'start_date' => '2026-12-28', 'break_even_roas' => 5.0 ];
		$ahead = AdsDiagnosis::campaign( $ahead, [ 'price_sold' => 600000 ], self::shop(), self::TODAY );
		$this->assertSame( [ 360000, '2026-12-28', [ 'wait', 'fix' ] ], [ $ahead['stop_spend'], $ahead['stop_from'], $ahead['verdicts'] ], 'Hẹn giờ thì có mốc sẵn từ ngày bắt đầu.' );
	}

	public function test_money_since_the_last_order(): void {
		$days = [];
		foreach ( [ 1, 0, 1, 0, 0, 0 ] as $i => $orders ) {
			$days[ '2026-12-' . ( 17 + $i ) ] = [ 'expense' => 5000000, 'orders' => $orders ];
		}
		$read = static function ( array $changes ) use ( $days ): array {
			return array_values(
				AdsLifecycle::without_orders(
					$days,
					array_map(
						static function ( array $change ): array {
							return [ 'changed_at' => strtotime( $change[0] . ' 09:00:00 +07:00' ), 'field' => $change[1], 'old_value' => $change[2] ?? '7.00', 'new_value' => $change[3] ?? '6.00' ];
						},
						$changes
					)
				)
			);
		};
		$this->assertSame( [ '2026-12-20', 150000 ], $read( [] ), 'Từ hôm sau ngày có đơn gần nhất.' );
		$this->assertSame( [ '2026-12-22', 50000 ], $read( [ [ '2026-12-21', 'roas_target' ] ] ), 'Đổi ROAS thì đếm lại từ hôm sau.' );
		$this->assertSame( [ '2026-12-23', 0 ], $read( [ [ '2026-12-22', 'status', 'paused', 'ongoing' ] ] ), 'Bật lại cũng vậy.' );
		$this->assertSame( [ '2026-12-22', 50000 ], $read( [ [ '2026-12-21', 'status', 'ended', 'ongoing' ] ] ), 'Mở lại chiến dịch đã kết thúc cũng vậy.' );
		$this->assertSame( [ '2026-12-20', 150000 ], $read( [ [ '2026-12-22', 'budget' ], [ '2026-12-21', 'status', 'scheduled', 'ongoing' ], [ '2026-12-18', 'bidding' ] ] ), 'Đổi ngân sách không xóa số đã tiêu.' );
		$this->assertSame( [], AdsLifecycle::without_orders( [] ) );
		$phases = AdsLifecycle::phases( [ '2026-12-20' => array_fill_keys( AdsMetrics::FIELDS, 1 ), '2026-12-21' => array_fill_keys( AdsMetrics::FIELDS, 1 ) ], [ [ 'changed_at' => strtotime( '2026-12-21 09:00:00 +07:00' ), 'field' => 'roas_target', 'old_value' => '7.00', 'new_value' => '5.60' ] ] );
		$this->assertSame( 'roas_target 7 → 5,60', $phases[1]['started'] );
	}

	/** Như Dây Chuyền Bướm: Shopee ghi 6 đơn quảng cáo, mọi đơn của món đó đều bị hủy. */
	public function test_orders_that_were_all_cancelled_are_no_orders(): void {
		$placed = [ '2026-12-18' => [ 'placed' => 4, 'kept' => 0 ], '2026-12-20' => [ 'placed' => 2, 'kept' => 0 ] ];
		$some   = [ '2026-12-20' => [ 'placed' => 2, 'kept' => 1 ] ] + $placed;
		$this->assertTrue( AdsMetrics::all_cancelled( $placed, '2026-12-17', '2026-12-19' ) );
		$this->assertFalse( AdsMetrics::all_cancelled( $some, '2026-12-17', '2026-12-19' ), 'Đơn đặt tới 7 ngày sau khi bấm vẫn là đơn của quảng cáo đó.' );
		$this->assertFalse( AdsMetrics::all_cancelled( $placed, '2026-12-21', '2026-12-22' ), 'Không có đơn nào thì không nói được gì.' );
		$this->assertFalse( AdsMetrics::all_cancelled( [], '2026-12-17', '2026-12-19' ) );

		$sum = [ 'expense' => 60000000, 'orders' => 7, 'units' => 8, 'gmv' => 510000000, 'direct_orders' => 6, 'direct_units' => 6, 'direct_gmv' => 450000000, 'clicks' => 900 ];
		$cut = AdsMetrics::kept( $sum, $placed, '2026-12-17', '2026-12-20' );
		$this->assertSame( [ 60000000, 1, 2, 60000000, 0, 900 ], [ $cut['expense'], $cut['orders'], $cut['units'], $cut['gmv'], $cut['direct_orders'], $cut['clicks'] ], 'Đơn mua món khác thì giữ.' );
		$this->assertSame( $sum, AdsMetrics::kept( $sum, $some, '2026-12-17', '2026-12-20' ) );
		$this->assertSame( [], AdsMetrics::kept( [], $placed, '2026-12-17', '2026-12-20' ) );
		$max = AdsMetrics::kept( [ 'orders' => 3, 'gmv' => 900, 'direct_gmv' => 900 ], $placed, '2026-12-17', '2026-12-20' );
		$this->assertSame( [ 0, 0 ], [ $max['orders'], $max['gmv'] ], 'GMV Max không tách số đơn của chính món đó.' );

		$days = [];
		foreach ( [ 1, 0, 2, 0 ] as $i => $orders ) {
			$days[ '2026-12-' . ( 17 + $i ) ] = [ 'expense' => 5000000, 'orders' => $orders, 'direct_orders' => $orders, 'gmv' => $orders * 100, 'direct_gmv' => $orders * 100 ];
		}
		$this->assertSame( [ 'from' => '2026-12-17', 'spent' => 200000, 'cancelled' => 3 ], AdsLifecycle::without_orders( $days, [], $placed ) );
		$this->assertSame( [ 'from' => '2026-12-20', 'spent' => 50000 ], AdsLifecycle::without_orders( $days, [], $some ) );
	}

	public function test_what_shopee_counts_is_not_believed_when_everything_was_cancelled(): void {
		$sum   = [ 'spent' => 600000, 'sales' => 4500000, 'orders' => 6, 'views' => 40000, 'clicks' => 900, 'ctr' => 2.25, 'order_rate' => 0.67, 'roas' => 7.5, 'roas_same_product' => 7.5, 'cancelled_orders' => 6, 'cancelled_sales' => 4500000 ];
		$row   = self::campaign( [ 'closed14' => $sum, 'd28' => $sum, 'd90' => $sum, 'no_orders' => [ 'from' => '2026-12-10', 'spent' => 300000, 'cancelled' => 2 ] ] );
		$goods = [ 'price_sold' => 750000, 'cancel_percent' => 100.0 ];
		$check = AdsDiagnosis::campaign( $row, $goods, self::shop(), self::TODAY );
		$this->assertSame( [ AdsDiagnosis::LOSS, 6, 0, [ 'stop', 'fix' ] ], [ $check['result'], $check['cancelled_orders'], $check['back_per_100'], $check['verdicts'] ], 'Trước 0.27.3 ghi "Giữ" vì ROAS 7,50.' );
		$this->assertStringStartsWith( 'Shopee ghi 6 đơn, ROAS 7,50, nhưng tất cả đều bị hủy. Đã tiêu 600.000 ₫', $check['result_text'] );
		$this->assertStringContainsString( 'không giữ được đơn nào', $check['result_text'] );
		$this->assertStringContainsString( 'Shopee ghi 6 đơn của chính món này nhưng tất cả đều bị hủy', $check['signals'][0] );
		$this->assertArrayNotHasKey( 'cost_per_order', $check );
		$this->assertArrayNotHasKey( 'trend', $check );
		$this->assertStringContainsString( 'chưa có đơn (Shopee ghi 2 đơn nhưng đều bị hủy). Tới', AdsDiagnosis::stop_text( $check ) );

		$mixed = [ 'orders' => 9, 'sales' => 5100000, 'roas' => 8.5 ] + $sum;
		$check = AdsDiagnosis::campaign( self::campaign( [ 'closed14' => $mixed, 'd90' => $mixed ] ), $goods, self::shop(), self::TODAY );
		$this->assertStringStartsWith( 'Shopee ghi 9 đơn, ROAS 8,50, nhưng cả 6 đơn của chính món này đã bị hủy. Bỏ các đơn đó: ROAS 1,00 với 3 đơn', $check['result_text'] );

		$many  = [ 'spent' => 200000, 'orders' => 12, 'cancelled_orders' => 12 ] + $sum;
		$check = AdsDiagnosis::campaign( self::campaign( [ 'closed14' => $many, 'd90' => [ 'spent' => 900000 ] + $many ] ), $goods, self::shop(), self::TODAY );
		$this->assertSame( [ '90 ngày qua', AdsDiagnosis::LOSS ], [ $check['basis'], $check['result'] ], '12 đơn hủy hết trong 14 ngày thì xét cả 90 ngày.' );
		$check = AdsDiagnosis::campaign( self::campaign( [ 'closed14' => $many ] ), $goods, self::shop(), self::TODAY );
		$this->assertSame( [ AdsDiagnosis::PERIODS['closed14'], AdsDiagnosis::UNSURE ], [ $check['basis'], $check['result'] ], '90 ngày còn đơn giữ được thì không lấy số cũ che 14 ngày toàn đơn hủy.' );

		$plan = AdsDiagnosis::plan( self::product( [ 'ads_90' => $sum, 'ads_all' => $sum ] ), [], self::shop(), [] );
		$this->assertSame( [ 'wait', 0.0 ], [ $plan['can'], $plan['roas_expected'] ], 'Số cũ toàn đơn hủy thì không dự kiến ROAS 7,50.' );
		$this->assertStringContainsString( 'Shopee ghi 6 đơn của món này nhưng tất cả đều bị hủy', implode( ' ', $plan['reasons'] ) );
	}

	/** Như shop thật: tab Đề xuất vừa nói hòa vốn 4,16 vừa nói 4,10 cho cùng một chiến dịch. */
	public function test_one_break_even_number_for_a_campaign(): void {
		$row = self::campaign( [ 'break_even_roas_at_least' => 4.16 ] );
		unset( $row['break_even_roas'] );
		$row['check'] = AdsDiagnosis::campaign( $row, [], self::shop(), self::TODAY );
		$this->assertSame( 4.16, $row['check']['roas_break_even'] );
		$this->assertStringContainsString( 'dưới 4,16 thì tạm dừng', AdsDiagnosis::order( 'keep', $row, self::TODAY )['watch'] );

		$row  = self::campaign( [ 'cost_by_list_price' => true ] );
		$text = AdsDiagnosis::campaign( $row, [], self::shop(), self::TODAY )['result_text'];
		$this->assertStringContainsString( '5,00 (tính theo giá đang bán, vì chưa có đơn nào để lấy giá bán thực tế)', $text );
	}

	/** Như shop thật: hai chiến dịch đã kết thúc lúc phân tích, bốn tiếng sau chạy lại; trang vẫn hiện "giữ trạng thái đã kết thúc". */
	public function test_a_campaign_run_again_after_the_analysis(): void {
		$dossier = self::dossier();
		$ended   = [ 'campaign_id' => 2, 'name' => 'Bông tai ngọc trai', 'status' => 'ended', 'by' => AdsReport::BY_AI, 'verdict' => 'off', 'do' => 'Giữ ở trạng thái đã kết thúc.', 'lesson' => 'Bài học.', 'story' => 'Đã lỗ.', 'check_on' => '', 'evidence' => [ [ 'path' => 'x', 'text' => 'y' ] ] ];
		$ran     = [ 'campaign_id' => 1, 'name' => 'Nhẫn Garnet', 'status' => 'ongoing', 'by' => AdsReport::BY_AI, 'verdict' => 'keep', 'do' => 'Giữ.', 'check_on' => '2027-01-05' ];
		$body    = [ 'campaigns' => [ $ran, $ended ], 'next_ads' => [ [ 'item_id' => 901, 'decision' => 'run' ], [ 'item_id' => 902, 'decision' => 'run' ] ] ];

		$new = AdsReport::renewed( $body, $dossier );
		$this->assertSame( $ran, $new['campaigns'][0], 'Chiến dịch vẫn chạy thì lời AI giữ nguyên.' );
		$this->assertSame( [ AdsReport::BY_RULE, 'stop', 'Bài học.', 'Đã lỗ.' ], [ $new['campaigns'][1]['by'], $new['campaigns'][1]['verdict'], $new['campaigns'][1]['lesson'], $new['campaigns'][1]['story'] ] );
		$this->assertStringContainsString( 'Tạm dừng chiến dịch này', $new['campaigns'][1]['do'] );
		$this->assertStringContainsString( 'được chạy lại sau lần phân tích', $new['campaigns'][1]['note'] );
		$this->assertSame( [ [ 'campaign_id' => 2, 'name' => 'Bông tai ngọc trai', 'budget' => 200000, 'was' => 'ended', 'verdict' => 'stop' ] ], AdsReport::started( $body, $dossier ) );
		$this->assertSame( [ 2, null ], [ $new['next_ads'][0]['campaign_id'], $new['next_ads'][1]['campaign_id'] ?? null ], 'Món đã có chiến dịch thì không mở thêm.' );

		$this->assertTrue( AdsReport::reopened( $ended, 'scheduled' ) );
		$this->assertFalse( AdsReport::reopened( $ended, 'paused' ) );
		$this->assertFalse( AdsReport::reopened( [ 'verdict' => 'again', 'status' => 'paused' ], 'ongoing' ), 'Bật lại đúng như bản phân tích khuyên.' );
		$this->assertFalse( AdsReport::reopened( [ 'verdict' => 'off' ], 'ongoing' ), 'Bản cũ không ghi trạng thái thì không đoán.' );

		$missing = AdsReport::renewed( [ 'campaigns' => [ $ran ] ], $dossier );
		$this->assertSame( [ 2, AdsReport::BY_RULE, 'stop' ], [ $missing['campaigns'][1]['campaign_id'], $missing['campaigns'][1]['by'], $missing['campaigns'][1]['verdict'] ], 'Mở mới sau lần phân tích.' );
		$this->assertStringContainsString( 'chưa có chiến dịch này', $missing['campaigns'][1]['note'] );
		$this->assertSame( '', AdsReport::started( [ 'campaigns' => [ $ran ] ], $dossier )[0]['was'] );
		$this->assertSame( [], AdsReport::started( [], $dossier ), 'Chưa có bản phân tích thì không báo.' );
		$dossier['campaigns'][2]['status'] = 'ended';
		$this->assertSame( [], AdsReport::started( $body, $dossier ) );
		$this->assertSame( $ended, AdsReport::renewed( $body, $dossier )['campaigns'][1] );
	}

	public function test_the_day_to_look_back_does_not_move_on_every_day(): void {
		$dossier = self::dossier();
		$dossier['campaigns'][1]['check']['review_from'] = '2027-01-12';
		$old = [ 'campaign_id' => 1, 'status' => 'paused', 'by' => AdsReport::BY_AI, 'verdict' => 'off', 'check_on' => '' ];
		foreach ( [ '2026-12-23', '2026-12-30' ] as $day ) {
			$new = AdsReport::renewed( [ 'campaigns' => [ $old ] ], [ 'date' => $day ] + $dossier );
			$this->assertSame( [ 'more', '2027-01-12' ], [ $new['campaigns'][0]['verdict'], $new['campaigns'][0]['check_on'] ] );
		}
		unset( $dossier['campaigns'][1]['check']['review_from'] );
		$this->assertSame( self::TODAY, AdsReport::renewed( [ 'campaigns' => [ $old ] ], $dossier )['campaigns'][0]['check_on'], 'Đã đủ số để xét thì xét luôn.' );
	}

	/** Như shop thật: nhập tiền đóng gói sau khi phân tích, tab Đề xuất vẫn nói 4,83 còn tab Chiến dịch đã là 5,18. */
	public function test_the_report_tells_when_costs_changed(): void {
		$dossier = self::dossier();
		$rows    = static function ( float $even ): array {
			return [ [ 'campaign_id' => 1, 'name' => 'Nhẫn Garnet', 'check' => [ 'roas_break_even' => $even, 'roas_safe' => 6.3 ] ] ];
		};
		$this->assertSame( [], AdsReport::moved( [ 'campaigns' => $rows( 5.0 ) ], $dossier ) );
		$this->assertSame( [], AdsReport::moved( [ 'campaigns' => $rows( 4.9 ) ], $dossier ), 'Tỷ lệ hủy xê dịch mỗi ngày một ít thì thôi.' );
		$this->assertSame( [ [ 'name' => 'Nhẫn Garnet', 'safe' => false, 'from' => 4.6, 'to' => 5.0 ] ], AdsReport::moved( [ 'campaigns' => $rows( 4.6 ) ], $dossier ) );

		$old = [ [ 'campaign_id' => 1, 'name' => 'Nhẫn Garnet', 'check' => [ 'roas_safe' => 5.8 ] ] ];
		$this->assertSame( [ [ 'name' => 'Nhẫn Garnet', 'safe' => true, 'from' => 5.8, 'to' => 6.3 ] ], AdsReport::moved( [ 'campaigns' => $old ], $dossier ), 'Bản phân tích trước 0.27.2 chưa giữ mức hòa vốn.' );

		$next = [ 'next_ads' => [ [ 'item_id' => 902, 'name' => 'Mặt dây Moissanite', 'plan' => [ 'roas_break_even' => 4.0 ] ], [ 'item_id' => 903, 'name' => 'Không có số cũ' ] ] ];
		$this->assertSame( [ 'Mặt dây Moissanite' ], array_column( AdsReport::moved( $next, $dossier ), 'name' ) );

		$dossier['campaigns'][1]['loses_without_ads'] = true;
		$this->assertSame( 0.0, AdsReport::moved( [ 'campaigns' => $rows( 5.0 ) ], $dossier )[0]['to'], 'Nay có đơn cũng lỗ.' );
		$dossier['campaigns'][1]['status'] = 'ended';
		$this->assertSame( [], AdsReport::moved( [ 'campaigns' => $rows( 4.0 ) ], $dossier ), 'Đã kết thúc thì không cần nhắc.' );
		$this->assertSame( [], AdsReport::moved( [], $dossier ) );
	}

	public function test_what_the_plugin_wrote_follows_the_numbers_of_now(): void {
		$dossier = self::dossier();
		$old     = [
			'campaigns' => [
				[ 'campaign_id' => 1, 'name' => 'Nhẫn Garnet', 'by' => AdsReport::BY_RULE, 'verdict' => 'keep', 'watch' => 'ROAS dưới 4,20 thì tạm dừng.', 'check_on' => '2026-12-30' ],
				[ 'campaign_id' => 2, 'name' => 'Bông tai ngọc trai', 'by' => AdsReport::BY_AI, 'verdict' => 'stop', 'do' => 'Lời của AI.' ],
				[ 'campaign_id' => 9, 'name' => 'Không còn trong hồ sơ', 'by' => AdsReport::BY_RULE, 'verdict' => 'off' ],
			],
			'next_ads'  => [ [ 'item_id' => 902, 'roas' => 5.5, 'plan' => [ 'roas_break_even' => 4.2 ] ], [ 'item_id' => 903, 'plan' => [ 'roas_break_even' => 4.2 ] ] ],
		];
		$new     = AdsReport::renewed( $old, $dossier );
		$this->assertStringContainsString( 'dưới 5,00 thì tạm dừng', $new['campaigns'][0]['watch'] );
		$this->assertSame( [ 'more', '2026-12-30' ], [ $new['campaigns'][0]['verdict'], $new['campaigns'][0]['check_on'] ], 'Ngày đã hẹn thì giữ.' );
		$this->assertSame( array_slice( $old['campaigns'], 1 ), array_slice( $new['campaigns'], 1 ), 'Lời của AI giữ nguyên.' );
		$this->assertSame( [ 5.0, 5.0 ], array_column( array_column( $new['next_ads'], 'plan' ), 'roas_break_even' ) );
		$this->assertSame( [ null, 'skip', 'skip' ], [ $new['next_ads'][0]['decision'] ?? null, $new['next_ads'][1]['decision'], $new['next_ads'][1]['plan']['can'] ], 'Món nay hết hàng thì không bảo chạy nữa.' );
		$this->assertSame( [], AdsReport::renewed( [], $dossier ) );
	}

	/** Như shop thật 22/12: hai chiến dịch lỗ được mở lại sau hơn một tuần nghỉ, một cái y như cũ, một cái đổi ROAS mục tiêu. */
	public function test_a_losing_campaign_that_runs_again(): void {
		$sum  = [ 'spent' => 12000000, 'sales' => 12480000, 'orders' => 17, 'views' => 191000, 'clicks' => 5300, 'ctr' => 2.8, 'order_rate' => 0.32, 'roas' => 1.04 ];
		$row  = self::campaign( [ 'closed14' => [], 'd90' => $sum, 'd7' => [], 'restarted_days' => 0, 'budget' => 100000, 'no_orders' => [ 'from' => '2026-12-23', 'spent' => 0 ] ] );
		$same = [ 'same_settings' => true ] + $row;
		$old  = AdsDiagnosis::campaign( $same, [], self::shop(), self::TODAY );
		$this->assertSame( [ AdsDiagnosis::LOSS, [ 'stop', 'fix' ], 'đủ', '2027-01-12' ], [ $old['result'], $old['verdicts'], $old['data'], $old['review_from'] ], 'Y như cũ mà đã lỗ thì không có "Chờ số".' );
		$this->assertStringContainsString( 'Chiến dịch chạy lại với đúng cài đặt cũ, nên kết luận này vẫn dùng được.', $old['result_text'] );
		$this->assertSame( 'Bấm mà không mua', $old['weak_point'] );
		$this->assertArrayNotHasKey( 'budget_used_percent', $old, 'Tuần qua đang nghỉ nên không tiêu, không phải vì ít người thấy.' );

		$new          = [ 'new_settings_days' => 0, 'days_since_change' => 0, 'learning' => true ] + $row;
		$new['check'] = AdsDiagnosis::campaign( $new, [], self::shop(), self::TODAY );
		$this->assertSame( [ AdsDiagnosis::LOSS, [ 'wait', 'stop', 'fix' ] ], [ $new['check']['result'], $new['check']['verdicts'] ] );
		$this->assertStringContainsString( 'Đây là kết quả của cài đặt cũ; cài đặt mới chạy từ hôm nay', $new['check']['result_text'] );
		$this->assertStringContainsString( 'không thêm tiền; tới mốc dừng khẩn thì dừng.', AdsDiagnosis::order( 'wait', $new, self::TODAY )['do'] );
		$this->assertSame( 'wait', AdsDiagnosis::campaign( [ 'new_settings_days' => 12 ] + $row, [], self::shop(), self::TODAY )['verdicts'][0], 'Qua 7 ngày học vẫn được thử tới khi có số mới.' );
		$this->assertSame( 'stop', AdsDiagnosis::campaign( [ 'new_settings_days' => 21 ] + $row, [], self::shop(), self::TODAY )['verdicts'][0] );
		$this->assertSame( [ 'stop' ], AdsDiagnosis::campaign( [ 'no_orders' => [ 'from' => '2026-12-23', 'spent' => 9000000 ] ] + $new, [], self::shop(), self::TODAY )['verdicts'], 'Tới mốc dừng khẩn thì dừng, dù cài đặt mới.' );
	}

	public function test_all_orders_cancelled_is_the_worst_point(): void {
		$sum = [ 'spent' => 1673000, 'sales' => 16514000, 'orders' => 6, 'cancelled_orders' => 5, 'cancelled_sales' => 14860000, 'views' => 19000, 'clicks' => 222, 'ctr' => 1.18, 'order_rate' => 2.7, 'roas' => 9.87 ];
		$row = self::campaign( [ 'closed14' => [], 'd90' => $sum, 'd7' => [] ] );
		$row['check'] = AdsDiagnosis::campaign( $row, [ 'price_min' => 2990000 ], self::shop(), self::TODAY );
		$this->assertSame( [ 0, 'Đặt rồi hủy' ], [ $row['check']['budget_used_percent'], $row['check']['weak_point'] ] );
		$this->assertStringContainsString( 'Đơn của món này lại bị hủy hết thì tạm dừng, dù ROAS Shopee ghi cao.', AdsDiagnosis::order( 'fix', $row, self::TODAY )['watch'] );
	}

	public function test_the_price_of_today_is_told(): void {
		$row = self::campaign( [ 'price_now' => 399000, 'price_sold' => 216000 ] );
		$this->assertStringContainsString( 'mức hòa vốn 5 (tính theo giá đang bán 399.000 ₫, vì mới bán được ít món, lúc đó giá trung bình 216.000 ₫)', str_replace( '5,00', '5', AdsDiagnosis::campaign( $row, [], self::shop(), self::TODAY )['result_text'] ) );
		$this->assertSame( [ 399000, 216000, 90000, 5 ], [ AdsDiagnosis::price( [ 'price_now' => 399000, 'price_sold' => 216000, 'price_min' => 90000 ] ), AdsDiagnosis::price( [ 'price_sold' => 216000, 'price_min' => 90000 ] ), AdsDiagnosis::price( [ 'price_min' => 90000 ] ), AdsDiagnosis::price( [], 5 ) ] );
	}

	/** Dòng "Số liệu" của món "Không chạy" phải theo số hôm nay, và mức hòa vốn đổi thì trang phải nhắc. */
	public function test_products_left_out_follow_the_numbers_of_today(): void {
		$dossier = self::dossier();
		$never   = AdsDiagnosis::plan( self::product( [ 'break_even_roas' => 35.51, 'shopee_roas' => [ 'high' => 9.4 ] ] ), [], self::shop(), [] );
		$this->assertSame( [ 'skip', 35.51 ], [ $never['can'], $never['roas_break_even'] ] );
		$body = static function ( string $decision, array $plan ): array {
			return [ 'next_ads' => [ [ 'item_id' => 902, 'name' => 'Dây trơn', 'decision' => $decision, 'why' => 'x', 'plan' => $plan ] ] ];
		};
		$dossier['products'][902]['plan']            = [ 'reasons' => [ 'Mức hòa vốn ROAS 36,15 cao hơn hẳn mức cao nhất Shopee gợi ý (9,40): chạy kiểu nào cũng lỗ.' ], 'roas_break_even' => 36.15 ] + $never;
		$dossier['products'][902]['break_even_roas'] = 36.15;

		$row = AdsReport::renewed( $body( 'skip', $never ), $dossier )['next_ads'][0];
		$this->assertStringContainsString( '36,15', $row['plan']['reasons'][0] );
		$this->assertArrayNotHasKey( 'note', $row );
		$this->assertSame( [], AdsReport::moved( $body( 'skip', $never ), $dossier ), 'Lệch dưới 5% thì không nhắc.' );

		$row = AdsReport::renewed( $body( 'run', [ 'can' => 'run', 'roas_break_even' => 5.0 ] ), $dossier )['next_ads'][0];
		$this->assertSame( 'skip', $row['decision'], 'Hôm nay không chạy được nữa thì không bảo mở chiến dịch.' );
		$this->assertStringContainsString( 'Lúc phân tích ghi "Chạy ngay"', $row['note'] );
		$this->assertSame( [], AdsAgenda::build( [ 'next_ads' => [ $row ] ], [], [], self::TODAY ) );
		$this->assertNotSame( [], AdsAgenda::build( [ 'next_ads' => [ [ 'decision' => 'run' ] + $row ] ], [], [], self::TODAY ) );

		$dossier['products'][902]['plan']            = [ 'can' => 'wait', 'reasons' => [ 'Điểm nên chạy 30/100.' ], 'roas_break_even' => 8.2 ];
		$dossier['products'][902]['break_even_roas'] = 8.2;
		$row = AdsReport::renewed( $body( 'skip', $never ), $dossier )['next_ads'][0];
		$this->assertSame( 'skip', $row['decision'], 'Lời của AI thì giữ, chỉ ghi chú.' );
		$this->assertStringContainsString( 'theo số hôm nay thì không còn như vậy', $row['note'] );
		$this->assertSame( [ [ 'name' => 'Dây trơn', 'safe' => false, 'from' => 35.51, 'to' => 8.2 ] ], AdsReport::moved( $body( 'skip', $never ), $dossier ) );
	}

	/** Mức hòa vốn đã gồm phần đơn bị hủy: so với ROAS đã bỏ đơn hủy là trừ hai lần. */
	public function test_cancelled_orders_are_not_counted_twice(): void {
		foreach ( [
			'Ngày 12/01/2027: nếu ROAS sau khi loại đơn hủy của 14 ngày đã chốt dưới 7,32 thì tạm dừng.',
			'Bỏ các đơn bị hủy ra, ROAS từ 7,32 trở lên thì giữ.',
		] as $twice ) {
			$this->assertTrue( AdsAnswer::counts_cancelled_twice( $twice ), $twice );
		}
		foreach ( [
			'ROAS 14 ngày đã chốt số dưới 7,32 thì tạm dừng; từ 9,20 trở lên thì có thể thêm tối đa 20% ngân sách. Đơn của món này lại bị hủy hết thì tạm dừng, dù ROAS Shopee ghi cao.',
			'ROAS sau khi bỏ đơn hủy chỉ còn 0,99, dưới hòa vốn 7,32.',
			'Đối chiếu riêng các đơn dây chuyền bị hủy. ROAS dưới 5 thì dừng.',
			'',
		] as $fine ) {
			$this->assertFalse( AdsAnswer::counts_cancelled_twice( $fine ), $fine );
		}
		$dossier = self::dossier();
		$review  = [ 'campaign_id' => 1, 'verdict' => 'keep', 'why' => 'ROAS 9 trên mức hòa vốn 5.', 'do' => 'Giữ nguyên.', 'watch' => 'ROAS sau khi loại đơn hủy dưới 5,00 thì tạm dừng.', 'check_on' => '2027-01-05', 'evidence' => [ 'campaigns.1.closed14.roas' ] ];
		$errors  = AdsAnswer::errors( [ 'campaign_reviews' => [ $review ] ], $dossier, [ 'campaign_reviews' ] );
		$this->assertStringContainsString( 'Mức hòa vốn đã gồm phần đơn bị hủy', (string) wp_json_encode( $errors, JSON_UNESCAPED_UNICODE ) );
		$fixed = array_column( AdsReport::campaign_reviews( [ $review ], $dossier ), null, 'campaign_id' )[1];
		$this->assertSame( 'keep', $fixed['verdict'] );
		$this->assertStringContainsString( 'ROAS 14 ngày đã chốt số dưới 5,00 thì tạm dừng', $fixed['watch'] );
		$this->assertStringContainsString( 'plugin viết lại mốc', $fixed['note'] );
	}

	/** Mặt dây thật: ngân sách 200.000, lên 300.000 ngày 19/12, 665.291 ngày 20/12. */
	public function test_the_budget_of_last_week_follows_its_changes(): void {
		$at      = static function ( string $time ): int {
			return (int) strtotime( $time . ' +07:00' );
		};
		$changes = [
			[ 'changed_at' => $at( '2026-12-22 11:10' ), 'field' => 'roas_target', 'old_value' => '7', 'new_value' => '9' ],
			[ 'changed_at' => $at( '2026-12-20 12:01' ), 'field' => 'budget', 'old_value' => '30000000', 'new_value' => '66529100' ],
			[ 'changed_at' => $at( '2026-12-19 15:14' ), 'field' => 'budget', 'old_value' => '20000000', 'new_value' => '30000000' ],
		];
		$this->assertSame( 2 * 66529100 + 30000000 + 4 * 20000000, AdsLifecycle::budget_between( 66529100, $changes, '2026-12-15', '2026-12-21' ) );
		$this->assertSame( 7 * 10000000, AdsLifecycle::budget_between( 10000000, [], '2026-12-15', '2026-12-21' ) );
		$changes[2]['old_value'] = '0';
		$this->assertSame( 0, AdsLifecycle::budget_between( 66529100, $changes, '2026-12-15', '2026-12-21' ), 'Có ngày không giới hạn thì không tính được.' );
		$row = self::campaign( [ 'd7' => [ 'spent' => 1200000 ], 'd7_budget' => 2400000, 'budget' => 665291 ] );
		$this->assertSame( 50, AdsDiagnosis::campaign( $row, [], self::shop(), self::TODAY )['budget_used_percent'] );
	}

	public function test_an_ended_campaign_has_no_day_to_look_back(): void {
		$dossier = self::dossier();
		$review  = [ 'campaign_id' => 1, 'verdict' => 'off', 'why' => 'Đã xong.', 'check_on' => '2027-01-13' ];
		$dossier['campaigns'][1]['status']            = 'ended';
		$dossier['campaigns'][1]['check']['verdicts'] = [ 'off' ];
		$this->assertSame( '', AdsReport::campaign_reviews( [ $review ], $dossier )[0]['check_on'] );
	}

	public function test_the_floor_of_the_product_comes_before_the_floor_of_the_shop(): void {
		$this->assertSame( 2.2, AdsDiagnosis::bar( [ 'break_even_roas_at_least' => 2.2 ], self::shop() ) );
		$this->assertSame( 5.0, AdsDiagnosis::bar( [ 'break_even_roas' => 5.0, 'break_even_roas_at_least' => 2.2 ], self::shop() ) );
		$this->assertSame( 4.0, AdsDiagnosis::bar( [], self::shop() ) );
		$row = self::campaign( [ 'break_even_roas_at_least' => 2.18 ] );
		unset( $row['break_even_roas'] );
		$row['closed14']['roas'] = 2.85;
		$this->assertNotSame( AdsDiagnosis::LOSS, AdsDiagnosis::campaign( $row, [], self::shop(), self::TODAY )['result'], 'Món ít bị hủy không bị gọi là lỗ chỉ vì món khác hay bị hủy.' );
	}

	public function test_a_report_of_the_old_formula_is_told(): void {
		$this->assertTrue( AdsReport::is_outdated( [ 'headline' => 'Cũ' ] ) );
		$this->assertFalse( AdsReport::is_outdated( [ 'formula' => AdsReport::FORMULA ] ) );
	}

	public function test_without_cost_prices_only_a_loss_is_sure(): void {
		$row = self::campaign( [ 'profit_unknown' => 'chưa nhập giá vốn' ] );
		unset( $row['break_even_roas'] );
		$check = AdsDiagnosis::campaign( $row, [], self::shop(), self::TODAY );
		$this->assertSame( [ AdsDiagnosis::UNKNOWN, 'tạm đủ', [ 'keep', 'wait', 'fix' ] ], [ $check['result'], $check['data'], $check['verdicts'] ] );
		$this->assertStringContainsString( 'chưa nhập giá vốn', $check['missing'][0] );
		$row['closed14']['roas'] = 2.0;
		$this->assertSame( AdsDiagnosis::LOSS, AdsDiagnosis::campaign( $row, [], self::shop(), self::TODAY )['result'], 'Dưới mức thấp nhất của shop thì lỗ dù giá vốn bằng 0.' );
	}

	public function test_where_buyers_drop_off(): void {
		$row   = self::campaign( [ 'd7' => [ 'spent' => 280000 ], 'roas_target' => 12.0, 'closed14' => [ 'spent' => 4000000, 'sales' => 2400000, 'orders' => 12, 'views' => 200000, 'clicks' => 2000, 'ctr' => 1.0, 'order_rate' => 0.6, 'roas' => 0.6 ] ] );
		$check = AdsDiagnosis::campaign( $row, [ 'shopee_roas' => [ 'high' => 9.0 ], 'cancel_percent' => 82.0 ], self::shop(), self::TODAY );
		$this->assertSame( 'Ít người thấy', $check['weak_point'], 'Chỉ tiêu 20% ngân sách là chỗ nặng nhất.' );
		$said = implode( ' ', $check['signals'] );
		foreach ( [ 'cao hơn mức cao nhất Shopee gợi ý (9,00)', '100 lượt xem có 1,00 lượt bấm', 'Mỗi lượt bấm tốn 2.000 ₫, cả shop 1.000 ₫', '100 lượt bấm ra 0,60 đơn, cả shop 1,40', '200.000 ₫', '82,00% tiền đơn' ] as $part ) {
			$this->assertStringContainsString( $part, $said );
		}
		$paused = AdsDiagnosis::campaign( [ 'status' => 'paused' ] + $row, [], self::shop(), self::TODAY );
		$this->assertSame( [ 'off', 'fix' ], $paused['verdicts'], 'Đang tạm dừng mà lỗ thì không được khuyên chạy lại.' );
		$this->assertArrayNotHasKey( 'budget_used_percent', $paused );
		$ended = AdsDiagnosis::campaign( [ 'status' => 'ended', 'all' => $row['closed14'] ] + $row, [], self::shop(), self::TODAY );
		$this->assertSame( [ [ 'off' ], 'cả thời gian đã chạy' ], [ $ended['verdicts'], $ended['basis'] ] );
	}

	private static function product( array $more = [] ): array {
		return $more + [
			'name'            => 'Mặt dây Moissanite',
			'stock'           => 20,
			'price_sold'      => 600000,
			'sold_90'         => 12,
			'reviews'         => 20,
			'rating'          => 4.9,
			'break_even_roas' => 5.0,
			'shopee_roas'     => [ 'low' => 5.0, 'mid' => 7.0, 'high' => 10.0 ],
			'shopee_budget'   => [ 'min' => 50000, 'suggested' => 150000, 'max' => 900000 ],
			'listing'         => [ 'problems' => [] ],
			'fit'             => [ 'score' => 80 ],
		];
	}

	public function test_settings_for_a_product(): void {
		$plan = AdsDiagnosis::plan( self::product(), [], self::shop(), [] );
		$this->assertSame( [ 'run', 'gmv_max_roas', 6.3, 6.3 ], [ $plan['can'], $plan['bidding'], $plan['roas_safe'], $plan['roas_suggest'] ] );
		$this->assertSame( [ 100000, 100000, 120000, 360000, 1400000, 12 ], [ $plan['budget_min'], $plan['budget_suggest'], $plan['cost_per_order_allowed'], $plan['stop_spend'], $plan['test_cost'], $plan['orders_needed'] ], 'Shopee báo 50.000 ₫ nhưng từ 2026 thấp nhất là 100.000 ₫.' );
		$this->assertSame( [ 8.4, 'tỷ lệ mua và giá mỗi lượt bấm trung bình của shop' ], [ $plan['roas_expected'], $plan['expected_from'] ] );
		$steps = AdsDiagnosis::checkpoints( $plan );
		$this->assertSame( [ 3, 7, 14 ], array_column( $steps, 'day' ) );
		$this->assertStringContainsString( '360.000 ₫ mà không có đơn nào', $steps[1]['text'] );
		$this->assertStringContainsString( 'từ 12 đơn (mỗi đơn tốn không quá 120.000 ₫)', $steps[2]['text'] );
		$this->assertStringContainsString( 'đừng hạ ROAS mục tiêu, vì 6,30 đã là mức thấp nhất để không lỗ', $steps[1]['text'] );
		$this->assertStringContainsString( 'hạ ROAS mục tiêu tối đa 20%, nhưng không dưới 6,30.', AdsDiagnosis::checkpoints( $plan, 0, 8.0 )[1]['text'] );
		$this->assertStringContainsString( 'nửa ngân sách thì xem lại ảnh bìa, giá', AdsDiagnosis::checkpoints( $plan, 0, 0.0, true )[1]['text'], 'GMV Max tự động không có ROAS mục tiêu để hạ.' );

		$floor = self::product();
		unset( $floor['break_even_roas'] );
		$plan = AdsDiagnosis::plan( $floor, [], self::shop(), [ 'budget_max' => 300000 ] );
		$this->assertSame( [ 4.0, true, 5.0 ], [ $plan['roas_break_even'], $plan['roas_is_floor'], $plan['roas_safe'] ] );

		$new = AdsDiagnosis::plan( self::product( [ 'days_on_shopee' => 10 ] ), [], self::shop(), [] );
		$this->assertSame( 'gmv_max_auto', $new['bidding'], 'Món mới chưa có số thì để Shopee tự tìm khách trước.' );
	}

	public function test_products_that_should_not_be_advertised(): void {
		$can = static function ( array $more, array $campaigns = [] ): string {
			return AdsDiagnosis::plan( self::product( $more ), $campaigns, self::shop(), [] )['can'];
		};
		$this->assertSame( 'skip', $can( [ 'stock' => 0 ] ) );
		$this->assertSame( 'skip', $can( [ 'on_sale' => false ] ) );
		foreach ( [ 'đang duyệt' => 'Shopee đang duyệt bài, chờ duyệt xong.', 'đã ẩn' => 'Bài đang ẩn trên Shopee.', 'bị khóa' => 'Bài đang bị Shopee khóa.', 'shopee đã xóa' => 'Không còn đăng bán.' ] as $state => $why ) {
			$off = self::product( [ 'on_sale' => false, 'listing_state' => $state ] );
			$this->assertSame( [ $why ], AdsDiagnosis::plan( $off, [], self::shop(), [] )['reasons'] );
			$this->assertSame( $why, AdviceGuard::unfit( $off ) );
			$this->assertSame( rtrim( $why, '.' ), AdsFit::score( $off )['points'][0][1] );
		}
		$this->assertSame( 'skip', $can( [ 'loses_without_ads' => true ] ) );
		$this->assertSame( 'skip', $can( [ 'break_even_roas' => 13.0 ] ), 'Hòa vốn cao hơn 125% mức Shopee làm được.' );
		$this->assertSame( 'wait', $can( [ 'break_even_roas' => 11.0 ] ), 'Mức an toàn 13,8 cao quá, quảng cáo không hiện.' );
		$this->assertSame( 'wait', $can( [ 'price_sold' => 150000 ] ), 'Giá thấp quá: ROAS dự kiến 2,1.' );
		$this->assertSame( 'wait', $can( [ 'fit' => [ 'score' => 30 ] ] ) );
		$this->assertSame( 'fix', $can( [ 'stock' => 3 ] ) );
		$this->assertSame( 'fix', $can( [ 'listing' => [ 'problems' => [ 'ít ảnh', 'chưa có video' ] ] ] ) );
		$this->assertSame( 'fix', $can( [ 'ads_all' => [ 'spent' => 2000000, 'orders' => 6, 'roas' => 3.2, 'clicks' => 900, 'order_rate' => 0.67 ] ] ), 'Đã chạy và lỗ.' );
		$this->assertSame( 'running', $can( [ 'campaigns' => [ 7 ] ], [ 7 => [ 'status' => 'ongoing' ] ] ) );
		$this->assertSame( 'paused', $can( [ 'campaigns' => [ 7 ] ], [ 7 => [ 'status' => 'paused' ] ] ) );
		$this->assertSame( 'run', $can( [ 'campaigns' => [ 7 ] ], [ 7 => [ 'status' => 'ended' ] ] ) );
	}

	/** Hồ sơ nhỏ nhưng đủ phần, có số plugin tính. */
	private static function dossier(): array {
		$shop      = self::shop();
		$campaigns = [
			1 => self::campaign( [ 'item_id' => 900 ] ),
			2 => self::campaign( [ 'name' => 'Bông tai ngọc trai', 'item_id' => 901, 'closed14' => [ 'spent' => 3000000, 'sales' => 4500000, 'orders' => 15, 'views' => 100000, 'clicks' => 2000, 'ctr' => 2.0, 'order_rate' => 0.75, 'roas' => 1.5 ] ] ),
		];
		$products  = [
			900 => self::product( [ 'name' => 'Nhẫn Garnet bạc S925', 'campaigns' => [ 1 ] ] ),
			901 => self::product( [ 'name' => 'Bông tai ngọc trai biển', 'campaigns' => [ 2 ] ] ),
			902 => self::product(),
			903 => self::product( [ 'name' => 'Dây chuyền hết hàng', 'stock' => 0 ] ),
		];
		foreach ( $campaigns as $id => $row ) {
			$campaigns[ $id ]['check'] = AdsDiagnosis::campaign( $row, $products[ $row['item_id'] ], $shop, self::TODAY );
		}
		foreach ( $products as $id => $row ) {
			$products[ $id ]['plan'] = AdsDiagnosis::plan( $row, $campaigns, $shop, [] );
		}
		return [
			'date'      => self::TODAY,
			'limits'    => [ 'shopee_budget_min' => 100000 ],
			'account'   => [ 'daily_budget_of_all_ads' => 400000 ],
			'flagships' => [ [ 'item_id' => 902, 'name' => 'Mặt dây Moissanite' ] ],
			'shop'      => $shop,
			'campaigns' => $campaigns,
			'products'  => $products,
			'market'    => [ 'products' => [ 902 => [ 'query' => 'mặt dây', 'sources' => [ [ 'title' => 'Shop A', 'url' => 'https://a.vn/x', 'snippet' => 'Mặt dây moissanite bạc giá từ 450k đến 1,2 triệu, phổ biến 650.000đ' ] ] ] ] ],
		];
	}

	private static function answer(): array {
		return [
			'headline'         => 'Bông tai ngọc trai đang lỗ, dừng trước.',
			'summary'          => [ 'Bông tai ngọc trai tiêu 3.000.000 ₫ được 15 đơn, ROAS 1,5.' ],
			'strategy'         => 'Dừng Bông tai ngọc trai, dồn sang Mặt dây Moissanite.',
			'campaign_reviews' => [
				[ 'campaign_id' => 1, 'verdict' => 'keep', 'why' => 'ROAS 9 trên mức hòa vốn 5.', 'do' => 'Giữ ngân sách 200.000 ₫/ngày.', 'watch' => 'Ngày 05/01/2027: ROAS dưới 5 thì tạm dừng.', 'check_on' => '2027-01-05', 'story' => 'Lãi đều.', 'evidence' => [ 'campaigns.1.closed14.roas', 'campaigns.1.check.back_per_100' ] ],
				[ 'campaign_id' => 2, 'verdict' => 'stop', 'why' => 'ROAS 1,5, mức hòa vốn 5.', 'do' => 'Tạm dừng ngay.', 'watch' => 'Sửa trang xong mới xét lại.', 'check_on' => '2027-01-05', 'story' => 'Lỗ.', 'evidence' => [ 'campaigns.2.closed14.roas' ] ],
			],
			'flagships'        => [ [ 'item_id' => 902, 'ready' => 'yes', 'why' => 'Bán 12 món trong 90 ngày.', 'do' => [ 'Mở chiến dịch riêng' ], 'goal' => 'Từ 12 đơn sau 14 ngày.', 'evidence' => [ 'products.902.sold_90' ] ] ],
			'next_ads'         => [ [ 'item_id' => 902, 'role' => 'main', 'decision' => 'run', 'why' => 'ROAS dự kiến 8,4 trên hòa vốn 5.', 'type' => 'single', 'bidding' => 'roas', 'budget' => 100000, 'roas' => 6.3, 'from' => '2026-12-23', 'to' => null, 'evidence' => [ 'products.902.plan.roas_expected' ] ] ],
			'actions'          => [ [ 'action' => 'pause', 'campaign_id' => 2, 'title' => 'Dừng Bông tai ngọc trai', 'why' => 'ROAS 1,5 dưới hòa vốn 5.', 'evidence' => [ 'campaigns.2.closed14.roas' ] ] ],
		];
	}

	private static function said( array $answer ): string {
		$said = [];
		foreach ( AdsAnswer::errors( $answer, self::dossier(), array_keys( $answer ) ) as $error ) {
			$said[] = $error['part'] . '#' . $error['no'] . ' ' . $error['text'];
		}
		return implode( "\n", $said );
	}

	public function test_a_good_answer_has_no_mistakes(): void {
		$this->assertSame( '', self::said( self::answer() ) );
	}

	public function test_mistakes_are_named_one_by_one(): void {
		$bad = self::answer();
		$bad['campaign_reviews'][1]['verdict'] = 'more';
		$this->assertStringContainsString( 'campaign_reviews#2 Nhận định "more" trái với số liệu', self::said( $bad ) );

		$bad = self::answer();
		unset( $bad['campaign_reviews'][1] );
		$this->assertStringContainsString( 'campaign_reviews#0 Thiếu chiến dịch "Bông tai ngọc trai"', self::said( $bad ) );

		$bad                                = self::answer();
		$bad['campaign_reviews'][0]['why'] = 'Tiêu 3.000.000 ₫ và ROAS 7,7.';
		$this->assertStringContainsString( 'Số là của chiến dịch hoặc sản phẩm khác: 3.000.000', self::said( $bad ) );
		$this->assertStringContainsString( 'Không có mức ROAS nào là 7,7', self::said( $bad ) );

		$bad                                    = self::answer();
		$bad['campaign_reviews'][0]['check_on'] = '2026-12-01';
		$bad['campaign_reviews'][0]['evidence'] = [ 'campaigns.2.closed14.roas', 'campaigns.1.closed14.lai' ];
		$said                                   = self::said( $bad );
		$this->assertStringContainsString( '01/12/2026 không hợp lý', $said );
		$this->assertStringContainsString( 'Đường dẫn không có trong hồ sơ: campaigns.1.closed14.lai', $said );
		$this->assertStringContainsString( 'không có con số nào của chính chiến dịch này', $said );

		$bad                          = self::answer();
		$bad['next_ads'][0]['roas']   = 5.2;
		$bad['next_ads'][0]['budget'] = 60000;
		$bad['next_ads'][]            = [ 'item_id' => 903, 'decision' => 'run', 'why' => 'Thử.', 'evidence' => [ 'products.903.stock' ] ];
		$said                         = self::said( $bad );
		$this->assertStringContainsString( 'dưới mức an toàn 6,30', $said );
		$this->assertStringContainsString( 'dưới mức thấp nhất 100.000 ₫', $said );
		$this->assertStringContainsString( 'Quyết định "run" trái với số liệu, plugin xét là "skip": Hết hàng.', $said );

		$bad            = self::answer();
		$bad['actions'] = [];
		$bad['flagships'] = [];
		$said           = self::said( $bad );
		$this->assertStringContainsString( 'không có đề xuất tạm dừng (pause)', $said );
		$this->assertStringContainsString( 'Thiếu sản phẩm chủ lực "Mặt dây Moissanite"', $said );
	}

	public function test_mistakes_are_said_without_keys(): void {
		$dossier                               = self::dossier();
		$bad                                   = self::answer();
		$bad['campaign_reviews'][1]['verdict'] = 'more';
		$bad['campaign_reviews'][1]['do']      = '';
		$bad['next_ads'][]                     = [ 'item_id' => 903, 'decision' => 'run', 'why' => 'Thử.', 'evidence' => [ 'products.903.gia' ] ];
		$bad['flagships']                      = [];
		$bad['actions']                        = [];
		$said                                  = implode( "\n", AdsAnswer::said( AdsAnswer::errors( $bad, $dossier, array_keys( $bad ) ), $bad, $dossier ) );
		$this->assertStringContainsString( 'Đánh giá chiến dịch "Bông tai ngọc trai": Nhận định "Thêm tiền" trái với số liệu', $said );
		$this->assertStringContainsString( 'Chỉ được chọn: Dừng, Sửa', $said );
		$this->assertStringContainsString( 'Thiếu việc cần làm.', $said );
		$this->assertStringContainsString( 'Quyết định "Chạy ngay" trái với số liệu, plugin xét là "Không chạy": Hết hàng.', $said );
		$this->assertStringContainsString( 'Có căn cứ trỏ tới số không tồn tại', $said );
		$this->assertStringContainsString( 'Sản phẩm chủ lực: Thiếu sản phẩm chủ lực "Mặt dây Moissanite" do chủ shop chọn.', $said );
		$this->assertDoesNotMatchRegularExpression( '/[a-z]+_[a-z]+|products\.|"(run|more|stop|do)"/', $said );
	}

	public function test_more_money_only_helps_when_the_budget_runs_out(): void {
		$row = self::campaign( [] );
		$this->assertSame( 'more', AdsDiagnosis::verdicts( $row, [ 'result' => 'lãi', 'budget_used_percent' => 95 ] )[0] );
		$this->assertSame( 'keep', AdsDiagnosis::verdicts( $row, [ 'result' => 'lãi', 'budget_used_percent' => 60 ] )[0] );
		$small = self::campaign( [ 'budget' => 50000 ] );
		$this->assertStringContainsString( 'lên 100.000 ₫ mỗi ngày, mức thấp nhất của Shopee', AdsDiagnosis::order( 'more', $small, self::TODAY )['do'] );
	}

	public function test_a_new_campaign_follows_the_plan_of_the_same_answer(): void {
		$dossier = self::dossier();
		$plan    = [ 'item_id' => 902, 'decision' => 'run', 'budget' => 200000, 'roas' => 7.0, 'from' => '2027-01-10', 'to' => '2027-02-14' ];
		$create  = [ 'action' => 'create', 'item_id' => 902, 'budget' => 200000, 'roas' => 7.0, 'title' => 'Mở', 'why' => 'Bán đều.', 'evidence' => [ 'products.902.stock' ] ];
		$made    = AdsReport::build( [ 'next_ads' => [ $plan ], 'actions' => [ $create ] ], $dossier );
		$this->assertSame( [ '2027-01-10', '2027-02-14' ], [ $made['actions'][0]['body']['new']['start_date'], $made['actions'][0]['body']['new']['end_date'] ] );

		$made = AdsReport::build( [ 'next_ads' => [ [ 'to' => null ] + $plan ], 'actions' => [ $create ] ], $dossier );
		$this->assertSame( [], $made['actions'], 'Hẹn ngày xa mà không có ngày kết thúc thì Shopee cho chạy ngay hôm nay: không được đề xuất.' );
		$this->assertStringContainsString( 'Hẹn bắt đầu 10/01/2027 thì phải có ngày kết thúc', $made['body']['rejected'][0]['problem'] );

		$said = AdsAnswer::errors( [ 'next_ads' => [ $plan ], 'actions' => [ [ 'budget' => 300000 ] + $create ] ], $dossier, [ 'actions' ] );
		$this->assertStringContainsString( 'hai chỗ phải giống nhau', implode( ' ', array_column( $said, 'text' ) ) );
		$said = AdsAnswer::errors( [ 'next_ads' => [ [ 'decision' => 'fix' ] + $plan ], 'actions' => [ $create ] ], $dossier, [ 'actions' ] );
		$this->assertStringContainsString( 'phần chọn món lại ghi "Sửa trang rồi chạy"', implode( ' ', array_column( $said, 'text' ) ) );
	}

	public function test_a_product_not_worth_it_gets_no_new_campaign(): void {
		$dossier = self::dossier();
		$ask     = [ 'action' => 'create', 'item_id' => 902, 'budget' => 200000, 'roas' => 7.0 ];
		foreach ( [ 'wait' => 'chưa nên mở: Điểm thấp.', 'fix' => '', 'run' => '' ] as $can => $problem ) {
			$dossier['products'][902]['plan'] = [ 'can' => $can, 'reasons' => [ 'Điểm thấp.' ] ];
			$checked                          = \Opalina\ShopeeSync\Ads\AdviceGuard::check( $ask, $dossier );
			if ( '' !== $problem ) {
				$this->assertStringContainsString( $problem, $checked['problem'] );
			} else {
				$this->assertSame( [ '', 'fix' === $can ], [ $checked['problem'], in_array( 'Nên sửa trước khi mở: Điểm thấp.', $checked['warnings'], true ) ] );
			}
		}
	}

	public function test_corrected_rows_go_in_only_when_better(): void {
		$dossier                                    = self::dossier();
		$bad                                        = self::answer();
		$bad['campaign_reviews'][1]['verdict']      = 'keep';
		$bad['campaign_reviews'][0]['why']          = 'ROAS 7,7.';
		$parts                                      = array_keys( $bad );
		$order                                      = AdsAnswer::order( AdsAnswer::errors( $bad, $dossier, $parts ), $bad );
		$this->assertSame( [ 1, 2 ], array_column( $order['dong']['campaign_reviews'], 'no' ) );

		$fixed = [
			'campaign_reviews' => [
				[ 'no' => 2, 'campaign_id' => 2, 'verdict' => 'stop' ],
				[ 'no' => 1, 'campaign_id' => 1, 'why' => 'ROAS 6,6 và 7,7 với 123.456 ₫.' ],
			],
			'actions'          => [ [ 'no' => 1, 'drop' => true ] ],
			'headline'         => 'Tiêu 77.777.777 ₫.',
		];
		$good  = AdsAnswer::merge( $bad, $fixed, $dossier, $parts );
		$this->assertSame( 'stop', $good['campaign_reviews'][1]['verdict'] );
		$this->assertSame( 'Lỗ.', $good['campaign_reviews'][1]['story'], 'Ô không gửi lại thì giữ như cũ.' );
		$this->assertSame( 'ROAS 7,7.', $good['campaign_reviews'][0]['why'], 'Sửa mà sai hơn thì không nhận.' );
		$this->assertSame( $bad['headline'], $good['headline'] );
		$this->assertSame( [], $good['actions'] );
	}

	public function test_what_is_still_wrong_is_overruled(): void {
		$dossier                                   = self::dossier();
		$bad                                       = self::answer();
		$bad['campaign_reviews'][1]['verdict']     = 'thêm tiền';
		$bad['campaign_reviews'][1]['do']          = 'Tăng ngân sách gấp đôi.';
		$bad['next_ads'][0]['roas']                = 3.0;
		$bad['next_ads'][0]['budget']              = 20000;
		$bad['flagships']                          = [];
		unset( $bad['campaign_reviews'][0] );
		$body = AdsReport::build( $bad, $dossier )['body'];

		$this->assertSame( [ 2, 1 ], array_column( $body['campaigns'], 'campaign_id' ), 'Chiến dịch phải dừng đứng trước.' );
		$this->assertSame( [ 'stop', AdsReport::BY_AI ], [ $body['campaigns'][0]['verdict'], $body['campaigns'][0]['by'] ] );
		$this->assertStringContainsString( 'AI ghi "Thêm tiền"', $body['campaigns'][0]['note'] );
		$this->assertStringNotContainsString( 'gấp đôi', $body['campaigns'][0]['do'], 'Lời khuyên trái số liệu không được hiện.' );
		$this->assertSame( [ 'more', AdsReport::BY_RULE ], [ $body['campaigns'][1]['verdict'], $body['campaigns'][1]['by'] ], 'AI bỏ sót thì plugin ghi theo số liệu.' );
		$this->assertStringContainsString( '240.000 ₫', $body['campaigns'][1]['do'] );
		$this->assertSame( [ 100000, 6.3, 2 ], [ $body['next_ads'][0]['budget'], $body['next_ads'][0]['roas'], count( $body['next_ads'][0]['fixed'] ) ] );
		$this->assertSame( [ 902, true, AdsReport::BY_RULE ], [ $body['flagships'][0]['item_id'], $body['flagships'][0]['chosen'], $body['flagships'][0]['by'] ] );

		$bad['next_ads'] = [];
		$this->assertSame( [ [ 902, AdsReport::BY_RULE ] ], array_map( static function ( array $row ): array {
			return [ $row['item_id'], $row['by'] ];
		}, AdsReport::build( $bad, $dossier )['body']['next_ads'] ) );
	}

	public function test_facts_from_the_web_are_checked(): void {
		$dossier = self::dossier();
		$facts   = AdsMarketFacts::read(
			[
				'products'  => [
					[ 'item_id' => 902, 'price' => [ 'low' => 450000, 'common' => 650000, 'high' => 1200000 ], 'price_sources' => [ 'https://a.vn/x' ], 'compare' => 'Cùng bạc S925.', 'rivals' => [ 'Có video' ], 'sources' => [ 'https://a.vn/x', 'https://bia.vn' ] ],
					[ 'item_id' => 900, 'price' => [ 'low' => 111000, 'high' => 222000 ], 'price_sources' => [ 'https://a.vn/x' ], 'compare' => 'Không nguồn.', 'sources' => [ 'https://bia.vn' ] ],
					[ 'item_id' => 12345, 'compare' => 'Không có món này.' ],
				],
				'audience'  => [ [ 'who' => 'Người yêu', 'why' => 'Kỷ niệm', 'sources' => [ 'https://a.vn/x' ] ], [ 'who' => 'Bịa', 'why' => 'x', 'sources' => [] ] ],
				'conflicts' => [ 'Giá mỗi nơi một khác' ],
				'unknown'   => [ 'Danh sách research.sources không có trường n nên không tra được [3]', 'Giá dây đôi' ],
			],
			$dossier
		);
		$this->assertSame( [ 450000, 1200000, 650000, 92 ], [ $facts['products'][902]['price']['low'], $facts['products'][902]['price']['high'], $facts['products'][902]['price']['common'], $facts['products'][902]['price']['shop_percent'] ] );
		$this->assertSame( [ 'https://a.vn/x' ], $facts['products'][902]['sources'], 'Trang không có trong kết quả tìm thì bỏ.' );
		$this->assertArrayNotHasKey( 900, $facts['products'], 'Giá không có trong nguồn, ý không có nguồn thì bỏ.' );
		$this->assertCount( 1, $facts['audience'] );
		$this->assertSame( [ 'kept' => 3, 'dropped' => 3 ], $facts['checked'] );
		$this->assertSame( [ 'Giá dây đôi' ], $facts['unknown'], 'Câu nói về cách ghi tư liệu thì chủ shop không cần đọc.' );
		$this->assertSame( [], AdsMarketFacts::read( [ 'products' => [] ], $dossier ) );
		$this->assertSame( [], AdsMarketFacts::material( [ 'products' => [] ] ) );
		foreach ( [ 200000, 400000, 1200000, 199000, 1290000 ] as $price ) {
			$this->assertContains( $price, AdsMarketFacts::numbers( 'từ 200 – 400 nghìn, 1,2 triệu, 199k, 1.290.000 VND' ) );
		}
		$far = AdsMarketFacts::read( [ 'products' => [ [ 'item_id' => 902, 'price' => [ 'low' => 450000 ], 'price_sources' => [ 'https://a.vn/x' ] ] ] ], [ 'products' => [ 902 => [ 'price_sold' => 5000000 ] ] ] + $dossier );
		$this->assertStringContainsString( 'món khác', $far['products'][902]['price']['doubt'] );
	}

	public function test_policy_news_is_checked(): void {
		$dossier = [
			'market' => [
				'policy'   => [ 'fees' => [ 'query' => 'phí', 'sources' => [ [ 'title' => 'Báo', 'url' => 'https://bao.vn/phi', 'snippet' => 'Từ 01/02/2027 phí cố định ngành phụ kiện tăng từ 14,5% lên 16,5%, phí hạ tầng 3.000đ mỗi đơn.' ] ] ] ],
				'research' => [ 'ads_rules' => 'ROAS thực tế dưới 80% mục tiêu thì được hoàn, cần 25 đơn mỗi tuần [1].', 'sources' => [ [ 'n' => 1, 'title' => 'Shopee', 'url' => 'https://ads.shopee.vn/hoan' ], [ 'n' => 2, 'title' => 'Giả', 'url' => 'https://ads-shopee.vn.example/x' ] ] ],
			],
		] + self::dossier();
		$row     = static function ( string $title, array $more = [] ): array {
			return $more + [ 'title' => $title, 'day' => '2027-02-01', 'means' => 'Mỗi đơn nhận về ít hơn.', 'do' => 'Tính lại giá.', 'sources' => [ 'https://bao.vn/phi' ] ];
		};
		$facts   = AdsMarketFacts::read(
			[
				'policy' => [
					$row( 'Phí cố định phụ kiện từ 14,5% lên 16,5%' ),
					$row( 'Shopee hoàn tiền khi ROAS dưới 80% mục tiêu', [ 'day' => 'không rõ', 'do' => 'Đặt mục tiêu 9,9% thấp hơn.', 'sources' => [ 'https://ads.shopee.vn/hoan' ] ] ),
					$row( 'Phí cố định lên 19%' ),
					$row( 'Phí hạ tầng 5.000 ₫ mỗi đơn' ),
					$row( 'Không có nguồn', [ 'sources' => [ 'https://bia.vn' ] ] ),
					$row( 'Phí hạ tầng 3.000 ₫ mỗi đơn từ 01/02/2027', [ 'sources' => [ 'https://ads-shopee.vn.example/x' ] ] ),
				],
			],
			$dossier
		);
		$this->assertSame( [ 'Phí cố định phụ kiện từ 14,5% lên 16,5%', 'Shopee hoàn tiền khi ROAS dưới 80% mục tiêu', 'Phí hạ tầng 3.000 ₫ mỗi đơn từ 01/02/2027' ], array_column( $facts['policy'], 'title' ), 'Số không có trong tư liệu, ý không có nguồn thì bỏ.' );
		$this->assertSame( [ false, true, false ], array_column( $facts['policy'], 'official' ), 'Tên miền nhái không phải trang chính thức.' );
		$this->assertSame( [ '2027-02-01', '2027-02-01' ], array_column( $facts['policy'], 'day' ) );
		$this->assertArrayNotHasKey( 'do', $facts['policy'][1], 'Câu có phần trăm bịa thì bỏ câu đó.' );
		$this->assertSame( [ 'kept' => 3, 'dropped' => 3 ], $facts['checked'] );
		$this->assertSame( [ true, true, false, false ], array_map( [ AdsMarketFacts::class, 'is_official' ], [ 'https://banhang.shopee.vn/edu/1', 'https://www.chinhphu.vn/x', 'https://shopee.vn.example.com', 'https://notshopee.vn' ] ) );

		$dossier['market']['facts'] = $facts;
		$this->assertSame( [ '25' ], AdsAnswer::wrong_roas( 'Đặt ROAS mục tiêu 25', $dossier ), '"25 đơn" trong quy định không phải một mức ROAS.' );
		$this->assertStringContainsString( 'chính sách và tin tức · "Phí cố định phụ kiện', AdsEvidence::explain( $dossier, 'market.facts.policy.0.means' ) );
	}

	/** Ngày 01/01/2027: "4.836 ₫" bị đọc thành 4,83 và 6, nên "ROAS 6" do AI bịa lọt qua. */
	public function test_money_in_a_sentence_about_roas_is_not_a_roas(): void {
		$dossier = [
			'campaigns' => [
				22 => [
					'check' => [
						'Mỗi lượt bấm tốn 8.502 ₫, cả shop 4.836 ₫: ROAS mục tiêu thấp nên máy trả giá cao.',
						'Đã chạy: tiêu 7.236.000 ₫, 11 đơn, ROAS khoảng 3,68, trên mức hòa vốn 3,56. Đo tới 07/12/2026, sai số 45%.',
					],
				],
			],
		];
		foreach ( [ '6', '4,83', '8,5', '7', '12', '11', '45' ] as $number ) {
			$this->assertSame( [ $number ], AdsAnswer::wrong_roas( 'Chạy lại với ROAS ' . $number . '.', $dossier ), $number );
		}
		$this->assertSame( [], AdsAnswer::wrong_roas( 'ROAS 3,68 cao hơn mức hòa vốn, tức ROAS 3,56.', $dossier ) );
	}

	/** Quy định chung ai cũng đọc được; điều chủ shop cần là với số của shop thì sao. */
	public function test_the_rules_of_shopee_with_the_numbers_of_the_shop(): void {
		foreach ( AdsPolicy::RULES as $key => [ $name, $rule, $from, $url ] ) {
			$this->assertTrue( AdsMarketFacts::is_official( $url ), $name );
			$this->assertTrue( AdsEvidence::is_named( $key ), $key );
			$this->assertStringNotContainsString( '—', $rule );
			$this->assertMatchesRegularExpression( '/^(20\d\d-\d\d-\d\d)?$/', $from );
		}
		$this->assertCount( count( AdsPolicy::RULES ), AdsPolicy::urls() );
		$this->assertSame( [ false, true ], [ AdsPolicy::is_old( AdsPolicy::CHECKED ), AdsPolicy::is_old( '2027-12-01' ) ] );

		$campaign = [ 'name' => 'Bông Nụ', 'status' => 'ongoing', 'item_id' => 1, 'roas_target' => 8.5, 'break_even_roas' => 6.79, 'd7' => [ 'orders' => 3 ], 'trial_changes' => 3, 'trial_days' => 20 ];
		$dossier  = [
			'account'   => [ 'auto_raise_on_sale_days' => false ],
			'shop'      => [ 'd28' => [ 'ctr' => 1.9 ], 'kept_share' => 0.62, 'ads_tax_percent' => 8 ],
			'campaigns' => [ 5 => $campaign, 6 => [ 'name' => 'Đã nghỉ', 'status' => 'paused', 'roas_target' => 50, 'd7' => [ 'orders' => 90 ] ] + $campaign ],
			'products'  => [ 1 => [ 'shopee_roas' => [ 'low' => 0.9, 'high' => 1.3 ] ] ],
		];
		$rules    = AdsPolicy::section( $dossier );
		$this->assertSame( AdsPolicy::CHECKED, $rules['checked'] );
		$this->assertStringContainsString( 'cứ 100 lượt xem có 1,90 lượt bấm', $rules['rule_charge']['for_shop'] );
		$this->assertStringContainsString( '"Bông Nụ" đặt 8,50, Shopee gợi ý cao nhất 1,30.', $rules['rule_target']['for_shop'] );
		$this->assertStringContainsString( 'đổi ROAS mục tiêu không cứu được', $rules['rule_target']['for_shop'] );
		$this->assertStringNotContainsString( 'Đã nghỉ', $rules['rule_target']['for_shop'] );
		$this->assertStringContainsString( 'đã đổi 3 lần trong 20 ngày', $rules['rule_change']['for_shop'] );
		$this->assertStringContainsString( 'chỉ có 3 đơn, chưa đủ điều kiện', $rules['rule_refund']['for_shop'] );
		$this->assertStringContainsString( 'đang tắt', $rules['rule_sale_bid']['for_shop'] );
		$this->assertStringContainsString( 'đã cộng 8%', $rules['rule_tax']['for_shop'] );
		$this->assertStringContainsString( '38% tiền đơn bị hủy', $rules['rule_net']['for_shop'] );

		$dossier['campaigns'] = [ 5 => [ 'roas_target' => 1.5, 'd7' => [ 'orders' => 31 ], 'trial_changes' => 1 ] + $campaign ];
		$dossier['shop']      = [ 'kept_share' => 0.97 ];
		$rules                = AdsPolicy::section( $dossier );
		$this->assertSame( 'Chiến dịch đang chạy không có mức nào vượt quá.', $rules['rule_target']['for_shop'] );
		$this->assertStringContainsString( '31 đơn trong 7 ngày qua, đủ số đơn', $rules['rule_refund']['for_shop'] );
		$this->assertStringContainsString( 'chưa cộng thuế này', $rules['rule_tax']['for_shop'] );
		foreach ( [ 'rule_charge', 'rule_change', 'rule_net' ] as $key ) {
			$this->assertArrayNotHasKey( 'for_shop', $rules[ $key ], 'Không có số hoặc không đụng tới shop thì không nói.' );
		}
		$this->assertArrayNotHasKey( 'for_shop', AdsPolicy::section( [] )['rule_refund'] );
		$whole = AdsReport::build( [ 'angles' => [ [ 'angle' => 'policy', 'finding' => 'Tiền nạp quảng cáo cộng 8% thuế.', 'evidence' => [ 'shopee_rules.rule_tax.for_shop' ], 'sources' => [ AdsPolicy::RULES['rule_tax'][3], 'https://bia.vn' ] ] ] ], [ 'shopee_rules' => $rules ] + self::dossier() )['body'];
		$this->assertSame( [ 'Chính sách và tin tức', [ AdsPolicy::RULES['rule_tax'][3] ] ], [ $whole['angles'][0]['label'], array_column( $whole['angles'][0]['sources'], 'url' ) ], 'AI dẫn được trang của Shopee mà không cần tìm lại.' );
		$this->assertStringContainsString( 'Quy định của Shopee · thuế trên tiền nạp · với shop này: ', $whole['angles'][0]['evidence'][0]['text'] );
	}

	/** Đã nói phải dừng thì không bảo "nên nâng lên" như thể chiến dịch còn chạy tiếp. */
	public function test_a_campaign_to_stop_is_not_told_to_raise_its_goal(): void {
		$check = [ 'target_low' => true, 'target_text' => 'Đang đặt 3, thấp hơn mức hòa vốn 6,79. ' . AdsDiagnosis::RAISE . '7,50.' ];
		$this->assertStringContainsString( 'Nên nâng lên 7,50', AdsDiagnosis::goal_text( $check, 'fix' ) );
		$this->assertStringContainsString( 'Khi chạy lại phải đặt từ 7,50', AdsDiagnosis::goal_text( $check, 'stop' ) );
		$this->assertStringNotContainsString( 'Nên nâng', AdsDiagnosis::goal_text( $check, 'off' ) );
	}

	public function test_what_buyers_search_for(): void {
		$words = AdsKeywords::read( [ [ 'keyword' => 'mặt dây chuyền bạc', 'search_volume' => 900, 'quality_score' => 7, 'suggested_bid' => 1234.6 ], [ 'keyword' => 'mặt dây moissanite', 'search_volume' => 5000 ], [ 'keyword' => '' ], 'x' ] );
		$this->assertSame( [ 5000, 900 ], array_column( $words, 'searches' ) );
		$this->assertSame( 1235, $words[1]['bid'] );
		$this->assertSame( [ 'mặt dây chuyền bạc' ], AdsKeywords::section( $words, 'Mặt Dây Moissanite Opalina' )['not_in_title'] );
		$this->assertSame( [], AdsKeywords::section( [], 'x' ) );
		$this->assertStringContainsString( '"mặt dây moissanite" · lượt tìm trên Shopee 30 ngày: 5.000', AdsEvidence::explain( [ 'products' => [ 5 => [ 'name' => 'Mặt dây', 'search' => [ 'keywords' => $words ] ] ] ], 'products.5.search.keywords.0.searches' ) );
	}

	public function test_products_the_owner_pushes(): void {
		$this->assertSame( [ 5, 7 ], AdsFocus::clean( [ '5', 7, 5, 0, -1, 'x' ] ) );
		$this->assertCount( AdsFocus::MAX, AdsFocus::clean( range( 1, 40 ) ) );
		$this->assertSame( [ 902 ], array_values( array_diff( AdsFocus::ideas( self::dossier()['products'] ), [ 900, 901 ] ) ) );
		$sold = static function ( int $units, int $score, string $can, array $more = [] ): array {
			return $more + [ 'sold_90' => $units, 'fit' => [ 'score' => $score ], 'plan' => [ 'can' => $can ] ];
		};
		$this->assertSame(
			[ 1, 2, 4 ],
			AdsFocus::ideas(
				[
					3 => $sold( 2, 85, 'run' ),
					1 => $sold( 31, 30, 'running' ),
					2 => $sold( 17, 30, 'wait' ),
					4 => $sold( 2, 90, 'run' ),
					5 => $sold( 40, 90, 'skip' ),
					6 => $sold( 40, 90, 'running', [ 'loses_without_ads' => true ] ),
					7 => $sold( 40, 90, 'running', [ 'stock' => 0 ] ),
					8 => $sold( 0, 99, 'run' ),
				]
			),
			'Món bán chạy nhất đứng đầu dù điểm quảng cáo thấp; hết hàng hay bán là lỗ thì không gợi ý.'
		);
	}

	public function test_every_part_is_asked_once_and_known_to_the_checker(): void {
		$asked = array_merge( ...array_values( AdsPrompt::PARTS ) );
		$this->assertSame( [], array_diff( array_keys( AdsPrompt::SHAPES ), $asked ) );
		$this->assertSame( [], array_diff( AdsAnswer::LISTS, array_keys( AdsPrompt::SHAPES ) ) );
		foreach ( array_keys( AdsReport::VERDICTS ) as $verdict ) {
			$this->assertStringContainsString( $verdict, AdsPrompt::SHAPES['campaign_reviews'] );
			$this->assertNotSame( '', AdsDiagnosis::order( $verdict, self::campaign( [ 'check' => [ 'roas_safe' => 6.3 ] ] ), self::TODAY )['do'] );
		}
	}
}
