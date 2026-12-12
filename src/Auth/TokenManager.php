<?php
/**
 * Access-token lifecycle. Refresh tokens are single-use, so every refresh
 * happens under a lock and re-reads the stored credentials first.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Auth;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Api\Client;
use Opalina\ShopeeSync\Support\Lock;
use Opalina\ShopeeSync\Support\Notifier;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class TokenManager {

	/** Làm mới khi access token còn dưới 10 phút. */
	const REFRESH_MARGIN = 600;

	const REFRESH_TOKEN_TTL = 2592000;

	/** @var CredentialStore */
	private $store;

	/** @var Lock */
	private $lock;

	/** @var Notifier */
	private $notifier;

	/** @var callable|null */
	private $transport;

	public function __construct( CredentialStore $store, Lock $lock, Notifier $notifier, ?callable $transport = null ) {
		$this->store     = $store;
		$this->lock      = $lock;
		$this->notifier  = $notifier;
		$this->transport = $transport;
	}

	/**
	 * @param array<string,mixed>|null $creds Credentials (loaded when null).
	 */
	public function client( string $env, ?array $creds = null ): Client {
		$creds = $creds ?? $this->store->get( $env );
		return new Client( $env, (int) $creds['partner_id'], (string) $creds['partner_key'], $this->transport );
	}

	/**
	 * Credentials with a usable access token.
	 *
	 * @param string $failed_token Token Shopee just rejected (forces a refresh if still current).
	 * @return array<string,mixed>
	 * @throws SyncException When not connected or the refresh fails.
	 */
	public function valid_credentials( string $env, string $failed_token = '' ): array {
		$creds = $this->store->get( $env );
		self::assert_connected( $creds );
		if ( ! $this->needs_refresh( $creds, $failed_token ) ) {
			return $creds;
		}
		if ( ! $this->lock->acquire( 'token_' . $env, 90, 20 ) ) {
			throw new SyncException( 'Một tiến trình khác đang làm mới token Shopee. Sẽ thử lại sau.', true );
		}
		try {
			$creds = $this->store->get( $env, true );
			self::assert_connected( $creds );
			if ( ! $this->needs_refresh( $creds, $failed_token ) ) {
				return $creds;
			}
			try {
				$data = $this->client( $env, $creds )->auth_post(
					'/api/v2/auth/access_token/get',
					[
						'refresh_token' => (string) $creds['refresh_token'],
						'shop_id'       => (int) $creds['shop_id'],
						'partner_id'    => (int) $creds['partner_id'],
					]
				);
			} catch ( ApiException $e ) {
				if ( ! $e->is_retryable() ) {
					$this->mark_auth_error( $env, $creds, 'Làm mới token thất bại: ' . $e->getMessage() );
					throw $e;
				}
				// Lỗi tạm thời: dùng tiếp token cũ nếu nó còn hạn.
				if ( '' === $failed_token && (int) $creds['expires_at'] > time() + 30 ) {
					return $creds;
				}
				throw $e;
			}
			$creds = array_merge(
				$creds,
				self::parse_tokens( $data, (int) $creds['shop_id'] ),
				[
					'auth_error'    => '',
					'auth_error_at' => 0,
				]
			);
			$this->store->save( $env, $creds );
			return $creds;
		} finally {
			$this->lock->release( 'token_' . $env );
		}
	}

	/**
	 * Exchange the authorization code for the first token pair.
	 *
	 * @return array<string,mixed>
	 * @throws SyncException When the exchange fails.
	 */
	public function exchange_code( string $env, string $code, int $shop_id ): array {
		if ( ! $this->lock->acquire( 'token_' . $env, 90, 20 ) ) {
			throw new SyncException( 'Một tiến trình khác đang làm mới token Shopee. Thử kết nối lại sau ít phút.' );
		}
		try {
			$creds = $this->store->get( $env, true );
			if ( ! CredentialStore::has_partner( $creds ) ) {
				throw new SyncException( 'Chưa có Partner ID và Partner Key.' );
			}
			$data  = $this->client( $env, $creds )->auth_post(
				'/api/v2/auth/token/get',
				[
					'code'       => $code,
					'shop_id'    => $shop_id,
					'partner_id' => (int) $creds['partner_id'],
				]
			);
			$creds = array_merge(
				$creds,
				self::parse_tokens( $data, $shop_id ),
				[
					'connected_at'  => time(),
					'auth_error'    => '',
					'auth_error_at' => 0,
				]
			);
			$this->store->save( $env, $creds );
			$this->notifier->clear( 'auth' );
			return $creds;
		} finally {
			$this->lock->release( 'token_' . $env );
		}
	}

	/**
	 * @param array<string,mixed> $data Token response.
	 * @return array{access_token:string,refresh_token:string,expires_at:int,refresh_expires_at:int,shop_id:int}
	 * @throws SyncException When the response is incomplete.
	 */
	public static function parse_tokens( array $data, int $shop_id ): array {
		$src = isset( $data['access_token'] ) ? $data : ( is_array( $data['response'] ?? null ) ? $data['response'] : $data );

		$access  = $src['access_token'] ?? null;
		$refresh = $src['refresh_token'] ?? null;
		$expire  = $src['expire_in'] ?? null;
		if ( ! is_string( $access ) || '' === $access || strlen( $access ) > 1024
			|| ! is_string( $refresh ) || '' === $refresh || strlen( $refresh ) > 1024
			|| ! is_numeric( $expire ) || (int) $expire < 60 || (int) $expire > self::REFRESH_TOKEN_TTL
			|| $shop_id < 1 ) {
			throw new SyncException( 'Shopee trả token thiếu hoặc sai định dạng. Hãy kết nối lại shop.' );
		}
		if ( isset( $src['shop_id'] ) && (int) $src['shop_id'] !== $shop_id ) {
			throw new SyncException( 'Token Shopee trả về không khớp shop đang kết nối.' );
		}
		if ( isset( $src['shop_id_list'] ) && is_array( $src['shop_id_list'] ) && $src['shop_id_list']
			&& ! in_array( $shop_id, array_map( 'intval', $src['shop_id_list'] ), true ) ) {
			throw new SyncException( 'Token Shopee trả về không khớp shop đang kết nối.' );
		}
		$now = time();
		return [
			'access_token'       => $access,
			'refresh_token'      => $refresh,
			'expires_at'         => $now + (int) $expire,
			'refresh_expires_at' => $now + self::REFRESH_TOKEN_TTL,
			'shop_id'            => $shop_id,
		];
	}

	/**
	 * @param array<string,mixed> $creds Credentials.
	 */
	private function needs_refresh( array $creds, string $failed_token ): bool {
		if ( '' !== $failed_token ) {
			return hash_equals( (string) $creds['access_token'], $failed_token );
		}
		return (int) $creds['expires_at'] <= time() + self::REFRESH_MARGIN;
	}

	/**
	 * @param array<string,mixed> $creds Credentials.
	 * @throws SyncException When not connected.
	 */
	private static function assert_connected( array $creds ): void {
		if ( ! CredentialStore::is_connected( $creds ) ) {
			throw new SyncException( 'Shop chưa được kết nối với Shopee.' );
		}
		if ( '' !== (string) $creds['auth_error'] ) {
			throw new SyncException( 'Kết nối Shopee đang lỗi: ' . $creds['auth_error'] );
		}
	}

	/**
	 * @param array<string,mixed> $creds Credentials.
	 */
	public function mark_auth_error( string $env, array $creds, string $message ): void {
		$creds['auth_error']    = $message;
		$creds['auth_error_at'] = time();
		try {
			$this->store->save( $env, $creds );
		} catch ( SyncException $e ) {
			unset( $e ); // Đã có cảnh báo bên dưới.
		}
		$this->notifier->alert( 'auth', 'Kết nối Shopee (' . $env . ') bị gián đoạn: ' . $message . ' Vào Shopee Sync → Cài đặt và bấm "Kết nối lại / gia hạn" để kết nối lại.' );
	}
}
