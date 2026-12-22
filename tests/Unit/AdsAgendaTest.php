<?php

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Ads\AdsAgenda;
use Opalina\ShopeeSync\Ads\AdsMarket;
use PHPUnit\Framework\TestCase;

/** Bản phân tích thành lịch việc theo ngày; plugin chỉ sắp xếp, không viết thêm nhận định. */
final class AdsAgendaTest extends TestCase {

	const TODAY = '2026-12-22';

	private static function body(): array {
		return [
			'campaigns' => [
				[ 'campaign_id' => 1, 'name' => 'Nhẫn Garnet', 'verdict' => 'stop', 'do' => 'Tạm dừng hôm nay.', 'check_on' => '2027-01-05' ],
				[ 'campaign_id' => 2, 'name' => 'Bông tai', 'verdict' => 'stop', 'do' => 'Tạm dừng.' ],
				[ 'campaign_id' => 3, 'name' => 'Dây chuyền', 'verdict' => 'keep', 'watch' => 'ROAS dưới 5 thì dừng.', 'check_on' => '2027-01-05' ],
				[ 'campaign_id' => 4, 'name' => 'Lắc tay', 'verdict' => 'wait', 'watch' => 'Đủ 10 đơn chưa.', 'check_on' => '2026-12-20' ],
				[ 'campaign_id' => 5, 'name' => 'Đã nghỉ', 'verdict' => 'stop', 'do' => 'x', 'check_on' => '2027-01-02' ],
				[ 'campaign_id' => 6, 'name' => 'Mặt dây', 'verdict' => 'again', 'do' => 'Bật lại.' ],
			],
			'next_ads'  => [
				[ 'item_id' => 90, 'name' => 'Nhẫn Citrine', 'decision' => 'run', 'before' => [ 'Thêm video' ], 'budget' => 100000, 'roas' => 6.3, 'from' => '2026-12-28', 'to' => '2027-02-14', 'stop_when' => 'Dưới 3 đơn.' ],
				[ 'item_id' => 91, 'name' => 'Nhẫn Ruby', 'decision' => 'run', 'budget' => 150000, 'bidding' => 'auto', 'from' => '' ],
				[ 'item_id' => 92, 'name' => 'Nhẫn Topaz', 'decision' => 'run', 'budget' => 150000, 'roas' => 5 ],
				[ 'item_id' => 93, 'name' => 'Không chạy', 'decision' => 'skip', 'before' => [ 'Không đưa vào lịch' ] ],
			],
			'flagships' => [ [ 'item_id' => 90, 'name' => 'Nhẫn Citrine', 'do' => [ 'Thêm video', 'Xin đánh giá', 'Việc thứ ba' ] ] ],
			'events'    => [ [ 'name' => 'Valentine', 'from' => '2027-01-31', 'advice' => 'Dồn tiền cho nhẫn đôi.' ], [ 'name' => 'Đã qua', 'from' => '2026-12-01' ] ],
		];
	}

	public function test_jobs_by_day(): void {
		$open     = [ [ 'action' => 'pause', 'campaign_id' => 2, 'item_id' => 0 ], [ 'action' => 'create', 'campaign_id' => 0, 'item_id' => 92 ] ];
		$statuses = [ 1 => 'ongoing', 2 => 'ongoing', 3 => 'ongoing', 4 => 'ongoing', 5 => 'ended', 6 => 'paused' ];
		$agenda   = AdsAgenda::build( self::body(), $open, $statuses, self::TODAY );
		$this->assertSame( [ 'now', 'prep', '2026-12-28', '2027-01-05', '2027-01-11', '2027-01-31', '2027-02-14' ], array_keys( $agenda ) );
		$this->assertSame(
			[ 'Dừng Nhẫn Garnet', 'Đến hạn xem lại Lắc tay', 'Chạy lại Mặt dây', 'Mở chiến dịch Nhẫn Ruby' ],
			array_map(
				static function ( array $job ): string {
					return $job['what'] . ' ' . $job['name'];
				},
				$agenda['now']
			),
			'Việc đã có đề xuất chờ duyệt thì không ghi lại; chiến dịch đã nghỉ thì không nhắc dừng.'
		);
		$this->assertSame( [ 'Thêm video', 'Xin đánh giá' ], array_column( $agenda['prep'], 'detail' ), 'Cùng một việc của cùng một món chỉ ghi một lần.' );
		$this->assertSame( 'Ngân sách 100.000 ₫ mỗi ngày, ROAS mục tiêu 6,30.', $agenda['2026-12-28'][0]['detail'] );
		$this->assertSame( [ 'Xem lại' ], array_column( $agenda['2027-01-05'], 'what' ), 'Chiến dịch phải dừng thì không hẹn ngày xem lại.' );
		$this->assertSame( [ 'Chấm kết quả 14 ngày', 'Dừng khi: Dưới 3 đơn.' ], [ $agenda['2027-01-11'][0]['what'], $agenda['2027-01-11'][0]['detail'] ] );
		$this->assertSame( [], AdsAgenda::build( [], [], [], self::TODAY ) );
	}

