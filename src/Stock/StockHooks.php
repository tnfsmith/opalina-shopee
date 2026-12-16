<?php
/**
 * Listens to WooCommerce stock changes (orders, edits, imports). Runs inside checkout and product screens, so it only
 * marks rows and queues the background job, and never lets an error out.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Stock;

use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class StockHooks {

	/** Gom các thay đổi sát nhau (giây). */
	const DELAY = 20;

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_action( 'woocommerce_product_set_stock', [ $this, 'on_stock' ] );
		add_action( 'woocommerce_variation_set_stock', [ $this, 'on_stock' ] );
	}

	/**
	 * @param mixed $product WC_Product that holds the quantity.
	 */
	public function on_stock( $product ): void {
		try {
			if ( ! $product instanceof \WC_Product || ! $this->plugin->settings()->get( 'stock_sync' ) ) {
				return;
			}
			if ( ( new StockRepository() )->mark_woo( $product->get_id() ) > 0 ) {
				$this->plugin->scheduler()->enqueue( Scheduler::H_STOCK, self::DELAY );
			}
		} catch ( \Throwable $e ) {
			$this->plugin->logger()->warning( 'stock', 'Không ghi nhận được thay đổi tồn Woo: ' . $e->getMessage() );
		}
	}
}
