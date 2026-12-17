<?php
/**
 * WP-CLI: wp opalina-shopee <status|sync|backfill|refresh-order|requeue-escrow>
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Cli;

use Opalina\ShopeeSync\Db\OrderRepository;
use Opalina\ShopeeSync\Db\ReturnRepository;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Reports\Queries;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;
use Opalina\ShopeeSync\Sync\OrderSync;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

/**
 * Đồng bộ dữ liệu Shopee → WordPress.
 */
final class Command {

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Trạng thái kết nối, tác vụ và dữ liệu.
	 *
	 * ## EXAMPLES
	 *
	 *     wp opalina-shopee status
	 *
	 * @param string[] $args       Args.
	 * @param string[] $assoc_args Options.
	 */
	public function status( $args, $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI signature.
		$shop    = $this->plugin->connected_shop();
		$blocker = $this->plugin->sync_blocker();
		\WP_CLI::log( 'Môi trường: ' . $this->plugin->settings()->active_env() );
		\WP_CLI::log( 'Shop: ' . ( $shop ? $shop['shop_id'] : 'chưa kết nối' ) );
		\WP_CLI::log( 'Đồng bộ: ' . ( '' === $blocker ? 'đang hoạt động' : $blocker ) );
		$rows = [];
		foreach ( Scheduler::JOBS as $job => $hook ) {
			$status = $this->plugin->scheduler()->status( $hook );
			$next   = $this->plugin->scheduler()->next_run( $hook );
			$rows[] = [
				'job'      => $job,
				'status'   => $status['status'] ?? '',
				'last_run' => empty( $status['last_run'] ) ? '' : Time::format( (int) $status['last_run'], 'Y-m-d H:i:s' ),
				'next_run' => $next ? Time::format( $next, 'Y-m-d H:i:s' ) : '',
				'message'  => $status['message'] ?? '',
			];
		}
		\WP_CLI\Utils\format_items( 'table', $rows, [ 'job', 'status', 'last_run', 'next_run', 'message' ] );
		$coverage = ( new Queries( $this->plugin->report_shop_id() ) )->coverage();
		foreach ( $coverage as $key => $value ) {
			\WP_CLI::log( str_pad( $key, 18 ) . ': ' . ( in_array( $key, [ 'oldest_order', 'newest_order', 'last_order_sync' ], true ) ? Time::format( $value, 'Y-m-d H:i' ) : $value ) );
		}
	}

	/**
	 * Chạy một tác vụ đồng bộ cho tới khi xong (hoặc hết thời gian).
	 *
	 * ## OPTIONS
	 *
	 * <job>
	 * : orders | orders-backfill | escrow | products | products-full | returns | returns-backfill | return-details | shop-info | push | maintenance | accounting | stock | catalog | ads | ads-backfill | ads-extras | ads-advice
	 *
	 * [--max-minutes=<minutes>]
	 * : Thời gian tối đa. Mặc định 30.
	 *
	 * ## EXAMPLES
	 *
	 *     wp opalina-shopee sync orders
	 *     wp opalina-shopee sync orders-backfill --max-minutes=120
	 *
	 * @param string[]             $args       Args.
	 * @param array<string,string> $assoc_args Options.
	 */
	public function sync( $args, $assoc_args ): void {
		$job  = (string) ( $args[0] ?? '' );
		$hook = Scheduler::JOBS[ $job ] ?? '';
		if ( '' === $hook ) {
			\WP_CLI::error( 'Tác vụ không hợp lệ. Dùng: ' . implode( ', ', array_keys( Scheduler::JOBS ) ) );
		}
		$until = time() + 60 * max( 1, (int) ( $assoc_args['max-minutes'] ?? 30 ) );
		$round = 0;
		do {
			++$round;
			$result = $this->plugin->scheduler()->run( $hook, 120, false );
			$status = $this->plugin->scheduler()->status( $hook );
			\WP_CLI::log( sprintf( 'Lượt %d: %s %s', $round, $status['status'] ?? '?', $status['message'] ?? '' ) );
			if ( null === $result ) {
				\WP_CLI::error( Scheduler::LABELS[ $hook ] . ': ' . ( $status['message'] ?? 'không chạy được.' ) );
			}
			if ( false === $result && $this->plugin->scheduler()->pause() > 0 ) {
				sleep( max( 0, min( $this->plugin->scheduler()->pause(), $until - time() ) ) );
			}
		} while ( false === $result && time() < $until );
		if ( true === $result ) {
			\WP_CLI::success( Scheduler::LABELS[ $hook ] . ': xong.' );
		} else {
			$this->plugin->scheduler()->continue_later( $hook, max( 5, $this->plugin->scheduler()->pause() ) );
			\WP_CLI::warning( 'Hết thời gian; phần còn lại sẽ chạy nền.' );
		}
	}