	public function test_the_emergency_stop_comes_first(): void {
		$check     = [ 'stop_spend' => 410000, 'stop_from' => '2026-12-18', 'stop_spent' => 430000, 'stop_hit' => true ];
		$campaigns = [
			3 => [ 'name' => 'Dây chuyền', 'check' => $check ],
			4 => [ 'name' => 'Lắc tay', 'check' => [ 'stop_hit' => false ] + $check ],
			5 => [ 'name' => 'Đã nghỉ', 'check' => $check ],
		];
		$statuses  = [ 1 => 'ongoing', 2 => 'ongoing', 3 => 'ongoing', 4 => 'ongoing', 5 => 'ended', 6 => 'paused' ];
		$agenda    = AdsAgenda::build( self::body(), [], $statuses, self::TODAY, $campaigns );
		$this->assertSame( [ 'Dừng khẩn', 'Dây chuyền', '#opl-campaign-3' ], [ $agenda['now'][0]['what'], $agenda['now'][0]['name'], $agenda['now'][0]['link'] ] );
		$this->assertStringContainsString( 'đã tiêu 430.000 ₫ mà không có đơn nào', $agenda['now'][0]['detail'] );
		$this->assertArrayNotHasKey( '2027-01-05', $agenda, 'Phải dừng hôm nay thì không hẹn ngày xem lại.' );
		$asked = AdsAgenda::build( self::body(), [ [ 'action' => 'pause', 'campaign_id' => 3 ] ], $statuses, self::TODAY, $campaigns );
		$this->assertNotContains( 'Dừng khẩn', array_column( $asked['now'], 'what' ), 'Đã có đề xuất tạm dừng chờ duyệt.' );
		$other = AdsAgenda::build( self::body(), [ [ 'action' => 'budget', 'campaign_id' => 3 ] ], $statuses, self::TODAY, $campaigns );
		$this->assertContains( 'Dừng khẩn', array_column( $other['now'], 'what' ), 'Đề xuất khác không thay cho việc dừng.' );
	}

	/** Lúc phân tích AI ghi "Chờ số" cho chiến dịch vừa mở lại; hôm nay tính lại thì đó là cài đặt cũ đang lỗ. */
	public function test_an_old_answer_does_not_hide_a_stop_of_today(): void {
		$body      = [ 'next_ads' => [], 'campaigns' => [ [ 'campaign_id' => 3, 'name' => 'Dây chuyền', 'verdict' => 'wait', 'do' => 'Để yên.', 'watch' => 'ROAS dưới 5 thì dừng.', 'check_on' => '2027-01-12' ] ] ];
		$campaigns = static function ( array $may ): array {
			return [ 3 => [ 'name' => 'Dây chuyền', 'check' => [ 'verdicts' => $may, 'result_text' => 'Lỗ: ROAS 0,99, hòa vốn 7,32.' ] ] ];
		};
		$agenda    = AdsAgenda::build( $body, [], [ 3 => 'ongoing' ], self::TODAY, $campaigns( [ 'stop', 'fix' ] ) );
		$this->assertSame( [ 'now' ], array_keys( $agenda ), 'Phải dừng thì không hẹn ngày xem lại nữa.' );
		$this->assertSame( [ 'Dừng', 'Dây chuyền', 'Lỗ: ROAS 0,99, hòa vốn 7,32.' ], [ $agenda['now'][0]['what'], $agenda['now'][0]['name'], $agenda['now'][0]['detail'] ] );
		$this->assertSame( [ '2027-01-12' ], array_keys( AdsAgenda::build( $body, [], [ 3 => 'ongoing' ], self::TODAY, $campaigns( [ 'wait', 'stop', 'fix' ] ) ) ), 'Cài đặt mới vẫn được chờ số.' );
		$this->assertSame( [], AdsAgenda::build( $body, [], [ 3 => 'ended' ], self::TODAY, $campaigns( [ 'stop', 'fix' ] ) ), 'Đã nghỉ thì không nhắc dừng.' );
	}

