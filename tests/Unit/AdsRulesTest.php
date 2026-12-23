<?php

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Ads\AdsAgenda;
use Opalina\ShopeeSync\Ads\AdsAnswer;
use Opalina\ShopeeSync\Ads\AdsDiagnosis;
use Opalina\ShopeeSync\Ads\AdsLifecycle;
use Opalina\ShopeeSync\Ads\AdsMetrics;
use Opalina\ShopeeSync\Ads\AdsReport;
use Opalina\ShopeeSync\Ads\AdviceGuard;
use Opalina\ShopeeSync\Tests\Support\AdsWorld;
use PHPUnit\Framework\TestCase;

/** Một bộ quy tắc cho mọi tab: cài đặt đổi khi nào, được khuyên gì, và lời khuyên có làm được không. */
final class AdsRulesTest extends TestCase {

	const NOW = 1798000000; // 23/12/2026 11:26 giờ Việt Nam.

	private static function change( float $days_ago, string $field, string $old, string $new ): array {
		return [ 'changed_at' => self::NOW - (int) round( $days_ago * DAY_IN_SECONDS ), 'field' => $field, 'old_value' => $old, 'new_value' => $new ];
	}

	private static function facts( array $changes, string $status = 'ongoing', int $age = 200 ): array {
		return AdsLifecycle::facts( $changes, $status, self::NOW - $age * DAY_IN_SECONDS, self::NOW );
	}

	public function test_a_campaign_left_alone(): void {
		$this->assertSame( [], self::facts( [] ) );
		$this->assertSame( [ 'learning' => true ], self::facts( [], 'ongoing', 3 ) );
		$this->assertSame( [ 'days_since_change' => 4 ], self::facts( [ self::change( 4, 'budget', '100', '200' ) ] ), 'Đổi ngân sách không làm máy học lại.' );
		$this->assertSame( [ 'days_since_change' => 40, 'settings_since' => '2026-11-14' ], self::facts( [ self::change( 40, 'roas_target', '6', '7' ) ] ), 'Đủ 21 ngày thì xét bằng số của cài đặt mới.' );
		$this->assertSame( [ 'days_since_change' => 2, 'learning' => true ], self::facts( [ self::change( 2, 'roas_target', '6', '7' ) ], 'ongoing', 2 ), 'Đổi ngay ngày đầu thì coi như mở với cài đặt đó.' );
	}

	/** Như Mặt Dây: 10 → 7 → 9 → 7 trong 4 ngày. */
	public function test_changing_over_and_over_is_one_trial(): void {
		$list = [ self::change( 0, 'roas_target', '9', '7' ), self::change( 1, 'roas_target', '7', '9' ), self::change( 4, 'roas_target', '10', '7' ) ];
		$this->assertSame( [ 'days_since_change' => 0, 'new_settings_days' => 0, 'trial_days' => 4, 'trial_changes' => 3, 'learning' => true ], self::facts( $list ) );
		$long = [ self::change( 2, 'roas_target', '9', '7' ), self::change( 12, 'roas_target', '7', '9' ), self::change( 25, 'roas_target', '10', '7' ) ];
		$this->assertSame( [ 'days_since_change' => 2, 'new_settings_days' => 2, 'trial_days' => 25, 'trial_changes' => 3, 'learning' => true, 'settings_since' => '2026-11-29' ], self::facts( $long ), 'Đợt thử quá 21 ngày: xét bằng số của cả đợt.' );
		$old = [ self::change( 2, 'roas_target', '9', '7' ), self::change( 60, 'roas_target', '7', '9' ) ];
		$this->assertArrayNotHasKey( 'trial_changes', self::facts( $old ), 'Lần đổi trước đã chạy đủ thì đây là đợt thử mới.' );
	}

