<?php
/**
 * What a product says about its pictures once they are finished illustrations: the sentences that promise photos taken by
 * the shop are no longer true and change together with the pictures. Only these known sentences are touched.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

defined( 'ABSPATH' ) || exit;

final class ReadyWords {

	/** Câu ở mục Cam kết trên website. */
	const PROMISE = '/Sản phẩm y hình, do Opalina tự chụp trên mẫu thật\./u';

	/** Câu trả lời "Sản phẩm thật có giống ảnh không?" trên website. */
	const ANSWER = '/Toàn bộ ảnh trên trang là ảnh do Opalina tự chụp trên mẫu thật, không dùng ảnh dựng\. Màu sắc hiển thị có thể chênh nhẹ tùy màn hình của mỗi thiết bị\. Opalina cam kết giao đúng sản phẩm như mô tả và hình ảnh\./u';

	/** Câu trong bài Shopee, có ba cách viết. */
	const SHOPEE = '/(?:Ảnh do shop|Toàn bộ ảnh do Opalina) tự chụp trên mẫu thật, màu(?: sắc| hiển thị)? có thể chênh nhẹ tùy(?: ánh sáng và)? màn hình\./u';

	/** Còn chữ này thì bài vẫn nói sai về ảnh. */
	const WRONG = '/tự chụp|không dùng ảnh dựng/iu';

	/** Có trong mọi câu mới. */
	const NEW = 'inh họa, dựng theo mẫu thật';

	/** Đá thiên nhiên: mỗi viên một sắc. */
	const NATURAL = [ 'da', DecorConfig::MIXED ];

	/** "bông tai", as the name says it. */
	private static function noun( string $name ): string {
		return preg_match( '/' . implode( '|', NineSet::TYPES ) . '/u', mb_strtolower( $name ), $found ) ? $found[0] : 'sản phẩm';
	}

	/**
	 * @param string $html Description on the website.
	 * @param string $line One of DecorConfig::LINES.
	 */
	public static function woo( string $html, string $name, string $line ): string {
		$noun = self::noun( $name );
		$tone = in_array( $line, self::NATURAL, true ) ? 'Đá thiên nhiên mỗi viên một sắc, nên màu có thể chênh nhẹ so với ảnh và tùy màn hình.' : 'Màu có thể chênh nhẹ so với ảnh, tùy ánh sáng và màn hình.';
		return (string) preg_replace(
			[ self::PROMISE, self::ANSWER ],
			[
				'Giao đúng mẫu ' . $noun . ' trong ảnh. Ảnh trên trang là ảnh minh họa, dựng theo mẫu thật.',
				'Ảnh trên trang là ảnh minh họa, dựng theo mẫu thật. ' . $tone . ' Món trong ảnh gói quà chỉ minh họa cách gói. Opalina cam kết giao đúng mẫu ' . $noun . ' như mô tả.',
			],
			$html
		);
	}

	/**
	 * @param string $text Description on Shopee.
	 * @param string $line One of DecorConfig::LINES.
	 * @param int    $most Longest description Shopee takes. A text that is as long already gets a shorter sentence.
	 */
	public static function shopee( string $text, string $line, int $most ): string {
		$tone = 'Màu có thể chênh nhẹ tùy ' . ( in_array( $line, self::NATURAL, true ) ? 'viên đá' : 'ánh sáng' ) . ' và màn hình.';
		$full = (string) preg_replace( self::SHOPEE, 'Ảnh trong bài là ảnh minh họa, dựng theo mẫu thật. ' . $tone . ' Món trong ảnh gói quà chỉ minh họa cách gói.', $text );
		return mb_strlen( $full ) <= $most ? $full : (string) preg_replace( self::SHOPEE, 'Ảnh minh họa, dựng theo mẫu thật. ' . $tone, $text );
	}

	/** Does the text say the pictures are illustrations? */
	public static function told( string $text ): bool {
		return false !== strpos( $text, self::NEW );
	}

	/** Does the text still say the shop took these pictures? */
	public static function wrong( string $text ): bool {
		return 1 === preg_match( self::WRONG, $text );
	}
}
