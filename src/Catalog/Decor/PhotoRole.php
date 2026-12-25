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

	/** Tăng lên khi AI được hỏi thêm điều mới: ảnh đã xem theo câu hỏi cũ được xem lại một lần. 2 = có khung ôm trọn món hàng. */
	const ASKED = 2;

	/**
	 * @return array{role:string,spot:array{0:float,1:float,2:float}|null,box:array{0:float,1:float,2:float,3:float}|null,by:string,asked:int}|null
	 *         null = nobody has said. Another file under the same id is another photo.
	 */
	public static function saved( int $photo ): ?array {
		$saved = get_post_meta( $photo, self::META, true );
		if ( ! is_array( $saved ) || ! isset( self::LABELS[ $saved['role'] ?? '' ] ) || ( $saved['of'] ?? '' ) !== self::name( $photo ) ) {
			return null;
		}
		return [
			'role'  => $saved['role'],
			'spot'  => self::spot( $saved['spot'] ?? null ),
			'box'   => self::box( $saved['box'] ?? null ),
			'by'    => (string) ( $saved['by'] ?? self::ME ),
			'asked' => (int) ( $saved['asked'] ?? 0 ),
		];
	}

	/** Should the AI look at this photo, for the first time or because it was not asked everything then? */
	public static function unread( int $photo ): bool {
		$saved = self::saved( $photo );
		return ! $saved || $saved['asked'] < self::ASKED;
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
	 * @param mixed $value Left, top, right and bottom of what a picture from nearby has to show, 0 to 1 of the photo.
	 * @return array{0:float,1:float,2:float,3:float}|null
	 */
	public static function box( $value ): ?array {
		$value = is_array( $value ) ? array_values( $value ) : [];
		foreach ( [ 0, 1, 2, 3 ] as $i ) {
			if ( ! is_numeric( $value[ $i ] ?? null ) ) {
				return null;
			}
			$value[ $i ] = round( max( 0.0, min( 1.0, (float) $value[ $i ] ) ), 3 );
		}
		return $value[2] - $value[0] >= 0.02 && $value[3] - $value[1] >= 0.02 ? [ $value[0], $value[1], $value[2], $value[3] ] : null;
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
		self::save( $photo, $role, $saved['spot'] ?? null, $saved['box'] ?? null, self::ME, $saved['asked'] ?? 0 );
	}

	/**
	 * What the AI saw.
	 *
	 * @param array{0:float,1:float,2:float}|null           $spot Middle of the stone and its width.
	 * @param array{0:float,1:float,2:float,3:float}|null $box  box().
	 */
	public static function learn( int $photo, string $role, ?array $spot, ?array $box = null ): void {
		$saved = self::saved( $photo );
		$mine  = $saved && self::ME === $saved['by'];
		if ( isset( self::LABELS[ $role ] ) ) {
			self::save( $photo, $mine ? $saved['role'] : $role, $spot, $box, $mine ? self::ME : self::AI, self::ASKED );
		}
	}

	/** The AI left this photo out of its answer: what was known stays, and it is not asked about it again and again. */
	public static function passed_over( int $photo ): void {
		$saved = self::saved( $photo );
		self::save( $photo, $saved['role'] ?? self::OTHER, $saved['spot'] ?? null, $saved['box'] ?? null, $saved['by'] ?? self::AI, self::ASKED );
	}

	/**
	 * @param array{0:float,1:float,2:float}|null           $spot Middle of the stone and its width.
	 * @param array{0:float,1:float,2:float,3:float}|null $box  box().
	 */
	private static function save( int $photo, string $role, ?array $spot, ?array $box, string $by, int $asked ): void {
		update_post_meta(
			$photo,
			self::META,
			wp_slash(
				[
					'of'    => self::name( $photo ),
					'role'  => $role,
					'spot'  => $spot,
					'box'   => $box,
					'by'    => $by,
					'asked' => $asked,
				]
			)
		);
	}
}
