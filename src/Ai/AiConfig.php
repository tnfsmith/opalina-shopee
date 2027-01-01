<?php
/**
 * Connection to the shop's own AI gateway (9Router, Hermes or anything that speaks the OpenAI API). The key is
 * encrypted in the database, or comes from wp-config.php:
 *   define( 'OPL_SHOPEE_AI_KEY', '...' );
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ai;

use Opalina\ShopeeSync\Ads\AdsResearch;
use Opalina\ShopeeSync\Crypto\Vault;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class AiConfig {

	const DEFAULT_URL = 'https://9router.aivnd.com/v1';

	/** Model vẽ ảnh: Sunburst là bản nhiều chi tiết của GPT Image 2.6, Flare là bản nhỏ, nhanh (tài liệu OpenAI, 11/2026). */
	const IMAGE_MODEL = 'cx/gpt-image-2.6-sunburst';

	/** Model mặc định tới hết 0.50.1. */
	const OLD_IMAGE_MODEL = 'cx/gpt-image-2.6-flare';

	/** Chất lượng ảnh gửi cho model => tên trên trang. Mức low chỉ để phác nhanh nên không có ở đây. */
	const QUALITIES = [
		'medium' => 'Vừa',
		'high'   => 'Cao',
		'xhigh'  => 'Rất cao',
		'max'    => 'Tối đa',
	];

	const QUALITY = 'high';

	/** 9Router đưa hai mức này qua một model chữ trung gian, không gọi thẳng cổng ảnh. */
	const DETOUR = [ 'xhigh', 'max' ];

	const KEY_OPTION = 'opl_shopee_ai_key';

	/** Các khóa Tavily cho phần nghiên cứu nâng cao, mã hóa như khóa AI. */
	const TAVILY_OPTION = 'opl_shopee_tavily_key';

	/** Danh sách model của lần kiểm tra gần nhất: tên => context và độ dài trả lời. */
	const MODELS_OPTION = 'opl_shopee_ai_models';

	/** Các model vẽ ảnh của lần kiểm tra gần nhất. */
	const IMAGES_OPTION = 'opl_shopee_ai_image_models';

	/** Máy chủ trên chính máy này: luôn được dùng http vì khóa không đi ra mạng. */
	const LOOPBACK = [ 'localhost', '127.0.0.1', '[::1]' ];

	/** Dải IP nội bộ (RFC 1918 và loopback). Không có 169.254.x: đó là nơi các máy chủ đám mây để lộ khóa của chúng. */
	const LAN_IP = '/^(?:10\.|127\.|192\.168\.|172\.(?:1[6-9]|2\d|3[01])\.)/';

	/** Tên máy chỉ có trong mạng nội bộ: "dell-t7910", "may-chu.local". */
	const LAN_NAME = '/^[a-z][a-z0-9-]*(?:(?:\.[a-z0-9-]+)*\.(?:local|lan|internal|home\.arpa))?$/';

	/** @var Settings */
	private $settings;

	/** @var Vault */
	private $vault;

	public function __construct( Settings $settings, ?Vault $vault = null ) {
		$this->settings = $settings;
		$this->vault    = $vault ?? new Vault( 'opalina-shopee-ai-v1', 'opl-ai-v1' );
	}

	/**
	 * Is this machine inside the local network? Only addresses written as private IPs or local names count, so a key
	 * can never travel over the Internet unencrypted.
	 */
	public static function is_lan( string $url ): bool {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( in_array( $host, self::LOOPBACK, true ) ) {
			return true;
		}
		$ip = trim( $host, '[]' );
		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return 1 === preg_match( self::LAN_IP, $ip );
		}
		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return 1 === preg_match( '/^f[cd]/', $ip );
		}
		return 1 === preg_match( self::LAN_NAME, $host );
	}

	/**
	 * Base address ending in /v1, whatever form it was typed in.
	 *
	 * @param mixed $url Address.
	 * @param bool  $lan The owner allows plain http inside the local network.
	 * @return string '' when the key may not be sent there.
	 */
	public static function normalize( $url, bool $lan ): string {
		$url    = trim( is_scalar( $url ) ? (string) $url : '' );
		$url    = (string) preg_replace( '#/(?:chat/completions|models)?/*$#i', '', $url );
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		$host   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host || strlen( $url ) > 300 || preg_match( '/[\s"\'<>?#@]/', $url ) ) {
			return '';
		}
		if ( 'https' !== $scheme && ! ( 'http' === $scheme && ( in_array( $host, self::LOOPBACK, true ) || ( $lan && self::is_lan( $url ) ) ) ) ) {
			return '';
		}
		return '' === trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ) ? $url . '/v1' : $url;
	}

	/**
	 * Address for the settings: one that is not usable becomes the default one.
	 *
	 * @param mixed $url Address.
	 */
	public static function sanitize_url( $url, bool $lan = false ): string {
		$clean = self::normalize( $url, $lan );
		return '' !== $clean ? $clean : self::DEFAULT_URL;
	}

	/** Why a typed address cannot be saved ('' when it can). */
	public static function problem( string $url, bool $lan ): string {
		if ( '' === trim( $url ) || '' !== self::normalize( $url, $lan ) ) {
			return '';
		}
		if ( '' !== self::normalize( $url, true ) ) {
			return 'Chưa lưu: đây là địa chỉ http trong mạng LAN. Đánh dấu ô "Cho phép gọi trong mạng LAN", nhập lại rồi lưu.';
		}
		if ( 'http' === strtolower( (string) wp_parse_url( trim( $url ), PHP_URL_SCHEME ) ) ) {
			return 'Chưa lưu: địa chỉ ngoài Internet phải dùng https://, vì http:// làm lộ khóa API. http:// chỉ dùng cho địa chỉ trong mạng LAN.';
		}
		return 'Chưa lưu: địa chỉ AI không hợp lệ. Ví dụ đúng: https://ten-mien/v1 hoặc http://192.168.1.201:20128/v1.';
	}

	public function enabled(): bool {
		return (bool) $this->settings->get( 'ai_enabled' );
	}

	public function url(): string {
		return (string) $this->settings->get( 'ai_url' );
	}

	public function model(): string {
		return (string) $this->settings->get( 'ai_model' );
	}

	/** Model that makes pictures. */
	public function image_model(): string {
		return (string) $this->settings->get( 'ai_image_model' );
	}

	/** How much detail it is asked for, one of QUALITIES. */
	public function image_quality(): string {
		return self::quality( $this->settings->get( 'ai_image_quality' ) );
	}

	/**
	 * @param mixed $quality Chosen value.
	 */
	public static function quality( $quality ): string {
		return is_string( $quality ) && isset( self::QUALITIES[ $quality ] ) ? $quality : self::QUALITY;
	}

	/** Once, with 0.51.0: who still had the old default gets the better model. A choice made later stays. */
	public static function renew_image_model( Settings $settings ): void {
		if ( self::OLD_IMAGE_MODEL === $settings->get( 'ai_image_model' ) ) {
			$settings->update( [ 'ai_image_model' => self::IMAGE_MODEL ] );
		}
	}

	/**
	 * @param mixed $model Typed name.
	 */
	public static function sanitize_model( $model ): string {
		return substr( (string) preg_replace( '/[^A-Za-z0-9._:\/@()+-]/', '', is_scalar( $model ) ? (string) $model : '' ), 0, 150 );
	}

	/** Context the owner chose, 0 = what the model has. */
	public function context(): int {
		return (int) $this->settings->get( 'ai_context' );
	}

	/** Reasoning level the owner chose, one of AiBudget::LEVELS. */
	public function reasoning(): string {
		return (string) $this->settings->get( 'ai_reasoning' );
	}

	/**
	 * Models of the last check.
	 *
	 * @return array<string,array{context:int,output:int}>
	 */
	public static function models(): array {
		$saved = get_option( self::MODELS_OPTION, [] );
		$out   = [];
		foreach ( is_array( $saved ) ? $saved : [] as $name => $limits ) {
			// Trước 0.17.0 chỉ lưu tên.
			$out[ is_string( $limits ) ? $limits : (string) $name ] = [
				'context' => is_array( $limits ) ? (int) ( $limits['context'] ?? 0 ) : 0,
				'output'  => is_array( $limits ) ? (int) ( $limits['output'] ?? 0 ) : 0,
			];
		}
		return $out;
	}

	/**
	 * @param array<string,array{context:int,output:int}> $models AiClient::models().
	 */
	public static function save_models( array $models ): void {
		update_option( self::MODELS_OPTION, $models, false );
	}

	/**
	 * Models that make pictures, of the last check.
	 *
	 * @return string[]
	 */
	public static function image_models(): array {
		$saved = get_option( self::IMAGES_OPTION, [] );
		return is_array( $saved ) ? array_map( 'strval', $saved ) : [];
	}

	/**
	 * @param string[] $models AiClient::image_models().
	 */
	public static function save_image_models( array $models ): void {
		update_option( self::IMAGES_OPTION, $models, false );
	}

	/** What one question may use, with the limits the gateway gives for this model. */
	public static function budget( string $model, int $context, string $reasoning ): AiBudget {
		$limits = self::models()[ $model ] ?? [
			'context' => 0,
			'output'  => 0,
		];
		return new AiBudget( $reasoning, $context, $limits['context'], $limits['output'] );
	}

	public function lan_allowed(): bool {
		return (bool) $this->settings->get( 'ai_lan' );
	}

	/** The owner allows the local network, and the gateway is there. */
	public function in_lan(): bool {
		return $this->lan_allowed() && self::is_lan( $this->url() );
	}

	/** Can the AI buttons be used? A gateway in the local network may work without a key. */
	public function ready(): bool {
		return $this->enabled() && '' !== $this->model() && ( '' !== $this->key() || $this->in_lan() );
	}

	public static function key_in_config(): bool {
		return defined( 'OPL_SHOPEE_AI_KEY' ) && '' !== trim( (string) constant( 'OPL_SHOPEE_AI_KEY' ) );
	}

	/** '' when there is none, or when it can no longer be decrypted. */
	public function key(): string {
		if ( self::key_in_config() ) {
			return trim( (string) constant( 'OPL_SHOPEE_AI_KEY' ) );
		}
		$sealed = get_option( self::KEY_OPTION, '' );
		if ( ! is_string( $sealed ) || '' === $sealed ) {
			return '';
		}
		try {
			return (string) ( $this->vault->unseal( $sealed )['key'] ?? '' );
		} catch ( SyncException $e ) {
			return '';
		}
	}

	/**
	 * @param string $key New key, '' = forget it.
	 * @throws SyncException When the key is not usable.
	 */
	public function save_key( string $key ): void {
		$key = trim( $key );
		if ( '' === $key ) {
			delete_option( self::KEY_OPTION );
			return;
		}
		self::check_key( $key );
		update_option( self::KEY_OPTION, $this->vault->seal( [ 'key' => $key ] ), false );
	}

	/** "Nghiên cứu nâng cao" through Tavily Research: '' = off, mini or pro. */
	public function research(): string {
		return TavilyResearch::level( $this->settings->get( 'ai_research' ) );
	}

	/** How many times a week it may run: 1 to AdsResearch::MOST. */
	public function research_times(): int {
		return AdsResearch::times( $this->settings->get( 'ai_research_times' ) );
	}

	public static function tavily_in_config(): bool {
		return defined( 'OPL_SHOPEE_TAVILY_KEY' ) && '' !== trim( (string) constant( 'OPL_SHOPEE_TAVILY_KEY' ) );
	}

	/** How several Tavily keys take turns: TavilyKeys::MODES. */
	public function tavily_rotate(): string {
		return TavilyKeys::mode( $this->settings->get( 'ai_tavily_rotate' ) );
	}

	/**
	 * The Tavily keys, in the order they were added: they go only to api.tavily.com. In wp-config.php several keys are
	 * separated by commas.
	 *
	 * @return string[]
	 */
	public function tavily_keys(): array {
		if ( self::tavily_in_config() ) {
			return array_values( array_filter( TavilyKeys::split( (string) constant( 'OPL_SHOPEE_TAVILY_KEY' ) ), [ TavilyKeys::class, 'valid' ] ) );
		}
		$sealed = get_option( self::TAVILY_OPTION, '' );
		if ( ! is_string( $sealed ) || '' === $sealed ) {
			return [];
		}
		try {
			$open = $this->vault->unseal( $sealed );
		} catch ( SyncException $e ) {
			return [];
		}
		$keys = isset( $open['keys'] ) && is_array( $open['keys'] ) ? $open['keys'] : [ $open['tavily'] ?? '' ]; // Bản 0.22.0 lưu một khóa.
		return array_values( array_filter( array_map( 'strval', $keys ), [ TavilyKeys::class, 'valid' ] ) );
	}

	/** The first Tavily key, '' when there is none. */
	public function tavily_key(): string {
		return $this->tavily_keys()[0] ?? '';
	}

	/**
	 * Id => last four characters of each key, for the page.
	 *
	 * @return array<string,string>
	 */
	public function tavily_ids(): array {
		$out = [];
		foreach ( $this->tavily_keys() as $key ) {
			$out[ TavilyKeys::id( $key ) ] = TavilyKeys::tail( $key );
		}
		return $out;
	}

	/**
	 * Keep exactly these keys.
	 *
	 * @param string[] $keys Keys, [] = forget them all.
	 * @throws SyncException When one is not a Tavily key.
	 */
	public function save_tavily_keys( array $keys ): void {
		$keys = array_values( array_unique( array_filter( array_map( 'trim', array_map( 'strval', $keys ) ) ) ) );
		if ( ! $keys ) {
			delete_option( self::TAVILY_OPTION );
			TavilyKeys::keep( [] );
			return;
		}
		foreach ( $keys as $key ) {
			if ( ! TavilyKeys::valid( $key ) ) {
				throw new SyncException( 'Khóa Tavily không hợp lệ: khóa của Tavily bắt đầu bằng "tvly-" (lấy ở app.tavily.com → API Keys). Không dán khóa 9Router vào ô này.' );
			}
		}
		if ( count( $keys ) > TavilyKeys::MAX ) {
			throw new SyncException( 'Chỉ giữ được tối đa ' . TavilyKeys::MAX . ' khóa Tavily.' );
		}
		update_option( self::TAVILY_OPTION, $this->vault->seal( [ 'keys' => $keys ] ), false );
		TavilyKeys::keep( array_map( [ TavilyKeys::class, 'id' ], $keys ) );
	}

	/**
	 * Add keys typed in one box (several separated by spaces or commas) to those kept.
	 *
	 * @return int How many are new.
	 * @throws SyncException When one is not a Tavily key.
	 */
	public function add_tavily_keys( string $typed ): int {
		$old = $this->tavily_keys();
		$new = array_values( array_diff( TavilyKeys::split( $typed ), $old ) );
		if ( $new ) {
			$this->save_tavily_keys( array_merge( $old, $new ) );
		}
		return count( $new );
	}

	/**
	 * @param string $key Keys, '' = forget them all. Replaces those kept.
	 * @throws SyncException When it is not a Tavily key.
	 */
	public function save_tavily_key( string $key ): void {
		$this->save_tavily_keys( TavilyKeys::split( $key ) );
	}

	/**
	 * Forget one key.
	 *
	 * @return string Its last four characters, '' when there was no such key.
	 */
	public function forget_tavily_key( string $id ): string {
		$keys = $this->tavily_keys();
		foreach ( $keys as $i => $key ) {
			if ( TavilyKeys::id( $key ) === $id ) {
				unset( $keys[ $i ] );
				$this->save_tavily_keys( $keys );
				return TavilyKeys::tail( $key );
			}
		}
		return '';
	}

	/**
	 * A Tavily client for one key, by its id; the first key when no id is given.
	 *
	 * @throws SyncException When there is no such key.
	 */
	public function tavily( string $id = '', ?callable $transport = null ): TavilyResearch {
		foreach ( $this->tavily_keys() as $key ) {
			if ( '' === $id || TavilyKeys::id( $key ) === $id ) {
				return new TavilyResearch( $key, $transport );
			}
		}
		throw new SyncException( '' === $id ? 'Chưa có khóa Tavily. Vào Shopee Sync → Cấu hình AI → Nghiên cứu nâng cao để nhập.' : 'Khóa Tavily này đã bị xóa.' );
	}

	/**
	 * @throws SyncException When the key is not usable: it ends up in an HTTP header.
	 */
	private static function check_key( string $key ): void {
		if ( strlen( $key ) > 500 || ! preg_match( '/^[\x21-\x7E]+$/D', $key ) ) {
			throw new SyncException( 'Khóa AI không hợp lệ (chỉ gồm ký tự in được, không có khoảng trắng).' );
		}
	}

	/**
	 * @throws SyncException When the connection is not set up.
	 */
	public function client( ?string $reasoning = null ): AiClient {
		$key = $this->key();
		if ( '' === $key && ! $this->in_lan() ) {
			throw new SyncException( 'Chưa có khóa AI. Vào Shopee Sync → Cấu hình AI để nhập.' );
		}
		return new AiClient( $this->url(), $key, $this->model(), null, $this->in_lan(), self::budget( $this->model(), $this->context(), $reasoning ?? $this->reasoning() ) );
	}

	/**
	 * A client for the values on the settings page before they are saved. The saved key goes only to the host it was
	 * saved for.
	 *
	 * @param array{url:string,lan:bool,key:string,model:string,context:int,reasoning:string} $typed Values of the form.
	 * @throws SyncException When they are not usable.
	 */
	public function typed_client( array $typed ): AiClient {
		$problem = self::problem( $typed['url'], $typed['lan'] );
		if ( '' !== $problem ) {
			throw new SyncException( str_replace( 'Chưa lưu: ', 'Chưa thử được: ', $problem ) );
		}
		$url  = self::sanitize_url( $typed['url'], $typed['lan'] );
		$lan  = $typed['lan'] && self::is_lan( $url );
		$key  = trim( $typed['key'] );
		$same = wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( $this->url(), PHP_URL_HOST );
		if ( '' !== $key ) {
			self::check_key( $key );
		} elseif ( $same ) {
			$key = $this->key();
		}
		if ( '' === $key && ! $lan ) {
			throw new SyncException( $same ? 'Chưa có khóa API. Dán khóa vào ô Khóa API rồi thử lại.' : 'Địa chỉ này khác máy chủ đã lưu. Dán khóa của máy chủ mới vào ô Khóa API rồi thử lại.' );
		}
		$model = self::sanitize_model( $typed['model'] );
		return new AiClient( $url, $key, $model, null, $lan, self::budget( $model, $typed['context'], $typed['reasoning'] ) );
	}
}
