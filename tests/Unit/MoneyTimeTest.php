<?php
namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;
use PHPUnit\Framework\TestCase;

final class MoneyTimeTest extends TestCase {

	public function test_minor_units(): void {
		$this->assertSame( 15000000, Money::minor( 150000 ) );
		$this->assertSame( 1999, Money::minor( 19.99 ) );
		$this->assertSame( 12345, Money::minor( '123.45' ) );
		$this->assertSame( 101, Money::minor( '1.005' ) );
		$this->assertSame( 100, Money::minor( '1.004' ) );
		$this->assertSame( -2550, Money::minor( '-25.5' ) );
		$this->assertNull( Money::minor( null ) );
		$this->assertNull( Money::minor_or_null( 'abc' ) );
	}

	public function test_minor_rejects_invalid(): void {
		$this->expectException( \InvalidArgumentException::class );
		Money::minor( '1e5' );
	}

	public function test_format_and_major(): void {
		$this->assertSame( '1.234.567 ₫', Money::format( 123456700 ) );
		$this->assertSame( '-5.000 ₫', Money::format( -500000 ) );
		$this->assertSame( '—', Money::format( null ) );
		$this->assertSame( '12,50 SGD', Money::format( 1250, 'SGD' ) );
		$this->assertSame( 150000, Money::major( 15000000 ) );
		$this->assertSame( 12.5, Money::major( 1250 ) );
		$this->assertNull( Money::major( null ) );
	}

	/** Chữ được cất lại hoặc ghi vào nhật ký không đi qua bộ lọc của trang quản trị: phải tự viết đúng kiểu Việt Nam. */
	public function test_file_sizes_read_the_vietnamese_way(): void {
		$sizes = [ 0, 900, 9216, 1363149, 2097152, 1181116006, 1073741824 * 3 ];
		$this->assertSame( [ '0 B', '900 B', '9 KB', '1,3 MB', '2 MB', '1,1 GB', '3 GB' ], array_map( [ Money::class, 'bytes' ], $sizes ) );
	}

	public function test_day_range_uses_site_timezone(): void {
		[ $from, $to ] = Time::day_range( '2026-01-01', '2026-01-31' );
		$this->assertSame( strtotime( '2025-12-31T17:00:00Z' ), $from );
		$this->assertSame( strtotime( '2026-01-31T16:59:59Z' ), $to );
	}

	public function test_day_range_rejects_reversed_dates(): void {
		$this->expectException( SyncException::class );
		Time::day_range( '2026-02-01', '2026-01-01' );
	}

	public function test_windows_respect_the_15_day_limit_and_floor(): void {
		[ $from, $to ] = Time::window_before( 1800000000 );
		$this->assertSame( 1800000000, $to );
		$this->assertLessThan( 15 * 86400, $to - $from );
		[ $from ] = Time::window_before( Time::BACKFILL_FLOOR + 100 );
		$this->assertSame( Time::BACKFILL_FLOOR, $from );
		$this->assertSame( [ 100, 200 ], Time::window_after( 100, 200 ) );
	}

	public function test_ts(): void {
		$this->assertSame( 1700000000, Time::ts( '1700000000' ) );
		$this->assertNull( Time::ts( 0 ) );
		$this->assertNull( Time::ts( 'x' ) );
	}
}
