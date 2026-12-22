<?php
/**
 * What is left of every đồng sold before advertising: what Shopee really pays out, minus the cost of the goods and the
 * packing, minus the orders that get cancelled. From it follows the ROAS at which an ad breaks even.
 *
 * All from the shop's own orders of the last months; nothing is assumed.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Costs;

use Opalina\ShopeeSync\Reports\Queries;

defined( 'ABSPATH' ) || exit;

final class ShopEconomics {

	const DAYS = 90;

	/** Đơn quá mới chưa biết có bị hủy không và Shopee chưa tính xong tiền. */
	const SKIP_DAYS = 14;

	/** Ít đơn hơn thì tỷ lệ chưa đáng tin. */
	const MIN_ORDERS = 10;

	/** Biết giá vốn của chừng này doanh số thì mới nói về lãi. */
	const MIN_KNOWN = 0.5;

	/** ROAS mục tiêu = ROAS hòa vốn × hệ số này. */
	const TARGET = 1.3;

	/** @var CostBook */
	private $book;

	/** @var array{orders:int,net:?float,kept:?float,kept_orders:?float,order_value:?int} */
	private $shop;

	/** @var array<int,array{cost:?float,known:float,price:int}> item_id => share of the price, known share, average price. */
	private $items = [];

	/** @var array{cost:?float,known:float} */
	private $all;

	/** @var array{accounts:int,orders:int,revenue:int} Orders left out of the shares, see Queries::repeat_cancellers(). */
	private $skipped;

	/** @var array{from:int,to:int} Days the shares were taken from; zero when built by hand. */
	private $window = [
		'from' => 0,
		'to'   => 0,
	];

	/** @var array<int,array{orders:int,cancelled:int,revenue:int,cancelled_revenue:int}> Queries::cancelled_by_item() of the same days. */
	private $cancelled = [];

	/**
	 * @param array{orders:int,cancelled:int,revenue:int,placed_revenue?:int,paid_out:int,settled:int,settled_revenue:int} $orders Queries::order_economics().
	 * @param array<int,array<string,mixed>>                                                            $sold   Queries::models_sold(): item_id, sku, item_name, model_name, units, revenue.
	 * @param array<int,array{orders:int,revenue:int}>                                                  $skipped Queries::repeat_cancellers(), already left out of $orders.
	 */
	public function __construct( CostBook $book, array $orders, array $sold, array $skipped = [] ) {
		$this->book    = $book;
		$this->skipped = [
			'accounts' => count( $skipped ),
			'orders'   => (int) array_sum( array_column( $skipped, 'orders' ) ),
			'revenue'  => (int) array_sum( array_column( $skipped, 'revenue' ) ),
		];
		$valid         = $orders['orders'] - $orders['cancelled'];
		$enough        = $orders['orders'] >= self::MIN_ORDERS;
		$this->shop    = [
			'orders'      => $orders['orders'],
			'net'         => $enough && $orders['settled'] > 0 && $orders['settled_revenue'] > 0 ? min( 1.0, $orders['paid_out'] / $orders['settled_revenue'] ) : null,
			// Shopee tính doanh số quảng cáo trên cả đơn sau đó bị hủy, nên phần giữ lại phải tính theo tiền, không theo số đơn.
			'kept'        => $enough ? ( ( $orders['placed_revenue'] ?? 0 ) > 0 ? min( 1.0, $orders['revenue'] / $orders['placed_revenue'] ) : $valid / $orders['orders'] ) : null,
			'kept_orders' => $enough ? $valid / $orders['orders'] : null,
			'order_value' => $valid > 0 ? (int) round( $orders['revenue'] / $valid ) : null,
		];
		$sums          = [];
		$total         = [ 0.0, 0.0, 0.0 ];
		foreach ( $sold as $row ) {
			$units   = (int) $row['units'];
			$revenue = (int) $row['revenue'];
			$cost    = $units > 0 ? $book->cost( $book->parts()->read( (string) $row['sku'], (string) $row['item_name'], (string) $row['model_name'] ) ) : null;
			$id      = (int) $row['item_id'];

			$sums[ $id ]     = $sums[ $id ] ?? [ 0.0, 0.0, 0.0, 0 ];
			$sums[ $id ][0] += $revenue;
			$sums[ $id ][3] += $units;
			$total[0]       += $revenue;
			if ( $cost ) {
				$sums[ $id ][1] += $revenue;
				$sums[ $id ][2] += $units * $cost['cost'];
				$total[1]       += $revenue;
				$total[2]       += $units * $cost['cost'];
			}
		}
		foreach ( $sums as $id => $sum ) {
			$this->items[ $id ] = self::share( $sum ) + [ 'price' => $sum[3] > 0 ? (int) round( $sum[0] / $sum[3] ) : 0 ];
		}
		$this->all = self::share( $total );
	}

	public static function load( Queries $queries, CostBook $book, int $now ): self {
		$to   = $now - self::SKIP_DAYS * DAY_IN_SECONDS;
		$from = $to - self::DAYS * DAY_IN_SECONDS;
		$skip = $queries->repeat_cancellers( $from, $to );
		$self = new self( $book, $queries->order_economics( $from, $to, array_keys( $skip ) ), $queries->models_sold( $from, $to ), $skip );

		$self->window = [
			'from' => $from,
			'to'   => $to,
		];

		$self->cancelled = $queries->cancelled_by_item( $from, $to, array_keys( $skip ) );
		return $self;
	}

	/**
	 * Percent of the money ordered for this product that was cancelled, accounts that only ever cancel left out.
	 *
	 * @return float|null null = under MIN_ORDERS orders, too few to say.
	 */
	public function cancel_percent( int $item_id ): ?float {
		$row = $this->cancelled[ $item_id ] ?? [];
		return ( $row['orders'] ?? 0 ) >= self::MIN_ORDERS && $row['revenue'] > 0 ? round( $row['cancelled_revenue'] * 100 / $row['revenue'], 1 ) : null;
	}

	/**
	 * Days the shares were taken from, so a page can name them.
	 *
	 * @return array{from:int,to:int} Unix times, zero when unknown.
	 */
	public function window(): array {
		return $this->window;
	}

	/**
	 * Orders of accounts that only ever cancel, left out of the cancelled share: they are not buyers an ad lost.
	 *
	 * @return array{accounts:int,orders:int,revenue:int} Revenue in minor units.
	 */
	public function skipped(): array {
		return $this->skipped;
	}

	/**
	 * @param array<int,float|int> $sum Revenue, revenue with a known cost, that cost.
	 * @return array{cost:?float,known:float}
	 */
	private static function share( array $sum ): array {
		$known = $sum[0] > 0 ? $sum[1] / $sum[0] : 0.0;
		return [
			'cost'  => $known >= self::MIN_KNOWN ? $sum[2] / $sum[1] : null,
			'known' => $known,
		];
	}

	/**
	 * @return array{orders:int,net:?float,kept:?float,kept_orders:?float,order_value:?int,cost:?float,known:float,packing:?float} Shares of
	 *         the selling price; order_value in minor units; null = not enough to say.
	 */
	public function shop(): array {
		return $this->shop + $this->all + [ 'packing' => $this->packing() ];
	}

	/** Packing as a share of an order. */
	private function packing(): ?float {
		return $this->shop['order_value'] ? $this->book->packing() / $this->shop['order_value'] : null;
	}

	/**
	 * Share of the sales an ad brings that is left before paying for the ad.
	 *
	 * @param int $item_id 0 = the shop's average.
	 */
	public function margin( int $item_id = 0 ): ?float {
		$cost = $item_id ? ( $this->items[ $item_id ]['cost'] ?? null ) : $this->all['cost'];
		if ( null === $cost || null === $this->shop['net'] || null === $this->shop['kept'] || null === $this->packing() ) {
			return null;
		}
		return $this->shop['kept'] * ( $this->shop['net'] - $cost - $this->packing() );
	}

	/**
	 * What is left with goods that cost nothing: the most any product of the shop can keep. A ROAS under one divided by
	 * this loses money whatever the cost price is.
	 */
	public function best_margin(): ?float {
		if ( null === $this->shop['net'] || null === $this->shop['kept'] ) {
			return null;
		}
		return $this->shop['kept'] * ( $this->shop['net'] - (float) $this->packing() );
	}

	/** Why margin() is null, for the owner; '' = it is not. */
	public function missing( int $item_id = 0 ): string {
		if ( null !== $this->margin( $item_id ) ) {
			return '';
		}
		if ( ! $this->book->is_filled() ) {
			return 'chưa nhập giá vốn';
		}
		if ( null === $this->shop['net'] || null === $this->shop['kept'] ) {
			return 'shop chưa đủ ' . self::MIN_ORDERS . ' đơn trong ' . self::DAYS . ' ngày để tính tỷ lệ thực nhận';
		}
		if ( $item_id && ! isset( $this->items[ $item_id ] ) ) {
			return 'sản phẩm chưa bán được đơn nào để tính';
		}
		return 'chưa biết giá vốn, SKU Shopee chưa khớp với website hoặc ô giá vốn còn trống';
	}

	/** Average price a unit of this product really sold for, 0 = not sold. */
	public function price( int $item_id ): int {
		return $this->items[ $item_id ]['price'] ?? 0;
	}

	/**
	 * @return float|null ROAS at which an ad neither earns nor loses; INF = the product loses money even without ads.
	 */
	public static function break_even( ?float $margin ): ?float {
		return null === $margin ? null : ( $margin > 0 ? 1 / $margin : INF );
	}

	/**
	 * What an ad earned after everything, in minor units. Sales of other products count with the shop's average.
	 *
	 * @param array<string,int> $sum     expense, gmv, direct_gmv.
	 * @param int               $item_id Product of the ad, 0 = several.
	 */
	public function profit( array $sum, int $item_id = 0 ): ?int {
		$shop = $this->margin();
		$own  = $item_id ? $this->margin( $item_id ) : $shop;
		if ( null === $own ) {
			return null;
		}
		$direct = min( $sum['direct_gmv'] ?? 0, $sum['gmv'] ?? 0 );
		return (int) round( $direct * $own + ( ( $sum['gmv'] ?? 0 ) - $direct ) * ( $shop ?? $own ) - ( $sum['expense'] ?? 0 ) );
	}
}
