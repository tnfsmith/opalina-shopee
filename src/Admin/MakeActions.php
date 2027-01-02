<?php
/**
 * Buttons of "AI dựng bộ ảnh": start, say how the piece is built, draw one picture again, give up, approve. An approved set goes into the same store as
 * the sets that are uploaded by hand, through the same checks; the website and Shopee change only with their own button.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Admin\Pages\CatalogDecor;
use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Ai\PhotoReader;
use Opalina\ShopeeSync\Catalog\Decor\Build;
use Opalina\ShopeeSync\Catalog\Decor\CutStore;
use Opalina\ShopeeSync\Catalog\Decor\DecorPlan;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\MakeAuto;
use Opalina\ShopeeSync\Catalog\Decor\MakePlan;
use Opalina\ShopeeSync\Catalog\Decor\MakeStore;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Catalog\Decor\PhotoStandard;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Catalog\Decor\SetStore;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class MakeActions extends FormHandler {

	/** Cạnh dài nhất của ảnh chụp đưa ra trang để cắt tấm 02. */
	const WORN_SIDE = 2600;

	const NONCE = 'opl_shopee_make';

	public function register(): void {
		foreach ( [ 'start', 'build', 'redo', 'drop', 'trust' ] as $action ) {
			add_action( 'admin_post_opl_shopee_make_' . $action, [ $this, $action ] );
		}
		foreach ( [ 'file', 'tile', 'done' ] as $action ) {
			add_action( 'wp_ajax_opl_shopee_make_' . $action, [ $this, $action ] );
		}
		add_filter(
			'woocommerce_duplicate_product_exclude_meta',
			static function ( $keys ): array {
				return array_merge( (array) $keys, [ MakeStore::META, MakeAuto::DONE, Build::META ] ); // Bản sao không được dùng chung ảnh đang chờ duyệt, và phải tự khai báo cấu tạo.
			}
		);
	}

	/** The page of one product. */
	public static function url( int $product = 0, bool $trial = false ): string {
		return CatalogDecor::url(
			[ 'part' => 'make' ] + array_filter(
				[
					'item' => $product,
					'try'  => $trial ? 1 : 0,
				]
			)
		);
	}

	/**
	 * @param array<string,mixed> $from Request.
	 */
	private static function text( array $from, string $key ): string {
		return is_scalar( $from[ $key ] ?? null ) ? sanitize_text_field( (string) $from[ $key ] ) : '';
	}

	/**
	 * What keeps the AI from drawing at all.
	 *
	 * @return string '' = nothing.
	 */
	public static function problem( \Opalina\ShopeeSync\Plugin $plugin ): string {
		if ( ! $plugin->ai()->ready() ) {
			return 'Chưa bật AI. Vào Shopee Sync → Cấu hình AI.';
		}
		if ( ! Picture::available() ) {
			return 'Máy chủ website chưa có GD để xử lý ảnh.';
		}
		if ( ! ( new SetStore() )->ready() ) {
			return 'Chưa nối kho ảnh R2. Vào Shopee Sync → Cài đặt → Kho ảnh R2.';
		}
		return $plugin->sync_blocker();
	}

	/** Ask the AI for a set. */
	public function start(): void {
		$this->guard( 'opl_shopee_make_start' );
		$post    = (array) wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		$product = absint( $post['product'] ?? 0 );
		$trial   = '1' === self::text( $post, 'trial' );
		$back    = self::url( $product, $trial );
		try {
			$problem = self::problem( $this->plugin );
			if ( '' !== $problem ) {
				throw new SyncException( $problem );
			}
			$job = $this->asked( $product, $trial, $post );
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), $back );
		}
		MakeStore::start( $product, $job );
		$this->plugin->scheduler()->run_soon( Scheduler::H_MAKE );
		$this->plugin->logger()->info( 'catalog', 'Người dùng #' . get_current_user_id() . ' cho AI ' . ( $trial ? 'vẽ thử' : 'dựng' ) . ' bộ ảnh #' . $product . ' theo khuôn #' . $job['like'] . ', model ' . $job['model'] . ', chất lượng ' . $job['quality'] . '.' );
		$this->back_to( 'success', $job['same'] || $job['sure'] ? 'AI đang vẽ ở nền, mỗi tấm vài phút. Có thể đóng trang.' : 'AI đang đọc ảnh chụp, khoảng 2 phút. Xong thì trang hỏi lại cấu tạo món trước khi vẽ.', self::url( $product ) );
	}

	/**
	 * @param array<string,mixed> $post Request.
	 * @return array<string,mixed> The job.
	 * @throws SyncException When it cannot be done like this.
	 */
	private function asked( int $product, bool $trial, array $post ): array {
		$shop = (int) ( $this->plugin->connected_shop()['shop_id'] ?? 0 );
		$row  = DecorRows::by_product( ( new DecorRows( $shop, $this->plugin->settings() ) )->every() )[ $product ] ?? null;
		if ( ! $row ) {
			throw new SyncException( 'Không thấy sản phẩm website này.' );
		}
		$whole   = '' === ReadySet::lacks( ReadySet::all()[ $product ] ?? [] );
		$model   = $this->plugin->ai()->image_model();
		$quality = $this->plugin->ai()->image_quality();
		if ( $trial !== $whole ) {
			throw new SyncException( $whole ? 'Sản phẩm này đã có bộ ảnh duyệt. AI không vẽ đè lên.' : 'Chỉ làm thử trên sản phẩm đã có bộ ảnh duyệt, để so được hai bộ.' );
		}
		if ( ! $trial && ! MakeStore::trusts( $model, $quality ) ) {
			throw new SyncException( 'Model ' . $model . ', chất lượng ' . AiConfig::QUALITIES[ $quality ] . ', chưa vẽ thử món đã duyệt. Làm thử trước.' );
		}
		$models = MakeStore::models();
		$like   = absint( $post['like'] ?? 0 );
		$code   = self::text( $post, 'code' );
		$stone  = self::text( $post, 'stone' );
		if ( ! isset( $models[ $like ] ) || $like === $product ) {
			throw new SyncException( 'Chọn một bộ đã duyệt để làm khuôn.' );
		}
		if ( ! isset( MakePlan::STONES[ $code ] ) && ! in_array( $code, [ MakePlan::PLAIN, MakePlan::OTHER ], true ) ) {
			throw new SyncException( 'Chọn loại đá.' );
		}
		if ( MakePlan::OTHER === $code && mb_strlen( $stone ) < 3 ) {
			throw new SyncException( 'Tả màu viên đá, ví dụ: hồng nhạt, trong suốt.' );
		}
		$same = '1' === self::text( $post, 'same' );
		if ( $same && ( MakePlan::PLAIN === $code || MakePlan::PLAIN === $models[ $like ]['code'] ) ) {
			throw new SyncException( 'Món không có đá thì không dùng được cách "chỉ khác loại đá".' );
		}
		if ( ! $trial && ! MakeStore::shared( $models, $models[ $like ]['type'], $code, (string) get_the_title( $product ) ) ) {
			throw new SyncException( 'Chưa có tấm gói quà và bảo hành mẫu cho ' . mb_strtolower( MakePlan::TYPES[ $models[ $like ]['type'] ][1] ) . ' loại đá này. Cần làm một bộ bằng tay trước.' );
		}
		$photos = array_values( array_intersect( array_map( 'absint', (array) ( $post['photos'] ?? [] ) ), $row['photos'] ) );
		foreach ( $photos as $photo ) {
			if ( PhotoRole::WORN === ( PhotoRole::saved( $photo )['role'] ?? '' ) ) {
				throw new SyncException( 'Ảnh #' . $photo . ' có người đeo, không gửi đi vẽ. Bỏ chọn ảnh đó.' );
			}
		}
		if ( ! $row['photos'] ) {
			throw new SyncException( 'Sản phẩm chưa có ảnh chụp nào.' );
		}
		if ( ! $same && ! $photos && ! PhotoReader::ready( $this->plugin->ai() ) ) {
			throw new SyncException( 'Chọn ít nhất một ảnh chụp riêng món hàng.' );
		}
		$type  = $models[ $like ]['type'];
		$saved = Build::saved( $product, $type, $code );
		$note  = mb_substr( self::text( $post, 'build' ), 0, 300 );
		$note  = '' !== $note ? $note : $saved['note'];
		return [
			'trial'   => $trial,
			'like'    => $like,
			'type'    => $type,
			'same'    => $same,
			'code'    => $code,
			'stone'   => mb_substr( $stone, 0, 150 ),
			'build'   => $note,
			'parts'   => $saved['parts'],
			'sure'    => ! Build::missing( $saved['parts'], Build::fields( $type, $code ), $note ) && ! Build::against( $saved['parts'], $note ), // Đã khai báo lần trước thì không hỏi lại.
			'photos'  => array_slice( $photos, 0, MakePlan::PHOTOS ),
			'all'     => $row['photos'],
			'model'   => $model,
			'quality' => $quality,
			'asked'   => [],
		];
	}

	/** The owner checked how the piece is built. Only now the AI draws. */
	public function build(): void {
		$this->guard( 'opl_shopee_make_build' );
		$post    = (array) wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		$product = absint( $post['product'] ?? 0 );
		$job     = MakeStore::of( $product );
		if ( ! $job ) {
			$this->back_to( 'error', 'Bộ ảnh này không còn đang dựng.', self::url() );
		}
		$models = MakeStore::models();
		$same   = '1' === self::text( $post, 'same' ) && in_array( $job['like'], MakeStore::near( $models, (string) get_the_title( $product ) )['twins'], true );
		$fields = Build::fields( $job['type'], $job['code'] );
		$parts  = Build::clean( $post['parts'] ?? null, $fields );
		$note   = mb_substr( self::text( $post, 'build' ), 0, 300 );
		$lacks  = $same ? [] : Build::missing( $parts, $fields, $note );
		if ( $lacks ) {
			$this->back_to( 'error', 'AI chưa vẽ. Còn thiếu: ' . implode( '; ', $lacks ) . '.', self::url( $product ) );
		}
		$odd = $same ? [] : Build::against( $parts, $note );
		if ( $odd ) {
			$this->back_to( 'error', 'AI chưa vẽ. Ô Ghi thêm ' . implode( '; ', $odd ) . '. Sửa một trong hai cho khớp hàng thật.', self::url( $product ) );
		}
		$model   = $this->plugin->ai()->image_model();
		$quality = $this->plugin->ai()->image_quality();
		if ( ! $job['trial'] && ! MakeStore::trusts( $model, $quality ) ) {
			$this->back_to( 'error', 'Model ' . $model . ', chất lượng ' . AiConfig::QUALITIES[ $quality ] . ', chưa vẽ thử món đã duyệt. Làm thử trước.', self::url( $product ) );
		}
		if ( ! $same ) {
			Build::save( $product, $parts, $note );
		}
		$kept = MakeStore::change(
			$product,
			$job['stamp'],
			static function ( array $now ) use ( $parts, $note, $same, $model, $quality ): array {
				return MakeStore::built( MakeStore::drawn_by( $now, $model, $quality ), $parts, $note, $same );
			}
		);
		if ( $kept ) {
			MakeStore::clear( $job );
		}
		$this->plugin->scheduler()->run_soon( Scheduler::H_MAKE );
		$this->plugin->logger()->info( 'catalog', 'Người dùng #' . get_current_user_id() . ' khai báo cấu tạo #' . $product . ': ' . ( $same ? 'cùng khuôn với #' . $job['like'] . ', chỉ khác loại đá' : implode( ', ', Build::said( $parts ) ) . ( '' !== $note ? '. ' . $note : '' ) ) . '.' );
		$this->back_to( 'success', 'Đã ghi cấu tạo. AI đang vẽ ở nền, mỗi tấm vài phút. Có thể đóng trang.', self::url( $product ) );
	}

	/** Draw one picture again with a word of the owner, or go on after a stop. */
	public function redo(): void {
		$this->guard( 'opl_shopee_make_redo' );
		$post    = (array) wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		$product = absint( $post['product'] ?? 0 );
		$slot    = absint( $post['slot'] ?? 0 );
		$word    = mb_substr( self::text( $post, 'word' ), 0, 300 );
		$job     = MakeStore::of( $product );
		if ( ! $job || ( $slot && ! in_array( $slot, MakePlan::DRAWN, true ) ) ) {
			$this->back_to( 'error', 'Bộ ảnh này không còn đang dựng.', self::url() );
		}
		$base = self::text( $post, 'base' );
		$edit = 'edit' === $base && '' !== $word && isset( $job['made'][ $slot ] );
		if ( 'edit' === $base && ! $edit ) {
			$this->back_to( 'error', 'Ghi chỗ cần sửa trên tấm này, ví dụ: bỏ chấu thứ năm ở viên bên trái.', self::url( $product ) );
		}
		$old     = $slot ? array_filter( [ $edit ? '' : ( $job['made'][ $slot ]['file'] ?? '' ), $job['best'][ $slot ]['file'] ?? '', $job['test'][ $slot ]['file'] ?? '' ] ) : [];
		$model   = $this->plugin->ai()->image_model();
		$quality = $this->plugin->ai()->image_quality();
		MakeStore::change(
			$product,
			$job['stamp'],
			static function ( array $now ) use ( $slot, $word, $model, $quality, $base, $edit ): array {
				$now = MakeStore::drawn_by( $now, $model, $quality ); // Vẽ lại thì theo cài đặt đang dùng, không theo lúc bắt đầu.
				if ( $slot ) {
					$made = $now['made'][ $slot ] ?? [];
					unset( $now['made'][ $slot ], $now['best'][ $slot ], $now['test'][ $slot ] );
					$now = MakeStore::based( $now, $slot, $base );
					if ( $edit ) { // Người xem thấy sai nên tấm mới luôn được hơn tấm này.
						$now['best'][ $slot ] = [
							'bad'  => PHP_INT_MAX,
							'fix'  => $word,
							'warn' => [],
						] + $made;
					}
					$now['asked'][ $slot ] = $edit ? '' : $word;
					$now['again'][ $slot ] = $edit ? '' : $word;
				}
				return [
					'state' => MakeStore::DRAW,
					'tries' => [],
					'busy'  => 0,
					'why'   => '',
				] + $now;
			}
		);
		array_map( [ MakeStore::class, 'remove' ], $old );
		$this->plugin->scheduler()->run_soon( Scheduler::H_MAKE );
		$this->back_to( 'success', $slot ? 'AI đang vẽ lại tấm ' . ReadySet::number( $slot ) . '.' : 'AI làm tiếp ở nền.', self::url( $product ) );
	}

	/** Give up. Nothing but the pictures that wait is thrown away. */
	public function drop(): void {
		$this->guard( 'opl_shopee_make_drop' );
		$product = absint( $_POST['product'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		MakeStore::drop( $product );
		$this->back_to( 'success', 'Đã bỏ các ảnh AI đang chờ của #' . $product . '. Sản phẩm không đổi gì.', self::url() );
	}

	/** The owner compared the trial with the approved set. */
	public function trust(): void {
		$this->guard( 'opl_shopee_make_trust' );
		$product = absint( $_POST['product'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		$job     = MakeStore::of( $product );
		if ( ! $job || ! $job['trial'] || MakeStore::LOOK !== $job['state'] ) {
			$this->back_to( 'error', 'Chưa có bộ vẽ thử đủ tấm để duyệt.', self::url( $product ) );
		}
		$mixed = MakeStore::mixed( $job );
		if ( $mixed ) {
			$this->back_to( 'error', 'Tấm ' . implode( ', ', array_map( [ ReadySet::class, 'number' ], $mixed ) ) . ' do model hoặc chất lượng khác vẽ, nên chưa nói được gì về model đang dùng. Vẽ lại các tấm đó trước.', self::url( $product ) );
		}
		MakeStore::trust( $job['model'], AiConfig::quality( $job['quality'] ?? '' ), $product );
		MakeStore::drop( $product );
		$this->plugin->logger()->warning( 'catalog', 'Người dùng #' . get_current_user_id() . ' cho phép model ' . $job['model'] . ', chất lượng ' . AiConfig::quality( $job['quality'] ?? '' ) . ', dựng bộ ảnh, sau khi xem bản vẽ thử #' . $product . '.' );
		$this->back_to( 'success', 'Model ' . $job['model'] . ' được dùng cho sản phẩm mới.', self::url() );
	}

	/* ---------- Trang gọi ---------- */

	/** A picture the page needs: what the AI drew, the approved one next to it, or a photo of the product. */
	public function file(): void {
		$this->ajax_guard( self::NONCE );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- ajax_guard() kiểm tra nonce.
		$product = absint( $_GET['product'] ?? 0 );
		$what    = sanitize_key( $_GET['what'] ?? '' );
		$number  = absint( $_GET['number'] ?? 0 );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$job = MakeStore::of( $product );
		try {
			if ( ! $job ) {
				throw new SyncException( 'Bộ ảnh này không còn đang dựng.' );
			}
			if ( 'made' === $what ) {
				$bytes = MakeStore::get( (string) ( $job['made'][ $number ]['file'] ?? '' ) );
			} elseif ( 'like' === $what ) {
				$bytes = ReadySet::picture( $job['trial'] ? $product : $job['like'], $number );
			} elseif ( 'donor' === $what ) {
				$bytes = MakeStore::shared_picture( MakeStore::shared( MakeStore::models(), $job['type'], $job['code'], (string) get_the_title( $product ) ), $number );
			} elseif ( 'detail' === $what && ! empty( $job['piece']['detail'] ) ) {
				$bytes = CutStore::sheet( $job['piece']['detail'][0], self::WORN_SIDE, $job['piece']['detail'][1] );
			} elseif ( 'photo' === $what && in_array( $number, $job['all'], true ) ) {
				$bytes = CutStore::sheet( $number, self::WORN_SIDE );
			} else {
				throw new SyncException( 'Không có ảnh này.' );
			}
		} catch ( SyncException $e ) {
			wp_send_json(
				[
					'ok'      => false,
					'message' => $e->getMessage(),
				],
				404
			);
		}
		header( 'Content-Type: ' . ( 'made' === $what ? 'image/png' : 'image/jpeg' ) );
		header( 'Content-Length: ' . strlen( $bytes ) );
		header( 'Cache-Control: private, max-age=86400' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tệp ảnh.
		exit;
	}

	/**
	 * @return array{0:int,1:array<string,mixed>} Product and its job, ready to be approved.
	 * @throws SyncException When it is not.
	 */
	private static function ripe(): array {
		$product = absint( $_POST['product'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajax_guard() kiểm tra nonce trước.
		$job     = MakeStore::of( $product );
		if ( ! $job || $job['trial'] || MakeStore::LOOK !== $job['state'] ) {
			throw new SyncException( 'Bộ ảnh này chưa đủ tấm để duyệt, hoặc vừa được vẽ lại. Tải lại trang.' );
		}
		if ( empty( $job['begun'] ) && '' === ReadySet::lacks( ReadySet::all()[ $product ] ?? [] ) ) {
			throw new SyncException( 'Sản phẩm này vừa có bộ ảnh duyệt khác. Không ghi đè.' );
		}
		return [ $product, $job ];
	}

	/** One finished picture of the approved set, put together on the page. */
	public function tile(): void {
		$this->ajax_guard( self::NONCE );
		try {
			[ $product, $job ] = self::ripe();

			$slot = absint( $_POST['slot'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajax_guard() kiểm tra nonce.
			$path = is_string( $_FILES['file']['tmp_name'] ?? null ) ? $_FILES['file']['tmp_name'] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- kiểm tra nội dung ngay dưới.
			if ( $slot < 1 || $slot > 7 || '' === $path || ! is_readable( $path ) ) {
				throw new SyncException( 'Máy chủ không nhận được tấm này. Thử lại.' );
			}
			$bytes = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			ReadySet::check( $bytes );
			PhotoStandard::check( $bytes, $slot );
			MakeStore::change(
				$product,
				$job['stamp'],
				static function ( array $now ): array {
					return [ 'begun' => true ] + $now;
				}
			);
			ReadySet::put( $product, $slot, $bytes, (string) get_the_title( $product ) );
		} catch ( SyncException $e ) {
			wp_send_json(
				[
					'ok'      => false,
					'message' => $e->getMessage(),
				]
			);
		}
		wp_send_json( [ 'ok' => true ] );
	}

	/** The pictures every set shares, then the set is complete. */
	public function done(): void {
		$this->ajax_guard( self::NONCE );
		try {
			[ $product, $job ] = self::ripe();

			$shared = MakeStore::shared( MakeStore::models(), $job['type'], $job['code'], (string) get_the_title( $product ) );
			foreach ( MakePlan::SHARED as $slot ) {
				ReadySet::put( $product, $slot, MakeStore::shared_picture( $shared, $slot ), (string) get_the_title( $product ) );
			}
			$lacks = ReadySet::lacks( ReadySet::all()[ $product ] ?? [] );
			if ( '' !== $lacks ) {
				throw new SyncException( 'Chưa xong: ' . $lacks . '. Bấm Duyệt lại.' );
			}
		} catch ( SyncException $e ) {
			wp_send_json(
				[
					'ok'      => false,
					'message' => $e->getMessage(),
				]
			);
		}
		MakeStore::drop( $product );
		$this->plugin->logger()->warning( 'catalog', 'Người dùng #' . get_current_user_id() . ' duyệt Bộ 9 Ảnh do AI dựng cho ' . DecorPlan::short_name( (string) get_the_title( $product ) ) . ' (#' . $product . '), model ' . $job['model'] . '. Chưa ghi gì lên hai sàn.' );
		wp_send_json(
			[
				'ok'  => true,
				'url' => CatalogDecor::url( [ 'part' => 'ready' ] ),
			]
		);
	}
}
