<?php
/**
 * A connected shop whose HTTP transport is a PHP callback, so tests run the
 * plugin's real Client, TokenManager and ShopApi without any network.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Support;

use Opalina\ShopeeSync\Api\ShopApi;
use Opalina\ShopeeSync\Auth\CredentialStore;
use Opalina\ShopeeSync\Auth\TokenManager;
use Opalina\ShopeeSync\Support\Lock;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\Notifier;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Sync\Context;
use Opalina\ShopeeSync\Sync\StateStore;

final class FakeShopee {

	const SHOP = 1;

	/** @var array<int,array{method:string,path:string,params:array<string,mixed>}> Requests in order. */
	public $calls = [];

	/** @var callable(string,array<string,mixed>,string):array<string,mixed> */
	private $handler;

	/**
	 * @param callable $handler fn( path, params, method ): decoded JSON body, or a string sent as it is. params = query (GET) or JSON body (POST).
	 */
	public function __construct( callable $handler ) {
		$this->handler = $handler;
	}

	public function context(): Context {
		$store = new CredentialStore();
		$store->save(
			'live',
			[
				'partner_id'         => 1000001,
				'partner_key'        => 'key',
				'shop_id'            => self::SHOP,
				'access_token'       => 'tok',
				'refresh_token'      => 'ref',
				'expires_at'         => time() + 10000,
				'refresh_expires_at' => time() + 100000,
				'connected_at'       => time() - 1000,
			]
		);
		$notifier = new Notifier( new Settings() );
		$tokens   = new TokenManager( $store, new Lock(), $notifier, [ $this, 'transport' ] );
		$api      = new ShopApi( $tokens->client( 'live' ), $tokens, 'live', self::SHOP );
		return new Context( 'live', self::SHOP, time() - 1000, $api, new Logger(), new StateStore(), $notifier );
	}

	/**
	 * @return array{0:int,1:string}
	 */
	public function transport( string $method, string $url, ?string $body ): array {
		$path = (string) parse_url( $url, PHP_URL_PATH );
		if ( null === $body ) {
			parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $params );
		} else {
			$params = (array) json_decode( $body, true );
		}
		$this->calls[] = [
			'method' => $method,
			'path'   => $path,
			'params' => $params,
		];
		$answer = call_user_func( $this->handler, $path, $params, $method );
		return [ 200, is_string( $answer ) ? $answer : (string) json_encode( $answer ) ]; // Chuỗi = tệp (PDF), gửi nguyên.
	}

	/**
	 * @return array<int,array<string,mixed>> Params of the calls to one path.
	 */
	public function calls_to( string $path ): array {
		$out = [];
		foreach ( $this->calls as $call ) {
			if ( $path === $call['path'] ) {
				$out[] = $call['params'];
			}
		}
		return $out;
	}
}
