<?php
/**
 * Creates the Shopee listing of a checked draft: always hidden (UNLIST), so the owner looks at it in Seller Center
 * before buyers can. Works in steps that are saved one by one.
 *
 * The dangerous step is add_item: when the answer gets lost, the product may or may not exist. So the time is saved
 * before sending, and before sending again the shop is searched for a product with this name and SKU.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Stock\WooStock;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;
use Opalina\ShopeeSync\Sync\ProductSync;

defined( 'ABSPATH' ) || exit;

final class ShopeeWriter {

	/** Shopee cần vài giây để ghi xong sản phẩm mới rồi mới nhận phân loại. */
	const SETTLE = 5;

	/** Chờ chừng này giây rồi mới tin rằng lệnh tạo bị đứt mạng không để lại sản phẩm nào. */
	const LOST_AFTER = 90;

	const MAX_IMAGE_BYTES = 5242880;

	const MAX_IMAGE_SIDE = 2000;

	/** @var Context */
	private $ctx;

	/** @var DraftRepository */
	private $drafts;

	/** @var callable fn( int attachment_id ): array{0:string,1:string,2:string} bytes, mime type, file name. */
	private $picture;

	/** @var int */
	private $settle;

	/**
	 * @param callable|null $picture Replaces the media library in tests.
	 */
	public function __construct( Context $ctx, DraftRepository $drafts, ?callable $picture = null, int $settle = self::SETTLE ) {
		$this->ctx     = $ctx;
		$this->drafts  = $drafts;
		$this->picture = $picture ?? [ self::class, 'picture' ];
		$this->settle  = $settle;
	}

	/**
	 * @param array<string,mixed> $draft DraftRepository row.
	 * @return bool true when the listing is complete.
	 * @throws SyncException When it cannot be created.
	 */
	public function run( array $draft, int $deadline ): bool {
		$id       = (int) $draft['id'];
		$data     = $draft['data'];
		$progress = ( $data['progress'] ?? [] ) + [
			'images'    => [],
			'adding_at' => 0,
			'item_id'   => 0,
			'added_at'  => 0,
		];
		$save     = function () use ( $id, &$data, &$progress ): void {
			$data['progress'] = $progress;
			$this->drafts->save( $id, [ 'target_id' => (int) $progress['item_id'] ], $data );
		};

		$pictures = array_values( array_unique( array_filter( array_merge( $data['images'], $data['tiers'] ? array_column( $data['units'], 'image' ) : [] ) ) ) );
		foreach ( $pictures as $picture ) {
			if ( isset( $progress['images'][ $picture ] ) ) {
				continue;
			}
			[ $bytes, $mime, $name ]        = call_user_func( $this->picture, (int) $picture );
			$progress['images'][ $picture ] = $this->ctx->api->upload_image( $bytes, $mime, $name );
			$save();
			if ( time() >= $deadline ) {
				return false;
			}
		}

		if ( ! $progress['item_id'] ) {
			if ( $progress['adding_at'] ) {
				$progress['item_id'] = $this->find_lost( $progress['sent'], (int) $progress['adding_at'] );
				if ( ! $progress['item_id'] && time() < $progress['adding_at'] + self::LOST_AFTER ) {
					throw new SyncException( 'Lệnh tạo sản phẩm trước đó chưa rõ kết quả, đang chờ kiểm tra lại trên Shopee.', true );
				}
			}
			if ( ! $progress['item_id'] ) {
				$data['units']         = self::fresh_stock( $data );
				$progress['adding_at'] = time();
				$progress['sent']      = [ $data['name'], $data['tiers'] ? $data['sku'] : $data['units'][0]['sku'] ];
				$save();
				$progress['item_id'] = $this->add( $data, $progress, $save );
			}
			$progress['added_at'] = time();
			$save();
		}

		$item_id = (int) $progress['item_id'];
		if ( $data['tiers'] && ! $this->has_models( $item_id ) ) {
			$wait = $progress['added_at'] + $this->settle - time();
			if ( $wait > 0 ) {
				sleep( min( $wait, self::SETTLE ) );
			}
			$this->ctx->api->init_tier_variation( $item_id, self::tiers( $data, $progress['images'] ), self::models( $data ) );
		}
		$this->finish( $draft, $data, $item_id );
		return true;
	}

	/**
	 * @param array<string,mixed> $data     Draft data.
	 * @param array<string,mixed> $progress Progress, changed here when Shopee refused.
	 * @param callable            $save     Saves the progress.
	 * @return int item_id.
	 * @throws ApiException When Shopee refused or the answer got lost.
	 */
	private function add( array $data, array &$progress, callable $save ): int {
		$images = [];
		foreach ( $data['images'] as $picture ) {
			$images[] = $progress['images'][ $picture ];
		}
		try {
			return $this->ctx->api->add_item( ShopeeDraft::payload( $data, $images ) );
		} catch ( ApiException $e ) {
			if ( ! $e->is_retryable() || $e->is_rate_limited() ) {
				$progress['adding_at'] = 0; // Shopee trả lời rõ là không tạo: lần sau gửi lại được ngay.
				$save();
			}
			throw $e;
		}
	}

	/**
	 * The stock Woo has now, not when the draft was written.
	 *
	 * @param array<string,mixed> $data Draft data.
	 * @return array<int,array<string,mixed>> Units.
	 */
	private static function fresh_stock( array $data ): array {
		$found = ( new WooStock() )->find( array_column( $data['units'], 'sku' ) );
		foreach ( $data['units'] as &$unit ) {
			$match = $found[ WooStock::key( $unit['sku'] ) ];
			if ( '' === $match['problem'] ) {
				$unit['stock'] = max( 0, $match['qty'] - (int) ( $data['buffer'] ?? 0 ) );
			}
		}
		unset( $unit );
		return $data['units'];
	}

	/**
	 * The product of an add_item whose answer never came.
	 *
	 * @param array{0:string,1:string} $sent Name and SKU that were sent.
	 * @return int item_id, 0 = not there.
	 */
	private function find_lost( array $sent, int $since ): int {
		$page = $this->ctx->api->item_list( 0, [ 'UNLIST', 'NORMAL', 'REVIEWING' ], $since - 120, time(), 50 );
		$ids  = array_column( $page['items'], 'item_id' );
		foreach ( $ids ? $this->ctx->api->item_base_info( $ids ) : [] as $base ) {
			if ( (int) ( $base['create_time'] ?? 0 ) >= $since - 120 && (string) ( $base['item_sku'] ?? '' ) === $sent[1] && trim( (string) ( $base['item_name'] ?? '' ) ) === trim( $sent[0] ) ) {
				return (int) $base['item_id'];
			}
		}
		return 0;
	}

	private function has_models( int $item_id ): bool {
		try {
			return ! empty( $this->ctx->api->model_list( $item_id )['model'] );
		} catch ( ApiException $e ) {
			if ( $e->is_retryable() || $e->is_token_error() ) {
				throw $e;
			}
			return false; // Shopee báo lỗi khi sản phẩm mới chưa có phân loại nào.
		}
	}

	/**
	 * @param array<string,mixed>  $data   Draft data.
	 * @param array<int,string>    $images Attachment id => image_id.
	 * @return array<int,array{name:string,options:array<int,array{name:string,image:string}>}>
	 */
	private static function tiers( array $data, array $images ): array {
		$pictures = [];
		foreach ( $data['units'] as $unit ) {
			$pictures[ $unit['tier_index'][0] ] = $pictures[ $unit['tier_index'][0] ] ?? ( $images[ $unit['image'] ] ?? '' );
		}
		// Một phân loại có ảnh thì Shopee bắt mọi phân loại của nhóm đầu phải có ảnh.
		$all = count( Text::filled( $pictures ) ) === count( $data['tiers'][0]['labels'] );
		$out = [];
		foreach ( $data['tiers'] as $i => $tier ) {
			$options = [];
			foreach ( $tier['labels'] as $at => $label ) {
				$options[] = [
					'name'  => $label,
					'image' => 0 === $i && $all ? $pictures[ $at ] : '',
				];
			}
			$out[] = [
				'name'    => $tier['name'],
				'options' => $options,
			];
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $data Draft data.
	 * @return array<int,array{tier_index:int[],price:int,sku:string,stock:int,location:string}>
	 */
	private static function models( array $data ): array {
		$out = [];
		foreach ( $data['units'] as $unit ) {
			$out[] = [
				'tier_index' => $unit['tier_index'],
				'price'      => (int) $unit['price'],
				'sku'        => $unit['sku'],
				'stock'      => (int) $unit['stock'],
				'location'   => $data['location'],
			];
		}
		return $out;
	}

	/**
	 * Read the listing back, compare its SKUs with the draft, and link both sides.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param array<string,mixed> $data  Draft data.
	 * @throws SyncException When Shopee does not show every variation yet.
	 */
	private function finish( array $draft, array $data, int $item_id ): void {
		( new ProductSync( $this->ctx ) )->process( [ $item_id ] );
		$merge  = new SkuMerge( $this->ctx );
		$live   = $merge->live( $item_id );
		$found  = array_column( $live, 'sku' );
		$wanted = array_column( $data['units'], 'sku' );
		$gone   = array_diff( $wanted, $found );
		if ( $gone && (int) ( $draft['data']['tries'] ?? 0 ) < CatalogJob::MAX_TRIES - 1 ) {
			throw new SyncException( 'Shopee chưa ghi xong phân loại của sản phẩm ' . $item_id . ', sẽ đọc lại sau ít phút.', true );
		}
		$issues = [];
		foreach ( $gone as $sku ) {
			$issues[] = Matcher::issue( Matcher::BAD, 'Shopee chưa có phân loại với SKU ' . $sku . '. Hãy mở sản phẩm trong Kênh Người Bán để kiểm tra.' );
		}
		if ( ! empty( $data['link_stock'] ) ) {
			$merge->link_stock( $item_id, array_keys( array_intersect( array_column( $live, 'sku', 'id' ), $wanted ) ), time() );
		}
		update_post_meta( (int) $draft['source_id'], WooCatalog::LINK_META, (string) $item_id );
		unset( $data['progress'] );
		$data['hidden'] = true;
		$this->drafts->save(
			(int) $draft['id'],
			[
				'state'     => DraftRepository::DONE,
				'task'      => '',
				'error'     => '',
				'target_id' => $item_id,
			],
			$data,
			$issues
		);
		$this->ctx->log->info( 'catalog', 'Đã tạo sản phẩm Shopee ' . $item_id . ' (đang ẩn) từ sản phẩm Woo #' . $draft['source_id'] . '.' );
	}

	/**
	 * A picture of the media library as Shopee accepts it: JPG or PNG, not too big.
	 *
	 * @return array{0:string,1:string,2:string} Bytes, mime type, file name.
	 * @throws SyncException When the file cannot be read.
	 */
	public static function picture( int $attachment_id ): array {
		$path = (string) wp_get_original_image_path( $attachment_id );
		if ( '' === $path || ! is_readable( $path ) ) {
			$path = (string) get_attached_file( $attachment_id );
		}
		if ( '' === $path || ! is_readable( $path ) ) {
			throw new SyncException( 'Không đọc được ảnh #' . $attachment_id . ' trong thư viện.' );
		}
		$mime = (string) wp_get_image_mime( $path );
		$name = pathinfo( $path, PATHINFO_FILENAME );
		if ( in_array( $mime, [ 'image/jpeg', 'image/png' ], true ) && filesize( $path ) <= self::MAX_IMAGE_BYTES ) {
			return [ (string) file_get_contents( $path ), $mime, basename( $path ) ]; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		}
		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			throw new SyncException( 'Máy chủ không đổi được ảnh #' . $attachment_id . ' (' . $mime . ') sang JPG: ' . $editor->get_error_message() );
		}
		$size = $editor->get_size();
		if ( max( (int) ( $size['width'] ?? 0 ), (int) ( $size['height'] ?? 0 ) ) > self::MAX_IMAGE_SIDE ) {
			$editor->resize( self::MAX_IMAGE_SIDE, self::MAX_IMAGE_SIDE );
		}
		$editor->set_quality( 90 );
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$tmp   = wp_tempnam( $name );
		$saved = $editor->save( $tmp . '.jpg', 'image/jpeg' );
		wp_delete_file( $tmp );
		if ( is_wp_error( $saved ) ) {
			throw new SyncException( 'Không đổi được ảnh #' . $attachment_id . ' sang JPG: ' . $saved->get_error_message() );
		}
		$bytes = (string) file_get_contents( $saved['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		wp_delete_file( $saved['path'] );
		return [ $bytes, 'image/jpeg', $name . '.jpg' ];
	}
}
