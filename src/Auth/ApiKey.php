<?php
/**
 * A key for a program outside the website. Only a SHA-256 hash is stored; the key itself is shown once when created.
 * Every kind of program has its own key (BotToken, AgentToken), so one can be revoked without the other, and none can
 * do the other's work.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Auth;

defined( 'ABSPATH' ) || exit;

abstract class ApiKey {

	/** Nơi lưu hash, mỗi loại khóa một chỗ. */
	const OPTION = '';

	/** Đầu khóa, để nhìn là biết khóa của ai. */
	const PREFIX = '';

	/** Số ký tự ngẫu nhiên hiện trong gợi nhớ khóa. */
	const HINT = 4;

	/** Create a new key (replaces the previous one) and return it. */
	public static function create(): string {
		$token = static::PREFIX . bin2hex( random_bytes( 24 ) );
		update_option(
			static::OPTION,
			[
				'hash'       => hash( 'sha256', $token ),
				'hint'       => substr( $token, 0, strlen( static::PREFIX ) + self::HINT ) . '…' . substr( $token, -self::HINT ),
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
		$info = get_option( static::OPTION, [] );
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
		delete_option( static::OPTION );
	}

	public static function verify( string $token ): bool {
		$info = static::info();
		if ( null === $info || 0 !== strpos( $token, static::PREFIX ) || strlen( $token ) > 200 ) {
			return false;
		}
		return hash_equals( $info['hash'], hash( 'sha256', $token ) );
	}

	/** Remember when the key was last used (at most every 5 minutes). */
	public static function touch(): void {
		$info = get_option( static::OPTION, [] );
		if ( ! is_array( $info ) || empty( $info['hash'] ) ) {
			return;
		}
		if ( time() - (int) ( $info['last_used'] ?? 0 ) < 300 ) {
			return;
		}
		$info['last_used'] = time();
		update_option( static::OPTION, $info, false );
	}
}
