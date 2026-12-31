<?php
/**
 * Writes the pictures, texts and video the owner approved, to Shopee and to the website, one part after the other.
 *
 * Every part first checks that nobody changed it since the owner saw it, and what was there is kept, so it can be put
 * back. A part that is refused does not stop the others. Prices, stock, SKUs and variations are never touched.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Catalog\Decor\DecorStore;
use Opalina\ShopeeSync\Catalog\Decor\OptionPhotos;
use Opalina\ShopeeSync\Mapper\Field;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;
use Opalina\ShopeeSync\Sync\ProductSync;

defined( 'ABSPATH' ) || exit;

final class SyncWriter {

	/** Lỗi của Shopee nói theo việc phải làm. */
	const REFUSALS = [
		'/in_promotion|promotion_\w*lock|item_lock/i' => 'sản phẩm đang chạy khuyến mãi nên Shopee khóa phần này. Chờ hết chương trình hoặc gỡ sản phẩm khỏi chương trình rồi bấm Thử lại',
		'/item_uneditable/i'                          => 'Shopee đang không cho sửa sản phẩm này (đang bị khóa hoặc chờ duyệt)',
		'/image_unavailable/i'                        => 'Shopee báo một ảnh không dùng được nữa. Bấm So lại từ đầu',
		'/(image|picture|description|desc)\w*[ _](num|count|length|len|limit|exceed|over|too)|too many (image|picture)|exceed\w* .*(image|description)/i' => 'Shopee báo quá nhiều ảnh hoặc mô tả quá dài. Hạ mức tối đa ở Shopee Sync → Cài đặt → tab Đồng bộ và giới hạn, rồi soạn lại',
	];

	/** Shopee có lúc trả bộ ảnh cũ ngay sau khi nhận bộ mới: chờ chừng này giây rồi đọc lại, tối đa ngần này lần. */
	const LOOK_AGAIN = 60;
	const LOOKS      = 3;

	/** @var Context */
	private $ctx;

	/** @var DraftRepository */
	private $drafts;

	/** @var string Shape of the pictures the listing shows now, one of Picture::RATIOS. */
	private $shape = Picture::SQUARE;

	/** @var callable fn( int attachment_id, string ratio ): array{0:string,1:string,2:string}. */
	private $picture;

	/** @var WooCatalog */
	private $woo;

	/** @var array<string,mixed> */
	private $draft = [];

	/** @var array<string,mixed> */
	private $data = [];

	/** @var array<string,mixed> */
	private $progress = [];

	/**
	 * @param callable|null $picture Replaces the media library in tests.
	 */
	public function __construct( Context $ctx, DraftRepository $drafts, ?callable $picture = null ) {
		$this->ctx     = $ctx;
		$this->drafts  = $drafts;
		$this->picture = $picture ?? [ Picture::class, 'for_shopee' ];
		$this->woo     = new WooCatalog();
	}

	/**
	 * @param array<string,mixed> $draft DraftRepository row; data: want (ContentSync::wants()), now (prints the owner saw).
	 * @return int|null null when everything is done, 0 = go on in the next run, else seconds to wait.
	 * @throws SyncException When a part could not be written.
	 */
	public function run( array $draft, int $deadline ): ?int {
		$this->draft    = $draft;
		$this->data     = $draft['data'];
		$this->progress = ( $this->data['progress'] ?? [] ) + [
			'kept'   => false,
			'done'   => [],
			'failed' => [],
			'sent'   => [],
			'files'  => [],
			'video'  => [],
		];

		[ $base, $shopee, $woo ] = $this->live();
		$this->shape             = $shopee['ratio'];
		if ( ! $this->progress['kept'] ) {
			$this->keep( $base, $shopee, $woo );
		}
		$now  = ContentSync::prints( $shopee, $woo );
		$undo = ! empty( $this->data['undo'] ); // Khôi phục thì ghi thẳng: người quản trị đã được báo là mất phần sửa sau đó.
		foreach ( $this->data['want'] as $part => $value ) {
			if ( isset( $this->progress['done'][ $part ] ) || isset( $this->progress['failed'][ $part ] ) ) {
				continue;
			}
			if ( $this->is_decor() && isset( $this->progress['failed'][ str_replace( '_text', '_images', (string) $part ) ] ) ) {
				$this->progress['failed'][ $part ] = 'chờ ảnh đổi được, vì câu mới nói về ảnh mới';
				$this->save();
				continue;
			}
			try {
				$changed = ! $undo && $now[ $part ] !== ( $this->data['now'][ $part ] ?? '' );
				if ( $changed && ! isset( $this->progress['sent'][ $part ] ) ) {
					throw new SyncException( 'đã bị sửa sau khi soạn, nên không ghi đè. ' . ( $this->is_decor() ? 'Xem lại ở tab Trang trí rồi đổi lại' : 'Bấm So lại từ đầu' ) );
				}
				// Đã gửi ở lượt trước và nội dung đã khác lúc soạn: lệnh đó đã tới nơi, chỉ mất câu trả lời.
				$wait = $changed ? null : $this->write( (string) $part, $value, $woo, $deadline );
			} catch ( SyncException $e ) {
				if ( $e instanceof ApiException && $e->is_token_error() ) {
					throw $e;
				}
				if ( $e->is_retryable() && (int) ( $this->data['tries'] ?? 0 ) < CatalogJob::MAX_TRIES ) {
					throw new SyncException( ContentSync::PARTS[ $part ] . ': ' . $e->getMessage(), true, $e );
				}
				$this->progress['failed'][ $part ] = self::reason( $e );
				$this->save();
				continue;
			} catch ( \WC_Data_Exception $e ) {
				$this->progress['failed'][ $part ] = 'WooCommerce từ chối: ' . $e->getMessage();
				$this->save();
				continue;
			}
			if ( null !== $wait ) {
				return $wait;
			}
			$this->progress['done'][ $part ]    = time();
			$this->data['history'][0]['done'][] = (string) $part;
			$this->save();
			if ( time() >= $deadline ) {
				return 0;
			}
		}
		return $this->finish();
	}

	/** Only the website is changed: nothing is asked from Shopee. */
	private function web_only(): bool {
		return DraftRepository::web_only( $this->draft );
	}

	private function is_decor(): bool {
		return DraftRepository::DECOR === $this->draft['direction'];
	}

	private function save(): void {
		$this->data['progress'] = $this->progress;
		$this->drafts->save( (int) $this->draft['id'], [], $this->data );
	}

	/** The next command changes something: from now on another content on that side is ours. */
	private function sending( string $part ): void {
		$this->progress['sent'][ $part ] = time();
		$this->save();
	}

	private static function reason( SyncException $e ): string {
		$said = ( $e instanceof ApiException ? $e->error_code() . ' ' : '' ) . $e->getMessage();
		foreach ( self::REFUSALS as $pattern => $text ) {
			if ( preg_match( $pattern, $said ) ) {
				return $text;
			}
		}
		return rtrim( $e->getMessage(), '. ' );
	}

	/**
	 * @return array{0:array<string,mixed>,1:array<string,mixed>,2:array<string,mixed>} Base info, ContentSync::shopee(), WooCatalog::content().
	 * @throws SyncException When a side is gone.
	 */
	private function live(): array {
		$web  = $this->web_only();
		$base = $web ? [] : ( $this->ctx->api->item_base_info( [ (int) $this->draft['source_id'] ] )[0] ?? null );
		$woo  = $this->woo->content( (int) $this->draft['target_id'] );
		if ( ( ! $web && ! $base ) || ! $woo ) {
			throw new SyncException( ! $web && ! $base ? 'Shopee không trả sản phẩm này (có thể đã xóa).' : 'Sản phẩm Woo #' . $this->draft['target_id'] . ' không còn.' );
		}
		return [ $base, ContentSync::shopee( $base ), $woo ];
	}

	/**
	 * Remember what is there now, for "Khôi phục".
	 *
	 * @param array<string,mixed> $base   Base info.
	 * @param array<string,mixed> $shopee Shopee side.
	 * @param array<string,mixed> $woo    Website side.
	 */
	private function keep( array $base, array $shopee, array $woo ): void {
		$fields = Field::dig( $base, [ 'description_info', 'extended_description', 'field_list' ] );
		$shown  = get_post_meta( $woo['id'], ShopeeVideo::WOODMART_META, true );
		$old    = [
			'shopee_images' => array_map(
				static function ( array $image ): array {
					return [
						'image' => $image['image'],
						'url'   => $image['url'], // Chỉ để cho xem trước ảnh nào sẽ trở lại.
					];
				},
				$shopee['images']
			),
			'shopee_text'   => [
				'text'   => $shopee['text'],
				'fields' => $shopee['extended'] && is_array( $fields ) ? $fields : [],
			],
			'shopee_name'   => $shopee['name'],
			'woo_images'    => array_map(
				static function ( int $id ): array {
					return [ 'id' => $id ];
				},
				$woo['images']
			),
			'woo_text'      => $woo['description'],
			'woo_name'      => $woo['name'],
			'woo_video'     => [ 'shown' => is_array( $shown ) ? $shown : [] ],
		];
		if ( ! $shopee['video'] ) {
			$old['shopee_video'] = 0; // Video cũ của Shopee không lấy lại được mã để gắn lại, chỉ gỡ được video mới.
		}
		if ( $this->is_decor() ) {
			// Bộ ảnh trước khi trang trí: giữ nguyên qua mọi lần đổi mẫu, để lúc nào cũng quay về được.
			[ $there, $here ] = DecorStore::made( array_column( $shopee['images'], 'image' ), $woo['images'] );
			foreach ( [
				'shopee_images' => $there,
				'woo_images'    => $here,
			] as $part => $made ) {
				if ( isset( $this->data['want'][ $part ] ) && ( ! $made || empty( $this->data['before'][ $part ] ) ) ) {
					$this->data['before'][ $part ] = $old[ $part ];
					if ( 'shopee_images' === $part ) {
						$this->data['before']['ratio'] = $shopee['ratio'];
					}
				}
			}
		}
		$last = ContentSync::last_write( $this->data );
		$undo = ! empty( $this->data['undo'] );
		// Lần trước chưa ghi được gì thì không có gì để khôi phục, đừng giữ chỗ.
		$history = array_values(
			array_filter(
				(array) ( $this->data['history'] ?? [] ),
				static function ( array $entry ): bool {
					return ! empty( $entry['done'] );
				}
			)
		);
		array_unshift(
			$history,
			[
				'at'     => time(),
				'user'   => (int) ( $this->data['by'] ?? $this->draft['user_id'] ),
				'undo'   => $undo,
				'undone' => $undo && empty( $last['undone'] ),
				'synced' => $undo ? (int) ( $last['synced'] ?? 0 ) : time(),
				'done'   => [],
				'ratio'  => $shopee['ratio'],
				'want'   => array_intersect_key( $old, $this->data['want'] ),
			]
		);
		$this->data['history']  = array_slice( $history, 0, ContentSync::HISTORY );
		$this->progress['kept'] = true;
		$this->save();
	}

	/**
	 * @param mixed               $value Of ContentSync::wants(), or of an earlier version.
	 * @param array<string,mixed> $woo   Website side.
	 * @return int|null null when it is written, else seconds to wait.
	 * @throws SyncException When it is refused.
	 */
	private function write( string $part, $value, array $woo, int $deadline ): ?int {
		$item_id = (int) $this->draft['source_id'];
		$api     = $this->ctx->api;
		switch ( $part ) {
			case 'shopee_images':
				return $this->shopee_images( $value, $deadline );
			case 'shopee_text':
				$fields = (array) ( $value['fields'] ?? [] );
				$most   = ShopLimits::declared( new Settings() )['description'];
				if ( empty( $this->data['undo'] ) && ! $this->is_decor() && mb_strlen( $value['text'] ) > $most ) { // Lần đổi ảnh chỉ thay một câu, không làm bài đang đăng dài quá mức.
					throw new SyncException( 'dài ' . mb_strlen( $value['text'] ) . ' ký tự, mức tối đa đang khai báo là ' . $most . '. Bấm So lại từ đầu để rút gọn' );
				}
				if ( ! $fields && null !== ( $value['kept'] ?? null ) ) {
					$fields[] = [
						'field_type' => 'text',
						'text'       => $value['text'],
					];
					foreach ( $value['kept'] as $image ) {
						$fields[] = [
							'field_type' => 'image',
							'image_info' => [ 'image_id' => $image ],
						];
					}
				}
				$this->sending( $part );
				$api->set_description( $item_id, $value['text'], $fields );
				return null;
			case 'shopee_name':
				$this->sending( $part );
				$api->set_name( $item_id, $value );
				return null;
			case 'shopee_video':
				return $this->shopee_video( (int) $value, $deadline );
			case 'woo_images':
				return $this->woo_images( $value, $woo, $deadline );
			case 'woo_video':
				$this->woo_video( $value, $woo );
				return null;
			case 'woo_text':
			case 'woo_name':
				$product = $this->product( $woo['id'] );
				if ( 'woo_text' === $part ) {
					$product->set_description( empty( $this->data['undo'] ) && ! $this->is_decor() ? wp_kses_post( $value ) : $value ); // Lần đổi ảnh chỉ thay một câu có sẵn trong plugin, phần còn lại giữ nguyên từng chữ.
				} else {
					$product->set_name( $value );
				}
				$this->sending( $part );
				self::save_post( $product );
				return null;
		}
		throw new SyncException( 'việc không hợp lệ' );
	}

	/**
	 * Nobody is signed in while a background job runs, so WordPress would filter the whole post and drop what the owner
	 * may use in it, such as embedded players. What is new here has been cleaned already.
	 */
	public static function save_post( \WC_Product $product ): void {
		$product->set_date_modified( time() ); // Có ngày sửa mới thì WordPress mới báo cho plugin bộ nhớ đệm làm mới trang này.
		$filtered = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $filtered ) {
			kses_remove_filters();
		}
		try {
			$product->save();
		} finally {
			if ( $filtered ) {
				kses_init_filters();
			}
		}
	}

	/**
	 * @throws SyncException When it is gone.
	 */
	private function product( int $id ): \WC_Product {
		$product = wc_get_product( $id );
		if ( ! $product instanceof \WC_Product ) {
			throw new SyncException( 'sản phẩm Woo #' . $id . ' không còn' );
		}
		return $product;
	}

	/**
	 * @param array<int,array<string,mixed>> $list Pictures in order: image (id on Shopee) or id (file to send).
	 */
	private function shopee_images( array $list, int $deadline ): ?int {
		$ratio = (string) ( $this->data['ratio'] ?? Picture::SQUARE );
		$ids   = [];
		$list  = $this->fitting( $list );
		foreach ( $list as $entry ) {
			$file = (int) ( $entry['id'] ?? 0 );
			if ( isset( $entry['deco'] ) ) {
				$at = 'd:' . $entry['deco']['key'];
				if ( ! isset( $this->progress['files'][ $at ] ) ) {
					$this->progress['files'][ $at ] = $this->ctx->api->upload_image( DecorStore::picture( $entry['deco'] ), 'image/jpeg', 'opalina-' . $entry['deco']['style'] . '-' . $entry['deco']['kind'] . '.jpg', $ratio );
					$this->save();
					DecorStore::add( $entry['deco'], $this->progress['files'][ $at ] );
					if ( time() >= $deadline ) {
						return 0;
					}
				}
				$ids[] = (string) $this->progress['files'][ $at ];
				continue;
			}
			if ( $file && ! isset( $this->progress['files'][ $file ] ) ) {
				[ $bytes, $mime, $name ]          = call_user_func( $this->picture, $file, $ratio );
				$this->progress['files'][ $file ] = $this->ctx->api->upload_image( $bytes, $mime, $name, $ratio );
				$this->save();
				ShopeeMedia::remember( $file, $this->progress['files'][ $file ] );
				if ( time() >= $deadline ) {
					return 0;
				}
			}
			$ids[] = (string) ( $file ? $this->progress['files'][ $file ] : $entry['image'] );
		}
		$ids                      = array_values( array_unique( $ids ) );
		$this->progress['images'] = $ids;
		$this->sending( 'shopee_images' );
		$this->ctx->api->set_pictures( (int) $this->draft['source_id'], $ids, $ratio, $ratio !== $this->shape );
		return null;
	}

	/**
	 * Never more pictures than declared, whatever was planned: the limit may have been lowered since.
	 *
	 * @param array<int,array<string,mixed>> $list Pictures in order.
	 * @return array<int,array<string,mixed>> The first ones; of decorated ones also the last, the photo without a frame.
	 */
	private function fitting( array $list ): array {
		$max = ShopLimits::declared( new Settings() )['images'];
		if ( ! empty( $this->data['undo'] ) || ! empty( $this->data['back'] ) || count( $list ) <= $max ) {
			return $list; // Khôi phục là trả lại đúng bộ ảnh Shopee đã nhận trước đó.
		}
		return $this->is_decor() && $max > 1 ? array_merge( array_slice( $list, 0, $max - 1 ), [ end( $list ) ] ) : array_slice( $list, 0, $max );
	}

	/** @param int $attachment_id 0 = take the video away. */
	private function shopee_video( int $attachment_id, int $deadline ): ?int {
		$id = '';
		if ( $attachment_id ) {
			$wait = ShopeeVideo::send(
				$this->ctx,
				$attachment_id,
				$this->progress['video'],
				function (): void {
					$this->save();
				},
				$deadline
			);
			if ( null !== $wait ) {
				return $wait;
			}
			$id = (string) $this->progress['video']['id'];
		}
		$this->sending( 'shopee_video' );
		$this->ctx->api->set_video( (int) $this->draft['source_id'], $id );
		return null;
	}

	/**
	 * @param array<int,array<string,mixed>> $list Pictures in order: id (file) or url (to download).
	 * @param array<string,mixed>            $woo  Website side.
	 */
	private function woo_images( array $list, array $woo, int $deadline ): ?int {
		$ids  = [];
		$name = '' !== $woo['sku'] ? $woo['sku'] : 'opalina-' . $woo['id'];
		foreach ( $list as $i => $entry ) {
			$url = (string) ( $entry['url'] ?? '' );
			if ( isset( $entry['deco'] ) ) {
				$url = 'w:' . $entry['deco']['key'];
				if ( ! isset( $this->progress['files'][ $url ] ) ) {
					$this->progress['files'][ $url ] = DecorStore::file( $entry['deco'], $woo['id'], sanitize_file_name( $name . '-' . $entry['deco']['style'] . '-' . ( $i + 1 ) ), WooWriter::alt( $woo['name'], $i + 1 ) );
					$this->save();
					if ( time() >= $deadline ) {
						return 0;
					}
				}
			}
			if ( '' !== $url && ! isset( $this->progress['files'][ $url ] ) ) {
				$this->progress['files'][ $url ] = ShopeeMedia::picture( $url, $woo['id'], sanitize_file_name( $name . '-' . ( $i + 1 ) ), WooWriter::alt( $woo['name'], $i + 1 ) );
				$this->save();
				if ( time() >= $deadline ) {
					return 0;
				}
			}
			$ids[] = (int) ( '' !== $url ? $this->progress['files'][ $url ] : $entry['id'] );
		}
		$ids     = array_values( array_unique( array_filter( $ids ) ) );
		$all     = $ids;
		$product = $this->product( $woo['id'] );
		$product->set_image_id( (int) array_shift( $ids ) );
		$product->set_gallery_image_ids( $ids );
		$this->sending( 'woo_images' );
		self::save_post( $product );
		if ( $this->is_decor() && $all ) {
			self::variations( $product, $all );
		}
		if ( ! ShopeeVideo::follow( $woo['id'], $woo['images'], $all ) ) {
			$this->progress['notes'][] = 'Ảnh đang gắn video trên website đã bị bỏ khỏi bộ ảnh và không còn ảnh nào để gắn lại video đó.';
		}
		return null;
	}

	/**
	 * Every variation shows the same picture, and it is none of the new ones: a customer who chooses one would see the old
	 * picture again. Variations with pictures of their own, or a
	 * picture the owner approved for them, are left alone.
	 *
	 * @param int[] $images What the product shows now, the cover first.
	 */
	private static function variations( \WC_Product $product, array $images ): void {
		$all  = $product->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $product->get_children() ) ) : [];
		$seen = [];
		foreach ( $all as $variation ) {
			$seen[] = (int) $variation->get_image_id( 'edit' );
		}
		$seen = array_values( array_unique( $seen ) );
		if ( 1 !== count( $seen ) || ! $seen[0] || in_array( $seen[0], $images, true ) || OptionPhotos::shown( $seen[0] ) ) {
			return;
		}
		foreach ( $all as $variation ) {
			$variation->set_image_id( $images[0] );
			$variation->save();
		}
	}

	/**
	 * @param string|array<string,mixed> $value Address of the video on Shopee, or what the gallery showed before.
	 * @param array<string,mixed>        $woo   Website side.
	 */
	private function woo_video( $value, array $woo ): void {
		$this->sending( 'woo_video' );
		if ( is_array( $value ) ) {
			update_post_meta( $woo['id'], ShopeeVideo::WOODMART_META, $value['shown'] );
			self::save_post( $this->product( $woo['id'] ) );
			return;
		}
		$file = ShopeeMedia::video( $value, $woo['id'], sanitize_file_name( ( '' !== $woo['sku'] ? $woo['sku'] : 'opalina-' . $woo['id'] ) . '-video' ), $woo['name'] );
		if ( ! ShopeeVideo::show( $woo['id'], $file ) ) {
			$this->progress['notes'][] = 'Video đã có trong thư viện (#' . $file . ') nhưng chưa gắn được vào bộ ảnh của sản phẩm: ' . ( ShopeeVideo::theme_shows_videos() ? 'cần ít nhất một ảnh phụ chưa có video.' : 'giao diện website không phải WoodMart.' );
		}
		self::save_post( $this->product( $woo['id'] ) );
	}

	/**
	 * Read both sides back and say what is done.
	 *
	 * @return int|null null when it is done, else seconds to wait because Shopee still shows the pictures from before.
	 * @throws SyncException When a part failed; the draft then waits for "Thử lại", which only does what is left.
	 */
	private function finish(): ?int {
		$item_id = (int) $this->draft['source_id'];
		$web     = $this->web_only();

		[ $base, $shopee, $woo ] = $this->live();
		if ( ! $web ) {
			( new ProductSync( $this->ctx ) )->store( [ $base ] ); // Cất đúng bản vừa đọc: đọc thêm lần nữa có thể gặp lại bộ ảnh cũ.
		}
		wc_delete_product_transients( $woo['id'] );

		$want   = $this->data['want'];
		$done   = array_intersect_key( $want, $this->progress['done'] );
		$issues = [];
		if ( isset( $done['shopee_images'] ) ) {
			$there = array_column( $shopee['images'], 'image' );
			$sent  = $this->fitting( $done['shopee_images'] );
			$count = count( $this->progress['images'] ?? $sent ); // Hai chỗ dùng chung một ảnh thì chỉ gửi một lần.
			$old   = array_column( $this->data['history'][0]['want']['shopee_images'] ?? [], 'image' );
			$stale = $there === $old && $there !== ( $this->progress['images'] ?? $there );
			if ( $stale && ( $this->progress['looks'] ?? 0 ) < self::LOOKS ) {
				$this->progress['looks'] = ( $this->progress['looks'] ?? 0 ) + 1;
				$this->save();
				return self::LOOK_AGAIN;
			}
			if ( $stale ) {
				$issues[] = Matcher::issue( Matcher::WARN, 'Đã gửi ảnh mới nhưng Shopee vẫn trả bộ ảnh cũ sau vài phút. Mở bài trên Shopee xem lại; nếu chưa đổi thì đổi ảnh lại lần nữa.' );
			} elseif ( count( $there ) !== $count ) {
				$issues[] = Matcher::issue( Matcher::WARN, 'Đã gửi ' . $count . ' ảnh nhưng Shopee đang trả ' . count( $there ) . ' ảnh. Có thể Shopee còn đang xử lý, hãy xem lại sau vài phút.' );
			} elseif ( count( $sent ) === $count ) {
				foreach ( $sent as $i => $entry ) {
					if ( isset( $entry['deco'] ) ) {
						DecorStore::add( $entry['deco'], (string) $there[ $i ] );
					} elseif ( ! empty( $entry['id'] ) ) {
						ShopeeMedia::remember( (int) $entry['id'], $there[ $i ] ); // Shopee có thể đặt mã khác sau khi xử lý ảnh.
					}
				}
			}
		}
		if ( isset( $done['shopee_text'] ) && Text::alike( $done['shopee_text']['text'], $shopee['text'] ) < 0.95 ) {
			$issues[] = Matcher::issue( Matcher::WARN, 'Mô tả đang hiện trên Shopee chưa giống bài vừa gửi. Có thể Shopee còn đang duyệt.' );
		}
		if ( isset( $done['shopee_name'] ) && $done['shopee_name'] !== $shopee['name'] ) {
			$issues[] = Matcher::issue( Matcher::WARN, 'Tên đang hiện trên Shopee chưa đổi. Có thể Shopee còn đang duyệt.' );
		}
		foreach ( (array) ( $this->progress['notes'] ?? [] ) as $note ) {
			$issues[] = Matcher::issue( Matcher::WARN, $note );
		}
		$now = ContentSync::prints( $shopee, $woo );
		$this->remember( $now, array_keys( $done ) );
		$labels = static function ( array $parts ): string {
			return implode( ', ', array_intersect_key( ContentSync::PARTS, array_flip( $parts ) ) );
		};
		$failed = $this->progress['failed'];
		if ( $done ) {
			$did = empty( $this->data['undo'] ) ? ( $this->is_decor() ? 'Đã đổi ảnh trang trí' : 'Đã đồng bộ' ) : ( ContentSync::undone( $this->data ) ? 'Đã khôi phục' : 'Đã hoàn tác lần khôi phục' );
			$this->ctx->log->info( 'catalog', $did . ( $web ? '' : ' Shopee ' . $item_id . ' ⇄' ) . ' Woo #' . $woo['id'] . ': ' . $labels( array_keys( $done ) ) . '.' );
		}
		if ( $failed ) {
			$this->progress['failed'] = []; // "Thử lại" làm tiếp đúng những phần này.
			$this->save();
			$text = $done ? 'Xong: ' . $labels( array_keys( $done ) ) . '. ' : '';
			foreach ( $failed as $part => $why ) {
				$text .= 'Chưa xong – ' . ContentSync::PARTS[ $part ] . ': ' . $why . '. ';
			}
			throw new SyncException( trim( $text ) );
		}
		$this->data['now']  = $now;
		$this->data['done'] = array_keys( $done );
		unset( $this->data['progress'], $this->data['want'], $this->data['tries'] );
		$this->drafts->save(
			(int) $this->draft['id'],
			[
				'state' => DraftRepository::DONE,
				'task'  => '',
				'error' => '',
			],
			$this->data,
			$issues
		);
		return null;
	}

	/**
	 * What the owner just approved counts as the same from now on, until one side is changed. Undoing a restore brings
	 * back what was approved.
	 *
	 * @param array<string,string> $now   Prints after writing.
	 * @param string[]             $parts Parts that were written.
	 */
	private function remember( array $now, array $parts ): void {
		if ( $this->web_only() ) {
			return; // Không có bên Shopee nào để thống nhất.
		}
		$product_id = (int) $this->draft['target_id'];
		$item_id    = (int) $this->draft['source_id'];
		if ( ContentSync::undone( $this->data ) || ! empty( $this->data['back'] ) ) {
			ContentCompare::agree( $product_id, $item_id, [] );
			return;
		}
		$same = [];
		$old  = ContentCompare::agreed( $product_id, $item_id );
		foreach ( [ 'images', 'text', 'video' ] as $kind ) {
			$held = ( $old[ 'shopee_' . $kind ] ?? '' ) === ( $this->data['now'][ 'shopee_' . $kind ] ?? '-' ) && ( $old[ 'woo_' . $kind ] ?? '' ) === ( $this->data['now'][ 'woo_' . $kind ] ?? '-' );
			if ( 'text' === $kind && $this->is_decor() && ! $held ) {
				continue; // Đổi ảnh chỉ thay một câu: hai bài vốn khác nhau thì vẫn còn khác.
			}
			if ( array_intersect( [ 'shopee_' . $kind, 'woo_' . $kind ], $parts ) ) {
				$same[ 'shopee_' . $kind ] = $now[ 'shopee_' . $kind ];
				$same[ 'woo_' . $kind ]    = $now[ 'woo_' . $kind ];
			}
		}
		if ( $same ) {
			ContentCompare::agree( $product_id, $item_id, $same );
		}
	}
}
