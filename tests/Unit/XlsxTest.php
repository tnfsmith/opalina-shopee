<?php
/**
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Export\Xlsx;
use PHPUnit\Framework\TestCase;

final class XlsxTest extends TestCase {

	public function test_column_letters(): void {
		$this->assertSame( 'A', Xlsx::col( 0 ) );
		$this->assertSame( 'Z', Xlsx::col( 25 ) );
		$this->assertSame( 'AA', Xlsx::col( 26 ) );
		$this->assertSame( 'ZZ', Xlsx::col( 701 ) );
		$this->assertSame( 'AAA', Xlsx::col( 702 ) );
	}

	public function test_serial_uses_site_time_zone(): void {
		// 2026-01-01 00:00 giờ Việt Nam = 2025-12-31 17:00 UTC.
		$this->assertEqualsWithDelta( 46023.0, Xlsx::serial( 1767200400 ), 0.00001 );
	}

	public function test_workbook_is_a_valid_package(): void {
		if ( ! class_exists( \ZipArchive::class ) ) {
			$this->markTestSkipped( 'ZipArchive không có.' );
		}
		$xlsx = new Xlsx( 'Báo cáo thử' );
		$xlsx->add_sheet(
			'Tổng hợp',
			[
				[ 'title' => 'Mã đơn' ],
				[
					'title' => 'Số lượng',
					'type'  => 'int',
				],
				[
					'title' => 'Tiền',
					'type'  => 'money',
				],
				[
					'title' => 'Lúc',
					'type'  => 'datetime',
				],
				[
					'title' => 'Ngày',
					'type'  => 'date',
				],
			],
			[
				[ '=1+1', 2, 150000, 1767200400, '2026-01-01' ],
				[ "Kem dưỡng \x01 <b>&\"", null, 1234567, 0, 'not-a-date' ],
				[
					'cells' => [ 'Tổng', 2, 1384567 ],
					'bold'  => true,
				],
			],
			[ [ 'Shop', 'Opalina' ], [ 'Ngày', '2026-01-01', 'date' ] ]
		);
		$xlsx->add_sheet( 'Tổng hợp', [ [ 'title' => 'A' ] ], [] );
		$bytes = $xlsx->build();

		$file = tempnam( sys_get_temp_dir(), 'xlsx' );
		file_put_contents( $file, $bytes );
		$zip = new \ZipArchive();
		$this->assertTrue( true === $zip->open( $file ) );
		foreach ( [ '[Content_Types].xml', '_rels/.rels', 'docProps/core.xml', 'docProps/app.xml', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml', 'xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml' ] as $part ) {
			$xml = $zip->getFromName( $part );
			$this->assertIsString( $xml, $part );
			$dom = new \DOMDocument();
			$this->assertTrue( $dom->loadXML( $xml ), $part . ' phải là XML hợp lệ' );
		}
		$sheet    = (string) $zip->getFromName( 'xl/worksheets/sheet1.xml' );
		$workbook = (string) $zip->getFromName( 'xl/workbook.xml' );
		$zip->close();
		unlink( $file );

		$this->assertStringContainsString( '<t xml:space="preserve">=1+1</t>', $sheet );
		$this->assertStringNotContainsString( '<f>', $sheet );
		$this->assertStringContainsString( '<v>1500</v>', $sheet );
		$this->assertStringContainsString( '<v>12345.67</v>', $sheet );
		$this->assertStringContainsString( '<v>46023</v>', $sheet );
		$this->assertStringContainsString( 'Kem dưỡng  &lt;b&gt;&amp;&quot;', $sheet );
		$this->assertStringNotContainsString( "\x01", $sheet );
		$this->assertStringContainsString( '<t xml:space="preserve">not-a-date</t>', $sheet );
		$this->assertStringContainsString( 'state="frozen"', $sheet );
		$this->assertStringContainsString( '<autoFilter ref="A5:E8"/>', $sheet );
		$this->assertStringContainsString( 'name="Tổng hợp"', $workbook );
		$this->assertStringContainsString( 'name="Tổng hợp (2)"', $workbook );
	}
}
