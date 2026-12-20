<?php
/**
 * Several Tavily keys: which key a research starts with, in both ways of turning them, and which errors move on to the
 * next key.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Ai\TavilyException;
use Opalina\ShopeeSync\Ai\TavilyKeys;
use Opalina\ShopeeSync\Ai\TavilyResearch;
use PHPUnit\Framework\TestCase;

final class TavilyKeysTest extends TestCase {

	const NOW = 1766400000;

	/**
	 * @return array<string,mixed>
	 */
	private static function usage( int $used, int $limit = 1000, int $ago = 60 ): array {
		return [
			'at'    => self::NOW - $ago,
			'plan'  => 'Researcher',
			'used'  => $used,
			'limit' => $limit,
		];
	}

	public function test_keys_are_read_and_named_without_showing_them(): void {
		$this->assertSame( [ 'tvly-dev-aaaaaaaa1111', 'tvly-dev-bbbbbbbb2222', 'tvly-cccccccc3333' ], TavilyKeys::split( " tvly-dev-aaaaaaaa1111, tvly-dev-bbbbbbbb2222\ntvly-cccccccc3333;tvly-dev-aaaaaaaa1111 " ) );
		$this->assertTrue( TavilyKeys::valid( 'tvly-dev-aaaaaaaa1111' ) );
		$this->assertFalse( TavilyKeys::valid( 'sk-9router-aaaaaaaa' ), 'Khóa 9Router không phải khóa Tavily.' );
		$this->assertFalse( TavilyKeys::valid( 'tvly-ngắn' ) );
		$id = TavilyKeys::id( 'tvly-dev-aaaaaaaa1111' );
		$this->assertSame( 12, strlen( $id ) );
		$this->assertStringNotContainsString( 'aaaa', $id, 'Mã của khóa không lộ khóa.' );
		$this->assertNotSame( $id, TavilyKeys::id( 'tvly-dev-bbbbbbbb2222' ) );
		$this->assertSame( '…1111', TavilyKeys::tail( 'tvly-dev-aaaaaaaa1111' ) );
		$this->assertSame( 'quota', TavilyKeys::mode( 'lung tung' ) );
		$this->assertSame( 'turn', TavilyKeys::mode( ' Turn ' ) );
		$this->assertNull( TavilyKeys::left( [] ) );
		$this->assertSame( 0, TavilyKeys::left( self::usage( 1200 ) ) );
		$this->assertSame( 776, TavilyKeys::left( self::usage( 224 ) ) );
	}

	public function test_quota_keeps_one_key_until_its_credits_run_low(): void {
		$ids = [ 'a', 'b', 'c' ];
		$this->assertSame( [ 'b', 'c', 'a' ], TavilyKeys::order( $ids, 'quota', [ 'current' => 'b' ], 224, self::NOW ), 'Chưa biết credit thì giữ khóa đang dùng.' );
		$state = [
			'current' => 'b',
			'usage'   => [
				'a' => self::usage( 100 ),
				'b' => self::usage( 900 ),
				'c' => self::usage( 1000 ),
			],
		];
		$this->assertSame( [ 'a', 'b' ], TavilyKeys::order( $ids, 'quota', $state, 224, self::NOW ), 'Khóa đang dùng còn ít hơn một lần nghiên cứu thì đổi khóa; khóa hết sạch thì bỏ.' );
		$state['usage']['b'] = self::usage( 500 );
		$this->assertSame( [ 'b', 'a' ], TavilyKeys::order( $ids, 'quota', $state, 224, self::NOW ), 'Còn đủ thì dùng tiếp khóa đang dùng.' );
		$state['usage']['a'] = self::usage( 900 );
		$state['usage']['b'] = self::usage( 950 );
		$this->assertSame( [ 'a', 'b' ], TavilyKeys::order( $ids, 'quota', $state, 224, self::NOW ), 'Không khóa nào đủ thì thử khóa còn nhiều nhất trước.' );
		$state['usage']['c'] = self::usage( 1000, 1000, 2 * TavilyKeys::OLD );
		$this->assertSame( [ 'c', 'a', 'b' ], TavilyKeys::order( $ids, 'quota', $state, 224, self::NOW ), 'Số credit cũ hơn một ngày coi như chưa biết: có thể đã sang tháng mới.' );
	}

	public function test_turn_takes_the_next_key_each_time(): void {
		$ids = [ 'a', 'b', 'c' ];
		$this->assertSame( [ 'a', 'b', 'c' ], TavilyKeys::order( $ids, 'turn', [], 110, self::NOW ) );
		$this->assertSame( [ 'b', 'c', 'a' ], TavilyKeys::order( $ids, 'turn', [ 'last' => 'a' ], 110, self::NOW ) );
		$this->assertSame( [ 'a', 'b', 'c' ], TavilyKeys::order( $ids, 'turn', [ 'last' => 'c' ], 110, self::NOW ) );
		$state = [
			'last'  => 'a',
			'usage' => [
				'b' => [ 'error_at' => self::NOW - 60 ] + self::usage( 10 ),
				'c' => self::usage( 1000 ),
			],
		];
		$this->assertSame( [ 'a', 'b' ], TavilyKeys::order( $ids, 'turn', $state, 110, self::NOW ), 'Khóa hết credit bị bỏ; khóa vừa bị từ chối thử sau cùng.' );
		$this->assertSame( [ 'only' ], TavilyKeys::order( [ 'only' ], 'quota', [ 'usage' => [ 'only' => self::usage( 1000 ) ] ], 110, self::NOW ), 'Một khóa thì cứ thử, Tavily sẽ báo.' );
	}

	public function test_only_key_errors_move_on_to_the_next_key(): void {
		$answer = [ 432, '{"detail":{"error":"Plan limit"}}' ];
		$client = new TavilyResearch(
			'tvly-dev-abcdefgh',
			static function () use ( &$answer ): array {
				return $answer;
			}
		);
		foreach ( [
			432 => true,
			433 => true,
			429 => true,
			401 => true,
			500 => false,
			404 => false,
		] as $status => $next ) {
			$answer = [ $status, '{"detail":{"error":"x"}}' ];
			try {
				$client->start( 'x', 'mini' );
				$this->fail( 'Phải báo lỗi ' . $status );
			} catch ( TavilyException $e ) {
				$this->assertSame( [ $status, $next ], [ $e->status(), $e->is_key_error() ] );
			}
		}
	}

	public function test_credits_take_the_larger_count(): void {
		$this->assertSame(
			[
				'plan'     => 'Researcher',
				'used'     => 224,
				'limit'    => 1000,
				'research' => 1,
			],
			TavilyResearch::read_usage(
				[
					'key'     => [
						'usage'          => 224,
						'limit'          => null,
						'research_usage' => 1,
					],
					'account' => [
						'current_plan' => 'Researcher',
						'plan_usage'   => 0,
						'plan_limit'   => 1000,
					],
				]
			),
			'Tài khoản chưa cộng kịp thì lấy số của khóa.'
		);
		$this->assertSame( 300, TavilyResearch::read_usage( [ 'key' => [ 'limit' => 300 ], 'account' => [ 'plan_limit' => 1000 ] ] )['limit'], 'Khóa có hạn mức riêng nhỏ hơn gói thì theo hạn mức của khóa.' );
	}
}
