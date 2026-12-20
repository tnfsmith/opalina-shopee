<?php
/**
 * The line at the top of a page that says how fresh its Shopee data is: the time it was taken, said in words, and which
 * data each page gets when "Cập nhật ngay" is pressed.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Admin\SyncBar;
use Opalina\ShopeeSync\Sync\Scheduler;
use PHPUnit\Framework\TestCase;

final class SyncBarTest extends TestCase {

	const NOW = 1766400000;

	public function test_says_how_long_ago_in_words(): void {
		$this->assertSame( 'vừa xong', SyncBar::ago( self::NOW - 20, self::NOW ) );
		$this->assertSame( 'vừa xong', SyncBar::ago( self::NOW + 30, self::NOW ), 'Đồng hồ lệch vài giây không thành số âm' );
		$this->assertSame( '1 phút trước', SyncBar::ago( self::NOW - 60, self::NOW ) );
		$this->assertSame( '59 phút trước', SyncBar::ago( self::NOW - 3599, self::NOW ) );
		$this->assertSame( '2 giờ trước', SyncBar::ago( self::NOW - 2 * 3600 - 59, self::NOW ) );
		$this->assertSame( '3 ngày trước', SyncBar::ago( self::NOW - 3 * 86400, self::NOW ) );
	}

	public function test_late_follows_the_period_of_the_job(): void {
		$this->assertSame( 0, SyncBar::slow( 0 ), 'Tác vụ chỉ chạy khi cần thì không bao giờ chậm' );
		$this->assertSame( 6 * 3600, SyncBar::slow( 15 ), 'Đơn hàng 15 phút một lần: quá 6 giờ là chậm' );
		$this->assertSame( 6 * 3600, SyncBar::slow( 60 ) );
		$this->assertSame( 48 * 3600, SyncBar::slow( 1440 ), 'Quét toàn bộ sản phẩm mỗi ngày: quá 2 ngày mới là chậm' );
	}

	public function test_every_page_names_its_data_and_runs_known_jobs(): void {
		$slugs = [];
		foreach ( SyncBar::PAGES as $bar => $page ) {
			$this->assertNotEmpty( $page[1], $bar );
			foreach ( $page[1] as $hook ) {
				$this->assertArrayHasKey( $hook, SyncBar::NAMES, $bar . ' có tên cho ' . $hook );
				$this->assertContains( $hook, Scheduler::JOBS, $bar . ': ' . $hook . ' là tác vụ chạy được' );
				$this->assertNotContains( $hook, [ Scheduler::H_CATALOG, Scheduler::H_ADS_ADVICE ], 'Nút cập nhật không soạn bài hay hỏi AI' );
			}
			$slugs[] = $page[0];
		}
		$this->assertSame( $slugs, array_unique( $slugs ), 'Mỗi trang một thanh' );
		$this->assertSame( [ Scheduler::H_ADS ], SyncBar::PAGES['ads'][1] );
		$this->assertSame( [ Scheduler::H_ORDERS, Scheduler::H_ESCROW ], SyncBar::PAGES['finance'][1], 'Tài chính lấy đơn mới trước rồi mới lấy tiền thanh toán' );
	}
}
