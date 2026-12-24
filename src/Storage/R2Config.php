<?php
/**
 * Where the bucket is and the keys to it. The keys are encrypted in the database, never shown again and only go to
 * Cloudflare as a signature.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Storage;

use Opalina\ShopeeSync\Crypto\Vault;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class R2Config {

	const OPTION = 'opl_shopee_r2';

	/** @var array<string,mixed> url, keys (sealed), ok (the last check went well), at (time of that check) */
	private $data;

	/** @var Vault */
	private $vault;

	public function __construct() {
		$saved       = get_option( self::OPTION, [] );
		$this->data  = is_array( $saved ) ? $saved : [];
		$this->vault = new Vault( 'opalina-shopee-r2-v1', 'opl-r2-v1' );
	}

	/**
	 * The "S3 API" address on the page of a bucket, account and bucket in one.
	 *
	 * @param string $typed What was pasted.
	 * @return string '' when it is not the address of a bucket at Cloudflare.
	 */
	public static function address( string $typed ): string {
		$typed = rtrim( trim( $typed ), '/' );
		return preg_match( '~^(?:https://)?([a-f0-9]{32}(?:\.[a-z]{2,10})?\.r2\.cloudflarestorage\.com/[a-z0-9][a-z0-9-]{1,61}[a-z0-9])$~', $typed, $found ) ? 'https://' . $found[1] : '';
	}

	/** Address of the bucket, '' = not set up. */
	public function url(): string {
		return (string) ( $this->data['url'] ?? '' );
	}

	public function bucket(): string {
		return basename( $this->url() );
	}

	/** When the last check went well, 0 = it did not. */
	public function checked_at(): int {
		return empty( $this->data['ok'] ) ? 0 : (int) ( $this->data['at'] ?? 0 );
	}

	/** The bucket, null = not set up or never reached. */
	public function client(): ?R2 {
		return $this->checked_at() ? $this->open() : null;
	}

	private function open(): ?R2 {
		$keys = $this->keys();
		return $keys && '' !== $this->url() ? new R2( $this->url(), $keys[0], $keys[1] ) : null;
	}

	/**
	 * @return string[] Access key id and secret, [] = none, or they can no longer be decrypted.
	 */
	private function keys(): array {
		if ( empty( $this->data['keys'] ) ) {
			return [];
		}
		try {
			$open = $this->vault->unseal( (string) $this->data['keys'] );
		} catch ( SyncException $e ) {
			return [];
		}
		return [ (string) ( $open['id'] ?? '' ), (string) ( $open['secret'] ?? '' ) ];
	}

	/** Last characters of the access key id, to tell which token is in use. */
	public function tail(): string {
		return substr( $this->keys()[0] ?? '', -4 );
	}

	/**
	 * @param string $id     Access Key ID, '' = keep both keys.
	 * @param string $secret Secret Access Key.
	 * @return bool It is another bucket than before.
	 * @throws SyncException When something is not usable.
	 */
	public function save( string $url, string $id, string $secret ): bool {
		$url    = self::address( $url );
		$id     = trim( $id );
		$secret = trim( $secret );
		if ( '' === $url ) {
			throw new SyncException( 'Chưa lưu: địa chỉ kho không đúng. Chép dòng S3 API ở trang Settings của kho, có dạng https://….r2.cloudflarestorage.com/ten-kho.' );
		}
		if ( '' !== $id || '' !== $secret || ! $this->keys() ) {
			if ( ! preg_match( '/^[A-Za-z0-9]{16,128}$/', $id ) || ! preg_match( '~^[A-Za-z0-9/+=]{32,128}$~', $secret ) ) {
				throw new SyncException( 'Chưa lưu: cần cả Access Key ID và Secret Access Key, chép ở mục dành cho S3 khi vừa tạo token.' );
			}
			$this->data['keys'] = $this->vault->seal(
				[
					'id'     => $id,
					'secret' => $secret,
				]
			);
		}
		$other             = $this->url() !== $url;
		$this->data['url'] = $url;
		$this->data['ok']  = false;
		update_option( self::OPTION, $this->data, false );
		return $other;
	}

	/**
	 * Try the bucket, and use it from now on when it answers.
	 *
	 * @throws SyncException When it does not work.
	 */
	public function check(): void {
		$client = $this->open();
		if ( ! $client ) {
			throw new SyncException( 'Chưa có khóa, hoặc khóa đã lưu không còn đọc được. Dán lại cả hai khóa.' );
		}
		$this->data['ok'] = false;
		$this->data['at'] = time();
		try {
			$client->check();
			$this->data['ok'] = true;
		} finally {
			update_option( self::OPTION, $this->data, false );
		}
	}

	public static function forget(): void {
		delete_option( self::OPTION );
	}
}
