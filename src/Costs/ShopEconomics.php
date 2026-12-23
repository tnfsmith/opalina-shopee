<?php
/**
 * What is left of every đồng sold before advertising: what Shopee really pays out, minus the cost of the goods and the
 * packing, minus the orders that get cancelled. From it follows the ROAS at which an ad breaks even.
 *
 * All from the shop's own orders of the last months; nothing is assumed. Products differ a lot in how often they are
 * cancelled, so a product with enough orders counts with its own share, one with few orders with a mix of its own and
 * the shop's.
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

	/** Món bị hủy gần hết vẫn coi như giữ được chừng này, để còn chia được. */
	const MIN_KEPT = 0.05;

	/** Bán được dưới chừng này món mà giá đang bán đã lệch quá mức dưới đây thì giá lúc đó không còn nói lên gì. */
	const FEW_UNITS = 10;

	/** 0,2 = lệch 20%. */
	const PRICE_MOVED = 0.2;

	/** Kể tên nhiều nhất chừng này ô giá vốn còn trống. */
	const MAX_CELLS = 3;

	/** @var CostBook */
	private $book;

	/** @var array{orders:int,net:?float,kept:?float,kept_orders:?float,order_value:?int} */
	private $shop;

	/** @var array<int,array{cost:?float,known:float,price:int,sold:int}> item_id => share of the price, known share, average price of a unit, what a unit really sold for. */
	private $items = [];

	/** @var array<int,array{cost:?float,known:float}> item_id => the same by the prices on sale now, of products nobody bought in these days. */
	private $listed = [];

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
	private $cancelled;

	/** @var array<int,array<string,int>> item_id => sums of the ads of this product, see with_ads(). */
	private $ads = [];

	/** @var bool Shopee withheld tax from the payouts of these days, see AdsTax. */
	private $withheld;

	/** @var float VAT on top of every đồng of ads credit, 0.08 = 8%. */
	private $ads_tax = 0.0;

	/** @var array<int,array{cells:array<string,array{name:string,revenue:int}>,unread:array<string,int>}> item_id => what keeps its cost from being known. */
	private $gaps = [];

	/**
	 * @param array{orders:int,cancelled:int,revenue:int,placed_revenue?:int,paid_out:int,settled:int,settled_revenue:int,withheld?:int} $orders Queries::order_economics().
	 * @param array<int,array<string,mixed>>                                                            $sold   Queries::models_sold(): item_id, model_id, sku, item_name, model_name, units, revenue.
	 * @param array<int,array{orders:int,revenue:int}>                                                  $skipped Queries::repeat_cancellers(), already left out of $orders.
	 * @param array<int,array{orders:int,cancelled:int,revenue:int,cancelled_revenue:int}>              $cancelled Queries::cancelled_by_item() of the same orders.
	 * @param array<int,array<string,mixed>>                                                            $offered Queries::models_offered(): item_id, model_id, sku, item_name, model_name, price.
	 */
	public function __construct( CostBook $book, array $orders, array $sold, array $skipped = [], array $cancelled = [], array $offered = [] ) {
		$this->book      = $book;
		$this->cancelled = $cancelled;
		$this->skipped   = [
			'accounts' => count( $skipped ),
			'orders'   => (int) array_sum( array_column( $skipped, 'orders' ) ),
			'revenue'  => (int) array_sum( array_column( $skipped, 'revenue' ) ),
		];
		$this->withheld  = ( $orders['withheld'] ?? 0 ) > 0;
		$valid           = $orders['orders'] - $orders['cancelled'];
		$enough          = $orders['orders'] >= self::MIN_ORDERS;
		$this->shop      = [
			'orders'      => $orders['orders'],
			'net'         => $enough && $orders['settled'] > 0 && $orders['settled_revenue'] > 0 ? min( 1.0, $orders['paid_out'] / $orders['settled_revenue'] ) : null,
			// Shopee tính doanh số quảng cáo trên cả đơn sau đó bị hủy, nên phần giữ lại phải tính theo tiền, không theo số đơn.
			'kept'        => $enough ? ( ( $orders['placed_revenue'] ?? 0 ) > 0 ? min( 1.0, $orders['revenue'] / $orders['placed_revenue'] ) : $valid / $orders['orders'] ) : null,
			'kept_orders' => $enough ? $valid / $orders['orders'] : null,
			'order_value' => $valid > 0 ? (int) round( $orders['revenue'] / $valid ) : null,
		];
		$prices          = [];
		foreach ( $offered as $row ) {
			if ( isset( $row['model_id'] ) ) {
				$prices[ (int) $row['item_id'] . '-' . (int) $row['model_id'] ] = (int) $row['price'];
			}
		}
		$offers = $this->offers( $offered, array_flip( array_column( $sold, 'item_id' ) ) );
		$sums   = [];
		$today  = [];
		$total  = [ 0.0, 0.0, 0.0 ];
		foreach ( $sold as $row ) {
			$units   = (int) $row['units'];
			$revenue = (int) $row['revenue'];
			$parts   = $units > 0 ? $book->parts()->read( (string) $row['sku'], (string) $row['item_name'], (string) $row['model_name'] ) : [];
			$cost    = $parts ? $book->cost( $parts ) : null;
			$id      = (int) $row['item_id'];
			$price   = $prices[ $id . '-' . (int) ( $row['model_id'] ?? -1 ) ] ?? 0;

			$sums[ $id ]     = $sums[ $id ] ?? [ 0.0, 0.0, 0.0, 0 ];
			$sums[ $id ][0] += $revenue;
			$sums[ $id ][3] += $units;
			$total[0]       += $revenue;
			if ( $cost ) {
				$sums[ $id ][1] += $revenue;
				$sums[ $id ][2] += $units * $cost['cost'];
				$total[1]       += $revenue;
				$total[2]       += $units * $cost['cost'];
			} elseif ( $units > 0 ) {
				$this->gap( $id, $parts, $row, $revenue );
			}

			// Cùng số món đó nếu bán hôm nay: đúng phân loại ấy theo giá hôm nay; phân loại không còn trên Shopee thì lấy trung bình các phân loại đang bán.
			$now = [ $revenue, $cost ? $revenue : 0, $cost ? $units * $cost['cost'] : 0 ];
			if ( $price > 0 ) {
				$now = [ $units * $price, $cost ? $units * $price : 0, $now[2] ];
			} elseif ( isset( $offers[ $id ] ) && null !== self::share( $offers[ $id ] )['cost'] ) {
				$now = [ $units * $offers[ $id ][0] / $offers[ $id ][3], $units * $offers[ $id ][1] / $offers[ $id ][3], $units * $offers[ $id ][2] / $offers[ $id ][3] ];
			}
			foreach ( $now as $i => $value ) {
				$today[ $id ][ $i ] = ( $today[ $id ][ $i ] ?? 0.0 ) + $value;
			}
		}
		foreach ( $sums as $id => $sum ) {
			$real  = $sum[3] > 0 ? (int) round( $sum[0] / $sum[3] ) : 0;
			$moved = $sum[3] > 0 && $sum[3] < self::FEW_UNITS && $sum[0] > 0 && abs( $today[ $id ][0] / $sum[0] - 1 ) > self::PRICE_MOVED;

			$this->items[ $id ] = self::share( $moved ? $today[ $id ] : $sum ) + [
				'price' => $moved ? (int) round( $today[ $id ][0] / $sum[3] ) : $real,
				'sold'  => $real,
			];
		}
		$this->all    = self::share( $total );
		$this->listed = array_map( [ self::class, 'share' ], array_diff_key( $offers, $sums ) );
	}

	/**
	 * What the variations on sale now cost and sell for, every one counted once. Products nobody bought in these days have
	 * a cost price by these all the same; they stay out of the shop's average.
	 *
	 * @param array<int,array<string,mixed>> $offered Queries::models_offered().
	 * @param array<int|string,int>          $sold    Its keys are the products that were bought: the gaps of those come from what was sold.
	 * @return array<int,array<int,int>> item_id => prices, prices with a known cost, those costs, how many variations.
	 */
	private function offers( array $offered, array $sold ): array {
		$sums = [];
		foreach ( $offered as $row ) {
			$id    = (int) $row['item_id'];
			$price = (int) $row['price'];
			if ( $price < 1 ) {
				continue;
			}
			$parts       = $this->book->parts()->read( (string) $row['sku'], (string) $row['item_name'], (string) $row['model_name'] );
			$cost        = $parts ? $this->book->cost( $parts ) : null;
			$sum         = $sums[ $id ] ?? [ 0, 0, 0, 0 ];
			$sums[ $id ] = [ $sum[0] + $price, $sum[1] + ( $cost ? $price : 0 ), $sum[2] + ( $cost ? $cost['cost'] : 0 ), $sum[3] + 1 ];
			if ( ! $cost && ! isset( $sold[ $id ] ) ) {
				$this->gap( $id, $parts, $row, 0 );
			}
		}
		return $sums;
	}

	/** Is the cost share of this product taken from the prices on sale now, because nobody bought it in these days? */
	public function by_list_price( int $item_id ): bool {
		return isset( $this->listed[ $item_id ]['cost'] );
	}

	public static function load( Queries $queries, CostBook $book, int $now ): self {
		$to   = $now - self::SKIP_DAYS * DAY_IN_SECONDS;
		$from = $to - self::DAYS * DAY_IN_SECONDS;
		$skip = $queries->repeat_cancellers( $from, $to );
		$self = new self( $book, $queries->order_economics( $from, $to, array_keys( $skip ) ), $queries->models_sold( $from, $to ), $skip, $queries->cancelled_by_item( $from, $to, array_keys( $skip ) ), $queries->models_offered() );

		$self->window = [
			'from' => $from,
			'to'   => $to,
		];
		return $self;
	}

	/**
	 * What the ads of each product sold. An ad also sells other goods of the shop, which keep the shop's share and not
	 * the product's, so the ROAS to break even depends on how much of the sales was the product itself.
	 *
	 * @param array<int,array<string,int>> $sums item_id => orders, gmv, direct_gmv.
	 */
	public function with_ads( array $sums ): self {
		$this->ads = $sums;
		return $this;
	}

	/**
	 * Count the VAT Shopee adds to ads credit, or not.
	 *
	 * @param string $mode One of AdsTax::MODES.
	 * @param string $day  Y-m-d of today: what counts is what the next đồng of ads costs.
	 */
	public function with_ads_tax( string $mode, string $day ): self {
		$this->ads_tax = AdsTax::percent( $mode, $this->withheld, $day ) / 100;
		return $this;
	}

	/** Percent of VAT counted on top of the ads money, 0 = none. */
	public function ads_tax(): int {
		return (int) round( $this->ads_tax * 100 );
	}

	/** Does Shopee withhold tax from the payouts, as it does for household and individual sellers? */
	public function is_withheld(): bool {
		return $this->withheld;
	}

	/**
	 * Remember why the cost of a unit that was sold is not known.
	 *
	 * @param array<string,float> $parts   CostParts::read(), [] = the unit could not be told.
	 * @param array<string,mixed> $row     Row of Queries::models_sold().
	 */
	private function gap( int $id, array $parts, array $row, int $revenue ): void {
		$this->gaps[ $id ] = $this->gaps[ $id ] ?? [
			'cells'  => [],
			'unread' => [],
		];
		if ( ! $parts ) {
			$name = trim( (string) $row['model_name'] );

			$this->gaps[ $id ]['unread'][ $name ] = ( $this->gaps[ $id ]['unread'][ $name ] ?? 0 ) + $revenue;
			return;
		}
		foreach ( $this->book->empty_cells( $parts ) as $key ) {
			$this->gaps[ $id ]['cells'][ $key ] = [
				'name'    => (string) $row['item_name'],
				'revenue' => ( $this->gaps[ $id ]['cells'][ $key ]['revenue'] ?? 0 ) + $revenue,
			];
		}
	}

	/**
	 * Cells of the tab "Giá vốn" that are empty while pieces that need them were sold, the most money first.
	 *
	 * @param int $item_id 0 = every product.
	 * @return array<string,array{name:string,revenue:int,items:int}> Part key => name of a product that needs it, what those pieces sold for
	 *                                                                in minor units, how many products need it.
	 */
	public function empty_cells( int $item_id = 0 ): array {
		$out = [];
		foreach ( $item_id ? array_intersect_key( $this->gaps, [ $item_id => true ] ) : array_diff_key( $this->gaps, $this->listed ) as $gap ) {
			foreach ( $gap['cells'] as $key => $cell ) {
				$out[ $key ] = [
					'name'    => $out[ $key ]['name'] ?? $cell['name'],
					'revenue' => ( $out[ $key ]['revenue'] ?? 0 ) + $cell['revenue'],
					'items'   => ( $out[ $key ]['items'] ?? 0 ) + 1,
				];
			}
		}
		uasort(
			$out,
			static function ( array $a, array $b ): int {
				return $b['revenue'] <=> $a['revenue'];
			}
		);
		return $out;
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
	 * Share of the money ordered that is not cancelled later. A product counts with its own share as far as it has
	 * orders to tell: all of it from MIN_ORDERS on, half and half with the shop's at half as many.
	 *
	 * @param int $item_id 0 = the shop's average.
	 */
	public function kept( int $item_id = 0 ): ?float {
		$shop = $this->shop['kept'];
		$row  = $this->cancelled[ $item_id ] ?? [];
		if ( null === $shop || ! $item_id || ! $row || $row['revenue'] <= 0 ) {
			return $shop;
		}
		$own  = 1 - min( 1, $row['cancelled_revenue'] / $row['revenue'] );
		$sure = min( 1, $row['orders'] / self::MIN_ORDERS );
		return max( self::MIN_KEPT, $sure * $own + ( 1 - $sure ) * $shop );
	}

	/** Share of the sales of this product's ads that was the product itself; few orders count as if all of it was. */
	private function direct( int $item_id ): float {
		$sum = $this->ads[ $item_id ] ?? [];
		if ( ( $sum['gmv'] ?? 0 ) <= 0 ) {
			return 1.0;
		}
		$sure = min( 1, ( $sum['orders'] ?? 0 ) / self::MIN_ORDERS );
		return $sure * max( 0, min( 1, ( $sum['direct_gmv'] ?? 0 ) / $sum['gmv'] ) ) + 1 - $sure;
	}

	/**
	 * What is left of 1 đồng of this product sold through an ad, whatever else the ad sells.
	 *
	 * @param int $item_id 0 = the shop's average.
	 */
	private function own( int $item_id ): ?float {
		$cost = $item_id ? ( $this->items[ $item_id ]['cost'] ?? $this->listed[ $item_id ]['cost'] ?? null ) : $this->all['cost'];
		$kept = $this->kept( $item_id );
		if ( null === $cost || null === $this->shop['net'] || null === $kept || null === $this->packing() ) {
			return null;
		}
		return $kept * ( $this->shop['net'] - $cost - $this->packing() );
	}

	/**
	 * Share of the sales an ad brings that is left before paying for the ad: this product's own, and the shop's average
	 * for the part of the sales that was other goods. The same sum as profit().
	 *
	 * @param int $item_id 0 = the shop's average.
	 */
	public function margin( int $item_id = 0 ): ?float {
		$own = $this->own( $item_id );
		if ( null === $own || ! $item_id || $own <= 0 ) {
			return $own; // Món bán ra đã lỗ thì không lấy lãi của món khác bù vào.
		}
		$direct = $this->direct( $item_id );
		return $direct * $own + ( 1 - $direct ) * ( $this->own( 0 ) ?? $own );
	}

	/**
	 * What is left with goods that cost nothing: the most this product can keep. A ROAS under one divided by this loses
	 * money whatever the cost price is.
	 *
	 * @param int $item_id 0 = the shop's average.
	 */
	public function best_margin( int $item_id = 0 ): ?float {
		$kept = $this->kept( $item_id );
		if ( null === $this->shop['net'] || null === $kept ) {
			return null;
		}
		$left = $this->shop['net'] - (float) $this->packing();
		if ( ! $item_id ) {
			return $kept * $left;
		}
		$direct = $this->direct( $item_id );
		return $direct * $kept * $left + ( 1 - $direct ) * ( $this->own( 0 ) ?? $this->shop['kept'] * $left );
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
		if ( $item_id && ! isset( $this->items[ $item_id ] ) && ! isset( $this->listed[ $item_id ] ) ) {
			return 'sản phẩm chưa bán được đơn nào trong ' . self::DAYS . ' ngày để tính';
		}
		$cells = [];
		foreach ( $this->empty_cells( $item_id ) as $key => $cell ) {
			$cells[] = $this->book->cell_name( (string) $key, $cell['name'] );
		}
		if ( $cells ) {
			$more = count( $cells ) - self::MAX_CELLS;
			return 'còn trống ô giá vốn ' . implode( ', ', array_slice( $cells, 0, self::MAX_CELLS ) ) . ( $more > 0 ? ' và ' . $more . ' ô khác' : '' );
		}
		$names = array_filter( array_map( 'strval', array_keys( $this->gaps[ $item_id ]['unread'] ?? [] ) ) );
		return 'chưa biết giá vốn vì không nhận ra kiểu, loại đá hoặc cỡ từ SKU và tên' . ( $names ? ' của phân loại "' . implode( '", "', array_slice( $names, 0, self::MAX_CELLS ) ) . '"' : '' ) . '; cần đặt SKU trên Shopee, không phải điền thêm giá vốn';
	}

	/** Average price of a unit that the shares of this product go with, 0 = not sold: what it sold for, or see is_repriced(). */
	public function price( int $item_id ): int {
		return $this->items[ $item_id ]['price'] ?? 0;
	}

	/** Average price a unit of this product really sold for, 0 = not sold. */
	public function sold_price( int $item_id ): int {
		return $this->items[ $item_id ]['sold'] ?? 0;
	}

	/**
	 * Only a few units were sold, and those same variations (or, when Shopee no longer has them, the ones on sale) cost
	 * something else now: the numbers go by the price of today, as an ad would sell at that one.
	 */
	public function is_repriced( int $item_id ): bool {
		return $this->price( $item_id ) !== $this->sold_price( $item_id );
	}

	/**
	 * ROAS at which an ad neither earns nor loses, as Shopee counts ROAS: on the ads credit, without the VAT paid for it.
	 *
	 * @param float|null $margin margin() or best_margin().
	 * @return float|null INF = the product loses money even without ads.
	 */
	public function even( ?float $margin ): ?float {
		$even = self::break_even( $margin );
		return null === $even ? null : $even * ( 1 + $this->ads_tax );
	}

	/**
	 * @return float|null The same without the VAT on ads.
	 */
	public static function break_even( ?float $margin ): ?float {
		return null === $margin ? null : ( $margin > 0 ? 1 / $margin : INF );
	}

	/**
	 * What an ad earned after everything, the VAT on ads included, in minor units. Sales of other products count with the shop's average.
	 *
	 * @param array<string,int> $sum     expense, gmv, direct_gmv.
	 * @param int               $item_id Product of the ad, 0 = several.
	 */
	public function profit( array $sum, int $item_id = 0 ): ?int {
		$shop = $this->own( 0 );
		$own  = $item_id ? $this->own( $item_id ) : $shop;
		if ( null === $own ) {
			return null;
		}
		$direct = min( $sum['direct_gmv'] ?? 0, $sum['gmv'] ?? 0 );
		return (int) round( $direct * $own + ( ( $sum['gmv'] ?? 0 ) - $direct ) * ( $shop ?? $own ) - ( $sum['expense'] ?? 0 ) * ( 1 + $this->ads_tax ) );
	}
}