	public function test_running_again_after_a_rest(): void {
		$rest = [ self::change( 3, 'status', 'paused', 'ongoing' ), self::change( 20, 'status', 'ongoing', 'paused' ) ];
		$this->assertSame( [ 'restarted_days' => 3, 'same_settings' => true, 'learning' => true ], self::facts( $rest ) );
		$set = [ $rest[0], self::change( 5, 'roas_target', '6', '8' ), $rest[1] ];
		$this->assertSame( [ 'days_since_change' => 3, 'new_settings_days' => 3, 'restarted_days' => 3, 'learning' => true ], self::facts( $set ), 'Đổi lúc nghỉ thì tính từ lúc chạy lại.' );
		$back = [ $rest[0], self::change( 4, 'roas_target', '8', '6' ), self::change( 5, 'roas_target', '6', '8' ), $rest[1] ];
		$this->assertTrue( self::facts( $back )['same_settings'], 'Đổi đi rồi đổi về như cũ thì vẫn là cài đặt cũ.' );
		$same = [ self::change( 3, 'roas_target', '6', '8' ), self::change( 3, 'status', 'paused', 'ongoing' ), $rest[1] ];
		$this->assertSame( 3, self::facts( $same )['new_settings_days'], 'Một lần đồng bộ thấy cả hai.' );
		$this->assertArrayNotHasKey( 'same_settings', self::facts( $same ) );
		$this->assertSame( [ 'changed_at_rest' => true ], self::facts( [ self::change( 5, 'roas_target', '6', '8' ), $rest[1] ], 'paused' ) );
		$this->assertSame( [], self::facts( [ $rest[1] ], 'paused' ) );
	}

	/** Đổi cài đặt hay bật tắt liên tục không được làm mốc dừng khẩn đếm lại từ đầu mãi. */
	public function test_the_emergency_stop_is_not_put_off_by_changes(): void {
		$days = [];
		for ( $i = 29; $i >= 0; $i-- ) {
			$days[ AdsMetrics::shift( '2026-12-23', -$i ) ] = [ 'expense' => 10000000, 'orders' => 0 ] + array_fill_keys( AdsMetrics::FIELDS, 0 );
		}
		$fiddle = [ self::change( 1, 'roas_target', '6', '7' ), self::change( 5, 'roas_target', '7', '6' ), self::change( 9, 'roas_target', '6', '7' ) ];
		$this->assertSame( [ 'from' => '2026-12-15', 'spent' => 900000 ], AdsLifecycle::without_orders( $days, $fiddle ), 'Đếm từ lần đổi đầu của đợt thử.' );
		$blink = [ self::change( 2, 'status', 'paused', 'ongoing' ), self::change( 4, 'status', 'ongoing', 'paused' ) ];
		$this->assertSame( '2026-11-24', AdsLifecycle::without_orders( $days, $blink )['from'], 'Nghỉ hai ngày rồi bật lại y như cũ thì đếm tiếp.' );
		$rest = [ self::change( 2, 'status', 'paused', 'ongoing' ), self::change( 14, 'status', 'ongoing', 'paused' ) ];
		$this->assertSame( '2026-12-22', AdsLifecycle::without_orders( $days, $rest )['from'], 'Nghỉ lâu thì đếm lại từ đầu.' );
	}

	private static function shop(): array {
		$shop              = [ 'kept_share' => 0.4, 'break_even_roas_at_least' => 4.0, 'd90' => [ 'spent' => 10000000, 'sales' => 42000000, 'orders' => 140, 'views' => 500000, 'clicks' => 10000, 'ctr' => 2.0, 'order_rate' => 1.4, 'roas' => 4.2 ] ];
		$shop['benchmark'] = AdsDiagnosis::benchmark( $shop );
		return $shop;
	}

	/** Hồ sơ một chiến dịch, đã qua mọi bước như trên trang. */
	private static function dossier( array $campaign, array $product = [], array $limits = [], array $account = [] ): array {
		$campaign += [
			'name'            => 'Bông Nụ',
			'status'          => 'ongoing',
			'ad_type'         => 'manual',
			'item_id'         => 900,
			'bidding'         => 'gmv_max_roas',
			'budget'          => 200000,
			'roas_target'     => 8.5,
			'first_day'       => '2026-08-01',
			'break_even_roas' => 6.79,
			'd7'              => [ 'spent' => 1300000 ],
			'd90'             => [ 'spent' => 9000000, 'sales' => 64000000, 'orders' => 40, 'views' => 300000, 'clicks' => 7000, 'ctr' => 2.3, 'order_rate' => 0.57, 'roas' => 7.11 ],
		];
		$dossier   = [
			'date'      => '2026-12-23',
			'limits'    => [ 'shopee_budget_min' => 100000 ] + $limits,
			'account'   => [ 'daily_budget_of_all_ads' => 300000, 'spent_this_month' => 2000000 ] + $account,
			'shop'      => self::shop(),
			'campaigns' => [ 21 => $campaign ],
			'products'  => [ 900 => $product + [ 'name' => 'Bông Nụ', 'stock' => 50, 'sold_28' => 20, 'price_min' => 390000, 'campaigns' => [ 21 ], 'shopee_roas' => [ 'low' => 5.0, 'high' => 9.4 ] ] ],
		];
		$dossier['campaigns'][21]['check'] = AdsDiagnosis::campaign( $campaign, $dossier['products'][900], $dossier['shop'], $dossier['date'], $dossier['limits'] );
		$dossier['campaigns']              = AdsDiagnosis::allow( $dossier );
		return $dossier;
	}

