<?php
/**
 * One product that is on both platforms: are its pictures, texts and video the same, and what would make them the same
 * (pure functions). Prices, stock, SKUs and variations are never part of this.
 *
 * Draft data: item_id, products (ids, the main one first), limits, ratio, lead, pictures, to_shopee, to_woo, texts,
 * names, video, now (prints of what was read), current, want, progress, history.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Mapper\Field;

defined( 'ABSPATH' ) || exit;

final class ContentSync {

	const SAME   = 'same';
	const ORDER  = 'order';
	const DIFFER = 'differ';
	const WAIT   = 'wait';

	/** Một bài Shopee bán nhiều sản phẩm website: bài viết không thể giống từng bài. */
	const BUNDLE = 'bundle';

	/** Những gì ghi được, theo thứ tự ghi. Video Shopee để cuối vì phải chờ Shopee chuyển đổi. */
	const PARTS = [
		'shopee_images' => 'Ảnh trên Shopee',
		'shopee_text'   => 'Mô tả trên Shopee',
		'shopee_name'   => 'Tên trên Shopee',
		'woo_images'    => 'Ảnh trên website',
		'woo_text'      => 'Mô tả trên website',
		'woo_name'      => 'Tên trên website',
		'woo_video'     => 'Video trên website',
		'shopee_video'  => 'Video trên Shopee',
	];

	/** Hai mô tả giống từ mức này thì coi là cùng một nội dung. */
	const ALIKE = 0.8;

	/** Bài website ngắn hơn chừng này ký tự thì chưa đáng đưa lên Shopee. */
	const ENOUGH_TEXT = 300;

	/** Ảnh website lớn hơn ảnh Shopee từ mức này thì gửi lại ảnh website cho nét. */
	const SHARPER = 1.25;

	const MAX_PICTURES = 30;

	const HISTORY = 5;

	/**
	 * The Shopee side.
	 *
	 * @param array<string,mixed> $base get_item_base_info.
	 * @return array{name:string,text:string,extended:bool,kept:string[],images:array<int,array{image:string,url:string}>,ratio:string,video:array{url:string,cover:string,seconds:int}|null,category_id:int,status:string}
	 *         kept = pictures inside an extended description.
	 */
	public static function shopee( array $base ): array {
		$image  = is_array( $base['image'] ?? null ) ? $base['image'] : [];
		$urls   = is_array( $image['image_url_list'] ?? null ) ? array_values( $image['image_url_list'] ) : [];
		$ids    = is_array( $image['image_id_list'] ?? null ) ? array_values( $image['image_id_list'] ) : [];
		$images = [];
		foreach ( $urls as $i => $url ) {
			$url = Field::str( $url, 1000 );
			$id  = Field::str( $ids[ $i ] ?? '', 150 );
			$id  = '' !== $id ? $id : ShopeeMedia::id( $url );
			if ( '' !== $id ) {
				$images[ $id ] = [
					'image' => $id,
					'url'   => $url,
				];
			}
		}
		$kept   = [];
		$fields = Field::dig( $base, [ 'description_info', 'extended_description', 'field_list' ] );
		foreach ( is_array( $fields ) ? $fields : [] as $field ) {
			$id = Field::str( $field['image_info']['image_id'] ?? '', 150 );
			if ( '' !== $id ) {
				$kept[] = $id;
			}
		}
		$video = is_array( $base['video_info'] ?? null ) ? reset( $base['video_info'] ) : null;
		$ratio = Field::str( $image['image_ratio'] ?? '', 10 );
		return [
			'name'        => Field::str( $base['item_name'] ?? '', 255 ),
			'text'        => self::tidy( WooDraft::description( $base ) ),
			'extended'    => 'extended' === ( $base['description_type'] ?? '' ),
			'kept'        => $kept,
			'images'      => array_values( $images ),
			'ratio'       => isset( Picture::RATIOS[ $ratio ] ) ? $ratio : Picture::SQUARE,
			'video'       => is_array( $video ) && '' !== Field::str( $video['video_url'] ?? '', 1000 ) ? [
				'url'     => Field::str( $video['video_url'], 1000 ),
				'cover'   => Field::str( $video['thumbnail_url'] ?? '', 1000 ),
				'seconds' => (int) ( $video['duration'] ?? 0 ),
			] : null,
			'category_id' => (int) ( $base['category_id'] ?? 0 ),
			'status'      => Field::str( $base['item_status'] ?? '', 32 ),
		];
	}

	/** Line ends and trailing spaces do not make a text different. */
	public static function tidy( string $text ): string {
		return trim( (string) preg_replace( '/[ \t]*\r?\n/u', "\n", $text ) );
	}

	/**
	 * Fingerprints of both sides, one per part: has something been changed since it was read?
	 *
	 * @param array<string,mixed> $shopee shopee().
	 * @param array<string,mixed> $woo    WooCatalog::content() of the main product.
	 * @return array<string,string>
	 */
	public static function prints( array $shopee, array $woo ): array {
		$out = [
			'shopee_images' => implode( ',', array_column( $shopee['images'], 'image' ) ),
			'shopee_text'   => $shopee['text'],
			'shopee_name'   => $shopee['name'],
			'shopee_video'  => $shopee['video'] ? ShopeeMedia::id( $shopee['video']['url'] ) : '',
			'woo_images'    => implode( ',', $woo['images'] ),
			'woo_text'      => self::tidy( $woo['description'] ),
			'woo_name'      => $woo['name'],
			'woo_video'     => implode( ',', $woo['videos'] ),
		];
		return array_map( 'md5', $out );
	}

	/**
	 * Which file of the website is which picture on Shopee.
	 *
	 * @param string[]                          $images      Shopee image ids.
	 * @param int[]                             $attachments Website files.
	 * @param array<string,array<string,mixed>> $looks       PictureLooks::shopee().
	 * @param array<int,array<string,mixed>>    $own         PictureLooks::woo().
	 * @param array<string,int[]>               $files       ShopeeMedia::files().
	 * @return array<string,int> image_id => attachment id.
	 */
	public static function pairs( array $images, array $attachments, array $looks, array $own, array $files ): array {
		$out  = [];
		$left = array_fill_keys( $attachments, true );
		foreach ( $images as $image ) {
			foreach ( $files[ $image ] ?? [] as $id ) {
				$clash = ! empty( $looks[ $image ] ) && ! empty( $own[ $id ] ) && PictureLook::clash( $looks[ $image ], $own[ $id ] );
				if ( isset( $left[ $id ] ) && ! $clash ) { // Tệp đã bị thay bằng ảnh khác thì không còn là ảnh đó nữa.
					$out[ $image ] = $id;
					unset( $left[ $id ] );
					break;
				}
			}
		}
		$found = [];
		foreach ( $images as $image ) {
			foreach ( isset( $out[ $image ] ) || empty( $looks[ $image ] ) ? [] : array_keys( $left ) as $id ) {
				$apart = empty( $own[ $id ] ) ? null : PictureLook::apart( $looks[ $image ], $own[ $id ] );
				if ( null !== $apart ) {
					$found[] = [ $apart, $image, $id ];
				}
			}
		}
		sort( $found );
		foreach ( $found as [ , $image, $id ] ) {
			if ( ! isset( $out[ $image ] ) && isset( $left[ $id ] ) ) {
				$out[ $image ] = $id;
				unset( $left[ $id ] );
			}
		}
		return array_intersect_key( array_merge( array_fill_keys( $images, 0 ), $out ), $out ); // Theo thứ tự ảnh trên Shopee.
	}

	/**
	 * How well the two sides agree.
	 *
	 * @param array<string,mixed>               $shopee   shopee().
	 * @param array<int,array<string,mixed>>    $products WooCatalog::content() of every linked product, the main one first.
	 * @param array<string,array<string,mixed>> $looks    PictureLooks::shopee().
	 * @param array<int,array<string,mixed>>    $own      PictureLooks::woo().
	 * @param array<string,int[]>               $files    ShopeeMedia::files().
	 * @param array<string,string>              $agreed   Prints of the last time the owner made both sides the same.
	 * @return array{images:string,only_shopee:int,only_woo:int,small:int,tiny:int,text:string,alike:int,video:string,agreed:string[],ok:bool}
	 *         images: SAME, ORDER, DIFFER or WAIT (not looked at yet); text: SAME, DIFFER or BUNDLE; video: '' (neither has
	 *         one), SAME, or the only side that has one (shopee|woo); small and tiny: Shopee pictures below the standard;
	 *         agreed: what counts as SAME only because the owner said so (images, text).
	 */
	public static function state( array $shopee, array $products, array $looks, array $own, array $files, array $agreed = [] ): array {
		$main   = $products[0];
		$bundle = count( $products ) > 1;
		$ids    = array_column( $shopee['images'], 'image' );
		$web    = self::attachments( $products );
		$pairs  = self::pairs( $ids, $web, $looks, $own, $files );
		$first  = array_slice( $web, 0, max( 9, count( $ids ) ) );
		$there  = array_diff( $ids, array_keys( $pairs ) );
		$here   = array_diff( $bundle ? $web : $first, $pairs );
		$order  = array_values( array_intersect( $web, $pairs ) ) === array_values( $pairs );
		$images = $there || ( $here && ! $bundle ) ? self::DIFFER : ( $order || $bundle ? self::SAME : self::ORDER );
		if ( self::DIFFER === $images && ( array_diff( $there, array_map( 'strval', array_keys( $looks ) ) ) || array_diff( $here, array_keys( $own ) ) ) ) {
			$images = self::WAIT;
		}
		$grades = [];
		foreach ( $ids as $id ) {
			$sent     = self::was_sent( $id, $pairs[ $id ] ?? 0, $files ) ? ( $own[ $pairs[ $id ] ] ?? [] ) : []; // Shopee tự thu nhỏ ảnh đã nhận: không gửi được bản nào nét hơn nữa.
			$grades[] = Picture::grade( max( $looks[ $id ]['w'] ?? 0, $sent['w'] ?? 0 ), max( $looks[ $id ]['h'] ?? 0, $sent['h'] ?? 0 ), $shopee['ratio'] );
		}
		$alike = Text::alike( ShopeeDraft::description( $main, 3000 ), $shopee['text'] );
		$text  = $bundle ? self::BUNDLE : ( $alike >= self::ALIKE ? self::SAME : self::DIFFER );

		// Người quản trị đã duyệt hai bên là khớp: chừng nào chưa bên nào sửa thì vẫn là khớp, dù chữ viết khác nhau.
		$now  = self::prints( $shopee, $main );
		$held = static function ( string $part ) use ( $now, $agreed ): bool {
			return ( $agreed[ 'shopee_' . $part ] ?? '' ) === $now[ 'shopee_' . $part ] && ( $agreed[ 'woo_' . $part ] ?? '' ) === $now[ 'woo_' . $part ];
		};
		$kept = [];
		if ( $agreed && self::SAME !== $images && $held( 'images' ) ) {
			$images = self::SAME;
			$kept[] = 'images';
		}
		if ( $agreed && self::DIFFER === $text && $held( 'text' ) ) {
			$text   = self::SAME;
			$kept[] = 'text';
		}
		$has_video = array_filter( array_column( $products, 'videos' ) );
		$video     = $shopee['video'] ? ( $has_video ? self::SAME : 'shopee' ) : ( $has_video ? 'woo' : '' );
		return [
			'images'      => $images,
			'only_shopee' => count( $there ),
			'only_woo'    => count( $here ),
			'small'       => count( array_keys( $grades, Picture::SMALL, true ) ),
			'tiny'        => count( array_keys( $grades, Picture::TINY, true ) ),
			'text'        => $text,
			'alike'       => (int) round( 100 * $alike ),
			'video'       => $video,
			'agreed'      => $kept,
			'ok'          => self::SAME === $images && self::DIFFER !== $text && ( in_array( $video, [ '', self::SAME ], true ) || ( $agreed && $held( 'video' ) ) ),
		];
	}

	/**
	 * Is this picture on Shopee known to be that very file of the website?
	 *
	 * @param array<string,int[]> $files ShopeeMedia::files().
	 */
	private static function was_sent( string $image, int $id, array $files ): bool {
		return $id > 0 && in_array( $id, $files[ $image ] ?? [], true );
	}

	/**
	 * @param array<int,array<string,mixed>> $products WooCatalog::content().
	 * @return int[] Pictures of all of them, each once.
	 */
	public static function attachments( array $products ): array {
		return array_values( array_unique( array_merge( [], ...array_column( $products, 'images' ) ) ) );
	}

	/**
	 * First version of a draft: one set of pictures for both platforms, and the texts each side would get.
	 *
	 * @param array<string,mixed>               $shopee   shopee().
	 * @param array<int,array<string,mixed>>    $products WooCatalog::content(), the main one first.
	 * @param array<string,array<string,mixed>> $looks    PictureLooks::shopee().
	 * @param array<int,array<string,mixed>>    $own      PictureLooks::woo().
	 * @param array<string,int[]>               $files    ShopeeMedia::files().
	 * @param array<string,int[]>               $limits   ShopeeStandard::limits().
	 * @param string                            $html     Shopee's text written the way the website does.
	 * @param array<int,array<string,mixed>>    $videos   ShopeeVideo::facts() of videos to choose from, the product's own first.
	 * @param array<string,string>              $agreed   Prints of the last time the owner made both sides the same: such parts are not proposed again.
	 * @return array<string,mixed> Draft data without item_id and history.
	 */
	public static function plan( array $shopee, array $products, array $looks, array $own, array $files, array $limits, string $html, array $videos, array $agreed = [] ): array {
		$main     = $products[0];
		$bundle   = count( $products ) > 1;
		$state    = self::state( $shopee, $products, $looks, $own, $files, $agreed );
		$ids      = array_column( $shopee['images'], 'image' );
		$web      = self::attachments( $products );
		$pairs    = self::pairs( $ids, $web, $looks, $own, $files );
		$pictures = [];
		foreach ( $web as $at => $id ) {
			$image      = (string) array_search( $id, $pairs, true );
			$there      = '' === $image ? false : array_search( $image, $ids, true );
			$pictures[] = [ 'sent' => self::was_sent( $image, $id, $files ) ] + self::entry( $id, false === $there ? null : $shopee['images'][ $there ], $at, false === $there ? null : (int) $there, $own[ $id ] ?? [], $looks[ $image ] ?? [] );
		}
		foreach ( $shopee['images'] as $there => $image ) {
			if ( ! isset( $pairs[ $image['image'] ] ) ) {
				$pictures[] = self::entry( 0, $image, null, $there, [], $looks[ $image['image'] ] ?? [] );
			}
		}
		$sharp = [
			'woo'    => 0,
			'shopee' => 0,
		];
		foreach ( $pictures as $picture ) {
			$sharp['woo']    += $picture['id'] && '' === Picture::grade( $picture['w'], $picture['h'], $shopee['ratio'] ) ? 1 : 0;
			$sharp['shopee'] += '' !== $picture['image'] && '' === Picture::grade( $picture['sw'], $picture['sh'], $shopee['ratio'] ) ? 1 : 0;
		}
		$lead     = $bundle || $sharp['shopee'] > $sharp['woo'] ? 'shopee' : 'woo';
		$pictures = array_slice( self::arrange( $pictures, $lead ), 0, self::MAX_PICTURES );
		$write    = self::SAME !== $state['images'] && ! self::unread( $pictures ); // Chưa đọc được ảnh nào thì chưa chắc có trùng không: để người quản trị tự chọn.
		$text     = ShopeeDraft::description( $main, $limits['description'][1] );
		$enough   = mb_strlen( $text ) >= max( self::ENOUGH_TEXT, $limits['description'][0] );
		$usable   = array_values(
			array_filter(
				$videos,
				static function ( array $video ) use ( $products ): bool {
					return ! $video['problems'] && in_array( $video['id'], array_merge( [], ...array_column( $products, 'videos' ) ), true );
				}
			)
		);
		return [
			'products'  => array_column( $products, 'id' ),
			'limits'    => $limits,
			'ratio'     => $shopee['ratio'],
			'lead'      => $lead,
			'pictures'  => self::mark_twins( $pictures, $looks, $own ),
			'to_shopee' => $write,
			'to_woo'    => $write && ! $bundle,
			'texts'     => [
				'shopee' => [
					'on'    => self::DIFFER === $state['text'] && $enough,
					'value' => $text,
				],
				'woo'    => [
					'on'    => self::DIFFER === $state['text'] && ! $enough && mb_strlen( $shopee['text'] ) > mb_strlen( Text::to_plain( $main['description'] ) ),
					'value' => $html,
				],
			],
			'names'     => [
				'shopee' => $shopee['name'],
				'woo'    => $main['name'],
			],
			'video'     => [
				'choices'   => $videos,
				'id'        => (int) ( $usable[0]['id'] ?? $videos[0]['id'] ?? 0 ),
				'to_shopee' => 'woo' === $state['video'] && $usable,
				'to_woo'    => 'shopee' === $state['video'] && ! $bundle,
			],
			'state'     => $state,
			'current'   => [
				'shopee' => $shopee,
				'woo'    => $main,
			],
			'now'       => self::prints( $shopee, $main ),
		];
	}

	/**
	 * @param array<string,string>|null $image Picture on Shopee.
	 * @param int|null                  $here  Place on the website.
	 * @param int|null                  $there Place on Shopee.
	 * @param array<string,mixed>       $own   Look of the file.
	 * @param array<string,mixed>       $look  Look of the picture on Shopee.
	 * @return array{id:int,image:string,url:string,woo_at:?int,shopee_at:?int,w:int,h:int,sw:int,sh:int,on:bool,twin:bool,sent:bool}
	 */
	private static function entry( int $id, ?array $image, ?int $here, ?int $there, array $own, array $look ): array {
		return [
			'id'        => $id,
			'image'     => (string) ( $image['image'] ?? '' ),
			'url'       => (string) ( $image['url'] ?? '' ),
			'woo_at'    => $here,
			'shopee_at' => $there,
			'w'         => (int) ( $own['w'] ?? 0 ),
			'h'         => (int) ( $own['h'] ?? 0 ),
			'sw'        => (int) ( $look['w'] ?? 0 ),
			'sh'        => (int) ( $look['h'] ?? 0 ),
			'on'        => true,
			'twin'      => false,
			'sent'      => false,
		];
	}

	/**
	 * Pictures in use that are on one side only as far as we know, because they could not be read.
	 *
	 * @param array<int,array<string,mixed>> $pictures Pictures.
	 */
	private static function unread( array $pictures ): int {
		$out = 0;
		foreach ( $pictures as $picture ) {
			$out += $picture['on'] && ( ( '' === $picture['image'] && ! $picture['w'] ) || ( ! $picture['id'] && ! $picture['sw'] ) ) ? 1 : 0;
		}
		return $out;
	}

	/**
	 * Put the pictures in the order of one side; those it does not have follow in the order of the other side.
	 *
	 * @param array<int,array<string,mixed>> $pictures Pictures.
	 * @param string                         $lead     woo|shopee.
	 * @return array<int,array<string,mixed>>
	 */
	public static function arrange( array $pictures, string $lead ): array {
		$first = 'shopee' === $lead ? 'shopee_at' : 'woo_at';
		$then  = 'shopee' === $lead ? 'woo_at' : 'shopee_at';
		usort(
			$pictures,
			static function ( array $a, array $b ) use ( $first, $then ): int {
				return [ null === $a[ $first ] ? 1 : 0, $a[ $first ] ?? $a[ $then ] ] <=> [ null === $b[ $first ] ? 1 : 0, $b[ $first ] ?? $b[ $then ] ];
			}
		);
		return $pictures;
	}

	/**
	 * The same picture twice on one side: only the first one stays ticked.
	 *
	 * @param array<int,array<string,mixed>>    $pictures Pictures.
	 * @param array<string,array<string,mixed>> $looks    PictureLooks::shopee().
	 * @param array<int,array<string,mixed>>    $own      PictureLooks::woo().
	 * @return array<int,array<string,mixed>>
	 */
	private static function mark_twins( array $pictures, array $looks, array $own ): array {
		$seen = [];
		foreach ( $pictures as &$picture ) {
			$look = $picture['id'] ? ( $own[ $picture['id'] ] ?? [] ) : ( $looks[ $picture['image'] ] ?? [] );
			foreach ( $look ? $seen : [] as $other ) {
				if ( null !== PictureLook::apart( $look, $other ) ) {
					$picture['on']   = false;
					$picture['twin'] = true;
					break;
				}
			}
			if ( $look && ! $picture['twin'] ) {
				$seen[] = $look;
			}
		}
		unset( $picture );
		return $pictures;
	}

	/**
	 * Take the form over.
	 *
	 * @param array<string,mixed> $data Draft data.
	 * @param array<string,mixed> $post Unslashed form.
	 * @return array<string,mixed>
	 */
	public static function input( array $data, array $post ): array {
		if ( isset( $post['has_pictures'] ) ) {
			$on    = array_map( 'intval', (array) ( $post['on'] ?? [] ) );
			$place = (array) ( $post['pos'] ?? [] );
			$order = [];
			foreach ( $data['pictures'] as $i => &$picture ) {
				$picture['on'] = in_array( $i, $on, true );
				$order[ $i ]   = [ is_scalar( $place[ $i ] ?? null ) ? (float) $place[ $i ] : 999, $i ];
			}
			unset( $picture );
			asort( $order );
			$sorted = [];
			foreach ( array_keys( $order ) as $i ) {
				$sorted[] = $data['pictures'][ $i ];
			}
			$data['pictures']  = $sorted;
			$data['to_shopee'] = ! empty( $post['to_shopee'] );
			$data['to_woo']    = ! empty( $post['to_woo'] );
		}
		foreach ( [ 'shopee', 'woo' ] as $side ) {
			if ( isset( $post[ 'text_' . $side ] ) && is_scalar( $post[ 'text_' . $side ] ) ) {
				$text                            = (string) $post[ 'text_' . $side ];
				$data['texts'][ $side ]['value'] = 'woo' === $side ? wp_kses_post( $text ) : self::tidy( sanitize_textarea_field( $text ) );
				$data['texts'][ $side ]['on']    = ! empty( $post[ 'use_text_' . $side ] );
			}
			if ( isset( $post[ 'name_' . $side ] ) && is_scalar( $post[ 'name_' . $side ] ) ) {
				$data['names'][ $side ] = sanitize_text_field( (string) $post[ 'name_' . $side ] );
			}
		}
		if ( isset( $post['has_video'] ) ) {
			$ids                        = array_column( $data['video']['choices'], 'id' );
			$id                         = (int) ( $post['video'] ?? 0 );
			$data['video']['id']        = in_array( $id, $ids, true ) ? $id : 0;
			$data['video']['to_shopee'] = ! empty( $post['video_to_shopee'] );
			$data['video']['to_woo']    = ! empty( $post['video_to_woo'] );
		}
		return $data;
	}

	/**
	 * What would be written, only the parts that change something.
	 *
	 * @param array<string,mixed> $data Draft data.
	 * @return array<string,mixed> Part => value, see SyncWriter.
	 */
	public static function wants( array $data ): array {
		$shopee = $data['current']['shopee'];
		$woo    = $data['current']['woo'];
		$out    = [];
		if ( $data['to_shopee'] ) {
			$list = self::for_shopee( $data );
			$ids  = array_map(
				static function ( array $entry ): string {
					return (string) ( $entry['image'] ?? '' );
				},
				$list
			);
			if ( $list && array_column( $shopee['images'], 'image' ) !== $ids ) {
				$out['shopee_images'] = $list;
			}
		}
		if ( $data['to_woo'] ) {
			$list = [];
			foreach ( $data['pictures'] as $picture ) {
				if ( $picture['on'] ) {
					$better = $picture['id'] && '' !== $picture['image'] && Picture::TINY === Picture::grade( $picture['w'], $picture['h'] ) && $picture['sw'] >= self::SHARPER * $picture['w']; // Ảnh web quá nhỏ mà Shopee có bản lớn hơn.
					$list[] = $picture['id'] && ! $better ? [ 'id' => $picture['id'] ] : [
						'url'   => $picture['url'],
						'image' => $picture['image'],
					];
				}
			}
			$ids = array_map(
				static function ( array $entry ): int {
					return (int) ( $entry['id'] ?? 0 );
				},
				$list
			);
			if ( $list && $ids !== $woo['images'] ) {
				$out['woo_images'] = $list;
			}
		}
		if ( $data['texts']['shopee']['on'] && self::tidy( $data['texts']['shopee']['value'] ) !== $shopee['text'] ) {
			$out['shopee_text'] = [
				'text' => self::tidy( $data['texts']['shopee']['value'] ),
				'kept' => $shopee['extended'] ? $shopee['kept'] : null,
			];
		}
		if ( $data['texts']['woo']['on'] && self::tidy( $data['texts']['woo']['value'] ) !== self::tidy( $woo['description'] ) ) {
			$out['woo_text'] = $data['texts']['woo']['value'];
		}
		foreach ( [
			'shopee' => $shopee['name'],
			'woo'    => $woo['name'],
		] as $side => $name ) {
			if ( '' !== $data['names'][ $side ] && $data['names'][ $side ] !== $name ) {
				$out[ $side . '_name' ] = $data['names'][ $side ];
			}
		}
		if ( $data['video']['to_woo'] && $shopee['video'] ) {
			$out['woo_video'] = $shopee['video']['url'];
		}
		if ( $data['video']['to_shopee'] && $data['video']['id'] ) {
			$out['shopee_video'] = (int) $data['video']['id'];
		}
		return array_merge( array_intersect_key( self::PARTS, $out ), $out );
	}

	/**
	 * The pictures Shopee gets: what fits and is good enough. One it has already is used as it is, unless the website has
	 * it much sharper.
	 *
	 * @param array<string,mixed> $data Draft data.
	 * @return array<int,array<string,mixed>> Each with image (id on Shopee) or id (file to send).
	 */
	public static function for_shopee( array $data ): array {
		$out = [];
		foreach ( $data['pictures'] as $picture ) {
			if ( count( $out ) >= $data['limits']['images'][1] ) {
				break;
			}
			if ( ! $picture['on'] ) {
				continue;
			}
			$fits = $picture['id'] && Picture::TINY !== Picture::grade( $picture['w'], $picture['h'], $data['ratio'] );
			if ( '' !== $picture['image'] && ! ( $fits && self::sharper( $picture, $data['ratio'] ) ) ) {
				$out[] = [ 'image' => $picture['image'] ];
			} elseif ( $fits ) {
				$out[] = [ 'id' => $picture['id'] ];
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $picture Picture that is on both sides.
	 */
	private static function sharper( array $picture, string $ratio ): bool {
		if ( ! $picture['w'] || ! $picture['sw'] || ! empty( $picture['sent'] ) ) {
			return false;
		}
		$here  = min( array_slice( Picture::frame( $picture['w'], $picture['h'], $ratio ), 0, 2 ) );
		$there = min( $picture['sw'], $picture['sh'] );
		return $there < Picture::GOOD_SIDE && min( $here, Picture::GOOD_SIDE ) >= self::SHARPER * $there;
	}

	/**
	 * The last write that changed something and can be put back.
	 *
	 * @param array<string,mixed> $data Draft data.
	 * @return array<string,mixed> at, user, undo, done, ratio, want (what was there before, only the parts written); [] = none.
	 */
	public static function last_write( array $data ): array {
		foreach ( (array) ( $data['history'] ?? [] ) as $entry ) {
			$entry['want'] = array_intersect_key( (array) ( $entry['want'] ?? [] ), array_flip( (array) ( $entry['done'] ?? [] ) ) );
			if ( ! empty( $entry['done'] ) ) {
				return $entry;
			}
		}
		return [];
	}

	/**
	 * @param array<string,mixed> $data Draft data.
	 * @return array<int,array{level:string,text:string}> Level bad = must not be written.
	 */
	public static function check( array $data ): array {
		$limits = $data['limits'];
		$shopee = $data['current']['shopee'];
		$woo    = $data['current']['woo'];
		$wants  = self::wants( $data );
		$bad    = [];
		$warn   = [];
		$info   = [];
		$ticked = array_values( array_filter( array_column( $data['pictures'], 'on' ) ) );
		if ( ( $data['to_shopee'] || $data['to_woo'] ) && ! $ticked ) {
			$bad[] = 'Chưa đánh dấu ảnh nào.';
		}
		$unread = self::unread( $data['pictures'] );
		if ( $unread ) {
			$warn[] = 'Chưa đọc được ' . $unread . ' ảnh nên không biết có trùng với ảnh khác không. Bấm So lại từ đầu; nếu vẫn vậy thì tự bỏ dấu các ảnh trùng trước khi ghi.';
		}
		if ( $data['to_shopee'] && $ticked ) {
			$list = self::for_shopee( $data );
			$tiny = [];
			$dull = 0;
			$at   = 0;
			foreach ( $data['pictures'] as $picture ) {
				if ( ! $picture['on'] ) {
					continue;
				}
				++$at;
				if ( '' === $picture['image'] && Picture::TINY === Picture::grade( $picture['w'], $picture['h'], $data['ratio'] ) ) {
					$tiny[] = $at;
				} elseif ( $at <= $limits['images'][1] && '' !== Picture::grade( max( $picture['w'], $picture['sw'] ), max( $picture['h'], $picture['sh'] ), $data['ratio'] ) ) {
					++$dull;
				}
			}
			if ( count( $list ) < max( 1, $limits['images'][0] ) ) {
				$bad[] = 'Shopee cần ít nhất ' . max( 1, $limits['images'][0] ) . ' ảnh đạt chuẩn, mới có ' . count( $list ) . '.';
			}
			if ( $tiny ) {
				$warn[] = 'Ảnh thứ ' . implode( ', ', $tiny ) . ' nhỏ hơn ' . Picture::MIN_SIDE . ' px nên không gửi lên Shopee. Hãy thay bằng ảnh lớn hơn trên website.';
			}
			if ( $dull ) {
				$warn[] = $dull . ' ảnh dưới ' . Picture::GOOD_SIDE . ' px: vẫn gửi được nhưng người mua phóng to sẽ mờ.';
			}
			if ( count( $ticked ) - count( $tiny ) > $limits['images'][1] ) {
				$info[] = 'Shopee nhận tối đa ' . $limits['images'][1] . ' ảnh: các ảnh đánh dấu phía sau chỉ có trên website.';
			}
			if ( isset( $wants['shopee_images'] ) && $list && ( $list[0]['image'] ?? '' ) !== ( $shopee['images'][0]['image'] ?? '' ) ) {
				$warn[] = 'Ảnh bìa trên Shopee sẽ đổi. Ảnh bìa ảnh hưởng tới lượt bấm vào sản phẩm và quảng cáo đang chạy.';
			}
		}
		if ( isset( $wants['shopee_text'] ) ) {
			$text   = $wants['shopee_text']['text'];
			$length = mb_strlen( $text );
			if ( $length < $limits['description'][0] || $length > $limits['description'][1] ) {
				$bad[] = 'Mô tả Shopee dài ' . $length . ' ký tự, ngành này cần từ ' . $limits['description'][0] . ' đến ' . $limits['description'][1] . '.';
			}
			$bare = static function ( string $words ): string {
				return (string) preg_replace( '/\s+/u', '', $words );
			};
			if ( $bare( Text::clean_for_shopee( $text ) ) !== $bare( $text ) ) {
				$bad[] = 'Mô tả Shopee có liên kết, số điện thoại, email hoặc quá ' . Text::MAX_HASHTAGS . ' hashtag. Hãy bỏ đi, Shopee phạt các phần này.';
			}
			if ( $shopee['kept'] ) {
				$warn[] = 'Mô tả Shopee đang có ' . count( $shopee['kept'] ) . ' ảnh xen giữa chữ: ảnh được giữ lại nhưng dồn xuống cuối bài.';
			}
			if ( Text::sizes_differ( $text, $shopee['name'] ) ) {
				$warn[] = 'Kích thước trong mô tả mới khác kích thước trong tên trên Shopee, hãy kiểm tra.';
			}
		}
		if ( isset( $wants['woo_text'] ) ) {
			$old = mb_strlen( Text::to_plain( $woo['description'] ) );
			$new = mb_strlen( Text::to_plain( $wants['woo_text'] ) );
			if ( $new < 1 ) {
				$bad[] = 'Mô tả website đang để trống.';
			} elseif ( $new < 0.8 * $old ) {
				$warn[] = 'Mô tả website sẽ ngắn đi, từ ' . $old . ' còn ' . $new . ' ký tự: có thể mất thứ hạng trên Google.';
			}
		}
		if ( isset( $wants['shopee_name'] ) ) {
			$bad = array_merge( $bad, Text::name_problems( $wants['shopee_name'], $limits['name'][0], $limits['name'][1] ) );
		}
		if ( Text::sizes_differ( $data['names']['shopee'], $data['names']['woo'] ) ) {
			$warn[] = 'Kích thước trong hai tên khác nhau: Shopee ' . implode( ', ', Text::sizes( $data['names']['shopee'] ) ) . ', website ' . implode( ', ', Text::sizes( $data['names']['woo'] ) ) . '.';
		}
		if ( isset( $wants['shopee_video'] ) ) {
			foreach ( $data['video']['choices'] as $video ) {
				if ( $video['id'] === $wants['shopee_video'] && $video['problems'] ) {
					$bad[] = 'Video "' . $video['name'] . '" chưa đạt chuẩn Shopee: ' . implode( '; ', $video['problems'] ) . '.';
				}
			}
			if ( $shopee['video'] ) {
				$warn[] = 'Video đang có trên Shopee sẽ bị thay và không khôi phục được.';
			}
		}
		if ( count( $data['products'] ) > 1 ) {
			$info[] = 'Bài Shopee này bán ' . count( $data['products'] ) . ' sản phẩm của website: ảnh bên dưới gom từ mọi sản phẩm đó, còn mô tả và phần ghi vào website chỉ thuộc về "' . $woo['name'] . '".';
		}
		$info[] = 'Ảnh của từng phân loại, giá, tồn kho và SKU không đổi.';
		$out    = [];
		foreach ( [
			Matcher::BAD  => $bad,
			Matcher::WARN => $warn,
			Matcher::INFO => $info,
		] as $level => $texts ) {
			foreach ( $texts as $text ) {
				$out[] = Matcher::issue( $level, $text );
			}
		}
		return $out;
	}
}
