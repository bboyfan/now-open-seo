<?php
/**
 * Integration checks for the OAuth flow, its connections and the server address.
 *
 * phpcs:disable
 */

use NowOpenSeo\Data\Settings;
use NowOpenSeo\Mcp\McpSettings;
use NowOpenSeo\Mcp\OauthServer;
use NowOpenSeo\Mcp\OauthStore;

global $wpdb;
wp_set_current_user( 1 );
$oa_settings = get_option( Settings::OPTION );
wp_cache_flush();
update_option( 'now_open_seo_oauth_clients', array(), false );

/* Server address in the three situations. */
Settings::update( array( 'mcp_access' => 'write', 'mcp_builtin_enabled' => true, 'mcp_oauth_enabled' => true ) );
$check( OauthServer::resource_url() === McpSettings::endpoint(), 'endpoint is the built-in server when it is on', McpSettings::endpoint() );
$check( 'connector' === array_key_first( McpSettings::client_snippets() ), 'OAuth offers a connector that needs only the address', array_keys( McpSettings::client_snippets() ) );
Settings::update( array( 'mcp_builtin_enabled' => false ) );
$check( home_url( '/wp-json/now-open-seo/mcp' ) === McpSettings::endpoint(), 'endpoint is the MCP Adapter server without the built-in one', McpSettings::endpoint() );
Settings::update( array( 'mcp_access' => 'off' ) );
$check( null === McpSettings::endpoint() && array() === McpSettings::client_snippets(), 'no endpoint and no snippets while access is off', McpSettings::endpoint() );
Settings::update( array( 'mcp_access' => 'write', 'mcp_builtin_enabled' => true ) );

$oa_discovery = $get( '/.well-known/openid-configuration' );
$check( 404 === $oa_discovery['code'], 'the domain-root openid-configuration is left alone', $oa_discovery['code'] );

/* A signed-in browser and a public client on a loopback address. */
// WooCommerce would answer the first admin request with its setup wizard.
delete_transient( '_wc_activation_redirect' );
$oa_api  = home_url( '/wp-json/now-open-seo-mcp/v1' );
$oa_post = static function ( string $url, array|string $body, array $headers = array() ): array {
	$response = wp_remote_post( $url, array( 'redirection' => 0, 'timeout' => 30, 'headers' => $headers, 'body' => $body ) );
	return array(
		'code'     => (int) wp_remote_retrieve_response_code( $response ),
		'body'     => json_decode( (string) wp_remote_retrieve_body( $response ), true ),
		'location' => (string) wp_remote_retrieve_header( $response, 'location' ),
	);
};
$oa_register = static fn(): array => $oa_post(
	$oa_api . '/register',
	wp_json_encode( array( 'client_name' => 'OAuth Test', 'redirect_uris' => array( 'http://127.0.0.1/callback' ), 'token_endpoint_auth_method' => 'none' ) ),
	array( 'Content-Type' => 'application/json' )
);
Settings::update( array( 'mcp_oauth_enabled' => false ) );
$check( 403 === $oa_register()['code'], 'OAuth registration is forbidden when disabled' );
Settings::update( array( 'mcp_oauth_enabled' => true ) );
$oa_client   = (string) ( $oa_register()['body']['client_id'] ?? '' );
$oa_expires  = time() + HOUR_IN_SECONDS;
$oa_session  = WP_Session_Tokens::get_instance( 1 )->create( $oa_expires );
$oa_cookie   = array( 'Cookie' => AUTH_COOKIE . '=' . rawurlencode( wp_generate_auth_cookie( 1, $oa_expires, 'auth', $oa_session ) ) . '; ' . LOGGED_IN_COOKIE . '=' . rawurlencode( wp_generate_auth_cookie( 1, $oa_expires, 'logged_in', $oa_session ) ) );
$oa_verifier = bin2hex( random_bytes( 32 ) );
$oa_request  = array(
	'action'                => OauthServer::AUTH_ACTION,
	'client_id'             => $oa_client,
	'redirect_uri'          => 'http://127.0.0.1:51999/callback',
	'response_type'         => 'code',
	'code_challenge'        => rtrim( strtr( base64_encode( hash( 'sha256', $oa_verifier, true ) ), '+/', '-_' ), '=' ),
	'code_challenge_method' => 'S256',
	'state'                 => 'xyz',
);
$oa_authorize = static fn( array $query ): array => $get( admin_url( 'admin-post.php' ) . '?' . http_build_query( $query ), array( 'headers' => $oa_cookie ) );

foreach ( array( 'response type' => array( 'response_type' => 'token' ), 'PKCE method' => array( 'code_challenge_method' => 'plain' ), 'resource' => array( 'resource' => 'https://other.example.com/mcp' ) ) as $oa_label => $oa_change ) {
	$oa_page = $oa_authorize( array_replace( $oa_request, $oa_change ) );
	$check( 400 === $oa_page['code'] && '' === $oa_page['location'], "invalid {$oa_label} shows an error page and does not redirect", $oa_page['code'] . ' ' . $oa_page['location'] );
}

