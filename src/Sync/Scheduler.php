<?php
/**
 * Background jobs on Action Scheduler. Every run works for a short time
 * budget, saves its position and schedules a continuation when unfinished.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Sync;

use Opalina\ShopeeSync\Ads\AdsAdvisor;
use Opalina\ShopeeSync\Ads\AdsExtras;
use Opalina\ShopeeSync\Ads\AdsSync;
use Opalina\ShopeeSync\Ads\AdsWriter;
use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Catalog\CatalogJob;
use Opalina\ShopeeSync\Catalog\ContentCompare;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\MakeStore;
use Opalina\ShopeeSync\Catalog\Decor\Originals;
use Opalina\ShopeeSync\Catalog\Decor\SetJob;
use Opalina\ShopeeSync\Catalog\Decor\StoreFiles;
use Opalina\ShopeeSync\Catalog\Decor\StyleWatch;
use Opalina\ShopeeSync\Canva\CanvaConfig;
use Opalina\ShopeeSync\Ai\ImageCheck;
use Opalina\ShopeeSync\Ai\SetMaker;
use Opalina\ShopeeSync\Canva\PhotoJob;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Db\ReturnRepository;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Stock\StockLevel;
use Opalina\ShopeeSync\Stock\StockSync;
use Opalina\ShopeeSync\Storage\R2Stores;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class Scheduler {

	const GROUP = 'opalina-shopee';

	const H_ORDERS           = 'opl_shopee_orders_incremental';
	const H_ORDERS_BACKFILL  = 'opl_shopee_orders_backfill';
	const H_PRODUCTS         = 'opl_shopee_products_incremental';
	const H_PRODUCTS_FULL    = 'opl_shopee_products_full';
	const H_RETURNS          = 'opl_shopee_returns_incremental';
	const H_RETURNS_BACKFILL = 'opl_shopee_returns_backfill';
	const H_RETURN_DETAILS   = 'opl_shopee_return_details';
	const H_ESCROW           = 'opl_shopee_escrow';
	const H_SHOP_INFO        = 'opl_shopee_shop_info';
	const H_MAINTENANCE      = 'opl_shopee_maintenance';
	const H_PUSH             = 'opl_shopee_push_queue';
	const H_ACCOUNTING       = 'opl_shopee_accounting_close';
	const H_STOCK            = 'opl_shopee_stock_sync';
	const H_CATALOG          = 'opl_shopee_catalog';
	const H_SETS             = 'opl_shopee_decor_sets';
	const H_PHOTOS           = 'opl_shopee_new_photos';
	const H_MAKE             = 'opl_shopee_make_sets';
	const H_ADS              = 'opl_shopee_ads';
	const H_ADS_BACKFILL     = 'opl_shopee_ads_backfill';
	const H_ADS_EXTRAS       = 'opl_shopee_ads_extras';
	const H_ADS_ADVICE       = 'opl_shopee_ads_advice';
	const H_WAYBILLS         = 'opl_shopee_waybills';

	/** Hook định kỳ => khóa cài đặt (phút) hoặc số phút cố định. */
	const RECURRING = [
		self::H_ORDERS        => 'orders_interval',
		self::H_ESCROW        => 'escrow_interval',
		self::H_PRODUCTS      => 'products_interval',
		self::H_RETURNS       => 'returns_interval',
		self::H_SHOP_INFO     => 720,
		self::H_PRODUCTS_FULL => 1440,
		self::H_MAINTENANCE   => 1440,
		self::H_ACCOUNTING    => 30,
		self::H_ADS           => 60,
		self::H_WAYBILLS      => 30,
	];

	/** Hook chạy nối tiếp (một lần, tự lên lịch tiếp đến khi xong). */
	const CHAINED = [ self::H_ORDERS_BACKFILL, self::H_RETURNS_BACKFILL, self::H_RETURN_DETAILS, self::H_PUSH, self::H_STOCK, self::H_CATALOG, self::H_SETS, self::H_PHOTOS, self::H_MAKE, self::H_ADS_BACKFILL, self::H_ADS_EXTRAS, self::H_ADS_ADVICE ];

	const LABELS = [
		self::H_ORDERS           => 'Đơn hàng (cập nhật mới)',
		self::H_ORDERS_BACKFILL  => 'Đơn hàng (lịch sử)',
		self::H_ESCROW           => 'Doanh thu / phí (escrow)',
		self::H_PRODUCTS         => 'Sản phẩm (cập nhật mới)',
		self::H_PRODUCTS_FULL    => 'Sản phẩm (quét toàn bộ)',
		self::H_RETURNS          => 'Trả hàng / hoàn tiền (cập nhật mới)',
		self::H_RETURNS_BACKFILL => 'Trả hàng / hoàn tiền (lịch sử)',
		self::H_RETURN_DETAILS   => 'Trả hàng / hoàn tiền (chi tiết)',
		self::H_SHOP_INFO        => 'Thông tin shop',
		self::H_PUSH             => 'Hàng đợi push',
		self::H_MAINTENANCE      => 'Dọn dẹp',
		self::H_ACCOUNTING       => 'Chốt sổ kế toán',
		self::H_STOCK            => 'Tồn kho Woo → Shopee',
		self::H_CATALOG          => 'Ghép 2 sàn (soạn, tạo sản phẩm, đồng bộ ảnh và bài)',
		self::H_SETS             => 'Kho ảnh trang trí trên R2',
		self::H_PHOTOS           => 'Ảnh sản phẩm mới (AI nhận ảnh, Canva tách nền, so với mẫu)',
		self::H_MAKE             => 'AI dựng bộ ảnh sản phẩm mới',
		self::H_ADS              => 'Quảng cáo',
		self::H_ADS_BACKFILL     => 'Quảng cáo (lịch sử 6 tháng)',
		self::H_ADS_EXTRAS       => 'Quảng cáo (sự kiện, gợi ý của Shopee)',
		self::H_ADS_ADVICE       => 'Quảng cáo (AI phân tích)',
		self::H_WAYBILLS         => 'Phiếu in đơn hàng',
	];

	/** Tên ngắn dùng cho WP-CLI / nút "Chạy ngay". */
	const JOBS = [
		'orders'           => self::H_ORDERS,
		'orders-backfill'  => self::H_ORDERS_BACKFILL,
		'escrow'           => self::H_ESCROW,
		'products'         => self::H_PRODUCTS,
		'products-full'    => self::H_PRODUCTS_FULL,
		'returns'          => self::H_RETURNS,
		'returns-backfill' => self::H_RETURNS_BACKFILL,
		'return-details'   => self::H_RETURN_DETAILS,
		'shop-info'        => self::H_SHOP_INFO,
		'push'             => self::H_PUSH,
		'maintenance'      => self::H_MAINTENANCE,
		'accounting'       => self::H_ACCOUNTING,
		'stock'            => self::H_STOCK,
		'catalog'          => self::H_CATALOG,
		'decor-sets'       => self::H_SETS,
		'new-photos'       => self::H_PHOTOS,
		'make-sets'        => self::H_MAKE,
		'ads'              => self::H_ADS,
		'ads-backfill'     => self::H_ADS_BACKFILL,
		'ads-extras'       => self::H_ADS_EXTRAS,
		'ads-advice'       => self::H_ADS_ADVICE,
		'waybills'         => self::H_WAYBILLS,
	];

	const STATUS_PREFIX    = 'opl_shopee_job_';
	const INTERVALS_OPTION = 'opl_shopee_schedule_intervals';
	const CHECK_TRANSIENT  = 'opl_shopee_schedules_checked';

	/** Thời gian làm việc mỗi lượt (giây). */
	const BUDGET = 20;

	/** Sau chừng này lần lỗi liên tiếp thì ngừng tự lên lịch lại và cảnh báo. */
	const MAX_FAILS = 8;

	/** @var Plugin */
	private $plugin;

	/** @var bool Đang ở trong tác vụ tồn kho: tác vụ đơn hàng chạy lồng bên trong không xếp thêm lượt nữa. */
	private $stock_running = false;

	/** @var int Seconds the last job wants to wait before it goes on. */
	private $pause = 0;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		foreach ( self::hooks() as $hook ) {
			add_action(
				$hook,
				function () use ( $hook ) {
					$this->run( $hook );
				}
			);
		}
		add_action( 'init', [ $this, 'maybe_ensure_schedules' ], 30 );
		foreach ( [ 'woocommerce_new_product', 'woocommerce_update_product' ] as $saved ) {
			add_action( $saved, [ $this, 'photos_later' ] );
		}
	}

	/** A product of the website was saved: look for new photos once the owner had time to finish it. */
	public function photos_later(): void {
		if ( PhotoJob::wanted() || StyleWatch::on() ) {
			$this->enqueue( self::H_PHOTOS, 10 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * @return string[]
	 */
	public static function hooks(): array {
		return array_merge( array_keys( self::RECURRING ), self::CHAINED );
	}

	public static function available(): bool {
		return function_exists( 'as_schedule_recurring_action' )
			&& function_exists( 'as_has_scheduled_action' )
			&& function_exists( 'as_get_scheduled_actions' )
			&& did_action( 'action_scheduler_init' ) > 0;
	}

	public function maybe_ensure_schedules(): void {
		if ( ! self::available() || get_transient( self::CHECK_TRANSIENT ) ) {
			return;
		}
		set_transient( self::CHECK_TRANSIENT, 1, 10 * MINUTE_IN_SECONDS );
		$this->ensure_schedules();
	}

	/**
	 * Create / update / remove recurring actions to match settings and state.
	 */
	public function ensure_schedules(): void {
		if ( ! self::available() ) {
			return;
		}
		$blocked = '' !== $this->plugin->sync_blocker();
		$saved   = get_option( self::INTERVALS_OPTION, [] );
		$saved   = is_array( $saved ) ? $saved : [];
		$current = [];
		$i       = 0;
		foreach ( self::RECURRING as $hook => $setting ) {
			++$i;
			$unused = ( self::H_ADS === $hook && ! $this->plugin->settings()->get( 'ads_sync' ) )
				|| ( self::H_WAYBILLS === $hook && ! $this->plugin->settings()->get( 'waybills' ) );
			if ( $unused || ( $blocked && self::H_MAINTENANCE !== $hook ) ) {
				if ( as_has_scheduled_action( $hook, null, self::GROUP ) ) {
					as_unschedule_all_actions( $hook, [], self::GROUP );
				}
				continue;
			}
			$interval         = $this->interval( $hook ) * MINUTE_IN_SECONDS;
			$current[ $hook ] = $interval;
			$exists           = as_has_scheduled_action( $hook, [], self::GROUP );
			if ( $exists && (int) ( $saved[ $hook ] ?? 0 ) === $interval ) {
				continue;
			}
			as_unschedule_all_actions( $hook, [], self::GROUP );
			as_schedule_recurring_action( time() + 30 * $i, $interval, $hook, [], self::GROUP );
		}
		update_option( self::INTERVALS_OPTION, $current, false );

		if ( $blocked ) {
			foreach ( self::CHAINED as $hook ) {
				as_unschedule_all_actions( $hook, [], self::GROUP );
			}
			return;
		}
		// Tiếp tục các tác vụ lịch sử chưa xong (vd. sau khi tạm dừng / kết nối lại).
		$shop = $this->plugin->connected_shop();
		if ( $shop ) {
			foreach ( [
				self::H_ORDERS_BACKFILL  => 'orders_backfill',
				self::H_RETURNS_BACKFILL => 'returns_backfill',
			] as $hook => $job ) {
				$state = $this->plugin->state()->get( $shop['env'], $shop['shop_id'], $job );
				if ( empty( $state['done'] ) ) {
					$this->enqueue( $hook, 15 );
				}
			}
			// Chi tiết trả hàng còn chờ (vd. sau khi nâng cấp CSDL lên phiên bản 4, mọi yêu cầu cũ đều chờ).
			if ( ( new ReturnRepository( $this->plugin->logger() ) )->details_due( (int) $shop['shop_id'] ) > 0 ) {
				$this->enqueue( self::H_RETURN_DETAILS, 15 );
			}
			// Bản nháp đang soạn hoặc tạo dở mà lượt chạy trước bị ngắt.
			$next = ( new DraftRepository() )->next_in( (int) $shop['shop_id'], time() );
			if ( null !== $next ) {
				$this->enqueue( self::H_CATALOG, $next + 5 );
			}
			if ( PhotoJob::waits() || StyleWatch::waits() ) {
				$this->enqueue( self::H_PHOTOS, 15 ); // Plugin vừa lên bản mới: không đợi tới lượt mỗi ngày.
			}
			if ( MakeStore::next() || ImageCheck::waits() ) {
				$this->enqueue( self::H_MAKE, 15 );
			}
			if ( SetJob::waits() || StoreFiles::moving() || Originals::waits( new R2Stores() ) ) {
				$this->enqueue( self::H_SETS, 60 );
			}
			if ( $this->plugin->settings()->get( 'ads_sync' ) && $this->ads_history_waits() ) {
				$this->enqueue( self::H_ADS_BACKFILL, 60 );
			}
		}
		if ( PushQueue::size() > 0 ) {
			$this->enqueue( self::H_PUSH, 15 );
		}
		$this->stock_after( '' );
	}

	/**
	 * What belongs in the buckets of Cloudflare R2, one after the other: files that are moving, ready-made sets, originals.
	 *
	 * @throws SyncException When a bucket does not answer.
	 */
	private function fill_stores( Context $ctx, int $deadline ): bool {
		$stores = new R2Stores();
		$decor  = new DecorRows( $ctx->shop_id, $this->plugin->settings() );
		return StoreFiles::move( $stores, $this->plugin->logger(), $deadline )
			&& ( new SetJob( $decor ) )->run( $deadline )
			&& ( ! Originals::waits( $stores ) || Originals::run( $stores, $decor->every(), $deadline ) );
	}

	/** What follows fresh ads numbers: changes to confirm, history, promotions, then the AI. One after the other. */
	private function after_ads( Context $ctx ): void {
		( new AdsWriter( $this->plugin ) )->settle();
		if ( AdsExtras::due( $ctx, time() ) ) {
			$this->enqueue( self::H_ADS_EXTRAS, 10 );
		} elseif ( AdsAdvisor::due( $this->plugin, time() ) ) {
			$this->enqueue( self::H_ADS_ADVICE, 10 );
		}
		if ( $this->ads_history_waits() ) {
			$this->enqueue( self::H_ADS_BACKFILL, 90 );
		}
	}

	/** Is there ads history left to read? Only once the campaigns are known. */
	private function ads_history_waits(): bool {
		$ctx = $this->plugin->context();
		return ! empty( $ctx->state( AdsSync::STATE )['synced_at'] ) && empty( $ctx->state( AdsSync::BACKFILL )['done'] );
	}

	/**
	 * Queue the stock job when orders or products left it something to do. Never breaks the calling job.
	 *
	 * @param string $hook Job that has just finished ('' = none).
	 */
	private function stock_after( string $hook ): void {
		if ( $this->stock_running || ! $this->plugin->settings()->get( 'stock_sync' ) ) {
			return;
		}
		try {
			$stock = new StockSync( $this->plugin->context(), $this->plugin->settings() );
			if ( in_array( $hook, [ self::H_PRODUCTS, self::H_PRODUCTS_FULL ], true ) ) {
				$stock->reconcile();
			}
			if ( $stock->has_work() ) {
				$this->enqueue( self::H_STOCK, 0 );
			}
		} catch ( \Throwable $e ) {
			$this->plugin->logger()->warning( 'stock', 'Không xếp được lượt đồng bộ tồn kho: ' . $e->getMessage() );
		}
	}

	/** Minutes between runs of a recurring hook. */
	public function interval( string $hook ): int {
		$setting = self::RECURRING[ $hook ] ?? 60;
		$minutes = is_int( $setting ) ? $setting : (int) $this->plugin->settings()->get( $setting );
		return max( 5, $minutes );
	}

	/**
	 * Run a job for one time budget.
	 *
	 * @param int|null $budget Seconds (default BUDGET; WP-CLI passes more).
	 * @return bool|null true finished, false unfinished, null skipped/failed.
	 */
	public function run( string $hook, ?int $budget = null, bool $reschedule = true ): ?bool {
		if ( ! isset( self::LABELS[ $hook ] ) ) {
			return null;
		}
		$started     = microtime( true );
		$deadline    = time() + $this->budget( $budget );
		$this->pause = 0;

		if ( self::H_MAINTENANCE !== $hook ) {
			$blocker = $this->plugin->sync_blocker();
			if ( '' !== $blocker ) {
				$this->record( $hook, 'skipped', $blocker, $started );
				return null;
			}
		}
		$lock = self::lock_name( $hook );
		if ( ! $this->plugin->lock()->acquire( $lock, $this->lasts( $hook ) ) ) {
			$this->record( $hook, 'busy', 'Một lượt khác của tác vụ này đang chạy.', $started );
			if ( $reschedule && in_array( $hook, self::CHAINED, true ) ) {
				$this->enqueue( $hook, 120 );
			}
			return null;
		}
		try {
			$done = $this->dispatch( $hook, $deadline );
			$this->record( $hook, $done ? 'ok' : 'partial', '', $started );
			if ( $reschedule && ! $done ) {
				$this->continue_later( $hook, max( 5, $this->pause ) );
			}
			if ( $reschedule && $done && in_array( $hook, [ self::H_ORDERS, self::H_ORDERS_BACKFILL ], true ) ) {
				$this->continue_later( self::H_ESCROW, 30 );
			}
			if ( $reschedule && $done && in_array( $hook, [ self::H_RETURNS, self::H_RETURNS_BACKFILL ], true ) ) {
				// Yêu cầu trả hàng mới / đổi trạng thái: lấy chi tiết, rồi escrow của đơn (đã đánh dấu khi lưu).
				$this->continue_later( self::H_RETURN_DETAILS, 30 );
				$this->continue_later( self::H_ESCROW, 60 );
			}
			if ( $reschedule && $done && in_array( $hook, [ self::H_ORDERS, self::H_PUSH, self::H_PRODUCTS, self::H_PRODUCTS_FULL ], true ) ) {
				$this->stock_after( $hook );
			}
			if ( $reschedule && $done && self::H_PRODUCTS_FULL === $hook ) {
				$this->enqueue( self::H_CATALOG, 60 );
			}
			return $done;
		} catch ( \Throwable $e ) {
			$this->failed( $hook, $e, $started, $reschedule );
			return null;
		} finally {
			$this->plugin->lock()->release( $lock );
		}
	}

	/** Name of the lock a job holds while it runs. */
	public static function lock_name( string $hook ): string {
		return 'job_' . $hook;
	}

	/** Seconds one run of a job may take; asking an AI takes much longer than asking Shopee. */
	private function lasts( string $hook ): int {
		if ( self::H_ADS_ADVICE === $hook ) {
			return max( 900, AdsAdvisor::longest( $this->plugin ) + 120 );
		}
		return self::H_CATALOG === $hook ? max( 900, CatalogJob::longest_chat( $this->plugin->settings() ) + 120 ) : 900;
	}

	/**
	 * @throws SyncException On errors.
	 */
	private function dispatch( string $hook, int $deadline ): bool {
		if ( self::H_MAINTENANCE === $hook ) {
			$this->photos_later();
			StoreFiles::check_old( new R2Stores(), $this->plugin->logger(), $deadline );
			Originals::restart();
			SetJob::restart(); // Mỗi ngày một lần: sản phẩm mới, ảnh vừa đổi cũng được cất vào kho.
			$this->ensure_schedules();
			return ( new Maintenance( $this->plugin->settings(), $this->plugin->logger() ) )->run();
		}
		if ( self::H_ACCOUNTING === $hook ) {
			$ledger = $this->plugin->ledger();
			return $ledger ? $ledger->auto_close() : true;
		}
		$ctx = $this->plugin->context();
		switch ( $hook ) {
			case self::H_ORDERS:
				return ( new OrderSync( $ctx ) )->incremental( $deadline );
			case self::H_ORDERS_BACKFILL:
				return ( new OrderSync( $ctx ) )->backfill( $deadline );
			case self::H_ESCROW:
				return ( new EscrowSync( $ctx ) )->run( $deadline );
			case self::H_PRODUCTS:
				return ( new ProductSync( $ctx ) )->incremental( $deadline );
			case self::H_PRODUCTS_FULL:
				return ( new ProductSync( $ctx ) )->full( $deadline );
			case self::H_RETURNS:
				return ( new ReturnSync( $ctx ) )->incremental( $deadline );
			case self::H_RETURNS_BACKFILL:
				return ( new ReturnSync( $ctx ) )->backfill( $deadline );
			case self::H_RETURN_DETAILS:
				return ( new ReturnDetailSync( $ctx ) )->run( $deadline );
			case self::H_SHOP_INFO:
				return ( new ShopInfoJob( $ctx ) )->run();
			case self::H_PUSH:
				return ( new PushQueue( $ctx ) )->process( $deadline );
			case self::H_STOCK:
				if ( ! ( new StockLevel() )->run( $ctx, $deadline, (int) $this->plugin->settings()->get( 'stock_buffer' ) ) ) {
					return false;
				}
				return ( new StockSync( $ctx, $this->plugin->settings() ) )->run(
					$deadline,
					function () use ( $deadline ): bool {
						return $this->sync_newest_orders( $deadline );
					}
				);
			case self::H_CATALOG:
				if ( function_exists( 'set_time_limit' ) ) {
					set_time_limit( $this->lasts( $hook ) ); // Một lần hỏi AI có thể mất nhiều phút.
				}
				$next = ( new CatalogJob( $ctx, $this->plugin->settings() ) )->run( $deadline );
				if ( null !== $next && $next > 0 ) {
					$this->enqueue( self::H_CATALOG, $next + 5 );
				}
				// Xong bản nháp thì xem trước ảnh mới của hai sàn, để trang so sánh mở ra là có kết quả.
				$done = 0 !== $next && ( new ContentCompare( $ctx->shop_id ) )->learn( $deadline );
				if ( $done ) {
					StyleWatch::run( new DecorRows( $ctx->shop_id, $this->plugin->settings() ), $this->plugin->logger() );
				}
				return $done;
			case self::H_SETS:
				if ( PhotoJob::waits() && as_has_scheduled_action( self::H_PHOTOS, null, self::GROUP ) ) {
					$this->pause = 2 * MINUTE_IN_SECONDS; // AI đang xem ảnh: ghép lúc này thì thiếu tấm cận cảnh, lát nữa lại phải ghép lại.
					return false;
				}
				$this->pause = SetJob::REST;
				return $this->fill_stores( $ctx, $deadline );
			case self::H_PHOTOS:
				if ( function_exists( 'set_time_limit' ) ) {
					set_time_limit( 300 ); // AI nhìn ảnh có thể mất hơn một phút.
				}
				$decor       = new DecorRows( $ctx->shop_id, $this->plugin->settings() );
				$photos      = new PhotoJob( $decor, new CanvaConfig(), $this->plugin->ai(), $this->plugin->logger() );
				$done        = $photos->run( $this->plugin->lock(), $deadline );
				$this->pause = $photos->pause();
				if ( $done ) {
					Originals::restart();
					if ( SetJob::restart() || Originals::waits( new R2Stores() ) ) { // Ảnh mới, hoặc ảnh vừa biết là gì: ghép sẵn cho mọi mẫu trong kho.
						$this->enqueue( self::H_SETS, 60 );
					}
					StyleWatch::run( $decor, $this->plugin->logger() );
				}
				return $done;
			case self::H_MAKE:
				if ( function_exists( 'set_time_limit' ) ) {
					set_time_limit( SetMaker::LONGEST ); // Vẽ một tấm có thể mất vài phút.
				}
				if ( ImageCheck::waits() ) {
					ImageCheck::run( $this->plugin->ai(), $this->plugin->logger() ); // Chủ shop đang chờ trên trang Cấu hình AI.
					return 0 === MakeStore::next();
				}
				$maker       = new SetMaker( $this->plugin->ai(), $this->plugin->logger() );
				$done        = $maker->run();
				$this->pause = $maker->pause();
				return $done;
			case self::H_ADS:
				$ads         = new AdsSync( $ctx, $this->plugin->settings() );
				$done        = $ads->run( $deadline );
				$this->pause = $ads->pause();
				if ( $done && $this->plugin->settings()->get( 'ads_sync' ) ) {
					$this->after_ads( $ctx );
				}
				return $done;
			case self::H_ADS_BACKFILL:
				$ads         = new AdsSync( $ctx, $this->plugin->settings() );
				$done        = $ads->backfill( $deadline );
				$this->pause = $ads->pause();
				return $done;
			case self::H_ADS_EXTRAS:
				if ( ! $this->plugin->settings()->get( 'ads_sync' ) ) {
					return true;
				}
				$extras      = new AdsExtras( $ctx );
				$done        = $extras->run( $deadline );
				$this->pause = $extras->pause();
				if ( $done && AdsAdvisor::due( $this->plugin, time() ) ) {
					$this->enqueue( self::H_ADS_ADVICE, 5 );
				}
				return $done;
			case self::H_ADS_ADVICE:
				if ( function_exists( 'set_time_limit' ) ) {
					set_time_limit( $this->lasts( $hook ) );
				}
				return AdsAdvisor::run( $this->plugin, time() );
			case self::H_WAYBILLS:
				if ( ! $this->plugin->settings()->get( 'waybills' ) ) {
					return true;
				}
				return ( new WaybillSync( $ctx ) )->run( $deadline );
		}
		throw new SyncException( 'Tác vụ không hợp lệ: ' . $hook );
	}

	/**
	 * Run the orders job inside the stock job: no stock may be written before the newest orders are counted.
	 *
	 * @return bool false when the orders job needs another run (or one is running now).
	 * @throws SyncException When it failed.
	 */
	private function sync_newest_orders( int $deadline ): bool {
		$this->stock_running = true;
		try {
			$done = $this->run( self::H_ORDERS, max( 5, $deadline - time() ) );
		} finally {
			$this->stock_running = false;
		}
		if ( null === $done && 'busy' !== ( $this->status( self::H_ORDERS )['status'] ?? '' ) ) {
			throw new SyncException( 'Chưa đồng bộ được đơn hàng mới nhất nên chưa ghi tồn kho lên Shopee.', true );
		}
		return true === $done;
	}

	private function failed( string $hook, \Throwable $e, float $started, bool $reschedule ): void {
		$status = $this->status( $hook );
		$fails  = (int) ( $status['fails'] ?? 0 ) + 1;
		$this->record( $hook, 'error', $e->getMessage(), $started, $fails );

		$context = $e instanceof ApiException ? $e->context() : [ 'type' => get_class( $e ) ];
		if ( ! $e instanceof SyncException ) {
			$context['at'] = basename( $e->getFile() ) . ':' . $e->getLine();
		}
		$this->plugin->logger()->error( 'sync', self::LABELS[ $hook ] . ': ' . $e->getMessage(), $context );

		$auth_error = $e instanceof ApiException && $e->is_auth_error();
		if ( $fails >= self::MAX_FAILS ) {
			$this->plugin->notifier()->alert( 'job_' . $hook, 'Tác vụ "' . self::LABELS[ $hook ] . '" lỗi ' . $fails . ' lần liên tiếp: ' . $e->getMessage() );
			return;
		}
		if ( ! $reschedule || $auth_error ) {
			return;
		}
		$retryable = $e instanceof SyncException && $e->is_retryable();
		if ( $retryable || in_array( $hook, self::CHAINED, true ) ) {
			$rate_limited = $e instanceof SyncException && $e->is_rate_limited();
			$this->continue_later( $hook, $rate_limited ? 120 : ( $retryable ? 300 : 900 ) );
		}
	}

	/** Seconds the last job wants to wait before it goes on, 0 = none. */
	public function pause(): int {
		return $this->pause;
	}

	private function budget( ?int $budget ): int {
		$budget = $budget ?? (int) apply_filters( 'opl_shopee_job_budget', self::BUDGET );
		$max    = (int) ini_get( 'max_execution_time' );
		if ( $max > 0 ) {
			$budget = min( $budget, max( 5, $max - 15 ) );
		}
		return max( 5, $budget );
	}

	/** Continuations of recurring hooks carry an argument so they never clash with the recurring action. */
	public function continue_later( string $hook, int $delay ): void {
		$this->enqueue( $hook, $delay, isset( self::RECURRING[ $hook ] ) ? [ 'continue' ] : [] );
	}

	/**
	 * Schedule a single run unless one is already pending.
	 *
	 * @param array<int|string,mixed> $args Args.
	 */
	public function enqueue( string $hook, int $delay = 0, array $args = [] ): bool {
		if ( ! self::available() ) {
			return false;
		}
		if ( $this->has_pending( $hook, $args ) ) {
			return true;
		}
		return (bool) as_schedule_single_action( time() + max( 0, $delay ), $hook, $args, self::GROUP );
	}

	/**
	 * Pending only: a running action must be able to schedule its own continuation.
	 *
	 * @param array<int|string,mixed> $args Args.
	 */
	public function has_pending( string $hook, array $args = [] ): bool {
		$ids = as_get_scheduled_actions(
			[
				'hook'     => $hook,
				'args'     => $args,
				'group'    => self::GROUP,
				'status'   => \ActionScheduler_Store::STATUS_PENDING,
				'per_page' => 1,
			],
			'ids'
		);
		return ! empty( $ids );
	}

	/** Run soon in the background (admin "Chạy ngay"). A run that waits for its turn later is brought forward. */
	public function run_soon( string $hook ): bool {
		$args = isset( self::RECURRING[ $hook ] ) ? [ 'continue' ] : [];
		$next = self::available() ? as_next_scheduled_action( $hook, $args, self::GROUP ) : false;
		if ( is_int( $next ) && $next > time() ) {
			as_unschedule_action( $hook, $args, self::GROUP );
		}
		return $this->enqueue( $hook, 0, $args );
	}

	public function on_connected(): void {
		delete_transient( self::CHECK_TRANSIENT );
		foreach ( self::hooks() as $hook ) {
			delete_option( self::STATUS_PREFIX . $hook );
		}
		$this->ensure_schedules();
		$this->enqueue( self::H_SHOP_INFO, 0, [ 'continue' ] );
		$this->enqueue( self::H_PRODUCTS_FULL, 20, [ 'continue' ] );
		$this->enqueue( self::H_ORDERS, 40, [ 'continue' ] );
	}

	/**
	 * @param string $what orders|returns.
	 */
	public function restart_backfill( string $what ): void {
		$shop = $this->plugin->connected_shop();
		if ( ! $shop ) {
			return;
		}
		$job  = 'returns' === $what ? 'returns_backfill' : 'orders_backfill';
		$hook = 'returns' === $what ? self::H_RETURNS_BACKFILL : self::H_ORDERS_BACKFILL;
		$this->plugin->state()->delete( $shop['env'], $shop['shop_id'], $job );
		delete_option( self::STATUS_PREFIX . $hook );
		$this->enqueue( $hook, 0 );
	}

	/**
	 * @return array<string,mixed> status, message, last_run, duration, fails, last_ok.
	 */
	public function status( string $hook ): array {
		$status = get_option( self::STATUS_PREFIX . $hook, [] );
		return is_array( $status ) ? $status : [];
	}

	/**
	 * @return int|null Next run timestamp.
	 */
	public function next_run( string $hook ): ?int {
		if ( ! self::available() ) {
			return null;
		}
		$next = as_next_scheduled_action( $hook, null, self::GROUP );
		return is_int( $next ) ? $next : ( true === $next ? time() : null );
	}

	private function record( string $hook, string $status, string $message, float $started, int $fails = 0 ): void {
		$prev = $this->status( $hook );
		update_option(
			self::STATUS_PREFIX . $hook,
			[
				'status'   => $status,
				'message'  => mb_substr( $message, 0, 500 ),
				'last_run' => time(),
				'duration' => round( microtime( true ) - $started, 1 ),
				'fails'    => 'error' === $status ? $fails : ( in_array( $status, [ 'skipped', 'busy' ], true ) ? (int) ( $prev['fails'] ?? 0 ) : 0 ),
				'last_ok'  => in_array( $status, [ 'ok', 'partial' ], true ) ? time() : (int) ( $prev['last_ok'] ?? 0 ),
			],
			false
		);
		if ( in_array( $status, [ 'ok', 'partial' ], true ) && ! empty( $prev['fails'] ) ) {
			$this->plugin->notifier()->clear( 'job_' . $hook );
		}
	}

	public static function unschedule_all(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', [], self::GROUP );
		}
		delete_transient( self::CHECK_TRANSIENT );
	}
}
