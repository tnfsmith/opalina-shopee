<?php
/**
 * Buttons of the "Kho ảnh R2" tab of the settings.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Admin\Pages\StoresSettings;
use Opalina\ShopeeSync\Catalog\Decor\Originals;
use Opalina\ShopeeSync\Catalog\Decor\SetJob;
use Opalina\ShopeeSync\Catalog\Decor\StoreFiles;
use Opalina\ShopeeSync\Storage\R2Stores;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class StoreActions extends FormHandler {

	public function register(): void {
		foreach ( [ 'save', 'rule', 'do' ] as $action ) {
			add_action( 'admin_post_opl_shopee_store_' . $action, [ $this, 'do' === $action ? 'act' : $action ] );
		}
	}

	/**
	 * @return array<string,mixed> Unslashed request.
	 */
	private function request( string $action ): array {
		$this->guard( 'opl_shopee_store_' . $action );
		return (array) wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- guard() kiểm tra nonce trước.
	}

	/**
	 * @param array<string,mixed> $from Request.
	 */
	private static function text( array $from, string $key ): string {
		return is_scalar( $from[ $key ] ?? null ) ? sanitize_text_field( (string) $from[ $key ] ) : '';
	}

	private function log( string $what ): void {
		$this->plugin->logger()->warning( 'catalog', 'Người dùng #' . get_current_user_id() . ' ' . $what );
	}

	/** Add a bucket or change one, then try it. */
	public function save(): void {
		$post   = $this->request( 'save' );
		$stores = new R2Stores();
		$was    = sanitize_key( self::text( $post, 'store' ) );
		$new    = ! isset( $stores->all()[ $was ] );
		try {
			$id = $stores->save( $was, self::text( $post, 'url' ), self::text( $post, 'key_id' ), self::text( $post, 'secret' ), self::text( $post, 'name' ) );
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), StoresSettings::url( $new ? 'opl-kho-moi' : 'opl-kho-' . $was ) );
		}
		try {
			$stores->check( $id );
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), StoresSettings::url( 'opl-kho-' . $id ) );
		}
		$name = $stores->name( $id );
		$this->plugin->logger()->info( 'catalog', 'Đã nối với kho Cloudflare R2 "' . $name . '".' );
		$this->back_to( 'success', 'Đã nối với kho ' . $name . ': ghi và đọc đều được.' . ( $new && count( $stores->all() ) > 1 ? ' Xem lại mục Cách cất ảnh mới để chọn kho nào nhận ảnh.' : '' ), StoresSettings::url() );
	}

	/** How new files are spread. */
	public function rule(): void {
		$post   = $this->request( 'rule' );
		$stores = new R2Stores();
		$rules  = [];
		foreach ( is_array( $post['stores'] ?? null ) ? $post['stores'] : [] as $id => $rule ) {
			$rule                                  = is_array( $rule ) ? $rule : [];
			$rules[ sanitize_key( (string) $id ) ] = [
				'from' => self::text( $rule, 'from' ),
				'full' => (int) self::text( $rule, 'full' ),
				'off'  => '1' !== self::text( $rule, 'on' ),
			];
		}
		$copies = '1' === self::text( $post, 'originals' );
		$before = $stores->originals();
		try {
			$stores->rule( self::text( $post, 'mode' ), $rules, $copies );
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), StoresSettings::url( 'opl-chia' ) );
		}
		if ( $copies && ! $before ) {
			Originals::restart();
			$this->plugin->scheduler()->run_soon( Scheduler::H_SETS );
		}
		$this->log( 'đổi cách cất ảnh vào kho R2: ' . mb_strtolower( R2Stores::MODES[ $stores->mode() ][0] ) . '.' );
		$this->back_to( 'success', 'Đã lưu cách cất ảnh mới. Ảnh đã cất vẫn nằm yên ở kho cũ.' . ( $copies && ! $before ? ' Đang cất bản gốc ở nền.' : '' ), StoresSettings::url() );
	}

	/** One thing with one bucket: try it, look through it, put it first, move its files, remove it. */
	public function act(): void {
		$post   = $this->request( 'do' );
		$stores = new R2Stores();
		$id     = sanitize_key( self::text( $post, 'store' ) );
		$go     = self::text( $post, 'go' );
		$back   = StoresSettings::url();
		$name   = $stores->name( $id );
		if ( ! isset( $stores->all()[ $id ] ) ) {
			$this->back_to( 'error', 'Không còn kho này trong danh sách.', $back );
		}
		$tone = 'success';
		try {
			switch ( $go ) {
				case 'check':
					$stores->check( $id );
					$said = 'Đã nối với kho ' . $name . ': ghi và đọc đều được.';
					break;
				case 'audit':
					$audit = StoreFiles::check( $stores, $id );
					if ( $audit['again'] ) {
						SetJob::restart();
						Originals::restart();
						$this->plugin->scheduler()->run_soon( Scheduler::H_SETS );
					}
					$tone = $audit['photos'] || $audit['ready'] ? 'warning' : 'success';
					$said = 'Kiểm kê kho ' . $name . ': ' . StoreFiles::said( $audit );
					break;
				case 'lead':
					$stores->lead( $id );
					$this->log( 'đặt kho R2 "' . $name . '" làm kho chính.' );
					$said = $name . ' là kho chính.';
					break;
				case 'move':
					$to = sanitize_key( self::text( $post, 'to' ) );
					StoreFiles::start( $stores, $id, $to );
					$this->plugin->scheduler()->run_soon( Scheduler::H_SETS );
					$this->log( 'chuyển ảnh từ kho R2 "' . $name . '" sang "' . $stores->name( $to ) . '".' );
					$said = 'Đang chép ảnh sang ' . $stores->name( $to ) . ' ở nền. Có thể đóng trang.';
					break;
				case 'forget':
					if ( StoreFiles::records( $id ) && '1' !== self::text( $post, 'sure' ) ) {
						throw new SyncException( 'Chưa bỏ kho ' . $name . ': kho đang chứa ảnh. Chuyển ảnh sang kho khác trước, hoặc đánh dấu ô xác nhận.' );
					}
					$stores->forget( $id );
					StoreFiles::recount();
					SetJob::restart( $stores->ready() ? null : [] );
					$this->log( 'bỏ kho R2 "' . $name . '" khỏi website.' );
					$said = 'Đã xóa khóa của kho ' . $name . ' khỏi website. Tệp trong kho vẫn còn nguyên trên Cloudflare; thêm lại đúng kho đó thì ảnh dùng tiếp được.';
					break;
				default:
					throw new SyncException( 'Thao tác không hợp lệ.' );
			}
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), StoresSettings::url( 'opl-kho-' . $id ) );
		}
		$this->back_to( $tone, $said, $back );
	}
}
