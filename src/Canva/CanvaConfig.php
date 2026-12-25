<?php
/**
 * The connection to the owner's own Canva account, through an app the owner made at canva.com/developers. Keys and
 * tokens are encrypted in the database, never shown again and only go to api.canva.com.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Canva;

use Opalina\ShopeeSync\Crypto\Vault;
use Opalina\ShopeeSync\Support\Lock;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class CanvaConfig {

	const OPTION = 'opl_shopee_canva';

	const AUTHORIZE = 'https://www.canva.com/api/oauth/authorize';

	/** Chỉ xin quyền với tệp tải lên, không xin quyền xem hay sửa thiết kế. */
	const SCOPES = 'asset:read asset:write';

	/** Làm mới khi token còn dưới 5 phút. */
	const MARGIN = 300;

	/** @var array<string,mixed> id, secret and tokens (sealed), until, at, auto, error */
	private $data;

	/** @var Vault */
	private $vault;

	public function __construct() {
		$this->load();
		$this->vault = new Vault( 'opalina-shopee-canva-v1', 'opl-canva-v1' );
	}

	private function load(): void {
		$saved      = get_option( self::OPTION, [] );
		$this->data = is_array( $saved ) ? $saved : [];
	}

	/** @param array<string,mixed> $more What changes. */
	private function store( array $more ): void {
		$this->data = $more + $this->data;
		update_option( self::OPTION, $this->data, false );
	}

	/** Client ID of the app, '' = not set up. It is no secret. */
	public function client_id(): string {
		return (string) ( $this->data['id'] ?? '' );
	}

	/** @return array<string,string> Empty = none, or it can no longer be decrypted. */
	private function open( string $key ): array {
		try {
			return empty( $this->data[ $key ] ) ? [] : array_map( 'strval', $this->vault->unseal( (string) $this->data[ $key ] ) );
		} catch ( SyncException $e ) {
			return [];
		}
	}

	/** Are the keys of the app there? */
	public function has_app(): bool {
		return '' !== $this->client_id() && $this->open( 'secret' );
	}

	/** Has the owner let the app into the Canva account? */
	public function connected(): bool {
		return $this->has_app() && '' === $this->problem() && $this->open( 'tokens' );
	}

	public function connected_at(): int {
		return (int) ( $this->data['at'] ?? 0 );
	}

	/** Why the connection stopped working, '' = it did not. */
	public function problem(): string {
		return (string) ( $this->data['error'] ?? '' );
	}

	/** Do new photos go to Canva by themselves? */
	public function auto(): bool {
		return ! empty( $this->data['auto'] );
	}

	public function set_auto( bool $on ): void {
		$this->store( [ 'auto' => $on ] );
	}

	/**
	 * @param string $id     Client ID.
	 * @param string $secret Client secret, '' = keep the one that is there.
	 * @throws SyncException When something is not usable.
	 */
	public function save_app( string $id, string $secret ): void {
		$id     = trim( $id );
		$secret = trim( $secret );
		if ( ! preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $id ) ) {
			throw new SyncException( 'Chưa lưu: Client ID không đúng. Chép ở trang Outside Canva → Configuration của ứng dụng.' );
		}
		if ( ( '' !== $secret || ! $this->open( 'secret' ) ) && ! preg_match( '/^[\x21-\x7E]{20,200}$/', $secret ) ) {
			throw new SyncException( 'Chưa lưu: cần Client secret. Bấm Generate secret ở trang ứng dụng Canva rồi dán vào đây.' );
		}
		$this->store(
			[
				'id'     => $id,
				'secret' => '' !== $secret ? $this->vault->seal( [ 'secret' => $secret ] ) : $this->data['secret'],
				'tokens' => '', // Ứng dụng khác thì phải cho phép lại.
				'error'  => '',
				'at'     => 0,
			]
		);
	}

	public static function forget(): void {
		delete_option( self::OPTION );
	}

	/** Where Canva sends the owner back to. Written without "?", because Canva compares it letter by letter. */
	public static function redirect_url(): string {
		return rest_url( CanvaReturn::NS . CanvaReturn::ROUTE );
	}

	/**
	 * Page of Canva where the owner allows the app.
	 *
	 * @param string $verifier Secret of this one attempt, 43 to 128 letters.
	 */
	public function authorize_url( string $state, string $verifier ): string {
		return self::AUTHORIZE . '?' . http_build_query(
			[
				'code_challenge'        => self::challenge( $verifier ),
				'code_challenge_method' => 's256',
				'scope'                 => self::SCOPES,
				'response_type'         => 'code',
				'client_id'             => $this->client_id(),
				'state'                 => $state,
				'redirect_uri'          => self::redirect_url(),
			],
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	public static function challenge( string $verifier ): string {
		return rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- cách viết của PKCE (RFC 7636).
	}

	/**
	 * The owner said yes: turn the code into tokens.
	 *
	 * @throws SyncException When Canva refuses.
	 */
	public function accept( string $code, string $verifier ): void {
		$this->take(
			[
				'grant_type'    => 'authorization_code',
				'code'          => $code,
				'code_verifier' => $verifier,
				'redirect_uri'  => self::redirect_url(),
			]
		);
		$this->store(
			[
				'at'    => time(),
				'error' => '',
			]
		);
	}

	/**
	 * The token there is, when it still works for a while.
	 *
	 * @phpstan-impure
	 */
	private function fresh(): string {
		return (int) ( $this->data['until'] ?? 0 ) > time() + self::MARGIN ? ( $this->open( 'tokens' )['access'] ?? '' ) : '';
	}

	/**
	 * A token that works now. Every renewal also changes the refresh token, so only one process does it at a time.
	 *
	 * @throws SyncException When there is no connection.
	 */
	public function token( Lock $lock ): string {
		if ( ! $this->connected() ) {
			throw new SyncException( 'Chưa nối với Canva, hoặc kết nối đã hết hiệu lực. Nối lại ở Ghép 2 sàn → Trang trí → Ảnh tách nền.' );
		}
		$token = $this->fresh();
		if ( '' !== $token ) {
			return $token;
		}
		if ( ! $lock->acquire( 'canva_token', 90, 15 ) ) {
			throw new SyncException( 'Đang làm mới kết nối Canva ở nơi khác. Thử lại sau ít phút.', true );
		}
		try {
			wp_cache_delete( self::OPTION, 'options' );
			$this->load();
			if ( '' === $this->fresh() ) {
				$this->take(
					[
						'grant_type'    => 'refresh_token',
						'refresh_token' => $this->open( 'tokens' )['refresh'] ?? '',
					]
				);
			}
			return $this->open( 'tokens' )['access'] ?? '';
		} catch ( SyncException $e ) {
			if ( ! $e->is_retryable() ) {
				$this->store( [ 'error' => $e->getMessage() ] );
			}
			throw $e;
		} finally {
			$lock->release( 'canva_token' );
		}
	}

	/**
	 * @param array<string,string> $ask Form for the token address.
	 * @throws SyncException When Canva refuses.
	 */
	private function take( array $ask ): void {
		$data   = CanvaClient::tokens( $this->client_id(), $this->open( 'secret' )['secret'] ?? '', $ask );
		$access = is_string( $data['access_token'] ?? null ) ? $data['access_token'] : '';
		$again  = is_string( $data['refresh_token'] ?? null ) ? $data['refresh_token'] : '';
		if ( '' === $access || '' === $again ) {
			throw new SyncException( 'Canva: câu trả lời không có token.' );
		}
		$this->store(
			[
				'tokens' => $this->vault->seal(
					[
						'access'  => $access,
						'refresh' => $again,
					]
				),
				'until'  => time() + max( 60, (int) ( $data['expires_in'] ?? 14400 ) ),
			]
		);
	}
}