	/** Như shop thật 23/12: Bông Nụ 8,10 → 6,30 trong khi hòa vốn 6,79. */
	public function test_a_roas_goal_below_break_even_is_told_at_once(): void {
		$dossier = self::dossier( [ 'roas_target' => 6.3, 'new_settings_days' => 0, 'days_since_change' => 0, 'learning' => true ] );
		$row     = $dossier['campaigns'][21];
		$this->assertSame( [ true, 8.5, [ 'fix', 'stop' ] ], [ $row['check']['target_low'], $row['check']['roas_next'], $row['check']['verdicts'] ] );
		$this->assertSame( 'ROAS mục tiêu đang đặt 6,30, thấp hơn mức hòa vốn 6,79: chạy đúng mục tiêu cũng lỗ. Nên nâng lên 8,50.', $row['check']['target_text'] );
		$this->assertStringStartsWith( 'Nâng ROAS mục tiêu từ 6,30 lên 8,50, rồi để yên.', AdsDiagnosis::order( 'fix', $row, '2026-12-23' )['do'] );
		$this->assertSame( '', AdviceGuard::check( [ 'action' => 'roas', 'campaign_id' => 21, 'roas' => 8.5 ], $dossier )['problem'], 'Sửa mục tiêu lỗ thì không phải đợi học xong, không phải đi từng bước 20%.' );
		$this->assertStringContainsString( 'ngày học', AdviceGuard::check( [ 'action' => 'roas', 'campaign_id' => 21, 'roas' => 9.5 ], $dossier )['problem'], 'Cao hơn mức an toàn thì đợi như thường.' );
		$this->assertStringContainsString( 'thấp hơn mức hòa vốn', AdviceGuard::check( [ 'action' => 'budget', 'campaign_id' => 21, 'budget' => 220000 ], self::dossier( [ 'roas_target' => 6.3 ] ) )['problem'] );

		$jobs = AdsAgenda::build( [ 'campaigns' => AdsReport::by_numbers( $dossier ) ], [], [ 21 => 'ongoing' ], '2026-12-23', $dossier['campaigns'] );
		$this->assertSame( 'Nâng ROAS mục tiêu', $jobs[ AdsAgenda::NOW ][0]['what'] ?? $jobs[ AdsAgenda::NOW ][0]['label'] ?? '' );
		$asked = [ [ 'action' => 'roas', 'campaign_id' => 21 ] ];
		$this->assertArrayNotHasKey( AdsAgenda::NOW, AdsAgenda::build( [ 'campaigns' => AdsReport::by_numbers( $dossier ) ], $asked, [ 21 => 'ongoing' ], '2026-12-23', $dossier['campaigns'] ), 'Đã có đề xuất đổi ROAS chờ duyệt thì không nhắc hai lần.' );

		// Mặt Dây: 7 trên hòa vốn 6,45 nhưng dưới mức an toàn 8,10.
		$near = self::dossier( [ 'roas_target' => 7.0, 'break_even_roas' => 6.45, 'd90' => [ 'spent' => 9000000, 'sales' => 58000000, 'orders' => 40, 'clicks' => 7000, 'roas' => 6.5 ] ] )['campaigns'][21]['check'];
		$this->assertArrayNotHasKey( 'target_low', $near );
		$this->assertStringContainsString( 'trên mức hòa vốn 6,45 nhưng dưới mức an toàn 8,10', $near['target_text'] );
		$this->assertStringContainsString( 'sát mức hòa vốn', self::dossier( [ 'roas_target' => 6.7 ] )['campaigns'][21]['check']['target_text'] );
		$this->assertArrayNotHasKey( 'target_text', self::dossier( [] )['campaigns'][21]['check'], 'Đặt đúng mức an toàn thì không nói gì.' );

		$none = self::dossier( [ 'roas_target' => 6.3 ], [ 'shopee_roas' => [ 'high' => 5.0 ] ] )['campaigns'][21]['check'];
		$this->assertArrayNotHasKey( 'roas_next', $none );
		$this->assertStringContainsString( 'cao hơn mức quảng cáo còn hiện được (Shopee gợi ý cao nhất 5,00)', $none['target_text'] );
	}

