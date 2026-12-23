<?php
/**
 * Buttons of the page "Quảng cáo" (all nonce + capability checked). Only ads_advice() can change an ad on Shopee, through
 * AdsWriter.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Admin\Pages\AdsPage;
use Opalina\ShopeeSync\Ads\AdsAdvisor;
use Opalina\ShopeeSync\Ads\AdsFocus;
use Opalina\ShopeeSync\Ads\AdsImport;
use Opalina\ShopeeSync\Ads\AdsProbe;
use Opalina\ShopeeSync\Ads\AdsRepository;
use Opalina\ShopeeSync\Ads\AdsWriter;
use Opalina\ShopeeSync\Ads\AdviceGuard;
use Opalina\ShopeeSync\Ads\AdviceRepository;
use Opalina\ShopeeSync\Auth\AgentToken;
use Opalina\ShopeeSync\Costs\AdsTax;
use Opalina\ShopeeSync\Costs\CostBook;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class AdsActions extends FormHandler {

	public function register(): void {
		foreach ( [ 'ads_probe', 'ads_settings', 'ads_refresh', 'costs', 'ads_analyze', 'ads_advice', 'ads_focus', 'ads_import', 'agent_token' ] as $action ) {
			add_action( 'admin_post_opl_shopee_' . $action, [ $this, $action ] );
		}
		add_action( 'wp_ajax_opl_shopee_ads_analyze', [ $this, 'ads_analyze_ajax' ] );
		add_action( 'wp_ajax_opl_shopee_ads_status', [ $this, 'ads_status' ] );
	}

	private static function setup_url(): string {
		return Html::url( AdsPage::SLUG, [ 'view' => 'setup' ] );
	}

	/**
	 * Ask Shopee for every kind of ads data once.
	 *
	 * @return string What is wrong, '' = everything can be read.
	 * @throws SyncException When the shop cannot be asked.
	 */
	private function probe(): string {
		$blocker = $this->plugin->sync_blocker();
		if ( '' !== $blocker ) {
			throw new SyncException( $blocker );
		}
		$rows = AdsProbe::run( $this->plugin->context()->api, time() );
		update_option(
			AdsProbe::OPTION,
			[
				'at'   => time(),
				'rows' => $rows,
			],
			false
		);
		$tones = array_column( $rows, 'tone' );
		if ( in_array( AdsProbe::NO_PERMISSION, $tones, true ) ) {
			return 'App chưa có quyền đọc quảng cáo. Xem cách xử lý bên dưới.';
		}
		return in_array( 'warn', $tones, true ) ? 'Shopee chưa trả đủ dữ liệu quảng cáo lần này, hãy thử lại sau ít phút.' : '';
	}

	public function ads_probe(): void {
		$this->guard( 'opl_shopee_ads_probe' );
		try {
			$problem = $this->probe();
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), self::setup_url() );
		}
		$this->back_to( '' === $problem ? 'success' : 'error', '' === $problem ? 'App đọc được dữ liệu quảng cáo của shop.' : $problem, self::setup_url() );
	}

	/** Switch the sync on or off, or save the limits. */
	public function ads_settings(): void {
		$this->guard( 'opl_shopee_ads_settings' );
		$post = (array) wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce trước; từng trường được làm sạch bên dưới.
		$go   = is_scalar( $post['go'] ?? null ) ? sanitize_key( (string) $post['go'] ) : '';
		if ( 'off' === $go ) {
			$this->switch_off();
		}
		if ( 'on' === $go ) {
			$this->switch_on();
		}
		$new = [
			'ads_ai'    => ! empty( $post['ads_ai'] ),
			'ads_write' => ! empty( $post['ads_write'] ),
		];
		foreach ( [ 'ads_cap_day', 'ads_cap_month', 'ads_budget_min', 'ads_budget_max' ] as $key ) {
			$new[ $key ] = (int) preg_replace( '/\D/', '', is_scalar( $post[ $key ] ?? null ) ? (string) $post[ $key ] : '' );
		}
		foreach ( [ 'ads_roas_min', 'ads_roas_max' ] as $key ) {
			$new[ $key ] = (float) str_replace( ',', '.', is_scalar( $post[ $key ] ?? null ) ? (string) preg_replace( '/[^\d.,]/', '', (string) $post[ $key ] ) : '' );
		}
		if ( ( $new['ads_budget_max'] && $new['ads_budget_min'] > $new['ads_budget_max'] ) || ( $new['ads_roas_max'] && $new['ads_roas_min'] > $new['ads_roas_max'] ) ) {
			$this->back_to( 'error', 'Chưa lưu: mức thấp nhất đang lớn hơn mức cao nhất.', self::setup_url() );
		}
		$before = (bool) $this->plugin->settings()->get( 'ads_write' );
		$saved  = $this->plugin->settings()->update( $new );
		if ( $before !== $saved['ads_write'] ) {
			$this->plugin->logger()->warning( 'ads', 'Người dùng #' . get_current_user_id() . ( $saved['ads_write'] ? ' cho phép' : ' tắt quyền' ) . ' ghi đề xuất đã duyệt lên Dịch vụ Hiển thị Shopee.' );
		}
		if ( $new['ads_write'] && ! $saved['ads_write'] ) {
			$this->back_to( 'error', 'Đã lưu hạn mức, nhưng chưa bật ghi lên Shopee: cần đặt trần chi mỗi ngày và ngân sách cao nhất mỗi chiến dịch trước.', self::setup_url() );
		}
		$this->back_to( 'success', 'Đã lưu.', self::setup_url() );
	}

	/**
	 * @return never
	 */
	private function switch_off(): void {
		$this->plugin->settings()->update( [ 'ads_sync' => false ] );
		foreach ( [ 'ads_balance', 'ads_cap_day', 'ads_cap_month', 'ads_permission', 'ads_advice', 'ads_write' ] as $alert ) {
			$this->plugin->notifier()->clear( $alert );
		}
		$this->plugin->scheduler()->ensure_schedules();
		$this->plugin->logger()->info( 'ads', 'Người dùng #' . get_current_user_id() . ' đã tắt đồng bộ quảng cáo.' );
		$this->back_to( 'success', 'Đã tắt đồng bộ quảng cáo. Số liệu đã lấy vẫn giữ.', self::setup_url() );
	}

	/**
	 * @return never
	 */
	private function switch_on(): void {
		try {
			$problem = $this->probe();
		} catch ( SyncException $e ) {
			$problem = $e->getMessage();
		}
		if ( '' !== $problem ) {
			$this->back_to( 'error', 'Chưa bật. ' . $problem, self::setup_url() );
		}
		$this->plugin->settings()->update( [ 'ads_sync' => true ] );
		$this->plugin->notifier()->clear( 'ads_permission' );
		$this->plugin->scheduler()->ensure_schedules();
		$this->plugin->scheduler()->run_soon( Scheduler::H_ADS );
		$this->plugin->logger()->info( 'ads', 'Người dùng #' . get_current_user_id() . ' đã bật đồng bộ quảng cáo (chỉ đọc).' );
		$this->back_to( 'success', 'Đã bật. Số liệu hiện sau ít phút; lịch sử 6 tháng được lấy dần ở nền.', Html::url( AdsPage::SLUG ) );
	}

	/** Cost prices per group of products. */
	public function costs(): void {
		$this->guard( 'opl_shopee_costs' );
		$post  = (array) wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce trước; CostBook::save() chỉ nhận số và phần trăm.
		$wrong = CostBook::save( (array) ( $post['cost'] ?? [] ), (array) ( $post['group'] ?? [] ), $post['packing'] ?? '' );
		$url   = Html::url( AdsPage::SLUG, [ 'view' => 'costs' ] );
		$this->plugin->settings()->update( [ 'ads_tax' => AdsTax::mode( $post['ads_tax'] ?? '' ) ] );
		$this->plugin->logger()->info( 'ads', 'Người dùng #' . get_current_user_id() . ' đã sửa giá vốn.' );
		if ( $wrong ) {
			$this->back_to( 'error', 'Đã lưu, trừ ' . count( $wrong ) . ' ô viết chưa rõ nên giữ số cũ: ' . implode( ', ', array_slice( array_map( 'sanitize_text_field', $wrong ), 0, 8 ) ) . '. Viết số tiền như 250.000 hoặc 250k, phần trăm như 40%.', $url );
		}
		$this->back_to( 'success', 'Đã lưu giá vốn. Xem lại từng sản phẩm ở cuối trang.', $url );
	}

	private static function advice_url(): string {
		return Html::url( AdsPage::SLUG, [ 'view' => 'advice' ] );
	}

	/** Ask the AI now, in the background: an answer may take minutes. */
	public function ads_analyze(): void {
		$this->guard( 'opl_shopee_ads_analyze' );
		[ $type, $message ] = $this->analyze();
		$this->back_to( $type, $message, self::advice_url() );
	}

	/** The same from the page script, which then waits for the answer and shows it without reloading. */
	public function ads_analyze_ajax(): void {
		$this->ajax_guard( 'opl_shopee_ads_analyze' );
		[ $type, $message ] = $this->analyze();
		wp_send_json(
			[
				'ok'      => 'error' !== $type,
				'message' => $message,
			] + $this->status()
		);
	}

	/** Is the analysis still running? Asked by the page every few seconds. */
	public function ads_status(): void {
		$this->ajax_guard( 'opl_shopee_ads_status' );
		wp_send_json( [ 'ok' => true ] + $this->status() );
	}

	/**
	 * @return array{0:string,1:string} Notice type and message.
	 */
	private function analyze(): array {
		$shop = $this->plugin->connected_shop();
		if ( ! $shop || ! $this->plugin->ai()->ready() ) {
			return [ 'error', 'Chưa phân tích được: cần kết nối shop và bật AI ở trang Cấu hình AI.' ];
		}
		$state = $this->plugin->state()->get( $shop['env'], $shop['shop_id'], AdsAdvisor::STATE );
		if ( AdsAdvisor::busy( $this->plugin, $state, time() ) ) {
			return [ 'success', 'AI đang phân tích rồi. Trang tự hiện kết quả khi xong.' ];
		}
		if ( ! $this->plugin->scheduler()->run_soon( Scheduler::H_ADS_ADVICE ) ) {
			return [ 'error', 'Chưa xếp được tác vụ chạy nền. Thử lại sau ít phút.' ];
		}
		$this->plugin->state()->set( $shop['env'], $shop['shop_id'], AdsAdvisor::STATE, [ 'asked_at' => time() ] + $state );
		return [ 'success', 'AI bắt đầu phân tích, làm từng bước ở nền, mỗi bước vài phút. Trang tự hiện kết quả khi xong, không cần tải lại.' ];
	}

	/**
	 * @return array{busy:bool,step:string,report:int,error:string,since:int,now:int}
	 */
	private function status(): array {
		$shop  = $this->plugin->connected_shop();
		$state = $shop ? $this->plugin->state()->get( $shop['env'], $shop['shop_id'], AdsAdvisor::STATE ) : [];
		$now   = time();
		$busy  = AdsAdvisor::busy( $this->plugin, $state, $now );
		return [
			'busy'   => $busy,
			'step'   => $busy ? AdsAdvisor::progress( $state ) : '',
			'report' => ( new AdviceRepository() )->latest_report( $this->plugin->report_shop_id() ),
			'error'  => '' !== (string) ( $state['error'] ?? '' ) ? (string) $state['error'] : AdsAdvisor::broken( $this->plugin, $state, $now ),
			'since'  => max( (int) ( $state['started_at'] ?? 0 ), (int) ( $state['asked_at'] ?? 0 ) ),
			'now'    => $now,
		];
	}

	/** What the owner decides about one proposal. */
	public function ads_advice(): void {
		$this->guard( 'opl_shopee_ads_advice' );
		$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		$op    = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		$user  = get_current_user_id();
		$store = new AdviceRepository();
		try {
			if ( 'apply' === $op || 'undo' === $op ) {
				$writer = new AdsWriter( $this->plugin );
				$this->back_to( 'success', 'apply' === $op ? $writer->apply( $id, $user ) : $writer->undo( $id, $user ), self::advice_url() );
			}
			$advice = $store->find( $this->plugin->report_shop_id(), $id );
			if ( ! $advice || AdviceRepository::FRESH !== $advice['status'] ) {
				throw new SyncException( 'Đề xuất này đã được quyết định rồi.' );
			}
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), self::advice_url() );
		}
		if ( 'done' === $op ) {
			// Việc làm bằng tay trong Kênh Marketing cũng được theo dõi kết quả như việc plugin làm.
			$store->decide( $id, AdviceGuard::NOTE === $advice['action'] ? AdviceRepository::DONE : AdviceRepository::APPLIED, AdviceGuard::NOTE === $advice['action'] ? '' : 'Tự chỉnh trong Kênh Marketing.', $user, time() );
			$this->back_to( 'success', 'Đã ghi nhận. Plugin sẽ so kết quả 7 ngày trước và sau.', self::advice_url() );
		}
		$store->decide( $id, AdviceRepository::DISMISSED, '', $user, time() );
		$this->back_to( 'success', 'Đã bỏ qua đề xuất.', self::advice_url() );
	}

	/** The products the owner wants to push. */
	public function ads_focus(): void {
		$this->guard( 'opl_shopee_ads_focus' );
		$shop  = $this->plugin->report_shop_id();
		$asked = isset( $_POST['items'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['items'] ) ) : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		$asked = array_values( array_unique( array_filter( $asked ) ) );
		$known = ( new AdsRepository() )->products( $shop, $asked );
		$kept  = AdsFocus::save( $shop, array_values( array_intersect( $asked, array_keys( $known ) ) ) );
		if ( ! $kept ) {
			$this->back_to( 'success', 'Đã bỏ chọn sản phẩm chủ lực. AI sẽ tự đề xuất món nên làm chủ lực.', self::advice_url() );
		}
		$this->back_to( 'success', 'Đã lưu ' . count( $kept ) . ' sản phẩm chủ lực.' . ( count( $known ) > count( $kept ) ? ' Chỉ giữ ' . AdsFocus::MAX . ' món đầu.' : '' ) . ' Bấm Phân tích ngay để AI xét lại theo lựa chọn này.', self::advice_url() );
	}

	/** Files from Kênh Marketing, or forget one of them. */
	public function ads_import(): void {
		$this->guard( 'opl_shopee_ads_import' );
		$url  = Html::url( AdsPage::SLUG, [ 'view' => 'months' ] );
		$shop = $this->plugin->report_shop_id();
		$repo = new AdsRepository();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		$forget = isset( $_POST['forget'] ) ? explode( '|', sanitize_text_field( wp_unslash( $_POST['forget'] ) ) ) : [];
		if ( 2 === count( $forget ) ) {
			$gone = $repo->forget_period( $shop, $forget[0], $forget[1] );
			$this->back_to( $gone ? 'success' : 'error', $gone ? 'Đã xóa kỳ này.' : 'Không có kỳ này.', $url );
		}
		$names = isset( $_FILES['reports']['name'] ) ? array_map( 'sanitize_file_name', (array) wp_unslash( $_FILES['reports']['name'] ) ) : [];
		$paths = isset( $_FILES['reports']['tmp_name'] ) ? (array) $_FILES['reports']['tmp_name'] : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- đường dẫn do PHP đặt, được kiểm bằng is_uploaded_file().
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$good = [];
		$bad  = [];
		foreach ( $names as $i => $name ) {
			$path = (string) ( $paths[ $i ] ?? '' );
			try {
				if ( '' === $path || ! self::uploaded( $path ) || filesize( $path ) > AdsImport::MAX_BYTES ) {
					throw new SyncException( 'Không nhận được tệp, hoặc tệp lớn quá 5 MB.' );
				}
				$report = AdsImport::parse( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- tệp vừa tải lên, không phải địa chỉ mạng.
				$good[] = $report['from'] . ' – ' . $report['to'] . ': ' . AdsImport::save( $shop, $report, $repo->coverage( $shop )['from'], time() ) . ' chiến dịch';
			} catch ( SyncException $e ) {
				$bad[] = $name . ': ' . $e->getMessage();
			}
		}
		$text = trim( ( $good ? 'Đã nhập ' . implode( '; ', $good ) . '. ' : '' ) . ( $bad ? 'Chưa nhập được ' . implode( ' ', $bad ) : '' ) );
		$this->back_to( $bad ? 'error' : 'success', '' !== $text ? $text : 'Chưa chọn tệp nào.', $url );
	}

	/** Tests put a file there without an upload. */
	private static function uploaded( string $path ): bool {
		return is_uploaded_file( $path ) || ( defined( 'WP_CLI' ) && WP_CLI && is_file( $path ) );
	}

	public function agent_token(): void {
		$this->guard( 'opl_shopee_agent_token' );
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		if ( 'revoke' === $op ) {
			AgentToken::revoke();
			$this->plugin->logger()->warning( 'settings', 'Người dùng #' . get_current_user_id() . ' đã thu hồi khóa của agent.' );
			$this->back_to( 'success', 'Đã thu hồi khóa. Agent dùng khóa cũ sẽ không đọc được nữa.', self::setup_url() );
		}
		$token = AgentToken::create();
		$this->plugin->logger()->warning( 'settings', 'Người dùng #' . get_current_user_id() . ' đã tạo khóa mới cho agent.' );
		$this->back_to( 'warning', 'Khóa của agent (chỉ hiện một lần, lưu vào tệp .env của Hermes ngay): ' . $token, self::setup_url() );
	}

	public function ads_refresh(): void {
		$this->guard( 'opl_shopee_ads_refresh' );
		$done   = $this->plugin->scheduler()->run( Scheduler::H_ADS );
		$status = $this->plugin->scheduler()->status( Scheduler::H_ADS );
		if ( null === $done ) {
			$this->back_to( 'error', 'Chưa lấy được số mới: ' . ( $status['message'] ?? 'không rõ lý do.' ), self::setup_url() );
		}
		if ( ! $done ) {
			$pause = $this->plugin->scheduler()->pause();
			$this->back_to( 'success', $pause > 0 ? 'Shopee đang giới hạn số lần hỏi. Plugin giữ phần đã lấy và tự lấy tiếp sau khoảng ' . max( 1, (int) round( $pause / 60 ) ) . ' phút.' : 'Đã lấy một phần, phần còn lại đang lấy ở nền.', self::setup_url() );
		}
		$this->back_to( 'success', 'Đã lấy số mới nhất từ Shopee.', Html::url( AdsPage::SLUG ) );
	}
}
