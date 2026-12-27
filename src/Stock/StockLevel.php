<?php
/**
 * "San bằng tồn": once, on the owner's click, gives every chosen SKU the same number on the website and in every Shopee
 * listing that sells it. The number is the largest one found, or what the owner typed.
 *
 * Works while the continuous sync (StockSync) is off. What is written is what the preview showed: a number that changed
 * since then (somebody bought one) is left alone and reported, never put back.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Stock;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;

defined( 'ABSPATH' ) || exit;

final class StockLevel {

	/** Việc đang làm và kết quả lần gần nhất. */
	const OPTION = 'opl_shopee_stock_level';

	/** Đọc tồn website của chừng này SKU rồi ghi, để số không kịp cũ. */
	const BATCH = 20;

	/** Số dòng "bỏ qua" giữ lại để xem. */
	const NOTES = 60;

	/** @var StockRepository */
	private $repo;

	/** @var WooStock */
	private $woo;

	/** @var array<string,mixed> state(). */
	private $state = [];

	public function __construct( ?StockRepository $repo = null, ?WooStock $woo = null ) {
		$this->repo = $repo ?? new StockRepository();
		$this->woo  = $woo ?? new WooStock();
	}

	/**
	 * The SKUs whose numbers are not the same everywhere (pure function).
	 *
	 * A SKU with a rule of its own is meant to differ. A listing that cannot be edited now does not count.
	 *
	 * @param array<int,array<string,mixed>> $rows   StockList::rows().
	 * @param int                            $buffer Units not shown on Shopee.
	 * @return array<string,array{sku:string,name:string,model:string,woo_id:int,woo:?int,shopee:array<string,int>,want:int}>
	 *         "item:model" of its first listing => numbers now and the one both sides get. woo = null: no quantity there.
	 */
	public static function groups( array $rows, int $buffer ): array {
		$out   = [];
		$first = [];
		foreach ( $rows as $row ) {
			$key = WooStock::key( (string) $row['sku'] );
			if ( '' === $key || ! $row['woo_id'] || null === $row['shopee'] || StockRule::SHARED !== $row['rule']['mode'] || ! in_array( (string) $row['item_status'], StockPlan::WRITABLE_STATUSES, true ) ) {
				continue;
			}
			$id = $first[ $key ] ?? $row['key'];
			if ( ! isset( $out[ $id ] ) ) {
				$first[ $key ] = $id;
				$out[ $id ]    = [
					'sku'    => (string) $row['sku'],
					'name'   => (string) $row['item_name'],
					'model'  => (string) $row['model_name'],
					'woo_id' => (int) $row['woo_id'],
					'woo'    => $row['woo_qty'],
					'shopee' => [],
					'want'   => max( 0, (int) $row['woo_qty'] ),
				];
			}
			$out[ $id ]['shopee'][ $row['key'] ] = (int) $row['shopee'];
			$out[ $id ]['want']                  = min( StockPlan::MAX_STOCK, max( $out[ $id ]['want'], (int) $row['shopee'] + $buffer ) );
		}
		return array_filter(
			$out,
			static function ( array $group ) use ( $buffer ): bool {
				return $group['woo'] !== $group['want'] || array_diff( $group['shopee'], [ max( 0, $group['want'] - $buffer ) ] );
			}
		);
	}

	/**
	 * A fingerprint of the numbers a row of the preview shows.
	 *
	 * @param array<string,mixed> $group groups() entry.
	 */
	public static function seen( array $group ): string {
		return md5( (string) wp_json_encode( [ $group['woo'], $group['shopee'] ] ) );
	}

	/**
	 * @return array{at:int,user:int,shop:int,left:array<string,array<string,mixed>>,woo:int,shopee:int,skipped:string[],done_at:int}
	 */
	public static function state(): array {
		$state = get_option( self::OPTION );
		return ( is_array( $state ) ? $state : [] ) + [
			'at'      => 0,
			'user'    => 0,
			'shop'    => 0,
			'left'    => [],
			'woo'     => 0,
			'shopee'  => 0,
			'skipped' => [],
			'done_at' => 0,
		];
	}

	/**
	 * Hand the work to the stock job.
	 *
	 * @param array<string,array<string,mixed>> $groups groups() entries with the want to write.
	 */
	public static function start( int $shop_id, array $groups, int $user_id ): void {
		update_option(
			self::OPTION,
			[
				'at'   => time(),
				'user' => $user_id,
				'shop' => $shop_id,
				'left' => $groups,
			],
			false
		);
	}

	/**
	 * Safe to run again after a stop: what is written is taken off the list at once, and a number that is right already
	 * is not written twice.
	 *
	 * @param int $deadline Unix time to stop at.
	 * @param int $buffer   Units not shown on Shopee.
	 * @return bool true when nothing is left.
	 * @throws SyncException When the run has to stop (token, network, rate limit).
	 */
	public function run( Context $ctx, int $deadline, int $buffer ): bool {
		$this->state = self::state();
		if ( ! $this->state['left'] ) {
			return true;
		}
		if ( $this->state['shop'] !== $ctx->shop_id ) {
			delete_option( self::OPTION ); // Số của gian hàng khác.
			return true;
		}
		$done = $this->website( $ctx, $deadline ) && $this->shopee( $ctx, $deadline, $buffer );
		if ( $done ) {
			$this->state['left']    = [];
			$this->state['done_at'] = time();
			$this->save();
			$ctx->log->info( 'stock', 'Đã san bằng tồn hai sàn: ' . $this->state['woo'] . ' SKU trên website, ' . $this->state['shopee'] . ' phân loại trên Shopee' . ( $this->state['skipped'] ? ', bỏ qua ' . count( $this->state['skipped'] ) : '' ) . '.' );
		}
		return $done;
	}

	private function save(): void {
		update_option( self::OPTION, $this->state, false );
	}

	private function skip( string $sku, string $why ): void {
		if ( count( $this->state['skipped'] ) < self::NOTES ) {
			$this->state['skipped'][] = $sku . ': ' . $why;
		}
	}

	/** Website first: from here on it holds the number both sides should have. */
	private function website( Context $ctx, int $deadline ): bool {
		$waiting = array_filter(
			$this->state['left'],
			static function ( array $group ): bool {
				return empty( $group['web'] );
			}
		);
		foreach ( array_chunk( $waiting, self::BATCH, true ) as $chunk ) {
			if ( time() >= $deadline ) {
				return false;
			}
			$found = $this->woo->find( array_column( $chunk, 'sku' ) );
			foreach ( $chunk as $id => $group ) {
				$match                             = $found[ WooStock::key( $group['sku'] ) ];
				$now                               = '' === $match['problem'] ? $match['qty'] : null;
				$this->state['left'][ $id ]['web'] = true;
				if ( $match['woo_id'] !== $group['woo_id'] ) {
					$this->skip( $group['sku'], 'SKU này vừa đổi chỗ trên website, xem lại rồi san lần nữa' );
					unset( $this->state['left'][ $id ] );
				} elseif ( $now !== $group['want'] && $now !== $group['woo'] ) {
					$this->skip( $group['sku'], 'tồn website vừa đổi từ ' . self::say( $group['woo'] ) . ' thành ' . self::say( $now ) . ', chưa ghi gì' );
					unset( $this->state['left'][ $id ] );
				} elseif ( $now !== $group['want'] || $match['stock_id'] !== $match['woo_id'] ) {
					// Phân loại đang ăn theo tồn của sản phẩm cha cũng phải có số riêng: sửa số của cha là đổi luôn các phân loại khác.
					if ( ! $this->woo->set( $match['woo_id'], $group['want'] ) ) {
						$this->skip( $group['sku'], 'không ghi được tồn trên website' );
						unset( $this->state['left'][ $id ] );
						continue;
					}
					++$this->state['woo'];
					$this->repo->log(
						$ctx->shop_id,
						StockRepository::LOG_LEVEL,
						[
							'woo_id' => $match['woo_id'],
							'sku'    => $group['sku'],
							'old'    => $now,
							'new'    => $group['want'],
							'note'   => null === $now ? 'Trước đó website không quản lý số lượng.' : '',
						],
						time()
					);
				}
			}
			$this->save();
		}
		return true;
	}

	/**
	 * @throws SyncException See run().
	 */
	private function shopee( Context $ctx, int $deadline, int $buffer ): bool {
		$items = [];
		foreach ( $this->state['left'] as $id => $group ) {
			foreach ( $group['shopee'] as $key => $known ) {
				[ $item_id, $model_id ]         = array_map( 'intval', explode( ':', $key ) );
				$items[ $item_id ][ $model_id ] = [
					'group' => $id,
					'known' => $known,
				];
			}
		}
		foreach ( $items as $item_id => $models ) {
			if ( time() >= $deadline ) {
				return false;
			}
			$this->item( $ctx, $item_id, $models, $buffer );
			foreach ( $models as $model_id => $model ) {
				unset( $this->state['left'][ $model['group'] ]['shopee'][ $item_id . ':' . $model_id ] );
			}
			$this->save();
		}
		return true;
	}

	/**
	 * @param array<int,array{group:string,known:int}> $models model_id => what the preview showed.
	 * @throws SyncException See run().
	 */
	private function item( Context $ctx, int $item_id, array $models, int $buffer ): void {
		$base = $ctx->api->item_base_info( [ $item_id ] )[0] ?? null;
		$live = is_array( $base ) && in_array( strtoupper( (string) ( $base['item_status'] ?? '' ) ), StockPlan::WRITABLE_STATUSES, true ) ? StockSync::live_stock( $ctx->api, $item_id, $base ) : [];
		$send = [];
		foreach ( $models as $model_id => $model ) {
			$group = $this->state['left'][ $model['group'] ];
			$stock = $live[ $model_id ] ?? null;
			if ( null === $stock ) {
				$this->skip( $group['sku'], 'bài Shopee ' . $item_id . ' không còn phân loại này hoặc đang khóa' );
				continue;
			}
			$plan = StockPlan::decide( $group['want'], $buffer, $stock );
			if ( null !== $stock['seller'] ) {
				$this->repo->save_shopee_stock( $ctx->shop_id, $item_id, $model_id, $stock['seller'], $stock['available'] );
			}
			if ( StockPlan::SKIP === $plan['action'] ) {
				$this->skip( $group['sku'], 'bài Shopee ' . $item_id . ': ' . $plan['note'] );
			} elseif ( StockPlan::WRITE === $plan['action'] && $stock['seller'] !== $model['known'] ) {
				$this->skip( $group['sku'], 'tồn ở bài Shopee ' . $item_id . ' vừa đổi từ ' . $model['known'] . ' thành ' . $stock['seller'] . ', giữ nguyên' );
			} elseif ( StockPlan::WRITE === $plan['action'] ) {
				$send[ $model_id ] = [
					'stock'    => $plan['stock'],
					'location' => (string) ( $stock['locations'][0] ?? '' ),
				];
			}
		}
		foreach ( array_chunk( $send, StockSync::MAX_MODELS, true ) as $chunk ) {
			try {
				$refused = $ctx->api->update_stock( $item_id, $chunk );
			} catch ( ApiException $e ) {
				if ( $e->is_retryable() || $e->is_token_error() ) {
					throw $e;
				}
				$refused = array_fill_keys( array_keys( $chunk ), $e->getMessage() );
			}
			foreach ( $chunk as $model_id => $row ) {
				$this->told( $ctx, $item_id, $model_id, $row['stock'], $live[ $model_id ], $refused[ $model_id ] ?? '', $this->state['left'][ $models[ $model_id ]['group'] ] );
			}
		}
	}

	/**
	 * @param array{seller:?int,available:?int} $live  Before.
	 * @param string                            $error Why Shopee refused, '' = written.
	 * @param array<string,mixed>               $group groups() entry.
	 */
	private function told( Context $ctx, int $item_id, int $model_id, int $new, array $live, string $error, array $group ): void {
		if ( '' !== $error ) {
			$this->skip( $group['sku'], 'Shopee không nhận ở bài ' . $item_id . ': ' . $error );
		} else {
			++$this->state['shopee'];
			$this->repo->save_shopee_stock( $ctx->shop_id, $item_id, $model_id, $new, null === $live['available'] ? null : $live['available'] + $new - (int) $live['seller'] );
		}
		$this->repo->log(
			$ctx->shop_id,
			'' === $error ? StockRepository::LOG_PUSH : StockRepository::LOG_FAIL,
			[
				'item_id'  => $item_id,
				'model_id' => $model_id,
				'woo_id'   => $group['woo_id'],
				'sku'      => $group['sku'],
				'old'      => $live['seller'],
				'new'      => $new,
				'note'     => '' === $error ? 'San bằng tồn hai sàn.' : $error,
			],
			time()
		);
	}

	private static function say( ?int $qty ): string {
		return null === $qty ? 'chưa có số' : (string) $qty;
	}
}
