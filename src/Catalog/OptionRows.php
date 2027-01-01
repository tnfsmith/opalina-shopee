<?php
/**
 * What the page "Ảnh phân loại" shows and what its buttons change: every listing and product in the list of the owner,
 * with the picture each variation has now and the one it gets.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog;

use Opalina\ShopeeSync\Catalog\Decor\OptionPhotos;
use Opalina\ShopeeSync\Db\Tables;
use Opalina\ShopeeSync\Mapper\ItemMapper;

defined( 'ABSPATH' ) || exit;

final class OptionRows {

	/** Bài ở trạng thái khác thì Shopee không cho sửa. */
	const OPEN = [ 'NORMAL', 'UNLIST' ];

	/** @var int */
	private $shop_id;

	public function __construct( int $shop_id ) {
		$this->shop_id = $shop_id;
	}

	/**
	 * @return array<string,array{side:string,id:int,name:string,status:string,options:array<int|string,array<string,mixed>>,todo:int,back:int,why:string,notes:string[],draft:?array<string,mixed>}>
	 *         "s-123" (listing) or "w-45" (product) => row(). Those with something to do come first.
	 */
	public function all(): array {
		$list   = OptionPhotos::assigned();
		$drafts = ( new DraftRepository() )->options( $this->shop_id );
		$there  = $this->listings( array_keys( $list['shopee'] ) );
		$out    = [];
		foreach ( $list['shopee'] as $id => $want ) {
			$item = $there[ $id ] ?? null;
			$why  = '';
			if ( ! $item ) {
				$why = 'không còn thấy bài này trên Shopee';
			} elseif ( ! in_array( $item['status'], self::OPEN, true ) ) {
				$why = 'Shopee chưa cho sửa bài này (đang chờ duyệt, bị khóa hoặc đã xóa)';
			} elseif ( ! $item['now'] ) {
				$why = 'chưa đọc ảnh phân loại của bài này. Bấm "Đọc lại từ Shopee"';
			}
			$out[ 's-' . $id ] = self::row( 'shopee', (int) $id, $item['name'] ?? '', $item['status'] ?? '', $item['now'] ?? [], $want, $drafts[ $id ] ?? null, $why );
		}
		$woo = new WooCatalog();
		foreach ( $list['website'] as $id => $want ) {
			$product = $woo->detail( (int) $id );
			$now     = [];
			foreach ( $product['units'] ?? [] as $unit ) {
				$now[ (int) $unit['id'] ] = [ implode( ', ', array_filter( $unit['options'] ) ), $unit['image'] ];
			}
			$out[ 'w-' . $id ] = self::row( 'woo', (int) $id, $product['name'] ?? '', '', $now, $want, $drafts[ $id ] ?? null, $product ? '' : 'không còn sản phẩm này trên website' );
		}
		uasort(
			$out,
			static function ( array $a, array $b ): int {
				return [ ! $a['todo'], 'woo' === $a['side'] ] <=> [ ! $b['todo'], 'woo' === $b['side'] ];
			}
		);
		return $out;
	}

	/**
	 * What the plugin last read of these listings.
	 *
	 * @param int[] $ids Listings.
	 * @return array<int,array{name:string,status:string,now:array<string,array{0:string,1:string}>}> now: name of the option => name, picture.
	 */
	private function listings( array $ids ): array {
		global $wpdb;
		$items  = Tables::name( 'items' );
		$models = Tables::name( 'models' );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT i.item_id, i.item_name, i.item_status, m.raw FROM {$items} i LEFT JOIN {$models} m ON m.shop_id = i.shop_id AND m.item_id = i.item_id WHERE i.shop_id = %d ORDER BY i.item_id, m.model_id", $this->shop_id ), ARRAY_A );
		$out    = [];
		foreach ( (array) $rows as $row ) {
			$id = (int) $row['item_id'];
			if ( ! in_array( $id, $ids, true ) ) {
				continue;
			}
			$raw        = json_decode( (string) $row['raw'], true );
			$option     = is_array( $raw[ ItemMapper::OPTION ] ?? null ) ? $raw[ ItemMapper::OPTION ] : null;
			$out[ $id ] = ( $out[ $id ] ?? [] ) + [
				'name'   => (string) $row['item_name'],
				'status' => (string) $row['item_status'],
				'now'    => [],
			];
			if ( $option && '' !== (string) $option['name'] ) {
				$out[ $id ]['now'][ (string) $option['name'] ] = [ (string) $option['name'], (string) $option['image'] ];
			}
		}
		return $out;
	}

	/**
	 * The list under the names Shopee has: a space more or less, which nobody sees, is still the same option (pure).
	 *
	 * @param array<int|string,string> $want  Name in the list => picture.
	 * @param array<int,int|string>    $names Names on Shopee.
	 * @return array<int|string,string> Name on Shopee => picture; names Shopee does not have stay as they are.
	 */
	public static function named( array $want, array $names ): array {
		$plain = static function ( $name ): string {
			return trim( (string) preg_replace( '/[\s\x{00a0}]+/u', ' ', (string) $name ) );
		};
		$out   = $want;
		foreach ( array_diff( array_map( 'strval', array_keys( $want ) ), array_map( 'strval', $names ) ) as $name ) {
			$same = array_filter(
				$names,
				static function ( $other ) use ( $plain, $name, $want ): bool {
					return ! isset( $want[ $other ] ) && $plain( $other ) === $plain( $name );
				}
			);
			if ( 1 === count( $same ) ) {
				$out[ reset( $same ) ] = $want[ $name ];
				unset( $out[ $name ] );
			}
		}
		return $out;
	}

	/**
	 * Compare what is there with what is wanted (pure, but for the files).
	 *
	 * @param string                                             $side  shopee or woo.
	 * @param array<int|string,array{0:string,1:int|string}> $now   Variation => its name and picture.
	 * @param array<int|string,string>                       $want  Variation => name of the picture it gets.
	 * @param array<string,mixed>|null                       $draft Its last change, DraftRepository::options().
	 * @param string                                             $why   Why nothing can be done here, '' = it can.
	 * @return array<string,mixed> options: variation => label, now, want (OptionPhotos::find() or null), done.
	 */
	public static function row( string $side, int $id, string $name, string $status, array $now, array $want, ?array $draft, string $why ): array {
		$mine    = (array) ( $draft['data']['mine'] ?? [] );
		$options = [];
		$todo    = 0;
		$lost    = [];
		$want    = 'shopee' === $side ? self::named( $want, array_keys( $now ) ) : $want;
		foreach ( $now as $key => [ $label, $image ] ) {
			$file = isset( $want[ $key ] ) ? OptionPhotos::find( $want[ $key ] ) : null;
			$done = $file && ( 'woo' === $side ? OptionPhotos::shown( (int) $image ) === $file['hash'] : [ $image, $file['hash'] ] === ( $mine[ $key ] ?? null ) );
			if ( isset( $want[ $key ] ) && ! $file ) {
				$lost[] = $want[ $key ];
			}
			$todo           += $file && ! $done ? 1 : 0;
			$options[ $key ] = [
				'label' => $label,
				'now'   => $image,
				'want'  => $file,
				'done'  => $done,
			];
		}
		$notes = [];
		$gone  = $now ? array_diff( array_map( 'strval', array_keys( $want ) ), array_map( 'strval', array_keys( $now ) ) ) : [];
		if ( $gone ) {
			$notes[] = 'Bảng gán có phân loại không còn ở đây: ' . implode( ', ', $gone ) . '.';
		}
		$free = count( array_diff_key( $now, $want ) );
		if ( $free ) {
			$notes[] = $free . ' phân loại chưa gán ảnh, giữ nguyên ảnh đang có.';
		}
		if ( '' === $why && $lost ) {
			$why = 'kho còn thiếu ảnh ' . implode( ', ', array_unique( $lost ) );
		}
		$busy = DraftRepository::WAIT === ( $draft['state'] ?? '' );
		return [
			'side'    => $side,
			'id'      => $id,
			'name'    => $name,
			'status'  => $status,
			'options' => $options,
			'todo'    => '' === $why && ! $busy ? $todo : 0,
			'back'    => $busy ? 0 : count( array_intersect_key( self::before( $draft ), $now ) ),
			'why'     => $why,
			'busy'    => $busy,
			'notes'   => $notes,
			'draft'   => $draft,
		];
	}

	/**
	 * Pictures to go back to: only of variations that show ours now. A change Shopee refused left nothing to bring back.
	 *
	 * @param array<string,mixed>|null $draft Last change.
	 * @return array<int|string,int|string> Variation => picture.
	 */
	private static function before( ?array $draft ): array {
		return array_intersect_key( (array) ( $draft['data']['before'] ?? [] ), (array) ( $draft['data']['mine'] ?? [] ) );
	}

	/**
	 * Queue the change, or the way back, of one row.
	 *
	 * @param array<string,mixed> $row One of all().
	 * @return bool false = there is nothing to do, or it is being changed.
	 */
	public function queue( array $row, bool $back, int $user_id ): bool {
		$want   = [];
		$seen   = [];
		$before = self::before( $row['draft'] );
		foreach ( $row['options'] as $key => $option ) {
			if ( $back ? ! array_key_exists( $key, $before ) : ( ! $option['want'] || $option['done'] ) ) {
				continue;
			}
			$want[ $key ] = $back ? $before[ $key ] : [ $option['want']['name'], $option['want']['hash'] ];
			$seen[ $key ] = $option['now'];
		}
		if ( ! $want || $row['busy'] || ( ! $back && '' !== $row['why'] ) ) {
			return false;
		}
		return 0 < ( new DraftRepository() )->queue(
			$this->shop_id,
			DraftRepository::OPTION,
			$row['id'],
			$row['name'],
			[
				'want' => $want,
				'seen' => $seen,
				'back' => $back,
			],
			$user_id,
			'woo' === $row['side'] ? $row['id'] : 0
		);
	}
}
