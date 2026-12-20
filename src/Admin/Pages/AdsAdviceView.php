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
use Opalina\ShopeeSync\Ads\AdsCalendar;
use Opalina\ShopeeSync\Ads\AdsEvidence;
use Opalina\ShopeeSync\Ads\AdsFit;
use Opalina\ShopeeSync\Ads\AdsMarket;
use Opalina\ShopeeSync\Ads\AdsMetrics;
use Opalina\ShopeeSync\Ads\AdsProse;
use Opalina\ShopeeSync\Ads\AdsResearch;
use Opalina\ShopeeSync\Ads\AdsRepository;
use Opalina\ShopeeSync\Ads\AdsWriter;
use Opalina\ShopeeSync\Ads\AdviceGuard;
use Opalina\ShopeeSync\Ads\AdviceRepository;
use Opalina\ShopeeSync\Ai\TavilyKeys;
use Opalina\ShopeeSync\Ai\WebTools;
use Opalina\ShopeeSync\Caps;
use Opalina\ShopeeSync\Costs\ShopEconomics;
use Opalina\ShopeeSync\Db\ShopRepository;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Reports\FraudReport;
use Opalina\ShopeeSync\Reports\Queries;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AdsAdviceView {

	/** Trang của một chiến dịch trong Kênh Người bán. */
	const SELLER_URL = 'https://banhang.shopee.vn/portal/marketing/pas/product/manual/';

	const SELLER_HOME = 'https://banhang.shopee.vn/portal/marketing/pas/index';

	const TONES = [
		AdviceGuard::PAUSE  => 'warn',
		AdviceGuard::RESUME => 'ok',
		AdviceGuard::BUDGET => 'info',
		AdviceGuard::ROAS   => 'info',
		AdviceGuard::CREATE => 'ok',
		AdviceGuard::NOTE   => 'muted',
	];

	const SOURCES = [
		AdsAdvisor::AI    => 'AI của plugin',
		AdsAdvisor::AGENT => 'Agent',
		AdsAdvisor::OWNER => 'Người quản trị',
	];

	/** Số sản phẩm trong bảng nên chạy. */
	const FITS = 12;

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
		$past   = $this->store->with_status( $this->shop_id, [ AdviceRepository::APPLIED, AdviceRepository::FAILED, AdviceRepository::DISMISSED, AdviceRepository::DONE, AdviceRepository::UNDONE ], 20 );
		$goods  = $this->ads->products( $this->shop_id, array_values( array_unique( array_filter( array_merge( array_column( $open, 'item_id' ), array_column( $past, 'item_id' ) ) ) ) ) );
		if ( ! array_filter( $open, [ self::class, 'waits' ] ) ) {
			$this->plugin->notifier()->clear( 'ads_advice' );
		}
		echo '<div class="opl-advice-view" data-opl-ads="' . esc_attr( wp_create_nonce( 'opl_shopee_ads_status' ) ) . '" data-report="' . (int) ( $report['id'] ?? 0 ) . '">';
		$this->bar( $report );
		if ( $report ) {
			$this->headline( $report );
		}
		if ( $open ) {
			$open = array_values( array_reverse( $open ) ); // Đề xuất đáng làm nhất được ghi trước.
			$this->todo( $open, $goods );
			foreach ( $open as $i => $advice ) {
				$this->advice( $advice, $goods, $i + 1, count( $open ) );
			}
		} elseif ( $report ) {
			echo '<div class="opl-card"><p>Không có đề xuất nào chờ quyết định.</p></div>';
		}
		if ( $report ) {
			$this->report( $report );
		}
		$this->fits();
		$this->cancellations();
		$this->past( $past, $goods );
		echo '</div>';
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
	 * What the AI wrote, tidied: money with dots, dates as 24/12/2026, names instead of numbers.
	 *
	 * @param mixed $text Text.
	 */
	private function prose( $text ): string {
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
			echo '<span class="opl-ai-bar__wait"' . ( $busy ? '' : ' hidden' ) . '>' . wp_kses_post( Html::badge( 'Đang phân tích', 'info' ) ) . ' <span class="opl-ai-bar__clock"></span> Thường mất 1–5 phút. Trang tự hiện kết quả khi xong, không cần tải lại.</span>';
			echo '<span class="opl-ai-bar__idle"' . ( $busy ? ' hidden' : '' ) . '>' . wp_kses_post( Html::badge( $this->plugin->settings()->get( 'ads_ai' ) ? 'Tự chạy mỗi sáng' : 'Chỉ chạy khi bấm', $this->plugin->settings()->get( 'ads_ai' ) ? 'ok' : 'muted' ) ) . ' ';
			Html::form_start( 'opl_shopee_ads_analyze', 'opl-inline opl-ai-bar__go' );
			echo '<button type="submit" class="button opl-ai">Phân tích ngay</button></form></span>';
		}
		echo '<p class="description">AI đọc toàn bộ số liệu quảng cáo từ ngày đầu của từng chiến dịch, doanh số, giá vốn, tồn kho, khuyến mãi và trang bán trên Shopee, không đọc đơn hàng hay thông tin người mua. Mọi đề xuất phải có căn cứ và được plugin kiểm lại; không đề xuất nào tự áp dụng.</p>';
		if ( $ready ) {
			$this->web_status( $now );
		}
		echo '<p class="opl-bad opl-ai-bar__error"' . ( ! empty( $state['error'] ) && ( ! $report || (int) ( $state['ended_at'] ?? 0 ) >= $report['created_at'] ) ? '>Lần phân tích gần nhất chưa được: ' . esc_html( (string) $state['error'] ) : ' hidden>' ) . '</p></div>';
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
			echo wp_kses_post( Html::badge( 'Chưa bật', 'warn' ) ) . ' ' . esc_html( 'Nên bật mức mini: mỗi tuần Tavily tự tìm và đọc nhiều trang rồi viết một báo cáo có nguồn về giá đối thủ của các món đang chạy, xu hướng năm nay và năm sau, các dịp sắp tới. AI nhận định chính xác hơn so với chỉ đọc vài đoạn trích tìm kiếm. Mức mini tốn khoảng 4–110 credit mỗi lần, nằm trong 1.000 credit miễn phí mỗi tháng của Tavily. Bật ở ' );
			echo $setup . esc_html( ' → Nghiên cứu nâng cao.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $setup đã escape.
		} elseif ( ! $config->tavily_keys() ) {
			echo wp_kses_post( Html::badge( 'Thiếu khóa Tavily', 'bad' ) ) . ' ' . esc_html( 'Lấy khóa ở app.tavily.com → API Keys rồi nhập ở ' );
			echo $setup . esc_html( ' → Nghiên cứu nâng cao.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $setup đã escape.
		} else {
			$state  = AdsResearch::state( $this->plugin );
			$report = (array) ( $state['report'] ?? [] );
			$text   = [];
			if ( ! empty( $state['pending']['at'] ) ) {
				$text[] = 'Tavily đang viết báo cáo (bắt đầu ' . Time::format( (int) $state['pending']['at'], 'H:i d/m/Y' ) . '); lần phân tích sau sẽ lấy, không tốn thêm credit.';
			}
			if ( ! empty( $report['at'] ) ) {
				$text[] = 'Báo cáo gần nhất ' . Time::format( (int) $report['at'], 'd/m/Y' ) . ': ' . count( (array) ( $report['sources'] ?? [] ) ) . ' nguồn' . ( ! empty( $report['credits'] ) ? ', ' . (int) $report['credits'] . ' credit' : '' ) . '. Báo cáo mới từ ' . Time::format( (int) $report['at'] + AdsResearch::EVERY, 'd/m/Y' ) . '.';
			} elseif ( empty( $state['pending'] ) ) {
				$text[] = 'Chưa có báo cáo: lần phân tích tới sẽ nghiên cứu, chờ thêm tối đa ' . (int) round( AdsResearch::WAIT[ $level ] / 60 ) . ' phút.';
			}
			if ( ! empty( $state['error'] ) && ! empty( $state['error_at'] ) ) {
				$text[] = 'Lần gần nhất chưa được (' . Time::format( (int) $state['error_at'], 'H:i d/m/Y' ) . '): ' . (string) $state['error'];
			}
			$text[] = self::credits( $config->tavily_ids(), $config->tavily_rotate(), $report );
			echo wp_kses_post( Html::badge( 'Đang bật: ' . $level, empty( $state['error'] ) ? 'ok' : 'warn' ) ) . ' ' . esc_html( implode( ' ', array_filter( $text ) ) );
			if ( 'pro' === $level ) {
				echo ' ' . esc_html( 'Mức pro tốn nhiều credit (một báo cáo có thể hơn 200 credit); mức mini thường đủ cho câu hỏi của shop, đổi ở ' );
				echo $setup . esc_html( ' → Nghiên cứu nâng cao.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $setup đã escape.
			}
		}
		echo '</li></ul>';
	}

	/**
	 * What the Tavily keys have left, as Tavily last said.
	 *
	 * @param array<string,string> $keys   Id => last four characters.
	 * @param array<string,mixed>  $report Last report.
	 */
	private static function credits( array $keys, string $mode, array $report ): string {
		$state = TavilyKeys::state();
		if ( count( $keys ) < 2 ) {
			$id    = (string) array_key_first( $keys );
			$usage = (array) ( $state['usage'][ $id ] ?? [] );
			return ! empty( $usage['limit'] ) ? 'Tavily: đã dùng ' . Money::number( (int) $usage['used'] ) . '/' . Money::number( (int) $usage['limit'] ) . ' credit' . ( '' !== (string) ( $usage['plan'] ?? '' ) ? ' của gói ' . $usage['plan'] : '' ) . ' (Tavily báo lúc ' . Time::format( (int) $usage['at'], 'H:i d/m' ) . AiPage::lag( $usage, $report, $id ) . ').' : '';
		}
		$total = TavilyKeys::total( array_keys( $keys ) );
		$now   = (string) ( $state['current'] ?? '' );
		return count( $keys ) . ' khóa Tavily, ' . ( 'turn' === $mode ? 'xoay vòng mỗi lần' : 'dùng một khóa tới khi gần hết credit' ) . ( isset( $keys[ $now ] ) ? ', đang dùng khóa ' . $keys[ $now ] : '' ) . ( $total['known'] > 0 ? '; còn ' . Money::number( max( 0, $total['limit'] - $total['used'] ) ) . '/' . Money::number( $total['limit'] ) . ' credit (' . $total['known'] . ' khóa đã đọc được).' : '.' );
	}

	/**
	 * The last report of Tavily Research, folded: the parts in plain text and the sources by number, as the report cites
	 * them.
	 */
	private function research(): void {
		$state  = AdsResearch::state( $this->plugin );
		$report = (array) ( $state['report'] ?? [] );
		if ( '' === $this->plugin->ai()->research() || empty( $report['parts'] ) ) {
			return;
		}
		$count = (int) ( $report['total'] ?? count( (array) ( $report['sources'] ?? [] ) ) );
		echo '<details class="opl-research"><summary>Báo cáo nghiên cứu của Tavily Research ' . esc_html( (string) ( $report['model'] ?? '' ) ) . ', ngày ' . Html::date( (int) $report['at'], 'd/m/Y' ) . ' (' . (int) $count . ' nguồn)</summary>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::date trả HTML đã escape.
		foreach ( AdsResearch::PARTS as $key => $label ) {
			if ( ! empty( $report['parts'][ $key ] ) ) {
				echo '<h4>' . esc_html( $label ) . '</h4>' . wp_kses_post( wpautop( esc_html( (string) $report['parts'][ $key ] ) ) );
			}
		}
		if ( ! empty( $report['sources'] ) ) {
			$shown = count( (array) $report['sources'] );
			echo '<h4>Nguồn</h4>' . ( $count > $shown ? '<p class="opl-muted">' . esc_html( 'Báo cáo dẫn ' . $shown . ' trong ' . $count . ' nguồn Tavily đã đọc; số trong ngoặc vuông ứng với số thứ tự dưới đây.' ) . '</p>' : '' ) . '<ol class="opl-research__sources">';
			foreach ( array_values( (array) $report['sources'] ) as $i => $source ) {
				$host = (string) wp_parse_url( (string) $source['url'], PHP_URL_HOST );
				echo '<li value="' . (int) ( $source['n'] ?? $i + 1 ) . '"><a href="' . esc_url( (string) $source['url'] ) . '" target="_blank" rel="noopener noreferrer nofollow">' . esc_html( '' !== (string) $source['title'] ? (string) $source['title'] : $host ) . '</a> <span class="opl-muted">' . esc_html( (string) preg_replace( '/^www\./', '', $host ) ) . '</span></li>';
			}
			echo '</ol>';
		}
		echo '<p class="opl-muted">Tư liệu từ web, có thể cũ hoặc sai. Plugin không gửi tên shop, đơn hàng hay người mua cho Tavily.</p></details>';
	}

	/**
	 * Who analysed, when, and the gist: above the proposals, so they are read with it.
	 *
	 * @param array<string,mixed> $report Row.
	 */
	private function headline( array $report ): void {
		$body = $report['body'];
		echo '<div class="opl-card opl-report"><p class="opl-report__meta">' . esc_html( self::SOURCES[ $report['source'] ] ?? $report['source'] ) . ( '' !== $report['author'] ? ' · ' . esc_html( $report['author'] ) : '' ) . ' · ' . Html::date( $report['created_at'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::date trả HTML đã escape.
		echo '<h2>' . esc_html( $this->prose( $body['headline'] ?? '' ) ) . '</h2>';
		if ( ! empty( $body['summary'] ) ) {
			echo '<ul class="ul-disc"><li>' . implode( '</li><li>', array_map( 'esc_html', array_map( [ $this, 'prose' ], (array) $body['summary'] ) ) ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã esc_html từng dòng.
		}
		echo '<p class="opl-muted">Phân tích chi tiết (gốc rễ, từng chiến dịch, trang bán, thị trường, các dịp) nằm dưới phần đề xuất.</p></div>';
	}

	/**
	 * The proposals in a few lines, each a link to its card: what to do, to what, and how sure.
	 *
	 * @param array<int,array<string,mixed>> $open  Proposals, the most worth doing first.
	 * @param array<int,array<string,mixed>> $goods AdsRepository::products().
	 */
	private function todo( array $open, array $goods ): void {
		echo '<div class="opl-card opl-todo" id="opl-todo"><h2>Đề xuất chờ quyết định <span class="opl-todo__count">' . count( $open ) . '</span></h2>';
		echo '<p class="description">Đáng làm nhất ở trên cùng. Bấm vào từng dòng để xem lý do, căn cứ bằng số thật và nút quyết định. Không đề xuất nào tự áp dụng.</p><ol class="opl-todo__list">';
		foreach ( $open as $advice ) {
			$body   = $advice['body'];
			$action = (string) $advice['action'];
			$tone   = self::TONES[ $action ] ?? 'muted';
			$what   = array_filter(
				[
					mb_strimwidth( (string) ( $body['name'] ?? '' ), 0, 80, '…' ),
					AdviceGuard::NOTE === $action ? '' : self::first_up( AdsWriter::describe( $action, $body ) ),
				]
			);
			echo '<li class="opl-todo__item opl-todo__item--' . esc_attr( $tone ) . '">' . Html::thumb( $goods[ $advice['item_id'] ]['image_url'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::thumb trả HTML đã escape.
			echo '<a href="#opl-advice-' . (int) $advice['id'] . '">' . wp_kses_post( Html::badge( AdviceGuard::ACTIONS[ $action ] ?? $action, $tone ) ) . ' <strong>' . esc_html( $this->prose( $body['title'] ?? '' ) ) . '</strong></a> ';
			echo wp_kses_post( self::confidence( (string) ( $body['confidence'] ?? '' ) ) . ( AdviceRepository::CHECKING === $advice['status'] ? ' ' . Html::badge( 'Đang đối chiếu', 'warn' ) : '' ) );
			echo $what ? '<br><span class="opl-todo__what">' . esc_html( implode( ' · ', $what ) ) . '</span>' : '';
			echo '</li>';
		}
		echo '</ol></div>';
	}

	private static function first_up( string $text ): string {
		return mb_strtoupper( mb_substr( $text, 0, 1 ) ) . mb_substr( $text, 1 );
	}

	/**
	 * Everything the AI found, below the proposals.
	 *
	 * @param array<string,mixed> $report Row.
	 */
	private function report( array $report ): void {
		$body  = $report['body'];
		$parts = array_intersect_key( $body, array_flip( [ 'root_causes', 'campaigns', 'products', 'strategy', 'events', 'doubts', 'missing', 'rejected' ] ) );
		if ( ! array_filter( $parts ) && empty( $body['market']['now'] ) && empty( $body['market']['next_year'] ) ) {
			return;
		}
		echo '<div class="opl-card opl-report opl-report--detail"><h2>Phân tích chi tiết</h2>';
		foreach ( (array) ( $body['root_causes'] ?? [] ) as $i => $cause ) {
			echo 0 === $i ? '<h3>Gốc rễ của vấn đề</h3>' : '';
			echo '<div class="opl-report__event"><strong>' . esc_html( $this->prose( $cause['problem'] ?? '' ) ) . '</strong>';
			echo '' !== (string) ( $cause['detail'] ?? '' ) ? '<p>' . esc_html( $this->prose( $cause['detail'] ) ) . '</p>' : '';
			echo '' !== (string) ( $cause['fix'] ?? '' ) ? '<p><strong>Cách xử lý:</strong> ' . esc_html( $this->prose( $cause['fix'] ) ) . '</p>' : '';
			self::evidence( (array) ( $cause['evidence'] ?? [] ) );
			echo '</div>';
		}
		foreach ( (array) ( $body['campaigns'] ?? [] ) as $i => $review ) {
			echo 0 === $i ? '<h3>Từng chiến dịch, từ lúc mở tới nay</h3>' : '';
			echo '<div class="opl-report__event"><strong>' . esc_html( (string) ( $review['name'] ?? '' ) ) . '</strong> ' . wp_kses_post( self::verdict( (string) ( $review['verdict'] ?? '' ) ) );
			echo '<p>' . esc_html( $this->prose( $review['story'] ?? '' ) ) . '</p>';
			self::evidence( (array) ( $review['evidence'] ?? [] ) );
			echo '</div>';
		}
		foreach ( (array) ( $body['products'] ?? [] ) as $i => $review ) {
			echo 0 === $i ? '<h3>Trang bán và đối thủ</h3>' : '';
			echo '<div class="opl-report__event"><strong>' . esc_html( (string) ( $review['name'] ?? '' ) ) . '</strong>';
			foreach ( [
				'listing' => 'Trang bán',
				'market'  => 'So với món tương tự',
				'fix'     => 'Sửa trước',
			] as $key => $label ) {
				echo '' !== (string) ( $review[ $key ] ?? '' ) ? '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $this->prose( $review[ $key ] ) ) . '</p>' : '';
			}
			self::evidence( (array) ( $review['evidence'] ?? [] ) );
			self::sources( (array) ( $review['sources'] ?? [] ) );
			echo '</div>';
		}
		$market = (array) ( $body['market'] ?? [] );
		if ( ! empty( $market['now'] ) || ! empty( $market['next_year'] ) ) {
			echo '<h3>Thị trường trang sức</h3>';
			echo ! empty( $market['now'] ) ? '<p><strong>Năm nay:</strong> ' . esc_html( $this->prose( $market['now'] ) ) . '</p>' : '';
			echo ! empty( $market['next_year'] ) ? '<p><strong>Năm sau:</strong> ' . esc_html( $this->prose( $market['next_year'] ) ) . '</p>' : '';
			self::sources( (array) ( $market['sources'] ?? [] ) );
		}
		$this->research();
		if ( ! empty( $body['strategy'] ) ) {
			echo '<h3>Chiến lược 30 ngày tới</h3>' . wp_kses_post( wpautop( esc_html( $this->prose( $body['strategy'] ) ) ) );
		}
		$products = (array) ( $this->dossier()['products'] ?? [] );
		foreach ( (array) ( $body['events'] ?? [] ) as $i => $event ) {
			echo 0 === $i ? '<h3>Sự kiện và dịp sắp tới</h3>' : '';
			echo '<div class="opl-report__event"><strong>' . esc_html( $this->prose( $event['name'] ?? '' ) ) . '</strong> ' . wp_kses_post( self::confidence( (string) ( $event['confidence'] ?? '' ) ) );
			$plan = [];
			if ( ! empty( $event['from'] ) ) {
				$plan[] = 'Từ ' . self::day( (string) $event['from'] ) . ( ! empty( $event['to'] ) ? ' đến ' . self::day( (string) $event['to'] ) : '' );
			}
			if ( ! empty( $event['budget'] ) ) {
				$plan[] = 'Ngân sách ' . Money::number( (int) $event['budget'] ) . ' ₫ mỗi ngày';
			}
			$names = [];
			foreach ( (array) ( $event['items'] ?? [] ) as $id ) {
				$names[] = (string) ( $products[ $id ]['name'] ?? $id );
			}
			if ( $names ) {
				$plan[] = 'Món: ' . implode( '; ', $names );
			}
			echo $plan ? '<ul class="opl-report__plan"><li>' . implode( '</li><li>', array_map( 'esc_html', $plan ) ) . '</li></ul>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã esc_html từng dòng.
			echo '<p>' . esc_html( $this->prose( $event['advice'] ?? '' ) ) . '</p>';
			self::evidence( (array) ( $event['evidence'] ?? [] ) );
			self::sources( (array) ( $event['sources'] ?? [] ) );
			echo '</div>';
		}
		if ( ! empty( $body['doubts'] ) ) {
			echo '<p class="opl-bad">Phần nhận xét có số không thấy trong dữ liệu: ' . esc_html( implode( ', ', (array) $body['doubts'] ) ) . '. Hãy kiểm tra trước khi tin.</p>';
		}
		if ( ! empty( $body['missing'] ) ) {
			echo '<h3>Còn thiếu dữ liệu</h3><ul class="ul-disc"><li>' . implode( '</li><li>', array_map( 'esc_html', array_map( [ $this, 'prose' ], (array) $body['missing'] ) ) ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã esc_html từng dòng.
		}
		if ( ! empty( $body['rejected'] ) ) {
			echo '<details><summary>' . count( $body['rejected'] ) . ' đề xuất bị plugin loại</summary><ul class="ul-disc">';
			foreach ( $body['rejected'] as $row ) {
				echo '<li>' . esc_html( $this->prose( $row['title'] ) . ': ' . $row['problem'] ) . '</li>';
			}
			echo '</ul></details>';
		}
		echo '</div>';
	}

	/**
	 * Web pages the AI cited, all of them found by the search.
	 *
	 * @param array<int,array{url:string,title:string}> $rows Sources.
	 */
	private static function sources( array $rows ): void {
		if ( $rows ) {
			echo '<p class="opl-sources">Nguồn: ';
			foreach ( array_values( $rows ) as $i => $row ) {
				$host = (string) wp_parse_url( (string) $row['url'], PHP_URL_HOST );
				echo ( $i ? ' · ' : '' ) . '<a href="' . esc_url( (string) $row['url'] ) . '" target="_blank" rel="noopener noreferrer nofollow" title="' . esc_attr( (string) $row['title'] ) . '">' . esc_html( '' !== $host ? preg_replace( '/^www\./', '', $host ) : (string) $row['title'] ) . '</a>';
			}
			echo '</p>';
		}
	}

	/** Badge of how sure the AI is. */
	private static function confidence( string $level ): string {
		$known = AdsFit::CONFIDENCE[ $level ] ?? null;
		return $known ? Html::badge( 'Độ tin cậy: ' . $known[0], $known[1] ) : '';
	}

	/** Badge of what to do with a campaign. */
	private static function verdict( string $verdict ): string {
		if ( '' === $verdict ) {
			return '';
		}
		$word = mb_strtolower( $verdict );
		$tone = false !== strpos( $word, 'dừng' ) ? 'bad' : ( false !== strpos( $word, 'sửa' ) ? 'warn' : ( false !== strpos( $word, 'giữ' ) || false !== strpos( $word, 'thêm' ) ? 'ok' : 'muted' ) );
		return Html::badge( $verdict, $tone );
	}

	/**
	 * @param array<int,array{path:string,text:string}> $rows AdsEvidence::collect().
	 */
	private static function evidence( array $rows ): void {
		if ( $rows ) {
			echo '<ul class="opl-evidence">';
			foreach ( $rows as $row ) {
				echo '<li title="' . esc_attr( $row['path'] ) . '">' . esc_html( $row['text'] ) . '</li>';
			}
			echo '</ul>';
		}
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
		echo '<span class="opl-advice__no">' . esc_html( 'Đề xuất ' . $no . '/' . $count ) . '</span> ' . wp_kses_post( Html::badge( AdviceGuard::ACTIONS[ $action ] ?? $action, $tone ) . ' ' . self::confidence( (string) ( $body['confidence'] ?? '' ) ) );
		echo '<h3>' . esc_html( $this->prose( $body['title'] ?? '' ) ) . '</h3>';
		echo '' !== (string) ( $body['name'] ?? '' ) ? '<p class="opl-advice__target">' . esc_html( ( ! empty( $advice['campaign_id'] ) ? 'Chiến dịch: ' : 'Sản phẩm: ' ) . (string) $body['name'] ) . '</p>' : '';
		echo '</div>';
		$this->settings_table( $action, $body );
		echo '<p class="opl-advice__why"><strong>Vì sao:</strong> ' . esc_html( $this->prose( $body['why'] ?? '' ) ) . '</p>';
		if ( ! empty( $body['steps'] ) ) {
			echo '<h4>Các bước</h4><ol class="opl-advice__steps"><li>' . implode( '</li><li>', array_map( 'esc_html', array_map( [ $this, 'prose' ], (array) $body['steps'] ) ) ) . '</li></ol>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã esc_html từng dòng.
		}
		if ( ! empty( $body['evidence'] ) ) {
			echo '<h4>Căn cứ</h4>';
			self::evidence( (array) $body['evidence'] );
		}
		if ( ! empty( $body['risk'] ) ) {
			echo '<p class="opl-advice__risk"><strong>Rủi ro:</strong> ' . esc_html( $this->prose( $body['risk'] ) ) . '</p>';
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
			$rows['Thời gian']    = [ '—', self::day( (string) $new['start_date'] ) . ' – ' . ( '' !== (string) $new['end_date'] ? self::day( (string) $new['end_date'] ) : 'không hạn' ) ];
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

	private static function day( string $day ): string {
		return str_replace( '-', '/', AdsMetrics::api_day( $day ) );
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

	/** Why orders get cancelled: with many cancellations, fixing that is worth more than any ad. */
	private function cancellations(): void {
		$rows = $this->dossier()['shop']['cancellations_90d'] ?? [];
		if ( ! $rows ) {
			return;
		}
		$who = [
			'buyer'   => 'Người mua',
			'seller'  => 'Shop',
			'system'  => 'Hệ thống Shopee',
			'unknown' => 'Không rõ',
		];
		echo '<div class="opl-card"><h2>Đơn bị hủy trong 90 ngày</h2><p>Đơn bị hủy mà khách đến từ quảng cáo thì Shopee vẫn tính vào doanh số quảng cáo. Biết vì sao khách hủy giúp giảm hủy, đáng tiền hơn tăng quảng cáo.</p><table class="widefat striped"><thead><tr><th>Ai hủy</th><th>Lý do</th><th class="num">Số đơn</th><th class="num">Giá trị</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( $who[ $row['by'] ] ?? $row['by'] ) . '</td><td>' . esc_html( $row['reason'] ) . '</td><td class="num">' . esc_html( Money::number( $row['orders'] ) ) . '</td><td class="num">' . esc_html( AdsEvidence::show( $row['revenue'], '₫' ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		$this->fraud();
	}

	/**
	 * Accounts that look like they order only to cancel, with a ready letter to Shopee. Read from the orders on this
	 * website; none of it goes to the AI.
	 */
	private function fraud(): void {
		$now     = time();
		$from    = $now - ( ShopEconomics::DAYS + ShopEconomics::SKIP_DAYS ) * DAY_IN_SECONDS; // Từ cùng ngày đầu với tab Tổng quan, nên mọi tài khoản ở đó đều có ở đây.
		$queries = new Queries( $this->shop_id );
		$typical = $queries->kept_order_value( $from, $now );
		$found   = FraudReport::find( $queries->cancel_only( $from, $now ), $typical, AdsCalendar::sales( Time::format( $from, 'Y-m-d' ), Time::format( $now, 'Y-m-d' ) ) );
		if ( ! $found['accounts'] ) {
			return;
		}
		$names  = Caps::can_view_buyer();
		$labels = FraudReport::labels( $found['accounts'], $names );
		$sum    = FraudReport::totals( $found );
		echo '<div class="opl-card opl-card--danger"><h2>Nghi ngờ đặt đơn để phá, từ ' . esc_html( Time::format( $from, 'd/m/Y' ) ) . ' đến hôm nay</h2>';
		echo '<p>Plugin xét các tài khoản chỉ đặt rồi hủy, chưa nhận đơn nào của shop (không tính đơn shop tự hủy), và tìm bốn dấu hiệu: hủy từ ' . (int) Queries::REPEAT_CANCELS . ' đơn trở lên; nhiều tài khoản đặt dồn trong vài phút; tên tài khoản gần giống nhau, chỉ khác số; đơn COD giá trị từ ' . esc_html( Money::number( FraudReport::BIG ) ) . ' lần đơn thật trung bình' . ( $typical > 0 ? ' (' . esc_html( Money::format( $typical ) ) . ')' : '' ) . '. Mức <strong>Cao</strong> và <strong>Vừa</strong> được đưa vào thư gửi Shopee; mức <strong>Thấp</strong> có thể chỉ là khách đổi ý nên chỉ ghi ở đây. Plugin không tính các tài khoản hủy từ ' . (int) Queries::REPEAT_CANCELS . ' đơn vào tỷ lệ hủy và ROAS hòa vốn. Bảng tính cả ' . (int) ShopEconomics::SKIP_DAYS . ' ngày gần nhất nên có thể nhiều đơn hơn số ở tab Tổng quan.</p>';
		echo '<table class="widefat striped opl-fraud"><thead><tr><th>Tài khoản</th><th>Mức nghi ngờ</th><th class="num">Số đơn</th><th class="num">Giá trị</th><th class="num">COD</th><th>Từ ngày</th><th>Đến ngày</th><th>Dấu hiệu</th><th>Mã đơn</th></tr></thead><tbody>';
		foreach ( $found['accounts'] as $id => $row ) {
			[ $level, $tone ] = FraudReport::LEVELS[ $row['level'] ];
			echo '<tr><td>' . esc_html( $labels[ $id ] ) . '</td><td>' . wp_kses_post( Html::badge( $level, $tone ) ) . '</td><td class="num">' . esc_html( Money::number( $row['orders'] ) ) . '</td><td class="num">' . esc_html( Money::format( $row['revenue'] ) ) . '</td><td class="num">' . esc_html( Money::number( $row['cod'] ) ) . '</td><td>' . esc_html( Time::format( $row['first'], 'd/m/Y' ) ) . '</td><td>' . esc_html( Time::format( $row['last'], 'd/m/Y' ) ) . '</td><td>' . esc_html( implode( '; ', $row['signals'] ) ) . '</td><td class="opl-muted opl-fraud__codes">' . esc_html( implode( ', ', $row['order_sns'] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $found['bursts'] ) {
			echo '<h3>Đặt dồn trong vài phút</h3><ul class="ul-disc">';
			foreach ( $found['bursts'] as $burst ) {
				$who = array_map(
					static function ( int $id ) use ( $labels ): string {
						return $labels[ $id ] ?? 'tài khoản khác';
					},
					$burst['accounts']
				);
				echo '<li>' . esc_html( Time::format( $burst['from'], 'd/m/Y H:i' ) . '–' . Time::format( $burst['to'], 'H:i' ) . ( '' !== $burst['sale'] ? ' (' . $burst['sale'] . ')' : '' ) . ': ' . $burst['orders'] . ' đơn, ' . Money::format( $burst['revenue'] ) . ', của ' . implode( ', ', array_unique( $who ) ) ) . '</li>';
			}
			echo '</ul>';
		}
		if ( $sum['accounts'] > 0 ) {
			$shop   = ( new ShopRepository() )->get( $this->shop_id ) ?? [ 'shop_id' => $this->shop_id ];
			$letter = FraudReport::letter( $found, $shop, $from, $now, $names, $typical );
			echo '<h3>Thư soạn sẵn gửi Shopee</h3><p>Chép thư này, gửi trong Kênh Người Bán ở mục hỗ trợ người bán (chat với Shopee hoặc gửi yêu cầu hỗ trợ). Shopee cần mã đơn để tra; tên tài khoản chỉ hiện với người được xem thông tin người mua. Đọc lại trước khi gửi.</p>';
			echo '<textarea class="large-text code opl-fraud__letter" rows="16" readonly id="opl-fraud-letter">' . esc_textarea( $letter ) . '</textarea>';
			echo '<p><button type="button" class="button button-primary" data-opl-copy="opl-fraud-letter">Chép thư</button> <span class="opl-muted" data-opl-copied hidden>Đã chép.</span></p>';
		}
		echo '</div>';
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
		$floor = $this->dossier()['shop']['break_even_roas_at_least'] ?? null;
		echo '<div class="opl-card"><h2>Sản phẩm nên chạy</h2>';
		echo '<details class="opl-fit-basis"><summary>Điểm này chấm theo gì, tin được tới đâu</summary><ul class="ul-disc">';
		echo '<li>Bắt đầu 50 điểm, cộng trừ theo từng lý do ghi ở cột "Vì sao". Không dùng AI, nên lần nào chấm cũng ra cùng kết quả.</li>';
		echo '<li>Nặng nhất là <strong>lãi</strong> và <strong>kết quả quảng cáo đã chạy</strong> của chính sản phẩm (cộng trừ 15 đến 50 điểm): ROAS đã đạt so với ROAS hòa vốn. Chưa nhập giá vốn thì plugin so với mức hòa vốn thấp nhất của shop' . ( null !== $floor ? ' (ROAS ' . esc_html( AdsEvidence::show( $floor ) ) . ', là mức lỗ kể cả khi hàng không tốn tiền vốn)' : '' ) . '.</li>';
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
			echo '</ul></td><td class="num">' . esc_html( AdsEvidence::show( $row['break_even_roas'] ?? null ) ) . '</td><td class="num">' . ( $past ? esc_html( AdsEvidence::show( $past['roas'] ?? null ) ) . '<br><span class="opl-muted">' . esc_html( (int) ( $past['orders'] ?? 0 ) . ' đơn' ) . '</span>' : '—' ) . '</td><td class="num">' . esc_html( $hint ? implode( ' – ', array_map( [ AdsEvidence::class, 'show' ], array_values( array_unique( [ $hint['low'] ?? $hint['mid'] ?? 0, $hint['high'] ?? $hint['mid'] ?? 0 ] ) ) ) ) : '—' ) . '</td><td class="num">' . esc_html( AdsEvidence::show( $budget['suggested'] ?? null, '₫' ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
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
