<?php
/**
 * Changes the small pictures of variations: on one listing of Shopee, or on one product of the website. Runs only after
 * the owner looked at the pictures and pressed the button. Names, prices, stock and SKUs are never sent, and every
 * variation is told to Shopee as one that stays.
 *
 * What is there is read again right before writing: when it is not what the owner saw, nothing is written. Afterwards it
 * is read once more and compared. The pictures from before the first change are remembered, for the way back.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Catalog\Decor\OptionPhotos;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;
use Opalina\ShopeeSync\Sync\ProductSync;

defined( 'ABSPATH' ) || exit;

final class OptionWriter {

	/** Shopee có lúc trả ảnh cũ ngay sau khi nhận: đọc lại tối đa ngần này lần, cách nhau chừng này giây. */
	const LOOKS = 5;
	const PAUSE = 20;

	/** @var Context */
	private $ctx;

	/** @var DraftRepository */
	private $drafts;

	/** @var VariationWriter */
	private $reader;

	/** @var callable fn( string name, string hash ): string */
	private $bytes;

	/** @var int */
	private $id = 0;

	/** @var array<string,mixed> want: variation => [ picture, MD5 ], or the picture it had before when back is set; seen: what the owner saw. */
	private $data = [];

	/**
	 * @param callable|null $bytes Replaces the bucket in tests.
	 */
	public function __construct( Context $ctx, DraftRepository $drafts, ?callable $bytes = null ) {
		$this->ctx    = $ctx;
		$this->drafts = $drafts;
		$this->reader = new VariationWriter( $ctx );
		$this->bytes  = $bytes ?? [ OptionPhotos::class, 'bytes' ];
	}

	/**
	 * @param array<string,mixed> $draft Draft of the direction OPTION.
	 * @return int|null Seconds to wait before going on, null when it is done.
	 * @throws SyncException When it cannot be done; the message says whether something changed.
	 */
	public function run( array $draft, int $deadline ): ?int {
		$this->id   = (int) $draft['id'];
		$this->data = $draft['data'] + [
			'want'   => [],
			'seen'   => [],
			'back'   => false,
			'sent'   => [],
			'before' => [],
			'mine'   => [],
		];
		return DraftRepository::web_only( $draft ) ? $this->website( (int) $draft['source_id'], $deadline ) : $this->shopee( (int) $draft['source_id'], $deadline );
	}

	private function save(): void {
		$this->drafts->save( $this->id, [], $this->data );
	}

	/* ---------- Shopee ---------- */

	private function shopee( int $item_id, int $deadline ): ?int {
		if ( isset( $this->data['written'] ) ) {
			return $this->look( $item_id );
		}
		$live = $this->reader->live( $item_id );
		$this->same( self::images( $live ) );
		$fresh = 0;
		foreach ( $this->data['back'] ? [] : $this->data['want'] as [ $name, $hash ] ) {
			if ( isset( $this->data['sent'][ $hash ] ) ) {
				continue; // Nhiều phân loại dùng chung một ảnh thì chỉ gửi một lần.
			}
			if ( $fresh && time() >= $deadline ) {
				return 0;
			}
			$this->data['sent'][ $hash ] = $this->ctx->api->upload_image( call_user_func( $this->bytes, $name, $hash ), 'image/jpeg', $name . '.jpg' );
			$this->save();
			++$fresh;
		}
		if ( $fresh ) {
			$live = $this->reader->live( $item_id );
			$this->same( self::images( $live ) );
		}
		$images = self::images( $live );
		$tiers  = $live['tiers'];
		$send   = false;
		foreach ( $tiers[0]['options'] as $at => $option ) {
			if ( isset( $this->data['want'][ $option['name'] ] ) ) {
				$image                               = $this->target( $option['name'] );
				$send                                = $send || $image !== $option['image'];
				$tiers[0]['options'][ $at ]['image'] = $image;
			}
		}
		$with = array_filter( array_column( $tiers[0]['options'], 'image' ) );
		if ( $with && count( $with ) < count( $tiers[0]['options'] ) ) {
			throw new SyncException( 'Chưa đổi gì: Shopee cần mọi phân loại đều có ảnh, mà bài này còn phân loại chưa có ảnh và chưa được gán ảnh.' );
		}
		$this->data['written'] = [
			'images' => $images,
			'models' => self::models( $live ),
		];
		if ( $send ) {
			$this->remember( $images );
			$this->save();
			try {
				$this->ctx->api->change_options( $item_id, $tiers, array_column( $live['models'], 'index', 'id' ) );
			} catch ( ApiException $e ) {
				unset( $this->data['written'] );
				$this->save();
				if ( $e->is_retryable() ) {
					throw $e; // Chưa rõ Shopee đã nhận chưa: lần sau đọc lại rồi mới ghi phần còn thiếu.
				}
				throw new SyncException( 'Shopee không nhận, chưa có gì đổi. ' . VariationWriter::why( $e ), false, $e );
			}
			$this->ctx->log->warning( 'catalog', ( $this->data['back'] ? 'Trả lại ảnh cũ của ' : 'Đổi ảnh ' ) . count( $this->data['want'] ) . ' phân loại trên Shopee: sản phẩm ' . $item_id . '. Ảnh trước đó: ' . wp_json_encode( array_intersect_key( $images, $this->data['want'] ), JSON_UNESCAPED_UNICODE ) . '.' );
		}
		return $this->look( $item_id );
	}

	/** Picture on Shopee this option gets. */
	private function target( string $option ): string {
		$want = $this->data['want'][ $option ];
		return $this->data['back'] ? (string) $want : (string) $this->data['sent'][ $want[1] ];
	}

	/** Read the listing back and say what is done. */
	private function look( int $item_id ): ?int {
		$live = $this->reader->live( $item_id );
		$now  = self::images( $live );
		$was  = $this->data['written']['images'];
		$late = [];
		foreach ( array_keys( $this->data['want'] ) as $option ) {
			$option = (string) $option;
			if ( ( $now[ $option ] ?? '' ) !== $this->target( $option ) && ( $now[ $option ] ?? '' ) === $was[ $option ] ) {
				$late[] = $option;
			}
		}
		$this->data['looks'] = (int) ( $this->data['looks'] ?? 0 ) + 1;
		if ( $late && $this->data['looks'] < self::LOOKS ) {
			$this->save();
			return self::PAUSE;
		}
		$issues = $late ? [ 'Shopee đã nhận nhưng vẫn trả ảnh cũ của: ' . implode( ', ', $late ) . '. Lát nữa bấm "Đọc lại từ Shopee" để xem lại.' ] : [];
		foreach ( array_diff_key( $was, $this->data['want'] ) as $option => $image ) {
			if ( ( $now[ $option ] ?? '' ) !== $image ) {
				$issues[] = 'Phân loại "' . $option . '" không được đổi mà ảnh lại khác trước. Kiểm tra trên Kênh Người Bán.';
			}
		}
		if ( self::models( $live ) != $this->data['written']['models'] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- thứ tự không quan trọng.
			$issues[] = 'Danh sách phân loại, SKU hoặc giá trên Shopee khác lúc trước khi ghi. Kiểm tra bài này trên Kênh Người Bán.';
		}
		foreach ( $this->data['want'] as $option => $want ) {
			$image = in_array( (string) $option, $late, true ) ? $this->target( (string) $option ) : (string) ( $now[ $option ] ?? '' );
			$this->mine( $option, $image );
		}
		$this->done( $issues );
		try {
			( new ProductSync( $this->ctx ) )->process( [ $item_id ] );
		} catch ( SyncException $e ) {
			$this->ctx->log->warning( 'catalog', 'Ảnh phân loại của sản phẩm ' . $item_id . ' đã đổi, nhưng chưa đọc lại được: ' . $e->getMessage() . ' Lần đồng bộ sản phẩm sau sẽ đọc lại.' );
		}
		return null;
	}

	/**
	 * @param array<string,mixed> $live VariationPlan::read().
	 * @return array<string,string> Option of the first group => its picture.
	 */
	private static function images( array $live ): array {
		return array_column( $live['tiers'][0]['options'] ?? [], 'image', 'name' );
	}

	/**
	 * @param array<string,mixed> $live VariationPlan::read().
	 * @return array<int,array<int,mixed>> What must be the same after writing.
	 */
	private static function models( array $live ): array {
		return array_map(
			static function ( array $model ): array {
				return [ $model['id'], $model['index'], $model['sku'], $model['price'] ];
			},
			array_values( $live['models'] )
		);
	}

	/* ---------- Website ---------- */

	private function website( int $product_id, int $deadline ): ?int {
		$product = wc_get_product( $product_id );
		$kids    = [];
		foreach ( $product instanceof \WC_Product_Variable ? $product->get_children() : [] as $id ) {
			$kid = wc_get_product( $id );
			if ( $kid instanceof \WC_Product_Variation ) {
				$kids[ (int) $id ] = $kid;
			}
		}
		$now = array_map(
			static function ( \WC_Product_Variation $kid ): int {
				return (int) $kid->get_image_id( 'edit' );
			},
			$kids
		);
		$this->same( $now );
		foreach ( $this->data['back'] ? $this->data['want'] : [] as $id => $image ) {
			if ( $image && ! wp_attachment_is_image( (int) $image ) ) {
				throw new SyncException( 'Chưa đổi gì: ảnh cũ #' . (int) $image . ' của biến thể #' . (int) $id . ' không còn trong Thư viện.' );
			}
		}
		$this->remember( $now );
		$this->save();
		$did = 0;
		foreach ( $this->data['want'] as $id => $want ) {
			if ( ! $this->data['back'] && OptionPhotos::shown( $now[ $id ] ) === $want[1] ) {
				$this->mine( $id, $now[ $id ] );
				continue;
			}
			if ( $did && time() >= $deadline ) {
				return 0;
			}
			$image = $this->data['back'] ? (int) $want : OptionPhotos::file( $want[0], $want[1], $product_id );
			$kids[ $id ]->set_image_id( $image ? $image : '' );
			$kids[ $id ]->save();
			$this->mine( $id, $image );
			$this->save();
			++$did;
		}
		SyncWriter::save_post( $product );
		$issues = [];
		foreach ( $this->data['want'] as $id => $want ) {
			$kid   = wc_get_product( $id );
			$image = $kid ? (int) $kid->get_image_id( 'edit' ) : 0;
			if ( $this->data['back'] ? $image !== (int) $want : OptionPhotos::shown( $image ) !== $want[1] ) {
				$issues[] = 'Biến thể #' . (int) $id . ' chưa hiện ảnh vừa ghi.';
			}
		}
		$this->ctx->log->warning( 'catalog', ( $this->data['back'] ? 'Trả lại ảnh cũ của ' : 'Đổi ảnh ' ) . count( $this->data['want'] ) . ' biến thể trên website: sản phẩm #' . $product_id . '.' );
		$this->done( $issues );
		return null;
	}

	/* ---------- Chung ---------- */

	/**
	 * Is it still what the owner saw? A picture this very change already put there is fine too: a run may have stopped halfway.
	 *
	 * @param array<int|string,int|string> $now Variation => its picture.
	 * @throws SyncException When it is not.
	 */
	private function same( array $now ): void {
		foreach ( $this->data['want'] as $key => $want ) {
			if ( ! array_key_exists( $key, $now ) ) {
				throw new SyncException( 'Chưa đổi gì: không còn phân loại "' . $key . '". Xem lại rồi bấm lại.' );
			}
			$fine = [ $this->data['seen'][ $key ] ?? null, $this->data['back'] ? $want : ( $this->data['sent'][ $want[1] ] ?? null ) ];
			if ( ! in_array( $now[ $key ], $fine, true ) && ! ( ! $this->data['back'] && is_int( $now[ $key ] ) && OptionPhotos::shown( $now[ $key ] ) === $want[1] ) ) {
				throw new SyncException( 'Chưa đổi gì: ảnh của phân loại "' . $key . '" đã khác lúc xem trước. Bấm "Đọc lại từ Shopee" nếu là bài Shopee, xem lại rồi bấm lại.' );
			}
		}
	}

	/**
	 * Keep the pictures from before the first change. One that was put there by hand since then counts as new.
	 *
	 * @param array<int|string,int|string> $now Variation => its picture.
	 */
	private function remember( array $now ): void {
		if ( $this->data['back'] ) {
			return;
		}
		foreach ( $this->data['want'] as $key => $want ) {
			$ours = $now[ $key ] === ( $this->data['mine'][ $key ][0] ?? null ) || $now[ $key ] === ( $this->data['sent'][ $want[1] ] ?? null ) || ( is_int( $now[ $key ] ) && '' !== OptionPhotos::shown( $now[ $key ] ) );
			if ( ! $ours || ! array_key_exists( $key, $this->data['before'] ) ) {
				$this->data['before'][ $key ] = $now[ $key ];
			}
		}
	}

	/**
	 * This variation shows our picture now, or its old one again.
	 *
	 * @param int|string $key   Variation.
	 * @param int|string $image Its picture.
	 */
	private function mine( $key, $image ): void {
		if ( $this->data['back'] ) {
			unset( $this->data['mine'][ $key ] );
			return;
		}
		$this->data['mine'][ $key ] = [ $image, $this->data['want'][ $key ][1] ];
	}

	/**
	 * @param string[] $issues What the owner has to look at.
	 */
	private function done( array $issues ): void {
		$before = $this->data['back'] ? array_diff_key( $this->data['before'], $this->data['want'] ) : $this->data['before'];
		$this->drafts->save(
			$this->id,
			[
				'state'   => DraftRepository::DONE,
				'task'    => '',
				'next_at' => 0,
				'error'   => '',
			],
			[
				'before' => $before,
				'mine'   => $this->data['mine'],
				'undone' => (bool) $this->data['back'],
				'count'  => count( $this->data['want'] ),
			],
			array_map(
				static function ( string $text ): array {
					return [
						'level' => 'warn',
						'text'  => $text,
					];
				},
				$issues
			)
		);
	}
}