	public function test_a_goal_is_not_lowered_below_the_safe_one(): void {
		$dossier = self::dossier( [] );
		$this->assertStringContainsString( 'dưới mức an toàn 8,50', AdviceGuard::check( [ 'action' => 'roas', 'campaign_id' => 21, 'roas' => 7.5 ], $dossier )['problem'] );
		$this->assertSame( '', AdviceGuard::check( [ 'action' => 'roas', 'campaign_id' => 21, 'roas' => 9.5 ], $dossier )['problem'] );
	}

	public function test_what_nobody_could_do_is_not_advised(): void {
		$earns = [ 'closed14' => [ 'spent' => 2600000, 'sales' => 26000000, 'orders' => 60, 'clicks' => 2000, 'roas' => 10.0 ] ];
		$check = self::dossier( $earns )['campaigns'][21]['check'];
		$this->assertSame( [ 'more', 240000 ], [ $check['verdicts'][0], $check['budget_next'] ] );
		foreach ( [
			'chỉnh hôm trước'      => [ [ 'days_since_change' => 1 ] + $earns, [], [], [], 'Mới chỉnh 1 ngày trước' ],
			'tới hạn mức'          => [ $earns, [], [ 'budget_max' => 200000 ], [], 'hạn mức' ],
			'tới trần cả tài khoản' => [ $earns, [], [ 'day_cap' => 300000 ], [ 'room_per_day' => 0 ], 'hạn mức' ],
			'sắp hết hàng'         => [ $earns, [ 'stock' => 3 ], [], [], 'Tồn chỉ đủ khoảng 4 ngày bán' ],
			'mới chạy'             => [ [ 'first_day' => '2026-12-14' ] + $earns, [], [], [], 'mới chạy 9 ngày' ],
		] as $why => [ $campaign, $product, $limits, $account, $said ] ) {
			$row = self::dossier( $campaign, $product, $limits, $account )['campaigns'][21];
			$this->assertNotContains( 'more', $row['check']['verdicts'], $why );
			$this->assertStringContainsString( $said, $row['check']['hold'], $why );
			$this->assertStringContainsString( $row['check']['hold'], AdsDiagnosis::order( 'keep', $row, '2026-12-23' )['do'], $why );
		}
		$gone = self::dossier( $earns, [ 'stock' => 0 ] )['campaigns'][21]['check'];
		$this->assertSame( [ [ 'stop' ], 'Sản phẩm đã hết hàng.' ], [ $gone['verdicts'], $gone['unfit'] ] );
		$rests = self::dossier( [ 'status' => 'paused', 'ad_type' => 'auto' ] + $earns, [ 'stock' => 0 ] )['campaigns'][21]['check'];
		$this->assertSame( 'off', $rests['verdicts'][0], 'Hết hàng thì đừng bảo bật lại, kể cả loại chỉ chỉnh được trong Kênh Marketing.' );
		$this->assertNotContains( 'again', $rests['verdicts'] );
	}

	/** Dừng theo lời khuyên thì hôm sau không được bảo bật lại; sửa lúc nghỉ rồi thì được. */
	public function test_a_campaign_stopped_as_told_is_left_to_rest(): void {
		$loss = [ 'status' => 'paused', 'd90' => [ 'spent' => 9000000, 'sales' => 9000000, 'orders' => 12, 'clicks' => 7000, 'roas' => 1.0 ] ];
		$this->assertSame( [ 'off', 'fix' ], self::dossier( $loss )['campaigns'][21]['check']['verdicts'] );
		$this->assertSame( 'again', self::dossier( [ 'changed_at_rest' => true ] + $loss )['campaigns'][21]['check']['verdicts'][0] );
		$few = [ 'd90' => [ 'spent' => 300000, 'sales' => 400000, 'orders' => 1, 'clicks' => 300, 'roas' => 1.33 ] ] + $loss;
		$this->assertSame( 'off', self::dossier( $few )['campaigns'][21]['check']['verdicts'][0], 'Một đơn, ROAS dưới hòa vốn: chưa có lý do để bật lại.' );
		$burnt = [ 'd90' => [ 'spent' => 100000, 'sales' => 0, 'orders' => 0, 'clicks' => 90, 'roas' => 0.0 ], 'no_orders' => [ 'from' => '2026-12-01', 'spent' => 400000 ] ] + $loss;
		$check = self::dossier( $burnt )['campaigns'][21]['check'];
		$this->assertSame( [ true, 'off' ], [ $check['burnt'], $check['verdicts'][0] ] );
		$this->assertStringContainsString( 'sẽ lỗ', AdviceGuard::check( [ 'action' => 'resume', 'campaign_id' => 21 ], self::dossier( $loss ) )['problem'] );
	}

