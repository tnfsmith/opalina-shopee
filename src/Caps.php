<?php
/**
 * Capabilities used by the plugin.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync;

defined( 'ABSPATH' ) || exit;

final class Caps {

	/** Xem báo cáo, danh sách, xuất CSV, REST API. */
	const VIEW_REPORTS = 'opl_shopee_view_reports';

	/** Xem thông tin cá nhân người mua/người nhận. */
	const VIEW_BUYER = 'opl_shopee_view_buyer';

	/** Cấu hình, kết nối, chạy đồng bộ. */
	const MANAGE = 'manage_options';

	const ROLES = [ 'administrator', 'shop_manager' ];

	public static function add_to_roles(): void {
		foreach ( self::ROLES as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				$role->add_cap( self::VIEW_REPORTS );
				$role->add_cap( self::VIEW_BUYER );
			}
		}
	}

	public static function remove_from_roles(): void {
		foreach ( self::ROLES as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				$role->remove_cap( self::VIEW_REPORTS );
				$role->remove_cap( self::VIEW_BUYER );
			}
		}
	}

	/**
	 * Người có manage_options luôn có đủ quyền của plugin (kể cả khi vai trò bị sửa).
	 *
	 * @param array<string,bool> $allcaps Caps.
	 * @return array<string,bool>
	 */
	public static function grant_to_admins( $allcaps ) {
		if ( ! empty( $allcaps[ self::MANAGE ] ) ) {
			$allcaps[ self::VIEW_REPORTS ] = true;
			$allcaps[ self::VIEW_BUYER ]   = true;
		}
		return $allcaps;
	}

	public static function can_view(): bool {
		return current_user_can( self::VIEW_REPORTS );
	}

	public static function can_view_buyer(): bool {
		return current_user_can( self::VIEW_BUYER );
	}

	public static function can_manage(): bool {
		return current_user_can( self::MANAGE );
	}
}
