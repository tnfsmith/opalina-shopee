<?php
/**
 * One product that is on both platforms: are its pictures, texts and video the same, and what would make them the same
 * (pure functions). Prices, stock, SKUs and variations are never part of this.
 *
 * The shop puts its photos in a frame with a logo before they go to Shopee, so one photo may look different on each side:
 * such a pair is "framed". It counts as one photo, but only the owner knows which version is right.
 *
 * Draft data: item_id, products (ids, the main one first), limits, ratio, lead (whose set of pictures: shopee, woo or
 * both), sharp, looks, pictures, to_shopee, to_woo, texts, names, video, now (prints of what was read), current, want,
 * progress, history.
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

	/** Cùng ảnh, cùng thứ tự, nhưng một bên đóng khung hoặc cắt khác. */
	const FRAME = 'frame';

	/** Bài Shopee bán cả loại đá mà sản phẩm website ghép với nó không có: ảnh của các loại đó không so được. */
	const WIDE = 'wide';

	/** Hai bên có ảnh nhưng không chung tấm nào: thường là SKU ghép nhầm hai sản phẩm khác nhau. */
	const ODD = 'odd';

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

	/** Lấy bộ ảnh của bên nào làm chuẩn. */
	const LEADS = [
		'auto'   => 'Tự chọn, chờ duyệt từng sản phẩm',
		'shopee' => 'Bộ ảnh Shopee',
		'woo'    => 'Bộ ảnh website',
		'both'   => 'Gộp cả hai, bỏ ảnh trùng',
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
	 * @param string[]            $wide Kinds::missing(): what it sells and the linked products do not have.
	 * @return array{name:string,text:string,extended:bool,kept:string[],images:array<int,array{image:string,url:string}>,ratio:string,video:array{url:string,cover:string,seconds:int}|null,category_id:int,status:string,wide:string[]}
	 *         kept = pictures inside an extended description.
	 */
	public static function shopee( array $base, array $wide = [] ): array {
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
			'wide'        => $wide,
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
	 * @param callable                          $match       PictureLooks::same(): (look on Shopee, look of the file) => score and frame, false or null.
	 * @return array<string,int> image_id => attachment id.
	 */
	public static function pairs( array $images, array $attachments, array $looks, array $own, array $files, callable $match ): array {
		$out  = [];
		$left = array_fill_keys( $attachments, true );
		foreach ( $images as $image ) {
			foreach ( $files[ $image ] ?? [] as $id ) {
				$known = ! empty( $looks[ $image ]['made'] ) || ! empty( $own[ $id ]['made'] ); // Plugin tự đóng khung nên biết chắc ảnh gốc, dù nhìn khác hẳn.
				$clash = ! $known && ! empty( $looks[ $image ] ) && ! empty( $own[ $id ] ) && PictureLook::clash( $looks[ $image ], $own[ $id ] );
				if ( isset( $left[ $id ] ) && ! $clash ) { // Tệp đã bị thay bằng ảnh khác thì không còn là ảnh đó nữa.
					$out[ $image ] = $id;
					unset( $left[ $id ] );
					break;
				}
			}
		}
		$found = [];
		$place = array_flip( array_values( $attachments ) );
		foreach ( array_values( $images ) as $i => $image ) {
			foreach ( isset( $out[ $image ] ) || empty( $looks[ $image ] ) ? [] : array_keys( $left ) as $id ) {
				$same = empty( $own[ $id ] ) ? null : $match( $looks[ $image ], $own[ $id ] );
				if ( $same ) {
					// Tấm giống hệt được ghép trước tấm có khung. Một ảnh đăng hai lần thì giống ngang nhau: ghép theo chỗ đứng gần nhau nhất.
					$found[] = [ $same['frame'] ? 1 : 0, -round( $same['score'], 3 ), abs( $i - $place[ $id ] ), -$same['score'], $image, $id ];
				}
			}
		}
		sort( $found );
		foreach ( $found as [ , , , , $image, $id ] ) {
			if ( ! isset( $out[ $image ] ) && isset( $left[ $id ] ) ) {
				$out[ $image ] = $id;
				unset( $left[ $id ] );
			}
		}
		return array_intersect_key( array_merge( array_fill_keys( $images, 0 ), $out ), $out ); // Theo thứ tự ảnh trên Shopee.
	}

	/**
	 * Pairs that are the same photo, but framed or cut differently, so that customers see two different pictures.
	 *
	 * @param array<string,int>                 $pairs pairs().
	 * @param array<string,array<string,mixed>> $looks PictureLooks::shopee().
	 * @param array<int,array<string,mixed>>    $own   PictureLooks::woo().
	 * @param array<string,int[]>               $files ShopeeMedia::files().
	 * @param callable                          $match PictureLooks::same().
	 * @return string[] Shopee image ids.
	 */
	public static function framed( array $pairs, array $looks, array $own, array $files, callable $match ): array {
		$out = [];
		foreach ( $pairs as $image => $id ) {
			if ( ! self::was_sent( (string) $image, $id, $files ) && ! empty( $looks[ $image ] ) && ! empty( $own[ $id ] ) && ! empty( $match( $looks[ $image ], $own[ $id ] )['frame'] ) ) {
				$out[] = (string) $image;
			}
		}
		return $out;
	}

	/**
	 * How well the two sides agree.
	 *
	 * @param array<string,mixed>               $shopee   shopee().
	 * @param array<int,array<string,mixed>>    $products WooCatalog::content() of every linked product, the main one first.
	 * @param array<string,array<string,mixed>> $looks    PictureLooks::shopee().
	 * @param array<int,array<string,mixed>>    $own      PictureLooks::woo().
	 * @param array<string,int[]>               $files    ShopeeMedia::files().
	 * @param callable                          $match    PictureLooks::same().
	 * @param array<string,string>              $agreed   Prints of the last time the owner made both sides the same.
	 * @return array{images:string,only_shopee:int,only_woo:int,unread:int,framed:int,wide:string[],small:int,tiny:int,text:string,alike:int,video:string,agreed:string[],ok:bool}
	 *         images: SAME, FRAME, ORDER, DIFFER, ODD, WIDE or WAIT (not looked at yet); unread: pictures counted as only on one
	 *         side because they could not be read; framed: photos that are framed on one side only; wide: what Shopee sells and the website does not have here; text: SAME, DIFFER or BUNDLE; video: ''
	 *         (neither has one), SAME, or the only side that has one (shopee|woo); small and tiny: Shopee pictures below the
	 *         standard; agreed: what counts as SAME only because the owner said so (images, text).
	 */
	public static function state( array $shopee, array $products, array $looks, array $own, array $files, callable $match, array $agreed = [] ): array {
		$main   = $products[0];
		$bundle = count( $products ) > 1;
		$ids    = self::partners( $shopee );
		$web    = self::attachments( $products );
		$pairs  = self::pairs( $ids, $web, $looks, $own, $files, $match );
		$framed = count( self::framed( $pairs, $looks, $own, $files, $match ) );
		$there  = array_diff( $ids, array_map( 'strval', array_keys( $pairs ) ) );
		$inside = $shopee['inside'] ?? []; // Bộ 9 Ảnh: có ảnh chỉ nằm trong tấm nhiều góc nhìn, và thứ tự là của bộ ảnh.
		$here   = array_diff( $web, $pairs, $inside );
		$shown  = $bundle ? [] : array_intersect( $here, array_slice( $web, 0, max( 9, count( $ids ) ) ) ); // Shopee nhận 9 ảnh: ảnh website thêm ở phía sau không tính là thiếu.
		$order  = array_values( array_intersect( $web, $pairs ) ) === array_values( $pairs );
		$unread = count( array_keys( array_intersect_key( $looks, array_flip( $there ) ) + array_intersect_key( $own, array_flip( $here ) ), [], true ) );
		$images = $framed && ! $bundle ? self::FRAME : self::SAME;
		if ( $there || $shown ) {
			$images = self::uncertain( $there, $here, $looks, $own, $match ) ? self::WAIT : self::DIFFER;
			if ( self::DIFFER === $images && ! $pairs && ! $bundle && ! $unread && count( $ids ) > 1 && count( $web ) > 1 ) {
				$images = self::ODD;
			}
		} elseif ( ! $order && ! $bundle && ! $inside ) {
			$images = self::ORDER;
		}
		if ( $shopee['wide'] ) {
			$images = self::WIDE;
		}
		$grades = [];
		foreach ( $ids as $id ) {
			$sent     = self::was_sent( $id, $pairs[ $id ] ?? 0, $files ) ? ( $own[ $pairs[ $id ] ] ?? [] ) : []; // Shopee tự thu nhỏ ảnh đã nhận: không gửi được bản nào nét hơn nữa.
			$grades[] = Picture::grade( max( $looks[ $id ]['w'] ?? 0, $sent['w'] ?? 0 ), max( $looks[ $id ]['h'] ?? 0, $sent['h'] ?? 0 ), $shopee['ratio'] );
		}
		$alike = Text::alike( ShopeeDraft::description( $main, max( 3000, mb_strlen( $shopee['text'] ) ) ), $shopee['text'] );
		$text  = $bundle || $shopee['wide'] ? self::BUNDLE : ( $alike >= self::ALIKE ? self::SAME : self::DIFFER );

		// Người quản trị đã duyệt hai bên là khớp: chừng nào chưa bên nào sửa thì vẫn là khớp, dù chữ viết khác nhau.
		$now  = self::prints( $shopee, $main );
		$held = static function ( string $part ) use ( $now, $agreed ): bool {
			return ( $agreed[ 'shopee_' . $part ] ?? '' ) === $now[ 'shopee_' . $part ] && ( $agreed[ 'woo_' . $part ] ?? '' ) === $now[ 'woo_' . $part ];
		};
		$kept = [];
		// Mới trang trí ảnh ở một bên thì chưa ai xem bên kia: bài ghép nhầm hoặc bán nhiều loại hơn vẫn phải xem riêng.
		$doubt = in_array( $images, [ self::ODD, self::WIDE, self::WAIT ], true ) && empty( $shopee['decor'] ) !== empty( $main['decor'] );
		if ( $agreed && self::SAME !== $images && ! $doubt && $held( 'images' ) ) {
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
			'unread'      => $unread,
			'framed'      => $framed,
			'wide'        => $shopee['wide'],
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
	 * Pictures without a partner may still turn out to be the same: some were not looked at, or not compared yet.
	 *
	 * @param string[]                          $there Pictures only Shopee has.
	 * @param int[]                             $here  Files only the website has.
	 * @param array<string,array<string,mixed>> $looks PictureLooks::shopee().
	 * @param array<int,array<string,mixed>>    $own   PictureLooks::woo().
	 * @param callable                          $match PictureLooks::same().
	 */
	private static function uncertain( array $there, array $here, array $looks, array $own, callable $match ): bool {
		if ( array_diff( $there, array_map( 'strval', array_keys( $looks ) ) ) || array_diff( $here, array_keys( $own ) ) ) {
			return true;
		}
		foreach ( $there as $image ) {
			foreach ( $here as $id ) {
				if ( ! empty( $looks[ $image ] ) && ! empty( $own[ $id ] ) && null === $match( $looks[ $image ], $own[ $id ] ) ) {
					return true;
				}
			}
		}
		return false;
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
	 * @return int[] Pictures of all of them, each once, without those that have no partner by nature (DecorStore::recognise()).
	 */
	public static function attachments( array $products ): array {
		return array_values( array_diff( array_unique( array_merge( [], ...array_column( $products, 'images' ) ) ), array_merge( [], ...array_column( $products, 'extras' ) ) ) );
	}

	/**
	 * @param array<string,mixed> $shopee shopee().
	 * @return string[] Pictures on Shopee that should have a partner on the website.
	 */
	private static function partners( array $shopee ): array {
		return array_values( array_diff( array_column( $shopee['images'], 'image' ), $shopee['extras'] ?? [] ) );
	}

	/**
	 * First version of a draft: one set of pictures for both platforms, and the texts each side would get. Pictures are only
	 * proposed for writing when it is clear which set is right: both sides show the same photos the same way (at least
	 * half of them), one side has none, or the owner chose a side in the settings. Nothing is proposed when they have no
	 * photo in common: they may be two different products.
	 *
	 * @param array<string,mixed>               $shopee   shopee().
	 * @param array<int,array<string,mixed>>    $products WooCatalog::content(), the main one first.
	 * @param array<string,array<string,mixed>> $looks    PictureLooks::shopee().
	 * @param array<int,array<string,mixed>>    $own      PictureLooks::woo().
	 * @param array<string,int[]>               $files    ShopeeMedia::files().
	 * @param callable                          $match    PictureLooks::same(), comparing at once.
	 * @param array<string,int[]>               $limits   ShopeeStandard::limits().
	 * @param string                            $html     Shopee's text written the way the website does.
	 * @param array<int,array<string,mixed>>    $videos   ShopeeVideo::facts() of videos to choose from, the product's own first.
	 * @param array<string,string>              $agreed   Prints of the last time the owner made both sides the same: such parts are not proposed again.
	 * @param string                            $prefer   One of LEADS.
	 * @return array<string,mixed> Draft data without item_id and history.
	 */
	public static function plan( array $shopee, array $products, array $looks, array $own, array $files, callable $match, array $limits, string $html, array $videos, array $agreed = [], string $prefer = 'auto' ): array {
		$main     = $products[0];
		$bundle   = count( $products ) > 1;
		$state    = self::state( $shopee, $products, $looks, $own, $files, $match, $agreed );
		$all      = array_column( $shopee['images'], 'image' );
		$ids      = self::partners( $shopee );
		$web      = self::attachments( $products );
		$pairs    = self::pairs( $ids, $web, $looks, $own, $files, $match );
		$framed   = self::framed( $pairs, $looks, $own, $files, $match );
		$pictures = [];
		foreach ( $web as $at => $id ) {
			$image      = (string) array_search( $id, $pairs, true );
			$there      = '' === $image ? false : array_search( $image, $all, true );
			$pictures[] = [
				'sent'  => self::was_sent( $image, $id, $files ),
				'frame' => in_array( $image, $framed, true ),
			] + self::entry( $id, false === $there ? null : $shopee['images'][ $there ], $at, false === $there ? null : (int) $there, $own[ $id ] ?? [], $looks[ $image ] ?? [] );
		}
		foreach ( $shopee['images'] as $there => $image ) {
			if ( ! isset( $pairs[ $image['image'] ] ) ) {
				$pictures[] = [ 'extra' => in_array( $image['image'], $shopee['extras'] ?? [], true ) ] + self::entry( 0, $image, null, $there, [], $looks[ $image['image'] ] ?? [] );
			}
		}
		$good = [
			'woo'    => 0,
			'shopee' => 0,
		];
		foreach ( $pictures as $picture ) {
			$good['woo']    += $picture['id'] && '' === Picture::grade( $picture['w'], $picture['h'], $shopee['ratio'] ) ? 1 : 0;
			$good['shopee'] += '' !== $picture['image'] && '' === Picture::grade( $picture['sw'], $picture['sh'], $shopee['ratio'] ) ? 1 : 0;
		}
		$sharp = $bundle || $good['shopee'] > $good['woo'] ? 'shopee' : 'woo';
		$lead  = $sharp;
		$sure  = false;
		$odd   = self::ODD === $state['images'];
		if ( ! $ids || ! $web ) {
			$lead = $ids ? 'shopee' : 'woo';
			$sure = true;
		} elseif ( $bundle || $shopee['wide'] || $odd ) {
			$lead = 'shopee';
		} elseif ( 'auto' !== $prefer && isset( self::LEADS[ $prefer ] ) ) {
			$lead = $prefer;
			$sure = true;
		} elseif ( ! $framed && 2 * count( $pairs ) >= min( count( $ids ), count( $web ) ) ) { // Chỉ chung một bảng size thì chưa phải là cùng bộ ảnh.
			$lead = 'both';
			$sure = true;
		}
		$pictures = array_slice( self::arrange( self::groups( $pictures, $looks, $own, $match ), 'both' === $lead ? $sharp : $lead ), 0, self::MAX_PICTURES );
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
		$data     = [
			'products' => array_column( $products, 'id' ),
			'limits'   => $limits,
			'ratio'    => $shopee['ratio'],
			'looks'    => PictureLooks::VERSION,
			'sharp'    => $sharp,
			'pictures' => $pictures,
			'texts'    => [
				'shopee' => [
					'on'    => self::DIFFER === $state['text'] && $enough && ! $odd,
					'value' => $text,
				],
				'woo'    => [
					'on'    => self::DIFFER === $state['text'] && ! $enough && ! $odd && mb_strlen( $shopee['text'] ) > mb_strlen( Text::to_plain( $main['description'] ) ),
					'value' => $html,
				],
			],
			'names'    => [
				'shopee' => $shopee['name'],
				'woo'    => $main['name'],
			],
			'video'    => [
				'choices'   => $videos,
				'id'        => (int) ( $usable[0]['id'] ?? $videos[0]['id'] ?? 0 ),
				'to_shopee' => 'woo' === $state['video'] && $usable && ! $odd,
				'to_woo'    => 'shopee' === $state['video'] && ! $bundle && ! $shopee['wide'] && ! $odd,
			],
			'state'    => $state,
			'current'  => [
				'shopee' => $shopee,
				'woo'    => $main,
			],
			'now'      => self::prints( $shopee, $main ),
		];
		$data     = self::lead( $data, $lead );
		if ( ! $sure || self::SAME === $state['images'] || self::unread( $data['pictures'] ) ) { // Chưa đọc được ảnh nào thì chưa chắc có trùng không: để người quản trị tự chọn.
			$data['to_shopee'] = false;
			$data['to_woo']    = false;
		}
		return $data;
	}

	/**
	 * Use the pictures of one side for both, or those of both together.
	 *
	 * @param array<string,mixed> $data Draft data.
	 * @param string              $lead shopee, woo or both.
	 * @return array<string,mixed> Order, ticks, and which side is written.
	 */
	public static function lead( array $data, string $lead ): array {
		$wide              = (bool) ( $data['current']['shopee']['wide'] ?? [] );
		$data['lead']      = $lead;
		$data['pictures']  = self::arrange( $data['pictures'], 'both' === $lead ? ( $data['sharp'] ?? 'woo' ) : $lead );
		$data['to_shopee'] = 'both' === $lead || ( 'woo' === $lead && ! $wide );
		$data['to_woo']    = 'woo' !== $lead && ! $wide && count( $data['products'] ) < 2;
		$seen              = [];
		foreach ( $data['pictures'] as $i => &$picture ) {
			$group           = $picture['group'] ?? 'i' . $i;
			$there           = 'both' === $lead || ! empty( $picture['extra'] ) || ( 'woo' === $lead ? $picture['id'] > 0 : '' !== $picture['image'] );
			$picture['twin'] = isset( $seen[ $group ] );
			$picture['on']   = $there && ! $picture['twin'];
			if ( $there ) {
				$seen[ $group ] = true;
			}
		}
		unset( $picture );
		return $data;
	}

	/**
	 * @param array<string,string>|null $image Picture on Shopee.
	 * @param int|null                  $here  Place on the website.
	 * @param int|null                  $there Place on Shopee.
	 * @param array<string,mixed>       $own   Look of the file.
	 * @param array<string,mixed>       $look  Look of the picture on Shopee.
	 * @return array{id:int,image:string,url:string,woo_at:?int,shopee_at:?int,w:int,h:int,sw:int,sh:int,on:bool,twin:bool,sent:bool,frame:bool,extra:bool}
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
			'frame'     => false,
			'extra'     => false,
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
			$out += $picture['on'] && empty( $picture['extra'] ) && ( ( '' === $picture['image'] && ! $picture['w'] ) || ( ! $picture['id'] && ! $picture['sw'] ) ) ? 1 : 0;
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
	 * Give the same number to all pictures of one photo, so that only one of them is used.
	 *
	 * @param array<int,array<string,mixed>>    $pictures Pictures.
	 * @param array<string,array<string,mixed>> $looks    PictureLooks::shopee().
	 * @param array<int,array<string,mixed>>    $own      PictureLooks::woo().
	 * @param callable                          $match    PictureLooks::same().
	 * @return array<int,array<string,mixed>> With group.
	 */
	private static function groups( array $pictures, array $looks, array $own, callable $match ): array {
		$firsts = [];
		foreach ( $pictures as $i => &$picture ) { // Ảnh website đứng trước, nên bên đưa vào so trước luôn là ảnh Shopee nếu có.
			$picture['group'] = $i;
			$look             = $picture['id'] ? ( $own[ $picture['id'] ] ?? [] ) : ( empty( $picture['extra'] ) ? $looks[ $picture['image'] ] ?? [] : [] );
			foreach ( $look ? $firsts : [] as $group => $first ) {
				if ( $match( $look, $first ) ) {
					$picture['group'] = $group;
					break;
				}
			}
			if ( $look && $i === $picture['group'] ) {
				$firsts[ $i ] = $look;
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
				if ( $picture['on'] && empty( $picture['extra'] ) ) { // Ảnh ghép hoặc ảnh lặp của mẫu trang trí chỉ dành cho Shopee.
					$better = Picture::TINY === Picture::grade( $picture['w'], $picture['h'] ) && $picture['sw'] >= self::SHARPER * $picture['w']; // Ảnh web quá nhỏ mà Shopee có bản lớn hơn.
					$theirs = '' !== $picture['image'] && ( $better || self::version( $data, $picture, 'shopee' ) );
					$list[] = $picture['id'] && ! $theirs ? [ 'id' => $picture['id'] ] : [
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
			$ours = $fits && ( self::version( $data, $picture, 'woo' ) || ( empty( $picture['frame'] ) && self::sharper( $picture, $data['ratio'] ) ) );
			if ( '' !== $picture['image'] && ! $ours ) {
				$out[] = [ 'image' => $picture['image'] ];
			} elseif ( $fits ) {
				$out[] = [ 'id' => $picture['id'] ];
			}
		}
		return $out;
	}

	/**
	 * Does the other side get this side's version of a photo that is framed on one side only? With the sets of both sides
	 * put together, each keeps its own.
	 *
	 * @param array<string,mixed> $data    Draft data.
	 * @param array<string,mixed> $picture One of its pictures.
	 * @param string              $side    shopee|woo.
	 */
	private static function version( array $data, array $picture, string $side ): bool {
		return ! empty( $picture['frame'] ) && $side === $data['lead'];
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
	 * @return array<string,mixed> at, user, undo, done, ratio, want (what was there before, only the parts written),
	 *         undone (it put back what was there before a sync, so putting back once more brings the sync back),
	 *         synced (when that sync, or this one, was written, 0 = not known); [] = none.
	 */
	public static function last_write( array $data ): array {
		$done = array_values(
			array_filter(
				(array) ( $data['history'] ?? [] ),
				static function ( array $entry ): bool {
					return ! empty( $entry['done'] );
				}
			)
		);
		if ( ! $done ) {
			return [];
		}
		$last         = $done[0];
		$last['want'] = array_intersect_key( (array) ( $last['want'] ?? [] ), array_flip( (array) $last['done'] ) );
		// Bản trước 0.30.1 không ghi sẵn hai mục này: mỗi lần khôi phục đảo ngược lần ngay trước nó, nên đếm ngược tới lần đồng bộ.
		$turned = false;
		$synced = 0;
		foreach ( $done as $entry ) {
			if ( isset( $entry['undone'] ) ) {
				$turned = $turned !== $entry['undone'];
				$synced = (int) ( $entry['synced'] ?? 0 );
				break;
			}
			if ( empty( $entry['undo'] ) ) {
				$synced = (int) ( $entry['at'] ?? 0 );
				break;
			}
			$turned = ! $turned;
		}
		$last['undone'] = $turned;
		$last['synced'] = $synced;
		return $last;
	}

	/**
	 * Does this finished comparison leave both sides as they were before the sync?
	 *
	 * @param array<string,mixed> $data Draft data.
	 */
	public static function undone( array $data ): bool {
		return ! empty( $data['undo'] ) && ! empty( self::last_write( $data )['undone'] );
	}

	/**
	 * What a finished draft did, for the lists. "Xong" alone hides that a run wrote one platform and not the other.
	 *
	 * @param array<string,mixed> $data Draft data.
	 * @return array{undone:bool,wrote:string[],shopee:bool} wrote: PARTS of the last write; shopee: its pictures there were
	 *                                                      changed by this or an earlier write.
	 */
	public static function told( array $data ): array {
		$wrote = self::last_write( $data )['done'] ?? [];
		$there = isset( $data['before']['shopee_images'] ); // Giữ mãi, còn history chỉ giữ vài lần gần nhất.
		foreach ( (array) ( $data['history'] ?? [] ) as $entry ) {
			$there = $there || in_array( 'shopee_images', (array) ( $entry['done'] ?? [] ), true );
		}
		return [
			'undone' => self::undone( $data ),
			'wrote'  => array_values( (array) $wrote ),
			'shopee' => $there,
		];
	}

	/**
	 * "Shopee: ảnh, mô tả; website: ảnh".
	 *
	 * @param string[] $parts Keys of PARTS.
	 */
	public static function sides_of( array $parts ): string {
		$out = [];
		foreach ( array_intersect_key( self::PARTS, array_flip( $parts ) ) as $label ) {
			[ $what, $where ] = explode( ' trên ', $label );
			$out[ $where ][]  = mb_strtolower( $what );
		}
		foreach ( $out as $where => $list ) {
			$out[ $where ] = $where . ': ' . implode( ', ', $list );
		}
		return implode( '; ', $out );
	}

	/**
	 * What each side has now and will not have any more.
	 *
	 * @param array<string,mixed> $data  Draft data.
	 * @param array<string,mixed> $wants wants().
	 * @return string[]
	 */
	private static function losses( array $data, array $wants ): array {
		$out = [];
		foreach ( [
			'shopee' => [ 'Shopee', 'image', 'id', array_column( $data['current']['shopee']['images'], 'image' ), 'website' ],
			'woo'    => [ 'Website', 'id', 'image', $data['current']['woo']['images'], 'Shopee' ],
		] as $side => [ $name, $key, $other, $now, $from ] ) {
			$list = $wants[ $side . '_images' ] ?? null;
			if ( ! $list ) {
				continue;
			}
			$gone = array_diff( $now, array_column( $list, $key ) );
			$new  = array_column( $list, $other );
			$swap = 0;
			foreach ( $data['pictures'] as $picture ) {
				$swap += $picture['on'] && in_array( $picture[ $key ], $gone, true ) && in_array( $picture[ $other ], $new, true ) ? 1 : 0;
			}
			$does = array_filter( [ $swap ? 'thay ' . $swap . ' ảnh bằng bản của ' . $from : '', count( $gone ) > $swap ? 'bỏ ' . ( count( $gone ) - $swap ) . ' ảnh đang có' : '' ] );
			if ( $does ) {
				$out[] = $name . ' sẽ ' . implode( ' và ', $does ) . '. Khôi phục lại được sau khi ghi.';
			}
		}
		return $out;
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
		$wide   = (array) ( $shopee['wide'] ?? [] );
		$ticked = array_values( array_filter( array_column( $data['pictures'], 'on' ) ) );
		if ( PictureLooks::VERSION !== ( $data['looks'] ?? 0 ) ) {
			$bad[] = 'Bản so sánh này nhận diện ảnh theo cách cũ, có thể nhầm ảnh. Bấm So lại từ đầu.';
		}
		if ( $wide ) {
			$warn[] = 'Bài Shopee này bán cả ' . implode( ', ', $wide ) . ', còn "' . $woo['name'] . '" trên website thì không. Đừng đưa ảnh và bài của các loại đó vào sản phẩm này. Ghép SKU từng phân loại trước, ở Shopee Sync → Ghép 2 sàn → tab So sánh 2 sàn, rồi bấm So lại từ đầu.';
		}
		if ( self::ODD === ( $data['state']['images'] ?? '' ) ) {
			$warn[] = 'Hai bên không chung ảnh nào: có thể SKU đang ghép nhầm "' . $shopee['name'] . '" trên Shopee với "' . $woo['name'] . '" trên website. Nếu là hai sản phẩm khác nhau thì đừng ghi: sửa SKU ở Shopee Sync → Ghép 2 sàn → tab So sánh 2 sàn trước, rồi bấm So lại từ đầu.';
		}
		if ( ( $data['to_shopee'] || $data['to_woo'] ) && ! $ticked ) {
			$bad[] = 'Chưa đánh dấu ảnh nào.';
		}
		if ( ! empty( $shopee['decor'] ) && isset( $wants['shopee_images'] ) ) {
			$warn[] = 'Ảnh trên Shopee đang dùng mẫu trang trí. Muốn đổi ảnh hay đổi mẫu, hãy làm ở Shopee Sync → Ghép 2 sàn → tab Trang trí; ghi từ đây có thể lẫn ảnh có khung với ảnh không khung.';
		}
		$unread = self::unread( $data['pictures'] );
		if ( $unread ) {
			$warn[] = 'Chưa đọc được ' . $unread . ' ảnh nên không biết có trùng với ảnh khác không. Bấm So lại từ đầu; nếu vẫn vậy thì tự bỏ dấu các ảnh trùng trước khi ghi.';
		}
		foreach ( self::losses( $data, $wants ) as $text ) {
			$warn[] = $text;
		}
		if ( ! empty( $data['state']['framed'] ) && array_filter( array_column( $wants['woo_images'] ?? [], 'url' ) ) ) {
			$warn[] = 'Ảnh lấy từ Shopee có khung, logo hoặc chữ chèn. Google Mua sắm không nhận ảnh như vậy: nếu website đang chạy Google Mua sắm thì nên để website giữ ảnh gốc.';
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
