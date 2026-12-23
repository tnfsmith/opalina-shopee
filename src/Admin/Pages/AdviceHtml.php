<?php
/**
 * Small pieces shared by the parts of "Quảng cáo → Đề xuất". Every method returns escaped, ready-to-print HTML, except
 * day().
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Ads\AdsFit;
use Opalina\ShopeeSync\Ads\AdsMetrics;
use Opalina\ShopeeSync\Ads\AdsReport;

defined( 'ABSPATH' ) || exit;

final class AdviceHtml {

	/**
	 * Numbers a statement rests on, each looked up by the plugin.
	 *
	 * @param array<int,array{path:string,text:string}> $rows AdsEvidence::collect().
	 */
	public static function evidence( array $rows ): string {
		$out = '';
		foreach ( $rows as $row ) {
			$out .= '<li title="' . esc_attr( $row['path'] ) . '">' . esc_html( $row['text'] ) . '</li>';
		}
		return '' !== $out ? '<ul class="opl-evidence">' . $out . '</ul>' : '';
	}

	/**
	 * Web pages the AI cited, all of them found by the search.
	 *
	 * @param array<int,array{url:string,title:string}> $rows Sources.
	 */
	public static function sources( array $rows ): string {
		$out = [];
		foreach ( $rows as $row ) {
			$host  = (string) wp_parse_url( (string) $row['url'], PHP_URL_HOST );
			$out[] = '<a href="' . esc_url( (string) $row['url'] ) . '" target="_blank" rel="noopener noreferrer nofollow" title="' . esc_attr( (string) $row['title'] ) . '">' . esc_html( '' !== $host ? (string) preg_replace( '/^www\./', '', $host ) : (string) $row['title'] ) . '</a>';
		}
		return $out ? '<p class="opl-sources">Nguồn: ' . implode( ' · ', $out ) . '</p>' : '';
	}

	/**
	 * The same from addresses only.
	 *
	 * @param mixed                $urls   Addresses.
	 * @param array<string,string> $titles Address => title.
	 */
	public static function pages( $urls, array $titles ): string {
		$rows = [];
		foreach ( is_array( $urls ) ? $urls : [] as $url ) {
			if ( is_string( $url ) && '' !== $url ) {
				$rows[] = [
					'url'   => $url,
					'title' => (string) ( $titles[ $url ] ?? '' ),
				];
			}
		}
		return self::sources( $rows );
	}

	/**
	 * "Căn cứ", folded.
	 *
	 * @param array<string,mixed> $row Row with evidence and sources.
	 */
	public static function proof( array $row ): string {
		$html = self::evidence( (array) ( $row['evidence'] ?? [] ) ) . self::sources( (array) ( $row['sources'] ?? [] ) );
		return '' !== $html ? '<details class="opl-proof"><summary>Căn cứ</summary>' . $html . '</details>' : '';
	}

	/** The first letter in upper case. */
	public static function first_up( string $text ): string {
		return mb_strtoupper( mb_substr( $text, 0, 1 ) ) . mb_substr( $text, 1 );
	}

	/** Badge of how sure the AI is. */
	public static function confidence( string $level ): string {
		$known = AdsFit::CONFIDENCE[ $level ] ?? null;
		return $known ? Html::badge( 'Độ tin cậy: ' . $known[0], $known[1] ) : '';
	}

	/**
	 * Badge of what to do with a campaign. A campaign that has ended cannot be stopped again: it is left off.
	 *
	 * @param string $verdict AdsReport::VERDICTS key, or what an older report wrote.
	 * @param string $status  Campaign status, '' = unknown.
	 */
	public static function verdict( string $verdict, string $status ): string {
		$key = AdsReport::verdict( $verdict );
		if ( 'stop' === $key && in_array( $status, [ 'ended', 'closed', 'deleted' ], true ) ) {
			$key = 'off';
		}
		if ( '' === $key ) {
			return '' !== $verdict ? Html::badge( $verdict, 'muted' ) : '';
		}
		return AdsPage::verdict_badge( $key );
	}

	/**
	 * A label with a colour out of a list of the Ads classes.
	 *
	 * @param array<string,array{0:string,1:string}> $known Key => label and tone.
	 */
	public static function chip( array $known, string $key ): string {
		return isset( $known[ $key ] ) ? Html::badge( $known[ $key ][0], $known[ $key ][1] ) : '';
	}

	/**
	 * @param string[] $lines Plain texts.
	 * @param string   $tag   ul or ol.
	 */
	public static function lines( array $lines, string $tag = 'ul', string $css = '' ): string {
		$lines = array_filter( $lines );
		$css   = '' !== $css ? $css : ( 'ul' === $tag ? 'ul-disc' : 'opl-ol' );
		return $lines ? '<' . $tag . ' class="' . esc_attr( $css ) . '"><li>' . implode( '</li><li>', array_map( 'esc_html', $lines ) ) . '</li></' . $tag . '>' : '';
	}

	/** "2026-12-24" → "24/12/2026", plain text. */
	public static function day( string $day ): string {
		return str_replace( '-', '/', AdsMetrics::api_day( $day ) );
	}
}
