<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Mcp;

use NowOpenSeo\Data\Database;
use NowOpenSeo\Data\RateLimit;
use NowOpenSeo\Data\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * OAuth 2.1 Authorization & Resource Server metadata, dynamic client
 * registration (RFC 7591), token exchange with strict S256 PKCE, refresh token
 * rotation, and revocation (RFC 7009) for the built-in MCP endpoint.
 */
final class OauthServer {

	// Distinct namespace so /wp-json/now-open-seo/mcp (official MCP Adapter) never collides.
	public const ROUTE_NAMESPACE = 'now-open-seo-mcp';
	public const AUTH_ACTION     = 'now_open_seo_mcp_authorize';

	public static function register(): void {
		add_action( 'parse_request', array( self::class, 'serve_discovery' ), 0 );
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
		add_action( 'admin_post_' . self::AUTH_ACTION, array( OauthConsent::class, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::AUTH_ACTION, array( OauthConsent::class, 'handle' ) );
		add_action( Database::DAILY_EVENT, array( OauthStore::class, 'cleanup' ) );
		add_action( 'after_password_reset', array( self::class, 'revoke_after_reset' ) );
		add_action( 'profile_update', array( self::class, 'revoke_after_password_change' ), 10, 2 );
	}

	public static function revoke_after_reset( \WP_User $user ): void {
		OauthStore::revoke_user( $user->ID );
	}

	public static function revoke_after_password_change( int $user_id, \WP_User $before ): void {
		$user = get_userdata( $user_id );
		if ( $user && $user->user_pass !== $before->user_pass ) {
			OauthStore::revoke_user( $user_id );
		}
	}

	public static function is_enabled(): bool {
		return Settings::enabled( 'mcp_builtin_enabled' ) && Settings::enabled( 'mcp_oauth_enabled' ) && 'off' !== McpSettings::access();
	}

	public static function resource_url(): string {
		return rest_url( self::ROUTE_NAMESPACE . '/v1' );
	}

	public static function issuer(): string {
		return untrailingslashit( home_url() );
	}

	public static function transport_is_secure(): bool {
		if ( is_ssl() || 'local' === wp_get_environment_type() ) {
			return true;
		}
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		return in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) || str_ends_with( $host, '.localhost' );
	}

	public static function www_authenticate( string $error = '', string $description = '' ): string {
		$quote_safe = static fn( string $v ): string => str_replace( array( '\\', '"', "\r", "\n" ), '', $v );
		$parts      = array( 'Bearer realm="NOW Open SEO MCP"' );
		if ( '' !== $error ) {
			$parts[] = 'error="' . $quote_safe( $error ) . '"';
		}
		if ( '' !== $description ) {
			$parts[] = 'error_description="' . $quote_safe( $description ) . '"';
		}
		$path    = (string) ( wp_parse_url( self::resource_url(), PHP_URL_PATH ) ?: '/wp-json/' . self::ROUTE_NAMESPACE . '/v1' );
		$parts[] = 'resource_metadata="' . esc_url_raw( self::issuer() . '/.well-known/oauth-protected-resource' . $path ) . '"';

		return implode( ', ', $parts );
	}

	/**
	 * @return array{user_id:int,scope:string}|null
	 */
	public static function authenticate_bearer( string $header ): ?array {
		if ( ! self::is_enabled() || ! preg_match( '/^Bearer\s+(\S+)$/i', trim( $header ), $m ) ) {
			return null;
		}
		$record = OauthStore::find_token( $m[1], 'access' );
		if ( null === $record ) {
			return null;
		}
		$user_id = (int) ( $record['user_id'] ?? 0 );
		if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return null;
		}
		$resource = untrailingslashit( (string) ( $record['resource'] ?? '' ) );
		if ( '' !== $resource && untrailingslashit( self::resource_url() ) !== $resource ) {
			return null;
		}

