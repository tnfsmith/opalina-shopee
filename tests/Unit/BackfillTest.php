<?php
/**
 * Backfill windows Shopee refuses: `rejected_to` keeps where the history may have a gap (used by
 * Ledger::history_floor), and the backfill stops after MAX_REJECTED_WINDOWS refusals in a row.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Support\Time;
use Opalina\ShopeeSync\Sync\OrderSync;
use PHPUnit\Framework\TestCase;

final class BackfillTest extends TestCase {

	const NOW = 1797000000;

	public function test_skipped_windows_keep_rejected_to_and_stop_after_a_streak(): void {
		$day = 86400;
		$s   = OrderSync::backfill_defaults( self::NOW );
		$this->assertArrayNotHasKey( 'rejected_to', $s, 'Chưa bỏ cửa sổ nào thì chưa có mốc.' );

		// Một cửa sổ bị bỏ, cửa sổ sau lấy được: vẫn giữ mốc, chưa dừng.
		$first = self::NOW - 10 * $day;
		$s     = OrderSync::skip_window( $s, $first, self::NOW );
		$this->assertSame( $first, $s['rejected_to'] );
		$this->assertSame( 1, $s['error_streak'] );
		$this->assertFalse( $s['done'] );
		$s['error_streak'] = 0;

		// Backfill đi lùi: các cửa sổ cũ hơn bị từ chối liên tiếp không kéo mốc lùi theo.
		$to = $first - 30 * $day;
		for ( $i = 1; $i < OrderSync::MAX_REJECTED_WINDOWS; $i++ ) {
			$s   = OrderSync::skip_window( $s, $to, self::NOW );
			$to -= 15 * $day;
			$this->assertFalse( $s['done'] );
		}
		$this->assertSame( $first, $s['rejected_to'] );
		$this->assertSame( 0, $s['attempts'] );

		$s = OrderSync::skip_window( $s, $to, self::NOW );
		$this->assertTrue( $s['done'] );
		$this->assertSame( self::NOW, $s['finished_at'] );
		$this->assertSame( $first, $s['rejected_to'] );
		$this->assertSame( 'Shopee không trả dữ liệu trước ' . Time::format( $first, 'd/m/Y' ) . '.', $s['stop_reason'] );
		$this->assertSame( 0, strpos( $s['stop_reason'], 'Shopee không trả dữ liệu trước' ), 'Ledger::history_stops nhận ra câu này theo phần đầu.' );
	}
}
