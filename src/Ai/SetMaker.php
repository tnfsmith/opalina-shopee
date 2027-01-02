<?php
/**
 * Draws the set of nine of new products in the background, one step a run: sort the photos, learn from them how the piece is
 * built, let the owner check that, retouch a photo or draw a side nobody photographed, measure it, hold it against the photos, and draw it again when
 * it is not right. Then it waits for the owner. It writes nothing to the website, to Shopee or into the approved sets, and
 * sends nothing but product photos without people.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ai;

use Opalina\ShopeeSync\Catalog\Decor\CutStore;
use Opalina\ShopeeSync\Catalog\Decor\MakePhoto;
use Opalina\ShopeeSync\Catalog\Decor\MakePlan;
use Opalina\ShopeeSync\Catalog\Decor\MakeStore;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\PhotoException;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class SetMaker {

	/** Giây nghỉ giữa hai tấm, và khi cổng AI bận. Bận quá số lần này thì dừng, chờ người bấm. */
	const REST       = 3;
	const BUSY_REST  = 180;
	const BUSY_TIMES = 6;

	/** Ảnh chụp gửi cho AI, đã cắt sát món hàng: cạnh dài nhất, px. */
	const PHOTO_SIDE = 1600;

	/** Máy chủ ngắt giữa chừng chừng này lần liền ở cùng một món thì dừng: vẽ mãi chỉ mất lượt. */
	const DEAD_TIMES = 3;

	/** Một lượt lâu nhất chừng này giây. */
	const LONGEST = 660;

	/** Vai của ảnh dùng được để vẽ, theo thứ tự ưu tiên. Không bao giờ gửi ảnh có người đeo đi vẽ. */
	const USABLE = [ PhotoRole::ITEM, PhotoRole::SET, PhotoRole::BOX ];

	/** @var AiConfig */
	private $ai;

	/** @var Logger */
	private $logger;

	/** @var int */
	private $pause = self::REST;

	public function __construct( AiConfig $ai, Logger $logger ) {
		$this->ai     = $ai;
		$this->logger = $logger;
	}

	/** Seconds to wait before the next run. */
	public function pause(): int {
		return $this->pause;
	}

	/**
	 * One step for the product that waits longest.
	 *
	 * @return bool Nothing is left to draw.
	 */
	public function run(): bool {
		$id  = MakeStore::next();
		$job = $id ? MakeStore::of( $id ) : null;
		if ( ! $job ) {
			return true;
		}
		$dead = (int) ( $job['dead'] ?? 0 );
		if ( $dead >= self::DEAD_TIMES ) {
			self::mark( $id, $job, 0 );
			$this->trouble( $id, $job, new SyncException( 'Máy chủ website ngắt giữa chừng ' . $dead . ' lần liền. Bấm Làm tiếp; vẫn vậy thì báo nhà cung cấp hosting kiểm giới hạn bộ nhớ và thời gian chạy.' ) );
			return 0 === MakeStore::next();
		}
		self::mark( $id, $job, $dead + 1 ); // Còn số này ở lượt sau nghĩa là lượt này không chạy tới cuối.
		try {
			$this->step( $id, $job );
		} catch ( SyncException $e ) {
			$this->trouble( $id, $job, $e );
		}
		self::mark( $id, $job, 0 );
		return 0 === MakeStore::next();
	}

	/**
	 * @param array<string,mixed> $job MakeStore::of().
	 */
	private static function mark( int $id, array $job, int $dead ): void {
		MakeStore::change(
			$id,
			$job['stamp'],
			static function ( array $now ) use ( $dead ): array {
				return [ 'dead' => $dead ] + $now;
			}
		);
	}

	/**
	 * @param array<string,mixed> $job MakeStore::of().
	 */
	private function trouble( int $id, array $job, SyncException $e ): void {
		$wait = $e->is_retryable() && $job['busy'] + 1 < self::BUSY_TIMES;
		if ( $wait ) {
			$this->pause = self::BUSY_REST;
		}
		MakeStore::change(
			$id,
			$job['stamp'],
			static function ( array $now ) use ( $wait, $e ): array {
				return [
					'state' => $wait ? $now['state'] : MakeStore::STUCK,
					'busy'  => $wait ? $now['busy'] + 1 : 0,
					'why'   => $e->getMessage(),
				] + $now;
			}
		);
		$this->logger->warning( 'catalog', 'AI dựng bộ ảnh #' . $id . ( $wait ? ' sẽ thử lại: ' : ' dừng: ' ) . $e->getMessage() );
	}

	/**
	 * @param array<string,mixed> $job MakeStore::of().
	 * @throws SyncException When something does not work.
	 */
	private function step( int $id, array $job ): void {
		if ( ! $job['same'] && empty( $job['piece'] ) && $job['photos'] && $this->checked( $id, $job ) ) {
			return;
		}
		if ( ! $job['same'] && ! $job['photos'] ) {
			$photos = $this->sorted( $id, $job );
			if ( null !== $photos ) {
				MakeStore::change(
					$id,
					$job['stamp'],
					static function ( array $now ) use ( $photos ): array {
						return [
							'photos' => $photos,
							'busy'   => 0,
							'why'    => '',
						] + $now;
					}
				);
			}
			return;
		}
		if ( ! $job['same'] && empty( $job['piece'] ) ) {
			$this->learn( $id, $job );
			return;
		}
		if ( ! empty( $job['test'] ) ) {
			$this->judge( $id, $job, (int) array_key_first( $job['test'] ) );
			return;
		}
		foreach ( self::order( array_keys( $job['piece']['base'] ?? [] ) ) as $slot ) {
			if ( ! isset( $job['made'][ $slot ] ) ) {
				$this->draw( $id, $job, $slot );
				return;
			}
		}
		$notes = null === $job['notes'] ? $this->compare( $job ) : $job['notes'];
		MakeStore::change(
			$id,
			$job['stamp'],
			static function ( array $now ) use ( $notes ): array {
				$all = ! array_diff( MakePlan::DRAWN, array_keys( $now['made'] ) ); // Trong lúc chờ có thể vừa bấm Vẽ lại.
				return [
					'notes' => $all ? $notes : null,
					'state' => $all ? MakeStore::LOOK : $now['state'],
					'busy'  => 0,
					'why'   => '',
				] + $now;
			}
		);
	}

	/**
	 * The owner may have chosen photos nobody looked at yet. One with a person on it must not be sent to be drawn.
	 *
	 * @param array<string,mixed> $job MakeStore::of().
	 * @return bool Something was done in this step.
	 * @throws SyncException When the AI does not answer.
	 */
	private function checked( int $id, array $job ): bool {
		$unread = array_values( array_filter( $job['photos'], [ PhotoRole::class, 'unread' ] ) );
		if ( $unread && PhotoReader::ready( $this->ai ) ) {
			$this->read( $id, $unread );
			return true;
		}
		$worn = array_filter(
			$job['photos'],
			static function ( int $photo ): bool {
				return PhotoRole::WORN === ( PhotoRole::saved( $photo )['role'] ?? '' );
			}
		);
		if ( ! $worn ) {
			return false;
		}
		MakeStore::change(
			$id,
			$job['stamp'],
			static function ( array $now ) use ( $worn ): array {
				return [ 'photos' => array_values( array_diff( $now['photos'], $worn ) ) ] + $now;
			}
		);
		$this->logger->info( 'catalog', 'AI dựng bộ ảnh #' . $id . ': bỏ ảnh #' . implode( ', #', $worn ) . ' vì có người đeo.' );
		return true;
	}

	/**
	 * Find out what some photos show.
	 *
	 * @param int[] $unread Photos.
	 * @throws SyncException When the AI does not answer.
	 */
	private function read( int $id, array $unread ): void {
		$reader = PhotoReader::of( $this->ai );
		$reader->test();
		$photos = array_slice( $unread, 0, PhotoReader::AT_ONCE );
		$told   = $reader->read( $photos, (string) get_the_title( $id ) );
		foreach ( array_diff( $photos, array_keys( $told ) ) as $photo ) {
			PhotoRole::passed_over( $photo );
		}
	}

	/**
	 * The photos to draw after, when the owner chose none.
	 *
	 * @param array<string,mixed> $job MakeStore::of().
	 * @return int[]|null null = not all photos were looked at yet.
	 * @throws SyncException When there is none.
	 */
	private function sorted( int $id, array $job ): ?array {
		$unread = array_values( array_filter( $job['all'], [ PhotoRole::class, 'unread' ] ) );
		if ( $unread && PhotoReader::ready( $this->ai ) ) {
			$this->read( $id, $unread );
			return null;
		}
		$photos = self::usable( $job['all'] );
		if ( ! $photos ) {
			throw new SyncException( 'Chưa có ảnh chụp riêng món hàng (không có người đeo). Thêm ảnh vào sản phẩm, hoặc tự chọn ảnh rồi bắt đầu lại.' );
		}
		return array_slice( $photos, 0, MakePlan::PHOTOS );
	}

	/**
	 * Photos without people, those with the piece alone first.
	 *
	 * @param int[] $photos Photos.
	 * @return int[]
	 */
	public static function usable( array $photos ): array {
		$out = [];
		foreach ( $photos as $photo ) {
			$role = PhotoRole::saved( $photo )['role'] ?? '';
			$rank = array_search( $role, self::USABLE, true );
			if ( false !== $rank ) {
				$out[ $photo ] = $rank;
			}
		}
		asort( $out );
		return array_keys( $out );
	}

	/**
	 * The pictures that are retouched from a photo come first: the sides nobody photographed are drawn after them.
	 *
	 * @param int[] $base Pictures with a photo.
	 * @return int[]
	 */
	public static function order( array $base ): array {
		return array_merge( array_values( array_intersect( MakePlan::DRAWN, $base ) ), array_values( array_diff( MakePlan::DRAWN, $base ) ) );
	}

	/**
	 * @param array<string,mixed> $job MakeStore::of().
	 * @throws SyncException When the AI does not answer.
	 */
	private function learn( int $id, array $job ): void {
		$reader = PhotoReader::of( $this->ai );
		$reader->test();
		$sheets = [];
		foreach ( $job['photos'] as $photo ) {
			$sheets[ $photo ] = CutStore::sheet( $photo, PieceReader::SIDE );
		}
		$piece = ( new PieceReader( $this->ai->client( 'medium' ) ) )->learn( $sheets, $job );
		MakeStore::change(
			$id,
			$job['stamp'],
			static function ( array $now ) use ( $piece ): array {
				return [
					'piece' => $piece,
					'state' => empty( $now['sure'] ) ? MakeStore::ASK : $now['state'],
					'busy'  => 0,
					'why'   => '',
				] + $now;
			}
		);
		$this->logger->info( 'catalog', 'AI đọc ảnh chụp #' . $id . ': ' . implode( ' ', $piece['said'] ) );
	}

	/**
	 * Photos for one picture, cut close to the piece, the one to retouch first, the enlarged prongs last.
	 *
	 * @param array<string,mixed> $job MakeStore::of().
	 * @return string[] JPGs.
	 * @throws SyncException When one cannot be read.
	 */
	private static function photos( array $job, int $slot, int $side, int $most = MakePlan::SENT ): array {
		$base   = $job['piece']['base'][ $slot ] ?? null;
		$detail = $job['piece']['detail'] ?? null;
		$most  -= $detail ? 1 : 0;
		$out    = $base ? [ CutStore::sheet( $base[0], $side, $base[1], 7 === $slot && MakePlan::EARRING === $job['type'] ) ] : [];
		foreach ( $job['photos'] as $photo ) {
			if ( count( $out ) < $most && ( ! $base || $photo !== $base[0] ) ) {
				$out[] = CutStore::sheet( $photo, $side, $job['piece']['box'][ $photo ] ?? null );
			}
		}
		if ( $detail ) {
			$out[] = CutStore::sheet( $detail[0], $side, $detail[1] );
		}
		return $out;
	}

	/**
	 * The finished picture a new side is drawn after: a retouched one shows the real piece best.
	 *
	 * @param array<string,mixed> $job MakeStore::of().
	 * @return int 0 = none.
	 */
	private static function shown( array $job, int $slot ): int {
		foreach ( array_merge( array_intersect( [ 1, 5, 6 ], array_keys( $job['piece']['base'] ?? [] ) ), [ 3 ] ) as $other ) {
			if ( $other !== $slot && isset( $job['made'][ $other ] ) ) {
				return $other;
			}
		}
		return 0;
	}

	/**
	 * @param array<string,mixed> $job MakeStore::of().
	 * @throws SyncException When the AI does not answer, or cannot do it.
	 */
	private function draw( int $id, array $job, int $slot ): void {
		$old    = $job['best'][ $slot ] ?? [];
		$again  = (string) ( $job['again'][ $slot ] ?? '' );
		$fix    = empty( $old['fix'] ) ? '' : trim( $old['fix'] . ' ' . $again );
		$stone  = MakePlan::STONES[ $job['code'] ] ?? null;
		$frame  = MakePhoto::frame( ReadySet::picture( $job['like'], $slot ), $slot );
		$colour = $stone && isset( ReadySet::all()[ $stone['sample'][0] ][3] ) ? MakePhoto::stone( ReadySet::picture( $stone['sample'][0], 3 ), array_slice( $stone['sample'], 1 ) ) : '';
		$base   = $job['same'] ? null : ( $job['piece']['base'][ $slot ] ?? null );
		$first  = $job['same'] || $base ? 0 : self::shown( $job, $slot );
		$sheets = $job['same'] ? [] : self::photos( $job, $slot, self::PHOTO_SIDE, '' !== $fix ? 2 : MakePlan::SENT );
		$detail = ! $job['same'] && ! empty( $job['piece']['detail'] );
		$sent   = [
			'photos' => count( $sheets ) - ( $detail ? 1 : 0 ),
			'detail' => $detail,
			'base'   => null !== $base,
			'made'   => $first > 0,
			'frame'  => true,
			'colour' => '' !== $colour,
		];
		$pale   = '' !== $fix && '' !== $colour && ! empty( $old['pale'] );
		$asked  = [ 'facts' => $job['piece']['facts'] ?? [] ] + $job;
		if ( '' !== $fix ) {
			$words = MakePlan::correction( $asked, $sent['photos'], $fix, $pale, $detail );
			array_unshift( $sheets, MakePhoto::frame( MakeStore::get( (string) $old['file'] ), $slot ) );
			if ( $pale ) {
				$sheets[] = $colour;
			}
		} else {
			$words = MakePlan::words( $asked, $slot, $sent, $again );
			if ( $first ) {
				$sheets[] = MakePhoto::frame( MakeStore::get( $job['made'][ $first ]['file'] ), $first );
			}
			$sheets[] = $frame;
			if ( '' !== $colour ) {
				$sheets[] = $colour;
			}
		}
		$client  = $this->ai->client();
		$quality = AiConfig::quality( $job['quality'] ?? '' );
		$bytes   = $client->draw( $words, $sheets, $job['model'], $quality );
		$drawn   = $client->drawn();
		unset( $sheets );
		$this->logger->info( 'catalog', 'AI vẽ #' . $id . ', tấm ' . ReadySet::number( $slot ) . ( '' !== $fix ? ' sửa một chỗ' : ( $base ? ' từ ảnh chụp #' . $base[0] : ' góc mới' ) ) . ': ' . $job['model'] . ', chất lượng ' . $quality . ', ' . implode( '×', $drawn['side'] ) . ' px, ' . round( $drawn['seconds'] ) . ' giây.' );
		$tries = (int) ( $job['tries'][ $slot ] ?? 0 ) + 1;
		try {
			$made = MakePhoto::finish( $bytes, $frame, $slot, $stone, in_array( $job['code'], [ 'PRL', 'PRG', MakePlan::PLAIN ], true ), $job['same'] );
		} catch ( PhotoException $e ) {
			$this->again( $id, $job, $slot, $tries, $e->getMessage(), $e->getPrevious() ? $e->getPrevious()->getMessage() : '' );
			return;
		}
		$made['file']    = MakeStore::put( $id, $slot, $made['png'] );
		$made['at']      = time();
		$made['model']   = $job['model'];
		$made['quality'] = $quality;
		$made['side']    = min( $drawn['side'] );
		$made['base']    = (int) ( '' !== $fix ? $old['base'] ?? 0 : $base[0] ?? 0 );
		unset( $made['png'] );
		if ( $job['same'] && $made['pale'] ) {
			$made['warn'][] = MakePlan::PALE[0]; // Chỉ đổi đá thì không có lượt so ảnh: báo cho người xem.
		}
		if ( ! $job['same'] ) {
			$kept = MakeStore::change(
				$id,
				$job['stamp'],
				static function ( array $now ) use ( $slot, $made, $tries ): array {
					$now['test']           = [ $slot => $made ];
					$now['tries'][ $slot ] = $tries;
					return [ 'busy' => 0 ] + $now;
				}
			);
			if ( ! $kept ) {
				MakeStore::remove( $made['file'] );
			}
			return;
		}
		$this->keep( $id, $job, $slot, $made );
	}

	/**
	 * This is the picture the owner gets to see.
	 *
	 * @param array<string,mixed> $job  MakeStore::of().
	 * @param array<string,mixed> $made The picture.
	 */
	private function keep( int $id, array $job, int $slot, array $made ): void {
		$kept = MakeStore::change(
			$id,
			$job['stamp'],
			static function ( array $now ) use ( $slot, $made ): array {
				$now['made'][ $slot ] = $made;
				unset( $now['tries'][ $slot ], $now['again'][ $slot ], $now['best'][ $slot ], $now['test'] );
				return [
					'notes' => null,
					'busy'  => 0,
					'why'   => '',
				] + $now;
			}
		);
		if ( ! $kept ) {
			MakeStore::remove( $made['file'] ); // Đã bỏ hoặc bắt đầu lại trong lúc AI vẽ.
		}
	}

	/**
	 * A second pair of eyes holds the picture against the photos. What would mislead a customer is drawn again, with the reason.
	 * The next try corrects the best picture so far in that one place. After the last try the best one stays, and the owner
	 * reads what is still wrong with it.
	 *
	 * @param array<string,mixed> $job MakeStore::of().
	 * @throws SyncException When the AI does not answer.
	 */
	private function judge( int $id, array $job, int $slot ): void {
		$made     = $job['test'][ $slot ];
		$detail   = ! empty( $job['piece']['detail'] );
		$sheets   = self::photos( $job, $slot, PieceReader::SIDE, $detail ? 3 : 2 );
		$sheets[] = MakePhoto::frame( MakeStore::get( (string) $made['file'] ), $slot );
		$asked    = [
			'facts'  => $job['piece']['facts'],
			'slot'   => $slot,
			'detail' => $detail,
		] + $job;
		$faults   = ( new PieceReader( $this->ai->client( 'medium' ) ) )->judge( $sheets, $asked, (int) $made['base'] > 0 );
		if ( ! empty( $made['pale'] ) ) { // Máy đo chắc hơn mắt AI.
			$faults[] = [
				'bad'  => true,
				'said' => MakePlan::PALE[0],
				'fix'  => MakePlan::PALE[1] . ( MakePlan::STONES[ $job['code'] ]['colour'] ?? '' ) . '.',
				'all'  => false,
			];
		}
		$bad = array_values(
			array_filter(
				$faults,
				static function ( array $fault ): bool {
					return $fault['bad'];
				}
			)
		);

		foreach ( $bad as $i => $fault ) {
			$bad[ $i ]['fix'] = '' !== $fault['fix'] ? $fault['fix'] : $fault['said']; // AI quên lời sửa thì lần vẽ sau vẫn phải biết sai chỗ nào.
		}

		$made['warn'] = array_merge( $made['warn'], array_column( $faults, 'said' ) );
		$made['bad']  = count( $bad );
		$whole        = (bool) array_filter( array_column( $bad, 'all' ) );
		$made['fix']  = $whole ? '' : implode( ' ', array_column( $bad, 'fix' ) ); // Quay sai hướng thì chỉnh lại từ ảnh chụp.
		$tries        = (int) ( $job['tries'][ $slot ] ?? 1 );
		$best         = $job['best'][ $slot ] ?? null;
		if ( $best && $best['bad'] <= $made['bad'] && $made['bad'] > 0 ) {
			MakeStore::remove( (string) $made['file'] );
		} else {
			MakeStore::remove( (string) ( $best['file'] ?? '' ) );
			$best = $made;
		}
		if ( 0 === $best['bad'] || $tries >= MakePlan::TRIES ) {
			$this->keep( $id, $job, $slot, $best );
			return;
		}
		$kept = MakeStore::change(
			$id,
			$job['stamp'],
			static function ( array $now ) use ( $slot, $best ): array {
				$now['best'][ $slot ] = $best;
				unset( $now['test'] );
				return $now;
			}
		);
		if ( ! $kept ) {
			MakeStore::remove( (string) $best['file'] );
			return;
		}
		$this->again( $id, $job, $slot, $tries, rtrim( $bad[0]['said'], '.' ), $whole && '' === $best['fix'] ? implode( ' ', array_column( $bad, 'fix' ) ) : '' ); // Lời sửa đi theo tấm khá nhất.
	}

	/**
	 * It did not pass: once more with the reason, or stop here. When an earlier try was better than nothing, that one stays.
	 *
	 * @param array<string,mixed> $job   MakeStore::of().
	 * @param string              $why   For the owner.
	 * @param string              $words For the AI.
	 */
	private function again( int $id, array $job, int $slot, int $tries, string $why, string $words ): void {
		$stop = $tries >= MakePlan::TRIES;
		if ( $stop && ! empty( $job['best'][ $slot ] ) ) {
			$best = $job['best'][ $slot ];
			if ( PHP_INT_MAX === ( $best['bad'] ?? 0 ) ) { // Tấm cũ người xem đã chê: đừng để tưởng là đã sửa.
				$best['warn'] = [ 'Sửa ' . $tries . ' lần chưa được, đây vẫn là tấm cũ. Lần cuối: ' . $why . '.' ];
			}
			$this->keep( $id, $job, $slot, $best );
			return;
		}
		MakeStore::change(
			$id,
			$job['stamp'],
			static function ( array $now ) use ( $slot, $tries, $stop, $words, $why ): array {
				$now['tries'][ $slot ] = $stop ? 0 : $tries;
				$asked                 = (string) ( $now['asked'][ $slot ] ?? '' ); // Lời dặn của người xem vẫn giữ.
				$now['again'][ $slot ] = trim( $asked . ' ' . $words );
				return [
					'state' => $stop ? MakeStore::STUCK : $now['state'],
					'busy'  => 0,
					'why'   => 'Tấm ' . ReadySet::number( $slot ) . ( $stop ? ' vẽ ' . $tries . ' lần chưa đạt: ' : ' đang vẽ lại vì: ' ) . $why . '.',
				] + $now;
			}
		);
		$this->logger->info( 'catalog', 'AI dựng bộ ảnh #' . $id . ', tấm ' . ReadySet::number( $slot ) . ' lần ' . $tries . ' chưa đạt: ' . $why . '.' );
	}

	/**
	 * A second pair of eyes. What it says helps the owner to look; it decides nothing, and nothing waits for it.
	 *
	 * @param array<string,mixed> $job MakeStore::of().
	 * @return array{said:string[],stone:float[]|null,done:bool}
	 */
	private function compare( array $job ): array {
		$out    = [
			'said'  => [],
			'stone' => null,
			'done'  => false,
		];
		$photos = $job['photos'] ? $job['photos'] : array_slice( self::usable( $job['all'] ), 0, 2 );
		if ( ! $photos || ! PhotoReader::ready( $this->ai ) ) {
			return $out;
		}
		try {
			$sheets = [];
			foreach ( $photos as $photo ) {
				$sheets[] = CutStore::sheet( $photo, 900, $job['piece']['box'][ $photo ] ?? null );
			}
			foreach ( [ MakePlan::ruled( $job['type'], $job['code'] ), 6 ] as $slot ) { // Tấm đầu là tấm có thước, để hỏi luôn mép viên đá.
				$sheets[] = MakePhoto::frame( MakeStore::get( (string) $job['made'][ $slot ]['file'] ), $slot );
			}
			$answer = AiWriter::json( $this->ai->client( 'low' )->look( 'Bạn kiểm tra ảnh sản phẩm của một shop trang sức. Chỉ trả về JSON, không viết gì khác.', MakePlan::question( count( $photos ) ), $sheets, 1500, 120 ) );
		} catch ( SyncException $e ) {
			return $out;
		}
		$box = [];
		foreach ( is_array( $answer['da'] ?? null ) ? $answer['da'] : [] as $value ) {
			$box[] = is_numeric( $value ) ? $value / 100 : null;
		}
		foreach ( array_slice( is_array( $answer['khac'] ?? null ) ? $answer['khac'] : [], 0, 8 ) as $line ) {
			if ( is_string( $line ) && '' !== trim( $line ) ) {
				$out['said'][] = mb_substr( sanitize_text_field( $line ), 0, 200 );
			}
		}
		$out['stone'] = PhotoRole::box( $box );
		$out['done']  = true;
		return $out;
	}
}
