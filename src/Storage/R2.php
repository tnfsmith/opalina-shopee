<?php
/**
 * One private bucket of Cloudflare R2: put a file there, read it, see which files are there, make a link that works for a
 * while. There is no way to delete anything.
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

	/** Video và ảnh gốc nặng hơn: mỗi giây tính chừng này byte để đặt giờ chờ. */
	const SLOWEST = 524288;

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
	 * @param string $url https://<account>.r2.cloudflarestorage.com/<bucket>, see R2Stores::address().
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
	 * @param int $most The file is not larger than this.
	 * @throws SyncException When it cannot be read.
	 */
	public function get( string $path, int $most = self::MAX_BYTES ): string {
		return $this->send( 'GET', $path, '', [], $most );
	}

	/**
	 * Up to a thousand files that are there, in alphabetical order.
	 *
	 * @param string $after The last one of the call before, '' = from the start.
	 * @return array{files:array<string,array{bytes:int,hash:string}>,next:string} Path => size and MD5; next = where to go on, '' = that was all.
	 * @throws SyncException When it cannot be read.
	 */
	public function files( string $after = '' ): array {
		$query  = 'list-type=2&max-keys=1000' . ( '' !== $after ? '&start-after=' . rawurlencode( $after ) : '' );
		$answer = $this->send( 'GET', '', '', [], self::MAX_BYTES, $query );
		$files  = [];
		$last   = '';
		preg_match_all( '~<Contents>(.*?)</Contents>~s', $answer, $found );
		foreach ( $found[1] as $one ) {
			$last           = preg_match( '~<Key>(.*?)</Key>~s', $one, $key ) ? html_entity_decode( $key[1], ENT_QUOTES | ENT_XML1, 'UTF-8' ) : '';
			$files[ $last ] = [
				'bytes' => preg_match( '~<Size>(\d+)</Size>~', $one, $size ) ? (int) $size[1] : 0,
				'hash'  => preg_match( '~<ETag>(?:&quot;|&#34;|")?([a-f0-9]{32})(?:&quot;|&#34;|")?</ETag>~', $one, $hash ) ? $hash[1] : '',
			];
		}
		$more = false !== strpos( $answer, '<IsTruncated>true</IsTruncated>' );
		if ( ! preg_match( '~<ListBucketResult[\s>].*</ListBucketResult>\s*$~sD', $answer ) || ( $more && '' === $last ) ) {
			throw new SyncException( 'Cloudflare R2: danh sách tệp nhận về không trọn vẹn, chưa kiểm kê được.', true ); // Đọc thiếu thì đừng coi là mất tệp.
		}
		return [
			'files' => $files,
			'next'  => $more ? $last : '',
		];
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
		return '' === $path ? $this->url : $this->url . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) );
	}

	/**
	 * @param array<string,string> $headers More headers.
	 * @param int                  $most    Largest answer.
	 * @param string               $query   See AwsV4::headers().
	 * @throws SyncException When R2 does not say yes.
	 */
	private function send( string $method, string $path, string $body = '', array $headers = [], int $most = self::MAX_BYTES, string $query = '' ): string {
		$url  = $this->address( $path );
		$args = [
			'method'              => $method,
			'timeout'             => max( self::TIMEOUT, intdiv( max( strlen( $body ), $most > self::MAX_BYTES ? $most : 0 ), self::SLOWEST ) ),
			'redirection'         => 0,
			'limit_response_size' => $most + 1024,
			'headers'             => AwsV4::headers( $method, $url, $headers, $body, $this->key, time(), $query ),
		];
		if ( 'PUT' === $method ) {
			$args['body'] = $body;
		}
		$response = wp_remote_request( $url . ( '' !== $query ? '?' . $query : '' ), $args );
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
