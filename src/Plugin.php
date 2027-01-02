<?php
/**
 * Service container and bootstrap.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync;

use Opalina\ShopeeSync\Accounting\CloseWebhook;
use Opalina\ShopeeSync\Accounting\Exports;
use Opalina\ShopeeSync\Accounting\Ledger;
use Opalina\ShopeeSync\Admin\Admin;
use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Api\ShopApi;
use Opalina\ShopeeSync\Auth\CredentialStore;
use Opalina\ShopeeSync\Auth\OAuthController;
use Opalina\ShopeeSync\Canva\CanvaReturn;
use Opalina\ShopeeSync\Auth\TokenManager;
use Opalina\ShopeeSync\Catalog\Decor\MakeAuto;
use Opalina\ShopeeSync\Catalog\Decor\PhotoGuard;
use Opalina\ShopeeSync\Cli\Command;
use Opalina\ShopeeSync\Db\Schema;
use Opalina\ShopeeSync\Push\PushController;
use Opalina\ShopeeSync\Rest\AgentController;
use Opalina\ShopeeSync\Rest\BotController;
use Opalina\ShopeeSync\Rest\DataController;
use Opalina\ShopeeSync\Stock\StockHooks;
use Opalina\ShopeeSync\Support\Lock;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\Notifier;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;
use Opalina\ShopeeSync\Sync\Scheduler;
use Opalina\ShopeeSync\Sync\StateStore;
use Opalina\ShopeeSync\Updater\GitHubUpdater;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** Shop dùng cho báo cáo (giữ dữ liệu cũ khi đổi shop / môi trường). */
	const REPORT_SHOP_OPTION = 'opl_shopee_report_shop_id';

	/** @var self|null */
	private static $instance = null;

	/** @var Settings|null */
	private $settings;

	/** @var CredentialStore|null */
	private $credentials;

	/** @var Lock|null */
	private $lock;

	/** @var Logger|null */
	private $logger;

	/** @var Notifier|null */
	private $notifier;

	/** @var TokenManager|null */
	private $tokens;

	/** @var StateStore|null */
	private $state;

	/** @var Scheduler|null */
	private $scheduler;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public static function boot(): void {
		$plugin = self::instance();
		if ( ! self::dependencies_ok() ) {
			add_action( 'admin_notices', [ self::class, 'missing_dependencies_notice' ] );
			return;
		}
		Schema::maybe_upgrade();
		add_filter( 'user_has_cap', [ Caps::class, 'grant_to_admins' ] );

		$plugin->scheduler()->register();
		( new PushController( $plugin ) )->register();
		( new DataController( $plugin ) )->register();
		( new BotController( $plugin ) )->register();
		( new AgentController( $plugin ) )->register();
		( new CloseWebhook( $plugin->settings(), $plugin->logger() ) )->register();
		( new StockHooks( $plugin ) )->register();
		( new CanvaReturn() )->register();
		( new PhotoGuard( $plugin ) )->register();
		( new MakeAuto( $plugin ) )->register();
		( new GitHubUpdater( $plugin->notifier() ) )->register();
		if ( is_admin() ) {
			( new Admin( $plugin ) )->register();
			( new OAuthController( $plugin ) )->register();
			add_action( 'admin_init', [ $plugin, 'privacy_policy' ] );
		}
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'opalina-shopee', new Command( $plugin ) );
		}
	}

	public static function dependencies_ok(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'as_schedule_single_action' );
	}

	public static function missing_dependencies_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>Opalina Shopee Sync</strong> cần WooCommerce (kèm Action Scheduler) đang hoạt động.</p></div>';
	}

	public function settings(): Settings {
		if ( null === $this->settings ) {
			$this->settings = new Settings();
		}
		return $this->settings;
	}

	public function credentials(): CredentialStore {
		if ( null === $this->credentials ) {
			$this->credentials = new CredentialStore();
		}
		return $this->credentials;
	}

	public function lock(): Lock {
		if ( null === $this->lock ) {
			$this->lock = new Lock();
		}
		return $this->lock;
	}

	public function logger(): Logger {
		if ( null === $this->logger ) {
			$this->logger = new Logger();
		}
		return $this->logger;
	}

	public function notifier(): Notifier {
		if ( null === $this->notifier ) {
			$this->notifier = new Notifier( $this->settings() );
		}
		return $this->notifier;
	}

	public function tokens(): TokenManager {
		if ( null === $this->tokens ) {
			$this->tokens = new TokenManager( $this->credentials(), $this->lock(), $this->notifier() );
		}
		return $this->tokens;
	}

	public function state(): StateStore {
		if ( null === $this->state ) {
			$this->state = new StateStore();
		}
		return $this->state;
	}

	public function scheduler(): Scheduler {
		if ( null === $this->scheduler ) {
			$this->scheduler = new Scheduler( $this );
		}
		return $this->scheduler;
	}

	public function ai(): AiConfig {
		return new AiConfig( $this->settings() );
	}

	/** Snippet cũ "Opalina Shopee Reports" còn chạy? */
	public static function legacy_active(): bool {
		return class_exists( 'OPL_Shopee_Reports', false );
	}

	/**
	 * Why background sync cannot run right now ('' when it can).
	 */
	public function sync_blocker(): string {
		if ( $this->settings()->get( 'sync_paused' ) ) {
			return 'Đồng bộ đang tạm dừng (bật lại ở Shopee Sync → Cài đặt → tab Đồng bộ và giới hạn).';
		}
		if ( self::legacy_active() ) {
			return 'Snippet cũ "Opalina Shopee Reports" vẫn đang bật. Hãy tắt nó để hai bên không cùng làm mới token.';
		}
		$creds = $this->credentials()->get( $this->settings()->active_env() );
		if ( ! CredentialStore::is_connected( $creds ) ) {
			return 'Chưa kết nối shop Shopee.';
		}
		if ( '' !== $creds['auth_error'] ) {
			return 'Kết nối Shopee đang lỗi: ' . $creds['auth_error'];
		}
		return '';
	}

	/**
	 * @return array{env:string,shop_id:int,connected_at:int}|null
	 */
	public function connected_shop(): ?array {
		$env   = $this->settings()->active_env();
		$creds = $this->credentials()->get( $env );
		if ( ! CredentialStore::is_connected( $creds ) ) {
			return null;
		}
		return [
			'env'          => $env,
			'shop_id'      => (int) $creds['shop_id'],
			'connected_at' => (int) $creds['connected_at'],
		];
	}

	/**
	 * @throws SyncException When no shop is connected.
	 */
	public function context(): Context {
		$env   = $this->settings()->active_env();
		$creds = $this->credentials()->get( $env );
		if ( ! CredentialStore::is_connected( $creds ) ) {
			throw new SyncException( 'Chưa kết nối shop Shopee.' );
		}
		$shop_id = (int) $creds['shop_id'];
		$api     = new ShopApi( $this->tokens()->client( $env, $creds ), $this->tokens(), $env, $shop_id );
		$since   = (int) $creds['connected_at'] > 0 ? (int) $creds['connected_at'] : time();
		return new Context( $env, $shop_id, $since, $api, $this->logger(), $this->state(), $this->notifier() );
	}

	/**
	 * Accounting ledger of the report shop (null when no shop has data yet).
	 * Days can only be closed while that shop is the connected one.
	 */
	public function ledger(): ?Ledger {
		$shop_id = $this->report_shop_id();
		if ( $shop_id <= 0 ) {
			return null;
		}
		$shop = $this->connected_shop();
		$env  = $shop && $shop['shop_id'] === $shop_id && '' === $this->sync_blocker() ? $shop['env'] : '';
		return new Ledger( $shop_id, $env, $this->state(), $this->lock(), $this->logger() );
	}

	/** Exports for the accountant of the report shop (null when no shop has data yet). */
	public function exports(): ?Exports {
		$ledger = $this->ledger();
		return $ledger ? new Exports( $ledger, $this->lock(), $this->logger() ) : null;
	}

	/** Shop whose data the reports show. */
	public function report_shop_id(): int {
		$shop_id = (int) get_option( self::REPORT_SHOP_OPTION, 0 );
		if ( $shop_id > 0 ) {
			return $shop_id;
		}
		$shop = $this->connected_shop();
		return $shop ? $shop['shop_id'] : 0;
	}

	public function privacy_policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			'Opalina Shopee Sync',
			'<p>Website lưu bản sao dữ liệu đơn hàng từ gian hàng Shopee của chúng tôi, gồm tên đăng nhập Shopee của người mua, tên, số điện thoại và địa chỉ người nhận (theo dạng Shopee cung cấp, thường đã được che bớt) và lời nhắn cho người bán. Dữ liệu dùng để đối soát, chăm sóc khách hàng và báo cáo nội bộ; chỉ quản trị viên và quản lý cửa hàng được phân quyền mới xem được, và có thể được tự động xóa sau thời hạn lưu giữ đã cấu hình.</p>'
		);
	}
}
