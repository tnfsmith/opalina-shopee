<?php
/**
 * The "Trang trí" tab: what every product shows now, what it would show in another style, and why some cannot be
 * changed in one go.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Catalog\ContentCompare;
use Opalina\ShopeeSync\Catalog\ContentSync;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Catalog\PictureLook;
use Opalina\ShopeeSync\Catalog\PictureLooks;
use Opalina\ShopeeSync\Catalog\PictureMatch;
use Opalina\ShopeeSync\Catalog\ShopLimits;
use Opalina\ShopeeSync\Catalog\Text;
use Opalina\ShopeeSync\Catalog\WooCatalog;
use Opalina\ShopeeSync\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class DecorRows {

	const TARGETS = [
		'shopee' => 'Chỉ Shopee',
		'both'   => 'Cả Shopee và website',
		'woo'    => 'Chỉ website',
	];

	/** @var int */
	private $shop_id;

	/** @var Settings */
	private $settings;

	/** @var DecorConfig */
	public $config;

	/** @var Frames */
	public $frames;

	/** @var CutStore */
	public $cuts;

	/** @var array<int,array<int,float|int>|null> Photo => PictureLook::white(). */
	private $white = [];

	/** @var array<int,array<string,mixed>> Photo => PictureLook::of(). */
	private $looks = [];

	/** @var PictureLooks */
	private $seen;

	/** @var array<int,string> Photo => Picture::fingerprint(). */
	private $prints = [];

	/** @var array<int,int> Photo => Picture::found(). */
	private $found = [];

	/** @var array<int,array{0:array<int,array{name:string,values:string[]}>,1:string[]}> Product => WooCatalog::facts(). */
	private $facts = [];

	public function __construct( int $shop_id, Settings $settings ) {
		$this->shop_id  = $shop_id;
		$this->settings = $settings;
		$this->config   = new DecorConfig();
		$this->frames   = new Frames( $this->config->own() );
		$this->cuts     = new CutStore();
		$this->seen     = new PictureLooks();
	}

	/**
	 * The way a style is used when nobody chose anything else. A set in which every picture has a job is filled up with
	 * views of the product itself; the other styles keep the pictures only Shopee has.
	 *
	 * @return array{trio:bool,frames:bool,old:bool,more:bool}
	 */
	public function usual( string $style ): array {
		return [
			'trio'   => true,
			'frames' => true,
			'old'    => ! $this->frames->nine( $style ),
			'more'   => true,
		];
	}

	/**
	 * How a style is used, as an address or a form says it and as it is kept with a change that was made.
	 *
	 * @param array<string,mixed> $from trio, frames and old (one of CatalogDecor::OLD).
	 * @param bool                $nine Every picture of this style has a job of its own.
	 * @return array{trio:bool,frames:bool,old:bool,more:bool}
	 */
	public static function wish( array $from, bool $nine ): array {
		$old = is_scalar( $from['old'] ?? null ) ? (string) $from['old'] : '';
		$old = '0' === $old || ( '2' === $old && $nine ) ? $old : '1';
		return [
			'trio'   => '0' !== (string) ( $from['trio'] ?? '1' ),
			'frames' => '0' !== (string) ( $from['frames'] ?? '1' ),
			'old'    => ( $nine ? '2' : '1' ) === $old,
			'more'   => '1' === $old,
		];
	}

	/**
	 * How the owner used this style when these pictures were made, so that bringing them up to date does not undo a choice.
	 *
	 * @param int $id Listing on Shopee, or product of the website.
	 * @return array{trio:bool,frames:bool,old:bool,more:bool} usual() when it is not known.
	 */
	public function chosen( int $id, string $style ): array {
		$last = ( new DraftRepository() )->find( $this->shop_id, DraftRepository::DECOR, $id )['data']['decor'] ?? null;
		return is_array( $last ) && ( $last['style'] ?? '' ) === $style ? self::wish( $last, $this->frames->nine( $style ) ) : $this->usual( $style );
	}

	/**
	 * @return array<int,array<string,mixed>> ContentCompare::states() with photos (files that may be used, in order, each photo
	 *         once), twins (file with the same photo as an earlier one => that one), use (photos that are used), members (the
	 *         products a customer can choose from when the listing sells several, main one first: name, short, line, photos), focus, line,
	 *         auto (line by its name), name, using (style now on shopee and woo, '' = none), others (pictures only Shopee has), max, skip ('' = can be
	 *         changed together with the others), only (why no style but a set with a job for every picture fits), held (the same for the website alone) and odd (it is not even clear what belongs to what).
	 */
	public function all(): array {
		$out = [];
		foreach ( ( new ContentCompare( $this->shop_id ) )->states() as $id => $row ) {
			$out[ $id ] = $this->row( $row );
		}
		$this->recall( $out );
		return $out;
	}

	/**
	 * Products of the website that no listing sells alone: without a listing, or sold together with others in one. Only
	 * their pictures on the website can be changed.
	 *
	 * @param array<int,array<string,mixed>> $rows all().
	 * @return array<int,array<string,mixed>> Product => the same as all(), with web = true and nothing on Shopee.
	 */
	public function website( array $rows ): array {
		$alone = [];
		$sold  = [];
		foreach ( $rows as $row ) {
			foreach ( $row['products'] as $product ) {
				$sold[ $product['id'] ] = $row['item'];
			}
			if ( 1 === count( $row['products'] ) ) {
				$alone[ $row['products'][0]['id'] ] = true;
			}
		}
		$woo = new WooCatalog();
		$out = [];
		foreach ( array_keys( array_diff_key( $woo->products(), $alone, $rows ) ) as $id ) {
			$product = $woo->content( $id );
			if ( $product ) {
				$out[ $id ] = [
					'web'      => true,
					'item'     => $sold[ $id ] ?? [
						'id'     => 0,
						'name'   => '',
						'status' => '',
						'units'  => [],
					],
					'shopee'   => ContentSync::shopee( [] ),
					'products' => [ $product ],
				];
			}
		}
		[ $out ] = DecorStore::recognise( $out );
		$seen    = ( new PictureLooks() )->woo( ContentSync::attachments( array_merge( [], ...array_column( $out, 'products' ) ) ) );
		foreach ( $out as $id => $row ) {
			$new        = Picture::available() && array_diff( ContentSync::attachments( $row['products'] ), array_keys( $seen ) );
			$out[ $id ] = $this->row(
				$row + [
					'pairs'  => [],
					'framed' => [],
					'state'  => [
						'images' => $new ? ContentSync::WAIT : '',
						'wide'   => [],
					],
				]
			);
		}
		$this->recall( $out );
		return $out;
	}

	/**
	 * What can be changed on this side: listings, or the products of the website one by one.
	 *
	 * @param string $target One of TARGETS.
	 * @return array<int,array<string,mixed>> all() and website(). Both sides: every listing, and every product of the website
	 *         that has none of its own.
	 */
	public function rows( string $target ): array {
		$rows = $this->all();
		return self::on( $target, $rows, 'shopee' === $target ? [] : $this->website( $rows ) );
	}

	/**
	 * @param string                         $target One of TARGETS.
	 * @param array<int,array<string,mixed>> $rows   all().
	 * @param array<int,array<string,mixed>> $more   website().
	 * @return array<int,array<string,mixed>> rows().
	 */
	public static function on( string $target, array $rows, array $more ): array {
		return 'shopee' === $target ? $rows : ( 'woo' === $target ? self::alone( $rows ) : $rows ) + $more;
	}

	/**
	 * Listings that sell one product of the website, so that its pictures there can be changed with them. Two listings may
	 * be linked to the same product: only one of them stands for it, a listing without doubts if there is one.
	 *
	 * @param array<int,array<string,mixed>> $rows all().
	 * @return array<int,array<string,mixed>> Each product of the website once.
	 */
	public static function alone( array $rows ): array {
		$stands = [];
		foreach ( $rows as $id => $row ) {
			if ( 1 !== count( $row['products'] ) ) {
				continue;
			}
			$product = $row['products'][0]['id'];
			if ( ! isset( $stands[ $product ] ) || ( '' !== $rows[ $stands[ $product ] ]['skip'] && '' === $row['skip'] ) ) {
				$stands[ $product ] = $id;
			}
		}
		return array_intersect_key( $rows, array_flip( $stands ) );
	}

	/**
	 * The same rows, found by the product of the website. The key of a listing is its number on Shopee, which says nothing
	 * to whoever starts from a product.
	 *
	 * @param array<int,array<string,mixed>> $rows every().
	 * @return array<int,array<string,mixed>> Product => its row.
	 */
	public static function by_product( array $rows ): array {
		$out = [];
		foreach ( self::alone( $rows ) as $row ) {
			$out[ $row['products'][0]['id'] ] = $row;
		}
		return $out;
	}

	/**
	 * Every listing, and every product of the website that has none of its own.
	 *
	 * @return array<int,array<string,mixed>> all() and website().
	 */
	public function every(): array {
		$rows = $this->all();
		return $rows + $this->website( $rows );
	}

	/**
	 * @param int $id Listing on Shopee, or product of the website.
	 * @return array<string,mixed>|null One of every().
	 */
	public function one( int $id ): ?array {
		return $this->every()[ $id ] ?? null;
	}

	/**
	 * Look at photos nobody has looked at yet, to know which of them stand on white.
	 *
	 * @param array<int,array<string,mixed>> $rows all() or website().
	 * @return bool true when nothing is left, false when the time is over.
	 */
	public function learn( array $rows, int $deadline ): bool {
		$this->white = [];
		if ( ! $this->seen->learn( [], array_values( array_unique( array_merge( [], ...array_column( $rows, 'photos' ) ) ) ), $deadline ) ) {
			return false;
		}
		$this->recall( $rows );
		foreach ( $rows as $row ) {
			foreach ( $this->couples( $row['photos'] ) as [ $a, $b ] ) {
				if ( null === $this->seen->same( $this->looks[ $a ], $this->looks[ $b ] ) ) {
					if ( time() >= $deadline ) {
						return false;
					}
					$this->seen->same( $this->looks[ $a ], $this->looks[ $b ], true );
				}
			}
		}
		return true;
	}

	/**
	 * Photos of one product to compare with each other.
	 *
	 * @param int[] $photos Photos.
	 * @return array<int,array{0:int,1:int}> The earlier one first.
	 */
	private function couples( array $photos ): array {
		$this->look( $photos );
		$photos = array_values( array_filter( $photos, [ $this, 'looked' ] ) );
		$out    = [];
		foreach ( $photos as $i => $b ) {
			foreach ( array_slice( $photos, 0, $i ) as $a ) {
				$out[] = [ $a, $b ];
			}
		}
		return $out;
	}

	/**
	 * Read what is known of all these photos at once.
	 *
	 * @param array<int,array<string,mixed>> $rows Rows with photos.
	 */
	private function recall( array $rows ): void {
		$this->look( array_merge( [], ...array_column( $rows, 'photos' ) ) );
		$pairs = [];
		foreach ( $rows as $row ) {
			foreach ( $this->couples( $row['photos'] ) as [ $a, $b ] ) {
				$pairs[] = [ $this->looks[ $a ], $this->looks[ $b ] ];
			}
		}
		$this->seen->recall( $pairs );
	}

	private function looked( int $photo ): bool {
		return ! empty( $this->looks[ $photo ] );
	}

	/**
	 * Photos nearly the same as an earlier one: the same shot with other light. Not certain enough to leave them out.
	 *
	 * @param int[] $photos Photos of one product in order.
	 * @return int[]
	 */
	public function alike( array $photos ): array {
		$out = [];
		foreach ( $this->couples( $photos ) as [ $a, $b ] ) {
			$same = in_array( $a, $out, true ) ? null : $this->seen->same( $this->looks[ $a ], $this->looks[ $b ] );
			if ( $same && $same['score'] >= PictureMatch::SURE ) {
				$out[] = $b;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * What every photo looks like, to compare a new one with.
	 *
	 * @param int[] $photos Photos.
	 * @return array<int,array<string,mixed>> Photo => PictureLook::of(), those nobody has looked at yet are left out.
	 */
	public function looks( array $photos ): array {
		$this->look( $photos );
		return array_filter( array_intersect_key( $this->looks, array_flip( $photos ) ) );
	}

	/**
	 * Which photo is this very file?
	 *
	 * @param string $print Picture::print_of().
	 * @return int 0 = none of those that were looked at in rows().
	 */
	public function is_there( string $print ): int {
		return '' === $print ? 0 : (int) array_search( $print, $this->prints, true );
	}

	/** @param int[] $photos Photos of the website. */
	private function look( array $photos ): void {
		$photos = array_diff( $photos, array_keys( $this->white ) );
		$looks  = $photos ? $this->seen->woo( $photos ) : [];
		foreach ( $photos as $id ) {
			$this->looks[ $id ] = $looks[ $id ] ?? [];
			$this->white[ $id ] = empty( $looks[ $id ] ) ? null : PictureLook::white( $looks[ $id ] );
		}
	}

	/**
	 * @return array<int,float|int>|null PictureLook::white().
	 */
	public function white( int $photo ): ?array {
		$this->look( [ $photo ] );
		return $this->white[ $photo ] ?? null;
	}

	/**
	 * Where the product is in the photo this style shows whole on its white page.
	 *
	 * @return array<int,float|int>|null PictureLook::white(), null = the photo fills its place like any other.
	 */
	public function whole( string $style, int $photo ): ?array {
		$cut = $this->cut( $style, $photo );
		return $cut ? $cut['white'] : $this->white( $photo );
	}

	/**
	 * The cut-out this style shows instead of the photo. A finished design with words gets it in every style: a frame
	 * around another frame looks wrong, the product alone does not.
	 *
	 * @return array<string,mixed>|null CutStore::of().
	 */
	private function cut( string $style, int $photo ): ?array {
		return $this->frames->cuts( $style ) || CutStore::worded( $photo ) ? $this->cuts->of( $photo ) : null;
	}

	/** What this photo shows, one of PhotoRole::LABELS. */
	public function role( int $photo ): string {
		return PhotoRole::of( $photo, null !== $this->cuts->of( $photo ) );
	}

	/**
	 * @param int[] $photos Photos.
	 * @return array<int,string> Photo => role().
	 */
	public function roles( array $photos ): array {
		$out = [];
		foreach ( $photos as $photo ) {
			$out[ $photo ] = $this->role( $photo );
		}
		return $out;
	}

	/** In a set with a job for every picture, does this one show the cut-out? Elsewhere the style decides alone. */
	private function shows_cut( string $style, string $kind, int $photo ): bool {
		return ! $this->frames->nine( $style ) || in_array( $kind, Frames::ON_WHITE, true ) || CutStore::worded( $photo );
	}

	/** Does this style stand on a white page, so that a photo on white shows the product best? */
	public function wants_white( string $style ): bool {
		return ! empty( ( (array) $this->frames->kind( $style, Frames::COVER ) )['white'] );
	}

	/**
	 * The photos this style puts in its frames, in the order it uses them: on a white page the first photo on white leads,
	 * before it the first one that was cut out when the style shows those. Finished designs with words are left out, unless
	 * they have a cut-out or there is nothing else. So are photos that would show the same cut-out again.
	 *
	 * @param int[] $photos Photos in the order of the product.
	 * @return int[]
	 */
	public function lead( string $style, array $photos ): array {
		if ( Frames::PLAIN !== $style ) {
			$plain  = array_filter(
				$photos,
				function ( int $id ): bool {
					return ! CutStore::worded( $id ) || $this->cuts->of( $id );
				}
			);
			$photos = array_values( array_diff( $plain ? $plain : $photos, $this->again( $style, $photos ) ) );
		}
		$first = null;
		foreach ( $this->wants_white( $style ) ? $photos : [] as $id ) {
			if ( $this->cut( $style, $id ) ) {
				$first = $id;
				break;
			}
			$first = $first ?? ( $this->white( $id ) ? $id : null );
		}
		return $first ? array_values( array_unique( array_merge( [ $first ], $photos ) ) ) : $photos;
	}

	/**
	 * Photos that would show a cut-out another photo before them already shows: two designs, or a design and a plain photo,
	 * made of the same shot.
	 *
	 * @param int[] $photos Photos in the order of the product.
	 * @return int[]
	 */
	private function again( string $style, array $photos ): array {
		$seen = [];
		$out  = [];
		foreach ( Frames::PLAIN === $style ? [] : $photos as $id ) {
			$cut = $this->cut( $style, $id );
			if ( $cut && isset( $seen[ $cut['hash'] ] ) ) {
				$out[] = $id;
			} elseif ( $cut ) {
				$seen[ $cut['hash'] ] = true;
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $row ContentCompare::states().
	 * @return array<string,mixed>
	 */
	private function row( array $row ): array {
		$main   = $row['products'][0];
		$shopee = $row['shopee'];
		$chosen = DecorConfig::product( $main['id'] );
		$photos = [];
		$twins  = [];
		$known  = [];
		$tiny   = 0;
		$off    = [];
		$of     = [];
		foreach ( $row['products'] as $product ) {
			$off = array_merge( $off, DecorConfig::product( $product['id'] )['off'] );
			$own = self::originals( $product );
			foreach ( $own as $photo ) {
				$meta  = wp_get_attachment_metadata( $photo );
				$small = Picture::TINY === Picture::grade( (int) ( $meta['width'] ?? 0 ), (int) ( $meta['height'] ?? 0 ) );
				$tiny += $small ? 1 : 0;
				if ( $small || in_array( $photo, $photos, true ) ) {
					continue;
				}
				$this->prints[ $photo ] = $this->prints[ $photo ] ?? Picture::fingerprint( $photo );

				$print = $this->prints[ $photo ];
				$first = '' === $print ? 0 : ( $known[ $print ] ?? 0 );
				if ( $first ) { // Cùng một tấm ảnh tải lên nhiều lần: bày một lần là đủ.
					$twins[ $photo ] = $first;
					continue;
				}
				$known[ $print ] = $photo;
				$photos[]        = $photo;
			}
			$of[ $product['id'] ] = array_values( array_intersect( self::once( $own, $twins ), $photos ) );
		}
		foreach ( $twins as $photo => $first ) {
			if ( isset( $chosen['focus'][ $photo ] ) ) {
				$chosen['focus'] += [ $first => $chosen['focus'][ $photo ] ];
			}
		}
		$picked = array_values( array_intersect( self::once( $chosen['photos'], $twins ), $photos ) );
		$images = array_map( 'strval', array_column( $shopee['images'], 'image' ) );
		$auto   = DecorPlan::line( $main['name'], Text::to_plain( $main['short'] . ' ' . $main['description'] ) );

		$row['photos'] = $photos;
		$row['twins']  = $twins;
		$row['off']    = self::once( $off, $twins );
		$row['use']    = $picked ? $picked : array_values( array_diff( $photos, $row['off'], self::besides( $row['products'], $of ) ) );
		$row['use']    = $row['use'] ? $row['use'] : $photos;
		$row['tiny']   = $tiny;
		$row['focus']  = $chosen['focus'];
		$row['line']   = '' !== $chosen['line'] ? $chosen['line'] : $auto;
		$row['auto']   = $auto;
		$row['chosen'] = $chosen;
		$row['name']   = '' !== $chosen['name'] ? $chosen['name'] : DecorPlan::short_name( $main['name'] );

		$row['members'] = self::members( $row['products'], $of );
		if ( $row['members'] ) {
			$row['line'] = GroupSet::line( array_column( $row['members'], 'line' ) );
			$row['name'] = GroupSet::names( array_column( $row['members'], 'short', 'id' ), GroupSet::shared( array_column( $row['members'], 'name' ), DecorPlan::short_name( $row['item']['name'] ) ) )[0];
			foreach ( $row['members'] as $member ) {
				$row['focus'] += $member['focus'];
			}
		}

		$row['using']  = [
			'shopee' => (string) ( array_values( $shopee['decor'] )[0]['style'] ?? '' ),
			'woo'    => (string) ( array_values( $main['decor'] )[0]['style'] ?? '' ),
		];
		$row['others'] = array_values( array_diff( $images, array_map( 'strval', array_keys( $row['pairs'] ) ), $shopee['extras'], array_map( 'strval', array_keys( $shopee['decor'] ) ) ) );
		$row['max']    = ShopLimits::images( $this->settings, $shopee['category_id'] );
		$row['odd']    = ContentSync::ODD === $row['state']['images'];
		$row['skip']   = self::skip( $row, (bool) $picked );
		$row['only']   = self::only( $row, (bool) $picked );
		$row['held']   = self::held( $row, (bool) $picked );
		return $row;
	}

	/**
	 * @param int[]          $photos Photos.
	 * @param array<int,int> $twins  See all().
	 * @return int[] The same photos, each one once.
	 */
	private static function once( array $photos, array $twins ): array {
		$out = [];
		foreach ( $photos as $photo ) {
			$out[] = $twins[ $photo ] ?? $photo;
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Why this product is left out when many are changed together.
	 *
	 * @param array<string,mixed> $row    row() so far.
	 * @param bool                $picked The owner chose the photos of this product.
	 */
	private static function skip( array $row, bool $picked ): string {
		$held = self::held( $row, $picked );
		if ( $picked || '' !== $held ) {
			return $held;
		}
		if ( $row['odd'] ) {
			return 'hai bên không chung ảnh nào, có thể SKU ghép nhầm';
		}
		if ( ContentSync::WIDE === $row['state']['images'] ) {
			return 'bài Shopee bán cả ' . implode( ', ', $row['state']['wide'] ) . ' mà website chưa ghép';
		}
		foreach ( $row['members'] as $member ) {
			if ( ! $member['photos'] ) {
				return 'website chưa có ảnh của ' . $member['short'];
			}
		}
		return '';
	}

	/**
	 * Why a style that puts frames around the photos it finds does not fit this listing. The set with a job for every picture
	 * does: it is made new as a whole, square, and shows every product the listing sells.
	 *
	 * @param array<string,mixed> $row    row() so far.
	 * @param bool                $picked The owner chose the photos of this product.
	 */
	private static function only( array $row, bool $picked ): string {
		if ( $row['photos'] && self::tall( $row ) ) {
			return 'bài Shopee dùng ảnh dọc 3:4, chỉ Bộ 9 Ảnh đổi được cả bộ sang ảnh vuông';
		}
		return ! $picked && count( $row['members'] ) > 1 ? 'một bài Shopee bán ' . count( $row['members'] ) . ' sản phẩm website, cần chọn ảnh hoặc dùng Bộ 9 Ảnh' : '';
	}

	/**
	 * Does the listing show pictures that are not square?
	 *
	 * @param array<string,mixed> $row One of all().
	 */
	public static function tall( array $row ): bool {
		return Picture::SQUARE !== $row['shopee']['ratio'];
	}

	/**
	 * Is this product something sold along with the stones, such as a plain chain? Then it is not one of those to choose from.
	 *
	 * @param array<string,mixed> $main    The product the listing is about.
	 * @param array<string,mixed> $product Another one of the listing.
	 */
	private static function along( array $main, array $product ): bool {
		return DecorPlan::has_stone( $main['name'] ) && ! DecorPlan::has_stone( $product['name'] ) && false === mb_stripos( $product['name'], 'ngọc trai' );
	}

	/**
	 * @param array<int,array<string,mixed>> $products Products of a listing, the main one first.
	 * @param array<int,int[]>               $of       Product => its photos.
	 * @return array<int,array<string,mixed>> Product => id, name, short (its short name), line, photos and focus; [] = there is only one to choose.
	 */
	private static function members( array $products, array $of ): array {
		$out = [];
		foreach ( count( $products ) > 1 ? $products : [] as $product ) {
			if ( self::along( $products[0], $product ) ) {
				continue;
			}
			$chosen = DecorConfig::product( $product['id'] );

			$out[ $product['id'] ] = [
				'id'     => $product['id'],
				'name'   => $product['name'],
				'short'  => '' !== $chosen['name'] ? $chosen['name'] : DecorPlan::short_name( $product['name'] ),
				'line'   => '' !== $chosen['line'] ? $chosen['line'] : DecorPlan::line( $product['name'], Text::to_plain( $product['short'] . ' ' . $product['description'] ) ),
				'photos' => $of[ $product['id'] ],
				'focus'  => $chosen['focus'],
			];
		}
		return count( $out ) > 1 ? $out : [];
	}

	/**
	 * Photos that only show what is sold along with the product.
	 *
	 * @param array<int,array<string,mixed>> $products Products of a listing, the main one first.
	 * @param array<int,int[]>               $of       Product => its photos.
	 * @return int[]
	 */
	private static function besides( array $products, array $of ): array {
		$out  = [];
		$real = [];
		foreach ( $products as $product ) {
			if ( self::along( $products[0], $product ) ) {
				$out = array_merge( $out, $of[ $product['id'] ] );
			} else {
				$real = array_merge( $real, $of[ $product['id'] ] );
			}
		}
		return array_values( array_diff( $out, $real ) );
	}

	/**
	 * The same for the website alone: there a product shows its own photos, whatever the listing on Shopee is linked to.
	 *
	 * @param array<string,mixed> $row    row() so far.
	 * @param bool                $picked The owner chose the photos of this product.
	 */
	private static function held( array $row, bool $picked ): string {
		if ( ! $row['photos'] ) {
			return $row['tiny'] ? 'ảnh trên website nhỏ hơn ' . Picture::MIN_SIDE . ' px' : 'website chưa có ảnh';
		}
		return ! $picked && ContentSync::WAIT === $row['state']['images'] ? 'đang xem ảnh ở nền, chờ ít phút' : '';
	}

	/**
	 * Why this product cannot be changed together with the others on this side, '' = it can.
	 *
	 * @param array<string,mixed> $row    One of every().
	 * @param string              $target One of TARGETS.
	 * @param bool                $nine   It would get a set with a job for every picture, Frames::nine().
	 */
	public static function why_not( array $row, string $target, bool $nine ): string {
		$below = self::below( $row, $target, $nine );
		if ( '' !== $below ) {
			return $below;
		}
		if ( 'woo' === $target || ! empty( $row['web'] ) ) {
			return $row['held'];
		}
		return '' === $row['skip'] && ! $nine ? $row['only'] : $row['skip'];
	}

	/**
	 * Why these pictures would not meet the standard, '' = they do, or nobody asks for it. Unlike why_not() this holds for one
	 * product looked at alone too.
	 *
	 * @param array<string,mixed> $row    One of every().
	 * @param string              $target One of TARGETS.
	 * @param bool                $nine   Frames::nine().
	 */
	public static function below( array $row, string $target, bool $nine ): string {
		if ( ! ( new DecorConfig() )->strict() ) {
			return '';
		}
		if ( ! $nine ) {
			return 'mẫu này chưa theo chuẩn ảnh, chỉ dùng Bộ 9 Ảnh đã duyệt';
		}
		$web    = ! empty( $row['web'] );
		$shopee = 'woo' === $target || $web || ReadySet::of( $row, 'shopee' );
		$woo    = ( 'shopee' === $target && ! $web ) || count( $row['products'] ) > 1 || ReadySet::of( $row, 'woo' );
		return $shopee && $woo ? '' : 'chưa có Bộ 9 Ảnh đã duyệt';
	}

	/**
	 * The photos behind what a product of the website shows now, and those that were added for its pictures only.
	 *
	 * @param array<string,mixed> $product WooCatalog::content() with decor.
	 * @return int[]
	 */
	public static function originals( array $product ): array {
		$out = [];
		foreach ( $product['images'] as $id ) {
			$made = $product['decor'][ $id ] ?? null;
			if ( ! $made || Frames::TRIO !== $made['kind'] ) {
				$out = array_merge( $out, $made ? $made['sources'] : [ $id ] );
			}
		}
		return array_values( array_filter( array_unique( array_merge( $out, PhotoNeeds::added( $product['id'] ), DecorConfig::product( $product['id'] )['known'] ) ), 'wp_attachment_is_image' ) );
	}

	/**
	 * Frames of a style this product can have. Without promises there is no use for a frame with empty places for them.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function kinds( string $style, string $line ): array {
		$out = [];
		foreach ( array_keys( array_diff_key( Frames::KINDS, array_flip( [ Frames::SHOP, Frames::WIDE, Frames::CLEAN ] ) ) ) as $kind ) {
			$frame = Frames::PLAIN === $style ? null : $this->frames->kind( $style, $kind );
			if ( $frame && ( DecorPlan::NO_LINE !== $line || ! $frame['icons'] ) ) {
				$out[ $kind ] = $frame;
			}
		}
		return $out;
	}

	/**
	 * Which photos of a picture are shown whole on white, and which of them were cut out.
	 *
	 * @param int[] $sources Photos.
	 * @param bool  $page    The style stands on a white page. Otherwise a photo fills its window, except a cut-out.
	 * @return array{white?:array<int,array<int,float|int>>,cut?:array<int,string>} See spec().
	 */
	private function on_white( string $style, string $kind, array $sources, bool $page ): array {
		$out = [];
		foreach ( Frames::CLOSE === $kind ? [] : $sources as $i => $photo ) { // Cận cảnh thì phải cắt vào giữa ảnh.
			$cut   = $this->shows_cut( $style, $kind, $photo ) ? $this->cut( $style, $photo ) : null;
			$white = $cut ? $cut['white'] : ( $page ? $this->white( $photo ) : null );
			if ( $white ) {
				$out['white'][ $i ] = $white;
			}
			if ( $cut ) {
				$out['cut'][ $i ] = $cut['hash'];
			}
		}
		return $out;
	}

	/**
	 * Everything needed to draw one picture, and the key by which the same picture is known again.
	 *
	 * @param int[]                                         $sources Photos.
	 * @param array<int,array{0:float,1:float,2:float}> $focus   Photo => centre and zoom.
	 * @param string[]                                      $banner  Words of a banner.
	 * @param array<string,string>                          $more    Words only this picture has.
	 * @return array{key:string,style:string,kind:string,sources:int[],focus:array<int,array{0:float,1:float,2:float}>,texts:array<string,string>,icons:string[],for?:string,white?:array<int,array<int,float|int>>,cut?:array<int,string>}
	 *         for = line whose own drawing is used. By their place in sources: white = whole() of the photos that are shown
	 *         whole, cut = hash of the cut-out that is used instead of the photo.
	 */
	public function spec( string $style, string $kind, array $sources, array $focus, string $line, string $name, array $banner = [], array $more = [] ): array {
		$drawing           = Frames::drawing( $kind, $line, count( $sources ) );
		$frame             = (array) $this->frames->kind( $style, $kind, $drawing );
		$lines             = $this->config->lines()[ $line ] ?? [];
		[ $texts, $icons ] = DecorPlan::words( $frame, Frames::CARE === $kind ? NineSet::promises( $lines ) : $lines, $name, $banner, $more );
		$sources           = array_values( $sources );
		$white             = $this->on_white( $style, $kind, $sources, ! empty( $frame['white'] ) );
		$aims              = [];
		foreach ( $sources as $i => $id ) {
			$aims[] = $focus[ $id ] ?? ( isset( $white['white'][ $i ] ) ? DecorPlan::FOCUS : self::aim( $id, $frame['photos'][ $i ] ?? null ) );
		}
		$spec  = [
			'style'   => $style,
			'kind'    => $kind,
			'sources' => $sources,
			'focus'   => $aims,
			'texts'   => $texts,
			'icons'   => $icons,
		];
		$spec += isset( $frame['for'][ $drawing ] ) ? [ 'for' => $drawing ] : [];
		$spec += $white;
		$files = [];
		foreach ( $spec['sources'] as $i => $id ) {
			$this->found[ $id ] = $this->found[ $id ] ?? Picture::found( $id );
			// Trước 0.35.3 ảnh này ghép từ bản đã nén: đổi khóa để kho ghép lại từ tệp gốc. Ảnh đã tách nền không dùng tới tệp gốc.
			$files[] = PictureLooks::stamp( $id ) . ( $this->found[ $id ] && ! isset( $spec['cut'][ $i ] ) ? ':' . $this->found[ $id ] : '' );
		}
		return [ 'key' => md5( (string) wp_json_encode( [ $spec, Composer::MADE, $this->frames->version( $style, $kind, $drawing ), $files ] ) ) ] + $spec;
	}

	/**
	 * Where to look at a photo that fills its window and that the owner did not aim.
	 *
	 * @param array<string,mixed>|null $slot The window, null = this frame has none for it.
	 * @return array{0:float,1:float,2:float} DecorPlan::focus().
	 */
	private static function aim( int $photo, ?array $slot ): array {
		$box = $slot ? ( PhotoRole::saved( $photo )['box'] ?? null ) : null;
		if ( ! $box ) {
			return DecorPlan::FOCUS;
		}
		$meta = wp_get_attachment_metadata( $photo );
		return DecorPlan::aim( (int) ( $meta['width'] ?? 0 ), (int) ( $meta['height'] ?? 0 ), $box, $slot );
	}

	/**
	 * The photos of the website in the order it would show them: those not chosen for Shopee stay there, further back, unless
	 * the owner said not to use them. Without frames the website gets back what it had.
	 *
	 * @param array<string,mixed> $row One of all().
	 * @return int[]
	 */
	private static function for_woo( array $row, string $style ): array {
		$main = $row['products'][0];
		$own  = self::once( self::originals( $main ), $row['twins'] );
		$off  = array_diff( $row['off'], $row['use'] );
		if ( Frames::PLAIN === $style ) {
			$off = $main['decor'] ? [] : array_diff( $row['chosen']['known'], $main['images'] );
		}
		return array_values( array_unique( array_merge( array_intersect( $row['use'], $own ), array_diff( $own, $off ) ) ) );
	}

	/**
	 * @param array<string,mixed>         $row    One of all().
	 * @param array{trio:bool,frames:bool,old:bool,more?:bool} $wish   DecorPlan::arrange(); more = fill the set up, see nine().
	 * @param int[]                       $photos Photos in order.
	 * @param string                      $side   One of StyleWatch::SIDES.
	 * @return array<int,array<string,mixed>> deco (spec()) or id (a photo as it is). Finished designs with words come last, as they are.
	 *         A set the owner approved (ReadySet) takes the place of the one that would be drawn.
	 */
	private function entries( array $row, string $style, array $wish, array $photos, string $side, int $max ): array {
		$out   = [];
		$lead  = $this->lead( $style, $photos );
		$kinds = $this->kinds( $style, $row['line'] );
		$nine  = $this->frames->nine( $style );
		$ready = $nine ? ReadySet::specs( $row, $style, $side ) : [];
		if ( $ready || ( $nine && 'shopee' === $side && $row['members'] ) ) {
			return array_map(
				static function ( array $spec ): array {
					return [ 'deco' => $spec ];
				},
				$ready ? ( $max ? array_slice( $ready, 0, $max ) : $ready ) : $this->group( $row, $style, $kinds, $max, ! empty( $wish['more'] ) )
			);
		}
		foreach ( $nine ? $this->nine( $row, $style, $lead, $kinds, $side, $max, ! empty( $wish['more'] ) ) : [] as $spec ) {
			$out[] = [ 'deco' => $spec ];
		}
		foreach ( $nine ? [] : DecorPlan::arrange( $lead, $kinds, $wish, $max ) as $step ) {
			$photo = $step['sources'][0];
			$kind  = $step['kind'];
			if ( Frames::CLEAN === $kind && $wish['frames'] && isset( $kinds[ Frames::PHOTO ] ) && count( $lead ) > 1 && CutStore::worded( $photo ) && $this->cuts->of( $photo ) ) {
				$kind = Frames::PHOTO; // Tấm cuối để nguyên là để khách thấy ảnh thật; tấm có chữ thì bản tách nền đẹp hơn.
			}
			$out[] = Frames::CLEAN === $kind ? [ 'id' => $photo ] : [ 'deco' => $this->spec( $style, $kind, $step['sources'], $row['focus'], $row['line'], $row['name'] ) ];
		}
		foreach ( array_diff( $photos, $lead, $this->again( $style, $photos ) ) as $photo ) {
			if ( ! $max || count( $out ) < $max ) {
				$out[] = [ 'id' => $photo ];
			}
		}
		return $out;
	}

	/**
	 * The set with a job for every picture. What there is no material for is left out.
	 *
	 * @param array<string,mixed>               $row    One of all().
	 * @param int[]                             $photos lead().
	 * @param array<string,array<string,mixed>> $kinds  kinds().
	 * @param bool                              $more   Fill it up with other views of the product.
	 * @return array<int,array<string,mixed>> spec() of every picture, in order.
	 */
	private function nine( array $row, string $style, array $photos, array $kinds, string $side, int $max, bool $more ): array {
		$main                = $row['products'][0];
		$again               = array_diff( $this->alike( $photos ), array_slice( $photos, 0, 1 ) );
		$photos              = array_values( array_merge( array_diff( $photos, $again ), $again ) ); // Hai ảnh gần như một thì ảnh sau đứng cuối.
		$roles               = $this->roles( $photos );
		[ $facts, $options ] = $this->facts( $main['id'] );

		$sold  = 'shopee' === $side ? array_column( $row['item']['units'], 'name' ) : null;
		$table = NineSet::table( $facts, $this->config->lines()[ $row['line'] ] ?? [] );
		$close = $this->close( $row, $style, $photos );
		$drop  = array_merge( $table ? [] : [ Frames::SPEC ], array_diff( [ Frames::SIZE, Frames::CHAIN ], NineSet::measures( $main['name'], $options, $sold ) ) );
		$kinds = array_diff_key( $kinds, array_flip( $drop ) );
		$near  = $close ? [ $close['photo'] => $close['at'] ] : [];
		$set   = NineSet::arrange( $photos, $roles, $kinds, $close['photo'] ?? 0, $max );
		if ( $more && $set ) {
			$near += $close ? $this->near( $row, $style, $photos ) : [];
			$cover = $photos[0];
			$set   = NineSet::fill(
				$set,
				$photos,
				$roles,
				$kinds,
				[
					'scene' => $this->cut( $style, $cover ) && ! CutStore::worded( $cover ) && ! $this->white( $cover ),
					'close' => array_keys( $near ),
					'again' => $again,
				],
				$max
			);
		}
		$out = [];
		foreach ( $set as $step ) {
			$kind  = $step['kind'];
			$photo = $step['sources'][0];
			$words = Frames::SPEC === $kind ? $table : ( in_array( $kind, [ Frames::VIEW, Frames::CLOSE ], true ) ? NineSet::caption( $kind, $roles[ $photo ] ?? '', $main['name'], $row['name'], $photo !== ( $close['photo'] ?? 0 ) ) : [] );
			$out[] = $this->spec( $style, $kind, $step['sources'], Frames::CLOSE === $kind ? [ $photo => $near[ $photo ] ] : $row['focus'], $row['line'], $row['name'], [], $words );
		}
		return $out;
	}

	/**
	 * @return array{0:array<int,array{name:string,values:string[]}>,1:string[]} WooCatalog::facts().
	 */
	private function facts( int $product_id ): array {
		$this->facts[ $product_id ] = $this->facts[ $product_id ] ?? WooCatalog::facts( $product_id );
		return $this->facts[ $product_id ];
	}

	/**
	 * The same for a listing that sells several products: GroupSet.
	 *
	 * @param array<string,mixed>               $row   One of all(), with members.
	 * @param array<string,array<string,mixed>> $kinds kinds().
	 * @param bool                              $more  Fill it up with other views of the products.
	 * @return array<int,array<string,mixed>> spec() of every picture, in order.
	 */
	private function group( array $row, string $style, array $kinds, int $max, bool $more ): array {
		$photos  = [];
		$owner   = [];
		$again   = [];
		$facts   = [];
		$options = [];
		$leads   = [];
		foreach ( $row['members'] as $id => $member ) {
			$mine = $this->lead( $style, array_values( array_intersect( $row['use'], $member['photos'] ) ) );
			$free = array_values( array_diff( $mine, $leads ) ); // Ảnh chụp chung hai món đã đứng tên món trước thì món này dùng ảnh kế tiếp.
			$mine = $free ? $free : $mine;
			if ( ! $mine ) {
				continue; // Người quản trị đã bỏ dấu mọi ảnh của món này.
			}
			$leads[]       = $mine[0];
			$photos[ $id ] = $mine;
			$owner        += array_fill_keys( $mine, $id );
			$again         = array_merge( $again, array_diff( $this->alike( $mine ), [ $mine[0] ] ) );
			$known         = $this->facts( $id );
			$facts[ $id ]  = $known[0];
			$options       = array_merge( $options, $known[1] );
		}
		$all    = array_merge( [], ...$photos );
		$roles  = $this->roles( $all );
		$shown  = array_intersect_key( $row['members'], $photos );
		$labels = GroupSet::names( array_column( $shown, 'short', 'id' ), '' )[1];
		$table  = NineSet::table( GroupSet::facts( $facts ), $this->config->lines()[ $row['line'] ] ?? [] );
		$drop   = array_merge( $table ? [] : [ Frames::SPEC ], array_diff( [ Frames::SIZE, Frames::CHAIN ], NineSet::measures( $row['products'][0]['name'], $options, array_column( $row['item']['units'], 'name' ) ) ) );
		$close  = $this->close( $row, $style, $all );
		$out    = [];
		foreach ( GroupSet::arrange( $photos, $roles, array_diff_key( $kinds, array_flip( $drop ) ), $close ? [ $close['photo'] ] : [], $again, $more, $max ) as $step ) {
			$kind   = $step['kind'];
			$photo  = $step['sources'][0];
			$member = $row['members'][ $owner[ $photo ] ];
			$words  = [];
			if ( Frames::SPEC === $kind ) {
				$words = $table;
			} elseif ( Frames::MIX === $kind ) {
				foreach ( $step['sources'] as $i => $id ) {
					$words[ 'm' . $i ] = $labels[ $owner[ $id ] ];
				}
			} elseif ( in_array( $kind, [ Frames::VIEW, Frames::CLOSE ], true ) ) {
				$words = NineSet::caption( $kind, $roles[ $photo ] ?? '', $member['name'], $member['short'] );
			}
			$out[] = $this->spec( $style, $kind, $step['sources'], Frames::CLOSE === $kind && $close ? [ $photo => $close['at'] ] : $row['focus'], $row['line'], $row['name'], [], $words );
		}
		return $out;
	}

	/**
	 * Which part of which photo shows the stone from nearby: what the owner chose, or the first photo of the product alone,
	 * then worn, in which somebody found the stone and that has room to show it in the middle.
	 *
	 * @param array<string,mixed> $row    One of all().
	 * @param int[]               $photos Photos that may be used.
	 * @return array{photo:int,at:array{0:float,1:float,2:float}}|null null = no such picture.
	 */
	public function close( array $row, string $style, array $photos ): ?array {
		$chosen = $row['chosen']['close'];
		if ( DecorConfig::NO_CLOSE === $chosen['photo'] || in_array( $chosen['photo'], $photos, true ) ) {
			return $chosen['photo'] > 0 ? $chosen : null;
		}
		$near  = $this->near( $row, $style, $photos );
		$first = array_key_first( $near );
		return null === $first ? null : [
			'photo' => $first,
			'at'    => $near[ $first ],
		];
	}

	/**
	 * Every photo with enough to see from nearby, the product alone first.
	 *
	 * @param array<string,mixed> $row    One of all().
	 * @param int[]               $photos Photos that may be used.
	 * @return array<int,array{0:float,1:float,2:float}> Photo => which part of it, DecorPlan::focus().
	 */
	private function near( array $row, string $style, array $photos ): array {
		$out  = [];
		$slot = $this->frames->kind( $style, Frames::CLOSE )['photos'][0] ?? null;
		$pair = NineSet::EARRING === NineSet::type( $row['products'][0]['name'] );
		foreach ( $slot ? [ PhotoRole::ITEM, PhotoRole::WORN ] : [] as $role ) {
			foreach ( $photos as $photo ) {
				$known = $role === $this->role( $photo ) && ! CutStore::worded( $photo ) ? PhotoRole::saved( $photo ) : null;
				if ( ! $known || ( $pair && PhotoRole::ITEM === $role && ! NineSet::both( $known['spot'], $known['box'] ) ) ) {
					continue; // Bông tai chưa biết chắc thấy đủ đôi thì không làm: thiếu tấm này còn hơn mất một chiếc.
				}
				$meta = wp_get_attachment_metadata( $photo );
				$at   = NineSet::zoom( (int) ( $meta['width'] ?? 0 ), (int) ( $meta['height'] ?? 0 ), $known['spot'], $known['box'], $slot );
				$at   = $at || $pair || ! $known['box'] ? $at : NineSet::zoom( (int) ( $meta['width'] ?? 0 ), (int) ( $meta['height'] ?? 0 ), $known['spot'], null, $slot );
				if ( $at ) {
					$out[ $photo ] = $at;
				}
			}
		}
		return $out;
	}

	/**
	 * The set there is material for in the photos of a product.
	 *
	 * @param array<string,mixed> $row  One of all().
	 * @param bool                $more With other views of the same photos.
	 * @return array<int,array<string,mixed>> spec() of every picture, in order.
	 */
	public function own( array $row, string $style, bool $more ): array {
		return $row['use'] ? $this->nine( $row, $style, $this->lead( $style, $row['use'] ), $this->kinds( $style, $row['line'] ), 'woo', 0, $more ) : [];
	}

	/**
	 * Every decorated picture this product can need in a style, on either side and however the style is used: the cover and
	 * the picture with three photos as they are planned now, and every single photo in the thin frame. Pictures of a set the
	 * owner approved are not drawn, so they are not among them.
	 *
	 * @param array<string,mixed> $row One of all().
	 * @return array<string,array<string,mixed>> SetStore::slot() => spec(), in the order they are shown.
	 */
	public function set( array $row, string $style ): array {
		$out  = [];
		$wish = $this->usual( $style );
		$both = [
			'shopee' => $row['use'],
			'woo'    => self::for_woo( $row, $style ),
		];
		foreach ( $row['members'] ? array_slice( $both, 0, 1, true ) : $both as $side => $photos ) { // Bài bán nhiều món: mỗi món có bộ ảnh website riêng, xem website().
			foreach ( array_column( $this->entries( $row, $style, $wish, $photos, $side, 0 ), 'deco' ) as $spec ) {
				$out += isset( $spec['ready'] ) ? [] : [ SetStore::slot( $spec ) => $spec ];
			}
			foreach ( isset( $this->kinds( $style, $row['line'] )[ Frames::PHOTO ] ) ? $this->lead( $style, $photos ) : [] as $photo ) {
				$spec = $this->spec( $style, Frames::PHOTO, [ $photo ], $row['focus'], $row['line'], $row['name'] );
				$out += [ SetStore::slot( $spec ) => $spec ];
			}
		}
		return $out;
	}

	/**
	 * What both sides would show in this style.
	 *
	 * @param array<string,mixed>                   $row  One of all().
	 * @param array{trio:bool,frames:bool,old:bool,more?:bool} $wish entries(); old = keep the pictures only Shopee has.
	 * @return array{shopee:array<int,array<string,mixed>>,woo:array<int,array<string,mixed>>,same:array{shopee:bool,woo:bool},left:int,gone:int}
	 *         Entries for SyncWriter: deco (spec()) for a picture to be made, image and url for one Shopee has, id for a file;
	 *         same = nothing would change; left = photos and Shopee pictures there is no room for; gone = Shopee pictures left out by choice.
	 */
	public function plan( array $row, string $style, array $wish ): array {
		$urls  = array_column( $row['shopee']['images'], 'url', 'image' );
		$there = [];
		foreach ( $row['shopee']['decor'] as $image => $made ) {
			$there[ $made['key'] ] = (string) $image;
		}
		// Ảnh gốc plugin đã gửi thì dùng lại. Ảnh shop tự đăng mà trông giống thì chỉ dùng lại khi bỏ khung: giữa các ảnh có khung phải biết chắc nó là ảnh nào, và bản trên website thường nét hơn.
		$copies = self::tall( $row ) && Frames::PLAIN !== $style ? [] : $row['shopee']['copies']; // Ảnh dọc không đứng chung bộ với ảnh vuông.
		foreach ( Frames::PLAIN === $style ? [ $row['pairs'], $copies ] : [ $copies ] as $same ) {
			foreach ( $same as $image => $file ) {
				$file = $row['twins'][ $file ] ?? $file;
				if ( ! isset( $row['shopee']['decor'][ $image ] ) && ! in_array( (string) $image, $row['framed'], true ) ) {
					$there[ 'id' . $file ] = $there[ 'id' . $file ] ?? (string) $image;
				}
			}
		}
		$here = [];
		foreach ( $row['products'][0]['decor'] as $file => $made ) {
			$here[ $made['key'] ] = (int) $file;
		}

		$shopee = [];
		$used   = [];
		foreach ( $this->entries( $row, $style, $wish, $row['use'], 'shopee', $row['max'] ) as $entry ) {
			$image    = $there[ isset( $entry['deco'] ) ? $entry['deco']['key'] : 'id' . $entry['id'] ] ?? '';
			$used     = array_merge( $used, $entry['deco']['sources'] ?? [ $entry['id'] ] );
			$shopee[] = '' !== $image ? [
				'image' => $image,
				'url'   => $urls[ $image ] ?? '',
			] : $entry;
		}
		$room = max( 0, $row['max'] - count( $shopee ) );
		$old  = $wish['old'] && ( ! self::tall( $row ) || Frames::PLAIN === $style ) ? $row['others'] : [];
		foreach ( array_slice( $old, 0, $room ) as $image ) {
			$shopee[] = [
				'image' => $image,
				'url'   => $urls[ $image ] ?? '',
			];
		}
		$woo = $this->entries( $row, $style, $wish, self::for_woo( $row, $style ), 'woo', 0 );
		foreach ( $woo as &$entry ) {
			$file  = isset( $entry['deco'] ) ? ( $here[ $entry['deco']['key'] ] ?? 0 ) : 0;
			$entry = $file ? [ 'id' => $file ] : $entry;
		}
		unset( $entry );
		$ids = static function ( array $list, string $key ): array {
			return array_map(
				static function ( array $entry ) use ( $key ): string {
					return (string) ( $entry[ $key ] ?? '' );
				},
				$list
			);
		};
		// Bỏ khung là trả lại ảnh gốc, không phải dọn ảnh trùng: bên nào chỉ khác vì có ảnh trùng thì để yên.
		$now = [
			'shopee' => array_map( 'strval', array_column( $row['shopee']['images'], 'image' ) ),
			'woo'    => array_map( 'strval', Frames::PLAIN === $style ? self::once( $row['products'][0]['images'], $row['twins'] ) : $row['products'][0]['images'] ),
		];
		foreach ( Frames::PLAIN === $style ? $now['shopee'] : [] as $i => $image ) {
			$file                = $row['pairs'][ $image ] ?? $row['shopee']['copies'][ $image ] ?? 0;
			$now['shopee'][ $i ] = isset( $row['twins'][ $file ] ) ? ( $there[ 'id' . $row['twins'][ $file ] ] ?? $image ) : $image;
		}
		return [
			'shopee' => $shopee,
			'woo'    => $woo,
			'same'   => [
				'shopee' => $ids( $shopee, 'image' ) === ( Frames::PLAIN === $style ? array_values( array_unique( $now['shopee'] ) ) : $now['shopee'] ),
				'woo'    => $ids( $woo, 'id' ) === $now['woo'],
			],
			'left'   => count( array_diff( $row['use'], $used, $this->again( $style, $row['use'] ) ) ) + max( 0, count( $old ) - $room ),
			'gone'   => count( $row['others'] ) - count( $old ),
		];
	}

	/**
	 * What a change of this product would do. A product without a listing of its own only changes on the website.
	 *
	 * @param array<string,mixed>                                                     $row    One of every().
	 * @param array{style:string,wish:array{trio:bool,frames:bool,old:bool,more?:bool},to:string} $choice Style and how it is used, where to.
	 * @return array{0:array<string,mixed>,1:array<string,mixed>,2:string} plan(), want(), and todo, done or skip = has to be looked at alone.
	 */
	public function outlook( array $row, array $choice ): array {
		if ( ! $row['photos'] ) {
			return [ [], [], 'skip' ];
		}
		$to   = empty( $row['web'] ) ? $choice['to'] : 'woo';
		$plan = $this->plan( $row, $choice['style'], $choice['wish'] );
		$want = self::want( $row, $plan, $to ) + ( $this->frames->nine( $choice['style'] ) ? $this->words( $row, $to ) : [] );
		return [ $plan, $want, '' !== self::why_not( $row, $to, $this->frames->nine( $choice['style'] ) ) || ( ! $want && self::shopee_only( $row, $to ) ) ? 'skip' : ( $want ? 'todo' : 'done' ) ];
	}

	/**
	 * Sentences that stop being true when approved illustrations take the place of the photos.
	 *
	 * @param array<string,mixed> $row    One of every().
	 * @param string              $target One of TARGETS.
	 * @return array<string,mixed> Parts for SyncWriter, only those that change.
	 */
	private function words( array $row, string $target ): array {
		$out = [];
		if ( 'woo' !== $target && ReadySet::of( $row, 'shopee' ) ) {
			$text = ReadyWords::shopee( $row['shopee']['text'], $row['line'], max( ShopLimits::declared( $this->settings )['description'], mb_strlen( $row['shopee']['text'] ) ) );
			if ( $text !== $row['shopee']['text'] ) {
				$out['shopee_text'] = [
					'text' => $text,
					'kept' => $row['shopee']['extended'] ? $row['shopee']['kept'] : null,
				];
			}
		}
		if ( 'shopee' !== $target && count( $row['products'] ) < 2 && ReadySet::of( $row, 'woo' ) ) {
			$main = $row['products'][0];
			$text = ReadyWords::woo( $main['description'], $main['name'], $row['line'] );
			if ( $text !== $main['description'] ) {
				$out['woo_text'] = $text;
			}
		}
		return $out;
	}

	/**
	 * Does a side with an approved set still say, in words the plugin does not know, that the shop took the pictures?
	 *
	 * @param array<string,mixed> $row  One of every().
	 * @param array<string,mixed> $want outlook().
	 * @return string[] Names of the sides.
	 */
	public static function still_wrong( array $row, array $want ): array {
		$out = [];
		if ( empty( $row['web'] ) && ReadySet::of( $row, 'shopee' ) && ReadyWords::wrong( $want['shopee_text']['text'] ?? $row['shopee']['text'] ) ) {
			$out[] = 'Shopee';
		}
		if ( count( $row['products'] ) < 2 && ReadySet::of( $row, 'woo' ) && ReadyWords::wrong( $want['woo_text'] ?? $row['products'][0]['description'] ) ) {
			$out[] = 'website';
		}
		return $out;
	}

	/**
	 * Only the website was chosen, but it has several products behind this one listing.
	 *
	 * @param array<string,mixed> $row    One of all().
	 * @param string              $target One of TARGETS.
	 */
	public static function shopee_only( array $row, string $target ): bool {
		return 'woo' === $target && count( $row['products'] ) > 1;
	}

	/**
	 * @param array<string,mixed> $row    One of all().
	 * @param array<string,mixed> $plan   plan().
	 * @param string              $target One of TARGETS.
	 * @return array<string,mixed> What SyncWriter has to write, [] = nothing would change.
	 */
	public static function want( array $row, array $plan, string $target ): array {
		$out = [];
		if ( 'woo' !== $target && $plan['shopee'] && ! $plan['same']['shopee'] ) {
			$out['shopee_images'] = $plan['shopee'];
		}
		if ( 'shopee' !== $target && $plan['woo'] && ! $plan['same']['woo'] && count( $row['products'] ) < 2 ) {
			$out['woo_images'] = $plan['woo'];
		}
		return $out;
	}
}
