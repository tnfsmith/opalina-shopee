<?php
/**
 * New photos of the website, a few at a time in the background and only when the owner turned it on: the AI says what each
 * one shows, then Canva takes the background of the photos that show the product alone. What comes back waits for the
 * owner; nothing here changes a page a customer sees.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Canva;

use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Ai\PhotoReader;
use Opalina\ShopeeSync\Catalog\Decor\CutStore;
use Opalina\ShopeeSync\Catalog\Decor\DecorRows;
use Opalina\ShopeeSync\Catalog\Decor\Frames;
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Catalog\Decor\ReadySet;
use Opalina\ShopeeSync\Support\Lock;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\PhotoException;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class PhotoJob {

	const OPTION = 'opl_shopee_photo_job';

	/** Bản plugin gần nhất đã xem hết ảnh. Bản mới có thể hỏi AI thêm điều chưa hỏi. */
	const SEEN = 'opl_shopee_photo_job_seen';

	/** Giây nghỉ giữa hai lượt. Mỗi lượt tách một ảnh, nên luôn dưới mức 20 ảnh mỗi phút của Canva. Không đặt mức mỗi ngày: hết lượt AI trong tháng thì Canva tự báo. */
	const REST = 10;

	/** Canva hoặc AI đang bận thì nghỉ ngần này giây rồi thử lại, bận quá số lần này thì để mai. */
	const BUSY_REST  = 300;
	const BUSY_TIMES = 6;

	/** Mỗi ngày hỏi AI nhiều nhất ngần này lần, mỗi lần tới PhotoReader::AT_ONCE ảnh. */
	const ASKS_A_DAY = 200;

	/** @var DecorRows */
	private $decor;

	/** @var CanvaConfig */
	private $canva;

	/** @var AiConfig */
	private $ai;

	/** @var Logger */
	private $logger;

	/** @var int */
	private $pause = self::REST;

	public function __construct( DecorRows $decor, CanvaConfig $canva, AiConfig $ai, Logger $logger ) {
		$this->decor  = $decor;
		$this->canva  = $canva;
		$this->ai     = $ai;
		$this->logger = $logger;
	}

	/** Is there a reason to run at all? */
	public static function wanted(): bool {
		return ( new CanvaConfig() )->auto();
	}

	/** Did this version of the plugin not get through all photos yet? Then no picture should be made of what is known so far. */
	public static function waits(): bool {
		return self::wanted() && ! self::today()['stop'] && OPL_SHOPEE_VERSION !== get_option( self::SEEN );
	}

	/** Seconds to wait before the next run. */
	public function pause(): int {
		return $this->pause;
	}

	/**
	 * @return array{day:string,cuts:int,asks:int,stop:int,busy:int,why:string} What was done today; stop = something refused, not
	 *         again today; busy = how often the other side was too busy; why = what it said last.
	 */
	public static function today(): array {
		$saved = get_option( self::OPTION, [] );
		$day   = wp_date( 'Y-m-d' );
		return ( is_array( $saved ) && ( $saved['day'] ?? '' ) === $day ? $saved : [] ) + [
			'day'  => $day,
			'cuts' => 0,
			'asks' => 0,
			'stop' => 0,
			'busy' => 0,
			'why'  => '',
		];
	}

	/** The owner changed something: try again today. */
	public static function again(): void {
		update_option(
			self::OPTION,
			[
				'stop' => 0,
				'busy' => 0,
				'why'  => '',
			] + self::today(),
			false
		);
	}

	/**
	 * It works, so what was refused before no longer counts.
	 *
	 * @param array<string,mixed> $today today().
	 */
	private static function went( array $today ): void {
		update_option(
			self::OPTION,
			[
				'busy' => 0,
				'why'  => '',
			] + $today,
			false
		);
	}

	/**
	 * Photos the AI has not looked at, or not asked everything about, by product, in the order of the page.
	 *
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 * @return array<string,int[]> Product name => photos.
	 */
	public static function unread( array $rows ): array {
		$out  = [];
		$seen = [];
		foreach ( $rows as $row ) {
			foreach ( $row['photos'] as $photo ) {
				if ( ! isset( $seen[ $photo ] ) && PhotoRole::unread( $photo ) && ! CutStore::worded( $photo ) ) {
					$out[ $row['products'][0]['name'] ][] = $photo;
				}
				$seen[ $photo ] = true;
			}
		}
		return $out;
	}

	/**
	 * Would a picture be missing only because the AI has not looked at the photos of this product yet?
	 *
	 * @param array<string,mixed> $row One of DecorRows::every().
	 */
	public static function holds( Frames $frames, AiConfig $ai, array $row, string $style ): bool {
		return $frames->nine( $style ) && PhotoReader::ready( $ai ) && ! ReadySet::whole( $row ) && self::unread( [ $row ] );
	}

	/**
	 * Photos that show the product alone on a background nobody has taken away yet.
	 *
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 * @return int[]
	 */
	public static function uncut( DecorRows $decor, array $rows ): array {
		$out = [];
		foreach ( array_unique( array_merge( [], ...array_column( $rows, 'photos' ) ) ) as $photo ) {
			$known = PhotoRole::saved( $photo );
			if ( $known && PhotoRole::ITEM === $known['role'] && ! CutStore::worded( $photo ) && ! CutStore::keeps( $photo ) && ! $decor->cuts->of( $photo ) && ! $decor->cuts->waiting( $photo ) && ! $decor->white( $photo ) ) {
				$out[] = $photo;
			}
		}
		return $out;
	}

	/**
	 * @return bool Nothing is left for today.
	 */
	public function run( Lock $lock, int $deadline ): bool {
		$today = self::today();
		if ( ! $this->canva->auto() || $today['stop'] ) {
			return true;
		}
		$rows = $this->decor->every();
		if ( ! $this->decor->learn( $rows, $deadline ) ) {
			return false;
		}
		try {
			$unread = PhotoReader::ready( $this->ai ) && $today['asks'] < self::ASKS_A_DAY ? self::unread( $rows ) : [];
			if ( $unread ) {
				++$today['asks'];
				update_option( self::OPTION, $today, false );
				$name   = (string) array_key_first( $unread );
				$reader = PhotoReader::of( $this->ai );
				$reader->test();
				$photos = array_slice( $unread[ $name ], 0, PhotoReader::AT_ONCE );
				$told   = $reader->read( $photos, $name );
				foreach ( array_diff( $photos, array_keys( $told ) ) as $photo ) {
					PhotoRole::passed_over( $photo );
				}
				self::went( $today );
				return false;
			}
			$uncut = $this->canva->connected() && $this->decor->cuts->ready() ? self::uncut( $this->decor, $rows ) : [];
			if ( ! $uncut ) {
				update_option( self::SEEN, OPL_SHOPEE_VERSION, false );
				return true;
			}
			if ( $this->cut( $lock, $uncut[0], $deadline ) ) {
				++$today['cuts'];
				self::went( $today );
			}
			return false;
		} catch ( SyncException $e ) {
			$today['busy'] += $e->is_retryable() ? 1 : 0;
			$today['stop']  = $e->is_retryable() && $today['busy'] < self::BUSY_TIMES ? 0 : 1;
			$today['why']   = $e->getMessage();
			update_option( self::OPTION, $today, false );
			if ( ! $today['stop'] ) {
				$this->pause = self::BUSY_REST;
				return false;
			}
			$this->logger->warning( 'catalog', 'Chưa xử lý xong ảnh mới, mai thử lại: ' . $e->getMessage() );
			return true;
		}
	}

	/**
	 * @return bool This photo is finished.
	 * @throws SyncException When Canva does not work at all now.
	 */
	private function cut( Lock $lock, int $photo, int $deadline ): bool {
		try {
			$done = ( new CanvaCutter( $this->canva, $lock, $this->decor->cuts ) )->step( $photo, $deadline );
		} catch ( PhotoException $e ) {
			CutStore::refuse( $photo );
			$this->logger->info( 'catalog', 'Bỏ qua ảnh #' . $photo . ', không tách nền được: ' . $e->getMessage() );
			return true;
		}
		if ( $done ) {
			$this->logger->info( 'catalog', 'Canva đã tách nền ảnh #' . $photo . ', chờ duyệt.' );
		}
		return $done;
	}
}
