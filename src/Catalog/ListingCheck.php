<?php
/**
 * What Shopee itself thinks of the shop's listings: its quality level with the things still missing, and the listings it
 * banned or shows less. Read when the owner asks; the last answer is kept.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Api\ShopApi;
use Opalina\ShopeeSync\Mapper\Field;

defined( 'ABSPATH' ) || exit;

final class ListingCheck {

	const OPTION = 'opl_shopee_listing_check';

	/** get_item_content_diagnosis_result nhận tối đa 48 sản phẩm một lần. */
	const BATCH = 48;

	const LEVELS = [
		3 => [ 'Xuất sắc', 'ok' ],
		2 => [ 'Đạt', 'info' ],
		1 => [ 'Cần cải thiện', 'warn' ],
		0 => [ 'Chưa chấm', 'muted' ],
	];

	/** issue_type của Shopee => việc cần làm. */
	const TASKS = [
		1  => 'Thêm ảnh, cần ít nhất 3 ảnh',
		2  => 'Đổi sang ngành hàng Shopee gợi ý',
		3  => 'Điền thêm ít nhất 1 thuộc tính',
		4  => 'Thêm bảng size',
		5  => 'Dùng phân loại màu hoặc size có sẵn của Shopee',
		6  => 'Điền thương hiệu',
		7  => 'Mô tả ngắn quá, cần từ 100 ký tự hoặc 1 ảnh trong mô tả',
		8  => 'Tên nên dài 25–100 ký tự',
		9  => 'Cân nặng có vẻ sai, lấy theo mức Shopee gợi ý',
		10 => 'Thêm video',
		11 => 'Điền thêm ít nhất 3 thuộc tính để lên mức Xuất sắc',
	];

	/**
	 * @param int[] $item_ids Items of the shop.
	 * @return array<int,array{level:int,tasks:int[],status:string,deboost:bool,problems:array<int,array{type:string,reason:string,advice:string,until:int}>}>
	 * @throws ApiException On API errors.
	 */
	public static function ask( ShopApi $api, array $item_ids ): array {
		$out = [];
		foreach ( array_chunk( array_values( $item_ids ), self::BATCH ) as $ids ) {
			$quality = $api->content_quality( $ids );
			$bad     = $api->violations( $ids );
			foreach ( $ids as $id ) {
				$out[ $id ] = self::row( $quality[ $id ] ?? null, $bad[ $id ] ?? [] );
			}
		}
		return $out;
	}

	/**
	 * @param array{level:int,tasks:int[]}|null $quality   ShopApi::content_quality().
	 * @param array<string,mixed>               $violation ShopApi::violations().
	 * @return array{level:int,tasks:int[],status:string,deboost:bool,problems:array<int,array{type:string,reason:string,advice:string,until:int}>}
	 */
	private static function row( ?array $quality, array $violation ): array {
		$problems = [];
		foreach ( [ 'item_status_details', 'deboost_details' ] as $list ) {
			foreach ( is_array( $violation[ $list ] ?? null ) ? $violation[ $list ] : [] as $detail ) {
				$problems[] = [
					'type'   => Field::str( $detail['violation_type'] ?? '' ),
					'reason' => Field::str( $detail['violation_reason'] ?? '', 300 ),
					'advice' => Field::str( $detail['suggestion'] ?? '', 300 ),
					'until'  => (int) ( $detail['fix_deadline_time'] ?? 0 ),
				];
			}
		}
		return [
			'level'    => isset( self::LEVELS[ $quality['level'] ?? 0 ] ) ? (int) ( $quality['level'] ?? 0 ) : 0,
			'tasks'    => $quality['tasks'] ?? [],
			'status'   => Field::str( $violation['item_status'] ?? '', 30 ),
			'deboost'  => ! empty( $violation['deboost'] ),
			'problems' => $problems,
		];
	}

	/**
	 * @param array<int,array<string,mixed>> $rows ask().
	 */
	public static function save( int $shop_id, array $rows ): void {
		update_option(
			self::OPTION,
			[
				'shop' => $shop_id,
				'at'   => time(),
				'rows' => $rows,
			],
			false
		);
	}

	/**
	 * @return array{at:int,rows:array<int,array<string,mixed>>} at 0 = never asked for this shop.
	 */
	public static function last( int $shop_id ): array {
		$saved = get_option( self::OPTION, [] );
		$ours  = is_array( $saved ) && (int) ( $saved['shop'] ?? 0 ) === $shop_id && is_array( $saved['rows'] ?? null );
		return [
			'at'   => $ours ? (int) $saved['at'] : 0,
			'rows' => $ours ? $saved['rows'] : [],
		];
	}

	/**
	 * Worst first: banned or shown less, then the lowest level, then the most to do.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return int[] Sort key.
	 */
	public static function rank( array $row ): array {
		return [ $row['problems'] || $row['deboost'] ? 0 : 1, $row['level'] > 0 ? $row['level'] : 9, -count( $row['tasks'] ) ];
	}
}
