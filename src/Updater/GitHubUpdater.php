<?php
/**
 * Updates from GitHub Releases (Update URI: https://github.com/tnfsmith/opalina-shopee).
 *
 * The release must carry an asset named opalina-shopee-sync.zip (built by the
 * release workflow). For a private repository define in wp-config.php:
 *   define( 'OPL_SHOPEE_GITHUB_TOKEN', 'github_pat_…' ); // fine-grained, Contents: read-only
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Updater;

use Opalina\ShopeeSync\Support\Notifier;

defined( 'ABSPATH' ) || exit;

final class GitHubUpdater {

	const REPO      = 'tnfsmith/opalina-shopee';
	const ASSET     = 'opalina-shopee-sync.zip';
	const TRANSIENT = 'opl_shopee_github_release';

	const STATUS_OPTION = 'opl_shopee_update_status';

	const ALERT = 'updater';

	/** Vì sao khóa GitHub không dùng được (mã lưu trong STATUS_OPTION, trang Cài đặt hiện cách sửa theo mã này). */
	const CAUSE_NO_KEY   = 'no_key';
	const CAUSE_BAD_KEY  = 'bad_key';
	const CAUSE_ACCOUNT  = 'account';
	const CAUSE_REPO     = 'repo';
	const CAUSE_CONTENTS = 'contents';

	/** @var Notifier */
	private $notifier;

	public function __construct( Notifier $notifier ) {
		$this->notifier = $notifier;
	}

	public function register(): void {
		add_filter( 'update_plugins_github.com', [ $this, 'check' ], 10, 3 );
		add_filter( 'plugins_api', [ $this, 'details' ], 20, 3 );
		add_filter( 'upgrader_pre_download', [ $this, 'download' ], 10, 3 );
		add_action( 'upgrader_process_complete', [ $this, 'flush' ], 10, 0 );
		// Trước wp_update_plugins (cùng hook, ưu tiên 10) để "Kiểm tra lại" hỏi GitHub ngay.
		add_action( 'load-update-core.php', [ $this, 'force_check' ], 1, 0 );
	}

	/**
	 * Dashboard → Updates → "Check again" (update-core.php?force-check=1): forget the cached release so the check
	 * asks GitHub now instead of waiting up to an hour.
	 */
	public function force_check(): void {
		if ( isset( $_GET['force-check'] ) && current_user_can( 'update_plugins' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ xóa bộ đệm kiểm tra cập nhật, như nút của WordPress.
			$this->flush();
		}
	}

	public static function slug(): string {
		return dirname( plugin_basename( OPL_SHOPEE_FILE ) );
	}

	/**
	 * @param array<string,mixed>|false $update      Update data.
	 * @param array<string,mixed>       $plugin_data Plugin headers.
	 * @param string                    $plugin_file Plugin basename.
	 * @return array<string,mixed>|false
	 */
	public function check( $update, $plugin_data, $plugin_file ) {
		if ( plugin_basename( OPL_SHOPEE_FILE ) !== $plugin_file ) {
			return $update;
		}
		$release = $this->release();
		if ( ! $release ) {
			return $update;
		}
		return [
			'id'           => 'github.com/' . self::REPO,
			'slug'         => self::slug(),
			'plugin'       => $plugin_file,
			'version'      => $release['version'],
			'new_version'  => $release['version'],
			'url'          => 'https://github.com/' . self::REPO,
			'package'      => $release['package'],
			'requires_php' => '7.4',
			'tested'       => '',
		];
	}

	/**
	 * @param false|object|array<string,mixed> $result Result.
	 * @param string                           $action Action.
	 * @param object                           $args   Args.
	 * @return false|object|array<string,mixed>
	 */
	public function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || ! isset( $args->slug ) || self::slug() !== $args->slug ) {
			return $result;
		}
		$release = $this->release();
		if ( ! $release ) {
			return $result;
		}
		return (object) [
			'name'          => 'Opalina Shopee Sync',
			'slug'          => self::slug(),
			'version'       => $release['version'],
			'author'        => 'Opalina',
			'homepage'      => 'https://github.com/' . self::REPO,
			'requires'      => '6.5',
			'requires_php'  => '7.4',
			'last_updated'  => $release['published_at'],
			'download_link' => $release['package'],
			'sections'      => [
				'description' => 'Đồng bộ dữ liệu gian hàng Shopee (đơn hàng, sản phẩm, doanh thu/phí, trả hàng) về WordPress/WooCommerce để báo cáo.',
				'changelog'   => wpautop( esc_html( $release['notes'] ) ),
			],
		];
	}

	/**
	 * Private-repo assets need the token; GitHub then redirects to a signed URL.
	 *
	 * @param bool|string|\WP_Error $reply   Reply.
	 * @param string                $package Package URL.
	 * @param object                $upgrader Upgrader.
	 * @return bool|string|\WP_Error
	 */
	public function download( $reply, $package, $upgrader ) {
		$prefix = 'https://api.github.com/repos/' . self::REPO . '/releases/assets/';
		if ( false !== $reply || ! is_string( $package ) || 0 !== strpos( $package, $prefix ) || '' === self::token() ) {
			return $reply;
		}
		unset( $upgrader );
		$response = wp_remote_get(
			$package,
			[
				'timeout'     => 30,
				'redirection' => 0,
				'headers'     => self::headers( 'application/octet-stream' ),
			]
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$location = (string) wp_remote_retrieve_header( $response, 'location' );
		if ( '' === $location || 0 !== strpos( $location, 'https://' ) ) {
			return new \WP_Error( 'opl_shopee_update', 'Không tải được bản cập nhật. ' . self::problem( (int) wp_remote_retrieve_response_code( $response ), true ) );
		}
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		return download_url( $location, 300 );
	}

	public function flush(): void {
		delete_site_transient( self::TRANSIENT );
	}

	/**
	 * Latest published (non-prerelease) release with the plugin asset. Asks GitHub at most once an hour.
	 *
	 * @return array{version:string,package:string,notes:string,published_at:string}|null
	 */
	public function release(): ?array {
		$cached = get_site_transient( self::TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached['version'] ? $cached : null;
		}
		$release = $this->fetch();
		set_site_transient( self::TRANSIENT, $release, HOUR_IN_SECONDS );
		update_option(
			self::STATUS_OPTION,
			[
				'version'    => $release['version'],
				'error'      => $release['error'],
				'cause'      => $release['cause'],
				'checked_at' => time(),
			],
			false
		);
		return '' !== $release['version'] ? $release : null;
	}

	/**
	 * Result of the last check, for the settings page. Never asks GitHub.
	 *
	 * @return array{version:string,error:string,cause:string,checked_at:int}|null null = not checked yet.
	 */
	public static function status(): ?array {
		$status = get_option( self::STATUS_OPTION );
		if ( ! is_array( $status ) ) {
			return null;
		}
		return [
			'version'    => (string) ( $status['version'] ?? '' ),
			'error'      => (string) ( $status['error'] ?? '' ),
			'cause'      => (string) ( $status['cause'] ?? '' ),
			'checked_at' => (int) ( $status['checked_at'] ?? 0 ),
		];
	}

	public static function has_token(): bool {
		return '' !== self::token();
	}

	/**
	 * What an HTTP status of the GitHub API means for the shop owner.
	 */
	public static function problem( int $code, bool $has_token ): string {
		if ( 401 === $code ) {
			return 'Khóa GitHub sai hoặc đã hết hạn. Tạo khóa mới rồi thay trong wp-config.php.';
		}
		if ( 403 === $code || 404 === $code ) {
			return $has_token
				? 'Khóa GitHub không đọc được kho mã. Khóa cần chọn đúng repo ' . self::REPO . ' và quyền Contents: Read-only.'
				: 'Kho mã để riêng tư nên cần khai báo OPL_SHOPEE_GITHUB_TOKEN trong wp-config.php.';
		}
		return 'GitHub trả lỗi HTTP ' . $code . '. Plugin sẽ tự kiểm tra lại sau.';
	}

	/**
	 * The release could not be read: find out which setting of the key is wrong. GitHub answers 404 for anything a key
	 * may not see, so the repository itself and the account of the key are asked too.
	 *
	 * @param int $code HTTP status of the releases request.
	 * @return array{cause:string,error:string}
	 */
	private function diagnose( int $code ): array {
		$cause = '';
		$error = self::problem( $code, self::has_token() );
		if ( ! self::has_token() ) {
			$cause = 401 === $code || 403 === $code || 404 === $code ? self::CAUSE_NO_KEY : '';
		} elseif ( 401 === $code ) {
			$cause = self::CAUSE_BAD_KEY;
			if ( self::is_placeholder( self::token() ) ) {
				$error = 'Dòng OPL_SHOPEE_GITHUB_TOKEN trong wp-config.php vẫn là chữ mẫu, chưa phải khóa thật.';
			}
		} elseif ( 403 === $code || 404 === $code ) {
			$repo = self::ask( '/repos/' . self::REPO );
			if ( 200 === $repo['code'] ) {
				$cause = self::CAUSE_CONTENTS;
				$error = 'Khóa GitHub đã thấy kho mã nhưng thiếu quyền Contents: Read-only.';
			} elseif ( 403 === $repo['code'] || 404 === $repo['code'] ) {
				$owner = strtok( self::REPO, '/' );
				$login = (string) ( self::ask( '/user' )['data']['login'] ?? '' );
				if ( '' !== $login && 0 !== strcasecmp( $login, (string) $owner ) ) {
					$cause = self::CAUSE_ACCOUNT;
					$error = 'Khóa GitHub này tạo từ tài khoản ' . $login . ', còn kho mã thuộc tài khoản ' . $owner . '. GitHub không cho khóa của tài khoản này đọc kho riêng tư của tài khoản kia.';
				} else {
					$cause = self::CAUSE_REPO;
					$error = 'Khóa GitHub đúng nhưng chưa được chọn kho mã ' . self::REPO . '.';
				}
			}
		}
		return [
			'cause' => $cause,
			'error' => $error,
		];
	}

	/** The example value from the instructions instead of a real key. */
	private static function is_placeholder( string $token ): bool {
		return strlen( $token ) < 30 || 1 === preg_match( '/x{5,}|\.{3}|…/iu', $token );
	}

	/**
	 * @return array{code:int,data:array<string,mixed>} code 0 = no answer.
	 */
	private static function ask( string $path ): array {
		$response = wp_remote_get(
			'https://api.github.com' . $path,
			[
				'timeout' => 10,
				'headers' => self::headers( 'application/vnd.github+json' ),
			]
		);
		if ( is_wp_error( $response ) ) {
			return [
				'code' => 0,
				'data' => [],
			];
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return [
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'data' => is_array( $data ) ? $data : [],
		];
	}

	/**
	 * @return array{version:string,package:string,notes:string,published_at:string,error:string,cause:string} version '' on errors.
	 */
	private function fetch(): array {
		$release  = [
			'version'      => '',
			'package'      => '',
			'notes'        => '',
			'published_at' => '',
			'error'        => '',
			'cause'        => '',
		];
		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			[
				'timeout' => 10,
				'headers' => self::headers( 'application/vnd.github+json' ),
			]
		);
		if ( is_wp_error( $response ) ) {
			$release['error'] = 'Không kết nối được GitHub: ' . $response->get_error_message();
			return $release;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			$diagnosis        = $this->diagnose( $code );
			$release['error'] = $diagnosis['error'];
			$release['cause'] = $diagnosis['cause'];
			if ( self::has_token() && in_array( $code, [ 401, 403, 404 ], true ) ) {
				// Khóa hết hạn thì website lặng lẽ không báo bản mới nữa: phải nói cho chủ shop biết.
				$this->notifier->alert( self::ALERT, 'Không kiểm tra được bản cập nhật plugin. ' . $release['error'] );
			}
			return $release;
		}
		$this->notifier->clear( self::ALERT );
		$data    = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$data    = is_array( $data ) && empty( $data['prerelease'] ) && empty( $data['draft'] ) ? $data : [];
		$package = '';
		foreach ( (array) ( $data['assets'] ?? [] ) as $asset ) {
			if ( is_array( $asset ) && self::ASSET === ( $asset['name'] ?? '' ) ) {
				$package = self::has_token() ? (string) ( $asset['url'] ?? '' ) : (string) ( $asset['browser_download_url'] ?? '' );
			}
		}
		$version = ltrim( (string) ( $data['tag_name'] ?? '' ), 'vV' );
		if ( '' === $package || ! preg_match( '/^\d+\.\d+\.\d+$/', $version ) ) {
			$release['error'] = 'Bản phát hành mới nhất trên GitHub không có file cài đặt ' . self::ASSET . '.';
			return $release;
		}
		$release['version']      = $version;
		$release['package']      = $package;
		$release['notes']        = (string) ( $data['body'] ?? '' );
		$release['published_at'] = (string) ( $data['published_at'] ?? '' );
		return $release;
	}

	private static function token(): string {
		return defined( 'OPL_SHOPEE_GITHUB_TOKEN' ) ? (string) OPL_SHOPEE_GITHUB_TOKEN : '';
	}

	/**
	 * @return array<string,string>
	 */
	private static function headers( string $accept ): array {
		$headers = [
			'Accept'               => $accept,
			'User-Agent'           => 'opalina-shopee-sync',
			'X-GitHub-Api-Version' => '2022-11-28',
		];
		if ( '' !== self::token() ) {
			$headers['Authorization'] = 'Bearer ' . self::token();
		}
		return $headers;
	}
}
