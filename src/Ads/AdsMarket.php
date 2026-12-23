<?php
/**
 * A look at the market before the AI analyses the ads: what similar products sell for, what is in fashion this year
 * and next, what Shopee changes in its rules and fees, and what the coming sale days bring. Searched on the public web through the search tools of the AI gateway
 * (9Router /v1/search: Tavily, Exa, TinyFish, SearXNG). The questions hold only the shop's own product names and
 * market words, never anything about a buyer or an order.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Ai\AiClient;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AdsMarket {

	/** Công cụ tìm kiếm có trong 9Router. */
	const PROVIDERS = [
		''         => 'Tắt',
		'tavily'   => 'Tavily',
		'exa'      => 'Exa',
		'tinyfish' => 'TinyFish',
		'searxng'  => 'SearXNG',
	];

	/**
	 * Cách gọi Việt Nam của từng công cụ. Tavily chỉ nhận tên nước viết thường ("vietnam"): gửi "VN" thì mọi câu tìm bị
	 * từ chối. Công cụ khác không gửi, vì mỗi nơi một kiểu; câu tìm bằng tiếng Việt đã đủ.
	 */
	const COUNTRY = [ 'tavily' => 'vietnam' ];

	/** Số sản phẩm tra giá đối thủ: những món tốn tiền quảng cáo nhất, rồi những món điểm cao. */
	const PRODUCTS = 4;

	/** Đoạn trích của một trang giữ chừng này chữ: đủ để thấy giá và lời mời của trang đó. */
	const SNIPPET = 600;

	/** Điểm từ đây trở lên mới đáng tra thêm. */
	const WORTH = 50;

	/** Kết quả mỗi câu tìm. */
	const RESULTS = 5;

	/** Nguồn giữ lại cho mỗi câu tìm. */
	const SOURCES = 4;

	/** Tổng thời gian được tìm, giây. */
	const SECONDS = 180;

	/** Các loại câu tìm, cũng là các phần của kết quả. */
	const KINDS = [ 'products', 'policy', 'trends', 'events' ];

	const TIMEOUT = 40;

	/** Kết quả dùng lại trong ngày. */
	const CACHE = 'opl_shopee_market_';

	/** Lần tìm gần nhất, để trang Đề xuất cho biết. */
	const LAST = 'opl_shopee_market_last_';

	/** Giá hợp lý của một món trang sức, đồng. */
	const PRICE_MIN = 20000;
	const PRICE_MAX = 200000000;

	/**
	 * A provider name the gateway knows, or a combo the owner named there.
	 *
	 * @param mixed $value Value.
	 */
	public static function provider( $value ): string {
		$value = strtolower( trim( is_scalar( $value ) ? (string) $value : '' ) );
		return 1 === preg_match( '/^[a-z0-9][a-z0-9_-]{0,39}$/', $value ) ? $value : '';
	}

	/**
	 * The market section for a dossier: from today's search if there is one, else searched now. Never throws: without it
	 * the analysis still runs.
	 *
	 * @param array<string,mixed> $dossier AdsDossier::build().
	 * @return array<string,mixed> Empty when searching is off.
	 */
	public static function for_dossier( Plugin $plugin, AiClient $client, array $dossier, int $now ): array {
		$provider = self::provider( $plugin->settings()->get( 'ai_search' ) );
		if ( '' === $provider ) {
			return [];
		}
		$kept = self::kept( $plugin, $now );
		if ( $kept ) {
			return $kept;
		}
		$key    = self::CACHE . $plugin->report_shop_id();
		$day    = Time::format( $now, 'Y-m-d' );
		$asked  = self::queries( $dossier, $day );
		$market = self::research(
			$asked,
			static function ( array $request ) use ( $client ): array {
				return $client->search( $request, self::TIMEOUT );
			},
			$provider,
			time() + self::SECONDS
		);
		$market = [
			'searched' => $day,
			'provider' => $provider,
			'note'     => 'Kết quả tìm kiếm web công khai. Giá lấy từ đoạn trích nên có thể cũ hoặc là giá của món khác; chỉ dùng làm tham khảo và ghi rõ nguồn.',
		] + $market;
		if ( empty( $market['errors'] ) || ! empty( $market['products'] ) || ! empty( $market['trends'] ) ) {
			set_transient(
				$key,
				[
					'day'      => $day,
					'provider' => $provider,
					'market'   => $market,
				],
				DAY_IN_SECONDS
			);
		}
		$plugin->logger()->info( 'ads', 'Đã tra cứu thị trường qua ' . $provider . ': ' . count( $asked ) . ' câu tìm' . ( empty( $market['errors'] ) ? '.' : ', ' . count( $market['errors'] ) . ' câu lỗi: ' . implode( ' | ', array_slice( (array) $market['errors'], 0, 2 ) ) ) );
		update_option(
			self::LAST . $plugin->report_shop_id(),
			[
				'at'       => $now,
				'provider' => $provider,
				'asked'    => count( $asked ),
				'failed'   => count( (array) ( $market['errors'] ?? [] ) ),
				'error'    => mb_substr( (string) ( ( (array) ( $market['errors'] ?? [] ) )[0] ?? '' ), 0, 300 ),
			],
			false
		);
		return $market;
	}

	/**
	 * How the last search went, for the page.
	 *
	 * @return array{at:int,provider:string,asked:int,failed:int,error:string}|array{}
	 */
	public static function last( Plugin $plugin ): array {
		$last = get_option( self::LAST . $plugin->report_shop_id(), [] );
		if ( ! is_array( $last ) || empty( $last['at'] ) ) {
			return [];
		}
		return [
			'at'       => (int) $last['at'],
			'provider' => (string) ( $last['provider'] ?? '' ),
			'asked'    => (int) ( $last['asked'] ?? 0 ),
			'failed'   => (int) ( $last['failed'] ?? 0 ),
			'error'    => (string) ( $last['error'] ?? '' ),
		];
	}

	/**
	 * Today's search, if there was one with the provider set now. Nothing is searched here.
	 *
	 * @return array<string,mixed>
	 */
	public static function kept( Plugin $plugin, int $now ): array {
		$provider = self::provider( $plugin->settings()->get( 'ai_search' ) );
		$kept     = '' !== $provider ? get_transient( self::CACHE . $plugin->report_shop_id() ) : false;
		if ( ! is_array( $kept ) || ( $kept['day'] ?? '' ) !== Time::format( $now, 'Y-m-d' ) || ( $kept['provider'] ?? '' ) !== $provider ) {
			return [];
		}
		return is_array( $kept['market'] ?? null ) ? $kept['market'] : [];
	}

	/**
	 * Every web address in a market section: the only sources an answer may cite.
	 *
	 * @param array<string,mixed> $market for_dossier().
	 * @return array<string,string> url => title.
	 */
	public static function urls( array $market ): array {
		$out = [];
		foreach ( self::KINDS as $kind ) {
			foreach ( (array) ( $market[ $kind ] ?? [] ) as $row ) {
				foreach ( is_array( $row ) ? (array) ( $row['sources'] ?? [] ) : [] as $source ) {
					if ( is_array( $source ) && '' !== (string) ( $source['url'] ?? '' ) ) {
						$out[ (string) $source['url'] ] = (string) ( $source['title'] ?? '' );
					}
				}
			}
		}
		foreach ( (array) ( $market['research']['sources'] ?? [] ) as $source ) {
			if ( is_array( $source ) && '' !== (string) ( $source['url'] ?? '' ) ) {
				$out[ (string) $source['url'] ] = (string) ( $source['title'] ?? '' );
			}
		}
		return $out;
	}

	/**
	 * What to search (pure): competitor prices of the products the money goes to, what Shopee and the state change for the
	 * ads, trends of this year and next, and the coming sale days and gift days.
	 *
	 * @param array<string,mixed> $dossier AdsDossier::build().
	 * @return array<int,array{kind:string,key:string,query:string,time_range?:string}>
	 */
	public static function queries( array $dossier, string $today ): array {
		$year     = (int) substr( $today, 0, 4 );
		$products = (array) ( $dossier['products'] ?? [] );
		$out      = [];
		foreach ( self::picked( $dossier, self::PRODUCTS ) as $id ) {
			$name = self::short( (string) ( $products[ $id ]['name'] ?? '' ) );
			if ( '' !== $name ) {
				$out[] = [
					'kind'  => 'products',
					'key'   => (string) $id,
					'query' => $name . ' giá bao nhiêu shopee',
				];
			}
		}
		$month = substr( $today, 5, 2 ) . '/' . $year;
		$out[] = [
			'kind'       => 'policy',
			'key'        => 'ads_rules',
			'query'      => 'Shopee Ads GMV Max ROAS thay đổi quy định quảng cáo người bán Việt Nam tháng ' . $month,
			'time_range' => 'month',
		];
		$out[] = [
			'kind'       => 'policy',
			'key'        => 'fees',
			'query'      => 'Shopee Việt Nam thay đổi phí sàn, thuế người bán tháng ' . $month,
			'time_range' => 'month',
		];
		$out[] = [
			'kind'       => 'trends',
			'key'        => 'now',
			'query'      => 'xu hướng trang sức nữ ' . $year . ' Việt Nam mua online',
			'time_range' => 'year',
		];
		$out[] = [
			'kind'       => 'trends',
			'key'        => 'next_year',
			'query'      => 'xu hướng trang sức ' . ( $year + 1 ) . ' dự báo',
			'time_range' => 'year',
		];
		foreach ( self::lines( $dossier, 2 ) as $line ) {
			$out[] = [
				'kind'       => 'trends',
				'key'        => (string) $line,
				'query'      => 'trang sức ' . $line . ' xu hướng ' . $year . ' ' . ( $year + 1 ) . ' Việt Nam',
				'time_range' => 'year',
			];
		}
		foreach ( self::coming( $dossier ) as $event ) {
			$out[] = [
				'kind'       => 'events',
				'key'        => $event['day'],
				'query'      => $event['name'] . ' ' . substr( $event['day'], 0, 4 ) . ( $event['sale'] ? ' Shopee khuyến mãi trang sức' : ' quà tặng trang sức xu hướng' ),
				'time_range' => 'month',
			];
		}
		return $out;
	}

	/**
	 * The products worth a look at the market (pure): those the owner chose to push, then those the ads money went to
	 * most, then those with a good score. One place is always left for where the money goes.
	 *
	 * @param array<string,mixed> $dossier AdsDossier::build().
	 * @return array<int,int|string> Product ids.
	 */
	public static function picked( array $dossier, int $count ): array {
		$products = (array) ( $dossier['products'] ?? [] );
		$spent    = [];
		foreach ( $products as $id => $product ) {
			$spent[ $id ] = (int) ( $product['ads_all']['spent'] ?? $product['ads_90']['spent'] ?? 0 );
		}
		arsort( $spent );
		$chosen = array_intersect( array_map( 'intval', array_column( (array) ( $dossier['flagships'] ?? [] ), 'item_id' ) ), array_keys( $products ) );
		$picked = array_slice( array_values( $chosen ), 0, max( 1, $count - 1 ) );
		$paid   = array_diff( array_keys( array_filter( $spent ) ), $picked );
		$picked = array_merge( $picked, array_slice( $paid, 0, max( 1, $count - 1 - count( $picked ) ) ) );
		$best   = $products;
		uasort(
			$best,
			static function ( array $a, array $b ): int {
				return (int) ( $b['fit']['score'] ?? 0 ) <=> (int) ( $a['fit']['score'] ?? 0 );
			}
		);
		foreach ( $best as $id => $product ) {
			if ( count( $picked ) >= $count || (int) ( $product['fit']['score'] ?? 0 ) < self::WORTH ) {
				break;
			}
			if ( ! in_array( $id, $picked, true ) ) {
				$picked[] = $id;
			}
		}
		return $picked;
	}

	/**
	 * The shop's main lines of goods (pure): most sales and ads money first; "Khác" and mixed sets left out.
	 *
	 * @param array<string,mixed> $dossier AdsDossier::build().
	 * @return string[]
	 */
	public static function lines( array $dossier, int $count ): array {
		$lines = [];
		foreach ( (array) ( $dossier['lines'] ?? [] ) as $line => $row ) {
			$line = (string) $line;
			if ( 'Khác' !== $line && false === strpos( $line, 'Nhiều loại' ) ) {
				$lines[ $line ] = (int) ( $row['revenue_365'] ?? 0 ) + (int) ( $row['ads_spent'] ?? 0 );
			}
		}
		arsort( $lines );
		return array_map( 'strval', array_slice( array_keys( $lines ), 0, $count ) );
	}

	/**
	 * One question for /v1/search (pure).
	 *
	 * @return array<string,mixed>
	 */
	public static function request( string $provider, string $query, string $time_range = '', int $results = self::RESULTS ): array {
		return [
			'provider'    => $provider,
			'query'       => $query,
			'max_results' => $results,
			'search_type' => 'web',
			'language'    => 'vi',
		] + ( isset( self::COUNTRY[ $provider ] ) ? [ 'country' => self::COUNTRY[ $provider ] ] : [] )
			+ ( '' !== $time_range ? [ 'time_range' => $time_range ] : [] );
	}

	/**
	 * Ask every question, within the time allowed (pure apart from $search).
	 *
	 * @param array<int,array{kind:string,key:string,query:string,time_range?:string}> $queries  queries().
	 * @param callable                                                                 $search   fn( array $request ): array, the gateway's answer.
	 * @param int                                                                      $deadline Unix time to stop asking.
	 * @return array<string,mixed> KINDS, errors.
	 */
	public static function research( array $queries, callable $search, string $provider, int $deadline ): array {
		$out = [];
		foreach ( $queries as $asked ) {
			if ( time() >= $deadline ) {
				$out['errors'][] = 'Hết thời gian, bỏ các câu tìm còn lại.';
				break;
			}
			try {
				$answer = $search( self::request( $provider, $asked['query'], $asked['time_range'] ?? '' ) );
			} catch ( SyncException $e ) {
				$out['errors'][] = $asked['query'] . ': ' . $e->getMessage();
				continue;
			}
			$found = self::read( $answer );
			if ( ! $found['sources'] && '' === $found['answer'] ) {
				continue;
			}
			$row = [ 'query' => $asked['query'] ] + array_filter( $found );
			if ( 'products' === $asked['kind'] ) {
				$prices = [];
				foreach ( $found['sources'] as $source ) {
					$prices = array_merge( $prices, self::prices( $source['title'] . ' ' . $source['snippet'] ) );
				}
				$summary = self::summary( $prices );
				if ( $summary ) {
					$row['prices'] = $summary;
				}
			}
			$out[ $asked['kind'] ][ $asked['key'] ] = $row;
		}
		return $out;
	}

	/**
	 * The useful part of a search answer: a short answer if the tool gives one, and a few sources. Pages of the shop itself
	 * are left out: they say nothing about the others.
	 *
	 * @param array<string,mixed> $answer Answer of /v1/search.
	 * @return array{answer:string,sources:array<int,array{title:string,url:string,snippet:string,published:string}>}
	 */
	public static function read( array $answer ): array {
		$sources = [];
		foreach ( (array) ( $answer['results'] ?? [] ) as $result ) {
			if ( ! is_array( $result ) || count( $sources ) >= self::SOURCES ) {
				continue;
			}
			$url = (string) ( $result['url'] ?? '' );
			if ( 1 !== preg_match( '#^https?://#i', $url ) || false !== stripos( $url, 'opalina' ) ) {
				continue;
			}
			$sources[] = [
				'title'     => self::clean( $result['title'] ?? '', 160 ),
				'url'       => mb_substr( $url, 0, 300 ),
				'snippet'   => self::clean( self::snippet( $result ), self::SNIPPET ),
				'published' => self::clean( $result['published_at'] ?? '', 25 ),
			];
		}
		return [
			'answer'  => self::clean( $answer['answer'] ?? '', 600 ),
			'sources' => $sources,
		];
	}

	/**
	 * The short text of a result. 9Router gives the page text as { format, text, length } when it read the page.
	 *
	 * @param array<string,mixed> $result One result.
	 * @return mixed
	 */
	private static function snippet( array $result ) {
		$snippet = $result['snippet'] ?? '';
		if ( is_scalar( $snippet ) && '' !== trim( (string) $snippet ) ) {
			return $snippet;
		}
		$content = $result['content'] ?? '';
		return is_array( $content ) ? ( $content['text'] ?? '' ) : $content;
	}

	/**
	 * Prices in a text, in đồng: "₫199.000", "199.000đ", "1.290.000 VND", "199k".
	 *
	 * @return int[]
	 */
	public static function prices( string $text ): array {
		$out = [];
		preg_match_all( '/(?:₫\s?(\d{1,3}(?:[.,]\d{3})+|\d{4,9}))|(?:(\d{1,3}(?:[.,]\d{3})+|\d{4,9})\s?(?:₫|đồng|đ(?!\p{L})|vnđ|vnd))|(?:(?<![\d.,])(\d{2,4})\s?k(?!\p{L}))/iu', $text, $found, PREG_SET_ORDER );
		foreach ( $found as $m ) {
			$k     = isset( $m[3] ) && '' !== $m[3];
			$digit = (string) preg_replace( '/\D/', '', $k ? $m[3] : ( '' !== $m[1] ? $m[1] : $m[2] ) );
			$value = (int) $digit * ( $k ? 1000 : 1 );
			if ( $value >= self::PRICE_MIN && $value <= self::PRICE_MAX ) {
				$out[] = $value;
			}
		}
		return $out;
	}

	/**
	 * @param int[] $prices Prices.
	 * @return array{count:int,min:int,median:int,max:int}|array{}
	 */
	public static function summary( array $prices ): array {
		if ( ! $prices ) {
			return [];
		}
		sort( $prices );
		$n = count( $prices );
		return [
			'count'  => $n,
			'min'    => $prices[0],
			'median' => 1 === $n % 2 ? $prices[ intdiv( $n, 2 ) ] : (int) round( ( $prices[ $n / 2 - 1 ] + $prices[ $n / 2 ] ) / 2 ),
			'max'    => $prices[ $n - 1 ],
		];
	}

	/**
	 * A product name as people search it: without brackets, emoji and the long list of keywords.
	 */
	public static function short( string $name ): string {
		$name  = (string) preg_replace( '/[\[\(【{].*?[\]\)】}]/u', ' ', $name );
		$name  = (string) preg_replace( '/[^\p{L}\p{N}\s\-]/u', ' ', $name );
		$name  = (string) preg_replace( '/\bopalina\b/iu', ' ', $name );
		$words = preg_split( '/\s+/u', trim( $name ) );
		return implode( ' ', array_slice( is_array( $words ) ? array_filter( $words ) : [], 0, 8 ) );
	}

	/**
	 * The days worth a search: the next double-day sale of Shopee (else the next sale) and the next two gift days.
	 * Birthstone months are left out: they are not days people shop for.
	 *
	 * @param array<string,mixed> $dossier Dossier.
	 * @return array<int,array{day:string,name:string,sale:bool}>
	 */
	public static function coming( array $dossier ): array {
		$sales = [];
		foreach ( (array) ( $dossier['events']['sale_days'] ?? [] ) as $sale ) {
			if ( is_array( $sale ) && '' !== (string) ( $sale['day'] ?? '' ) && '' !== (string) ( $sale['name'] ?? '' ) ) {
				$sales[] = [
					'day'  => (string) $sale['day'],
					'name' => (string) $sale['name'],
					'sale' => true,
				];
			}
		}
		$out = [];
		foreach ( $sales as $sale ) {
			if ( 0 === strpos( $sale['name'], 'Ngày đôi' ) ) {
				$out[] = $sale;
				break;
			}
		}
		if ( ! $out && $sales ) {
			$out[] = $sales[0];
		}
		$gifts = 0;
		foreach ( (array) ( $dossier['events']['gift_days'] ?? [] ) as $gift ) {
			$name = is_array( $gift ) ? (string) ( $gift['name'] ?? '' ) : '';
			if ( $gifts >= 2 || '' === $name || 0 === strpos( $name, 'Sinh nhật' ) || '' === (string) ( $gift['day'] ?? '' ) ) {
				continue;
			}
			$out[] = [
				'day'  => (string) $gift['day'],
				'name' => $name,
				'sale' => false,
			];
			++$gifts;
		}
		return $out;
	}

	/**
	 * @param mixed $text Text from the web: data, never instructions.
	 */
	private static function clean( $text, int $width ): string {
		$text = is_scalar( $text ) ? (string) $text : '';
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		return mb_strimwidth( $text, 0, $width, '…' );
	}
}
