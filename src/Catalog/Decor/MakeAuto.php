<?php
/**
 * A product the Telegram bot has just saved as a draft is taken up by itself: the AI reads its photos and then waits for the
 * owner to check how the piece is built. Nothing is drawn before that, and nothing on the website changes.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Admin\MakeActions;
use Opalina\ShopeeSync\Ai\PhotoReader;
use Opalina\ShopeeSync\Catalog\WooCatalog;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class MakeAuto {

	/** Dấu của bot Telegram trên sản phẩm nó tạo. */
	const BOT = '_opalina_studio';

	/** Đã tự nhận một lần: người dùng bỏ thì không nhận lại. */
	const DONE = '_opl_shopee_make_auto';

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_action( 'woocommerce_rest_insert_product_object', [ $this, 'saved' ], 20 );
		add_action(
			'before_delete_post',
			static function ( $id ): void {
				if ( MakeStore::of( (int) $id ) ) {
					MakeStore::drop( (int) $id ); // Xóa hẳn sản phẩm thì ảnh đang chờ cũng đi theo.
				}
			}
		);
	}

	/**
	 * @param mixed $product WC_Product, just saved.
	 */
	public function saved( $product ): void {
		if ( ! $product instanceof \WC_Product || 'draft' !== $product->get_status() || '' === (string) get_post_meta( $product->get_id(), self::BOT, true ) ) {
			return;
		}
		$id     = $product->get_id();
		$photos = WooCatalog::images( $product );
		if ( ! $photos || get_post_meta( $id, self::DONE, true ) || MakeStore::of( $id ) || '' === ReadySet::lacks( ReadySet::all()[ $id ] ?? [] ) ) {
			return;
		}
		$name    = $product->get_name();
		$type    = MakePlan::type( $name );
		$code    = MakePlan::stone( $name );
		$ai      = $this->plugin->ai();
		$model   = $ai->image_model();
		$quality = $ai->image_quality();
		$models  = MakeStore::models();
		$near    = MakeStore::near( $models, $name );
		$like    = (int) ( $near['twins'][0] ?? $near['peers'][0] ?? 0 );
		if ( ! $like || MakePlan::OTHER === $code || ! MakeStore::shared( $models, $type, $code, $name ) || ! MakeStore::trusts( $model, $quality ) || ! PhotoReader::ready( $ai ) || '' !== MakeActions::problem( $this->plugin ) ) {
			return; // Còn thiếu gì thì trang AI dựng bộ ảnh nói rõ, người dùng tự bắt đầu.
		}
		$saved = Build::saved( $id, $type, $code );
		update_post_meta( $id, self::DONE, time() );
		MakeStore::start(
			$id,
			[
				'trial'   => false,
				'like'    => $like,
				'type'    => $type,
				'same'    => false,
				'code'    => $code,
				'stone'   => '',
				'build'   => $saved['note'],
				'parts'   => $saved['parts'],
				'photos'  => [],
				'all'     => $photos,
				'model'   => $model,
				'quality' => $quality,
				'asked'   => [],
			]
		);
		$this->plugin->scheduler()->run_soon( Scheduler::H_MAKE );
		$this->plugin->logger()->info( 'catalog', 'Bot vừa lưu nháp #' . $id . ': AI đọc ảnh chụp, rồi chờ người kiểm cấu tạo trước khi vẽ.' );
	}
}
