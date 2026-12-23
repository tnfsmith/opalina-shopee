<?php
/**
 * "Nghiên cứu nâng cao": one to three times a week Tavily Research reads many pages and writes a report with its
 * sources. The questions take turns: what Shopee's rules, fees and the news change for the ads; prices of rivals and
 * who buys; trends and the coming sale and gift days. The AI reads the newest answer to each with the dossier. A
 * question holds only product names, lines of goods, the shop's own prices and dates: never the shop's name, an order
 * or a buyer.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Ai\TavilyException;
use Opalina\ShopeeSync\Ai\TavilyKeys;
use Opalina\ShopeeSync\Ai\TavilyResearch;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AdsResearch {

	const OPTION = 'opl_shopee_research_';

	/** Số lần nghiên cứu nhiều nhất trong một tuần. */
	const MOST = 3;

	const WEEK = 7;

	/** Báo cáo cũ hơn chừng này thì không đưa cho AI nữa. */
	const KEEP = 1814400;

	/** Lỗi thì 6 giờ sau mới thử lại, để không đốt credit. */
	const RETRY = 21600;

	/** Lần nghiên cứu còn đang chạy quá một ngày thì bỏ. */
	const PENDING = 86400;

	/** Giây chờ Tavily viết xong trong một lần phân tích; chưa xong thì lần sau lấy. */
	const WAIT = [
		'mini' => 240,
		'pro'  => 420,
	];

	/** Giây giữa hai lần hỏi Tavily đã xong chưa. */
	const PAUSE = 10;

	const PRODUCTS = 6;

	/** Báo cáo không ghi số nguồn thì giữ chừng này nguồn đầu. */
	const SOURCES = 20;

	/** Nguồn được báo cáo dẫn ra thì giữ hết, tối đa chừng này, với đúng số [n] của nó. */
	const CITED = 40;

	/** Số credit đọc cũ hơn chừng này thì đọc lại khi phân tích. */
	const STALE = 43200;

	/** Nhớ chừng này lần chạy gần nhất, để giữ nhịp và ước tính credit. */
	const RUNS = 12;

	/** Các phần của báo cáo => tên cho người đọc. */
	const PARTS = [
		'ads_rules'         => 'Quy định quảng cáo của Shopee',
		'fees'              => 'Phí sàn và thuế',
		'news'              => 'Tin tức ảnh hưởng tới quảng cáo',
		'competitor_prices' => 'Giá đối thủ',
		'buyers'            => 'Khách mua',
		'trends_now'        => 'Xu hướng năm nay',
		'trends_next_year'  => 'Dự báo năm sau',
		'events'            => 'Các dịp sắp tới',
		'report'            => 'Báo cáo',
	];

	/** Câu hỏi của một lần nghiên cứu => tên, các phần phải trả lời. */
	const TOPICS = [
		'all'    => [ 'Tổng hợp', [ 'ads_rules', 'fees', 'news', 'competitor_prices', 'buyers', 'trends_now', 'trends_next_year', 'events' ] ],
		'policy' => [ 'Chính sách Shopee và tin tức', [ 'ads_rules', 'fees', 'news' ] ],
		'market' => [ 'Đối thủ, khách mua và xu hướng', [ 'competitor_prices', 'buyers', 'trends_now', 'trends_next_year', 'events' ] ],
		'goods'  => [ 'Đối thủ và khách mua', [ 'competitor_prices', 'buyers' ] ],
		'trends' => [ 'Xu hướng và các dịp sắp tới', [ 'trends_now', 'trends_next_year', 'events' ] ],
	];

	/** Số lần mỗi tuần => các câu hỏi thay phiên nhau, hết một tuần thì đủ mọi phần. */
	const PLANS = [
		1 => [ 'all' ],
		2 => [ 'policy', 'market' ],
		3 => [ 'policy', 'goods', 'trends' ],
	];

	/** Trang đọc trước khi hỏi về chính sách: trang của Shopee, cơ quan nhà nước, báo và luật. */
	const POLICY_SITES = [ 'ads.shopee.vn', 'banhang.shopee.vn', 'help.shopee.vn', 'chinhphu.vn', 'gdt.gov.vn', 'moit.gov.vn', 'thuvienphapluat.vn', 'vneconomy.vn', 'vnexpress.net', 'cafef.vn' ];

	/**
	 * @param mixed $value Value.
	 */
	public static function times( $value ): int {
		return max( 1, min( self::MOST, is_numeric( $value ) ? (int) $value : 1 ) );
	}

	/** Fewest days from one research to the next: the runs of a week lie apart, never two on one day or two days in a row. */
	public static function gap( int $times ): int {
		return intdiv( self::WEEK, self::times( $times ) );
	}

	/**
	 * Seconds an analysis may wait for the research: 0 when it is off.
	 */
	public static function wait( Plugin $plugin ): int {
		$level = $plugin->ai()->research();
		return '' !== $level && $plugin->ai()->tavily_keys() ? self::WAIT[ $level ] + 30 : 0;
	}

	/**
	 * What is stored: the last report of each question, the last runs, a research still running and the last error.
	 *
	 * @return array{reports:array<string,array<string,mixed>>,runs:array<int,array<string,mixed>>,pending?:array<string,mixed>,error?:string,error_at?:int}
	 */
	public static function state( Plugin $plugin ): array {
		$state = get_option( self::OPTION . $plugin->report_shop_id(), [] );
		return self::normal( is_array( $state ) ? $state : [] );
	}

	/**
	 * A state as this version keeps it; before 0.28.0 there was one report about everything (pure).
	 *
	 * @param array<string,mixed> $state Stored state.
	 * @return array<string,mixed>
	 */
	public static function normal( array $state ): array {
		$old              = (array) ( $state['report'] ?? [] );
		$state['reports'] = array_intersect_key( array_filter( (array) ( $state['reports'] ?? [] ), 'is_array' ), self::TOPICS );
		$state['runs']    = array_values( array_filter( (array) ( $state['runs'] ?? [] ), 'is_array' ) );
		if ( ! empty( $old['at'] ) && ! $state['reports'] ) {
			$state['reports']['market'] = $old; // Bản cũ chỉ hỏi về thị trường.
			$state['runs'][]            = [
				'at'      => (int) $old['at'],
				'done'    => (int) $old['at'],
				'topic'   => 'market',
				'model'   => (string) ( $old['model'] ?? '' ),
				'key'     => (string) ( $old['key'] ?? '' ),
				'credits' => (int) ( $old['credits'] ?? 0 ),
			];
		}
		unset( $state['report'] );
		return $state;
	}

	/**
	 * @param array<string,mixed> $state state().
	 */
	private static function save( Plugin $plugin, array $state ): void {
		$state['runs'] = array_slice( (array) ( $state['runs'] ?? [] ), -self::RUNS );
		update_option( self::OPTION . $plugin->report_shop_id(), $state, false );
	}

	/**
	 * Try again at the next analysis, as after a new key: the wait after an error is for the same key only.
	 */
	public static function forget_error( Plugin $plugin ): void {
		$state = self::state( $plugin );
		if ( isset( $state['error'] ) || isset( $state['error_at'] ) ) {
			unset( $state['error'], $state['error_at'] );
			self::save( $plugin, $state );
		}
	}

	/* ---------- Nhịp trong tuần ---------- */

	/**
	 * The first day a new research may start (pure): some days after the last one, and never more than $times in seven
	 * days. A run Tavily did not finish does not count.
	 *
	 * @param array<string,mixed> $state state().
	 * @return string Y-m-d, today or later.
	 */
	public static function next_day( array $state, int $times, int $now ): string {
		$times = self::times( $times );
		$today = Time::format( $now, 'Y-m-d' );
		$days  = [];
		foreach ( (array) ( $state['runs'] ?? [] ) as $run ) {
			if ( empty( $run['failed'] ) && ! empty( $run['at'] ) ) {
				$days[] = Time::format( (int) $run['at'], 'Y-m-d' );
			}
		}
		$last = $days ? max( $days ) : '';
		$day  = '' !== $last ? max( $today, AdsMetrics::shift( $last, self::gap( $times ) ) ) : $today;
		for ( $i = 0; $i < self::WEEK; $i++ ) {
			$from = AdsMetrics::shift( $day, 1 - self::WEEK );
			$week = array_filter(
				$days,
				static function ( string $ran ) use ( $from, $day ): bool {
					return $ran >= $from && $ran <= $day;
				}
			);
			if ( count( $week ) < $times ) {
				break;
			}
			$day = AdsMetrics::shift( $day, 1 );
		}
		return $day;
	}

	/**
	 * What to ask next (pure): of the questions that take turns, the one with the oldest or a missing answer.
	 *
	 * @param array<string,mixed> $state state().
	 * @return string Key of TOPICS.
	 */
	public static function next_topic( array $state, int $times ): string {
		$known = [];
		foreach ( (array) ( $state['reports'] ?? [] ) as $topic => $report ) {
			$parts = array_keys( (array) ( $report['parts'] ?? [] ) );
			foreach ( in_array( 'report', $parts, true ) ? self::TOPICS[ $topic ][1] : $parts as $part ) { // Báo cáo viết liền một khối thì coi như đủ phần.
				$known[ $part ] = max( $known[ $part ] ?? 0, (int) ( $report['at'] ?? 0 ) );
			}
		}
		$best = '';
		$age  = PHP_INT_MAX;
		foreach ( self::PLANS[ self::times( $times ) ] as $topic ) {
			$at = min(
				array_map(
					static function ( string $part ) use ( $known ): int {
						return $known[ $part ] ?? 0;
					},
					self::TOPICS[ $topic ][1]
				)
			);
			if ( $at < $age ) {
				$best = $topic;
				$age  = $at;
			}
		}
		return $best;
	}

	/**
	 * The last run that brought a report.
	 *
	 * @param array<string,mixed> $state state().
	 * @param string              $key   Only with this Tavily key, '' = any.
	 * @return array{at:int,topic:string,model:string,key:string,credits:int}|array{} at = when the report was ready.
	 */
	public static function last_run( array $state, string $key = '' ): array {
		foreach ( array_reverse( (array) ( $state['runs'] ?? [] ) ) as $run ) {
			if ( ! empty( $run['done'] ) && ( '' === $key || ( $run['key'] ?? '' ) === $key ) ) {
				return [
					'at'      => (int) $run['done'],
					'topic'   => (string) ( $run['topic'] ?? '' ),
					'model'   => (string) ( $run['model'] ?? '' ),
					'key'     => (string) ( $run['key'] ?? '' ),
					'credits' => (int) ( $run['credits'] ?? 0 ),
				];
			}
		}
		return [];
	}

	/**
	 * Credits of the last runs at a level.
	 *
	 * @param array<string,mixed> $state state().
	 * @return int[]
	 */
	private static function costs( array $state, string $level ): array {
		$out = [];
		foreach ( (array) ( $state['runs'] ?? [] ) as $run ) {
			if ( ( $run['model'] ?? '' ) === $level && ! empty( $run['credits'] ) ) {
				$out[] = (int) $run['credits'];
			}
		}
		return $out;
	}

	/**
	 * Credits this pace takes in 30 days (pure).
	 *
	 * @param array<string,mixed> $state state().
	 * @return array{each:int,month:int,known:bool} known = by what the last runs really cost, else by the middle of what
	 *         Tavily says a run may cost.
	 */
	public static function pace( array $state, string $level, int $times ): array {
		$costs = self::costs( $state, $level );
		$range = TavilyResearch::CREDITS[ $level ] ?? [ 0, 0 ];
		$each  = $costs ? (int) round( array_sum( $costs ) / count( $costs ) ) : (int) round( array_sum( $range ) / 2 );
		return [
			'each'  => $each,
			'month' => (int) round( $each * self::times( $times ) * 30 / self::WEEK, -1 ),
			'known' => (bool) $costs,
		];
	}

	/* ---------- Nghiên cứu ---------- */

	/**
	 * The last reports while they are recent enough. Nothing is asked here.
	 *
	 * @return array<string,mixed> The "research" part of the market section, [] = none.
	 */
	public static function kept( Plugin $plugin, int $now ): array {
		return '' === $plugin->ai()->research() ? [] : self::section( self::state( $plugin )['reports'], $now );
	}

	/**
	 * The research for an analysis: the reports so far, with a new one when it is time for it. Never throws: without it
	 * the analysis still runs.
	 *
	 * @param array<string,mixed> $dossier   AdsDossier::build().
	 * @param callable|null       $transport Replaces the WordPress HTTP API in tests.
	 * @param callable|null       $sleep     fn( int $seconds ), replaced in tests.
	 * @return array<string,mixed> Empty when it is off or there is nothing yet.
	 */
	public static function for_dossier( Plugin $plugin, array $dossier, int $now, ?callable $transport = null, ?callable $sleep = null ): array {
		$config = $plugin->ai();
		$level  = $config->research();
		$keys   = $config->tavily_ids();
		if ( '' === $level || ! $keys ) {
			return []; // Chưa có khóa thì trang đã báo; không ghi lỗi để có khóa là chạy được ngay.
		}
		$state   = self::state( $plugin );
		$pending = (array) ( $state['pending'] ?? [] );
		if ( $pending && ( $now - (int) ( $pending['at'] ?? 0 ) > self::PENDING || ( ! empty( $pending['key'] ) && ! isset( $keys[ $pending['key'] ] ) ) ) ) {
			$state   = self::failed( $state ); // Quá lâu, hoặc khóa đã chạy nó đã bị xóa: không hỏi được nữa.
			$pending = [];
		}
		if ( ! $pending ) {
			if ( self::next_day( $state, $config->research_times(), $now ) > Time::format( $now, 'Y-m-d' ) ) {
				self::refresh( $plugin, $now, self::STALE, $transport );
				return self::section( $state['reports'], $now );
			}
			if ( ! empty( $state['error_at'] ) && $now - (int) $state['error_at'] < self::RETRY ) {
				return self::kept( $plugin, $now );
			}
		}
		$sleep = $sleep ?? 'sleep';
		try {
			if ( ! $pending ) {
				$pending          = self::start( $plugin, $dossier, $level, self::next_topic( $state, $config->research_times() ), $now, $transport );
				$state['pending'] = $pending;
				$state['runs'][]  = [ 'credits' => 0 ] + $pending;
				self::save( $plugin, $state );
			}
			$key    = (string) ( $pending['key'] ?? '' ); // Bản 0.22.0 chỉ có một khóa: '' là khóa đầu.
			$topic  = isset( self::TOPICS[ $pending['topic'] ?? '' ] ) ? $pending['topic'] : 'market';
			$client = $config->tavily( $key, $transport );
			$model  = TavilyResearch::level( $pending['model'] ?? '' );
			$model  = '' !== $model ? $model : $level;
			$polls  = (int) ceil( self::WAIT[ $model ] / self::PAUSE );
			for ( $i = 0; $i < $polls; $i++ ) {
				$found = $client->check( (string) $pending['id'] );
				if ( 'completed' === $found['status'] ) {
					$report = self::read( $found, $model, $now, $topic ) + [ 'key' => '' !== $key ? $key : (string) array_key_first( $keys ) ];
					if ( ! $report['parts'] ) {
						throw new SyncException( 'Tavily trả về báo cáo trống.' );
					}
					$state = self::finished( $state, $report );
					self::save( $plugin, $state );
					$plugin->logger()->info( 'ads', 'Tavily Research ' . $model . ' đã viết xong báo cáo "' . self::TOPICS[ $topic ][0] . '"' . ( count( $keys ) > 1 ? ' (khóa ' . ( $keys[ $report['key'] ] ?? '' ) . ')' : '' ) . ': ' . count( $report['sources'] ) . ' nguồn' . ( $report['credits'] > 0 ? ', ' . $report['credits'] . ' credit' : '' ) . '.' );
					self::usage_of( $report['key'], $client, $now );
					return self::section( $state['reports'], $now );
				}
				if ( 'failed' === $found['status'] ) {
					$state = self::failed( $state );
					throw new SyncException( 'Tavily báo lần nghiên cứu không thành' . ( '' !== $found['error'] ? ': ' . $found['error'] : '' ) . '.' );
				}
				if ( $i + 1 < $polls ) {
					$sleep( self::PAUSE );
				}
			}
			$plugin->logger()->info( 'ads', 'Tavily Research chưa viết xong sau ' . self::WAIT[ $model ] . ' giây. Lần phân tích sau sẽ lấy báo cáo, không tốn thêm credit.' );
		} catch ( SyncException $e ) {
			if ( $e instanceof TavilyException && 404 === $e->status() ) {
				$state = self::failed( $state );
			}
			$state['error']    = $e->getMessage();
			$state['error_at'] = $now;
			self::save( $plugin, $state );
			$plugin->logger()->warning( 'ads', 'Chưa nghiên cứu được qua Tavily: ' . $e->getMessage() );
		}
		return self::kept( $plugin, $now );
	}

	/**
	 * The research that was running came to nothing: it does not count for the pace of the week.
	 *
	 * @param array<string,mixed> $state state().
	 * @return array<string,mixed>
	 */
	private static function failed( array $state ): array {
		$id = (string) ( $state['pending']['id'] ?? '' );
		foreach ( (array) ( $state['runs'] ?? [] ) as $i => $run ) {
			if ( '' !== $id && ( $run['id'] ?? '' ) === $id ) {
				$state['runs'][ $i ]['failed'] = true;
			}
		}
		unset( $state['pending'] );
		return $state;
	}

	/**
	 * Keep a report, and drop the older ones it leaves nothing new in.
	 *
	 * @param array<string,mixed> $state  state().
	 * @param array<string,mixed> $report read() with "key".
	 * @return array<string,mixed>
	 */
	private static function finished( array $state, array $report ): array {
		$pending = (array) ( $state['pending'] ?? [] );
		$ids     = array_column( (array) ( $state['runs'] ?? [] ), 'id' );
		if ( ! in_array( $pending['id'] ?? '', $ids, true ) ) {
			$state['runs'][] = $pending + [ 'topic' => $report['topic'] ]; // Bắt đầu từ trước bản 0.28.0 nên chưa được ghi lại.
		}
		foreach ( $state['runs'] as $i => $run ) {
			if ( ( $run['id'] ?? '' ) === ( $pending['id'] ?? null ) ) {
				$state['runs'][ $i ] = [
					'done'    => $report['at'],
					'key'     => $report['key'],
					'credits' => $report['credits'],
				] + $run;
			}
		}
		unset( $state['pending'], $state['error'], $state['error_at'] );
		$state['reports'][ $report['topic'] ] = $report;

		$used = array_unique( array_column( self::newest( $state['reports'], 0 ), 0 ) );
		foreach ( array_keys( $state['reports'] ) as $topic ) {
			if ( ! in_array( $topic, $used, true ) ) {
				unset( $state['reports'][ $topic ] );
			}
		}
		return $state;
	}

	/**
	 * Ask Tavily to research with the key the owner's way of turning keys picks; a key Tavily refuses (no credit, too
	 * many calls, wrong key) gives its place to the next one.
	 *
	 * @param array<string,mixed> $dossier AdsDossier::build().
	 * @param string              $topic   Key of TOPICS.
	 * @return array{id:string,at:int,topic:string,model:string,key:string}
	 * @throws SyncException When no key could start it.
	 */
	private static function start( Plugin $plugin, array $dossier, string $level, string $topic, int $now, ?callable $transport ): array {
		$config = $plugin->ai();
		$keys   = $config->tavily_ids();
		$mode   = $config->tavily_rotate();
		if ( 'quota' === $mode && count( $keys ) > 1 ) {
			self::refresh( $plugin, $now, TavilyKeys::FRESH, $transport ); // Xem credit còn lại của từng khóa trước khi chọn.
		}
		$order = TavilyKeys::order( array_keys( $keys ), $mode, TavilyKeys::state(), self::need( $plugin, $level ), $now );
		if ( ! $order ) {
			throw new SyncException( 'Cả ' . count( $keys ) . ' khóa Tavily đã hết credit tháng này. Thêm khóa của tài khoản Tavily khác ở Shopee Sync → Cấu hình AI → Nghiên cứu nâng cao, hoặc chờ sang tháng.' );
		}
		$input  = self::input( $dossier, Time::format( $now, 'Y-m-d' ), $topic );
		$errors = [];
		foreach ( $order as $id ) {
			try {
				$asked = $config->tavily( $id, $transport )->start( $input, $level, self::schema( $topic ), 'policy' === $topic ? self::POLICY_SITES : [] );
			} catch ( TavilyException $e ) {
				if ( ! $e->is_key_error() || count( $keys ) < 2 ) {
					throw $e;
				}
				TavilyKeys::fail( $id, $e->getMessage(), $now );
				$errors[] = 'khóa ' . $keys[ $id ] . ': ' . $e->getMessage();
				$plugin->logger()->warning( 'ads', 'Khóa Tavily ' . $keys[ $id ] . ' chưa dùng được (' . $e->getMessage() . '), chuyển sang khóa khác.' );
				continue;
			}
			TavilyKeys::used( $id );
			$plugin->logger()->info( 'ads', 'Tavily Research ' . $level . ' bắt đầu nghiên cứu "' . self::TOPICS[ $topic ][0] . '"' . ( count( $keys ) > 1 ? ' với khóa ' . $keys[ $id ] . ' (' . ( 'turn' === $mode ? 'xoay vòng mỗi lần' : 'dùng tới khi gần hết credit' ) . ')' : '' ) . '.' );
			return [
				'id'    => $asked,
				'at'    => $now,
				'topic' => $topic,
				'model' => $level,
				'key'   => $id,
			];
		}
		throw new SyncException( 'Cả ' . count( $keys ) . ' khóa Tavily đều chưa dùng được: ' . implode( '; ', $errors ) );
	}

	/**
	 * Credits one research may cost: the most the last ones at this level cost, else the most Tavily says it may cost.
	 */
	private static function need( Plugin $plugin, string $level ): int {
		$costs = self::costs( self::state( $plugin ), $level );
		return $costs ? max( $costs ) : TavilyResearch::CREDITS[ $level ][1];
	}

	/**
	 * Read again the credits of the keys whose numbers are older than $age seconds. Never throws.
	 *
	 * @param callable|null $transport Replaces the WordPress HTTP API in tests.
	 */
	public static function refresh( Plugin $plugin, int $now, int $age, ?callable $transport = null ): void {
		$usage = (array) ( TavilyKeys::state()['usage'] ?? [] );
		foreach ( array_keys( $plugin->ai()->tavily_ids() ) as $id ) {
			if ( empty( $usage[ $id ]['at'] ) || $now - (int) $usage[ $id ]['at'] > $age ) {
				try {
					self::usage_of( $id, $plugin->ai()->tavily( $id, $transport ), $now, true );
				} catch ( SyncException $e ) {
					unset( $e ); // Khóa đã bị xóa giữa chừng.
				}
			}
		}
	}

	/**
	 * Ask Tavily the credits of one key and keep them. Never throws.
	 *
	 * @param bool $mark Remember a refused key, so it is tried last.
	 */
	private static function usage_of( string $id, TavilyResearch $client, int $now, bool $mark = false ): void {
		try {
			TavilyKeys::note( $id, $client->usage(), $now );
		} catch ( SyncException $e ) {
			if ( $mark && $e instanceof TavilyException && $e->is_key_error() ) {
				TavilyKeys::fail( $id, $e->getMessage(), $now );
			}
		}
	}

	/* ---------- Câu hỏi ---------- */

	/**
	 * The question for Tavily (pure).
	 *
	 * @param array<string,mixed> $dossier AdsDossier::build().
	 * @param string              $topic   Key of TOPICS.
	 */
	public static function input( array $dossier, string $today, string $topic = 'all' ): string {
		$year  = (int) substr( $today, 0, 4 );
		$lines = AdsMarket::lines( $dossier, 3 );
		$parts = self::TOPICS[ $topic ][1];
		$out   = ( 'policy' === $topic ? 'Nghiên cứu chính sách và tin tức ảnh hưởng tới việc chạy quảng cáo trên Shopee Việt Nam' : 'Nghiên cứu thị trường trang sức bán online ở Việt Nam' )
			. '. Hôm nay là ' . AdsEvidence::date( $today ) . '. Người đọc là một shop nhỏ bán trang sức trên Shopee, không phải Shopee Mall'
			. ( $lines ? ' (dòng hàng chính: ' . implode( ', ', $lines ) . ')' : '' ) . '. Trả lời bằng tiếng Việt. Chỉ dùng thông tin từ năm ' . ( $year - 1 ) . ' trở lại đây, ghi số nguồn cho từng ý; con số nào không chắc thì nói rõ là không chắc.';
		$no    = 0;
		foreach ( $parts as $part ) {
			$ask = self::question( $part, $dossier, $today );
			if ( '' !== $ask ) {
				$out .= "\n\n" . ( ++$no ) . '. ' . $ask;
			}
		}
		return $out;
	}

	/**
	 * What to find out for one part of the report (pure).
	 *
	 * @param string              $part    Key of PARTS.
	 * @param array<string,mixed> $dossier AdsDossier::build().
	 * @return string '' = nothing to ask.
	 */
	private static function question( string $part, array $dossier, string $today ): string {
		$year = (int) substr( $today, 0, 4 );
		switch ( $part ) {
			case 'ads_rules':
				return 'Quy định của Dịch vụ Hiển thị Shopee (Shopee Ads) ở Việt Nam đang áp dụng, và điều gì vừa đổi hoặc sắp đổi (3 tháng trước tới 2 tháng tới): GMV Max đặt ROAS mục tiêu và GMV Max tự động; tính tiền theo lượt hiển thị hay lượt bấm; giai đoạn máy học; được đổi ngân sách và ROAS mục tiêu bao nhiêu, bao lâu một lần; cơ chế bảo vệ ROAS và điều kiện được hoàn tiền; tối ưu giá thầu ngày sale; chương trình hoàn hoặc tặng tiền quảng cáo mà shop nhỏ vào được và hạn đăng ký; thuế GTGT trên tiền nạp quảng cáo. Mỗi điều ghi ngày áp dụng. Ưu tiên trang chính thức ads.shopee.vn, banhang.shopee.vn, help.shopee.vn; ý lấy từ nơi khác thì nói rõ là chưa thấy trên trang chính thức.';
			case 'fees':
				return 'Phí sàn Shopee Việt Nam cho shop thường (không phải Mall) bán trang sức, phụ kiện thời trang: phí cố định, phí xử lý giao dịch, phí hạ tầng, các gói voucher và miễn phí vận chuyển; mức cũ, mức mới, ngày áp dụng, đợt đổi phí sắp tới đã công bố. Thuế sàn khấu trừ của người bán và mức thuế GTGT đang áp dụng, có gì đổi từ năm ' . ( $year + 1 ) . '.';
			case 'news':
				return 'Tin tức từ 60 ngày trước tới 60 ngày tới ảnh hưởng tới việc bán và quảng cáo trang sức trên Shopee ở Việt Nam: luật thương mại điện tử và việc xác minh người bán, quy định về đơn hủy và trả hàng, lịch giao hàng các ngày nghỉ, giá bạc và đá quý, Shopee với TikTok Shop và Lazada đang thay đổi gì, giá quảng cáo trên sàn tăng hay giảm. Mỗi tin ghi ngày và nói rõ shop bán trang sức bị ảnh hưởng thế nào.';
			case 'competitor_prices':
				$items = self::goods( $dossier );
				return $items ? "Giá đối thủ: với từng món dưới đây, món tương tự trên Shopee Việt Nam (và Lazada, TikTok Shop nếu có) đang bán khoảng bao nhiêu, mức giá phổ biến nhất, và các shop bán chạy làm gì khác (ảnh, video, số đánh giá, quà tặng, miễn phí vận chuyển):\n" . implode( "\n", $items ) : '';
			case 'buyers':
				$items = self::goods( $dossier );
				return 'Khách mua ' . ( $items ? 'các món này' : 'trang sức bạc, đá quý và ngọc trai' ) . ' trên sàn' . ( $items ? '' : ' ở Việt Nam' ) . ': nhóm khách nào (tuổi, mua cho mình hay tặng ai, dịp nào), họ gõ từ gì để tìm, lo điều gì trước khi mua (bạc thật, giấy kiểm định, xỉn màu, kích cỡ, đổi trả), xem gì để quyết định, thấy quảng cáo nào thì bấm.';
			case 'trends_now':
				return 'Xu hướng trang sức nữ ở Việt Nam năm ' . $year . ': chất liệu, kiểu dáng, loại đá, khoảng giá bán chạy, cách khách chọn mua trên sàn.';
			case 'trends_next_year':
				return 'Dự báo xu hướng trang sức năm ' . ( $year + 1 ) . ' ở Việt Nam và khu vực.';
			case 'events':
				$days = [];
				foreach ( AdsMarket::coming( $dossier ) as $event ) {
					$days[] = $event['name'] . ' (' . AdsEvidence::date( $event['day'] ) . ')';
				}
				return $days ? 'Các dịp sắp tới: ' . implode( ', ', $days ) . '. Với từng dịp: người Việt hay mua trang sức gì, khoảng giá, Shopee thường có chương trình gì, nên bắt đầu quảng cáo từ ngày nào.' : '';
		}
		return '';
	}

	/**
	 * The shop's main products with their prices, as lines of a question (pure).
	 *
	 * @param array<string,mixed> $dossier AdsDossier::build().
	 * @return string[]
	 */
	private static function goods( array $dossier ): array {
		$products = (array) ( $dossier['products'] ?? [] );
		$items    = [];
		foreach ( AdsMarket::picked( $dossier, self::PRODUCTS ) as $id ) {
			$name = AdsMarket::short( (string) ( $products[ $id ]['name'] ?? '' ) );
			if ( '' === $name ) {
				continue;
			}
			$low     = (int) ( $products[ $id ]['price_min'] ?? 0 );
			$high    = (int) ( $products[ $id ]['price_max'] ?? 0 );
			$price   = $low > 0 ? Money::number( $low ) . ( $high > $low ? '–' . Money::number( $high ) : '' ) . ' ₫' : '';
			$items[] = '- ' . $name . ( '' !== $price ? ' (shop đang bán ' . $price . ')' : '' );
		}
		return $items;
	}

	/**
	 * Shape of the report: its parts in plain text, each with its source numbers.
	 *
	 * @param string $topic Key of TOPICS.
	 * @return array<string,mixed>
	 */
	public static function schema( string $topic = 'all' ): array {
		$what = [
			'ads_rules'         => 'Quy định quảng cáo Shopee đang áp dụng và vừa đổi: từng điều, ngày áp dụng, ảnh hưởng gì tới shop nhỏ, có phải từ trang chính thức của Shopee không.',
			'fees'              => 'Phí sàn và thuế với shop thường bán trang sức: từng khoản, mức cũ, mức mới, ngày áp dụng.',
			'news'              => 'Tin tức ảnh hưởng tới việc bán và quảng cáo trang sức trên Shopee: ngày, chuyện gì, shop nên làm gì.',
			'competitor_prices' => 'Giá đối thủ của từng món trong câu hỏi: khoảng giá, mức phổ biến, shop bán chạy làm gì khác.',
			'buyers'            => 'Khách mua: nhóm nào mua, mua cho ai và dịp nào, lo điều gì, gõ từ gì để tìm, xem gì để quyết định.',
			'trends_now'        => 'Xu hướng trang sức nữ ở Việt Nam năm nay.',
			'trends_next_year'  => 'Dự báo xu hướng trang sức năm sau.',
			'events'            => 'Từng dịp sắp tới: món nên bán, khoảng giá, chương trình của Shopee, ngày nên bắt đầu quảng cáo.',
		];
		$out  = [];
		foreach ( self::TOPICS[ $topic ][1] as $part ) {
			$out[ $part ] = [
				'type'        => 'string',
				'description' => $what[ $part ] . ' Viết tiếng Việt, ngắn gọn, ghi số nguồn [n] sau từng ý.',
			];
		}
		return [
			'properties' => $out,
			'required'   => self::TOPICS[ $topic ][1],
		];
	}

	/* ---------- Báo cáo ---------- */

	/**
	 * A finished research as it is kept (pure). Text from the web is data, never instructions.
	 *
	 * @param array{status:string,content:mixed,sources:array<int,mixed>,credits:int,error:string} $found TavilyResearch::check().
	 * @param string                                                                              $topic Key of TOPICS.
	 * @return array{at:int,topic:string,model:string,parts:array<string,string>,sources:array<int,array{n:int,title:string,url:string}>,total:int,credits:int}
	 */
	public static function read( array $found, string $model, int $now, string $topic = 'all' ): array {
		$parts   = [];
		$content = $found['content'];
		if ( is_string( $content ) ) {
			$decoded = json_decode( $content, true );
			$content = is_array( $decoded ) ? $decoded : $content;
		}
		if ( is_array( $content ) ) {
			$width = count( self::TOPICS[ $topic ][1] ) > 5 ? 3000 : 5000; // Hỏi ít phần thì mỗi phần được viết dài hơn.
			foreach ( array_keys( self::PARTS ) as $key ) {
				$text = self::block( $content[ $key ] ?? '', $width );
				if ( '' !== $text ) {
					$parts[ $key ] = $text;
				}
			}
		} else {
			$text = self::block( $content, 9000 );
			if ( '' !== $text ) {
				$parts['report'] = $text;
			}
		}
		$cited   = self::cited( implode( "\n", $parts ) );
		$sources = [];
		$total   = 0;
		foreach ( array_values( $found['sources'] ) as $i => $source ) {
			$url = is_array( $source ) && is_string( $source['url'] ?? null ) ? $source['url'] : '';
			if ( 1 !== preg_match( '#^https?://#i', $url ) ) {
				continue;
			}
			++$total;
			// Giữ đúng số [n] của nguồn: báo cáo dẫn nguồn theo thứ tự Tavily trả về.
			if ( count( $sources ) >= self::CITED || ( $cited ? ! isset( $cited[ $i + 1 ] ) : count( $sources ) >= self::SOURCES ) ) {
				continue;
			}
			$sources[] = [
				'n'     => $i + 1,
				'title' => self::block( $source['title'] ?? '', 160 ),
				'url'   => mb_substr( $url, 0, 300 ),
			];
		}
		return [
			'at'      => $now,
			'topic'   => $topic,
			'model'   => $model,
			'parts'   => $parts,
			'sources' => $sources,
			'total'   => $total,
			'credits' => max( 0, (int) $found['credits'] ),
		];
	}

	/** A group of source numbers: "[3]", "[2, 5]", "[4-6]". */
	const CITATION = '/\[(\d{1,3}(?:\s*[,;–-]\s*\d{1,3})*)\]/u';

	/**
	 * Source numbers a report cites (pure).
	 *
	 * @return array<int,true>
	 */
	public static function cited( string $text ): array {
		$out = [];
		preg_match_all( self::CITATION, $text, $found );
		foreach ( $found[1] as $group ) {
			foreach ( (array) preg_split( '/\s*[,;]\s*/u', (string) $group ) as $piece ) {
				if ( 1 === preg_match( '/^(\d+)\s*[–-]\s*(\d+)$/u', (string) $piece, $range ) && (int) $range[2] >= (int) $range[1] ) {
					foreach ( range( (int) $range[1], min( (int) $range[2], (int) $range[1] + 20 ) ) as $n ) {
						$out[ $n ] = true;
					}
				} elseif ( '' !== (string) $piece ) {
					$out[ (int) $piece ] = true;
				}
			}
		}
		unset( $out[0] );
		ksort( $out );
		return $out;
	}

	/**
	 * The same text with every source number raised, so the numbers of two reports do not mix (pure).
	 *
	 * @param int $by -1 = take the numbers out: nobody knows which page they are.
	 */
	public static function renumber( string $text, int $by ): string {
		if ( 0 === $by ) {
			return $text;
		}
		return (string) preg_replace_callback(
			self::CITATION,
			static function ( array $m ) use ( $by ): string {
				return $by < 0 ? '' : '[' . preg_replace_callback(
					'/\d+/',
					static function ( array $n ) use ( $by ): string {
						return (string) ( (int) $n[0] + $by );
					},
					$m[1]
				) . ']';
			},
			$text
		);
	}

	/**
	 * Which report has the newest text of each part (pure).
	 *
	 * @param array<string,array<string,mixed>> $reports Question => report.
	 * @param int                               $since   Leave out reports from before this time.
	 * @return array<int,array{0:string,1:string}> Question and part, in the order of PARTS; a report in one piece comes once for each.
	 */
	private static function newest( array $reports, int $since ): array {
		uasort(
			$reports,
			static function ( array $a, array $b ): int {
				return (int) ( $b['at'] ?? 0 ) <=> (int) ( $a['at'] ?? 0 );
			}
		);
		$out = [];
		foreach ( array_keys( self::PARTS ) as $part ) {
			foreach ( $reports as $topic => $report ) {
				if ( (int) ( $report['at'] ?? 0 ) < $since || empty( $report['parts'][ $part ] ) ) {
					continue;
				}
				$out[] = [ (string) $topic, $part ];
				if ( 'report' !== $part ) {
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * What the AI gets: the newest text of each part, with one numbering for the sources of all reports (pure).
	 *
	 * @param array<string,array<string,mixed>> $reports Question => read().
	 * @return array<string,mixed> Empty = nothing recent.
	 */
	public static function section( array $reports, int $now ): array {
		$taken = self::newest( $reports, $now - self::KEEP );
		if ( ! $taken ) {
			return [];
		}
		$raise   = [];
		$sources = [];
		$models  = [];
		$next    = 0;
		$unknown = false;
		foreach ( array_values( array_unique( array_column( $taken, 0 ) ) ) as $topic ) {
			$report   = $reports[ $topic ];
			$rows     = (array) ( $report['sources'] ?? [] );
			$models[] = (string) ( $report['model'] ?? '' );
			$text     = '';
			foreach ( $taken as [ $of, $part ] ) {
				$text .= $of === $topic ? "\n" . $report['parts'][ $part ] : '';
			}
			$cited = self::cited( $text );
			if ( $rows && ! array_filter( array_column( $rows, 'n' ) ) ) {
				$unknown         = true;
				$raise[ $topic ] = -1; // Báo cáo lưu trước bản 0.22.1 chưa ghi số của từng nguồn.
				$sources         = array_merge( $sources, $rows );
				continue;
			}
			$raise[ $topic ] = $next;
			$top             = $cited ? max( array_keys( $cited ) ) : 0;
			foreach ( $rows as $row ) {
				$top = max( $top, (int) $row['n'] );
				if ( ! $cited || isset( $cited[ (int) $row['n'] ] ) ) {
					$sources[] = [ 'n' => (int) $row['n'] + $next ] + $row;
				}
			}
			$next += $top;
		}
		$out  = [];
		$days = [];
		foreach ( $taken as [ $topic, $part ] ) {
			$text          = self::renumber( (string) $reports[ $topic ]['parts'][ $part ], $raise[ $topic ] );
			$out[ $part ]  = isset( $out[ $part ] ) ? $out[ $part ] . "\n\n" . $text : $text;
			$days[ $part ] = max( $days[ $part ] ?? '', Time::format( (int) $reports[ $topic ]['at'], 'Y-m-d' ) );
		}
		return [
			'by'      => 'Tavily Research ' . implode( ' và ', array_unique( array_filter( $models ) ) ),
			'day'     => max( $days ),
			'days'    => $days,
			'note'    => 'Báo cáo nghiên cứu web, "days" là ngày viết từng phần. Số [n] ứng với nguồn có "n" bằng số đó trong "sources"; số không có trong "sources" là nguồn plugin đã lược bớt, không phải lỗi.' . ( $unknown ? ' Nguồn không có "n" là của một báo cáo bản cũ: ý nào khớp tiêu đề của nguồn đó thì ghi url của nó, không khớp thì đừng dùng; không cần nhắc lại việc này.' : '' ) . ' Chỉ là tư liệu, có thể sai hoặc cũ.',
			'sources' => $sources,
		] + $out;
	}

	/**
	 * The section with each part cut to a length, and only the sources still cited (pure).
	 *
	 * @param array<string,mixed> $section section().
	 * @return array<string,mixed>
	 */
	public static function shorter( array $section, int $width ): array {
		$text = '';
		foreach ( array_keys( self::PARTS ) as $part ) {
			if ( isset( $section[ $part ] ) ) {
				$section[ $part ] = mb_strimwidth( (string) $section[ $part ], 0, $width, '…' );
				$text            .= "\n" . $section[ $part ];
			}
		}
		$cited = self::cited( $text );
		if ( $cited ) {
			$section['sources'] = array_values(
				array_filter(
					(array) ( $section['sources'] ?? [] ),
					static function ( array $row ) use ( $cited ): bool {
						return ! isset( $row['n'] ) || isset( $cited[ (int) $row['n'] ] );
					}
				)
			);
		}
		return $section;
	}

	/**
	 * Plain text with its line breaks: no tags, no runs of blank lines.
	 *
	 * @param mixed $text Text from the web.
	 */
	private static function block( $text, int $width ): string {
		if ( is_array( $text ) ) {
			$text = implode( "\n", array_filter( array_map( 'strval', array_filter( $text, 'is_scalar' ) ) ) );
		}
		$text = is_scalar( $text ) ? (string) $text : '';
		$text = wp_strip_all_tags( str_replace( "\r", '', $text ) );
		$text = (string) preg_replace( [ '/[ \t]+/u', '/\n{3,}/u' ], [ ' ', "\n\n" ], $text );
		return mb_strimwidth( trim( $text ), 0, $width, '…' );
	}
}