	/** Một chiến dịch đang lãi lâu mà mấy tuần nay dưới hòa vốn thì không thêm tiền. */
	public function test_a_campaign_that_fades_gets_no_more_money(): void {
		$row = self::dossier( [ 'd90' => [ 'spent' => 9000000, 'sales' => 99000000, 'orders' => 90, 'clicks' => 7000, 'roas' => 11.0 ], 'd28' => [ 'spent' => 3000000, 'sales' => 15000000, 'orders' => 9, 'roas' => 5.0 ] ] )['campaigns'][21];
		$this->assertSame( [ AdsDiagnosis::PROFIT, [ 'keep', 'fix' ] ], [ $row['check']['result'], $row['check']['verdicts'] ] );
		$this->assertSame( 'ROAS 28 ngày qua chỉ còn 5,00, dưới mức hòa vốn 6,79.', $row['check']['hold'] );
	}

	public function test_new_settings_are_judged_by_their_own_numbers(): void {
		$row   = [ 'settings_since' => '2026-11-20', 'd90' => [ 'spent' => 9000000, 'sales' => 9000000, 'orders' => 12, 'clicks' => 7000, 'roas' => 1.0 ], 'since' => [ 'spent' => 3000000, 'sales' => 30000000, 'orders' => 40, 'clicks' => 2500, 'roas' => 10.0 ] ];
		$check = self::dossier( $row )['campaigns'][21]['check'];
		$this->assertSame( [ AdsDiagnosis::PROFIT, '33 ngày từ lúc đổi cài đặt' ], [ $check['result'], $check['basis'] ], 'Lỗ của cài đặt cũ không bám theo mãi.' );
		$long = [ 'new_settings_days' => 2, 'trial_days' => 30, 'trial_changes' => 5 ] + $row;
		$long['since']['roas'] = 1.0;
		$check = self::dossier( $long )['campaigns'][21]['check'];
		$this->assertSame( [ 'stop', 'fix' ], $check['verdicts'] );
		$this->assertStringContainsString( 'Đã đổi cài đặt 5 lần trong 30 ngày mà vẫn lỗ, nên không chờ thêm nữa.', $check['result_text'] );
	}

	private static function advice( string $action, array $old, array $new ): array {
		return [ 'action' => $action, 'campaign_id' => 21, 'item_id' => 900, 'body' => [ 'old' => $old, 'new' => $new + $old ] ];
	}

	public function test_a_proposal_that_waited_is_checked_as_of_today(): void {
		$now = [ 'status' => 'ongoing', 'budget' => 200000, 'roas' => 8.5 ];
		$why = static function ( array $advice, array $campaign = [] ): array {
			return AdviceGuard::outdated( $advice, self::dossier( $campaign ) );
		};
		$this->assertSame( [ 'done' => false, 'why' => '' ], $why( self::advice( 'pause', $now, [ 'status' => 'paused' ] ) ) );
		$this->assertSame( '', $why( self::advice( 'pause', [ 'budget' => 150000, 'roas' => 9.0 ] + $now, [ 'status' => 'paused' ] ) )['why'], 'Dừng thì cài đặt nào cũng dừng.' );
		$done = $why( self::advice( 'pause', $now, [ 'status' => 'paused' ] ), [ 'status' => 'paused' ] );
		$this->assertSame( [ true, 'Đã làm rồi: chiến dịch đang tạm dừng.' ], array_values( $done ) );
		$this->assertStringContainsString( 'ngân sách đang là 200.000 ₫, trước đó 150.000 ₫', $why( self::advice( 'budget', [ 'budget' => 150000 ] + $now, [ 'budget' => 180000 ] ) )['why'] );
		$this->assertTrue( $why( self::advice( 'budget', [ 'budget' => 170000 ] + $now, [ 'budget' => 200000 ] ) )['done'] );
		$this->assertSame( '', $why( self::advice( 'roas', [ 'budget' => 150000 ] + $now, [ 'roas' => 9.0 ] ) )['why'], 'Đổi ngân sách không làm đề xuất ROAS cũ đi.' );
		$this->assertStringContainsString( 'ROAS mục tiêu đang là 8,50, trước đó 7', $why( self::advice( 'roas', [ 'roas' => 7.0 ] + $now, [ 'roas' => 8.0 ] ) )['why'] );
		$this->assertStringContainsString( 'hết hàng', AdviceGuard::again( self::advice( 'resume', [ 'status' => 'paused' ] + $now, [ 'status' => 'ongoing' ] ), self::dossier( [ 'status' => 'paused' ], [ 'stock' => 0 ] ) )['problem'] );
	}

