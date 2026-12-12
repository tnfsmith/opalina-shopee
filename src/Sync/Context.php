<?php
/**
 * Everything a sync job needs for the connected shop.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Sync;

use Opalina\ShopeeSync\Api\ShopApi;
use Opalina\ShopeeSync\Db\OrderRepository;
use Opalina\ShopeeSync\Db\ProductRepository;
use Opalina\ShopeeSync\Db\ReturnRepository;
use Opalina\ShopeeSync\Db\ShopRepository;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\Notifier;

defined( 'ABSPATH' ) || exit;

final class Context {

	/** @var string */
	public $env;

	/** @var int */
	public $shop_id;

	/** @var int */
	public $connected_at;

	/** @var ShopApi */
	public $api;

	/** @var Logger */
	public $log;

	/** @var StateStore */
	public $state;

	/** @var Notifier */
	public $notifier;

	/** @var OrderRepository */
	public $orders;

	/** @var ProductRepository */
	public $products;

	/** @var ReturnRepository */
	public $returns;

	/** @var ShopRepository */
	public $shops;

	public function __construct( string $env, int $shop_id, int $connected_at, ShopApi $api, Logger $log, StateStore $state, Notifier $notifier ) {
		$this->env          = $env;
		$this->shop_id      = $shop_id;
		$this->connected_at = $connected_at;
		$this->api          = $api;
		$this->log          = $log;
		$this->state        = $state;
		$this->notifier     = $notifier;
		$this->orders       = new OrderRepository( $log );
		$this->products     = new ProductRepository();
		$this->returns      = new ReturnRepository( $log );
		$this->shops        = new ShopRepository();
	}

	/**
	 * @return array<string,mixed>
	 */
	public function state( string $job ): array {
		return $this->state->get( $this->env, $this->shop_id, $job );
	}

	/**
	 * @param array<string,mixed> $state State.
	 */
	public function save_state( string $job, array $state ): void {
		$this->state->set( $this->env, $this->shop_id, $job, $state );
	}
}