$oa_code = static function () use ( $oa_authorize, $oa_post, $oa_request, $oa_cookie ): string {
	preg_match( '/name="_wpnonce" value="([^"]+)"/', $oa_authorize( $oa_request )['body'], $nonce );
	$sent = $oa_post( admin_url( 'admin-post.php?action=' . OauthServer::AUTH_ACTION ), $oa_request + array( '_wpnonce' => $nonce[1] ?? '', 'allow' => '1', 'access_scope' => 'full' ), $oa_cookie );
	parse_str( (string) wp_parse_url( $sent['location'], PHP_URL_QUERY ), $query );
	return str_starts_with( $sent['location'], $oa_request['redirect_uri'] . '?' ) ? (string) ( $query['code'] ?? '' ) : '';
};
$oa_exchange = static fn( string $code, string $verifier, string $redirect = 'http://127.0.0.1:51999/callback' ): array => $oa_post(
	$oa_api . '/token',
	array( 'grant_type' => 'authorization_code', 'client_id' => $oa_client, 'code' => $code, 'code_verifier' => $verifier, 'redirect_uri' => $redirect )
);
$oa_refresh = static fn( string $token ): array => $oa_post( $oa_api . '/token', array( 'grant_type' => 'refresh_token', 'client_id' => $oa_client, 'refresh_token' => $token ) );

$oa_granted = $oa_code();
$check( '' !== $oa_granted, 'consent sends a code to a loopback address on any port' );
$oa_result = $oa_exchange( $oa_granted, str_repeat( 'x', 64 ) );
$check( 400 === $oa_result['code'] && 'invalid_grant' === ( $oa_result['body']['error'] ?? '' ), 'wrong PKCE verifier is rejected', $oa_result );
$oa_result = $oa_exchange( $oa_code(), $oa_verifier, 'http://127.0.0.1/callback' );
$check( 400 === $oa_result['code'], 'token exchange needs the redirect URI of the authorization', $oa_result );
$oa_granted = $oa_code();
$oa_first   = $oa_exchange( $oa_granted, $oa_verifier );
$check( 200 === $oa_first['code'] && isset( $oa_first['body']['access_token'], $oa_first['body']['refresh_token'] ), 'code is exchanged for tokens with PKCE', $oa_first );
$oa_result = $oa_exchange( $oa_granted, $oa_verifier );
$check( 400 === $oa_result['code'] && 'invalid_grant' === ( $oa_result['body']['error'] ?? '' ), 'a code cannot be used twice', $oa_result );

$oa_before  = OauthStore::connections();
$check( 1 === count( array_keys( array_column( $oa_before, 'client_name' ), 'OAuth Test', true ) ), 'the connection is listed', $oa_before );
$oa_second = $oa_refresh( (string) ( $oa_first['body']['refresh_token'] ?? '' ) );
$check( 200 === $oa_second['code'] && array_column( $oa_before, 'conn_id' ) === array_column( OauthStore::connections(), 'conn_id' ), 'refresh keeps the connection', $oa_second );
$check( null === OauthStore::find_token( (string) ( $oa_first['body']['access_token'] ?? '' ) ) && null !== OauthStore::find_token( (string) ( $oa_second['body']['access_token'] ?? '' ) ), 'refresh replaces the tokens' );
$oa_context = $oa_post(
	$oa_api,
	wp_json_encode( array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => array( 'name' => 'now-open-seo-get-context' ) ) ),
	array( 'Authorization' => 'Bearer ' . ( $oa_second['body']['access_token'] ?? '' ), 'Content-Type' => 'application/json' )
);
$oa_writable = array_column( $oa_context['body']['result']['structuredContent']['writable_tools'] ?? array(), null, 'name' );
$check( true === ( $oa_writable['now-open-seo-update-seo']['dry_run'] ?? null ) && ! isset( $oa_writable['now-open-seo-get-context'] ), 'get-context lists the tools that change something', $oa_context );
$oa_result = $oa_refresh( (string) ( $oa_first['body']['refresh_token'] ?? '' ) );
$check( 400 === $oa_result['code'] && null === OauthStore::find_token( (string) ( $oa_second['body']['access_token'] ?? '' ) ), 'a spent refresh token revokes the connection', $oa_result );
$check( 400 === $oa_refresh( (string) ( $oa_second['body']['refresh_token'] ?? '' ) )['code'], 'the revoked connection cannot refresh' );

