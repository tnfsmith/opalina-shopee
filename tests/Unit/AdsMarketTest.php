<?php
/**
 * The market search: what is asked, and what is kept from the answers.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Ads\AdsMarket;
use Opalina\ShopeeSync\Support\SyncException;
use PHPUnit\Framework\TestCase;

final class AdsMarketTest extends TestCase {

	public function test_provider_names(): void {
		$this->assertSame( 'tavily', AdsMarket::provider( ' Tavily ' ) );
		$this->assertSame( 'my-combo_2', AdsMarket::provider( 'my-combo_2' ) );
		$this->assertSame( '', AdsMarket::provider( 'tavily; drop' ) );
		$this->assertSame( '', AdsMarket::provider( [ 'tavily' ] ) );
		$this->assertSame( '', AdsMarket::provider( '' ) );
	}

	public function test_prices_in_text(): void {
		$this->assertSame( [ 199000, 250000 ], AdsMarket::prices( 'Bông tai bạc ₫199.000 - ₫250.000 freeship' ) );
		$this->assertSame( [ 1290000 ], AdsMarket::prices( 'Nhẫn Moissanite giá 1.290.000đ, bảo hành 5 năm' ) );
		$this->assertSame( [ 450000, 1290000 ], AdsMarket::prices( 'chỉ còn 450.000 đồng, gốc 1.290.000 VND' ) );
		$this->assertSame( [ 199000 ], AdsMarket::prices( 'Đồng giá 199k, nặng 2kg, đánh giá 4.9, 2026' ) );
		// Quá rẻ để là trang sức: bỏ.
		$this->assertSame( [], AdsMarket::prices( 'phí ship ₫15.000' ) );
	}

	public function test_price_summary(): void {
		$this->assertSame( [], AdsMarket::summary( [] ) );
		$this->assertSame(
			[
				'count'  => 3,
				'min'    => 100000,
				'median' => 200000,
				'max'    => 300000,
			],
			AdsMarket::summary( [ 300000, 100000, 200000 ] )
		);
		$this->assertSame( 250000, AdsMarket::summary( [ 100000, 200000, 300000, 400000 ] )['median'] );
	}

	public function test_short_name(): void {
		$this->assertSame(
			'Bông tai Moissanite bạc 925 nụ tròn 4li',
			AdsMarket::short( '[HÀNG CÓ SẴN] Bông tai Moissanite bạc 925 OPALINA nụ tròn 4li 💎 kiểm định GRA quà tặng bạn gái' )
		);
	}

	public function test_what_is_searched(): void {
		$dossier = [
			'products' => [
				11 => [
					'name'    => 'Bông tai Moissanite nụ 4li',
					'ads_all' => [ 'spent' => 9000000 ],
					'fit'     => [ 'score' => 20 ],
				],
				12 => [
					'name'   => 'Dây chuyền ngọc trai',
					'ads_90' => [ 'spent' => 3000000 ],
					'fit'    => [ 'score' => 60 ],
				],
				13 => [
					'name' => 'Nhẫn Garnet',
					'fit'  => [ 'score' => 80 ],
				],
				14 => [
					'name' => 'Lắc tay bạc',
					'fit'  => [ 'score' => 10 ],
				],
			],
			'lines'    => [
				'Moissanite'                  => [
					'revenue_365' => 900,
					'ads_spent'   => 100,
				],
				'Nhiều loại đá trong một bài' => [ 'revenue_365' => 5000 ],
				'Ngọc trai'                   => [ 'revenue_365' => 2000 ],
				'Garnet'                      => [ 'revenue_365' => 10 ],
			],
			'events'   => [
				'sale_days' => [
					[
						'day'  => '2026-12-25',
						'name' => 'Sale ngày lương về 25/12',
					],
					[
						'day'  => '2027-01-01',
						'name' => 'Ngày đôi 1.1',
					],
				],
				'gift_days' => [
					[
						'day'  => '2026-12-24',
						'name' => 'Giáng sinh',
					],
					[
						'day'  => '2027-01-01',
						'name' => 'Sinh nhật tháng 1',
					],
					[
						'day'  => '2027-01-01',
						'name' => 'Năm mới',
					],
					[
						'day'  => '2027-02-06',
						'name' => 'Tết Nguyên đán',
					],
				],
			],
		];
		$asked   = AdsMarket::queries( $dossier, '2026-12-18' );
		$queries = array_column( $asked, 'query' );
		// Ba món tốn tiền quảng cáo nhất (chỉ có hai) rồi món điểm cao nhất.
		$this->assertSame( [ '11', '12', '13' ], array_column( array_filter( $asked, static function ( array $row ): bool { return 'products' === $row['kind']; } ), 'key' ) ); // phpcs:ignore
		$this->assertContains( 'Bông tai Moissanite nụ 4li giá bao nhiêu shopee', $queries );
		$this->assertContains( 'xu hướng trang sức 2027 dự báo', $queries );
		$this->assertSame( [ 'ads_rules', 'fees' ], array_column( array_filter( $asked, static function ( array $row ): bool { return 'policy' === $row['kind']; } ), 'key' ), 'Mỗi ngày tìm tin về quy định và phí.' ); // phpcs:ignore
		$this->assertStringContainsString( 'tháng 12/2026', implode( ' ', $queries ) );
		$this->assertContains( 'trang sức Ngọc trai xu hướng 2026 2027 Việt Nam', $queries );
		$this->assertContains( 'trang sức Moissanite xu hướng 2026 2027 Việt Nam', $queries );
		$this->assertNotContains( 'trang sức Garnet xu hướng 2026 2027 Việt Nam', $queries );
		$this->assertContains( 'Ngày đôi 1.1 2027 Shopee khuyến mãi trang sức', $queries );
		$this->assertContains( 'Giáng sinh 2026 quà tặng trang sức xu hướng', $queries );
		$this->assertContains( 'Năm mới 2027 quà tặng trang sức xu hướng', $queries );
		foreach ( $queries as $query ) {
			$this->assertStringNotContainsString( 'Sinh nhật', $query );
			$this->assertStringNotContainsString( 'Nhiều loại', $query );
		}
	}

	public function test_research_keeps_sources_and_prices(): void {
		$queries = [
			[
				'kind'  => 'products',
				'key'   => '11',
				'query' => 'Bông tai Moissanite giá bao nhiêu shopee',
			],
			[
				'kind'       => 'trends',
				'key'        => 'now',
				'query'      => 'xu hướng trang sức nữ 2026',
				'time_range' => 'year',
			],
			[
				'kind'  => 'events',
				'key'   => '2027-01-01',
				'query' => 'Ngày đôi 1.1 2027',
			],
		];
		$sent    = [];
		$search  = static function ( array $request ) use ( &$sent ): array {
			$sent[] = $request;
			if ( false !== strpos( $request['query'], 'Ngày đôi' ) ) {
				throw new SyncException( 'Hết lượt tìm' );
			}
			if ( false !== strpos( $request['query'], 'xu hướng' ) ) {
				return [
					'answer'  => 'Trang sức <b>tối giản</b> và ngọc trai lên ngôi.',
					'results' => [],
				];
			}
			return [
				'results' => [
					[
						'title'   => 'Bông tai Moissanite 4li',
						'url'     => 'https://shopee.vn/a',
						'snippet' => 'Giá ₫350.000, đã bán 2,1k',
					],
					[
						'title'   => 'Của shop mình',
						'url'     => 'https://opalina.vn/bong-tai',
						'snippet' => '₫999.000',
					],
					[
						'title'   => 'Bỏ qua',
						'url'     => 'javascript:alert(1)',
						'snippet' => '₫1.000.000',
					],
					[
						'title'   => 'Moissanite 5li',
						'url'     => 'https://example.vn/b',
						'content' => 'chỉ 450k',
					],
				],
			];
		};
		$found   = AdsMarket::research( $queries, $search, 'tavily', time() + 60 );

		$this->assertSame( 'tavily', $sent[0]['provider'] );
		$this->assertSame( 'vietnam', $sent[0]['country'], 'Tavily chỉ nhận tên nước viết thường.' );
		AdsMarket::research( array_slice( $queries, 0, 1 ), $search, 'exa', time() + 60 );
		$this->assertArrayNotHasKey( 'country', $sent[ count( $sent ) - 1 ], 'Công cụ khác không gửi tên nước.' );
		$this->assertSame( 'year', $sent[1]['time_range'] );
		$this->assertArrayNotHasKey( 'time_range', $sent[0] );

		$product = $found['products']['11'];
		$this->assertSame( [ 'https://shopee.vn/a', 'https://example.vn/b' ], array_column( $product['sources'], 'url' ) );
		$this->assertSame( 'chỉ 450k', $product['sources'][1]['snippet'] );
		$this->assertSame(
			[
				'count'  => 2,
				'min'    => 350000,
				'median' => 400000,
				'max'    => 450000,
			],
			$product['prices']
		);
		$this->assertSame( 'Trang sức tối giản và ngọc trai lên ngôi.', $found['trends']['now']['answer'] );
		$this->assertArrayNotHasKey( 'events', $found );
		$this->assertSame( [ 'Ngày đôi 1.1 2027: Hết lượt tìm' ], $found['errors'] );
	}

	public function test_research_stops_on_time(): void {
		$found = AdsMarket::research(
			[
				[
					'kind'  => 'trends',
					'key'   => 'now',
					'query' => 'x',
				],
			],
			static function (): array {
				return [];
			},
			'exa',
			time() - 1
		);
		$this->assertSame( [ 'Hết thời gian, bỏ các câu tìm còn lại.' ], $found['errors'] );
	}
}
