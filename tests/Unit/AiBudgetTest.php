<?php
/**
 * How long a question and its answer may be, what is sent for a reasoning level, and what "Test model" tells the owner.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Tests\Unit;

use Opalina\ShopeeSync\Ai\AiBudget;
use Opalina\ShopeeSync\Ai\AiCheck;
use Opalina\ShopeeSync\Ai\AiClient;
use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Catalog\CatalogJob;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\SyncException;
use PHPUnit\Framework\TestCase;

final class AiBudgetTest extends TestCase {

	/** @var array<int,array<string,mixed>> */
	private $sent = [];

	protected function setUp(): void {
		$GLOBALS['opl_test_options'] = [];
		$this->sent                  = [];
	}

	protected function tearDown(): void {
		$GLOBALS['opl_test_options'] = [];
	}

	/**
	 * @param array<int,array{0:int,1:string}> $answers Answers in order.
	 */
	private function client( AiBudget $budget, array $answers ): AiClient {
		return new AiClient(
			'https://ai.test/v1',
			'k',
			'm',
			function ( $method, $url, $body ) use ( &$answers ) {
				$this->sent[] = (array) json_decode( (string) $body, true );
				return array_shift( $answers );
			},
			false,
			$budget
		);
	}

	private static function answer( array $more = [] ): string {
		return (string) json_encode( $more + [ 'choices' => [ [ 'message' => [ 'content' => 'xong' ], 'finish_reason' => 'stop' ] ] ] );
	}

	public function test_thinking_has_its_own_room(): void {
		foreach ( AiBudget::LEVELS as $level => $unused ) {
			$budget = new AiBudget( $level, 0, 200000 );
			$this->assertSame( AiClient::POST_TOKENS + $budget->thinking(), $budget->max_tokens( AiClient::POST_TOKENS, 12000 ), $level );
			$this->assertTrue( $budget->fits_post(), $level );
		}
		// Bảng của 9Router: phần chừa phải lớn hơn số token nó cho model nghĩ, nếu không bài bị cắt.
		foreach ( [ 'low' => 1024, 'medium' => 8192, 'high' => 24576, 'xhigh' => 32768 ] as $level => $tokens ) {
			$this->assertGreaterThan( $tokens, ( new AiBudget( $level ) )->thinking() );
		}
	}

	public function test_context_follows_the_model(): void {
		$this->assertSame( AiBudget::DEFAULT_CONTEXT, ( new AiBudget() )->context(), 'Không biết gì thì lấy mức phổ biến.' );
		$this->assertSame( 400000, ( new AiBudget( 'auto', 0, 400000 ) )->context() );
		$this->assertSame( 32000, ( new AiBudget( 'auto', 128000, 32000 ) )->context(), 'Chọn quá khả năng của model thì lấy mức của model.' );
		$this->assertSame( 64000, ( new AiBudget( 'auto', 64000 ) )->context() );
		$small = new AiBudget( 'auto', 32000 );
		$this->assertLessThan( ( new AiBudget() )->material(), $small->material(), 'Context nhỏ thì gửi ít dữ liệu hơn.' );
		$this->assertTrue( $small->fits_post() || $small->post_tokens() > AiBudget::SHORTEST );
		$this->assertFalse( ( new AiBudget( 'high', 0, 32000 ) )->fits_post() );
		$this->assertSame( 8192, ( new AiBudget( 'auto', 0, 128000, 8192 ) )->max_tokens( 16000, 1000 ), 'Không xin dài hơn mức model trả được.' );
		$this->assertSame( [ '128K', '1M', '1,5M', '500' ], [ AiBudget::short( 128000 ), AiBudget::short( 1000000 ), AiBudget::short( 1500000 ), AiBudget::short( 500 ) ] );
		$this->expectException( SyncException::class );
		$this->expectExceptionMessage( 'không đủ cho câu hỏi này' );
		$small->max_tokens( 16000, 28000 );
	}

	/** Tự động là không gửi gì; mức cao thì gửi và nhận từng mảnh để 9Router không ngắt sau 60 giây. */
	public function test_what_is_sent(): void {
		$client = $this->client( new AiBudget( 'auto' ), [ [ 200, self::answer() ] ] );
		$client->chat( '', 'hỏi' );
		$this->assertArrayNotHasKey( 'reasoning_effort', $this->sent[0] );
		$this->assertFalse( $this->sent[0]['stream'] );
		$this->assertSame( 32000, $this->sent[0]['max_tokens'] );

		$stream = "data: {\"model\":\"claude-opus-5-5\",\"choices\":[{\"delta\":{\"reasoning_content\":\"nghĩ\"}}]}\r\ndata: {\"choices\":[{\"delta\":{\"content\":\"xong\"},\"finish_reason\":\"stop\"}]}\r\ndata: {\"choices\":[],\"usage\":{\"prompt_tokens\":40,\"completion_tokens\":900,\"completion_tokens_details\":{\"reasoning_tokens\":850}}}\r\ndata: [DONE]\r\n";
		$client = $this->client( new AiBudget( 'high' ), [ [ 200, $stream ] ] );
		$this->assertSame( 'xong', $client->chat( '', 'hỏi', 4000 ) );
		$this->assertSame( [ 'high', true, 32000 ], [ $this->sent[1]['reasoning_effort'], $this->sent[1]['stream'], $this->sent[1]['max_tokens'] ] );
		$report = $client->report();
		$this->assertSame( [ 'claude-opus-5-5', 40, 900, 850, '' ], [ $report['model'], $report['sent'], $report['received'], $report['thought'], $report['refused'] ] );
	}

	public function test_a_refused_level_is_left_out(): void {
		$client = $this->client( new AiBudget( 'xhigh' ), [ [ 400, '{"error":{"message":"reasoning_effort xhigh is not supported"}}' ], [ 200, self::answer() ] ] );
		$this->assertSame( 'xong', $client->chat( '', 'hỏi' ) );
		$this->assertArrayNotHasKey( 'reasoning_effort', $this->sent[1] );
		$this->assertSame( AiBudget::SAFE_OUTPUT, $this->sent[1]['max_tokens'] );
		$this->assertStringContainsString( 'not supported', $client->report()['refused'] );

		// Lỗi khác, hoặc không còn gì để bỏ: báo ngay.
		foreach ( [ [ 'xhigh', 401 ], [ 'xhigh', 429 ] ] as [ $level, $status ] ) {
			$this->sent = [];
			try {
				$this->client( new AiBudget( $level ), [ [ $status, '{}' ] ] )->chat( '', 'hỏi' );
				$this->fail( (string) $status );
			} catch ( SyncException $e ) {
				$this->assertCount( 1, $this->sent );
			}
		}
	}

	public function test_a_broken_stream_is_not_taken_for_a_post(): void {
		try {
			AiClient::decode( "data: {\"choices\":[{\"delta\":{\"content\":\"nửa bài\"}}]}\ndata: {\"choices\":[{\"del" );
			$this->fail( 'Expected exception' );
		} catch ( SyncException $e ) {
			$this->assertStringContainsString( 'đứt giữa chừng', $e->getMessage() );
			$this->assertTrue( $e->is_retryable() );
		}
	}

	public function test_settings_and_the_limits_of_the_gateway(): void {
		$settings = new Settings();
		$config   = new AiConfig( $settings );
		$this->assertSame( [ 0, 'auto' ], [ $config->context(), $config->reasoning() ] );
		$settings->update( [ 'ai_context' => 200000, 'ai_reasoning' => 'high', 'ai_model' => 'opalina-woo-shopee' ] );
		$this->assertSame( [ 200000, 'high' ], [ $config->context(), $config->reasoning() ] );
		$settings->update( [ 'ai_context' => 12345, 'ai_reasoning' => 'siêu cao' ] );
		$this->assertSame( [ 0, 'auto' ], [ $config->context(), $config->reasoning() ] );

		$client = $this->client( new AiBudget(), [ [ 200, '{"data":[{"id":"opalina-woo-shopee","context_length":200000,"max_completion_tokens":64000},{"id":"a","context_length":"lạ"}]}' ] ] );
		AiConfig::save_models( $client->models() );
		$this->assertSame( [ 'a' => [ 'context' => 0, 'output' => 0 ], 'opalina-woo-shopee' => [ 'context' => 200000, 'output' => 64000 ] ], AiConfig::models() );
		$this->assertSame( 200000, AiConfig::budget( 'opalina-woo-shopee', 0, 'auto' )->context() );
		$GLOBALS['opl_test_options'][ AiConfig::MODELS_OPTION ] = [ 'cũ', 'model-b' ];
		$this->assertSame( [ 'cũ', 'model-b' ], array_keys( AiConfig::models() ), 'Danh sách lưu từ bản trước vẫn đọc được.' );

		$settings->update( [ 'ai_reasoning' => 'max' ] );
		$this->assertGreaterThan( 2 * 840, CatalogJob::longest_chat( $settings ), 'Không cho lượt khác nhận lại bản nháp khi AI còn đang viết.' );
	}

	/** Thử giá trị chưa lưu: khóa đã lưu không bao giờ đi sang máy chủ khác. */
	public function test_typed_values_never_leak_the_saved_key(): void {
		$settings = new Settings();
		$config   = new AiConfig( $settings );
		$settings->update( [ 'ai_url' => 'https://ai.test/v1', 'ai_model' => 'm' ] );
		$config->save_key( 'sk-bi-mat' );
		$typed = [ 'url' => 'https://ai.test/v1', 'lan' => false, 'key' => '', 'model' => 'm', 'context' => 0, 'reasoning' => 'auto' ];
		$key   = static function ( AiClient $client ): string {
			$read = new \ReflectionProperty( AiClient::class, 'key' );
			$read->setAccessible( true );
			return (string) $read->getValue( $client );
		};
		$this->assertSame( 'sk-bi-mat', $key( $config->typed_client( $typed ) ) );
		$this->assertSame( 'moi', $key( $config->typed_client( array_merge( $typed, [ 'url' => 'https://khac.test/v1', 'key' => 'moi' ] ) ) ) );
		$this->assertSame( '', $key( $config->typed_client( array_merge( $typed, [ 'url' => 'http://192.168.1.201:20128/v1', 'lan' => true ] ) ) ) );
		foreach ( [ [ 'https://khac.test/v1', '', 'khác máy chủ đã lưu' ], [ 'http://khac.test/v1', '', 'Chưa thử được: ' ], [ 'https://ai.test/v1', "a\r\nX-La: 1", 'không hợp lệ' ] ] as [ $url, $new, $text ] ) {
			try {
				$config->typed_client( array_merge( $typed, [ 'url' => $url, 'key' => $new ] ) );
				$this->fail( $url );
			} catch ( SyncException $e ) {
				$this->assertStringContainsString( $text, $e->getMessage() );
			}
		}
	}

	public function test_the_report_for_the_owner(): void {
		$client = $this->client( new AiBudget( 'high', 0, 200000, 64000 ), [ [ 200, self::answer( [ 'model' => 'claude-opus-5-5' ] ) ] ] );
		$client->chat( '', 'hỏi' );
		$rows = AiCheck::rows( $client->report(), $client->budget(), 'opalina-woo-shopee', 'xong', [ 'context' => 200000, 'output' => 64000 ] );
		$text = implode( "\n", array_column( $rows, 'text' ) );
		$this->assertSame( [ 'ok' ], array_values( array_unique( array_column( $rows, 'tone' ) ) ), $text );
		foreach ( [ 'opalina-woo-shopee → claude-opus-5-5', '200K token (model nhận 200K, viết tối đa 64K)', 'Cao: cổng đã nhận', 'Đủ dài cho một bài chuẩn', '44K token' ] as $part ) {
			$this->assertStringContainsString( $part, $text );
		}
		$client = $this->client( new AiBudget( 'max', 0, 64000 ), [ [ 400, '{"error":"no"}' ], [ 200, self::answer() ] ] );
		$client->chat( '', 'hỏi' );
		$rows = array_column( AiCheck::rows( $client->report(), $client->budget(), 'm', 'xong', null ), null, 'label' );
		$this->assertSame( [ 'warn', 'warn', 'warn' ], [ $rows['Model']['tone'], $rows['Suy luận']['tone'], $rows['Bài sản phẩm']['tone'] ] );
		$this->assertStringContainsString( 'chỉ xin được 8K token', $rows['Bài sản phẩm']['text'] );
		$client = $this->client( new AiBudget( 'high', 0, 32000 ), [ [ 200, self::answer() ] ] );
		$client->chat( '', 'hỏi' );
		$rows = array_column( AiCheck::rows( $client->report(), $client->budget(), 'm', 'xong', [ 'context' => 32000, 'output' => 0 ] ), null, 'label' );
		$this->assertSame( [ 'ok', 'warn' ], [ $rows['Suy luận']['tone'], $rows['Bài sản phẩm']['tone'] ] );
	}
}
