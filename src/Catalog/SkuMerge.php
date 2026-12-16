<?php
/**
 * Makes both platforms agree on the SKU, the one key that links a Shopee unit to a Woo unit, and hands linked units to
 * the stock sync. On Shopee it only changes SKUs, never prices, names or descriptions.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Mapper\ItemMapper;
use Opalina\ShopeeSync\Stock\StockRepository;
use Opalina\ShopeeSync\Stock\WooStock;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;
use Opalina\ShopeeSync\Sync\ProductSync;

defined( 'ABSPATH' ) || exit;

final class SkuMerge {

	const MAX_SKU = 100;

	/** update_model nhận tối đa 50 phân loại mỗi lần. */
	const MAX_MODELS = 50;

	/** @var Context */
	private $ctx;

	public function __construct( Context $ctx ) {
		$this->ctx = $ctx;
	}

	/**
	 * Write SKUs to one Shopee product, only where they differ from what Shopee has now. Several models may get the
	 * same SKU when the caller asks for it: they are the same unit on the website.
	 *
	 * @param array<int,string> $skus model_id (0 = product without models) => SKU.
	 * @return int How many were changed.
	 * @throws SyncException When a SKU is not usable or Shopee refused.
	 */
	public function to_shopee( int $item_id, array $skus ): int {
		$live = $this->live( $item_id );
		$want = [];
		foreach ( $skus as $model_id => $sku ) {
			$sku = trim( $sku );
			if ( '' === $sku || strlen( $sku ) > self::MAX_SKU ) {
				throw new SyncException( 'SKU không hợp lệ: ' . ( '' === $sku ? 'trống' : $sku ) . '.' );
			}
			if ( ! isset( $live[ $model_id ] ) ) {
				throw new SyncException( 'Phân loại ' . $model_id . ' không còn trên Shopee. Hãy đồng bộ lại sản phẩm rồi thử lại.' );
			}
			if ( $sku !== $live[ $model_id ]['sku'] ) {
				$want[ $model_id ] = $sku;
			}
		}
		// Chỉ xét SKU sắp ghi: gian hàng có thể đang có sẵn nhiều phân loại trùng SKU, và sửa từng phần phải được phép.
		$others = array_map( [ WooStock::class, 'key' ], array_column( array_diff_key( $live, $skus ), 'sku' ) );
		foreach ( $want as $sku ) {
			if ( in_array( WooStock::key( $sku ), $others, true ) ) {
				throw new SyncException( 'Ghi SKU ' . $sku . ' sẽ làm trùng SKU với một phân loại khác của sản phẩm này đang để "Bỏ qua". Hãy chọn cả phân loại đó, hoặc chọn phân loại Woo khác.' );
			}
		}
		if ( ! $want ) {
			return 0;
		}
		if ( isset( $live[0] ) ) {
			$this->ctx->api->set_item_sku( $item_id, $want[0] );
		} else {
			foreach ( array_chunk( $want, self::MAX_MODELS, true ) as $chunk ) {
				$this->ctx->api->set_model_skus( $item_id, $chunk );
			}
		}
		foreach ( $want as $model_id => $sku ) {
			$this->ctx->log->info( 'catalog', 'Ghi SKU lên Shopee: sản phẩm ' . $item_id . ( $model_id ? ', phân loại ' . $model_id : '' ) . ', "' . $live[ $model_id ]['sku'] . '" → "' . $sku . '".' );
		}
		( new ProductSync( $this->ctx ) )->process( [ $item_id ] );
		return count( $want );
	}

	/**
	 * Write SKUs to Woo products or variations.
	 *
	 * @param array<int,string> $skus Woo product or variation id => SKU.
	 * @return int How many were changed.
	 * @throws SyncException When WooCommerce refused (SKU used elsewhere).
	 */
	public function to_woo( array $skus ): int {
		$changed = 0;
		foreach ( $skus as $id => $sku ) {
			$sku     = trim( $sku );
			$product = wc_get_product( $id );
			if ( ! $product instanceof \WC_Product || '' === $sku || $product->get_sku( 'edit' ) === $sku ) {
				continue;
			}
			$old = $product->get_sku( 'edit' );
			try {
				$product->set_sku( $sku );
				$product->save();
			} catch ( \Exception $e ) {
				throw new SyncException( 'Woo không nhận SKU ' . $sku . ' cho sản phẩm #' . $id . ': ' . $e->getMessage(), false, $e );
			}
			$this->ctx->log->info( 'catalog', 'Đổi SKU Woo #' . $id . ': "' . $old . '" → "' . $sku . '".' );
			++$changed;
		}
		return $changed;
	}

	/**
	 * Woo products that do not count their stock start counting, from the number Shopee has now. Products that already
	 * do are left alone: the Woo stock is the right one.
	 *
	 * @param array<int,int> $units model_id => Woo product or variation id.
	 * @return int How many were changed.
	 */
	public function manage_stock( int $item_id, array $units ): int {
		$live    = $this->live( $item_id );
		$changed = 0;
		foreach ( $units as $model_id => $woo_id ) {
			$product = wc_get_product( $woo_id );
			$stock   = $live[ $model_id ]['stock'] ?? null;
			if ( ! $product instanceof \WC_Product || null === $stock || $product->managing_stock() ) {
				continue;
			}
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $stock );
			$product->save();
			$this->ctx->log->info( 'catalog', 'Bật quản lý tồn Woo #' . $woo_id . ' với số đang có trên Shopee: ' . $stock . '.' );
			++$changed;
		}
		return $changed;
	}

	/**
	 * Choose units for the stock sync (it still only runs when switched on).
	 *
	 * @param int[] $model_ids Models of the item.
	 * @param int   $since     Orders placed from this time on count: take it before reading the stock that was copied.
	 */
	public function link_stock( int $item_id, array $model_ids, int $since ): int {
		$pairs = [];
		foreach ( $model_ids as $model_id ) {
			$pairs[] = [ $item_id, $model_id ];
		}
		return $pairs ? ( new StockRepository() )->enable( $this->ctx->shop_id, $pairs, $since ) : 0;
	}

	/**
	 * SKUs and stock on Shopee right now.
	 *
	 * @return array<int,array{id:int,sku:string,stock:?int}> model_id => unit; 0 for a product without models.
	 * @throws SyncException When Shopee does not return the product.
	 */
	public function live( int $item_id ): array {
		$base = $this->ctx->api->item_base_info( [ $item_id ] )[0] ?? null;
		if ( ! $base ) {
			throw new SyncException( 'Shopee không trả sản phẩm ' . $item_id . ' (có thể đã xóa).' );
		}
		if ( empty( $base['has_model'] ) ) {
			return [
				0 => [
					'id'    => 0,
					'sku'   => trim( (string) ( $base['item_sku'] ?? '' ) ),
					'stock' => ItemMapper::live_stock( $base )['seller'],
				],
			];
		}
		$out    = [];
		$models = $this->ctx->api->model_list( $item_id )['model'] ?? [];
		foreach ( is_array( $models ) ? $models : [] as $model ) {
			$id = is_array( $model ) ? (int) ( $model['model_id'] ?? 0 ) : 0;
			if ( $id > 0 ) {
				$out[ $id ] = [
					'id'    => $id,
					'sku'   => trim( (string) ( $model['model_sku'] ?? '' ) ),
					'stock' => ItemMapper::live_stock( $model )['seller'],
				];
			}
		}
		return $out;
	}
}
