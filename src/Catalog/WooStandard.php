<?php
/**
 * How this website writes its products, learned from its own products: the most similar published product is the model,
 * so a new product gets the same categories, attributes, brand, tags and fixed sections (commitments, care guide).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

defined( 'ABSPATH' ) || exit;

final class WooStandard {

	/** Đoạn giống nhau ở mọi sản phẩm, được chép nguyên từ sản phẩm mẫu. */
	const FIXED_SECTIONS = [ 'cam ket', 'huong dan bao quan' ];

	const SEO = [
		'title'       => 'rank_math_title',
		'description' => 'rank_math_description',
		'keyword'     => 'rank_math_focus_keyword',
	];

	/** Giá trị có ở chừng này phần sản phẩm thì coi là mặc định (vd. Chất liệu: Bạc S925). */
	const USUAL = 0.8;

	const DEFAULT_VARIATION = 'Phân loại';

	/**
	 * The published product that looks most like this one, preferring complete posts.
	 *
	 * @param int $preferred Product chosen by the user (0 = choose).
	 */
	public static function pick( string $name, int $preferred = 0 ): int {
		global $wpdb;
		if ( $preferred > 0 && 'product' === get_post_type( $preferred ) ) {
			return $preferred;
		}
		$best = 0;
		$top  = -1.0;
		foreach ( (array) $wpdb->get_results( "SELECT ID, post_title, CHAR_LENGTH(post_content) AS size FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' ORDER BY ID DESC", ARRAY_A ) as $row ) {
			$score = Text::score( $name, (string) $row['post_title'] ) + min( 1.0, (int) $row['size'] / 3000 ) / 2;
			if ( $score > $top ) {
				$best = (int) $row['ID'];
				$top  = $score;
			}
		}
		return $best;
	}

	/**
	 * @param int    $product_id pick(), 0 = the website has no product yet.
	 * @param string $name       Name of the new product.
	 * @param string $text       Everything known about it (to recognise attribute values).
	 * @return array<string,mixed> See blank().
	 */
	public static function learn( int $product_id, string $name, string $text ): array {
		$out     = self::blank();
		$product = $product_id > 0 ? wc_get_product( $product_id ) : null;
		if ( ! $product instanceof \WC_Product ) {
			return $out;
		}
		$out['product_id']  = $product_id;
		$out['name']        = $product->get_name();
		$out['short']       = Text::to_plain( $product->get_short_description() );
		$out['description'] = $product->get_description();
		$out['categories']  = self::category_ids( $name, $product->get_category_ids() );
		$out['tags']        = self::names( $product_id, 'product_tag' );
		$brands             = taxonomy_exists( 'product_brand' ) ? get_the_terms( $product_id, 'product_brand' ) : false;
		$out['brands']      = is_array( $brands ) ? array_map( 'intval', wp_list_pluck( $brands, 'term_id' ) ) : [];
		$out['fengshui']    = false !== strpos( $out['description'], 'opl-fengshui' );
		foreach ( Text::sections( $out['description'] ) as $section ) {
			foreach ( self::FIXED_SECTIONS as $title ) {
				if ( 0 === strpos( Text::fold( $section['title'] ), $title ) ) {
					$out['sections'][] = $section;
				}
			}
		}
		foreach ( self::SEO as $field => $meta ) {
			$out['seo'][ $field ] = (string) get_post_meta( $product_id, $meta, true );
		}
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute ) {
				continue;
			}
			if ( $attribute->get_variation() ) {
				$out['variation_name'] = wc_attribute_label( $attribute->get_name(), $product );
			} elseif ( $attribute->is_taxonomy() ) {
				$taxonomy                       = $attribute->get_name();
				$terms                          = self::terms( $taxonomy );
				$out['attributes'][ $taxonomy ] = [
					'label' => wc_attribute_label( $taxonomy ),
					'term'  => self::recognise( $terms, $name, $text ),
				];
			}
		}
		return $out;
	}

	/**
	 * @return array{product_id:int,name:string,short:string,description:string,categories:int[],tags:string[],brands:int[],sections:array<int,array{title:string,html:string}>,fengshui:bool,endings:array<string,string>,seo:array<string,string>,variation_name:string,attributes:array<string,array{label:string,term:int}>}
	 */
	public static function blank(): array {
		return [
			'product_id'     => 0,
			'name'           => '',
			'short'          => '',
			'description'    => '',
			'categories'     => [],
			'tags'           => [],
			'brands'         => [],
			'sections'       => [],
			'fengshui'       => false,
			'endings'        => [],
			'seo'            => array_fill_keys( array_keys( self::SEO ), '' ),
			'variation_name' => self::DEFAULT_VARIATION,
			'attributes'     => [],
		];
	}

	/**
	 * The last lines of every product post of this website: a link to the category, then hashtags.
	 *
	 * @param int[]    $category_ids Categories of the product.
	 * @param string[] $tags         Its tags.
	 */
	public static function closing( string $html, array $category_ids, array $tags ): string {
		$out  = '';
		$term = $category_ids ? get_term( (int) reset( $category_ids ), 'product_cat' ) : null;
		$link = $term instanceof \WP_Term ? get_term_link( $term ) : '';
		if ( is_string( $link ) && '' !== $link && false === strpos( $html, $link ) ) {
			$name = mb_strtolower( html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) );
			$out .= "\n<p>Xem thêm các mẫu <a href=\"" . esc_url( $link ) . '">' . esc_html( $name ) . '</a> khác của Opalina.</p>';
		}
		if ( false === stripos( $html, '#opalina' ) ) {
			$hashtags = [ '#Opalina', '#TinhHoaNgocTrai', '#TrangSucBacS925' ];
			foreach ( $tags as $tag ) {
				$hashtags[] = '#' . str_replace( ' ', '', ucwords( Text::fold( $tag ) ) );
			}
			$out .= "\n<p><em>" . esc_html( implode( ' ', array_slice( array_unique( $hashtags ), 0, 12 ) ) ) . '</em></p>';
		}
		return $out;
	}

	/**
	 * A category named in the product's name wins ("Bông tai …" belongs to Bông Tai), otherwise those of the model.
	 *
	 * @param int[] $model Categories of the model product.
	 * @return int[]
	 */
	private static function category_ids( string $name, array $model ): array {
		$found = [];
		$in    = ' ' . Text::fold( $name ) . ' ';
		foreach ( self::terms( 'product_cat' ) as $id => $term ) {
			foreach ( (array) preg_split( '/\s*(?:&amp;|&|,|\/)\s*/u', $term['name'] ) as $part ) {
				$word = Text::fold( (string) $part );
				if ( '' !== $word && false !== strpos( $in, ' ' . $word . ' ' ) ) {
					$found[] = $id;
				}
			}
		}
		$found = array_values( array_unique( $found ) );
		return $found ? $found : array_values( array_map( 'intval', $model ) );
	}

	/**
	 * @return array<int,array{name:string,count:int,parent:int}> term_id => term.
	 */
	public static function terms( string $taxonomy ): array {
		$terms = taxonomy_exists( $taxonomy ) ? get_terms(
			[
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			]
		) : [];
		$out   = [];
		foreach ( is_array( $terms ) ? $terms : [] as $term ) {
			if ( $term instanceof \WP_Term ) {
				$out[ $term->term_id ] = [
					'name'   => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
					'count'  => $term->count,
					'parent' => $term->parent,
				];
			}
		}
		return $out;
	}

	/**
	 * Term that fits a product: named in its name, else in its text, else the one nearly every product has.
	 *
	 * @param array<int,array{name:string,count:int}> $terms terms().
	 * @return int 0 = not sure.
	 */
	public static function recognise( array $terms, string $name, string $text ): int {
		uasort(
			$terms,
			static function ( array $a, array $b ): int {
				return mb_strlen( $b['name'] ) <=> mb_strlen( $a['name'] );
			}
		);
		foreach ( [ $name, $text ] as $where ) {
			$in    = ' ' . Text::fold( $where ) . ' ';
			$sizes = Text::sizes( $where );
			foreach ( $terms as $id => $term ) {
				$word = Text::fold( $term['name'] );
				$size = Text::sizes( $term['name'] );
				if ( $size ? ! array_diff( $size, $sizes ) : ( '' !== $word && false !== strpos( $in, ' ' . $word . ' ' ) ) ) {
					return (int) $id;
				}
			}
		}
		$total = array_sum( array_column( $terms, 'count' ) );
		foreach ( $terms as $id => $term ) {
			if ( $total >= 3 && $term['count'] / $total >= self::USUAL ) {
				return (int) $id;
			}
		}
		return 0;
	}

	/**
	 * @return string[]
	 */
	private static function names( int $product_id, string $taxonomy ): array {
		$terms = get_the_terms( $product_id, $taxonomy );
		return is_array( $terms ) ? array_values( array_map( 'strval', wp_list_pluck( $terms, 'name' ) ) ) : [];
	}
}
