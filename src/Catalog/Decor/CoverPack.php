<?php
/**
 * Every picture of a set of covers in one file to download: three pictures for each place in the shop, in every size
 * Shopee takes, with the words of the owner.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Export\Zip;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class CoverPack {

	/** Loại ảnh => tên thư mục trong tệp nén, cũng là một phần tên tệp. */
	const FOLDERS = [
		Frames::WIDE   => 'banner-ngang',
		Frames::SQUARE => 'banner-vuong',
		Frames::SHOP   => 'anh-bia',
		Frames::CARD   => 'tab-san-pham',
	];

	/** Name of the file with the whole set. */
	public static function zip_name( string $name ): string {
		return 'opalina-' . sanitize_title( remove_accents( $name ) ) . '.zip';
	}

	/**
	 * What a picture is called once downloaded: which set, which of its pictures, for what, how large.
	 *
	 * @param string                           $name  Name of the set.
	 * @param int                              $shot  Frames::shots() key.
	 * @param array{kind:string,w:int,h:int}   $place Where it goes: DecorCovers::PLACES.
	 */
	public static function file_name( string $name, int $shot, array $place ): string {
		return 'opalina-' . sanitize_title( remove_accents( $name ) ) . '-' . ( self::FOLDERS[ $place['kind'] ] ?? $place['kind'] ) . '-' . $shot . '-' . $place['w'] . 'x' . $place['h'] . '.jpg';
	}

	/**
	 * @param array<string,mixed>                                                     $cover  Frames::covers() entry.
	 * @param array<int,string[]>                                                     $words  Frames::shots() key => words, DecorConfig::labels().
	 * @param array<string,array{kind:string,w:int,h:int,most:int,for:string}>        $places DecorCovers::PLACES.
	 * @return string ZIP.
	 * @throws SyncException When a picture cannot be made.
	 */
	public static function build( array $cover, array $words, array $places ): string {
		$zip  = new Zip();
		$list = [];
		foreach ( Frames::shots( $cover ) as $shot => $one ) {
			foreach ( self::FOLDERS as $kind => $folder ) {
				$drawn = DecorStore::cover( $one['kinds'][ $kind ], $words[ $shot ] ?? $one['banner'] ); // Vẽ một lần, rồi thu về từng cỡ.
				foreach ( $places as $place ) {
					if ( $kind === $place['kind'] ) {
						$zip->add( $folder . '/' . self::file_name( $cover['name'], $shot, $place ), Picture::sized( $drawn, $place['w'], $place['most'] ) );
						$list[ $folder . ', cỡ ' . $place['w'] . 'x' . $place['h'] ] = $place['for'];
					}
				}
			}
		}
		$zip->add( 'doc-truoc.txt', self::note( $cover['name'], $list ) );
		return $zip->finish();
	}

	/**
	 * What each folder is for, for whoever opens the file later.
	 *
	 * @param array<string,string> $list Folder and size => where it goes.
	 */
	private static function note( string $name, array $list ): string {
		$lines = [ 'Bộ ảnh bìa ' . $name . ', trang sức Opalina', '', 'Mỗi thư mục có ba ảnh khác nhau, đánh số 1, 2, 3. Đưa lên trong Kênh Người Bán, trang Trang trí shop:' ];
		foreach ( $list as $what => $for ) {
			$lines[] = '- ' . $what . ': ' . $for;
		}
		return "\xEF\xBB\xBF" . implode( "\r\n", array_merge( $lines, [ '', 'Mỗi tệp đã đúng cỡ và nhẹ hơn mức Shopee nhận, không cần chỉnh lại.', '' ] ) );
	}
}
