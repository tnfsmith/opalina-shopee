<?php

namespace Opalina\ShopeeSync\Tests\Support;

use Opalina\ShopeeSync\Ads\AdsDiagnosis;
use Opalina\ShopeeSync\Ads\AdsLifecycle;
use Opalina\ShopeeSync\Ads\AdsMetrics;
use Opalina\ShopeeSync\Ads\AdviceGuard;
use Opalina\ShopeeSync\Support\Time;

/**
 * Một shop giả chạy quảng cáo từng ngày: tiêu tiền, ra đơn, đơn bị hủy, người bán chỉnh cài đặt. Hồ sơ dựng như AdsDossier,
 * bằng chính các hàm tính của plugin, để thử cả bộ quy tắc qua hàng nghìn tình huống mà không cần cơ sở dữ liệu.
 */
final class AdsWorld {

	/** @var int */
	public $now;

	/** @var array<int,array<string,mixed>> id => status, budget (đồng), goal (0 = tự động), item, start_at, truth (ROAS thật), type. */
	public $campaigns = [];

	/** @var array<int,array<int,array<string,mixed>>> id => các lần đổi, mới nhất trước. */
	public $changes = [];

	/** @var array<int,array<string,array<string,int>>> id => ngày => số liệu. */
	public $days = [];

	/** @var array<int,array<string,array{placed:int,kept:int}>> item => ngày => đơn. */
	public $orders = [];

	/** @var array<int,array<string,mixed>> item => even, price, stock, high, cancel (0–1), known. */
	public $goods = [];

	/** @var array<string,int|float> Hạn mức chủ shop đặt. */
	public $limits = [];

	public function __construct( string $today ) {
		$this->now = Time::day_range( $today, $today )[0] + 8 * HOUR_IN_SECONDS;
	}

	public function today(): string {
		return Time::format( $this->now, 'Y-m-d' );
	}

	/** Đổi một cài đặt; "field" như bảng lịch sử của plugin. */
	public function set( int $id, string $field, $value ): void {
		$key = [ 'status' => 'status', 'budget' => 'budget', 'roas_target' => 'goal' ][ $field ];
		$old = $this->campaigns[ $id ][ $key ];
		if ( $old === $value ) {
			return;
		}
		$this->campaigns[ $id ][ $key ] = $value;
		array_unshift(
			$this->changes[ $id ],
			[
				'changed_at' => $this->now,
				'field'      => $field,
				'old_value'  => 'budget' === $field ? (string) ( 100 * $old ) : (string) $old,
				'new_value'  => 'budget' === $field ? (string) ( 100 * $value ) : (string) $value,
			]
		);
	}

	public function open( int $id, array $campaign ): void {
		$this->campaigns[ $id ] = $campaign + [ 'status' => 'ongoing', 'budget' => 200000, 'goal' => 6.0, 'item' => 900 + $id, 'start_at' => $this->now, 'truth' => 5.0, 'type' => 'manual' ];
		$this->changes[ $id ]   = [];
		$this->days[ $id ]      = [];
	}

	private static function chance(): float {
		return mt_rand( 0, 1000000 ) / 1000000;
	}

	private static function poisson( float $mean ): int {
		$limit = exp( -min( 50, $mean ) );
		$n     = 0;
		for ( $p = self::chance(); $p > $limit; $p *= self::chance() ) {
			++$n;
		}
		return $n;
	}

	/** Chạy một phần của hôm nay: tiêu tiền, có lượt xem, có đơn. */
	public function run( float $part ): void {
		$day = $this->today();
		foreach ( $this->campaigns as $id => $campaign ) {
			if ( 'scheduled' === $campaign['status'] && $campaign['start_at'] <= $this->now ) {
				$this->set( $id, 'status', 'ongoing' );
				$campaign = $this->campaigns[ $id ];
			}
			$good = &$this->goods[ $campaign['item'] ];
			if ( 'ongoing' !== $campaign['status'] || $good['stock'] < 1 ) {
				unset( $good );
				continue;
			}
			$goal  = $campaign['goal'];
			$used  = $goal > 1.25 * $good['high'] ? 0.05 : ( $goal > 1.4 * $campaign['truth'] ? 0.5 : 0.95 );
			$spent = $campaign['budget'] * $part * $used * ( 0.7 + 0.5 * self::chance() );
			$count = min( $good['stock'], self::poisson( $spent * $campaign['truth'] / $good['price'] ) );
			$own   = self::chance() < 0.8 ? $count : intdiv( $count, 2 );
			$click = (int) round( $spent / 900 );
			$sum   = [
				'views'         => $click * 45,
				'clicks'        => $click,
				'expense'       => (int) round( $spent * 100 ),
				'gmv'           => $count * $good['price'] * 100,
				'direct_gmv'    => $own * $good['price'] * 100,
				'orders'        => $count,
				'direct_orders' => $own,
				'units'         => $count,
				'direct_units'  => $own,
			];
			foreach ( $sum as $field => $value ) {
				$this->days[ $id ][ $day ][ $field ] = ( $this->days[ $id ][ $day ][ $field ] ?? 0 ) + $value;
			}
			$kept = 0;
			for ( $i = 0; $i < $own; $i++ ) {
				$kept += self::chance() >= $good['cancel'] ? 1 : 0;
			}
			if ( $own > 0 ) {
				$row = $this->orders[ $campaign['item'] ][ $day ] ?? [ 'placed' => 0, 'kept' => 0 ];

				$this->orders[ $campaign['item'] ][ $day ] = [ 'placed' => $row['placed'] + $own, 'kept' => $row['kept'] + $kept ];
			}
			$good['stock'] -= $kept;
			unset( $good );
		}
	}

