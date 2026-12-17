<?php
/**
 * Error returned by the Shopee API (or the HTTP transport).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Api;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

class ApiException extends SyncException {

	const AUTH_CODES = [ 'error_auth', 'invalid_access_token', 'invalid_acceess_token', 'error_invalid_token', 'error_token', 'invalid_token' ];

	const RATE_CODES = [ 'error_limit', 'error_too_many_request', 'too_many_request', 'error_rate_limit', 'error_frequency', 'exceed_partner_api', 'exceed_shop_api', 'exceed_api', 'campaign_level' ];

	/** Nhóm API quảng cáo đặt tên lỗi này khác tài liệu: "ads_rate_limit_shop_api" thay vì "ads.rate_limit.exceed_shop_api". */
	const RATE_PATTERN = '/rate_?limit|too_?many|exceed_\w*api/';

	const RETRY_CODES = [ 'error_server', 'error_inner', 'error_network', 'error_busy', 'error_system', 'error_unknown', 'error_timeout', 'transport', 'invalid_json', 'empty_body' ];

	/** @var string */
	private $error_code;

	/** @var string */
	private $request_id;

	/** @var int */
	private $http_status;

	public function __construct( string $error_code, string $message, string $request_id = '', int $http_status = 0, ?\Throwable $previous = null ) {
		$this->error_code  = $error_code;
		$this->request_id  = $request_id;
		$this->http_status = $http_status;
		$text              = 'Shopee: ' . ( '' !== $message ? $message : $error_code );
		if ( '' !== $error_code && false === strpos( $text, $error_code ) ) {
			$text .= ' [' . $error_code . ']';
		}
		parent::__construct( $text, false, $previous );
	}

	public function error_code(): string {
		return $this->error_code;
	}

	public function request_id(): string {
		return $this->request_id;
	}

	public function http_status(): int {
		return $this->http_status;
	}

	/** Code without module prefix: "product.error_server" -> "error_server". */
	public function short_code(): string {
		$code = strtolower( $this->error_code );
		$dot  = strrpos( $code, '.' );
		return false === $dot ? $code : substr( $code, $dot + 1 );
	}

	public function is_auth_error(): bool {
		return in_array( $this->short_code(), self::AUTH_CODES, true );
	}

	/**
	 * The access token itself was refused. Write APIs also answer "error_auth" for business reasons (stock below the
	 * reserved amount, holiday mode...), so that code alone does not mean the token is bad.
	 */
	public function is_token_error(): bool {
		if ( 'error_auth' === $this->short_code() ) {
			return 1 === preg_match( '/access[_ ]?token/i', $this->getMessage() );
		}
		return $this->is_auth_error();
	}

	public function is_rate_limited(): bool {
		return 429 === $this->http_status || in_array( $this->short_code(), self::RATE_CODES, true ) || 1 === preg_match( self::RATE_PATTERN, strtolower( $this->error_code ) );
	}

	public function is_retryable(): bool {
		return $this->is_rate_limited()
			|| $this->http_status >= 500
			|| in_array( $this->short_code(), self::RETRY_CODES, true );
	}

	/**
	 * @return array<string,mixed>
	 */
	public function context(): array {
		return array_filter(
			[
				'error'      => $this->error_code,
				'request_id' => $this->request_id,
				'http'       => $this->http_status ? $this->http_status : null,
			]
		);
	}
}
