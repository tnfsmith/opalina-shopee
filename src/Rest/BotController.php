<?php
/**
 * Report API for a bot (Telegram on Cloudflare Workers, …):
 * /wp-json/opalina-shopee/v1/bot/…
 *
 * Auth: header "X-Opl-Token: <key>" (or "Authorization: Bearer <key>") with
 * the key created in Shopee Sync → Cài đặt. Money is in VND (major units),
 * times are Unix timestamps, dates are Y-m-d in the site time zone.
 *
 * Every route only reads, except the exports for the accountant (POST /bot/exports…): they record which closed days
 * were handed over, so the next export starts where the last one ended. A WordPress login needs the right to manage
 * the plugin for those.
 *
 * The answers are private: no page cache may keep them. LiteSpeed Cache caches
 * REST answers by URL for visitors who are not logged in, which the bot is, so
 * every answer of this namespace is marked not cacheable.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Rest;

use Opalina\ShopeeSync\Accounting\Activity;
use Opalina\ShopeeSync\Accounting\Exports;
use Opalina\ShopeeSync\Accounting\Ledger;
use Opalina\ShopeeSync\Accounting\Rules;
use Opalina\ShopeeSync\Accounting\Workbooks;
use Opalina\ShopeeSync\Auth\BotToken;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Db\ShopRepository;
use Opalina\ShopeeSync\Export\Xlsx;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Support\ClientIp;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class BotController {

	const NS = 'opalina-shopee/v1';

	/** Số lần sai khóa tối đa mỗi IP trong FAIL_WINDOW giây. */
	const MAX_FAILS   = 20;
	const FAIL_WINDOW = 900;

	/** Đánh dấu đã xóa một lần bộ nhớ đệm mà bản 0.10.0 để LiteSpeed Cache giữ. */
	const PURGED_OPTION = 'opl_shopee_bot_cache_purged';

	/** Số ngày tối đa mỗi truy vấn. */
	const MAX_DAYS         = 62;
	const MAX_SUMMARY_DAYS = 366;

	/** Số sự kiện tối đa trả về trong JSON (file Excel luôn đủ). */
	const MAX_EVENTS = 500;

	/** Số lần xuất trả về trong lịch sử. */
	const HISTORY = 10;

	/** @var Plugin */
	private $plugin;

	/** @var bool Whether this request came with the bot's key (not a WordPress login). */
	private $by_key = false;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'routes' ] );
		add_filter( 'rest_pre_serve_request', [ FileResponse::class, 'serve' ], 10, 2 );
		add_filter( 'rest_pre_dispatch', [ self::class, 'no_cache' ], 0, 3 );
		add_filter( 'rest_post_dispatch', [ self::class, 'no_cache_headers' ], 10, 3 );
		add_action( 'admin_init', [ self::class, 'purge_cached_answers' ] );
	}

	/**
	 * Whether a request is for one of this plugin's REST routes.
	 *
	 * @param mixed $request Request.
	 */
	public static function ours( $request ): bool {
		return $request instanceof \WP_REST_Request && 0 === strpos( (string) $request->get_route(), '/' . self::NS . '/' );
	}

	/**
	 * Hooked on rest_pre_dispatch, before the key is checked: page caches must not keep the answer.
	 *
	 * @param mixed $result  Result so far.
	 * @param mixed $server  Server.
	 * @param mixed $request Request.
	 * @return mixed
	 */
	public static function no_cache( $result, $server, $request ) {
		if ( self::ours( $request ) ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- hằng chung mà các plugin bộ nhớ đệm đọc.
			}
			do_action( 'litespeed_control_set_nocache', 'opalina-shopee: báo cáo riêng tư' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook của LiteSpeed Cache.
		}
		return $result;
	}

	/**
	 * Hooked on rest_post_dispatch: headers that keep proxies and the LiteSpeed server from storing the answer.
	 *
	 * @param mixed $response Response.
	 * @param mixed $server   Server.
	 * @param mixed $request  Request.
	 * @return mixed
	 */
	public static function no_cache_headers( $response, $server, $request ) {
		if ( $response instanceof \WP_HTTP_Response && self::ours( $request ) ) {
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
			$response->header( 'Pragma', 'no-cache' );
			$response->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
		}
		return $response;
	}

	/**
	 * Shopee Sync 0.10.0 let LiteSpeed Cache keep the bot's answers and serve them without a key: clear the cache once.
	 */
	public static function purge_cached_answers(): void {
		if ( get_option( self::PURGED_OPTION ) ) {
			return;
		}
		do_action( 'litespeed_purge_all', 'Opalina Shopee Sync: xóa báo cáo bot bị lưu đệm' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook của LiteSpeed Cache.
		update_option( self::PURGED_OPTION, time(), false );
	}

	public function routes(): void {
		$date   = [
			'type'    => 'string',
			'pattern' => '^\d{4}-\d{2}-\d{2}$',
		];
		$range  = [
			'from' => $date,
			'to'   => $date,
		];
		$routes = [
			'/bot/status'          => [ 'status', [] ],
			'/bot/accounting'      => [ 'accounting', [ 'date' => $date ] ],
			'/bot/accounting/file' => [ 'accounting_file', [ 'date' => $date ] ],
			'/bot/accounting/days' => [ 'days', $range ],
			'/bot/summary'         => [ 'summary', $range ],
			'/bot/summary/file'    => [ 'summary_file', $range ],
		];
		foreach ( $routes as $route => $def ) {
			register_rest_route(
				self::NS,
				$route,
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, $def[0] ],
					'permission_callback' => [ $this, 'authorize' ],
					'args'                => $def[1],
				]
			);
		}

		// Xuất cho kế toán: đọc trạng thái / tải file (GET) và ghi nhận lần xuất (POST).
		$id      = [
			'type'     => 'integer',
			'minimum'  => 1,
			'required' => true,
		];
		$req_id  = [
			'type'     => 'string',
			'pattern'  => '^[A-Za-z0-9_-]{8,64}$',
			'required' => true,
		];
		register_rest_route(
			self::NS,
			'/bot/exports',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'exports_status' ],
					'permission_callback' => [ $this, 'authorize' ],
				],
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'exports_reserve' ],
					'permission_callback' => [ $this, 'authorize_write' ],
					'args'                => [
						'request_id' => $req_id,
						'label'      => [ 'type' => 'string' ],
						'until'      => $date,
					],
				],
			]
		);
		register_rest_route(
			self::NS,
			'/bot/exports/file',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'exports_file' ],
				'permission_callback' => [ $this, 'authorize' ],
				'args'                => [ 'id' => $id ],
			]
		);
		foreach ( [
			'/bot/exports/commit'  => 'exports_commit',
			'/bot/exports/release' => 'exports_release',
		] as $route => $callback ) {
			register_rest_route(
				self::NS,
				$route,
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, $callback ],
					'permission_callback' => [ $this, 'authorize_write' ],
					'args'                => [
						'id'         => $id,
						'request_id' => $req_id,
						'reason'     => [ 'type' => 'string' ],
					],
				]
			);
		}
	}

	/**
	 * @return true|\WP_Error
	 */
	public function authorize( \WP_REST_Request $request ) {
		if ( Caps::can_view() ) {
			return true;
		}
		return $this->by_token( $request );
	}

	/**
	 * Routes that record exports: the bot's key, or a WordPress login that may manage the plugin.
	 *
	 * @return true|\WP_Error
	 */
	public function authorize_write( \WP_REST_Request $request ) {
		if ( Caps::can_manage() ) {
			return true;
		}
		if ( Caps::can_view() ) {
			return new \WP_Error( 'opl_bot_forbidden', 'Cần quyền quản lý plugin để ghi nhận lần xuất cho kế toán.', [ 'status' => 403 ] );
		}
		return $this->by_token( $request );
	}

	/**
	 * @return true|\WP_Error
	 */
	private function by_token( \WP_REST_Request $request ) {
		$token = trim( (string) $request->get_header( 'x-opl-token' ) );
		if ( '' === $token ) {
			$auth = (string) $request->get_header( 'authorization' );
			if ( 0 === stripos( $auth, 'Bearer ' ) ) {
				$token = trim( substr( $auth, 7 ) );
			}
		}
		// Khóa đúng luôn qua: sau Cloudflare, REMOTE_ADDR có thể là IP chung của Cloudflare, nên người đoán khóa
		// không làm bot bị chặn theo. Chỉ các lần sai khóa bị đếm và chặn.
		if ( '' !== $token && BotToken::verify( $token ) ) {
			BotToken::touch();
			$this->by_key = true;
			return true;
		}
		$key   = 'opl_shopee_bot_fail_' . md5( ClientIp::get() );
		$fails = (int) get_transient( $key );
		if ( $fails >= self::MAX_FAILS ) {
			return new \WP_Error( 'opl_bot_throttled', 'Sai khóa API quá nhiều lần. Thử lại sau 15 phút.', [ 'status' => 429 ] );
		}
		set_transient( $key, $fails + 1, self::FAIL_WINDOW );
		return new \WP_Error( 'opl_bot_unauthorized', 'Khóa API không hợp lệ hoặc chưa tạo.', [ 'status' => 401 ] );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function status() {
		$ledger = $this->plugin->ledger();
		if ( ! $ledger ) {
			return $this->no_shop();
		}
		$yesterday = Ledger::shift( Ledger::today(), -1 );
		$reason    = $ledger->readiness( $yesterday );
		return rest_ensure_response(
			[
				'version'          => OPL_SHOPEE_VERSION,
				'now'              => time(),
				'shop'             => $this->shop( $ledger->shop_id() ),
				'today'            => Ledger::today(),
				'start_date'       => $ledger->start_date(),
				'last_closed'      => $ledger->last_closed(),
				'closed_through'   => $ledger->closed_through(),
				'next_to_close'    => $ledger->next_to_close(),
				'yesterday_ready'  => '' === $reason,
				'yesterday_reason' => $reason,
				'include_buyer'    => $this->with_buyer(),
				'synced_to'        => $ledger->synced_to(),
				'exports'          => $this->exports_brief( $this->exports( $ledger ) ),
			]
		);
	}

	/**
	 * Daily accounting report (JSON). Default date: yesterday.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function accounting( \WP_REST_Request $request ) {
		$ledger = $this->plugin->ledger();
		if ( ! $ledger ) {
			return $this->no_shop();
		}
		$date = $this->date( $request );
		if ( $date instanceof \WP_Error ) {
			return $date;
		}
		$at = time();
		try {
			$report = $ledger->day_report( $date );
		} catch ( SyncException $e ) {
			return new \WP_Error( 'opl_bot_date', $e->getMessage(), [ 'status' => 400 ] );
		}
		$events = [];
		foreach ( array_slice( $report['events'], 0, self::MAX_EVENTS ) as $e ) {
			$events[] = [
				'event'        => $e['event'],
				'label'        => Rules::LABELS[ $e['event'] ] ?? $e['event'],
				'order_sn'     => $e['order_sn'],
				'return_sn'    => '' !== $e['ref_sn'] ? $e['ref_sn'] : null,
				'time'         => $e['event_time'],
				'amount'       => Money::major( $e['amount'] ),
				'invoice_date' => $e['invoice_date'],
			];
		}
		return rest_ensure_response(
			[
				'shop'         => $this->shop( $ledger->shop_id() ),
				'date'         => $report['date'],
				'status'       => $report['status'],
				'provisional'  => $report['provisional'],
				'counted_at'   => $report['provisional'] ? $at : null,
				'reason'       => $report['reason'],
				'closed_at'    => $report['closed_at'] ? $report['closed_at'] : null,
				'has_activity' => Ledger::has_activity( $report['summary'] ),
				'summary'      => self::summary_major( $report['summary'] ),
				'events'       => $events,
				'events_total' => count( $report['events'] ),
				'file'         => [
					'name' => Workbooks::accounting_filename( $report['date'], $report['provisional'], $at ),
					'url'  => add_query_arg( 'date', $report['date'], rest_url( self::NS . '/bot/accounting/file' ) ),
				],
			]
		);
	}

	/**
	 * @return FileResponse|\WP_Error
	 */
	public function accounting_file( \WP_REST_Request $request ) {
		$ledger = $this->plugin->ledger();
		if ( ! $ledger ) {
			return $this->no_shop();
		}
		$date = $this->date( $request );
		if ( $date instanceof \WP_Error ) {
			return $date;
		}
		$at = time();
		try {
			$report = $ledger->day_report( $date );
		} catch ( SyncException $e ) {
			return new \WP_Error( 'opl_bot_date', $e->getMessage(), [ 'status' => 400 ] );
		}
		$xlsx = Workbooks::accounting( $report, $this->shop_label( $ledger->shop_id() ), $this->with_buyer(), $at );
		$this->plugin->logger()->info( 'export', 'Bot tải báo cáo kế toán ngày ' . $report['date'] . '.' );
		return new FileResponse( Workbooks::accounting_filename( $report['date'], $report['provisional'], $at ), $xlsx->build(), Xlsx::MIME );
	}

	/**
	 * Status of each day in a range (default: last 7 days up to yesterday).
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function days( \WP_REST_Request $request ) {
		$ledger = $this->plugin->ledger();
		if ( ! $ledger ) {
			return $this->no_shop();
		}
		$range = $this->range( $request, 7, self::MAX_DAYS );
		if ( $range instanceof \WP_Error ) {
			return $range;
		}
		$out = [];
		foreach ( $ledger->days( $range[0], $range[1] ) as $day ) {
			$summary = $day['summary'];
			$out[]   = [
				'date'         => $day['date'],
				'status'       => $day['status'],
				'closed_at'    => $day['closed_at'] ? $day['closed_at'] : null,
				'has_activity' => Ledger::has_activity( $summary ),
				'summary'      => $summary ? self::summary_major( $summary ) : null,
				'file_url'     => Ledger::STATUS_CLOSED === $day['status'] ? add_query_arg( 'date', $day['date'], rest_url( self::NS . '/bot/accounting/file' ) ) : null,
			];
		}
		return rest_ensure_response(
			[
				'from' => $range[0],
				'to'   => $range[1],
				'days' => $out,
			]
		);
	}

	/**
	 * General report totals for a period (default: last 7 days up to yesterday).
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function summary( \WP_REST_Request $request ) {
		$shop_id = $this->plugin->report_shop_id();
		if ( $shop_id <= 0 ) {
			return $this->no_shop();
		}
		$range = $this->range( $request, 7, self::MAX_SUMMARY_DAYS );
		if ( $range instanceof \WP_Error ) {
			return $range;
		}
		[ $from_ts, $to_ts ] = Time::day_range( $range[0], $range[1] );
		$daily               = ( new Activity( $shop_id ) )->daily( $from_ts, $to_ts );
		$major               = static function ( array $row ): array {
			foreach ( $row as $key => $value ) {
				if ( '_value' === substr( (string) $key, -6 ) ) {
					$row[ $key ] = Money::major( (int) $value );
				}
			}
			return $row;
		};
		return rest_ensure_response(
			[
				'shop'   => $this->shop( $shop_id ),
				'from'   => $range[0],
				'to'     => $range[1],
				'totals' => $major( Activity::totals( $daily ) ),
				'daily'  => array_map( $major, $daily ),
				'file'   => [
					'name' => Workbooks::summary_filename( $range[0], $range[1] ),
					'url'  => add_query_arg(
						[
							'from' => $range[0],
							'to'   => $range[1],
						],
						rest_url( self::NS . '/bot/summary/file' )
					),
				],
			]
		);
	}

	/**
	 * @return FileResponse|\WP_Error
	 */
	public function summary_file( \WP_REST_Request $request ) {
		$shop_id = $this->plugin->report_shop_id();
		if ( $shop_id <= 0 ) {
			return $this->no_shop();
		}
		$range = $this->range( $request, 7, self::MAX_SUMMARY_DAYS );
		if ( $range instanceof \WP_Error ) {
			return $range;
		}
		$xlsx = Workbooks::summary( new Activity( $shop_id ), $range[0], $range[1], $this->shop_label( $shop_id ), $this->with_buyer() );
		$this->plugin->logger()->info( 'export', 'Bot tải báo cáo tổng hợp ' . $range[0] . ' → ' . $range[1] . '.' );
		return new FileResponse( Workbooks::summary_filename( $range[0], $range[1] ), $xlsx->build(), Xlsx::MIME );
	}

	/**
	 * Where the exports for the accountant stand, with the latest exports.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function exports_status() {
		$ledger = $this->plugin->ledger();
		if ( ! $ledger ) {
			return $this->no_shop();
		}
		$exports = $this->exports( $ledger );
		$out     = $this->exports_brief( $exports );
		return rest_ensure_response(
			array_merge(
				[
					'shop'           => $this->shop( $ledger->shop_id() ),
					'today'          => Ledger::today(),
					'start_date'     => $ledger->start_date(),
					'closed_through' => $ledger->closed_through(),
					'next_to_close'  => $ledger->next_to_close(),
				],
				$out,
				[ 'history' => array_map( [ $this, 'export_out' ], $exports->history( self::HISTORY ) ) ]
			)
		);
	}

	/**
	 * Reserve the next export: the earliest closed days not exported yet. The same request_id always answers with
	 * the same export, so the bot may retry. Then GET the file, send it and commit; release when sending failed.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function exports_reserve( \WP_REST_Request $request ) {
		$ledger = $this->plugin->ledger();
		if ( ! $ledger ) {
			return $this->no_shop();
		}
		$label   = sanitize_text_field( (string) $request->get_param( 'label' ) );
		$channel = $this->by_key ? 'bot' : 'web';
		$actor   = $this->by_key ? 0 : get_current_user_id();
		if ( '' === $label ) {
			$user  = wp_get_current_user();
			$label = $this->by_key ? 'Bot Telegram' : (string) $user->display_name;
		}
		$until = (string) $request->get_param( 'until' );
		if ( '' !== $until && ! Time::parse_date( $until ) ) {
			return self::bad_date( $until );
		}
		try {
			$export = $this->exports( $ledger )->reserve( $channel, $actor, $label, (string) $request->get_param( 'request_id' ), $until );
		} catch ( SyncException $e ) {
			return new \WP_Error( 'opl_bot_export', $e->getMessage(), [ 'status' => 409 ] );
		}
		return rest_ensure_response( $this->export_out( $export ) );
	}

	/**
	 * Workbook of a reserved or done export. A done export downloaded again says it is a copy.
	 *
	 * @return FileResponse|\WP_Error
	 */
	public function exports_file( \WP_REST_Request $request ) {
		$ledger = $this->plugin->ledger();
		if ( ! $ledger ) {
			return $this->no_shop();
		}
		$exports = $this->exports( $ledger );
		$export  = $exports->get( (int) $request->get_param( 'id' ) );
		if ( null === $export || ! in_array( $export['state'], [ Exports::STATE_RESERVED, Exports::STATE_DONE ], true ) ) {
			return new \WP_Error( 'opl_bot_export', 'Không có lần xuất này (hoặc đã hủy).', [ 'status' => 404 ] );
		}
		try {
			$reports = $exports->reports( $export );
		} catch ( SyncException $e ) {
			return new \WP_Error( 'opl_bot_export', $e->getMessage(), [ 'status' => 400 ] );
		}
		$copy = Exports::STATE_DONE === $export['state'];
		$xlsx = Workbooks::export( $export, $reports, $exports->previous( $export ), $this->shop_label( $ledger->shop_id() ), $this->with_buyer(), $copy );
		$this->plugin->logger()->info( 'export', sprintf( 'Bot tải file xuất cho kế toán lần #%d (%s → %s)%s.', $export['no'], $export['from_date'], $export['to_date'], $copy ? ', bản tải lại' : '' ) );
		return new FileResponse( Exports::filename( $export ), $xlsx->build(), Xlsx::MIME );
	}

	/**
	 * The file was sent: the export's days count as exported.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function exports_commit( \WP_REST_Request $request ) {
		return $this->export_step( $request, 'commit' );
	}

	/**
	 * Sending failed: give the reservation up, the days stay pending.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function exports_release( \WP_REST_Request $request ) {
		return $this->export_step( $request, 'release' );
	}

	/**
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function export_step( \WP_REST_Request $request, string $step ) {
		$ledger = $this->plugin->ledger();
		if ( ! $ledger ) {
			return $this->no_shop();
		}
		$exports = $this->exports( $ledger );
		$id      = (int) $request->get_param( 'id' );
		$req     = (string) $request->get_param( 'request_id' );
		try {
			$export = 'commit' === $step
				? $exports->commit( $id, $req )
				: $exports->release( $id, $req, sanitize_text_field( (string) $request->get_param( 'reason' ) ) );
		} catch ( SyncException $e ) {
			return new \WP_Error( 'opl_bot_export', $e->getMessage(), [ 'status' => 409 ] );
		}
		return rest_ensure_response( $this->export_out( $export ) );
	}

	private function exports( Ledger $ledger ): Exports {
		return new Exports( $ledger, $this->plugin->lock(), $this->plugin->logger() );
	}

	/**
	 * @return array{last:array<string,mixed>|null,pending:array<string,mixed>,active:array<string,mixed>|null}
	 */
	private function exports_brief( Exports $exports ): array {
		$status = $exports->status();
		return [
			'last'    => null !== $status['last'] ? $this->export_out( $status['last'] ) : null,
			'pending' => $status['pending'],
			'active'  => null !== $status['active'] ? $this->export_out( $status['active'] ) : null,
		];
	}

	/**
	 * An export as the bot sees it (money in VND, no request id).
	 *
	 * @param array<string,mixed> $export Exports row.
	 * @return array<string,mixed>
	 */
	public function export_out( array $export ): array {
		$file = Exports::STATE_RESERVED === $export['state'] || Exports::STATE_DONE === $export['state'];
		return [
			'id'            => (int) $export['id'],
			'no'            => (int) $export['no'],
			'state'         => (string) $export['state'],
			'channel'       => (string) $export['channel'],
			'channel_label' => (string) $export['channel_label'],
			'actor'         => (string) $export['actor_label'],
			'from'          => (string) $export['from_date'],
			'to'            => (string) $export['to_date'],
			'days'          => count( (array) $export['days'] ),
			'dates'         => array_values( (array) $export['days'] ),
			'from_time'     => (int) $export['from_ts'],
			'to_time'       => (int) $export['to_ts'],
			'created_at'    => (int) $export['created_at'],
			'exported_at'   => (int) $export['exported_at'] > 0 ? (int) $export['exported_at'] : null,
			'voided_at'     => (int) $export['voided_at'] > 0 ? (int) $export['voided_at'] : null,
			'reason'        => '' !== (string) $export['void_reason'] ? (string) $export['void_reason'] : null,
			'summary'       => self::summary_major( (array) $export['summary'] ),
			'file'          => $file ? [
				'name' => Exports::filename( $export ),
				'url'  => add_query_arg( 'id', (int) $export['id'], rest_url( self::NS . '/bot/exports/file' ) ),
			] : null,
		];
	}

	/* ------------------------------------------------------------------ */

	/**
	 * @param array<string,array{count:int,amount:int}> $summary Summary.
	 * @return array<string,array{label:string,count:int,amount:int|float|null}>
	 */
	public static function summary_major( array $summary ): array {
		$out = [];
		foreach ( Rules::EVENTS as $event ) {
			$out[ $event ] = [
				'label'  => Rules::LABELS[ $event ],
				'count'  => (int) ( $summary[ $event ]['count'] ?? 0 ),
				'amount' => Money::major( (int) ( $summary[ $event ]['amount'] ?? 0 ) ),
			];
		}
		return $out;
	}

	/**
	 * Buyer details go in the bot's files when the owner turned them on. A WordPress user calling these routes with
	 * their login also needs the right to see buyers, as in the admin screens.
	 */
	private function with_buyer(): bool {
		return (bool) $this->plugin->settings()->get( 'bot_include_buyer' ) && ( $this->by_key || Caps::can_view_buyer() );
	}

	/**
	 * The "date" parameter, or yesterday when it is not given.
	 *
	 * @return string|\WP_Error
	 */
	private function date( \WP_REST_Request $request ) {
		$date = (string) $request->get_param( 'date' );
		if ( '' === $date ) {
			return Ledger::shift( Ledger::today(), -1 );
		}
		return Time::parse_date( $date ) ? $date : self::bad_date( $date );
	}

	private static function bad_date( string $date ): \WP_Error {
		return new \WP_Error( 'opl_bot_date', 'Ngày không hợp lệ: ' . $date . ' (cần dạng YYYY-MM-DD).', [ 'status' => 400 ] );
	}

	/**
	 * @return array{0:string,1:string}|\WP_Error
	 */
	private function range( \WP_REST_Request $request, int $default_days, int $max_days ) {
		$to   = (string) $request->get_param( 'to' );
		$from = (string) $request->get_param( 'from' );
		foreach ( [ $from, $to ] as $given ) {
			if ( '' !== $given && ! Time::parse_date( $given ) ) {
				return self::bad_date( $given );
			}
		}
		$to   = '' !== $to ? $to : Ledger::shift( Ledger::today(), -1 );
		$from = '' !== $from ? $from : Ledger::shift( $to, 1 - $default_days );
		if ( $from > $to ) {
			return new \WP_Error( 'opl_bot_range', 'Ngày bắt đầu phải trước ngày kết thúc.', [ 'status' => 400 ] );
		}
		if ( Ledger::shift( $from, $max_days - 1 ) < $to ) {
			return new \WP_Error( 'opl_bot_range', 'Khoảng ngày tối đa ' . $max_days . ' ngày.', [ 'status' => 400 ] );
		}
		return [ $from, $to ];
	}

	/**
	 * @return array{id:int,name:string}
	 */
	private function shop( int $shop_id ): array {
		$shop = ( new ShopRepository() )->get( $shop_id );
		return [
			'id'   => $shop_id,
			'name' => $shop ? (string) $shop['shop_name'] : '',
		];
	}

	private function shop_label( int $shop_id ): string {
		$shop = $this->shop( $shop_id );
		return trim( $shop['name'] . ' (#' . $shop_id . ')' );
	}

	private function no_shop(): \WP_Error {
		return new \WP_Error( 'opl_bot_no_shop', 'Chưa có dữ liệu shop Shopee.', [ 'status' => 503 ] );
	}
}
