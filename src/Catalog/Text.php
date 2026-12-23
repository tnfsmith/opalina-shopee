<?php
/**
 * Text helpers of the catalogue (pure functions): compare Vietnamese product names, turn the website's HTML into
 * Shopee's plain text and back, and Shopee's rules for names and descriptions.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

defined( 'ABSPATH' ) || exit;

final class Text {

	const LETTERS = [
		'a' => 'àáạảãâầấậẩẫăằắặẳẵ',
		'e' => 'èéẹẻẽêềếệểễ',
		'i' => 'ìíịỉĩ',
		'o' => 'òóọỏõôồốộổỗơờớợởỡ',
		'u' => 'ùúụủũưừứựửữ',
		'y' => 'ỳýỵỷỹ',
		'd' => 'đ',
	];

	/** Từ có ở hầu hết tên sản phẩm của shop: không giúp phân biệt hai sản phẩm. */
	const COMMON_WORDS = [ 'opalina', 'bac', 's925', '925', 'xi', 'bach', 'kim', 'cao', 'cap', 'chinh', 'hang', 'nu', 'cho', 'va', 'voi', 'kem', 'trang', 'suc', 'thoi', 'qua', 'tang', 'li', 'ly', 'mm', 'cm' ];

	/** Cụm từ Shopee không cho đặt trong tên sản phẩm. */
	const BANNED_IN_NAME = [ 'sản phẩm hot', 'bán chạy', 'giảm giá', 'khuyến mãi', 'miễn phí vận chuyển', 'freeship', 'free ship', 'sale', 'rẻ nhất', 'tốt nhất', 'đẹp nhất', 'duy nhất', 'số 1', 'hàng đầu', 'hot hit' ];

	const MAX_HASHTAGS = 18;

	/** Lower case, no accents, words separated by one space. */
	public static function fold( string $text ): string {
		return trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', self::plain( $text ) ) );
	}

	/**
	 * Whether a search box finds this text. An id may be typed the way the pages write it: "#1542", "Website #1542",
	 * "Shopee 55263313534".
	 *
	 * @param string $text Names, SKUs and ids of one row.
	 */
	public static function finds( string $search, string $text ): bool {
		$search = (string) preg_replace( '/^(?:website|woo|shopee|id) (?=\d+$)/', '', self::fold( $search ) );
		return '' === $search || false !== strpos( self::fold( $text ), $search );
	}

	/** Lower case without accents, punctuation kept. */
	private static function plain( string $text ): string {
		static $map = null;
		if ( null === $map ) {
			$map = [];
			foreach ( self::LETTERS as $plain => $letters ) {
				foreach ( (array) preg_split( '//u', $letters, -1, PREG_SPLIT_NO_EMPTY ) as $letter ) {
					$map[ (string) $letter ] = $plain;
				}
			}
		}
		return (string) preg_replace( '/\p{Mn}+/u', '', strtr( mb_strtolower( $text ), $map ) );
	}

	/** How alike two product names are, 0–1. Names that state different sizes are never called alike. */
	public static function score( string $a, string $b ): float {
		$wa = self::words( $a );
		$wb = self::words( $b );
		if ( ! $wa || ! $wb ) {
			return 0.0;
		}
		$score = 2 * count( array_intersect( $wa, $wb ) ) / ( count( $wa ) + count( $wb ) );
		return $score > 0.4 && self::sizes_differ( $a, $b ) ? $score * 0.6 : $score;
	}

	/** How much of two long texts is the same, 0–1, by their runs of three words; layout and punctuation do not count. */
	public static function alike( string $a, string $b ): float {
		$runs = static function ( string $text ): array {
			$words = self::filled( explode( ' ', self::fold( $text ) ) );
			$words = array_values( $words );
			$out   = [];
			for ( $i = 0, $last = max( 1, count( $words ) - 2 ); $i < $last; $i++ ) {
				$out[ implode( ' ', array_slice( $words, $i, 3 ) ) ] = true;
			}
			return $words ? $out : [];
		};
		$ra   = $runs( $a );
		$rb   = $runs( $b );
		return $ra && $rb ? 2 * count( array_intersect_key( $ra, $rb ) ) / ( count( $ra ) + count( $rb ) ) : ( $ra || $rb ? 0.0 : 1.0 );
	}

	/**
	 * @return string[] Distinct words that tell products apart.
	 */
	private static function words( string $text ): array {
		static $known = []; // Trang so sánh chấm điểm mọi cặp tên: mỗi tên chỉ tách một lần.
		if ( ! isset( $known[ $text ] ) ) {
			$known          = count( $known ) > 5000 ? [] : $known;
			$known[ $text ] = array_values( array_unique( array_diff( self::filled( explode( ' ', self::fold( $text ) ) ), self::COMMON_WORDS ) ) );
		}
		return $known[ $text ];
	}

	/**
	 * Sizes written in a name: "6 Li", "6mm" and "6 ly" are the same.
	 *
	 * @return string[] Such as 6mm, 42cm, 1.5ct.
	 */
	public static function sizes( string $text ): array {
		preg_match_all( '/(\d+(?:[.,]\d+)?)\s*(?:[x×-]\s*(\d+(?:[.,]\d+)?)\s*)?(li|ly|mm|cm|carat|ct)\b/u', self::plain( $text ), $found, PREG_SET_ORDER );
		$units = [
			'li'    => 'mm',
			'ly'    => 'mm',
			'carat' => 'ct',
		];
		$out   = [];
		foreach ( $found as $m ) {
			foreach ( [ $m[1], $m[2] ] as $number ) {
				if ( '' !== $number ) {
					$out[] = (float) str_replace( ',', '.', $number ) . ( $units[ $m[3] ] ?? $m[3] );
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Both texts state a size in the same unit, and no size is shared. */
	public static function sizes_differ( string $a, string $b ): bool {
		$sa = self::sizes( $a );
		$sb = self::sizes( $b );
		foreach ( [ 'mm', 'ct' ] as $unit ) {
			$in_unit = static function ( string $size ) use ( $unit ): bool {
				return substr( $size, -2 ) === $unit;
			};
			$ua      = array_filter( $sa, $in_unit );
			$ub      = array_filter( $sb, $in_unit );
			if ( $ua && $ub && ! array_intersect( $ua, $ub ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The texts that are not empty, keys kept.
	 *
	 * @param array<int|string,mixed> $texts Texts.
	 * @return array<int|string,mixed>
	 */
	public static function filled( array $texts ): array {
		return array_filter(
			$texts,
			static function ( $text ): bool {
				return '' !== (string) $text;
			}
		);
	}

	/** Cut at a word, never in the middle of one. */
	public static function clip( string $text, int $max ): string {
		$text = trim( $text );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $max + 1 );
		$space = mb_strrpos( $cut, ' ' );
		return rtrim( mb_substr( $cut, 0, false !== $space && $space > $max / 2 ? $space : $max ), " \t\n,;:-–|+(" );
	}

	/* ---------- HTML ↔ chữ thường ---------- */

	/** The website's HTML as plain text: headings on their own line, list items with a dash. */
	public static function to_plain( string $html ): string {
		$html = (string) preg_replace( '#<(script|style)\b.*?</\1>#is', '', $html );
		$html = (string) preg_replace( '/\s+/u', ' ', $html );
		$html = (string) preg_replace( '#\s*<br\s*/?>\s*#i', "\n", $html );
		$html = (string) preg_replace( '#\s*</(p|div|h[1-6]|ul|ol|table|tr)>\s*#i', "\n", $html );
		$html = (string) preg_replace( '#\s*<(ul|ol)\b[^>]*>\s*#i', "\n", $html );
		$html = (string) preg_replace( '#\s*<li\b[^>]*>\s*#i', "\n- ", $html );
		$html = (string) preg_replace( '#\s*<h[1-6]\b[^>]*>\s*#i', "\n\n", $html );
		$text = html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- pure function, script and style are gone already.
		$text = str_replace( "\u{00A0}", ' ', $text );
		$text = (string) preg_replace( '/[ \t]+/u', ' ', $text );
		$text = (string) preg_replace( '/ *\n */u', "\n", $text );
		return trim( (string) preg_replace( '/\n{3,}/', "\n\n", $text ) );
	}

	/** Plain text as simple HTML: paragraphs, lists, headings for short lines that announce something. */
	public static function to_html( string $text ): string {
		$out = '';
		/** @var string[] $list */
		$list = [];
		/** @var string[] $para */
		$para = [];
		$end  = static function () use ( &$out, &$list, &$para ): void {
			if ( $para ) {
				$out .= '<p>' . implode( '<br>', $para ) . "</p>\n";
			}
			if ( $list ) {
				$out .= "<ul>\n<li>" . implode( "</li>\n<li>", $list ) . "</li>\n</ul>\n";
			}
			$para = [];
			$list = [];
		};
		foreach ( (array) preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line ) {
				$end();
				continue;
			}
			if ( preg_match( '/^(?:[-–•*+✓✔►▪●·]|\d{1,2}[.)])\s*(.+)$/u', $line, $m ) && ! preg_match( '/^\d+[.,]\d/', $line ) ) {
				if ( $para ) {
					$end();
				}
				$list[] = self::escape( $m[1] );
				continue;
			}
			if ( $list ) {
				$end();
			}
			if ( self::is_heading( $line ) ) {
				$end();
				$out .= '<h3>' . self::escape( rtrim( $line, ': ' ) ) . "</h3>\n";
				continue;
			}
			$para[] = self::escape( $line );
		}
		$end();
		return trim( $out );
	}

	private static function is_heading( string $line ): bool {
		if ( mb_strlen( $line ) > 80 || false !== strpos( $line, '#' ) ) {
			return false;
		}
		return ':' === substr( $line, -1 ) || ( mb_strlen( $line ) > 5 && mb_strtoupper( $line ) === $line && mb_strtolower( $line ) !== $line );
	}

	public static function escape( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8', false );
	}

	/**
	 * Parts of a product description, split at its h2/h3 headings.
	 *
	 * @return array<int,array{title:string,html:string}> html includes the heading; the first part may have no title.
	 */
	public static function sections( string $html ): array {
		$out = [];
		foreach ( (array) preg_split( '/(?=<h[23]\b)/i', $html ) as $part ) {
			$part = trim( (string) $part );
			if ( '' === $part ) {
				continue;
			}
			$title = preg_match( '#^<h[23][^>]*>(.*?)</h[23]>#is', $part, $m ) ? trim( html_entity_decode( strip_tags( $m[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- pure function.
			$out[] = [
				'title' => $title,
				'html'  => $part,
			];
		}
		return $out;
	}

	/* ---------- Quy định của Shopee ---------- */

	/** Remove what Shopee punishes in a description: links, phone numbers, e-mail addresses, too many hashtags. */
	public static function clean_for_shopee( string $text ): string {
		$text = (string) preg_replace( '#\b(?:https?://|www\.)\S+#iu', '', $text );
		$text = (string) preg_replace( '/[\w.+-]+@[\w-]+\.[\w.-]+/u', '', $text );
		$text = (string) preg_replace( '/\b(?:[a-z0-9-]+\.)+(?:vn|com|net|shop|store)\b(?:\/\S*)?/iu', '', $text );
		$text = (string) preg_replace( '/(?<!\d)(?:\+?84|0)(?:[ .\-]?\d){8,9}(?!\d)/u', '', $text );
		$kept = 0;
		$text = (string) preg_replace_callback(
			'/(?<!\S)#[\p{L}\p{N}_]+/u',
			static function ( array $m ) use ( &$kept ): string {
				return ++$kept > self::MAX_HASHTAGS ? '' : $m[0];
			},
			$text
		);
		$text = (string) preg_replace( '/[ \t]+/u', ' ', $text );
		$text = (string) preg_replace( '/ *\n */u', "\n", $text );
		return trim( (string) preg_replace( '/\n{3,}/', "\n\n", $text ) );
	}

	/** Characters Shopee does not accept in a name, and repeated spaces, removed. */
	public static function clean_name( string $name ): string {
		$name = (string) preg_replace( '/^\s*(?:[\[【(][^\])】]*[\])】]\s*)+/u', '', $name );
		$name = (string) preg_replace( '/[^\p{L}\p{M}\p{N}\s.,\/()&%+:"\'’–-]/u', ' ', $name );
		return trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
	}

	/**
	 * @return string[] What is wrong with a Shopee product name.
	 */
	public static function name_problems( string $name, int $min, int $max ): array {
		$out    = [];
		$length = mb_strlen( $name );
		if ( $length < $min || $length > $max ) {
			$out[] = 'Tên Shopee dài ' . $length . ' ký tự, phải từ ' . $min . ' đến ' . $max . '.';
		}
		$lower = ' ' . mb_strtolower( $name ) . ' ';
		foreach ( self::BANNED_IN_NAME as $phrase ) {
			if ( preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $phrase, '/' ) . '(?![\p{L}\p{N}])/u', $lower ) ) {
				$out[] = 'Tên Shopee không được có cụm "' . $phrase . '".';
			}
		}
		if ( self::clean_name( $name ) !== trim( $name ) ) {
			$out[] = 'Tên Shopee có ký tự đặc biệt hoặc khoảng trắng thừa.';
		}
		if ( $length > 15 && mb_strtoupper( $name ) === $name ) {
			$out[] = 'Tên Shopee không được viết hoa toàn bộ.';
		}
		foreach ( array_count_values( self::filled( explode( ' ', self::fold( $name ) ) ) ) as $word => $times ) {
			if ( $times > 3 && strlen( (string) $word ) > 1 ) {
				$out[] = 'Từ "' . $word . '" lặp ' . $times . ' lần trong tên (tối đa 3).';
			}
		}
		return $out;
	}
}