	public function test_only_a_proposal_to_pause_stands_in_for_the_stop(): void {
		$now = static function ( array $body, array $open ): array {
			return array_column( AdsAgenda::build( $body, $open, [ 1 => 'ongoing', 6 => 'paused' ], self::TODAY )['now'] ?? [], 'name' );
		};
		$body = [ 'next_ads' => [] ] + self::body();
		$this->assertContains( 'Nhẫn Garnet', $now( $body, [ [ 'action' => 'note', 'campaign_id' => 1 ] ] ), 'Ghi chú không thay cho việc dừng.' );
		$this->assertNotContains( 'Nhẫn Garnet', $now( $body, [ [ 'action' => 'pause', 'campaign_id' => 1 ] ] ) );
		$this->assertNotContains( 'Mặt dây', $now( $body, [ [ 'action' => 'resume', 'campaign_id' => 6 ] ] ) );
	}

	public function test_a_product_that_got_a_campaign_is_not_opened_again(): void {
		$body = self::body();
		$body['next_ads'][0]['campaign_id'] = 7;
		$body['next_ads'][1]['campaign_id'] = 8;
		$agenda = AdsAgenda::build( [ 'next_ads' => $body['next_ads'] ], [], [], self::TODAY );
		$this->assertSame( [ 'now' ], array_keys( $agenda ) );
		$this->assertSame( [ 'Nhẫn Topaz' ], array_column( $agenda['now'], 'name' ) );
	}

	public function test_the_settings_in_one_line(): void {
		$this->assertSame( 'Ngân sách 150.000 ₫ mỗi ngày, GMV Max tự động.', AdsAgenda::setup( [ 'budget' => 150000, 'bidding' => 'auto', 'roas' => 0 ] ) );
		$this->assertSame( '', AdsAgenda::setup( [] ) );
	}

	public function test_the_budget_when_every_proposal_is_approved(): void {
		$open = [
			[ 'body' => [ 'old' => [ 'status' => 'ongoing', 'budget' => 300000 ], 'new' => [ 'status' => 'paused', 'budget' => 300000 ] ] ],
			[ 'body' => [ 'old' => [ 'status' => 'paused', 'budget' => 100000 ], 'new' => [ 'status' => 'ongoing', 'budget' => 100000 ] ] ],
			[ 'body' => [ 'old' => [ 'status' => 'ongoing', 'budget' => 200000 ], 'new' => [ 'status' => 'ongoing', 'budget' => 240000 ] ] ],
			[ 'body' => [ 'old' => [], 'new' => [ 'status' => 'ongoing', 'budget' => 150000 ] ] ],
			[ 'body' => [ 'old' => [], 'new' => [] ] ],
		];
		$this->assertSame( 990000, AdsAgenda::budget_after( $open, 1000000 ) );
	}

	public function test_how_the_campaigns_stand(): void {
		$standing = AdsAgenda::standing(
			[
				[ 'status' => 'ongoing', 'check' => [ 'result' => 'lỗ', 'data' => 'đủ' ] ],
				[ 'status' => 'paused', 'check' => [ 'result' => 'lỗ', 'data' => 'tạm đủ' ] ],
				[ 'status' => 'ended', 'check' => [ 'result' => 'lãi', 'data' => 'đủ' ] ],
			]
		);
		$this->assertSame( [ 2, 2, 0, 1, 1 ], [ $standing['count'], $standing['result']['lỗ'], $standing['result']['lãi'], $standing['data']['đủ'], $standing['data']['tạm đủ'] ] );
	}

	public function test_flagships_are_searched_first(): void {
		$dossier = [
			'flagships' => [ [ 'item_id' => 5 ], [ 'item_id' => 6 ], [ 'item_id' => 99 ] ],
			'products'  => [
				1 => [ 'ads_all' => [ 'spent' => 900 ], 'fit' => [ 'score' => 20 ] ],
				2 => [ 'ads_all' => [ 'spent' => 500 ], 'fit' => [ 'score' => 20 ] ],
				3 => [ 'fit' => [ 'score' => 90 ] ],
				5 => [ 'fit' => [ 'score' => 10 ] ],
				6 => [ 'fit' => [ 'score' => 10 ] ],
			],
		];
		$this->assertSame( [ 5, 6, 1, 3 ], AdsMarket::picked( $dossier, 4 ) );
		$this->assertSame( [ 5, 1 ], AdsMarket::picked( $dossier, 2 ), 'Luôn chừa một chỗ cho món tốn tiền quảng cáo nhất.' );
		$this->assertSame( [ 1, 2, 3 ], AdsMarket::picked( [ 'flagships' => [] ] + $dossier, 4 ) );
	}
}
