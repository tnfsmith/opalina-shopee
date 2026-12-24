<?php
/**
 * One private bucket of Cloudflare R2: put a file there, read it, make a link that works for a while. There is no way
 * to delete or list anything.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Storage;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class R2 {

	/** R2 chỉ có một vùng, tên trong chữ ký là "auto". */
	const REGION = 'auto';

	const TIMEOUT = 20;

	/** Ảnh lớn nhất plugin tự ghép ra chưa tới 2 MB. */
	const MAX_BYTES = 10485760;

	/** Tệp nhỏ để thử ghi rồi đọc lại. */
	const PROBE = 'kiem-tra-ket-noi.txt';

	/** Mã lỗi của R2 => cách sửa. */
	const PROBLEMS = [
		'SignatureDoesNotMatch' => 'Secret Access Key không đúng. Dán lại cả hai khóa của cùng một token.',
		'InvalidAccessKeyId'    => 'Access Key ID không đúng hoặc token đã bị xóa.',
		'Unauthorized'          => 'khóa không đúng, đã bị xóa, hoặc token vừa tạo chưa kịp có hiệu lực (chờ một phút rồi thử lại).',
		'AccessDenied'          => 'token không có quyền với kho này. Token cần quyền Object Read & Write và phải chọn đúng kho.',
		'NoSuchBucket'          => 'không có kho nào tên này trong tài khoản Cloudflare.',
		'NoSuchKey'             => 'tệp không còn trong kho.',
		'RequestTimeTooSkewed'  => 'đồng hồ của máy chủ website chạy sai giờ.',
	];

	/** @var string */
	private $url;

	/** @var array{0:string,1:string,2:string} */
	private $key;

	/**
	 * @param string $url https://<account>.r2.cloudflarestorage.com/<bucket>, see R2Config::address().
	 */
	public function __construct( string $url, string $id, string $secret ) {
		$this->url = $url;
		$this->key = [ self::REGION, $id, $secret ];
	}

	/**
	 * @throws SyncException When it cannot be stored.
	 */
	public function put( string $path, string $bytes, string $type ): void {
		$this->send( 'PUT', $path, $bytes, [ 'content-type' => $type ] );
	}

	/**
	 * @throws SyncException When it cannot be read.
	 */
	public function get( string $path ): string {
		return $this->send( 'GET', $path );
	}

	/** Address of a file for the owner's browser, so the website does not have to pass the picture on. */
	public function link( string $path, int $seconds = HOUR_IN_SECONDS ): string {
		return AwsV4::link( $this->address( $path ), $seconds, $this->key, time() );
	}

	/**
	 * Write something and read it again.
	 *
	 * @throws SyncException When one of the two is not possible.
	 */
	public function check(): void {
		$text = 'Opalina Shopee Sync ' . time();
		$this->put( self::PROBE, $text, 'text/plain' );
		if ( $this->get( self::PROBE ) !== $text ) {
			throw new SyncException( 'Cloudflare R2: ghi được nhưng đọc lại không đúng.' );
		}
	}

	private function address( string $path ): string {
		return $this->url . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) );
	}

	/**
	 * @param array<string,string> $headers More headers.
	 * @throws SyncException When R2 does not say yes.
	 */
	private function send( string $method, string $path, string $body = '', array $headers = [] ): string {
		$url  = $this->address( $path );
		$args = [
			'method'              => $method,
			'timeout'             => self::TIMEOUT,
			'redirection'         => 0,
			'limit_response_size' => self::MAX_BYTES,
			'headers'             => AwsV4::headers( $method, $url, $headers, $body, $this->key, time() ),
		];
		if ( 'PUT' === $method ) {
			$args['body'] = $body;
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			throw new SyncException( 'Cloudflare R2: không nối được. ' . $response->get_error_message(), true );
		}
		$code   = (int) wp_remote_retrieve_response_code( $response );
		$answer = (string) wp_remote_retrieve_body( $response );
		if ( 200 !== $code ) {
			throw new SyncException( 'Cloudflare R2: ' . self::problem( $code, $answer ), $code >= 500 || 429 === $code );
		}
		return $answer;
	}

	/** What an error answer means. Only the error code is shown: the rest of the answer may repeat the request. */
	public static function problem( int $code, string $answer ): string {
		$name = preg_match( '~<Code>([A-Za-z]{1,60})</Code>~', $answer, $found ) ? $found[1] : '';
		return self::PROBLEMS[ $name ] ?? 'trả lời mã ' . $code . ( '' !== $name ? ' (' . $name . ')' : '' ) . '.';
	}
}
