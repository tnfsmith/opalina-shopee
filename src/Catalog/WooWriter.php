<?php
/**
 * Creates the Woo product of a checked draft: always as a WooCommerce draft, so the owner reads it before customers do.
 * Works in steps that are saved one by one; a run that is cut off continues where it stopped.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;

defined( 'ABSPATH' ) || exit;

final class WooWriter {

	/** Đánh dấu sản phẩm đang tạo dở của bản nháp này, xóa khi xong. */
	const CREATING_META = '_opl_shopee_creating';

	/** Chỉ tải ảnh từ máy chủ ảnh của Shopee. */
	const IMAGE_HOSTS = [ 'shopee.vn', 'shopee.sg', 'shopee.com', 'susercontent.com', 'shopeemobile.com' ];

	const IMAGE_TYPES = [
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/webp' => 'webp',
	];

	/** @var Context */
	private $ctx;

	/** @var DraftRepository */
	private $drafts;

	public function __construct( Context $ctx, DraftRepository $drafts ) {
		$this->ctx    = $ctx;
		$this->drafts = $drafts;
	}

	/**
	 * @param array<string,mixed> $draft DraftRepository row.
	 * @return bool true when the product is complete.
	 * @throws SyncException When it cannot be created.
	 */
	public function run( array $draft, int $deadline ): bool {
		$data     = $draft['data'];
		$add      = WooDraft::ADD_VARIATIONS === $data['mode'];
		$progress = ( $data['progress'] ?? [] ) + [
			'product_id' => 0,
			'images'     => [],
		];
		if ( ! $progress['product_id'] ) {
			$progress['product_id'] = $add ? (int) $data['product_id'] : $this->create( $draft );
			$data['progress']       = $progress;
			$this->drafts->save( (int) $draft['id'], [ 'target_id' => $progress['product_id'] ], $data );
		}
		$product = wc_get_product( $progress['product_id'] );
		if ( ! $product instanceof \WC_Product || 'trash' === $product->get_status() ) {
			throw new SyncException( 'Sản phẩm Woo #' . $progress['product_id'] . ' đã bị xóa. Hãy xóa bản nháp này rồi soạn lại.' );
		}
		$urls = $add ? [] : $data['images'];
		$urls = array_values( array_unique( Text::filled( array_merge( $urls, array_column( $data['units'], 'image' ) ) ) ) );
		$alt  = self::alt( $add ? $product->get_name() : $data['name'] );
		foreach ( $urls as $i => $url ) {
			if ( isset( $progress['images'][ $url ] ) ) {
				continue;
			}
			$number                     = $i + 1 + ( $add ? count( $product->get_gallery_image_ids() ) + 1 : 0 );
			$file                       = sanitize_file_name( ( $add ? $product->get_sku() : $data['sku'] ) . ( $number > 1 ? '-' . $number : '' ) );
			$progress['images'][ $url ] = self::sideload( $url, $product->get_id(), '' !== trim( $file, '-' ) ? $file : 'opalina-' . $number, $alt );
			$data['progress']           = $progress;
			$this->drafts->save( (int) $draft['id'], [], $data );
			if ( time() >= $deadline ) {
				return false;
			}
		}
		try {
			$product = $add ? $this->extend( $product, $data ) : $this->fill( $product, $data, $progress['images'] );
			$units   = $this->units( $product, $data, $progress['images'] );
		} catch ( \WC_Data_Exception $e ) {
			throw new SyncException( 'WooCommerce từ chối: ' . $e->getMessage(), false, $e );
		}
		$this->finish( $draft, $product, $units );
		return true;
	}

	/**
	 * @param array<string,mixed> $draft Draft.
	 * @return int Product id.
	 * @throws SyncException When a SKU is already used.
	 */
	private function create( array $draft ): int {
		// Lượt trước tạo xong sản phẩm nhưng bị ngắt trước khi kịp ghi lại: dùng tiếp, không tạo thêm.
		$found = get_posts(
			[
				'post_type'   => 'product',
				'post_status' => 'any',
				'meta_key'    => self::CREATING_META,
				'meta_value'  => (string) $draft['id'],
				'fields'      => 'ids',
				'numberposts' => 1,
			]
		);
		if ( $found ) {
			return (int) $found[0];
		}
		$data = $draft['data'];
		foreach ( Text::filled( array_merge( [ $data['sku'] ], array_column( $data['units'], 'sku' ) ) ) as $sku ) {
			$used = wc_get_product_id_by_sku( $sku );
			if ( $used ) {
				throw new SyncException( 'SKU ' . $sku . ' đã có ở sản phẩm Woo #' . $used . '. Nếu là cùng một sản phẩm, hãy dùng "Ghép với sản phẩm có sẵn" thay vì tạo mới.' );
			}
		}
		$product = $data['tiers'] ? new \WC_Product_Variable() : new \WC_Product_Simple();
		$product->set_name( $data['name'] );
		$product->set_status( 'draft' );
		$product->update_meta_data( self::CREATING_META, (string) $draft['id'] );
		$product->update_meta_data( WooCatalog::LINK_META, (string) $draft['source_id'] );
		$author = static function ( array $post ) use ( $draft ): array {
			$post['post_author'] = (int) $draft['user_id'];
			return $post;
		};
		add_filter( 'woocommerce_new_product_data', $author );
		try {
			$id = $product->save();
		} finally {
			remove_filter( 'woocommerce_new_product_data', $author );
		}
		if ( ! $id ) {
			throw new SyncException( 'WooCommerce không tạo được sản phẩm.', true );
		}
		return (int) $id;
	}

	/**
	 * @param array<string,mixed> $data   Draft data.
	 * @param array<string,int>   $images URL => attachment id.
	 */
	private function fill( \WC_Product $product, array $data, array $images ): \WC_Product {
		$product->set_name( $data['name'] );
		$product->set_sku( $data['sku'] );
		$product->set_short_description( wp_kses_post( wpautop( $data['short'] ) ) );
		$product->set_description( wp_kses_post( $data['description'] . WooStandard::closing( $data['description'], $data['categories'], $data['tags'] ) ) );
		$product->set_category_ids( array_map( 'intval', $data['categories'] ) );
		$product->set_tag_ids( self::tag_ids( $data['tags'] ) );
		$ids = [];
		foreach ( $data['images'] as $url ) {
			$ids[] = (int) ( $images[ $url ] ?? 0 );
		}
		$ids = array_values( array_filter( $ids ) );
		$product->set_image_id( (int) array_shift( $ids ) );
		$product->set_gallery_image_ids( $ids );

		$attributes = [];
		foreach ( $data['attributes'] as $taxonomy => $row ) {
			if ( $row['term'] && taxonomy_exists( $taxonomy ) ) {
				$attributes[] = self::attribute( wc_attribute_taxonomy_id_by_name( $taxonomy ), (string) $taxonomy, [ (int) $row['term'] ], false, count( $attributes ) );
			}
		}
		foreach ( $data['tiers'] as $tier ) {
			$attributes[] = self::attribute( 0, $tier['name'], $tier['options'], true, count( $attributes ) );
		}
		$product->set_attributes( $attributes );
		$product->save();
		if ( $data['brands'] && taxonomy_exists( 'product_brand' ) ) {
			wp_set_object_terms( $product->get_id(), array_map( 'intval', $data['brands'] ), 'product_brand' );
		}
		foreach ( WooStandard::SEO as $field => $meta ) {
			if ( '' !== (string) ( $data['seo'][ $field ] ?? '' ) ) {
				update_post_meta( $product->get_id(), $meta, $data['seo'][ $field ] );
			}
		}
		return $product;
	}

	/**
	 * @param array<int,int|string> $options Term ids or texts.
	 */
	private static function attribute( int $id, string $name, array $options, bool $variation, int $position ): \WC_Product_Attribute {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_id( $id );
		$attribute->set_name( $name );
		$attribute->set_options( $options );
		$attribute->set_position( $position );
		$attribute->set_visible( true );
		$attribute->set_variation( $variation );
		return $attribute;
	}

	/**
	 * Why missing variations cannot be added to a product ('' when they can).
	 *
	 * @param array<string,mixed> $data Draft data.
	 */
	public static function cannot_extend( \WC_Product $product, array $data ): string {
		$varying = 0;
		foreach ( $product->get_attributes() as $attribute ) {
			$varying += $attribute instanceof \WC_Product_Attribute && $attribute->get_variation() ? 1 : 0;
		}
		return $product->is_type( 'variable' ) && 1 === $varying && 1 === count( $data['tiers'] ) ? '' : 'Chỉ thêm được phân loại khi sản phẩm Woo có biến thể và hai bên cùng có đúng một nhóm phân loại. Hãy thêm tay trong trang sửa sản phẩm.';
	}

	/**
	 * Existing product: its variation attribute learns the options it does not have yet.
	 *
	 * @param array<string,mixed> $data Draft data.
	 * @throws SyncException When the product has no variation attribute of the same shape.
	 */
	private function extend( \WC_Product $product, array $data ): \WC_Product {
		$attributes = [];
		foreach ( $product->get_attributes() as $key => $attribute ) {
			$attributes[ $key ] = $attribute instanceof \WC_Product_Attribute ? clone $attribute : $attribute;
		}
		$problem = self::cannot_extend( $product, $data );
		if ( '' !== $problem ) {
			throw new SyncException( $problem );
		}
		foreach ( $attributes as $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute || ! $attribute->get_variation() ) {
				continue;
			}
			$options = $attribute->get_options();
			foreach ( $data['units'] as $unit ) {
				$name = $unit['options'][0];
				if ( $attribute->is_taxonomy() ) {
					$term = term_exists( $name, $attribute->get_name() );
					$term = $term ? $term : wp_insert_term( $name, $attribute->get_name() );
					if ( is_wp_error( $term ) ) {
						throw new SyncException( 'Không thêm được "' . $name . '": ' . $term->get_error_message() );
					}
					$name = (int) ( is_array( $term ) ? $term['term_id'] : $term );
				}
				if ( ! in_array( $name, $options, true ) ) {
					$options[] = $name;
				}
			}
			$attribute->set_options( $options );
		}
		$product->set_attributes( $attributes );
		$product->save();
		return $product;
	}

	/**
	 * Price and SKU of every unit; variations that exist already are kept.
	 *
	 * @param array<string,mixed> $data   Draft data.
	 * @param array<string,int>   $images URL => attachment id.
	 * @return array<int,int> model_id => Woo product or variation id.
	 */
	private function units( \WC_Product $product, array $data, array $images ): array {
		$out = [];
		foreach ( $data['units'] as $unit ) {
			if ( ! $data['tiers'] ) {
				self::price( $product, $unit );
				$product->save();
				$out[ $unit['id'] ] = $product->get_id();
				continue;
			}
			$child = wc_get_product_id_by_sku( $unit['sku'] );
			if ( $child && (int) wp_get_post_parent_id( $child ) === $product->get_id() ) {
				$out[ $unit['id'] ] = $child;
				continue;
			}
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $product->get_id() );
			$variation->set_attributes( self::chosen( $product, $unit['options'] ) );
			$variation->set_sku( $unit['sku'] );
			$variation->set_status( 'publish' );
			$variation->set_image_id( (int) ( $images[ $unit['image'] ] ?? 0 ) );
			self::price( $variation, $unit );
			$out[ $unit['id'] ] = (int) $variation->save();
		}
		return $out;
	}

	/**
	 * @param string[] $options Option of each variation attribute, in order.
	 * @return array<string,string>
	 */
	private static function chosen( \WC_Product $product, array $options ): array {
		$out = [];
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute || ! $attribute->get_variation() ) {
				continue;
			}
			$value = (string) array_shift( $options );
			if ( $attribute->is_taxonomy() ) {
				$term  = get_term_by( 'name', $value, $attribute->get_name() );
				$value = $term instanceof \WP_Term ? $term->slug : sanitize_title( $value );
			}
			$out[ sanitize_title( $attribute->get_name() ) ] = $value;
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $unit Unit.
	 */
	private static function price( \WC_Product $product, array $unit ): void {
		$product->set_regular_price( (string) (int) $unit['regular'] );
		$product->set_sale_price( $unit['sale'] ? (string) (int) $unit['sale'] : '' );
		$product->set_manage_stock( true );
	}

	/**
	 * SKUs and stock last: the stock is what Shopee has at this moment, not when the draft was written.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param array<int,int>      $units model_id => Woo id.
	 */
	private function finish( array $draft, \WC_Product $product, array $units ): void {
		$data    = $draft['data'];
		$item_id = (int) $draft['source_id'];
		$merge   = new SkuMerge( $this->ctx );
		if ( ! empty( $data['write_skus'] ) ) {
			$merge->to_shopee( $item_id, array_column( $data['units'], 'sku', 'id' ) );
		}
		$since = time();
		$live  = $merge->live( $item_id );
		foreach ( $units as $model_id => $woo_id ) {
			$unit = wc_get_product( $woo_id );
			if ( $unit instanceof \WC_Product ) {
				$unit->set_stock_quantity( (int) ( $live[ $model_id ]['stock'] ?? 0 ) );
				$unit->save();
			}
		}
		if ( ! empty( $data['link_stock'] ) ) {
			$merge->link_stock( $item_id, array_keys( $units ), $since );
		}
		if ( $product->is_type( 'variable' ) ) {
			\WC_Product_Variable::sync( $product->get_id() );
		}
		delete_post_meta( $product->get_id(), self::CREATING_META );
		wc_delete_product_transients( $product->get_id() );
		unset( $data['progress'] );
		$this->drafts->save(
			(int) $draft['id'],
			[
				'state'     => DraftRepository::DONE,
				'task'      => '',
				'error'     => '',
				'target_id' => $product->get_id(),
			],
			$data,
			[]
		);
		$this->ctx->log->info( 'catalog', WooDraft::ADD_VARIATIONS === $data['mode'] ? 'Đã thêm ' . count( $units ) . ' phân loại từ Shopee ' . $item_id . ' vào Woo #' . $product->get_id() . '.' : 'Đã tạo sản phẩm Woo #' . $product->get_id() . ' (bản nháp) từ sản phẩm Shopee ' . $item_id . '.' );
	}

	/**
	 * @param string[] $names Tag names.
	 * @return int[]
	 */
	private static function tag_ids( array $names ): array {
		$out = [];
		foreach ( $names as $name ) {
			$term = term_exists( $name, 'product_tag' );
			$term = $term ? $term : wp_insert_term( $name, 'product_tag' );
			if ( is_array( $term ) ) {
				$out[] = (int) $term['term_id'];
			}
		}
		return $out;
	}

	/** "Mặt Dây Cỏ Bốn Lá Amethyst 6 Li – Bạc S925 Xi Bạch Kim" → first part + the shop's name. */
	private static function alt( string $name ): string {
		$parts = (array) preg_split( '/\s+[–|-]\s+/u', $name );
		$alt   = Text::clip( (string) reset( $parts ), 100 );
		return false === mb_stripos( $alt, 'opalina' ) ? $alt . ' Opalina' : $alt;
	}

	public static function is_shopee_image( string $url ): bool {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return false;
		}
		foreach ( self::IMAGE_HOSTS as $allowed ) {
			if ( $host === $allowed || substr( $host, -strlen( $allowed ) - 1 ) === '.' . $allowed ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Download a picture into the media library.
	 *
	 * @return int Attachment id.
	 * @throws SyncException When it cannot be downloaded or is not a picture.
	 */
	private static function sideload( string $url, int $product_id, string $file, string $alt ): int {
		if ( ! self::is_shopee_image( $url ) ) {
			throw new SyncException( 'Ảnh không nằm trên máy chủ của Shopee: ' . $url );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			throw new SyncException( 'Không tải được ảnh từ Shopee: ' . $tmp->get_error_message(), true );
		}
		$type = self::IMAGE_TYPES[ (string) wp_get_image_mime( $tmp ) ] ?? '';
		$id   = '' === $type ? new \WP_Error( 'type', 'tệp không phải ảnh JPG, PNG hay WebP' ) : media_handle_sideload(
			[
				'name'     => $file . '.' . $type,
				'tmp_name' => $tmp,
			],
			$product_id,
			$alt
		);
		if ( is_wp_error( $id ) ) {
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			throw new SyncException( 'Không lưu được ảnh vào thư viện: ' . $id->get_error_message() );
		}
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		return $id;
	}
}
