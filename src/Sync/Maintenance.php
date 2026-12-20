<?php
/**
 * Daily housekeeping: log pruning, buyer-data retention, stale locks.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Sync;

use Opalina\ShopeeSync\Db\OrderRepository;
use Opalina\ShopeeSync\Db\WaybillRepository;
use Opalina\ShopeeSync\Stock\StockRepository;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class Maintenance {

	/** @var Settings */
	private $settings;

	/** @var Logger */
	private $log;

	public function __construct( Settings $settings, Logger $log ) {
		$this->settings = $settings;
		$this->log      = $log;
	}

	public function run(): bool {
		global $wpdb;

		$pruned  = $this->log->prune( (int) $this->settings->get( 'log_retention_days' ) );
		$pruned += StockRepository::prune_log( time() );

		$months = (int) $this->settings->get( 'buyer_retention_months' );
		$purged = 0;
		if ( $months > 0 ) {
			$before = (int) strtotime( '-' . $months . ' months' );
			$purged = ( new OrderRepository( $this->log ) )->purge_buyer_data( $before );
		}

		// Phiếu gửi hàng quá 30 ngày, kể cả khi đã tắt việc lấy phiếu.
		$labels = ( new WaybillRepository() )->purge( time() );

		// Khóa dạng option đã hết hạn (chỉ có khi CSDL không hỗ trợ GET_LOCK).
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
				$wpdb->esc_like( '_opl_shopee_lock_' ) . '%',
				time() - HOUR_IN_SECONDS
			)
		);

		if ( $pruned || $purged || $labels ) {
			$this->log->info( 'maintenance', sprintf( 'Dọn dẹp: xóa %d dòng nhật ký, ẩn thông tin người mua của %d đơn, xóa %d phiếu gửi hàng quá hạn.', $pruned, $purged, $labels ) );
		}
		return true;
	}
}
