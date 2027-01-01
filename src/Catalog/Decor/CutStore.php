<?php
/**
 * Photos with their background taken away, on plain white, kept in a private bucket next to the ready-made sets. The
 * photos in the media library are never changed; a photo knows its cut-out, or that it has to stay as it is (people
 * wearing the jewellery, pictures with words).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Catalog\Colours;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Catalog\PictureLook;
use Opalina\ShopeeSync\Catalog\ShopeeMedia;
use Opalina\ShopeeSync\Storage\R2;
use Opalina\ShopeeSync\Storage\R2Stores;
use Opalina\ShopeeSync\Support\PhotoException;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class CutStore {

	/** Ảnh tách nền của một tệp trong Thư viện, hoặc dấu "giữ nguyên nền". */
	const META = '_opl_shopee_cut';

	/** Dấu "ảnh đã có chữ, giá hoặc khung", ghi tên tệp được đánh dấu. Tách khỏi META vì ảnh như vậy vẫn có thể có bản tách nền. */
	const WORDS = '_opl_shopee_words';

	/** Bản tách nền Canva vừa làm, chờ người quản trị xem. Bị từ chối thì chỉ còn dấu "no", để không tự gửi lại ảnh đó. */
	const WAIT = '_opl_shopee_cut_wait';

	const FOLDER = 'tach-nen';

	/** Chừa quanh khung AI khoanh, phần của cạnh dài: khung nó khoanh hay hụt một chút. */
	const ROOM = 0.14;

	/** Chỉ lấy một chiếc của đôi: chừa ít hơn, kẻo dính chiếc bên cạnh. */
	const TIGHT = 0.06;

	/** Cạnh dài nhất: lớn hơn thì máy chủ nặng mà ảnh ghép không nét thêm. */
	const MAX_SIDE = 2400;

	/** Bản nhỏ để xem trước trong trang quản trị. */
	const SMALL_SIDE    = 800;
	const SMALL_QUALITY = 82;

	/** Tệp tải lên nặng nhất, ảnh PNG trong suốt cỡ lớn vẫn lọt. */
	const MAX_UPLOAD = 20971520;

	/** Mỗi lần chép ngần này ảnh vào Thư viện: WordPress còn phải tạo các cỡ nhỏ. */
	const COPY_AT_ONCE = 10;

	/** Một bộ ảnh dùng lại cùng vài ảnh tách nền, nên nhớ ngần này tệp vừa đọc. */
	const REMEMBER = 3;

	/** @var array<string,string> Hash => bytes just read from the bucket. */
	private static $read = [];

	/** @var R2Stores */
	private $stores;

	/** @var array<string,R2|null> Bucket => the way to it. */
	private $open = [];

	public function __construct() {
		$this->stores = new R2Stores();
	}

	public function ready(): bool {
		return $this->stores->ready();
	}

	/**
	 * The bucket a file is in.
	 *
	 * @param array<string,mixed> $saved What is remembered of the file.
	 * @return R2|null null = this website has no key to it (any more): the file does not count.
	 */
	private function bucket( array $saved ): ?R2 {
		$id = (string) ( $saved['in'] ?? '' );
		if ( ! array_key_exists( $id, $this->open ) ) {
			$this->open[ $id ] = $this->stores->client( $id );
		}
		return $this->open[ $id ];
	}

	/**
	 * Which photos a file belongs to: "1554-ten.jpg", or "1510+2095+2096-ten.jpg" for one photo that was uploaded three times.
	 *
	 * @return int[] Attachments, [] = the name does not say.
	 */
	public static function photos( string $name ): array {
		return preg_match( '/^(\d{1,10}(?:\+\d{1,10})*)[-_. ]/', $name, $found ) ? array_values( array_unique( array_map( 'intval', explode( '+', $found[1] ) ) ) ) : [];
	}

	/**
	 * What is remembered of a photo. Another file under the same id is another photo.
	 *
	 * @return array<string,mixed>
	 */
	private static function saved( int $photo ): array {
		$saved = get_post_meta( $photo, self::META, true );
		return is_array( $saved ) && ( $saved['of'] ?? '' ) === self::name( $photo ) ? $saved : [];
	}

	private static function name( int $photo ): string {
		return wp_basename( (string) get_attached_file( $photo ) );
	}

	/** Must this photo stay as it is? */
	public static function keeps( int $photo ): bool {
		return ! empty( self::saved( $photo )['keep'] );
	}

	/** Is this photo already a finished design, with words, a price or a frame of its own? */
	public static function worded( int $photo ): bool {
		$name = (string) get_post_meta( $photo, self::WORDS, true );
		return '' !== $name && self::name( $photo ) === $name;
	}

	/**
	 * These photos are finished designs, or are plain photos after all.
	 *
	 * @param int[] $photos Attachments.
	 */
	public static function word( array $photos, bool $on ): void {
		foreach ( $photos as $photo ) {
			if ( $on ) {
				update_post_meta( $photo, self::WORDS, wp_slash( self::name( $photo ) ) );
			} else {
				delete_post_meta( $photo, self::WORDS );
			}
		}
	}

	/**
	 * The cut-out to use for a photo.
	 *
	 * @return array{in:string,path:string,small:string,hash:string,bytes:int,white:array<int,float|int>,at:int}|null white = PictureLook::white().
	 */
	public function of( int $photo ): ?array {
		$saved = self::saved( $photo );
		return isset( $saved['path'] ) && empty( $saved['keep'] ) && $this->bucket( $saved ) ? $saved : null;
	}

	/**
	 * Store the cut-out of a photo. The file before it stays in the bucket: nothing is ever deleted there.
	 *
	 * @param int[]  $photos Attachments that show this same photo.
	 * @param string $bytes  JPG on white, or PNG or WebP with a transparent background.
	 * @throws SyncException When it cannot be used or stored.
	 */
	public function put( array $photos, string $bytes ): void {
		if ( ! $photos ) {
			throw new SyncException( 'Tên tệp phải bắt đầu bằng mã ảnh trong Thư viện, ví dụ 1554-mat-day.jpg.' );
		}
		foreach ( $photos as $photo ) {
			if ( ! wp_attachment_is_image( $photo ) ) {
				throw new SyncException( 'Thư viện không có ảnh nào mã #' . $photo . '.' );
			}
		}
		$cut = $this->store( $photos[0], $bytes );
		foreach ( $photos as $photo ) {
			update_post_meta( $photo, self::META, [ 'of' => self::name( $photo ) ] + $cut );
			delete_post_meta( $photo, self::WAIT );
		}
	}

	/**
	 * @return array{in:string,path:string,small:string,hash:string,bytes:int,white:array<int,float|int>,at:int}
	 * @throws SyncException When it cannot be used or stored.
	 */
	private function store( int $photo, string $bytes ): array {
		$in = $this->stores->pick( StoreFiles::bytes() );
		$r2 = $this->bucket( [ 'in' => $in ] );
		if ( ! $r2 ) {
			throw new SyncException( 'Chưa nối với Cloudflare R2.' );
		}
		[ $bytes, $small, $white ] = self::prepare( $bytes );
		$hash                      = md5( $bytes );
		$name                      = $photo . '-' . rtrim( substr( (string) preg_replace( '/[^a-z0-9-]/', '', sanitize_title( remove_accents( pathinfo( self::name( $photo ), PATHINFO_FILENAME ) ) ) ), 0, 60 ), '-' ) . '-' . substr( $hash, 0, 8 ) . '.jpg';
		$r2->put( self::FOLDER . '/' . $name, $bytes, 'image/jpeg' );
		$r2->put( self::FOLDER . '/nho/' . $name, $small, 'image/jpeg' );
		StoreFiles::grown( $in, strlen( $bytes ) + strlen( $small ) );
		return [
			'in'    => $in,
			'path'  => self::FOLDER . '/' . $name,
			'small' => self::FOLDER . '/nho/' . $name,
			'hash'  => $hash,
			'bytes' => strlen( $bytes ),
			'white' => $white,
			'at'    => time(),
		];
	}

	/* ---------- Chờ duyệt ---------- */

	/**
	 * Keep a cut-out somebody has to look at first.
	 *
	 * @param string $bytes JPG on white, or PNG or WebP with a transparent background.
	 * @throws SyncException When it cannot be used or stored.
	 */
	public function wait( int $photo, string $bytes ): void {
		update_post_meta( $photo, self::WAIT, [ 'of' => self::name( $photo ) ] + $this->store( $photo, $bytes ) );
	}

	/**
	 * @return array<string,mixed> The cut-out that waits, or only "no" when the last one was refused. [] = nothing.
	 */
	public function waiting( int $photo ): array {
		$saved = get_post_meta( $photo, self::WAIT, true );
		return is_array( $saved ) && ( $saved['of'] ?? '' ) === self::name( $photo ) && ( ! empty( $saved['no'] ) || $this->bucket( $saved ) ) ? $saved : [];
	}

	/**
	 * The owner looked at what waits.
	 *
	 * @param int[] $photos Attachments.
	 * @param bool  $good   Use it from now on.
	 * @return int How many there were.
	 */
	public function decide( array $photos, bool $good ): int {
		$done = 0;
		foreach ( $photos as $photo ) {
			$wait = $this->waiting( $photo );
			if ( ! isset( $wait['path'] ) ) {
				continue;
			}
			if ( $good ) {
				update_post_meta( $photo, self::META, $wait );
				delete_post_meta( $photo, self::WAIT );
			} else {
				self::refuse( $photo );
			}
			++$done;
		}
		return $done;
	}

	/** Do not cut this photo out again by itself. */
	public static function refuse( int $photo ): void {
		update_post_meta(
			$photo,
			self::WAIT,
			[
				'of' => self::name( $photo ),
				'no' => 1,
			]
		);
	}

	/** Address of a cut-out that waits, for the owner's browser. */
	public function waiting_link( int $photo, bool $small ): string {
		$wait = $this->waiting( $photo );
		$r2   = isset( $wait['path'] ) ? $this->bucket( $wait ) : null;
		return $r2 ? $r2->link( $small ? $wait['small'] : $wait['path'] ) : '';
	}

	/**
	 * The photo itself as a plain JPG: upright, in ordinary colours, not larger than this. Made of the best file there is.
	 *
	 * @param int                                         $most Longest side.
	 * @param array{0:float,1:float,2:float,3:float}|null $box  Only this part, PhotoRole::box(), with some room around it.
	 * @param bool                                        $tight As little around it as possible.
	 * @throws SyncException When it cannot be read.
	 */
	public static function sheet( int $photo, int $most, ?array $box = null, bool $tight = false ): string {
		$path  = Picture::source( $photo );
		$bytes = '' !== $path && is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		$info  = Picture::info( $bytes );
		if ( ! $info || ! in_array( (int) $info[2], Picture::READABLE, true ) ) {
			throw new PhotoException( 'Không đọc được tệp của ảnh #' . $photo . '.' );
		}
		wp_raise_memory_limit( 'image' );
		$turn = Picture::orientation( $bytes, (int) $info[2] );
		Picture::need_memory( Picture::weight( $info, $turn ) + $most ** 2 );
		$picture = Picture::read( $bytes, $turn );
		if ( ! $picture ) {
			throw new PhotoException( 'Không đọc được tệp của ảnh #' . $photo . '.' );
		}
		if ( $box ) {
			[ $left, $top, $width, $height ] = $tight ? self::tight( imagesx( $picture ), imagesy( $picture ), $box ) : self::window( imagesx( $picture ), imagesy( $picture ), $box );

			$scale  = min( 1.0, $most / max( $width, $height ) );
			$canvas = Picture::canvas( (int) round( $width * $scale ), (int) round( $height * $scale ), [ 255, 255, 255 ] );
			imagecopyresampled( $canvas, $picture, 0, 0, $left, $top, imagesx( $canvas ), imagesy( $canvas ), $width, $height );
		} else {
			$canvas = self::scaled( $picture, $most );
		}
		unset( $picture );
		Colours::fix( $canvas, Colours::of( $bytes ) );
		return Picture::jpeg( $canvas );
	}

	/**
	 * The part of a photo around a box: with room on all sides, because nobody draws a box exactly, and square as far as the
	 * photo allows.
	 *
	 * @param array{0:float,1:float,2:float,3:float} $box PhotoRole::box().
	 * @return array{0:int,1:int,2:int,3:int} Left, top, width, height in px.
	 */
	public static function window( int $width, int $height, array $box ): array {
		$side = ( 1 + 2 * self::ROOM ) * max( ( $box[2] - $box[0] ) * $width, ( $box[3] - $box[1] ) * $height );
		$out  = [];
		foreach ( [ $width, $height ] as $i => $most ) {
			$long          = (int) round( min( $side, $most ) );
			$out[ $i ]     = (int) round( max( 0, min( $most - $long, ( $box[ $i ] + $box[ $i + 2 ] ) / 2 * $most - $long / 2 ) ) );
			$out[ $i + 2 ] = $long;
		}
		return [ $out[0], $out[1], $out[2], $out[3] ];
	}

	/**
	 * One piece of a pair: not square, or the other one is in the picture again.
	 *
	 * @param array{0:float,1:float,2:float,3:float} $box PhotoRole::box().
	 * @return array{0:int,1:int,2:int,3:int} Left, top, width, height in px.
	 */
	public static function tight( int $width, int $height, array $box ): array {
		$out = [];
		foreach ( [ $width, $height ] as $i => $most ) {
			$room          = self::TIGHT * ( $box[ $i + 2 ] - $box[ $i ] );
			$out[ $i ]     = (int) round( max( 0.0, $box[ $i ] - $room ) * $most );
			$out[ $i + 2 ] = max( 1, (int) round( min( 1.0, $box[ $i + 2 ] + $room ) * $most ) - $out[ $i ] );
		}
		return [ $out[0], $out[1], $out[2], $out[3] ];
	}

	/* ---------- Ảnh đang dùng ---------- */

	/**
	 * Check a cut-out and bring it into shape: a JPG on white, not too large, not too heavy.
	 *
	 * @return array{0:string,1:string,2:array<int,float|int>} JPG, small JPG, PictureLook::white().
	 * @throws SyncException When it is not a cut-out.
	 */
	public static function prepare( string $bytes ): array {
		$info = Picture::info( $bytes );
		if ( ! $info || ! in_array( (int) $info[2], Picture::READABLE, true ) ) {
			throw new PhotoException( 'Tệp không phải ảnh JPG, PNG hay WebP.' );
		}
		if ( Picture::TINY === Picture::grade( (int) $info[0], (int) $info[1] ) ) {
			throw new PhotoException( 'Ảnh chỉ có ' . $info[0] . '×' . $info[1] . ' px, cần ít nhất ' . Picture::MIN_SIDE . ' px.' );
		}
		wp_raise_memory_limit( 'image' );
		$look  = PictureLook::of( $bytes );
		$white = $look ? PictureLook::white( $look ) : null;
		if ( ! $look || ! $white ) {
			throw new PhotoException( 'Nền ảnh chưa trắng trơn. Cần ảnh PNG đã tách nền, hoặc ảnh JPG nền trắng.' );
		}
		$turn = Picture::orientation( $bytes, (int) $info[2] );
		Picture::need_memory( Picture::weight( $info, $turn ) + self::MAX_SIDE ** 2 );
		$picture = Picture::read( $bytes, $turn );
		if ( ! $picture ) {
			throw new PhotoException( 'Không đọc được ảnh này.' );
		}
		$wide = Colours::of( $bytes );
		if ( IMAGETYPE_JPEG !== (int) $info[2] || $turn > 1 || $wide || strlen( $bytes ) > Picture::MAX_BYTES || max( $look['w'], $look['h'] ) > self::MAX_SIDE ) {
			$canvas = self::scaled( $picture, self::MAX_SIDE );
			Colours::fix( $canvas, $wide );
			$bytes = Picture::jpeg( $canvas );
			unset( $canvas );
		}
		$small = self::scaled( $picture, self::SMALL_SIDE );
		Colours::fix( $small, $wide );
		ob_start();
		imagejpeg( $small, null, self::SMALL_QUALITY );
		return [ $bytes, (string) ob_get_clean(), $white ];
	}

	/**
	 * @param resource $picture Picture.
	 * @return resource A copy that is not larger than this.
	 */
	private static function scaled( $picture, int $most ) {
		$width  = imagesx( $picture );
		$height = imagesy( $picture );
		$scale  = min( 1.0, $most / max( $width, $height ) );
		$copy   = Picture::canvas( (int) round( $width * $scale ), (int) round( $height * $scale ), [ 255, 255, 255 ] );
		imagecopyresampled( $copy, $picture, 0, 0, 0, 0, imagesx( $copy ), imagesy( $copy ), $width, $height );
		return $copy;
	}

	/**
	 * The cut-out a picture was planned with.
	 *
	 * @param string $hash The one the owner saw.
	 * @return string JPG.
	 * @throws SyncException When it cannot be read, or is another one by now.
	 */
	public function bytes( int $photo, string $hash ): string {
		if ( isset( self::$read[ $hash ] ) ) {
			return self::$read[ $hash ];
		}
		$cut = $this->of( $photo );
		$r2  = $cut ? $this->bucket( $cut ) : null;
		if ( ! $cut || ! $r2 || $cut['hash'] !== $hash ) {
			throw new SyncException( 'ảnh tách nền của ảnh #' . $photo . ' vừa được thay hoặc không còn dùng. Xem lại rồi đổi lại.' );
		}
		$bytes = $r2->get( $cut['path'] );
		if ( md5( $bytes ) !== $hash ) {
			throw new SyncException( 'ảnh tách nền của ảnh #' . $photo . ' trong kho không còn đúng như lúc cất. Tải ảnh đó lên lại.' );
		}
		self::$read = array_slice( [ $hash => $bytes ] + self::$read, 0, self::REMEMBER, true );
		return $bytes;
	}

	/**
	 * Address for the owner's browser.
	 *
	 * @param bool $small The one for previews.
	 */
	public function link( int $photo, bool $small ): string {
		$cut = $this->of( $photo );
		$r2  = $cut ? $this->bucket( $cut ) : null;
		return $r2 ? $r2->link( $small ? $cut['small'] : $cut['path'] ) : '';
	}

	/**
	 * These photos stay as they are, or may have a cut-out again. One that was made before comes back.
	 *
	 * @param int[] $photos Attachments.
	 */
	public static function keep( array $photos, bool $keep ): void {
		foreach ( $photos as $photo ) {
			$saved = self::saved( $photo );
			unset( $saved['keep'] );
			if ( $keep ) {
				$saved = [
					'of'   => self::name( $photo ),
					'keep' => 1,
				] + $saved;
			}
			if ( isset( $saved['keep'] ) || isset( $saved['path'] ) ) {
				update_post_meta( $photo, self::META, $saved );
			} else {
				delete_post_meta( $photo, self::META );
			}
		}
	}

	/**
	 * The cut-out as a file of the media library, without frame or words, to use anywhere on the website. Made once.
	 *
	 * @return int Attachment id.
	 * @throws SyncException When it cannot be made.
	 */
	public function copy( int $photo ): int {
		$cut = $this->of( $photo );
		if ( ! $cut ) {
			throw new SyncException( 'Ảnh #' . $photo . ' chưa có ảnh tách nền.' );
		}
		$known = (int) ( $cut['file'] ?? 0 );
		if ( $known && wp_attachment_is_image( $known ) && is_readable( (string) get_attached_file( $known ) ) ) {
			return $known;
		}
		$bytes = $this->bytes( $photo, $cut['hash'] );
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = wp_tempnam( 'opl-tach-nen' );
		file_put_contents( $tmp, Picture::lighter( $bytes ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temporary file.
		$name  = pathinfo( self::name( $photo ), PATHINFO_FILENAME );
		$title = get_the_title( $photo );
		$id    = ShopeeMedia::store_as_is( $tmp, sanitize_file_name( $name . '-tach-nen.jpg' ), 0, '' !== $title ? $title . ' (tách nền)' : $name, 'không chép được ảnh' );
		update_post_meta( $id, '_wp_attachment_image_alt', (string) get_post_meta( $photo, '_wp_attachment_image_alt', true ) );
		update_post_meta( $photo, self::META, [ 'file' => $id ] + self::saved( $photo ) );
		return $id;
	}
}
