<?php
/**
 * Keeps the stock of the chosen Shopee models equal to WooCommerce:
 *
 * 1. New, changed and cancelled Shopee orders change the Woo stock (once per order).
 * 2. The Woo stock is written to Shopee. Right before that the newest orders are synced and counted, and the live
 *    Shopee stock is read: nothing is written when it is already right.
 *
 * Off unless the setting "stock_sync" is on. The stock is the only thing this class writes to Shopee.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Stock;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Api\ShopApi;
use Opalina\ShopeeSync\Mapper\ItemMapper;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;

defined( 'ABSPATH' ) || exit;

final class StockSync {

	const ALERT = 'stock_sync';

	/** Đơn phải được đồng bộ tới trong vòng chừng này giây trước khi ghi tồn lên Shopee. */
	const FRESH = 120;

	/** Số phân loại xử lý mỗi lượt đọc tồn (get_item_base_info nhận tối đa 50 sản phẩm). */
	const BATCH = 30;

	/** Số phân loại tối đa của một lệnh update_stock. */
	const MAX_MODELS = 50;

	/** Shopee từ chối liên tiếp chừng này lần với cùng mã lỗi (vd. app thiếu quyền) thì dừng lượt chạy. */
	const MAX_SAME_ERRORS = 3;

	/** Không ghi được mức mong muốn (nhiều kho, đang khuyến mãi...): xem lại sau 6 giờ. */
	const RECHECK = 6 * HOUR_IN_SECONDS;

	/** Đơn không có dòng hàng: chờ dòng hàng được ghi xong, quá 10 phút thì bỏ qua. */
	const LINES_WAIT = 600;

	/** @var Context */
	private $ctx;

	/** @var Settings */
	private $settings;

	/** @var StockRepository */
	private $repo;

	/** @var WooStock */
	private $woo;

	/** @var string */
	private $last_error_code = '';

	/** @var int */
	private $same_errors = 0;

	public function __construct( Context $ctx, Settings $settings, ?WooStock $woo = null ) {
		$this->ctx      = $ctx;
		$this->settings = $settings;
		$this->repo     = new StockRepository();
		$this->woo      = $woo ?? new WooStock();
	}

	public function enabled(): bool {
		return (bool) $this->settings->get( 'stock_sync' );
	}

	public function has_work(): bool {
		return $this->enabled() && $this->repo->has_work( $this->ctx->shop_id );
	}

	/**
	 * @param int      $deadline    Unix time to stop at.
	 * @param callable $sync_orders fn(): bool, syncs the newest orders; false when it needs another run first. Throws
	 *                              when orders cannot be synced: nothing is written to Shopee then.
	 * @return bool true when nothing is left to do now.
	 */
	public function run( int $deadline, callable $sync_orders ): bool {
		if ( ! $this->enabled() ) {
			return true;
		}
		$this->repo->reclaim( $this->ctx->shop_id );
		if ( ! $this->apply_orders( $deadline ) ) {
			return false;
		}
		while ( true ) {
			if ( ! $this->repo->rows( $this->ctx->shop_id, true, 1 ) ) {
				$this->alert();
				return true;
			}
			if ( time() >= $deadline ) {
				return false;
			}
			if ( ! $this->orders_fresh() ) {
				if ( ! call_user_func( $sync_orders ) || ! $this->orders_fresh() || ! $this->apply_orders( $deadline ) ) {
					return false;
				}
			}
			$this->push( $this->repo->rows( $this->ctx->shop_id, true, self::BATCH ) );
		}
	}

	/**
	 * Mark the chosen models whose Shopee stock is not the wanted one (a change made in Seller Center, a product
	 * imported into WooCommerce without its hooks...). Uses the last synced Shopee stock; the push reads it live.
	 *
	 * @return int Models marked.
	 */
	public function reconcile(): int {
		if ( ! $this->enabled() ) {
			return 0;
		}
		$rows   = $this->repo->rows( $this->ctx->shop_id );
		$found  = $this->woo->find( array_column( $rows, 'sku' ) );
		$buffer = (int) $this->settings->get( 'stock_buffer' );
		$now    = time();
		$ids    = [];
		foreach ( $rows as $row ) {
			$match = $found[ WooStock::key( (string) $row['sku'] ) ];
			$this->link( $row, $match );
			if ( '' !== $match['problem'] || (int) $row['next_at'] > $now || ! in_array( (string) $row['item_status'], StockPlan::WRITABLE_STATUSES, true ) ) {
				continue;
			}
			$rule = StockRule::of( $row );
			if ( StockRule::FREE === $rule['mode'] ) {
				continue;
			}
			if ( StockPlan::SAME !== StockPlan::decide( $match['qty'], $buffer, self::known_stock( $row ), $rule )['action'] ) {
				$ids[] = (int) $row['id'];
			}
		}
		$this->repo->mark_ids( $ids );
		return count( $ids );
	}

	/**
	 * Stock from the synced product tables, in the shape of ItemMapper::live_stock().
	 *
	 * @param array<string,mixed> $row models row.
	 * @return array{seller:?int,shopee:int,reserved:int,available:?int,locations:array<int,string>}
	 */
	public static function known_stock( array $row ): array {
		$seller    = $row['stock_seller'] ?? null;
		$available = $row['stock_available'] ?? null;
		$known     = null === $seller ? $available : $seller; // stock_seller có từ 0.14.0, trống tới lần quét sản phẩm sau.
		return [
			'seller'    => null === $known ? null : (int) $known,
			'shopee'    => 0,
			'reserved'  => (int) ( $row['stock_reserved'] ?? 0 ),
			'available' => null === $available ? null : (int) $available,
			'locations' => [],
		];
	}

	/* ---------- Đơn Shopee → tồn Woo ---------- */

	/**
	 * @return bool true when every changed order has been counted.
	 */
	private function apply_orders( int $deadline ): bool {
		$shop_id = $this->ctx->shop_id;
		$since   = $this->repo->oldest_since( $shop_id );
		if ( null === $since ) {
			return true;
		}
		$this->repo->skip_old_orders( $shop_id, $since );
		$rows  = [];
		$after = 0;
		while ( true ) {
			$orders = $this->repo->changed_orders( $shop_id, $after, 50 );
			if ( ! $orders ) {
				return true;
			}
			if ( time() >= $deadline ) {
				return false;
			}
			if ( ! $rows ) {
				foreach ( $this->repo->rows( $shop_id ) as $row ) {
					$rows[ $row['item_id'] . ':' . $row['model_id'] ] = $row;
				}
			}
			$sns   = array_map( 'strval', array_column( $orders, 'order_sn' ) );
			$lines = $this->repo->order_lines( $shop_id, $sns );
			$moves = $this->repo->moves( $shop_id, $sns );
			foreach ( $orders as $order ) {
				$after = (int) $order['id'];
				$sn    = (string) $order['order_sn'];
				if ( ! isset( $lines[ $sn ] ) && (int) $order['synced_at'] > time() - self::LINES_WAIT ) {
					continue;
				}
				if ( isset( $lines[ $sn ] ) ) {
					$this->apply_order( $order, $lines[ $sn ], $moves[ $sn ] ?? [], $rows );
				}
				$this->repo->order_done( $shop_id, $order );
			}
		}
	}

	/**
	 * Bring the units this order keeps out of the Woo stock to what they should be now.
	 *
	 * Shopee gives the units of every cancelled order back to its own stock, also when Woo does not (goods already
	 * shipped, an order from before the sync started), so those models are always compared again.
	 *
	 * @param array<string,mixed>                     $order Order row.
	 * @param array<string,array{qty:int,sku:string}> $lines Units per "item:model".
	 * @param array<string,array<string,mixed>>       $moves Units already taken per "item:model".
	 * @param array<string,array<string,mixed>>       $rows  Chosen models per "item:model".
	 */
	private function apply_order( array $order, array $lines, array $moves, array $rows ): void {
		$sn        = (string) $order['order_sn'];
		$cancelled = 'CANCELLED' === (string) $order['order_status'];
		foreach ( array_keys( $lines + $moves ) as $key ) {
			$row = $rows[ $key ] ?? null;
			if ( null === $row ) {
				continue;
			}
			if ( $cancelled ) {
				$this->repo->mark_ids( [ (int) $row['id'] ] );
			}
			if ( (int) $order['create_time'] < (int) $row['since'] ) {
				continue;
			}
			$move    = $moves[ $key ] ?? null;
			$shipped = StockPlan::shipped( $order, ! empty( $move['shipped'] ) );
			$target  = StockPlan::holds_stock( $order, $shipped ) ? (int) ( $lines[ $key ]['qty'] ?? 0 ) : 0;
			if ( null === $move ) {
				if ( 0 === $target ) {
					continue; // Đơn đã hủy trước khi plugin thấy: không có gì để cộng lại vào Woo.
				}
				$move = $this->first_move( $sn, $row );
			}
			$held = (int) $move['qty'];
			if ( 0 === (int) $move['woo_id'] ) {
				continue;
			}
			if ( $target === $held ) {
				if ( $shipped && empty( $move['shipped'] ) ) {
					$this->repo->set_move( (int) $move['id'], $held, $held, true, time() );
				}
				continue;
			}
			if ( $this->repo->set_move( (int) $move['id'], $held, $target, $shipped, time() ) ) {
				$this->change_woo( $sn, $row, $move, $held, $target, $shipped );
			}
		}
	}

	/**
	 * @param array<string,mixed> $row Chosen model.
	 * @return array<string,mixed> stock_moves row.
	 */
	private function first_move( string $sn, array $row ): array {
		$sku   = (string) $row['sku'];
		$match = $this->woo->find( [ $sku ] )[ WooStock::key( $sku ) ];
		$this->link( $row, $match );
		$move = $this->repo->add_move( $this->ctx->shop_id, $sn, (int) $row['item_id'], (int) $row['model_id'], '' === $match['problem'] ? $match['woo_id'] : 0, time() );
		if ( '' !== $match['problem'] ) {
			$this->repo->log(
				$this->ctx->shop_id,
				StockRepository::LOG_SKIP,
				[
					'item_id'  => (int) $row['item_id'],
					'model_id' => (int) $row['model_id'],
					'sku'      => $sku,
					'order_sn' => $sn,
					'note'     => 'Không trừ tồn Woo: ' . WooStock::PROBLEMS[ $match['problem'] ],
				],
				time()
			);
		}
		return $move;
	}

	/**
	 * @param array<string,mixed> $row  Chosen model.
	 * @param array<string,mixed> $move stock_moves row, already set to $target.
	 */
	private function change_woo( string $sn, array $row, array $move, int $held, int $target, bool $shipped ): void {
		$woo_id = (int) $move['woo_id'];
		$entry  = [
			'item_id'  => (int) $row['item_id'],
			'model_id' => (int) $row['model_id'],
			'woo_id'   => $woo_id,
			'sku'      => (string) $row['sku'],
			'order_sn' => $sn,
		];
		try {
			$result = $this->woo->adjust( $woo_id, $held - $target );
		} catch ( \Throwable $e ) {
			// WooCommerce ghi số lượng trước rồi mới gọi plugin khác, nên lỗi ở đây gần như luôn xảy ra sau khi đã đổi
			// tồn. Không làm lại để khỏi trừ hai lần.
			$entry['note'] = 'Lỗi từ plugin khác khi đổi tồn Woo ' . ( $held - $target ) . ', hãy kiểm tra số lượng: ' . $e->getMessage();
			$this->repo->log( $this->ctx->shop_id, StockRepository::LOG_FAIL, $entry, time() );
			$this->ctx->log->error( 'stock', 'Đơn ' . $sn . ', SKU ' . $entry['sku'] . ': ' . $entry['note'], [ 'woo_id' => $woo_id ] );
			return;
		}
		if ( null === $result ) {
			$this->repo->set_move( (int) $move['id'], $target, $held, $shipped, time() );
			$entry['note'] = 'Không đổi được tồn Woo ' . ( $held - $target ) . ': sản phẩm đã xóa hoặc đã tắt quản lý số lượng.';
			$this->repo->log( $this->ctx->shop_id, StockRepository::LOG_SKIP, $entry, time() );
			return;
		}
		$entry['old'] = $result['old'];
		$entry['new'] = $result['new'];
		$this->repo->log( $this->ctx->shop_id, $target > $held ? StockRepository::LOG_ORDER : StockRepository::LOG_RESTORE, $entry, time() );
	}

	/* ---------- Tồn Woo → Shopee ---------- */

	/**
	 * Reads the saved state again each time: the orders job changes it.
	 *
	 * @phpstan-impure
	 */
	private function orders_fresh(): bool {
		return (int) ( $this->ctx->state( 'orders_incremental' )['last_to'] ?? 0 ) >= time() - self::FRESH;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Chosen models to push.
	 * @throws SyncException When the run has to stop (token, network, rate limit, the same refusal again and again).
	 */
	private function push( array $rows ): void {
		// Nhận việc trước khi đọc tồn Woo: tồn đổi từ đây trở đi sẽ đánh dấu lại, không bị bỏ sót.
		$by_item = [];
		foreach ( $rows as $row ) {
			$this->repo->claim( (int) $row['id'] );
			if ( StockRule::FREE === StockRule::of( $row )['mode'] ) {
				$this->settle( $row, '' ); // Chủ shop cho SKU này lệch: đơn Shopee vẫn trừ tồn Woo, nhưng không ghi gì lên Shopee.
				continue;
			}
			$by_item[ (int) $row['item_id'] ][] = $row;
		}
		if ( ! $by_item ) {
			return;
		}
		$skus  = array_column( $rows, 'sku' );
		$found = $this->woo->find( $skus );
		$moved = false;
		foreach ( $rows as $row ) {
			$moved = $this->link( $row, $found[ WooStock::key( (string) $row['sku'] ) ] ) || $moved;
		}
		if ( $moved ) {
			$found = $this->woo->find( $skus ); // Hook của Woo chỉ tìm thấy SKU vừa nối từ lúc này: đọc lại số lượng.
		}
		$bases = [];
		foreach ( $this->ctx->api->item_base_info( array_keys( $by_item ) ) as $base ) {
			$bases[ (int) ( $base['item_id'] ?? 0 ) ] = $base;
		}
		foreach ( $by_item as $item_id => $item_rows ) {
			$this->push_item( $item_id, $item_rows, $bases[ $item_id ] ?? null, $found );
		}
	}

	/**
	 * @param array<int,array<string,mixed>>                                             $rows  Chosen models of one item.
	 * @param array<string,mixed>|null                                                   $base  Live base info.
	 * @param array<string,array{woo_id:int,stock_id:int,qty:int,problem:string}> $found WooStock::find().
	 * @throws SyncException See push().
	 */
	private function push_item( int $item_id, array $rows, ?array $base, array $found ): void {
		$status = strtoupper( (string) ( $base['item_status'] ?? '' ) );
		if ( null === $base || ! in_array( $status, StockPlan::WRITABLE_STATUSES, true ) ) {
			foreach ( $rows as $row ) {
				$this->settle( $row, null === $base ? 'Shopee không trả sản phẩm này (có thể đã xóa).' : 'Sản phẩm đang ở trạng thái ' . $status . ' trên Shopee nên không sửa được tồn.' );
			}
			return;
		}
		$live   = self::live_stock( $this->ctx->api, $item_id, $base );
		$buffer = (int) $this->settings->get( 'stock_buffer' );
		$writes = [];
		foreach ( $rows as $row ) {
			$model_id = (int) $row['model_id'];
			$match    = $found[ WooStock::key( (string) $row['sku'] ) ];
			if ( '' !== $match['problem'] ) {
				$this->settle( $row, WooStock::PROBLEMS[ $match['problem'] ] );
				continue;
			}
			if ( ! isset( $live[ $model_id ] ) ) {
				$this->settle( $row, 'Phân loại này không còn trên Shopee.' );
				continue;
			}
			$stock = $live[ $model_id ];
			$plan  = StockPlan::decide( $match['qty'], $buffer, $stock, StockRule::of( $row ) );
			if ( null !== $stock['seller'] ) {
				$this->repo->save_shopee_stock( $this->ctx->shop_id, $item_id, $model_id, $stock['seller'], $stock['available'] );
			}
			if ( StockPlan::WRITE !== $plan['action'] ) {
				$this->settle( $row, $plan['note'] );
				continue;
			}
			$writes[ $model_id ] = [
				'row'   => $row,
				'plan'  => $plan,
				'live'  => $stock,
				'match' => $match,
			];
		}
		foreach ( array_chunk( $writes, self::MAX_MODELS, true ) as $chunk ) {
			$this->write( $item_id, $chunk );
		}
	}

	/**
	 * @param array<int,array<string,mixed>> $writes model_id => row, plan, live, match.
	 * @throws SyncException See push().
	 */
	private function write( int $item_id, array $writes ): void {
		$stocks = [];
		foreach ( $writes as $model_id => $write ) {
			$stocks[ $model_id ] = [
				'stock'    => $write['plan']['stock'],
				'location' => (string) ( $write['live']['locations'][0] ?? '' ),
			];
		}
		try {
			$refused = $this->ctx->api->update_stock( $item_id, $stocks );
		} catch ( ApiException $e ) {
			if ( $e->is_retryable() || $e->is_token_error() ) {
				throw $e;
			}
			foreach ( $writes as $write ) {
				$this->fail( $write, $e->getMessage() );
			}
			$this->same_errors     = $e->error_code() === $this->last_error_code ? $this->same_errors + 1 : 1;
			$this->last_error_code = $e->error_code();
			if ( $this->same_errors >= self::MAX_SAME_ERRORS ) {
				throw new SyncException( 'Shopee từ chối ghi tồn kho ' . $this->same_errors . ' sản phẩm liên tiếp, dừng lượt này. ' . $e->getMessage(), false, $e );
			}
			return;
		}
		$this->last_error_code = '';
		$this->same_errors     = 0;
		foreach ( $writes as $model_id => $write ) {
			if ( isset( $refused[ $model_id ] ) ) {
				$this->fail( $write, 'Shopee: ' . $refused[ $model_id ] );
				continue;
			}
			$new       = (int) $write['plan']['stock'];
			$old       = (int) $write['live']['seller'];
			$available = $write['live']['available'];
			$this->repo->save_shopee_stock( $this->ctx->shop_id, $item_id, $model_id, $new, null === $available ? null : $available + $new - $old );
			$this->settle( $write['row'], $write['plan']['note'], $new );
			$this->repo->log( $this->ctx->shop_id, StockRepository::LOG_PUSH, self::entry( $write, $old, $new, $write['plan']['note'] ), time() );
		}
	}

	/**
	 * @param array<string,mixed> $base Live base info.
	 * @return array<int,array{seller:?int,shopee:int,reserved:int,available:?int,locations:array<int,string>}> model_id => stock
	 * @throws ApiException On API errors.
	 */
	public static function live_stock( ShopApi $api, int $item_id, array $base ): array {
		if ( empty( $base['has_model'] ) ) {
			return [ 0 => ItemMapper::live_stock( $base ) ];
		}
		$out    = [];
		$models = $api->model_list( $item_id )['model'] ?? [];
		foreach ( is_array( $models ) ? $models : [] as $model ) {
			if ( is_array( $model ) && (int) ( $model['model_id'] ?? 0 ) > 0 ) {
				$out[ (int) $model['model_id'] ] = ItemMapper::live_stock( $model );
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $row    Chosen model.
	 * @param string              $note   Why the stock is not the wanted one.
	 * @param int|null            $pushed Stock written.
	 */
	private function settle( array $row, string $note, ?int $pushed = null ): void {
		$now = time();
		$this->repo->settle( (int) $row['id'], $note, $pushed, '' === $note ? 0 : $now + self::RECHECK, $now );
	}

	/**
	 * @param array<string,mixed> $write See write().
	 */
	private function fail( array $write, string $error ): void {
		$now = time();
		$this->repo->fail( (int) $write['row']['id'], (int) $write['row']['attempts'], $error, $now );
		$this->repo->log( $this->ctx->shop_id, StockRepository::LOG_FAIL, self::entry( $write, (int) $write['live']['seller'], (int) $write['plan']['stock'], $error ), $now );
	}

	/**
	 * @param array<string,mixed> $write See write().
	 * @return array{item_id:int,model_id:int,woo_id:int,sku:string,old:int,new:int,note:string}
	 */
	private static function entry( array $write, int $from, int $to, string $note ): array {
		return [
			'item_id'  => (int) $write['row']['item_id'],
			'model_id' => (int) $write['row']['model_id'],
			'woo_id'   => (int) $write['match']['woo_id'],
			'sku'      => (string) $write['row']['sku'],
			'old'      => $from,
			'new'      => $to,
			'note'     => $note,
		];
	}

	/**
	 * Remember which Woo product a model belongs to, so a stock change there finds the model.
	 *
	 * @param array<string,mixed>                                          $row   Chosen model.
	 * @param array{woo_id:int,stock_id:int,qty:int,problem:string} $match WooStock::find().
	 * @return bool true when it changed.
	 */
	private function link( array $row, array $match ): bool {
		if ( (int) $row['woo_id'] === $match['woo_id'] && (int) $row['stock_id'] === $match['stock_id'] ) {
			return false;
		}
		$this->repo->link( (int) $row['id'], $match['woo_id'], $match['stock_id'] );
		return true;
	}

	private function alert(): void {
		if ( $this->repo->stats( $this->ctx->shop_id )['failing'] > 0 ) {
			$this->ctx->notifier->alert( self::ALERT, 'Có SKU không ghi được tồn kho lên Shopee sau nhiều lần thử. Xem Shopee Sync → Tồn kho.' );
		} else {
			$this->ctx->notifier->clear( self::ALERT );
		}
	}
}