	/** Như shop thật 23/12: AI bảo giữ 8,10, sau đó mục tiêu bị hạ xuống 6,30 mà trang vẫn hiện lời cũ. */
	public function test_words_written_before_a_change_are_put_aside(): void {
		$dossier = self::dossier( [ 'roas_target' => 6.3 ] );
		$row     = [ 'campaign_id' => 21, 'name' => 'Bông Nụ', 'status' => 'ongoing', 'by' => AdsReport::BY_AI, 'verdict' => 'wait', 'do' => 'Giữ ROAS mục tiêu 8,10.', 'lesson' => 'Bài học.', 'settings' => [ 'roas_target' => 8.1, 'budget' => 200000, 'bidding' => 'gmv_max_roas' ] ];
		$new     = AdsReport::renewed( [ 'campaigns' => [ $row ] ], $dossier )['campaigns'][0];
		$this->assertSame( [ 'fix', AdsReport::BY_RULE, 'Bài học.' ], [ $new['verdict'], $new['by'], $new['lesson'] ] );
		$this->assertStringContainsString( 'đã đổi ROAS mục tiêu 8,10 → 6,30. Lời AI viết trước khi đổi nên không dùng nữa', $new['note'] );
		$this->assertSame( [ [ 'campaign_id' => 21, 'name' => 'Bông Nụ', 'what' => [ 'ROAS mục tiêu 8,10 → 6,30' ], 'low' => true ] ], AdsReport::altered( [ 'campaigns' => [ $row ] ], $dossier ) );

		$told = [ 'verdict' => 'fix', 'settings' => [ 'roas_target' => 6.3, 'budget' => 200000, 'bidding' => 'gmv_max_roas' ], 'check' => [ 'roas_next' => 8.5 ] ] + $row;
		$this->assertSame( [], AdsReport::altered( [ 'campaigns' => [ $told ] ], self::dossier( [] ) ), 'Làm đúng như khuyên thì không báo.' );
		$this->assertStringContainsString( 'đúng như bản phân tích khuyên', AdsReport::renewed( [ 'campaigns' => [ $told ] ], self::dossier( [] ) )['campaigns'][0]['note'] );
		$less = self::dossier( [ 'roas_target' => 7.0 ] );
		$this->assertNotSame( [], AdsReport::altered( [ 'campaigns' => [ $told ] ], $less ), 'Có nâng nhưng chưa tới mức được khuyên.' );

		$keep = [ 'verdict' => 'keep', 'settings' => [ 'roas_target' => 8.5, 'budget' => 100000, 'bidding' => 'gmv_max_roas' ] ] + $row;
		$same = AdsReport::renewed( [ 'campaigns' => [ $keep ] ], self::dossier( [] ) )['campaigns'][0];
		$this->assertSame( [ AdsReport::BY_AI, 'Sau lần phân tích đã đổi ngân sách 100.000 ₫ → 200.000 ₫.' ], [ $same['by'], $same['note'] ], 'Shopee tự nâng ngân sách ngày sale: lời AI vẫn dùng được.' );
		$this->assertSame( [], AdsReport::altered( [ 'campaigns' => [ $keep ] ], self::dossier( [] ) ) );
		unset( $keep['settings'] );
		$this->assertSame( AdsReport::BY_AI, AdsReport::renewed( [ 'campaigns' => [ $keep ] ], self::dossier( [] ) )['campaigns'][0]['by'], 'Bản trước 0.27.6 không giữ cài đặt lúc phân tích.' );
	}

