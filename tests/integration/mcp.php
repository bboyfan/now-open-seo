<?php
/**
 * AI agents through the official MCP Adapter, over HTTP like a real client.
 *
 * phpcs:disable
 */

use NowOpenSeo\Data\RedirectStore;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\Settings;

/* Helpers: application password headers, a JSON-RPC session, a tool call and its error. */
$mcp_headers = static function ( int $user ): array {
	list( $password ) = WP_Application_Passwords::create_new_application_password( $user, array( 'name' => 'mcp' . wp_rand() ) );
	return array(
		'Authorization' => 'Basic ' . base64_encode( get_userdata( $user )->user_login . ':' . $password ),
		'Content-Type'  => 'application/json',
		'Accept'        => 'application/json, text/event-stream',
	);
};
$mcp_session = static function ( array $headers ): Closure {
	return static function ( string $method, array $params = array() ) use ( &$headers ): array {
		$response = wp_remote_post( home_url( '/wp-json/now-open-seo/mcp' ), array( 'timeout' => 30, 'headers' => $headers, 'body' => wp_json_encode( array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params ) ) ) );
		$session  = wp_remote_retrieve_header( $response, 'mcp-session-id' );
		if ( $session ) {
			$headers['Mcp-Session-Id'] = $session;
		}
		// The call ran in another process, so this one must read again.
		wp_cache_flush();
		return array( 'code' => (int) wp_remote_retrieve_response_code( $response ) ) + (array) json_decode( wp_remote_retrieve_body( $response ), true );
	};
};
$mcp_hello   = array( 'protocolVersion' => '2025-11-25', 'capabilities' => (object) array(), 'clientInfo' => array( 'name' => 'test', 'version' => '1' ) );
$mcp_listed  = static function ( Closure $session ): array {
	$listed = array_column( $session( 'tools/list' )['result']['tools'] ?? array(), null, 'name' );
	ksort( $listed );
	return $listed;
};
$mcp_call    = static fn( Closure $session, string $name, array $arguments = array() ): array => $session( 'tools/call', array( 'name' => 'now-open-seo-' . $name, 'arguments' => (object) $arguments ) )['result'] ?? array( 'isError' => true );
$mcp_data    = static fn( array $result ): array => ( $result['isError'] ?? false ) ? array() : ( $result['structuredContent'] ?? array() );
$mcp_error   = static fn( array $result ): array => ( $result['isError'] ?? false ) ? ( json_decode( $result['content'][0]['text'] ?? '', true )['error'] ?? array() ) : array();

$mcp_reading = array( 'get-context', 'get-search-performance', 'get-seo', 'get-settings', 'inspect-url', 'list-content', 'list-not-found', 'list-redirects', 'list-terms' );
$mcp_writing = array( 'delete-redirect', 'save-redirect', 'update-seo', 'update-settings' );
$mcp_prefix  = static fn( array $names ): array => array_map( static fn( string $name ): string => 'now-open-seo-' . $name, $names );
$mcp_every   = $mcp_prefix( array_merge( $mcp_reading, $mcp_writing ) );
sort( $mcp_every );

