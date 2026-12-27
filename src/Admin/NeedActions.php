<?php
/**
 * Buttons of "Bổ sung ảnh": where files go by their names, taking them in one by one, the list for the photographer.
 * Nothing here changes a page customers see.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin;

use Opalina\ShopeeSync\Admin\Pages\CatalogDecor;
use Opalina\ShopeeSync\Admin\Pages\DecorNeeds;
use Opalina\ShopeeSync\Canva\PhotoJob;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\NineSet;
use Opalina\ShopeeSync\Catalog\Decor\PhotoNeeds;
use Opalina\ShopeeSync\Catalog\Decor\SetJob;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Catalog\PictureLooks;
use Opalina\ShopeeSync\Catalog\ShopeeMedia;
use Opalina\ShopeeSync\Export\Xlsx;
use Opalina\ShopeeSync\Support\Download;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class NeedActions extends FormHandler {

	/** Một lần chọn nhiều nhất chừng này tệp. */
	const AT_ONCE = 500;

	public function register(): void {
		add_action( 'wp_ajax_opl_shopee_decor_need_names', [ $this, 'names' ] );
		add_action( 'wp_ajax_opl_shopee_decor_need', [ $this, 'add' ] );
		add_action( 'admin_post_opl_shopee_decor_need_file', [ $this, 'file' ] );
		add_action( 'admin_post_opl_shopee_decor_need_drop', [ $this, 'drop' ] );
	}

	/**
	 * @throws SyncException Without a shop.
	 */
	private function decor(): DecorRows {
		$shop = $this->plugin->connected_shop();
		if ( ! $shop ) {
			throw new SyncException( 'Chưa kết nối shop.' );
		}
		return new DecorRows( (int) $shop['shop_id'], $this->plugin->settings() );
	}

	/**
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 * @return int[] Products that can get a photo.
	 */
	private static function products( array $rows ): array {
		return array_values( array_unique( array_column( array_merge( [], ...array_column( $rows, 'products' ) ), 'id' ) ) );
	}

	/**
	 * @return never
	 */
	private function refuse( SyncException $e ): void {
		wp_send_json(
			[
				'ok'      => false,
				'message' => $e->getMessage(),
			]
		);
	}

	/** Where do these files go? Only their names are sent. */
	public function names(): void {
		$this->ajax_guard( 'opl_shopee_decor_need' );
		$names = json_decode( (string) wp_unslash( $_POST['names'] ?? '' ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ajax_guard() kiểm tra nonce; PhotoNeeds::find() đọc từng tên.
		$names = array_slice( array_filter( is_array( $names ) ? array_values( $names ) : [], 'is_string' ), 0, self::AT_ONCE );
		try {
			$products = self::products( $this->decor()->every() );
		} catch ( SyncException $e ) {
			$this->refuse( $e );
		}
		$codes = PhotoNeeds::all_codes();
		$found = [];
		foreach ( $names as $name ) {
			$found[] = PhotoNeeds::find( $name, $codes, $products );
		}
		wp_send_json(
			[
				'ok'    => true,
				'files' => $found,
			]
		);
	}

	/** Take in one photo. */
	public function add(): void {
		$this->ajax_guard( 'opl_shopee_decor_need' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- ajax_guard() kiểm tra nonce; PhotoNeeds::check() kiểm tra nội dung tệp.
		$file    = is_array( $_FILES['file'] ?? null ) ? $_FILES['file'] : [];
		$product = absint( $_POST['product'] ?? 0 );
		$place   = sanitize_key( $_POST['place'] ?? '' );
		$sure    = '1' === ( $_POST['sure'] ?? '' );
		// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
		try {
			$photo = $this->take( $file, $product, $place, $sure );
		} catch ( SyncException $e ) {
			$this->refuse( $e );
		}
		$this->plugin->logger()->info( 'catalog', 'Đã nhận ảnh #' . $photo . ' (' . PhotoNeeds::PLACES[ $place ][0] . ') cho sản phẩm website #' . $product . '. Trang bán chưa đổi.' );
		wp_send_json(
			[
				'ok'    => true,
				'photo' => $photo,
			]
		);
	}

	/**
	 * @param array<string,mixed> $file One of $_FILES.
	 * @param bool                $sure The product was chosen by hand, so a photo that only looks like that of another one is taken.
	 * @return int The photo in the media library.
	 * @throws SyncException When it is not taken.
	 */
	private function take( array $file, int $product, string $place, bool $sure ): int {
		$error = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
		$path  = is_string( $file['tmp_name'] ?? null ) ? $file['tmp_name'] : '';
		if ( in_array( $error, [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) || (int) @filesize( $path ) > PhotoNeeds::MAX_UPLOAD ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- không có tệp thì coi như 0.
			throw new SyncException( 'Tệp nặng hơn mức máy chủ nhận (' . Money::bytes( (int) min( PhotoNeeds::MAX_UPLOAD, wp_max_upload_size() ) ) . ').' );
		}
		if ( UPLOAD_ERR_OK !== $error || '' === $path || ! is_readable( $path ) ) {
			throw new SyncException( 'Máy chủ không nhận được tệp. Thử lại.' );
		}
		$decor = $this->decor();
		$rows  = $decor->every();
		if ( ! in_array( $product, self::products( $rows ), true ) || ! isset( PhotoNeeds::PLACES[ $place ] ) ) {
			throw new SyncException( 'Chưa chọn sản phẩm hoặc chỗ dùng ảnh.' );
		}
		$bytes = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		PhotoNeeds::check( $decor, $rows, $product, $place, $bytes, Picture::print_of( $path ), $sure );
		$type  = (int) ( Picture::info( $bytes )[2] ?? 0 );
		$name  = PhotoNeeds::file( $product, (string) get_post_meta( $product, '_sku', true ), $place, PhotoNeeds::all_codes() );
		$name  = pathinfo( $name, PATHINFO_FILENAME ) . image_type_to_extension( $type );
		$title = get_the_title( $product ) . ' – ' . PhotoNeeds::PLACES[ $place ][0];
		$photo = ShopeeMedia::store( $path, sanitize_file_name( str_replace( '.jpeg', '.jpg', $name ) ), $product, $title, 'loại tệp không được nhận' );
		update_post_meta( $photo, '_wp_attachment_image_alt', wp_slash( $title ) );
		PhotoNeeds::add( $product, $photo, $place );
		( new PictureLooks() )->learn( [], [ $photo ], time() + 20 );
		if ( SetJob::restart() ) {
			$this->plugin->scheduler()->enqueue( Scheduler::H_SETS, 5 * MINUTE_IN_SECONDS );
		}
		if ( PhotoJob::wanted() ) {
			$this->plugin->scheduler()->enqueue( Scheduler::H_PHOTOS, 2 * MINUTE_IN_SECONDS );
		}
		return $photo;
	}

	/** Take a photo out again. The file stays in the media library. */
	public function drop(): void {
		$this->guard( 'opl_shopee_decor_need_drop' );
		$product = absint( $_POST['product'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		$photo   = absint( $_POST['photo'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() kiểm tra nonce.
		$back    = CatalogDecor::url( [ 'part' => 'need' ] );
		if ( ! PhotoNeeds::drop( $product, $photo ) ) {
			$this->back_to( 'error', 'Sản phẩm không có ảnh bổ sung này.', $back );
		}
		SetJob::restart();
		$this->back_to( 'success', 'Đã bỏ ảnh #' . $photo . ' ra khỏi bộ ảnh. Tệp vẫn còn trong Thư viện.', $back );
	}

	/** The list for whoever takes the photos. */
	public function file(): void {
		$this->guard( 'opl_shopee_decor_need_file' );
		try {
			$decor = $this->decor();
		} catch ( SyncException $e ) {
			$this->back_to( 'error', $e->getMessage(), CatalogDecor::url( [ 'part' => 'need' ] ) );
		}
		$codes  = PhotoNeeds::all_codes();
		$photos = [];
		$facts  = [];
		foreach ( DecorNeeds::rows( $decor, $decor->every() ) as $row ) {
			$one   = $row['products'][0];
			$about = [ $one['sku'], $one['name'], (string) $one['id'], $row['item']['id'] ? (string) $row['item']['id'] : '' ];
			foreach ( $row['need']['places'] as $place ) {
				$photos[] = array_merge( [ PhotoNeeds::file( $one['id'], $one['sku'], $place, $codes ) ], $about, [ PhotoNeeds::PLACES[ $place ][0], PhotoNeeds::PLACES[ $place ][1], in_array( $place, PhotoNeeds::EXTRA, true ) ? 'Có thì tốt' : 'Nên có', $row['need']['have'] . '/' . NineSet::WHOLE ] );
			}
			foreach ( $row['need']['facts'] as $line ) {
				$facts[] = array_merge( $about, [ $line ] );
			}
		}
		$who  = [
			[
				'title' => 'SKU',
				'width' => 22,
			],
			[
				'title' => 'Sản phẩm',
				'width' => 52,
			],
			[
				'title' => 'ID website',
				'width' => 12,
			],
			[
				'title' => 'ID Shopee',
				'width' => 16,
			],
		];
		$xlsx = new Xlsx( 'Ảnh sản phẩm cần bổ sung' );
		$xlsx->add_sheet(
			'Ảnh cần chụp',
			array_merge(
				[
					[
						'title' => 'Tên tệp',
						'width' => 38,
					],
				],
				$who,
				[
					[
						'title' => 'Chỗ trong bộ ảnh',
						'width' => 24,
					],
					[
						'title' => 'Chụp thế nào',
						'width' => 62,
					],
					[
						'title' => 'Mức cần',
						'width' => 12,
					],
					[
						'title' => 'Đang có',
						'width' => 10,
					],
				]
			),
			$photos,
			[
				[ 'Cách dùng', 'Chụp xong thì đặt tên tệp đúng như cột đầu, rồi tải lên một lượt ở Shopee Sync → Ghép 2 sàn → Trang trí → Bổ sung ảnh.' ],
				[ 'Cỡ ảnh', 'Cạnh ngắn từ ' . PhotoNeeds::LEAST . ' px, JPG hoặc PNG, ảnh vuông thì tốt nhất.' ],
				[ 'Xuất lúc', time(), 'stamp' ],
			]
		);
		$xlsx->add_sheet(
			'Dữ liệu còn thiếu',
			array_merge(
				$who,
				[
					[
						'title' => 'Cần bổ sung trên website',
						'width' => 80,
					],
				]
			),
			$facts
		);
		Download::send( $xlsx->build(), 'opalina-anh-can-chup-' . wp_date( 'Ymd' ) . '.xlsx', Xlsx::MIME, 'attachment' );
	}
}
