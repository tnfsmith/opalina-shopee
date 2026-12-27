<?php
/**
 * Everything known about the shop's ads in one structure: what was spent and earned, per campaign, product, month and
 * hour, what a sale really leaves, promotions, gift days, what Shopee suggests, and how earlier advice turned out.
 *
 * The plugin's own AI and an outside agent read exactly this, and every reason they give has to point at a number in
 * here (at()), so a made-up number is noticed. No buyer, no order number, nothing personal.
 *
 * Amounts are whole đồng.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Catalog\Text;
use Opalina\ShopeeSync\Costs\CostBook;
use Opalina\ShopeeSync\Costs\CostParts;
use Opalina\ShopeeSync\Costs\ShopEconomics;
use Opalina\ShopeeSync\Reports\FraudReport;
use Opalina\ShopeeSync\Reports\Queries;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AdsDossier {

	/** Các phần, theo thứ tự trong hồ sơ. */
	const SECTIONS = [ 'date', 'coverage', 'limits', 'account', 'flagships', 'shop', 'shopee_rules', 'lines', 'campaigns', 'products', 'months', 'weekdays', 'hours', 'sale_days', 'events', 'advice' ];

	/** Kỳ số liệu: tên => [ số ngày trước hôm nay của ngày đầu, của ngày cuối ]. */
	const WINDOWS = [
		'd7'       => [ 7, 1 ],
		'd28'      => [ 28, 1 ],
		'closed14' => [ AdsDiagnosis::CLOSED_FROM, AdsDiagnosis::CLOSED_TO ],
		'd90'      => [ 90, 1 ],
	];

	const MAX_PRODUCTS = 60;

	/** Loại đá trong khóa giá vốn => dòng hàng của Opalina. */
	const LINES = [
		'ngoc trai'  => 'Ngọc trai biển',
		'moissanite' => 'Moissanite',
		'garnet'     => 'Đá quý thiên nhiên',
		'amethyst'   => 'Đá quý thiên nhiên',
		'citrine'    => 'Đá quý thiên nhiên',
		'topaz'      => 'Đá quý thiên nhiên',
	];

	const WEEKDAYS = [ '', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy', 'Chủ nhật' ];

	/** @var int */
	private $shop_id;

	/** @var AdsRepository */
	private $ads;

	/** @var Queries */
	private $queries;

	/** @var CostBook */
	private $book;

	/** @var ShopEconomics */
	private $economics;

	/** @var Settings */
	private $settings;

	/** @var int */
	private $now;

	/** @var string Y-m-d at the shop. */
	private $today;

	/** @var array<string,mixed> AdsSync::STATE. */
	private $state;

	/** @var array<string,mixed> AdsExtras::STATE. */
	private $extras;

	/** @var array<string,array{orders:int,gross:int}>|null Orders of the whole shop per day. */
	private $shop_days = null;

	/** @var array<int,array<string,array{placed:int,kept:int}>>|null Queries::order_days() since the first day with ads. */
	private $item_days = null;

	/**
	 * @param array<string,mixed> $state  AdsSync::STATE.
	 * @param array<string,mixed> $extras AdsExtras::STATE.
	 */
	public function __construct( int $shop_id, Queries $queries, CostBook $book, Settings $settings, array $state, array $extras, ?int $now = null ) {
		$this->shop_id   = $shop_id;
		$this->ads       = new AdsRepository();
		$this->queries   = $queries;
		$this->book      = $book;
		$this->settings  = $settings;
		$this->state     = $state;
		$this->extras    = $extras;
		$this->now       = $now ?? time();
		$this->today     = Time::format( $this->now, 'Y-m-d' );
		$this->economics = ShopEconomics::load( $queries, $book, $this->now )->with_ads( AdsReview::by_item( $this->ads, $shop_id, $this->now ) )->with_ads_tax( (string) $settings->get( 'ads_tax' ), $this->today );
	}

	private function ago( int $days ): string {
		return AdsMetrics::shift( $this->today, -$days );
	}

	private static function weekday( string $day ): int {
		return (int) gmdate( 'N', (int) strtotime( $day . ' 12:00:00 UTC' ) );
	}

	/** What the products of the shop earn, as this dossier counts it. */
	public function economics(): ShopEconomics {
		return $this->economics;
	}

	/**
	 * What a conclusion about each campaign is drawn from: the part the pages need.
	 *
	 * @return array<string,mixed> date, coverage, limits, account, flagships, shop, shopee_rules, campaigns and products.
	 */
	public function core(): array {
		return $this->collect()[0];
	}

	/**
	 * @return array<string,mixed> SECTIONS.
	 */
	public function build(): array {
		[ $core, $campaigns, $goods, $promos ] = $this->collect();
		$rest                                  = [
			'lines'     => $this->lines( $core['products'] ),
			'months'    => $this->months(),
			'weekdays'  => $this->weekdays(),
			'hours'     => $this->hours(),
			'sale_days' => $this->sale_days(),
			'events'    => $this->events( $promos, $goods, $campaigns ),
			'advice'    => ( new AdviceRepository() )->digest( $this->shop_id, $this->ads, $this->now ),
		];
		return array_replace( array_flip( self::SECTIONS ), $core, $rest );
	}

	/**
	 * @return array{0:array<string,mixed>,1:array<int,array<string,mixed>>,2:array<int,array<string,mixed>>,3:array<int,array<string,mixed>>}
	 *         core(), and the campaigns, products and promotions as they are kept.
	 */
	private function collect(): array {
		$cover     = $this->ads->coverage( $this->shop_id );
		$campaigns = $this->ads->campaigns( $this->shop_id );
		$sums      = [];
		foreach ( self::WINDOWS as $name => [ $from, $to ] ) {
			$sums[ $name ] = $this->ads->totals( $this->shop_id, $this->ago( $from ), $this->ago( $to ) );
		}
		$sums['all'] = $this->ads->totals( $this->shop_id, $this->first(), $this->today );
		$promos      = AdsPromos::between( $this->shop_id, $this->now - 180 * DAY_IN_SECONDS, $this->now + 45 * DAY_IN_SECONDS );
		$focus       = AdsFocus::ids( $this->shop_id );
		$goods       = $this->ads->goods( $this->shop_id, array_merge( array_map( [ AdsReview::class, 'item' ], array_values( $campaigns ) ), $focus ) );
		$products    = $this->products( $goods, $campaigns, $sums, $promos );
		$rows        = $this->campaigns( $campaigns, $sums, $promos, $goods );
		$limits      = $this->limits();
		$shop        = $this->shop( $sums );

		$shop['benchmark'] = AdsDiagnosis::benchmark( $shop );
		foreach ( $rows as $id => $row ) {
			$rows[ $id ]['check'] = AdsDiagnosis::campaign( $row, $products[ $row['item_id'] ?? 0 ] ?? [], $shop, $this->today, $limits );
		}
		foreach ( $products as $id => $product ) {
			$products[ $id ]['plan'] = AdsDiagnosis::plan( $product, $rows, $shop, $limits );
		}
		$core = [
			'date'      => $this->today,
			'coverage'  => [
				'from'      => $this->first(),
				'to'        => '' !== $cover['to'] ? $cover['to'] : $this->today,
				'closed_to' => $this->ago( AdsDiagnosis::CLOSED_TO ),
			],
			'limits'    => $limits,
			'account'   => $this->account( $sums['d7'][ AdsRepository::SHOP ] ?? [], $campaigns ),
			'flagships' => $this->flagships( $focus, $goods ),
			'shop'      => $shop,
			'campaigns' => $rows,
			'products'  => $products,
		];

		$core['campaigns']    = AdsDiagnosis::allow( $core );
		$core['shopee_rules'] = AdsPolicy::section( $core );
		return [ $core, $campaigns, $goods, $promos ];
	}

	/** First day with numbers of the API. */
	private function first(): string {
		$from = $this->ads->coverage( $this->shop_id )['from'];
		return '' !== $from ? $from : $this->today;
	}

	/* ---------- Các phần ---------- */

	/**
	 * @return array<string,mixed>
	 */
	private function limits(): array {
		$out = [
			'max_change_percent' => AdviceGuard::MAX_CHANGE,
			'learning_days'      => AdsDiagnosis::LEARNING_DAYS,
			'shopee_budget_min'  => AdsDiagnosis::MIN_BUDGET,
		];
		foreach ( AdviceGuard::limits( $this->settings ) as $name => $value ) {
			if ( $value > 0 ) {
				$out[ $name ] = $value;
			}
		}
		return $out;
	}

	/**
	 * @param array<string,int>              $week      Sums of the last 7 days.
	 * @param array<int,array<string,mixed>> $campaigns Campaigns.
	 * @return array<string,mixed>
	 */
	private function account( array $week, array $campaigns ): array {
		$daily   = ( $week['expense'] ?? 0 ) / 7;
		$balance = (int) ( $this->state['balance'] ?? 0 );
		$budget  = 0;
		foreach ( $campaigns as $campaign ) {
			$budget += 'ongoing' === $campaign['status'] ? (int) $campaign['budget'] : 0;
		}
		$month = $this->ads->totals( $this->shop_id, substr( $this->today, 0, 8 ) . '01', $this->today );
		$cap   = AdviceGuard::limits( $this->settings )['day_cap'];
		return [
			'balance'                 => self::dong( $balance ),
			'days_left'               => $daily > 0 ? (int) floor( $balance / $daily ) : null,
			'auto_top_up'             => ! empty( $this->state['auto_top_up'] ),
			'auto_raise_on_sale_days' => ! empty( $this->state['campaign_surge'] ),
			'shop_wide_gmv_max'       => ! empty( $this->state['gmv_max'] ),
			'spent_this_month'        => self::dong( $month[ AdsRepository::SHOP ]['expense'] ?? 0 ),
			'daily_budget_of_all_ads' => self::dong( $budget ),
		] + ( $cap > 0 ? [ 'room_per_day' => max( 0, $cap - self::dong( $budget ) ) ] : [] );
	}

	/**
	 * The products the owner chose to push.
	 *
	 * @param int[]                          $ids   AdsFocus::ids().
	 * @param array<int,array<string,mixed>> $goods AdsRepository::goods().
	 * @return array<int,array{item_id:int,name:string}>
	 */
	private function flagships( array $ids, array $goods ): array {
		$out = [];
		foreach ( $ids as $id ) {
			if ( isset( $goods[ $id ] ) ) {
				$out[] = [
					'item_id' => $id,
					'name'    => (string) $goods[ $id ]['item_name'],
				];
			}
		}
		return $out;
	}

	/**
	 * @param array<string,array<int,array<string,int>>> $sums Window => campaign_id => sums.
	 * @return array<string,mixed>
	 */
	private function shop( array $sums ): array {
		$facts   = $this->economics->shop();
		$margin  = $this->economics->margin();
		$best    = $this->economics->best_margin();
		$days    = $this->shop_days();
		$out     = self::known(
			[
				'paid_out_share'           => self::round( $facts['net'], 3 ),
				'kept_share'               => self::round( $facts['kept'], 3 ),
				'kept_share_by_orders'     => self::round( $facts['kept_orders'], 3 ),
				'break_even_roas_at_least' => $this->even( $best ),
				'goods_share'              => self::round( $facts['cost'], 3 ),
				'packing_share'            => self::round( $facts['packing'], 3 ),
				'margin'                   => self::round( $margin, 3 ),
				'break_even_roas'          => $this->even( $margin ),
				'target_roas'              => $this->even( $margin, ShopEconomics::TARGET ),
				'ads_tax_percent'          => $this->economics->ads_tax() > 0 ? $this->economics->ads_tax() : null,
				'order_value'              => null === $facts['order_value'] ? null : self::dong( $facts['order_value'] ),
				'profit_unknown'           => '' !== $this->economics->missing() ? $this->economics->missing() : null,
			]
		);
		$cancels = [];
		foreach ( $this->queries->cancellations( $this->now - 90 * DAY_IN_SECONDS, $this->now ) as $row ) {
			$cancels[] = [
				'by'      => '' !== $row['by'] ? $row['by'] : 'unknown',
				'reason'  => mb_substr( Queries::cancel_reason_label( $row['reason'] ), 0, 120 ),
				'orders'  => $row['orders'],
				'revenue' => self::dong( $row['revenue'] ),
			];
		}
		if ( $cancels ) {
			$out['cancellations_90d'] = $cancels;
		}
		$from  = $this->now - ( ShopEconomics::DAYS + ShopEconomics::SKIP_DAYS ) * DAY_IN_SECONDS;
		$found = FraudReport::find( $this->queries->cancel_only( $from, $this->now ), $this->queries->kept_order_value( $from, $this->now ), AdsCalendar::sales( Time::format( $from, 'Y-m-d' ), $this->today ) );
		$fake  = FraudReport::totals( $found );
		if ( $fake['orders'] > 0 ) {
			// Chỉ có tổng: tên tài khoản và mã đơn không bao giờ đến AI.
			$out['suspected_fake_orders'] = [
				'from'     => Time::format( $from, 'Y-m-d' ),
				'accounts' => $fake['accounts'],
				'orders'   => $fake['orders'],
				'revenue'  => self::dong( $fake['revenue'] ),
				'cod'      => $fake['cod'],
				'bursts'   => count( $found['bursts'] ),
			];
		}
		$skip = $this->economics->skipped();
		if ( $skip['orders'] > 0 ) {
			$out['repeat_cancellers'] = [
				'accounts' => $skip['accounts'],
				'orders'   => $skip['orders'],
				'revenue'  => self::dong( $skip['revenue'] ),
			];
		}
		foreach ( $sums as $name => $rows ) {
			$out[ $name ] = $this->numbers( $rows[ AdsRepository::SHOP ] ?? [], 0 );
		}
		foreach ( self::WINDOWS as $name => [ $from, $to ] ) {
			$orders = 0;
			$gross  = 0;
			for ( $ago = $from; $ago >= $to; $ago-- ) {
				$day     = $days[ $this->ago( $ago ) ] ?? null;
				$orders += $day['orders'] ?? 0;
				$gross  += $day['gross'] ?? 0;
			}
			$out[ $name ]['shop_orders']  = $orders;
			$out[ $name ]['shop_revenue'] = self::dong( $gross );
		}
		return $out;
	}

	/**
	 * Orders of one product per day since the first day with ads, cancelled ones told apart.
	 *
	 * @return array<string,array{placed:int,kept:int}> Y-m-d => orders.
	 */
	private function item_days( int $item_id ): array {
		if ( null === $this->item_days ) {
			$this->item_days = $this->queries->order_days( Time::day_range( $this->first(), $this->first() )[0], $this->now );
		}
		return $this->item_days[ $item_id ] ?? [];
	}

	/**
	 * Numbers of one product in a window. When everything ordered of it was cancelled, "cancelled_orders" and
	 * "cancelled_sales" say how much of what Shopee shows that was, and the profit goes without it.
	 *
	 * @param array<string,int> $sum  AdsMetrics::FIELDS.
	 * @param string            $name Key of WINDOWS, or "all".
	 * @return array<string,int|float>
	 */
	private function window( array $sum, int $item_id, string $name ): array {
		$from = isset( self::WINDOWS[ $name ] ) ? $this->ago( self::WINDOWS[ $name ][0] ) : $this->first();
		$to   = isset( self::WINDOWS[ $name ] ) ? $this->ago( self::WINDOWS[ $name ][1] ) : $this->today;
		return $this->between( $sum, $item_id, $from, $to );
	}

	/**
	 * The same for any stretch of days.
	 *
	 * @param array<string,int> $sum AdsMetrics::FIELDS.
	 * @return array<string,int|float>
	 */
	private function between( array $sum, int $item_id, string $from, string $to ): array {
		$out  = $this->numbers( $sum, $item_id );
		$kept = $item_id ? AdsMetrics::kept( $sum, $this->item_days( $item_id ), $from, $to ) : $sum;
		if ( $kept === $sum ) {
			return $out;
		}
		$out['cancelled_orders'] = $sum['orders'] - $kept['orders'];
		$out['cancelled_sales']  = self::dong( $sum['gmv'] - $kept['gmv'] );
		if ( isset( $out['profit'] ) ) {
			$out['profit'] = self::dong( (int) $this->economics->profit( $kept, $item_id ) );
		}
		return $out;
	}

	/**
	 * Orders of the whole shop per day, 24 months back.
	 *
	 * @return array<string,array{orders:int,gross:int}> Y-m-d => sums.
	 */
	private function shop_days(): array {
		if ( null === $this->shop_days ) {
			$this->shop_days = [];
			foreach ( $this->queries->daily( $this->now - 730 * DAY_IN_SECONDS, $this->now ) as $row ) {
				$this->shop_days[ $row['date'] ] = [
					'orders' => $row['orders'],
					'gross'  => $row['gross'],
				];
			}
		}
		return $this->shop_days;
	}

	/**
	 * @param array<int,array<string,mixed>>             $campaigns Campaigns.
	 * @param array<string,array<int,array<string,int>>> $sums      Window => campaign_id => sums.
	 * @param array<int,array<string,mixed>>             $promos    AdsPromos::between().
	 * @param array<int,array<string,mixed>>             $goods     AdsRepository::goods().
	 * @return array<int,array<string,mixed>>
	 */
	private function campaigns( array $campaigns, array $sums, array $promos, array $goods ): array {
		$started = $this->ads->first_days( $this->shop_id );
		$out     = [];
		foreach ( $campaigns as $id => $row ) {
			$runs = in_array( $row['status'], [ 'ongoing', 'paused', 'scheduled' ], true );
			if ( ! $runs && empty( $sums['all'][ $id ]['expense'] ) ) {
				continue;
			}
			$item    = AdsReview::item( $row );
			$margin  = $this->economics->margin( $item );
			$missing = $this->economics->missing( $item );
			$auto    = null === $row['roas_target'] ? 'gmv_max_auto' : 'gmv_max_roas';
			$edits   = $this->ads->changes( $this->shop_id, $id, AdsLifecycle::CHANGES );
			$entry   = self::known(
				[
					'name'                     => (string) $row['name'],
					'status'                   => (string) $row['status'],
					'ad_type'                  => (string) $row['ad_type'],
					'item_id'                  => $item ? $item : null,
					'items'                    => $item ? null : (string) $row['items'],
					'product'                  => $goods[ $item ]['item_name'] ?? null,
					'bidding'                  => 'auto' === $row['bidding'] ? $auto : (string) $row['bidding'],
					'placement'                => (string) $row['placement'],
					'budget'                   => null === $row['budget'] ? null : self::dong( $row['budget'] ),
					'roas_target'              => null === $row['roas_target'] ? null : (float) $row['roas_target'],
					'start_date'               => 'scheduled' === $row['status'] && (int) $row['start_at'] > $this->now ? Time::format( (int) $row['start_at'], 'Y-m-d' ) : null,
					'first_day'                => $started[ $id ] ?? null,
					'break_even_roas'          => $this->even( $margin ),
					'target_roas'              => $this->even( $margin, ShopEconomics::TARGET ),
					// Chưa có giá vốn: mức thấp nhất có thể của chính món này, theo tỷ lệ hủy của nó.
					'break_even_roas_at_least' => null === $margin ? $this->even( $this->economics->best_margin( $item ) ) : null,
					'profit_unknown'           => '' !== $missing ? $missing : null,
					'cost_by_list_price'       => null !== $margin && $this->economics->by_list_price( $item ) ? true : null,
					'price_sold'               => null !== $margin && $this->economics->is_repriced( $item ) ? self::dong( $this->economics->sold_price( $item ) ) : null,
					'price_now'                => null !== $margin && $this->economics->is_repriced( $item ) ? self::dong( $this->economics->price( $item ) ) : null,
					'loses_without_ads'        => null !== $margin && $margin <= 0 ? true : null,
				]
			);
			if ( $runs ) {
				$entry += AdsLifecycle::facts( $edits, (string) $row['status'], $this->started( $row, (string) ( $started[ $id ] ?? '' ) ), $this->now );
			}
			foreach ( $sums as $name => $rows ) {
				if ( ! empty( $rows[ $id ] ) ) {
					$entry[ $name ] = $this->window( $rows[ $id ], $item, (string) $name );
				}
			}
			if ( isset( $started[ $id ] ) ) {
				$days = $this->ads->days( $this->shop_id, $id, (string) $started[ $id ], $this->today );
				$life = AdsLifecycle::read( $days, $edits );
				foreach ( [ 'lifetime', 'weeks', 'phases' ] as $part ) {
					if ( $life[ $part ] ) {
						$entry[ $part ] = $life[ $part ];
					}
				}
				if ( in_array( $row['status'], [ 'ongoing', 'paused' ], true ) ) {
					$entry['no_orders'] = AdsLifecycle::without_orders( $days, $edits, $item ? $this->item_days( $item ) : [], (string) $row['status'] );
				}
				$since = (string) ( $entry['settings_since'] ?? '' );
				$sum   = [];
				foreach ( $since > $this->ago( self::WINDOWS['d90'][0] ) ? $days : [] as $day => $numbers ) {
					if ( (string) $day >= $since ) {
						self::add( $sum, 'since', $numbers );
					}
				}
				if ( ! empty( $sum['since']['expense'] ) ) {
					$entry['since'] = $this->between( $sum['since'], $item, $since, $this->today );
				}
				if ( 'ongoing' === $row['status'] ) {
					$allowed = AdsLifecycle::budget_between( (int) $row['budget'], $edits, $this->ago( 7 ), $this->ago( 1 ) );
					if ( $allowed > 0 ) {
						$entry['d7_budget'] = self::dong( $allowed );
					}
				}
			}
			$changes = self::changes( $edits );
			if ( $changes ) {
				$entry['changes'] = $changes;
			}
			$in = $item ? $this->promo_names( $promos, $item ) : [];
			if ( $in ) {
				$entry['promotions'] = $in;
			}
			$out[ $id ] = $entry;
		}
		return $out;
	}

	/**
	 * A value of the change history: đồng, a ROAS as a number, else the words as they are.
	 *
	 * @param mixed $value Value.
	 * @return int|float|string
	 */
	private static function setting( string $field, $value ) {
		if ( 'budget' === $field ) {
			return self::dong( $value );
		}
		return 'roas_target' === $field && is_numeric( $value ) ? (float) $value : (string) $value;
	}

	/**
	 * When a campaign first ran. Shopee may say that one without an end starts today: the first day with numbers knows better.
	 *
	 * @param array<string,mixed> $campaign Campaign.
	 * @param string              $first    First day with numbers, '' = none.
	 */
	private function started( array $campaign, string $first ): int {
		return (int) min( array_filter( [ (int) $campaign['start_at'], '' !== $first ? Time::day_range( $first, $first )[0] : 0, $this->now ] ) );
	}

	/**
	 * @param array<int,array<string,mixed>> $edits AdsRepository::changes().
	 * @return array<int,array<string,mixed>> The last ones.
	 */
	private static function changes( array $edits ): array {
		$out = [];
		foreach ( array_slice( $edits, 0, 8 ) as $change ) {
			$out[] = [
				'day'  => Time::format( (int) $change['changed_at'], 'Y-m-d' ),
				'what' => (string) $change['field'],
				'old'  => self::setting( (string) $change['field'], $change['old_value'] ),
				'new'  => self::setting( (string) $change['field'], $change['new_value'] ),
			];
		}
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>>             $goods     AdsRepository::goods().
	 * @param array<int,array<string,mixed>>             $campaigns Campaigns.
	 * @param array<string,array<int,array<string,int>>> $sums      Window => campaign_id => sums.
	 * @param array<int,array<string,mixed>>             $promos    AdsPromos::between().
	 * @return array<int,array<string,mixed>>
	 */
	private function products( array $goods, array $campaigns, array $sums, array $promos ): array {
		$ids = [];
		$own = [
			'd28' => [],
			'd90' => [],
			'all' => [],
		];
		foreach ( $campaigns as $id => $campaign ) {
			$item = AdsReview::item( $campaign );
			if ( ! $item ) {
				continue;
			}
			if ( AdsRepository::GONE !== $campaign['status'] ) {
				$ids[ $item ][] = $id;
			}
			foreach ( array_keys( $own ) as $name ) {
				if ( isset( $sums[ $name ][ $id ] ) ) {
					self::add( $own[ $name ], (string) $item, $sums[ $name ][ $id ] );
				}
			}
		}
		$older  = $this->ads->period_items( $this->shop_id );
		$focus  = array_flip( AdsFocus::ids( $this->shop_id ) );
		$chosen = [];
		foreach ( array_keys( $goods ) as $id ) {
			if ( count( $chosen ) < self::MAX_PRODUCTS || ! empty( $ids[ $id ] ) || isset( $focus[ $id ] ) ) {
				$chosen[] = (int) $id;
			}
		}
		$pages   = $this->ads->listings( $this->shop_id, $chosen );
		$context = [
			'order_rate' => AdsMetrics::rates( $sums['d90'][ AdsRepository::SHOP ] ?? [] )['cr'],
		];
		$sold28  = $this->queries->sales_by_item( $this->now - 28 * DAY_IN_SECONDS, $this->now );
		$sold90  = $this->queries->sales_by_item( $this->now - 90 * DAY_IN_SECONDS, $this->now );
		$sold365 = $this->queries->sales_by_item( $this->now - 365 * DAY_IN_SECONDS, $this->now );
		$options = $this->options();
		$tags    = is_array( $this->extras['tags'] ?? null ) ? $this->extras['tags'] : [];
		$hints   = is_array( $this->extras['hints'] ?? null ) ? $this->extras['hints'] : [];
		$words   = is_array( $this->extras['words'] ?? null ) ? $this->extras['words'] : [];
		$spans   = [
			'ads_28'  => 'd28',
			'ads_90'  => 'd90',
			'ads_all' => 'all',
		];
		$out     = [];
		foreach ( $goods as $id => $row ) {
			if ( count( $out ) >= self::MAX_PRODUCTS && empty( $ids[ $id ] ) && ! isset( $focus[ $id ] ) ) {
				continue;
			}
			$margin  = $this->economics->margin( $id );
			$missing = $this->economics->missing( $id );
			$kinds   = $this->kinds( (string) $row['item_sku'], (string) $row['item_name'], $options[ $id ] ?? [] );
			$entry   = self::known(
				[
					'name'                     => (string) $row['item_name'],
					'flagship'                 => isset( $focus[ $id ] ) ? true : null,
					'on_sale'                  => 'NORMAL' === $row['item_status'] ? null : false,
					'listing_state'            => 'NORMAL' === $row['item_status'] ? null : mb_strtolower( Queries::ITEM_STATUSES[ $row['item_status'] ] ?? 'không bán' ),
					'line'                     => implode( ', ', $kinds['lines'] ),
					'kind'                     => $kinds['group'],
					'price_min'                => null === $row['price_min'] ? null : self::dong( $row['price_min'] ),
					'price_max'                => null === $row['price_max'] ? null : self::dong( $row['price_max'] ),
					'price_sold'               => $this->economics->sold_price( $id ) > 0 ? self::dong( $this->economics->sold_price( $id ) ) : null,
					'price_now'                => $this->economics->is_repriced( $id ) ? self::dong( $this->economics->price( $id ) ) : null,
					'days_on_shopee'           => empty( $row['create_time'] ) ? null : max( 0, intdiv( $this->now - (int) $row['create_time'], DAY_IN_SECONDS ) ),
					'stock'                    => null === $row['stock_total'] ? null : (int) $row['stock_total'],
					'sold_28'                  => $sold28[ $id ]['units'] ?? 0,
					'sold_90'                  => $sold90[ $id ]['units'] ?? 0,
					'sold_365'                 => $sold365[ $id ]['units'] ?? 0,
					'revenue_365'              => self::dong( $sold365[ $id ]['revenue'] ?? 0 ),
					'views'                    => null === $row['views'] ? null : (int) $row['views'],
					'likes'                    => null === $row['likes'] ? null : (int) $row['likes'],
					'rating'                   => null === $row['rating_star'] ? null : round( (float) $row['rating_star'], 2 ),
					'reviews'                  => null === $row['comment_count'] ? null : (int) $row['comment_count'],
					'break_even_roas'          => $this->even( $margin ),
					'target_roas'              => $this->even( $margin, ShopEconomics::TARGET ),
					'break_even_roas_at_least' => null === $margin ? $this->even( $this->economics->best_margin( $id ) ) : null,
					'profit_unknown'           => '' !== $missing ? $missing : null,
					'cost_by_list_price'       => null !== $margin && $this->economics->by_list_price( $id ) ? true : null,
					'loses_without_ads'        => null !== $margin && $margin <= 0 ? true : null,
					'cancel_percent'           => $this->economics->cancel_percent( $id ),
					'campaigns'                => $ids[ $id ] ?? null,
					'shopee_tags'              => ! empty( $tags[ $id ] ) ? $tags[ $id ] : null,
					'shopee_roas'              => ! empty( $hints[ $id ]['roas'] ) ? array_filter( (array) $hints[ $id ]['roas'] ) : null,
					'shopee_budget'            => ! empty( $hints[ $id ]['budget'] ) ? array_filter( (array) $hints[ $id ]['budget'] ) : null,
					'best_options'             => $kinds['best'] ? $kinds['best'] : null,
				]
			);
			foreach ( [
				'ads_28'  => $own['d28'][ $id ] ?? [],
				'ads_90'  => $own['d90'][ $id ] ?? [],
				'ads_all' => $own['all'][ $id ] ?? [],
				'ads_old' => $older[ $id ] ?? [],
			] as $name => $sum ) {
				if ( ! empty( $sum['expense'] ) ) {
					$entry[ $name ] = isset( $own[ $spans[ $name ] ?? '' ] ) ? $this->window( $sum, $id, $spans[ $name ] ) : $this->numbers( $sum, $id );
				}
			}
			$in = $this->promo_names( $promos, $id );
			if ( $in ) {
				$entry['promotions'] = $in;
			}
			if ( isset( $pages[ $id ] ) ) {
				$entry['listing'] = $pages[ $id ];
			}
			$search = AdsKeywords::section( (array) ( $words[ $id ]['rows'] ?? [] ), (string) $row['item_name'] );
			if ( $search ) {
				$entry['search'] = $search;
			}
			$entry['fit'] = AdsFit::score( $entry, $context );
			$out[ $id ]   = $entry;
		}
		return $out;
	}

	/**
	 * Variations sold in the last year, the best sellers first.
	 *
	 * @return array<int,array<int,array<string,mixed>>> item_id => rows of Queries::models_sold().
	 */
	private function options(): array {
		$rows = $this->queries->models_sold( $this->now - 365 * DAY_IN_SECONDS, $this->now );
		usort(
			$rows,
			static function ( array $a, array $b ): int {
				return (int) $b['units'] <=> (int) $a['units'];
			}
		);
		$out = [];
		foreach ( $rows as $row ) {
			$out[ (int) $row['item_id'] ][] = $row;
		}
		return $out;
	}

	/**
	 * What a listing is made of: many listings of this shop sell several stones at once.
	 *
	 * @param array<int,array<string,mixed>> $sold Variations sold.
	 * @return array{lines:string[],group:?string,best:string[]}
	 */
	private function kinds( string $sku, string $name, array $sold ): array {
		$lines = [];
		$group = null;
		$best  = [];
		$plain = [
			'sku'        => $sku,
			'model_name' => '',
			'units'      => 0,
		];
		foreach ( $sold ? $sold : [ $plain ] as $row ) {
			$parts = array_keys( $this->book->parts()->read( (string) $row['sku'], $name, (string) $row['model_name'] ) );
			if ( $parts ) {
				[ $kind, , , $stone ] = CostParts::split( (string) $parts[0] );

				$group = $group ?? ( CostParts::GROUPS[ $kind ] ?? null );

				$lines[ self::line( '' !== $stone ? $stone : Text::fold( $name ) ) ] = true;
			}
			if ( (int) $row['units'] > 0 && count( $best ) < 5 && '' !== (string) $row['model_name'] ) {
				$best[] = $row['model_name'] . ': ' . (int) $row['units'] . ' món';
			}
		}
		if ( ! $lines ) {
			$lines[ self::line( Text::fold( $name ) ) ] = true;
		}
		return [
			'lines' => array_map( 'strval', array_keys( $lines ) ),
			'group' => $group,
			'best'  => $best,
		];
	}

	/** @param string $text Stone or name, folded. */
	private static function line( string $text ): string {
		foreach ( self::LINES as $word => $line ) {
			if ( false !== strpos( $text, $word ) ) {
				return $line;
			}
		}
		return 'Khác';
	}

	/**
	 * @param array<int,array<string,mixed>> $products products().
	 * @return array<string,array<string,int|float>>
	 */
	private function lines( array $products ): array {
		$out = [];
		foreach ( $products as $product ) {
			$line = false !== strpos( $product['line'], ', ' ) ? 'Nhiều loại đá trong một bài' : $product['line'];
			$row  = $out[ $line ] ?? array_fill_keys( [ 'products', 'sold_90', 'sold_365', 'revenue_365', 'ads_spent', 'ads_sales', 'ads_orders' ], 0 );
			++$row['products'];
			foreach ( [ 'sold_90', 'sold_365', 'revenue_365' ] as $name ) {
				$row[ $name ] += $product[ $name ];
			}
			foreach ( [ 'spent', 'sales', 'orders' ] as $name ) {
				$row[ 'ads_' . $name ] += ( $product['ads_all'][ $name ] ?? 0 ) + ( $product['ads_old'][ $name ] ?? 0 );
			}
			$out[ $line ] = $row;
		}
		foreach ( $out as $line => $row ) {
			if ( $row['ads_spent'] > 0 ) {
				$out[ $line ]['ads_roas'] = round( $row['ads_sales'] / $row['ads_spent'], 2 );
			}
		}
		return $out;
	}

	/**
	 * Ads next to the whole shop, month by month, newest first. Older months come from files the owner imported.
	 *
	 * @return array<string,array<string,mixed>> Y-m => numbers.
	 */
	public function months(): array {
		$ads   = [];
		$files = [];
		$shop  = [];
		foreach ( $this->ads->days( $this->shop_id, AdsRepository::SHOP, $this->first(), $this->today ) as $day => $row ) {
			self::add( $ads, substr( $day, 0, 7 ), $row );
		}
		foreach ( $this->ads->periods( $this->shop_id ) as $row ) {
			$month = substr( (string) $row['day_from'], 0, 7 );
			self::add( $ads, $month, $row );
			$files[ $month ] = true;
		}
		foreach ( $this->shop_days() as $day => $row ) {
			$month                    = substr( $day, 0, 7 );
			$shop[ $month ]['orders'] = ( $shop[ $month ]['orders'] ?? 0 ) + $row['orders'];
			$shop[ $month ]['gross']  = ( $shop[ $month ]['gross'] ?? 0 ) + $row['gross'];
		}
		$out = [];
		foreach ( array_unique( array_merge( array_keys( $ads ), array_keys( $shop ) ) ) as $month ) {
			$orders = $shop[ $month ]['orders'] ?? 0;
			$gross  = self::dong( $shop[ $month ]['gross'] ?? 0 );
			$row    = isset( $ads[ $month ] ) ? $this->numbers( $ads[ $month ], 0 ) : [];
			if ( ! $orders && empty( $row['spent'] ) ) {
				continue;
			}
			$row['shop_orders']  = $orders;
			$row['shop_revenue'] = $gross;
			if ( $gross > 0 && ! empty( $row['spent'] ) ) {
				$row['ads_percent_of_revenue'] = round( $row['spent'] * 100 / $gross, 1 );
			}
			if ( isset( $files[ $month ] ) ) {
				$row['from_file'] = true;
			} elseif ( substr( $this->first(), 0, 7 ) === $month && '01' !== substr( $this->first(), 8 ) ) {
				$row['ads_only_from'] = $this->first(); // Tháng đầu chỉ có số quảng cáo từ giữa tháng.
			}
			$out[ $month ] = $row;
		}
		krsort( $out );
		return $out;
	}

	/**
	 * @return array<string,array<string,mixed>> Name of the weekday => numbers per day.
	 */
	private function weekdays(): array {
		return $this->grouped(
			static function ( string $day ): string {
				return self::WEEKDAYS[ self::weekday( $day ) ];
			}
		);
	}

	/**
	 * Shopee's monthly sale days against ordinary days.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function sale_days(): array {
		return $this->grouped(
			static function ( string $day ): string {
				$sale = AdsCalendar::sale_day( $day );
				if ( '' === $sale ) {
					return 'Ngày thường';
				}
				return 0 === strpos( $sale, 'Ngày đôi' ) ? 'Ngày đôi' : 'Giữa tháng và cuối tháng';
			}
		);
	}

	/**
	 * Days Shopee has finished counting, put together by some property of the day.
	 *
	 * @param callable(string):string $group Y-m-d => name of the group.
	 * @return array<string,array<string,mixed>>
	 */
	private function grouped( callable $group ): array {
		$ads  = [];
		$days = [];
		$shop = [];
		foreach ( $this->ads->days( $this->shop_id, AdsRepository::SHOP, $this->first(), $this->ago( AdsDiagnosis::CLOSED_TO ) ) as $day => $row ) {
			$name = $group( $day );
			self::add( $ads, $name, $row );
			$days[ $name ] = ( $days[ $name ] ?? 0 ) + 1;
			$shop[ $name ] = ( $shop[ $name ] ?? 0 ) + ( $this->shop_days()[ $day ]['orders'] ?? 0 );
		}
		$out = [];
		foreach ( $ads as $name => $sum ) {
			$out[ $name ] = [
				'days'                => $days[ $name ],
				'spent_per_day'       => intdiv( self::dong( $sum['expense'] ), $days[ $name ] ),
				'ads_orders_per_day'  => round( $sum['orders'] / $days[ $name ], 2 ),
				'shop_orders_per_day' => round( $shop[ $name ] / $days[ $name ], 2 ),
			] + self::only( $this->numbers( $sum, 0 ), [ 'roas', 'cost_per_order', 'ctr', 'order_rate' ] );
		}
		return $out;
	}

	/**
	 * @return array<string,array<string,mixed>> "9h" => numbers.
	 */
	private function hours(): array {
		$out = [];
		foreach ( $this->ads->hours( $this->shop_id, AdsRepository::SHOP, $this->first(), $this->ago( 1 ) ) as $hour => $row ) {
			if ( $row['expense'] > 0 ) {
				$out[ $hour . 'h' ] = self::only( $this->numbers( $row, 0 ), [ 'spent', 'sales', 'orders', 'roas', 'clicks' ] );
			}
		}
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $promos    AdsPromos::between().
	 * @param array<int,array<string,mixed>> $goods     AdsRepository::goods().
	 * @param array<int,array<string,mixed>> $campaigns Campaigns.
	 * @return array<string,mixed>
	 */
	private function events( array $promos, array $goods, array $campaigns ): array {
		$open = [];
		foreach ( $promos as $promo ) {
			if ( $promo['end_at'] < $this->now ) {
				continue;
			}
			$key = $promo['source'] . $promo['promo_id'];
			if ( ! isset( $open[ $key ] ) ) {
				$open[ $key ] = [
					'name'       => AdsPromos::label( $promo['kind'], $promo['by_shopee'] ) . ( '' !== $promo['name'] ? ' "' . $promo['name'] . '"' : '' ),
					'by_shopee'  => in_array( $promo['kind'], AdsPromos::UNSURE, true ) || ! isset( AdsPromos::KINDS[ $promo['kind'] ] ) ? 'unknown' : $promo['by_shopee'],
					'state'      => $promo['start_at'] > $this->now ? 'upcoming' : 'running',
					'from'       => Time::format( $promo['start_at'], 'Y-m-d H:i' ),
					'to'         => Time::format( $promo['end_at'], 'Y-m-d H:i' ),
					'item_count' => 0,
					'items'      => [],
				];
			}
			if ( $promo['item_id'] ) {
				++$open[ $key ]['item_count'];
				if ( $open[ $key ]['item_count'] <= 20 ) {
					$open[ $key ]['items'][] = $promo['item_id'];
				}
			}
		}
		$sales = [];
		foreach ( AdsCalendar::sales( $this->today, AdsMetrics::shift( $this->today, 35 ) ) as $day => $name ) {
			$sales[] = [
				'day'  => $day,
				'name' => $name,
			];
		}
		return [
			'promotions' => array_values( $open ),
			'sale_days'  => $sales,
			'gift_days'  => AdsCalendar::occasions( $this->today, AdsMetrics::shift( $this->today, 120 ) ),
			'effect'     => $this->effect( $promos, $goods, $campaigns ),
		];
	}

	/**
	 * Were ads needed while a product was in a programme of Shopee? Its days inside against its other days of the same
	 * two months.
	 *
	 * @param array<int,array<string,mixed>> $promos    AdsPromos::between().
	 * @param array<int,array<string,mixed>> $goods     AdsRepository::goods().
	 * @param array<int,array<string,mixed>> $campaigns Campaigns.
	 * @return array<int,array<string,mixed>> item_id => name, inside, outside.
	 */
	private function effect( array $promos, array $goods, array $campaigns ): array {
		$programme = AdsPromos::shopee_days(
			$promos,
			static function ( int $at ): string {
				return Time::format( $at, 'Y-m-d' );
			},
			$this->now
		);
		if ( ! $programme ) {
			return [];
		}
		$from = $this->ago( 60 );
		$sold = $this->queries->item_days( array_keys( $programme ), $this->now - 60 * DAY_IN_SECONDS, $this->now );
		$out  = [];
		foreach ( $programme as $item_id => $inside ) {
			$sums   = [
				'inside'  => array_fill_keys( AdsMetrics::FIELDS, 0 ),
				'outside' => array_fill_keys( AdsMetrics::FIELDS, 0 ),
			];
			$days   = [
				'inside'  => 0,
				'outside' => 0,
			];
			$orders = $days;
			for ( $ago = 60; $ago >= 1; $ago-- ) {
				$day              = $this->ago( $ago );
				$side             = isset( $inside[ $day ] ) ? 'inside' : 'outside';
				$days[ $side ]   += 1;
				$orders[ $side ] += $sold[ $item_id ][ $day ]['orders'] ?? 0;
			}
			foreach ( $campaigns as $id => $campaign ) {
				if ( AdsReview::item( $campaign ) === $item_id ) {
					foreach ( $this->ads->days( $this->shop_id, $id, $from, $this->ago( 1 ) ) as $day => $row ) {
						self::add( $sums, isset( $inside[ $day ] ) ? 'inside' : 'outside', $row );
					}
				}
			}
			$entry = [ 'name' => (string) ( $goods[ $item_id ]['item_name'] ?? 'Sản phẩm ' . $item_id ) ];
			foreach ( $sums as $side => $sum ) {
				$count          = max( 1, $days[ $side ] );
				$entry[ $side ] = [
					'days'                       => $days[ $side ],
					'orders_per_day'             => round( $orders[ $side ] / $count, 2 ),
					'orders_without_ads_per_day' => round( max( 0, $orders[ $side ] - $sum['direct_orders'] ) / $count, 2 ),
				] + self::only( $this->numbers( $sum, $item_id ), [ 'spent', 'sales', 'orders', 'roas', 'profit' ] );
			}
			$out[ $item_id ] = $entry;
		}
		return $out;
	}

	/* ---------- Cách ghi số ---------- */

	/**
	 * @param array<int|string,array<string,int>> $sums Sums by key.
	 * @param array<string,mixed>                 $row  Row with FIELDS.
	 */
	private static function add( array &$sums, string $key, array $row ): void {
		foreach ( AdsMetrics::FIELDS as $field ) {
			$sums[ $key ][ $field ] = ( $sums[ $key ][ $field ] ?? 0 ) + (int) ( $row[ $field ] ?? 0 );
		}
	}

	/**
	 * @param array<string,mixed> $row  Row.
	 * @param string[]            $keys Keys to keep.
	 * @return array<string,mixed>
	 */
	private static function only( array $row, array $keys ): array {
		return array_intersect_key( $row, array_flip( $keys ) );
	}

	/**
	 * @param array<string,int> $sum     AdsMetrics::FIELDS.
	 * @param int               $item_id Product of the ad, 0 = several.
	 * @return array<string,int|float>
	 */
	public function numbers( array $sum, int $item_id ): array {
		$rates  = AdsMetrics::rates( $sum );
		$views  = (int) ( $sum['views'] ?? 0 );
		$spent  = (int) ( $sum['expense'] ?? 0 );
		$profit = $spent ? $this->economics->profit( $sum, $item_id ) : null;
		return self::known(
			[
				'spent'               => self::dong( $spent ),
				'sales'               => self::dong( $sum['gmv'] ?? 0 ),
				'orders'              => (int) ( $sum['orders'] ?? 0 ),
				'roas'                => self::round( $rates['roas'], 2 ),
				'roas_same_product'   => self::round( $rates['direct_roas'], 2 ),
				'cost_per_order'      => null === $rates['cpa'] ? null : self::dong( $rates['cpa'] ),
				'views'               => $views,
				'clicks'              => (int) ( $sum['clicks'] ?? 0 ),
				'ctr'                 => self::round( $rates['ctr'], 2 ),
				'order_rate'          => self::round( $rates['cr'], 2 ),
				'cost_per_1000_views' => $views ? intdiv( $spent * 10, $views ) : null,
				'profit'              => null === $profit ? null : self::dong( $profit ),
			]
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $promos AdsPromos::between().
	 * @return string[] What this product is in now or soon.
	 */
	private function promo_names( array $promos, int $item_id ): array {
		$out = [];
		foreach ( $promos as $promo ) {
			if ( $promo['item_id'] === $item_id && $promo['end_at'] >= $this->now ) {
				$out[] = AdsPromos::label( $promo['kind'], $promo['by_shopee'] ) . ', ' . Time::format( $promo['start_at'], 'd/m' ) . '–' . Time::format( $promo['end_at'], 'd/m/Y' );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed> Without what is not known.
	 */
	private static function known( array $row ): array {
		return array_filter(
			$row,
			static function ( $value ): bool {
				return null !== $value;
			}
		);
	}

	/**
	 * @param mixed $minor Minor units.
	 */
	private static function dong( $minor ): int {
		return (int) round( Money::major( (int) $minor ) );
	}

	private static function round( ?float $value, int $decimals ): ?float {
		return null === $value ? null : round( $value, $decimals );
	}

	/** Break-even ROAS of a margin times a factor, null = unknown, or the product loses money without ads. */
	private function even( ?float $margin, float $factor = 1.0 ): ?float {
		$even = $this->economics->even( $margin );
		return null === $even || is_infinite( $even ) ? null : round( $even * $factor, 2 );
	}
}
