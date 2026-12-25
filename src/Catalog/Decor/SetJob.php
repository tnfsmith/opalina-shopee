<?php
/**
 * Draws whole sets in the background and stores them, a few pictures at a time with a rest in between, so the website
 * does not feel it. What is already there is left alone; new products and changed photos are added once a day.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class SetJob {

	const OPTION = 'opl_shopee_r2_sets';

	/** Giây nghỉ giữa hai lượt, để máy chủ còn phục vụ khách. */
	const REST = 30;

	/** @var DecorRows */
	private $decor;

	/** @var SetStore */
	private $sets;

	public function __construct( DecorRows $decor ) {
		$this->decor = $decor;
		$this->sets  = new SetStore();
	}

	/**
	 * @return array{styles:string[],done:bool,at:int,failed:array<string,string>} Styles that are kept in the bucket, is
	 *         everything there, since when, and why some pictures are not (product => reason).
	 */
	public static function state(): array {
		$saved = get_option( self::OPTION, [] );
		$saved = is_array( $saved ) ? $saved : [];
		$same  = self::made() === (string) ( $saved['made'] ?? '' ); // Bản mới ghép hoặc vẽ khác đi thì xem lại cả kho. Ảnh nào không đổi vẫn giữ nguyên.
		return [
			'styles' => array_values( array_filter( (array) ( $saved['styles'] ?? [] ), 'is_string' ) ),
			'done'   => $same && ! empty( $saved['done'] ),
			'at'     => (int) ( $saved['at'] ?? 0 ),
			'failed' => $same ? array_filter( (array) ( $saved['failed'] ?? [] ), 'is_string' ) : [],
		];
	}

	/**
	 * Look at everything again.
	 *
	 * @param string[]|null $styles Styles to keep from now on, null = the same ones, [] = none.
	 * @return bool There is something to do.
	 */
	public static function restart( ?array $styles = null ): bool {
		$styles = $styles ?? self::state()['styles'];
		self::save( [ 'styles' => $styles ] );
		return (bool) $styles;
	}

	/** Has the job been left unfinished? */
	public static function waits(): bool {
		$state = self::state();
		return $state['styles'] && ! $state['done'];
	}

	/** How the pictures are made in this version of the plugin. */
	private static function made(): string {
		return Composer::MADE . ' ' . Frames::drawn();
	}

	/**
	 * @param array<string,mixed> $state state().
	 */
	private static function save( array $state ): void {
		update_option( self::OPTION, [ 'made' => self::made() ] + $state, false );
	}

	/**
	 * Keep how far this run got, unless the owner chose something else meanwhile.
	 *
	 * @param array<string,mixed> $state state().
	 */
	private static function note( array $state ): void {
		if ( self::state()['styles'] === $state['styles'] ) {
			self::save( $state );
		}
	}

	/**
	 * What belongs in the bucket: every product in every style, also those that have to be looked at before they are changed.
	 *
	 * @param array<int,array<string,mixed>> $rows   DecorRows::every().
	 * @param string[]                       $styles Styles.
	 * @return array<int,array<string,array<string,array<string,mixed>>>> Listing or product => style => slot => DecorRows::spec().
	 */
	public static function wanted( DecorRows $decor, array $rows, array $styles ): array {
		$out = [];
		foreach ( $rows as $item => $row ) {
			foreach ( $row['photos'] ? $styles : [] as $style ) {
				$set = $decor->set( $row, $style );
				if ( $set ) {
					$out[ $item ][ $style ] = $set;
				}
			}
		}
		return $out;
	}

	/**
	 * @return bool Everything is there.
	 * @throws SyncException When R2 refuses.
	 */
	public function run( int $deadline ): bool {
		$state = self::state();
		if ( ! $this->sets->ready() || ! self::waits() ) {
			return true;
		}
		$rows = $this->decor->every();
		if ( ! $this->decor->learn( $rows, $deadline ) ) {
			return false;
		}
		$have = SetStore::all();
		$made = 0;
		foreach ( self::wanted( $this->decor, $rows, $state['styles'] ) as $item => $styles ) {
			$name = (string) $rows[ $item ]['products'][0]['name'];
			foreach ( $styles as $style => $set ) {
				foreach ( $set as $slot => $spec ) {
					$at = $item . ' ' . $style . ' ' . $slot;
					if ( isset( $state['failed'][ $at ] ) || ( $have[ $style ][ $item ][ $slot ]['key'] ?? '' ) === $spec['key'] ) {
						continue;
					}
					if ( $made && time() >= $deadline ) {
						return false;
					}
					try {
						$bytes = DecorStore::picture( $spec ); // Món khác có thể đã có đúng ảnh này trong kho.
					} catch ( SyncException $e ) {
						if ( $e->is_retryable() ) {
							throw $e;
						}
						$state['failed'][ $at ] = $name . ': ' . $e->getMessage();
						self::note( $state );
						continue;
					}
					$this->sets->put( $spec, $bytes, (int) $item, $name, ! empty( $rows[ $item ]['web'] ) );
					++$made;
				}
			}
		}
		self::note(
			[
				'done' => true,
				'at'   => time(),
			] + $state
		);
		return true;
	}
}
