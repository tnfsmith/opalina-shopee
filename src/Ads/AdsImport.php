<?php
/**
 * Reports downloaded by hand from Kênh Marketing ("Tải dữ liệu"), for the time before the 6 months the API gives. Such a
 * file has one line per campaign with the totals of its whole period, so a file per month gives a history per month.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Catalog\Text;
use Opalina\ShopeeSync\Db\Db;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class AdsImport {

	const MAX_BYTES = 5242880;

	/** Một tệp dài hơn chừng này ngày thì số không xếp được vào tháng nào. */
	const MAX_DAYS = 100;

	/** Tên cột (không dấu, chữ thường) trong báo cáo tiếng Việt và tiếng Anh. */
	const COLUMNS = [
		'name'          => [ 'ten dich vu hien thi', 'ten quang cao', 'ten chien dich', 'ad name', 'ads name' ],
		'item_id'       => [ 'ma san pham', 'id san pham', 'product id', 'item id' ],
		'views'         => [ 'so luot xem', 'luot hien thi', 'so luot hien thi', 'impression', 'impressions' ],
		'clicks'        => [ 'so luot click', 'so luot nhap', 'luot click', 'clicks' ],
		'orders'        => [ 'luot chuyen doi', 'so luot chuyen doi', 'don hang', 'conversions' ],
		'direct_orders' => [ 'luot chuyen doi truc tiep', 'direct conversions' ],
		'units'         => [ 'san pham da ban', 'so san pham da ban', 'items sold' ],
		'direct_units'  => [ 'san pham da ban truc tiep', 'direct items sold' ],
		'gmv'           => [ 'doanh so', 'doanh thu', 'gmv' ],
		'direct_gmv'    => [ 'doanh so truc tiep', 'doanh thu truc tiep', 'direct gmv' ],
		'expense'       => [ 'chi phi', 'chi phi dich vu hien thi', 'expense', 'cost' ],
	];

	const REQUIRED = [ 'name', 'expense', 'gmv' ];

	const MONEY = [ 'gmv', 'direct_gmv', 'expense' ];

	/**
	 * @param string $bytes File as it was uploaded.
	 * @return array{from:string,to:string,rows:array<int,array<string,int|string>>} rows: name, item_id, AdsMetrics::FIELDS.
	 * @throws SyncException When it is not such a report.
	 */
	public static function parse( string $bytes ): array {
		if ( 0 === strpos( $bytes, 'PK' ) ) {
			throw new SyncException( 'Đây là tệp Excel. Mở tệp rồi chọn Lưu dưới dạng CSV UTF-8, sau đó tải lại.' );
		}
		$text = self::utf8( $bytes );
		$sep  = substr_count( $text, "\t" ) > substr_count( $text, ',' ) ? "\t" : ( substr_count( $text, ';' ) > substr_count( $text, ',' ) ? ';' : ',' );
		$head = [];
		$rows = [];
		$from = '';
		$to   = '';
		foreach ( self::lines( $text, $sep ) as $cells ) {
			if ( ! $head ) {
				$found = self::header( $cells );
				if ( ! array_diff( self::REQUIRED, array_keys( $found ) ) ) {
					$head = $found;
					continue;
				}
				$period = self::period( implode( ' ', $cells ) );
				if ( $period ) {
					[ $from, $to ] = $period;
				}
				continue;
			}
			$row = self::row( $cells, $head );
			if ( $row ) {
				$rows[] = $row;
			}
		}
		if ( ! $head ) {
			throw new SyncException( 'Tệp này không có các cột Tên, Doanh số, Chi phí. Cần tệp tải từ Kênh Marketing → Dịch vụ Hiển thị Shopee → Tải dữ liệu.' );
		}
		if ( '' === $from ) {
			throw new SyncException( 'Tệp này không ghi khoảng thời gian ở các dòng đầu. Hãy tải lại từ Kênh Marketing và đừng xóa các dòng đó.' );
		}
		if ( ! $rows ) {
			throw new SyncException( 'Tệp này không có dòng số liệu nào.' );
		}
		if ( $to < $from || strtotime( $to ) - strtotime( $from ) > self::MAX_DAYS * DAY_IN_SECONDS ) {
			throw new SyncException( 'Khoảng thời gian trong tệp dài quá ' . self::MAX_DAYS . ' ngày. Hãy tải từng tháng một, mỗi tháng một tệp.' );
		}
		return [
			'from' => $from,
			'to'   => $to,
			'rows' => $rows,
		];
	}

	/**
	 * Save a report. The same period again replaces the old one.
	 *
	 * @param array{from:string,to:string,rows:array<int,array<string,int|string>>} $report parse().
	 * @param string                                                                $known  First day the API gave numbers for, '' = none.
	 * @return int Lines saved.
	 * @throws SyncException When the plugin already has better numbers for this period, or it overlaps another file.
	 */
	public static function save( int $shop_id, array $report, string $known, int $now ): int {
		global $wpdb;
		if ( '' !== $known && $report['to'] >= $known ) {
			throw new SyncException( 'Từ ' . self::day( $known ) . ' plugin đã có số từng ngày lấy thẳng từ Shopee. Chỉ nhập các kỳ kết thúc trước ngày đó, nếu không sẽ cộng đôi.' );
		}
		$table = Tables::name( 'ads_periods' );
		$clash = $wpdb->get_row( $wpdb->prepare( "SELECT day_from, day_to FROM {$table} WHERE shop_id = %d AND day_from <= %s AND day_to >= %s AND NOT (day_from = %s AND day_to = %s) LIMIT 1", $shop_id, $report['to'], $report['from'], $report['from'], $report['to'] ), ARRAY_A );
		if ( is_array( $clash ) ) {
			throw new SyncException( 'Kỳ này trùng ngày với tệp đã nhập trước đó (' . self::day( $clash['day_from'] ) . ' – ' . self::day( $clash['day_to'] ) . ').' );
		}
		Db::check( $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE shop_id = %d AND day_from = %s AND day_to = %s", $shop_id, $report['from'], $report['to'] ) ) );
		foreach ( $report['rows'] as $i => $row ) {
			Db::upsert(
				$table,
				[
					'shop_id'     => $shop_id,
					'day_from'    => $report['from'],
					'day_to'      => $report['to'],
					'ref'         => md5( $i . '|' . $row['name'] . '|' . $row['item_id'] ),
					'imported_at' => $now,
				] + $row,
				[ 'shop_id', 'day_from', 'day_to', 'ref' ]
			);
		}
		return count( $report['rows'] );
	}

	private static function utf8( string $bytes ): string {
		if ( 0 === strpos( $bytes, "\xFF\xFE" ) ) {
			return (string) mb_convert_encoding( substr( $bytes, 2 ), 'UTF-8', 'UTF-16LE' );
		}
		$text = 0 === strpos( $bytes, "\xEF\xBB\xBF" ) ? substr( $bytes, 3 ) : $bytes;
		if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
			throw new SyncException( 'Tệp không phải CSV UTF-8 nên không đọc được tiếng Việt. Hãy dùng đúng tệp tải từ Kênh Marketing.' );
		}
		return $text;
	}

	/**
	 * @return array<int,string[]>
	 */
	private static function lines( string $text, string $sep ): array {
		$out  = [];
		$file = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- bộ nhớ tạm, để fgetcsv đọc được ô có xuống dòng.
		if ( false === $file ) {
			return $out;
		}
		fwrite( $file, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- bộ nhớ tạm.
		rewind( $file );
		while ( false !== ( $cells = fgetcsv( $file, 0, $sep, '"', '\\' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- cách đọc tệp quen thuộc.
			$out[] = array_map( 'strval', (array) $cells );
		}
		fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- bộ nhớ tạm.
		return $out;
	}

	/**
	 * @param string[] $cells Cells of a line.
	 * @return array<string,int> Field => column.
	 */
	private static function header( array $cells ): array {
		$out = [];
		foreach ( $cells as $i => $cell ) {
			$label = Text::fold( (string) preg_replace( '/\(.*?\)/', ' ', $cell ) );
			foreach ( self::COLUMNS as $field => $names ) {
				if ( ! isset( $out[ $field ] ) && in_array( $label, $names, true ) ) {
					$out[ $field ] = $i;
				}
			}
		}
		return $out;
	}

	/**
	 * @return array{0:string,1:string}|null First and last day, Y-m-d.
	 */
	private static function period( string $line ): ?array {
		if ( ! preg_match_all( '#(\d{1,2})[/-](\d{1,2})[/-](\d{4})|(\d{4})[/-](\d{1,2})[/-](\d{1,2})#', $line, $m, PREG_SET_ORDER ) || count( $m ) < 2 ) {
			return null;
		}
		$out = [];
		foreach ( array_slice( $m, 0, 2 ) as $d ) {
			$year  = (int) ( '' !== $d[3] ? $d[3] : $d[4] );
			$month = (int) ( '' !== $d[3] ? $d[2] : $d[5] );
			$day   = (int) ( '' !== $d[3] ? $d[1] : $d[6] );
			if ( ! checkdate( $month, $day, $year ) ) {
				return null;
			}
			$out[] = sprintf( '%04d-%02d-%02d', $year, $month, $day );
		}
		return [ $out[0], $out[1] ];
	}

	/**
	 * @param string[]          $cells Cells.
	 * @param array<string,int> $head  header().
	 * @return array<string,int|string>|null
	 */
	private static function row( array $cells, array $head ): ?array {
		$name = trim( $cells[ $head['name'] ] ?? '' );
		$item = isset( $head['item_id'] ) ? (int) preg_replace( '/\D/', '', $cells[ $head['item_id'] ] ?? '' ) : 0;
		$out  = [
			'name'    => mb_substr( $name, 0, 255 ),
			'item_id' => $item,
		];
		$sum  = 0;
		foreach ( AdsMetrics::FIELDS as $field ) {
			$value         = isset( $head[ $field ] ) ? self::number( $cells[ $head[ $field ] ] ?? '' ) : 0;
			$out[ $field ] = in_array( $field, self::MONEY, true ) ? (int) round( $value * 100 ) : (int) round( $value );
			$sum          += $out[ $field ];
		}
		return '' === $name || ! $sum ? null : $out;
	}

	/** "1.138.173", "1,138,173.50", "₫1.138.173", "-" → number. */
	public static function number( string $text ): float {
		$text = (string) preg_replace( '/[^\d.,]/u', '', $text );
		if ( preg_match( '/^\d{1,3}(?:([.,])\d{3})+$/D', $text ) ) {
			return (float) preg_replace( '/\D/', '', $text ); // Chỉ có dấu ngăn hàng nghìn.
		}
		$last = max( (int) strrpos( $text, '.' ), (int) strrpos( $text, ',' ) );
		if ( $last > 0 ) {
			$text = preg_replace( '/\D/', '', substr( $text, 0, $last ) ) . '.' . preg_replace( '/\D/', '', substr( $text, $last + 1 ) );
		}
		return (float) $text;
	}

	private static function day( string $day ): string {
		return str_replace( '-', '/', AdsMetrics::api_day( $day ) );
	}
}