/* Revoking from the settings screen and on a password change. */
$oa_tokens     = OauthStore::issue_tokens( $oa_client, 1, 'mcp.read', OauthServer::resource_url() );
$oa_connection = array_values( array_filter( OauthStore::connections(), static fn( array $row ): bool => 'OAuth Test' === $row['client_name'] ) )[0] ?? array( 'user_id' => 0, 'conn_id' => '' );
$check( OauthStore::revoke_connection( $oa_connection['user_id'], $oa_connection['conn_id'] ) && null === OauthStore::find_token( $oa_tokens['access_token'] ), 'revoke_connection ends the tokens', $oa_connection );
$check( ! OauthStore::revoke_connection( $oa_connection['user_id'], $oa_connection['conn_id'] ), 'revoke_connection reports a missing connection' );

$oa_user   = wp_insert_user( array( 'user_login' => 'oauth_editor', 'user_pass' => wp_generate_password(), 'user_email' => 'oauth@example.com', 'role' => 'editor' ) );
$oa_tokens = OauthStore::issue_tokens( $oa_client, $oa_user, 'mcp.read', OauthServer::resource_url() );
wp_update_user( array( 'ID' => $oa_user, 'display_name' => 'Renamed' ) );
$check( null !== OauthStore::find_token( $oa_tokens['access_token'] ), 'a profile change keeps connections' );
wp_update_user( array( 'ID' => $oa_user, 'user_pass' => wp_generate_password() ) );
$check( null === OauthStore::find_token( $oa_tokens['access_token'] ), 'a new password revokes connections' );
$oa_tokens = OauthStore::issue_tokens( $oa_client, $oa_user, 'mcp.read', OauthServer::resource_url() );
reset_password( get_userdata( $oa_user ), wp_generate_password() );
$check( null === OauthStore::find_token( $oa_tokens['access_token'] ), 'a password reset revokes connections' );

/* Busy storage refuses the request. */
$wpdb->get_var( "SELECT GET_LOCK('now_seo_oauth_clients_0', 0)" );
$oa_result = $oa_register();
$wpdb->query( "SELECT RELEASE_LOCK('now_seo_oauth_clients_0')" );
$check( 503 === $oa_result['code'] && 'temporarily_unavailable' === ( $oa_result['body']['error'] ?? '' ), 'registration fails closed while the lock is busy', $oa_result );

/* Expired clients free capacity. Full storage keeps all the remaining clients. */
$oa_active_tokens = OauthStore::issue_tokens( $oa_client, 1, 'mcp.read', OauthServer::resource_url() );
$oa_active_client = OauthStore::get_client( $oa_client );
update_option(
	'now_open_seo_oauth_clients',
	array(
		'oa-unused' => array( 'created_at' => time() - 2 * DAY_IN_SECONDS ),
		'oa-idle'   => array( 'created_at' => time() - 200 * DAY_IN_SECONDS, 'last_used' => time() - 91 * DAY_IN_SECONDS ),
		$oa_client   => array_replace( $oa_active_client, array( 'created_at' => time() - 200 * DAY_IN_SECONDS, 'last_used' => time() - 91 * DAY_IN_SECONDS ) ),
	),
	false
);
$check( OauthStore::save_client( 'oa-new', array( 'created_at' => time() ) ), 'registration succeeds after cleanup' );
$oa_many = get_option( 'now_open_seo_oauth_clients' );
$check( array( $oa_client, 'oa-new' ) === array_keys( $oa_many ), 'cleanup keeps the client with a live connection and drops expired clients', array_keys( $oa_many ) );
for ( $oa_i = 0; $oa_i < 98; $oa_i++ ) {
	$oa_many[ "oa-extra-{$oa_i}" ] = array( 'created_at' => time() );
}
update_option( 'now_open_seo_oauth_clients', $oa_many, false );
$oa_result = $oa_register();
$check( 503 === $oa_result['code'] && 'temporarily_unavailable' === ( $oa_result['body']['error'] ?? '' ), 'a full client registry refuses new registrations', $oa_result );
$check( $oa_many === get_option( 'now_open_seo_oauth_clients' ), 'registration at capacity leaves every existing client intact' );
$oa_fresh = $oa_refresh( $oa_active_tokens['refresh_token'] );
$check( 200 === $oa_fresh['code'], 'an existing client still refreshes after registration is refused', $oa_fresh['code'] );
$oa_revoke = $oa_post( $oa_api . '/revoke', array( 'client_id' => $oa_client, 'token' => $oa_fresh['body']['refresh_token'] ?? '' ) );
$check( 200 === $oa_revoke['code'] && null === OauthStore::find_token( $oa_fresh['body']['access_token'] ?? '' ), 'an existing client can still revoke its connection', $oa_revoke['code'] );

require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $oa_user );
delete_option( 'now_open_seo_oauth_clients' );
false === $oa_settings ? delete_option( Settings::OPTION ) : update_option( Settings::OPTION, $oa_settings );
