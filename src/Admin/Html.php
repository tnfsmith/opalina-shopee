<?php
/**
 * Small HTML helpers for admin pages. Every method returning a string returns
 * escaped, ready-to-print HTML.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Reports\Queries;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class Html {

	const STATUS_TONES = [
		'UNPAID'             => 'muted',
		'READY_TO_SHIP'      => 'warn',
		'PROCESSED'          => 'warn',
		'RETRY_SHIP'         => 'warn',
		'SHIPPED'            => 'info',
		'TO_CONFIRM_RECEIVE' => 'info',
		'COMPLETED'          => 'ok',
		'IN_CANCEL'          => 'bad',
		'CANCELLED'          => 'bad',
		'TO_RETURN'          => 'bad',
		'INVOICE_PENDING'    => 'muted',
	];

	/**
	 * @param mixed $minor Amount in minor units (null/'' → dash).
	 */
	public static function money( $minor, string $currency = 'VND' ): string {
		return esc_html( Money::format( null === $minor || '' === $minor ? null : (int) $minor, $currency ) );
	}

	/**
	 * @param mixed $timestamp Unix time.
	 */
	public static function date( $timestamp, string $format = 'd/m/Y H:i' ): string {
		return esc_html( Time::format( $timestamp ? (int) $timestamp : null, $format ) );
	}

	/** Số dòng mỗi trang người dùng chọn được. */
	const PER_PAGE         = [ 10, 20, 30 ];
	const PER_PAGE_DEFAULT = 20;

	/**
	 * Rows per page of one list, chosen with ?per=.
	 *
	 * @param string $list Name of a list that remembers the choice for this user: stock, products. '' = it is not
	 *                     remembered, so the list always opens with PER_PAGE_DEFAULT rows.
	 */
	public static function per_page( string $list = '' ): int {
		$meta  = 'opl_shopee_' . $list . '_per_page';
		$asked = isset( $_GET['per'] ) ? absint( $_GET['per'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ nhớ cách hiển thị của chính người dùng.
		if ( '' === $list ) {
			return in_array( $asked, self::PER_PAGE, true ) ? $asked : self::PER_PAGE_DEFAULT;
		}
		if ( in_array( $asked, self::PER_PAGE, true ) ) {
			update_user_meta( get_current_user_id(), $meta, $asked );
			return $asked;
		}
		$saved = (int) get_user_meta( get_current_user_id(), $meta, true );
		return in_array( $saved, self::PER_PAGE, true ) ? $saved : self::PER_PAGE_DEFAULT;
	}

	/** The choice of rows per page, inside a filter form. */
	public static function per_page_select( int $current, string $what ): void {
		echo '<label class="opl-per">Hiện <select name="per" data-opl-submit="1">';
		foreach ( self::PER_PAGE as $number ) {
			echo '<option value="' . (int) $number . '"' . selected( $current, $number, false ) . '>' . (int) $number . '</option>';
		}
		echo '</select> ' . esc_html( $what ) . ' mỗi trang</label> ';
	}

	public static function badge( string $text, string $tone = '' ): string {
		return '<span class="opl-badge' . ( '' !== $tone ? ' opl-badge--' . esc_attr( $tone ) : '' ) . '">' . esc_html( $text ) . '</span>';
	}

	public static function status( string $status ): string {
		return self::badge( Queries::status_label( $status ), self::STATUS_TONES[ $status ] ?? '' );
	}

	public static function number( $value ): string {
		return null === $value || '' === $value ? '—' : esc_html( number_format_i18n( (float) $value ) );
	}

	/**
	 * @param array<string,scalar> $args Query args.
	 */
	public static function url( string $page, array $args = [] ): string {
		return add_query_arg( array_merge( [ 'page' => $page ], $args ), admin_url( 'admin.php' ) );
	}

	/** Cỡ chữ mặc định và các mức người dùng chọn được, tính bằng px. */
	const FONT_SIZES = [ 13, 14, 15, 16, 18, 20 ];
	const FONT_SIZE  = 15;

	public static function page_start( string $title, string $subtitle = '' ): void {
		echo '<div class="wrap opl-shopee"><script>try{var s=parseInt(localStorage.getItem("oplShopeeFont"),10);if(s>=12&&s<=24){document.currentScript.parentNode.style.setProperty("--opl-fs",s+"px")}}catch(e){}</script>';
		echo '<h1 class="wp-heading-inline">' . esc_html( $title ) . '</h1>';
		if ( '' !== $subtitle ) {
			echo ' <span class="opl-subtitle">' . esc_html( $subtitle ) . '</span>';
		}
		echo ' <span class="opl-version" title="Phiên bản plugin Opalina Shopee Sync đang chạy">v' . esc_html( OPL_SHOPEE_VERSION ) . '</span>';
		echo '<span class="opl-font" role="group" aria-label="Cỡ chữ" data-opl-font="' . esc_attr( implode( ',', self::FONT_SIZES ) ) . '" data-opl-font-default="' . (int) self::FONT_SIZE . '" hidden><button type="button" class="button button-small" data-opl-font-step="-1" title="Chữ nhỏ hơn">A−</button><button type="button" class="button button-small" data-opl-font-step="0" title="Cỡ chữ mặc định">A</button><button type="button" class="button button-small" data-opl-font-step="1" title="Chữ to hơn">A+</button></span>';
		echo '<hr class="wp-header-end">';
		Notice::render();
	}

	public static function page_end(): void {
		echo '</div>';
	}

	/**
	 * Date range from the query string (validated), default last 30 days.
	 *
	 * @return array{from:string,to:string,from_ts:int,to_ts:int}
	 */
	public static function range( int $days = 30 ): array {
		[ $from, $to ] = Time::default_dates( $days );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- bộ lọc chỉ đọc.
		$req_from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$req_to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( Time::parse_date( $req_from ) && Time::parse_date( $req_to ) && $req_from <= $req_to ) {
			$from = $req_from;
			$to   = $req_to;
		}
		try {
			[ $from_ts, $to_ts ] = Time::day_range( $from, $to );
		} catch ( SyncException $e ) {
			[ $from, $to ]       = Time::default_dates( $days );
			[ $from_ts, $to_ts ] = Time::day_range( $from, $to );
		}
		return [
			'from'    => $from,
			'to'      => $to,
			'from_ts' => $from_ts,
			'to_ts'   => $to_ts,
		];
	}

	/**
	 * Date range filter with presets.
	 *
	 * @param array{from:string,to:string} $range Current range.
	 * @param array<string,string>         $keep  Extra query args to keep.
	 * @param bool                         $long  Presets up to 24 months, for numbers where the seasons matter.
	 */
	public static function date_filter( string $page, array $range, array $keep = [], bool $long = false ): void {
		$today   = new \DateTimeImmutable( 'now', Time::tz() );
		$presets = $long ? [
			'7 ngày'      => [ $today->modify( '-6 days' ), $today ],
			'30 ngày'     => [ $today->modify( '-29 days' ), $today ],
			'3 tháng'     => [ $today->modify( '-90 days' ), $today ],
			'6 tháng'     => [ $today->modify( '-181 days' ), $today ],
			'12 tháng'    => [ $today->modify( '-364 days' ), $today ],
			'24 tháng'    => [ $today->modify( '-729 days' ), $today ],
			'Tháng này'   => [ $today->modify( 'first day of this month' ), $today ],
			'Tháng trước' => [ $today->modify( 'first day of last month' ), $today->modify( 'last day of last month' ) ],
		] : [
			'7 ngày'      => [ $today->modify( '-6 days' ), $today ],
			'30 ngày'     => [ $today->modify( '-29 days' ), $today ],
			'90 ngày'     => [ $today->modify( '-89 days' ), $today ],
			'Tháng này'   => [ $today->modify( 'first day of this month' ), $today ],
			'Tháng trước' => [ $today->modify( 'first day of last month' ), $today->modify( 'last day of last month' ) ],
			'Năm nay'     => [ $today->setDate( (int) $today->format( 'Y' ), 1, 1 ), $today ],
			'Năm trước'   => [ $today->setDate( (int) $today->format( 'Y' ) - 1, 1, 1 ), $today->setDate( (int) $today->format( 'Y' ) - 1, 12, 31 ) ],
		];
		echo '<form method="get" class="opl-filter">';
		echo '<input type="hidden" name="page" value="' . esc_attr( $page ) . '">';
		foreach ( $keep as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
		echo '<label>Từ <input type="date" name="from" value="' . esc_attr( $range['from'] ) . '"></label> ';
		echo '<label>đến <input type="date" name="to" value="' . esc_attr( $range['to'] ) . '"></label> ';
		submit_button( 'Xem', 'secondary', '', false );
		echo ' <span class="opl-presets">';
		foreach ( $presets as $label => $dates ) {
			$args    = array_merge(
				$keep,
				[
					'from' => $dates[0]->format( 'Y-m-d' ),
					'to'   => $dates[1]->format( 'Y-m-d' ),
				]
			);
			$current = $args['from'] === $range['from'] && $args['to'] === $range['to'];
			echo '<a href="' . esc_url( self::url( $page, $args ) ) . '"' . ( $current ? ' aria-current="true"' : '' ) . '>' . esc_html( $label ) . '</a> ';
		}
		echo '</span></form>';
	}

	/**
	 * Small picture of a product, '' when there is none.
	 *
	 * @param mixed $url Address of the picture.
	 */
	public static function thumb( $url ): string {
		return is_string( $url ) && '' !== $url ? '<img class="opl-thumb" src="' . esc_url( $url ) . '" alt="" loading="lazy" referrerpolicy="no-referrer">' : '';
	}

	public static function kpi( string $label, string $value_html, string $hint = '' ): void {
		echo '<div class="opl-kpi"><div class="opl-kpi__label">' . esc_html( $label ) . '</div><div class="opl-kpi__value">' . wp_kses_post( $value_html ) . '</div>';
		if ( '' !== $hint ) {
			echo '<div class="opl-kpi__hint">' . esc_html( $hint ) . '</div>';
		}
		echo '</div>';
	}

	/** Opening tag of a POST form to admin-post.php with nonce. */
	public static function form_start( string $action, string $class = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action );
	}

	/**
	 * Key/value table.
	 *
	 * @param array<string,string> $rows Label => escaped HTML.
	 */
	public static function kv( array $rows, string $class = '' ): void {
		echo '<table class="widefat striped opl-kv ' . esc_attr( $class ) . '"><tbody>';
		foreach ( $rows as $label => $html ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . wp_kses_post( $html ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	public static function text( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		return '' === $value ? '—' : esc_html( $value );
	}
}
