<?php
/**
 * The few calls to Canva the plugin makes: put one photo into the uploads of the owner, have its background taken away,
 * fetch the result. It cannot see or change any design.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Canva;

use Opalina\ShopeeSync\Support\PhotoException;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class CanvaClient {

	const API = 'https://api.canva.com/rest/v1';

	const TIMEOUT = 40;

	/** Ảnh PNG tách nền cỡ 2400 px nặng khoảng 5 MB. */
	const MAX_BYTES = 41943040;

	const RUNS = 'in_progress';
	const DONE = 'success';

	/** Mã lỗi của Canva => câu cho người dùng. */
	const PROBLEMS = [
		'no_foreground_found'          => 'không tìm thấy món hàng nào trong ảnh để tách.',
		'quota_exceeded'               => 'đã dùng hết lượt AI của tài khoản Canva trong tháng này.',
		'credit_quota_exceeded'        => 'đã dùng hết lượt AI của tài khoản Canva trong tháng này.',
		'app_credit_quota_exceeded'    => 'ứng dụng Canva đã hết lượt trả tiền riêng.',
		'missing_scope'                => 'ứng dụng chưa bật quyền asset:read và asset:write. Bật ở trang Scopes của ứng dụng Canva rồi nối lại.',
		'invalid_scope'                => 'ứng dụng chưa bật quyền asset:read và asset:write. Bật ở trang Scopes của ứng dụng Canva rồi nối lại.',
		'invalid_client'               => 'Client ID hoặc Client secret không đúng.',
		'invalid_grant'                => 'phiên cho phép đã hết hạn. Bấm "Nối với Canva" lại.',
		'invalid_access_token'         => 'kết nối đã hết hiệu lực. Nối lại với Canva.',
		'revoked_access_token'         => 'quyền của ứng dụng đã bị thu hồi. Nối lại với Canva.',
		'too_many_requests'            => 'đang gọi quá nhanh, thử lại sau ít phút.',
		'unsupported_asset_type'       => 'không nhận loại tệp này.',
		'file_too_big'                 => 'ảnh quá nặng.',
		'import_failed'                => 'không đọc được ảnh gửi lên.',
		'no_foreground_image_provided' => 'không tìm thấy món hàng nào trong ảnh để tách.',
	];

	/** Hết lượt: Canva có khi trả mã 429 như lúc gọi quá nhanh, nhưng thử lại ngay cũng vô ích. */
	const SPENT = [ 'quota_exceeded', 'credit_quota_exceeded', 'app_credit_quota_exceeded' ];

	/** Lỗi do chính tấm ảnh, gửi lại cũng vậy. */
	const PHOTO_PROBLEMS = [ 'no_foreground_found', 'no_foreground_image_provided', 'unsupported_asset_type', 'file_too_big', 'import_failed' ];

	/** @var string */
	private $token;

	public function __construct( string $token ) {
		$this->token = $token;
	}

	/**
	 * @param array<string,string> $form Form for the token address.
	 * @return array<string,mixed> access_token, refresh_token, expires_in.
	 * @throws SyncException When Canva refuses.
	 */
	public static function tokens( string $id, string $secret, array $form ): array {
		return self::send(
			'POST',
			self::API . '/oauth/token',
			http_build_query( $form, '', '&' ),
			[
				'Authorization' => 'Basic ' . base64_encode( $id . ':' . $secret ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- cách viết của HTTP Basic.
				'Content-Type'  => 'application/x-www-form-urlencoded',
			]
		);
	}

	/**
	 * Send a photo to the uploads of the account.
	 *
	 * @return array{status:string,job:string,asset:string}
	 * @throws SyncException When Canva refuses.
	 */
	public function upload( string $bytes, string $name ): array {
		return self::uploaded(
			$this->call(
				'POST',
				'/asset-uploads',
				$bytes,
				[
					'Content-Type'          => 'application/octet-stream',
					'Asset-Upload-Metadata' => (string) wp_json_encode( [ 'name_base64' => base64_encode( mb_substr( $name, 0, 50 ) ) ], JSON_UNESCAPED_SLASHES ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Canva đòi tên viết như vậy.
				]
			)
		);
	}

	/**
	 * @return array{status:string,job:string,asset:string}
	 * @throws SyncException When Canva refuses.
	 */
	public function upload_state( string $job ): array {
		return self::uploaded( $this->call( 'GET', '/asset-uploads/' . rawurlencode( $job ) ) );
	}

	/**
	 * Take the background away.
	 *
	 * @return array{status:string,job:string,url:string}
	 * @throws SyncException When Canva refuses.
	 */
	public function cut( string $asset, string $name ): array {
		return self::changed(
			$this->call(
				'POST',
				'/image-transformations',
				(string) wp_json_encode(
					[
						'asset_id'        => $asset,
						'name'            => mb_substr( $name, 0, 50 ),
						'transformations' => [ [ 'type' => 'background_removal' ] ],
						'idempotency_key' => wp_generate_uuid4(),
					]
				),
				[ 'Content-Type' => 'application/json' ]
			)
		);
	}

	/**
	 * @return array{status:string,job:string,url:string}
	 * @throws SyncException When Canva refuses.
	 */
	public function cut_state( string $job ): array {
		return self::changed( $this->call( 'GET', '/image-transformations/' . rawurlencode( $job ) ) );
	}

	/**
	 * @param array<string,mixed> $data Answer.
	 * @return array{status:string,job:string,asset:string}
	 * @throws SyncException When the job failed.
	 */
	private static function uploaded( array $data ): array {
		$job = self::job( $data );
		return [
			'status' => $job['status'],
			'job'    => $job['id'],
			'asset'  => is_string( $data['job']['asset']['id'] ?? null ) ? $data['job']['asset']['id'] : '',
		];
	}

	/**
	 * @param array<string,mixed> $data Answer.
	 * @return array{status:string,job:string,url:string}
	 * @throws SyncException When the job failed.
	 */
	private static function changed( array $data ): array {
		$job = self::job( $data );
		return [
			'status' => $job['status'],
			'job'    => $job['id'],
			'url'    => is_string( $data['job']['result']['url'] ?? null ) ? $data['job']['result']['url'] : '',
		];
	}

	/**
	 * @param array<string,mixed> $data Answer.
	 * @return array{id:string,status:string}
	 * @throws SyncException When the job failed.
	 */
	private static function job( array $data ): array {
		$job    = is_array( $data['job'] ?? null ) ? $data['job'] : [];
		$status = is_string( $job['status'] ?? null ) ? $job['status'] : '';
		if ( ! in_array( $status, [ self::RUNS, self::DONE ], true ) ) {
			throw self::refusal( 200, $job['error'] ?? [] );
		}
		return [
			'id'     => is_string( $job['id'] ?? null ) ? $job['id'] : '',
			'status' => $status,
		];
	}

	/**
	 * The finished picture. Its address works for a short while and carries no key of ours.
	 *
	 * @return string PNG.
	 * @throws SyncException When it cannot be fetched.
	 */
	public static function fetch( string $url ): string {
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			throw new SyncException( 'Canva: không có địa chỉ để tải ảnh về.' );
		}
		$response = wp_safe_remote_get(
			$url,
			[
				'timeout'             => self::TIMEOUT,
				'limit_response_size' => self::MAX_BYTES,
			]
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			throw new SyncException( 'Canva: chưa tải được ảnh đã tách nền về.', true );
		}
		return (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * @param array<string,string> $headers More headers.
	 * @return array<string,mixed>
	 * @throws SyncException When Canva refuses.
	 */
	private function call( string $method, string $path, string $body = '', array $headers = [] ): array {
		return self::send( $method, self::API . $path, $body, [ 'Authorization' => 'Bearer ' . $this->token ] + $headers );
	}

	/**
	 * @param array<string,string> $headers Headers.
	 * @return array<string,mixed>
	 * @throws SyncException When Canva refuses. Never contains a key.
	 */
	private static function send( string $method, string $url, string $body, array $headers ): array {
		$args = [
			'method'      => $method,
			'timeout'     => self::TIMEOUT,
			'redirection' => 0, // Không để chuyển hướng mang token sang máy chủ khác.
			'headers'     => $headers + [ 'Accept' => 'application/json' ],
		];
		if ( 'GET' !== $method ) {
			$args['body'] = $body;
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			throw new SyncException( 'Canva: không nối được. ' . $response->get_error_message(), true );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$data = is_array( $data ) ? $data : [];
		if ( $code < 200 || $code > 299 ) {
			throw self::refusal( $code, $data );
		}
		return $data;
	}

	/** @param mixed $error Error with a code. */
	private static function code( $error ): string {
		$code = is_array( $error ) && is_string( $error['code'] ?? null ) ? $error['code'] : '';
		$code = '' === $code && is_array( $error ) && is_string( $error['error'] ?? null ) ? $error['error'] : $code;
		return preg_match( '/^[a-z0-9_]{1,60}$/', $code ) ? $code : '';
	}

	/** @param mixed $error Error with a code. */
	private static function refusal( int $status, $error ): SyncException {
		$message = 'Canva: ' . self::problem( $status, $error );
		return in_array( self::code( $error ), self::PHOTO_PROBLEMS, true ) ? new PhotoException( $message ) : new SyncException( $message, ( 429 === $status || $status >= 500 ) && ! in_array( self::code( $error ), self::SPENT, true ) );
	}

	/**
	 * What went wrong, from the code Canva gives. Its own message is not shown: it may repeat the request.
	 *
	 * @param mixed $error Error with a code.
	 */
	public static function problem( int $status, $error ): string {
		$code = self::code( $error );
		if ( isset( self::PROBLEMS[ $code ] ) ) {
			return self::PROBLEMS[ $code ];
		}
		return 401 === $status ? self::PROBLEMS['invalid_access_token'] : 'không làm được' . ( 200 !== $status ? ', mã ' . $status : '' ) . ( '' !== $code ? ' (' . $code . ')' : '' ) . '.';
	}
}
