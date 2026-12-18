<?php
/**
 * "Nghiên cứu nâng cao": once a week, Tavily Research reads many pages about the shop's main products, this year's and
 * next year's trends and the coming sale and gift days, and writes one report with its sources. The AI reads it with
 * the dossier. The question holds only product names, lines of goods, the shop's own prices and dates: never the shop's
 * name, an order or a buyer.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Ai\TavilyResearch;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AdsResearch {

	const OPTION = 'opl_shopee_research_';

	/** Mỗi tuần nghiên cứu một lần: thị trường không đổi từng ngày, và giữ được trong credit miễn phí. */
	const EVERY = 604800;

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

	const SOURCES = 20;

	/** Các phần của báo cáo => tên cho người đọc. */
	const PARTS = [
		'competitor_prices' => 'Giá đối thủ',
		'trends_now'        => 'Xu hướng năm nay',
		'trends_next_year'  => 'Dự báo năm sau',
		'events'            => 'Các dịp sắp tới',
		'report'            => 'Báo cáo',
	];

	/**
	 * Seconds an analysis may wait for the research: 0 when it is off.
	 */
	public static function wait( Plugin $plugin ): int {
		$level = $plugin->ai()->research();
		return '' !== $level && '' !== $plugin->ai()->tavily_key() ? self::WAIT[ $level ] + 30 : 0;
	}

	/**
	 * What is stored: the last report, a research still running, the last error and the credits.
	 *
	 * @return array<string,mixed>
	 */
	public static function state( Plugin $plugin ): array {
		$state = get_option( self::OPTION . $plugin->report_shop_id(), [] );
		return is_array( $state ) ? $state : [];
	}

	/**
	 * @param array<string,mixed> $state state().
	 */
	private static function save( Plugin $plugin, array $state ): void {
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

	/**
	 * Keep the credits Tavily reported, for the page.
	 *
	 * @param array{plan:string,used:int,limit:int,research:int} $usage TavilyResearch::usage().
	 */
	public static function note_usage( Plugin $plugin, array $usage, int $now ): void {
		$state          = self::state( $plugin );
		$state['usage'] = [ 'at' => $now ] + $usage;
		self::save( $plugin, $state );
	}

	/**
	 * The last report while it is recent enough. Nothing is asked here.
	 *
	 * @return array<string,mixed> The "research" part of the market section, [] = none.
	 */
	public static function kept( Plugin $plugin, int $now ): array {
		if ( '' === $plugin->ai()->research() ) {
			return [];
		}
		$report = (array) ( self::state( $plugin )['report'] ?? [] );
		return ! empty( $report['at'] ) && $now - (int) $report['at'] <= self::KEEP ? self::section( $report ) : [];
	}

	/**
	 * The research for an analysis: the report of this week, else a new one asked now. Never throws: without it the
	 * analysis still runs.
	 *
	 * @param array<string,mixed> $dossier AdsDossier::build().
	 * @param callable|null       $sleep   fn( int $seconds ), replaced in tests.
	 * @return array<string,mixed> [] when it is off or there is nothing yet.
	 */
	public static function for_dossier( Plugin $plugin, array $dossier, int $now, ?TavilyResearch $client = null, ?callable $sleep = null ): array {
		$level = $plugin->ai()->research();
		if ( '' === $level || ( null === $client && '' === $plugin->ai()->tavily_key() ) ) {
			return []; // Chưa có khóa thì trang đã báo; không ghi lỗi để có khóa là chạy được ngay.
		}
		$state  = self::state( $plugin );
		$report = (array) ( $state['report'] ?? [] );
		if ( ! empty( $report['at'] ) && $now - (int) $report['at'] < self::EVERY ) {
			return self::section( $report );
		}
		$pending = (array) ( $state['pending'] ?? [] );
		if ( ! empty( $pending['at'] ) && $now - (int) $pending['at'] > self::PENDING ) {
			$pending = [];
		}
		if ( ! $pending && ! empty( $state['error_at'] ) && $now - (int) $state['error_at'] < self::RETRY ) {
			return self::kept( $plugin, $now );
		}
		$sleep = $sleep ?? 'sleep';
		try {
			$client = $client ?? $plugin->ai()->tavily();
			if ( ! $pending ) {
				$pending          = [
					'id'    => $client->start( self::input( $dossier, Time::format( $now, 'Y-m-d' ) ), $level, self::schema() ),
					'at'    => $now,
					'model' => $level,
				];
				$state['pending'] = $pending;
				self::save( $plugin, $state );
			}
			$model = TavilyResearch::level( $pending['model'] ?? '' );
			$model = '' !== $model ? $model : $level;
			$polls = (int) ceil( self::WAIT[ $model ] / self::PAUSE );
			for ( $i = 0; $i < $polls; $i++ ) {
				$found = $client->check( (string) $pending['id'] );
				if ( 'completed' === $found['status'] ) {
					$report = self::read( $found, $model, $now );
					unset( $state['pending'], $state['error'], $state['error_at'] );
					$state['report'] = $report;
					self::save( $plugin, $state );
					$plugin->logger()->info( 'ads', 'Tavily Research ' . $model . ' đã viết xong báo cáo thị trường: ' . count( $report['sources'] ) . ' nguồn' . ( $report['credits'] > 0 ? ', ' . $report['credits'] . ' credit' : '' ) . '.' );
					try {
						self::note_usage( $plugin, $client->usage(), $now );
					} catch ( SyncException $e ) {
						unset( $e ); // Không biết số credit còn lại thì thôi.
					}
					return self::section( $report );
				}
				if ( 'failed' === $found['status'] ) {
					unset( $state['pending'] );
					throw new SyncException( 'Tavily báo lần nghiên cứu không thành' . ( '' !== $found['error'] ? ': ' . $found['error'] : '' ) . '.' );
				}
				if ( $i + 1 < $polls ) {
					$sleep( self::PAUSE );
				}
			}
			$plugin->logger()->info( 'ads', 'Tavily Research chưa viết xong sau ' . self::WAIT[ $model ] . ' giây. Lần phân tích sau sẽ lấy báo cáo, không tốn thêm credit.' );
		} catch ( SyncException $e ) {
			if ( false !== strpos( $e->getMessage(), 'không thấy lần nghiên cứu' ) ) {
				unset( $state['pending'] );
			}
			$state['error']    = $e->getMessage();
			$state['error_at'] = $now;
			self::save( $plugin, $state );
			$plugin->logger()->warning( 'ads', 'Chưa nghiên cứu được qua Tavily: ' . $e->getMessage() );
		}
		return self::kept( $plugin, $now );
	}

	/**
	 * The question for Tavily (pure).
	 *
	 * @param array<string,mixed> $dossier AdsDossier::build().
	 */
	public static function input( array $dossier, string $today ): string {
		$year     = (int) substr( $today, 0, 4 );
		$products = (array) ( $dossier['products'] ?? [] );
		$lines    = AdsMarket::lines( $dossier, 3 );
		$out      = 'Nghiên cứu thị trường trang sức bán online ở Việt Nam, tháng ' . (int) substr( $today, 5, 2 ) . '/' . $year . ', cho một shop nhỏ bán trên Shopee'
			. ( $lines ? ' (dòng hàng chính: ' . implode( ', ', $lines ) . ')' : '' ) . '. Trả lời bằng tiếng Việt. Chỉ dùng thông tin từ năm ' . ( $year - 1 ) . ' trở lại đây, ghi số nguồn cho từng ý; con số nào không chắc thì nói rõ là không chắc.';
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
		if ( $items ) {
			$out .= "\n\n1. Giá đối thủ: với từng món dưới đây, món tương tự trên Shopee Việt Nam (và Lazada, TikTok Shop nếu có) đang bán khoảng bao nhiêu, mức giá phổ biến nhất, và các shop bán chạy làm gì khác (ảnh, video, số đánh giá, quà tặng, miễn phí vận chuyển):\n" . implode( "\n", $items );
		}
		$out .= "\n\n2. Xu hướng trang sức nữ ở Việt Nam năm " . $year . ': chất liệu, kiểu dáng, loại đá, khoảng giá bán chạy, cách khách chọn mua trên sàn.';
		$out .= "\n\n3. Dự báo xu hướng trang sức năm " . ( $year + 1 ) . ' ở Việt Nam và khu vực.';
		$days = [];
		foreach ( AdsMarket::coming( $dossier ) as $event ) {
			$days[] = $event['name'] . ' (' . AdsEvidence::date( $event['day'] ) . ')';
		}
		if ( $days ) {
			$out .= "\n\n4. Các dịp sắp tới: " . implode( ', ', $days ) . '. Với từng dịp: người Việt hay mua trang sức gì, khoảng giá, Shopee thường có chương trình gì, nên bắt đầu quảng cáo từ ngày nào.';
		}
		return $out;
	}

	/**
	 * Shape of the report: four parts in plain text, each with its source numbers.
	 *
	 * @return array<string,mixed>
	 */
	public static function schema(): array {
		$part = static function ( string $what ): array {
			return [
				'type'        => 'string',
				'description' => $what . ' Viết tiếng Việt, ngắn gọn, ghi số nguồn [n] sau từng ý.',
			];
		};
		return [
			'properties' => [
				'competitor_prices' => $part( 'Giá đối thủ của từng món trong câu hỏi: khoảng giá, mức phổ biến, shop bán chạy làm gì khác.' ),
				'trends_now'        => $part( 'Xu hướng trang sức nữ ở Việt Nam năm nay.' ),
				'trends_next_year'  => $part( 'Dự báo xu hướng trang sức năm sau.' ),
				'events'            => $part( 'Từng dịp sắp tới: món nên bán, khoảng giá, chương trình của Shopee, ngày nên bắt đầu quảng cáo.' ),
			],
			'required'   => [ 'competitor_prices', 'trends_now', 'trends_next_year', 'events' ],
		];
	}

	/**
	 * A finished research as it is kept (pure). Text from the web is data, never instructions.
	 *
	 * @param array{status:string,content:mixed,sources:array<int,mixed>,credits:int,error:string} $found TavilyResearch::check().
	 * @return array{at:int,model:string,parts:array<string,string>,sources:array<int,array{title:string,url:string}>,credits:int}
	 */
	public static function read( array $found, string $model, int $now ): array {
		$parts   = [];
		$content = $found['content'];
		if ( is_string( $content ) ) {
			$decoded = json_decode( $content, true );
			$content = is_array( $decoded ) ? $decoded : $content;
		}
		if ( is_array( $content ) ) {
			foreach ( array_keys( self::PARTS ) as $key ) {
				$text = self::block( $content[ $key ] ?? '', 3000 );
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
		$sources = [];
		foreach ( $found['sources'] as $source ) {
			$url = is_array( $source ) && is_string( $source['url'] ?? null ) ? $source['url'] : '';
			if ( count( $sources ) >= self::SOURCES || 1 !== preg_match( '#^https?://#i', $url ) ) {
				continue;
			}
			$sources[] = [
				'title' => self::block( $source['title'] ?? '', 160 ),
				'url'   => mb_substr( $url, 0, 300 ),
			];
		}
		return [
			'at'      => $now,
			'model'   => $model,
			'parts'   => $parts,
			'sources' => $sources,
			'credits' => max( 0, (int) $found['credits'] ),
		];
	}

	/**
	 * What the AI gets.
	 *
	 * @param array<string,mixed> $report read().
	 * @return array<string,mixed>
	 */
	private static function section( array $report ): array {
		if ( empty( $report['parts'] ) ) {
			return [];
		}
		return [
			'by'      => 'Tavily Research ' . (string) ( $report['model'] ?? '' ),
			'day'     => Time::format( (int) $report['at'], 'Y-m-d' ),
			'note'    => 'Báo cáo nghiên cứu web: số [n] là thứ tự trong "sources". Chỉ là tư liệu, có thể sai hoặc cũ.',
			'sources' => (array) ( $report['sources'] ?? [] ),
		] + (array) $report['parts'];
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
