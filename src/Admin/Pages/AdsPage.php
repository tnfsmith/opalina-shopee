<?php
/**
 * "Quảng cáo": what the shop's ads cost and bring in. Reads the plugin's own tables. The views for advice, events and
 * months have their own classes.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\ProductLinks;
use Opalina\ShopeeSync\Admin\SyncBar;
use Opalina\ShopeeSync\Ads\AdsAdvisor;
use Opalina\ShopeeSync\Ads\AdsDiagnosis;
use Opalina\ShopeeSync\Ads\AdsDossier;
use Opalina\ShopeeSync\Ads\AdsMetrics;
use Opalina\ShopeeSync\Ads\AdsProbe;
use Opalina\ShopeeSync\Ads\AdsProse;
use Opalina\ShopeeSync\Ads\AdsReport;
use Opalina\ShopeeSync\Ads\AdsRepository;
use Opalina\ShopeeSync\Ads\AdsReview;
use Opalina\ShopeeSync\Ads\AdsSync;
use Opalina\ShopeeSync\Ads\AdviceRepository;
use Opalina\ShopeeSync\Auth\AgentToken;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Costs\CostBook;
use Opalina\ShopeeSync\Costs\ShopEconomics;
use Opalina\ShopeeSync\Rest\AgentController;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\Time;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class AdsPage extends BasePage {

	const SLUG = 'opl-shopee-ads';

	const VIEWS = [
		''          => 'Tổng quan',
		'advice'    => 'Đề xuất',
		'campaigns' => 'Chiến dịch',
		'products'  => 'Sản phẩm',
		'events'    => 'Sự kiện',
		'months'    => 'Từng tháng',
		'cancels'   => 'Đơn hủy',
		'costs'     => 'Giá vốn',
		'setup'     => 'Thiết lập',
	];

	/** Khoảng ngày mặc định: đủ một vòng mùa quà tặng. */
	const DAYS = 365;

	/** Tên đơn vị của biểu đồ theo AdsMetrics::buckets(). */
	const UNITS = [
		'day'   => [ 'ngày', 'Ngày' ],
		'week'  => [ 'tuần', 'Tuần từ' ],
		'month' => [ 'tháng', 'Tháng' ],
	];

	const STATUSES = [
		'ongoing'   => [ 'Đang chạy', 'ok' ],
		'scheduled' => [ 'Chờ chạy', 'info' ],
		'paused'    => [ 'Tạm dừng', 'warn' ],
		'ended'     => [ 'Đã kết thúc', 'muted' ],
		'closed'    => [ 'Đã đóng', 'muted' ],
		'deleted'   => [ 'Đã xóa', 'muted' ],
	];

	const WORDS = [
		'auto'      => 'Tự động',
		'manual'    => 'Thủ công',
		'search'    => 'Tìm kiếm',
		'discovery' => 'Khám phá',
		'all'       => 'Tìm kiếm và khám phá',
	];

	const PROBE_TONES = [
		'ok'    => 'Đọc được',
		'muted' => 'Không có',
		'warn'  => 'Lỗi tạm thời',
		'bad'   => 'Chưa có quyền',
	];

	/** @var int */
	private $shop_id = 0;

	/** @var AdsRepository */
	private $ads;

	/** Chỉ người quản trị xem được giá vốn, lãi lỗ và nhận định. */
	const MANAGER_VIEWS = [ 'advice', 'cancels', 'costs', 'setup' ];

	/** @var ShopEconomics|null null = this user may not see costs. */
	private $economics = null;

	/** @var AdsDossier|null What the conclusions are drawn from, null = this user may not see them. */
	private $dossier = null;

	/** Mức hòa vốn của từng món từ đâu ra. */
	const HOW_EVEN = 'Mức hòa vốn của từng món tính theo tỷ lệ đơn hủy của chính món đó khi đã có từ ' . ShopEconomics::MIN_ORDERS . ' đơn trong ' . ShopEconomics::DAYS . ' ngày (ít đơn hơn thì trộn với tỷ lệ của cả shop); phần doanh số quảng cáo là món khác thì tính theo mức trung bình của shop. Món mới bán được dưới ' . ShopEconomics::FEW_UNITS . ' cái mà giá đang bán lệch trên 20% so với lúc đó thì tính theo giá đang bán.';

	/** @var array<string,mixed> AdsSync::STATE. */
	private $state = [];

	/** @var bool The newest analysis was written with an older way to work out profit and loss. */
	private $outdated = false;

	public function render(): void {
		$this->guard();
		$this->shop_id = $this->plugin->report_shop_id();
		$this->ads     = new AdsRepository();
		Html::page_start( 'Shopee – Quảng cáo', 'Dịch vụ Hiển thị Shopee' );
		if ( $this->empty_state() ) {
			Html::page_end();
			return;
		}
		$this->state = $this->job_state( AdsSync::STATE );
		$view        = self::param( 'view' );
		$on          = (bool) $this->plugin->settings()->get( 'ads_sync' );
		if ( ! $on && 'costs' !== $view && '' === $this->ads->coverage( $this->shop_id )['from'] && Caps::can_manage() ) {
			$view = 'setup'; // Chưa có gì để xem.
		}
		$this->tabs( 'campaign' === $view ? 'campaigns' : $view );
		if ( ! in_array( $view, [ 'setup', 'advice' ], true ) && Caps::can_manage() ) {
			$this->dossier   = AdsAdvisor::dossier( $this->plugin );
			$this->economics = $this->dossier->economics();
			if ( 'costs' === $view ) {
				( new CostForm( CostBook::load(), $this->economics, (string) $this->plugin->settings()->get( 'ads_tax' ) ) )->render();
				Html::page_end();
				return;
			}
		}
		if ( 'setup' !== $view ) {
			$this->freshness( $on );
		}
		switch ( $view ) {
			case 'campaigns':
				$this->campaigns();
				break;
			case 'campaign':
				$this->campaign( (int) self::param( 'id' ) );
				break;
			case 'products':
				$this->products();
				break;
			case 'advice':
				$this->guard( Caps::MANAGE );
				( new AdsAdviceView( $this->plugin ) )->render();
				break;
			case 'cancels':
				$this->guard( Caps::MANAGE );
				( new AdsCancelsView( $this->plugin ) )->render();
				break;
			case 'events':
				( new AdsEventsView( $this->plugin ) )->render();
				break;
			case 'months':
				( new AdsMonthsView( $this->plugin ) )->render();
				break;
			case 'setup':
				$this->setup( $on );
				break;
			default:
				$this->overview();
		}
		Html::page_end();
	}

	private static function param( string $name ): string {
		return isset( $_GET[ $name ] ) && is_scalar( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc.
	}

	/**
	 * @return array<string,mixed>
	 */
	private function job_state( string $job ): array {
		$shop = $this->plugin->connected_shop();
		return $shop ? $this->plugin->state()->get( $shop['env'], (int) $shop['shop_id'], $job ) : [];
	}

	private function tabs( string $current ): void {
		echo '<nav class="nav-tab-wrapper opl-tabs">';
		foreach ( self::VIEWS as $slug => $label ) {
			if ( ! in_array( $slug, self::MANAGER_VIEWS, true ) || Caps::can_manage() ) {
				echo '<a class="nav-tab' . ( $slug === $current ? ' nav-tab-active' : '' ) . '" href="' . esc_url( Html::url( self::SLUG, '' === $slug ? [] : [ 'view' => $slug ] ) ) . '">' . esc_html( $label ) . '</a>';
			}
		}
		echo '</nav>';
	}

	/** How fresh the numbers are, with the button that gets the newest ones from Shopee. */
	private function freshness( bool $on ): void {
		SyncBar::render( $this->plugin, 'ads' );
		if ( ! $on ) {
			echo '<p class="opl-muted">Đồng bộ quảng cáo đang tắt, số liệu dưới đây là số đã lấy trước đó.</p>';
			return;
		}
		echo '<p class="opl-muted">' . ( empty( $this->state['synced_at'] ) ? 'Đang lấy số liệu lần đầu, tải lại trang sau ít phút. ' : '' ) . 'Shopee tính đơn cho quảng cáo trong 7 ngày sau khi bấm, nên số của 7 ngày gần nhất còn tăng.</p>';
	}

	/**
	 * Date filter, and from when on there are numbers when the range starts earlier.
	 *
	 * @param array{from:string,to:string} $range Range.
	 * @param array<string,string>         $keep  Extra query args to keep.
	 */
	private function dates( array $range, array $keep = [] ): void {
		Html::date_filter( self::SLUG, $range, $keep, true );
		$since = $this->ads->coverage( $this->shop_id )['from'];
		if ( '' !== $since && $range['from'] < $since ) {
			echo '<p class="opl-muted">Số liệu quảng cáo có từ <strong>' . esc_html( self::day( $since ) ) . '</strong>. Shopee chỉ cho lấy lại 6 tháng gần nhất; phần đã lấy thì plugin giữ mãi nên lịch sử dài dần ra.</p>';
		}
	}

	/* ---------- Tổng quan ---------- */

	private function overview(): void {
		$range = Html::range( self::DAYS );
		$this->dates( $range );
		$sum     = $this->ads->totals( $this->shop_id, $range['from'], $range['to'] )[ AdsRepository::SHOP ] ?? [];
		$rates   = AdsMetrics::rates( $sum );
		$since   = $this->ads->coverage( $this->shop_id )['from'];
		$shop    = $this->queries()->summary( ...( $since > $range['from'] && $since <= $range['to'] ? Time::day_range( $since, $range['to'] ) : [ $range['from_ts'], $range['to_ts'] ] ) ); // Cả shop chỉ so trong những ngày có số quảng cáo.
		$gross   = (int) $shop['gross'];
		$spent   = (int) ( $sum['expense'] ?? 0 );
		$today   = Time::format( time(), 'Y-m-d' );
		$week    = ( $this->ads->totals( $this->shop_id, AdsMetrics::shift( $today, -7 ), AdsMetrics::shift( $today, -1 ) )[ AdsRepository::SHOP ]['expense'] ?? 0 ) / 7;
		$balance = isset( $this->state['balance'] ) ? (int) $this->state['balance'] : null;

		echo '<div class="opl-kpis">';
		Html::kpi( 'Đã tiêu', Html::money( $spent ), $gross ? self::decimal( $spent * 100 / $gross, 1 ) . '% doanh số cả shop' : '' );
		Html::kpi( 'Doanh số từ quảng cáo', Html::money( $sum['gmv'] ?? 0 ), 'Riêng sản phẩm quảng cáo: ' . Money::format( (int) ( $sum['direct_gmv'] ?? 0 ) ) );
		Html::kpi( 'ROAS', self::decimal( $rates['roas'] ), $this->even( 0 ) );
		if ( $this->economics ) {
			Html::kpi( 'Lãi sau quảng cáo', Html::money( $this->economics->profit( $sum ) ), '' !== $this->economics->missing() ? 'Chưa tính được: ' . $this->economics->missing() : 'Ước tính theo mức lãi trung bình của shop' . ( $this->economics->ads_tax() > 0 ? ', đã trừ thuế quảng cáo ' . $this->economics->ads_tax() . '%' : '' ) );
		}
		Html::kpi( 'Đơn từ quảng cáo', Html::number( $sum['orders'] ?? 0 ), null === $rates['cpa'] ? '' : 'Mỗi đơn tốn ' . Money::format( $rates['cpa'] ) );
		Html::kpi( 'Lượt bấm', Html::number( $sum['clicks'] ?? 0 ), null === $rates['ctr'] ? '' : 'CTR ' . self::decimal( $rates['ctr'] ) . '% · mỗi lượt ' . Money::format( $rates['cpc'] ) );
		Html::kpi( 'Số dư', Html::money( $balance ), $week > 0 && null !== $balance ? 'Đủ khoảng ' . number_format_i18n( floor( $balance / $week ) ) . ' ngày theo mức chi tuần qua' : '' );
		echo '</div>';

		$switches = array_filter(
			[
				empty( $this->state['auto_top_up'] ) ? '' : 'tự nạp tiền khi gần hết',
				empty( $this->state['campaign_surge'] ) ? '' : 'tự tăng ngân sách ngày sale',
			]
		);
		if ( $switches ) {
			echo '<div class="notice notice-warning inline"><p>Shop đang bật <strong>' . esc_html( implode( ' và ', $switches ) ) . '</strong> trong Kênh Marketing: có thể tiêu nhiều hơn ngân sách đã đặt.</p></div>';
		}

		$this->outspent( $spent, $shop );
		$this->cancelled();
		$this->charts( AdsRepository::SHOP, $range );
		$this->hour_charts( AdsRepository::SHOP, $range );
		echo '<p class="opl-muted">ROAS = doanh số từ quảng cáo ÷ tiền quảng cáo. ROAS hòa vốn tính từ giá vốn, tiền Shopee thực trả, tỷ lệ hủy đơn thật của shop' . ( $this->economics && $this->economics->ads_tax() > 0 ? ' và thuế GTGT ' . (int) $this->economics->ads_tax() . '% Shopee cộng khi nạp tiền quảng cáo' : '' ) . '. Số của từng sản phẩm trong GMV Max toàn shop xem ở tab Sản phẩm.</p>';
	}

	/**
	 * Ads that cost more than Shopee pays for everything the shop sold in those days lose money whatever the attribution.
	 * The payout is what Shopee paid on settled orders per đồng the buyers paid, the same base as the shop's sales.
	 *
	 * @param array<string,int|float> $shop Queries::summary() for the days with ads numbers.
	 */
	private function outspent( int $spent, array $shop ): void {
		$gross   = (int) ( $shop['gross'] ?? 0 );
		$settled = (int) ( $shop['gross_settled'] ?? 0 );
		if ( $gross <= 0 || $settled <= 0 ) {
			return;
		}
		$share = (int) ( $shop['escrow'] ?? 0 ) / $settled;
		$paid  = (int) round( $gross * $share );
		if ( $spent < $paid ) {
			return;
		}
		echo '<div class="notice notice-error inline"><p><strong>Tiền quảng cáo nhiều hơn tiền Shopee trả về cho cả shop.</strong> Trong những ngày này người mua trả cho cả shop ' . esc_html( Money::format( $gross ) ) . ' (không tính đơn hủy). Ở các đơn Shopee đã quyết toán, cứ 100 ₫ người mua trả thì shop nhận khoảng ' . esc_html( number_format_i18n( $share * 100, 0 ) ) . ' ₫ sau phí sàn và trả hàng, nên cả shop nhận khoảng ' . esc_html( Money::format( $paid ) ) . ', còn quảng cáo đã tiêu ' . esc_html( Money::format( $spent ) ) . '. Kể cả khi mọi đơn đều nhờ quảng cáo và hàng không mất tiền vốn, quảng cáo vẫn lỗ.</p></div>';
	}

	/** Days the shop's shares come from, as words: "từ 04/09/2026 đến 03/12/2026". */
	private function period(): string {
		$window = $this->economics ? $this->economics->window() : [
			'from' => 0,
			'to'   => 0,
		];
		if ( $window['from'] <= 0 ) {
			return 'trong ' . (int) ShopEconomics::DAYS . ' ngày';
		}
		return 'từ ' . Time::format( $window['from'], 'd/m/Y' ) . ' đến ' . Time::format( $window['to'], 'd/m/Y' );
	}

	/** Shopee counts orders that get cancelled later: say how much that is, when it is a lot. */
	private function cancelled(): void {
		$shop = $this->economics ? $this->economics->shop() : null;
		if ( ! $shop ) {
			return;
		}
		$skip = $this->economics->skipped();
		if ( $skip['orders'] > 0 ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html( number_format_i18n( $skip['accounts'] ) ) . ' tài khoản đặt rồi hủy liên tục</strong>: ' . esc_html( number_format_i18n( $skip['orders'] ) ) . ' đơn, ' . esc_html( Money::format( $skip['revenue'] ) ) . ' ' . esc_html( $this->period() ) . ', không nhận đơn nào. Đây không giống khách thật nên plugin không tính vào tỷ lệ hủy dưới đây. Mã đơn của các tài khoản này, tính cả những ngày gần đây, và thư soạn sẵn để báo Shopee nằm ở tab Đơn hủy trên trang này.</p></div>';
		}
		if ( null === $shop['kept'] || $shop['kept'] > 0.8 ) {
			return;
		}
		$best = $this->economics->even( $this->economics->best_margin() );
		echo '<div class="notice notice-warning inline"><p><strong>' . esc_html( number_format_i18n( ( 1 - $shop['kept'] ) * 100, 0 ) . '% tiền đơn đặt bị hủy' ) . '</strong> ' . esc_html( $this->period() ) . ' (' . esc_html( number_format_i18n( ( 1 - (float) $shop['kept_orders'] ) * 100, 0 ) ) . '% số đơn)' . ( $skip['orders'] > 0 ? ', không tính các tài khoản trên' : '' ) . '. Plugin bỏ ' . (int) ShopEconomics::SKIP_DAYS . ' ngày gần nhất vì đơn mới chưa biết có bị hủy không. Shopee vẫn tính các đơn này vào doanh số và ROAS quảng cáo: mỗi 100 ₫ doanh số quảng cáo chỉ còn khoảng ' . esc_html( number_format_i18n( $shop['kept'] * 100, 0 ) ) . ' ₫ đơn thật.' . ( null !== $best && ! is_infinite( $best ) ? ' Vì vậy tính trung bình cả shop, ROAS dưới <strong>' . esc_html( self::decimal( $best ) ) . '</strong> là lỗ kể cả khi giá vốn bằng 0; món ít bị hủy có mức thấp hơn, món hay bị hủy có mức cao hơn, xem từng món ở tab Chiến dịch trên trang này.' : '' ) . ' Lý do hủy xem ở tab Đơn hủy trên trang này.</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- các phần đã escape.
	}

	/**
	 * Two charts side by side, never two scales in one.
	 *
	 * @param array{from:string,to:string} $range Range.
	 */
	private function charts( int $campaign_id, array $range ): void {
		$open  = AdsMetrics::shift( Time::format( time(), 'Y-m-d' ), -AdsMetrics::OPEN_DAYS );
		$since = $this->ads->coverage( $this->shop_id )['from'];
		$days  = $this->ads->days( $this->shop_id, $campaign_id, max( $range['from'], $since ), $range['to'] ); // Khoảng chưa có số liệu thì không vẽ cột trống.
		$bars  = AdsMetrics::buckets( $days );
		$spent = [];
		$sales = [];
		foreach ( $bars['rows'] as $row ) {
			$point   = [
				'label'  => $row['label'],
				'orders' => $row['sum']['orders'],
			];
			$spent[] = $point + [ 'value' => Money::major( $row['sum']['expense'] ) ];
			$sales[] = $point + [
				'value' => Money::major( $row['sum']['gmv'] ),
				'soft'  => $row['last'] > $open,
			];
		}
		[ $unit, $first ] = self::UNITS[ $bars['unit'] ];
		$note             = 'week' === $bars['unit'] ? ' Dưới mỗi cột là ngày thứ Hai đầu tuần.' : '';
		echo '<div class="opl-grid">';
		self::chart( 'Tiền quảng cáo theo ' . $unit, 'Tiền quảng cáo', $first, $spent, trim( $note ) );
		self::chart( 'Doanh số từ quảng cáo theo ' . $unit, 'Doanh số', $first, $sales, 'Cột nhạt: có ngày trong 7 ngày gần nhất, còn tăng.' . $note );
		echo '</div>';
	}

	/**
	 * @param array{from:string,to:string} $range Range.
	 */
	private function hour_charts( int $campaign_id, array $range ): void {
		$spent = [];
		$sales = [];
		foreach ( $this->ads->hours( $this->shop_id, $campaign_id, $range['from'], $range['to'] ) as $hour => $row ) {
			$point   = [
				'label'  => $hour . 'h',
				'orders' => $row['orders'],
			];
			$spent[] = $point + [ 'value' => Money::major( $row['expense'] ) ];
			$sales[] = $point + [ 'value' => Money::major( $row['gmv'] ) ];
		}
		if ( ! array_sum( array_column( $spent, 'value' ) ) ) {
			return;
		}
		echo '<div class="opl-grid">';
		self::chart( 'Tiền quảng cáo theo giờ trong ngày', 'Tiền quảng cáo', 'Giờ', $spent, AdsRepository::SHOP === $campaign_id ? '' : 'Số theo giờ của từng chiến dịch có từ ngày bật đồng bộ và giữ ' . AdsRepository::KEEP_HOURS_DAYS . ' ngày.' );
		self::chart( 'Doanh số theo giờ khách bấm quảng cáo', 'Doanh số', 'Giờ', $sales );
		echo '</div>';
	}

	/**
	 * @param array<int,array<string,mixed>> $points Points.
	 */
	private static function chart( string $title, string $value, string $first, array $points, string $note = '' ): void {
		echo '<div class="opl-card"><h2>' . esc_html( $title ) . '</h2><div class="opl-chart" data-title="' . esc_attr( $title ) . '" data-value="' . esc_attr( $value ) . '" data-first="' . esc_attr( $first ) . '" data-chart="' . esc_attr( (string) wp_json_encode( $points ) ) . '" data-unit="₫"></div>' . ( '' !== $note ? '<p class="opl-muted">' . esc_html( $note ) . '</p>' : '' ) . '</div>';
	}

	/* ---------- Chiến dịch ---------- */

	private function campaigns(): void {
		$range = Html::range( self::DAYS );
		$all   = $this->ads->campaigns( $this->shop_id );
		$sums  = $this->ads->totals( $this->shop_id, $range['from'], $range['to'] );
		$only  = self::param( 'status' );
		$old   = 0;
		$rows  = array_filter(
			$all,
			static function ( array $row, int $id ) use ( $only, $sums, &$old ): bool {
				if ( '' !== $only ) {
					return $row['status'] === $only;
				}
				// Chiến dịch đã đóng mà không tiêu đồng nào trong khoảng này thì không cần nhìn.
				$idle = in_array( $row['status'], [ 'ended', 'closed', 'deleted' ], true ) && empty( $sums[ $id ]['expense'] );
				$old += $idle ? 1 : 0;
				return ! $idle || '1' === self::param( 'all' );
			},
			ARRAY_FILTER_USE_BOTH
		);
		uksort(
			$rows,
			static function ( int $a, int $b ) use ( $sums ): int {
				return [ $sums[ $b ]['expense'] ?? 0, $b ] <=> [ $sums[ $a ]['expense'] ?? 0, $a ];
			}
		);
		$this->dates(
			$range,
			array_filter(
				[
					'view'   => 'campaigns',
					'status' => $only,
				]
			)
		);
		echo '<ul class="subsubsub"><li><a' . ( '' === $only ? ' class="current"' : '' ) . ' href="' . esc_url( self::link( $range, 'campaigns' ) ) . '">Tất cả <span class="count">(' . count( $all ) . ')</span></a></li>';
		foreach ( array_count_values( array_column( $all, 'status' ) ) as $status => $number ) {
			echo '<li> | <a' . ( $status === $only ? ' class="current"' : '' ) . ' href="' . esc_url( self::link( $range, 'campaigns', [ 'status' => $status ] ) ) . '">' . esc_html( self::STATUSES[ $status ][0] ?? $status ) . ' <span class="count">(' . (int) $number . ')</span></a></li>';
		}
		$goods = $this->ads->products( $this->shop_id, self::first_items( $rows ) );
		$said  = $this->said();
		$days  = $this->economics ? $this->queries()->order_days( $range['from_ts'], $range['to_ts'] + AdsMetrics::OPEN_DAYS * DAY_IN_SECONDS ) : [];
		echo '</ul><table class="widefat opl-ads opl-campaigns"><thead><tr><th>Chiến dịch</th><th class="num">Ngân sách/ngày</th><th class="num">ROAS</th><th class="num">Đã tiêu</th><th class="num">Doanh số</th><th class="num">Lãi sau QC</th><th class="num">Đơn</th><th class="num">Bấm (CTR)</th></tr></thead>';
		foreach ( $rows as $id => $row ) {
			$sum   = $sums[ $id ] ?? [];
			$rates = AdsMetrics::rates( $sum );
			$item  = AdsReview::item( $row );
			$kept  = AdsMetrics::kept( $sum, $days[ $item ] ?? [], $range['from'], $range['to'] );
			echo '<tbody><tr><td class="opl-ads__name">' . self::picture( $row, $goods ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- picture() trả HTML đã escape.
			echo '<a href="' . esc_url( self::link( $range, 'campaign', [ 'id' => $id ] ) ) . '"><strong>' . esc_html( self::name( $row, $id ) ) . '</strong></a> ' . wp_kses_post( self::status( $row['status'] ) ) . '<br><span class="opl-muted">' . esc_html( self::kind( $row ) ) . '</span></td>';
			echo '<td class="num">' . esc_html( self::budget( $row['budget'] ) ) . '</td><td class="num"><strong>' . esc_html( self::decimal( $rates['roas'] ) ) . '</strong><br><span class="opl-muted">mục tiêu ' . esc_html( self::target( $row ) ) . '<br>' . esc_html( $this->even( $item ) ) . '</span></td>';
			echo '<td class="num">' . Html::money( $sum['expense'] ?? 0 ) . '</td><td class="num">' . Html::money( $sum['gmv'] ?? 0 ) . '</td><td class="num">' . wp_kses_post( $this->profit( $kept, $item ) ) . '</td><td class="num">' . Html::number( $sum['orders'] ?? 0 ) . self::lost( $sum, $kept ) . ( null === $rates['cpa'] ? '' : '<br><span class="opl-muted">' . Html::money( $rates['cpa'] ) . '/đơn</span>' ) . '</td><td class="num">' . esc_html( self::clicks( $sum, $rates ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::* trả HTML đã escape.
			// Lời nhận định dài, nên nằm một dòng riêng rộng cả bảng, không chen vào giữa các cột số.
			echo ( isset( $said[ $id ] ) ? '<tr><td colspan="8" class="opl-campaigns__said"><div>' . wp_kses_post( $said[ $id ] ) . '</div></td></tr>' : '' ) . '</tbody>';
		}
		echo '<tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="8">Không có chiến dịch nào.</td></tr>';
		}
		if ( $old && '1' !== self::param( 'all' ) ) {
			echo '<tr><td colspan="8"><a href="' . esc_url( self::link( $range, 'campaigns', [ 'all' => '1' ] ) ) . '">Hiện thêm ' . (int) $old . ' chiến dịch đã kết thúc hoặc đã đóng, không tiêu đồng nào trong khoảng này</a></td></tr>';
		}
		echo '</tbody></table>';
		if ( $this->dossier ) {
			echo '<p class="opl-muted">Nhận định ở đây và ở tab Đề xuất là một: ' . self::who_ai() . ' là lời AI ở bản phân tích mới nhất, ' . self::who_rule() . ' là plugin tính từ số hôm nay, khi AI không viết hoặc khi cài đặt, số liệu đã khác lúc phân tích. Nhận định không theo khoảng ngày đang chọn. ' . esc_html( self::HOW_EVEN ) . ( $this->outdated ? ' <strong>Bản phân tích đó viết theo mức hòa vốn cũ, nên phân tích lại trước khi làm theo.</strong>' : '' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- who_*() trả HTML đã escape.
		}
	}

	/**
	 * What to do with each campaign and why, the same as the tab Đề xuất says. Only the owner sees it.
	 *
	 * @return array<int,string> Campaign id => HTML.
	 */
	private function said(): array {
		if ( ! $this->dossier ) {
			return [];
		}
		$now   = $this->dossier->core();
		$body  = (array) ( ( new AdviceRepository() )->reports( $this->shop_id )[0]['body'] ?? [] );
		$names = AdsProse::names( $now );
		$out   = [];

		$this->outdated = $body && AdsReport::is_outdated( $body );
		foreach ( $body ? (array) ( AdsReport::renewed( $body, $now )['campaigns'] ?? [] ) : AdsReport::by_numbers( $now ) as $review ) {
			$id         = (int) ( $review['campaign_id'] ?? 0 );
			$campaign   = (array) ( $now['campaigns'][ $id ] ?? [] );
			$out[ $id ] = self::judgement( (array) $review, $campaign, AdsProse::tidy( (string) ( $review['do'] ?? '' ), $names ) );
		}
		return array_filter( $out );
	}

	/**
	 * One campaign: what to do, then what it rests on.
	 *
	 * @param array<string,mixed> $review   Row of AdsReport::renewed().
	 * @param array<string,mixed> $campaign Campaign of the dossier, [] = it never spent anything.
	 * @param string              $todo     What to do, tidied.
	 * @return string HTML, '' = nothing to say.
	 */
	private static function judgement( array $review, array $campaign, string $todo ): string {
		$status = (string) ( $campaign['status'] ?? $review['status'] ?? '' );
		$check  = (array) ( $campaign['check'] ?? [] );
		$badge  = AdviceHtml::verdict( (string) ( $review['verdict'] ?? '' ), $status );
		if ( '' === $badge && '' === $todo ) {
			return '';
		}
		$live   = in_array( $status, AdsDiagnosis::LIVE, true );
		$day    = $live ? (string) ( $review['check_on'] ?? '' ) : '';
		$result = (string) ( $check['result'] ?? '' );
		$stop   = $live ? AdsDiagnosis::stop_text( $check ) : '';
		$why    = array_filter( [ (string) ( $check['result_text'] ?? '' ), $live && empty( $check['target_low'] ) ? (string) ( $check['target_text'] ?? '' ) : '', ! empty( $check['stop_hit'] ) || 'stop' === ( $review['verdict'] ?? '' ) ? '' : $stop ] ); // Đã bảo dừng thì không nhắc mốc dừng nữa.
		$out    = '<p class="opl-verdict__ai">' . ( AdsReport::BY_RULE === ( $review['by'] ?? '' ) ? self::who_rule() : self::who_ai() ) . ' ' . $badge . ' <strong>' . esc_html( $todo ) . '</strong>' . ( '' !== $day ? ' <span class="opl-muted">(xem lại ' . esc_html( self::day( $day ) ) . ')</span>' : '' );
		$out   .= $live && ! empty( $check['target_low'] ) ? '<br><span class="opl-bad">' . esc_html( AdsDiagnosis::goal_text( $check, (string) ( $review['verdict'] ?? '' ) ) ) . '</span>' : '';
		$out   .= ! empty( $check['stop_hit'] ) ? '<br><span class="opl-bad">' . esc_html( 'Đã tới mốc dừng khẩn. ' . $stop ) . '</span>' : '';
		$out   .= '' !== (string) ( $review['note'] ?? '' ) ? '<br><span class="opl-muted">' . esc_html( (string) $review['note'] ) . '</span>' : '';
		return $out . '</p>' . ( $why ? '<p>' . ( isset( AdsDiagnosis::RESULTS[ $result ] ) ? Html::badge( AdviceHtml::first_up( $result ), AdsDiagnosis::RESULTS[ $result ] ) . ' ' : '' ) . esc_html( implode( ' ', $why ) ) . '</p>' : '' );
	}

	/**
	 * Orders Shopee shows although every order of this product was cancelled.
	 *
	 * @param array<string,int> $sum  Sums as Shopee tells them.
	 * @param array<string,int> $kept AdsMetrics::kept().
	 * @return string HTML, '' when there are none.
	 */
	private static function lost( array $sum, array $kept ): string {
		$lost = (int) ( $sum['orders'] ?? 0 ) - (int) ( $kept['orders'] ?? 0 );
		return $lost > 0 ? '<br><span class="opl-bad opl-ads__lost" title="Shopee vẫn đếm đơn đã hủy trong đơn, doanh số và ROAS. Lãi sau quảng cáo đã bỏ các đơn này.">' . Html::number( $lost ) . ( 1 === $lost ? ' đơn đã bị hủy' : ' đơn đều bị hủy' ) . '</span>' : '';
	}

	/** Purple chip: the words next to it are the AI's. */
	public static function who_ai(): string {
		return '<span class="opl-who opl-who--ai" title="Nhận định của AI ở bản phân tích mới nhất">AI</span>';
	}

	/** Grey chip: the words next to it come from the plugin's own rules, without AI. */
	public static function who_rule(): string {
		return '<span class="opl-who opl-who--rule" title="Plugin tự kết luận từ số liệu, không dùng AI">Quy tắc</span>';
	}

	/** A verdict of AdsReport::VERDICTS, with what it means on hover. */
	public static function verdict_badge( string $key ): string {
		if ( ! isset( AdsReport::VERDICTS[ $key ] ) ) {
			return '';
		}
		return '<span title="' . esc_attr( AdsReport::VERDICT_MEANINGS[ $key ] ) . '">' . Html::badge( AdsReport::VERDICTS[ $key ][0], AdsReport::VERDICTS[ $key ][1] ) . '</span>';
	}

	/** Campaign id, linked to the campaign in Shopee's Seller Centre. */
	public static function seller_campaign( int $campaign_id ): string {
		return '<a class="opl-shopee-id" href="' . esc_url( AdsAdviceView::SELLER_URL . $campaign_id ) . '" target="_blank" rel="noopener noreferrer" title="Mở chiến dịch này trong Kênh Người Bán Shopee">ID ' . esc_html( (string) $campaign_id ) . ' ↗</a>';
	}

	/** Product id, linked to the product in Shopee's Seller Centre, and its page on Shopee. */
	public static function seller_item( int $shop_id, int $item_id ): string {
		return '<span class="opl-shopee-id">'
			. '<a href="' . esc_url( ProductLinks::seller_url( $item_id ) ) . '" target="_blank" rel="noopener noreferrer" title="Mở sản phẩm này trong Kênh Người Bán Shopee">ID ' . esc_html( (string) $item_id ) . ' ↗</a>'
			. ' · <a href="' . esc_url( ProductLinks::shopee_url( $shop_id, $item_id ) ) . '" target="_blank" rel="noopener noreferrer">Trang bán trên Shopee ↗</a></span>';
	}

	private function campaign( int $id ): void {
		$row = $this->ads->campaign( $this->shop_id, $id );
		if ( ! $row ) {
			echo '<div class="opl-empty"><h2>Không có chiến dịch này</h2></div>';
			return;
		}
		$range = Html::range( self::DAYS );
		$sum   = $this->ads->totals( $this->shop_id, $range['from'], $range['to'] )[ $id ] ?? [];
		$rates = AdsMetrics::rates( $sum );
		$goods = $this->ads->products( $this->shop_id, self::ids( $row['items'] ) );
		echo '<p><a href="' . esc_url( self::link( $range, 'campaigns' ) ) . '">← Mọi chiến dịch</a></p><h2 class="opl-ads__title">';
		echo self::picture( $row, $goods ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- picture() trả HTML đã escape.
		echo esc_html( self::name( $row, $id ) ) . ' ' . wp_kses_post( self::status( $row['status'] ) ) . '</h2>';
		$this->dates(
			$range,
			[
				'view' => 'campaign',
				'id'   => (string) $id,
			]
		);
		$said = $this->said()[ $id ] ?? '';
		if ( '' !== $said ) {
			echo '<div class="opl-card opl-verdict"><h2>Nhận định</h2>' . wp_kses_post( $said ) . '<p class="opl-muted">Lý do đầy đủ và mốc quyết định ở <a href="' . esc_url( Html::url( self::SLUG, [ 'view' => 'advice' ] ) . '#opl-campaign-' . $id ) . '">tab Đề xuất</a>.</p></div>';
		}
		echo '<div class="opl-kpis">';
		Html::kpi( 'Đã tiêu', Html::money( $sum['expense'] ?? 0 ), 'Ngân sách/ngày: ' . self::budget( $row['budget'] ) );
		Html::kpi( 'Doanh số', Html::money( $sum['gmv'] ?? 0 ), 'Riêng sản phẩm này: ' . Money::format( (int) ( $sum['direct_gmv'] ?? 0 ) ) );
		$item = AdsReview::item( $row );
		$days = $this->economics && $item ? $this->queries()->order_days( $range['from_ts'], $range['to_ts'] + AdsMetrics::OPEN_DAYS * DAY_IN_SECONDS )[ $item ] ?? [] : [];
		$kept = AdsMetrics::kept( $sum, $days, $range['from'], $range['to'] );
		Html::kpi( 'ROAS', self::decimal( $rates['roas'] ), ( null === $row['roas_target'] ? 'Không đặt mục tiêu' : 'Mục tiêu ' . self::target( $row ) ) . ', ' . $this->even( $item ) );
		if ( $this->economics ) {
			Html::kpi( 'Lãi sau quảng cáo', $this->profit( $kept, $item ), '' !== $this->economics->missing( $item ) ? 'Chưa tính được: ' . $this->economics->missing( $item ) : 'Đã trừ giá vốn, phí sàn, đóng gói, đơn hủy' . ( $this->economics->ads_tax() > 0 ? ', thuế quảng cáo ' . $this->economics->ads_tax() . '%' : '' ) );
		}
		Html::kpi( 'Đơn', Html::number( $sum['orders'] ?? 0 ) . self::lost( $sum, $kept ), null === $rates['cpa'] ? '' : 'Mỗi đơn tốn ' . Money::format( $rates['cpa'] ) );
		Html::kpi( 'Lượt xem', Html::number( $sum['views'] ?? 0 ), null === $rates['ctr'] ? '' : 'CTR ' . self::decimal( $rates['ctr'] ) . '%' );
		Html::kpi( 'Lượt bấm', Html::number( $sum['clicks'] ?? 0 ), null === $rates['cr'] ? '' : 'Tỷ lệ mua ' . self::decimal( $rates['cr'] ) . '% · mỗi lượt ' . Money::format( $rates['cpc'] ) );
		echo '</div>';
		$this->charts( $id, $range );
		$this->hour_charts( $id, $range );
		echo '<div class="opl-grid">';
		$this->campaign_settings( $id, $row );
		$this->campaign_changes( $id, (int) $row['first_at'] );
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $row Campaign.
	 */
	private function campaign_settings( int $id, array $row ): void {
		$items = self::ids( $row['items'] );
		$names = $this->ads->products( $this->shop_id, $items );
		$list  = [];
		foreach ( $items as $item_id ) {
			$list[] = Html::thumb( $names[ $item_id ]['image_url'] ?? '' ) . esc_html( $names[ $item_id ]['item_name'] ?? 'Sản phẩm ' . $item_id );
		}
		echo '<div class="opl-card"><h2>Cài đặt hiện tại</h2>';
		Html::kv(
			[
				'Loại'          => esc_html( self::kind( $row ) ),
				'Ngân sách'     => esc_html( self::budget( $row['budget'] ) ),
				'ROAS mục tiêu' => esc_html( self::target( $row ) ),
				'Thời gian'     => Html::date( $row['start_at'], 'd/m/Y' ) . ' – ' . ( (int) $row['end_at'] ? Html::date( $row['end_at'], 'd/m/Y' ) : 'không hạn' ),
				'Sản phẩm'      => $list ? '<div class="opl-ads__items"><div>' . implode( '</div><div>', $list ) . '</div></div>' : '—',
				'Từ khóa'       => '' !== (string) $row['keywords'] ? str_replace( '; ', '<br>', esc_html( $row['keywords'] ) ) : '—',
				'Mã chiến dịch' => esc_html( (string) $id ),
			]
		);
		echo '</div>';
	}

	private function campaign_changes( int $id, int $since ): void {
		$changes = $this->ads->changes( $this->shop_id, $id );
		echo '<div class="opl-card"><h2>Lịch sử thay đổi</h2>';
		if ( ! $changes ) {
			echo '<p class="opl-muted">Chưa thấy thay đổi nào từ ' . Html::date( $since, 'd/m/Y' ) . ', ngày plugin bắt đầu theo dõi chiến dịch này.</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>Lúc</th><th>Mục</th><th>Cũ</th><th>Mới</th></tr></thead><tbody>';
		foreach ( $changes as $change ) {
			echo '<tr><td>' . Html::date( $change['changed_at'] ) . '</td><td>' . esc_html( AdsRepository::WATCHED[ $change['field'] ] ?? $change['field'] ) . '</td><td>' . esc_html( self::value( $change['field'], (string) $change['old_value'] ) ) . '</td><td>' . esc_html( self::value( $change['field'], (string) $change['new_value'] ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table></div>';
	}

	/* ---------- Sản phẩm ---------- */

	private function products(): void {
		$range = Html::range( self::DAYS );
		$this->dates( $range, [ 'view' => 'products' ] );
		$sums = $this->ads->totals( $this->shop_id, $range['from'], $range['to'] );
		$rows = [];
		foreach ( $this->ads->campaigns( $this->shop_id ) as $id => $campaign ) {
			$items = self::ids( $campaign['items'] );
			if ( 1 !== count( $items ) || empty( $sums[ $id ] ) ) {
				continue; // Chiến dịch nhiều sản phẩm: Shopee không chia số theo sản phẩm.
			}
			foreach ( AdsMetrics::FIELDS as $field ) {
				$rows[ $items[0] ][ $field ] = ( $rows[ $items[0] ][ $field ] ?? 0 ) + $sums[ $id ][ $field ];
			}
		}
		echo '<div class="opl-card"><h2>Sản phẩm có chiến dịch riêng</h2><p>Cộng mọi chiến dịch của cùng một sản phẩm trong khoảng ngày đã chọn. "Đơn cả shop" là đơn thật của sản phẩm đó, gồm cả đơn không từ quảng cáo.</p>';
		$this->product_table( $rows, $this->queries()->sales_by_item( $range['from_ts'], $range['to_ts'] ), $range['from'], $range['to'] );
		echo '</div>';

		$items = $this->ads->items( $this->shop_id, AdsSync::ITEM_WINDOWS[1] );
		if ( '' === $items['day'] ) {
			return;
		}
		$total = $items['rows'][0] ?? [];
		unset( $items['rows'][0] );
		$from                = AdsMetrics::shift( $items['day'], 1 - AdsSync::ITEM_WINDOWS[1] );
		[ $from_ts, $to_ts ] = Time::day_range( $from, $items['day'] );
		echo '<div class="opl-card"><h2>GMV Max toàn shop, ' . (int) AdsSync::ITEM_WINDOWS[1] . ' ngày tới ' . Html::date( $to_ts, 'd/m/Y' ) . '</h2>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p>Cả chiến dịch: tiêu <strong>' . Html::money( $total['expense'] ?? 0 ) . '</strong>, doanh số <strong>' . Html::money( $total['gmv'] ?? 0 ) . '</strong>, ROAS <strong>' . esc_html( self::decimal( AdsMetrics::rates( $total )['roas'] ) ) . '</strong>. Sản phẩm ăn nhiều tiền xếp trước. Shopee chỉ cho số theo kỳ, không theo từng ngày.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$this->product_table( $items['rows'], $this->queries()->sales_by_item( $from_ts, $to_ts ), $from, $items['day'] );
		echo '</div>';
	}

	/**
	 * @param array<int,array<string,int>>                             $rows  item_id => AdsMetrics::FIELDS.
	 * @param array<int,array{orders:int,units:int,revenue:int}> $sales Queries::sales_by_item().
	 * @param string                                             $from  First day, Y-m-d.
	 * @param string                                             $to    Last day, Y-m-d.
	 */
	private function product_table( array $rows, array $sales, string $from, string $to ): void {
		uasort(
			$rows,
			static function ( array $a, array $b ): int {
				return $b['expense'] <=> $a['expense'];
			}
		);
		$products = $this->ads->products( $this->shop_id, array_keys( $rows ) );
		$days     = $this->economics && $rows ? $this->queries()->order_days( Time::day_range( $from, $from )[0], Time::day_range( $to, $to )[1] + AdsMetrics::OPEN_DAYS * DAY_IN_SECONDS ) : [];
		echo '<table class="widefat striped opl-ads"><thead><tr><th>Sản phẩm</th><th class="num">Đã tiêu</th><th class="num">Doanh số QC</th><th class="num">ROAS</th><th class="num">Lãi sau QC</th><th class="num">Đơn QC</th><th class="num">Bấm (CTR)</th><th class="num">Tỷ lệ mua</th><th class="num">Đơn cả shop</th><th class="num">Tồn</th></tr></thead><tbody>';
		foreach ( $rows as $item_id => $row ) {
			$rates = AdsMetrics::rates( $row );
			$kept  = AdsMetrics::kept( $row, $days[ $item_id ] ?? [], $from, $to );
			echo '<tr><td class="opl-ads__name">' . Html::thumb( $products[ $item_id ]['image_url'] ?? '' ) . '<strong>' . esc_html( $products[ $item_id ]['item_name'] ?? 'Sản phẩm ' . $item_id ) . '</strong><br><span class="opl-muted">' . (int) $item_id . '</span></td><td class="num">' . Html::money( $row['expense'] ) . '</td><td class="num">' . Html::money( $row['gmv'] ) . '</td><td class="num"><strong>' . esc_html( self::decimal( $rates['roas'] ) ) . '</strong><br><span class="opl-muted">' . esc_html( $this->even( (int) $item_id ) ) . '</span></td><td class="num">' . wp_kses_post( $this->profit( $kept, (int) $item_id ) ) . '</td><td class="num">' . Html::number( $row['orders'] ) . self::lost( $row, $kept ) . ( null === $rates['cpa'] ? '' : '<br><span class="opl-muted">' . Html::money( $rates['cpa'] ) . '/đơn</span>' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::* trả HTML đã escape.
			echo '<td class="num">' . esc_html( self::clicks( $row, $rates ) ) . '</td><td class="num">' . esc_html( null === $rates['cr'] ? '—' : self::decimal( $rates['cr'] ) . '%' ) . '</td><td class="num">' . Html::number( $sales[ $item_id ]['orders'] ?? 0 ) . '</td><td class="num">' . Html::number( $products[ $item_id ]['stock_total'] ?? null ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::* trả HTML đã escape.
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="10">Không có số liệu trong khoảng này.</td></tr>';
		}
		echo '</tbody></table>';
	}

	/* ---------- Thiết lập ---------- */

	private function setup( bool $on ): void {
		$this->guard( Caps::MANAGE );
		echo '<div class="opl-card' . ( $on ? ' opl-card--active' : '' ) . '"><h2>Đồng bộ quảng cáo ' . wp_kses_post( Html::badge( $on ? 'Đang bật' : 'Đang tắt', $on ? 'ok' : 'muted' ) ) . '</h2>';
		echo '<p>Mỗi giờ lấy số dư, chiến dịch và hiệu quả từ Dịch vụ Hiển thị Shopee. Phần này chỉ đọc.</p>';
		if ( $on ) {
			$this->progress();
			Html::form_start( 'opl_shopee_ads_refresh', 'opl-inline' );
			submit_button( 'Lấy số mới ngay', 'primary', '', false );
			echo '</form>';
			Html::form_start( 'opl_shopee_ads_settings', 'opl-inline' );
			echo '<button type="submit" class="button" name="go" value="off">Tắt đồng bộ</button></form>';
		} else {
			Html::form_start( 'opl_shopee_ads_settings' );
			echo '<p><button type="submit" class="button button-primary" name="go" value="on">Bật đồng bộ quảng cáo</button> <span class="opl-muted">Plugin kiểm tra quyền trước khi bật.</span></p></form>';
		}
		echo '</div>';
		$this->limits();
		$this->agent();
		$this->permission();
	}

	private function progress(): void {
		$cover = $this->ads->coverage( $this->shop_id );
		$last  = $this->plugin->scheduler()->status( Scheduler::H_ADS );
		$gmv   = $this->state['gmv_max'] ?? null;
		Html::kv(
			[
				'Lấy xong lúc'      => Html::date( $this->state['synced_at'] ?? 0 ),
				'Số liệu đã có'     => '' === $cover['from'] ? '—' : 'Từ ' . esc_html( self::day( $cover['from'] ) . ' tới ' . self::day( $cover['to'] ) ),
				'Lịch sử 6 tháng'   => empty( $this->job_state( AdsSync::BACKFILL )['done'] ) ? 'Đang lấy dần ở nền' : 'Đã lấy xong',
				'GMV Max toàn shop' => null === $gmv ? '—' : ( $gmv ? 'Có' : 'Shop không dùng' ),
				'Lỗi gần nhất'      => 'error' === ( $last['status'] ?? '' ) ? esc_html( (string) $last['message'] ) : 'Không có',
			]
		);
		$resume = max( (int) ( $this->state['resume_at'] ?? 0 ), (int) ( $this->job_state( AdsSync::BACKFILL )['resume_at'] ?? 0 ) );
		echo '<p class="opl-muted">' . ( $resume > time() ? 'Shopee đang giới hạn số lần hỏi. Plugin giữ phần đã lấy và tự lấy tiếp lúc ' . Html::date( $resume, 'H:i' ) . '.' : '' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::date trả HTML đã escape.
	}

	private function limits(): void {
		$settings = $this->plugin->settings();
		$writes   = (bool) $settings->get( 'ads_write' );
		echo '<div class="opl-card"><h2>Hạn mức, AI và quyền ghi ' . wp_kses_post( Html::badge( $writes ? 'Được ghi lên Shopee' : 'Chỉ đọc', $writes ? 'warn' : 'muted' ) ) . '</h2><p>Hạn mức áp dụng cho mọi đề xuất, của AI lẫn của agent. Chi vượt trần ngày hoặc tháng thì plugin báo trên trang quản trị và qua email, không tự dừng chiến dịch.</p>';
		Html::form_start( 'opl_shopee_ads_settings' );
		echo '<table class="form-table"><tbody>';
		foreach ( [
			'ads_cap_day'    => [ 'Trần chi mỗi ngày, cả shop', 'Không giới hạn' ],
			'ads_cap_month'  => [ 'Trần chi mỗi tháng, cả shop', 'Không giới hạn' ],
			'ads_budget_min' => [ 'Ngân sách mỗi chiến dịch, thấp nhất', 'Theo Shopee' ],
			'ads_budget_max' => [ 'Ngân sách mỗi chiến dịch, cao nhất', 'Chưa đặt' ],
		] as $key => [ $label, $empty ] ) {
			$value = (int) $settings->get( $key );
			echo '<tr><th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input type="text" inputmode="numeric" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ? number_format( $value, 0, ',', '.' ) : '' ) . '" placeholder="' . esc_attr( $empty ) . '"> ₫</td></tr>';
		}
		foreach ( [
			'ads_roas_min' => [ 'ROAS mục tiêu, thấp nhất', 'Theo hòa vốn' ],
			'ads_roas_max' => [ 'ROAS mục tiêu, cao nhất', 'Theo Shopee' ],
		] as $key => [ $label, $empty ] ) {
			$value = (float) $settings->get( $key );
			echo '<tr><th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input type="text" inputmode="decimal" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value > 0 ? str_replace( '.', ',', (string) $value ) : '' ) . '" placeholder="' . esc_attr( $empty ) . '"></td></tr>';
		}
		echo '<tr><th scope="row">AI phân tích</th><td><label><input type="checkbox" name="ads_ai" value="1"' . checked( (bool) $settings->get( 'ads_ai' ), true, false ) . '> Mỗi sáng sau 6 giờ, nhờ AI đọc số liệu và đề xuất</label><p class="description">Dùng kết nối ở trang Cấu hình AI. Mỗi ngày một lần; muốn xem ngay thì bấm "Phân tích ngay" ở tab Đề xuất.</p></td></tr>';
		echo '<tr><th scope="row">Ghi lên Shopee</th><td><label><input type="checkbox" name="ads_write" value="1"' . checked( $writes, true, false ) . '> Cho phép áp dụng đề xuất tôi đã duyệt vào Dịch vụ Hiển thị Shopee</label><p class="description">Cần đặt <strong>trần chi mỗi ngày</strong> và <strong>ngân sách cao nhất mỗi chiến dịch</strong> trước. Plugin chỉ tạm dừng, chạy lại, đổi ngân sách, đổi ROAS mục tiêu và mở chiến dịch mới, mỗi lần một việc, sau khi bạn bấm duyệt; không bao giờ xóa hay dừng hẳn. Gửi xong plugin đọc lại từ Shopee để đối chiếu.</p></td></tr>';
		echo '</tbody></table><p><button type="submit" class="button button-primary" name="go" value="save">Lưu</button></p></form></div>';
	}

	/** Key and instructions for an outside agent. */
	private function agent(): void {
		$info = AgentToken::info();
		$used = $info && $info['last_used'] ? Html::date( $info['last_used'] ) : 'chưa dùng';
		echo '<div class="opl-card"><h2>Kết nối Hermes agent ' . wp_kses_post( Html::badge( $info ? 'Đã có khóa' : 'Chưa kết nối', $info ? 'ok' : 'muted' ) ) . '</h2><p>Hermes, hoặc agent nào hiểu MCP, đọc được toàn bộ số liệu quảng cáo, doanh số, lãi lỗ và sự kiện ở đây, rồi nộp đề xuất vào tab Đề xuất. Agent không sửa được quảng cáo và không đọc được đơn hàng hay thông tin người mua.</p>';
		Html::kv(
			[
				'Địa chỉ MCP'   => '<code>' . esc_html( AgentController::url() ) . '</code>',
				'Khóa hiện tại' => $info ? '<code>' . esc_html( $info['hint'] ) . '</code> · tạo lúc ' . Html::date( $info['created_at'] ) . ' · dùng gần nhất: ' . $used : 'Chưa tạo',
			]
		);
		echo '<div class="opl-actions">';
		Html::form_start( 'opl_shopee_agent_token', 'opl-inline' );
		echo '<button type="submit" class="button' . ( $info ? '' : ' button-primary' ) . '" name="op" value="create">' . ( $info ? 'Tạo lại khóa (khóa cũ hết hiệu lực)' : 'Tạo khóa cho Hermes' ) . '</button></form>';
		if ( $info ) {
			Html::form_start( 'opl_shopee_agent_token', 'opl-inline' );
			echo '<button type="submit" class="button delete" name="op" value="revoke">Thu hồi khóa</button></form>';
		}
		echo '</div><details><summary>Cách nối Hermes</summary><ol><li>Tạo khóa ở trên, thêm vào tệp <code>~/.hermes/.env</code>: <code>OPALINA_AGENT_KEY=khóa-vừa-tạo</code></li><li>Thêm vào <code>~/.hermes/config.yaml</code>:<pre class="opl-raw">' . esc_html( self::hermes_config() ) . '</pre></li><li>Khởi động lại Hermes (hoặc gõ <code>/reload-mcp</code>), rồi hỏi: "Đọc get_guide và get_dossier của opalina, phân tích quảng cáo rồi nộp bằng submit_analysis".</li><li>Muốn Hermes tự làm mỗi sáng: <code>/cron add "0 8 * * *" "Đọc get_guide và get_dossier của opalina, phân tích quảng cáo rồi nộp bằng submit_analysis"</code></li></ol></details></div>';
	}

	private static function hermes_config(): string {
		return "mcp_servers:\n  opalina:\n    url: \"" . AgentController::url() . "\"\n    headers:\n      X-Opl-Token: \"\${OPALINA_AGENT_KEY}\"\n    timeout: 120";
	}

	private function permission(): void {
		$last = get_option( AdsProbe::OPTION, [] );
		$rows = is_array( $last ) && is_array( $last['rows'] ?? null ) ? $last['rows'] : [];
		$old  = $rows && (int) ( $last['at'] ?? 0 ) < time() - DAY_IN_SECONDS;
		echo '<div class="opl-card"><h2>Quyền của app</h2>';
		if ( $rows ) {
			echo '<table class="widefat striped"><tbody>';
			foreach ( $rows as $row ) {
				echo '<tr><td>' . wp_kses_post( Html::badge( self::PROBE_TONES[ $row['tone'] ] ?? '', (string) $row['tone'] ) ) . '</td><th scope="row">' . esc_html( $row['label'] ) . '</th><td>' . esc_html( $old && 'ok' === $row['tone'] ? 'App đọc được phần này.' : $row['text'] ) . '</td></tr>';
			}
			echo '</tbody></table><p class="opl-muted">Kiểm tra lúc ' . Html::date( (int) $last['at'] ) . ( $old ? '. Số tiền và số đơn của lần đó đã cũ nên không hiện ở đây; số mới xem ở tab Tổng quan.' : '' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( in_array( AdsProbe::NO_PERMISSION, array_column( $rows, 'tone' ), true ) ) {
			echo '<ol><li>Mở Shopee Open Platform Console → App của shop, kiểm tra app có nhóm quyền <strong>Ads</strong>.</li><li>Vào <a href="' . esc_url( Html::url( SettingsPage::SLUG ) ) . '">Cài đặt</a>, bấm <strong>Kết nối lại</strong> để shop cấp quyền mới.</li><li>Bấm kiểm tra lại ở đây.</li></ol>';
		}
		Html::form_start( 'opl_shopee_ads_probe' );
		submit_button( $rows ? 'Kiểm tra lại' : 'Kiểm tra quyền quảng cáo', 'secondary', '', false );
		echo '</form></div>';
	}

	/* ---------- Cách viết ---------- */

	/**
	 * @param array{from:string,to:string} $range Range to keep.
	 * @param array<string,scalar>         $args  More query args.
	 */
	private static function link( array $range, string $view, array $args = [] ): string {
		$keep = [
			'view' => $view,
			'from' => $range['from'],
			'to'   => $range['to'],
		];
		return Html::url( self::SLUG, $keep + $args );
	}

	/** "hòa vốn 2,30" of a product, 0 = the shop's average. */
	private function even( int $item_id ): string {
		$even = $this->economics ? $this->economics->even( $this->economics->margin( $item_id ) ) : null;
		if ( null === $even ) {
			$best = $this->economics ? $this->economics->even( $this->economics->best_margin( $item_id ) ) : null;
			return null !== $best && ! is_infinite( $best ) ? 'hòa vốn ≥ ' . self::decimal( $best ) : 'chưa rõ hòa vốn';
		}
		return is_infinite( $even ) ? 'bán lỗ sẵn' : 'hòa vốn ' . self::decimal( $even );
	}

	/**
	 * @param array<string,int> $sum Sums of an ad.
	 * @return string HTML.
	 */
	private function profit( array $sum, int $item_id ): string {
		$profit = $this->economics ? $this->economics->profit( $sum, $item_id ) : null;
		return '<span class="' . ( null !== $profit && $profit < 0 ? 'opl-bad' : '' ) . '">' . Html::money( $profit ) . '</span>';
	}

	/** "2026-12-16" → "16/12/2026". */
	private static function day( string $day ): string {
		return str_replace( '-', '/', AdsMetrics::api_day( $day ) );
	}

	private static function decimal( ?float $value, int $decimals = 2 ): string {
		return null === $value ? '—' : number_format_i18n( $value, $decimals );
	}

	/**
	 * @param array<string,mixed> $row Campaign.
	 */
	private static function target( array $row ): string {
		return self::decimal( null === $row['roas_target'] ? null : (float) $row['roas_target'] );
	}

	/**
	 * @param array<string,int>                $sum   Sums.
	 * @param array<string,float|int|null> $rates AdsMetrics::rates().
	 */
	private static function clicks( array $sum, array $rates ): string {
		return number_format_i18n( $sum['clicks'] ?? 0 ) . ( null === $rates['ctr'] ? '' : ' (' . self::decimal( (float) $rates['ctr'] ) . '%)' );
	}

	/**
	 * @param array<string,mixed> $row Campaign.
	 */
	private static function name( array $row, int $id ): string {
		return '' !== $row['name'] ? $row['name'] : 'Chiến dịch ' . $id;
	}

	public static function status( string $status ): string {
		$known = self::STATUSES[ $status ] ?? [ '' !== $status ? $status : 'Chưa rõ', 'muted' ];
		return Html::badge( $known[0], $known[1] );
	}

	/**
	 * @param mixed $minor Minor units; 0 = no limit, null = Shopee does not say.
	 */
	public static function budget( $minor ): string {
		return null === $minor ? '—' : ( 0 === (int) $minor ? 'Không giới hạn' : Money::format( (int) $minor ) );
	}

	/**
	 * @param array<string,mixed> $row Campaign.
	 */
	private static function kind( array $row ): string {
		return implode(
			' · ',
			array_filter(
				[
					'' !== $row['bidding'] ? 'Đặt giá ' . mb_strtolower( self::WORDS[ $row['bidding'] ] ?? $row['bidding'] ) : '',
					self::WORDS[ $row['placement'] ] ?? $row['placement'],
					'auto' === $row['ad_type'] ? 'Shopee chọn sản phẩm' : '',
				]
			)
		);
	}

	/**
	 * The first product of every campaign, whose picture stands for it.
	 *
	 * @param array<int,array<string,mixed>> $campaigns Campaigns.
	 * @return int[]
	 */
	public static function first_items( array $campaigns ): array {
		$out = [];
		foreach ( $campaigns as $campaign ) {
			$out[] = self::ids( $campaign['items'] )[0] ?? 0;
		}
		return array_values( array_unique( array_filter( $out ) ) );
	}

	/**
	 * Picture of a campaign: its first product, and how many more there are.
	 *
	 * @param array<string,mixed>            $campaign Campaign.
	 * @param array<int,array<string,mixed>> $products AdsRepository::products().
	 * @return string Escaped HTML.
	 */
	public static function picture( array $campaign, array $products ): string {
		$items = self::ids( $campaign['items'] );
		$image = $items ? Html::thumb( $products[ $items[0] ]['image_url'] ?? '' ) : '';
		return '<span class="opl-ads__picture">' . $image . ( count( $items ) > 1 ? '<span class="opl-ads__more">+' . ( count( $items ) - 1 ) . '</span>' : '' ) . '</span>';
	}

	/** A value of the change history, as the owner would write it. */
	private static function value( string $field, string $value ): string {
		switch ( $field ) {
			case 'budget':
				return self::budget( '' === $value ? null : $value );
			case 'roas_target':
				return self::decimal( '' === $value ? null : (float) $value );
			case 'status':
				return self::STATUSES[ $value ][0] ?? $value;
			case 'bidding':
			case 'placement':
				return self::WORDS[ $value ] ?? $value;
			case 'end_at':
				return (int) $value ? Time::format( (int) $value, 'd/m/Y' ) : 'không hạn';
		}
		return '' === $value ? '—' : $value;
	}

	/**
	 * @param mixed $list "1,2,3".
	 * @return int[]
	 */
	private static function ids( $list ): array {
		return array_values( array_filter( array_map( 'intval', explode( ',', (string) $list ) ) ) );
	}
}
