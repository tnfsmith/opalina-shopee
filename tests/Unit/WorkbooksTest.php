<?php
/**
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Accounting\Ledger;
use Opalina\ShopeeSync\Accounting\Rules;
use Opalina\ShopeeSync\Accounting\Workbooks;
use PHPUnit\Framework\TestCase;

final class WorkbooksTest extends TestCase {

	/**
	 * A closed day with one event of each kind, as Ledger::day_report() gives it.
	 *
	 * @return array<string,mixed>
	 */
	public static function sample_report(): array {
		$order  = [
			'buyer_username'         => 'nguoimua01',
			'recipient_name'         => 'Nguyễn Văn A',
			'recipient_phone'        => '0900000000',
			'recipient_full_address' => '1 Đường Thử, Quận 1, TP HCM',
		];
		$events = [
			[
				'event'        => Rules::INVOICE,
				'order_sn'     => '261212ABCDEF01',
				'ref_sn'       => '',
				'event_time'   => 1797066000,
				'amount'       => 54800000,
				'invoice_date' => null,
				'detail'       => [
					'create_time'    => 1797056000,
					'pay_time'       => 1797057000,
					'cod'            => 0,
					'payment_method' => 'ShopeePay',
					'total_amount'   => 52800000,
					'lines'          => Rules::invoice_lines(
						[
							[
								'sku'              => 'SERUM-30',
								'item_name'        => 'Serum',
								'model_name'       => '30ml',
								'quantity'         => 2,
								'original_price'   => 25000000,
								'discounted_price' => 19900000,
							],
							[
								'sku'            => 'KEM',
								'item_name'      => 'Kem "dưỡng" <ẩm>',
								'quantity'       => 1,
								'original_price' => 15000000,
							],
						]
					),
				],
				'order'        => $order,
			],
			[
				'event'        => Rules::FAILED,
				'order_sn'     => '261205XYZ',
				'ref_sn'       => '',
				'event_time'   => 1797076000,
				'amount'       => 19900000,
				'invoice_date' => '2026-12-05',
				'detail'       => [
					'create_time'   => 1796436000,
					'cancel_by'     => 'system',
					'cancel_reason' => 'Failed Delivery',
				],
				'order'        => $order,
			],
			[
				'event'        => Rules::CANCEL,
				'order_sn'     => '261101OLD',
				'ref_sn'       => '',
				'event_time'   => 1797077000,
				'amount'       => 9900000,
				'invoice_date' => null,
				'detail'       => [
					'create_time'    => 1793536000,
					'cancel_by'      => 'buyer',
					'cancel_reason'  => 'Change of mind',
					'outside_ledger' => true,
				],
				'order'        => [],
			],
			[
				'event'        => Rules::REFUND,
				'order_sn'     => '261201RET',
				'ref_sn'       => '201RETURN001',
				'event_time'   => 1797078000,
				'amount'       => 19900000,
				'invoice_date' => '2026-12-01',
				'detail'       => [
					'scope'  => Rules::SCOPE_PARTIAL,
					'reason' => 'DAMAGED',
					'lines'  => [
						[
							'sku'   => 'SERUM-30',
							'name'  => 'Serum',
							'qty'   => 1,
							'price' => 19900000,
						],
						[
							'sku'   => 'KEM',
							'name'  => 'Kem',
							'qty'   => 1,
							'price' => 15000000,
						],
					],
				],
				'order'        => $order,
			],
		];
		return [
			'date'        => '2026-12-12',
			'status'      => Ledger::STATUS_CLOSED,
			'provisional' => false,
			'reason'      => '',
			'closed_at'   => 1797094800,
			'closed_by'   => 0,
			'start_date'  => '2026-12-01',
			'events'      => $events,
			'summary'     => Ledger::summarize( $events ),
		];
	}

	public function test_filenames(): void {
		$this->assertSame( 'shopee-ke-toan-2026-12-12.xlsx', Workbooks::accounting_filename( '2026-12-12', false ) );
		$this->assertSame( 'shopee-ke-toan-2026-12-12-tam-tinh.xlsx', Workbooks::accounting_filename( '2026-12-12', true ) );
		// Tạm tính: tên file mang giờ phút giây lúc đếm (giờ Việt Nam); file đã chốt thì không.
		$this->assertSame( 'shopee-ke-toan-2026-12-12-tam-tinh-083005.xlsx', Workbooks::accounting_filename( '2026-12-12', true, 1797039005 ) );
		$this->assertSame( 'shopee-ke-toan-2026-12-12.xlsx', Workbooks::accounting_filename( '2026-12-12', false, 1797039005 ) );
		$this->assertSame( 'shopee-tong-hop-2026-12-01_2026-12-12.xlsx', Workbooks::summary_filename( '2026-12-01', '2026-12-12' ) );
	}

	public function test_summary_counts_each_event(): void {
		$summary = self::sample_report()['summary'];
		$this->assertSame( 1, $summary[ Rules::INVOICE ]['count'] );
		$this->assertSame( 54800000, $summary[ Rules::INVOICE ]['amount'] );
		$this->assertSame( 1, $summary[ Rules::FAILED ]['count'] );
		$this->assertSame( 1, $summary[ Rules::CANCEL ]['count'] );
		$this->assertSame( 1, $summary[ Rules::REFUND ]['count'] );
		$this->assertTrue( Ledger::has_activity( $summary ) );
		$this->assertFalse( Ledger::has_activity( Ledger::summarize( [] ) ) );
	}

	public function test_accounting_workbook_sheets_and_buyer_columns(): void {
		if ( ! class_exists( \ZipArchive::class ) ) {
			$this->markTestSkipped( 'ZipArchive không có.' );
		}
		$with    = self::sheets( Workbooks::accounting( self::sample_report(), 'Opalina (123)', true )->build() );
		$without = self::sheets( Workbooks::accounting( self::sample_report(), 'Opalina (123)', false )->build() );

		$this->assertCount( 5, $with );
		$this->assertStringContainsString( 'Đã chốt sổ lúc 00:00:00 13/12/2026', $with[0] );
		$this->assertStringContainsString( 'get_escrow_detail', $with[0] );
		// Tên cột theo báo cáo đơn hàng của Seller Center; trang cuối đối chiếu từng cột với API Shopee.
		foreach ( [ 'Mã đơn hàng', 'SKU phân loại hàng', 'Giá ưu đãi', 'Tổng giá bán (sản phẩm)', 'Mã giảm giá của Shop', 'Tổng số tiền người mua thanh toán', 'get_order_detail (chưa có escrow)' ] as $title ) {
			$this->assertStringContainsString( $title, $with[1] );
		}
		$this->assertStringContainsString( 'order_income.items[].discounted_price', $with[4] );
		$this->assertSame( count( Workbooks::API_FIELDS ) + 1, substr_count( $with[4], '<row ' ) );
		// Hóa đơn: một dòng mỗi sản phẩm, có STT đơn và thành tiền.
		$this->assertSame( 3, substr_count( $with[1], '<row ' ) );
		$this->assertStringContainsString( 'Kem &quot;dưỡng&quot; &lt;ẩm&gt;', $with[1] );
		$this->assertStringContainsString( '<v>398000</v>', $with[1] );
		$this->assertStringContainsString( 'nguoimua01', $with[1] );
		$this->assertStringNotContainsString( 'nguoimua01', $without[1] );
		$this->assertStringNotContainsString( '0900000000', implode( '', $without ) );
		// Hủy / giao thất bại: có ngày đã xuất HĐ và ghi chú đơn ngoài sổ.
		$this->assertStringContainsString( 'Giao thất bại', $with[2] );
		$this->assertStringContainsString( 'trước ngày bắt đầu sổ', $with[2] );
		// Trả hàng một phần: hai dòng, tiền hoàn của yêu cầu chỉ ở dòng đầu.
		$this->assertSame( 3, substr_count( $with[3], '<row ' ) );
		// 199.000 xuất hiện 3 lần ở dòng 1: giá ưu đãi, tổng giá bán (1 sản phẩm) và tiền hoàn của yêu cầu.
		$this->assertSame( 3, substr_count( $with[3], '<v>199000</v>' ) );
		foreach ( [ 'Tên phân loại hàng', 'Giảm giá từ Combo của Shop', 'Tiền hoàn theo dòng' ] as $title ) {
			$this->assertStringContainsString( $title, $with[3] );
		}
		$this->assertStringContainsString( 'điều chỉnh giảm', $with[3] );
	}

	public function test_provisional_workbook_gives_the_moment_to_the_second(): void {
		if ( ! class_exists( \ZipArchive::class ) ) {
			$this->markTestSkipped( 'ZipArchive không có.' );
		}
		$report                = self::sample_report();
		$report['status']      = Ledger::STATUS_OPEN;
		$report['provisional'] = true;
		$report['reason']      = 'Ngày chưa kết thúc: số liệu tạm tính đến hiện tại.';
		$report['closed_at']   = 0;
		$xlsx                  = Workbooks::accounting( $report, 'Opalina (123)', false, 1797039005 );
		$first                 = self::sheets( $xlsx->build() )[0];
		$this->assertStringContainsString( 'TẠM TÍNH lúc 08:30:05 12/12/2026, chưa chốt sổ. Ngày chưa kết thúc', $first );
		// "Xuất lúc" là ô ngày giờ thật, hiện "hh:mm:ss dd/mm/yyyy" (kiểu 11).
		$this->assertMatchesRegularExpression( '/<c r="B\d+" s="11"><v>46368\.354224537/', $first );
	}

	/**
	 * @return array<int,string> Sheet XML in order.
	 */
	private static function sheets( string $bytes ): array {
		$file = (string) tempnam( sys_get_temp_dir(), 'xlsx' );
		file_put_contents( $file, $bytes );
		$zip = new \ZipArchive();
		$zip->open( $file );
		$out = [];
		for ( $n = 1; false !== $zip->locateName( 'xl/worksheets/sheet' . $n . '.xml' ); $n++ ) {
			$out[] = (string) $zip->getFromName( 'xl/worksheets/sheet' . $n . '.xml' );
		}
		$zip->close();
		unlink( $file );
		return $out;
	}
}
