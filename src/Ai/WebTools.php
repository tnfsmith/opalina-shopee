<?php
/**
 * Which web tools the AI gateway has turned on (9Router → Media Providers → Web Fetch & Search), kept a few hours so the
 * pages can say whether "Tra cứu thị trường" will work without asking the gateway each time.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ai;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class WebTools {

	const CACHE = 'opl_shopee_web_tools';

	/** Dò được thì giữ 6 giờ, không dò được thì 30 phút sau mới thử lại. */
	const FRESH  = 21600;
	const FAILED = 1800;

	/** Trang quản trị chỉ chờ chừng này giây. */
	const TIMEOUT = 8;

	/**
	 * Ask the gateway now and keep the answer.
	 *
	 * @return array{at:int,host:string,search:string[],fetch:string[],error:string}
	 */
	public static function detect( AiClient $client, string $url, int $now, int $timeout = 10 ): array {
		$found = [
			'at'     => $now,
			'host'   => strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ),
			'search' => [],
			'fetch'  => [],
			'error'  => '',
		];
		try {
			$found = array_merge( $found, $client->web_tools( $timeout ) );
		} catch ( SyncException $e ) {
			$found['error'] = false !== strpos( $e->getMessage(), 'HTTP 404' )
				? 'cổng AI không có danh sách công cụ web (/v1/models/web): 9Router bản cũ hoặc không phải 9Router. Vẫn nhập tay tên công cụ được.'
				: $e->getMessage();
		}
		set_transient( self::CACHE, $found, '' === $found['error'] ? self::FRESH : self::FAILED );
		return $found;
	}

	/**
	 * What is known about the gateway set now. With $look, it is asked when nothing is known.
	 *
	 * @return array{at:int,host:string,search:string[],fetch:string[],error:string}|array{} Empty when unknown.
	 */
	public static function known( AiConfig $config, int $now, bool $look = false ): array {
		$host = strtolower( (string) wp_parse_url( $config->url(), PHP_URL_HOST ) );
		$kept = get_transient( self::CACHE );
		if ( is_array( $kept ) && ( $kept['host'] ?? '' ) === $host && isset( $kept['search'], $kept['fetch'], $kept['at'] ) ) {
			return [
				'at'     => (int) $kept['at'],
				'host'   => $host,
				'search' => array_map( 'strval', (array) $kept['search'] ),
				'fetch'  => array_map( 'strval', (array) $kept['fetch'] ),
				'error'  => (string) ( $kept['error'] ?? '' ),
			];
		}
		if ( ! $look || ! $config->ready() ) {
			return [];
		}
		try {
			return self::detect( $config->client(), $config->url(), $now, self::TIMEOUT );
		} catch ( SyncException $e ) {
			return [];
		}
	}

	/** Forget what is known, as when the gateway changes. */
	public static function forget(): void {
		delete_transient( self::CACHE );
	}
}