	/** Nhận định cần bấm nút thì phải có đề xuất đi kèm. */
	public function test_a_verdict_that_asks_for_a_click_needs_its_proposal(): void {
		$low    = self::dossier( [ 'roas_target' => 6.3 ] );
		$review = [ 'campaign_reviews' => [ [ 'campaign_id' => 21, 'verdict' => 'fix' ] ], 'actions' => [] ];
		$said   = implode( ' ', array_column( AdsAnswer::errors( $review, $low, [ 'actions' ] ), 'text' ) );
		$this->assertStringContainsString( 'không có đề xuất đổi ROAS mục tiêu thành 8,50 (roas) đi kèm', $said );
		$review['actions'] = [ [ 'action' => 'roas', 'campaign_id' => 21, 'roas' => 8.5, 'why' => 'Mục tiêu dưới hòa vốn.', 'evidence' => [ 'campaigns.21.break_even_roas' ] ] ];
		$this->assertStringNotContainsString( 'đi kèm', implode( ' ', array_column( AdsAnswer::errors( $review, $low, [ 'actions' ] ), 'text' ) ) );
	}

	/**
	 * Cả nghìn ngày chạy giả với đủ kiểu người bán: nghe lời, vọc cài đặt, bật tắt, để yên. Ngày nào cũng phải đúng: lời khuyên
	 * làm được, không nói ngược hôm trước, hai tab như nhau, câu chữ không hỏng.
	 */
	public function test_the_rules_never_contradict_each_other(): void {
		$pick = static function ( array $list ) {
			return $list[ mt_rand( 0, count( $list ) - 1 ) ];
		};
		$looks = 0;
		for ( $seed = 1; $seed <= 12; $seed++ ) {
			mt_srand( $seed );
			$world         = new AdsWorld( '2026-08-01' );
			$world->limits = $pick( [ [], [ 'budget_max' => 300000, 'day_cap' => 700000 ], [ 'roas_max' => 12, 'roas_min' => 3 ] ] );
			$owner         = [];
			for ( $id = 1; $id <= 3; $id++ ) {
				$even                       = $pick( [ 2.2, 5.0, 6.79, 14.0, 0 ] );
				$world->goods[ 900 + $id ] = [ 'even' => (float) $even, 'price' => $pick( [ 90000, 390000, 2990000 ] ), 'stock' => $pick( [ 0, 5, 5000, 5000 ] ), 'high' => $pick( [ 6.0, 9.4, 15.0 ] ), 'cancel' => $pick( [ 0.0, 0.5, 1.0 ] ), 'known' => mt_rand( 0, 3 ) > 0 ];
				$world->open( $id, [ 'budget' => $pick( [ 60000, 200000, 665291 ] ), 'goal' => (float) $pick( [ 0, 2.0, 6.3, 9.0 ] ), 'truth' => $pick( [ 0.0, 0.3, 1.0, 2.0 ] ) * max( 3, $even ), 'type' => mt_rand( 0, 9 ) ? 'manual' : 'auto' ] );
				$owner[ $id ] = $pick( [ 'follows', 'follows', 'fiddles', 'blinks', 'idle' ] );
			}
			$body = [];
			$last = [];
			for ( $day = 0; $day < 60; $day++ ) {
				$dossier = $world->dossier();
				if ( 0 === $day % 10 ) {
					$reviews = [];
					foreach ( $dossier['campaigns'] as $id => $row ) {
						$reviews[] = [ 'campaign_id' => $id, 'verdict' => $pick( $row['check']['verdicts'] ), 'why' => 'Lời AI.', 'do' => 'Việc AI.', 'watch' => 'Mốc.', 'check_on' => AdsMetrics::shift( $dossier['date'], 25 ) ];
					}
					$body = AdsReport::build( [ 'campaign_reviews' => $reviews ], $dossier )['body'];
				}
				$advice = array_column( AdsReport::renewed( $body, $dossier )['campaigns'], null, 'campaign_id' );
				$plain  = array_column( AdsReport::by_numbers( $dossier ), null, 'campaign_id' );
				foreach ( $dossier['campaigns'] as $id => $row ) {
					++$looks;
					$check = $row['check'];
					$about = 'Shop ' . $seed . ', ngày ' . $day . ', chiến dịch ' . $id . ' (' . $owner[ $id ] . '): ' . wp_json_encode( [ $row['status'], $check ], JSON_UNESCAPED_UNICODE );
					$this->assertNotSame( [], $check['verdicts'], $about );
					$text = [ $check['result_text'], $check['target_text'] ?? '', $check['hold'] ?? '', AdsDiagnosis::stop_text( $check ), $advice[ $id ]['note'] ?? '', implode( ' ', array_merge( $check['missing'] ?? [], $check['signals'] ?? [] ) ) ];
					foreach ( $check['verdicts'] as $verdict ) {
						$ask = AdsWorld::ask( $id, $verdict, $row );
						if ( $ask && 'auto' !== $row['ad_type'] ) {
							$this->assertSame( '', AdviceGuard::check( $ask, $dossier )['problem'], $verdict . ' ' . $about );
						}
						$order  = AdsDiagnosis::order( $verdict, $row, $dossier['date'] );
						$text[] = $order['do'];
						$text[] = $order['watch'];
						$this->assertTrue( '' === $order['check_on'] || $order['check_on'] > $dossier['date'], $about );
					}
					foreach ( $text as $line ) {
						$this->assertDoesNotMatchRegularExpression( '/INF|NAN|  |\.\.|\s[.,;:]|\b0 ngày trước|-\d+ (?:ngày|₫|đơn)|\b0 ₫|\b0 đơn|Array|\(\)/u', $line, $about );
					}
					if ( ! empty( $check['stop_hit'] ) ) {
						$this->assertSame( [ 'stop' ], $check['verdicts'], $about );
					}
					if ( ! empty( $check['target_low'] ) && AdsDiagnosis::PROFIT !== $check['result'] ) {
						$this->assertContains( $check['verdicts'][0], [ 'fix', 'stop', 'off', 'again' ], $about );
					}
					if ( in_array( 'more', $check['verdicts'], true ) ) {
						$this->assertSame( AdsDiagnosis::PROFIT, $check['result'], $about );
					}
					$this->assertContains( $advice[ $id ]['verdict'], $check['verdicts'], $about );
					if ( AdsReport::BY_RULE === $advice[ $id ]['by'] ) {
						$this->assertSame( $plain[ $id ]['verdict'], $advice[ $id ]['verdict'], $about );
					}
					$did = $last[ $id ] ?? '';
					if ( empty( $check['stop_hit'] ) && empty( $check['unfit'] ) && ( $check['orders_then'] ?? 1 ) ) {
						$this->assertFalse( 'pause' === $did && 'again' === $check['verdicts'][0], 'Hôm qua bảo dừng, hôm nay bảo bật lại. ' . $about );
					}
					$last[ $id ] = '';
					if ( 'follows' === $owner[ $id ] ) {
						$last[ $id ] = $world->follow( $id, $check['verdicts'][0], $check );
					} elseif ( 'fiddles' === $owner[ $id ] && 1 === $day % 4 ) {
						$world->set( $id, 'roas_target', (float) $pick( [ 5.0, 6.3, 7.0, 9.0 ] ) );
					} elseif ( 'blinks' === $owner[ $id ] && 1 === $day % 5 ) {
						$world->set( $id, 'status', 'ongoing' === $row['status'] ? 'paused' : 'ongoing' );
					}
				}
				$world->sleep();
			}
		}
		$this->assertSame( 12 * 60 * 3, $looks );
	}

