<?php
/**
 * Shop profile + authorization expiry watch, and the shop's bundle deal list (daily).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Sync;

use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class ShopInfoJob {

	/** Cảnh báo khi quyền truy cập shop còn dưới 14 ngày. */
	const EXPIRY_WARNING = 14 * DAY_IN_SECONDS;

	/** @var Context */
	private $ctx;

	public function __construct( Context $ctx ) {
		$this->ctx = $ctx;
	}

	public function run(): bool {
		$info = $this->ctx->api->shop_info();
		$this->ctx->shops->save( $info, $this->ctx->shop_id, $this->ctx->env );
		$expire = (int) ( $info['expire_time'] ?? 0 );
		if ( $expire > 0 && $expire - time() < self::EXPIRY_WARNING ) {
			$this->ctx->notifier->alert(
				'auth_expiry',
				'Quyền truy cập shop Shopee ' . $this->ctx->shop_id . ' sẽ hết hạn vào ' . Time::format( $expire, 'd/m/Y' ) . '. Vào Shopee Sync → Cài đặt và bấm "Kết nối lại" để gia hạn.'
			);
		} else {
			$this->ctx->notifier->clear( 'auth_expiry' );
		}
		BundleDeals::refresh( $this->ctx );
		return true;
	}
}
