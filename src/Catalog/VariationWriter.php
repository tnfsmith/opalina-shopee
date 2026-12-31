<?php
/**
 * Takes options away from a listing on Shopee, or adds variations the website has, after the owner looked at the plan
 * and pressed the button. Prices, stock and SKUs of the variations that stay are never sent;
 * their pictures are only changed by OptionWriter.
 *
 * What Shopee has is read again right before writing: when it is not what the owner saw, nothing is written. Afterwards
 * the listing is read once more and compared.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Ads\AdsPromos;
use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Db\Db;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Stock\StockRepository;
use Opalina\ShopeeSync\Stock\WooStock;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;
use Opalina\ShopeeSync\Sync\ProductSync;

defined( 'ABSPATH' ) || exit;

final class VariationWriter {

	/** Đơn chưa giao cho đơn vị vận chuyển. */
	const OPEN = [ 'UNPAID', 'PENDING', 'READY_TO_SHIP', 'PROCESSED', 'RETRY_SHIP', 'IN_CANCEL' ];

	/** Shopee có lúc trả danh sách cũ ngay sau khi nhận: đọc lại tối đa ngần này lần, cách nhau chừng này giây. */
	const LOOKS = 3;
	const PAUSE = 3;

	const UNCLEAR = 'Mất kết nối giữa chừng nên chưa rõ Shopee đã nhận chưa. Xem lại danh sách bên dưới rồi làm tiếp phần còn thiếu. ';

	/** @var Context */
	private $ctx;

	/** @var int */
	private $buffer;

	/** @var callable fn( int attachment_id ): array{0:string,1:string,2:string} */
	private $picture;

	/** @var int */
	private $pause;

	/**
	 * @param int           $buffer  Units kept back from the stock of the website.
	 * @param callable|null $picture Replaces the media library in tests.
	 */
	public function __construct( Context $ctx, int $buffer = 0, ?callable $picture = null, int $pause = self::PAUSE ) {
		$this->ctx     = $ctx;
		$this->buffer  = $buffer;
		$this->picture = $picture ?? [ Picture::class, 'for_shopee' ];
		$this->pause   = $pause;
	}

	/**
	 * @return array<string,mixed> VariationPlan::read().
	 * @throws SyncException When Shopee does not return the product.
	 */
	public function live( int $item_id ): array {
		$base = $this->ctx->api->item_base_info( [ $item_id ] )[0] ?? null;
		if ( ! $base ) {
			throw new SyncException( 'Shopee không trả sản phẩm ' . $item_id . ' (có thể đã xóa).' );
		}
		return VariationPlan::read( $base, ! empty( $base['has_model'] ) ? $this->ctx->api->model_list( $item_id ) : null );
	}

	/**
	 * Promotions the listing is in now or soon: Shopee refuses some changes meanwhile.
	 *
	 * @return array<int,array{name:string,from:int,to:int,runs:bool}>|null null = Shopee did not say.
	 */
	public function promotions( int $item_id, int $now ): ?array {
		try {
			return self::soon( $this->ctx->api->item_promotions( [ $item_id ] )[ $item_id ] ?? [], $now );
		} catch ( ApiException $e ) {
			return null;
		}
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Of one listing, ShopApi::item_promotions().
	 * @return array<int,array{name:string,from:int,to:int,runs:bool}> Those that run or will run, the first one first.
	 */
	public static function soon( array $rows, int $now ): array {
		$out = [];
		foreach ( AdsPromos::merge( $rows ) as $promo ) {
			if ( AdsPromos::VOUCHER !== $promo['kind'] && ( ! $promo['end_at'] || $promo['end_at'] > $now ) ) {
				$out[] = [
					'name' => AdsPromos::label( $promo['kind'], (bool) $promo['by_shopee'] ),
					'from' => $promo['start_at'],
					'to'   => $promo['end_at'],
					'runs' => $promo['start_at'] <= $now,
				];
			}
		}
		usort(
			$out,
			static function ( array $a, array $b ): int {
				return $a['from'] <=> $b['from'];
			}
		);
		return $out;
	}

	/**
	 * @param string                                                       $stamp Of what the owner saw.
	 * @param string[]                                                     $gone  Options to take away, "tier:option".
	 * @param array<int,array{name:string,sku:string,price:int,photo:int}> $new   Variations to add.
	 * @param bool                                                         $link  Choose the new ones for the stock sync.
	 * @return array{removed:int,emptied:int,added:int,wrong:string[]} emptied = options taken away that had no variation in them; wrong = what Shopee shows other than planned.
	 * @throws SyncException When nothing was written, or only a part (the message says which).
	 */
	public function apply( int $item_id, string $stamp, array $gone, array $new, bool $link = false ): array {
		$live = $this->live( $item_id );
		if ( $stamp !== $live['stamp'] ) {
			throw new SyncException( 'Chưa ghi gì: phân loại trên Shopee đã khác lúc xem trước. Xem lại rồi bấm lại.' );
		}
		$since = time();
		$plan  = VariationPlan::after( $live, $gone, $this->with_stock( $new ) );
		if ( ! $plan['changed'] && ! $plan['add'] ) {
			throw new SyncException( 'Chưa chọn gì để thêm hoặc gỡ.' );
		}
		$plan['tiers'] = $this->with_images( $plan['tiers'] );
		if ( $plan['changed'] ) {
			try {
				$this->ctx->api->change_options( $item_id, $plan['tiers'], $plan['keep'] );
			} catch ( ApiException $e ) {
				if ( self::unclear( $e ) ) {
					$this->reread( $item_id );
				}
				throw new SyncException( ( self::unclear( $e ) ? self::UNCLEAR : 'Shopee không nhận, chưa có gì đổi. ' ) . self::why( $e ), false, $e );
			}
			$pairs = [];
			foreach ( $plan['drop'] as $id ) {
				$pairs[] = [ $item_id, $id ];
				$this->ctx->log->warning( 'catalog', 'Gỡ phân loại trên Shopee: sản phẩm ' . $item_id . ', "' . $live['models'][ $id ]['name'] . '", SKU ' . $live['models'][ $id ]['sku'] . ', mã phân loại ' . $id . ', giá ' . $live['models'][ $id ]['price'] . ', tồn ' . $live['models'][ $id ]['stock'] . '.' );
			}
			( new StockRepository() )->disable( $this->ctx->shop_id, $pairs );
		}
		if ( $plan['add'] ) {
			$place = (string) ( array_values( array_intersect_key( $live['models'], $plan['keep'] ) )[0]['location'] ?? '' );
			$list  = [];
			foreach ( $plan['add'] as $unit ) {
				$list[] = [
					'tier_index' => $unit['index'],
					'price'      => $unit['price'],
					'sku'        => $unit['sku'],
					'stock'      => $unit['stock'],
					'location'   => $place,
				];
			}
			try {
				$this->add( $item_id, $plan, $list );
			} catch ( ApiException $e ) {
				$done = $plan['drop'] ? 'Đã gỡ ' . count( $plan['drop'] ) . ' phân loại. ' : '';
				$said = self::unclear( $e ) ? self::UNCLEAR . self::why( $e ) : 'Chưa thêm được phân loại mới. ' . self::why( $e ) . $this->undo( $item_id, VariationPlan::after( $live, $gone, [] ), $plan );
				$this->reread( $item_id );
				throw new SyncException( $done . $said, false, $e );
			}
			foreach ( $plan['add'] as $unit ) {
				$this->ctx->log->warning( 'catalog', 'Thêm phân loại lên Shopee: sản phẩm ' . $item_id . ', "' . $unit['name'] . '", SKU ' . $unit['sku'] . ', giá ' . $unit['price'] . ', tồn ' . $unit['stock'] . '.' );
			}
		}
		$out = [
			'removed' => count( $plan['drop'] ),
			'emptied' => count( VariationPlan::hollow( $live, $gone ) ),
			'added'   => count( $plan['add'] ),
			'wrong'   => [],
		];
		try {
			[ $now, $out['wrong'] ] = $this->result( $live, $plan );
			$this->reread( $item_id );
			if ( $link && $plan['add'] ) {
				$keys = array_map( [ WooStock::class, 'key' ], array_column( $plan['add'], 'sku' ) );
				$ids  = [];
				foreach ( $now['models'] as $id => $model ) {
					if ( in_array( WooStock::key( $model['sku'] ), $keys, true ) ) {
						$ids[] = $id;
					}
				}
				( new SkuMerge( $this->ctx ) )->link_stock( $item_id, $ids, $since );
			}
		} catch ( SyncException $e ) {
			$out['wrong'][] = 'chưa đọc lại được bài để đối chiếu (' . $e->getMessage() . ')';
		}
		return $out;
	}

	/**
	 * Shopee takes the new options, but may need a moment before it takes variations for them: it then says the place is
	 * wrong, and nothing was added.
	 *
	 * @param array<string,mixed>            $plan VariationPlan::after().
	 * @param array<int,array<string,mixed>> $list For ShopApi::add_models().
	 * @throws ApiException When Shopee refuses.
	 */
	private function add( int $item_id, array $plan, array $list ): void {
		if ( $plan['changed'] ) {
			$looks = 1;
			while ( $looks < self::LOOKS && ! $this->shows( $item_id, $plan ) ) {
				sleep( $this->pause );
				++$looks;
			}
		}
		for ( $i = 1; ; $i++ ) {
			try {
				$this->ctx->api->add_models( $item_id, $list );
				return;
			} catch ( ApiException $e ) {
				if ( $i >= self::LOOKS || self::unclear( $e ) || ! preg_match( '/tier.?index/i', $e->getMessage() ) ) {
					throw $e;
				}
				sleep( $this->pause );
			}
		}
	}

	/**
	 * Does Shopee show the options that were just sent?
	 *
	 * @param array<string,mixed> $plan VariationPlan::after().
	 */
	private function shows( int $item_id, array $plan ): bool {
		try {
			$tiers = $this->live( $item_id )['tiers'];
		} catch ( SyncException $e ) {
			return false;
		}
		return array_column( $tiers[0]['options'] ?? [], 'name' ) === array_column( $plan['tiers'][0]['options'], 'name' );
	}

	/**
	 * The new options have nothing in them when Shopee refuses the variations: take them away again.
	 *
	 * @param array<string,mixed> $back VariationPlan::after() without the new ones.
	 * @param array<string,mixed> $plan VariationPlan::after() that was sent.
	 * @return string What the owner reads about it.
	 */
	private function undo( int $item_id, array $back, array $plan ): string {
		if ( count( $back['tiers'][0]['options'] ) === count( $plan['tiers'][0]['options'] ) ) {
			return '';
		}
		try {
			$this->ctx->api->change_options( $item_id, $back['tiers'], $back['keep'] );
		} catch ( ApiException $e ) {
			$this->ctx->log->warning( 'catalog', 'Chưa bỏ được lựa chọn trống vừa tạo ở sản phẩm Shopee ' . $item_id . ': ' . $e->getMessage() );
			return ' Trên Shopee còn lựa chọn trống vừa tạo: chọn thêm lại ở trang này để làm tiếp, hoặc đánh dấu gỡ.';
		}
		return ' Các lựa chọn vừa tạo đã được bỏ, bài trở lại như trước khi thêm.';
	}

	/**
	 * What Shopee shows after writing. It may need a moment before it shows the new list.
	 *
	 * @param array<string,mixed> $live VariationPlan::read() before.
	 * @param array<string,mixed> $plan VariationPlan::after().
	 * @return array{0:array<string,mixed>,1:string[]} VariationPlan::read() now, and what is other than planned.
	 * @throws SyncException When Shopee does not return the product.
	 */
	private function result( array $live, array $plan ): array {
		for ( $i = 1; ; $i++ ) {
			$now   = $this->live( (int) $live['item'] );
			$wrong = VariationPlan::differences( $live, $plan, $now );
			if ( ! $wrong || $i >= self::LOOKS ) {
				return [ $now, $wrong ];
			}
			sleep( $this->pause );
		}
	}

	/**
	 * The stock the website has now.
	 *
	 * @param array<int,array<string,mixed>> $units Variations to add.
	 * @return array<int,array<string,mixed>>
	 * @throws SyncException When the website does not count one of them.
	 */
	private function with_stock( array $units ): array {
		$found = $units ? ( new WooStock() )->find( array_column( $units, 'sku' ) ) : [];
		foreach ( $units as &$unit ) {
			$match = $found[ WooStock::key( $unit['sku'] ) ] ?? null;
			if ( ! $match || '' !== $match['problem'] ) {
				throw new SyncException( 'Chưa ghi gì: website chưa cho biết tồn của SKU ' . ( '' !== $unit['sku'] ? $unit['sku'] : '(trống)' ) . '. Kiểm tra SKU có bị trùng không và đã bật quản lý tồn chưa.' );
			}
			$unit['stock'] = max( 0, $match['qty'] - $this->buffer );
		}
		unset( $unit );
		return $units;
	}

	/**
	 * When the options of the first group have pictures, a new option needs one too.
	 *
	 * @param array<int,array<string,mixed>> $tiers Tiers of a plan.
	 * @return array<int,array<string,mixed>>
	 * @throws SyncException When there is no picture to send.
	 */
	private function with_images( array $tiers ): array {
		$first = $tiers[0]['options'] ?? [];
		if ( ! array_filter( array_column( $first, 'image' ) ) ) {
			return $tiers;
		}
		foreach ( $first as $at => $option ) {
			if ( '' !== $option['image'] ) {
				continue;
			}
			if ( empty( $option['photo'] ) ) {
				throw new SyncException( 'Chưa ghi gì: các phân loại của bài này đều có ảnh, mà phân loại "' . $option['name'] . '" chưa có ảnh trên website.' );
			}
			[ $bytes, $mime, $name ]             = call_user_func( $this->picture, (int) $option['photo'] );
			$tiers[0]['options'][ $at ]['image'] = $this->ctx->api->upload_image( $bytes, $mime, $name );
		}
		return $tiers;
	}

	/** The answer got lost on the way: Shopee may have done it. */
	public static function unclear( ApiException $e ): bool {
		return $e->is_retryable() && ! $e->is_rate_limited();
	}

	/** What to do about an answer of Shopee, in words of the owner. */
	public static function why( ApiException $e ): string {
		if ( preg_match( '/promotion|campaign|discount/i', $e->error_code() . ' ' . $e->getMessage() ) ) {
			return 'Bài hoặc phân loại đang nằm trong chương trình khuyến mãi. Vào Kênh Người Bán → Kênh Marketing, gỡ phân loại đó khỏi chương trình rồi làm lại. (' . $e->getMessage() . ')';
		}
		return $e->getMessage();
	}

	/** The plugin's own copy follows. What was written stays written, also when Shopee is busy now. */
	private function reread( int $item_id ): void {
		try {
			( new ProductSync( $this->ctx ) )->process( [ $item_id ] );
		} catch ( SyncException $e ) {
			$this->ctx->log->warning( 'catalog', 'Phân loại của sản phẩm ' . $item_id . ' đã ghi, nhưng chưa đọc lại được: ' . $e->getMessage() . ' Lần đồng bộ sản phẩm sau sẽ đọc lại.' );
		}
	}

	/**
	 * Orders that are not on their way yet, for each of these variations.
	 *
	 * @param int[] $model_ids Models.
	 * @return array<int,int> model_id => orders.
	 */
	public static function open_orders( int $shop_id, int $item_id, array $model_ids ): array {
		global $wpdb;
		if ( ! $model_ids ) {
			return [];
		}
		$orders = Tables::name( 'orders' );
		$items  = Tables::name( 'order_items' );
		$models = Db::placeholders( $model_ids, '%d' );
		$states = Db::placeholders( self::OPEN );
		$rows   = $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are built dynamically.
				"SELECT i.model_id, COUNT(DISTINCT i.order_sn) AS n FROM {$items} i JOIN {$orders} o ON o.shop_id = i.shop_id AND o.order_sn = i.order_sn
				WHERE i.shop_id = %d AND i.item_id = %d AND i.model_id IN ({$models}) AND o.order_status IN ({$states}) GROUP BY i.model_id",
				array_merge( [ $shop_id, $item_id ], array_values( $model_ids ), self::OPEN )
			),
			ARRAY_A
		);
		return array_map( 'intval', array_column( (array) $rows, 'n', 'model_id' ) );
	}
}
