<?php
/**
 * Small client of the OpenAI chat API, as spoken by 9Router, Hermes and most gateways.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ai;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class AiClient {

	/** Viết một bài đầy đủ mất từ nửa phút đến hơn một phút. */
	const CHAT_TIMEOUT = 150;

	const MAX_BODY = 2097152;

	/** nginx, Cloudflare ngắt một câu trả lời đến quá chậm. */
	const PROXY_TIMEOUTS = [ 408, 504, 524 ];

	/** @var string */
	private $url;

	/** @var string */
	private $key;

	/** @var string */
	private $model;

	/** @var callable fn( method, url, ?body, key, timeout, lan ): array{0:int,1:string} */
	private $transport;

	/** @var bool The gateway is in the local network. */
	private $lan;

	/** @var int HTTP status of the last answer. */
	private $status = 0;

	/**
	 * @param callable|null $transport Replaces the WordPress HTTP API in tests.
	 */
	public function __construct( string $url, string $key, string $model, ?callable $transport = null, bool $lan = false ) {
		$this->url       = $url;
		$this->key       = $key;
		$this->model     = $model;
		$this->transport = $transport ?? [ self::class, 'wp_transport' ];
		$this->lan       = $lan;
	}

	/**
	 * @return string[] Names of the models the key may use.
	 * @throws SyncException When the gateway does not answer.
	 */
	public function models(): array {
		$data = self::decode( $this->send( 'GET', '/models', null, 20 ) );
		$out  = [];
		foreach ( is_array( $data['data'] ?? null ) ? $data['data'] : [] as $row ) {
			if ( is_array( $row ) && is_string( $row['id'] ?? null ) ) {
				$out[] = $row['id'];
			}
		}
		sort( $out );
		return $out;
	}

	/**
	 * @return string The answer.
	 * @throws SyncException When there is no complete answer.
	 */
	public function chat( string $system, string $user, int $max_tokens = 12000, int $timeout = self::CHAT_TIMEOUT ): string {
		if ( '' === $this->model ) {
			throw new SyncException( 'Chưa chọn model AI. Vào Shopee Sync → Cấu hình AI để chọn.' );
		}
		$ask = [
			'model'      => $this->model,
			'stream'     => false, // 9Router mặc định trả từng mảnh nếu không nói rõ.
			'max_tokens' => $max_tokens,
			'messages'   => [
				[
					'role'    => 'system',
					'content' => $system,
				],
				[
					'role'    => 'user',
					'content' => $user,
				],
			],
		];
		try {
			$raw = $this->send( 'POST', '/chat/completions', self::json( $ask ), $timeout );
		} catch ( SyncException $e ) {
			if ( ! in_array( $this->status, self::PROXY_TIMEOUTS, true ) ) {
				throw $e;
			}
			$ask['stream'] = true; // Trả từng mảnh thì máy chủ trung gian không ngắt vì chờ lâu.
			$raw           = $this->send( 'POST', '/chat/completions', self::json( $ask ), $timeout );
		}
		$data   = self::decode( $raw );
		$choice = is_array( $data['choices'][0] ?? null ) ? $data['choices'][0] : [];
		$text   = trim( (string) preg_replace( '#<think>.*?</think>#s', '', self::text( $choice['message']['content'] ?? '' ) ) );
		if ( 'length' === ( $choice['finish_reason'] ?? '' ) ) {
			throw new SyncException( 'AI trả lời bị cắt giữa chừng (quá dài). Hãy chọn model khác hoặc thử lại.' );
		}
		if ( '' === $text ) {
			throw new SyncException( 'AI không trả nội dung.', true );
		}
		return $text;
	}

	/**
	 * @param array<string,mixed> $body Body.
	 */
	private static function json( array $body ): string {
		return (string) wp_json_encode( $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
	}

	/**
	 * @param mixed $content Text, or a list of parts.
	 */
	private static function text( $content ): string {
		if ( is_array( $content ) ) {
			return implode( '', array_map( 'strval', array_column( $content, 'text' ) ) );
		}
		return is_string( $content ) ? $content : '';
	}

	/**
	 * Reads normal JSON, JSON followed by "data: [DONE]", and a stream of "data: {…}" lines.
	 *
	 * @return array<string,mixed>
	 * @throws SyncException When it is none of these, or an error.
	 */
	public static function decode( string $raw ): array {
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			$data = json_decode( trim( (string) preg_replace( '/^\s*data:\s*(?=\{)|\s*data:\s*\[DONE\]\s*$/', '', $raw ) ), true );
		}
		if ( ! is_array( $data ) ) {
			$data = self::from_stream( $raw );
		}
		if ( ! $data ) {
			throw new SyncException( 'Máy chủ AI trả dữ liệu không đọc được. Kiểm tra lại địa chỉ (thường kết thúc bằng /v1).' );
		}
		if ( ! empty( $data['error'] ) && empty( $data['choices'] ) ) {
			throw new SyncException( 'Máy chủ AI báo lỗi: ' . self::error_text( $data['error'] ) );
		}
		return $data;
	}

	/**
	 * @return array<string,mixed> [] when the text is not a stream.
	 */
	private static function from_stream( string $raw ): array {
		$text   = '';
		$finish = '';
		$seen   = false;
		foreach ( (array) preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$chunk = 0 === strpos( (string) $line, 'data:' ) ? json_decode( trim( substr( (string) $line, 5 ) ), true ) : null;
			if ( ! is_array( $chunk ) ) {
				continue;
			}
			if ( ! empty( $chunk['error'] ) ) {
				return $chunk;
			}
			$seen   = true;
			$choice = is_array( $chunk['choices'][0] ?? null ) ? $chunk['choices'][0] : [];
			$text  .= self::text( $choice['delta']['content'] ?? $choice['message']['content'] ?? '' );
			$finish = (string) ( $choice['finish_reason'] ?? $finish );
		}
		return $seen ? [
			'choices' => [
				[
					'message'       => [ 'content' => $text ],
					'finish_reason' => $finish,
				],
			],
		] : [];
	}

	/**
	 * @param mixed $error Error of the gateway.
	 */
	private static function error_text( $error ): string {
		$text = is_array( $error ) ? ( $error['message'] ?? '' ) : $error;
		return mb_substr( is_scalar( $text ) && '' !== (string) $text ? (string) $text : 'không rõ', 0, 300 );
	}

	/**
	 * @return string Body.
	 * @throws SyncException On errors. Never contains the key.
	 */
	private function send( string $method, string $path, ?string $body, int $timeout ): string {
		$this->status     = 0;
		[ $status, $raw ] = call_user_func( $this->transport, $method, $this->url . $path, $body, $this->key, $timeout, $this->lan );
		$this->status     = (int) $status;
		if ( $status >= 200 && $status < 300 ) {
			return (string) $raw;
		}
		$data   = json_decode( (string) $raw, true );
		$reason = is_array( $data ) && ! empty( $data['error'] ) ? self::error_text( $data['error'] ) : '';
		$reason = '' !== $this->key ? str_replace( $this->key, '***', $reason ) : $reason;
		if ( '' === $this->key && ( 401 === $status || 403 === $status ) ) {
			throw new SyncException( 'Máy chủ AI đòi khóa API, kể cả trong mạng LAN. Tạo khóa trong trang quản lý của gateway rồi nhập ở Cấu hình AI.' );
		}
		if ( 401 === $status || 403 === $status ) {
			throw new SyncException( 'Máy chủ AI không nhận khóa (HTTP ' . $status . ')' . ( '' !== $reason ? ': ' . $reason : '' ) . '. Tạo hoặc kiểm tra khóa trong trang quản lý của gateway, rồi nhập lại ở Cấu hình AI.' );
		}
		if ( 404 === $status ) {
			throw new SyncException( 'Máy chủ AI không có địa chỉ hoặc model này (HTTP 404)' . ( '' !== $reason ? ': ' . $reason : '' ) . '.' );
		}
		throw new SyncException( 'Máy chủ AI lỗi HTTP ' . $status . ( '' !== $reason ? ': ' . $reason : '' ) . '.', 429 === $status || $status >= 500 );
	}

	/**
	 * @param bool $lan In the local network https mostly comes with a self-signed certificate. It is accepted there:
	 *                  plain http is allowed as well.
	 * @return array{0:int,1:string}
	 * @throws SyncException When the gateway cannot be reached.
	 */
	public static function wp_transport( string $method, string $url, ?string $body, string $key, int $timeout, bool $lan = false ): array {
		$args = [
			'method'              => $method,
			'timeout'             => $timeout,
			'redirection'         => 0, // Không để chuyển hướng mang khóa sang máy chủ khác.
			'sslverify'           => ! $lan,
			'limit_response_size' => self::MAX_BODY,
			'headers'             => [ 'Accept' => 'application/json' ],
		];
		if ( '' !== $key ) {
			$args['headers']['Authorization'] = 'Bearer ' . $key;
		}
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = $body;
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			throw new SyncException( 'Không kết nối được máy chủ AI: ' . $response->get_error_message() . ( $lan ? ' Máy chủ website phải mở được địa chỉ LAN này: kiểm tra IP, cổng và tường lửa (cả chiều đi ra của máy chủ website).' : '' ), true );
		}
		return [ (int) wp_remote_retrieve_response_code( $response ), (string) wp_remote_retrieve_body( $response ) ];
	}
}
