<?php
/**
 * Signs of accounts that order only to cancel, and the letter to Shopee.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Reports\FraudReport;
use PHPUnit\Framework\TestCase;

final class FraudReportTest extends TestCase {

	/** 01/12/2026 20:00 giờ Việt Nam. */
	const AT = 1796130000;

	/**
	 * @return array{buyer:int,username:string,order_sn:string,total:int,time:int,cod:bool,reason:string}
	 */
	private static function order( int $buyer, string $name, string $sn, int $dong, int $minutes, bool $cod = true ): array {
		return [
			'buyer'    => $buyer,
			'username' => $name,
			'order_sn' => $sn,
			'total'    => $dong * 100,
			'time'     => self::AT + 60 * $minutes,
			'cod'      => $cod,
			'reason'   => 'Need to Modify Order',
		];
	}

	public function test_finds_the_signs(): void {
		$rows  = [
			// Một người hủy 3 đơn lớn trong 3 ngày.
			self::order( 1, 'pha_shop', 'A1', 9000000, -4000 ),
			self::order( 1, 'pha_shop', 'A2', 9000000, -2600 ),
			// Ngày sale: ba tài khoản tên gần giống nhau đặt dồn trong 10 phút.
			self::order( 2, 'linhxinh01', 'B1', 5000000, 0 ),
			self::order( 3, 'linh.xinh_02', 'C1', 5200000, 4 ),
			self::order( 1, 'pha_shop', 'A3', 9000000, 10 ),
			// Một khách đổi ý, đơn bình thường: không phải dấu hiệu.
			self::order( 4, 'khachthat', 'D1', 900000, 3000 ),
			// Một đơn COD lớn rồi hủy, không gì khác: chỉ ghi để xem thêm.
			self::order( 5, 'motlan', 'E1', 6000000, 5000 ),
		];
		$found = FraudReport::find( $rows, 1500000 * 100, [ '2026-12-01' => '12.12 sớm' ] );
		$this->assertSame( [ 1, 3, 2, 5 ], array_keys( $found['accounts'] ), 'Mức cao trước, nhiều tiền trước; khách đổi ý bị bỏ.' );
		$this->assertSame( FraudReport::HIGH, $found['accounts'][1]['level'] );
		$this->assertSame( FraudReport::HIGH, $found['accounts'][2]['level'], 'Vừa đặt dồn vừa tên gần giống.' );
		$this->assertSame( FraudReport::LOW, $found['accounts'][5]['level'] );
		$this->assertSame( [ [ 2, 3 ] ], $found['clusters'] );
		$this->assertCount( 1, $found['bursts'] );
		$this->assertSame( [ 3, [ 2, 3, 1 ], '12.12 sớm' ], [ $found['bursts'][0]['orders'], $found['bursts'][0]['accounts'], $found['bursts'][0]['sale'] ] );
		$this->assertSame(
			[
				'accounts' => 3,
				'orders'   => 5,
				'revenue'  => 37200000 * 100,
				'cod'      => 5,
			],
			FraudReport::totals( $found )
		);
		$this->assertSame( [ 'cần sửa đơn' => 5 ], $found['reasons'], 'Lý do Shopee ghi tiếng Anh được dịch.' );
	}

	public function test_short_names_and_a_single_account_are_not_a_burst_or_a_group(): void {
		$rows = [
			self::order( 1, 'abc1', 'A1', 100000, 0 ),
			self::order( 1, 'abc1', 'A2', 100000, 1 ),
			self::order( 1, 'abc1', 'A3', 100000, 2 ),
			self::order( 2, 'abc2', 'B1', 100000, 60 ),
		];
		$this->assertSame( [], FraudReport::bursts( $rows ), 'Một tài khoản đặt liền 3 đơn chưa phải đặt dồn của nhiều người.' );
		$this->assertSame( [], FraudReport::clusters( [ 1 => [ 'username' => 'abc1' ], 2 => [ 'username' => 'abc2' ] ] ), 'Tên quá ngắn thì không so.' );
	}

	public function test_the_letter_names_only_who_may_be_named(): void {
		$rows   = [
			self::order( 1, 'pha_shop', 'A1', 9000000, -4000 ),
			self::order( 1, 'pha_shop', 'A2', 9000000, -2600 ),
			self::order( 1, 'pha_shop', 'A3', 9000000, 10 ),
			self::order( 5, 'motlan', 'E1', 6000000, 5000 ),
		];
		$found  = FraudReport::find( $rows, 1500000 * 100 );
		$shop   = [
			'shop_name' => 'OPALINA',
			'shop_id'   => 478043326,
		];
		$hidden = FraudReport::letter( $found, $shop, self::AT - 90 * 86400, self::AT, false, 1500000 * 100 );
		$this->assertStringContainsString( 'Shop OPALINA (Shop ID 478043326)', $hidden );
		$this->assertStringContainsString( '- Tài khoản 1: 3 đơn, 27.000.000 ₫', $hidden );
		$this->assertStringContainsString( 'Mã đơn: A1, A2, A3', $hidden );
		$this->assertStringContainsString( 'gấp 6 lần đơn thật trung bình của shop (1.500.000 ₫)', $hidden );
		$this->assertStringNotContainsString( 'pha_shop', $hidden, 'Không quyền xem người mua thì không có tên tài khoản.' );
		$this->assertStringNotContainsString( 'E1', $hidden, 'Mức thấp không vào thư.' );
		$this->assertStringContainsString( '- pha_shop: 3 đơn', FraudReport::letter( $found, $shop, self::AT - 90 * 86400, self::AT, true, 1500000 * 100 ) );
		$this->assertSame( '', FraudReport::letter( FraudReport::find( [ $rows[3] ], 1500000 * 100 ), $shop, 0, self::AT, true, 0 ), 'Chỉ có mức thấp thì không soạn thư.' );
	}
}
