<?php
/**
 * Tavily Research, called directly (9Router has no research endpoint): one question, many searches done by Tavily,
 * one report with its sources. The key goes only to api.tavily.com, never to the AI gateway or the log.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ai;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class TavilyResearch {

	const URL = 'https://api.tavily.com';

	/** Mức nghiên cứu => tên cho chủ shop. */
	const LEVELS = [
		''     => 'Tắt',
		'mini' => 'Tavily Research mini: gọn, ít tốn credit',
		'pro'  => 'Tavily Research pro: đọc rộng và kỹ hơn',
	];

	/** Credit mỗi lần, theo tài liệu Tavily. */
	const CREDITS = [
		'mini' => [ 4, 110 ],
		'pro'  => [ 15, 250 ],
	];

	const MAX_BODY = 2097152;

	/** Tavily nhận nhiều nhất chừng này trang ưu tiên. */
	const DOMAINS = 20;

	/** @var string */
	private $key;

	/** @var callable fn( method, url, ?body, key, timeout ): array{0:int,1:string} */
	private $transport;

	/**
	 * @param callable|null $transport Replaces the WordPress HTTP API in tests.
	 */
	public function __construct( string $key, ?callable $transport = null ) {
		$this->key       = $key;
		$this->transport = $transport ?? [ self::class, 'wp_transport' ];
	}

	/**
	 * @param mixed $value Value.
	 */
	public static function level( $value ): string {
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		return isset( self::LEVELS[ $value ] ) ? $value : '';
	}

	/**
	 * Ask Tavily to research. It answers at once with an id; the report comes later through check().
	 *
	 * @param array<string,mixed> $schema  JSON schema of the report, [] = free text.
	 * @param string[]            $domains Sites to look at first; others may still be used.
	 * @return string Id of the research.
	 * @throws SyncException When Tavily does not take it.
	 */
	public function start( string $input, string $model, array $schema = [], array $domains = [] ): string {
		$body = [
			'input'           => $input,
			'model'           => '' !== self::level( $model ) ? $model : 'mini',
			'stream'          => false,
			'citation_format' => 'numbered',
		] + ( $schema ? [ 'output_schema' => $schema ] : [] ) + ( $domains ? [ 'include_domains' => array_slice( $domains, 0, self::DOMAINS ) ] : [] );
		$data = $this->send( 'POST', '/research', (string) wp_json_encode( $body, JSON_UNESCAPED_UNICODE ), 30 );
		$id   = is_string( $data['request_id'] ?? null ) ? $data['request_id'] : '';
		if ( 1 !== preg_match( '/^[A-Za-z0-9-]{8,80}$/D', $id ) ) {
			throw new SyncException( 'Tavily không trả mã của lần nghiên cứu.' );
		}
		return $id;
	}

	/**
	 * Where a research is.
	 *
	 * @return array{status:string,content:mixed,sources:array<int,mixed>,credits:int,error:string} status: pending,
	 *         in_progress, completed or failed.
	 * @throws SyncException When Tavily cannot be asked.
	 */
	public function check( string $id ): array {
		if ( 1 !== preg_match( '/^[A-Za-z0-9-]{8,80}$/D', $id ) ) {
			throw new SyncException( 'Mã nghiên cứu không hợp lệ.' );
		}
		$data   = $this->send( 'GET', '/research/' . rawurlencode( $id ) . '?include_usage=true', null, 20 );
		$status = is_string( $data['status'] ?? null ) ? strtolower( $data['status'] ) : 'pending';
		return [
			'status'  => in_array( $status, [ 'pending', 'in_progress', 'completed', 'failed' ], true ) ? $status : 'pending',
			'content' => $data['content'] ?? '',
			'sources' => is_array( $data['sources'] ?? null ) ? array_values( $data['sources'] ) : [],
			'credits' => (int) ( $data['usage']['credits'] ?? 0 ),
			'error'   => is_scalar( $data['error'] ?? null ) ? mb_substr( (string) $data['error'], 0, 200 ) : '',
		];
	}

	/**
	 * Credits of the key and of the plan this month.
	 *
	 * @return array{plan:string,used:int,limit:int,research:int}
	 * @throws SyncException When Tavily does not take the key.
	 */
	public function usage(): array {
		return self::read_usage( $this->send( 'GET', '/usage', null, 15 ) );
	}

	/**
	 * The answer of /usage (pure). The account counts every key of the plan and the key counts only itself, so the
	 * larger of the two is what is used; one of them may not have caught up yet.
	 *
	 * @param array<string,mixed> $data Answer.
	 * @return array{plan:string,used:int,limit:int,research:int}
	 */
	public static function read_usage( array $data ): array {
		$key     = is_array( $data['key'] ?? null ) ? $data['key'] : [];
		$account = is_array( $data['account'] ?? null ) ? $data['account'] : [];
		$used    = max( (int) ( $account['plan_usage'] ?? 0 ), (int) ( $key['usage'] ?? 0 ) );
		$limits  = array_filter( [ (int) ( $account['plan_limit'] ?? 0 ), (int) ( $key['limit'] ?? 0 ) ] );
		return [
			'plan'     => is_scalar( $account['current_plan'] ?? null ) ? mb_substr( (string) $account['current_plan'], 0, 40 ) : '',
			'used'     => $used,
			'limit'    => $limits ? min( $limits ) : 0,
			'research' => max( (int) ( $account['research_usage'] ?? 0 ), (int) ( $key['research_usage'] ?? 0 ) ),
		];
	}

	/**
	 * @return array<string,mixed>
	 * @throws SyncException On errors. Never contains the key.
	 */
	private function send( string $method, string $path, ?string $body, int $timeout ): array {
		[ $status, $raw ] = call_user_func( $this->transport, $method, self::URL . $path, $body, $this->key, $timeout );
		$data             = json_decode( (string) $raw, true );
		$data             = is_array( $data ) ? $data : [];
		if ( $status >= 200 && $status < 300 ) {
			return $data;
		}
		$reason = $data['detail']['error'] ?? $data['detail'] ?? $data['error'] ?? '';
		$reason = is_scalar( $reason ) ? str_replace( $this->key, '***', mb_substr( (string) $reason, 0, 200 ) ) : '';
		$tail   = '' !== $reason ? ' (' . $reason . ')' : '';
		$status = (int) $status;
		switch ( $status ) {
			case 401:
			case 403:
				throw new TavilyException( 'Tavily không nhận khóa' . $tail . '. Kiểm tra khóa ở app.tavily.com → API Keys rồi nhập lại ở Shopee Sync → Cấu hình AI.', $status );
			case 429:
				throw new TavilyException( 'Tavily báo gọi quá dày' . $tail . '. Lần sau thử lại.', $status, true );
			case 432:
				throw new TavilyException( 'Tavily báo đã dùng hết credit của gói tháng này' . $tail . '. Chờ sang tháng, thêm khóa khác hoặc nâng gói ở app.tavily.com.', $status );
			case 433:
				throw new TavilyException( 'Tavily báo đã chạm hạn mức trả theo lượt' . $tail . '. Tăng hạn mức ở app.tavily.com nếu muốn dùng tiếp.', $status );
			case 404:
				throw new TavilyException( 'Tavily không thấy lần nghiên cứu này' . $tail . '.', $status );
		}
		throw new TavilyException( 'Tavily lỗi HTTP ' . $status . $tail . '.', $status, $status >= 500 );
	}

	/**
	 * Only to api.tavily.com, with a checked certificate and no redirect, so the key cannot go anywhere else.
	 *
	 * @return array{0:int,1:string}
	 * @throws SyncException When Tavily cannot be reached.
	 */
	public static function wp_transport( string $method, string $url, ?string $body, string $key, int $timeout ): array {
		if ( 0 !== strpos( $url, self::URL . '/' ) ) {
			throw new SyncException( 'Khóa Tavily chỉ được gửi tới api.tavily.com.' );
		}
		$args = [
			'method'              => $method,
			'timeout'             => $timeout,
			'redirection'         => 0,
			'sslverify'           => true,
			'limit_response_size' => self::MAX_BODY,
			'headers'             => [
				'Accept'        => 'application/json',
				'Authorization' => 'Bearer ' . $key,
			],
		];
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = $body;
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			throw new SyncException( 'Không kết nối được Tavily: ' . $response->get_error_message(), true );
		}
		return [ (int) wp_remote_retrieve_response_code( $response ), (string) wp_remote_retrieve_body( $response ) ];
	}
}
