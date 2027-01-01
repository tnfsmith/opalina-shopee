<?php
/**
 * Prepares and checks drafts: reads both platforms, lets the standards and the AI fill them in, and says what is wrong.
 * Nothing here creates or changes a product.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Ai\AiWriter;
use Opalina\ShopeeSync\Api\ApiException;
use Opalina\ShopeeSync\Catalog\Decor\DecorConfig;
use Opalina\ShopeeSync\Catalog\Decor\DecorStore;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Stock\WooStock;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;

defined( 'ABSPATH' ) || exit;

final class Drafter {

	/** Xem ảnh của một sản phẩm trong chừng này giây; ảnh nào chưa kịp thì hiện là chưa so. */
	const LOOK_FOR = 90;

	/** Số video gần nhất trong thư viện được đưa ra để chọn. */
	const MAX_VIDEOS = 15;

	/** @var Context */
	private $ctx;

	/** @var Settings */
	private $settings;

	/** @var ShopeeCatalog */
	private $shopee;

	/** @var WooCatalog */
	private $woo;

	public function __construct( Context $ctx, Settings $settings ) {
		$this->ctx      = $ctx;
		$this->settings = $settings;
		$this->shopee   = new ShopeeCatalog();
		$this->woo      = new WooCatalog();
	}

	/**
	 * First version of a draft, from the live data of the source.
	 *
	 * @param array<string,mixed> $draft DraftRepository row; its data holds the choices made when it was queued
	 *                                   (ai, mode, product_id, models, template, category_id).
	 * @return array<string,mixed> Draft data.
	 * @throws SyncException When the source cannot be read.
	 */
	public function prepare( array $draft ): array {
		if ( DraftRepository::SYNC === $draft['direction'] ) {
			return $this->prepare_sync( $draft );
		}
		return DraftRepository::TO_WOO === $draft['direction'] ? $this->prepare_woo( $draft ) : $this->prepare_shopee( $draft );
	}

	/**
	 * @param array<string,mixed> $draft Draft.
	 * @return array<string,mixed>
	 * @throws SyncException When the item is gone or does not fit the Woo product.
	 */
	private function prepare_woo( array $draft ): array {
		$asked   = $draft['data'];
		$item_id = (int) $draft['source_id'];
		$base    = $this->ctx->api->item_base_info( [ $item_id ] )[0] ?? null;
		if ( ! $base ) {
			throw new SyncException( 'Shopee không trả sản phẩm ' . $item_id . ' (có thể đã xóa).' );
		}
		$models = ! empty( $base['has_model'] ) ? $this->ctx->api->model_list( $item_id ) : null;
		$data   = WooDraft::build( $base, $models, $this->woo_standard( $base, (int) ( $asked['template'] ?? 0 ) ) );
		$rule   = PriceRule::load( $this->settings );
		if ( WooDraft::ADD_VARIATIONS !== ( $asked['mode'] ?? '' ) ) {
			return WooDraft::price( $data, $rule, $data['categories'] );
		}
		$data['mode']       = WooDraft::ADD_VARIATIONS;
		$data['product_id'] = (int) ( $asked['product_id'] ?? 0 );
		$sold               = $this->woo->products()[ $data['product_id'] ] ?? null;
		$data               = WooDraft::price( $data, $rule, $sold['categories'] ?? [], self::own_prices( $sold['units'] ?? [] ) );
		$wanted             = array_map( 'intval', (array) ( $asked['models'] ?? [] ) );
		$data['units']      = array_values(
			array_filter(
				$data['units'],
				static function ( array $unit ) use ( $wanted ): bool {
					return in_array( $unit['id'], $wanted, true );
				}
			)
		);
		$product            = wc_get_product( $data['product_id'] );
		if ( ! $product instanceof \WC_Product || ! $data['units'] ) {
			throw new SyncException( 'Không còn phân loại nào cần thêm. Hãy đồng bộ lại sản phẩm rồi xem lại bảng so sánh.' );
		}
		$problem = WooWriter::cannot_extend( $product, $data );
		if ( '' !== $problem ) {
			throw new SyncException( $problem );
		}
		$data['name'] = $product->get_name();
		$data['sku']  = $product->get_sku();
		return $data;
	}

	/**
	 * @param array<int,array<string,mixed>> $units Units of a WooCatalog::products() row.
	 * @return array<string,array{regular:int,sale:?int}> SKU key => prices in whole units.
	 */
	private static function own_prices( array $units ): array {
		$out = [];
		foreach ( $units as $unit ) {
			if ( '' !== $unit['sku'] && $unit['price'] ) {
				$out[ WooStock::key( $unit['sku'] ) ] = [
					'regular' => intdiv( $unit['regular'], 100 ),
					'sale'    => $unit['price'] < $unit['regular'] ? intdiv( $unit['price'], 100 ) : null,
				];
			}
		}
		return $out;
	}

	/**
	 * Both sides of a product that is on both platforms, read now.
	 *
	 * @param array<string,mixed> $draft Draft; data: products (ids of the linked Woo products), history.
	 * @return array<string,mixed> ContentSync::plan().
	 * @throws SyncException When a side is gone.
	 */
	private function prepare_sync( array $draft ): array {
		if ( ! Picture::available() ) {
			throw new SyncException( 'Máy chủ chưa bật phần mở rộng GD của PHP nên không so và không chỉnh được ảnh. Nhờ nơi cho thuê máy chủ bật GD rồi bấm Thử lại.' );
		}
		$item_id  = (int) $draft['source_id'];
		$main     = (int) $draft['target_id'];
		$base     = $this->ctx->api->item_base_info( [ $item_id ] )[0] ?? null;
		$ids      = array_unique( array_merge( [ $main ], array_map( 'intval', (array) ( $draft['data']['products'] ?? [] ) ) ) );
		$products = array_values( array_filter( array_map( [ $this->woo, 'content' ], $ids ) ) );
		if ( ! $base ) {
			throw new SyncException( 'Shopee không trả sản phẩm ' . $item_id . ' (có thể đã xóa).' );
		}
		if ( ( $products[0]['id'] ?? 0 ) !== $main ) {
			throw new SyncException( 'Sản phẩm Woo #' . $main . ' không còn.' );
		}
		$linked = array_intersect_key( $this->woo->products(), array_flip( $ids ) );
		$shopee = ContentSync::shopee( $base, Kinds::missing( $this->shopee->items( $this->ctx->shop_id )[ $item_id ]['units'] ?? [], $linked ) );

		[ $rows, $files ] = DecorStore::recognise(
			[
				[
					'shopee'   => $shopee,
					'products' => $products,
				],
			]
		);

		$shopee   = $rows[0]['shopee'];
		$products = $rows[0]['products'];
		$images   = array_column( $shopee['images'], 'url', 'image' );
		$website  = ContentSync::attachments( $products );
		$looks    = new PictureLooks();
		$looks->learn( $images, $website, time() + self::LOOK_FOR, true );
		$there = $looks->shopee( array_map( 'strval', array_keys( $images ) ) );
		$own   = $looks->woo( $website );
		$looks->recall( ContentCompare::couples( $there, $own ) );
		$standard = $this->woo_standard( $base, 0 );
		$html     = WooDraft::compose( $shopee['text'], WooDraft::facts( $base ), $standard['sections'], $standard['fengshui'] );
		$data     = ContentSync::plan(
			$shopee,
			$products,
			DecorStore::mark( $there, $shopee['decor'] ),
			DecorStore::mark( $own, ...array_column( $products, 'decor' ) ),
			$files,
			static function ( array $a, array $b ) use ( $looks ) {
				return $looks->same( $a, $b, true );
			},
			ShopeeStandard::limits( $this->limit( $shopee['category_id'] ) ),
			$html . WooStandard::closing( $html, $products[0]['categories'], $products[0]['tags'] ),
			self::videos( $products ),
			ContentCompare::agreed( $main, $item_id ),
			(string) $this->settings->get( 'catalog_pictures' )
		);
		$history  = (array) ( $draft['data']['history'] ?? [] );
		return $history ? $data + [ 'history' => $history ] : $data;
	}

	/**
	 * @return array<string,mixed> get_item_limit with what the owner declared; when Shopee does not answer only that.
	 * @throws ApiException When the shop has to be connected again.
	 */
	private function limit( int $category_id ): array {
		$limit = [];
		try {
			$limit = $category_id ? $this->ctx->api->item_limit( $category_id ) : [];
			ShopLimits::remember( $category_id, $limit );
		} catch ( ApiException $e ) {
			if ( $e->is_token_error() ) {
				throw $e;
			}
		}
		return ShopLimits::cap( $limit, ShopLimits::declared( $this->settings ) );
	}

	/**
	 * Videos to choose from: those of the products first, then the newest ones of the media library.
	 *
	 * @param array<int,array<string,mixed>> $products WooCatalog::content().
	 * @return array<int,array<string,mixed>> ShopeeVideo::facts() with problems.
	 */
	private static function videos( array $products ): array {
		$newest = get_posts(
			[
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'video/mp4',
				'numberposts'    => self::MAX_VIDEOS,
				'fields'         => 'ids',
			]
		);
		$out    = [];
		foreach ( array_unique( array_merge( ...array_column( $products, 'videos' ), ...[ array_map( 'intval', $newest ) ] ) ) as $id ) {
			$facts = ShopeeVideo::facts( (int) $id );
			if ( $facts ) {
				$out[] = $facts + [ 'problems' => ShopeeVideo::problems( $facts ) ];
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $base     Base info.
	 * @param int                 $template Woo product to learn from (0 = the one in the settings, else the most similar).
	 * @return array<string,mixed> WooStandard::learn().
	 */
	private function woo_standard( array $base, int $template ): array {
		$name     = is_scalar( $base['item_name'] ?? null ) ? (string) $base['item_name'] : '';
		$template = $template ? $template : (int) $this->settings->get( 'catalog_template' );
		$out      = WooStandard::learn( WooStandard::pick( $name, $template ), $name, WooDraft::description( $base ) . ' ' . AiWriter::pairs( WooDraft::facts( $base ) ) );

		$out['endings'] = ( new SkuGuide( $this->woo->products() ) )->endings();
		return $out;
	}

	/**
	 * @param array<string,mixed> $draft Draft.
	 * @return array<string,mixed>
	 * @throws SyncException When the product is gone, or no category is known.
	 */
	private function prepare_shopee( array $draft ): array {
		$asked    = $draft['data'];
		$product  = $this->product( $draft );
		$standard = ShopeeStandard::learn( ShopeeStandard::pick( $this->shopee->bases( $this->ctx->shop_id ), $product['name'], (int) ( $asked['template'] ?? 0 ) ) );
		$category = (int) ( $asked['category_id'] ?? 0 );
		$category = $category ? $category : $standard['category_id'];
		$category = $category ? $category : ( $this->ctx->api->recommend_categories( $product['name'] )[0] ?? 0 );
		if ( ! $category ) {
			throw new SyncException( 'Shopee không gợi ý được ngành hàng cho sản phẩm này. Hãy đăng một sản phẩm cùng loại trong Kênh Người Bán trước, plugin sẽ học theo.' );
		}
		$data           = ShopeeDraft::build( $product, $standard, ShopeeStandard::rules( $this->ctx->api, $category, ShopLimits::declared( $this->settings ) ), $this->shopee_settings( $product['categories'] ), $this->suggested( $product['name'], $category ) );
		$data['buffer'] = (int) $this->settings->get( 'stock_buffer' );
		return $data;
	}

	/**
	 * @param array<string,mixed> $draft Draft.
	 * @return array<string,mixed> WooCatalog::detail().
	 * @throws SyncException When the product is gone.
	 */
	private function product( array $draft ): array {
		$product = $this->woo->detail( (int) $draft['source_id'] );
		if ( ! $product ) {
			throw new SyncException( 'Không có sản phẩm Woo #' . $draft['source_id'] . ', hoặc đây không phải sản phẩm đơn giản hay có biến thể.' );
		}
		if ( ! $product['units'] ) {
			throw new SyncException( 'Sản phẩm Woo #' . $draft['source_id'] . ' chưa có biến thể nào đang bật.' );
		}
		// Phân loại chủ shop đã đánh dấu không bán trên Shopee thì không đưa lên.
		$sold             = array_values(
			array_filter(
				$product['units'],
				static function ( array $unit ): bool {
					return empty( $unit['skip'] );
				}
			)
		);
		$product['units'] = $sold ? $sold : $product['units'];
		return $product;
	}

	/**
	 * @param int[] $categories Categories of the website product.
	 * @return array{price:string,percent:float,chain:int,weight:int,size:array<int,int>,buffer:int}
	 */
	private function shopee_settings( array $categories ): array {
		$rule = PriceRule::load( $this->settings );
		return [
			'price'   => $rule->base(),
			'percent' => $rule->percent( $categories ),
			'chain'   => $rule->chain(),
			'weight'  => (int) $this->settings->get( 'shopee_weight' ),
			'size'    => [ (int) $this->settings->get( 'shopee_length' ), (int) $this->settings->get( 'shopee_width' ), (int) $this->settings->get( 'shopee_height' ) ],
			'buffer'  => (int) $this->settings->get( 'stock_buffer' ),
		];
	}

	/**
	 * Another category: new limits, attributes and brands.
	 *
	 * @param array<string,mixed> $data ShopeeDraft data.
	 * @return array<string,mixed>
	 */
	public function change_category( array $data, int $category_id ): array {
		$data['suggested'] = $this->suggested( $data['name'], $category_id );
		return ShopeeDraft::for_category( $data, ShopeeStandard::rules( $this->ctx->api, $category_id, ShopLimits::declared( $this->settings ) ) );
	}

	/**
	 * @return array<int,int[]> Attribute values Shopee suggests, [] when it does not answer: a draft can do without.
	 * @throws ApiException When the shop has to be connected again.
	 */
	private function suggested( string $name, int $category_id ): array {
		try {
			return $this->ctx->api->recommend_attributes( Text::clip( $name, 120 ), $category_id );
		} catch ( ApiException $e ) {
			if ( $e->is_token_error() ) {
				throw $e;
			}
			return [];
		}
	}

	/**
	 * Let the AI write the texts.
	 *
	 * @param array<string,mixed> $draft Draft with data.
	 * @return array<string,mixed> Draft data.
	 * @throws SyncException When the AI gives no usable answer.
	 */
	public function write( array $draft ): array {
		$config = new AiConfig( $this->settings );
		$ai     = new AiWriter( $config->client() );
		$data   = $draft['data'];
		if ( DraftRepository::TO_WOO === $draft['direction'] ) {
			$data = $ai->woo( $data, WooStandard::learn( (int) $data['template'], $data['name'], (string) $data['source_text'] ), new SkuGuide( $this->woo->products() ) );
		} else {
			$bases = $this->shopee->bases( $this->ctx->shop_id );
			$data  = $ai->shopee( $data, $this->product( $draft ), ShopeeStandard::learn( $bases[ (int) $data['template'] ] ?? null ) );
		}
		$data['ai_model'] = $config->model();
		return $data;
	}

	/**
	 * Let the AI compare the two listings of one product.
	 *
	 * @param array<string,mixed> $draft Draft of direction AUDIT.
	 * @return array<int,array{level:string,text:string}>
	 * @throws SyncException When a side is gone, or the AI gives no usable answer.
	 */
	public function audit( array $draft ): array {
		$item_id = (int) $draft['source_id'];
		$base    = $this->shopee->bases( $this->ctx->shop_id )[ $item_id ] ?? null;
		$item    = $this->shopee->items( $this->ctx->shop_id )[ $item_id ] ?? null;
		$product = $this->woo->detail( (int) $draft['target_id'] );
		if ( ! $base || ! $item || ! $product ) {
			throw new SyncException( 'Một trong hai sản phẩm không còn.' );
		}
		$ai = new AiWriter( ( new AiConfig( $this->settings ) )->client() );
		return $ai->audit(
			[
				'Tên'             => $item['name'],
				'Thuộc tính'      => AiWriter::pairs( WooDraft::facts( $base ) ),
				'Phân loại (SKU)' => self::unit_list( $item['units'], 'name' ),
				'Mô tả'           => WooDraft::description( $base ),
			],
			[
				'Tên'             => $product['name'],
				'Thuộc tính'      => AiWriter::facts( $product['attributes'] ),
				'Phân loại (SKU)' => self::unit_list( $product['units'], 'options' ),
				'Mô tả'           => Text::to_plain( $product['short'] . "\n" . $product['description'] ),
			]
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $units Units.
	 * @param string                         $field Field with the name of the unit.
	 */
	private static function unit_list( array $units, string $field ): string {
		$out = [];
		foreach ( $units as $unit ) {
			$name  = is_array( $unit[ $field ] ) ? implode( ' / ', $unit[ $field ] ) : (string) $unit[ $field ];
			$out[] = ( '' !== $name ? $name : 'Sản phẩm' ) . ' (' . ( '' !== $unit['sku'] ? $unit['sku'] : 'chưa có SKU' ) . ')';
		}
		return implode( '; ', $out );
	}

	/**
	 * Everything that is wrong with a draft now.
	 *
	 * @param array<string,mixed> $draft Draft row.
	 * @param array<string,mixed> $data  Its data.
	 * @return array<int,array{level:string,text:string}>
	 */
	public function issues( array $draft, array $data ): array {
		if ( DraftRepository::SYNC === $draft['direction'] ) {
			return ContentSync::check( $data );
		}
		$to_woo = DraftRepository::TO_WOO === $draft['direction'];
		$out    = $to_woo ? WooDraft::check( $data ) : ShopeeDraft::check( $data );
		// Sản phẩm đã tạo dở thì SKU của chính nó có mặt ở sàn kia là đúng.
		if ( ! DraftRepository::started( $data ) ) {
			$out  = array_merge( $out, $to_woo ? $this->used_on_woo( $data ) : $this->used_on_shopee( $data ) );
			$same = WooDraft::ADD_VARIATIONS === ( $data['mode'] ?? '' ) ? null : Matcher::look_alike( $data['name'], $to_woo ? $this->woo->products() : $this->shopee->items( $this->ctx->shop_id ) );
			if ( $same ) {
				$out[] = Matcher::issue( Matcher::WARN, ( $to_woo ? 'Website' : 'Shopee' ) . ' đã có sản phẩm tên gần giống: "' . Text::clip( $same['name'], 80 ) . '" (' . $same['id'] . '). Nếu là cùng một sản phẩm thì xóa bản nháp này và dùng "Ghép với sản phẩm có sẵn", đừng tạo thêm.' );
			}
		}
		foreach ( (array) ( $data['ai_notes'] ?? [] ) as $note ) {
			$out[] = Matcher::issue( Matcher::WARN, 'AI: ' . $note );
		}
		if ( ! $to_woo && ! DraftRepository::started( $data ) && ( new DecorConfig() )->strict() && ! ReadySet::shown( (int) $draft['source_id'], array_map( 'intval', $data['images'] ) ) ) {
			$out[] = Matcher::issue( Matcher::BAD, 'Ảnh chưa phải Bộ 9 Ảnh đã duyệt. Tải bộ ảnh ở Shopee Sync → Ghép 2 sàn → tab Trang trí → Bộ ảnh đã duyệt, đổi ảnh trên website, rồi soạn lại bản nháp này.' );
		}
		return $to_woo ? $out : array_merge( $out, self::picture_issues( $data['images'] ) );
	}

	/**
	 * Pictures of a new listing that Shopee would not take, or that will not be sharp.
	 *
	 * @param array<int,int|string> $images Attachment ids.
	 * @return array<int,array{level:string,text:string}>
	 */
	private static function picture_issues( array $images ): array {
		$grades = [];
		foreach ( array_values( $images ) as $i => $id ) {
			$meta               = wp_get_attachment_metadata( (int) $id );
			$grade              = Picture::grade( (int) ( $meta['width'] ?? 0 ), (int) ( $meta['height'] ?? 0 ) );
			$grades[ $grade ][] = $i + 1;
		}
		$out  = [];
		$tiny = $grades[ Picture::TINY ] ?? [];
		if ( $tiny ) {
			$all   = count( $tiny ) === count( $images );
			$out[] = Matcher::issue( $all ? Matcher::BAD : Matcher::WARN, 'Ảnh thứ ' . implode( ', ', $tiny ) . ' nhỏ hơn ' . Picture::MIN_SIDE . ' px nên ' . ( $all ? 'không có ảnh nào gửi được lên Shopee' : 'không gửi lên Shopee' ) . '. Hãy thay bằng ảnh lớn hơn trên website.' );
		}
		if ( ! empty( $grades[ Picture::SMALL ] ) ) {
			$out[] = Matcher::issue( Matcher::WARN, 'Ảnh thứ ' . implode( ', ', $grades[ Picture::SMALL ] ) . ' dưới ' . Picture::GOOD_SIDE . ' px: vẫn gửi được nhưng người mua phóng to sẽ mờ.' );
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $data WooDraft data.
	 * @return array<int,array{level:string,text:string}>
	 */
	private function used_on_woo( array $data ): array {
		$skus = array_column( $data['units'], 'sku' );
		if ( WooDraft::NEW_PRODUCT === $data['mode'] ) {
			$skus[] = $data['sku'];
		}
		$out = [];
		foreach ( ( new WooStock() )->find( $skus ) as $key => $match ) {
			if ( ! in_array( $match['problem'], [ 'no_sku', 'missing' ], true ) ) {
				$out[] = Matcher::issue( Matcher::BAD, 'SKU ' . mb_strtoupper( (string) $key ) . ' đã có trên Woo. Nếu là cùng một sản phẩm, hãy dùng "Ghép với sản phẩm có sẵn" thay vì tạo mới.' );
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $data ShopeeDraft data.
	 * @return array<int,array{level:string,text:string}>
	 */
	private function used_on_shopee( array $data ): array {
		$wanted = array_flip( Text::filled( array_map( [ WooStock::class, 'key' ], array_column( $data['units'], 'sku' ) ) ) );
		$out    = [];
		foreach ( $this->shopee->items( $this->ctx->shop_id ) as $item ) {
			foreach ( $item['units'] as $unit ) {
				if ( isset( $wanted[ WooStock::key( $unit['sku'] ) ] ) ) {
					$out[] = Matcher::issue( Matcher::BAD, 'SKU ' . $unit['sku'] . ' đã có trên Shopee ở "' . Text::clip( $item['name'], 60 ) . '".' );
				}
			}
		}
		return $out;
	}
}
