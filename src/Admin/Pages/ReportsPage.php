<?php
/**
 * Reports: period summary, and the daily accounting (invoice) report.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Accounting\Activity;
use Opalina\ShopeeSync\Accounting\Exports;
use Opalina\ShopeeSync\Accounting\Ledger;
use Opalina\ShopeeSync\Accounting\Rules;
use Opalina\ShopeeSync\Accounting\Workbooks;
use Opalina\ShopeeSync\Admin\Actions;
use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\SyncBar;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class ReportsPage extends BasePage {

	const SLUG = 'opl-shopee-reports';

	/** Số dòng tối đa mỗi bảng trên màn hình (file Excel luôn đủ). */
	const MAX_ROWS = 300;

	public function render(): void {
		$this->guard();
		$tab = isset( $_GET['tab'] ) && 'accounting' === $_GET['tab'] ? 'accounting' : 'summary'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		Html::page_start( 'Shopee – Báo cáo' );
		if ( $this->empty_state() ) {
			Html::page_end();
			return;
		}
		echo '<nav class="nav-tab-wrapper opl-tabs">';
		foreach ( [
			'summary'    => 'Tổng hợp',
			'accounting' => 'Kế toán – hóa đơn hằng ngày',
		] as $key => $label ) {
			echo '<a class="nav-tab' . ( $tab === $key ? ' nav-tab-active' : '' ) . '" href="' . esc_url( Html::url( self::SLUG, [ 'tab' => $key ] ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		SyncBar::render( $this->plugin, 'reports' );
		if ( 'accounting' === $tab ) {
			$this->accounting();
		} else {
			$this->summary();
		}
		Html::page_end();
	}

	/* ------------------------------------------------------------------
	 * Tổng hợp
	 * --------------------------------------------------------------- */

	private function summary(): void {
		$range    = Html::range();
		$activity = new Activity( $this->plugin->report_shop_id() );
		Html::date_filter( self::SLUG, $range, [ 'tab' => 'summary' ] );
		$daily = $activity->daily( $range['from_ts'], $range['to_ts'] );
		$t     = Activity::totals( $daily );

		echo '<div class="opl-kpis">';
		Html::kpi( 'Đơn mua mới', Html::money( $t['new_value'] ), $t['new_count'] . ' đơn (giá người mua trả)' );
		Html::kpi( 'Hủy trước khi giao', Html::money( $t['cancel_value'] ), $t['cancel_count'] . ' đơn' );
		Html::kpi( 'Giao thất bại / hoàn về', Html::money( $t['failed_value'] ), $t['failed_count'] . ' đơn' );
		Html::kpi( 'Trả hàng / hoàn tiền', Html::money( $t['refund_value'] ), $t['refund_count'] . ' yêu cầu đã chấp nhận' );
		Html::kpi( 'Còn lại', Html::money( $t['net_value'] ), 'Mới − hủy − giao thất bại − hoàn tiền' );
		echo '</div>';

		echo '<p class="opl-export">';
		echo '<a class="button button-primary" href="' . esc_url(
			Actions::xlsx_url(
				'summary',
				[
					'from' => $range['from'],
					'to'   => $range['to'],
				]
			)
		) . '">Tải Excel tổng hợp</a> ';
		if ( Caps::can_view_buyer() ) {
			echo '<a class="button" href="' . esc_url(
				Actions::xlsx_url(
					'summary',
					[
						'from' => $range['from'],
						'to'   => $range['to'],
					],
					true
				)
			) . '">Tải Excel + thông tin người mua</a>';
		}
		echo '</p>';

		echo '<div class="opl-card"><h2>Theo ngày</h2><p class="opl-muted">Mỗi nghiệp vụ tính vào ngày phát sinh: đơn mới theo ngày đặt, hủy và giao thất bại theo ngày hủy, hoàn tiền theo ngày Shopee chấp nhận yêu cầu trả hàng.</p>';
		echo '<table class="widefat striped opl-table"><thead><tr><th>Ngày</th><th class="num">Đơn mới</th><th class="num">Giá trị</th><th class="num">Hủy</th><th class="num">Giá trị hủy</th><th class="num">Giao thất bại</th><th class="num">Giá trị</th><th class="num">Trả hàng</th><th class="num">Tiền hoàn</th><th class="num">Còn lại</th></tr></thead><tbody>';
		$shown = 0;
		foreach ( array_reverse( $daily ) as $d ) {
			if ( ! $d['new_count'] && ! $d['cancel_count'] && ! $d['failed_count'] && ! $d['refund_count'] ) {
				continue;
			}
			++$shown;
			$day = Html::url(
				self::SLUG,
				[
					'tab'  => 'accounting',
					'date' => $d['date'],
				]
			);
			echo '<tr><td><a href="' . esc_url( $day ) . '">' . esc_html( self::vn_date( $d['date'] ) ) . '</a></td>';
			echo '<td class="num">' . Html::number( $d['new_count'] ) . '</td><td class="num">' . Html::money( $d['new_value'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::* đã escape.
			echo '<td class="num">' . Html::number( $d['cancel_count'] ) . '</td><td class="num">' . Html::money( $d['cancel_value'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::* đã escape.
			echo '<td class="num">' . Html::number( $d['failed_count'] ) . '</td><td class="num">' . Html::money( $d['failed_value'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::* đã escape.
			echo '<td class="num">' . Html::number( $d['refund_count'] ) . '</td><td class="num">' . Html::money( $d['refund_value'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::* đã escape.
			echo '<td class="num">' . Html::money( $d['net_value'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::* đã escape.
		}
		if ( ! $shown ) {
			echo '<tr><td colspan="10">Không có phát sinh trong khoảng ngày đã chọn.</td></tr>';
		}
		echo '</tbody><tfoot><tr><th>Tổng</th>';
		foreach ( [ 'new', 'cancel', 'failed', 'refund' ] as $key ) {
			echo '<th class="num">' . Html::number( $t[ $key . '_count' ] ) . '</th><th class="num">' . Html::money( $t[ $key . '_value' ] ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::* đã escape.
		}
		echo '<th class="num">' . Html::money( $t['net_value'] ) . '</th></tr></tfoot></table></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::* đã escape.
	}

	/* ------------------------------------------------------------------
	 * Kế toán
	 * --------------------------------------------------------------- */

	private function accounting(): void {
		$ledger = $this->plugin->ledger();
		if ( ! $ledger ) {
			return;
		}
		$date = isset( $_GET['date'] ) ? sanitize_text_field( wp_unslash( $_GET['date'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$date = Time::parse_date( $date ) ? $date : Ledger::shift( Ledger::today(), -1 );
		try {
			$report = $ledger->day_report( $date );
		} catch ( SyncException $e ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $e->getMessage() ) . '</p></div>';
			return;
		}

		$this->exports_card();
		$this->day_nav( $date );

		if ( Ledger::STATUS_CLOSED === $report['status'] ) {
			$who = $report['closed_by'] ? get_userdata( $report['closed_by'] ) : false;
			echo '<p>' . Html::badge( 'Đã chốt sổ', 'ok' ) . ' lúc ' . Html::date( $report['closed_at'] ) . ( $who ? ' bởi ' . esc_html( $who->display_name ) : ' (tự động)' ) . '. Số liệu ngày này đã cố định, không thay đổi nữa.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::* đã escape.
		} elseif ( in_array( $report['status'], [ Ledger::STATUS_BEFORE_START, Ledger::STATUS_FUTURE ], true ) ) {
			echo '<p>' . Html::badge( 'Không có sổ', 'muted' ) . ' ' . esc_html( $report['reason'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::badge đã escape.
		} else {
			echo '<p>' . Html::badge( 'Tạm tính lúc ' . Time::format( time(), Workbooks::STAMP ), 'warn' ) . ' ' . esc_html( $report['reason'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::badge đã escape.
		}

		$s = $report['summary'];
		echo '<div class="opl-kpis">';
		foreach ( Rules::EVENTS as $event ) {
			Html::kpi( Rules::LABELS[ $event ], Html::number( $s[ $event ]['count'] ) . ( Rules::REFUND === $event ? ' yêu cầu' : ' đơn' ), Money::format( $s[ $event ]['amount'] ) . ' · ' . Rules::TODO[ $event ] );
		}
		echo '</div>';

		if ( in_array( $report['status'], [ Ledger::STATUS_CLOSED, Ledger::STATUS_OPEN ], true ) ) {
			echo '<p class="opl-export">';
			echo '<a class="button button-primary" href="' . esc_url( Actions::xlsx_url( 'accounting', [ 'date' => $date ] ) ) . '">Tải Excel cho kế toán</a> ';
			if ( Caps::can_view_buyer() ) {
				echo '<a class="button" href="' . esc_url( Actions::xlsx_url( 'accounting', [ 'date' => $date ], true ) ) . '">Tải Excel + thông tin người mua</a> ';
			}
			if ( Ledger::STATUS_OPEN === $report['status'] && $date < Ledger::today() && Caps::can_manage() ) {
				$ready = '' === $ledger->readiness( $ledger->next_to_close() );
				Html::form_start( 'opl_shopee_close_day', 'opl-inline' );
				echo '<input type="hidden" name="date" value="' . esc_attr( $date ) . '">';
				submit_button( 'Chốt sổ đến ngày này', 'secondary', 'submit', false, $ready ? [] : [ 'disabled' => 'disabled' ] );
				echo '</form>';
			}
			echo '</p>';
		}

		$this->invoice_table( $report['events'] );
		$this->cancel_table( $report['events'] );
		$this->return_table( $report['events'] );
		$this->recent_days( $ledger );
		$this->ledger_settings( $ledger );
	}

	/**
	 * Exports for the accountant: what was handed over last, what is still to send, the history.
	 */
	private function exports_card(): void {
		$exports = $this->plugin->exports();
		if ( ! $exports ) {
			return;
		}
		$status  = $exports->status();
		$last    = $status['last'];
		$pending = $status['pending'];
		$manage  = Caps::can_manage();
		echo '<div class="opl-card"><h2>Xuất cho kế toán</h2>';
		if ( null !== $last ) {
			echo '<p>' . Html::badge( 'Đã xuất đến ' . self::vn_date( (string) $last['to_date'] ), 'ok' ) . ' Lần #' . (int) $last['no'] . ': ' . esc_html( self::vn_date( (string) $last['from_date'] ) . ' – ' . self::vn_date( (string) $last['to_date'] ) ) . ', xuất lúc ' . esc_html( Exports::stamp( (int) $last['exported_at'] ) ) . ' (' . esc_html( $last['actor_label'] . ' · ' . $last['channel_label'] ) . ').</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::badge đã escape.
		} else {
			echo '<p>' . Html::badge( 'Chưa xuất lần nào', 'muted' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::badge đã escape.
		}
		if ( $pending['count'] > 0 ) {
			$runs = [];
			foreach ( $pending['runs'] as $run ) {
				$runs[] = self::vn_date( $run['from'] ) . ( $run['from'] !== $run['to'] ? ' – ' . self::vn_date( $run['to'] ) : '' ) . ' (' . $run['days'] . ' ngày)';
			}
			echo '<p>Chưa xuất: <strong>' . (int) $pending['count'] . ' ngày đã chốt sổ</strong>: ' . esc_html( implode( '; ', $runs ) ) . '.</p>';
		} else {
			echo '<p class="opl-muted">Không còn ngày đã chốt sổ nào chưa xuất. Ngày chưa chốt (tạm tính) không bao giờ được tính là đã xuất.</p>';
		}
		if ( null !== $status['active'] ) {
			echo '<p class="opl-muted">Lần xuất #' . (int) $status['active']['no'] . ' (' . esc_html( $status['active']['actor_label'] ) . ') đang chờ bot gửi file, giữ chỗ tối đa ' . (int) ( Exports::RESERVE_TTL / 60 ) . ' phút.</p>';
		}
		if ( $manage && null !== $pending['next'] ) {
			$next = $pending['next'];
			Html::form_start( 'opl_shopee_export_create', 'opl-inline' );
			submit_button( 'Xuất từ lần trước đến nay: ' . self::vn_date( $next['from'] ) . ' – ' . self::vn_date( $next['to'] ) . ' (' . $next['days'] . ' ngày)', 'primary', 'submit', false );
			if ( Caps::can_view_buyer() ) {
				echo ' <label><input type="checkbox" name="buyer" value="1"> Kèm thông tin người mua</label>';
			}
			echo '</form>';
			echo '<p class="description">Mỗi lần xuất gồm các ngày đã chốt liền nhau chưa xuất, cũ nhất trước, tối đa ' . (int) Exports::MAX_DAYS . ' ngày. Bot Telegram dùng chung mốc này.</p>';
		}
		$history = $exports->history( 10 );
		if ( $history ) {
			echo '<table class="widefat striped opl-table"><thead><tr><th>Lần</th><th>Từ</th><th>Đến</th><th class="num">Số ngày</th><th>Xuất lúc</th><th>Người xuất</th><th>Trạng thái</th><th></th></tr></thead><tbody>';
			foreach ( $history as $row ) {
				$done = Exports::STATE_DONE === $row['state'];
				echo '<tr><td>#' . (int) $row['no'] . '</td><td>' . esc_html( Exports::stamp( (int) $row['from_ts'] ) ) . '</td><td>' . esc_html( Exports::stamp( (int) $row['to_ts'] ) ) . '</td><td class="num">' . (int) count( $row['days'] ) . '</td>';
				echo '<td>' . esc_html( Exports::stamp( (int) $row['exported_at'] ) ) . '</td><td>' . esc_html( $row['actor_label'] . ' · ' . $row['channel_label'] ) . '</td>';
				echo '<td>' . ( $done ? Html::badge( 'Đã gửi', 'ok' ) : Html::badge( 'Đã hủy', 'muted' ) . ' ' . esc_html( $row['void_reason'] ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::badge đã escape.
				echo '<td>' . ( $done && 'manual' !== $row['channel'] ? '<a href="' . esc_url( Actions::export_file_url( (int) $row['id'] ) ) . '">Tải lại</a>' : '' ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		if ( $manage ) {
			echo '<details><summary>Hủy lần xuất gần nhất, hoặc ghi nhận các ngày đã gửi kế toán bằng cách khác</summary>';
			if ( null !== $last ) {
				Html::form_start( 'opl_shopee_export_void' );
				echo '<p><label>Lý do hủy lần #' . (int) $last['no'] . ' <input type="text" name="reason" class="regular-text" required></label> ';
				submit_button( 'Hủy lần xuất #' . (int) $last['no'], 'secondary', 'submit', false );
				echo '</p><p class="description">Các ngày của lần này sẽ được xuất lại ở lần tới. Số thứ tự lần xuất không dùng lại.</p></form>';
			}
			Html::form_start( 'opl_shopee_export_mark' );
			echo '<p><label>Đã gửi kế toán đến hết ngày <input type="date" name="until" max="' . esc_attr( Ledger::shift( Ledger::today(), -1 ) ) . '" required></label> ';
			submit_button( 'Ghi nhận (không tạo file)', 'secondary', 'submit', false );
			echo '</p><p class="description">Dùng khi các ngày cũ nhất chưa xuất đã được gửi kế toán bằng cách khác. Chỉ ghi nhận các ngày đã chốt liền nhau từ ngày chưa xuất cũ nhất.</p></form>';
			echo '</details>';
		}
		echo '</div>';
	}

	private function day_nav( string $date ): void {
		$link = function ( string $d ): string {
			return Html::url(
				self::SLUG,
				[
					'tab'  => 'accounting',
					'date' => $d,
				]
			);
		};
		echo '<form method="get" class="opl-filter">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="tab" value="accounting">';
		echo '<a class="button" href="' . esc_url( $link( Ledger::shift( $date, -1 ) ) ) . '" aria-label="Ngày trước">‹</a>';
		echo '<label>Ngày <input type="date" name="date" value="' . esc_attr( $date ) . '"></label>';
		echo '<a class="button" href="' . esc_url( $link( Ledger::shift( $date, 1 ) ) ) . '" aria-label="Ngày sau">›</a> ';
		submit_button( 'Xem', 'secondary', '', false );
		echo ' <span class="opl-presets"><a href="' . esc_url( $link( Ledger::shift( Ledger::today(), -1 ) ) ) . '">Hôm qua</a> <a href="' . esc_url( $link( Ledger::today() ) ) . '">Hôm nay (tạm tính)</a></span>';
		echo '</form>';
	}

	/**
	 * @param array<int,array<string,mixed>> $events Events.
	 */
	private function invoice_table( array $events ): void {
		$rows = array_values(
			array_filter(
				$events,
				static function ( $e ) {
					return Rules::INVOICE === $e['event'];
				}
			)
		);
		echo '<div class="opl-card"><h2>Xuất hóa đơn (' . count( $rows ) . ' đơn)</h2>';
		echo '<table class="widefat striped opl-table"><thead><tr><th>#</th><th>Mã đơn</th><th>Đặt lúc</th><th>Thanh toán</th><th class="num">Số SP</th><th class="num">Tiền hàng</th><th class="num">Người mua trả</th></tr></thead><tbody>';
		foreach ( array_slice( $rows, 0, self::MAX_ROWS ) as $i => $e ) {
			$d = (array) $e['detail'];
			echo '<tr><td>' . ( $i + 1 ) . '</td><td>' . $this->order_link( (string) $e['order_sn'] ) . '</td><td>' . Html::date( $d['create_time'] ?? 0 ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape.
			echo '<td>' . Html::text( Rules::payment_label( $d ) ) . '</td><td class="num">' . Html::number( Rules::lines_qty( (array) ( $d['lines'] ?? [] ) ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape.
			// Như cột "Tổng số tiền người mua thanh toán" của file Excel: buyer_total_amount của escrow, chưa có thì total_amount.
			echo '<td class="num">' . Html::money( $e['amount'] ) . '</td><td class="num">' . Html::money( $d['buyer_total'] ?? ( $d['total_amount'] ?? null ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape.
		}
		$this->table_end( count( $rows ), 7 );
	}

	/**
	 * @param array<int,array<string,mixed>> $events Events.
	 */
	private function cancel_table( array $events ): void {
		$rows = array_values(
			array_filter(
				$events,
				static function ( $e ) {
					return in_array( $e['event'], [ Rules::CANCEL, Rules::FAILED ], true );
				}
			)
		);
		echo '<div class="opl-card"><h2>Hủy hóa đơn: hủy đơn và giao thất bại (' . count( $rows ) . ' đơn)</h2>';
		echo '<table class="widefat striped opl-table"><thead><tr><th>Mã đơn</th><th>Loại</th><th>Ngày đã xuất HĐ</th><th>Hủy lúc</th><th>Lý do</th><th class="num">Giá trị HĐ</th></tr></thead><tbody>';
		foreach ( array_slice( $rows, 0, self::MAX_ROWS ) as $e ) {
			$d      = (array) $e['detail'];
			$reason = trim( (string) ( $d['cancel_reason'] ?? '' ) . ' ' . (string) ( $d['buyer_cancel_reason'] ?? '' ) );
			echo '<tr><td>' . $this->order_link( (string) $e['order_sn'] ) . '</td><td>' . Html::badge( Rules::LABELS[ $e['event'] ], Rules::FAILED === $e['event'] ? 'bad' : 'warn' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape.
			echo '<td>' . ( $e['invoice_date'] ? esc_html( self::vn_date( (string) $e['invoice_date'] ) ) : '<span class="opl-muted">Ngoài sổ – kiểm tra</span>' ) . '</td>';
			echo '<td>' . Html::date( $e['event_time'] ) . '</td><td>' . Html::text( $reason ) . '</td><td class="num">' . Html::money( $e['amount'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape.
		}
		$this->table_end( count( $rows ), 6 );
	}

	/**
	 * @param array<int,array<string,mixed>> $events Events.
	 */
	private function return_table( array $events ): void {
		$rows = array_values(
			array_filter(
				$events,
				static function ( $e ) {
					return Rules::REFUND === $e['event'];
				}
			)
		);
		echo '<div class="opl-card"><h2>Trả hàng / hoàn tiền (' . count( $rows ) . ' yêu cầu)</h2>';
		echo '<table class="widefat striped opl-table"><thead><tr><th>Mã trả hàng</th><th>Mã đơn</th><th>Ngày đã xuất HĐ</th><th>Chấp nhận lúc</th><th>Phạm vi</th><th class="num">SL trả / SL HĐ</th><th class="num">Tiền hoàn</th></tr></thead><tbody>';
		foreach ( array_slice( $rows, 0, self::MAX_ROWS ) as $e ) {
			$d = (array) $e['detail'];
			echo '<tr><td>' . Html::text( $e['ref_sn'] ) . '</td><td>' . $this->order_link( (string) $e['order_sn'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape.
			echo '<td>' . ( $e['invoice_date'] ? esc_html( self::vn_date( (string) $e['invoice_date'] ) ) : '<span class="opl-muted">Ngoài sổ – kiểm tra</span>' ) . '</td>';
			echo '<td>' . Html::date( $e['event_time'] ) . '</td><td>' . Html::badge( Rules::scope_label( (string) ( $d['scope'] ?? '' ) ), Rules::SCOPE_PARTIAL === ( $d['scope'] ?? '' ) ? 'warn' : 'bad' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape.
			echo '<td class="num">' . Html::number( $d['returned_qty'] ?? null ) . ' / ' . Html::number( $d['invoiced_qty'] ?? null ) . '</td><td class="num">' . Html::money( $e['amount'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape.
		}
		$this->table_end( count( $rows ), 7 );
	}

	private function table_end( int $count, int $cols ): void {
		if ( ! $count ) {
			echo '<tr><td colspan="' . (int) $cols . '">Không có.</td></tr>';
		}
		echo '</tbody></table>';
		if ( $count > self::MAX_ROWS ) {
			echo '<p class="opl-muted">Đang hiện ' . (int) self::MAX_ROWS . '/' . (int) $count . ' dòng. Xem đủ trong file Excel.</p>';
		}
		echo '</div>';
	}

	private function recent_days( Ledger $ledger ): void {
		$to   = Ledger::shift( Ledger::today(), -1 );
		$from = Ledger::shift( $to, -13 );
		echo '<div class="opl-card"><h2>14 ngày gần nhất</h2><table class="widefat striped opl-table"><thead><tr><th>Ngày</th><th>Trạng thái</th>';
		foreach ( Rules::EVENTS as $event ) {
			echo '<th class="num">' . esc_html( Rules::LABELS[ $event ] ) . '</th>';
		}
		echo '<th></th></tr></thead><tbody>';
		$labels = [
			Ledger::STATUS_CLOSED       => [ 'Đã chốt', 'ok' ],
			Ledger::STATUS_OPEN         => [ 'Chưa chốt', 'warn' ],
			Ledger::STATUS_BEFORE_START => [ 'Trước ngày bắt đầu sổ', 'muted' ],
			Ledger::STATUS_FUTURE       => [ '—', 'muted' ],
		];
		foreach ( array_reverse( $ledger->days( $from, $to ) ) as $day ) {
			$url = Html::url(
				self::SLUG,
				[
					'tab'  => 'accounting',
					'date' => $day['date'],
				]
			);
			echo '<tr><td><a href="' . esc_url( $url ) . '">' . esc_html( self::vn_date( $day['date'] ) ) . '</a></td><td>' . Html::badge( $labels[ $day['status'] ][0], $labels[ $day['status'] ][1] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape.
			foreach ( Rules::EVENTS as $event ) {
				echo '<td class="num">' . ( $day['summary'] ? Html::number( $day['summary'][ $event ]['count'] ?? 0 ) : '—' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape.
			}
			echo '<td>' . ( Ledger::STATUS_CLOSED === $day['status'] ? '<a href="' . esc_url( Actions::xlsx_url( 'accounting', [ 'date' => $day['date'] ] ) ) . '">Excel</a>' : '' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private function ledger_settings( Ledger $ledger ): void {
		$last = $ledger->last_closed();
		echo '<details class="opl-card"><summary><strong>Cách tính và ngày bắt đầu sổ</strong></summary>';
		echo '<ul class="ul-disc">';
		echo '<li>Sau 0 giờ, khi đơn hàng và trả hàng đã đồng bộ qua hết ngày hôm trước, plugin tự <strong>chốt sổ</strong> ngày đó (tác vụ "Chốt sổ kế toán" chạy 30 phút một lần). Ngày đã chốt không thay đổi nữa.</li>';
		echo '<li><strong>Xuất hóa đơn:</strong> đơn mua (đã thanh toán hoặc COD, không đang hủy) chưa từng xuất HĐ. Đơn đặt hôm trước nhưng thanh toán sau giờ chốt sẽ vào danh sách ngày kế tiếp.</li>';
		echo '<li><strong>Hủy đơn / giao thất bại:</strong> đơn đã xuất HĐ rồi chuyển sang Đã hủy. Giao thất bại là đơn đã giao cho đơn vị vận chuyển hoặc Shopee ghi lý do Failed Delivery / Parcel is Lost.</li>';
		echo '<li><strong>Trả hàng / hoàn tiền:</strong> yêu cầu trả hàng được Shopee chấp nhận (ACCEPTED). Trả đủ số lượng thì hủy HĐ, trả một phần thì lập HĐ điều chỉnh giảm.</li>';
		echo '<li>Đơn đặt trước ngày bắt đầu sổ mà bị hủy hoặc trả hàng sau đó vẫn được liệt kê, ghi "Ngoài sổ – kiểm tra".</li>';
		echo '<li><strong>Lùi ngày bắt đầu sổ</strong> (để lấy số liệu các ngày cũ đã có trên Shopee) được bất cứ lúc nào: các ngày cũ được chốt lần lượt từ ngày cũ nhất, trước các ngày mới, rồi nằm trong lần xuất cho kế toán tới. Đơn cũ đã ghi "Ngoài sổ" khi hủy sẽ có HĐ ở ngày đặt, ghi chú nêu ngày hủy.</li>';
		echo '</ul>';
		$through = $ledger->closed_through();
		echo '<p>Ngày bắt đầu sổ: <strong>' . esc_html( self::vn_date( $ledger->start_date() ) ) . '</strong>. Đã chốt liền mạch đến: <strong>' . esc_html( $through ? self::vn_date( $through ) : 'chưa có' ) . '</strong>. Ngày đã chốt gần nhất: <strong>' . esc_html( $last ? self::vn_date( $last ) : 'chưa có' ) . '</strong>.</p>';
		if ( Caps::can_manage() ) {
			Html::form_start( 'opl_shopee_accounting_start' );
			echo '<label>Đổi ngày bắt đầu sổ <input type="date" name="start_date" value="' . esc_attr( $ledger->start_date() ) . '" max="' . esc_attr( null === $last ? Ledger::today() : $ledger->start_date() ) . '"></label> ';
			submit_button( 'Lưu', 'secondary', 'submit', false );
			echo '<p class="description">' . esc_html( null === $last ? 'Chọn ngày trong quá khứ thì plugin chốt lần lượt từng ngày từ đó (cần lịch sử đơn và trả hàng đã tải tới ngày đó).' : 'Đã có ngày chốt sổ nên chỉ lùi được về trước. Các ngày cũ được chốt lần lượt, không đổi các ngày đã chốt.' ) . '</p></form>';
		}
		echo '</details>';
	}

	private function order_link( string $order_sn ): string {
		return '<a href="' . esc_url( Html::url( 'opl-shopee-orders', [ 'order_sn' => $order_sn ] ) ) . '"><code>' . esc_html( $order_sn ) . '</code></a>';
	}

	private static function vn_date( string $date ): string {
		$d = Time::parse_date( $date );
		return $d ? $d->format( 'd/m/Y' ) : $date;
	}
}