$mcp_writer = wp_insert_user( array( 'user_login' => 'mcp-writer', 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
$mcp_nobody = wp_insert_user( array( 'user_login' => 'mcp-reader', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
$mcp_post   = $post( array( 'post_title' => 'Agent page', 'post_name' => 'agent-page', 'post_content' => '<p>Written for agents.</p>' ) );
$mcp_own    = $post( array( 'post_title' => 'Agent draft of an author', 'post_name' => 'agent-author', 'post_author' => $mcp_writer ) );
$mcp_tag    = wp_insert_term( 'Agent tag', 'post_tag' )['term_id'];
wp_set_object_terms( $mcp_post, array( $mcp_tag ), 'post_tag' );

/* Access decides which tools exist. */
Settings::update( array( 'mcp_access' => 'read' ) );
$mcp_admin_headers = $mcp_headers( 1 );
$mcp_admin         = $mcp_session( $mcp_admin_headers );
$mcp_started       = $mcp_admin( 'initialize', $mcp_hello );
$check( 'NOW Open SEO' === ( $mcp_started['result']['serverInfo']['name'] ?? '' ), 'MCP handshake', $mcp_started );
$check( $mcp_prefix( $mcp_reading ) === array_keys( $mcp_listed( $mcp_admin ) ), 'read access lists only reading tools', array_keys( $mcp_listed( $mcp_admin ) ) );
$check( true === ( $mcp_call( $mcp_admin, 'update-seo', array( 'type' => 'post', 'id' => $mcp_post, 'values' => array( 'title' => 'x' ) ) )['isError'] ?? true ) && null === SeoMetaStore::get( 'post', $mcp_post )->text( 'title' ), 'read access cannot write' );
$mcp_response = wp_remote_post( home_url( '/wp-json/wp-abilities/v1/abilities/now-open-seo/save-redirect/run' ), array( 'timeout' => 30, 'headers' => $mcp_admin_headers, 'body' => wp_json_encode( array( 'input' => array( 'source' => '/agent-rest', 'target' => '/brew/' ) ) ) ) );
$check( 403 === wp_remote_retrieve_response_code( $mcp_response ) && 0 === RedirectStore::page( 'agent-rest', 1, 0 )['total'], 'a write tool refuses in its own permission check without write access', wp_remote_retrieve_body( $mcp_response ) );
$mcp_response = $get( '/wp-json/wp-abilities/v1/abilities/now-open-seo/list-content/run', array( 'headers' => $mcp_admin_headers ) );
$check( 200 === $mcp_response['code'] && isset( json_decode( $mcp_response['body'], true )['items'] ), 'abilities run over REST without input', $mcp_response );

Settings::update( array( 'mcp_access' => 'off' ) );
$check( 404 === $mcp_admin( 'tools/list' )['code'], 'MCP can be turned off' );
$check( 404 === $get( '/wp-json/wp-abilities/v1/abilities/now-open-seo/get-context', array( 'headers' => $mcp_admin_headers ) )['code'], 'abilities leave REST when off' );

Settings::update( array( 'mcp_access' => 'write' ) );
$mcp_admin = $mcp_session( $mcp_admin_headers );
$mcp_admin( 'initialize', $mcp_hello );
$mcp_all = $mcp_listed( $mcp_admin );
$check( $mcp_every === array_keys( $mcp_all ), 'write access lists every tool', array_keys( $mcp_all ) );
$mcp_wrong = array_filter( $mcp_all, static fn( array $tool, string $name ): bool => ( $tool['annotations']['readOnlyHint'] ?? null ) !== in_array( substr( $name, 13 ), $mcp_reading, true ) || 'object' !== $tool['inputSchema']['type'], ARRAY_FILTER_USE_BOTH );
$check( array() === $mcp_wrong, 'every tool says whether it only reads', $mcp_wrong );

/* Context. */
$mcp_result  = $mcp_data( $mcp_call( $mcp_admin, 'get-context' ) );
$mcp_offered = array_column( $mcp_result['writable_tools'] ?? array(), null, 'name' );
$check( '1' === ( $mcp_result['meta']['schema_version'] ?? null ) && 'write' === $mcp_result['access'] && 1 === $mcp_result['user']['id'] && true === $mcp_result['user']['capabilities']['manage_options'] && in_array( 'post', array_column( $mcp_result['post_types'], 'name' ), true ), 'context', $mcp_result );
ksort( $mcp_offered );
$check( $mcp_prefix( $mcp_writing ) === array_keys( $mcp_offered ) && $mcp_offered['now-open-seo-update-settings']['confirm'] && $mcp_offered['now-open-seo-update-seo']['dry_run'], 'context names the writing tools', $mcp_offered );

/* SEO values: a trial run stores nothing, a save reports the same change. */
$mcp_change = array( 'type' => 'post', 'id' => $mcp_post, 'values' => array( 'title' => 'By agent %%sitename%%' ) );
$mcp_trial  = $mcp_data( $mcp_call( $mcp_admin, 'update-seo', $mcp_change + array( 'dry_run' => true ) ) );
$check( str_starts_with( $mcp_trial['after']['resolved']['title'] ?? '', 'By agent ' ) && ! str_contains( $mcp_trial['after']['resolved']['title'], '%%' ) && ! str_starts_with( $mcp_trial['before']['resolved']['title'], 'By agent ' ), 'dry run shows before and after', $mcp_trial );
$check( null === SeoMetaStore::get( 'post', $mcp_post )->text( 'title' ), 'dry run stores nothing' );
$mcp_result = $mcp_data( $mcp_call( $mcp_admin, 'update-seo', $mcp_change ) );
$check( 'By agent %%sitename%%' === SeoMetaStore::get( 'post', $mcp_post )->text( 'title' ) && $mcp_trial['before'] === ( $mcp_result['before'] ?? null ) && $mcp_trial['after'] === ( $mcp_result['after'] ?? null ), 'agent updates a post', $mcp_result );
$mcp_result = $mcp_data( $mcp_call( $mcp_admin, 'get-seo', array( 'type' => 'post', 'id' => $mcp_post ) ) );
$check( 'By agent %%sitename%%' === ( $mcp_result['manual']['title'] ?? '' ) && isset( $mcp_result['analysis']['score'] ), 'agent reads a post', $mcp_result );
$mcp_result = $mcp_data( $mcp_call( $mcp_admin, 'update-seo', array( 'type' => 'term', 'id' => $mcp_tag, 'values' => array( 'description' => 'Agent term' ) ) ) );
$check( 'Agent term' === ( $mcp_result['after']['manual']['description'] ?? '' ), 'agent updates a term', $mcp_result );
$mcp_result = $mcp_error( $mcp_call( $mcp_admin, 'update-seo', array( 'type' => 'post', 'id' => $mcp_post, 'values' => array( 'unknown' => 'x' ) ) ) );
$check( 'invalid_param' === ( $mcp_result['code'] ?? '' ) && false === $mcp_result['retryable'], 'unknown fields are rejected with a structured error', $mcp_result );
$mcp_result = $mcp_call( $mcp_admin, 'update-seo', array( 'type' => 'post', 'id' => $mcp_post, 'values' => array( 'title' => str_repeat( 'a', 501 ) ) ) );
$check( 'invalid_param' === ( $mcp_error( $mcp_result )['code'] ?? '' ) && 'By agent %%sitename%%' === SeoMetaStore::get( 'post', $mcp_post )->text( 'title' ), 'overlong values are rejected', $mcp_result );
$check( true === ( $mcp_call( $mcp_admin, 'get-seo', array( 'type' => 'post', 'id' => 999999 ) )['isError'] ?? false ), 'missing post is an error' );
SeoMetaStore::save( 'post', $mcp_post, array( 'canonical' => 'https://example.org/original/' ) );
foreach ( array( true, false ) as $mcp_dry ) {
	$mcp_result = $mcp_error( $mcp_call( $mcp_admin, 'update-seo', array( 'type' => 'post', 'id' => $mcp_post, 'values' => array( 'canonical' => 'not a url', 'title' => 'Half saved' ), 'dry_run' => $mcp_dry ) ) );
	$check( 'invalid_param' === ( $mcp_result['code'] ?? '' ) && array( 'canonical' ) === $mcp_result['details']['fields'] && 'https://example.org/original/' === SeoMetaStore::get( 'post', $mcp_post )->text( 'canonical' ) && 'By agent %%sitename%%' === SeoMetaStore::get( 'post', $mcp_post )->text( 'title' ), 'an invalid canonical keeps the stored one', $mcp_result );
}
$mcp_result = $mcp_call( $mcp_admin, 'update-seo', array( 'type' => 'post', 'id' => $mcp_post, 'values' => array( 'canonical' => get_permalink( $mcp_post ) ) ) );
$check( false === ( $mcp_result['isError'] ?? false ) && null === SeoMetaStore::get( 'post', $mcp_post )->text( 'canonical' ), 'the own address as canonical means none', $mcp_result );

/* Settings: only the listed ones, never without confirmation. */
$mcp_result = $mcp_data( $mcp_call( $mcp_admin, 'get-settings' ) )['settings'] ?? array();
$check( isset( $mcp_result['separator'], $mcp_result['pt_post_title'], $mcp_result['tax_category_index'] ) && array() === array_intersect_key( $mcp_result, array_flip( array( 'mcp_access', 'gsc_property', 'verify_google', 'robots_extra', 'indexnow_enabled', 'log_404' ) ) ), 'agent reads only the listed settings', $mcp_result );
$mcp_separator = Settings::text( 'separator' );
$mcp_verify    = Settings::text( 'verify_google' );
$mcp_result    = $mcp_error( $mcp_call( $mcp_admin, 'update-settings', array( 'values' => array( 'mcp_access' => 'off' ), 'confirm' => true ) ) );
$check( 'setting_not_allowed' === ( $mcp_result['code'] ?? '' ) && array( 'mcp_access' ) === $mcp_result['details']['refused'] && 'write' === Settings::text( 'mcp_access' ), 'agents cannot change their own access', $mcp_result );
$mcp_result = $mcp_error( $mcp_call( $mcp_admin, 'update-settings', array( 'values' => array( 'separator' => '~', 'verify_google' => 'abcdefgh', 'robots_extra' => 'Disallow: /' ), 'confirm' => true ) ) );
$check( array( 'verify_google', 'robots_extra' ) === ( $mcp_result['details']['refused'] ?? null ) && $mcp_separator === Settings::text( 'separator' ) && $mcp_verify === Settings::text( 'verify_google' ), 'a mixed list saves nothing', $mcp_result );
$mcp_result = $mcp_data( $mcp_call( $mcp_admin, 'update-settings', array( 'values' => array( 'separator' => '~' ), 'dry_run' => true ) ) );
$check( $mcp_separator === ( $mcp_result['before']['separator'] ?? null ) && '~' === ( $mcp_result['after']['separator'] ?? null ) && $mcp_separator === Settings::text( 'separator' ), 'settings dry run stores nothing', $mcp_result );
$mcp_result = $mcp_error( $mcp_call( $mcp_admin, 'update-settings', array( 'values' => array( 'separator' => '~' ) ) ) );
$check( 'confirmation_required' === ( $mcp_result['code'] ?? '' ) && '~' === ( $mcp_result['details']['after']['separator'] ?? null ) && $mcp_separator === Settings::text( 'separator' ), 'settings need confirm', $mcp_result );
$mcp_call( $mcp_admin, 'update-settings', array( 'values' => array( 'separator' => '~' ), 'confirm' => true ) );
$check( '~' === Settings::text( 'separator' ), 'confirmed settings are saved' );
Settings::update( array( 'separator' => $mcp_separator ) );

$mcp_org    = Settings::text( 'org_type' );
$mcp_result = $mcp_error( $mcp_call( $mcp_admin, 'update-settings', array( 'values' => array( 'org_type' => 'Shop', 'separator' => '~' ), 'confirm' => true ) ) );
$check( 'invalid_param' === ( $mcp_result['code'] ?? '' ) && array( 'org_type' ) === $mcp_result['details']['fields'] && $mcp_org === Settings::text( 'org_type' ) && $mcp_separator === Settings::text( 'separator' ), 'an unknown choice saves nothing', $mcp_result );
$mcp_ai     = Settings::enabled( 'ai_search' );
$mcp_result = $mcp_error( $mcp_call( $mcp_admin, 'update-settings', array( 'values' => array( 'ai_search' => 'no' ), 'dry_run' => true ) ) );
$check( 'invalid_param' === ( $mcp_result['code'] ?? '' ) && array( 'ai_search' ) === $mcp_result['details']['fields'] && $mcp_ai === Settings::enabled( 'ai_search' ), 'a text is not a boolean', $mcp_result );
$mcp_before = array( 'separator' => $mcp_separator, 'ai_search' => $mcp_ai, 'handling_days_max' => Settings::text( 'handling_days_max' ), 'twitter_site' => Settings::text( 'twitter_site' ) );
$mcp_result = $mcp_call( $mcp_admin, 'update-settings', array( 'values' => array( 'separator' => '~', 'ai_search' => ! $mcp_ai, 'handling_days_max' => 3, 'twitter_site' => 'https://x.com/example' ), 'confirm' => true ) );
$check( '~' === Settings::text( 'separator' ) && ! $mcp_ai === Settings::enabled( 'ai_search' ) && '3' === Settings::text( 'handling_days_max' ) && '@example' === Settings::text( 'twitter_site' ), 'a valid mixed change is saved', $mcp_result );
Settings::update( $mcp_before );

/* Lists. */
$mcp_result = $mcp_data( $mcp_call( $mcp_admin, 'list-content', array( 'per_page' => 2, 'page' => 2 ) ) );
$check( 2 === count( $mcp_result['items'] ?? array() ) && $mcp_result['total'] > 4, 'content list is paged', $mcp_result );
$mcp_result = $mcp_data( $mcp_call( $mcp_admin, 'list-content', array( 'search' => 'Written for agents' ) ) );
$check( array( $mcp_post ) === array_column( $mcp_result['items'] ?? array(), 'id' ), 'content is found by its words', $mcp_result );
$mcp_result = $mcp_data( $mcp_call( $mcp_admin, 'list-terms', array( 'search' => 'Agent tag' ) ) );
$check( array( $mcp_tag ) === array_column( $mcp_result['items'] ?? array(), 'id' ), 'terms are found by name', $mcp_result );
$mcp_result = $mcp_data( $mcp_call( $mcp_admin, 'list-content', array( 'post_type' => 'attachment-x' ) ) );
$check( array() === ( $mcp_result['items'] ?? null ), 'unknown content type lists nothing', $mcp_result );
SeoMetaStore::save( 'post', $mcp_post, array( 'title' => str_repeat( '長', 60 ) ) );
SeoMetaStore::save( 'post', $mcp_own, array( 'title' => str_repeat( '長', 60 ) ) );
$mcp_found = array();
$mcp_page  = 0;
do {
	$mcp_result = $mcp_data( $mcp_call( $mcp_admin, 'list-content', array( 'post_type' => 'post', 'issue' => 'title_long', 'per_page' => 1, 'page' => ++$mcp_page ) ) );
	foreach ( $mcp_result['items'] ?? array() as $mcp_item ) {
		$mcp_found[ $mcp_item['id'] ] = in_array( 'title_long', $mcp_item['issues'], true );
	}
} while ( ( $mcp_result['has_more'] ?? false ) && $mcp_page < 30 );
$check( isset( $mcp_found[ $mcp_post ], $mcp_found[ $mcp_own ] ) && ! in_array( false, $mcp_found, true ) && $mcp_result['total'] === count( $mcp_found ) && $mcp_result['total_scanned'] >= $mcp_result['total'], 'issue filter pages through every match once', array( $mcp_found, $mcp_result ) );
$mcp_result = $mcp_data( $mcp_call( $mcp_admin, 'list-terms', array( 'taxonomy' => 'post_tag', 'per_page' => 100 ) ) );
$check( in_array( $mcp_tag, array_column( $mcp_result['items'] ?? array(), 'id' ), true ) && array( 'post_tag' ) === array_values( array_unique( array_column( $mcp_result['items'], 'type' ) ) ) && isset( $mcp_result['items'][0]['issues'] ) && count( $mcp_result['items'] ) === $mcp_result['total'], 'terms of one taxonomy', $mcp_result );
$mcp_result = $mcp_data( $mcp_call( $mcp_admin, 'list-terms', array( 'taxonomy' => 'none-such' ) ) );
$check( array() === ( $mcp_result['items'] ?? null ), 'unknown taxonomy lists nothing', $mcp_result );

/* Redirects, missing pages, Search Console. */
$check( false === ( $mcp_call( $mcp_admin, 'save-redirect', array( 'source' => '/agent-old', 'target' => '/brew/' ) )['isError'] ?? false ) && 301 === $get( '/agent-old/' )['code'], 'agent adds a redirect' );
$mcp_result = $mcp_error( $mcp_call( $mcp_admin, 'save-redirect', array( 'source' => '/loop', 'target' => '/loop' ) ) );
$check( 'loop' === ( $mcp_result['code'] ?? '' ), 'agent cannot save a loop', $mcp_result );
$mcp_rule = $mcp_data( $mcp_call( $mcp_admin, 'list-redirects', array( 'search' => 'agent-old' ) ) )['items'][0] ?? array();
$check( is_int( $mcp_rule['id'] ?? null ) && ! isset( $mcp_rule['source_hash'] ), 'agent lists redirects', $mcp_rule );
$mcp_result = $mcp_error( $mcp_call( $mcp_admin, 'delete-redirect', array( 'id' => $mcp_rule['id'] ?? 0 ) ) );
$check( 'confirmation_required' === ( $mcp_result['code'] ?? '' ) && 301 === $get( '/agent-old/' )['code'], 'deleting needs confirm', $mcp_result );
$mcp_call( $mcp_admin, 'delete-redirect', array( 'id' => $mcp_rule['id'] ?? 0, 'confirm' => true ) );
$check( 404 === $get( '/agent-old/' )['code'], 'agent deletes a redirect' );
$mcp_result = $mcp_data( $mcp_call( $mcp_admin, 'list-not-found' ) );
$check( isset( $mcp_result['total'] ), 'agent lists missing pages without arguments', $mcp_result );
$check( isset( $mcp_error( $mcp_call( $mcp_admin, 'get-search-performance' ) )['code'] ), 'unconnected Search Console is a structured error' );

/* Each call keeps the permissions of its user. */
$mcp_author = $mcp_session( $mcp_headers( $mcp_writer ) );
$mcp_author( 'initialize', $mcp_hello );
$check( $mcp_writer === ( $mcp_data( $mcp_call( $mcp_author, 'get-context' ) )['user']['id'] ?? 0 ), 'an author reads the context' );
$mcp_call( $mcp_author, 'update-seo', array( 'type' => 'post', 'id' => $mcp_own, 'values' => array( 'title' => 'Mine' ) ) );
$check( 'Mine' === ( $mcp_data( $mcp_call( $mcp_author, 'get-seo', array( 'type' => 'post', 'id' => $mcp_own ) ) )['manual']['title'] ?? '' ), 'an author changes own posts' );
$check( true === ( $mcp_call( $mcp_author, 'update-seo', array( 'type' => 'post', 'id' => $mcp_post, 'values' => array( 'title' => 'stolen' ) ) )['isError'] ?? true ) && 'stolen' !== SeoMetaStore::get( 'post', $mcp_post )->text( 'title' ), 'an author cannot change posts of others' );
foreach ( array( 'get-seo' => array( 'type' => 'post', 'id' => $mcp_post ), 'list-content' => array(), 'list-terms' => array(), 'get-settings' => array(), 'list-redirects' => array(), 'update-settings' => array( 'values' => array( 'separator' => '~' ), 'confirm' => true ) ) as $mcp_tool => $mcp_arguments ) {
	$check( true === ( $mcp_call( $mcp_author, $mcp_tool, $mcp_arguments )['isError'] ?? true ), "an author cannot use {$mcp_tool}" );
}

$check( 403 === $mcp_session( $mcp_headers( $mcp_nobody ) )( 'initialize', $mcp_hello )['code'], 'a subscriber cannot connect' );
$check( 401 === $get( '/wp-json/now-open-seo/mcp' )['code'], 'visitors cannot connect' );

/* A browser session, even an administrator's, is not enough. */
$mcp_cookie   = wp_generate_auth_cookie( 1, time() + HOUR_IN_SECONDS, 'logged_in', WP_Session_Tokens::get_instance( 1 )->create( time() + HOUR_IN_SECONDS ) );
$mcp_previous = $_COOKIE[ LOGGED_IN_COOKIE ] ?? null;
// The nonce belongs to the session in this cookie.
$_COOKIE[ LOGGED_IN_COOKIE ] = $mcp_cookie;
wp_set_current_user( 1 );
$mcp_browser = array(
	'Cookie'       => LOGGED_IN_COOKIE . '=' . rawurlencode( $mcp_cookie ),
	'X-WP-Nonce'   => wp_create_nonce( 'wp_rest' ),
	'Content-Type' => 'application/json',
	'Accept'       => 'application/json, text/event-stream',
);
if ( null === $mcp_previous ) {
	unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
} else {
	$_COOKIE[ LOGGED_IN_COOKIE ] = $mcp_previous;
}
$check( 200 === $get( '/wp-json/wp/v2/users/me', array( 'headers' => $mcp_browser ) )['code'], 'the browser session is signed in' );
$check( 403 === $mcp_session( $mcp_browser )( 'initialize', $mcp_hello )['code'], 'a browser session cannot connect' );

/* Calls are limited per user. A new minute may start on the way, so allow two windows. */
wp_set_current_user( $mcp_writer );
$mcp_result = null;
for ( $mcp_page = 0; $mcp_page < 241 && ! is_wp_error( $mcp_result ); ++$mcp_page ) {
	$mcp_result = wp_get_ability( 'now-open-seo/get-context' )->execute();
}
$check( is_wp_error( $mcp_result ) && 'rate_limited' === $mcp_result->get_error_code() && true === json_decode( $mcp_result->get_error_message(), true )['error']['retryable'], 'too many calls are refused', $mcp_result );
$mcp_bare = json_decode( \NowOpenSeo\Mcp\ToolResult::format( new WP_Error( 'bare', 'Bare error' ) )->get_error_message(), true );
$check( array() === ( $mcp_bare['error']['details'] ?? null ), 'error without data formats details as empty object', $mcp_bare );
wp_set_current_user( 1 );
Settings::update( array( 'mcp_access' => 'read' ) );
