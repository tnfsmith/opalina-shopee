<?php
/**
 * "Trang trí" tab of the "Ghép 2 sàn" page: see every product in another style before anything is written, change many
 * at once, adjust one, keep the library of styles, make the banners of the shop.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Admin\Pages;

use Opalina\ShopeeSync\Admin\Html;
use Opalina\ShopeeSync\Admin\ProductLinks;
use Opalina\ShopeeSync\Canva\PhotoJob;
use Opalina\ShopeeSync\Catalog\ContentCompare;
use Opalina\ShopeeSync\Catalog\ContentSync;
use Opalina\ShopeeSync\Catalog\Decor\Composer;
use Opalina\ShopeeSync\Catalog\Decor\CutStore;
use Opalina\ShopeeSync\Catalog\Decor\DecorConfig;
use Opalina\ShopeeSync\Catalog\Decor\DecorPlan;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\DecorStore;
use Opalina\ShopeeSync\Catalog\Decor\Frames;
use Opalina\ShopeeSync\Catalog\Decor\GroupSet;
use Opalina\ShopeeSync\Catalog\Decor\NineSet;
use Opalina\ShopeeSync\Catalog\Decor\PhotoNeeds;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Catalog\Decor\SetStore;
use Opalina\ShopeeSync\Catalog\Decor\StyleWatch;
use Opalina\ShopeeSync\Catalog\DraftRepository;
use Opalina\ShopeeSync\Catalog\ShopLimits;
use Opalina\ShopeeSync\Catalog\Text;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class CatalogDecor {

	const VIEW = 'decor';

	const PARTS = [
		''        => 'Đổi ảnh sản phẩm',
		'renew'   => 'Cập nhật mẫu',
		'make'    => 'AI dựng bộ ảnh',
		'ready'   => 'Bộ ảnh đã duyệt',
		'options' => 'Ảnh phân loại',
		'need'    => 'Bổ sung ảnh',
		'watch'   => 'Theo dõi mẫu',
		'library' => 'Kho mẫu',
		'cover'   => 'Ảnh bìa gian hàng',
		'cuts'    => 'Ảnh tách nền',
		'sets'    => 'Kho ảnh R2',
	];

	const FILTERS = [
		'todo' => 'Cần đổi ảnh',
		'done' => 'Đã đúng mẫu',
		'skip' => 'Phải xem riêng',
	];

	/** Nơi sẽ ghi, đọc giữa câu. */
	const TO = [
		'shopee' => 'trên Shopee',
		'both'   => 'trên Shopee và website',
		'woo'    => 'trên website',
	];

	/** Bộ ảnh chưa đủ, hoặc bài Shopee có ảnh mà website không có, thì làm gì. */
	const OLD = [
		'1' => 'Thêm góc nhìn từ ảnh của sản phẩm',
		'2' => 'Dùng lại ảnh cũ trên Shopee',
		'0' => 'Để trống, bỏ ảnh cũ',
	];

	const ONLY_SHOPEE = 'một bài Shopee bán nhiều sản phẩm website, nên chỉ đổi được ảnh trên Shopee';

	/** Nơi tải ảnh bìa lên bằng tay: Shopee không có API cho phần này. */
	const SELLER_PAGES = [
		'https://banhang.shopee.vn/portal/decoration/?tab=homepage'    => 'Trang chủ shop, máy tính và điện thoại',
		'https://banhang.shopee.vn/portal/decoration/?tab=productPage' => 'Banner ở tab Sản phẩm',
	];

	/** @var Plugin */
	private $plugin;

	/** @var int */
	private $shop_id = 0;

	/** @var DecorRows */
	private $decor;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * The choices in an address or a form.
	 *
	 * @param array<string,mixed> $from  $_GET or $_POST, unslashed.
	 * @param string              $usual Style when none is asked for.
	 * @return array{style:string,wish:array{trio:bool,frames:bool,old:bool,more:bool},to:string}
	 */
	public static function choice( array $from, Frames $frames, string $usual = 'vong' ): array {
		$style = is_string( $from['style'] ?? null ) ? sanitize_key( $from['style'] ) : '';
		$style = $frames->has( $style ) ? $style : $usual;
		$to    = is_string( $from['to'] ?? null ) ? $from['to'] : '';
		if ( 'woo' === $to && '2' === ( $from['old'] ?? '' ) ) {
			unset( $from['old'] ); // Ảnh cũ trên Shopee thì chỉ Shopee dùng lại được.
		}
		return [
			'style' => $style,
			'wish'  => DecorRows::wish( $from, $frames->nine( $style ) ),
			'to'    => isset( DecorRows::TARGETS[ $to ] ) ? $to : 'shopee',
		];
	}

	/**
	 * A product only the website has can only be changed there.
	 *
	 * @param array{style:string,wish:array{trio:bool,frames:bool,old:bool,more:bool},to:string} $choice choice().
	 * @param array<string,mixed>                                             $row    DecorRows row.
	 * @return array{style:string,wish:array{trio:bool,frames:bool,old:bool,more:bool},to:string}
	 */
	public static function fit( array $choice, array $row ): array {
		return empty( $row['web'] ) ? $choice : [ 'to' => 'woo' ] + $choice;
	}

	/**
	 * @param array{style:string,wish:array{trio:bool,frames:bool,old:bool,more:bool},to:string} $choice choice().
	 * @return array<string,string> For an address or hidden fields.
	 */
	public static function args( array $choice ): array {
		return [
			'style'  => $choice['style'],
			'trio'   => $choice['wish']['trio'] ? '1' : '0',
			'frames' => $choice['wish']['frames'] ? '1' : '0',
			'old'    => $choice['wish']['more'] ? '1' : ( $choice['wish']['old'] ? '2' : '0' ),
			'to'     => $choice['to'],
		];
	}

	/**
	 * @param array<string,scalar> $args Query args.
	 */
	public static function url( array $args = [] ): string {
		return Html::url( CatalogPage::SLUG, [ 'view' => self::VIEW ] + $args );
	}

	/**
	 * @param array<string,string> $args args().
	 */
	public static function item_url( int $item_id, array $args = [] ): string {
		return self::url( [ 'item' => $item_id ] + $args );
	}

	/**
	 * @param array<int,array<string,mixed>> $drafts DraftRepository::all().
	 */
	public function render( int $shop_id, array $drafts ): void {
		$this->shop_id = $shop_id;
		$this->decor   = new DecorRows( $shop_id, $this->plugin->settings() );
		$part          = CatalogPage::param( 'part' );
		$part          = isset( self::PARTS[ $part ] ) ? $part : '';
		$problem       = Composer::problem();
		echo '<p class="opl-parts">';
		$late = array_sum( StyleWatch::late() );
		foreach ( self::PARTS as $slug => $label ) {
			$label .= 'renew' === $slug && $late ? ' (' . $late . ')' : '';
			echo '<a class="button' . ( $slug === $part ? ' button-primary" aria-current="page' : '' ) . '" href="' . esc_url( self::url( '' === $slug ? [] : [ 'part' => $slug ] ) ) . '">' . esc_html( $label ) . '</a> ';
		}
		echo '</p>';
		if ( '' !== $problem ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $problem ) . '</p></div>';
		}
		$this->data(); // decor.js không chạy gì khi trang thiếu phần này, kể cả ô tải tệp.
		if ( 'options' === $part ) {
			( new DecorOptions( $this->plugin, $shop_id ) )->render();
			return;
		}
		$rows = $this->decor->all();
		$more = $this->decor->website( $rows );
		$this->look( $rows + $more );
		$state = [];
		foreach ( $drafts as $draft ) {
			if ( DraftRepository::DECOR === $draft['direction'] ) {
				$state[ (int) $draft['source_id'] ] = $draft;
			}
		}
		$usual  = (string) ( array_keys( self::used( $rows ) )[0] ?? 'vong' );
		$usual  = $this->decor->frames->has( $usual ) ? $usual : 'vong';
		$goal   = $this->decor->config->goals( $this->decor->frames )[ 'woo' === CatalogPage::param( 'to' ) ? 'woo' : 'shopee' ];
		$choice = self::choice( (array) wp_unslash( $_GET ), $this->decor->frames, '' !== $goal ? $goal : $usual ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc.
		$item   = (int) CatalogPage::param( 'item' );
		if ( 'library' === $part ) {
			$this->library( $rows, DecorRows::alone( $rows ) + $more );
		} elseif ( 'cover' === $part ) {
			$this->covers( $rows + $more, $choice );
		} elseif ( 'watch' === $part ) {
			$busy = array_keys( array_column( $state, 'state', 'source_id' ), DraftRepository::WAIT, true );
			( new DecorWatch( $this->plugin, $this->decor ) )->render( $rows + $more, array_map( 'intval', $busy ), $usual, $shop_id );
		} elseif ( 'renew' === $part ) {
			( new DecorRenew( $this->plugin, $this->decor, $this ) )->render( $rows + $more, $state, $shop_id );
		} elseif ( 'ready' === $part ) {
			( new DecorReady( $this->plugin, $this->decor, $this ) )->render( $rows, $more, $state );
		} elseif ( 'make' === $part ) {
			( new DecorMake( $this->plugin, $this->decor ) )->render( $rows + $more, $item );
		} elseif ( 'need' === $part ) {
			( new DecorNeeds( $this->decor ) )->render( $rows + $more, $shop_id );
		} elseif ( 'cuts' === $part ) {
			( new DecorCuts( $this->plugin, $this->decor ) )->render( $rows + $more );
		} elseif ( 'sets' === $part ) {
			( new DecorSets( $this->plugin, $this->decor ) )->render( $rows + $more, $item, $choice['style'] );
		} elseif ( $item ) {
			$this->item( $item, ( $rows + $more )[ $item ] ?? null, $choice, ( new DraftRepository() )->with_told( array_intersect_key( $state, [ $item => 1 ] ) )[ $item ] ?? null );
		} else {
			$this->products( DecorRows::on( $choice['to'], $rows, $more ), $choice, $state, count( $more ) );
		}
	}

	/**
	 * Pictures nobody has looked at yet: have it done now, whichever tab was opened first.
	 *
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 */
	private function look( array $rows ): void {
		$wait = array_filter(
			$rows,
			static function ( array $row ): bool {
				return ContentSync::WAIT === $row['state']['images'];
			}
		);
		if ( ! $wait || '' !== $this->plugin->sync_blocker() || ! array_sum( ( new ContentCompare( $this->shop_id ) )->pending() ) ) {
			return;
		}
		$this->plugin->scheduler()->run_soon( Scheduler::H_CATALOG );
		echo '<div class="notice notice-info inline" data-opl-refresh="20"><p>Đang xem ảnh của ' . count( $wait ) . ' sản phẩm ở nền. Trang tự tải lại; có thể đóng trang.</p></div>';
	}

	/** What the page script needs to draw every frame. */
	private function data(): void {
		$styles = [];
		foreach ( $this->decor->frames->styles() as $id => $style ) {
			$styles[ $id ] = [
				'own'   => isset( $style['own'] ) ? (string) wp_get_attachment_image_url( $style['own'], 'large' ) : '',
				'files' => $this->decor->frames->files( (string) $id ),
				'kinds' => $style['kinds'],
			];
		}
		$open = DecorCovers::opened( CatalogPage::param( 'cover' ) );
		foreach ( 'cover' === CatalogPage::param( 'part' ) ? Frames::covers() : [] as $id => $cover ) {
			foreach ( $id === $open ? Frames::shots( $cover ) : [ 1 => [ 'kinds' => array_intersect_key( $cover['kinds'], [ Frames::WIDE => 1 ] ) ] ] as $shot => $one ) { // Bộ không mở chỉ hiện banner ngang thứ nhất ở thẻ chọn.
				$styles[ Frames::cover_key( (string) $id, $shot ) ] = [
					'own'   => '',
					'files' => 'bia',
					'kinds' => $one['kinds'],
				];
			}
		}
		$data = [
			'base'   => OPL_SHOPEE_URL . 'assets/frames/',
			'v'      => OPL_SHOPEE_VERSION,
			'icons'  => array_keys( Frames::ICONS ),
			'styles' => $styles,
		];
		echo '<script type="application/json" id="opl-decor-data">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON với < và & đã mã hóa.
	}

	/**
	 * @param array<int,array<string,mixed>> $rows DecorRows::all(), or the products of the website when $side is "woo".
	 * @param string                         $side shopee or woo.
	 * @return array<string,int> Style => number of products that show it there, the most used first.
	 */
	private static function used( array $rows, string $side = 'shopee' ): array {
		$out = array_count_values( Text::filled( array_column( array_column( $rows, 'using' ), $side ) ) );
		arsort( $out );
		return $out;
	}

	/** The style that goes with this time of the year. */
	public static function season( int $month ): string {
		return [
			1  => 'xuan',
			2  => 'xuan',
			3  => 'lua',
			9  => 'dem',
			10 => 'lua',
			11 => 'dem',
			12 => 'dem',
		][ $month ] ?? 'vong';
	}

	/* ---------- Hình xem trước ---------- */

	/**
	 * A picture as it will look, drawn by the browser: nothing is made on the server yet.
	 *
	 * @param array<string,mixed> $spec DecorRows::spec().
	 */
	private function preview( array $spec, string $size = 'medium' ): string {
		$frame  = $this->decor->frames->kind( $spec['style'], $spec['kind'], $spec['for'] ?? '' );
		$photos = [];
		foreach ( $spec['sources'] as $i => $id ) {
			$photos[] = array_merge( [ $id, isset( $spec['cut'][ $i ] ) ? $this->decor->cuts->link( $id, true ) : (string) wp_get_attachment_image_url( $id, Frames::CLOSE === $spec['kind'] ? 'large' : $size ) ], $spec['focus'][ $i ], array_filter( [ $spec['white'][ $i ] ?? null ] ) );
		}
		$data = [
			's' => $spec['style'],
			'k' => $spec['kind'],
			'l' => $spec['for'] ?? '',
			'p' => $photos,
			't' => (object) $spec['texts'],
			'i' => $spec['icons'],
		];
		return '<span class="opl-deco" role="img" aria-label="' . esc_attr( ( Frames::KINDS[ $spec['kind'] ] ?? '' ) . ' theo mẫu ' . $this->decor->frames->name( $spec['style'] ) ) . '" style="aspect-ratio:' . (int) ( $frame['w'] ?? 1 ) . '/' . (int) ( $frame['h'] ?? 1 ) . '" data-opl-deco="' . esc_attr( (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) ) . '"></span>';
	}

	/**
	 * One picture of a plan, also for DecorRenew.
	 *
	 * @param array<string,mixed> $entry DecorRows::plan() entry.
	 */
	public function picture( array $entry, string $size = 'medium' ): void {
		if ( isset( $entry['deco']['ready'] ) ) {
			$this->approved( $entry['deco'], $size );
			return;
		}
		if ( isset( $entry['deco'] ) ) {
			echo $this->preview( $entry['deco'], $size ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã mã hóa trong preview().
			return;
		}
		$file = (int) ( $entry['id'] ?? 0 );
		$full = $file ? (string) wp_get_attachment_image_url( $file, 'large' ) : (string) $entry['url'];
		CatalogContent::picture( $file ? (string) wp_get_attachment_image_url( $file, $size ) : CatalogContent::shopee_thumb( $full ), $full );
	}

	/**
	 * A picture of an approved set: the file the website has already, or the one in the bucket.
	 *
	 * @param array<string,mixed> $spec ReadySet::specs().
	 */
	private function approved( array $spec, string $size ): void {
		[ $id, $slot ] = $spec['ready'];
		$file          = ReadySet::all()[ $id ][ $slot ] ?? null;
		$there         = DecorStore::attachment( $spec['key'] );
		$link          = $there ? (string) wp_get_attachment_image_url( $there, $size ) : ( $file ? ( new SetStore() )->link( $file ) : '' );
		$what          = 'Ảnh đã duyệt ' . ReadySet::number( $slot ) . ', ' . ( ReadySet::SLOTS[ $slot ][1] ?? '' );
		echo '' !== $link ? '<img src="' . esc_url( $link ) . '" alt="' . esc_attr( $what ) . '" title="' . esc_attr( $what ) . '" loading="lazy" referrerpolicy="no-referrer">' : '<span class="opl-deco-grid__none">chưa mở được</span>';
	}

	/**
	 * @param array<int,array<string,mixed>> $list Entries of a plan.
	 */
	private function strip( string $side, array $list ): void {
		echo '<div class="opl-strip"><span class="opl-strip__side">' . esc_html( $side ) . '</span><ol>';
		foreach ( $list as $entry ) {
			echo '<li>';
			$this->picture( $entry );
			echo '</li>';
		}
		echo $list ? '' : '<li class="opl-strip__none">chưa có ảnh</li>';
		echo '</ol></div>';
	}

	/**
	 * @param int[] $ids Files.
	 * @return array<int,array{id:int}>
	 */
	private static function files( array $ids ): array {
		return array_map(
			static function ( int $id ): array {
				return [ 'id' => $id ];
			},
			$ids
		);
	}

	/**
	 * The styles as pictures to choose from, on a real photo.
	 *
	 * @param array<string,mixed>|null $row    Product to show them on.
	 * @param array<string,int>        $used   used().
	 * @param callable                 $target fn( string $style ): string, address.
	 * @param bool                     $plain  Offer "no frame" too.
	 */
	private function styles( ?array $row, string $current, array $used, callable $target, string $kind = Frames::COVER, bool $plain = true ): void {
		$season = self::season( (int) wp_date( 'n' ) );
		$list   = $this->decor->frames->styles() + ( $plain ? [ Frames::PLAIN => [ 'when' => 'Ảnh thật, không trang trí' ] ] : [] );
		echo '<ul class="opl-styles">';
		foreach ( $list as $id => $style ) {
			if ( Frames::PLAIN !== $id && ! isset( $style['kinds'][ $kind ] ) ) {
				continue;
			}
			echo '<li><a class="opl-style' . ( $id === $current ? ' is-on" aria-current="true' : '' ) . '" href="' . esc_url( $target( $id ) ) . '">';
			if ( $row ) {
				$photo = [ (int) $this->decor->lead( (string) $id, $row['use'] )[0] ];
				$this->picture( Frames::PLAIN === $id ? [ 'id' => $photo[0] ] : [ 'deco' => $this->decor->spec( $id, $kind, $photo, $row['focus'], $row['line'], $row['name'] ) ] );
			}
			echo '<strong>' . esc_html( $this->decor->frames->name( $id ) ) . '</strong><small>' . esc_html( (string) $style['when'] ) . '</small>';
			echo '<span>' . ( $season === $id ? wp_kses_post( Html::badge( 'Hợp dịp này', 'ok' ) ) . ' ' : '' ) . ( isset( $used[ $id ] ) ? wp_kses_post( Html::badge( (int) $used[ $id ] . ' sản phẩm đang dùng', 'info' ) ) : '' ) . '</span></a></li>';
		}
		echo '</ul>';
	}

	/**
	 * @param array<string,string> $args Fields.
	 */
	public static function hidden( array $args ): void {
		foreach ( $args as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
	}

	/**
	 * How the chosen style is used.
	 *
	 * @param array{style:string,wish:array{trio:bool,frames:bool,old:bool,more:bool},to:string} $choice choice().
	 * @param array<string,string>                                            $keep   Other query args.
	 * @param bool                                                            $web    Only the website can be changed.
	 */
	private function options( array $choice, array $keep, bool $web = false ): void {
		$args = self::args( $choice );
		$nine = $this->decor->frames->nine( $choice['style'] );
		echo '<form method="get" class="opl-filter opl-decor__options">';
		self::hidden(
			[
				'page'  => CatalogPage::SLUG,
				'view'  => self::VIEW,
				'style' => $choice['style'],
			] + $keep
		);
		foreach ( [
			'frames' => [
				'Ảnh chi tiết',
				[
					'1' => 'Khung mỏng, tấm cuối để nguyên',
					'0' => 'Để nguyên hết',
				],
			],
			'trio'   => [
				'Ảnh ghép ba góc',
				[
					'1' => 'Có, đặt ở vị trí thứ hai',
					'0' => 'Không',
				],
			],
			'old'    => $nine ? [
				'Khi chưa đủ ' . NineSet::WHOLE . ' ảnh',
				'woo' === $choice['to'] ? array_diff_key( self::OLD, [ '2' => 1 ] ) : self::OLD,
			] : [
				'Ảnh chỉ có trên Shopee',
				[
					'1' => 'Giữ, xếp sau ảnh mới',
					'0' => 'Bỏ khỏi bài',
				],
			],
			'to'     => [ 'Ghi vào', DecorRows::TARGETS ],
		] as $name => [ $label, $values ] ) {
			if ( ( ( Frames::PLAIN === $choice['style'] || $nine ) && in_array( $name, [ 'frames', 'trio' ], true ) ) || ( 'woo' === $choice['to'] && ! $nine && 'old' === $name ) || ( $web && 'to' === $name ) ) {
				continue;
			}
			echo '<label>' . esc_html( $label ) . ' <select name="' . esc_attr( $name ) . '" data-opl-submit="1">';
			foreach ( $values as $value => $text ) {
				echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $args[ $name ], (string) $value, false ) . '>' . esc_html( $text ) . '</option>';
			}
			echo '</select></label> ';
		}
		echo '<noscript>';
		submit_button( 'Xem', 'secondary', '', false );
		echo '</noscript></form>';
		if ( 'shopee' !== $choice['to'] && Frames::PLAIN !== $choice['style'] ) {
			echo '<p class="notice notice-warning inline opl-decor__warn">Google Mua sắm không nhận ảnh có khung, logo hoặc chữ. Nếu website đang chạy Google Mua sắm thì nên chọn "Chỉ Shopee". Ảnh gốc trên website luôn được giữ trong Thư viện.</p>';
		}
	}

	/**
	 * The style stands on a white page, but no photo of this product does, or none was cut out for a style that shows those.
	 *
	 * @param array<string,mixed> $row DecorRows row.
	 */
	private function lacks_white( array $row, string $style ): bool {
		return $row['use'] && ! ( $this->decor->frames->nine( $style ) && ReadySet::whole( $row ) ) && $this->decor->wants_white( $style ) && ! $this->decor->whole( $style, (int) $this->decor->lead( $style, $row['use'] )[0] );
	}

	/** How to get the best out of a style on a white page. */
	private function white_tip( string $style, string $what ): void {
		if ( $this->decor->frames->cuts( $style ) ) {
			echo '<p class="notice notice-info inline opl-decor__warn">' . esc_html( $what ) . ' Tải ảnh đã tách nền lên ở <a href="' . esc_url( self::url( [ 'part' => 'cuts' ] ) ) . '">Ảnh tách nền</a>.</p>';
			return;
		}
		echo '<p class="notice notice-info inline opl-decor__warn">' . esc_html( $what ) . ' Muốn món hàng nằm trên nền trắng trơn thì thêm vào sản phẩm trên website một ảnh chụp nền trắng, hoặc ảnh PNG đã tách nền. Plugin tự nhận ra, đặt làm ảnh đại diện của mẫu này và không cắt mất phần nào.</p>';
	}

	/* ---------- Đổi ảnh nhiều sản phẩm ---------- */

	/**
	 * @param array<int,array<string,mixed>> $rows   DecorRows::all() with kind (DecorRows::outlook()).
	 * @return array<int,array<string,mixed>>
	 */
	public static function filter( array $rows, string $show, string $search ): array {
		return array_filter(
			$rows,
			static function ( array $row ) use ( $show, $search ): bool {
				$text = $row['item']['id'] . ' ' . $row['item']['name'] . ' ' . implode( ' ', array_column( $row['item']['units'], 'sku' ) );
				foreach ( $row['products'] as $product ) {
					$text .= ' ' . $product['id'] . ' ' . $product['name'] . ' ' . $product['sku'];
				}
				return ( '' === $show || $show === $row['kind'] ) && Text::finds( $search, $text );
			}
		);
	}

	/**
	 * @param array<int,array<string,mixed>>                                  $rows   DecorRows::all().
	 * @param array{style:string,wish:array{trio:bool,frames:bool,old:bool,more:bool},to:string} $choice choice().
	 * @param array<int,array<string,mixed>>                                  $state  Item => its draft.
	 * @param int                                                             $more   Products that can only be changed on the website.
	 */
	private function products( array $rows, array $choice, array $state, int $more ): void {
		$args = self::args( $choice );
		$name = $this->decor->frames->name( $choice['style'] );
		$busy = count( array_keys( array_column( $state, 'state' ), DraftRepository::WAIT, true ) );
		foreach ( $rows as $id => &$row ) {
			[ $row['plan'], $row['want'], $row['kind'] ] = $this->decor->outlook( $row, $choice );
			$row['busy']                                 = DraftRepository::WAIT === ( $state[ $id ]['state'] ?? '' );
			$row['unseen']                               = PhotoJob::holds( $this->decor->frames, $this->plugin->ai(), $row, $choice['style'] );
		}
		unset( $row );
		$counts = array_count_values( array_column( $rows, 'kind' ) );
		$show   = CatalogPage::param( 'show' );
		$show   = isset( self::FILTERS[ $show ] ) ? $show : '';
		$search = CatalogPage::param( 's' );
		$found  = self::filter( $rows, $show, $search );
		$list   = CatalogPage::slice( $found );
		$ready  = count( self::changeable( $found ) );
		$sample = current(
			array_filter(
				$rows,
				static function ( array $row ): bool {
					return $row['photos'] && '' === $row['skip'];
				}
			)
		);

		if ( $busy ) {
			echo '<div class="notice notice-info inline" data-opl-refresh="15"><p><strong>Đang đổi ảnh ở nền, còn ' . (int) $busy . ' sản phẩm.</strong> Mỗi sản phẩm mất khoảng nửa phút. Trang tự tải lại; có thể đóng trang.</p></div>';
		}
		echo '<div class="opl-card"><h2>1. Chọn mẫu</h2>';
		$this->styles(
			$sample ? $sample : null,
			$choice['style'],
			self::used( $rows, 'woo' === $choice['to'] ? 'woo' : 'shopee' ),
			static function ( string $style ) use ( $args, $show, $search ): string {
				return CatalogPage::list_url(
					[
						'view'  => self::VIEW,
						'style' => $style,
					] + $args + array_filter(
						[
							'show' => $show,
							's'    => $search,
						]
					)
				);
			}
		);
		$this->options( $choice, [] );
		if ( $this->decor->frames->nine( $choice['style'] ) ) {
			echo '<p class="description">Mỗi ảnh của bộ này trả lời một câu khách hay hỏi, nên plugin cần biết ảnh nào là người thật đang đeo, ảnh nào chụp trong hộp, viên đá nằm ở đâu. AI xem ảnh giúp việc đó; bấm "Chỉnh ảnh" ở từng sản phẩm để sửa lại. Thiếu ảnh cho ô nào thì bỏ ô đó.</p>';
			( new DecorCuts( $this->plugin, $this->decor ) )->reader( $rows );
		}
		$lack = 0;
		$with = 0;
		foreach ( $rows as $row ) {
			$with += $row['use'] ? 1 : 0;
			$lack += $this->lacks_white( $row, $choice['style'] ) ? 1 : 0;
		}
		if ( $lack ) {
			$this->white_tip( $choice['style'], $lack . ' trên ' . $with . ' sản phẩm chưa có ' . ( $this->decor->frames->cuts( $choice['style'] ) ? 'ảnh tách nền' : 'ảnh nền trắng' ) . ', nên ảnh đại diện vẫn thấy cảnh chụp phía sau.' );
		}
		echo '</div>';

		echo '<div class="opl-card"><h2>2. Xem trước rồi đổi ảnh</h2>';
		echo '<p>Bảng dưới cho thấy từng sản phẩm <strong>sau khi đổi sang ' . esc_html( $name ) . '</strong>. Chưa có gì được ghi cho tới khi bấm nút. Ảnh gốc không bao giờ bị sửa, nên đổi qua đổi lại bao nhiêu lần cũng được. Tối đa ' . (int) ShopLimits::declared( $this->plugin->settings() )['images'] . ' ảnh mỗi sản phẩm Shopee (<a href="' . esc_url( SettingsPage::tab_url( SettingsPage::SYNC ) ) . '#opl-limits">đổi mức này</a>).</p>';
		if ( $more && 'shopee' === $choice['to'] ) {
			echo '<p class="opl-muted">Còn ' . (int) $more . ' sản phẩm website không có bài Shopee riêng. Chọn <strong>Ghi vào: Chỉ website</strong> hoặc <strong>Cả Shopee và website</strong> ở trên để đổi ảnh cho cả các sản phẩm đó.</p>';
		}
		$options = [ '' => 'Tất cả (' . count( $rows ) . ')' ];
		foreach ( self::FILTERS as $key => $label ) {
			$options[ $key ] = $label . ' (' . ( $counts[ $key ] ?? 0 ) . ')';
		}
		CatalogPage::filter_bar( self::VIEW, 'show', $options, $show, $search, $args );

		Html::form_start( 'opl_shopee_decor_apply' );
		self::hidden(
			$args + [
				'show' => $show,
				's'    => $search,
			]
		);
		$this->buttons( $ready, $name, self::TO[ $choice['to'] ] );
		CatalogPage::top_pager( $list );
		echo '<table class="widefat striped opl-catalog opl-decor"><thead><tr><td class="check-column"><input type="checkbox" aria-label="Đánh dấu mọi dòng đang hiện"></td><th>Sản phẩm</th><th>Ảnh đang có và sau khi đổi</th><th>Tình trạng</th></tr></thead><tbody>';
		ProductLinks::prime( array_merge( [], ...array_map( [ self::class, 'product_ids' ], $list['rows'] ) ) );
		$state = ( new DraftRepository() )->with_told( array_intersect_key( $state, $list['rows'] ) );
		foreach ( $list['rows'] as $id => $row ) {
			$this->row( (int) $id, $row, $choice, $state[ (int) $id ] ?? null );
		}
		if ( ! $list['rows'] ) {
			echo '<tr><td colspan="4">' . ( $rows ? 'Không có sản phẩm nào khớp bộ lọc.' : ( 'woo' === $choice['to'] ? 'Website chưa có sản phẩm nào.' : 'Chưa có sản phẩm nào có ở cả hai sàn. Ghép SKU ở tab So sánh 2 sàn trước.' ) ) . '</td></tr>';
		}
		echo '</tbody></table><div class="tablenav">';
		CatalogPage::pager( $list );
		echo '</div></form></div>';
	}

	/**
	 * @param array<string,mixed> $row Row.
	 * @return int[]
	 */
	private static function product_ids( array $row ): array {
		return array_column( $row['products'], 'id' );
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Rows with kind, busy and unseen.
	 * @return array<int,array<string,mixed>> Those the button for all of them changes.
	 */
	public static function changeable( array $rows ): array {
		return array_filter(
			$rows,
			static function ( array $row ): bool {
				return 'todo' === $row['kind'] && empty( $row['busy'] ) && empty( $row['unseen'] );
			}
		);
	}

	private function buttons( int $ready, string $name, string $to ): void {
		$blocked = '' !== Composer::problem() || '' !== $this->plugin->sync_blocker();
		$sure    = static function ( string $what, string $does ): string {
			return ' onclick="return confirm(\'' . esc_js( $does . ' ' . $what . '?' ) . '\');"';
		};
		echo '<div class="opl-actions opl-decor__go"><button type="submit" class="button button-primary button-hero" name="go" value="all"' . disabled( $blocked || ! $ready, true, false ) . $sure( $ready . ' sản phẩm ' . $to . ' sang ' . $name, 'Đổi ảnh' ) . '>Đổi cả ' . (int) $ready . ' sản phẩm sang ' . esc_html( $name ) . '</button> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $sure đã mã hóa.
		echo '<button type="submit" class="button" name="go" value="rows"' . disabled( $blocked, true, false ) . $sure( 'các dòng đã đánh dấu ' . $to . ' sang ' . $name, 'Đổi ảnh' ) . '>Chỉ đổi các dòng đã đánh dấu</button> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- như trên.
		echo '<button type="submit" class="button" name="go" value="before"' . $sure( 'của các dòng đã đánh dấu về như trước lần trang trí đầu tiên', 'Đưa ảnh' ) . '>Đưa các dòng đã đánh dấu về ảnh trước khi trang trí</button></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- như trên.
	}

	/**
	 * @param array<string,mixed>                                             $row    Row with plan, want and kind.
	 * @param array{style:string,wish:array{trio:bool,frames:bool,old:bool,more:bool},to:string} $choice choice().
	 * @param array<string,mixed>|null                                        $draft  Its last change.
	 */
	public function row( int $item_id, array $row, array $choice, ?array $draft ): void {
		$main   = $row['products'][0];
		$choice = self::fit( $choice, $row );
		$open   = self::item_url( $item_id, self::args( $choice ) );
		echo '<tr><th class="check-column"><input type="checkbox" name="rows[]" value="' . (int) $item_id . '"' . disabled( $row['busy'], true, false ) . ' aria-label="Đánh dấu sản phẩm này"></th><td class="opl-content__name"><a href="' . esc_url( $open ) . '"><strong>' . esc_html( $main['name'] ) . '</strong></a>';
		echo wp_kses_post( ProductLinks::both( $this->shop_id, (int) $row['item']['id'], self::product_ids( $row ), $row['item']['status'] ) ) . '</td><td class="opl-content__strips">';
		if ( 'woo' !== $choice['to'] ) {
			$this->strip( 'Shopee', $row['shopee']['images'] );
			if ( isset( $row['want']['shopee_images'] ) ) {
				$this->strip( 'Shopee sau khi đổi', $row['want']['shopee_images'] );
			}
		}
		if ( 'shopee' !== $choice['to'] ) {
			$this->strip( 'Website', self::files( $main['images'] ) );
			if ( isset( $row['want']['woo_images'] ) ) {
				$this->strip( 'Website sau khi đổi', $row['want']['woo_images'] );
			}
		}
		echo '</td><td class="opl-todo">';
		$this->verdict( $row, $choice, $draft );
		echo '<a class="button' . ( 'skip' === $row['kind'] ? ' button-primary' : '' ) . '" href="' . esc_url( $open ) . '">Chỉnh ảnh</a></td></tr>';
	}

	/**
	 * @param array<string,mixed>                                             $row    Row with plan, want and kind.
	 * @param array{style:string,wish:array{trio:bool,frames:bool,old:bool,more:bool},to:string} $choice choice().
	 * @param array<string,mixed>|null                                        $draft  Its last change.
	 */
	private function verdict( array $row, array $choice, ?array $draft ): void {
		$lines = [];
		$now   = array_filter( array_unique( array_intersect_key( $row['using'], 'both' === $choice['to'] ? $row['using'] : [ $choice['to'] => 1 ] ) ) );
		if ( 'skip' === $row['kind'] ) {
			$why     = DecorRows::why_not( $row, $choice['to'], $this->decor->frames->nine( $choice['style'] ) );
			$lines[] = [ 'Phải xem riêng', 'warn', '' !== $why ? $why : self::ONLY_SHOPEE ];
		} elseif ( 'done' === $row['kind'] ) {
			$lines[] = [ 'Đã đúng mẫu này', 'ok', '' ];
		}
		foreach ( $this->decor->frames->nine( $choice['style'] ) ? $this->finished( $row, $choice['to'] ) : [] as $line ) {
			$lines[] = $line;
		}
		if ( ! empty( $row['unseen'] ) ) {
			$lines[] = [ 'Chờ AI xem ảnh', 'warn', 'đổi lúc này có thể thiếu tấm cận cảnh, nên nút đổi tất cả chưa tính sản phẩm này' ];
		}
		if ( $now && 'done' !== $row['kind'] ) {
			$newer   = [ $choice['style'] ] === array_values( $now ) ? self::newer( $row['want'] ) : 0;
			$lines[] = [ 'Đang dùng ' . implode( ', ', array_map( [ $this->decor->frames, 'name' ], $now ) ), 'info', $newer ? 'có ' . $newer . ' ảnh mới hơn ảnh đang đăng' : '' ];
		}
		if ( ! empty( $row['plan']['left'] ) && 'woo' !== $choice['to'] ) {
			$lines[] = [ $row['plan']['left'] . ' ảnh không đủ chỗ', 'muted', 'Shopee nhận tối đa ' . $row['max'] . ' ảnh' ];
		}
		if ( ! empty( $row['plan']['gone'] ) && isset( $row['want']['shopee_images'] ) ) {
			$lines[] = [ 'Bỏ ' . $row['plan']['gone'] . ' ảnh cũ', 'warn', 'chỉ có trên Shopee, đưa về được bằng nút "ảnh trước khi trang trí"' ];
		}
		if ( $row['tiny'] ) {
			$lines[] = [ $row['tiny'] . ' ảnh quá nhỏ', 'muted', 'không dùng để trang trí' ];
		}
		if ( count( $row['members'] ) > 1 && 'woo' !== $choice['to'] ) {
			$lines[] = [ 'Bán ' . count( $row['members'] ) . ' sản phẩm website', 'info', implode( ', ', GroupSet::names( array_column( $row['members'], 'short', 'id' ), '' )[1] ) ];
		}
		if ( $row['twins'] ) {
			$lines[] = [ count( $row['twins'] ) . ' ảnh trùng', 'muted', 'một tấm tải lên nhiều lần, chỉ dùng một lần' ];
		}
		if ( $this->lacks_white( $row, $choice['style'] ) ) {
			$lines[] = [ $this->decor->frames->cuts( $choice['style'] ) ? 'Chưa có ảnh tách nền' : 'Chưa có ảnh nền trắng', 'muted', 'ảnh đại diện vẫn thấy cảnh chụp' ];
		}
		if ( DecorPlan::mixed_up( $row['chosen']['line'], $row['auto'] ) ) {
			$lines[] = [ 'Xem lại cam kết', 'bad', 'tên là ' . DecorConfig::LINES[ $row['auto'] ][0] . ' mà đang chọn cam kết của ' . DecorConfig::LINES[ $row['chosen']['line'] ][0] . ', nên giấy kiểm định trong ảnh sẽ sai' ];
		}
		if ( DecorPlan::NO_LINE === $row['line'] && Frames::PLAIN !== $choice['style'] ) {
			$lines[] = [ 'Không viết cam kết', 'muted', 'tên và bài không nói rõ chất liệu' ];
		}
		echo $lines ? '<ul class="opl-issues">' : '';
		foreach ( $lines as $line ) {
			echo '<li>' . wp_kses_post( Html::badge( $line[0], $line[1] ) ) . ( '' !== $line[2] ? ' <small class="opl-muted">' . esc_html( $line[2] ) . '</small>' : '' ) . '</li>';
		}
		echo $lines ? '</ul>' : '';
		if ( $draft ) {
			echo '<p><a href="' . esc_url( CatalogPage::draft_url( (int) $draft['id'] ) ) . '">Lần đổi gần nhất</a> ' . wp_kses_post( CatalogPage::state( $draft ) ) . ( '' !== (string) $draft['error'] ? '<br><small class="opl-bad">' . esc_html( (string) $draft['error'] ) . '</small>' : '' ) . '</p>';
		}
	}

	/**
	 * What to know about the set the owner approved for this product.
	 *
	 * @param array<string,mixed> $row Row with want.
	 * @param string              $to  One of DecorRows::TARGETS.
	 * @return array<int,array{0:string,1:string,2:string}> Lines of verdict().
	 */
	public function finished( array $row, string $to ): array {
		$out   = [];
		$sides = array_filter(
			[
				'Shopee'  => 'woo' !== $to && empty( $row['web'] ) && ReadySet::of( $row, 'shopee' ),
				'website' => 'shopee' !== $to && count( $row['products'] ) < 2 && ReadySet::of( $row, 'woo' ),
			]
		);
		if ( ! $sides ) {
			return [];
		}
		$out[] = [ 'Bộ ảnh đã duyệt', 'ok', implode( ', ', array_keys( $sides ) ) . ' dùng đúng các tệp này, plugin không ghép lại' ];
		$texts = array_filter(
			[
				'Shopee'  => isset( $row['want']['shopee_text'] ),
				'website' => isset( $row['want']['woo_text'] ),
			]
		);
		if ( $texts ) {
			$out[] = [ 'Sửa câu nói về ảnh', 'info', 'bài trên ' . implode( ' và ', array_keys( $texts ) ) . ' đang ghi ảnh do shop tự chụp. Câu đó đổi thành "ảnh minh họa, dựng theo mẫu thật", phần còn lại của bài giữ nguyên' ];
		}
		foreach ( array_intersect( DecorRows::still_wrong( $row, $row['want'] ), array_keys( $sides ) ) as $side ) {
			$out[] = [ 'Xem lại lời văn', 'warn', 'bài trên ' . $side . ' còn chữ "tự chụp" hoặc "không dùng ảnh dựng" ở câu plugin không biết, cần sửa tay' ];
		}
		return $out;
	}

	/**
	 * How many pictures of a set that is used already would be made again: the style was drawn better since, or a photo changed.
	 *
	 * @param array<string,mixed> $want DecorRows::want().
	 */
	public static function newer( array $want ): int {
		$most = 0;
		foreach ( array_intersect_key( $want, array_flip( [ 'shopee_images', 'woo_images' ] ) ) as $list ) {
			$most = max( $most, count( array_filter( array_column( $list, 'deco' ) ) ) );
		}
		return $most;
	}

	/* ---------- Một sản phẩm ---------- */

	/**
	 * @param array<string,mixed>|null                                        $row    DecorRows row.
	 * @param array{style:string,wish:array{trio:bool,frames:bool,old:bool,more:bool},to:string} $choice choice().
	 * @param array<string,mixed>|null                                        $draft  Its last change.
	 */
	private function item( int $item_id, ?array $row, array $choice, ?array $draft ): void {
		$choice = self::fit( $choice, (array) $row );
		$args   = self::args( $choice );
		echo '<p><a href="' . esc_url( self::url( $args ) ) . '">← Mọi sản phẩm</a></p>';
		if ( ! $row ) {
			echo '<div class="opl-empty"><h2>Không còn sản phẩm này</h2><p>Sản phẩm đã bị xóa, hoặc bài Shopee chưa ghép SKU với sản phẩm nào trên website. Ghép ở Shopee Sync → Ghép 2 sàn → tab So sánh 2 sàn.</p></div>';
			return;
		}
		$main                                        = $row['products'][0];
		$row['busy']                                 = $draft && DraftRepository::WAIT === $draft['state'];
		[ $row['plan'], $row['want'], $row['kind'] ] = $this->decor->outlook( $row, $choice );
		$row['unseen']                               = PhotoJob::holds( $this->decor->frames, $this->plugin->ai(), $row, $choice['style'] );
		echo '<div class="opl-card"' . ( $row['busy'] ? ' data-opl-refresh="8"' : '' ) . '><h2>' . esc_html( $main['name'] ) . '</h2><p>' . wp_kses_post( ProductLinks::both( $this->shop_id, (int) $row['item']['id'], self::product_ids( $row ), $row['item']['status'] ) ) . '</p>';
		if ( ! empty( $row['web'] ) ) {
			echo '<p class="opl-muted">' . ( $row['item']['id'] ? 'Bài Shopee trên bán nhiều sản phẩm website cùng lúc, nên ở đây chỉ đổi ảnh của riêng sản phẩm này trên website.' : 'Sản phẩm này chưa có bài Shopee, nên chỉ đổi ảnh trên website.' ) . '</p>';
		}
		if ( ! $row['photos'] ) {
			echo '<p class="opl-bad">' . esc_html( ucfirst( $row['skip'] ) ) . '. Thêm ảnh lớn hơn cho sản phẩm trên website trước.</p></div>';
			return;
		}
		$this->verdict( $row, $choice, $draft );
		if ( $row['odd'] ) {
			echo '<div class="notice notice-error inline"><p>Hai bên không chung ảnh nào. Kiểm tra SKU có ghép nhầm hai sản phẩm khác nhau không, trước khi đưa ảnh website lên bài Shopee này.</p></div>';
		}
		$this->styles(
			$row,
			$choice['style'],
			[],
			static function ( string $style ) use ( $item_id, $args ): string {
				return self::item_url( $item_id, [ 'style' => $style ] + $args );
			}
		);
		$this->options( $choice, [ 'item' => (string) $item_id ], ! empty( $row['web'] ) );
		if ( $this->lacks_white( $row, $choice['style'] ) ) {
			$this->white_tip( $choice['style'], $this->decor->frames->cuts( $choice['style'] ) ? 'Sản phẩm này chưa có ảnh tách nền.' : 'Sản phẩm này chưa có ảnh nền trắng.' );
		} elseif ( $this->decor->frames->cuts( $choice['style'] ) ) {
			echo '<p class="description">Mẫu này lấy ảnh tách nền đầu tiên làm ảnh đại diện. Ảnh nào chưa tách nền thì dùng ảnh gốc.</p>';
		} elseif ( $this->decor->wants_white( $choice['style'] ) ) {
			echo '<p class="description">Mẫu này lấy ảnh nền trắng đầu tiên làm ảnh đại diện, dù ảnh đó đứng sau trong danh sách.</p>';
		}
		$nine = $this->decor->frames->nine( $choice['style'] );
		$done = $nine && ReadySet::whole( $row );
		if ( $done ) {
			echo '<p class="notice notice-info inline opl-decor__warn">Sản phẩm này có <a href="' . esc_url( self::url( [ 'part' => 'ready' ] ) ) . '">bộ ảnh đã duyệt</a>, Bộ 9 Ảnh dùng đúng bộ đó. Các mục chọn ảnh và chữ bên dưới chỉ dùng cho mẫu khác.</p>';
		} elseif ( $nine && $row['members'] ) {
			echo '<p class="description">Bài này bán ' . count( $row['members'] ) . ' sản phẩm website. Bộ ảnh lấy ảnh của từng sản phẩm, có một tấm bày mọi mẫu kèm tên để khách chọn. Tên trên ảnh là phần chung của các tên, giấy kiểm định ghi theo từng loại đá.</p>';
		} elseif ( $nine ) {
			$this->nine( $row, $choice['style'] );
		}
		echo '</div>';

		Html::form_start( 'opl_shopee_decor_item' );
		self::hidden( [ 'item' => (string) $item_id ] + $args );
		foreach ( [
			'shopee' => 'Shopee',
			'woo'    => 'Website',
		] as $side => $label ) {
			if ( ! in_array( $choice['to'], [ $side, 'both' ], true ) ) {
				continue;
			}
			echo '<div class="opl-card"><h2>' . esc_html( $label ) . ' sau khi đổi: ' . count( $row['plan'][ $side ] ) . ' ảnh</h2><ol class="opl-deco-grid">';
			foreach ( $row['plan'][ $side ] as $i => $entry ) {
				echo '<li>';
				$this->picture( $entry, 'large' );
				echo '<small>' . (int) ( $i + 1 ) . '. ' . esc_html( isset( $entry['deco']['ready'] ) ? ReadySet::SLOTS[ $entry['deco']['ready'][1] ][1] : ( isset( $entry['deco'] ) ? Frames::KINDS[ $entry['deco']['kind'] ] : ( isset( $entry['id'] ) ? 'Ảnh gốc' : 'Ảnh đang có trên Shopee' ) ) );
				if ( isset( $entry['deco'] ) ) {
					echo ' · <a target="_blank" rel="noopener" href="' . esc_url( $this->picture_url( $item_id, $args + [ 'side' => $side ], $i ) ) . '">Xem ảnh thật</a>';
				}
				echo '</small></li>';
			}
			echo '</ol></div>';
		}
		$this->photos( $row, $nine );
		if ( $nine && ! $done ) {
			$this->close( $row, $choice['style'] );
		}
		$this->texts( $row );
		echo '<p class="opl-draft__go"><button type="submit" class="button" name="go" value="save">Lưu và xem lại</button> <button type="submit" class="button button-primary" name="go" value="apply"' . disabled( $row['busy'], true, false ) . ' onclick="return confirm(\'Lưu và đổi ảnh sản phẩm này?\');">Lưu và đổi ảnh</button></p></form>';
	}

	/**
	 * @param array<string,string> $args Choices.
	 */
	private function picture_url( int $item_id, array $args, int $at ): string {
		return wp_nonce_url(
			add_query_arg(
				[
					'action' => 'opl_shopee_decor_picture',
					'item'   => $item_id,
					'at'     => $at,
				] + $args,
				admin_url( 'admin-post.php' )
			),
			'opl_shopee_decor_picture'
		);
	}

	/**
	 * What the set with a job for every picture still lacks.
	 *
	 * @param array<string,mixed> $row DecorRows row with its plan.
	 */
	private function nine( array $row, string $style ): void {
		$need = PhotoNeeds::of( $this->decor, $row, $style );
		$lack = $need['facts'];
		foreach ( $need['places'] as $place ) {
			$lack[] = PhotoNeeds::PLACES[ $place ][0] . ': ' . mb_strtolower( mb_substr( PhotoNeeds::PLACES[ $place ][1], 0, 1 ) ) . mb_substr( PhotoNeeds::PLACES[ $place ][1], 1 ) . '.';
		}
		if ( $lack && ( $need['have'] < NineSet::WHOLE || $need['facts'] ) ) {
			echo '<div class="opl-decor__lack"><p><strong>Ảnh và dữ liệu có sẵn đủ cho ' . (int) $need['have'] . ' trên ' . (int) NineSet::WHOLE . ' tấm.</strong>' . ( $need['full'] > $need['have'] ? ' Thêm góc nhìn từ chính các ảnh này thì được ' . (int) $need['full'] . ' tấm.' : '' ) . ' Muốn bộ ảnh đẹp hơn thì bổ sung:</p><ul>';
			foreach ( $lack as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
			echo '</ul><p><a class="button" href="' . esc_url(
				self::url(
					[
						'part' => 'need',
						's'    => $row['products'][0]['id'],
					]
				)
			) . '">Bổ sung ảnh cho sản phẩm này</a></p></div>';
		}
		( new DecorCuts( $this->plugin, $this->decor ) )->reader( [ $row ] );
	}

	/**
	 * Which photo shows the stone from nearby, and which part of it.
	 *
	 * @param array<string,mixed> $row DecorRows row.
	 */
	private function close( array $row, string $style ): void {
		$photos = $this->decor->lead( $style, $row['use'] );
		$now    = $this->decor->close( $row, $style, $photos );
		$chosen = $row['chosen']['close']['photo'];
		$names  = [
			0                     => $now && ! $chosen ? 'Tự chọn (đang là ảnh #' . $now['photo'] . ')' : 'Tự chọn theo ảnh AI đã xem',
			DecorConfig::NO_CLOSE => 'Không làm ảnh này',
		];
		foreach ( $photos as $id ) {
			$names[ $id ] = 'Ảnh #' . $id . ' · ' . PhotoRole::LABELS[ $this->decor->role( $id ) ];
		}
		echo '<div class="opl-card"><h2>Cận cảnh</h2><p>Kéo để viên đá nằm giữa và chiếm gần nửa khung; hình xem trước ở trên đổi theo ngay. Đổi sang ảnh khác thì bấm "Lưu và xem lại".</p><p><label>Lấy từ <select name="close[photo]">';
		foreach ( $names as $id => $label ) {
			echo '<option value="' . (int) $id . '"' . selected( $chosen, $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label></p>';
		self::sliders( 'close[at]', $now['photo'] ?? 0, $now['at'] ?? [ 50.0, 50.0, 2.0 ], true );
		echo '</div>';
	}

	/**
	 * Photos to use, their order, and which part of each one is shown.
	 *
	 * @param array<string,mixed> $row  DecorRows row.
	 * @param bool                $nine Every picture has its own job: say what the photos show.
	 */
	private function photos( array $row, bool $nine ): void {
		$list = array_merge( $row['use'], array_diff( $row['photos'], $row['use'] ) );
		echo '<div class="opl-card"><h2>Ảnh gốc: chọn, xếp thứ tự, canh giữa</h2><p>' . ( $nine ? 'Ảnh tách nền đầu tiên là ảnh đại diện. Mỗi ảnh cho thấy gì thì chọn đúng ở ô bên dưới ảnh: bộ ảnh xếp theo đó.' : 'Tấm đầu tiên là ảnh đại diện, ba tấm đầu vào ảnh ghép.' ) . ' Kéo thanh trượt để món trang sức nằm giữa khung; hình xem trước đổi theo ngay. Mã <strong>#</strong> trên mỗi ảnh là mã trong Thư viện, trùng với mã ở mục Cận cảnh.' . ( count( $row['products'] ) < 2 ? ' Bỏ dấu <strong>Dùng ảnh này</strong> thì cả Shopee và website thôi dùng ảnh đó; tệp vẫn ở trong Thư viện, đánh dấu lại lúc nào cũng được.' : '' ) . ( $row['twins'] ? ' Website có ' . count( $row['twins'] ) . ' tệp trùng với ảnh khác của sản phẩm nên không bày lại ở đây.' : '' ) . '</p>';
		echo '<ol class="opl-pics" data-opl-pics="' . (int) max( $row['max'], count( $list ) ) . '">';
		foreach ( $list as $i => $id ) {
			$on    = in_array( $id, $row['use'], true );
			$focus = $row['focus'][ $id ] ?? DecorPlan::FOCUS;
			$full  = (string) wp_get_attachment_image_url( $id, 'full' );
			echo '<li class="opl-pic' . ( $on ? '' : ' is-off' ) . '"><div class="opl-pic__image"><a href="' . esc_url( $full ) . '" target="_blank" rel="noopener noreferrer" title="Mở ảnh lớn">';
			CatalogContent::picture( (string) wp_get_attachment_image_url( $id, 'medium' ), $full );
			echo '</a><span class="opl-pic__role">' . esc_html( ! $on ? 'Không dùng' : ( $i ? 'Ảnh ' . ( $i + 1 ) : 'Ảnh bìa' ) ) . '</span><span class="opl-pic__role is-id">#' . (int) $id . '</span>' . ( $this->decor->cuts->of( $id ) ? '<span class="opl-pic__role is-low">Có ảnh tách nền</span>' : ( $this->decor->white( $id ) ? '<span class="opl-pic__role is-low">Nền trắng</span>' : '' ) ) . '</div>';
			if ( CutStore::worded( $id ) ) {
				echo '<small>' . ( $this->decor->cuts->of( $id ) ? 'Ảnh có chữ: mẫu dùng bản tách nền.' : 'Ảnh có chữ: không lồng khung, đứng cuối.' ) . '</small>';
			}
			echo '<div class="opl-pic__move"><button type="button" class="button button-small" data-opl-move="-1" aria-label="Đưa ảnh lên trước">←</button><input type="number" min="1" max="99" name="pos[' . (int) $id . ']" value="' . (int) ( $i + 1 ) . '" aria-label="Thứ tự của ảnh"><button type="button" class="button button-small" data-opl-move="1" aria-label="Đưa ảnh ra sau">→</button></div>';
			echo '<label><input type="checkbox" name="on[]" value="' . (int) $id . '"' . checked( $on, true, false ) . '> Dùng ảnh này</label>';
			if ( $nine ) {
				$this->role( $id );
			}
			self::sliders( 'focus[' . $id . ']', $id, $focus );
			echo '</li>';
		}
		echo '</ol></div>';
	}

	/** What one photo shows: chosen by the owner, seen by the AI, or guessed. */
	private function role( int $photo ): void {
		$saved = PhotoRole::saved( $photo );
		$mine  = $saved && PhotoRole::ME === $saved['by'] ? $saved['role'] : '';
		echo '<label class="opl-pic__shows">Ảnh cho thấy <select name="role[' . (int) $photo . ']"><option value="">' . esc_html( $mine ? 'Để plugin tự nhận' : PhotoRole::LABELS[ $this->decor->role( $photo ) ] . ( $saved ? ' (AI nhận)' : ' (đoán)' ) ) . '</option>';
		foreach ( PhotoRole::LABELS as $role => $label ) {
			echo '<option value="' . esc_attr( $role ) . '"' . selected( $mine, $role, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
	}

	/**
	 * @param array{0:float,1:float,2:float} $focus Centre and zoom.
	 * @param bool                           $close For the picture from nearby only.
	 */
	private static function sliders( string $name, int $photo, array $focus, bool $close = false ): void {
		echo '<div class="opl-focus" data-opl-focus="' . (int) $photo . '"' . ( $close ? ' data-opl-close="1"' : '' ) . '>';
		foreach ( [
			[ 'Ngang', 0, 100, 1 ],
			[ 'Dọc', 0, 100, 1 ],
			[ 'Phóng', 1, DecorPlan::MAX_ZOOM, 0.05 ],
		] as $i => [ $label, $min, $max, $step ] ) {
			echo '<label>' . esc_html( $label ) . ' <input type="range" name="' . esc_attr( $name ) . '[' . (int) $i . ']" min="' . esc_attr( (string) $min ) . '" max="' . esc_attr( (string) $max ) . '" step="' . esc_attr( (string) $step ) . '" value="' . esc_attr( (string) $focus[ $i ] ) . '"></label>';
		}
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $row DecorRows row.
	 */
	private function texts( array $row ): void {
		$main  = $row['products'][0];
		$lines = $this->decor->config->lines();
		$said  = static function ( string $line ) use ( $lines ): string {
			return isset( $lines[ $line ] ) ? DecorConfig::LINES[ $line ][0] . ': ' . implode( ', ', array_map( [ self::class, 'words' ], $lines[ $line ] ) ) : 'Không viết cam kết';
		};
		echo '<div class="opl-card"><h2>Chữ trên ảnh</h2><table class="form-table"><tbody>';
		echo '<tr><th scope="row"><label for="opl-line">Cam kết</label></th><td><select id="opl-line" name="line" class="opl-wide"><option value="">' . esc_html( 'Tự chọn theo tên (' . $said( $row['auto'] ) . ')' ) . '</option>';
		foreach ( array_merge( array_diff( array_keys( $lines ), [ DecorConfig::MIXED ] ), [ DecorPlan::NO_LINE ] ) as $line ) {
			echo '<option value="' . esc_attr( $line ) . '"' . selected( $row['chosen']['line'], $line, false ) . '>' . esc_html( $said( $line ) ) . '</option>';
		}
		echo '</select><p class="description">Sửa lời cam kết dùng chung ở <a href="' . esc_url( self::url( [ 'part' => 'library' ] ) ) . '#opl-lines">Kho mẫu</a>. Chỉ chọn cam kết đúng với món hàng này.</p></td></tr>';
		echo '<tr><th scope="row"><label for="opl-short">Tên ngắn trên ảnh</label></th><td><input type="text" class="large-text" id="opl-short" name="name" maxlength="' . (int) DecorConfig::MAX_NAME . '" value="' . esc_attr( $row['chosen']['name'] ) . '" placeholder="' . esc_attr( DecorPlan::short_name( $main['name'] ) ) . '"><p class="description">' . ( $row['members'] ? 'Hai ô này là của riêng sản phẩm chính. Ảnh của cả bài Shopee ghi "' . esc_html( $row['name'] ) . '".' : 'Để trống thì lấy phần đầu của tên trên website.' ) . '</p></td></tr></tbody></table></div>';
	}

	/**
	 * @param array{0:string,1:string,2:string} $pair Promise.
	 */
	private static function words( array $pair ): string {
		return trim( $pair[1] . ' ' . $pair[2] );
	}

	/* ---------- Kho mẫu ---------- */

	/**
	 * @param array<int,array<string,mixed>> $rows DecorRows::all().
	 * @param array<int,array<string,mixed>> $site Every product of the website once.
	 */
	private function library( array $rows, array $site ): void {
		$used   = self::used( $rows );
		$there  = self::used( $site, 'woo' );
		$sample = null;
		foreach ( $rows as $row ) {
			if ( count( $row['use'] ) >= 3 && '' === $row['skip'] && ! $row['members'] && DecorPlan::NO_LINE !== $row['line'] ) {
				$sample = $row;
				break;
			}
		}
		$sample = $sample ?? current( array_filter( $rows, [ self::class, 'has_photos' ] ) );
		$season = self::season( (int) wp_date( 'n' ) );
		$late   = StyleWatch::saved()['old'];
		echo '<p>Mỗi mẫu có đủ ảnh đại diện, ảnh chi tiết, ảnh ghép, ảnh bìa shop và banner, dùng chung cho Shopee và website. Đổi mẫu theo dịp, ảnh gốc luôn được giữ.</p>';
		$strict = $this->decor->config->strict();
		if ( $strict ) {
			echo '<p class="notice notice-info inline opl-decor__warn">Đang bật <strong>Chỉ nhận ảnh theo chuẩn</strong>: sản phẩm chỉ dùng <a href="' . esc_url( self::url( [ 'part' => 'ready' ] ) ) . '">Bộ ảnh đã duyệt</a>. Các mẫu ghi "Chưa theo chuẩn" còn dùng để làm ảnh bìa gian hàng.</p>';
		}
		echo '<div class="opl-library">';
		foreach ( $this->decor->frames->styles() as $id => $style ) {
			echo '<div class="opl-card"><h2>' . esc_html( $style['name'] ) . ' ' . ( $season === $id ? wp_kses_post( Html::badge( 'Hợp dịp này', 'ok' ) ) . ' ' : '' ) . wp_kses_post( Html::badge( isset( $used[ $id ] ) || isset( $there[ $id ] ) ? ( $used[ $id ] ?? 0 ) . ' bài Shopee, ' . ( $there[ $id ] ?? 0 ) . ' sản phẩm website đang dùng' : 'Chưa dùng', isset( $used[ $id ] ) || isset( $there[ $id ] ) ? 'info' : 'muted' ) ) . ( $strict ? ' ' . wp_kses_post( $this->decor->frames->nine( (string) $id ) ? Html::badge( 'Mẫu chuẩn, dùng bộ đã duyệt', 'ok' ) : Html::badge( 'Chưa theo chuẩn', 'warn' ) ) : '' ) . '</h2>';
			echo '<p><strong>Dùng cho:</strong> ' . esc_html( '' !== $style['when'] ? $style['when'] : 'mọi dịp' ) . ( '' !== $style['about'] ? '. ' . esc_html( $style['about'] ) : '' ) . '</p>';
			$old = array_filter( [ 'trên Shopee' => (int) ( $late['shopee'][ $id ] ?? 0 ), 'trên website' => (int) ( $late['woo'][ $id ] ?? 0 ) ] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- một dòng dễ đọc hơn.
			if ( $old ) {
				$said = [];
				foreach ( $old as $where => $products ) {
					$said[] = $products . ' sản phẩm ' . $where;
				}
				echo '<p class="notice notice-warning inline opl-decor__warn">Còn ' . esc_html( implode( ', ', $said ) ) . ' đăng ảnh theo bản vẽ cũ của mẫu này. <a href="' . esc_url( self::url( [ 'part' => 'renew' ] ) ) . '">Cập nhật mẫu</a></p>';
			}
			if ( $sample ) {
				echo '<div class="opl-library__pictures">';
				foreach ( $this->samples( (string) $id, $rows, $sample ) as $spec ) {
					echo $this->preview( $spec ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã mã hóa trong preview().
				}
				echo '</div>';
			}
			echo '<div class="opl-actions">';
			if ( ! $strict || $this->decor->frames->nine( (string) $id ) ) {
				echo '<a class="button button-primary" href="' . esc_url( self::url( [ 'style' => $id ] ) ) . '">Dùng mẫu này cho sản phẩm</a> ';
			}
			if ( isset( $style['own'] ) ) {
				Html::form_start( 'opl_shopee_decor_frame', 'opl-inline' );
				echo '<input type="hidden" name="frame" value="' . esc_attr( $id ) . '"><button type="submit" class="button" name="go" value="delete" onclick="return confirm(\'Bỏ khung này khỏi kho? Ảnh đã đăng vẫn giữ nguyên.\');">Bỏ khỏi kho</button></form>';
			} else {
				echo '<a class="button" href="' . esc_url(
					self::url(
						[
							'part'  => 'cover',
							'style' => $id,
						]
					)
				) . '">Làm ảnh bìa gian hàng</a>';
			}
			echo '</div></div>';
		}
		echo '</div>';
		$this->own_form();
		$this->lines_form();
	}

	/**
	 * Pictures that show what a style looks like.
	 *
	 * @param array<int,array<string,mixed>> $rows   DecorRows::all().
	 * @param array<string,mixed>            $sample Product to show it on.
	 * @return array<int,array<string,mixed>> DecorRows::spec().
	 */
	private function samples( string $id, array $rows, array $sample ): array {
		$out = [];
		if ( $this->decor->frames->nine( $id ) ) { // Bày trên món có đủ ảnh nhất, để thấy được nhiều ô nhất.
			$kinds = 0;
			foreach ( array_filter( $rows, [ self::class, 'has_photos' ] ) as $row ) {
				$set  = $this->decor->set( $row, $id );
				$many = count( array_unique( array_column( $set, 'kind' ) ) );
				if ( $many > $kinds ) {
					$kinds = $many;
					$out   = $set;
				}
			}
			return array_slice( array_values( $out ), 0, ShopLimits::declared( $this->plugin->settings() )['images'] );
		}
		$use = $this->decor->lead( $id, $sample['use'] );
		foreach ( array_intersect( [ Frames::COVER, Frames::PHOTO, Frames::TRIO ], array_keys( $this->decor->frames->styles()[ $id ]['kinds'] ) ) as $kind ) {
			$photos = Frames::TRIO === $kind ? array_pad( array_slice( $use, 0, 3 ), 3, $use[0] ) : [ $use[ Frames::PHOTO === $kind ? min( 1, count( $use ) - 1 ) : 0 ] ];
			$out[]  = $this->decor->spec( $id, $kind, $photos, $sample['focus'], $sample['line'], $sample['name'] );
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $row Row.
	 */
	private static function has_photos( array $row ): bool {
		return (bool) $row['photos'];
	}

	private function own_form(): void {
		echo '<div class="opl-card"><h2>Thêm khung của riêng mình</h2><p>Khung thiết kế ở Canva hay Photoshop dùng được cho ảnh đại diện. Xuất tệp <strong>PNG nền trong</strong>, vuông, nên 2000×2000 px (ít nhất 1200×1200), chừa trong suốt phần đặt ảnh ở giữa (từ 40% diện tích, theo quy định của Shopee).</p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="opl_shopee_decor_frame">';
		wp_nonce_field( 'opl_shopee_decor_frame' );
		echo '<p><label>Tên khung <input type="text" name="name" maxlength="40" required></label> <label>Dùng cho dịp <input type="text" name="when" maxlength="80" placeholder="Ví dụ: Sinh nhật shop"></label> <input type="file" name="file" accept="image/png,image/webp" required aria-label="Tệp khung"> <button type="submit" class="button" name="go" value="add">Thêm vào kho</button></p></form></div>';
	}

	private function lines_form(): void {
		echo '<div class="opl-card" id="opl-lines"><h2>Lời cam kết trên ảnh</h2><p>Plugin chọn dòng theo loại đá có trong tên sản phẩm. Chỉ viết điều shop làm đúng với mọi sản phẩm của dòng đó. Đổi lời xong, ảnh đã đăng chỉ thay khi bấm đổi ảnh lại.</p>';
		Html::form_start( 'opl_shopee_decor_lines' );
		echo '<table class="widefat striped opl-lines"><thead><tr><th>Dòng hàng</th><th>Cam kết 1</th><th>Cam kết 2</th><th>Cam kết 3</th></tr></thead><tbody>';
		foreach ( $this->decor->config->lines() as $id => $pairs ) {
			echo '<tr><th scope="row">' . esc_html( DecorConfig::LINES[ $id ][0] ) . '</th>';
			foreach ( $pairs as $i => $pair ) {
				$name = 'lines[' . $id . '][' . $i . ']';
				echo '<td><select name="' . esc_attr( $name ) . '[0]" aria-label="Biểu tượng">';
				foreach ( Frames::ICONS as $icon => $label ) {
					echo '<option value="' . esc_attr( $icon ) . '"' . selected( $pair[0], $icon, false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '</select>';
				foreach ( [
					1 => 'Dòng trên',
					2 => 'Dòng dưới',
				] as $at => $label ) {
					echo '<input type="text" name="' . esc_attr( $name ) . '[' . (int) $at . ']" value="' . esc_attr( $pair[ $at ] ) . '" maxlength="' . (int) DecorConfig::MAX_WORDS . '" aria-label="' . esc_attr( $label ) . '">';
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		submit_button( 'Lưu lời cam kết' );
		echo '</form></div>';
	}

	/* ---------- Ảnh bìa gian hàng ---------- */

	/**
	 * The ready-made covers, or one product in the frame of a style.
	 *
	 * @param array<int,array<string,mixed>>                                  $rows   DecorRows::all().
	 * @param array{style:string,wish:array{trio:bool,frames:bool,old:bool,more:bool},to:string} $choice choice().
	 */
	private function covers( array $rows, array $choice ): void {
		$one = '' !== CatalogPage::param( 'style' ) || '' !== CatalogPage::param( 'item' );
		echo '<p class="opl-parts">';
		foreach ( [
			[ ! $one, self::url( [ 'part' => 'cover' ] ), 'Bộ ảnh làm sẵn, nhiều sản phẩm' ],
			[
				$one,
				self::url(
					[
						'part'  => 'cover',
						'style' => $choice['style'],
					]
				),
				'Tự làm với một sản phẩm',
			],
		] as [ $on, $url, $label ] ) {
			echo '<a class="button' . ( $on ? ' button-primary" aria-current="page' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a> ';
		}
		echo '</p>';
		if ( $one ) {
			$this->cover( $rows, $choice );
			return;
		}
		( new DecorCovers( $this->decor->config ) )->render( CatalogPage::param( 'cover' ), self::SELLER_PAGES );
	}

	/**
	 * @param array<int,array<string,mixed>>                                  $rows   DecorRows::all().
	 * @param array{style:string,wish:array{trio:bool,frames:bool,old:bool,more:bool},to:string} $choice choice().
	 */
	private function cover( array $rows, array $choice ): void {
		$rows   = array_filter( $rows, [ self::class, 'has_photos' ] );
		$styles = $this->decor->frames->styles();
		$style  = isset( $styles[ $choice['style'] ]['kinds'][ Frames::SHOP ] ) ? $choice['style'] : 'vong';
		$item   = (int) CatalogPage::param( 'item' );
		$item   = isset( $rows[ $item ] ) ? $item : (int) array_key_first( $rows );
		if ( ! $item ) {
			echo '<div class="opl-empty"><h2>Chưa có ảnh nào để làm ảnh bìa</h2></div>';
			return;
		}
		$row   = $rows[ $item ];
		$photo = (int) CatalogPage::param( 'photo' );
		$photo = in_array( $photo, $row['use'], true ) ? $photo : (int) $this->decor->lead( $style, $row['use'] )[0];
		$focus = [ $photo => $row['focus'][ $photo ] ?? DecorPlan::FOCUS ];
		$words = $this->decor->config->banner( $style, $styles[ $style ] );
		$spec  = function ( string $kind ) use ( $style, $photo, $focus, $words ): array {
			return $this->decor->spec( $style, $kind, [ $photo ], $focus, DecorPlan::NO_LINE, '', $words );
		};
		echo '<div class="opl-card"><h2>1. Chọn mẫu và ảnh sản phẩm</h2>';
		$this->styles(
			[ 'use' => [ $photo ] ] + $row,
			$style,
			[],
			static function ( string $id ) use ( $item, $photo ): string {
				return self::url(
					[
						'part'  => 'cover',
						'style' => $id,
						'item'  => $item,
						'photo' => $photo,
					]
				);
			},
			Frames::SHOP,
			false
		);
		echo '<form method="get" class="opl-filter">';
		self::hidden(
			[
				'page'  => CatalogPage::SLUG,
				'view'  => self::VIEW,
				'part'  => 'cover',
				'style' => $style,
			]
		);
		echo '<label>Sản phẩm <select name="item" class="opl-wide" data-opl-submit="1">';
		foreach ( $rows as $id => $one ) {
			echo '<option value="' . (int) $id . '"' . selected( $item, $id, false ) . '>' . esc_html( $one['products'][0]['name'] ) . '</option>';
		}
		echo '</select></label></form><ul class="opl-photo-pick">';
		foreach ( $row['use'] as $id ) {
			$url = self::url(
				[
					'part'  => 'cover',
					'style' => $style,
					'item'  => $item,
					'photo' => $id,
				]
			);
			echo '<li><a href="' . esc_url( $url ) . '"' . ( $id === $photo ? ' class="is-on" aria-current="true"' : '' ) . '>';
			CatalogContent::picture( (string) wp_get_attachment_image_url( $id, 'thumbnail' ), (string) wp_get_attachment_image_url( $id, 'full' ) );
			echo '</a></li>';
		}
		echo '</ul></div>';

		Html::form_start( 'opl_shopee_decor_banner' );
		self::hidden(
			[
				'style' => $style,
				'item'  => (string) $item,
				'photo' => (string) $photo,
			]
		);
		echo '<div class="opl-card"><h2>2. Canh ảnh, sửa lời, tải về</h2><div class="opl-banner"><div>';
		self::sliders( 'focus', $photo, $focus[ $photo ] );
		echo '</div><div>';
		foreach ( [
			'h1'  => 'Dòng một',
			'h2'  => 'Dòng hai',
			'sub' => 'Dòng nhỏ',
		] as $key => $label ) {
			echo '<label>' . esc_html( $label ) . ' <input type="text" name="words[]" data-opl-word="' . esc_attr( $key ) . '" maxlength="' . (int) DecorConfig::MAX_BANNER . '" value="' . esc_attr(
				$words[ [
					'h1'  => 0,
					'h2'  => 1,
					'sub' => 2,
				][ $key ] ] ?? ''
			) . '"></label>';
		}
		echo '<p><button type="submit" class="button" name="go" value="save">Lưu lời của mẫu này</button> <span class="description">Xóa trống cả ba ô rồi lưu để lấy lại lời có sẵn.</span></p></div></div>';
		foreach ( [
			Frames::WIDE => [ 'Banner 1920×960', 'Cho Banner quay vòng tỷ lệ 2:1 trong Trang trí shop, và cho trang chủ website.' ],
			Frames::SHOP => [ 'Ảnh bìa shop 1200×518', 'Shopee đặt tên shop, ô tìm kiếm và nút bấm đè lên, nên bên trái để trống. Bộ ảnh làm sẵn đã canh sẵn cho các phần đó.' ],
		] as $kind => [ $label, $hint ] ) {
			echo '<div class="opl-banner__one"><h3>' . esc_html( $label ) . '</h3><p class="description">' . esc_html( $hint ) . '</p>';
			echo $this->preview( $spec( $kind ), 'large' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã mã hóa trong preview().
			echo '<p><button type="submit" class="button button-primary" name="go" value="' . esc_attr( $kind ) . '"' . disabled( '' !== Composer::problem(), true, false ) . '>Tải ' . esc_html( mb_strtolower( $label ) ) . '</button></p></div>';
		}
		echo '<p>Shopee chưa cho plugin ghi phần này, nên tải ảnh về rồi đưa lên bằng tay: ';
		$links = [];
		foreach ( self::SELLER_PAGES as $url => $label ) {
			$links[] = '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . ' ↗</a>';
		}
		echo wp_kses_post( implode( ', ', $links ) ) . '.</p></div></form>';
	}
}
