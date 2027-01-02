<?php
/**
 * Sets that are being made: what was asked for, how far it is, and the pictures that wait for the owner. Kept with the
 * product, the pictures in a folder of their own under names nobody can guess. All of it goes when the set is approved or
 * given up; the media library, the website and Shopee never see it.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Catalog\Decor;

use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class MakeStore {

	const META = '_opl_shopee_make';

	const FOLDER = 'opl-shopee-make';

	/** Model đã vẽ thử đạt: "tên chất lượng" => ngày, người duyệt, món đã thử. */
	const MODELS = 'opl_shopee_make_models';

	const ASK   = 'ask';
	const DRAW  = 'draw';
	const LOOK  = 'look';
	const STUCK = 'stuck';

	const STATES = [
		self::ASK   => 'Chờ kiểm cấu tạo',
		self::DRAW  => 'AI đang vẽ',
		self::LOOK  => 'Chờ xem và duyệt',
		self::STUCK => 'Đang dừng',
	];

	/**
	 * @return array<string,mixed>|null
	 */
	public static function of( int $product ): ?array {
		$job = get_post_meta( $product, self::META, true );
		return is_array( $job ) && isset( self::STATES[ $job['state'] ?? '' ], $job['stamp'] ) ? $job : null;
	}

	/**
	 * @return array<int,array<string,mixed>> Product => its job, the oldest first.
	 */
	public static function all(): array {
		global $wpdb;
		$out = [];
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY meta_id", self::META ) ) as $id ) {
			$job = self::of( (int) $id );
			if ( $job ) {
				$out[ (int) $id ] = $job;
			}
		}
		return $out;
	}

	/** The next product the AI has to draw for, 0 = none. */
	public static function next(): int {
		foreach ( self::all() as $id => $job ) {
			if ( self::DRAW === $job['state'] && ! self::binned( $id ) ) {
				return $id;
			}
		}
		return 0;
	}

	/** Jobs that wait for the owner: to check the construction, or to look at the pictures. */
	public static function waiting(): int {
		$count = 0;
		foreach ( self::all() as $id => $job ) {
			$count += in_array( $job['state'], [ self::ASK, self::LOOK ], true ) && ! self::binned( $id ) ? 1 : 0;
		}
		return $count;
	}

	/** The product lies in the bin: nothing is drawn for it. */
	public static function binned( int $product ): bool {
		return in_array( get_post_status( $product ), [ 'trash', false ], true );
	}

	/**
	 * Complete sets of products of the website: what a new set can be made after.
	 *
	 * @return array<int,array{name:string,type:string,code:string,form:string,size:string}>
	 */
	public static function models(): array {
		$out = [];
		foreach ( ReadySet::all() as $id => $files ) {
			if ( '' !== ReadySet::lacks( $files ) || 'product' !== get_post_type( $id ) ) {
				continue;
			}
			$name = (string) get_the_title( $id );
			$type = MakePlan::type( $name );
			if ( '' !== $type ) {
				$out[ $id ] = [
					'name' => DecorPlan::short_name( $name ),
					'type' => $type,
					'code' => MakePlan::stone( $name ),
					'form' => MakePlan::form( $name ),
					'size' => MakePlan::size( $name ),
				];
			}
		}
		return $out;
	}

	/**
	 * Approved sets that are closest to a product: the same form and size with another stone (twins), and all of its kind
	 * (peers). Both start with the best frame: pearl for pearl, the same form, the chosen sets of the line (MakePlan::LINES).
	 *
	 * @param array<int,array{name:string,type:string,code:string,form:string,size:string}> $models models().
	 * @return array{twins:int[],peers:int[]}
	 */
	public static function near( array $models, string $name ): array {
		$type = MakePlan::type( $name );
		$code = MakePlan::stone( $name );
		$form = MakePlan::form( $name );
		$size = MakePlan::size( $name );
		$kind = MakePlan::group( $code );
		$sets = MakePlan::LINES[ $type ] ?? [ [] ];
		$line = array_flip( $sets[ $kind ] ?? reset( $sets ) ); // Dòng chưa có bộ mẫu riêng thì theo bộ chuẩn của cùng loại món.
		$rank = [];
		$out  = [
			'twins' => [],
			'peers' => [],
		];
		foreach ( $models as $id => $model ) {
			if ( $model['type'] !== $type ) {
				continue;
			}
			$out['peers'][] = $id;
			if ( MakePlan::PLAIN !== $code && $model['code'] !== $code && $model['form'] === $form && $model['size'] === $size ) {
				$out['twins'][] = $id;
			}
			$rank[ $id ] = [
				- ( MakePlan::group( $model['code'] ) === $kind ? 1000 : 0 ) - 5 * MakePlan::alike( $form, $model['form'] ) - ( $model['size'] === $size ? 5 : 0 ) - ( isset( $line[ $id ] ) ? 20 - $line[ $id ] : 0 ),
				count( $rank ),
			];
		}
		foreach ( $out as $part => $ids ) {
			usort(
				$ids,
				static function ( int $a, int $b ) use ( $rank ): int {
					return $rank[ $a ] <=> $rank[ $b ];
				}
			);
			$out[ $part ] = $ids;
		}
		return $out;
	}

	/**
	 * Where the gift box and warranty pictures for this product come from: an approved set with the same certificate, and for GRA
	 * of the same kind of jewellery, because the picture names it. A kind without such a set has its picture in the plugin.
	 *
	 * @param array<int,array<string,string>> $models models().
	 * @return array<int,int|string> Slot => product, or a file of the plugin. Empty = there is none.
	 */
	public static function shared( array $models, string $type, string $code, string $name ): array {
		$paper = MakePlan::paper( $code, $name );
		$gift  = 0;
		foreach ( $models as $id => $model ) {
			if ( MakePlan::paper( $model['code'], $model['name'] ?? '' ) !== $paper || MakePlan::OTHER === $model['code'] ) {
				continue;
			}
			if ( 'gra' !== $paper || $model['type'] === $type ) {
				return array_fill_keys( MakePlan::SHARED, $id );
			}
			$gift = $gift ? $gift : $id;
		}
		return $gift && isset( MakePlan::GRA[ $type ] ) ? array_combine( MakePlan::SHARED, [ $gift, MakePlan::GRA[ $type ] ] ) : [];
	}

	/**
	 * One of the pictures of shared().
	 *
	 * @param array<int,int|string> $shared shared().
	 * @return string JPG.
	 * @throws SyncException When it cannot be had.
	 */
	public static function shared_picture( array $shared, int $slot ): string {
		$from = $shared[ $slot ] ?? 0;
		if ( is_int( $from ) ) {
			return ReadySet::picture( $from, $slot );
		}
		$path = OPL_SHOPEE_DIR . 'assets/chuan/' . $from;
		if ( ! is_readable( $path ) ) {
			throw new SyncException( 'Thiếu tệp ' . $from . ' trong plugin. Cài lại plugin.' );
		}
		return (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- tệp của plugin.
	}

	/**
	 * @param array<string,mixed> $job What is asked for.
	 */
	public static function start( int $product, array $job ): void {
		self::drop( $product );
		self::save(
			$product,
			[
				'stamp' => wp_generate_password( 20, false ),
				'state' => self::DRAW,
				'why'   => '',
				'made'  => [],
				'tries' => [],
				'again' => [],
				'notes' => null,
				'busy'  => 0,
				'by'    => get_current_user_id(),
				'at'    => time(),
			] + $job
		);
	}

	/**
	 * Change the job as it is now: the owner may have pressed a button while the AI was drawing.
	 *
	 * @param string   $stamp Of the job this is about.
	 * @param callable $how   fn( array $job ): array.
	 * @return bool The job is still there.
	 */
	public static function change( int $product, string $stamp, callable $how ): bool {
		wp_cache_delete( $product, 'post_meta' );
		$job = self::of( $product );
		if ( ! $job || $job['stamp'] !== $stamp ) {
			return false;
		}
		self::save( $product, [ 'at' => time() ] + $how( $job ) );
		return true;
	}

	/**
	 * @param array<string,mixed> $job Job.
	 */
	private static function save( int $product, array $job ): void {
		update_post_meta( $product, self::META, wp_slash( $job ) );
	}

	/** The set is finished or given up. */
	public static function drop( int $product ): void {
		$job = self::of( $product );
		delete_post_meta( $product, self::META );
		self::clear( $job ?? [] );
	}

	/**
	 * Throw the drawn pictures of a job away.
	 *
	 * @param array<string,mixed> $job of().
	 */
	public static function clear( array $job ): void {
		foreach ( [ 'made', 'best', 'test' ] as $part ) {
			foreach ( $job[ $part ] ?? [] as $made ) {
				self::remove( (string) ( $made['file'] ?? '' ) );
			}
		}
	}

	/**
	 * The owner says how the piece is built. What the AI read and drew under another idea of it is done again.
	 *
	 * @param array<string,mixed>      $job   of().
	 * @param array<string,int|string> $parts Build::clean(), nothing missing.
	 * @param string                   $note  The owner's own words.
	 * @param bool                     $same  The piece is the model with another stone: only the stone is changed.
	 * @return array<string,mixed>
	 */
	public static function built( array $job, array $parts, string $note, bool $same ): array {
		$read = $job['piece']['parts'] ?? null;
		if ( is_array( $read ) ) {
			ksort( $read );
		}
		$told = $parts;
		ksort( $told );
		if ( ! $same && ( $read !== $told || $note !== $job['build'] || $job['made'] ) ) {
			unset( $job['piece'] ); // Đọc lại ảnh chụp theo khai báo, kẻo lời tả của AI nói ngược.
		}
		return [
			'state' => self::DRAW,
			'sure'  => true,
			'parts' => $parts,
			'build' => $note,
			'same'  => $same,
			'made'  => [],
			'tries' => [],
			'again' => [],
			'asked' => [],
			'best'  => [],
			'test'  => [],
			'notes' => null,
			'busy'  => 0,
			'why'   => '',
		] + $job;
	}

	/* ---------- Tệp ---------- */

	/**
	 * @throws SyncException When the folder cannot be made.
	 */
	private static function folder(): string {
		$folder = trailingslashit( wp_upload_dir()['basedir'] ) . self::FOLDER;
		if ( ! wp_mkdir_p( $folder ) ) {
			throw new SyncException( 'Không tạo được thư mục ' . self::FOLDER . ' trong uploads.' );
		}
		if ( ! file_exists( $folder . '/index.html' ) ) {
			file_put_contents( $folder . '/index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- chặn liệt kê thư mục.
		}
		return $folder;
	}

	/**
	 * @return string Name of the file.
	 * @throws SyncException When it cannot be written.
	 */
	public static function put( int $product, int $slot, string $png ): string {
		$name = $product . '-' . ReadySet::number( $slot ) . '-' . strtolower( wp_generate_password( 24, false ) ) . '.png';
		if ( strlen( $png ) !== file_put_contents( self::folder() . '/' . $name, $png ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- tệp tạm của plugin.
			self::remove( $name );
			throw new SyncException( 'Không ghi được ảnh vừa vẽ. Kiểm tra dung lượng ổ đĩa của website.' );
		}
		return $name;
	}

	/**
	 * @throws SyncException When it is gone.
	 */
	public static function get( string $name ): string {
		$path = self::folder() . '/' . $name;
		if ( ! self::valid( $name ) || ! is_readable( $path ) ) {
			throw new SyncException( 'Ảnh đang chờ xem không còn trên máy chủ. Bấm Vẽ lại tấm này.' );
		}
		return (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- tệp tạm của plugin.
	}

	public static function remove( string $name ): void {
		if ( self::valid( $name ) ) {
			wp_delete_file( trailingslashit( wp_upload_dir()['basedir'] ) . self::FOLDER . '/' . $name );
		}
	}

	private static function valid( string $name ): bool {
		return 1 === preg_match( '/^\d+-\d\d-[a-z0-9]{24}\.png$/', $name );
	}

	/* ---------- Model ---------- */

	/**
	 * The pictures of a job that another model or quality drew than the one the job has now. Such a mix says nothing about
	 * the model in use.
	 *
	 * @param array<string,mixed> $job of().
	 * @return int[] Slots.
	 */
	public static function mixed( array $job ): array {
		$out = [];
		foreach ( $job['made'] as $slot => $made ) {
			if ( isset( $made['model'] ) && [ $made['model'], $made['quality'] ?? '' ] !== [ $job['model'], $job['quality'] ?? '' ] ) {
				$out[] = (int) $slot;
			}
		}
		sort( $out );
		return $out;
	}

	/**
	 * The owner says what this picture is made from.
	 *
	 * @param array<string,mixed> $job  of().
	 * @param string              $base A photo, 'new' = another side than any photo, '' = as the AI chose.
	 * @return array<string,mixed>
	 */
	public static function based( array $job, int $slot, string $base ): array {
		if ( 'new' === $base ) {
			unset( $job['piece']['base'][ $slot ] );
		} elseif ( in_array( (int) $base, $job['photos'], true ) && ( $job['piece']['base'][ $slot ][0] ?? 0 ) !== (int) $base ) {
			$job['piece']['base'][ $slot ] = [ (int) $base, $job['piece']['box'][ (int) $base ] ?? [ 0.0, 0.0, 1.0, 1.0 ] ];
		}
		return $job;
	}

	/**
	 * From here on the job is drawn with this model. What is there already remembers who drew it.
	 *
	 * @param array<string,mixed> $job of().
	 * @return array<string,mixed>
	 */
	public static function drawn_by( array $job, string $model, string $quality ): array {
		foreach ( $job['made'] as $slot => $made ) {
			$job['made'][ $slot ] += [
				'model'   => $job['model'],
				'quality' => $job['quality'] ?? '', // Trước 0.51.0 không gửi chất lượng, cổng tự chọn.
			];
		}
		$job['model']   = $model;
		$job['quality'] = $quality;
		return $job;
	}

	/** Did the owner see a trial of this model, at this quality, on an approved product and say it is good? */
	public static function trusts( string $model, string $quality ): bool {
		$all = get_option( self::MODELS, [] );
		return is_array( $all ) && isset( $all[ $model . ' ' . $quality ] );
	}

	public static function trust( string $model, string $quality, int $product ): void {
		$all = get_option( self::MODELS, [] );
		update_option(
			self::MODELS,
			[
				$model . ' ' . $quality => [
					'at'   => time(),
					'by'   => get_current_user_id(),
					'with' => $product,
				],
			] + ( is_array( $all ) ? $all : [] ),
			false
		);
	}
}
