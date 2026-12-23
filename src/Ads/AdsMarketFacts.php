<?php
/**
 * Turns what the web search and the Tavily research brought into facts the analysis can use: prices of similar goods,
 * what rivals do, who buys and why, what is wanted this year and next, and what Shopee or the state changes for the ads.
 * The AI reads the pages, the plugin checks it: a price that is not in the text it read, or a source nobody found, is
 * thrown away.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

use Opalina\ShopeeSync\Ai\AiBudget;
use Opalina\ShopeeSync\Ai\AiClient;
use Opalina\ShopeeSync\Ai\AiWriter;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AdsMarketFacts {

	const OPTION = 'opl_shopee_market_facts_';

	const ANSWER_TOKENS = 11000;

	const MAX_PRODUCTS  = 6;
	const MAX_DEMAND    = 5;
	const MAX_OCCASIONS = 5;
	const MAX_AUDIENCE  = 4;
	const MAX_POLICY    = 8;

	/** Trang của Shopee và của cơ quan nhà nước: quy định đọc ở đây thì tin được, nơi khác phải kiểm tra lại. */
	const OFFICIAL = [ 'shopee.vn', 'gov.vn', 'chinhphu.vn' ];

	/** Giá phổ biến cách giá shop quá chừng này lần thì nhiều khả năng là món khác. */
	const FAR = 5;

	/**
	 * The facts for a market section: kept while the search and the research are the same, else read again by the AI.
	 *
	 * @param array<string,mixed> $dossier AdsDossier::build() with "market".
	 * @return array<string,mixed> read(), [] = nothing to read.
	 * @throws SyncException When the AI gave no usable answer.
	 */
	public static function for_dossier( AiClient $client, int $shop_id, array $dossier, int $now ): array {
		$material = self::material( $dossier );
		if ( ! $material ) {
			return [];
		}
		$text = (string) wp_json_encode( $material, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
		$hash = md5( $text . AdsPrompt::market() );
		$kept = get_option( self::OPTION . $shop_id, [] );
		if ( is_array( $kept ) && ( $kept['hash'] ?? '' ) === $hash && is_array( $kept['facts'] ?? null ) ) {
			return $kept['facts'];
		}
		$system = AdsPrompt::market();
		$room   = $client->budget()->context() - $client->budget()->thinking() - self::ANSWER_TOKENS - AiBudget::RESERVE - AiBudget::tokens( $system );
		$ask    = "Rút ra các ý có nguồn từ tư liệu dưới đây.\n\n<tu_lieu>\n" . self::fit( $material, $room ) . "\n</tu_lieu>";
		$answer = AiWriter::json( $client->chat( $system, $ask, self::ANSWER_TOKENS, $client->budget()->timeout() + AdsAdvisor::MORE_SECONDS ) );
		$facts  = self::read( $answer, $dossier );
		if ( $facts ) {
			$facts = [ 'day' => Time::format( $now, 'Y-m-d' ) ] + $facts;
			update_option(
				self::OPTION . $shop_id,
				[
					'hash'  => $hash,
					'facts' => $facts,
				],
				false
			);
		}
		return $facts;
	}

	/**
	 * The facts of the last look, for an outside agent. Nothing is asked here.
	 *
	 * @param array<string,mixed> $dossier Dossier with "market".
	 * @return array<string,mixed>
	 */
	public static function kept( int $shop_id, array $dossier ): array {
		$kept     = get_option( self::OPTION . $shop_id, [] );
		$material = self::material( $dossier );
		$text     = (string) wp_json_encode( $material, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
		return $material && is_array( $kept ) && md5( $text . AdsPrompt::market() ) === ( $kept['hash'] ?? '' ) && is_array( $kept['facts'] ?? null ) ? $kept['facts'] : [];
	}

	/**
	 * What the AI reads: only market pages and the shop's own names and prices, no numbers of the ads (pure).
	 *
	 * @param array<string,mixed> $dossier Dossier with "market".
	 * @return array<string,mixed> [] = no search and no research.
	 */
	public static function material( array $dossier ): array {
		$market = (array) ( $dossier['market'] ?? [] );
		$found  = [];
		foreach ( array_merge( AdsMarket::KINDS, [ 'research' ] ) as $kind ) {
			if ( ! empty( $market[ $kind ] ) ) {
				$found[ $kind ] = $market[ $kind ];
			}
		}
		if ( ! $found ) {
			return [];
		}
		$goods = [];
		$ids   = array_unique( array_merge( array_keys( (array) ( $market['products'] ?? [] ) ), AdsMarket::picked( $dossier, self::MAX_PRODUCTS ) ) );
		foreach ( array_slice( $ids, 0, self::MAX_PRODUCTS ) as $id ) {
			$product = $dossier['products'][ $id ] ?? null;
			if ( is_array( $product ) ) {
				$goods[ $id ] = array_filter(
					[
						'name'      => (string) ( $product['name'] ?? '' ),
						'line'      => (string) ( $product['line'] ?? '' ),
						'price_min' => (int) ( $product['price_min'] ?? 0 ),
						'price_max' => (int) ( $product['price_max'] ?? 0 ),
					]
				);
			}
		}
		return [ 'san_pham_cua_shop' => $goods ] + $found;
	}

	/**
	 * The material as text; long page excerpts are cut first when the context is small, then the research (pure).
	 *
	 * @param array<string,mixed> $material material().
	 */
	private static function fit( array $material, int $tokens ): string {
		$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
		$text  = (string) wp_json_encode( $material, $flags );
		foreach ( [ 300, 120 ] as $width ) {
			if ( AiBudget::tokens( $text ) <= $tokens ) {
				break;
			}
			foreach ( AdsMarket::KINDS as $kind ) {
				foreach ( (array) ( $material[ $kind ] ?? [] ) as $key => $row ) {
					foreach ( (array) ( $row['sources'] ?? [] ) as $i => $source ) {
						$material[ $kind ][ $key ]['sources'][ $i ]['snippet'] = mb_strimwidth( (string) ( $source['snippet'] ?? '' ), 0, $width, '…' );
					}
				}
			}
			$text = (string) wp_json_encode( $material, $flags );
		}
		foreach ( [ 2000, 900 ] as $width ) {
			if ( AiBudget::tokens( $text ) <= $tokens || empty( $material['research'] ) ) {
				break;
			}
			$material['research'] = AdsResearch::shorter( $material['research'], $width );
			$text                 = (string) wp_json_encode( $material, $flags );
		}
		return $text;
	}

	/**
	 * Check the facts against what was read (pure).
	 *
	 * @param array<string,mixed> $answer  Answer of the AI.
	 * @param array<string,mixed> $dossier Dossier with "market".
	 * @return array<string,mixed> products, policy, demand, occasions, audience, conflicts, unknown, checked{kept,dropped}; [] = nothing left.
	 */
	public static function read( array $answer, array $dossier ): array {
		$market  = (array) ( $dossier['market'] ?? [] );
		$web     = AdsMarket::urls( $market );
		$prices  = self::numbers( self::words( $market ) );
		$kept    = 0;
		$dropped = 0;
		$out     = [];
		foreach ( self::rows( $answer['products'] ?? null ) as $row ) {
			$id      = is_numeric( $row['item_id'] ?? null ) ? (int) $row['item_id'] : 0;
			$product = $dossier['products'][ $id ] ?? null;
			if ( ! is_array( $product ) || isset( $out['products'][ $id ] ) || count( $out['products'] ?? [] ) >= self::MAX_PRODUCTS ) {
				continue;
			}
			$price = self::price( (array) ( is_array( $row['price'] ?? null ) ? $row['price'] : [] ), self::sources( $row['price_sources'] ?? $row['sources'] ?? null, $web ), $prices, $product );
			$fact  = [];
			if ( isset( $price['low'] ) ) {
				$fact['price'] = $price;
				++$kept;
			} elseif ( $price ) {
				++$dropped;
			}
			$sources = self::sources( $row['sources'] ?? null, $web );
			$said    = array_filter(
				[
					'compare' => self::text( $row['compare'] ?? '', 500 ),
					'rivals'  => self::texts( $row['rivals'] ?? null, 5, 250 ),
					'buyers'  => self::text( $row['buyers'] ?? '', 400 ),
					'words'   => self::texts( $row['words'] ?? null, 8, 60 ),
				]
			);
			if ( $said && $sources ) {
				$fact += $said + [ 'sources' => $sources ];
				++$kept;
			} elseif ( $said ) {
				++$dropped;
			}
			if ( $fact ) {
				$out['products'][ $id ] = $fact;
			}
		}
		foreach ( self::rows( $answer['policy'] ?? null ) as $row ) {
			if ( '' === self::text( $row['title'] ?? '', 200 ) || count( $out['policy'] ?? [] ) >= self::MAX_POLICY ) {
				continue;
			}
			$fact = self::policy( $row, self::sources( $row['sources'] ?? null, $web ), $prices );
			if ( $fact ) {
				$out['policy'][] = $fact;
				++$kept;
			} else {
				++$dropped;
			}
		}
		$shapes = [
			'demand'    => [ self::MAX_DEMAND, 'line', [ 'line', 'now', 'next_year' ] ],
			'occasions' => [ self::MAX_OCCASIONS, 'name', [ 'day', 'name', 'buy', 'start' ] ],
			'audience'  => [ self::MAX_AUDIENCE, 'who', [ 'who', 'why', 'worry', 'look' ] ],
		];
		foreach ( $shapes as $kind => [ $most, $main, $keys ] ) {
			foreach ( self::rows( $answer[ $kind ] ?? null ) as $row ) {
				$fact = [];
				foreach ( $keys as $key ) {
					$fact[ $key ] = self::text( $row[ $key ] ?? '', 500 );
				}
				$fact    = array_filter( $fact );
				$sources = self::sources( $row['sources'] ?? null, $web );
				if ( empty( $fact[ $main ] ) || count( $fact ) < 2 || count( $out[ $kind ] ?? [] ) >= $most ) {
					continue;
				}
				if ( ! $sources ) {
					++$dropped;
					continue;
				}
				++$kept;
				$out[ $kind ][] = $fact + [ 'sources' => $sources ];
			}
		}
		if ( ! $out ) {
			return [];
		}
		foreach ( [ 'conflicts', 'unknown' ] as $kind ) {
			$lines = array_values( array_filter( self::texts( $answer[ $kind ] ?? null, 6, 300 ), [ self::class, 'is_about_market' ] ) );
			if ( $lines ) {
				$out[ $kind ] = $lines;
			}
		}
		$out['checked'] = [
			'kept'    => $kept,
			'dropped' => $dropped,
		];
		return $out;
	}

	/**
	 * A rule, a fee, a tax or a piece of news, only with numbers the text really held.
	 *
	 * @param array<string,mixed> $row     Answer of the AI.
	 * @param string[]            $sources Pages.
	 * @param int[]               $known   numbers() of everything read.
	 * @return array<string,mixed> title, day, means, do, official, sources; [] = not proved.
	 */
	private static function policy( array $row, array $sources, array $known ): array {
		$title = self::text( $row['title'] ?? '', 200 );
		if ( ! $sources || ! self::is_read( $title, $known ) ) {
			return [];
		}
		$fact = [];
		foreach ( [ 'means', 'do' ] as $key ) {
			$text = self::text( $row[ $key ] ?? '', 500 );
			if ( '' !== $text && self::is_read( $text, $known ) ) {
				$fact[ $key ] = $text;
			}
		}
		if ( ! $fact ) {
			return [];
		}
		$day = self::text( $row['day'] ?? '', 10 );
		return [ 'title' => $title ]
			+ ( 1 === preg_match( '/^20\d{2}-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\d|3[01])$/D', $day ) ? [ 'day' => $day ] : [] )
			+ $fact
			+ [
				'official' => (bool) array_filter( $sources, [ self::class, 'is_official' ] ),
				'sources'  => $sources,
			];
	}

	/** Is this a page of Shopee or of the state? */
	public static function is_official( string $url ): bool {
		$host = mb_strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		foreach ( self::OFFICIAL as $site ) {
			if ( $host === $site || substr( $host, -strlen( $site ) - 1 ) === '.' . $site ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Are the percents and the amounts of this text in what was read? Dates, years and small counts are left aside.
	 *
	 * @param int[] $known numbers() of everything read.
	 */
	private static function is_read( string $text, array $known ): bool {
		$text = (string) preg_replace( '#\b\d{1,2}/\d{1,2}(?:/\d{2,4})?\b|\b\d{1,2}/\d{4}\b#u', ' ', $text );
		preg_match_all( '/(\d[\d.,]*\d|\d)\s*%/u', $text, $percents );
		foreach ( self::numbers( implode( ' ; ', $percents[1] ) ) as $number ) {
			if ( ! self::has( $known, $number ) ) {
				return false;
			}
		}
		preg_match_all( '/(\d[\d.,]*\d|\d)\s*(triệu|tr(?!\p{L})|nghìn|ngàn|k(?!\p{L}))?(?!\s*%)/iu', $text, $found, PREG_SET_ORDER );
		foreach ( $found as $m ) {
			$values = self::numbers( $m[0] );
			$value  = $values ? max( $values ) : 0;
			if ( $value > AdsEvidence::SMALL && ! ( $value >= 2020 && $value <= 2040 ) && ! array_filter(
				$values,
				static function ( int $one ) use ( $known ): bool {
					return self::has( $known, $one );
				}
			) ) {
				return false;
			}
		}
		return true;
	}

	/** Lines about how the material is written down tell the owner nothing about the market. */
	private static function is_about_market( string $line ): bool {
		return 1 !== preg_match( '/\b(?:research|market|facts)\.|\bsources?\b|\btu_lieu\b|san_pham_cua_shop|trường\s+["“”\']?n\b/iu', $line );
	}

	/**
	 * Prices of similar goods next to the shop's own, only numbers the text really held.
	 *
	 * @param array<string,mixed> $price   low, common, high of the AI.
	 * @param string[]            $sources Pages.
	 * @param int[]               $known   numbers() of everything read.
	 * @param array<string,mixed> $product Product of the shop.
	 * @return array<string,mixed> low, common, high, shop, shop_percent, doubt, sources; without "low" = nothing of it could be proved.
	 */
	private static function price( array $price, array $sources, array $known, array $product ): array {
		$out = [];
		foreach ( [ 'low', 'common', 'high' ] as $key ) {
			$value = is_numeric( $price[ $key ] ?? null ) ? (int) round( (float) $price[ $key ] ) : 0;
			if ( $value > 0 ) {
				$out[ $key ] = $value;
			}
		}
		if ( ! $out ) {
			return [];
		}
		foreach ( $out as $key => $value ) {
			if ( $value < AdsMarket::PRICE_MIN || $value > AdsMarket::PRICE_MAX || ! self::has( $known, $value ) ) {
				unset( $out[ $key ] );
			}
		}
		if ( ! $out || ! $sources ) {
			return [ 'refused' => true ];
		}
		$low    = min( $out );
		$high   = max( $out );
		$common = isset( $out['common'] ) && $out['common'] >= $low && $out['common'] <= $high ? $out['common'] : null;
		$made   = [
			'low'  => $low,
			'high' => $high,
		] + ( null !== $common ? [ 'common' => $common ] : [] );
		$shop   = AdsDiagnosis::price( $product );
		$middle = $common ?? (int) round( ( $low + $high ) / 2 );
		if ( $shop > 0 ) {
			$made['shop'] = $shop;
			if ( $shop > $middle * self::FAR || $middle > $shop * self::FAR ) {
				$made['doubt'] = 'Chênh quá xa giá của shop, nhiều khả năng là món khác chất liệu: đừng dùng để so giá.';
			} elseif ( null !== $common ) {
				$made['shop_percent'] = (int) round( $shop * 100 / $common );
			}
		}
		return $made + [ 'sources' => $sources ];
	}

	/**
	 * Every price-like number of a text in đồng (pure): "200.000", "1,2 triệu", "199k", and both ends of "200 – 400 nghìn".
	 *
	 * @return int[] Sorted.
	 */
	public static function numbers( string $text ): array {
		$out = [];
		preg_match_all( '/(\d[\d.,]*\d|\d)(?:\s*(?:-|–|—|đến|tới)\s*(\d[\d.,]*\d|\d))?\s*(triệu|tr(?!\p{L})|nghìn|ngàn|k(?!\p{L}))?/iu', $text, $found, PREG_SET_ORDER );
		foreach ( $found as $m ) {
			$unit = mb_strtolower( $m[3] ?? '' );
			foreach ( [ $m[1], $m[2] ?? '' ] as $digits ) {
				if ( '' === $digits ) {
					continue;
				}
				$plain = (int) preg_replace( '/\D/', '', $digits );
				if ( in_array( $unit, [ 'triệu', 'tr' ], true ) ) {
					$out[] = (int) round( (float) str_replace( ',', '.', $digits ) * 1000000 );
				} elseif ( '' !== $unit ) {
					$out[] = $plain * 1000;
				}
				$out[] = $plain;
			}
		}
		$out = array_values( array_unique( array_filter( $out ) ) );
		sort( $out );
		return $out;
	}

	/**
	 * @param int[] $known Numbers.
	 */
	private static function has( array $known, int $value ): bool {
		foreach ( $known as $number ) {
			if ( abs( $number - $value ) <= $value * 0.005 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * All words of the market section, to look numbers up in.
	 *
	 * @param array<string,mixed> $market Section "market".
	 */
	private static function words( array $market ): string {
		unset( $market['facts'] );
		$out = [];
		array_walk_recursive(
			$market,
			static function ( $value, $key ) use ( &$out ): void {
				if ( 'url' !== $key && is_scalar( $value ) ) {
					$out[] = (string) $value;
				}
			}
		);
		return implode( "\n", $out );
	}

	/**
	 * @param mixed                $value Addresses.
	 * @param array<string,string> $web   AdsMarket::urls().
	 * @return string[] Only pages that were found.
	 */
	private static function sources( $value, array $web ): array {
		$out = [];
		foreach ( is_array( $value ) ? $value : [ $value ] as $url ) {
			$url = is_string( $url ) ? trim( $url ) : '';
			if ( isset( $web[ $url ] ) && ! in_array( $url, $out, true ) && count( $out ) < 4 ) {
				$out[] = $url;
			}
		}
		return $out;
	}

	/**
	 * @param mixed $value Value.
	 * @return array<int,array<string,mixed>>
	 */
	private static function rows( $value ): array {
		return is_array( $value ) ? array_values( array_filter( $value, 'is_array' ) ) : [];
	}

	/**
	 * @param mixed $value Text.
	 */
	private static function text( $value, int $max ): string {
		return is_scalar( $value ) ? mb_substr( trim( sanitize_textarea_field( (string) $value ) ), 0, $max ) : '';
	}

	/**
	 * @param mixed $value Texts.
	 * @return string[]
	 */
	private static function texts( $value, int $count, int $max ): array {
		$out = [];
		foreach ( is_array( $value ) ? $value : [ $value ] as $line ) {
			$line = self::text( $line, $max );
			if ( '' !== $line && count( $out ) < $count ) {
				$out[] = $line;
			}
		}
		return $out;
	}
}
