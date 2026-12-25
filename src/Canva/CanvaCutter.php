<?php
/**
 * Has the background of one photo taken away by Canva, a step at a time: each call works for a few seconds and the next
 * one goes on where it stopped. The result waits for the owner to look at it.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Canva;

use Opalina\ShopeeSync\Catalog\Decor\CutStore;
use Opalina\ShopeeSync\Support\Lock;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class CanvaCutter {

	/** Việc đang làm dở của một ảnh: up (đang tải lên) hoặc cut (đang tách), mã việc, lúc bắt đầu. */
	const META = '_opl_shopee_canva';

	/** Để quá lâu thì làm lại từ đầu. */
	const STALE = 900;

	/** Giây nghỉ giữa hai lần hỏi. */
	const REST = 2;

	/** @var CanvaConfig */
	private $config;

	/** @var Lock */
	private $lock;

	/** @var CutStore */
	private $cuts;

	public function __construct( CanvaConfig $config, Lock $lock, CutStore $cuts ) {
		$this->config = $config;
		$this->lock   = $lock;
		$this->cuts   = $cuts;
	}

	/**
	 * @param int $deadline Do not wait for Canva longer than this.
	 * @return bool true = the cut-out is there and waits for a look, false = call again.
	 * @throws SyncException When it does not work with this photo, or not at all now.
	 */
	public function step( int $photo, int $deadline ): bool {
		if ( ! $this->cuts->ready() ) {
			throw new SyncException( 'Chưa nối với Cloudflare R2, nơi cất ảnh tách nền.' );
		}
		$client = new CanvaClient( $this->config->token( $this->lock ) );
		$name   = 'Opalina ' . $photo;
		$state  = get_post_meta( $photo, self::META, true );
		$state  = is_array( $state ) && (int) ( $state['at'] ?? 0 ) > time() - self::STALE ? $state : [];
		try {
			if ( ! $state ) {
				$now   = $client->upload( CutStore::sheet( $photo, CutStore::MAX_SIDE ), $name );
				$state = $this->note( $photo, 'up', $now['job'] );
			} else {
				$now = 'up' === $state['step'] ? $client->upload_state( $state['job'] ) : $client->cut_state( $state['job'] );
			}
			while ( true ) {
				if ( CanvaClient::DONE === $now['status'] && 'cut' === $state['step'] ) {
					$this->cuts->wait( $photo, CanvaClient::fetch( $now['url'] ?? '' ) );
					delete_post_meta( $photo, self::META );
					return true;
				}
				if ( CanvaClient::DONE === $now['status'] ) {
					$now   = $client->cut( $now['asset'] ?? '', $name );
					$state = $this->note( $photo, 'cut', $now['job'] );
					continue;
				}
				if ( time() + self::REST >= $deadline ) {
					return false;
				}
				sleep( self::REST );
				$now = 'up' === $state['step'] ? $client->upload_state( $state['job'] ) : $client->cut_state( $state['job'] );
			}
		} catch ( SyncException $e ) {
			if ( ! $e->is_retryable() ) {
				delete_post_meta( $photo, self::META );
			}
			throw $e;
		}
	}

	/**
	 * @return array{step:string,job:string,at:int}
	 */
	private function note( int $photo, string $step, string $job ): array {
		$state = [
			'step' => $step,
			'job'  => $job,
			'at'   => time(),
		];
		update_post_meta( $photo, self::META, $state );
		return $state;
	}
}
