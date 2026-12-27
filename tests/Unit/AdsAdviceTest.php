<?php
/**
 * Advice about the ads: what may be proposed, what counts as a reason, and what may be sent to Shopee.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Ads\AdsAdvisor;
use Opalina\ShopeeSync\Ads\AdsCalendar;
use Opalina\ShopeeSync\Ads\AdsDiagnosis;
use Opalina\ShopeeSync\Ads\AdsEvidence;
use Opalina\ShopeeSync\Ads\AdsFit;
use Opalina\ShopeeSync\Ads\AdsImport;
use Opalina\ShopeeSync\Ads\AdsMetrics;
use Opalina\ShopeeSync\Ads\AdsPromos;
use Opalina\ShopeeSync\Ads\AdsProse;
use Opalina\ShopeeSync\Ads\AdsReport;
use Opalina\ShopeeSync\Ads\AdsRepository;
use Opalina\ShopeeSync\Ads\AdsWriter;
use Opalina\ShopeeSync\Ads\ListingAudit;
use Opalina\ShopeeSync\Ads\AdviceGuard;
use Opalina\ShopeeSync\Ads\AdviceRepository;
use Opalina\ShopeeSync\Ai\AiPrompts;
use Opalina\ShopeeSync\Api\Client;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Tests\Support\SqliteWpdb;
use PHPUnit\Framework\TestCase;

final class AdsAdviceTest extends TestCase {

	/** 16/12/2026 13:00 giờ Việt Nam. */
	const NOW = 1797400800;

	/** @var mixed */
	private $saved_wpdb;

	protected function setUp(): void {
		$this->saved_wpdb            = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['opl_test_options'] = [];
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb']             = $this->saved_wpdb;
		$GLOBALS['opl_test_options'] = [];
	}

	/** Một hồ sơ nhỏ: 1 lãi, 2 lỗ, 3 tạm dừng, 4 đang học. */
	private static function dossier( array $limits = [] ): array {
		$campaign = static function ( array $more ): array {
			return $more + [ 'name' => 'Nhẫn Garnet', 'status' => 'ongoing', 'ad_type' => 'manual', 'item_id' => 900, 'bidding' => 'gmv_max_roas', 'budget' => 100000, 'roas_target' => 5.0, 'break_even_roas' => 2.75, 'closed14' => [ 'spent' => 1400000, 'roas' => 4.12, 'orders' => 9 ] ];
		};
		return [
			'date'      => '2026-12-16',
			'limits'    => $limits,
			'account'   => [ 'daily_budget_of_all_ads' => 300000, 'spent_this_month' => 2000000 ],
			'campaigns' => [
				1 => $campaign( [] ),
				2 => $campaign( [ 'name' => 'Bông tai', 'item_id' => 901, 'check' => [ 'result' => 'lỗ', 'result_text' => 'ROAS 0,59 với 1 đơn dưới mức hòa vốn.', 'verdicts' => [ 'stop', 'fix' ] ], 'closed14' => [ 'spent' => 892446, 'roas' => 0.59, 'orders' => 1 ] ] ),
				3 => $campaign( [ 'name' => 'Mặt dây', 'item_id' => 902, 'status' => 'paused', 'days_since_change' => 20 ] ),
				4 => $campaign( [ 'name' => 'Mới mở', 'item_id' => 903, 'learning' => true, 'bidding' => 'gmv_max_auto', 'roas_target' => null ] ),
			],
			'products'  => [
				900 => [ 'name' => 'Nhẫn Garnet', 'stock' => 12, 'campaigns' => [ 1 ], 'shopee_roas' => [ 'low' => 3.0, 'mid' => 5.0, 'high' => 8.0 ], 'shopee_budget' => [ 'min' => 60000 ] ],
				902 => [ 'name' => 'Mặt dây', 'stock' => 0, 'campaigns' => [ 3 ] ],
				904 => [ 'name' => 'Dây chuyền ngọc trai', 'stock' => 8, 'break_even_roas' => 2.5, 'shopee_roas' => [ 'mid' => 5.0, 'high' => 7.0 ], 'shopee_budget' => [ 'min' => 80000 ] ],
				905 => [ 'name' => 'Món bán lỗ', 'stock' => 8, 'loses_without_ads' => true ],
			],
			'months'    => [ '2026-11' => [ 'shop_orders' => 41 ] ],
		];
	}

	private static function problem( array $ask, array $limits = [] ): string {
		return AdviceGuard::check( $ask, self::dossier( $limits ) )['problem'];
	}

	public function test_what_may_be_done_with_a_running_campaign(): void {
		$up = AdviceGuard::check( [ 'action' => 'budget', 'campaign_id' => 1, 'budget' => 120400 ], self::dossier() );
		$this->assertSame( [ '', 100000, 120000 ], [ $up['problem'], $up['old']['budget'], $up['new']['budget'] ], 'Làm tròn tới 1.000 ₫.' );
		$this->assertStringContainsString( 'tối đa 20%', self::problem( [ 'action' => 'budget', 'campaign_id' => 1, 'budget' => 125000 ] ) );
		$this->assertStringContainsString( 'tối đa 20%', self::problem( [ 'action' => 'budget', 'campaign_id' => 1, 'budget' => 70000 ] ) );
		$this->assertStringContainsString( 'giống ngân sách cũ', self::problem( [ 'action' => 'budget', 'campaign_id' => 1, 'budget' => 100300 ] ) );
		$this->assertStringContainsString( 'đang lỗ', self::problem( [ 'action' => 'budget', 'campaign_id' => 2, 'budget' => 120000 ] ), 'Không tăng tiền cho chiến dịch đang lỗ.' );
		$this->assertSame( '', self::problem( [ 'action' => 'budget', 'campaign_id' => 2, 'budget' => 80000 ] ), 'Giảm thì được.' );
		$burnt                                       = self::dossier();
		$burnt['campaigns'][1]['check']['stop_hit'] = true;
		$this->assertStringContainsString( 'mốc dừng khẩn', AdviceGuard::check( [ 'action' => 'budget', 'campaign_id' => 1, 'budget' => 120000 ], $burnt )['problem'] );
		$this->assertStringContainsString( 'vượt hạn mức', self::problem( [ 'action' => 'budget', 'campaign_id' => 1, 'budget' => 120000 ], [ 'budget_max' => 110000 ] ) );
		$this->assertStringContainsString( 'vượt trần', self::problem( [ 'action' => 'budget', 'campaign_id' => 1, 'budget' => 120000 ], [ 'day_cap' => 310000 ] ) );
		$this->assertStringContainsString( 'trần của tháng', self::problem( [ 'action' => 'budget', 'campaign_id' => 1, 'budget' => 120000 ], [ 'month_cap' => 2000000 ] ) );
		$this->assertStringContainsString( 'ngày học', self::problem( [ 'action' => 'budget', 'campaign_id' => 4, 'budget' => 110000 ] ) );

		$goal = AdviceGuard::check( [ 'action' => 'roas', 'campaign_id' => 1, 'roas' => 5.96 ], self::dossier() );
		$this->assertSame( [ '', 5.0, 6.0 ], [ $goal['problem'], $goal['old']['roas'], $goal['new']['roas'] ], 'Shopee chỉ giữ một số lẻ.' );
		$this->assertStringContainsString( 'tối đa 20%', self::problem( [ 'action' => 'roas', 'campaign_id' => 1, 'roas' => 7 ] ) );

		$this->assertSame( 'paused', AdviceGuard::check( [ 'action' => 'pause', 'campaign_id' => 2 ], self::dossier() )['new']['status'] );
		$this->assertNotSame( [], AdviceGuard::check( [ 'action' => 'pause', 'campaign_id' => 4 ], self::dossier() )['warnings'], 'Dừng chiến dịch đang học thì được, có nhắc.' );
		$this->assertStringContainsString( 'không đang chạy', self::problem( [ 'action' => 'pause', 'campaign_id' => 3 ] ) );
		$this->assertStringContainsString( 'hết hàng', self::problem( [ 'action' => 'resume', 'campaign_id' => 3 ] ) );
		foreach ( [ [ 'action' => 'delete', 'campaign_id' => 1 ], [ 'action' => 'stop', 'campaign_id' => 1 ], [ 'action' => 'pause', 'campaign_id' => 99 ], [] ] as $ask ) {
			$this->assertNotSame( '', self::problem( $ask ) );
		}
	}

	public function test_a_roas_goal_never_goes_below_break_even(): void {
		$dossier                                     = self::dossier();
		$dossier['campaigns'][1]['roas_target']      = 3.0;
		$dossier['campaigns'][1]['break_even_roas'] = 2.75;
		$this->assertStringContainsString( 'hòa vốn', AdviceGuard::check( [ 'action' => 'roas', 'campaign_id' => 1, 'roas' => 2.5 ], $dossier )['problem'] );
		$dossier['campaigns'][1]['roas_target'] = 9.5;
		$this->assertStringContainsString( '125%', AdviceGuard::check( [ 'action' => 'roas', 'campaign_id' => 1, 'roas' => 10.5 ], $dossier )['problem'] );
	}

	public function test_a_new_campaign(): void {
		$ask  = [ 'action' => 'create', 'item_id' => 904, 'budget' => 100000, 'roas' => 4 ];
		$made = AdviceGuard::check( $ask, self::dossier() );
		$this->assertSame( [ '', 'ongoing', 100000, 4.0, '2026-12-16', '' ], [ $made['problem'], $made['new']['status'], $made['new']['budget'], $made['new']['roas'], $made['new']['start_date'], $made['new']['end_date'] ] );
		$season = AdviceGuard::check( $ask + [ 'start_date' => '2027-01-30', 'end_date' => '2027-02-15' ], self::dossier() );
		$this->assertSame( [ '', 'scheduled', '2027-01-30' ], [ $season['problem'], $season['new']['status'], $season['new']['start_date'] ] );
		$this->assertSame( '2026-12-16', AdviceGuard::check( $ask + [ 'start_date' => '2027-01-30' ], self::dossier() )['new']['start_date'], 'Không có ngày kết thúc thì Shopee bắt chạy từ hôm nay.' );
		foreach ( [
			'đang có chiến dịch' => [ 'item_id' => 900 ],
			'tạm dừng'           => [ 'item_id' => 902 ],
			'không còn lãi'      => [ 'item_id' => 905 ],
			'Không có sản phẩm'  => [ 'item_id' => 1 ],
			'thấp nhất'          => [ 'budget' => 50000 ],
			'Thiếu ngân sách'    => [ 'budget' => 0 ],
			'hòa vốn'            => [ 'roas' => 2 ],
			'Thiếu ROAS'         => [ 'roas' => 0 ],
			'không hợp lệ'       => [ 'start_date' => '2027-02-15', 'end_date' => '2027-01-30' ],
		] as $why => $change ) {
			$this->assertStringContainsString( $why, self::problem( $change + $ask ) );
		}
		$this->assertStringContainsString( 'vượt trần', self::problem( $ask, [ 'day_cap' => 350000 ] ) );
	}

	public function test_reasons_are_looked_up_not_believed(): void {
		$dossier = self::dossier();
		$this->assertSame( 0.59, AdsEvidence::at( $dossier, 'campaigns.2.closed14.roas' ) );
		$this->assertNull( AdsEvidence::at( $dossier, 'campaigns.2.closed14' ), 'Một nhóm số không phải là một con số.' );
		$found = AdsEvidence::collect( $dossier, [ 'campaigns.2.closed14.roas', 'campaigns.2.closed14.roas', 'campaigns.77.d7.roas', [ 'path' => 'months.2026-11.shop_orders' ], 5, 'limits.day_cap' ] );
		$this->assertSame( [ 'Chiến dịch "Bông tai" · 14 ngày đã chốt số · ROAS: 0,59', 'Tháng · 11/2026 · đơn cả shop: 41' ], array_column( $found, 'text' ) );
		$this->assertSame( 'Sản phẩm "Nhẫn Garnet" · ngân sách Shopee gợi ý · thấp nhất: 60.000 ₫', AdsEvidence::explain( $dossier, 'products.900.shopee_budget.min' ) );
		$this->assertSame( '14 ngày đã chốt số · ROAS: 0,59', AdsEvidence::explain( $dossier, 'campaigns.2.closed14.roas', [ 2 ] ), 'Đề xuất về chính chiến dịch này thì khỏi lặp tên.' );
		$this->assertSame( 'ROAS hòa vốn: 2,75', AdsEvidence::explain( $dossier, 'campaigns.2.break_even_roas', [ 2 ] ) );
		$this->assertSame( [], AdsEvidence::collect( $dossier, 'không phải danh sách' ) );

		$this->assertSame( [], AdsEvidence::unknown_numbers( 'Tiêu 892.446 ₫ (khoảng 892 nghìn), ROAS 0,59 trong 14 ngày, trước 12.12 và 14/02/2027.', $dossier ) );
		$this->assertSame( [], AdsEvidence::unknown_numbers( 'Đã tiêu 1,4 triệu, ra 9 đơn, chiếm 47% ngân sách.', $dossier ) );
		$this->assertSame( [ '5.200.000', '8,40' ], AdsEvidence::unknown_numbers( 'Doanh số 5.200.000 ₫, ROAS 8,40.', $dossier ) );
	}

	public function test_an_analysis_is_checked_and_kept(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'Cần pdo_sqlite.' );
		}
		$db              = new SqliteWpdb();
		$GLOBALS['wpdb'] = $db;
		$db->create_tables( [ 'ads_reports', 'ads_advice', 'ads_daily', 'ads_campaigns' ] );
		$store  = new AdviceRepository();
		$good   = [ 'action' => 'pause', 'campaign_id' => 2, 'title' => 'Tạm dừng Bông tai', 'why' => 'ROAS 0,59 dưới hòa vốn 2,75.', 'evidence' => [ 'campaigns.2.closed14.roas' ] ];
		$answer = [
			'headline' => 'Bông tai đang đốt tiền',
			'summary'  => [ 'Tiêu 892.446 ₫ ra 1 đơn', '<script>alert(1)</script>Ý hai' ],
			'strategy' => 'Dồn tiền cho nhẫn.',
			'actions'  => [
				$good,
				$good,
				[ 'evidence' => [ 'campaigns.9.x' ], 'title' => 'Không căn cứ' ] + $good,
				[ 'action' => 'budget', 'campaign_id' => 1, 'budget' => 300000, 'title' => 'Tăng gấp ba', 'why' => 'x', 'evidence' => [ 'campaigns.1.budget' ] ],
				[ 'action' => 'note', 'title' => 'Chụp lại ảnh', 'why' => 'CTR 9,99% thấp.', 'evidence' => [] ],
				'rác',
			],
			'missing'  => 'Chưa có giá vốn',
		];
		$taken  = AdsAdvisor::take( 1, $answer, self::dossier(), AdsAdvisor::AI, 'model-x', self::NOW );
		$this->assertSame( [ 2, [ 'Không căn cứ', 'Tăng gấp ba' ] ], [ $taken['accepted'], array_column( $taken['rejected'], 'title' ) ] );
		$open = $store->with_status( 1, [ AdviceRepository::FRESH ] );
		$this->assertSame( [ 'note', 'pause' ], array_column( $open, 'action' ) );
		$this->assertSame( [ 901, 'paused', 'ongoing' ], [ $open[1]['item_id'], $open[1]['body']['new']['status'], $open[1]['body']['old']['status'] ] );
		$this->assertStringContainsString( '9,99', implode( ' ', $open[0]['body']['warnings'] ), 'Số bịa trong lời giải thích bị chỉ ra.' );
		$report = $store->reports( 1 )[0];
		$this->assertStringNotContainsString( '<script>', implode( ' ', $report['body']['summary'] ) );
		$this->assertSame( [ [ 'Chưa có giá vốn' ], [] ], [ $report['body']['missing'], $report['body']['doubts'] ] );

		// Bài mới thay đề xuất cũ chưa duyệt; cái đã duyệt thì giữ.
		$store->decide( $open[1]['id'], AdviceRepository::APPLIED, 'ok', 7, self::NOW );
		AdsAdvisor::take( 1, [ 'actions' => [], 'events' => [] ] + $answer, self::dossier(), AdsAdvisor::AGENT, 'hermes', self::NOW + 60 );
		$this->assertSame( [], $store->with_status( 1, [ AdviceRepository::FRESH ] ) );
		$this->assertCount( 1, $store->with_status( 1, [ AdviceRepository::EXPIRED ] ) );

		// Kết quả: 7 ngày trước so với 7 ngày sau, chỉ khi đã qua đủ 7 ngày.
		$ads = new AdsRepository();
		foreach ( [ '2026-12-10' => [ 5000000, 5000000, 1 ], '2026-12-16' => [ 900, 900, 9 ], '2026-12-20' => [ 2000000, 8000000, 2 ] ] as $day => [ $spent, $sales, $orders ] ) {
			$ads->save_day( 1, 2, $day, [ 'expense' => $spent, 'gmv' => $sales, 'orders' => $orders ] + array_fill_keys( AdsMetrics::FIELDS, 0 ), self::NOW );
		}
		$this->assertArrayNotHasKey( 'after', $store->digest( 1, $ads, self::NOW + 7 * DAY_IN_SECONDS )[0] );
		$went = $store->digest( 1, $ads, self::NOW + 8 * DAY_IN_SECONDS )[0];
		$this->assertSame( [ [ 'spent' => 50000, 'orders' => 1, 'roas' => 1.0 ], [ 'spent' => 20000, 'orders' => 2, 'roas' => 4.0 ], false ], [ $went['before'], $went['after'], $went['final'] ] );

		$this->expectException( SyncException::class );
		AdsAdvisor::take( 1, [ 'actions' => [] ], self::dossier(), AdsAdvisor::AI, '', self::NOW );
	}

	public function test_the_deeper_parts_are_kept(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'Cần pdo_sqlite.' );
		}
		$db              = new SqliteWpdb();
		$GLOBALS['wpdb'] = $db;
		$db->create_tables( [ 'ads_reports', 'ads_advice', 'ads_daily', 'ads_campaigns' ] );
		$dossier           = self::dossier();
		$dossier['market'] = [
			'products' => [
				'900' => [
					'query'   => 'Nhẫn Garnet giá bao nhiêu shopee',
					'sources' => [
						[
							'title'   => 'Nhẫn Garnet bạc',
							'url'     => 'https://shopee.vn/nhan-garnet',
							'snippet' => '₫350.000',
						],
					],
					'prices'  => [
						'count'  => 1,
						'min'    => 350000,
						'median' => 350000,
						'max'    => 350000,
					],
				],
			],
			'trends'   => [
				'now' => [
					'query'   => 'xu hướng',
					'sources' => [
						[
							'title' => 'Xu hướng 2026',
							'url'   => 'https://example.vn/xu-huong',
						],
					],
				],
			],
		];
		$pause  = [
			'action'     => 'pause',
			'campaign_id' => 2,
			'title'      => 'Tạm dừng Bông tai',
			'why'        => 'ROAS 0,59 dưới hòa vốn 2,75.',
			'steps'      => [ 'Tạm dừng chiến dịch', 'Sửa ảnh bìa', '' ],
			'confidence' => 'Cao',
			'evidence'   => [ 'campaigns.2.closed14.roas' ],
		];
		$answer = [
			'headline'         => 'Bông tai đang đốt tiền',
			'root_causes'      => [
				[
					'problem'  => 'Trang bán Bông tai yếu nên khách bấm mà không mua',
					'detail'   => 'Tiêu 892.446 ₫ trong 14 ngày mà chỉ ra 1 đơn.',
					'fix'      => 'Sửa trang trước, rồi mới chạy lại.',
					'evidence' => [ 'campaigns.2.closed14.spent' ],
				],
				[ 'detail' => 'Không có vấn đề thì bỏ.' ],
			],
			'campaign_reviews' => [
				[
					'campaign_id' => 2,
					'story'       => 'Mở với ROAS 5, càng chạy càng lỗ.',
					'verdict'     => 'dừng',
					'evidence'    => [ 'campaigns.2.closed14.roas' ],
				],
				[
					'campaign_id' => 2,
					'story'       => 'Lặp lại thì bỏ.',
				],
				[
					'campaign_id' => 77,
					'story'       => 'Chiến dịch không có thật.',
				],
			],
			'product_reviews'  => [
				[
					'item_id' => 900,
					'listing' => 'Chỉ có 3 ảnh, không video.',
					'market'  => 'Món tương tự bán khoảng 350.000 ₫.',
					'fix'     => 'Thêm ảnh đeo thật.',
					'sources' => [ 'https://shopee.vn/nhan-garnet', 'https://lừa-đảo.example/x', 'javascript:alert(1)' ],
				],
				[
					'item_id' => 999,
					'listing' => 'Món không có trong hồ sơ.',
				],
			],
			'market'           => [
				'now'       => 'Khách chuộng trang sức tối giản.',
				'next_year' => 'Ngọc trai tiếp tục được ưa chuộng.',
				'sources'   => [ [ 'url' => 'https://example.vn/xu-huong' ], 'https://khong-co.example' ],
			],
			'events'           => [
				[
					'name'       => 'Tết',
					'from'       => '2027-01-20',
					'to'         => '24/01/2027',
					'items'      => [ 900, 999, 900 ],
					'budget'     => 150000,
					'advice'     => 'Chạy nhẫn Garnet.',
					'confidence' => 'thấp',
					'sources'    => [ 'https://shopee.vn/nhan-garnet' ],
				],
			],
			'actions'          => [ $pause ],
		];
		AdsAdvisor::take( 1, $answer, $dossier, AdsAdvisor::AI, 'model-x', self::NOW );
		$store  = new AdviceRepository();
		$body   = $store->reports( 1 )[0]['body'];
		$this->assertSame( [ 'Trang bán Bông tai yếu nên khách bấm mà không mua' ], array_column( $body['root_causes'], 'problem' ) );
		$this->assertSame( [ [ 2, 'Bông tai', 'stop' ] ], array_map( null, array_column( $body['campaigns'], 'campaign_id' ), array_column( $body['campaigns'], 'name' ), array_column( $body['campaigns'], 'verdict' ) ) );
		$this->assertSame( [ 900 ], array_column( $body['products'], 'item_id' ) );
		$this->assertSame(
			[
				[
					'url'   => 'https://shopee.vn/nhan-garnet',
					'title' => 'Nhẫn Garnet bạc',
				],
			],
			$body['products'][0]['sources'],
			'Chỉ giữ trang mà công cụ tìm thật sự trả về.'
		);
		$this->assertSame( [ 'https://example.vn/xu-huong' ], array_column( $body['market']['sources'], 'url' ) );
		$this->assertSame( 'Ngọc trai tiếp tục được ưa chuộng.', $body['market']['next_year'] );
		$event = $body['events'][0];
		$this->assertSame( [ '2027-01-20', '', [ 900 ], 150000, AdsFit::LOW ], [ $event['from'], $event['to'], $event['items'], $event['budget'], $event['confidence'] ] );
		$this->assertSame( [], $body['doubts'], 'Số trong phần gốc rễ và trang bán đều có trong dữ liệu.' );

		$advice = $store->with_status( 1, [ AdviceRepository::FRESH ] )[0]['body'];
		$this->assertSame( [ [ 'Tạm dừng chiến dịch', 'Sửa ảnh bìa' ], AdsFit::HIGH ], [ $advice['steps'], $advice['confidence'] ] );
	}

	public function test_old_advice_expires(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'Cần pdo_sqlite.' );
		}
		$db              = new SqliteWpdb();
		$GLOBALS['wpdb'] = $db;
		$db->create_tables( [ 'ads_reports', 'ads_advice' ] );
		$store = new AdviceRepository();
		$id    = $store->add( 1, 1, 'pause', 2, 0, [], self::NOW );
		$store->expire( 1, 0, self::NOW + 2 * DAY_IN_SECONDS );
		$this->assertSame( AdviceRepository::FRESH, $store->find( 1, $id )['status'] );
		$store->expire( 1, 0, self::NOW + 4 * DAY_IN_SECONDS );
		$this->assertSame( AdviceRepository::EXPIRED, $store->find( 1, $id )['status'] );
		$this->assertNull( $store->find( 2, $id ), 'Không lấy được của shop khác.' );
	}

	/** Đường ghi quảng cáo hẹp hết mức: đúng hai API, đúng các trường, không xóa, không dừng hẳn. */
	public function test_only_approved_changes_can_reach_shopee(): void {
		$this->assertSame( [ 'pause', 'resume', 'change_budget', 'change_roas_target' ], Client::ADS_ACTIONS );
		$this->assertSame( array_values( AdsWriter::EDITS ), Client::ADS_ACTIONS );
		$sent   = [];
		$client = new Client(
			'live',
			1,
			'key',
			static function ( string $method, string $url, ?string $body ) use ( &$sent ): array {
				$sent[] = [ (string) parse_url( $url, PHP_URL_PATH ), json_decode( (string) $body, true ) ];
				return [ 200, '{"error":"","response":[{"campaign_id":5}]}' ];
			}
		);
		$edit   = '/api/v2/ads/edit_manual_product_ads';
		$client->ads_write( $edit, [ 'reference_id' => 'a', 'campaign_id' => 5, 'edit_action' => 'pause' ], 1, 'tok' );
		$this->assertSame( [ [ $edit, [ 'reference_id' => 'a', 'campaign_id' => 5, 'edit_action' => 'pause' ] ] ], $sent );
		foreach ( [
			[ $edit, [ 'reference_id' => 'a', 'campaign_id' => 5, 'edit_action' => 'delete' ] ],
			[ $edit, [ 'reference_id' => 'a', 'campaign_id' => 5, 'edit_action' => 'stop' ] ],
			[ $edit, [ 'reference_id' => 'a', 'campaign_id' => 5, 'edit_action' => 'pause', 'end_date' => '' ] ],
			[ $edit, [ 'campaign_id' => 5, 'edit_action' => 'pause' ] ],
			[ '/api/v2/ads/create_gms_product_campaign', [ 'reference_id' => 'a' ] ],
			[ '/api/v2/product/update_price', [ 'reference_id' => 'a' ] ],
		] as [ $path, $body ] ) {
			try {
				$client->ads_write( $path, $body, 1, 'tok' );
				$this->fail( 'Phải chặn: ' . json_encode( $body ) );
			} catch ( SyncException $e ) {
				$this->assertCount( 1, $sent );
			}
		}
		$this->expectException( SyncException::class );
		$client->shop_write( $edit, [ 'reference_id' => 'a' ], 1, 'tok' );
	}

	public function test_writing_needs_limits_first(): void {
		$settings = new Settings();
		$this->assertFalse( $settings->get( 'ads_write' ), 'Mặc định chỉ đọc.' );
		$this->assertFalse( $settings->update( [ 'ads_write' => true ] )['ads_write'] );
		$this->assertFalse( $settings->update( [ 'ads_write' => true, 'ads_budget_max' => 200000 ] )['ads_write'] );
		$this->assertTrue( $settings->update( [ 'ads_write' => true, 'ads_cap_day' => 500000 ] )['ads_write'] );
		$this->assertFalse( $settings->update( [ 'ads_cap_day' => 0 ] )['ads_write'], 'Bỏ trần thì tự tắt quyền ghi.' );
		$this->assertSame( 2.5, $settings->update( [ 'ads_roas_min' => 2.5 ] )['ads_roas_min'] );
	}

	public function test_taking_a_change_back(): void {
		$done = static function ( string $action, array $old, array $new, int $campaign = 5 ): ?array {
			return AdsWriter::reverse( [ 'status' => AdviceRepository::APPLIED, 'campaign_id' => $campaign, 'action' => $action, 'body' => [ 'old' => $old, 'new' => $new ] ] );
		};
		$this->assertSame( [ 'budget', 100000 ], [ $done( 'budget', [ 'budget' => 100000 ], [ 'budget' => 120000 ] )['action'], $done( 'budget', [ 'budget' => 100000 ], [ 'budget' => 120000 ] )['new']['budget'] ] );
		$this->assertSame( 'resume', $done( 'pause', [ 'status' => 'ongoing' ], [ 'status' => 'paused' ] )['action'] );
		$this->assertSame( 'pause', $done( 'create', [], [ 'status' => 'ongoing' ] )['action'], 'Chiến dịch mới thì tạm dừng, không xóa.' );
		$this->assertNull( $done( 'roas', [ 'roas' => null ], [ 'roas' => 4.0 ] ), 'Trước đó không đặt ROAS thì không trả về được.' );
		$this->assertNull( $done( 'note', [], [] ) );
		$row = [ 'status' => 'ongoing', 'budget' => '12000000', 'roas_target' => '5.50', 'items' => '904' ];
		$this->assertTrue( AdsWriter::matches( $row, 'budget', [ 'budget' => 120000 ] ) );
		$this->assertFalse( AdsWriter::matches( $row, 'budget', [ 'budget' => 100000 ] ) );
		$this->assertTrue( AdsWriter::matches( $row, 'create', [ 'budget' => 120000, 'roas' => 5.5, 'item_id' => 904 ] ) );
		$this->assertFalse( AdsWriter::matches( $row, 'pause', [ 'status' => 'paused' ] ) );
		$this->assertSame( [ true, false, false ], [ AdsWriter::matches( $row, 'roas', [ 'roas' => 5.5 ] ), AdsWriter::matches( $row, 'roas', [ 'roas' => 5.6 ] ), AdsWriter::matches( $row, 'roas', [ 'roas' => 5.4 ] ) ] );
	}

	public function test_gift_days_and_sale_days(): void {
		$this->assertSame( [ 'Ngày đôi 12.12', 'Sale giữa tháng 15/3', 'Sale ngày lương về 25/11', '' ], array_map( [ AdsCalendar::class, 'sale_day' ], [ '2026-12-12', '2027-03-15', '2026-11-25', '2026-12-13' ] ) );
		$days = array_column( AdsCalendar::occasions( '2026-12-17', '2027-05-31' ), 'name', 'day' );
		$this->assertSame( [ 'Giáng sinh', 'Tết Nguyên đán', 'Valentine', 'Ngày của Mẹ' ], [ $days['2026-12-24'], $days['2027-02-06'], $days['2027-02-14'], $days['2027-05-09'] ] );
		$sorted = array_keys( $days );
		sort( $sorted );
		$this->assertSame( $sorted, array_keys( $days ) );
		$this->assertSame( [ '2026-12-25', '2027-01-01', '2027-01-15' ], array_keys( AdsCalendar::sales( '2026-12-17', '2027-01-20' ) ) );
	}

	public function test_promotions_of_shopee_and_of_the_shop(): void {
		$row   = [ 'promotion_type' => 'Flash Sale', 'promotion_id' => '18446744073709551610', 'start_time' => self::NOW, 'end_time' => self::NOW + 86400, 'promotion_price_info' => [ [ 'promotion_price' => 450000 ] ] ];
		$promo = AdsPromos::merge( [ $row, [ 'model_id' => 2, 'promotion_price_info' => [ [ 'promotion_price' => 390000 ] ] ] + $row, [ 'promotion_type' => 'In ShopFlash Sale', 'promotion_id' => 7 ] + $row, [ 'promotion_type' => '' ] ] );
		$this->assertSame( [ '18446744073709551610', '7' ], array_map( 'strval', array_keys( $promo ) ), 'Mã lớn hơn số nguyên của PHP vẫn đúng.' );
		$first = reset( $promo );
		$this->assertSame( [ 'flashsale', 1, 39000000 ], [ $first['kind'], $first['by_shopee'], $first['price'] ], 'Gộp các phân loại, lấy giá thấp nhất.' );
		$this->assertSame( 0, end( $promo )['by_shopee'] );
		$day  = static function ( int $at ): string {
			return gmdate( 'Y-m-d', $at + 7 * 3600 );
		};
		$list = [
			[ 'by_shopee' => true, 'item_id' => 9, 'start_at' => self::NOW - 2 * 86400, 'end_at' => self::NOW + 5 * 86400 ],
			[ 'by_shopee' => true, 'item_id' => 8, 'start_at' => self::NOW - 90 * 86400, 'end_at' => self::NOW ],
			[ 'by_shopee' => false, 'item_id' => 7, 'start_at' => self::NOW - 86400, 'end_at' => self::NOW ],
		];
		$this->assertSame( [ 9 => [ '2026-12-14' => true, '2026-12-15' => true, '2026-12-16' => true ] ], AdsPromos::shopee_days( $list, $day, self::NOW ), 'Chỉ của sàn, không tính ngày chưa tới, bỏ chương trình kéo dài nhiều tháng.' );
	}

	public function test_reports_downloaded_by_hand(): void {
		$vi   = "\xEF\xBB\xBFBáo cáo Dịch vụ Hiển thị Shopee\nTên shop,opalina.vn\nKhoảng thời gian,01/03/2026 - 31/03/2026\n\nThứ tự,Tên Dịch vụ Hiển thị,Trạng thái,Loại Dịch vụ Hiển thị,Mã sản phẩm,Số lượt xem,Số lượt click,Tỷ Lệ Click,Lượt chuyển đổi,Lượt chuyển đổi trực tiếp,Sản phẩm đã bán,Doanh số,Doanh số trực tiếp,Chi phí,ROAS\n1,\"Nhẫn Garnet, 7 li\",Đang diễn ra,Sản phẩm,900,\"12.500\",350,\"2,80%\",4,3,5,3.200.000,2400000,812.345,3.94\n2,Không chạy,Tạm dừng,Sản phẩm,901,0,0,0%,0,0,0,0,0,0,-\n";
		$read = AdsImport::parse( $vi );
		$this->assertSame( [ '2026-03-01', '2026-03-31', 1 ], [ $read['from'], $read['to'], count( $read['rows'] ) ] );
		$this->assertSame( [ 'name' => 'Nhẫn Garnet, 7 li', 'item_id' => 900, 'views' => 12500, 'clicks' => 350, 'expense' => 81234500, 'gmv' => 320000000, 'direct_gmv' => 240000000, 'orders' => 4, 'direct_orders' => 3, 'units' => 5, 'direct_units' => 0 ], $read['rows'][0] );
		$en = "Shop Name,opalina\nDate Period,2026-02-01 - 2026-02-28\nSequence,Ad Name,Status,Product ID,Impression,Clicks,Conversions,Items Sold,GMV,Expense\n1,Ring,Ongoing,900,\"1,200\",30,1,1,\"650,000.00\",\"120,000.50\"\n";
		$this->assertSame( [ 1200, 65000000, 12000050 ], [ AdsImport::parse( $en )['rows'][0]['views'], AdsImport::parse( $en )['rows'][0]['gmv'], AdsImport::parse( $en )['rows'][0]['expense'] ] );
		foreach ( [ "PK\x03\x04", "a,b\n1,2", str_replace( '01/03/2026 - 31/03/2026', '', $vi ), str_replace( '31/03/2026', '31/12/2026', $vi ), "\xC3\x28,x" ] as $wrong ) {
			try {
				AdsImport::parse( $wrong );
				$this->fail( 'Phải từ chối tệp này.' );
			} catch ( SyncException $e ) {
				$this->assertNotSame( '', $e->getMessage() );
			}
		}
		$this->assertSame( [ 1138173.0, 1138173.5, 0.59, 1138.0, 0.0 ], array_map( [ AdsImport::class, 'number' ], [ '₫1.138.173', '1,138,173.50', '0,59', '1.138', '-' ] ) );
	}

	public function test_a_file_never_counts_days_twice(): void {
		if ( ! extension_loaded( 'pdo_sqlite' ) ) {
			$this->markTestSkipped( 'Cần pdo_sqlite.' );
		}
		$db              = new SqliteWpdb();
		$GLOBALS['wpdb'] = $db;
		$db->create_tables( [ 'ads_periods' ] );
		$row    = [ 'name' => 'A', 'item_id' => 900, 'expense' => 100 ] + array_fill_keys( AdsMetrics::FIELDS, 0 );
		$report = [ 'from' => '2026-03-01', 'to' => '2026-03-31', 'rows' => [ $row, [ 'name' => 'B' ] + $row ] ];
		$this->assertSame( 2, AdsImport::save( 1, $report, '2026-06-20', self::NOW ) );
		AdsImport::save( 1, $report, '2026-06-20', self::NOW );
		$this->assertSame( '200', (string) ( new AdsRepository() )->periods( 1 )[0]['expense'], 'Nhập lại cùng kỳ thì thay, không cộng.' );
		foreach ( [ [ 'from' => '2026-03-15', 'to' => '2026-04-14' ], [ 'from' => '2026-06-01', 'to' => '2026-06-30' ] ] as $clash ) {
			try {
				AdsImport::save( 1, $clash + $report, '2026-06-20', self::NOW );
				$this->fail( 'Phải từ chối kỳ chồng ngày.' );
			} catch ( SyncException $e ) {
				$this->assertCount( 1, ( new AdsRepository() )->periods( 1 ) );
			}
		}
		$this->assertSame( 2, ( new AdsRepository() )->forget_period( 1, '2026-03-01', '2026-03-31' ) );
	}

	public function test_products_worth_advertising(): void {
		$minus = static function ( array $fit ): array {
			return array_values(
				array_filter(
					$fit['points'],
					static function ( array $point ): bool {
						return $point[0] < 0;
					}
				)
			);
		};
		$this->assertSame( [ '27,4%', '67%', '108,4%', '3,28%', '3,28', '1.500 ₫' ], [ AdsEvidence::show( 27.4, '%' ), AdsEvidence::show( 67, '%' ), AdsEvidence::show( 108.4, '%' ), AdsEvidence::show( 3.28, '%' ), AdsEvidence::show( 3.28 ), AdsEvidence::show( 1500, '₫' ) ] );
		$good  = AdsFit::score( [ 'stock' => 20, 'break_even_roas' => 2.5, 'shopee_roas' => [ 'mid' => 5.0, 'high' => 7.0 ], 'sold_90' => 14, 'reviews' => 25, 'rating' => 4.9, 'shopee_tags' => [ 'best selling' ], 'ads_90' => [ 'spent' => 900000, 'orders' => 5, 'roas' => 4.0 ] ] );
		$poor  = AdsFit::score( [ 'stock' => 3, 'break_even_roas' => 12.0, 'shopee_roas' => [ 'mid' => 5.0, 'high' => 7.0 ], 'sold_90' => 0, 'reviews' => 0 ] );
		$this->assertSame( [ 100, [], AdsFit::HIGH ], [ $good['score'], $minus( $good ), $good['confidence'] ] );
		$this->assertSame( 0, $poor['score'] );
		$this->assertSame( [ 0, [ [ -50, 'Hết hàng' ] ] ], [ AdsFit::score( [ 'stock' => 0 ] )['score'], AdsFit::score( [ 'stock' => 0 ] )['points'] ] );
		$this->assertLessThan( 50, AdsFit::score( [ 'loses_without_ads' => true, 'sold_90' => 50, 'stock' => 9, 'reviews' => 30, 'rating' => 5 ] )['score'] );

		// Như shop thật: chưa nhập giá vốn, đã tiêu gần 12 triệu cho ROAS 0,80, trong khi lỗ kể cả vốn bằng 0 nếu ROAS dưới 4,29.
		$shop  = [ 'order_rate' => 2.0 ];
		$floor = [ 'break_even_roas_at_least' => 4.29 ];
		$stud  = AdsFit::score( $floor + [ 'stock' => 40, 'sold_90' => 6, 'reviews' => 12, 'rating' => 4.8, 'ads_all' => [ 'spent' => 11690005, 'orders' => 12, 'roas' => 0.8, 'clicks' => 1500, 'order_rate' => 0.8 ] ], $shop );
		$this->assertLessThan( 30, $stud['score'], 'Quảng cáo cũ lỗ nặng thì không được điểm cao chỉ vì chưa có giá vốn.' );
		$this->assertSame( AdsFit::MID, $stud['confidence'] );
		$this->assertStringContainsString( 'chưa bằng nửa mức hòa vốn 4,29', $minus( $stud )[0][1] );
		$this->assertStringContainsString( 'ít mua', $minus( $stud )[1][1] );
		$this->assertStringContainsString( 'mức hòa vốn thấp nhất có thể của món này, coi như giá vốn bằng 0: ROAS 4,29', $stud['points'][0][1] );

		$waste = AdsFit::score( $floor + [ 'stock' => 40, 'sold_90' => 0, 'reviews' => 0, 'ads_all' => [ 'spent' => 450000, 'orders' => 0, 'roas' => 0 ] ], $shop );
		$this->assertSame( -20, $minus( $waste )[0][0], 'Tiêu tiền mà chưa ra đơn nào bị trừ điểm.' );

		// Như shop thật: quảng cáo báo 6 đơn, ROAS 9,87, nhưng cả năm món này chưa bán được món nào.
		$ghost = AdsFit::score( $floor + [ 'stock' => 40, 'sold_90' => 0, 'sold_365' => 0, 'reviews' => 0, 'ads_all' => [ 'spent' => 450000, 'orders' => 6, 'roas' => 9.87, 'clicks' => 300, 'order_rate' => 2.0 ] ], $shop );
		$this->assertSame( -20, $minus( $ghost )[0][0], 'Đơn quảng cáo không thành món bán ra thì không được cộng điểm.' );
		$this->assertStringContainsString( 'Shopee báo 6 đơn, ROAS 9,87, nhưng cả năm món này chỉ bán được 0 món', $minus( $ghost )[0][1] );
		$this->assertStringContainsString( 'ít mua: 0,00 đơn mỗi 100 lượt bấm', $minus( $ghost )[1][1] );
		$this->assertLessThan( 30, $ghost['score'] );

		$half = AdsFit::score( $floor + [ 'stock' => 40, 'sold_90' => 3, 'sold_365' => 4, 'ads_all' => [ 'spent' => 900000, 'orders' => 8, 'roas' => 9.0 ] ], $shop );
		$this->assertStringContainsString( 'Tính lại: 4 đơn, ROAS khoảng 4,50', $half['points'][1][1] );
		$this->assertSame( 20, $half['points'][1][0], 'Còn trên mức hòa vốn sau khi tính lại thì vẫn được cộng.' );

		$same = AdsFit::score( $floor + [ 'stock' => 40, 'sold_365' => 30, 'ads_all' => [ 'spent' => 900000, 'orders' => 8, 'roas' => 9.0 ] ], $shop );
		$this->assertStringNotContainsString( 'Shopee báo', $same['points'][1][1], 'Bán đủ số đơn quảng cáo báo thì giữ nguyên.' );

		$page = AdsFit::score( $floor + [ 'stock' => 40, 'sold_90' => 4, 'reviews' => 5, 'rating' => 4.6, 'listing' => [ 'problems' => [ 'chưa có video', 'ít ảnh (3/9)' ] ] ], $shop );
		$this->assertSame( [ [ -4, 'Trang bán: chưa có video' ], [ -4, 'Trang bán: ít ảnh (3/9)' ] ], $minus( $page ) );
		$this->assertSame( AdsFit::LOW, $page['confidence'], 'Chưa giá vốn, chưa đủ đơn thì độ tin cậy thấp.' );
	}

	/** Như shop thật: bông tai bán chạy, nhiều đánh giá, Shopee khuyên chạy, mà quảng cáo đã lỗ nặng. */
	public function test_a_proven_loss_is_never_worth_advertising(): void {
		$pair = [
			'stock'           => 40,
			'price_sold'      => 400000,
			'break_even_roas' => 4.44,
			'shopee_roas'     => [ 'mid' => 8.0, 'high' => 12.0 ],
			'sold_90'         => 30,
			'sold_365'        => 60,
			'reviews'         => 40,
			'rating'          => 4.9,
			'shopee_tags'     => [ 'best selling' ],
			'listing'         => [ 'problems' => [] ],
			'ads_all'         => [ 'spent' => 11690005, 'orders' => 40, 'roas' => 1.26 ],
		];
		$fit  = AdsFit::score( $pair );
		$this->assertSame( AdsFit::LOSING, $fit['score'] );
		$this->assertSame( AdsFit::LOSING, 50 + array_sum( array_column( $fit['points'], 0 ) ), 'Các lý do cộng lại vẫn đúng bằng điểm.' );
		$said = implode( ' ', array_column( $fit['points'], 1 ) );
		$this->assertStringContainsString( 'đủ số liệu để kết luận là lỗ (40 đơn, cộng cả sai số 20%', $said );
		$this->assertStringNotContainsString( 'nằm trong tầm Shopee gợi ý', $said, 'Đã chạy và lỗ thì gợi ý của Shopee không được cộng điểm.' );
		$this->assertSame( 'wait', AdsDiagnosis::plan( $pair + [ 'fit' => $fit ], [], [], [] )['can'], 'Điểm dưới mức đáng chạy thử.' );

		$pair['ads_all'] = [ 'spent' => 900000, 'orders' => 4, 'roas' => 3.0 ];
		$this->assertGreaterThan( AdsFit::LOSING, AdsFit::score( $pair )['score'], 'Ít đơn, cộng sai số còn trên mức hòa vốn: chưa gọi là chứng minh lỗ.' );
		$pair['ads_all'] = [ 'spent' => 600000, 'orders' => 0, 'roas' => 0 ];
		$this->assertStringContainsString( 'tiêu gấp 6,66 lần', implode( ' ', array_column( AdsFit::score( $pair )['points'], 1 ) ), 'Tiêu quá 3 lần mức cho một đơn mà không ra đơn cũng là lỗ.' );

		// Chính quảng cáo của món này đã đạt cao hơn mức Shopee cho là cao nhất.
		$pair['shopee_roas']     = [ 'mid' => 2.0, 'high' => 3.0 ];
		$pair['break_even_roas'] = 5.0;
		$this->assertSame( 3.0, AdsFit::reach( $pair ) );
		$pair['ads_all'] = [ 'spent' => 5000000, 'orders' => 30, 'roas' => 9.0 ];
		$this->assertSame( 0.0, AdsFit::reach( $pair ) );
		$this->assertNotSame( 'skip', AdsDiagnosis::plan( $pair + [ 'fit' => [ 'score' => 80 ] ], [], [], [] )['can'], 'Shopee gợi ý thấp không thắng kết quả thật.' );
	}

	public function test_the_whole_life_of_a_campaign(): void {
		$days = [];
		for ( $i = 0; $i < 70; $i++ ) {
			$day          = AdsMetrics::shift( '2026-09-07', $i ); // Thứ Hai.
			$late         = $i >= 35; // Sau khi tăng ngân sách: tiêu gấp đôi, bán kém đi.
			$days[ $day ] = array_fill_keys( AdsMetrics::FIELDS, 0 );
			$days[ $day ] = [
				'views'   => 1000,
				'clicks'  => 20,
				'expense' => ( $late ? 200000 : 100000 ) * 100,
				'gmv'     => ( $late ? 160000 : 400000 ) * 100,
				'orders'  => $late ? 0 : 1,
			] + $days[ $day ];
		}
		$days['2026-12-30'] = array_fill_keys( AdsMetrics::FIELDS, 0 ); // Ngày không tiêu không tính.
		$changes            = [
			[
				'changed_at' => strtotime( '2026-10-12 09:00:00 +07:00' ),
				'field'      => 'budget',
				'old_value'  => 10000000,
				'new_value'  => 20000000,
			],
		];
		$life               = \Opalina\ShopeeSync\Ads\AdsLifecycle::read( $days, $changes );
		$this->assertSame( [ '2026-09-07', '2026-11-15', 70, 10 ], [ $life['lifetime']['first_day'], $life['lifetime']['last_day'], $life['lifetime']['days_with_spend'], $life['lifetime']['weeks_run'] ] );
		$this->assertSame( [ 4.0, 0.8 ], [ $life['lifetime']['first_4_weeks']['roas'], $life['lifetime']['last_4_weeks']['roas'] ], 'Thấy được chiến dịch tụt từ lúc nào.' );
		$this->assertSame( [ '2026-09-07', '2026-11-09' ], [ $life['lifetime']['best_week']['week'], $life['lifetime']['worst_week']['week'] ] );
		$this->assertSame( 10, count( $life['weeks'] ) );
		$this->assertCount( 2, $life['phases'] );
		$this->assertSame( [ 'bắt đầu', '2026-10-11', 4.0 ], [ $life['phases'][0]['started'], $life['phases'][0]['to'], $life['phases'][0]['roas'] ] );
		$this->assertSame( [ 'budget 100.000 → 200.000', '2026-10-12', 0.8 ], [ $life['phases'][1]['started'], $life['phases'][1]['from'], $life['phases'][1]['roas'] ] );
		$this->assertArrayHasKey( 'sale_days', $life['lifetime'], '10/10 và 11/11 nằm trong đời chiến dịch.' );
		$this->assertSame( [], \Opalina\ShopeeSync\Ads\AdsLifecycle::read( [] )['lifetime'] );
	}

	public function test_listing_audit(): void {
		$full = ListingAudit::read(
			[
				'base' => [
					'item_name'      => str_repeat( 'Bông tai Moissanite bạc 925 ', 3 ),
					'image'          => [ 'image_url_list' => array_fill( 0, 9, 'x' ) ],
					'video_info'     => [ [ 'video_url' => 'x' ] ],
					'description'    => str_repeat( 'Đá Moissanite kiểm định GRA. ', 20 ),
					'attribute_list' => [ [ 'attribute_value_list' => [ 1 ] ], [ 'attribute_value_list' => [ 2 ] ], [ 'attribute_value_list' => [ 3 ] ] ],
				],
			]
		);
		$this->assertSame( [], $full['problems'] );
		$thin = ListingAudit::read(
			[
				'base' => [
					'item_name'        => 'Bông tai',
					'image'            => [ 'image_url_list' => [ 'a', 'b' ] ],
					'description_info' => [ 'extended_description' => [ 'field_list' => [ [ 'field_type' => 'text', 'text' => 'Đẹp' ], [ 'field_type' => 'image' ] ] ] ],
				],
			]
		);
		$this->assertSame( [ 'tên ngắn (8 ký tự, Shopee cho tới 120)', 'ít ảnh (2/9)', 'chưa có video', 'mô tả ngắn (3 ký tự)', 'thiếu thuộc tính (0 mục có giá trị)' ], $thin['problems'] );
		$this->assertSame( 'Đẹp', $thin['description_start'] );
		$this->assertNull( ListingAudit::read( [] ), 'Chưa lấy được chi tiết thì không phải là trang sơ sài.' );
	}

	public function test_a_long_dossier_is_shortened_to_fit(): void {
		$dossier             = self::dossier();
		$dossier['hours']    = [ '9h' => [ 'spent' => 1 ] ];
		$dossier['weekdays'] = [];
		for ( $i = 1000; $i < 1080; $i++ ) {
			$dossier['products'][ $i ] = [ 'name' => str_repeat( 'Nhẫn ', 40 ) ];
		}
		$whole = json_decode( AdsAdvisor::pack( $dossier, 1000000 ), true );
		$this->assertCount( 84, $whole['products'] );
		$short = AdsAdvisor::pack( $dossier, 6000 );
		$this->assertLessThanOrEqual( 12000, mb_strlen( $short ) );
		$this->assertArrayHasKey( '900', json_decode( $short, true )['products'], 'Sản phẩm có chiến dịch luôn được giữ.' );
	}

	public function test_evidence_reads_like_words(): void {
		$dossier = [
			'shop'     => [
				'kept_share'        => 0.405,
				'd28'               => [ 'orders' => 7 ],
				'cancellations_90d' => [
					[
						'by'      => 'buyer',
						'reason'  => 'cần sửa đơn',
						'orders'  => 41,
						'revenue' => 203464657,
					],
				],
				'repeat_cancellers' => [
					'accounts' => 9,
					'orders'   => 44,
					'revenue'  => 155486375,
				],
			],
			'products' => [
				900 => [
					'name'   => 'Nhẫn Garnet',
					'ads_28' => [ 'orders' => 3 ],
				],
			],
		];
		$this->assertSame( 'Cả shop · Đơn bị hủy 90 ngày · lý do "cần sửa đơn" · số đơn: 41', AdsEvidence::explain( $dossier, 'shop.cancellations_90d.0.orders' ) );
		$this->assertSame( 'Cả shop · Đơn bị hủy 90 ngày · lý do "cần sửa đơn" · giá trị: 203.464.657 ₫', AdsEvidence::explain( $dossier, 'shop.cancellations_90d.0.revenue' ) );
		$this->assertSame( 'Cả shop · Tài khoản đặt rồi hủy liên tục · số đơn: 44', AdsEvidence::explain( $dossier, 'shop.repeat_cancellers.orders' ) );
		$this->assertSame( 'Cả shop · 28 ngày qua · đơn từ quảng cáo: 7', AdsEvidence::explain( $dossier, 'shop.d28.orders' ) );
		$this->assertSame( 'Sản phẩm "Nhẫn Garnet" · quảng cáo 28 ngày · đơn từ quảng cáo: 3', AdsEvidence::explain( $dossier, 'products.900.ads_28.orders' ) );
		$this->assertSame( 'Cả shop · phần tiền đơn không bị hủy: 0,41', AdsEvidence::explain( $dossier, 'shop.kept_share' ) );

		$dossier['months']    = [ '2026-11' => [ 'orders' => 12 ] ];
		$dossier['sale_days'] = [ '2026-11-11' => [ 'spent' => 250000 ] ];
		$dossier['events']    = [ 'gift_days' => [ [ 'name' => 'Valentine', 'day' => '2027-02-14' ] ] ];
		$dossier['products'][900]['listing'] = [ 'attributes' => 6 ];
		$this->assertSame( 'Tháng · 11/2026 · số đơn: 12', AdsEvidence::explain( $dossier, 'months.2026-11.orders' ) );
		$this->assertSame( 'Theo ngày sale của sàn · 11/11/2026 · đã tiêu: 250.000 ₫', AdsEvidence::explain( $dossier, 'sale_days.2026-11-11.spent' ) );
		$this->assertSame( 'Dịp tặng quà · "Valentine" · ngày: 14/02/2027', AdsEvidence::explain( $dossier, 'events.gift_days.0.day' ) );
		$this->assertSame( 'Sản phẩm "Nhẫn Garnet" · Trang bán trên Shopee · số thuộc tính: 6', AdsEvidence::explain( $dossier, 'products.900.listing.attributes' ) );
		$this->assertSame( [], AdsEvidence::unknown_numbers( 'Cả năm (365 ngày) và 180 ngày qua không bán được món nào, 90 ngày gần đây cũng vậy.', $dossier ) );
		$this->assertSame( '3.271.428 ₫', AdsEvidence::show( 3271428, '₫' ) );
	}

	/** Mỗi dòng dưới đây từng hiện nguyên khóa của plugin hoặc tiếng Anh trên trang Đề xuất. */
	public function test_evidence_never_shows_a_key(): void {
		$dossier = [
			'date'      => '2026-12-22',
			'flagships' => [ [ 'item_id' => 900, 'name' => 'Mặt Dây' ] ],
			'shop'      => [ 'cancellations_90d' => [ [ 'by' => 'buyer', 'reason' => 'đổi ý', 'orders' => 3 ] ] ],
			'campaigns' => [
				21 => [
					'name'     => 'Mặt Dây',
					'learning' => true,
					'bidding'  => 'gmv_max_roas',
					'changes'  => [
						[ 'day' => '2026-12-22', 'what' => 'roas_target', 'old' => 7.5, 'new' => 9.0 ],
						[ 'day' => '2026-12-20', 'what' => 'budget', 'old' => 100000, 'new' => 200000 ],
					],
					'phases'   => [ [ 'from' => '2026-12-01', 'started' => 'bắt đầu', 'roas' => 3.0 ] ],
					'no_orders' => [ 'from' => '2026-12-23', 'spent' => 120000 ],
					'check'    => [ 'review_from' => '2027-01-12', 'signals' => [ 'Ít người thấy.' ] ],
				],
			],
			'products'  => [
				900 => [
					'name'         => 'Mặt Dây',
					'best_options' => [ 'MOI xanh lá 5 li: 16 món' ],
					'campaigns'    => [ 21 ],
					'shopee_tags'  => [ 'best selling' ],
					'listing'      => [ 'description_start' => 'Mặt dây bạc', 'problems' => [ 'chưa có video' ] ],
					'fit'          => [ 'confidence' => 'mid', 'points' => [ [ 15, 'Bán chạy' ] ] ],
					'search'       => [ 'not_in_title' => [ 'mặt dây bạc' ] ],
				],
			],
			'events'    => [ 'promotions' => [ [ 'name' => 'Flash sale', 'by_shopee' => 'unknown', 'state' => 'upcoming', 'items' => [ 900 ] ] ] ],
			'advice'    => [ [ 'day' => '2026-12-20', 'title' => 'Hạ ROAS', 'decision' => 'done', 'action' => 'roas', 'new' => [ 'roas' => 9.0 ] ] ],
			'market'    => [ 'facts' => [ 'products' => [ 900 => [ 'price' => [ 'low' => 250000 ], 'compare' => 'Rẻ hơn', 'rivals' => [ 'Tặng dây' ], 'words' => [ 'mặt dây chuyền' ] ] ] ] ],
		];
		foreach ( [
			'date'                                           => 'Ngày lập hồ sơ: 22/12/2026',
			'shop.cancellations_90d.0.by'                    => 'Cả shop · Đơn bị hủy 90 ngày · lý do "đổi ý" · người hủy: người mua',
			'campaigns.21.learning'                          => 'Chiến dịch "Mặt Dây" · Shopee đang học: có',
			'campaigns.21.bidding'                           => 'Chiến dịch "Mặt Dây" · cách đặt giá: GMV Max theo ROAS mục tiêu',
			'campaigns.21.changes.0.new'                     => 'Chiến dịch "Mặt Dây" · lần đổi cài đặt · ROAS mục tiêu, ngày 22/12/2026 · sau khi đổi: 9',
			'campaigns.21.changes.0.old'                     => 'Chiến dịch "Mặt Dây" · lần đổi cài đặt · ROAS mục tiêu, ngày 22/12/2026 · trước khi đổi: 7,50',
			'campaigns.21.no_orders.spent'                   => 'Chiến dịch "Mặt Dây" · từ sau đơn gần nhất hoặc lần đổi ROAS gần nhất · đã tiêu: 120.000 ₫',
			'market.facts.products.900.price.low'            => 'Thị trường · điều đã rút ra từ nguồn · Sản phẩm "Mặt Dây" · giá món tương tự · mức thấp: 250.000 ₫',
			'campaigns.21.changes.1.old'                     => 'Chiến dịch "Mặt Dây" · lần đổi cài đặt · ngân sách mỗi ngày, ngày 20/12/2026 · trước khi đổi: 100.000 ₫',
			'campaigns.21.phases.0.roas'                     => 'Chiến dịch "Mặt Dây" · giai đoạn · "bắt đầu" · ROAS: 3',
			'campaigns.21.check.review_from'                 => 'Chiến dịch "Mặt Dây" · plugin tính · ngày sớm nhất có đủ số để xem lại: 12/01/2027',
			'campaigns.21.check.signals.0'                   => 'Chiến dịch "Mặt Dây" · plugin tính · so với trung bình của shop: Ít người thấy.',
			'products.900.best_options.0'                    => 'Sản phẩm "Mặt Dây" · phân loại bán chạy trong 365 ngày: MOI xanh lá 5 li: 16 món',
			'products.900.campaigns.0'                       => 'Sản phẩm "Mặt Dây" · chiến dịch: "Mặt Dây"',
			'products.900.shopee_tags.0'                     => 'Sản phẩm "Mặt Dây" · nhãn Shopee gắn: bán chạy',
			'products.900.listing.description_start'         => 'Sản phẩm "Mặt Dây" · Trang bán trên Shopee · đoạn đầu của mô tả: Mặt dây bạc',
			'products.900.listing.problems.0'                => 'Sản phẩm "Mặt Dây" · Trang bán trên Shopee · trang bán còn thiếu: chưa có video',
			'products.900.fit.confidence'                    => 'Sản phẩm "Mặt Dây" · độ tin cậy: vừa',
			'products.900.fit.points.0.0'                    => 'Sản phẩm "Mặt Dây" · cộng trừ điểm: 15',
			'products.900.fit.points.0.1'                    => 'Sản phẩm "Mặt Dây" · lý do chấm điểm: Bán chạy',
			'products.900.search.not_in_title.0'             => 'Sản phẩm "Mặt Dây" · khách tìm trên Shopee · từ khóa chưa có trong tên: mặt dây bạc',
			'flagships.0.item_id'                            => 'Sản phẩm chủ lực · "Mặt Dây" · sản phẩm: "Mặt Dây"',
			'events.promotions.0.by_shopee'                  => 'Khuyến mãi · "Flash sale" · do Shopee tổ chức: không rõ',
			'events.promotions.0.items.0'                    => 'Khuyến mãi · "Flash sale" · sản phẩm: "Mặt Dây"',
			'advice.0.decision'                              => 'Đề xuất đã quyết định · "Hạ ROAS", ngày 20/12/2026 · quyết định: đã tự làm',
			'advice.0.new.roas'                              => 'Đề xuất đã quyết định · "Hạ ROAS", ngày 20/12/2026 · sau khi đổi · ROAS: 9',
			'market.facts.products.900.compare'              => 'Thị trường · điều đã rút ra từ nguồn · Sản phẩm "Mặt Dây" · so với món tương tự: Rẻ hơn',
			'market.facts.products.900.rivals.0'             => 'Thị trường · điều đã rút ra từ nguồn · Sản phẩm "Mặt Dây" · shop khác đang làm: Tặng dây',
		] as $path => $want ) {
			$this->assertSame( $want, AdsEvidence::explain( $dossier, $path ), $path );
		}
	}

	/** Khóa nào plugin đưa vào hồ sơ cũng phải có tên cho người đọc. */
	public function test_every_key_of_the_dossier_has_a_name(): void {
		$inner = [ 'do', 'watch', 'check_on', 'text', 'amethyst', 'citrine', 'garnet', 'moissanite', 'topaz', 'best', 'gross', 'group', 'model_name', 'sku', 'rows', 'hash', 'refused', 'restart', 'afresh', 'rests', 'first', 'last', 'count' ]; // Chỉ dùng bên trong.
		foreach ( [ 'AdsDossier', 'AdsLifecycle', 'AdsDiagnosis', 'AdsMarketFacts', 'AdsKeywords', 'ListingAudit', 'AdsCalendar' ] as $class ) {
			$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/Ads/' . $class . '.php' );
			preg_match_all( "/^\t{3,}'([a-z][a-z0-9_]*)'\s*=>/m", $source, $keys );
			foreach ( array_diff( array_unique( $keys[1] ), $inner ) as $key ) {
				$this->assertTrue( AdsEvidence::is_named( $key ) || isset( AdsEvidence::WORDS[ $key ] ), $class . ' đưa ra khóa "' . $key . '" chưa có tên tiếng Việt.' );
			}
		}
	}

	public function test_ai_prose_is_tidied(): void {
		$names = [
			200837424  => 'Bông tai Moissanite 4li',
			2456789012 => 'Dây chuyền ngọc trai',
		];
		$this->assertSame(
			'Dừng chiến dịch “Bông tai Moissanite 4li” vì đã tiêu 11.690.005 đồng, trước 24/12/2026.',
			AdsProse::tidy( 'Dừng chiến dịch 200837424 vì đã tiêu 11690005 đồng, trước 2026-12-24.', $names )
		);
		$this->assertSame( 'Sản phẩm 200837424 (Bông tai) bán 1.250.000₫.', AdsProse::tidy( 'Sản phẩm 200837424 (Bông tai) bán 1250000₫.', $names ), 'Đã có tên trong ngoặc thì giữ số.' );
		$this->assertSame( 'Còn phần tiền đơn không bị hủy 0,405, ROAS hòa vốn thấp nhất có thể (kể cả giá vốn bằng 0) 4,29.', AdsProse::tidy( 'Còn kept_share 0,405, break_even_roas_at_least 4,29.', $names ) );
		$this->assertSame( 'Báo cáo thiếu số thứ tự nguồn trong nguồn, xem ROAS mục tiêu an toàn; shop.vn và https://shop.vn/market.html giữ nguyên.', AdsProse::tidy( 'Báo cáo thiếu trường "n" trong research.sources, xem campaigns.21.check.roas_safe; shop.vn và https://shop.vn/market.html giữ nguyên.', $names ) );
		$this->assertSame( 'Đơn 2512047ABCDEF và năm 2027 giữ nguyên, 99 đồng cũng vậy, unknown_key cũng vậy.', AdsProse::tidy( 'Đơn 2512047ABCDEF và năm 2027 giữ nguyên, 99 đồng cũng vậy, unknown_key cũng vậy.', $names ) );
		$this->assertSame(
			[
				900       => 'Nhẫn',
				200837424 => 'Bông tai',
			],
			AdsProse::names(
				[
					'products'  => [ 900 => [ 'name' => 'Nhẫn' ] ],
					'campaigns' => [ 200837424 => [ 'name' => 'Bông tai' ] ],
				]
			)
		);
	}

	public function test_the_instructions_name_every_action(): void {
		$text = AdsAdvisor::instructions();
		foreach ( array_keys( AdviceGuard::ACTIONS ) as $action ) {
			$this->assertStringContainsString( $action, $text );
		}
		$this->assertStringNotContainsString( AiPrompts::text( AiPrompts::RULES ), $text, 'Lời dặn viết bài không lẫn vào phần quảng cáo.' );
	}

	public function test_a_plan_for_each_campaign(): void {
		$dossier = self::dossier();
		$rows    = AdsReport::campaign_reviews(
			[
				[
					'campaign_id' => 2,
					'verdict'     => 'stop',
					'do'          => 'Tạm dừng ngay, dồn 100000 ₫/ngày sang Nhẫn Garnet.',
					'watch'       => 'Ngày 27/12/2026: ROAS dưới 2,75 thì giữ nghỉ.',
					'check_on'    => '2026-12-27',
					'lesson'      => 'Trang bán yếu thì thêm tiền cũng không ra đơn.',
					'story'       => 'Mở từ tháng 9, lỗ từ đầu.',
					'evidence'    => [ 'campaigns.2.closed14.roas' ],
				],
				[
					'campaign_id' => 2,
					'story'       => 'Trùng thì bỏ.',
				],
				[
					'campaign_id' => 99,
					'story'       => 'Chiến dịch không có trong hồ sơ thì bỏ.',
				],
				[
					'campaign_id' => 1,
					'verdict'     => 'giữ, không tăng',
					'check_on'    => '27/12/2026',
					'story'       => 'Có lãi đều.',
				],
			],
			$dossier
		);
		$this->assertCount( 2, $rows );
		$this->assertSame( 'stop', $rows[0]['verdict'] );
		$this->assertSame( '2026-12-27', $rows[0]['check_on'] );
		$this->assertStringContainsString( 'Tạm dừng ngay', $rows[0]['do'] );
		$this->assertSame( 'keep', $rows[1]['verdict'], '"giữ, không tăng" là giữ, không phải thêm tiền.' );
		$this->assertSame( '', $rows[1]['check_on'], 'Ngày không đúng dạng YYYY-MM-DD thì bỏ.' );
		$this->assertSame( '', $rows[1]['do'] );

		$this->assertSame( 'off', AdsReport::verdict( 'giữ nghỉ' ) );
		$this->assertSame( 'stop', AdsReport::verdict( 'Tạm dừng' ) );
		$this->assertSame( 'more', AdsReport::verdict( 'thêm tiền' ) );
		$this->assertSame( 'fix', AdsReport::verdict( 'sửa' ) );
		$this->assertSame( '', AdsReport::verdict( 'không rõ' ) );
	}

	public function test_what_to_advertise_next(): void {
		$rows = AdsReport::next_ads(
			[
				[
					'item_id'   => 904,
					'decision'  => 'chạy ngay',
					'why'       => 'Hòa vốn ở ROAS 2,5, Shopee làm được 5.',
					'before'    => [ 'Thêm 3 ảnh thật', '' ],
					'budget'    => 80000,
					'roas'      => 5.123,
					'from'      => '2027-01-05',
					'to'        => '2027-02-10',
					'stop_when' => 'Sau 14 ngày ROAS dưới 2,5.',
					'evidence'  => [ 'products.904.break_even_roas' ],
				],
				[
					'item_id'  => 902,
					'decision' => 'không chạy',
					'why'      => 'Hết hàng.',
				],
				[
					'item_id'  => 905,
					'decision' => 'có thể',
					'why'      => 'Quyết định không rõ thì bỏ.',
				],
				[
					'item_id'  => 777,
					'decision' => 'run',
					'why'      => 'Món không có trong hồ sơ thì bỏ.',
				],
			],
			self::dossier()
		);
		$this->assertCount( 2, $rows );
		$this->assertSame( 'run', $rows[0]['decision'] );
		$this->assertSame( 80000, $rows[0]['budget'] );
		$this->assertSame( 5.12, $rows[0]['roas'] );
		$this->assertSame( [ 'Thêm 3 ảnh thật' ], $rows[0]['before'] );
		$this->assertSame( 'Dây chuyền ngọc trai', $rows[0]['name'] );
		$this->assertNotEmpty( $rows[0]['evidence'] );
		$this->assertSame( 'skip', $rows[1]['decision'] );
		$this->assertSame( 'fix', AdsReport::decision( 'Sửa trang rồi chạy' ) );
		$this->assertSame( 'wait', AdsReport::decision( 'chờ dịp 8/3' ) );
	}

	public function test_the_shop_from_several_sides(): void {
		$web  = [ 'https://example.vn/gia' => 'Giá nhẫn' ];
		$rows = AdsReport::angles(
			[
				[
					'angle'    => 'cancel',
					'finding'  => '41 đơn hủy vì cần sửa đơn.',
					'lesson'   => 'Hủy nhiều làm ROAS đẹp giả.',
					'action'   => 'Báo Shopee các tài khoản ở tab Đơn hủy.',
					'evidence' => [ 'months.2026-11.shop_orders' ],
				],
				[
					'angle'   => 'Giá và đối thủ',
					'finding' => 'Giá ngang món tương tự.',
					'sources' => [ 'https://example.vn/gia', 'https://la.vn/khong-tim-thay' ],
				],
				[
					'angle'   => 'cancel',
					'finding' => 'Trùng góc nhìn thì bỏ.',
				],
				[
					'angle'   => 'Khách quen',
					'finding' => 'Góc nhìn ngoài danh sách vẫn giữ, theo tên AI viết.',
				],
				[
					'angle' => 'ads',
				],
			],
			self::dossier(),
			$web
		);
		$this->assertSame( [ 'cancel', 'price', '' ], array_column( $rows, 'angle' ) );
		$this->assertSame( [ 'Hủy đơn', 'Giá và đối thủ', 'Khách quen' ], array_column( $rows, 'label' ) );
		$this->assertCount( 1, $rows[1]['sources'], 'Chỉ giữ nguồn công cụ tìm kiếm đã thấy.' );
		$this->assertNotEmpty( $rows[0]['evidence'] );
	}

	public function test_the_instructions_ask_for_a_plan(): void {
		$text = AdsAdvisor::instructions();
		foreach ( [ '"next_ads"', '"angles"', '"check_on"', '"watch"' ] as $part ) {
			$this->assertStringContainsString( $part, $text );
		}
		foreach ( array_keys( AdsReport::ANGLES ) as $angle ) {
			$this->assertStringContainsString( $angle, $text );
		}
	}
}
