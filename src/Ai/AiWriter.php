<?php
/**
 * What the AI is asked, and what is taken from its answer. It writes texts, points out mistakes and may propose SKUs,
 * which are checked and wait for the owner; prices, stock and pictures never come from it. No order or buyer data is
 * ever sent. The instructions themselves are in AiPrompts.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ai;

use Opalina\ShopeeSync\Catalog\Matcher;
use Opalina\ShopeeSync\Catalog\SkuGuide;
use Opalina\ShopeeSync\Catalog\Text;
use Opalina\ShopeeSync\Catalog\WooDraft;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class AiWriter {

	/** @var AiClient */
	private $client;

	public function __construct( AiClient $client ) {
		$this->client = $client;
	}

	/**
	 * Write the website post of a WooDraft, in the website's style.
	 *
	 * @param array<string,mixed> $data  WooDraft data.
	 * @param array<string,mixed> $model WooStandard::learn(), the model product.
	 * @param SkuGuide            $guide How the website names its SKUs.
	 * @return array<string,mixed> Draft data with new texts, proposed SKUs and ai_notes.
	 * @throws SyncException When the AI gives no usable answer.
	 */
	public function woo( array $data, array $model, SkuGuide $guide ): array {
		$source = $this->block(
			'SẢN PHẨM MỚI',
			[
				'Tên trên Shopee' => $data['name'],
				'Thuộc tính'      => self::pairs( $data['facts'] ),
				'Phân loại'       => self::options( $data['units'] ),
				'Mô tả Shopee'    => $data['source_text'],
			]
		);
		$sample = $this->block(
			'BÀI MẪU (chỉ học bố cục và giọng văn)',
			[
				'Tên'         => $model['name'],
				'Mô tả ngắn'  => $model['short'],
				'Mô tả dài'   => $model['description'],
				'Tiêu đề SEO' => $model['seo']['title'],
				'Mô tả SEO'   => $model['seo']['description'],
			]
		);
		$skus   = $this->block( 'BẢNG SKU HIỆN CÓ trên website', [ 'SKU' => $guide->table() ] );
		$ask    = AiPrompts::full( AiPrompts::WOO ) . "\n\n" . $source . $sample . $skus;

		$answer = self::json( $this->client->chat( AiPrompts::full( AiPrompts::RULES ), $ask ) );
		$html   = self::html( self::string( $answer, 'html' ) );
		if ( mb_strlen( Text::to_plain( $html ) ) < 500 ) {
			throw new SyncException( 'AI trả bài quá ngắn. Hãy thử lại hoặc chọn model khác.' );
		}
		$name = Text::clean_name( self::string( $answer, 'name' ) );
		if ( mb_strlen( $name ) >= 20 && mb_strlen( $name ) <= 120 ) {
			$data['name'] = $name;
		}
		$short = Text::to_plain( self::string( $answer, 'short' ) );
		if ( mb_strlen( $short ) >= 60 ) {
			$data['short'] = Text::clip( $short, 320 );
		}
		$written             = $html;
		$data['description'] = WooDraft::layout( $html, $model['sections'], $model['fengshui'] );
		$tags                = self::strings( $answer, 'tags', 60 );
		if ( $tags ) {
			$data['tags'] = array_slice( $tags, 0, 15 );
		}
		foreach ( [
			'title'       => [ 'seo_title', 70 ],
			'description' => [ 'seo_description', 170 ],
			'keyword'     => [ 'keyword', 80 ],
		] as $field => $from ) {
			$text = Text::to_plain( self::string( $answer, $from[0] ) );
			if ( '' !== $text ) {
				$data['seo'][ $field ] = Text::clip( $text, $from[1] );
			}
		}
		$data['ai_notes'] = self::notes( $answer, $data['source_text'] . ' ' . $data['name'] . ' ' . self::pairs( $data['facts'] ) . ' ' . self::options( $data['units'] ), $written . ' ' . $data['short'] );
		$units            = [];
		foreach ( is_array( $answer['unit_skus'] ?? null ) ? $answer['unit_skus'] : [] as $row ) {
			if ( is_array( $row ) && is_numeric( $row['no'] ?? null ) ) {
				$units[ (int) $row['no'] - 1 ] = self::string( $row, 'sku' );
			}
		}
		return $guide->apply( $data, self::string( $answer, 'sku' ), $units );
	}

	/**
	 * Write the Shopee texts of a ShopeeDraft.
	 *
	 * @param array<string,mixed> $data    ShopeeDraft data.
	 * @param array<string,mixed> $product WooCatalog::detail().
	 * @param array<string,mixed> $model   ShopeeStandard::learn(), the shop's similar listing.
	 * @return array<string,mixed> Draft data with new texts and ai_notes.
	 * @throws SyncException When the AI gives no usable answer.
	 */
	public function shopee( array $data, array $product, array $model ): array {
		$rules  = $data['rules'];
		$source = $this->block(
			'SẢN PHẨM TRÊN WEBSITE',
			[
				'Tên'        => $product['name'],
				'Thuộc tính' => self::facts( $product['attributes'] ),
				'Phân loại'  => implode( '; ', array_column( $data['units'], 'label' ) ),
				'Mô tả ngắn' => Text::to_plain( $product['short'] ),
				'Mô tả dài'  => Text::to_plain( $product['description'] ),
			]
		);
		$sample = $this->block(
			'BÀI MẪU của shop trên Shopee (chỉ học cách trình bày)',
			[
				'Tên'   => $model['name'],
				'Mô tả' => mb_substr( $model['description'], 0, 2500 ),
			]
		);
		$ask    = AiPrompts::full( AiPrompts::SHOPEE, $rules ) . "\n\n" . $source . $sample . $this->block( 'THUỘC TÍNH CỦA NGÀNH HÀNG', [ 'Danh sách' => self::attribute_choices( $rules['attributes'] ) ] );

		$answer = self::json( $this->client->chat( AiPrompts::full( AiPrompts::RULES ), $ask, 8000 ) );
		$name   = Text::clean_name( self::string( $answer, 'name' ) );
		if ( ! Text::name_problems( $name, $rules['name'][0], $rules['name'][1] ) ) {
			$data['name'] = $name;
		}
		$text = Text::clean_for_shopee( Text::to_plain( nl2br( self::string( $answer, 'description' ), false ) ) );
		if ( mb_strlen( $text ) < max( 200, $rules['description'][0] ) ) {
			throw new SyncException( 'AI trả mô tả quá ngắn. Hãy thử lại hoặc chọn model khác.' );
		}
		$data['description'] = mb_strlen( $text ) > $rules['description'][1] ? Text::clip( $text, $rules['description'][1] ) : $text;
		$data['attributes']  = self::attributes( $answer, $rules['attributes'], $data['attributes'] );
		$known               = $product['name'] . ' ' . Text::to_plain( $product['short'] . ' ' . $product['description'] ) . ' ' . self::facts( $product['attributes'] ) . ' ' . implode( ' ', array_column( $data['units'], 'label' ) );
		$data['ai_notes']    = self::notes( $answer, $known, $data['name'] . ' ' . $text );
		return $data;
	}

	/**
	 * Compare the two listings of one product.
	 *
	 * @param array<string,mixed> $shopee name, description, facts, units (label => SKU).
	 * @param array<string,mixed> $woo    The same for the website.
	 * @return array<int,array{level:string,text:string}>
	 * @throws SyncException When the AI gives no usable answer.
	 */
	public function audit( array $shopee, array $woo ): array {
		$ask    = AiPrompts::full( AiPrompts::AUDIT ) . "\n\n" . $this->block( 'BÀI TRÊN SHOPEE', $shopee ) . $this->block( 'BÀI TRÊN WEBSITE', $woo );
		$answer = self::json( $this->client->chat( AiPrompts::full( AiPrompts::RULES ), $ask, 4000 ) );
		if ( ! is_array( $answer['issues'] ?? null ) ) {
			throw new SyncException( 'AI trả lời sai cấu trúc. Hãy thử lại hoặc chọn model khác.', true );
		}
		$out = [];
		foreach ( array_slice( $answer['issues'], 0, 20 ) as $issue ) {
			$text = is_array( $issue ) ? Text::to_plain( self::string( $issue, 'text' ) ) : '';
			if ( '' !== $text ) {
				$out[] = Matcher::issue( 'bad' === ( $issue['level'] ?? '' ) ? Matcher::BAD : Matcher::WARN, Text::clip( $text, 400 ) );
			}
		}
		return $out;
	}

	/* ---------- Câu hỏi ---------- */

	/**
	 * @param array<string,string> $rows Label => text.
	 */
	private function block( string $title, array $rows ): string {
		$out = $title . "\n<du_lieu>\n";
		$max = $this->client->budget()->material();
		foreach ( $rows as $label => $text ) {
			$text = str_replace( [ '<du_lieu>', '</du_lieu>' ], '', mb_substr( trim( $text ), 0, $max ) );
			$out .= '' === $text ? '' : $label . ': ' . $text . "\n";
		}
		return $out . "</du_lieu>\n\n";
	}

	/**
	 * @param array<int,array{name:string,value:string}> $facts Facts.
	 */
	public static function pairs( array $facts ): string {
		$out = [];
		foreach ( $facts as $fact ) {
			$out[] = $fact['name'] . ': ' . $fact['value'];
		}
		return implode( '; ', $out );
	}

	/**
	 * @param array<int,array{name:string,values:string[]}> $attributes Attributes of a Woo product.
	 */
	public static function facts( array $attributes ): string {
		$out = [];
		foreach ( $attributes as $attribute ) {
			$out[] = $attribute['name'] . ': ' . implode( ', ', $attribute['values'] );
		}
		return implode( '; ', $out );
	}

	/**
	 * @param array<int,array<string,mixed>> $units Units of a WooDraft.
	 */
	private static function options( array $units ): string {
		$out = [];
		foreach ( array_values( $units ) as $i => $unit ) {
			$name  = implode( ' / ', $unit['options'] );
			$out[] = ( '' !== $name ? ( $i + 1 ) . '. ' . $name : 'Không có phân loại' ) . ' (SKU trên Shopee: ' . ( '' !== $unit['shopee_sku'] ? $unit['shopee_sku'] : 'trống' ) . ')';
		}
		return implode( '; ', $out );
	}

	/**
	 * @param array<int,array<string,mixed>> $attributes Attributes of the rules.
	 */
	private static function attribute_choices( array $attributes ): string {
		$out = [];
		foreach ( $attributes as $attribute ) {
			$values = [];
			foreach ( array_slice( $attribute['values'], 0, 60, true ) as $id => $name ) {
				$values[] = $id . '=' . $name;
			}
			$out[] = 'id ' . $attribute['id'] . ' "' . $attribute['name'] . '"' . ( $attribute['required'] ? ' (bắt buộc)' : '' ) . ( $values ? ': ' . implode( ', ', $values ) : ': nhập chữ' );
		}
		return implode( "\n", $out );
	}

	/* ---------- Câu trả lời ---------- */

	/**
	 * @return array<string,mixed>
	 * @throws SyncException When there is no JSON object in the text.
	 */
	public static function json( string $text ): array {
		$start = strpos( $text, '{' );
		$end   = strrpos( $text, '}' );
		$data  = false !== $start && false !== $end ? json_decode( substr( $text, $start, $end - $start + 1 ), true ) : null;
		if ( ! is_array( $data ) ) {
			throw new SyncException( 'AI không trả về JSON đúng cấu trúc. Hãy thử lại hoặc chọn model khác.', true );
		}
		return $data;
	}

	/**
	 * @param array<string,mixed> $answer Answer.
	 */
	private static function string( array $answer, string $key ): string {
		return is_scalar( $answer[ $key ] ?? null ) ? trim( (string) $answer[ $key ] ) : '';
	}

	/**
	 * @param array<string,mixed> $answer Answer.
	 * @return string[]
	 */
	private static function strings( array $answer, string $key, int $max ): array {
		$out = [];
		foreach ( is_array( $answer[ $key ] ?? null ) ? $answer[ $key ] : [] as $text ) {
			$text = is_scalar( $text ) ? Text::to_plain( ltrim( (string) $text, '# ' ) ) : '';
			if ( '' !== $text && mb_strlen( $text ) <= $max ) {
				$out[] = $text;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Only plain layout tags, without any attribute: an answer can never bring scripts, links or pictures. */
	public static function html( string $html ): string {
		$html = (string) preg_replace( '#<(script|style|iframe|object|svg)\b.*?(?:</\1>|$)#is', '', $html );
		$html = strip_tags( $html, '<h2><h3><h4><p><ul><ol><li><strong><em><br>' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- attributes are dropped below, wp_kses_post() runs when saving.
		$html = (string) preg_replace( '#<(/?)(h[234]|p|ul|ol|li|strong|em|br)\b[^>]*>#i', '<$1$2>', $html );
		return trim( str_ireplace( [ '<h2>', '</h2>' ], [ '<h3>', '</h3>' ], $html ) );
	}

	/**
	 * Attributes the AI found, only where nothing better is known and only values of the list.
	 *
	 * @param array<string,mixed>            $answer Answer.
	 * @param array<int,array<string,mixed>> $rules  Attributes of the rules.
	 * @param array<int,array<string,mixed>> $known  Values already filled.
	 * @return array<int,array<string,mixed>>
	 */
	private static function attributes( array $answer, array $rules, array $known ): array {
		$rules = array_column( $rules, null, 'id' );
		foreach ( is_array( $answer['attributes'] ?? null ) ? $answer['attributes'] : [] as $row ) {
			$id   = is_array( $row ) ? (int) ( $row['id'] ?? 0 ) : 0;
			$rule = $rules[ $id ] ?? null;
			if ( ! $rule || ( isset( $known[ $id ] ) && ! in_array( $known[ $id ]['from'] ?? '', [ 'shopee', 'suggest' ], true ) ) ) {
				continue;
			}
			$values = array_map( 'intval', array_filter( is_array( $row['values'] ?? null ) ? $row['values'] : [], 'is_numeric' ) );
			$values = array_slice( array_values( array_intersect( $values, array_keys( $rule['values'] ) ) ), 0, $rule['max'] );
			$text   = $rule['values'] || $values ? '' : Text::clip( Text::to_plain( self::string( $row, 'text' ) ), 100 );
			if ( $values || '' !== $text ) {
				$known[ $id ] = [
					'values' => $values,
					'text'   => $text,
					'unit'   => $rule['units'][0] ?? '',
					'from'   => 'ai',
				];
			}
		}
		return $known;
	}

	/**
	 * What the owner has to check: the AI's own warnings, and every size in its text that the source does not state.
	 *
	 * @param array<string,mixed> $answer Answer.
	 * @return string[]
	 */
	private static function notes( array $answer, string $source, string $written ): array {
		$out = self::strings( $answer, 'warnings', 400 );
		$new = array_diff( Text::sizes( Text::to_plain( $written ) ), Text::sizes( Text::to_plain( $source ) ) );
		if ( $new ) {
			$out[] = 'AI viết số đo không có trong dữ liệu gốc: ' . implode( ', ', $new ) . '. Hãy kiểm tra rồi sửa.';
		}
		$worn = AiPrompts::cliches( Text::to_plain( $written ) );
		if ( $worn ) {
			$out[] = 'Bài còn câu sáo: ' . implode( '; ', $worn ) . '. Nên sửa lại, hoặc bấm "Viết lại bằng AI".';
		}
		return array_slice( $out, 0, 12 );
	}
}
