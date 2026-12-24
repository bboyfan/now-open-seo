<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\SearchConsole;

defined( 'ABSPATH' ) || exit;

/**
 * A Google service-account key and the signed assertion that trades it for an
 * access token, so the site owner never goes through an OAuth redirect.
 */
final class ServiceAccount {

	public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

	/**
	 * Keeps only the two fields needed to sign.
	 *
	 * @return ?array{client_email:string,private_key:string} Null when the JSON is not a usable key.
	 */
	public static function parse( string $json ): ?array {
		$key = json_decode( $json, true );
		if ( ! is_array( $key ) || 'service_account' !== ( $key['type'] ?? null ) ) {
			return null;
		}
		$email   = $key['client_email'] ?? null;
		$private = $key['private_key'] ?? null;
		// openssl also accepts a file:// path, so only inline PEM text may reach it.
		if ( ! is_string( $email ) || '' === $email || ! is_string( $private ) || ! str_starts_with( $private, '-----BEGIN' ) || false === openssl_pkey_get_private( $private ) ) {
			return null;
		}

		return array(
			'client_email' => $email,
			'private_key'  => $private,
		);
	}

	/**
	 * RS256 JWT, valid for one hour from $now.
	 *
	 * @param array{client_email:string,private_key:string} $account Parsed key.
	 */
	public static function assertion( array $account, string $scope, int $now ): string {
		$input = self::encode(
			(string) wp_json_encode(
				array(
					'alg' => 'RS256',
					'typ' => 'JWT',
				)
			)
		) . '.' . self::encode(
			(string) wp_json_encode(
				array(
					'iss'   => $account['client_email'],
					'scope' => $scope,
					'aud'   => self::TOKEN_URL,
					'iat'   => $now,
					'exp'   => $now + 3600,
				)
			)
		);
		openssl_sign( $input, $signature, $account['private_key'], OPENSSL_ALGO_SHA256 );

		return $input . '.' . self::encode( $signature );
	}

	private static function encode( string $bytes ): string {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- JWT encoding.
	}
}
