<?php
/**
 * How complete a product's page on Shopee is, from the item data the plugin already keeps (pure functions): title
 * length, photos, video, description, attributes. No new call to Shopee.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

defined( 'ABSPATH' ) || exit;

final class ListingAudit {

	/** Shopee cho tên dài tới 120 ký tự; ngắn hơn chừng này thường thiếu từ khóa khách hay tìm. */
	const TITLE = 50;

	/** Shopee cho tối đa 9 ảnh. */
	const IMAGES = 5;

	const DESCRIPTION = 300;

	const ATTRIBUTES = 3;

	/** Đoạn đầu mô tả đưa cho AI đọc. */
	const EXCERPT = 400;

	/**
	 * @param array<string,mixed> $raw items.raw: base and extra of Shopee.
	 * @return array{title_length:int,images:int,has_video:bool,description_length:int,attributes:int,description_start:string,problems:string[]}|null null = the page was not fetched, which says nothing about how good it is.
	 */
	public static function read( array $raw ): ?array {
		$base = is_array( $raw['base'] ?? null ) ? $raw['base'] : [];
		if ( '' === trim( (string) ( $base['item_name'] ?? '' ) ) ) {
			return null;
		}
		$title       = trim( (string) ( $base['item_name'] ?? '' ) );
		$images      = $base['image']['image_url_list'] ?? [];
		$description = self::description( $base );
		$attributes  = 0;
		foreach ( (array) ( $base['attribute_list'] ?? [] ) as $attribute ) {
			$attributes += is_array( $attribute ) && ! empty( $attribute['attribute_value_list'] ) ? 1 : 0;
		}
		$out = [
			'title_length'       => mb_strlen( $title ),
			'images'             => is_array( $images ) ? count( $images ) : 0,
			'has_video'          => ! empty( $base['video_info'] ),
			'description_length' => mb_strlen( $description ),
			'attributes'         => $attributes,
			'description_start'  => mb_substr( $description, 0, self::EXCERPT ),
			'problems'           => [],
		];
		if ( $out['title_length'] < self::TITLE ) {
			$out['problems'][] = 'tên ngắn (' . $out['title_length'] . ' ký tự, Shopee cho tới 120)';
		}
		if ( $out['images'] < self::IMAGES ) {
			$out['problems'][] = 'ít ảnh (' . $out['images'] . '/9)';
		}
		if ( ! $out['has_video'] ) {
			$out['problems'][] = 'chưa có video';
		}
		if ( $out['description_length'] < self::DESCRIPTION ) {
			$out['problems'][] = 'mô tả ngắn (' . $out['description_length'] . ' ký tự)';
		}
		if ( $out['attributes'] < self::ATTRIBUTES ) {
			$out['problems'][] = 'thiếu thuộc tính (' . $out['attributes'] . ' mục có giá trị)';
		}
		return $out;
	}

	/**
	 * The description as plain text: the simple one, or the text parts of the extended one.
	 *
	 * @param array<string,mixed> $base Base info.
	 */
	private static function description( array $base ): string {
		$text = (string) ( $base['description'] ?? '' );
		if ( '' === trim( $text ) ) {
			$parts = [];
			foreach ( (array) ( $base['description_info']['extended_description']['field_list'] ?? [] ) as $field ) {
				if ( is_array( $field ) && 'text' === ( $field['field_type'] ?? '' ) ) {
					$parts[] = (string) ( $field['text'] ?? '' );
				}
			}
			$text = implode( "\n", $parts );
		}
		return trim( (string) preg_replace( '/[ \t]+/u', ' ', $text ) );
	}
}