	/** Sang sáng hôm sau. */
	public function sleep(): void {
		$this->run( 0.7 );
		$this->now += DAY_IN_SECONDS;
		$this->run( 0.3 );
	}

	/** @return array<string,int> */
	private function sum( int $id, string $from, string $to ): array {
		$out = array_fill_keys( AdsMetrics::FIELDS, 0 );
		foreach ( $this->days[ $id ] as $day => $row ) {
			if ( $day >= $from && $day <= $to ) {
				foreach ( $row as $field => $value ) {
					$out[ $field ] += $value;
				}
			}
		}
		return $out;
	}

	/** @return array<string,int|float> Như AdsDossier::between(). */
	private function between( int $id, string $from, string $to ): array {
		$sum = $this->sum( $id, $from, $to );
		if ( ! $sum['expense'] && ! $sum['orders'] ) {
			return [];
		}
		$rates = AdsMetrics::rates( $sum );
		$out   = array_filter(
			[
				'spent'             => (int) round( $sum['expense'] / 100 ),
				'sales'             => (int) round( $sum['gmv'] / 100 ),
				'orders'            => $sum['orders'],
				'roas'              => null === $rates['roas'] ? null : round( $rates['roas'], 2 ),
				'roas_same_product' => null === $rates['direct_roas'] ? null : round( $rates['direct_roas'], 2 ),
				'views'             => $sum['views'],
				'clicks'            => $sum['clicks'],
				'ctr'               => null === $rates['ctr'] ? null : round( $rates['ctr'], 2 ),
				'order_rate'        => null === $rates['cr'] ? null : round( $rates['cr'], 2 ),
			],
			static function ( $value ): bool {
				return null !== $value;
			}
		);
		$kept  = AdsMetrics::kept( $sum, $this->orders[ $this->campaigns[ $id ]['item'] ] ?? [], $from, $to );
		if ( $kept !== $sum ) {
			$out['cancelled_orders'] = $sum['orders'] - $kept['orders'];
			$out['cancelled_sales']  = (int) round( ( $sum['gmv'] - $kept['gmv'] ) / 100 );
		}
		return $out;
	}

