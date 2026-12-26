<?php
/**
 * Báo cho n8n (hoặc hệ thống tự động khác) ngay khi sổ kế toán chốt xong một hoặc nhiều ngày.
 *
 * Chỉ gửi khi bật "Gửi ngay khi chốt sổ" (mặc định tắt): sổ thường chốt lúc nửa đêm về sáng, gửi ngay
 * thì kế toán nhận file vào giờ đó. Khi tắt, n8n tự lấy các ngày mới chốt theo lịch của nó.
 *
 * Tin báo chỉ gồm ngày đã chốt, không có số liệu đơn hàng hay thông tin người mua. Bên nhận tự
 * lấy file qua API bot (giữ chỗ lần xuất, tải file, gửi, xác nhận), nên một tin báo giả hoặc
 * gửi lặp không làm gửi trùng file cho kế toán.
 *
 * Chữ ký: header X-Opl-Signature = "sha256=" . HMAC-SHA256(thân JSON, khóa ký), khóa ký là
 * SHA-256 (dạng hex) của khóa API bot. Website chỉ lưu mã băm này; bên nhận tính lại từ khóa bot.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Accounting;

use Opalina\ShopeeSync\Auth\BotToken;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class CloseWebhook {

	/** Hook nội bộ, Ledger::close_until() phát sau mỗi lượt chốt có ngày mới. */
	const HOOK = 'opl_shopee_days_closed';

	const EVENT_CLOSED = 'accounting.days_closed';
	const EVENT_TEST   = 'accounting.test';

	/** @var Settings */
	private $settings;

	/** @var Logger */
	private $log;

	public function __construct( Settings $settings, Logger $log ) {
		$this->settings = $settings;
		$this->log      = $log;
	}

	public function register(): void {
		add_action( self::HOOK, [ $this, 'on_closed' ], 10, 3 );
	}

	/**
	 * @param mixed $dates          Ngày vừa chốt (YYYY-MM-DD), cũ nhất trước.
	 * @param mixed $shop_id        Shop.
	 * @param mixed $closed_through Mọi ngày từ ngày bắt đầu sổ tới ngày này đã chốt.
	 */
	public function on_closed( $dates, $shop_id = 0, $closed_through = null ): void {
		if ( ! $this->settings->get( 'close_webhook_on_close' ) || '' === (string) $this->settings->get( 'close_webhook_url' ) ) {
			return;
		}
		if ( ! is_array( $dates ) || ! $dates ) {
			return;
		}
		$dates = array_values( array_filter( array_map( 'strval', $dates ) ) );
		$this->send( self::payload( self::EVENT_CLOSED, $dates, (int) $shop_id, is_string( $closed_through ) ? $closed_through : null ), false );
	}

	/**
	 * Gửi thử (chờ trả lời) để chủ shop kiểm tra địa chỉ n8n. Không phụ thuộc công tắc gửi khi chốt sổ.
	 *
	 * @return array{ok:bool,code:int,message:string}
	 */
	public function test( int $shop_id ): array {
		return $this->send( self::payload( self::EVENT_TEST, [], $shop_id, null ), true );
	}

	/**
	 * @param string[] $dates Ngày đã chốt.
	 * @return array{event:string,site:string,shop_id:int,dates:string[],from:?string,to:?string,closed_through:?string,sent_at:int,version:string}
	 */
	public static function payload( string $event, array $dates, int $shop_id, ?string $closed_through ): array {
		sort( $dates );
		return [
			'event'          => $event,
			'site'           => function_exists( 'home_url' ) ? (string) home_url( '/' ) : '',
			'shop_id'        => $shop_id,
			'dates'          => $dates,
			'from'           => $dates ? $dates[0] : null,
			'to'             => $dates ? $dates[ count( $dates ) - 1 ] : null,
			'closed_through' => $closed_through,
			'sent_at'        => time(),
			'version'        => defined( 'OPL_SHOPEE_VERSION' ) ? (string) OPL_SHOPEE_VERSION : '',
		];
	}

	/** "sha256=<hex>" của thân yêu cầu, khóa ký là mã băm SHA-256 (hex) của khóa API bot. */
	public static function signature( string $body, string $key_hash ): string {
		return 'sha256=' . hash_hmac( 'sha256', $body, $key_hash );
	}

	/**
	 * Chỉ nhận địa chỉ https có tên miền, không kèm tên đăng nhập/mật khẩu, tối đa 500 ký tự.
	 *
	 * @param mixed $url Giá trị nhập.
	 */
	public static function sanitize_url( $url ): string {
		$url = trim( is_string( $url ) ? $url : '' );
		if ( '' === $url || strlen( $url ) > 500 || preg_match( '/\s/', $url ) ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		return false === filter_var( $url, FILTER_VALIDATE_URL ) ? '' : $url;
	}

	/**
	 * @param array<string,mixed> $payload Nội dung.
	 * @return array{ok:bool,code:int,message:string}
	 */
	private function send( array $payload, bool $wait ): array {
		$url  = (string) $this->settings->get( 'close_webhook_url' );
		$info = BotToken::info();
		if ( '' === $url ) {
			return [
				'ok'      => false,
				'code'    => 0,
				'message' => 'Chưa nhập địa chỉ webhook.',
			];
		}
		if ( ! $info ) {
			$this->log->warning( 'accounting', 'Chưa có khóa API bot nên không báo được cho n8n khi chốt sổ. Tạo khóa ở Shopee Sync → Cài đặt → tab API cho bot.' );
			return [
				'ok'      => false,
				'code'    => 0,
				'message' => 'Chưa có khóa API bot. Tạo khóa trước: n8n cần khóa này để lấy file và kiểm tra chữ ký.',
			];
		}
		$body     = (string) wp_json_encode( $payload );
		$response = wp_remote_post(
			$url,
			[
				'timeout'     => $wait ? 15 : 5,
				'blocking'    => $wait,
				'redirection' => 0,
				'headers'     => [
					'Content-Type'    => 'application/json; charset=utf-8',
					'X-Opl-Event'     => (string) $payload['event'],
					'X-Opl-Signature' => self::signature( $body, $info['hash'] ),
				],
				'body'        => $body,
			]
		);

		$label = self::EVENT_TEST === $payload['event'] ? 'gửi thử' : 'ngày ' . implode( ', ', (array) $payload['dates'] );
		if ( is_wp_error( $response ) ) {
			$this->log->warning( 'accounting', 'Không báo được cho n8n (' . $label . '): ' . $response->get_error_message() );
			return [
				'ok'      => false,
				'code'    => 0,
				'message' => $response->get_error_message(),
			];
		}
		if ( ! $wait ) {
			$this->log->info( 'accounting', 'Đã báo n8n chốt sổ ' . $label . '.' );
			return [
				'ok'      => true,
				'code'    => 0,
				'message' => '',
			];
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$ok   = $code >= 200 && $code < 300;
		$this->log->log( $ok ? 'info' : 'warning', 'accounting', 'Báo n8n (' . $label . '): HTTP ' . $code . '.' );
		return [
			'ok'      => $ok,
			'code'    => $code,
			'message' => $ok ? '' : 'n8n trả HTTP ' . $code . '.',
		];
	}
}
