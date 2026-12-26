<?php
/**
 * Products: daily full scan (every active status) and hourly incremental scan
 * by update_time (including deleted items).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Sync;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Db\ProductRepository;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class ProductSync {

	const DELETED_STATUSES = [ 'SELLER_DELETE', 'SHOPEE_DELETE' ];

	/** Nhỏ để mỗi lượt (gồm get_model_list từng sản phẩm) không quá lâu. */
	const PAGE_SIZE = 25;

	/** @var Context */
	private $ctx;

	/** @var bool */
	private $extra_available = true;

	public function __construct( Context $ctx ) {
		$this->ctx = $ctx;
	}

	/**
	 * @return bool true when the full scan finished.
	 */
	public function full( int $deadline ): bool {
		$s = $this->ctx->state( 'products_full' ) + [
			'status_index' => 0,
			'offset'       => 0,
			'started_at'   => 0,
			'seen'         => 0,
		];
		if ( ! $s['started_at'] ) {
			$s['started_at'] = time();
		}
		$statuses = ProductRepository::ACTIVE_STATUSES;
		while ( time() < $deadline ) {
			$status = $statuses[ (int) $s['status_index'] ] ?? null;
			if ( null === $status ) {
				$missing = $this->ctx->products->mark_missing( $this->ctx->shop_id, (int) $s['started_at'] );
				$this->ctx->log->info( 'products', 'Quét toàn bộ sản phẩm xong: ' . $s['seen'] . ' sản phẩm' . ( $missing ? ', ' . $missing . ' sản phẩm không còn thấy' : '' ) . '.' );
				$this->ctx->save_state(
					'products_full',
					[
						'last_full_at' => time(),
						'last_seen'    => (int) $s['seen'],
					]
				);
				return true;
			}
			$page = $this->ctx->api->item_list( (int) $s['offset'], [ $status ], null, null, self::PAGE_SIZE );
			$this->process( array_column( $page['items'], 'item_id' ) );
			$s['seen'] = (int) $s['seen'] + count( $page['items'] );
			if ( $page['has_next'] ) {
				$s['offset'] = $page['next_offset'];
			} else {
				$s['status_index'] = (int) $s['status_index'] + 1;
				$s['offset']       = 0;
			}
			$this->ctx->save_state( 'products_full', $s );
		}
		return false;
	}

	/**
	 * @return bool true when caught up.
	 */
	public function incremental( int $deadline ): bool {
		$s   = $this->ctx->state( 'products_incremental' ) + [
			'last_to' => 0,
			'from'    => 0,
			'to'      => 0,
			'offset'  => 0,
		];
		$now = time();
		while ( time() < $deadline ) {
			if ( ! $s['from'] ) {
				$last = $s['last_to'] ? (int) $s['last_to'] : $now - HOUR_IN_SECONDS;
				if ( $last >= $now - 60 ) {
					return true;
				}
				[ $s['from'], $s['to'] ] = Time::window_after( max( 1, $last - 600 ), $now );
				$s['offset']             = 0;
			}
			$page    = $this->ctx->api->item_list(
				(int) $s['offset'],
				array_merge( ProductRepository::ACTIVE_STATUSES, self::DELETED_STATUSES ),
				(int) $s['from'],
				(int) $s['to'],
				self::PAGE_SIZE
			);
			$active  = [];
			$deleted = [];
			foreach ( $page['items'] as $item ) {
				if ( in_array( $item['item_status'], self::DELETED_STATUSES, true ) ) {
					$deleted[] = $item;
				} else {
					$active[] = $item['item_id'];
				}
			}
			if ( $deleted ) {
				$this->ctx->products->update_statuses( $deleted, $this->ctx->shop_id );
			}
			$this->process( $active );
			if ( $page['has_next'] ) {
				$s['offset'] = $page['next_offset'];
			} else {
				$s['last_to'] = (int) $s['to'];
				$s['from']    = 0;
				$s['to']      = 0;
				$s['offset']  = 0;
			}
			$this->ctx->save_state( 'products_incremental', $s );
			if ( ! $s['from'] && (int) $s['last_to'] >= $now - 60 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Fetch base + extra info + models and store.
	 *
	 * @param int[] $item_ids Item ids.
	 */
	public function process( array $item_ids ): int {
		$saved = 0;
		foreach ( array_chunk( array_values( array_unique( array_map( 'intval', $item_ids ) ) ), 50 ) as $chunk ) {
			$saved += $this->store( $this->ctx->api->item_base_info( $chunk ) );
		}
		return $saved;
	}

	/**
	 * Fetch the rest of products whose base info was just read, and store them. Right after a change Shopee may answer one
	 * call with the new product and the next with the old one: whoever has seen the new one stores that very answer.
	 *
	 * @param array<int,array<string,mixed>> $bases Up to 50 of ShopApi::item_base_info().
	 */
	public function store( array $bases ): int {
		$saved  = 0;
		$extras = $bases ? $this->extras( array_map( 'intval', array_column( $bases, 'item_id' ) ) ) : null;
		foreach ( $bases as $base ) {
			$item_id = (int) ( $base['item_id'] ?? 0 );
			$models  = ! empty( $base['has_model'] ) && $item_id > 0 ? $this->ctx->api->model_list( $item_id ) : null;
			try {
				$this->ctx->products->save_item( $base, null === $extras ? null : ( $extras[ $item_id ] ?? [] ), $models, $this->ctx->shop_id );
				++$saved;
			} catch ( SyncException $e ) {
				$this->ctx->log->warning( 'products', 'Sản phẩm ' . $item_id . ': ' . $e->getMessage() );
			}
		}
		return $saved;
	}

	/**
	 * Extra info (sales, views, rating) is optional: a permission error must not
	 * block the product sync.
	 *
	 * @param int[] $chunk Item ids.
	 * @return array<int,array<string,mixed>>|null
	 * @throws ApiException On retryable errors.
	 */
	private function extras( array $chunk ): ?array {
		if ( ! $this->extra_available ) {
			return null;
		}
		try {
			return $this->ctx->api->item_extra_info( $chunk );
		} catch ( ApiException $e ) {
			if ( $e->is_retryable() ) {
				throw $e;
			}
			$this->extra_available = false;
			$this->ctx->log->warning( 'products', 'Không lấy được lượt bán/xem/đánh giá: ' . $e->getMessage(), $e->context() );
			return null;
		}
	}
}
