<?php
/**
 * Accounts that look like they order only to cancel, and a ready letter to Shopee about them (pure functions). Looks
 * only at cancelled orders of accounts that never took an order from the shop. What it finds stays on the website: it
 * is never given to the AI or an agent.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Reports;

use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class FraudReport {

	const HIGH = 'high';
	const MID  = 'mid';
	const LOW  = 'low';

	const LEVELS = [
		self::HIGH => [ 'Cao', 'bad' ],
		self::MID  => [ 'Vừa', 'warn' ],
		self::LOW  => [ 'Thấp, cần xem thêm', 'muted' ],
	];

	/** Đơn lớn: gấp chừng này lần giá trị đơn thật trung bình của shop. */
	const BIG = 2.0;

	/** Các đơn cách nhau không quá chừng này giây thì coi là đặt dồn một lúc. */
	const BURST_GAP = 1200;

	/** Đặt dồn từ chừng này đơn, của ít nhất 2 tài khoản. */
	const BURST_ORDERS = 3;

	/** Phần chữ của tên tài khoản (bỏ số, dấu) dài từ chừng này mới so. */
	const STEM = 4;

	/**
	 * Look for the signs.
	 *
	 * @param array<int,array{buyer:int,username:string,order_sn:string,total:int,time:int,cod:bool,reason:string}> $rows      Queries::cancel_only().
	 * @param int                                                                                                     $typical   Average kept order, minor units; 0 = unknown.
	 * @param array<string,string>                                                                                    $sale_days Y-m-d => name of the sale.
	 * @return array{accounts:array<int,array<string,mixed>>,bursts:array<int,array<string,mixed>>,clusters:array<int,int[]>,reasons:array<string,int>}
	 */
	public static function find( array $rows, int $typical, array $sale_days = [] ): array {
		$accounts = [];
		foreach ( $rows as $row ) {
			$id                            = $row['buyer'];
			$account                       = $accounts[ $id ] ?? self::account( $row['username'], $row['time'] );
			$account['orders']            += 1;
			$account['revenue']           += $row['total'];
			$account['cod']               += $row['cod'] ? 1 : 0;
			$account['big']               += $typical > 0 && $row['total'] >= self::BIG * $typical ? 1 : 0;
			$account['last']               = $row['time'];
			$account['order_sns'][]        = $row['order_sn'];
			$reason                        = '' !== $row['reason'] ? $row['reason'] : 'không ghi';
			$account['reasons'][ $reason ] = ( $account['reasons'][ $reason ] ?? 0 ) + 1;
			$accounts[ $id ]               = $account;
		}
		$bursts   = self::bursts( $rows, $sale_days );
		$clusters = self::clusters( $accounts );
		$in_burst = [];
		foreach ( $bursts as $burst ) {
			foreach ( $burst['accounts'] as $id ) {
				$in_burst[ $id ] = true;
			}
		}
		$in_cluster = [];
		foreach ( $clusters as $ids ) {
			foreach ( $ids as $id ) {
				$in_cluster[ $id ] = true;
			}
		}
		$reasons = [];
		foreach ( $accounts as $id => $account ) {
			$repeat = $account['orders'] >= Queries::REPEAT_CANCELS;
			if ( $repeat ) {
				$account['signals'][] = 'hủy ' . $account['orders'] . ' đơn, chưa nhận đơn nào';
			}
			if ( isset( $in_burst[ $id ] ) ) {
				$account['signals'][] = 'đặt dồn cùng lúc với tài khoản khác';
			}
			if ( isset( $in_cluster[ $id ] ) ) {
				$account['signals'][] = 'tên gần giống tài khoản khác';
			}
			if ( $account['big'] > 0 ) {
				$account['signals'][] = $account['big'] . ' đơn giá trị lớn (từ ' . Money::number( self::BIG ) . ' lần đơn thật trung bình)';
			}
			$linked = isset( $in_burst[ $id ] ) || isset( $in_cluster[ $id ] );
			if ( $repeat || ( $linked && ( $account['orders'] >= 2 || ( isset( $in_burst[ $id ] ) && isset( $in_cluster[ $id ] ) ) ) ) ) {
				$account['level'] = self::HIGH;
			} elseif ( ( $linked && $account['big'] > 0 ) || ( $account['orders'] >= 2 && $account['big'] >= 2 ) ) {
				$account['level'] = self::MID;
			} elseif ( $account['big'] > 0 && $account['cod'] > 0 ) {
				$account['level'] = self::LOW;
			}
			if ( '' !== $account['level'] && self::LOW !== $account['level'] ) {
				foreach ( $account['reasons'] as $reason => $n ) {
					$reasons[ $reason ] = ( $reasons[ $reason ] ?? 0 ) + $n;
				}
			}
			$accounts[ $id ] = $account;
		}
		$accounts = array_filter(
			$accounts,
			static function ( array $account ): bool {
				return '' !== $account['level'];
			}
		);
		$rank     = [
			self::HIGH => 0,
			self::MID  => 1,
			self::LOW  => 2,
		];
		uasort(
			$accounts,
			static function ( array $a, array $b ) use ( $rank ): int {
				return [ $rank[ $a['level'] ], -$a['revenue'] ] <=> [ $rank[ $b['level'] ], -$b['revenue'] ];
			}
		);
		arsort( $reasons );
		return [
			'accounts' => $accounts,
			'bursts'   => array_values(
				array_filter(
					$bursts,
					static function ( array $burst ) use ( $accounts ): bool {
						return (bool) array_intersect_key( array_flip( $burst['accounts'] ), $accounts );
					}
				)
			),
			'clusters' => $clusters,
			'reasons'  => $reasons,
		];
	}

	/**
	 * A new account, before its orders are counted.
	 *
	 * @return array{username:string,orders:int,revenue:int,cod:int,big:int,first:int,last:int,order_sns:string[],reasons:array<string,int>,signals:string[],level:string}
	 */
	private static function account( string $username, int $first ): array {
		return [
			'username'  => $username,
			'orders'    => 0,
			'revenue'   => 0,
			'cod'       => 0,
			'big'       => 0,
			'first'     => $first,
			'last'      => 0,
			'order_sns' => [],
			'reasons'   => [],
			'signals'   => [],
			'level'     => '',
		];
	}

	/**
	 * Orders placed one right after another by different accounts.
	 *
	 * @param array<int,array{buyer:int,username:string,order_sn:string,total:int,time:int,cod:bool,reason:string}> $rows      Oldest first.
	 * @param array<string,string>                                                                                    $sale_days Y-m-d => name.
	 * @return array<int,array{from:int,to:int,orders:int,revenue:int,accounts:int[],order_sns:string[],sale:string}>
	 */
	public static function bursts( array $rows, array $sale_days = [] ): array {
		$out   = [];
		$group = [];
		$flush = static function () use ( &$group, &$out, $sale_days ): void {
			$accounts = array_values( array_unique( array_column( $group, 'buyer' ) ) );
			if ( count( $group ) >= self::BURST_ORDERS && count( $accounts ) >= 2 ) {
				$out[] = [
					'from'      => $group[0]['time'],
					'to'        => $group[ count( $group ) - 1 ]['time'],
					'orders'    => count( $group ),
					'revenue'   => (int) array_sum( array_column( $group, 'total' ) ),
					'accounts'  => $accounts,
					'order_sns' => array_column( $group, 'order_sn' ),
					'sale'      => $sale_days[ Time::format( $group[0]['time'], 'Y-m-d' ) ] ?? '',
				];
			}
			$group = [];
		};
		foreach ( $rows as $row ) {
			if ( $group && $row['time'] - $group[ count( $group ) - 1 ]['time'] > self::BURST_GAP ) {
				$flush();
			}
			$group[] = $row;
		}
		$flush();
		return $out;
	}

	/**
	 * Accounts whose names differ only in numbers or marks, such as "linhxinh01" and "linh.xinh_02" (Shopee names are ASCII).
	 *
	 * @param array<int,array<string,mixed>> $accounts buyer => account with username.
	 * @return array<int,int[]> Groups of buyer ids, two or more each.
	 */
	public static function clusters( array $accounts ): array {
		$by = [];
		foreach ( $accounts as $id => $account ) {
			$stem = (string) preg_replace( '/[^a-z]/', '', strtolower( (string) $account['username'] ) );
			if ( strlen( $stem ) >= self::STEM ) {
				$by[ $stem ][] = (int) $id;
			}
		}
		return array_values(
			array_filter(
				$by,
				static function ( array $ids ): bool {
					return count( $ids ) >= 2;
				}
			)
		);
	}

	/**
	 * Totals of the accounts worth reporting (high and middle).
	 *
	 * @param array<string,mixed> $found find().
	 * @return array{accounts:int,orders:int,revenue:int,cod:int}
	 */
	public static function totals( array $found ): array {
		$out = [
			'accounts' => 0,
			'orders'   => 0,
			'revenue'  => 0,
			'cod'      => 0,
		];
		foreach ( $found['accounts'] as $account ) {
			if ( self::LOW !== $account['level'] ) {
				++$out['accounts'];
				$out['orders']  += $account['orders'];
				$out['revenue'] += $account['revenue'];
				$out['cod']     += $account['cod'];
			}
		}
		return $out;
	}

	/**
	 * The name to show for an account: the username only to who may see buyers.
	 *
	 * @param array<int,array<string,mixed>> $accounts find()['accounts'].
	 * @return array<int,string> buyer => label.
	 */
	public static function labels( array $accounts, bool $names ): array {
		$out = [];
		$n   = 0;
		foreach ( $accounts as $id => $account ) {
			++$n;
			$out[ $id ] = $names && '' !== (string) $account['username'] ? (string) $account['username'] : 'Tài khoản ' . $n;
		}
		return $out;
	}

	/**
	 * A letter for Shopee's seller support, ready to send.
	 *
	 * @param array<string,mixed> $found   find().
	 * @param array<string,mixed> $shop    shop_name, shop_id.
	 * @param bool                $names   Write usernames (only who may see buyers).
	 * @param int                 $typical Average kept order, minor units.
	 */
	public static function letter( array $found, array $shop, int $from, int $to, bool $names, int $typical ): string {
		$sum = self::totals( $found );
		if ( 0 === $sum['accounts'] ) {
			return '';
		}
		$labels = self::labels( $found['accounts'], $names );
		$name   = '' !== (string) ( $shop['shop_name'] ?? '' ) ? (string) $shop['shop_name'] : 'shop';
		$lines  = [
			'Kính gửi Shopee – Bộ phận Hỗ trợ Người bán,',
			'',
			'Shop ' . $name . ' (Shop ID ' . (int) ( $shop['shop_id'] ?? 0 ) . ') đề nghị Shopee kiểm tra các tài khoản có dấu hiệu đặt đơn rồi hủy để phá shop, từ ' . Time::format( $from, 'd/m/Y' ) . ' đến ' . Time::format( $to, 'd/m/Y' ) . '.',
			'',
			'1. Dấu hiệu',
			'- ' . $sum['accounts'] . ' tài khoản đặt ' . $sum['orders'] . ' đơn, tổng ' . Money::format( $sum['revenue'] ) . ', hủy toàn bộ và chưa từng nhận đơn nào của shop.',
		];
		if ( $sum['cod'] > 0 ) {
			$lines[] = '- ' . $sum['cod'] . '/' . $sum['orders'] . ' đơn chọn thanh toán khi nhận hàng (COD).';
		}
		if ( $typical > 0 && $sum['orders'] > 0 ) {
			$times   = round( $sum['revenue'] / $sum['orders'] / $typical, 1 );
			$lines[] = '- Giá trị trung bình ' . Money::format( (int) round( $sum['revenue'] / $sum['orders'] ) ) . ' mỗi đơn, gấp ' . Money::number( $times, floor( $times ) === $times ? 0 : 1 ) . ' lần đơn thật trung bình của shop (' . Money::format( $typical ) . ').';
		}
		$reasons = array_slice( $found['reasons'], 0, 3, true );
		if ( $reasons ) {
			$parts = [];
			foreach ( $reasons as $reason => $n ) {
				$parts[] = '"' . $reason . '" (' . $n . ' đơn)';
			}
			$lines[] = '- Lý do hủy chủ yếu: ' . implode( ', ', $parts ) . '.';
		}
		foreach ( array_slice( $found['bursts'], 0, 5 ) as $burst ) {
			$lines[] = '- Ngày ' . Time::format( $burst['from'], 'd/m/Y' ) . ( '' !== $burst['sale'] ? ' (' . $burst['sale'] . ')' : '' ) . ': ' . $burst['orders'] . ' đơn của ' . count( $burst['accounts'] ) . ' tài khoản đặt trong ' . max( 1, (int) ceil( ( $burst['to'] - $burst['from'] ) / 60 ) ) . ' phút, từ ' . Time::format( $burst['from'], 'H:i' ) . ' đến ' . Time::format( $burst['to'], 'H:i' ) . '.';
		}
		$similar = 0;
		foreach ( $found['clusters'] as $ids ) {
			$similar += count( array_intersect_key( array_flip( $ids ), $labels ) ) >= 2 ? 1 : 0;
		}
		if ( $similar > 0 ) {
			$lines[] = '- ' . $similar . ' nhóm tài khoản có tên gần giống nhau, chỉ khác số hay dấu, có thể do cùng một người lập.';
		}
		$lines = array_merge(
			$lines,
			[
				'',
				'2. Ảnh hưởng đến shop',
				'- Hàng bị giữ cho các đơn này trong lúc chờ hủy, nhiều lần đúng ngày sale, nên khách thật không mua được.',
				'- Đơn đến từ quảng cáo vẫn được tính vào doanh số quảng cáo, làm ROAS trông cao hơn thật trong khi shop vẫn trả tiền cho lượt bấm.',
				'- Tỷ lệ hủy đơn của shop tăng không do lỗi của shop.',
				'',
				'3. Danh sách tài khoản và mã đơn',
			]
		);
		foreach ( $found['accounts'] as $id => $account ) {
			if ( self::LOW === $account['level'] ) {
				continue;
			}
			$lines[] = '- ' . $labels[ $id ] . ': ' . $account['orders'] . ' đơn, ' . Money::format( $account['revenue'] ) . ', từ ' . Time::format( $account['first'], 'd/m/Y' ) . ' đến ' . Time::format( $account['last'], 'd/m/Y' ) . '. Mã đơn: ' . implode( ', ', $account['order_sns'] );
		}
		return implode(
			"\n",
			array_merge(
				$lines,
				[
					'',
					'4. Đề nghị',
					'- Kiểm tra và hạn chế hoặc khóa các tài khoản trên nếu xác nhận gian lận.',
					'- Kiểm tra lượt bấm quảng cáo từ các tài khoản này và hoàn lại tiền quảng cáo cho lượt bấm, đơn không hợp lệ nếu có.',
					'- Không tính các đơn này vào tỷ lệ hủy và chỉ số vận hành của shop.',
					'',
					'Shop sẵn sàng cung cấp thêm thông tin khi Shopee cần.',
					'Trân trọng,',
					$name,
				]
			)
		);
	}
}
