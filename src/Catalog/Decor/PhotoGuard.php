<?php
/**
 * Keeps the pictures of the website to the standard when another program writes products through the WooCommerce API: the
 * Telegram bot, content.opalina.vn. An approved set cannot be replaced from there, and a new product does not go public
 * before it shows its set. People who work in WordPress itself are not held up.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Catalog\WooCatalog;
use Opalina\ShopeeSync\Plugin;

defined( 'ABSPATH' ) || exit;

final class PhotoGuard {

	/** Tên trường bot đọc được trong câu trả lời của API sản phẩm. */
	const FIELD = 'opalina_anh';

	const KEPT    = 'Sản phẩm này đang dùng Bộ 9 Ảnh đã duyệt nên website giữ nguyên ảnh, không nhận ảnh gốc hay ảnh trang trí khác. Muốn đổi ảnh thì tải bộ mới ở Shopee Sync → Ghép 2 sàn → tab Trang trí → Bộ ảnh đã duyệt.';
	const WAITING = 'Sản phẩm mới phải có đủ Bộ 9 Ảnh đã duyệt trước khi công khai. Tải bộ ảnh ở Shopee Sync → Ghép 2 sàn → tab Trang trí → Bộ ảnh đã duyệt, bấm đổi ảnh, rồi đăng lại.';

	/** Trạng thái khách nhìn thấy, ngay hoặc khi tới giờ. */
	const OPEN = [ 'publish', 'future' ];

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_filter( 'woocommerce_rest_pre_insert_product_object', [ $this, 'before_save' ], 20, 2 );
		add_filter( 'woocommerce_rest_prepare_product_object', [ $this, 'tell' ], 20, 2 );
	}

	/**
	 * @param mixed $product WC_Product as it would be saved, or WP_Error.
	 * @param mixed $request WP_REST_Request.
	 * @return mixed The product, or WP_Error.
	 */
	public function before_save( $product, $request ) {
		if ( ! $product instanceof \WC_Product || ! $request instanceof \WP_REST_Request || ! ( new DecorConfig() )->strict() ) {
			return $product;
		}
		$id    = $product->get_id();
		$old   = $product->get_data(); // Những gì đang lưu, chưa tính thay đổi của yêu cầu này.
		$had   = $id ? WooCatalog::pictures( $old['image_id'] ?? 0, $old['gallery_image_ids'] ?? [] ) : [];
		$now   = WooCatalog::images( $product );
		$shown = $id && ReadySet::shown( $id, $had );
		if ( $shown && $now !== $had && ! ReadySet::shown( $id, $now ) ) {
			if ( ! isset( $request['name'] ) ) {
				return $this->refuse( 'opalina_anh_da_duyet', self::KEPT, $id );
			}
			// Lưu lại cả sản phẩm: nhận phần chữ và giá, giữ ảnh đã duyệt.
			$product->set_image_id( $had[0] );
			$product->set_gallery_image_ids( array_slice( $had, 1 ) );
			$this->plugin->logger()->info( 'catalog', 'Giữ Bộ 9 Ảnh đã duyệt của Woo #' . $id . ' khi phần mềm khác lưu sản phẩm.' );
			$now = $had;
		}
		$shown = $id && ReadySet::shown( $id, $now );
		if ( in_array( $product->get_status( 'edit' ), self::OPEN, true ) && ! ( $id && in_array( $old['status'] ?? '', self::OPEN, true ) ) && ! $shown ) {
			return $this->refuse( 'opalina_anh_chua_duyet', self::WAITING, $id );
		}
		if ( $shown && ReadyWords::wrong( $product->get_description( 'edit' ) ) ) {
			$name = $product->get_name( 'edit' );
			$product->set_description( ReadyWords::woo( $product->get_description( 'edit' ), $name, DecorPlan::line( $name, $product->get_description( 'edit' ) ) ) );
		}
		return $product;
	}

	private function refuse( string $code, string $why, int $id ): \WP_Error {
		$this->plugin->logger()->warning( 'catalog', ( 'opalina_anh_da_duyet' === $code ? 'Không cho thay Bộ 9 Ảnh đã duyệt' : 'Chưa cho công khai vì chưa có Bộ 9 Ảnh đã duyệt' ) . ( $id ? ': Woo #' . $id : '' ) . '.' );
		return new \WP_Error( $code, $why, [ 'status' => 409 ] );
	}

	/**
	 * Lets the other program know before it tries.
	 *
	 * @param mixed $response WP_REST_Response.
	 * @param mixed $product  WC_Product.
	 * @return mixed
	 */
	public function tell( $response, $product ) {
		if ( $response instanceof \WP_REST_Response && $product instanceof \WC_Product ) {
			$data = $response->get_data();
			if ( is_array( $data ) ) {
				$data[ self::FIELD ] = [
					'khoa'     => ( new DecorConfig() )->strict(),
					'da_duyet' => ReadySet::shown( $product->get_id(), WooCatalog::images( $product ) ),
				];
				$response->set_data( $data );
			}
		}
		return $response;
	}
}