		return array(
			'user_id' => $user_id,
			'scope'   => 'mcp' === ( $record['scope'] ?? '' ) ? 'mcp' : 'mcp.read',
		);
	}

	public static function serve_discovery(): void {
		if ( ! self::is_enabled() ) {
			return;
		}
		$path = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) ), PHP_URL_PATH );
		$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( '' !== $home && ( $path === $home || str_starts_with( $path, $home . '/' ) ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		$mcp_path = untrailingslashit( (string) ( wp_parse_url( self::resource_url(), PHP_URL_PATH ) ?: '/wp-json/' . self::ROUTE_NAMESPACE . '/v1' ) );
		$mcp_rel  = '' !== $home && str_starts_with( $mcp_path, $home . '/' ) ? substr( $mcp_path, strlen( $home ) ) : $mcp_path;
		$norm     = untrailingslashit( $path );

		if ( in_array( $norm, array( '/.well-known/oauth-protected-resource', '/.well-known/oauth-protected-resource' . $mcp_rel, '/.well-known/oauth-protected-resource' . $mcp_path ), true ) ) {
			self::send_json( self::protected_resource_metadata() );
		}
		$server = array( '/.well-known/oauth-authorization-server', '/.well-known/oauth-authorization-server' . $mcp_rel, '/.well-known/oauth-authorization-server' . $mcp_path );
		// A site in a subdirectory is only reachable for discovery under its own address, where clients
		// try the OpenID path. At the domain root that path stays free for OpenID provider plugins.
		if ( '' !== $home ) {
			$server[] = '/.well-known/openid-configuration';
		}
		if ( in_array( $norm, $server, true ) ) {
			self::send_json( self::authorization_server_metadata() );
		}
	}

	public static function register_routes(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/v1/oauth-protected-resource',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( self::class, 'is_enabled' ),
				'callback'            => static fn(): \WP_REST_Response => new \WP_REST_Response( self::protected_resource_metadata() ),
			)
		);
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/v1/oauth-authorization-server',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( self::class, 'is_enabled' ),
				'callback'            => static fn(): \WP_REST_Response => new \WP_REST_Response( self::authorization_server_metadata() ),
			)
		);
		// Public by specification (RFC 7591, 6749, 7009): the client has no WordPress session here.
		// Registration is rate limited; tokens and revocation require the client's own codes and tokens.
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/v1/register',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( self::class, 'can_register_client' ),
				'callback'            => array( self::class, 'register_client' ),
			)
		);
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/v1/token',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'token' ),
			)
		);
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/v1/revoke',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'revoke' ),
			)
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function protected_resource_metadata(): array {
		return array(
			'resource'                 => self::resource_url(),
			'authorization_servers'    => array( self::issuer() ),
			'scopes_supported'         => array( 'mcp', 'mcp.read' ),
			'bearer_methods_supported' => array( 'header' ),
			'resource_name'            => 'NOW Open SEO MCP',
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function authorization_server_metadata(): array {
		return array(
			'issuer'                                         => self::issuer(),
			'authorization_endpoint'                         => admin_url( 'admin-post.php?action=' . self::AUTH_ACTION ),
			'token_endpoint'                                 => rest_url( self::ROUTE_NAMESPACE . '/v1/token' ),
			'registration_endpoint'                          => rest_url( self::ROUTE_NAMESPACE . '/v1/register' ),
			'revocation_endpoint'                            => rest_url( self::ROUTE_NAMESPACE . '/v1/revoke' ),
			'scopes_supported'                               => array( 'mcp', 'mcp.read' ),
			'response_types_supported'                       => array( 'code' ),
			'response_modes_supported'                       => array( 'query' ),
			'grant_types_supported'                          => array( 'authorization_code', 'refresh_token' ),
			'token_endpoint_auth_methods_supported'          => array( 'none', 'client_secret_basic', 'client_secret_post' ),
			'revocation_endpoint_auth_methods_supported'     => array( 'none', 'client_secret_basic', 'client_secret_post' ),
			'code_challenge_methods_supported'               => array( 'S256' ),
			'authorization_response_iss_parameter_supported' => true,
		);
	}

	public static function can_register_client(): bool|\WP_Error {
		if ( ! self::is_enabled() || ! self::transport_is_secure() ) {
			return new \WP_Error( 'invalid_request', 'OAuth is disabled or requires HTTPS.', array( 'status' => 403 ) );
		}

		return true;
	}

	public static function register_client( \WP_REST_Request $request ): \WP_REST_Response {
		$raw_body = $request->get_body();
		if ( strlen( $raw_body ) > 16384 ) {
			return self::oauth_error( 'invalid_request', 'Registration payload too large.', 413 );
		}
		// 2 hex chars = at most 256 buckets, preventing unbounded wp_options growth.
		$ip_bucket = substr( hash_hmac( 'sha256', sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ), wp_salt( 'auth' ) ), 0, 2 );
		if ( ! RateLimit::allow( 'dcr_' . $ip_bucket, 10, MINUTE_IN_SECONDS ) ) {
			$response = self::oauth_error( 'invalid_request', 'Too many registration requests.', 429 );
			$response->header( 'Retry-After', '60' );
			return $response;
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		if ( strlen( (string) wp_json_encode( $body ) ) > 16384 ) {
			return self::oauth_error( 'invalid_request', 'Registration payload too large.', 413 );
		}
		$raw_uris = $body['redirect_uris'] ?? array();
		if ( ! is_array( $raw_uris ) || count( $raw_uris ) < 1 || count( $raw_uris ) > 10 ) {
			return self::oauth_error( 'invalid_redirect_uri', 'Provide 1 to 10 valid redirect_uris.' );
		}
		$uris = array();
		foreach ( $raw_uris as $uri ) {
			if ( ! is_string( $uri ) || ! self::valid_redirect_uri( $uri ) ) {
				return self::oauth_error( 'invalid_redirect_uri', 'Redirect URIs must use HTTPS or http://localhost without fragments.' );
			}
			$uris[] = $uri;
		}
		$auth_method = $body['token_endpoint_auth_method'] ?? 'client_secret_basic';
		if ( ! is_string( $auth_method ) || ! in_array( $auth_method, array( 'none', 'client_secret_basic', 'client_secret_post' ), true ) ) {
			return self::oauth_error( 'invalid_client_metadata', 'Unsupported token_endpoint_auth_method.' );
		}
		$grants = $body['grant_types'] ?? array();
		if ( ! is_array( $grants ) ) {
			return self::oauth_error( 'invalid_client_metadata', 'Unsupported grant_types.' );
		}
		foreach ( $grants as $grant ) {
			if ( ! in_array( $grant, array( 'authorization_code', 'refresh_token' ), true ) ) {
				return self::oauth_error( 'invalid_client_metadata', 'Unsupported grant_types.' );
			}
		}
		$client_id     = 'now-open-seo-' . bin2hex( random_bytes( 16 ) );
		$client_name   = is_string( $body['client_name'] ?? null ) ? substr( sanitize_text_field( $body['client_name'] ), 0, 200 ) : 'MCP Client';
		$client_secret = 'none' === $auth_method ? '' : bin2hex( random_bytes( 32 ) );

		try {
			$saved = OauthStore::save_client(
				$client_id,
				array(
					'client_name'                => $client_name,
					'redirect_uris'              => $uris,
					'token_endpoint_auth_method' => $auth_method,
					'secret_hash'                => '' !== $client_secret ? OauthStore::hash( $client_secret ) : '',
					'created_at'                 => time(),
				)
			);
		} catch ( \RuntimeException ) {
			return self::busy();
		}
		if ( ! $saved ) {
			return self::oauth_error( 'temporarily_unavailable', 'The server has reached its client registration limit.', 503 );
		}

		$response_data = array(
			'client_id'                  => $client_id,
			'client_name'                => $client_name,
			'redirect_uris'              => $uris,
			'grant_types'                => array( 'authorization_code', 'refresh_token' ),
			'response_types'             => array( 'code' ),
			'token_endpoint_auth_method' => $auth_method,
		);
		if ( '' !== $client_secret ) {
			$response_data['client_secret']            = $client_secret;
			$response_data['client_secret_expires_at'] = 0;
		}
		$resp = new \WP_REST_Response( $response_data, 201 );
		$resp->header( 'Cache-Control', 'no-store' );

		return $resp;
	}

	public static function token( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! self::is_enabled() || ! self::transport_is_secure() ) {
			return self::oauth_error( 'invalid_request', 'OAuth is disabled or requires HTTPS.', 403 );
		}
		$params = self::request_params( $request );
		$client = self::authenticate_client( $request, $params );
		if ( is_wp_error( $client ) ) {
			return self::oauth_error( $client->get_error_code(), $client->get_error_message(), 401 );
		}
		$client_id = $client['client_id'];
		$grant     = self::param_string( $params, 'grant_type' );
		$resource  = self::param_string( $params, 'resource' );
		if ( '' !== $resource && untrailingslashit( $resource ) !== untrailingslashit( self::resource_url() ) ) {
			return self::oauth_error( 'invalid_target', 'Resource does not match this server.' );
		}

		try {
			if ( 'authorization_code' === $grant ) {
				$code     = self::param_string( $params, 'code' );
				$verifier = self::param_string( $params, 'code_verifier' );
				$redirect = self::param_string( $params, 'redirect_uri' );
				$record   = '' !== $code ? OauthStore::consume_code( $code ) : null;
				if ( null === $record || ( $record['client_id'] ?? '' ) !== $client_id ) {
					return self::oauth_error( 'invalid_grant', 'Invalid or expired authorization code.' );
				}
				// RFC 6749 §4.1.3: redirect_uri must strictly match the authorization request.
				if ( ( $record['redirect_uri'] ?? '' ) !== $redirect ) {
					return self::oauth_error( 'invalid_grant', 'redirect_uri mismatch.' );
				}
				// Strict PKCE S256 verification.
				if ( 1 !== preg_match( '/^[A-Za-z0-9\-._~]{43,128}$/', $verifier ) ) {
					return self::oauth_error( 'invalid_grant', 'Invalid PKCE code_verifier.' );
				}
				$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				if ( ! hash_equals( (string) ( $record['code_challenge'] ?? '' ), $challenge ) ) {
					return self::oauth_error( 'invalid_grant', 'Invalid PKCE code_verifier.' );
				}
				$issued = OauthStore::issue_tokens( $client_id, (int) $record['user_id'], (string) $record['scope'], (string) $record['resource'] );
			} elseif ( 'refresh_token' === $grant ) {
				$refresh = self::param_string( $params, 'refresh_token' );
				$issued  = '' !== $refresh ? OauthStore::rotate_refresh( $refresh, $client_id, $resource ) : null;
				if ( null === $issued ) {
					return self::oauth_error( 'invalid_grant', 'Invalid or expired refresh token.' );
				}
			} else {
				return self::oauth_error( 'unsupported_grant_type', 'Unsupported grant_type.' );
			}
		} catch ( \RuntimeException ) {
			return self::busy();
		}

		$resp = new \WP_REST_Response( array( 'token_type' => 'Bearer' ) + $issued, 200 );
		$resp->header( 'Cache-Control', 'no-store' );
		$resp->header( 'Pragma', 'no-cache' );

		return $resp;
	}

	public static function revoke( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! self::is_enabled() || ! self::transport_is_secure() ) {
			return self::oauth_error( 'invalid_request', 'OAuth is disabled or requires HTTPS.', 403 );
		}
		$params = self::request_params( $request );
		$client = self::authenticate_client( $request, $params );
		if ( is_wp_error( $client ) ) {
			return self::oauth_error( $client->get_error_code(), $client->get_error_message(), 401 );
		}
		$token = self::param_string( $params, 'token' );
		if ( '' !== $token ) {
			try {
				OauthStore::revoke( $token, $client['client_id'] );
			} catch ( \RuntimeException ) {
				return self::busy();
			}
		}

		return new \WP_REST_Response( new \stdClass(), 200 );
	}

	/**
	 * @param array<string,mixed> $params
	 * @return array{client_id:string,client:array<string,mixed>}|\WP_Error
	 */
	private static function authenticate_client( \WP_REST_Request $request, array $params ): array|\WP_Error {
		list( $client_id, $secret ) = self::extract_client_credentials( $request, $params );
		$client                     = '' !== $client_id ? OauthStore::get_client( $client_id ) : null;
		if ( null === $client ) {
			return new \WP_Error( 'invalid_client', 'Unknown client_id.' );
		}
		if ( 'none' !== ( $client['token_endpoint_auth_method'] ?? 'client_secret_basic' ) ) {
			if ( ! OauthStore::verify_hash( $secret, (string) ( $client['secret_hash'] ?? '' ) ) ) {
				return new \WP_Error( 'invalid_client', 'Invalid client secret.' );
			}
		}

		return array(
			'client_id' => $client_id,
			'client'    => $client,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function request_params( \WP_REST_Request $request ): array {
		$json = $request->get_json_params();

		return array_merge( (array) $request->get_body_params(), is_array( $json ) ? $json : array() );
	}

	/**
	 * @param array<string,mixed> $params
	 */
	private static function param_string( array $params, string $key ): string {
		$val = $params[ $key ] ?? '';

		return is_string( $val ) ? $val : '';
	}

	/**
	 * @param array<string,mixed> $params
	 * @return array{0:string,1:string}
	 */
	private static function extract_client_credentials( \WP_REST_Request $request, array $params ): array {
		$auth = (string) $request->get_header( 'authorization' );
		if ( preg_match( '/^Basic\s+(\S+)$/i', trim( $auth ), $m ) ) {
			$decoded = base64_decode( $m[1], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			if ( is_string( $decoded ) && str_contains( $decoded, ':' ) ) {
				list( $id, $secret ) = explode( ':', $decoded, 2 );
				return array( rawurldecode( $id ), rawurldecode( $secret ) );
			}
		}

		return array( self::param_string( $params, 'client_id' ), self::param_string( $params, 'client_secret' ) );
	}

	private static function valid_redirect_uri( string $uri ): bool {
		if ( strlen( $uri ) > 2048 || str_contains( $uri, '#' ) || esc_url_raw( $uri ) !== $uri ) {
			return false;
		}
		$parts  = wp_parse_url( $uri );
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$host   = strtolower( (string) ( $parts['host'] ?? '' ) );
		if ( 'https' === $scheme && '' !== $host ) {
			return true;
		}

		return 'http' === $scheme && in_array( $host, array( 'localhost', '127.0.0.1', '[::1]', '::1' ), true );
	}

	private static function busy(): \WP_REST_Response {
		return self::oauth_error( 'temporarily_unavailable', 'The server is busy. Try again.', 503 );
	}

	private static function oauth_error( string $error, string $description, int $status = 400 ): \WP_REST_Response {
		$resp = new \WP_REST_Response(
			array(
				'error'             => $error,
				'error_description' => $description,
			),
			$status
		);
		$resp->header( 'Cache-Control', 'no-store' );

		return $resp;
	}

	/**
	 * @param array<string,mixed> $payload
	 */
	private static function send_json( array $payload ): never {
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Access-Control-Allow-Origin: *' );
		header( 'X-Robots-Tag: noindex' );
		echo wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
		exit;
	}
}
