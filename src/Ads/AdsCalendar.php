<?php
/**
 * When people in Vietnam buy jewellery as a gift, and when Shopee holds its sales (pure functions). Dates the API does
 * not give: the gift days are fixed or follow the moon, Shopee's sale days repeat every month.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

defined( 'ABSPATH' ) || exit;

final class AdsCalendar {

	/** Chiến dịch mới cần chừng này ngày trước dịp: 7 ngày máy học, 7 ngày bán. */
	const LEAD_DAYS = 14;

	/** Dịp theo dương lịch: tháng-ngày => tên, hợp với gì. */
	const FIXED = [
		'01-01' => [ 'Năm mới', 'Quà tặng, Moissanite' ],
		'02-14' => [ 'Valentine', 'Nhẫn, mặt dây; Garnet đỏ, Moissanite, ngọc trai' ],
		'03-08' => [ 'Quốc tế Phụ nữ 8/3', 'Mọi dòng, nhất là ngọc trai và bông tai' ],
		'06-28' => [ 'Ngày Gia đình Việt Nam', 'Quà cho vợ, mẹ; ngọc trai' ],
		'10-20' => [ 'Phụ nữ Việt Nam 20/10', 'Mọi dòng, nhất là ngọc trai, bông tai, mặt dây' ],
		'11-20' => [ 'Nhà giáo Việt Nam 20/11', 'Ngọc trai, bông tai nhỏ, tầm giá quà biếu' ],
		'12-24' => [ 'Giáng sinh', 'Quà tặng; Moissanite, Garnet' ],
	];

	/** Tết, Thất tịch, Vu Lan theo lịch Việt Nam (GMT+7), từng năm. */
	const LUNAR = [
		2026 => [ '02-17', '08-19', '08-27' ],
		2027 => [ '02-06', '08-08', '08-16' ],
		2028 => [ '01-26', '08-26', '09-03' ],
		2029 => [ '02-13', '08-16', '08-24' ],
		2030 => [ '02-02', '08-05', '08-13' ],
		2031 => [ '01-23', '08-24', '09-01' ],
	];

	const LUNAR_NAMES = [
		[ 'Tết Nguyên đán', 'Dây chuyền, bông tai, ngọc trai. Đơn vị vận chuyển nghỉ khoảng một tuần quanh Tết: dừng quảng cáo trước khi ngừng giao' ],
		[ 'Thất tịch', 'Nhẫn, mặt dây đôi; Garnet, Moissanite' ],
		[ 'Vu Lan', 'Quà cho mẹ; ngọc trai' ],
	];

	/** Đá tháng sinh của các loại shop đang bán. */
	const BIRTHSTONES = [
		1  => 'Garnet',
		2  => 'Amethyst',
		6  => 'Ngọc trai',
		11 => 'Citrine, Topaz',
	];

	/**
	 * Shopee's monthly sale on this day.
	 *
	 * @param string $day Y-m-d.
	 * @return string Name, '' = an ordinary day.
	 */
	public static function sale_day( string $day ): string {
		$month = (int) substr( $day, 5, 2 );
		$date  = (int) substr( $day, 8, 2 );
		if ( $month === $date ) {
			return 'Ngày đôi ' . $date . '.' . $month;
		}
		return 15 === $date ? 'Sale giữa tháng 15/' . $month : ( 25 === $date ? 'Sale ngày lương về 25/' . $month : '' );
	}

	/**
	 * Gift days in a range, the nearest first.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return array<int,array{day:string,name:string,fits:string}>
	 */
	public static function occasions( string $from, string $to ): array {
		$out = [];
		for ( $year = (int) $from; $year <= (int) $to; $year++ ) {
			foreach ( self::FIXED as $date => [ $name, $fits ] ) {
				$out[] = [ $year . '-' . $date, $name, $fits ];
			}
			$out[] = [ self::mothers_day( $year ), 'Ngày của Mẹ', 'Ngọc trai, dây chuyền' ];
			foreach ( self::LUNAR[ $year ] ?? [] as $i => $date ) {
				$out[] = [ $year . '-' . $date, self::LUNAR_NAMES[ $i ][0], self::LUNAR_NAMES[ $i ][1] ];
			}
			foreach ( self::BIRTHSTONES as $month => $stone ) {
				$out[] = [ sprintf( '%d-%02d-01', $year, $month ), 'Sinh nhật tháng ' . $month, $stone . ' là đá tháng sinh' ];
			}
		}
		$out = array_filter(
			$out,
			static function ( array $row ) use ( $from, $to ): bool {
				return $row[0] >= $from && $row[0] <= $to;
			}
		);
		sort( $out );
		return array_map(
			static function ( array $row ): array {
				return [
					'day'  => $row[0],
					'name' => $row[1],
					'fits' => $row[2],
				];
			},
			$out
		);
	}

	/**
	 * Sale days of Shopee in a range.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return array<string,string> Y-m-d => name.
	 */
	public static function sales( string $from, string $to ): array {
		$out = [];
		for ( $day = $from, $i = 0; $day <= $to && $i < 1500; $day = AdsMetrics::shift( $day, 1 ), $i++ ) {
			$name = self::sale_day( $day );
			if ( '' !== $name ) {
				$out[ $day ] = $name;
			}
		}
		return $out;
	}

	/** Second Sunday of May. */
	private static function mothers_day( int $year ): string {
		$first = (int) gmdate( 'N', (int) strtotime( $year . '-05-01 12:00:00 UTC' ) );
		return sprintf( '%d-05-%02d', $year, 1 + ( 7 - $first ) + 7 );
	}
}
