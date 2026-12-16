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
use Opalina\ShopeeSync\Stock\WooStock;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Sync\Context;

defined( 'ABSPATH' ) || exit;

final class Drafter {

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
		if ( WooDraft::ADD_VARIATIONS !== ( $asked['mode'] ?? '' ) ) {
			return $data;
		}
		$data['mode']       = WooDraft::ADD_VARIATIONS;
		$data['product_id'] = (int) ( $asked['product_id'] ?? 0 );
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
		$data           = ShopeeDraft::build( $product, $standard, ShopeeStandard::rules( $this->ctx->api, $category ), $this->shopee_settings(), $this->suggested( $product['name'], $category ) );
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
		return $product;
	}

	/**
	 * @return array{price:string,percent:int,weight:int,size:array<int,int>,buffer:int}
	 */
	private function shopee_settings(): array {
		return [
			'price'   => (string) $this->settings->get( 'shopee_price' ),
			'percent' => (int) $this->settings->get( 'shopee_price_percent' ),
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
		return ShopeeDraft::for_category( $data, ShopeeStandard::rules( $this->ctx->api, $category_id ) );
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