	/** Hồ sơ của hôm nay, đủ các phần mà kết luận dựa vào. */
	public function dossier(): array {
		$today = $this->today();
		$ago   = static function ( int $days ) use ( $today ): string {
			return AdsMetrics::shift( $today, -$days );
		};
		$limits   = [ 'shopee_budget_min' => AdsDiagnosis::MIN_BUDGET ] + $this->limits;
		$rows     = [];
		$products = [];
		$total    = 0;
		$month    = 0;
		foreach ( $this->goods as $item => $good ) {
			$sold              = array_sum( array_column( array_filter( $this->orders[ $item ] ?? [], static function ( $day ) use ( $ago ): bool {
				return $day >= $ago( 28 );
			}, ARRAY_FILTER_USE_KEY ), 'kept' ) );
			$products[ $item ] = [
				'name'        => 'Món ' . $item,
				'price_min'   => $good['price'],
				'stock'       => $good['stock'],
				'sold_28'     => $sold,
				'shopee_roas' => [ 'low' => round( $good['high'] / 2, 1 ), 'high' => $good['high'] ],
				'campaigns'   => array_keys( array_filter( $this->campaigns, static function ( array $campaign ) use ( $item ): bool {
					return $campaign['item'] === $item;
				} ) ),
			] + self::even( $good );
		}
		foreach ( $this->campaigns as $id => $campaign ) {
			$good  = $this->goods[ $campaign['item'] ];
			$days  = $this->days[ $id ];
			$first = $days ? (string) array_key_first( $days ) : '';
			$row   = [
				'name'        => 'Chiến dịch ' . $id,
				'status'      => $campaign['status'],
				'ad_type'     => $campaign['type'],
				'item_id'     => $campaign['item'],
				'bidding'     => $campaign['goal'] > 0 ? 'gmv_max_roas' : 'gmv_max_auto',
				'budget'      => $campaign['budget'],
				'roas_target' => $campaign['goal'] > 0 ? $campaign['goal'] : null,
				'start_date'  => 'scheduled' === $campaign['status'] && $campaign['start_at'] > $this->now ? Time::format( $campaign['start_at'], 'Y-m-d' ) : null,
				'first_day'   => '' !== $first ? $first : null,
			] + self::even( $good );
			$row   = array_filter(
				$row,
				static function ( $value ): bool {
					return null !== $value;
				}
			);
			if ( in_array( $campaign['status'], AdsDiagnosis::LIVE, true ) ) {
				$row += AdsLifecycle::facts( $this->changes[ $id ], $campaign['status'], min( $campaign['start_at'], $this->now, '' !== $first ? Time::day_range( $first, $first )[0] : PHP_INT_MAX ), $this->now );
			}
			foreach ( [ 'd7' => [ 7, 1 ], 'd28' => [ 28, 1 ], 'closed14' => [ 21, 8 ], 'd90' => [ 90, 1 ], 'all' => [ 5000, 0 ] ] as $name => [ $from, $to ] ) {
				$row[ $name ] = $this->between( $id, $ago( $from ), $ago( $to ) );
			}
			if ( $days && in_array( $campaign['status'], [ 'ongoing', 'paused' ], true ) ) {
				$row['no_orders'] = AdsLifecycle::without_orders( $days, $this->changes[ $id ], $this->orders[ $campaign['item'] ] ?? [], $campaign['status'] );
			}
			$since = (string) ( $row['settings_since'] ?? '' );
			if ( $since > $ago( 90 ) ) {
				$row['since'] = $this->between( $id, $since, $today );
			}
			if ( 'ongoing' === $campaign['status'] && $days ) {
				$row['d7_budget'] = (int) round( AdsLifecycle::budget_between( 100 * $campaign['budget'], $this->changes[ $id ], $ago( 7 ), $ago( 1 ) ) / 100 );
			}
			$rows[ $id ] = array_filter(
				$row,
				static function ( $value ): bool {
					return [] !== $value;
				}
			);
			$total      += 'ongoing' === $campaign['status'] ? $campaign['budget'] : 0;
			$month      += (int) round( $this->sum( $id, substr( $today, 0, 8 ) . '01', $today )['expense'] / 100 );
		}
		$shop              = [
			'kept_share'               => 0.6,
			'break_even_roas_at_least' => 2.5,
			'd90'                      => [ 'spent' => 9000000, 'sales' => 40000000, 'orders' => 130, 'views' => 450000, 'clicks' => 10000, 'ctr' => 2.2, 'order_rate' => 1.3, 'roas' => 4.4 ],
		];
		$shop['benchmark'] = AdsDiagnosis::benchmark( $shop );
		foreach ( $rows as $id => $row ) {
			$rows[ $id ]['check'] = AdsDiagnosis::campaign( $row, $products[ $row['item_id'] ], $shop, $today, $limits );
		}
		$dossier              = [
			'date'      => $today,
			'limits'    => $limits,
			'account'   => [ 'daily_budget_of_all_ads' => $total, 'spent_this_month' => $month ] + ( ! empty( $limits['day_cap'] ) ? [ 'room_per_day' => max( 0, $limits['day_cap'] - $total ) ] : [] ),
			'shop'      => $shop,
			'campaigns' => $rows,
			'products'  => $products,
		];
		$dossier['campaigns'] = AdsDiagnosis::allow( $dossier );
		return $dossier;
	}

	/** @return array<string,float|bool|string> */
	private static function even( array $good ): array {
		if ( $good['even'] <= 0 ) {
			return [ 'loses_without_ads' => true ];
		}
		return $good['known'] ? [ 'break_even_roas' => $good['even'] ] : [ 'break_even_roas_at_least' => $good['even'], 'profit_unknown' => 'chưa nhập giá vốn' ];
	}

	/** Làm đúng theo lời khuyên. Trả về việc đã làm, '' = không làm gì. */
	public function follow( int $id, string $verdict, array $check ): string {
		if ( 'stop' === $verdict ) {
			$this->set( $id, 'status', 'paused' );
			return 'pause';
		}
		if ( 'again' === $verdict ) {
			if ( ! empty( $check['roas_next'] ) ) {
				$this->set( $id, 'roas_target', (float) $check['roas_next'] );
			}
			$this->set( $id, 'status', 'ongoing' );
			return 'resume';
		}
		if ( 'fix' === $verdict && ! empty( $check['roas_next'] ) ) {
			$this->set( $id, 'roas_target', (float) $check['roas_next'] );
			return 'roas';
		}
		if ( 'more' === $verdict && ! empty( $check['budget_next'] ) ) {
			$this->set( $id, 'budget', (int) $check['budget_next'] );
			return 'budget';
		}
		return '';
	}

	/**
	 * Đề xuất ứng với một nhận định, để hỏi AdviceGuard.
	 *
	 * @return array<string,mixed>|null null = nhận định không cần bấm gì.
	 */
	public static function ask( int $id, string $verdict, array $row ): ?array {
		$check = $row['check'];
		$more  = [
			'stop'  => 'ongoing' === $row['status'] ? [ 'action' => AdviceGuard::PAUSE ] : null,
			'again' => [ 'action' => AdviceGuard::RESUME ],
			'more'  => [ 'action' => AdviceGuard::BUDGET, 'budget' => $check['budget_next'] ?? 0 ],
			'fix'   => ! empty( $check['roas_next'] ) ? [ 'action' => AdviceGuard::ROAS, 'roas' => $check['roas_next'] ] : null,
		][ $verdict ] ?? null;
		return $more ? $more + [ 'campaign_id' => $id ] : null;
	}
}
