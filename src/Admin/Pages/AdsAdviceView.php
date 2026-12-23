<?php
/**
 * "Quảng cáo → Đề xuất": the newest analysis, what it proposes with the numbers behind it, and what became of earlier
 * proposals.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Ads\AdsAdvisor;
use Opalina\ShopeeSync\Ads\AdsEvidence;
use Opalina\ShopeeSync\Ads\AdsFit;
use Opalina\ShopeeSync\Ads\AdsMarket;
use Opalina\ShopeeSync\Ads\AdsProse;
use Opalina\ShopeeSync\Ads\AdsReport;
use Opalina\ShopeeSync\Ads\AdsResearch;
use Opalina\ShopeeSync\Ads\AdsRepository;
use Opalina\ShopeeSync\Ads\AdsWriter;
use Opalina\ShopeeSync\Ads\AdviceGuard;
use Opalina\ShopeeSync\Ads\AdviceRepository;
use Opalina\ShopeeSync\Ai\TavilyKeys;
use Opalina\ShopeeSync\Ai\WebTools;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AdsAdviceView {

	/** Trang của một chiến dịch trong Kênh Người bán. */
	const SELLER_URL = 'https://banhang.shopee.vn/portal/marketing/pas/product/manual/';

	const SELLER_HOME = 'https://banhang.shopee.vn/portal/marketing/pas/index';

	/** Trang sửa một sản phẩm trong Kênh Người bán. */
	const SELLER_ITEM_URL = 'https://banhang.shopee.vn/portal/product/';

	const TONES = [
		AdviceGuard::PAUSE  => 'warn',
		AdviceGuard::RESUME => 'ok',
		AdviceGuard::BUDGET => 'info',
		AdviceGuard::ROAS   => 'info',
		AdviceGuard::CREATE => 'ok',
		AdviceGuard::NOTE   => 'muted',
	];

	/** Số sản phẩm trong bảng nên chạy. */
	const FITS = 12;

	/** Số dòng nêu tên khi mức hòa vốn đổi sau lần phân tích. */
	const MAX_MOVED = 5;

	/** @var Plugin */
	private $plugin;

	/** @var int */
	private $shop_id;

	/** @var AdviceRepository */
	private $store;

	/** @var AdsRepository */
	private $ads;

	/** @var array<string,mixed>|null */
	private $dossier;

	/** @var array<int|string,string>|null */
	private $names;

	public function __construct( Plugin $plugin ) {
		$this->plugin  = $plugin;
		$this->shop_id = $plugin->report_shop_id();
		$this->store   = new AdviceRepository();
		$this->ads     = new AdsRepository();
	}

	public function render(): void {
		$this->store->expire( $this->shop_id, 0, time() );
		$report = $this->store->reports( $this->shop_id )[0] ?? null;
		$open   = $this->store->with_status( $this->shop_id, [ AdviceRepository::FRESH, AdviceRepository::CHECKING ] );

		[ $open, $stuck ] = $this->sorted( $open );

		$past  = array_filter(
			$this->store->with_status( $this->shop_id, [ AdviceRepository::APPLIED, AdviceRepository::FAILED, AdviceRepository::DISMISSED, AdviceRepository::DONE, AdviceRepository::UNDONE, AdviceRepository::EXPIRED ], 40 ),
			static function ( array $advice ): bool {
				return AdviceRepository::EXPIRED !== $advice['status'] || '' !== (string) $advice['result']; // Hết hạn vì để lâu thì không cần nhắc.
			}
		);
		$past  = array_slice( $past, 0, 20 );
		$goods = $this->ads->products( $this->shop_id, array_values( array_unique( array_filter( array_merge( array_column( $open, 'item_id' ), array_column( $stuck, 'item_id' ), array_column( $past, 'item_id' ) ) ) ) ) );
		if ( ! array_filter( $open, [ self::class, 'waits' ] ) ) {
			$this->plugin->notifier()->clear( 'ads_advice' );
		}
		echo '<div class="opl-advice-view" data-opl-ads="' . esc_attr( wp_create_nonce( 'opl_shopee_ads_status' ) ) . '" data-report="' . (int) ( $report['id'] ?? 0 ) . '">';
		$this->bar( $report );
		$this->started( $report ? AdsReport::started( $report['body'], $this->dossier() ) : [] ); // Đang tốn tiền nên báo trước.
		$this->altered( $report ? AdsReport::altered( $report['body'], $this->dossier() ) : [] );
		if ( $report && AdsReport::is_outdated( $report['body'] ) ) {
			echo '<div class="notice notice-warning inline"><p><strong>Bản phân tích này viết theo cách tính cũ.</strong> Từ bản 0.27.1, mức hòa vốn của từng món tính theo tỷ lệ đơn hủy của chính món đó, không lấy tỷ lệ chung của shop, nên nhận định và mốc ROAS trong phần chữ của AI có thể không còn đúng. Các con số plugin tính trên trang đã theo cách mới. Bấm <strong>Phân tích ngay</strong> ở trên để có bản mới trước khi làm theo.</p></div>';
		} elseif ( $report ) {
			$this->moved( AdsReport::moved( $report['body'], $this->dossier() ) );
		}
		$plan = new AdsPlanView( $this->plugin, $this->dossier(), $report ?? [], $open, [ $this, 'prose' ] );
		$plan->conclusion();
		$plan->menu();
		$this->todo( $open, $goods, $plan, null !== $report );
		$plan->flagships();
		$plan->campaigns();
		$plan->next_ads();
		foreach ( $open as $i => $advice ) {
			$this->advice( $advice, $goods, $i + 1, count( $open ) );
		}
		$this->stuck( $stuck );
		$plan->policy();
		$plan->audience();
		$plan->market();
		$plan->angles();
		$plan->detail();
		$this->fits();
		$this->past( $past, $goods );
		echo '<p class="opl-muted">Đơn bị hủy, tài khoản nghi đặt để phá và thư soạn sẵn gửi Shopee nằm ở <a href="' . esc_url( Html::url( AdsPage::SLUG, [ 'view' => 'cancels' ] ) ) . '">tab Đơn hủy</a>.</p>';
		echo '</div>';
	}

	/**
	 * Proposals the owner can act on, and those that may not be applied today with the reason. One whose campaign was
	 * changed since is closed: it would do something else than what it says.
	 *
	 * @param array<int,array<string,mixed>> $open Proposals waiting, newest first.
	 * @return array{0:array<int,array<string,mixed>>,1:array<int,array<string,mixed>>} The most worth doing first; the second have "why_not".
	 */
	private function sorted( array $open ): array {
		$ready = [];
		$stuck = [];
		foreach ( array_reverse( $open ) as $advice ) { // Đề xuất đáng làm nhất được ghi trước.
			$changed = self::waits( $advice ) ? AdviceGuard::outdated( $advice, $this->dossier() ) : [ 'why' => '' ];
			if ( '' !== $changed['why'] ) {
				$this->store->decide( (int) $advice['id'], $changed['done'] ? AdviceRepository::DONE : AdviceRepository::EXPIRED, $changed['why'], 0, time() );
				continue;
			}
			$problem = self::waits( $advice ) ? AdviceGuard::again( $advice, $this->dossier() )['problem'] : '';
			if ( '' !== $problem ) {
				$stuck[] = [ 'why_not' => $problem ] + $advice;
			} else {
				$ready[] = $advice;
			}
		}
		return [ $ready, $stuck ];
	}

	/**
	 * Proposals the rules refuse with the numbers of today.
	 *
	 * @param array<int,array<string,mixed>> $stuck sorted().
	 */
	private function stuck( array $stuck ): void {
		if ( ! $stuck ) {
			return;
		}
		echo '<div class="opl-card opl-stuck" id="opl-stuck"><h2>Đề xuất chưa làm được hôm nay</h2><p class="opl-muted">Lúc phân tích thì làm được, nhưng theo số hôm nay thì chưa nên. Đề xuất tự hết hạn sau ' . (int) AdviceRepository::FRESH_DAYS . ' ngày.</p><ul class="ul-disc">';
		foreach ( $stuck as $advice ) {
			$action = (string) $advice['action'];
			echo '<li id="opl-advice-' . (int) $advice['id'] . '">' . wp_kses_post( Html::badge( AdviceGuard::ACTIONS[ $action ] ?? $action, 'muted' ) ) . ' <strong>' . esc_html( $this->prose( $advice['body']['title'] ?? '' ) ) . '</strong>: ' . esc_html( (string) $advice['why_not'] ) . ' ';
			Html::form_start( 'opl_shopee_ads_advice', 'opl-inline' );
			echo '<input type="hidden" name="id" value="' . (int) $advice['id'] . '"><button type="submit" class="button-link" name="op" value="dismiss">Bỏ qua</button></form></li>';
		}
		echo '</ul></div>';
	}

	/**
	 * The dossier, built once for the page.
	 *
	 * @return array<string,mixed>
	 */
	private function dossier(): array {
		if ( null === $this->dossier ) {
			$this->dossier = AdsAdvisor::dossier( $this->plugin )->build();
		}
		return $this->dossier;
	}

	/**
	 * Costs or cancelled orders changed after the analysis: what the AI wrote goes by the old numbers.
	 *
	 * @param array<int,array{name:string,safe:bool,from:float,to:float}> $moved AdsReport::moved().
	 */
	private function moved( array $moved ): void {
		if ( ! $moved ) {
			return;
		}
		$lines = [];
		foreach ( array_slice( $moved, 0, self::MAX_MOVED ) as $row ) {
			$lines[] = $row['name'] . ': ' . ( $row['to'] > 0
				? ( $row['safe'] ? 'ROAS mục tiêu an toàn' : 'ROAS hòa vốn' ) . ' từ ' . Money::number( $row['from'], 2 ) . ' thành ' . Money::number( $row['to'], 2 )
				: 'nay bán là lỗ, kể cả khi không chạy quảng cáo' ) . '.';
		}
		$more = count( $moved ) - count( $lines );
		if ( $more > 0 ) {
			$lines[] = 'Và ' . $more . ' mục khác.';
		}
		echo '<div class="notice notice-warning inline"><p><strong>Mức hòa vốn đã đổi từ sau lần phân tích này</strong>, vì giá vốn, tiền đóng gói, phí sàn, thuế trên tiền quảng cáo, giá đang bán hoặc tỷ lệ hủy đơn đã khác:</p>' . AdviceHtml::lines( $lines ) . '<p>Các con số plugin tính trên trang đã theo mức mới, còn phần chữ của AI vẫn theo mức cũ. Bấm <strong>Phân tích ngay</strong> ở trên để có bản mới trước khi làm theo.</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lines() trả HTML đã escape.
	}

	/**
	 * Campaigns opened or run again after the analysis: they spend money on advice that was not written for them.
	 *
	 * @param array<int,array{campaign_id:int,name:string,budget:int,was:string,verdict:string}> $started AdsReport::started().
	 */
	private function started( array $started ): void {
		if ( ! $started ) {
			return;
		}
		echo '<div class="notice notice-warning inline"><p><strong>Có chiến dịch được mở hoặc chạy lại sau lần phân tích này:</strong></p><ul class="ul-disc">';
		foreach ( array_slice( $started, 0, self::MAX_MOVED ) as $row ) {
			$was = AdsPage::STATUSES[ $row['was'] ][0] ?? '';
			echo '<li><a href="#opl-campaign-' . (int) $row['campaign_id'] . '">' . esc_html( $row['name'] ) . '</a>' . esc_html( ( $row['budget'] > 0 ? ', ' . AdsEvidence::show( $row['budget'], '₫' ) . ' mỗi ngày' : '' ) . ( '' !== $was ? '. Lúc phân tích: ' . mb_strtolower( $was ) : '. Bản phân tích chưa xét chiến dịch này' ) . '. ' );
			echo isset( AdsReport::VERDICTS[ $row['verdict'] ] ) ? 'Theo số hôm nay: ' . AdsPage::verdict_badge( $row['verdict'] ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- verdict_badge() trả HTML đã escape.
			echo '</li>';
		}
		$more = count( $started ) - self::MAX_MOVED;
		echo ( $more > 0 ? '<li>' . esc_html( 'Và ' . $more . ' chiến dịch khác.' ) . '</li>' : '' ) . '</ul><p>Nhận định của các chiến dịch này trên trang là plugin tính từ số hôm nay, không phải lời AI viết lúc trước. Nếu shop không tự mở, vào Kênh Người Bán xem những ai đang có quyền quản lý quảng cáo. Bấm <strong>Phân tích ngay</strong> ở trên để AI xét lại.</p></div>';
	}

	/**
	 * Campaigns set otherwise after the analysis, not as it said: the AI wrote about settings that are gone.
	 *
	 * @param array<int,array{campaign_id:int,name:string,what:string[],low:bool}> $altered AdsReport::altered().
	 */
	private function altered( array $altered ): void {
		if ( ! $altered ) {
			return;
		}
		echo '<div class="notice notice-warning inline"><p><strong>Có chiến dịch đã được chỉnh sau lần phân tích này:</strong></p><ul class="ul-disc">';
		foreach ( array_slice( $altered, 0, self::MAX_MOVED ) as $row ) {
			echo '<li><a href="#opl-campaign-' . (int) $row['campaign_id'] . '">' . esc_html( $row['name'] ) . '</a>: ' . esc_html( implode( ', ', $row['what'] ) ) . '.' . ( $row['low'] ? ' <strong class="opl-bad">ROAS mục tiêu nay thấp hơn mức hòa vốn.</strong>' : '' ) . '</li>';
		}
		$more = count( $altered ) - self::MAX_MOVED;
		echo ( $more > 0 ? '<li>' . esc_html( 'Và ' . $more . ' chiến dịch khác.' ) . '</li>' : '' ) . '</ul><p>Lời AI viết trước khi đổi nên không dùng nữa; nhận định của các chiến dịch này trên trang là plugin tính từ số hôm nay. Mỗi lần đổi ROAS mục tiêu là máy học lại từ đầu, nên đừng đổi liên tục. Nếu shop không tự chỉnh, vào Kênh Người Bán xem những ai đang có quyền quản lý quảng cáo.</p></div>';
	}

	/**
	 * What the AI wrote, tidied: money with dots, dates as 24/12/2026, names instead of numbers.
	 *
	 * @param mixed $text Text.
	 */
	public function prose( $text ): string {
		if ( null === $this->names ) {
			$this->names = AdsProse::names( $this->dossier() );
		}
		return AdsProse::tidy( is_scalar( $text ) ? (string) $text : '', $this->names );
	}

	/**
	 * @param array<string,mixed> $advice Row.
	 */
	private static function waits( array $advice ): bool {
		return AdviceRepository::FRESH === $advice['status'];
	}

	/**
	 * @param array<string,mixed>|null $report Newest report.
	 */
	private function bar( ?array $report ): void {
		$shop  = $this->plugin->connected_shop();
		$state = $shop ? $this->plugin->state()->get( $shop['env'], $shop['shop_id'], AdsAdvisor::STATE ) : [];
		$ready = $this->plugin->ai()->ready();
		$now   = time();
		$busy  = AdsAdvisor::busy( $this->plugin, $state, $now );
		$since = max( (int) ( $state['started_at'] ?? 0 ), (int) ( $state['asked_at'] ?? 0 ) );
		echo '<div class="opl-ai-bar" data-busy="' . ( $busy ? '1' : '0' ) . '" data-elapsed="' . (int) ( $busy && $since > 0 ? max( 0, $now - $since ) : 0 ) . '"><strong class="opl-ai">AI phân tích quảng cáo</strong> ';
		if ( ! $ready ) {
			echo 'Chưa có kết nối AI. Mở <a href="' . esc_url( Html::url( AiPage::SLUG ) ) . '">Cấu hình AI</a> để bật.';
		} else {
			echo '<span class="opl-ai-bar__wait"' . ( $busy ? '' : ' hidden' ) . '>' . wp_kses_post( Html::badge( 'Đang phân tích', 'info' ) ) . ' <span class="opl-ai-bar__clock"></span> <strong class="opl-ai-bar__step">' . esc_html( $busy && '' !== AdsAdvisor::progress( $state ) ? AdsAdvisor::progress( $state ) . '.' : '' ) . '</strong> Làm từng bước ở nền, mỗi bước vài phút. Trang tự hiện kết quả khi xong, không cần tải lại.</span>';
			echo '<span class="opl-ai-bar__idle"' . ( $busy ? ' hidden' : '' ) . '>' . wp_kses_post( Html::badge( $this->plugin->settings()->get( 'ads_ai' ) ? 'Tự chạy mỗi sáng' : 'Chỉ chạy khi bấm', $this->plugin->settings()->get( 'ads_ai' ) ? 'ok' : 'muted' ) ) . ' ';
			Html::form_start( 'opl_shopee_ads_analyze', 'opl-inline opl-ai-bar__go' );
			echo '<button type="submit" class="button opl-ai">Phân tích ngay</button></form></span>';
		}
		echo '<p class="description">Plugin tính sẵn lãi lỗ, mức hòa vốn và độ đủ số liệu; AI đọc các số đó cùng doanh số, tồn kho, trang bán, từ khóa Shopee và kết quả tra cứu thị trường, làm qua ' . count( AdsAdvisor::STEPS ) . ' bước: ' . esc_html( mb_strtolower( implode( '; ', AdsAdvisor::STEPS ) ) ) . '. AI không đọc đơn hàng hay thông tin người mua. Không đề xuất nào tự áp dụng.</p>';
		if ( $ready ) {
			echo '<details class="opl-ai-sources"><summary>Tra cứu thị trường và nghiên cứu nâng cao</summary>';
			$this->web_status( $now );
			echo '</details>';
		}
		$error = ! empty( $state['error'] ) && ( ! $report || (int) ( $state['ended_at'] ?? 0 ) >= $report['created_at'] ) ? (string) $state['error'] : AdsAdvisor::broken( $this->plugin, $state, $now );
		echo '<p class="opl-bad opl-ai-bar__error"' . ( '' !== $error ? '>Lần phân tích gần nhất chưa xong: ' . esc_html( $error ) : ' hidden>' ) . '</p></div>';
	}

	/**
	 * Where the AI's look at the market comes from: the search tool of 9Router and Tavily Research, what is set up, how
	 * the last run went, and what to set up for the analysis to be more accurate.
	 */
	private function web_status( int $now ): void {
		$config   = $this->plugin->ai();
		$provider = AdsMarket::provider( $this->plugin->settings()->get( 'ai_search' ) );
		$tools    = WebTools::known( $config, $now, true );
		$setup    = '<a href="' . esc_url( Html::url( AiPage::SLUG ) ) . '">Shopee Sync → Cấu hình AI</a>';
		$list     = $tools && '' === $tools['error'] ? $tools['search'] : null; // null = chưa biết 9Router có gì.
		$found    = null === $list ? '' : ( $list ? '9Router đang có: ' . implode( ', ', $list ) . '.' : '9Router chưa bật công cụ tìm kiếm nào: mở trang quản lý 9Router → Media Providers → Web Fetch & Search, thêm Tavily (có 1.000 credit miễn phí mỗi tháng), Exa hoặc SearXNG.' );
		$unknown  = ! $tools ? 'Chưa dò được công cụ của 9Router.' : ( '' !== $tools['error'] ? 'Không dò được công cụ của 9Router: ' . $tools['error'] : '' );

		echo '<ul class="opl-ai-web"><li><strong>Tìm kiếm web qua 9Router:</strong> ';
		if ( '' === $provider ) {
			echo wp_kses_post( Html::badge( 'Chưa bật', 'warn' ) ) . ' ' . esc_html( 'Nên bật để AI so giá với món tương tự, xem xu hướng và các dịp sắp tới; chưa bật thì AI chỉ dựa vào số của shop. ' . ( '' !== $found ? $found : $unknown ) . ' Chọn công cụ ở ' );
			echo $setup . esc_html( ' → Tra cứu thị trường.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $setup đã escape.
		} elseif ( is_array( $list ) && ! in_array( $provider, $list, true ) ) {
			echo wp_kses_post( Html::badge( 'Chưa dùng được', 'bad' ) ) . ' ' . esc_html( '9Router chưa có công cụ "' . $provider . '" đang kết nối, nên mọi câu tìm sẽ lỗi. ' . ( $list ? $found . ' Chọn một tên trong đó ở ' : $found . ' Hoặc đổi công cụ ở ' ) );
			echo $setup . esc_html( ' → Tra cứu thị trường.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $setup đã escape.
		} else {
			$last = AdsMarket::last( $this->plugin );
			echo wp_kses_post( Html::badge( 'Đang bật: ' . $provider, null === $list ? 'info' : 'ok' ) ) . ' ';
			if ( $last ) {
				echo esc_html( 'Lần tìm gần nhất ' . Time::format( $last['at'], 'H:i d/m/Y' ) . ' qua ' . $last['provider'] . ': ' . $last['asked'] . ' câu' . ( $last['failed'] > 0 ? ', ' . $last['failed'] . ' câu lỗi (' . $last['error'] . ')' : ', không câu nào lỗi' ) . '. Mỗi ngày tìm một lần.' );
			} else {
				echo esc_html( 'Chưa tìm lần nào: lần phân tích tới sẽ tìm.' );
			}
			echo '' !== $unknown ? ' ' . esc_html( $unknown ) : '';
		}
		echo '</li><li><strong>Nghiên cứu nâng cao (Tavily Research):</strong> ';
		$level = $config->research();
		if ( '' === $level ) {
			echo wp_kses_post( Html::badge( 'Chưa bật', 'warn' ) ) . ' ' . esc_html( 'Nên bật: mỗi tuần 1 tới 3 lần, Tavily tự tìm và đọc nhiều trang rồi viết báo cáo có nguồn về quy định quảng cáo, phí sàn, tin tức, giá đối thủ của các món đang chạy, xu hướng và các dịp sắp tới. AI nhận định chính xác hơn so với chỉ đọc vài đoạn trích tìm kiếm. Bật và chọn số lần ở ' );
			echo $setup . esc_html( ' → Nghiên cứu nâng cao.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $setup đã escape.
		} elseif ( ! $config->tavily_keys() ) {
			echo wp_kses_post( Html::badge( 'Thiếu khóa Tavily', 'bad' ) ) . ' ' . esc_html( 'Lấy khóa ở app.tavily.com → API Keys rồi nhập ở ' );
			echo $setup . esc_html( ' → Nghiên cứu nâng cao.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $setup đã escape.
		} else {
			$state = AdsResearch::state( $this->plugin );
			$times = $config->research_times();
			$last  = AdsResearch::last_run( $state );
			$text  = [ $times . ( $times > 1 ? ' lần mỗi tuần, mỗi lần một chủ đề.' : ' lần mỗi tuần, hỏi gộp mọi chủ đề.' ) ];
			if ( ! empty( $state['pending']['at'] ) ) {
				$text[] = 'Tavily đang viết báo cáo "' . ( AdsResearch::TOPICS[ $state['pending']['topic'] ?? '' ][0] ?? 'Thị trường' ) . '" (bắt đầu ' . Time::format( (int) $state['pending']['at'], 'H:i d/m/Y' ) . '); lần phân tích sau sẽ lấy, không tốn thêm credit.';
			} else {
				$day    = AdsResearch::next_day( $state, $times, $now );
				$topic  = AdsResearch::TOPICS[ AdsResearch::next_topic( $state, $times ) ][0];
				$text[] = $day <= Time::format( $now, 'Y-m-d' )
					? 'Lần phân tích tới sẽ nghiên cứu "' . $topic . '" trước, chờ thêm tối đa ' . (int) round( AdsResearch::WAIT[ $level ] / 60 ) . ' phút.'
					: 'Lần tới từ ' . AdviceHtml::day( $day ) . ': "' . $topic . '".';
			}
			if ( ! empty( $state['error'] ) && ! empty( $state['error_at'] ) ) {
				$text[] = 'Lần gần nhất chưa được (' . Time::format( (int) $state['error_at'], 'H:i d/m/Y' ) . '): ' . (string) $state['error'];
			}
			$text[] = self::credits( $config->tavily_ids(), $config->tavily_rotate(), $state );
			echo wp_kses_post( Html::badge( 'Đang bật: ' . $level, empty( $state['error'] ) ? 'ok' : 'warn' ) ) . ' ' . esc_html( implode( ' ', array_filter( $text ) ) ) . ' Đổi số lần ở ';
			echo $setup . esc_html( ' → Nghiên cứu nâng cao.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $setup đã escape.
			$rows = [];
			foreach ( $state['reports'] as $topic => $report ) {
				$rows[] = AdsResearch::TOPICS[ $topic ][0] . ': ' . Time::format( (int) $report['at'], 'd/m/Y' ) . ', ' . count( (array) ( $report['sources'] ?? [] ) ) . ' nguồn' . ( ! empty( $report['credits'] ) ? ', ' . (int) $report['credits'] . ' credit' : '' ) . ( $now - (int) $report['at'] > AdsResearch::KEEP ? ' (đã cũ, AI không đọc nữa)' : '' );
			}
			echo $rows ? '<br>Báo cáo đang có:' . AdviceHtml::lines( $rows ) : ( $last ? '' : '<br>Chưa có báo cáo nào.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lines() trả HTML đã escape.
		}
		echo '</li></ul>';
	}

	/**
	 * What the Tavily keys have left, as Tavily last said.
	 *
	 * @param array<string,string> $keys Id => last four characters.
	 * @param array<string,mixed>  $ran  AdsResearch::state().
	 */
	private static function credits( array $keys, string $mode, array $ran ): string {
		$state = TavilyKeys::state();
		if ( count( $keys ) < 2 ) {
			$id    = (string) array_key_first( $keys );
			$usage = (array) ( $state['usage'][ $id ] ?? [] );
			return ! empty( $usage['limit'] ) ? 'Tavily: đã dùng ' . Money::number( (int) $usage['used'] ) . '/' . Money::number( (int) $usage['limit'] ) . ' credit' . ( '' !== (string) ( $usage['plan'] ?? '' ) ? ' của gói ' . $usage['plan'] : '' ) . ' (Tavily báo lúc ' . Time::format( (int) $usage['at'], 'H:i d/m' ) . AiPage::lag( $usage, AdsResearch::last_run( $ran, $id ) ) . ').' : '';
		}
		$total = TavilyKeys::total( array_keys( $keys ) );
		$now   = (string) ( $state['current'] ?? '' );
		return count( $keys ) . ' khóa Tavily, ' . ( 'turn' === $mode ? 'xoay vòng mỗi lần' : 'dùng một khóa tới khi gần hết credit' ) . ( isset( $keys[ $now ] ) ? ', đang dùng khóa ' . $keys[ $now ] : '' ) . ( $total['known'] > 0 ? '; còn ' . Money::number( max( 0, $total['limit'] - $total['used'] ) ) . '/' . Money::number( $total['limit'] ) . ' credit (' . $total['known'] . ' khóa đã đọc được).' : '.' );
	}

	/**
	 * What to do: the proposals in a few lines, each a link to its card, then the other jobs by day.
	 *
	 * @param array<int,array<string,mixed>> $open     Proposals, the most worth doing first.
	 * @param array<int,array<string,mixed>> $goods    AdsRepository::products().
	 * @param AdsPlanView                    $plan     Prints the jobs by day.
	 * @param bool                           $analysed There is an analysis.
	 */
	private function todo( array $open, array $goods, AdsPlanView $plan, bool $analysed ): void {
		if ( ! $open && ! $analysed ) {
			return;
		}
		echo '<div class="opl-card opl-todo" id="opl-todo"><h2>Việc cần làm</h2>';
		if ( $open ) {
			$this->waiting( $open, $goods );
		} else {
			echo '<p>Không có đề xuất nào chờ quyết định.</p>';
		}
		$plan->agenda();
		echo '</div>';
	}

	/**
	 * @param array<int,array<string,mixed>> $open  Proposals, the most worth doing first.
	 * @param array<int,array<string,mixed>> $goods AdsRepository::products().
	 */
	private function waiting( array $open, array $goods ): void {
		echo '<h3>Đề xuất chờ quyết định <span class="opl-todo__count">' . count( $open ) . '</span></h3>';
		echo '<p class="description">Đáng làm nhất ở trên cùng. Bấm vào từng dòng để xem lý do, căn cứ bằng số thật và nút quyết định. Không đề xuất nào tự áp dụng.</p><ol class="opl-todo__list">';
		foreach ( $open as $advice ) {
			$body   = $advice['body'];
			$action = (string) $advice['action'];
			$tone   = self::TONES[ $action ] ?? 'muted';
			$what   = array_filter(
				[
					mb_strimwidth( (string) ( $body['name'] ?? '' ), 0, 80, '…' ),
					AdviceGuard::NOTE === $action ? '' : AdviceHtml::first_up( AdsWriter::describe( $action, $body ) ),
				]
			);
			echo '<li class="opl-todo__item opl-todo__item--' . esc_attr( $tone ) . '">' . Html::thumb( $goods[ $advice['item_id'] ]['image_url'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::thumb trả HTML đã escape.
			echo '<a href="#opl-advice-' . (int) $advice['id'] . '">' . wp_kses_post( Html::badge( AdviceGuard::ACTIONS[ $action ] ?? $action, $tone ) ) . ' <strong>' . esc_html( $this->prose( $body['title'] ?? '' ) ) . '</strong></a> ';
			echo wp_kses_post( AdviceHtml::confidence( (string) ( $body['confidence'] ?? '' ) ) . ( AdviceRepository::CHECKING === $advice['status'] ? ' ' . Html::badge( 'Đang đối chiếu', 'warn' ) : '' ) );
			echo $what ? '<br><span class="opl-todo__what">' . esc_html( implode( ' · ', $what ) ) . '</span>' : '';
			echo '</li>';
		}
		echo '</ol>';
	}

	/**
	 * One proposal with its buttons.
	 *
	 * @param array<string,mixed>            $advice Row.
	 * @param array<int,array<string,mixed>> $goods  AdsRepository::products().
	 * @param int                            $no     Place in the list, from 1.
	 * @param int                            $count  Proposals in the list.
	 */
	private function advice( array $advice, array $goods, int $no, int $count ): void {
		$body   = $advice['body'];
		$action = (string) $advice['action'];
		$tone   = self::TONES[ $action ] ?? 'muted';
		echo '<div class="opl-card opl-advice opl-advice--' . esc_attr( $tone ) . '" id="opl-advice-' . (int) $advice['id'] . '"><div class="opl-advice__head">' . Html::thumb( $goods[ $advice['item_id'] ]['image_url'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::thumb trả HTML đã escape.
		echo '<span class="opl-advice__no">' . esc_html( 'Đề xuất ' . $no . '/' . $count ) . '</span> ' . wp_kses_post( Html::badge( AdviceGuard::ACTIONS[ $action ] ?? $action, $tone ) . ' ' . AdviceHtml::confidence( (string) ( $body['confidence'] ?? '' ) ) );
		echo '<h3>' . esc_html( $this->prose( $body['title'] ?? '' ) ) . '</h3>';
		echo '' !== (string) ( $body['name'] ?? '' ) ? '<p class="opl-advice__target">' . esc_html( ( ! empty( $advice['campaign_id'] ) ? 'Chiến dịch: ' : 'Sản phẩm: ' ) . (string) $body['name'] ) . '</p>' : '';
		echo '</div>';
		$this->settings_table( $action, $body );
		echo '<p class="opl-advice__why"><strong>Vì sao:</strong> ' . esc_html( $this->prose( $body['why'] ?? '' ) ) . '</p>';
		if ( ! empty( $body['steps'] ) ) {
			echo '<h4>Các bước</h4><ol class="opl-advice__steps"><li>' . implode( '</li><li>', array_map( 'esc_html', array_map( [ $this, 'prose' ], (array) $body['steps'] ) ) ) . '</li></ol>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã esc_html từng dòng.
		}
		if ( ! empty( $body['evidence'] ) || ! empty( $body['risk'] ) ) {
			echo '<details class="opl-advice__more"><summary>Căn cứ bằng số và rủi ro</summary>';
			echo AdviceHtml::evidence( (array) ( $body['evidence'] ?? [] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- evidence() trả HTML đã escape.
			echo ! empty( $body['risk'] ) ? '<p class="opl-advice__risk"><strong>Rủi ro:</strong> ' . esc_html( $this->prose( $body['risk'] ) ) . '</p>' : '';
			echo '</details>';
		}
		foreach ( (array) ( $body['warnings'] ?? [] ) as $warning ) {
			echo '<p class="opl-advice__warn">' . esc_html( (string) $warning ) . '</p>';
		}
		if ( AdviceRepository::CHECKING === $advice['status'] ) {
			echo '<p>' . wp_kses_post( Html::badge( 'Đang đối chiếu', 'warn' ) ) . ' Đã gửi lên Shopee, plugin đang chờ thấy thay đổi. Không cần làm gì thêm. <a class="opl-advice__top" href="#opl-todo">↑ Danh sách đề xuất</a></p></div>';
			return;
		}
		$writes = AdviceGuard::NOTE !== $action && $this->plugin->settings()->get( 'ads_write' );
		if ( AdviceGuard::NOTE !== $action && ! $writes ) {
			echo '<details><summary>Cách làm trong Kênh Marketing</summary>' . wp_kses_post( self::by_hand( $action, $advice['campaign_id'], $body ) ) . '</details>';
		}
		Html::form_start( 'opl_shopee_ads_advice', 'opl-advice__go' );
		echo '<input type="hidden" name="id" value="' . (int) $advice['id'] . '">';
		if ( $writes ) {
			echo '<button type="submit" class="button button-primary" name="op" value="apply" onclick="return confirm(\'' . esc_js( 'Ghi lên Shopee: ' . AdsWriter::describe( $action, $body ) . '?' ) . '\')">Duyệt và áp dụng lên Shopee</button> ';
		}
		echo '<button type="submit" class="button' . ( $writes ? '' : ' button-primary' ) . '" name="op" value="done">' . ( AdviceGuard::NOTE === $action ? 'Đã làm' : 'Tôi đã tự chỉnh' ) . '</button> <button type="submit" class="button-link" name="op" value="dismiss">Bỏ qua</button> <a class="opl-advice__top" href="#opl-todo">↑ Danh sách đề xuất</a></form></div>';
	}

	/**
	 * The exact values to set, old next to new.
	 *
	 * @param array<string,mixed> $body Body.
	 */
	private function settings_table( string $action, array $body ): void {
		$old = $body['old'] ?? [];
		$new = $body['new'] ?? [];
		if ( ! $new ) {
			return;
		}
		$status = static function ( $value ): string {
			return AdsPage::STATUSES[ (string) $value ][0] ?? '—';
		};
		$rows   = [
			'Trạng thái'         => [ $status( $old['status'] ?? '' ), $status( $new['status'] ?? '' ) ],
			'Ngân sách mỗi ngày' => [ AdsEvidence::show( $old['budget'] ?? null, '₫' ), AdsEvidence::show( $new['budget'] ?? null, '₫' ) ],
			'ROAS mục tiêu'      => [ self::roas( $old ), self::roas( $new ) ],
		];
		if ( AdviceGuard::CREATE === $action ) {
			$rows['Cách đặt giá'] = [ '—', 'GMV Max, tối đa doanh thu theo ROAS mục tiêu' ];
			$rows['Vị trí']       = [ '—', 'Tìm kiếm và khám phá' ];
			$rows['Thời gian']    = [ '—', AdviceHtml::day( (string) $new['start_date'] ) . ' – ' . ( '' !== (string) $new['end_date'] ? AdviceHtml::day( (string) $new['end_date'] ) : 'không hạn' ) ];
		}
		echo '<table class="widefat opl-advice__set"><thead><tr><th></th><th>Hiện tại</th><th>Đề xuất</th></tr></thead><tbody>';
		foreach ( $rows as $label => [ $before, $after ] ) {
			$changed = $before !== $after;
			echo '<tr' . ( $changed ? ' class="is-changed"' : '' ) . '><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $before ) . '</td><td>' . ( $changed ? '<strong>' . esc_html( $after ) . '</strong>' : esc_html( $after ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * @param array<string,mixed> $values Old or new values, [] = there is no campaign yet.
	 */
	private static function roas( array $values ): string {
		return $values && empty( $values['roas'] ) ? 'Không đặt' : AdsEvidence::show( $values['roas'] ?? null );
	}

	/**
	 * What to click when the plugin may not write.
	 *
	 * @param array<string,mixed> $body Body.
	 * @return string HTML.
	 */
	private static function by_hand( string $action, int $campaign_id, array $body ): string {
		$new   = $body['new'] ?? [];
		$steps = [ '<a href="' . esc_url( $campaign_id ? self::SELLER_URL . $campaign_id : self::SELLER_HOME ) . '" target="_blank" rel="noopener noreferrer">' . ( $campaign_id ? 'Mở chiến dịch này trong Kênh Marketing' : 'Mở Dịch vụ Hiển thị Shopee' ) . '</a>.' ];
		switch ( $action ) {
			case AdviceGuard::PAUSE:
				$steps[] = 'Bấm <strong>Tạm dừng</strong> ở khung bên phải. Đừng bấm Dừng hẳn hay Xóa, vì không chạy lại được.';
				break;
			case AdviceGuard::RESUME:
				$steps[] = 'Bấm <strong>Tiếp tục</strong> ở khung bên phải.';
				break;
			case AdviceGuard::BUDGET:
				$steps[] = 'Bấm bút chì cạnh <strong>Ngân sách</strong>, nhập ' . esc_html( AdsEvidence::show( $new['budget'] ?? null, '₫' ) ) . ' mỗi ngày.';
				break;
			case AdviceGuard::ROAS:
				$steps[] = 'Bấm bút chì cạnh <strong>Phương thức đặt giá thầu</strong>, chọn ROAS tùy chỉnh, nhập ' . esc_html( AdsEvidence::show( $new['roas'] ?? null ) ) . '.';
				break;
			case AdviceGuard::CREATE:
				$steps[] = 'Tạo Dịch vụ Hiển thị Sản phẩm, chọn sản phẩm <strong>' . esc_html( (string) ( $body['name'] ?? '' ) ) . '</strong>.';
				$steps[] = 'Ngân sách ' . esc_html( AdsEvidence::show( $new['budget'] ?? null, '₫' ) ) . ' mỗi ngày, ROAS tùy chỉnh ' . esc_html( AdsEvidence::show( $new['roas'] ?? null ) ) . '.';
		}
		$steps[] = 'Quay lại đây bấm <strong>Tôi đã tự chỉnh</strong> để plugin theo dõi kết quả.';
		return '<ol><li>' . implode( '</li><li>', $steps ) . '</li></ol>';
	}

	/** Products worth advertising, by fixed rules. */
	private function fits(): void {
		$rows = array_filter(
			$this->dossier()['products'],
			static function ( array $row ): bool {
				return $row['fit']['score'] > 0;
			}
		);
		uasort(
			$rows,
			static function ( array $a, array $b ): int {
				return [ $b['fit']['score'], $b['sold_90'] ] <=> [ $a['fit']['score'], $a['sold_90'] ];
			}
		);
		$rows  = array_slice( $rows, 0, self::FITS, true );
		$goods = $this->ads->products( $this->shop_id, array_keys( $rows ) );
		if ( ! $rows ) {
			return;
		}
		echo '<details class="opl-card opl-fits"><summary><h2>Điểm nên chạy quảng cáo theo quy tắc</h2> <span class="opl-muted">' . count( $rows ) . ' sản phẩm điểm cao nhất, plugin tự chấm, không dùng AI</span></summary>';
		echo '<details class="opl-fit-basis"><summary>Điểm này chấm theo gì, tin được tới đâu</summary><ul class="ul-disc">';
		echo '<li>Bắt đầu 50 điểm, cộng trừ theo từng lý do ghi ở cột "Vì sao". Không dùng AI, nên lần nào chấm cũng ra cùng kết quả.</li>';
		echo '<li>Nặng nhất là <strong>lãi</strong> và <strong>kết quả quảng cáo đã chạy</strong> của chính sản phẩm (cộng trừ 15 đến 50 điểm): ROAS đã đạt so với ROAS hòa vốn. Chưa có giá vốn thì plugin so với mức hòa vốn thấp nhất có thể của chính món đó, là mức lỗ kể cả khi hàng không tốn tiền vốn.</li>';
		echo '<li>Quảng cáo cũ đã đủ số liệu để kết luận là lỗ thì điểm không quá ' . (int) AdsFit::LOSING . ', dù món đó bán chạy hay nhiều đánh giá tới đâu.</li>';
		echo '<li>' . esc_html( AdsPage::HOW_EVEN ) . '</li>';
		echo '<li>Nhẹ hơn: số bán 90 ngày từ mọi nguồn, đánh giá, tồn kho, tỷ lệ mua trên lượt bấm so với cả shop, trang bán trên Shopee (tên, ảnh, video, mô tả, thuộc tính).</li>';
		echo '<li>Nhãn "nên chạy" của Shopee chỉ cộng 4 điểm, vì Shopee hưởng tiền quảng cáo.</li>';
		echo '<li><strong>Độ tin cậy</strong>: Cao khi đã biết giá vốn và có đủ đơn để so; Vừa khi có một trong hai; Thấp khi thiếu cả hai. Nhập giá vốn ở tab Giá vốn trên trang này để điểm đáng tin hơn.</li>';
		echo '<li>Điểm không biết đối thủ bán giá bao nhiêu hay khách đang tìm gì; phần đó AI đọc thêm khi bật tra cứu thị trường ở trang Cấu hình AI.</li></ul></details>';
		echo '<table class="widefat striped opl-ads"><thead><tr><th>Sản phẩm</th><th class="num">Điểm</th><th>Độ tin cậy</th><th>Vì sao</th><th class="num">ROAS hòa vốn</th><th class="num">ROAS đã đạt</th><th class="num">Shopee gợi ý ROAS</th><th class="num">Shopee gợi ý ngân sách</th></tr></thead><tbody>';
		foreach ( $rows as $id => $row ) {
			$hint             = $row['shopee_roas'] ?? [];
			$budget           = $row['shopee_budget'] ?? [];
			$past             = $row['ads_all'] ?? $row['ads_90'] ?? [];
			[ $trust, $tone ] = AdsFit::CONFIDENCE[ $row['fit']['confidence'] ?? AdsFit::LOW ];
			echo '<tr><td class="opl-ads__name">' . Html::thumb( $goods[ $id ]['image_url'] ?? '' ) . '<strong>' . esc_html( $row['name'] ) . '</strong><br><span class="opl-muted">' . esc_html( $row['line'] ) . ( ! empty( $row['campaigns'] ) ? ' · đã có chiến dịch' : '' ) . '</span></td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::thumb trả HTML đã escape.
			echo '<td class="num"><strong>' . (int) $row['fit']['score'] . '</strong></td><td>' . wp_kses_post( Html::badge( $trust, $tone ) ) . '</td><td><ul class="opl-fit">';
			foreach ( (array) ( $row['fit']['points'] ?? [] ) as [ $worth, $why ] ) {
				echo '<li class="' . ( $worth > 0 ? 'is-for' : ( $worth < 0 ? 'is-against' : 'is-note' ) ) . '"><span class="opl-fit__points">' . esc_html( ( $worth > 0 ? '+' : ( $worth < 0 ? '−' : '' ) ) . ( 0 !== $worth ? (string) abs( $worth ) : '·' ) ) . '</span> ' . esc_html( $why ) . '</li>';
			}
			echo '</ul></td><td class="num">' . esc_html( AdsEvidence::show( $row['break_even_roas'] ?? null ) ) . '</td><td class="num">' . ( $past ? esc_html( AdsEvidence::show( $past['roas'] ?? null ) ) . '<br><span class="opl-muted">' . esc_html( (int) ( $past['orders'] ?? 0 ) . ' đơn' ) . '</span>' . ( ! empty( $past['cancelled_orders'] ) ? '<br><span class="opl-bad">' . esc_html( (int) $past['cancelled_orders'] . ' đơn đều bị hủy' ) . '</span>' : '' ) : '—' ) . '</td><td class="num">' . esc_html( $hint ? implode( ' – ', array_map( [ AdsEvidence::class, 'show' ], array_values( array_unique( [ $hint['low'] ?? $hint['mid'] ?? 0, $hint['high'] ?? $hint['mid'] ?? 0 ] ) ) ) ) : '—' ) . '</td><td class="num">' . esc_html( AdsEvidence::show( $budget['suggested'] ?? null, '₫' ) ) . '</td></tr>';
		}
		echo '</tbody></table></details>';
	}

	/**
	 * @param array<int,array<string,mixed>> $rows  Decided advice.
	 * @param array<int,array<string,mixed>> $goods AdsRepository::products().
	 */
	private function past( array $rows, array $goods ): void {
		if ( ! $rows ) {
			return;
		}
		echo '<div class="opl-card"><h2>Đã quyết định</h2><table class="widefat striped opl-ads"><thead><tr><th>Đề xuất</th><th>Thay đổi</th><th>Kết quả</th><th class="num">7 ngày trước</th><th class="num">7 ngày sau</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			[ $label, $tone ] = AdviceRepository::STATUSES[ $row['status'] ] ?? [ $row['status'], 'muted' ];
			$went             = $this->store->outcome( $this->shop_id, $row, $this->ads, time() );
			echo '<tr><td class="opl-ads__name">' . Html::thumb( $goods[ $row['item_id'] ]['image_url'] ?? '' ) . '<strong>' . esc_html( (string) ( $row['body']['title'] ?? '' ) ) . '</strong><br><span class="opl-muted">' . Html::date( $row['decided_at'] ) . '</span></td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::* trả HTML đã escape.
			echo '<td>' . esc_html( AdviceGuard::NOTE === $row['action'] ? '—' : AdsWriter::describe( $row['action'], $row['body'] ) ) . '</td><td>' . wp_kses_post( Html::badge( $label, $tone ) ) . ( '' !== (string) $row['result'] ? '<br><span class="opl-muted">' . esc_html( (string) $row['result'] ) . '</span>' : '' ) . '</td>';
			echo '<td class="num">' . wp_kses_post( self::week( $went['before'] ?? null ) ) . '</td><td class="num">' . wp_kses_post( self::week( $went['after'] ?? null ) . ( $went && ! $went['final'] ? '<br><span class="opl-muted">còn tăng</span>' : '' ) ) . '</td><td>';
			if ( AdsWriter::reverse( $row ) && $this->plugin->settings()->get( 'ads_write' ) ) {
				$back = AdviceGuard::CREATE === $row['action'] ? 'Tạm dừng chiến dịch này' : 'Trả về số cũ';
				Html::form_start( 'opl_shopee_ads_advice', 'opl-inline' );
				echo '<input type="hidden" name="id" value="' . (int) $row['id'] . '"><button type="submit" class="button button-small" name="op" value="undo" onclick="return confirm(\'' . esc_js( 'Ghi lên Shopee: ' . mb_strtolower( $back ) . '?' ) . '\')">' . esc_html( $back ) . '</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * @param array<string,int|float|null>|null $week One side of AdviceRepository::outcome().
	 * @return string HTML.
	 */
	private static function week( ?array $week ): string {
		return $week ? 'ROAS <strong>' . esc_html( AdsEvidence::show( $week['roas'] ) ) . '</strong><br><span class="opl-muted">' . esc_html( AdsEvidence::show( $week['spent'], '₫' ) . ', ' . (int) $week['orders'] . ' đơn' ) . '</span>' : '—';
	}
}
