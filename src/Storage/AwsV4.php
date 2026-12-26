<?php
/**
 * AWS Signature Version 4 for S3 (pure functions). Cloudflare R2 speaks the same protocol.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Storage;

defined( 'ABSPATH' ) || exit;

final class AwsV4 {

	const ALGORITHM = 'AWS4-HMAC-SHA256';

	/**
	 * Headers of a signed request.
	 *
	 * @param string               $url     Address without a query, its path already percent-encoded.
	 * @param array<string,string> $headers More headers to send and sign, names in lower case.
	 * @param array{0:string,1:string,2:string} $key Region, access key id and secret.
	 * @param string               $query   Query of the address: names in alphabetical order, percent-encoded.
	 * @return array<string,string>
	 */
	public static function headers( string $method, string $url, array $headers, string $body, array $key, int $now, string $query = '' ): array {
		$hash    = hash( 'sha256', $body );
		$headers = [
			'host'                 => (string) wp_parse_url( $url, PHP_URL_HOST ),
			'x-amz-content-sha256' => $hash,
			'x-amz-date'           => gmdate( 'Ymd\THis\Z', $now ),
		] + $headers;
		$sign    = self::sign( $method, $url, $query, $headers, $hash, $key, $now );
		unset( $headers['host'] ); // WordPress tự gửi.
		$headers['authorization'] = self::ALGORITHM . ' Credential=' . $key[1] . '/' . self::scope( $key[0], $now ) . ',SignedHeaders=' . $sign[0] . ',Signature=' . $sign[1];
		return $headers;
	}

	/**
	 * An address that opens one private file for a while, without the secret in it.
	 *
	 * @param array{0:string,1:string,2:string} $key Region, access key id and secret.
	 */
	public static function link( string $url, int $seconds, array $key, int $now ): string {
		$query = http_build_query(
			[
				'X-Amz-Algorithm'     => self::ALGORITHM,
				'X-Amz-Credential'    => $key[1] . '/' . self::scope( $key[0], $now ),
				'X-Amz-Date'          => gmdate( 'Ymd\THis\Z', $now ),
				'X-Amz-Expires'       => $seconds,
				'X-Amz-SignedHeaders' => 'host',
			],
			'',
			'&',
			PHP_QUERY_RFC3986
		);
		$sign  = self::sign( 'GET', $url, $query, [ 'host' => (string) wp_parse_url( $url, PHP_URL_HOST ) ], 'UNSIGNED-PAYLOAD', $key, $now );
		return $url . '?' . $query . '&X-Amz-Signature=' . $sign[1];
	}

	private static function scope( string $region, int $now ): string {
		return gmdate( 'Ymd', $now ) . '/' . $region . '/s3/aws4_request';
	}

	/**
	 * @param array<string,string>              $headers Lower-case name => value, host included.
	 * @param array{0:string,1:string,2:string} $key     Region, access key id and secret.
	 * @return array{0:string,1:string} Names of the signed headers and the signature.
	 */
	private static function sign( string $method, string $url, string $query, array $headers, string $hash, array $key, int $now ): array {
		ksort( $headers );
		$lines = '';
		foreach ( $headers as $name => $value ) {
			$lines .= $name . ':' . trim( $value ) . "\n";
		}
		$names   = implode( ';', array_keys( $headers ) );
		$request = implode( "\n", [ $method, (string) wp_parse_url( $url, PHP_URL_PATH ), $query, $lines, $names, $hash ] );
		$text    = implode( "\n", [ self::ALGORITHM, gmdate( 'Ymd\THis\Z', $now ), self::scope( $key[0], $now ), hash( 'sha256', $request ) ] );
		$signer  = 'AWS4' . $key[2];
		foreach ( explode( '/', self::scope( $key[0], $now ) ) as $part ) {
			$signer = hash_hmac( 'sha256', $part, $signer, true );
		}
		return [ $names, hash_hmac( 'sha256', $text, $signer ) ];
	}
}