	/**
	 * Tải lịch sử đơn hàng hoặc trả hàng.
	 *
	 * ## OPTIONS
	 *
	 * <what>
	 * : orders | returns
	 *
	 * [--restart]
	 * : Quét lại từ đầu.
	 *
	 * [--max-minutes=<minutes>]
	 * : Thời gian tối đa. Mặc định 60.
	 *
	 * @param string[]             $args       Args.
	 * @param array<string,string> $assoc_args Options.
	 */
	public function backfill( $args, $assoc_args ): void {
		$what = 'returns' === ( $args[0] ?? '' ) ? 'returns' : 'orders';
		if ( ! empty( $assoc_args['restart'] ) ) {
			$this->plugin->scheduler()->restart_backfill( $what );
		}
		$this->sync(
			[ $what . '-backfill' ],
			[ 'max-minutes' => (string) ( $assoc_args['max-minutes'] ?? 60 ) ]
		);
	}

	/**
	 * Lấy lại chi tiết một hoặc nhiều đơn.
	 *
	 * ## OPTIONS
	 *
	 * <order_sn>...
	 * : Mã đơn Shopee.
	 *
	 * @subcommand refresh-order
	 *
	 * @param string[] $args       Args.
	 * @param string[] $assoc_args Options.
	 */
	public function refresh_order( $args, $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI signature.
		$blocker = $this->plugin->sync_blocker();
		if ( '' !== $blocker ) {
			\WP_CLI::error( $blocker );
		}
		try {
			$count = ( new OrderSync( $this->plugin->context() ) )->refresh( array_map( 'strval', $args ) );
		} catch ( SyncException $e ) {
			\WP_CLI::error( $e->getMessage() );
		}
		\WP_CLI::success( 'Đã cập nhật ' . $count . ' đơn.' );
	}

	/**
	 * Xếp lại các đơn và yêu cầu trả hàng đặt hoặc có thay đổi trong một khoảng ngày để lấy lại escrow và chi tiết trả hàng.
	 *
	 * Mặc định chỉ lấy đơn chưa có escrow hoặc đã hết lượt thử, và yêu cầu trả hàng chưa có chi tiết mới.
	 * Ngày chưa chốt của sổ kế toán sẽ chờ các đơn này.
	 *
	 * ## OPTIONS
	 *
	 * --from=<date>
	 * : Ngày đầu, dạng YYYY-MM-DD.
	 *
	 * --to=<date>
	 * : Ngày cuối, dạng YYYY-MM-DD.
	 *
	 * [--all]
	 * : Cả đơn đã có escrow và yêu cầu đã có chi tiết.
	 *
	 * [--run]
	 * : Chạy các tác vụ ngay trong lệnh này (mỗi tác vụ tối đa 30 phút) thay vì chờ chạy nền.
	 *
	 * ## EXAMPLES
	 *
	 *     wp opalina-shopee requeue-escrow --from=2026-12-01 --to=2026-12-14
	 *     wp opalina-shopee requeue-escrow --from=2026-11-01 --to=2026-11-30 --all --run
	 *
	 * @subcommand requeue-escrow
	 *
	 * @param string[]             $args       Args.
	 * @param array<string,string> $assoc_args Options.
	 */
	public function requeue_escrow( $args, $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI signature.
		$shop = $this->plugin->connected_shop();
		if ( ! $shop ) {
			\WP_CLI::error( 'Chưa kết nối shop.' );
		}
		try {
			[ $from, $to ] = Time::day_range( (string) ( $assoc_args['from'] ?? '' ), (string) ( $assoc_args['to'] ?? '' ) );
		} catch ( SyncException $e ) {
			\WP_CLI::error( $e->getMessage() );
		}
		$all     = ! empty( $assoc_args['all'] );
		$returns = ( new ReturnRepository( $this->plugin->logger() ) )->requeue_details( (int) $shop['shop_id'], $from, $to, $all );
		$orders  = ( new OrderRepository( $this->plugin->logger() ) )->requeue_escrow( (int) $shop['shop_id'], $from, $to, $all );
		\WP_CLI::log( 'Đã xếp lại ' . $returns . ' yêu cầu trả hàng (chi tiết) và ' . $orders . ' đơn (escrow).' );
		foreach ( [
			'return-details' => $returns,
			'escrow'         => $orders,
		] as $job => $count ) {
			if ( ! $count ) {
				continue;
			}
			if ( ! empty( $assoc_args['run'] ) ) {
				$this->sync( [ $job ], [ 'max-minutes' => '30' ] );
			} else {
				$this->plugin->scheduler()->run_soon( Scheduler::JOBS[ $job ] );
			}
		}
		if ( empty( $assoc_args['run'] ) && ( $returns || $orders ) ) {
			\WP_CLI::success( 'Các tác vụ sẽ chạy nền trong ít phút.' );
		}
	}
}
