<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\SearchConsole;

defined( 'ABSPATH' ) || exit;

/**
 * The only place that talks HTTP to Google. Failures become stable error codes;
 * keys, tokens and Google's response bodies never leave this class.
 */
final class GoogleClient {

	private const SCOPE = 'https://www.googleapis.com/auth/webmasters';

	/**
	 * @param ?array<string,mixed> $body Sent as JSON.
	 * @return array<string,mixed>|\WP_Error Decoded response, empty when Google sends no body.
	 */
	public static function request( string $method, string $url, ?array $body = null ): array|\WP_Error {
		$account = SearchConsole::account();
		if ( null === $account ) {
			return self::error( 'gsc_not_connected' );
		}
		$token = self::access_token( $account );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$args = array(
			'method'  => $method,
			'headers' => array( 'Authorization' => 'Bearer ' . $token ),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		} elseif ( 'PUT' === $method ) {
			// Google refuses a PUT without a length, and none is added for an empty body.
			$args['headers']['Content-Length'] = '0';
		}

		$result = self::send( $url, $args );
		if ( is_wp_error( $result ) && 'gsc_unauthorized' === $result->get_error_code() ) {
			delete_transient( self::token_key( $account ) );
			$fresh = self::access_token( $account );
			if ( ! is_wp_error( $fresh ) ) {
				$args['headers']['Authorization'] = 'Bearer ' . $fresh;
				$result                           = self::send( $url, $args );
			}
		}

		return $result;
	}

	/**
	 * Drop the cached access token of the current account.
	 */
	public static function forget_token(): void {
		$account = SearchConsole::account();
		if ( null !== $account ) {
			delete_transient( self::token_key( $account ) );
		}
	}

	/**
	 * @param array{client_email:string,private_key:string} $account Parsed key.
	 */
	private static function access_token( array $account ): string|\WP_Error {
		$cache = self::token_key( $account );
		$token = get_transient( $cache );
		if ( is_string( $token ) && '' !== $token ) {
			return $token;
		}
		$assertion = ServiceAccount::assertion( $account, self::SCOPE, time() );
		if ( '' === $assertion ) {
			return self::error( 'gsc_unauthorized' );
		}
		$response = self::send(
			ServiceAccount::TOKEN_URL,
			array(
				'method' => 'POST',
				'body'   => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $assertion,
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			// The token endpoint answers a bad or revoked key with 400.
			return 'gsc_rejected' === $response->get_error_code() ? self::error( 'gsc_unauthorized' ) : $response;
		}
		$token = $response['access_token'] ?? null;
		if ( ! is_string( $token ) || '' === $token ) {
			return self::error( 'gsc_unavailable' );
		}
		// A lifetime of 0 would keep the transient forever.
		set_transient( $cache, $token, max( 1, (int) ( $response['expires_in'] ?? 0 ) - 5 * MINUTE_IN_SECONDS ) );

		return $token;
	}

	/**
	 * A new key or account never reuses the previous token.
	 *
	 * @param array{client_email:string,private_key:string} $account Parsed key.
	 */
	private static function token_key( array $account ): string {
		return 'now_open_seo_gsc_token_' . hash( 'sha256', $account['client_email'] . "\n" . $account['private_key'] );
	}

	/**
	 * @param array<string,mixed> $args wp_remote_request() arguments.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function send( string $url, array $args ): array|\WP_Error {
		$response = wp_remote_request(
			$url,
			$args + array(
				'redirection' => 0,
				'timeout'     => 20,
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::error( 'gsc_unavailable' );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $status < 200 || $status >= 300 ) {
			return self::error(
				match ( $status ) {
					400     => 'gsc_rejected',
					401     => 'gsc_unauthorized',
					403     => 'gsc_permission_denied',
					404     => 'gsc_not_found',
					429     => 'gsc_quota',
					default => 'gsc_unavailable',
				}
			);
		}
		$raw = trim( wp_remote_retrieve_body( $response ) );
		if ( '' === $raw ) {
			return array();
		}
		$data = json_decode( $raw, true );

		return is_array( $data ) ? $data : self::error( 'gsc_unavailable' );
	}

	private static function error( string $code ): \WP_Error {
		$message = match ( $code ) {
			'gsc_not_connected'     => __( 'Search Console is not connected. Add a service account key to connect.', 'now-open-seo' ),
			'gsc_unauthorized'      => __( 'Google rejected the service account key. Create a new key in Google Cloud, check the server clock and connect again.', 'now-open-seo' ),
			'gsc_permission_denied' => __( 'Google denied access. Add the service account e-mail as a user of the property in Search Console and enable the Google Search Console API in its Google Cloud project.', 'now-open-seo' ),
			'gsc_not_found'         => __( 'Search Console could not find this property or resource. Check that the property setting matches Search Console exactly.', 'now-open-seo' ),
			'gsc_quota'             => __( 'The Google API quota is used up. Try again later.', 'now-open-seo' ),
			'gsc_rejected'          => __( 'Google rejected the request. Check the property setting and that the URL belongs to that property.', 'now-open-seo' ),
			default                 => __( 'Google is unavailable right now. Try again in a few minutes.', 'now-open-seo' ),
		};

		return new \WP_Error( $code, $message );
	}
}
