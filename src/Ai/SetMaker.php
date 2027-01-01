<?php
/**
 * Draws the set of nine of new products in the background, one picture a run: sort the photos, draw, measure, draw again
 * when it is not right, then have another AI compare the result with the photos. Then it waits for the owner. It writes
 * nothing to the website, to Shopee or into the approved sets, and sends nothing but product photos without people.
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

	/** Ảnh chụp gửi cho AI: cạnh dài nhất, px. */
	const PHOTO_SIDE = 1400;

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
		try {
			$this->step( $id, $job );
		} catch ( SyncException $e ) {
			$this->trouble( $id, $job, $e );
		}
		return 0 === MakeStore::next();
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
		foreach ( MakePlan::DRAWN as $slot ) {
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
	 * The photos to draw after, when the owner chose none.
	 *
	 * @param array<string,mixed> $job MakeStore::of().
	 * @return int[]|null null = not all photos were looked at yet.
	 * @throws SyncException When there is none.
	 */
	private function sorted( int $id, array $job ): ?array {
		$unread = array_values( array_filter( $job['all'], [ PhotoRole::class, 'unread' ] ) );
		if ( $unread && PhotoReader::ready( $this->ai ) ) {
			$reader = PhotoReader::of( $this->ai );
			$reader->test();
			$photos = array_slice( $unread, 0, PhotoReader::AT_ONCE );
			$told   = $reader->read( $photos, (string) get_the_title( $id ) );
			foreach ( array_diff( $photos, array_keys( $told ) ) as $photo ) {
				PhotoRole::passed_over( $photo );
			}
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
	 * @param array<string,mixed> $job MakeStore::of().
	 * @throws SyncException When the AI does not answer, or cannot do it.
	 */
	private function draw( int $id, array $job, int $slot ): void {
		$stone  = MakePlan::STONES[ $job['code'] ] ?? null;
		$frame  = MakePhoto::frame( ReadySet::picture( $job['like'], $slot ), $slot );
		$colour = $stone && isset( ReadySet::all()[ $stone['sample'][0] ][3] ) ? MakePhoto::stone( ReadySet::picture( $stone['sample'][0], 3 ), array_slice( $stone['sample'], 1 ) ) : '';
		$first  = 3 !== $slot && ! $job['same'] ? (string) ( $job['made'][3]['file'] ?? '' ) : '';
		$sheets = [];
		foreach ( $job['same'] ? [] : $job['photos'] as $photo ) {
			$sheets[] = CutStore::sheet( $photo, self::PHOTO_SIDE );
		}
		$sent = [
			'photos' => count( $sheets ),
			'made'   => '' !== $first,
			'frame'  => true,
			'colour' => '' !== $colour,
		];
		if ( '' !== $first ) {
			$sheets[] = MakePhoto::frame( MakeStore::get( $first ), 3 );
		}
		$sheets[] = $frame;
		if ( '' !== $colour ) {
			$sheets[] = $colour;
		}
		$client  = $this->ai->client();
		$quality = AiConfig::quality( $job['quality'] ?? '' );
		$bytes   = $client->draw( MakePlan::words( $job, $slot, $sent, (string) ( $job['again'][ $slot ] ?? '' ) ), $sheets, $job['model'], $quality );
		$drawn   = $client->drawn();
		unset( $sheets );
		$this->logger->info( 'catalog', 'AI vẽ #' . $id . ', tấm ' . ReadySet::number( $slot ) . ': ' . $job['model'] . ', chất lượng ' . $quality . ', ' . implode( '×', $drawn['side'] ) . ' px, ' . round( $drawn['seconds'] ) . ' giây.' );
		$tries = (int) ( $job['tries'][ $slot ] ?? 0 ) + 1;
		try {
			$made = MakePhoto::finish( $bytes, $frame, $slot, $stone, in_array( $job['code'], [ 'PRL', 'PRG', MakePlan::PLAIN ], true ), $job['same'] );
		} catch ( PhotoException $e ) {
			$this->again( $id, $job, $slot, $tries, $e );
			return;
		}
		$made['file']    = MakeStore::put( $id, $slot, $made['png'] );
		$made['at']      = time();
		$made['model']   = $job['model'];
		$made['quality'] = $quality;
		$made['side']    = min( $drawn['side'] );
		unset( $made['png'] );
		$kept = MakeStore::change(
			$id,
			$job['stamp'],
			static function ( array $now ) use ( $slot, $made ): array {
				$now['made'][ $slot ] = $made;
				unset( $now['tries'][ $slot ], $now['again'][ $slot ] );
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
	 * It did not pass: once more with the reason, or stop here.
	 *
	 * @param array<string,mixed> $job MakeStore::of().
	 */
	private function again( int $id, array $job, int $slot, int $tries, PhotoException $e ): void {
		$stop  = $tries >= MakePlan::TRIES;
		$words = $e->getPrevious() ? $e->getPrevious()->getMessage() : '';
		MakeStore::change(
			$id,
			$job['stamp'],
			static function ( array $now ) use ( $slot, $tries, $stop, $words, $e ): array {
				$now['tries'][ $slot ] = $stop ? 0 : $tries;
				$asked                 = (string) ( $now['asked'][ $slot ] ?? '' ); // Lời dặn của người xem vẫn giữ.
				$now['again'][ $slot ] = trim( $asked . ' ' . $words );
				return [
					'state' => $stop ? MakeStore::STUCK : $now['state'],
					'busy'  => 0,
					'why'   => 'Tấm ' . ReadySet::number( $slot ) . ( $stop ? ' vẽ ' . $tries . ' lần chưa đạt: ' : ' đang vẽ lại vì ' ) . $e->getMessage() . '.',
				] + $now;
			}
		);
		$this->logger->info( 'catalog', 'AI dựng bộ ảnh #' . $id . ', tấm ' . ReadySet::number( $slot ) . ' lần ' . $tries . ' chưa đạt: ' . $e->getMessage() . '.' );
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
				$sheets[] = CutStore::sheet( $photo, 900 );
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
