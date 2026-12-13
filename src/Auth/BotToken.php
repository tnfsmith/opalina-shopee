<?php
/**
 * API key for the reporting bot (e.g. a Telegram bot on Cloudflare Workers).
 * Only a SHA-256 hash is stored; the key itself is shown once when created.
 * The key can only read the /bot/* report endpoints.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Auth;

defined( 'ABSPATH' ) || exit;

final class BotToken {

	const OPTION = 'opl_shopee_bot_token';
	const PREFIX = 'oplbot_';

	/** Create a new key (replaces the previous one) and return it. */
	public static function create(): string {
		$token = self::PREFIX . bin2hex( random_bytes( 24 ) );
		update_option(
			self::OPTION,
			[
				'hash'       => hash( 'sha256', $token ),
				'hint'       => substr( $token, 0, 11 ) . '…' . substr( $token, -4 ),
				'created_at' => time(),
				'created_by' => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
				'last_used'  => 0,
			],
			false
		);
		return $token;
	}

	/**
	 * @return array{hash:string,hint:string,created_at:int,created_by:int,last_used:int}|null
	 */
	public static function info(): ?array {
		$info = get_option( self::OPTION, [] );
		if ( ! is_array( $info ) || empty( $info['hash'] ) || ! is_string( $info['hash'] ) ) {
			return null;
		}
		return [
			'hash'       => $info['hash'],
			'hint'       => (string) ( $info['hint'] ?? '' ),
			'created_at' => (int) ( $info['created_at'] ?? 0 ),
			'created_by' => (int) ( $info['created_by'] ?? 0 ),
			'last_used'  => (int) ( $info['last_used'] ?? 0 ),
		];
	}

	public static function revoke(): void {
		delete_option( self::OPTION );
	}

	public static function verify( string $token ): bool {
		$info = self::info();
		if ( null === $info || 0 !== strpos( $token, self::PREFIX ) || strlen( $token ) > 200 ) {
			return false;
		}
		return hash_equals( $info['hash'], hash( 'sha256', $token ) );
	}

	/** Remember when the key was last used (at most every 5 minutes). */
	public static function touch(): void {
		$info = get_option( self::OPTION, [] );
		if ( ! is_array( $info ) || empty( $info['hash'] ) ) {
			return;
		}
		if ( time() - (int) ( $info['last_used'] ?? 0 ) < 300 ) {
			return;
		}
		$info['last_used'] = time();
		update_option( self::OPTION, $info, false );
	}
}
