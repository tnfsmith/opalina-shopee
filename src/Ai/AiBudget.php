<?php
/**
 * How long one question to the AI may be: what is sent, what the model thinks, and what it writes all have to fit in
 * the model's context. Thinking counts as output everywhere, so a high reasoning level with a small output limit cuts
 * the post in half.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ai;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class AiBudget {

	/** Không gửi mức suy luận: để model tự quyết. */
	const AUTO = 'auto';

	const THINKING = 0;
	const SECONDS  = 1;

	/**
	 * Mức suy luận => [ token chừa cho suy luận, số giây chờ câu trả lời ]. 9Router đổi mức sang token theo bảng:
	 * low 1.024, medium 8.192, high 24.576, xhigh 32.768, max 128.000; ở đây chừa dư một chút.
	 */
	const LEVELS = [
		self::AUTO => [ 16000, 240 ],
		'low'      => [ 4000, 180 ],
		'medium'   => [ 12000, 300 ],
		'high'     => [ 28000, 420 ],
		'xhigh'    => [ 40000, 540 ],
		'max'      => [ 110000, 840 ],
	];

	/** Các mức context cho chọn (token), 0 = theo model. */
	const CONTEXTS = [ 0, 32000, 64000, 128000, 200000, 400000, 1000000 ];

	/** Khi cổng không nói model nhận được bao nhiêu. */
	const DEFAULT_CONTEXT = 128000;

	/** Bài sản phẩm đầy đủ kèm JSON dài khoảng 4.000–6.000 token. Không đủ chừng này thì không hỏi. */
	const SHORTEST = 6000;

	/** Phần chừa cho khung tin nhắn và sai số khi ước lượng. */
	const RESERVE = 500;

	/** Giới hạn gửi lại khi cổng không nhận các thông số đã chọn: mọi model còn dùng được đều nhận. */
	const SAFE_OUTPUT = 8000;

	/** @var int */
	private $context;

	/** @var int */
	private $output;

	/** @var string */
	private $reasoning;

	/**
	 * @param int $context Chosen context, 0 = what the model has.
	 * @param int $known   Context of the model as the gateway says, 0 = unknown.
	 * @param int $output  Longest answer of the model as the gateway says, 0 = unknown.
	 */
	public function __construct( string $reasoning = self::AUTO, int $context = 0, int $known = 0, int $output = 0 ) {
		$this->reasoning = isset( self::LEVELS[ $reasoning ] ) ? $reasoning : self::AUTO;
		$this->context   = $context > 0 && $known > 0 ? min( $context, $known ) : max( $context, $known );
		$this->context   = $this->context > 0 ? $this->context : self::DEFAULT_CONTEXT;
		$this->output    = max( 0, $output );
	}

	public function context(): int {
		return $this->context;
	}

	/** What is sent as reasoning_effort, '' = nothing. */
	public function effort(): string {
		return self::AUTO === $this->reasoning ? '' : $this->reasoning;
	}

	/** Tokens kept for thinking. */
	public function thinking(): int {
		return self::LEVELS[ $this->reasoning ][ self::THINKING ];
	}

	/** Seconds to wait for a whole post. */
	public function timeout(): int {
		return self::LEVELS[ $this->reasoning ][ self::SECONDS ];
	}

	/** Vietnamese takes about one token for two or three characters; counted on the safe side. */
	public static function tokens( string $text ): int {
		return (int) ceil( mb_strlen( $text ) / 2 );
	}

	/**
	 * max_tokens of one question.
	 *
	 * @param int $answer Tokens the answer itself may need.
	 * @param int $asked  Tokens of the question.
	 * @throws SyncException When too little is left to answer.
	 */
	public function max_tokens( int $answer, int $asked ): int {
		$room = $this->context - $asked - self::RESERVE;
		if ( $room < min( $answer, self::SHORTEST ) ) {
			throw new SyncException( 'Context ' . self::short( $this->context ) . ' không đủ cho câu hỏi này (dữ liệu gửi đi khoảng ' . self::short( $asked ) . ' token). Vào Cấu hình AI, chọn context lớn hơn hoặc model khác.' );
		}
		$max = min( $answer + $this->thinking(), $room );
		return $this->output > 0 ? min( $max, $this->output ) : $max;
	}

	/** max_tokens of an ordinary product post: the question is about 12.000 tokens, less when the context is small. */
	public function post_tokens(): int {
		return $this->max_tokens( AiClient::POST_TOKENS, min( 12000, intdiv( $this->context, 3 ) ) );
	}

	/** Is there room for a whole post after the thinking? */
	public function fits_post(): bool {
		return $this->post_tokens() - $this->thinking() >= self::SHORTEST;
	}

	/** Longest text of one kind (description, model post...) that is sent, in characters. */
	public function material(): int {
		return min( 40000, max( 6000, intdiv( $this->context, 5 ) ) );
	}

	/** 128000 → "128K", 1000000 → "1M". */
	public static function short( int $tokens ): string {
		if ( $tokens >= 1000000 ) {
			return rtrim( rtrim( number_format( $tokens / 1000000, 1, ',', '' ), '0' ), ',' ) . 'M';
		}
		return $tokens >= 1000 ? round( $tokens / 1000 ) . 'K' : (string) $tokens;
	}
}
