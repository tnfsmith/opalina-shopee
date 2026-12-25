<?php
/**
 * What a photo of the media library shows: the product alone, worn, with other pieces, in its box, a certificate. Set by
 * the owner or by the AI that looked at it; what the owner set is never changed by the AI.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

defined( 'ABSPATH' ) || exit;

final class PhotoRole {

	const META = '_opl_shopee_role';

	const ITEM  = 'item';
	const WORN  = 'worn';
	const SET   = 'set';
	const BOX   = 'box';
	const CERT  = 'cert';
	const OTHER = 'other';

	const LABELS = [
		self::ITEM  => 'Riêng món hàng',
		self::WORN  => 'Người thật đang đeo',
		self::SET   => 'Phối cùng món khác',
		self::BOX   => 'Trong hộp, gói quà',
		self::CERT  => 'Giấy kiểm định',
		self::OTHER => 'Ảnh khác',
	];

	const ME = 'me';
	const AI = 'ai';

	/**
	 * @return array{role:string,spot:array{0:float,1:float,2:float}|null,by:string}|null null = nobody has said. Another file
	 *         under the same id is another photo.
	 */
	public static function saved( int $photo ): ?array {
		$saved = get_post_meta( $photo, self::META, true );
		if ( ! is_array( $saved ) || ! isset( self::LABELS[ $saved['role'] ?? '' ] ) || ( $saved['of'] ?? '' ) !== self::name( $photo ) ) {
			return null;
		}
		return [
			'role' => $saved['role'],
			'spot' => self::spot( $saved['spot'] ?? null ),
			'by'   => (string) ( $saved['by'] ?? self::ME ),
		];
	}

	private static function name( int $photo ): string {
		return wp_basename( (string) get_attached_file( $photo ) );
	}

	/**
	 * @param mixed $value Middle of the stone and its width, 0 to 1 of the photo.
	 * @return array{0:float,1:float,2:float}|null
	 */
	public static function spot( $value ): ?array {
		$value = is_array( $value ) ? array_values( $value ) : [];
		foreach ( [ 0, 1, 2 ] as $i ) {
			if ( ! is_numeric( $value[ $i ] ?? null ) || $value[ $i ] < 0 || $value[ $i ] > 1 ) {
				return null;
			}
		}
		return $value[2] > 0 ? [ round( (float) $value[0], 3 ), round( (float) $value[1], 3 ), round( (float) $value[2], 3 ) ] : null;
	}

	/**
	 * The role to work with.
	 *
	 * @param bool $cut This photo has a cut-out.
	 */
	public static function of( int $photo, bool $cut ): string {
		$saved = self::saved( $photo );
		if ( $saved ) {
			return $saved['role'];
		}
		return $cut ? self::ITEM : ( CutStore::keeps( $photo ) ? self::WORN : self::OTHER ); // Ảnh giữ nguyên nền gần như luôn là ảnh người đeo.
	}

	/** The owner says what it is; '' = the owner says nothing, so what the AI saw counts. The place of the stone stays known. */
	public static function set( int $photo, string $role ): void {
		$saved = self::saved( $photo );
		if ( ! isset( self::LABELS[ $role ] ) ) {
			if ( $saved && self::ME === $saved['by'] ) {
				delete_post_meta( $photo, self::META );
			}
			return;
		}
		self::save( $photo, $role, $saved['spot'] ?? null, self::ME );
	}

	/**
	 * What the AI saw.
	 *
	 * @param array{0:float,1:float,2:float}|null $spot Middle of the stone and its width.
	 */
	public static function learn( int $photo, string $role, ?array $spot ): void {
		$saved = self::saved( $photo );
		$mine  = $saved && self::ME === $saved['by'];
		if ( isset( self::LABELS[ $role ] ) ) {
			self::save( $photo, $mine ? $saved['role'] : $role, $spot, $mine ? self::ME : self::AI );
		}
	}

	/**
	 * @param array{0:float,1:float,2:float}|null $spot Middle of the stone and its width.
	 */
	private static function save( int $photo, string $role, ?array $spot, string $by ): void {
		update_post_meta(
			$photo,
			self::META,
			wp_slash(
				[
					'of'   => self::name( $photo ),
					'role' => $role,
					'spot' => $spot,
					'by'   => $by,
				]
			)
		);
	}
}
