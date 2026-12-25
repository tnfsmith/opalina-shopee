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
use Opalina\ShopeeSync\Catalog\Decor\PhotoRole;
use Opalina\ShopeeSync\Support\Lock;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class PhotoJob {

	const OPTION = 'opl_shopee_photo_job';

	/** Giây nghỉ giữa hai lượt. */
	const REST = 30;

	/** Mỗi ngày tách nhiều nhất ngần này ảnh, để không dùng hết lượt AI của Canva trong một lần thêm hàng loạt. */
	const CUTS_A_DAY = 20;

	/** Mỗi ngày hỏi AI nhiều nhất ngần này lần. */
	const ASKS_A_DAY = 20;

	/** @var DecorRows */
	private $decor;

	/** @var CanvaConfig */
	private $canva;

	/** @var AiConfig */
	private $ai;

	/** @var Logger */
	private $logger;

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

	/**
	 * @return array{day:string,cuts:int,asks:int,stop:int} What was done today; stop = something refused, not again today.
	 */
	public static function today(): array {
		$saved = get_option( self::OPTION, [] );
		$day   = wp_date( 'Y-m-d' );
		return is_array( $saved ) && ( $saved['day'] ?? '' ) === $day ? $saved : [
			'day'  => $day,
			'cuts' => 0,
			'asks' => 0,
			'stop' => 0,
		];
	}

	/** The owner changed something: try again today. */
	public static function again(): void {
		update_option( self::OPTION, [ 'stop' => 0 ] + self::today(), false );
	}

	/**
	 * Photos nobody has said anything about, by product, in the order of the page.
	 *
	 * @param array<int,array<string,mixed>> $rows DecorRows::every().
	 * @return array<string,int[]> Product name => photos.
	 */
	public static function unread( array $rows ): array {
		$out  = [];
		$seen = [];
		foreach ( $rows as $row ) {
			foreach ( $row['photos'] as $photo ) {
				if ( ! isset( $seen[ $photo ] ) && ! PhotoRole::saved( $photo ) && ! CutStore::worded( $photo ) ) {
					$out[ $row['products'][0]['name'] ][] = $photo;
				}
				$seen[ $photo ] = true;
			}
		}
		return $out;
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
					PhotoRole::learn( $photo, PhotoRole::OTHER, null ); // AI bỏ sót thì thôi, không hỏi mãi một ảnh.
				}
				return false;
			}
			$uncut = $this->canva->connected() && $this->decor->cuts->ready() && $today['cuts'] < self::CUTS_A_DAY ? self::uncut( $this->decor, $rows ) : [];
			if ( ! $uncut ) {
				return true;
			}
			if ( $this->cut( $lock, $uncut[0], $deadline ) ) {
				++$today['cuts'];
				update_option( self::OPTION, $today, false );
			}
			return false;
		} catch ( SyncException $e ) {
			$today['stop'] = 1;
			update_option( self::OPTION, $today, false );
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
		} catch ( SyncException $e ) {
			if ( ! CanvaClient::blames_photo( $e->getMessage() ) ) {
				throw $e;
			}
			CutStore::refuse( $photo );
			$this->logger->info( 'catalog', 'Canva không tách nền được ảnh #' . $photo . ': ' . $e->getMessage() );
			return true;
		}
		if ( $done ) {
			$this->logger->info( 'catalog', 'Canva đã tách nền ảnh #' . $photo . ', chờ duyệt.' );
		}
		return $done;
	}
}
