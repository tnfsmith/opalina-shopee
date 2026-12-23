<?php
/**
 * The newest analysis on "Quảng cáo → Đề xuất": what is wrong, the jobs by day, the products the shop pushes, each
 * campaign with how well it is measured, the products to advertise next with their settings, who to reach and what the
 * market looks like. Words come from the AI and are marked so; numbers and settings are worked out by the plugin.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Ads\AdsAdvisor;
use Opalina\ShopeeSync\Ads\AdsAgenda;
use Opalina\ShopeeSync\Ads\AdsDiagnosis;
use Opalina\ShopeeSync\Ads\AdsEvidence;
use Opalina\ShopeeSync\Ads\AdsFocus;
use Opalina\ShopeeSync\Ads\AdsMetrics;
use Opalina\ShopeeSync\Ads\AdsPolicy;
use Opalina\ShopeeSync\Ads\AdsReport;
use Opalina\ShopeeSync\Ads\AdsRepository;
use Opalina\ShopeeSync\Ads\AdsResearch;
use Opalina\ShopeeSync\Ads\AdviceGuard;
use Opalina\ShopeeSync\Plugin;

defined( 'ABSPATH' ) || exit;

final class AdsPlanView {

	const SOURCES = [
		AdsAdvisor::AI    => 'AI của plugin',
		AdsAdvisor::AGENT => 'Agent',
		AdsAdvisor::OWNER => 'Người quản trị',
	];

	/** Lối tắt tới từng phần của trang. */
	const PARTS = [
		'opl-todo'      => 'Việc cần làm',
		'opl-flagships' => 'Sản phẩm chủ lực',
		'opl-plan'      => 'Từng chiến dịch',
		'opl-next'      => 'Nên chạy món nào',
		'opl-policy'    => 'Chính sách và tin',
		'opl-audience'  => 'Khách mục tiêu',
		'opl-market'    => 'Thị trường',
		'opl-detail'    => 'Phân tích chi tiết',
	];

	/** @var Plugin */
	private $plugin;

	/** @var int */
	private $shop_id;

	/** @var AdsRepository */
	private $ads;

	/** @var array<string,mixed> Hồ sơ lúc mở trang. */
	private $dossier;

	/** @var array<string,mixed> Bản phân tích mới nhất, [] = chưa có. */
	private $report;

	/** @var array<string,mixed> */
	private $body;

	/** @var array<int,array<string,mixed>> Đề xuất đang chờ, đáng làm nhất đứng đầu. */
	private $open;

	/** @var callable fn( $text ): string, chữ của AI đã dọn. */
	private $prose;

	/** @var array<int,array<string,mixed>> */
	private $campaigns;

	/** @var array<int,array<string,mixed>> Ảnh và tên sản phẩm. */
	private $goods;

	/**
	 * @param array<string,mixed>            $dossier AdsDossier::build().
	 * @param array<string,mixed>            $report  Newest report, [] = none.
	 * @param array<int,array<string,mixed>> $open    Proposals waiting for the owner.
	 * @param callable                       $prose   fn( $text ): string.
	 */
	public function __construct( Plugin $plugin, array $dossier, array $report, array $open, callable $prose ) {
		$this->plugin    = $plugin;
		$this->shop_id   = $plugin->report_shop_id();
		$this->ads       = new AdsRepository();
		$this->dossier   = $dossier;
		$this->report    = $report;
		$this->body      = $report ? AdsReport::renewed( (array) $report['body'], $dossier ) : [ 'campaigns' => AdsReport::by_numbers( $dossier ) ];
		$this->open      = $open;
		$this->prose     = $prose;
		$this->campaigns = $this->ads->campaigns( $this->shop_id );
		$this->goods     = $this->ads->products(
			$this->shop_id,
			array_values(
				array_unique(
					array_filter(
						array_merge(
							AdsFocus::ids( $this->shop_id ),
							array_column( $this->part( 'flagships' ), 'item_id' ),
							array_column( $this->part( 'next_ads' ), 'item_id' ),
							array_keys( (array) ( $this->body['facts']['products'] ?? [] ) ),
							AdsPage::first_items( $this->campaigns )
						)
					)
				)
			)
		);
	}

	/**
	 * @return array<int,array<string,mixed>> Rows of one part of the report.
	 */
	private function part( string $name ): array {
		return array_values( array_filter( (array) ( $this->body[ $name ] ?? [] ), 'is_array' ) );
	}

	/**
	 * @param mixed $text Words of the AI.
	 */
	private function say( $text ): string {
		return (string) call_user_func( $this->prose, $text );
	}

	/**
	 * @param mixed $texts Words of the AI.
	 * @return string[]
	 */
	private function says( $texts ): array {
		return array_map( [ $this, 'say' ], array_values( (array) $texts ) );
	}

	/** A paragraph with a bold lead-in, '' when there is nothing to say. */
	private function lead( string $label, string $text, string $css = '' ): string {
		return '' === $text ? '' : '<p' . ( '' !== $css ? ' class="' . esc_attr( $css ) . '"' : '' ) . '><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $text ) . '</p>';
	}

	private function picture( int $item_id ): string {
		return Html::thumb( $this->goods[ $item_id ]['image_url'] ?? '' );
	}

	private static function short( string $name, int $width = 90 ): string {
		return mb_strimwidth( $name, 0, $width, '…' );
	}

	/** Links to the parts below: the page is long. */
	public function menu(): void {
		$has = array_filter(
			[
				'opl-todo'      => true,
				'opl-flagships' => true,
				'opl-plan'      => (bool) $this->campaigns,
				'opl-next'      => (bool) $this->report,
				'opl-policy'    => ! empty( $this->dossier['shopee_rules'] ),
				'opl-audience'  => (bool) $this->part( 'audience' ),
				'opl-market'    => (bool) $this->report,
				'opl-detail'    => (bool) $this->report,
			]
		);
		echo '<nav class="opl-jump" aria-label="Các phần của trang">';
		foreach ( array_intersect_key( self::PARTS, $has ) as $id => $label ) {
			echo '<a href="#' . esc_attr( $id ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
	}

	/* ---------- Kết luận ---------- */

	/** Who analysed, when, the gist, how things stand in four numbers and what is behind it. */
	public function conclusion(): void {
		if ( ! $this->report ) {
			return;
		}
		$report = $this->report;
		echo '<div class="opl-card opl-report" id="opl-conclusion"><p class="opl-report__meta"><strong>Kết luận</strong> · ' . esc_html( self::SOURCES[ $report['source'] ] ?? $report['source'] ) . ( '' !== $report['author'] ? ' · ' . esc_html( $report['author'] ) : '' ) . ' · ' . Html::date( $report['created_at'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::date trả HTML đã escape.
		echo '<h2>' . esc_html( $this->say( $this->body['headline'] ?? '' ) ) . '</h2>' . AdviceHtml::lines( $this->says( $this->body['summary'] ?? [] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lines() trả HTML đã escape.
		$this->scoreboard();
		$causes = $this->part( 'root_causes' );
		if ( $causes ) {
			echo '<h3>Gốc rễ và cách xử lý</h3><ol class="opl-causes">';
			foreach ( $causes as $cause ) {
				echo '<li><strong>' . esc_html( $this->say( $cause['problem'] ?? '' ) ) . '</strong>';
				echo $this->lead( 'Cách xử lý', $this->say( $cause['fix'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lead() trả HTML đã escape.
				$more = '' !== (string) ( $cause['detail'] ?? '' ) ? '<p>' . esc_html( $this->say( $cause['detail'] ) ) . '</p>' : '';
				$more = $more . AdviceHtml::evidence( (array) ( $cause['evidence'] ?? [] ) );
				echo '' !== $more ? '<details class="opl-proof"><summary>Diễn biến và căn cứ</summary>' . $more . '</details>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape ở trên.
				echo '</li>';
			}
			echo '</ol>';
		}
		$this->trust();
		echo '</div>';
	}

	/** Budget now and after, results, how well things are measured, how much of the answer could be proved. */
	private function scoreboard(): void {
		$standing = AdsAgenda::standing( (array) ( $this->dossier['campaigns'] ?? [] ) );
		$now      = (int) ( $this->dossier['account']['daily_budget_of_all_ads'] ?? 0 );
		$after    = AdsAgenda::budget_after( $this->open, $now );
		$checked  = (array) ( $this->body['checked'] ?? [] );
		$count    = static function ( array $numbers ): string {
			$out = [];
			foreach ( array_filter( $numbers ) as $label => $number ) {
				$out[] = $number . ' ' . $label;
			}
			return esc_html( $out ? implode( ' · ', $out ) : '—' );
		};
		echo '<div class="opl-kpis opl-score">';
		Html::kpi( 'Ngân sách quảng cáo mỗi ngày', esc_html( $after !== $now ? AdsEvidence::show( $now ) . ' → ' . AdsEvidence::show( $after, '₫' ) : AdsEvidence::show( $now, '₫' ) ), $after !== $now ? 'Bên phải là khi duyệt hết các đề xuất đang chờ' : 'Tổng ngân sách các chiến dịch đang chạy' );
		if ( $standing['count'] > 0 ) {
			Html::kpi( $standing['count'] . ' chiến dịch đang mở', $count( $standing['result'] ), 'Plugin tính, đã xét sai số khi còn ít đơn' );
			Html::kpi( 'Số liệu để đánh giá', $count( $standing['data'] ), 'Đủ là từ ' . AdsDiagnosis::FULL_ORDERS . ' đơn, ' . AdsDiagnosis::CLICKS . ' lượt bấm, cài đặt ổn định và có giá vốn' );
		}
		if ( isset( $checked['proof'] ) ) {
			$found = (int) ( $checked['found'] ?? 0 );
			$left  = (int) ( $checked['left'] ?? 0 );
			Html::kpi( 'Đối chiếu câu trả lời của AI', esc_html( (int) $checked['proof'] . ' căn cứ có thật' ), $found > 0 ? 'Plugin thấy ' . $found . ' chỗ sai, sửa xong còn ' . $left : 'Không thấy chỗ nào sai số liệu' );
		}
		echo '</div>';
	}

	/** What the plugin still does not agree with, folded. */
	private function trust(): void {
		$checked = (array) ( $this->body['checked'] ?? [] );
		$rest    = array_filter( (array) ( $checked['rest'] ?? [] ) );
		$notes   = array_filter( (array) ( $checked['notes'] ?? [] ) );
		$doubts  = (array) ( $this->body['doubts'] ?? [] );
		if ( $doubts ) {
			echo '<p class="opl-bad">Phần nhận xét có số không thấy trong dữ liệu: ' . esc_html( implode( ', ', $doubts ) ) . '. Hãy kiểm tra trước khi tin.</p>';
		}
		if ( ! $rest && ! $notes ) {
			return;
		}
		echo '<details class="opl-proof"><summary>Chỗ plugin chưa đồng ý với AI (' . count( $rest ) . ')</summary>';
		echo $rest ? '<p class="opl-muted">Các chỗ dưới đây AI viết chưa khớp số liệu sau khi đã được yêu cầu sửa. Cài đặt trái số liệu đã được plugin thay; phần chữ thì nên đọc kèm phần Căn cứ.</p>' : '';
		echo AdviceHtml::lines( array_merge( $notes, $rest ) ) . '</details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lines() trả HTML đã escape.
	}

	/* ---------- Việc cần làm ---------- */

	/** The jobs besides the proposals, by day. */
	public function agenda(): void {
		$groups = $this->report ? AdsAgenda::build( $this->body, $this->open, array_map( 'strval', array_column( $this->campaigns, 'status', 'campaign_id' ) ), (string) $this->dossier['date'], (array) $this->dossier['campaigns'] ) : [];
		if ( ! $groups ) {
			return;
		}
		$titles = [
			AdsAgenda::NOW  => 'Làm ngay',
			AdsAgenda::PREP => 'Chuẩn bị trong tuần',
		];
		echo '<h3>Lịch việc theo ngày</h3><table class="widefat striped opl-agenda"><tbody>';
		foreach ( $groups as $key => $jobs ) {
			$left = isset( $titles[ $key ] ) ? 0 : AdsMetrics::between( (string) $this->dossier['date'], (string) $key );
			echo '<tr><th scope="row">' . esc_html( $titles[ $key ] ?? AdviceHtml::day( (string) $key ) ) . ( $left > 0 ? '<br><span class="opl-muted">còn ' . (int) $left . ' ngày</span>' : '' ) . '</th><td><ul>';
			foreach ( $jobs as $job ) {
				echo '<li><strong>' . esc_html( $job['what'] ) . ':</strong> <a href="' . esc_attr( $job['link'] ) . '">' . esc_html( self::short( $job['name'], 60 ) ) . '</a>' . ( '' !== $job['detail'] ? '. ' . esc_html( $this->say( $job['detail'] ) ) : '' ) . '</li>';
			}
			echo '</ul></td></tr>';
		}
		echo '</tbody></table>';
	}

	/* ---------- Sản phẩm chủ lực ---------- */

	/** The products the owner pushes: the form to choose them, and what the analysis says about each. */
	public function flagships(): void {
		$chosen = AdsFocus::ids( $this->shop_id );
		$rows   = $this->part( 'flagships' );
		$seen   = array_map( 'intval', array_column( $rows, 'item_id' ) );
		echo '<div class="opl-card opl-flagships" id="opl-flagships"><h2>Sản phẩm chủ lực</h2>';
		if ( ! $chosen ) {
			echo '<p>Chưa chọn món nào. Chọn từ 1 tới ' . (int) AdsFocus::MAX . ' sản phẩm shop muốn dồn sức đẩy doanh số: AI sẽ tra giá thị trường của các món này trước, xét từng món có đáng đẩy chưa và phải làm gì, thay vì tự đoán.</p>';
		}
		if ( $rows ) {
			echo '<div class="opl-cards">';
			foreach ( $rows as $row ) {
				$this->flagship( $row, in_array( (int) $row['item_id'], $chosen, true ) );
			}
			echo '</div>';
		}
		$wait = array_diff( $chosen, $seen );
		if ( $wait ) {
			$names = [];
			foreach ( $wait as $id ) {
				$names[] = self::short( (string) ( $this->goods[ $id ]['item_name'] ?? $id ), 70 );
			}
			echo '<p>' . wp_kses_post( Html::badge( 'Chờ phân tích', 'info' ) ) . ' ' . esc_html( implode( '; ', $names ) ) . '. Bấm Phân tích ngay để AI xét các món này.</p>';
		}
		$this->choose( $chosen );
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $row    Row of the report.
	 * @param bool                $chosen Chosen by the owner now.
	 */
	private function flagship( array $row, bool $chosen ): void {
		$id      = (int) $row['item_id'];
		$product = (array) ( $this->dossier['products'][ $id ] ?? [] );
		$plan    = (array) ( $product['plan'] ?? [] );
		echo '<section class="opl-item"><div class="opl-item__head">' . $this->picture( $id ) . '<h3>' . esc_html( self::short( (string) $row['name'] ) ) . '</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- picture() trả HTML đã escape.
		echo wp_kses_post( AdviceHtml::chip( AdsReport::READY, (string) ( $row['ready'] ?? '' ) ) . ' ' . Html::badge( $chosen ? 'Shop đã chọn' : 'AI đề xuất', $chosen ? 'info' : 'muted' ) . ' ' . AdviceHtml::chip( AdsDiagnosis::CAN, (string) ( $plan['can'] ?? '' ) ) );
		echo '<br>' . AdsPage::seller_item( $this->shop_id, $id ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- seller_item() trả HTML đã escape.
		$facts = [
			'Bán 90 ngày'     => isset( $product['sold_90'] ) ? $product['sold_90'] . ' món' : '',
			'Giá bán thực tế' => isset( $product['price_sold'] ) ? AdsEvidence::show( (int) $product['price_sold'], '₫' ) . ( isset( $product['price_now'] ) ? ', nay bán ' . AdsEvidence::show( (int) $product['price_now'], '₫' ) : '' ) : '',
			'Tồn kho'         => isset( $product['stock'] ) ? AdsEvidence::show( (int) $product['stock'] ) : '',
			'Đánh giá'        => ! empty( $product['reviews'] ) ? AdsEvidence::show( (float) ( $product['rating'] ?? 0 ) ) . ' (' . (int) $product['reviews'] . ')' : '',
			'Tiền đơn bị hủy' => isset( $product['cancel_percent'] ) ? AdsEvidence::show( $product['cancel_percent'] ) . '%' : '',
			'ROAS hòa vốn'    => $this->even( $product ),
			'Điểm nên chạy'   => isset( $product['fit']['score'] ) ? (int) $product['fit']['score'] . '/100' : '',
		];
		echo self::numbers( $facts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- numbers() trả HTML đã escape.
		echo '<p>' . self::who( $row ) . ' ' . esc_html( $this->say( $row['why'] ?? '' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- who() trả HTML đã escape.
		$do = $this->says( $row['do'] ?? [] );
		echo $do ? '<p><strong>Để đẩy doanh số:</strong></p>' . AdviceHtml::lines( $do, 'ol' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lines() trả HTML đã escape.
		echo $this->lead( 'Mốc sau 30 ngày', $this->say( $row['goal'] ?? '' ), 'opl-item__goal' ) . AdviceHtml::proof( $row ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML đã escape.
	}

	/**
	 * The form to choose flagship products.
	 *
	 * @param int[] $chosen Item ids now.
	 */
	private function choose( array $chosen ): void {
		$products = array_filter(
			(array) ( $this->dossier['products'] ?? [] ),
			static function ( array $product ): bool {
				return false !== ( $product['on_sale'] ?? true );
			}
		);
		if ( ! $products ) {
			return;
		}
		$ideas = AdsFocus::ideas( $products );
		$first = array_flip( array_values( array_unique( array_merge( $chosen, $ideas ) ) ) );
		uksort(
			$products,
			static function ( $a, $b ) use ( $products, $first ): int {
				return [ $first[ $a ] ?? 99, (int) ( $products[ $b ]['sold_90'] ?? 0 ) ] <=> [ $first[ $b ] ?? 99, (int) ( $products[ $a ]['sold_90'] ?? 0 ) ];
			}
		);
		echo '<details class="opl-focus"' . ( $chosen ? '' : ' open' ) . '><summary>' . ( $chosen ? 'Đổi sản phẩm chủ lực' : 'Chọn sản phẩm chủ lực' ) . '</summary>';
		Html::form_start( 'opl_shopee_ads_focus' );
		echo '<p><label>Lọc theo tên: <input type="search" class="regular-text" data-opl-filter="#opl-focus-list" autocomplete="off"></label></p><ul class="opl-focus__list" id="opl-focus-list">';
		foreach ( $products as $id => $product ) {
			$tags = in_array( $id, $ideas, true ) ? ' ' . Html::badge( 'Gợi ý', 'ok' ) : '';
			echo '<li><label><input type="checkbox" name="items[]" value="' . (int) $id . '"' . checked( in_array( $id, $chosen, true ), true, false ) . '> ' . esc_html( self::short( (string) $product['name'], 80 ) ) . wp_kses_post( $tags ) . ' <span class="opl-muted">' . esc_html( 'bán 90 ngày: ' . (int) ( $product['sold_90'] ?? 0 ) . ( isset( $product['fit']['score'] ) ? ' · điểm nên chạy ' . (int) $product['fit']['score'] : '' ) ) . '</span></label></li>';
		}
		echo '</ul><p class="description">Tối đa ' . (int) AdsFocus::MAX . ' món. "Gợi ý" là các món bán chạy nhất 90 ngày qua mà còn hàng và bán có lãi, plugin tự chọn.</p><p><button type="submit" class="button button-primary">Lưu sản phẩm chủ lực</button></p></form></details>';
	}

	/* ---------- Từng chiến dịch ---------- */

	/**
	 * Each campaign that runs or could run again: how well it is measured, what the numbers say, what to do and when to
	 * look again. Campaigns that have ended only show what they taught, folded.
	 */
	public function campaigns(): void {
		$reviews = [];
		foreach ( $this->part( 'campaigns' ) as $review ) {
			$reviews[ (int) ( $review['campaign_id'] ?? 0 ) ] = $review;
		}
		$live = array_filter(
			$this->campaigns,
			static function ( array $row ): bool {
				return in_array( $row['status'], AdsDiagnosis::LIVE, true );
			}
		);
		$old  = array_diff_key( array_intersect_key( $this->campaigns, $reviews ), $live );
		if ( ! $live && ! $old ) {
			return;
		}
		$first = array_flip( AdsReport::URGENT );
		$order = [];
		foreach ( $live as $id => $row ) {
			$review         = $reviews[ $id ] ?? [ 'by' => AdsReport::BY_RULE ];
			$check          = (array) ( $this->dossier['campaigns'][ $id ]['check'] ?? [] );
			$check          = $check ? $check : (array) ( $review['check'] ?? [] ); // Số đo của hôm nay, không phải của lúc phân tích.
			$reviews[ $id ] = [ 'check' => $check ] + $review;
			$order[ $id ]   = ! empty( $check['stop_hit'] ) ? -1 : ( $first[ AdsReport::verdict( $review['verdict'] ?? '' ) ] ?? 99 );
		}
		uksort(
			$live,
			static function ( int $a, int $b ) use ( $live, $order ): int {
				return [ $order[ $a ], (int) $live[ $b ]['budget'], $b ] <=> [ $order[ $b ], (int) $live[ $a ]['budget'], $a ];
			}
		);
		echo '<div class="opl-card opl-plan" id="opl-plan"><h2>Đánh giá từng chiến dịch</h2>';
		if ( $live ) {
			echo '<table class="widefat striped opl-plan__table"><thead><tr><th>Chiến dịch</th><th>Số liệu đo được</th><th>Nhận định và việc cần làm</th><th>Ngày xem lại và mốc quyết định</th></tr></thead><tbody>';
			foreach ( $live as $id => $row ) {
				$this->campaign( (int) $id, $row, $reviews[ $id ] );
			}
			echo '</tbody></table>';
		}
		$this->ended( $old, $reviews );
		$this->legend();
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $row    Campaign as it is now.
	 * @param array<string,mixed> $review Row of the report.
	 */
	private function campaign( int $id, array $row, array $review ): void {
		$link  = Html::url(
			AdsPage::SLUG,
			[
				'view' => 'campaign',
				'id'   => $id,
			]
		);
		$now   = (array) ( $this->dossier['campaigns'][ $id ] ?? [] );
		$check = (array) $review['check'];
		echo '<tr id="opl-campaign-' . (int) $id . '"><td class="opl-ads__name">' . AdsPage::picture( $row, $this->goods ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- picture() trả HTML đã escape.
		echo '<a href="' . esc_url( $link ) . '"><strong>' . esc_html( self::short( (string) $row['name'] ) ) . '</strong></a><br>' . wp_kses_post( AdsPage::status( (string) $row['status'] ) ) . ' <span class="opl-muted">' . esc_html( AdsPage::budget( $row['budget'] ) . '/ngày' . ( ! empty( $now['roas_target'] ) ? ', ROAS mục tiêu ' . AdsEvidence::show( $now['roas_target'] ) : '' ) ) . '</span>';
		echo '<br>' . AdsPage::seller_campaign( $id ) . '</td><td>' . $this->measured( $check, isset( $now['break_even_roas'] ), (string) ( $review['verdict'] ?? '' ) ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML đã escape.
		$said = AdviceHtml::verdict( (string) ( $review['verdict'] ?? '' ), (string) $row['status'] );
		echo '' !== $said ? '<div class="opl-plan__say">' . self::who( $review ) . ' ' . $said . '</div>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML đã escape.
		if ( '' !== (string) ( $review['do'] ?? '' ) ) {
			echo '<strong>' . esc_html( $this->say( $review['do'] ) ) . '</strong>';
		} else {
			echo '<span class="opl-muted">Bản phân tích này chưa ghi việc cụ thể. Bấm Phân tích ngay để AI lập kế hoạch.</span>';
		}
		echo '' !== (string) ( $review['why'] ?? '' ) ? '<p class="opl-plan__why">' . esc_html( $this->say( $review['why'] ) ) . '</p>' : '';
		echo $this->lead( 'Bài học', $this->say( $review['lesson'] ?? '' ), 'opl-plan__lesson' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lead() trả HTML đã escape.
		echo '' !== (string) ( $review['note'] ?? '' ) ? '<p class="opl-plan__note">' . esc_html( (string) $review['note'] ) . '</p>' : '';
		foreach ( $this->open as $advice ) {
			if ( (int) $advice['campaign_id'] === $id ) {
				echo '<p><a href="#opl-advice-' . (int) $advice['id'] . '">→ Đề xuất chờ duyệt: ' . esc_html( AdviceGuard::ACTIONS[ $advice['action'] ] ?? '' ) . '</a></p>';
			}
		}
		echo '</td><td>';
		$day = (string) ( $review['check_on'] ?? '' );
		echo '' !== $day ? '<strong>' . esc_html( AdviceHtml::day( $day ) ) . '</strong><br>' : '';
		$stop = AdsDiagnosis::stop_text( $check );
		if ( '' !== (string) ( $review['watch'] ?? '' ) ) {
			echo esc_html( $this->say( $review['watch'] ) );
		} elseif ( '' === $day && '' === $stop ) {
			echo '<span class="opl-muted">—</span>';
		}
		if ( '' !== $stop ) {
			$hit = ! empty( $check['stop_hit'] );
			echo '<p class="opl-plan__stop' . ( $hit ? ' is-hit' : '' ) . '"><strong>' . ( $hit ? 'Đã tới mốc dừng khẩn' : 'Mốc dừng khẩn' ) . '.</strong> ' . esc_html( $stop ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * What was measured, how far it can be trusted and where buyers drop off.
	 *
	 * @param array<string,mixed> $check   AdsDiagnosis::campaign().
	 * @param bool                $known   Cost of the goods is known.
	 * @param string              $verdict Key of AdsReport::VERDICTS.
	 * @return string HTML.
	 */
	private function measured( array $check, bool $known, string $verdict ): string {
		if ( ! $check ) {
			return '<span class="opl-muted">—</span>';
		}
		$result = (string) ( $check['result'] ?? '' );
		$data   = (string) ( $check['data'] ?? '' );
		$show   = static function ( string $key, string $unit = '' ) use ( $check ): string {
			return isset( $check[ $key ] ) ? AdsEvidence::show( $check[ $key ], $unit ) : '';
		};
		$pair   = static function ( string $value, string $mark, string $word ): string {
			return '' === $value ? '' : $value . ( '' !== $mark ? ' (' . $word . ' ' . $mark . ')' : '' );
		};
		$out    = '<div class="opl-plan__say">' . ( isset( AdsDiagnosis::RESULTS[ $result ] ) ? Html::badge( AdviceHtml::first_up( $result ), AdsDiagnosis::RESULTS[ $result ] ) : '' ) . ' ' . ( isset( AdsDiagnosis::DATA[ $data ] ) ? Html::badge( 'Số liệu ' . $data, AdsDiagnosis::DATA[ $data ] ) : '' ) . '</div>';
		$out   .= self::numbers(
			[
				'100 ₫ quảng cáo thu về' => isset( $check['back_per_100'] ) ? ( $known ? '' : 'nhiều nhất ' ) . $show( 'back_per_100', '₫' ) : '',
				'Mỗi đơn tốn'            => $pair( $show( 'cost_per_order', '₫' ), $show( 'cost_per_order_allowed', '₫' ), 'tối đa' ),
				'Chỗ yếu nhất'           => (string) ( $check['weak_point'] ?? '' ),
			]
		);
		$goal   = AdsDiagnosis::goal_text( $check, $verdict );
		$goal   = '' !== $goal ? '<p class="' . ( ! empty( $check['target_low'] ) ? 'opl-bad' : 'opl-plan__goal' ) . '">' . esc_html( $goal ) . '</p>' : '';
		$out   .= ! empty( $check['target_low'] ) ? $goal : ''; // Đặt dưới hòa vốn là đang lỗ từng ngày: nói ngay, không gấp vào trong.
		$more   = '<p>' . esc_html( (string) ( $check['result_text'] ?? '' ) ) . '</p>' . ( empty( $check['target_low'] ) ? $goal : '' );
		$more  .= ! empty( $check['missing'] ) ? '<p><strong>Còn thiếu để kết luận chắc:</strong></p>' . AdviceHtml::lines( (array) $check['missing'] ) : '';
		$more  .= ! empty( $check['signals'] ) ? '<p><strong>So với trung bình của shop:</strong></p>' . AdviceHtml::lines( (array) $check['signals'] ) : '';
		$more  .= self::numbers(
			[
				'Kỳ xét'                    => (string) ( $check['basis'] ?? '' ),
				'Mỗi lượt bấm'              => $pair( $show( 'cost_per_click', '₫' ), $show( 'cost_per_click_allowed', '₫' ), 'tối đa để hòa vốn' ),
				'Tỷ lệ mua'                 => $pair( $show( 'order_rate', '%' ), $show( 'order_rate_needed', '%' ), 'cần' ),
				'Tuần qua tiêu được'        => isset( $check['budget_used_percent'] ) ? $show( 'budget_used_percent', '%' ) . ' ngân sách' : '',
				'Doanh số của chính món đó' => $show( 'same_product_percent', '%' ),
				'Tiền đơn bị hủy'           => $show( 'cancel_percent', '%' ),
				'Sai số do ít đơn'          => isset( $check['error_percent'] ) ? '±' . $show( 'error_percent', '%' ) : '',
				'ROAS mục tiêu an toàn'     => isset( $check['roas_safe'] ) ? 'từ ' . $show( 'roas_safe' ) : '',
			]
		);
		$more  .= '' !== (string) ( $check['trend'] ?? '' ) ? '<p>' . esc_html( (string) $check['trend'] ) . '</p>' : '';
		return $out . '<details class="opl-proof"><summary>Vì sao nói vậy</summary>' . $more . '</details>';
	}

	/**
	 * Campaigns that have ended: what they earned and what they taught.
	 *
	 * @param array<int,array<string,mixed>> $campaigns Campaigns.
	 * @param array<int,array<string,mixed>> $reviews   Campaign id => row of the report.
	 */
	private function ended( array $campaigns, array $reviews ): void {
		if ( ! $campaigns ) {
			return;
		}
		echo '<details class="opl-plan__old"><summary>' . count( $campaigns ) . ' chiến dịch đã nghỉ: kết quả và bài học</summary><ul class="ul-disc">';
		foreach ( $campaigns as $id => $row ) {
			$review = $reviews[ $id ];
			$check  = (array) ( $this->dossier['campaigns'][ $id ]['check'] ?? [] );
			$check  = $check ? $check : (array) ( $review['check'] ?? [] );
			$line   = '' !== (string) ( $review['lesson'] ?? '' ) ? (string) $review['lesson'] : (string) ( $review['do'] ?? '' );
			$link   = Html::url(
				AdsPage::SLUG,
				[
					'view' => 'campaign',
					'id'   => $id,
				]
			);
			$result = (string) ( $check['result'] ?? '' );
			$said   = AdsPage::seller_campaign( (int) $id ) . ' ' . ( isset( AdsDiagnosis::RESULTS[ $result ] ) ? Html::badge( AdviceHtml::first_up( $result ), AdsDiagnosis::RESULTS[ $result ] ) . ' ' : '' ) . self::who( $review ) . ' ' . AdviceHtml::verdict( (string) ( $review['verdict'] ?? '' ), (string) $row['status'] );
			echo '<li id="opl-campaign-' . (int) $id . '"><a href="' . esc_url( $link ) . '">' . esc_html( self::short( (string) $row['name'], 80 ) ) . '</a> ' . $said; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $said là HTML đã escape.
			echo '' !== $line ? ': ' . esc_html( $this->say( $line ) ) : '';
			echo '' !== (string) ( $check['result_text'] ?? '' ) ? '<br><span class="opl-muted">' . esc_html( (string) $check['result_text'] ) . '</span>' : '';
			echo '</li>';
		}
		echo '</ul></details>';
	}

	/** How to read the table. */
	private function legend(): void {
		echo '<details class="opl-plan__legend"><summary>Cách đọc bảng này</summary><ul class="ul-disc">';
		echo '<li><strong>Số liệu đo được</strong> do plugin tính, không dùng AI. "Lỗ" chỉ ghi khi cộng cả sai số do ít đơn mà vẫn dưới mức hòa vốn; "Chưa chắc" là còn lẫn quanh mức hòa vốn; "Chưa rõ" là chưa có giá vốn. "Nhiều nhất" là khi chưa nhập giá vốn, nên số thật còn thấp hơn.</li>';
		echo '<li><strong>Nhận định</strong>: ' . AdsPage::who_ai() . ' là AI ở bản phân tích mới nhất, chỉ được chọn trong các nhận định số liệu cho phép; ' . AdsPage::who_rule() . ' là plugin tự kết luận từ số hôm nay: khi AI bỏ sót, khi cài đặt hoặc trạng thái đã đổi sau lần phân tích, hoặc khi số hôm nay không còn cho phép lời của AI. Tab Chiến dịch ghi đúng nhận định này.</li><li><strong>Mốc dừng khẩn</strong> do plugin tính theo số hôm nay: ' . (int) AdsDiagnosis::BURN . ' lần tiền quảng cáo tối đa cho một đơn. Đếm từ sau đơn gần nhất; bật lại, mở lại chiến dịch đã kết thúc hoặc đổi ROAS mục tiêu thì đếm từ hôm sau. Đang thử cài đặt mới mà đổi tiếp thì vẫn đếm từ lần đổi đầu tiên. Đơn của chính món đó mà đều bị hủy thì không tính là có đơn. Chiến dịch đã chứng minh có lãi thì không có mốc này.</li><li><strong>Chiến dịch lỗ được chạy lại</strong>: cài đặt y như cũ thì vẫn kết luận là lỗ, không có "Chờ số". Đã đổi ROAS mục tiêu, cách đặt giá hoặc sản phẩm thì được chạy thử, không thêm tiền, tới mốc dừng khẩn thì dừng. Chỉ đổi ngân sách thì vẫn là cài đặt cũ. Đợt thử dài nhất ' . (int) AdsDiagnosis::CLOSED_FROM . ' ngày kể từ lần đổi đầu tiên: đổi thêm bao nhiêu lần cũng không được thử lại từ đầu.</li><li><strong>ROAS mục tiêu thấp hơn mức hòa vốn</strong> thì Shopee chạy đúng mục tiêu vẫn lỗ, nên plugin bảo nâng ngay, không đợi học xong.</li></ul><ul class="opl-plan__meanings">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML đã escape.
		foreach ( array_keys( AdsReport::VERDICTS ) as $key ) {
			echo '<li>' . AdsPage::verdict_badge( $key ) . ' ' . esc_html( substr( AdsReport::VERDICT_MEANINGS[ $key ], strpos( AdsReport::VERDICT_MEANINGS[ $key ], ':' ) + 2 ) ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML đã escape.
		}
		echo '</ul><p>Bấm <strong>ID</strong> dưới tên chiến dịch để mở chiến dịch đó trong Kênh Người Bán Shopee; bấm tên để xem chi tiết ngay trên website.</p></details>';
	}

	/* ---------- Nên chạy món nào ---------- */

	/** Which products to advertise next, each with a sheet of settings; below, those to leave alone for now. */
	public function next_ads(): void {
		if ( ! $this->report ) {
			return;
		}
		$rows  = $this->part( 'next_ads' );
		$later = [];
		echo '<div class="opl-card opl-next" id="opl-next"><h2>Nên chạy quảng cáo sản phẩm nào</h2>';
		if ( ! $rows ) {
			echo '<p class="opl-muted">Bản phân tích này không chọn được món nào. Bấm Phân tích ngay để AI chọn lại, hoặc xem bảng điểm theo quy tắc ở cuối trang.</p></div>';
			return;
		}
		echo '<p class="description">AI chọn món; ngân sách, ROAS mục tiêu và các mốc dừng được plugin kiểm theo mức hòa vốn, mức tối thiểu của Shopee và hạn mức shop đặt. Plugin không tự mở chiến dịch.</p><div class="opl-cards opl-cards--wide">';
		foreach ( $rows as $row ) {
			if ( in_array( $row['decision'], [ 'run', 'fix' ], true ) ) {
				$this->sheet( $row );
			} else {
				$later[] = $row;
			}
		}
		echo '</div>';
		if ( $later ) {
			echo '<h3>Chưa nên chạy</h3><ul class="opl-later">';
			foreach ( $later as $row ) {
				$plan = (array) ( $row['plan'] ?? [] );
				echo '<li id="opl-next-' . (int) $row['item_id'] . '">' . $this->picture( (int) $row['item_id'] ) . wp_kses_post( AdviceHtml::chip( AdsReport::DECISIONS, (string) $row['decision'] ) ) . ' <strong>' . esc_html( self::short( (string) $row['name'] ) ) . '</strong><br>' . esc_html( $this->say( $row['why'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- picture() trả HTML đã escape.
				echo ! empty( $plan['reasons'] ) ? '<br><span class="opl-muted">' . esc_html( 'Số liệu: ' . implode( ' ', (array) $plan['reasons'] ) ) . '</span>' : '';
				echo ! empty( $row['note'] ) ? '<p class="opl-plan__note">' . esc_html( (string) $row['note'] ) . '</p>' : '';
				echo $this->has_campaign( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- has_campaign() trả HTML đã escape.
				echo AdviceHtml::proof( $row ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- proof() trả HTML đã escape.
			}
			echo '</ul>';
		}
		echo '</div>';
	}

	/**
	 * One product to advertise: why, the settings, who it is for, and when to look or stop.
	 *
	 * @param array<string,mixed> $row Row of the report; older ones have fewer keys.
	 */
	private function sheet( array $row ): void {
		$id   = (int) $row['item_id'];
		$plan = (array) ( $row['plan'] ?? $this->dossier['products'][ $id ]['plan'] ?? [] );
		$auto = 'auto' === ( $row['bidding'] ?? '' );
		$roas = (float) ( $row['roas'] ?? 0 );
		$even = isset( $plan['roas_break_even'] ) ? AdsEvidence::show( (float) $plan['roas_break_even'] ) . ( ! empty( $plan['roas_is_floor'] ) ? ' trở lên, vì chưa có giá vốn' : '' ) : '';
		$from = (string) ( $row['from'] ?? '' );
		$to   = (string) ( $row['to'] ?? '' );
		$role = AdsReport::ROLES[ $row['role'] ?? '' ] ?? '';
		echo '<section class="opl-item opl-sheet" id="opl-next-' . (int) $id . '"><div class="opl-item__head">' . $this->picture( $id ) . '<h3>' . esc_html( self::short( (string) $row['name'] ) ) . '</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- picture() trả HTML đã escape.
		echo wp_kses_post( AdviceHtml::chip( AdsReport::DECISIONS, (string) $row['decision'] ) . ' ' . ( '' !== $role ? Html::badge( $role, 'info' ) . ' ' : '' ) . AdviceHtml::confidence( (string) ( $row['confidence'] ?? '' ) ) );
		echo '<br>' . AdsPage::seller_item( $this->shop_id, $id ) . '</div><p>' . self::who( $row ) . ' ' . esc_html( $this->say( $row['why'] ?? '' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML đã escape.
		echo $this->has_campaign( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- has_campaign() trả HTML đã escape.
		if ( 'fix' === $row['decision'] && ! empty( $plan['reasons'] ) ) {
			echo '<p class="opl-muted">' . esc_html( 'Số liệu: ' . implode( ' ', (array) $plan['reasons'] ) ) . '</p>';
		}
		$before = $this->says( $row['before'] ?? [] );
		echo $before ? '<div class="opl-sheet__before"><strong>Làm trước khi chạy</strong>' . AdviceHtml::lines( $before, 'ol' ) . '</div>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lines() trả HTML đã escape.
		$set = [
			'Loại chiến dịch'    => AdsReport::TYPES[ $row['type'] ?? '' ] ?? '',
			'Đặt giá thầu'       => $auto ? 'GMV Max tự động, để Shopee tìm khách trước' : 'GMV Max, ROAS tùy chỉnh',
			'Ngân sách mỗi ngày' => ! empty( $row['budget'] ) ? AdsEvidence::show( (int) $row['budget'], '₫' ) : '',
			'ROAS mục tiêu'      => $roas > 0 && ! $auto ? AdsEvidence::show( $roas ) : '',
			'ROAS hòa vốn'       => $even,
			'Mỗi đơn được tốn'   => isset( $plan['cost_per_order_allowed'] ) ? 'tối đa ' . AdsEvidence::show( (int) $plan['cost_per_order_allowed'], '₫' ) : '',
			'ROAS dự kiến'       => isset( $plan['roas_expected'], $plan['expected_from'] ) ? 'khoảng ' . AdsEvidence::show( $plan['roas_expected'] ) . ', ước theo ' . $plan['expected_from'] : '',
			'Thời gian'          => '' !== $from ? AdviceHtml::day( $from ) . ( '' !== $to ? ' đến ' . AdviceHtml::day( $to ) : ', chưa đặt ngày dừng' ) : '',
		];
		echo '<h4>Cài đặt chiến dịch</h4>' . self::numbers( $set, 'opl-numbers--set' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- numbers() trả HTML đã escape.
		if ( $roas > 0 && ! $auto && $roas < (float) ( $plan['roas_safe'] ?? 0 ) - 0.05 ) {
			echo '<p class="opl-plan__note">' . esc_html( 'Mức hòa vốn đã tăng từ sau lần phân tích: đặt ROAS mục tiêu từ ' . AdsEvidence::show( $plan['roas_safe'] ) . ' trở lên, không dùng ' . AdsEvidence::show( $roas ) . '.' ) . '</p>';
		}
		foreach ( (array) ( $row['fixed'] ?? [] ) as $note ) {
			echo '<p class="opl-plan__note">Plugin đã thay cài đặt của AI: ' . esc_html( (string) $note ) . '</p>';
		}
		$words = array_filter( (array) ( $row['words'] ?? [] ) );
		$who   = $this->lead( 'Khách mục tiêu', $this->say( $row['who'] ?? '' ) ) . $this->lead( 'Ảnh bìa và lời mời', $this->say( $row['hook'] ?? '' ) );
		if ( $words ) {
			$who .= '<p><strong>Từ khóa nên có trong tên và mô tả:</strong></p><ul class="opl-words"><li>' . implode( '</li><li>', array_map( 'esc_html', $words ) ) . '</li></ul>';
		}
		echo '' !== $who ? '<h4>Tiếp cận khách</h4>' . $who : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape ở trên.
		$marks = AdsDiagnosis::checkpoints( $plan, (int) ( $row['budget'] ?? 0 ), $auto ? 0.0 : $roas, $auto );
		if ( $marks || '' !== (string) ( $row['stop_when'] ?? '' ) ) {
			echo '<h4>Theo dõi và điều kiện dừng</h4><ul class="opl-marks">';
			foreach ( $marks as $mark ) {
				echo '<li><strong>Ngày ' . (int) $mark['day'] . ':</strong> ' . esc_html( $mark['text'] ) . '</li>';
			}
			echo '' !== (string) ( $row['stop_when'] ?? '' ) ? '<li><strong>Dừng khi:</strong> ' . esc_html( $this->say( $row['stop_when'] ) ) . '</li>' : '';
			echo '</ul>';
		}
		$waiting = array_filter(
			$this->open,
			static function ( array $advice ) use ( $id ): bool {
				return AdviceGuard::CREATE === $advice['action'] && (int) $advice['item_id'] === $id;
			}
		);
		foreach ( $waiting as $advice ) {
			echo '<p><a class="button" href="#opl-advice-' . (int) $advice['id'] . '">Xem đề xuất mở chiến dịch</a></p>';
		}
		echo '<details class="opl-proof"><summary>Cách mở trong Kênh Người Bán</summary>' . wp_kses_post( self::by_hand( $row, $auto ) ) . '</details>' . AdviceHtml::proof( $row ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- proof() trả HTML đã escape.
	}

	/**
	 * The product got a campaign after the analysis: do not open another one.
	 *
	 * @param array<string,mixed> $row Row of next_ads out of AdsReport::renewed().
	 * @return string HTML, '' when there is none.
	 */
	private function has_campaign( array $row ): string {
		$id = (int) ( $row['campaign_id'] ?? 0 );
		if ( ! $id ) {
			return '';
		}
		$paused = 'paused' === ( $this->dossier['campaigns'][ $id ]['status'] ?? '' );
		return '<p class="opl-plan__note">' . esc_html( $paused ? 'Món này nay đã có một chiến dịch đang tạm dừng, nên đừng mở thêm. ' : 'Món này nay đang có chiến dịch chạy, nên đừng mở thêm. ' ) . '<a href="#opl-campaign-' . $id . '">Xem nhận định của chiến dịch đó</a></p>';
	}

	/**
	 * Steps to open the campaign by hand.
	 *
	 * @param array<string,mixed> $row Row of next_ads.
	 * @return string HTML.
	 */
	private static function by_hand( array $row, bool $auto ): string {
		$steps = [
			'<a href="' . esc_url( AdsAdviceView::SELLER_HOME ) . '" target="_blank" rel="noopener noreferrer">Mở Dịch vụ Hiển thị Shopee</a>, tạo Dịch vụ Hiển thị Sản phẩm' . ( 'group' === ( $row['type'] ?? '' ) ? ' cho một nhóm sản phẩm.' : ' cho riêng sản phẩm này.' ),
			$auto ? 'Phương thức đặt giá thầu: GMV Max, để tự động.' : 'Phương thức đặt giá thầu: GMV Max, ROAS tùy chỉnh' . ( ! empty( $row['roas'] ) ? ', nhập ' . esc_html( AdsEvidence::show( (float) $row['roas'] ) ) : '' ) . '.',
		];
		if ( ! empty( $row['budget'] ) ) {
			$steps[] = 'Ngân sách mỗi ngày: ' . esc_html( AdsEvidence::show( (int) $row['budget'], '₫' ) ) . '.';
		}
		if ( '' !== (string) ( $row['from'] ?? '' ) ) {
			$steps[] = 'Thời gian: từ ' . esc_html( AdviceHtml::day( (string) $row['from'] ) ) . ( '' !== (string) ( $row['to'] ?? '' ) ? ' đến ' . esc_html( AdviceHtml::day( (string) $row['to'] ) ) : ', không đặt ngày kết thúc' ) . '.';
		}
		$steps[] = 'Bảy ngày đầu không chỉnh gì. Mỗi lần chỉnh sau đó đổi tối đa ' . (int) AdviceGuard::MAX_CHANGE . '%.';
		return '<ol class="opl-ol"><li>' . implode( '</li><li>', $steps ) . '</li></ol>';
	}

	/* ---------- Khách, thị trường ---------- */

	/** Who to reach, and how. */
	public function audience(): void {
		$rows = $this->part( 'audience' );
		if ( ! $rows ) {
			return;
		}
		echo '<div class="opl-card" id="opl-audience"><h2>Khách mục tiêu và cách tiếp cận</h2><div class="opl-cards">';
		foreach ( $rows as $row ) {
			$names = [];
			foreach ( (array) ( $row['items'] ?? [] ) as $id ) {
				$names[] = self::short( (string) ( $this->dossier['products'][ $id ]['name'] ?? $id ), 60 );
			}
			echo '<section class="opl-item"><h3>' . esc_html( $this->say( $row['who'] ) ) . '</h3>';
			echo $this->lead( 'Mua gì, dịp nào', $this->say( $row['buys'] ?? '' ) ) . $this->lead( 'Điều còn ngại', $this->say( $row['worry'] ?? '' ) ) . $this->lead( 'Cách tiếp cận', $this->say( $row['reach'] ?? '' ), 'opl-angle__do' ) . $this->lead( 'Sản phẩm', implode( '; ', $names ) ) . AdviceHtml::proof( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML đã escape.
			echo '</section>';
		}
		echo '</div></div>';
	}

	/** Prices of rivals, demand and coming occasions, each with its page. */
	public function market(): void {
		if ( ! $this->report ) {
			return;
		}
		$facts  = (array) ( $this->body['facts'] ?? [] );
		$titles = array_map( 'strval', (array) ( $this->body['pages'] ?? [] ) );
		$market = (array) ( $this->body['market'] ?? [] );
		echo '<div class="opl-card" id="opl-market"><h2>Thị trường và đối thủ</h2>';
		if ( ! $facts && empty( $market['now'] ) && empty( $market['next_year'] ) ) {
			echo '<p class="opl-muted">Bản phân tích này không có tư liệu thị trường. Mở "Tra cứu thị trường và nghiên cứu nâng cao" ở đầu trang để xem đang thiếu gì.</p>';
		}
		if ( $facts ) {
			$checked = (array) ( $facts['checked'] ?? [] );
			echo '<p class="description">AI đọc kết quả tìm kiếm và báo cáo nghiên cứu rồi rút ra từng ý; plugin chỉ giữ ý có trang nguồn và giá có thật trong trang đó: giữ ' . (int) ( $checked['kept'] ?? 0 ) . ' ý, bỏ ' . (int) ( $checked['dropped'] ?? 0 ) . ' ý không chứng minh được.</p>';
			$this->prices( (array) ( $facts['products'] ?? [] ), $titles );
			$this->facts(
				'Khách đang chuộng gì',
				(array) ( $facts['demand'] ?? [] ),
				'line',
				[
					'now'       => 'Năm nay',
					'next_year' => 'Năm sau',
				],
				$titles
			);
			$this->facts(
				'Dịp mua sắp tới',
				(array) ( $facts['occasions'] ?? [] ),
				'name',
				[
					'day'   => 'Ngày',
					'buy'   => 'Hay mua',
					'start' => 'Nên bắt đầu quảng cáo',
				],
				$titles
			);
			$this->facts(
				'Người mua',
				(array) ( $facts['audience'] ?? [] ),
				'who',
				[
					'why'   => 'Mua vì',
					'worry' => 'Lo điều gì',
					'look'  => 'Xem gì để quyết định',
				],
				$titles
			);
			foreach ( [
				'conflicts' => 'Nguồn nói khác nhau hoặc đã cũ',
				'unknown'   => 'Chưa tìm thấy trên web',
			] as $key => $label ) {
				$lines = $this->says( $facts[ $key ] ?? [] );
				echo $lines ? '<h3>' . esc_html( $label ) . '</h3>' . AdviceHtml::lines( $lines ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lines() trả HTML đã escape.
			}
		}
		if ( ! empty( $market['now'] ) || ! empty( $market['next_year'] ) ) {
			echo '<h3>AI kết luận cho shop</h3>' . $this->lead( 'Năm nay', $this->say( $market['now'] ?? '' ) ) . $this->lead( 'Năm sau', $this->say( $market['next_year'] ?? '' ) ) . AdviceHtml::sources( (array) ( $market['sources'] ?? [] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML đã escape.
		}
		$this->research();
		echo '</div>';
	}

	/**
	 * The shop's price next to similar goods.
	 *
	 * @param array<int,array<string,mixed>> $rows   Facts by product.
	 * @param array<string,string>           $titles Address => title.
	 */
	private function prices( array $rows, array $titles ): void {
		if ( ! $rows ) {
			return;
		}
		echo '<h3>Giá món tương tự</h3><table class="widefat striped opl-prices"><thead><tr><th>Sản phẩm</th><th class="num">Giá của shop</th><th class="num">Giá thị trường</th><th>So với đối thủ</th></tr></thead><tbody>';
		foreach ( $rows as $id => $row ) {
			$price = (array) ( $row['price'] ?? [] );
			$range = isset( $price['low'] ) ? implode( ' – ', array_unique( [ AdsEvidence::show( (int) $price['low'], '₫' ), AdsEvidence::show( (int) $price['high'], '₫' ) ] ) ) : '';
			echo '<tr><td class="opl-ads__name">' . $this->picture( (int) $id ) . '<strong>' . esc_html( self::short( (string) ( $this->dossier['products'][ $id ]['name'] ?? $id ) ) ) . '</strong></td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- picture() trả HTML đã escape.
			echo '<td class="num">' . esc_html( isset( $price['shop'] ) ? AdsEvidence::show( (int) $price['shop'], '₫' ) : '—' ) . '</td><td class="num">' . ( '' !== $range ? esc_html( $range ) : '<span class="opl-muted">Không tìm được</span>' );
			echo isset( $price['common'] ) ? '<br><span class="opl-muted">' . esc_html( 'phổ biến ' . AdsEvidence::show( (int) $price['common'], '₫' ) ) . '</span>' : '';
			echo '</td><td>';
			echo isset( $price['shop_percent'] ) ? '<p><strong>' . esc_html( 'Giá shop bằng ' . (int) $price['shop_percent'] . '% giá phổ biến.' ) . '</strong></p>' : '';
			echo ! empty( $price['doubt'] ) ? '<p class="opl-plan__note">' . esc_html( (string) $price['doubt'] ) . '</p>' : '';
			echo '' !== (string) ( $row['compare'] ?? '' ) ? '<p>' . esc_html( $this->say( $row['compare'] ) ) . '</p>' : '';
			$rivals = $this->says( $row['rivals'] ?? [] );
			echo $rivals ? '<p><strong>Shop bán chạy đang làm:</strong></p>' . AdviceHtml::lines( $rivals ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lines() trả HTML đã escape.
			echo $this->lead( 'Ai mua', $this->say( $row['buyers'] ?? '' ) ) . AdviceHtml::pages( array_values( array_unique( array_merge( (array) ( $price['sources'] ?? [] ), (array) ( $row['sources'] ?? [] ) ) ) ), $titles ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML đã escape.
		}
		echo '</tbody></table>';
	}

	/**
	 * @param array<int,array<string,mixed>> $rows   Facts of one kind.
	 * @param string                         $main   Key that names the row.
	 * @param array<string,string>           $labels Other keys => label.
	 * @param array<string,string>           $titles Address => title.
	 */
	private function facts( string $title, array $rows, string $main, array $labels, array $titles ): void {
		if ( ! $rows ) {
			return;
		}
		echo '<h3>' . esc_html( $title ) . '</h3><div class="opl-cards">';
		foreach ( $rows as $row ) {
			echo '<section class="opl-item"><h4>' . esc_html( $this->say( $row[ $main ] ?? '' ) ) . '</h4>';
			foreach ( $labels as $key => $label ) {
				echo $this->lead( $label, $this->say( $row[ $key ] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lead() trả HTML đã escape.
			}
			echo AdviceHtml::pages( $row['sources'] ?? [], $titles ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pages() trả HTML đã escape.
		}
		echo '</div>';
	}

	/** Rules, fees and news that touch the ads: what the AI just read, then what was checked against Shopee's own pages. */
	public function policy(): void {
		$rules = (array) ( $this->dossier['shopee_rules'] ?? [] );
		if ( ! $rules ) {
			return;
		}
		$titles = array_map( 'strval', (array) ( $this->body['pages'] ?? [] ) );
		$news   = array_filter( (array) ( $this->body['facts']['policy'] ?? [] ), 'is_array' );
		echo '<div class="opl-card" id="opl-policy"><h2>Chính sách Shopee và tin ảnh hưởng quảng cáo</h2>';
		if ( $news ) {
			echo '<h3>Mới đọc được trên web</h3><p class="description">AI rút ra lúc phân tích; plugin bỏ ý không có trang nguồn hoặc có số không thấy trong trang đó. Ý không lấy từ trang chính thức thì nên mở nguồn kiểm tra trước khi làm theo.</p><div class="opl-cards">';
			foreach ( $news as $row ) {
				echo '<section class="opl-item"><h4>' . esc_html( $this->say( $row['title'] ?? '' ) ) . '</h4><p>' . wp_kses_post( empty( $row['official'] ) ? Html::badge( 'Báo, blog', 'warn' ) : Html::badge( 'Có trang chính thức', 'ok' ) ) . ( ! empty( $row['day'] ) ? ' ' . esc_html( AdviceHtml::day( (string) $row['day'] ) ) : '' ) . '</p>';
				echo $this->lead( 'Ảnh hưởng', $this->say( $row['means'] ?? '' ) ) . $this->lead( 'Nên làm', $this->say( $row['do'] ?? '' ), 'opl-angle__do' ) . AdviceHtml::pages( $row['sources'] ?? [], $titles ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML đã escape.
			}
			echo '</div>';
		}
		$checked = (string) ( $rules['checked'] ?? '' );
		echo '<h3>Quy định đang áp dụng</h3><p class="description">' . esc_html( 'Đối chiếu với trang chính thức của Shopee ngày ' . AdviceHtml::day( $checked ) . '. Cột bên phải plugin tính từ số của shop hôm nay; AI cũng đọc đúng bảng này.' . ( AdsPolicy::is_old( (string) $this->dossier['date'] ) ? ' Đã lâu chưa đối chiếu lại: nên mở trang nguồn xem có gì đổi.' : '' ) ) . '</p>';
		echo '<table class="widefat striped opl-policy"><thead><tr><th>Quy định</th><th>Với shop hôm nay</th></tr></thead><tbody>';
		foreach ( array_keys( AdsPolicy::RULES ) as $key ) {
			$row = (array) ( $rules[ $key ] ?? [] );
			if ( empty( $row['name'] ) ) {
				continue;
			}
			echo '<tr><td><strong>' . esc_html( (string) $row['name'] ) . '</strong>' . ( ! empty( $row['from'] ) ? ' <span class="opl-muted">từ ' . esc_html( AdviceHtml::day( (string) $row['from'] ) ) . '</span>' : '' ) . '<p>' . esc_html( (string) $row['rule'] ) . '</p><p><a href="' . esc_url( (string) $row['url'] ) . '" target="_blank" rel="noopener noreferrer">Trang của Shopee</a></p></td><td>' . ( ! empty( $row['for_shop'] ) ? esc_html( (string) $row['for_shop'] ) : '<span class="opl-muted">Không có gì phải làm.</span>' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * The reports of Tavily Research the AI reads, newest first, each folded: the parts in plain text and the sources by
	 * number, as the report cites them.
	 */
	private function research(): void {
		if ( '' === $this->plugin->ai()->research() ) {
			return;
		}
		$reports = array_filter(
			AdsResearch::state( $this->plugin )['reports'],
			static function ( array $report ): bool {
				return ! empty( $report['parts'] ) && ! empty( $report['at'] );
			}
		);
		uasort(
			$reports,
			static function ( array $a, array $b ): int {
				return (int) $b['at'] <=> (int) $a['at'];
			}
		);
		foreach ( $reports as $topic => $report ) {
			$this->report_of( (string) $topic, $report );
		}
		echo $reports ? '<p class="opl-muted">Báo cáo là tư liệu từ web, có thể cũ hoặc sai. Plugin không gửi tên shop, đơn hàng hay người mua cho Tavily.</p>' : '';
	}

	/**
	 * @param string              $topic  Key of AdsResearch::TOPICS.
	 * @param array<string,mixed> $report AdsResearch::read().
	 */
	private function report_of( string $topic, array $report ): void {
		$count = (int) ( $report['total'] ?? count( (array) ( $report['sources'] ?? [] ) ) );
		echo '<details class="opl-research"><summary>' . esc_html( 'Báo cáo nghiên cứu của Tavily Research ' . (string) ( $report['model'] ?? '' ) . ': ' . AdsResearch::TOPICS[ $topic ][0] ) . ', ngày ' . Html::date( (int) $report['at'], 'd/m/Y' ) . ' (' . (int) $count . ' nguồn)</summary>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Html::date trả HTML đã escape.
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
		echo '</details>';
	}

	/* ---------- Chi tiết ---------- */

	/** The shop seen from several sides: what each shows, what it teaches, what to do. */
	public function angles(): void {
		$rows = $this->part( 'angles' );
		if ( ! $rows ) {
			return;
		}
		echo '<div class="opl-card opl-angles"><h2>Phân tích đa chiều: bài học và việc làm</h2><div class="opl-angles__grid">';
		foreach ( $rows as $row ) {
			echo '<section class="opl-angle opl-angle--' . esc_attr( '' !== $row['angle'] ? $row['angle'] : 'other' ) . '"><h3>' . esc_html( $row['label'] ) . '</h3>';
			echo $this->lead( 'Thấy gì', $this->say( $row['finding'] ) ) . $this->lead( 'Bài học', $this->say( $row['lesson'] ) ) . $this->lead( 'Làm gì', $this->say( $row['action'] ), 'opl-angle__do' ) . AdviceHtml::proof( $row ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML đã escape.
		}
		echo '</div></div>';
	}

	/** Everything else, folded: the strategy, coming days, the life of each campaign, the listings, what is missing. */
	public function detail(): void {
		if ( ! $this->report ) {
			return;
		}
		$body = $this->body;
		echo '<details class="opl-card opl-report opl-report--detail" id="opl-detail"><summary><h2>Phân tích chi tiết</h2> <span class="opl-muted">chiến lược 30 ngày, các dịp, đời từng chiến dịch, trang bán, dữ liệu còn thiếu</span></summary>';
		if ( ! empty( $body['strategy'] ) ) {
			echo '<h3>Chiến lược 30 ngày tới</h3>' . wp_kses_post( wpautop( esc_html( $this->say( $body['strategy'] ) ) ) );
		}
		$this->events();
		$first = true;
		foreach ( $this->part( 'campaigns' ) as $review ) {
			if ( '' === (string) ( $review['story'] ?? '' ) ) {
				continue;
			}
			echo $first ? '<h3>Từng chiến dịch, từ lúc mở tới nay</h3>' : '';
			$first = false;
			echo '<div class="opl-report__event"><strong>' . esc_html( (string) ( $review['name'] ?? '' ) ) . '</strong> ' . wp_kses_post( AdviceHtml::verdict( (string) ( $review['verdict'] ?? '' ), '' ) );
			echo '<p>' . esc_html( $this->say( $review['story'] ) ) . '</p>' . AdviceHtml::evidence( (array) ( $review['evidence'] ?? [] ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- evidence() trả HTML đã escape.
		}
		foreach ( $this->part( 'products' ) as $i => $review ) {
			echo 0 === $i ? '<h3>Trang bán và đối thủ</h3>' : '';
			echo '<div class="opl-report__event"><strong>' . esc_html( (string) ( $review['name'] ?? '' ) ) . '</strong>';
			echo $this->lead( 'Trang bán', $this->say( $review['listing'] ?? '' ) ) . $this->lead( 'So với món tương tự', $this->say( $review['market'] ?? '' ) ) . $this->lead( 'Sửa trước', $this->say( $review['fix'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lead() trả HTML đã escape.
			echo AdviceHtml::evidence( (array) ( $review['evidence'] ?? [] ) ) . AdviceHtml::sources( (array) ( $review['sources'] ?? [] ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML đã escape.
		}
		if ( ! empty( $body['missing'] ) ) {
			echo '<h3>Còn thiếu dữ liệu</h3>' . AdviceHtml::lines( $this->says( $body['missing'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lines() trả HTML đã escape.
		}
		if ( ! empty( $body['rejected'] ) ) {
			echo '<details><summary>' . count( $body['rejected'] ) . ' đề xuất bị plugin loại</summary><ul class="ul-disc">';
			foreach ( $body['rejected'] as $row ) {
				echo '<li>' . esc_html( $this->say( $row['title'] ) . ': ' . $row['problem'] ) . '</li>';
			}
			echo '</ul></details>';
		}
		echo '</details>';
	}

	/** Coming days and programmes, with what to run. */
	private function events(): void {
		$products = (array) ( $this->dossier['products'] ?? [] );
		foreach ( $this->part( 'events' ) as $i => $event ) {
			echo 0 === $i ? '<h3>Sự kiện và dịp sắp tới</h3>' : '';
			echo '<div class="opl-report__event"><strong>' . esc_html( $this->say( $event['name'] ?? '' ) ) . '</strong> ' . wp_kses_post( AdviceHtml::confidence( (string) ( $event['confidence'] ?? '' ) ) );
			$plan = [];
			if ( ! empty( $event['from'] ) ) {
				$plan[] = 'Từ ' . AdviceHtml::day( (string) $event['from'] ) . ( ! empty( $event['to'] ) ? ' đến ' . AdviceHtml::day( (string) $event['to'] ) : '' );
			}
			if ( ! empty( $event['budget'] ) ) {
				$plan[] = 'Ngân sách ' . AdsEvidence::show( (int) $event['budget'], '₫' ) . ' mỗi ngày';
			}
			$names = [];
			foreach ( (array) ( $event['items'] ?? [] ) as $id ) {
				$names[] = (string) ( $products[ $id ]['name'] ?? $id );
			}
			if ( $names ) {
				$plan[] = 'Món: ' . implode( '; ', $names );
			}
			echo AdviceHtml::lines( $plan, 'ul', 'opl-report__plan' ) . '<p>' . esc_html( $this->say( $event['advice'] ?? '' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lines() trả HTML đã escape.
			echo AdviceHtml::evidence( (array) ( $event['evidence'] ?? [] ) ) . AdviceHtml::sources( (array) ( $event['sources'] ?? [] ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML đã escape.
		}
	}

	/* ---------- Dùng chung ---------- */

	/**
	 * Whose words these are.
	 *
	 * @param array<string,mixed> $row Row of the report.
	 */
	private static function who( array $row ): string {
		return AdsReport::BY_RULE === ( $row['by'] ?? AdsReport::BY_AI ) ? AdsPage::who_rule() : AdsPage::who_ai();
	}

	/**
	 * Break-even ROAS of a product, in words.
	 *
	 * @param array<string,mixed> $product Product.
	 */
	private function even( array $product ): string {
		$bar = AdsDiagnosis::bar( $product, (array) ( $this->dossier['shop'] ?? [] ) );
		return $bar > 0 ? AdsEvidence::show( $bar ) . ( isset( $product['break_even_roas'] ) ? '' : ' trở lên' ) : '';
	}

	/**
	 * Short facts, label and value; the empty ones are left out.
	 *
	 * @param array<string,string> $rows Label => plain text.
	 * @return string HTML.
	 */
	private static function numbers( array $rows, string $css = '' ): string {
		$out = '';
		foreach ( $rows as $label => $value ) {
			$out .= '' !== $value ? '<div><dt>' . esc_html( (string) $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>' : '';
		}
		return '' !== $out ? '<dl class="opl-numbers' . ( '' !== $css ? ' ' . esc_attr( $css ) : '' ) . '">' . $out . '</dl>' : '';
	}
}