	/** Vọc cài đặt hay bật tắt liên tục mà không ra đơn nào thì vẫn bị bảo dừng ngay khi tiêu tới mốc. */
	public function test_changing_all_the_time_still_reaches_the_stop(): void {
		foreach ( [ 'fiddles', 'blinks' ] as $owner ) {
			mt_srand( 7 );
			$world              = new AdsWorld( '2026-08-01' );
			$world->goods[901] = [ 'even' => 5.0, 'price' => 390000, 'stock' => 50, 'high' => 15.0, 'cancel' => 0.0, 'known' => true ];
			$world->open( 1, [ 'budget' => 100000, 'goal' => 7.0, 'truth' => 0.0 ] );
			$stopped = null;
			for ( $day = 0; $day < 40 && null === $stopped; $day++ ) {
				$row   = $world->dossier()['campaigns'][1];
				$spent = array_sum( array_column( $world->days[1], 'expense' ) ) / 100;
				if ( 'stop' === ( $row['check']['verdicts'][0] ?? '' ) ) {
					$stopped = $spent;
				} elseif ( 'fiddles' === $owner && 1 === $day % 2 ) {
					$world->set( 1, 'roas_target', 2 === $day % 4 ? 7.0 : 6.5 );
				} elseif ( 'blinks' === $owner && $day > 0 ) {
					$world->set( 1, 'status', 'ongoing' === $row['status'] ? 'paused' : 'ongoing' );
				}
				$world->sleep();
			}
			$this->assertNotNull( $stopped, $owner );
			$this->assertLessThan( 3 * 78000 + 3 * 120000, $stopped, $owner . ': mốc là 234.000 ₫, tính dư ngày đầu và hôm nay.' );
		}
	}
}
