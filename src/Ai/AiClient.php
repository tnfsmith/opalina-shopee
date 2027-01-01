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

	/** Câu trả lời từng mảnh nặng gấp hàng chục lần phần chữ, nhất là khi model gửi cả phần suy luận. Ảnh PNG lớn cũng nặng. */
	const MAX_BODY = 33554432;

	/** nginx, Cloudflare ngắt một câu trả lời đến quá chậm; 9Router báo 502 khi model im lặng quá 60 giây. */
	const PROXY_TIMEOUTS = [ 408, 502, 504, 524 ];

	/** Cổng hoặc model không nhận một thông số (mức suy luận, độ dài). */
	const REFUSED = [ 400, 422 ];

	/** Suy luận từ mức này trở lên thường lâu hơn 60 giây: nhận từng mảnh ngay từ đầu. */
	const STREAMED = [ 'medium', 'high', 'xhigh', 'max' ];

	/** Một ảnh cạnh 768 px tốn chừng này token, tính dư. */
	const PICTURE_TOKENS = 1500;

	/** Độ dài của một bài sản phẩm đầy đủ, còn dư nhiều. */
	const POST_TOKENS = 16000;

	/** Giây chờ một ảnh, theo chất lượng. Phải ngắn hơn SetMaker::LONGEST. */
	const DRAWING = [
		'medium' => 280,
		'high'   => 320,
		'xhigh'  => 480,
		'max'    => 580,
	];

	/** image_detail = model đọc ảnh gửi kèm ở cỡ nào, không phải độ nét của ảnh vẽ ra. */
	const DETOUR = [
		'size'         => '2048x2048',
		'image_detail' => 'original',
	];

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

	/** @var AiBudget */
	private $budget;

	/** @var int HTTP status of the last answer. */
	private $status = 0;

	/** @var array{model:string,seconds:float,max_tokens:int,sent:int,received:int,thought:int,refused:string} */
	private $report = [
		'model'      => '',
		'seconds'    => 0.0,
		'max_tokens' => 0,
		'sent'       => 0,
		'received'   => 0,
		'thought'    => 0,
		'refused'    => '',
	];

	/** @var array{side:int[],seconds:float,sent:int,received:int} */
	private $drawn = [
		'side'     => [ 0, 0 ],
		'seconds'  => 0.0,
		'sent'     => 0,
		'received' => 0,
	];

	/**
	 * @param callable|null $transport Replaces the WordPress HTTP API in tests.
	 */
	public function __construct( string $url, string $key, string $model, ?callable $transport = null, bool $lan = false, ?AiBudget $budget = null ) {
		$this->url       = $url;
		$this->key       = $key;
		$this->model     = $model;
		$this->transport = $transport ?? [ self::class, 'wp_transport' ];
		$this->lan       = $lan;
		$this->budget    = $budget ?? new AiBudget();
	}

	public function budget(): AiBudget {
		return $this->budget;
	}

	/**
	 * How the last chat() went: the model that answered, seconds, tokens sent, received and spent on thinking (0 = the
	 * gateway did not say), and why the gateway refused the chosen parameters ('' = it took them).
	 *
	 * @return array{model:string,seconds:float,max_tokens:int,sent:int,received:int,thought:int,refused:string}
	 */
	public function report(): array {
		return $this->report;
	}

	/**
	 * Search the web through the gateway (9Router /v1/search). A gateway that wants the tool named "model" instead of
	 * "provider" is asked once more that way.
	 *
	 * @param array<string,mixed> $request query, provider, max_results, search_type, country, language, time_range.
	 * @return array<string,mixed> results, answer.
	 * @throws SyncException When the gateway cannot search.
	 */
	public function search( array $request, int $timeout = 40 ): array {
		try {
			return self::decode( $this->send( 'POST', '/search', (string) wp_json_encode( $request, JSON_UNESCAPED_UNICODE ), $timeout ) );
		} catch ( SyncException $e ) {
			if ( ! in_array( $this->status, self::REFUSED, true ) || ! isset( $request['provider'] ) ) {
				throw $e;
			}
			$request['model'] = $request['provider'];
			unset( $request['provider'] );
			return self::decode( $this->send( 'POST', '/search', (string) wp_json_encode( $request, JSON_UNESCAPED_UNICODE ), $timeout ) );
		}
	}

	/**
	 * The web tools turned on in the gateway (9Router GET /v1/models/web): only tools with a working connection, and the
	 * combos the owner made of them.
	 *
	 * @return array{search:string[],fetch:string[]} Names to put in "provider".
	 * @throws SyncException When the gateway has no such list.
	 */
	public function web_tools( int $timeout = 10 ): array {
		return self::tools( self::decode( $this->send( 'GET', '/models/web', null, $timeout ) ) );
	}

	/**
	 * Read the list of web tools (pure): "tavily/search" → search "tavily", "jina/fetch" → page reader "jina".
	 *
	 * @param array<string,mixed> $data Answer of /v1/models/web.
	 * @return array{search:string[],fetch:string[]}
	 */
	public static function tools( array $data ): array {
		$out = [
			'search' => [],
			'fetch'  => [],
		];
		foreach ( is_array( $data['data'] ?? null ) ? $data['data'] : [] as $row ) {
			$id    = is_array( $row ) && is_string( $row['id'] ?? null ) ? strtolower( trim( $row['id'] ) ) : '';
			$kind  = is_array( $row ) && is_string( $row['kind'] ?? null ) ? strtolower( $row['kind'] ) : '';
			$combo = is_array( $row ) && 'combo' === ( $row['owned_by'] ?? '' );
			$fetch = 'webfetch' === $kind || ( '' === $kind && '/fetch' === substr( $id, -6 ) );
			if ( ! $fetch && 'websearch' !== $kind && '/search' !== substr( $id, -7 ) && ! $combo ) {
				continue; // Không phải công cụ web.
			}
			$name = (string) preg_replace( '#/(?:search|fetch)$#', '', $id );
			if ( 1 === preg_match( '/^[a-z0-9][a-z0-9_-]{0,39}$/', $name ) ) {
				$out[ $fetch ? 'fetch' : 'search' ][] = $name;
			}
		}
		foreach ( $out as $kind => $names ) {
			$names = array_values( array_unique( $names ) );
			sort( $names );
			$out[ $kind ] = $names;
		}
		return $out;
	}

	/**
	 * @return array<string,array{context:int,output:int}> The models the key may use: how much they read and how much
	 *                                                     they write in tokens, 0 = the gateway does not say.
	 * @throws SyncException When the gateway does not answer.
	 */
	public function models(): array {
		$data = self::decode( $this->send( 'GET', '/models', null, 20 ) );
		$out  = [];
		foreach ( is_array( $data['data'] ?? null ) ? $data['data'] : [] as $row ) {
			if ( is_array( $row ) && is_string( $row['id'] ?? null ) ) {
				$out[ $row['id'] ] = [
					'context' => self::number( $row, [ 'context_length', 'context_window', 'max_model_len' ] ),
					'output'  => self::number( $row, [ 'max_completion_tokens', 'max_output_tokens' ] ),
				];
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * @param array<string,mixed> $row  Row.
	 * @param string[]            $keys Names this number has in different gateways.
	 */
	private static function number( array $row, array $keys ): int {
		foreach ( $keys as $key ) {
			if ( is_numeric( $row[ $key ] ?? null ) && $row[ $key ] > 0 ) {
				return (int) $row[ $key ];
			}
		}
		return 0;
	}

	/**
	 * @param int $answer  Tokens the answer may need; thinking is added.
	 * @param int $timeout Seconds to wait, 0 = as long as the reasoning level needs.
	 * @return string The answer.
	 * @throws SyncException When there is no complete answer.
	 */
	public function chat( string $system, string $user, int $answer = self::POST_TOKENS, int $timeout = 0 ): string {
		return $this->talk( $system, $user, AiBudget::tokens( $system . $user ), $answer, $timeout );
	}

	/**
	 * Ask about pictures. Some gateways leave pictures out for a model that cannot see and say nothing: PhotoReader tries
	 * that first.
	 *
	 * @param string[] $jpgs    Pictures, JPG.
	 * @param int      $answer  Tokens the answer may need; thinking is added.
	 * @param int      $timeout Seconds to wait.
	 * @return string The answer.
	 * @throws SyncException When there is no complete answer.
	 */
	public function look( string $system, string $user, array $jpgs, int $answer, int $timeout ): string {
		$parts = [
			[
				'type' => 'text',
				'text' => $user,
			],
		];
		foreach ( $jpgs as $jpg ) {
			$parts[] = [
				'type'      => 'image_url',
				'image_url' => [
					'url'    => 'data:image/jpeg;base64,' . base64_encode( $jpg ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- cách gửi ảnh trong câu hỏi.
					'detail' => 'high', // Không thu nhỏ ảnh trước khi xem: đầu chấu chỉ vài chục px.
				],
			];
		}
		return $this->talk( $system, $parts, AiBudget::tokens( $system . $user ) + self::PICTURE_TOKENS * count( $jpgs ), $answer, $timeout );
	}

	/**
	 * Make one picture from others (9Router /v1/images/generations). The pictures keep their order, so the words can speak of
	 * the first and the second one. They have to go into "images": 9Router drops a list in "image" and any field it does not
	 * know without a word, and answers with a picture made from the prompt alone. No size, number or format is asked for:
	 * with one of these 9Router leaves the picture endpoint of the model for a detour through a chat model.
	 *
	 * @param string[] $pictures JPG.
	 * @param string   $model    Model that makes pictures.
	 * @param string   $quality  One of AiConfig::QUALITIES.
	 * @return string PNG or JPG.
	 * @throws SyncException When there is no picture.
	 */
	public function draw( string $prompt, array $pictures, string $model, string $quality = AiConfig::QUALITY ): string {
		if ( '' === $model ) {
			throw new SyncException( 'Chưa chọn model vẽ ảnh. Vào Shopee Sync → Cấu hình AI để chọn.' );
		}
		$quality = AiConfig::quality( $quality );
		$ask     = [
			'model'      => $model,
			'prompt'     => $prompt,
			'quality'    => $quality,
			'background' => 'opaque',
			'images'     => array_map(
				static function ( string $jpg ): string {
					return 'data:image/jpeg;base64,' . base64_encode( $jpg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- cách gửi ảnh cho cổng AI.
				},
				array_values( $pictures )
			),
		];

		if ( 0 === strpos( $model, 'cx/' ) && in_array( $quality, AiConfig::DETOUR, true ) ) {
			$ask += self::DETOUR; // Chỉ đường vòng của 9Router nhận hai mục này; gửi ở mức khác thì nó cũng bị đẩy sang đường vòng.
		}

		wp_raise_memory_limit( 'image' );
		$started = microtime( true );
		try {
			$data = self::decode( $this->send( 'POST', '/images/generations?response_format=b64_json', self::json( $ask ), self::DRAWING[ $quality ] ) );
		} catch ( SyncException $e ) {
			throw $this->no_picture( $e, $quality );
		}
		$made  = $data['data'][0]['b64_json'] ?? '';
		$bytes = is_string( $made ) ? (string) base64_decode( (string) preg_replace( '#^data:[^,]*,#', '', $made ), true ) : ''; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- ảnh cổng AI trả về.
		$size  = '' !== $bytes ? @getimagesizefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- không phải ảnh thì báo ở dưới.
		if ( ! $size ) {
			throw new SyncException( 'Model ' . $model . ' không trả ảnh về.', true );
		}
		$usage       = is_array( $data['usage'] ?? null ) ? $data['usage'] : [];
		$this->drawn = [
			'side'     => [ (int) $size[0], (int) $size[1] ],
			'seconds'  => microtime( true ) - $started,
			'sent'     => self::number( $usage, [ 'input_tokens', 'prompt_tokens' ] ),
			'received' => self::number( $usage, [ 'output_tokens', 'completion_tokens' ] ),
		];
		return $bytes;
	}

	/**
	 * How the last draw() went: width and height, seconds, tokens (0 = the gateway did not say; 9Router does since December 2026).
	 *
	 * @return array{side:int[],seconds:float,sent:int,received:int}
	 */
	public function drawn(): array {
		return $this->drawn;
	}

	/** Say what the owner can do when the gateway gives no picture. */
	private function no_picture( SyncException $e, string $quality ): SyncException {
		if ( false !== stripos( $e->getMessage(), 'usage limit' ) ) {
			// 9Router báo "reset after 7m" là giờ nó thử lại, không phải giờ hết hạn mức: thử lại mỗi vài phút chỉ vô ích.
			return new SyncException( 'Hết lượt vẽ ảnh của tài khoản ChatGPT đang nối ở 9Router. Mọi model gpt-image dùng chung một hạn mức tính theo 24 giờ, đổi model không có thêm lượt. Chờ tới khi có lượt lại. ' . $e->getMessage(), false, $e );
		}
		if ( in_array( $quality, AiConfig::DETOUR, true ) && $this->status > 0 && 429 !== $this->status ) {
			return new SyncException( $e->getMessage() . ' Đang dùng chất lượng "' . AiConfig::QUALITIES[ $quality ] . '". Lỗi lặp lại thì chọn "' . AiConfig::QUALITIES[ AiConfig::QUALITY ] . '" ở Shopee Sync → Cấu hình AI.', $e->is_retryable(), $e );
		}
		return $e;
	}

	/**
	 * The models that make pictures (9Router GET /v1/models/image).
	 *
	 * @return string[]
	 * @throws SyncException When the gateway has no such list.
	 */
	public function image_models( int $timeout = 10 ): array {
		$data = self::decode( $this->send( 'GET', '/models/image', null, $timeout ) );
		$out  = [];
		foreach ( is_array( $data['data'] ?? null ) ? $data['data'] : [] as $row ) {
			$id = is_array( $row ) ? AiConfig::sanitize_model( $row['id'] ?? '' ) : '';
			if ( '' !== $id ) {
				$out[] = $id;
			}
		}
		$out = array_values( array_unique( $out ) );
		sort( $out );
		return $out;
	}

	/** Which model of which gateway this is, without saying it. */
	public function mark(): string {
		return md5( $this->url . '|' . $this->model );
	}

	public function model(): string {
		return $this->model;
	}

	/**
	 * @param string|array<int,array<string,mixed>> $user  Question, or its parts.
	 * @param int                                   $asked Tokens of the question.
	 * @throws SyncException When there is no complete answer.
	 */
	private function talk( string $system, $user, int $asked, int $answer, int $timeout ): string {
		if ( '' === $this->model ) {
			throw new SyncException( 'Chưa chọn model AI. Vào Shopee Sync → Cấu hình AI để chọn.' );
		}
		$effort = $this->budget->effort();
		$ask    = [
			'model'      => $this->model,
			'stream'     => in_array( $effort, self::STREAMED, true ), // 9Router mặc định trả từng mảnh nếu không nói rõ.
			'max_tokens' => $this->budget->max_tokens( $answer, $asked ),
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
		if ( '' !== $effort ) {
			$ask['reasoning_effort'] = $effort;
		}
		$this->report['refused']    = '';
		$this->report['max_tokens'] = $ask['max_tokens'];

		$started = microtime( true );
		$data    = self::decode( $this->ask( $ask, $timeout > 0 ? $timeout : $this->budget->timeout() ) );
		$this->note( $data, microtime( true ) - $started );
		$choice = is_array( $data['choices'][0] ?? null ) ? $data['choices'][0] : [];
		$text   = trim( (string) preg_replace( '#<think>.*?</think>#s', '', self::text( $choice['message']['content'] ?? '' ) ) );
		if ( 'length' === ( $choice['finish_reason'] ?? '' ) ) {
			throw new SyncException( 'AI trả lời bị cắt giữa chừng vì hết độ dài cho phép (' . AiBudget::short( $this->report['max_tokens'] ) . ' token, gồm cả phần suy luận). Vào Cấu hình AI: hạ mức suy luận, chọn context lớn hơn, hoặc đổi model.' );
		}
		if ( '' === $text ) {
			throw new SyncException( 'AI không trả nội dung.', true );
		}
		return $text;
	}

	/**
	 * Ask once more without the reasoning level and with a short limit when the gateway does not take them: a post
	 * written with less thinking is better than no post.
	 *
	 * @param array<string,mixed> $ask Question.
	 * @return string Body.
	 * @throws SyncException When there is no answer.
	 */
	private function ask( array $ask, int $timeout ): string {
		try {
			return $this->post( $ask, $timeout );
		} catch ( SyncException $e ) {
			$simple = min( $ask['max_tokens'], AiBudget::SAFE_OUTPUT );
			if ( ! in_array( $this->status, self::REFUSED, true ) || ( ! isset( $ask['reasoning_effort'] ) && $simple === $ask['max_tokens'] ) ) {
				throw $e;
			}
			$this->report['refused']    = $e->getMessage();
			$this->report['max_tokens'] = $simple;
			$ask['max_tokens']          = $simple;
			unset( $ask['reasoning_effort'] );
			return $this->post( $ask, $timeout );
		}
	}

	/**
	 * @param array<string,mixed> $ask Question.
	 * @return string Body.
	 * @throws SyncException When there is no answer.
	 */
	private function post( array $ask, int $timeout ): string {
		try {
			return $this->send( 'POST', '/chat/completions', self::json( $ask ), $timeout );
		} catch ( SyncException $e ) {
			if ( $ask['stream'] || ! in_array( $this->status, self::PROXY_TIMEOUTS, true ) ) {
				throw $e;
			}
			$ask['stream'] = true; // Trả từng mảnh thì máy chủ trung gian không ngắt vì chờ lâu.
			return $this->send( 'POST', '/chat/completions', self::json( $ask ), $timeout );
		}
	}

	/**
	 * @param array<string,mixed> $data decode().
	 */
	private function note( array $data, float $seconds ): void {
		$usage   = is_array( $data['usage'] ?? null ) ? $data['usage'] : [];
		$details = is_array( $usage['completion_tokens_details'] ?? null ) ? $usage['completion_tokens_details'] : [];

		$this->report['model']    = is_string( $data['model'] ?? null ) ? mb_substr( $data['model'], 0, 150 ) : '';
		$this->report['seconds']  = $seconds;
		$this->report['sent']     = self::number( $usage, [ 'prompt_tokens' ] );
		$this->report['received'] = self::number( $usage, [ 'completion_tokens' ] );
		$this->report['thought']  = self::number( $details, [ 'reasoning_tokens' ] );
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
	 * @throws SyncException When the stream stops before its end.
	 */
	private static function from_stream( string $raw ): array {
		$text   = '';
		$finish = '';
		$model  = '';
		$usage  = [];
		$seen   = false;
		$whole  = false;
		foreach ( explode( "\n", $raw ) as $line ) {
			$line  = 0 === strpos( $line, 'data:' ) ? trim( substr( $line, 5 ) ) : '';
			$whole = $whole || '[DONE]' === $line;
			$chunk = '' !== $line ? json_decode( $line, true ) : null;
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
			$model  = is_string( $chunk['model'] ?? null ) ? $chunk['model'] : $model;
			$usage  = is_array( $chunk['usage'] ?? null ) ? $chunk['usage'] : $usage;
		}
		if ( $seen && ! $whole && '' === $finish ) {
			throw new SyncException( 'Câu trả lời của AI bị đứt giữa chừng.', true );
		}
		return $seen ? [
			'model'   => $model,
			'usage'   => $usage,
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
