<?php
/**
 * HTML sitemap, llms.txt and Search Console caches, loaded by
 * tests/integration.php.
 *
 * phpcs:disable
 */

use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Integration\SearchConsole\SearchConsole;

wp_set_current_user( 1 );
$ls_settings = get_option( Settings::OPTION );
Settings::update( array( 'llms_enabled' => true ) );

$ls_top    = $post( array( 'post_type' => 'page', 'post_title' => 'Map top', 'post_name' => 'map-top' ) );
$ls_child  = $post( array( 'post_type' => 'page', 'post_title' => 'Map child', 'post_name' => 'map-child', 'post_parent' => $ls_top ) );
$ls_hidden = $post( array( 'post_type' => 'page', 'post_title' => 'Map hidden', 'post_name' => 'map-hidden' ) );
SeoMetaStore::save( 'post', $ls_hidden, array( 'robots_index' => false ) );
$post( array( 'post_type' => 'page', 'post_title' => 'Map locked', 'post_name' => 'map-locked', 'post_password' => 'x' ) );
$post( array( 'post_title' => 'Map older', 'post_name' => 'map-older', 'post_date' => '2001-01-01 00:00:00' ) );
$post( array( 'post_title' => 'Map newer &amp; fresh', 'post_name' => 'map-newer', 'post_date' => '2002-01-01 00:00:00' ) );
$post( array( 'post_type' => 'page', 'post_title' => 'Site map', 'post_name' => 'site-map', 'post_content' => '<!-- wp:shortcode -->[now_open_seo_sitemap types="page,post"]<!-- /wp:shortcode -->' ) );

$ls_map = static function () use ( $get ): string {
	preg_match( '#<div class="now-open-seo-sitemap">(.*?)</div>#s', $get( '/site-map/' )['body'], $found );
	return $found[1] ?? '';
};
$ls_list = $ls_map();
$check( str_contains( $ls_list, '>Map top</a><ul><li><a href="' . home_url( '/map-top/map-child/' ) . '">Map child</a>' ), 'HTML sitemap nests pages', $ls_list );
$check( '' !== $ls_list && ! str_contains( $ls_list, 'Map hidden' ) && ! str_contains( $ls_list, 'Map locked' ) && ! str_contains( $ls_list, '>Site map<' ), 'HTML sitemap leaves out hidden, locked and itself', $ls_list );
$check( str_contains( $ls_list, 'Map newer &amp; fresh' ) && ! str_contains( $ls_list, '&amp;amp;' ) && strpos( $ls_list, 'Map newer' ) < strpos( $ls_list, 'Map older' ), 'HTML sitemap lists newest posts first without double-escaping', $ls_list );
$ls_llms = $get( '/llms.txt' )['body'];
$check( str_contains( $ls_llms, '/map-top/map-child/' ) && ! str_contains( $ls_llms, 'Map hidden' ) && ! str_contains( $ls_llms, 'Map locked' ), 'llms.txt follows the same rules', $ls_llms );

SeoMetaStore::save( 'post', $ls_child, array( 'robots_index' => false ) );
$ls_list = $ls_map();
$check( str_contains( $ls_list, 'Map top' ) && ! str_contains( $ls_list, 'Map child' ), 'HTML sitemap follows a noindex at once', $ls_list );
$check( ! str_contains( $get( '/llms.txt' )['body'], '/map-top/map-child/' ), 'llms.txt follows a noindex at once' );

update_option( Settings::OPTION, $ls_settings );

/* A new connection does not show what the old one fetched. */
$ls_clicks = 1;
$ls_google = static function ( $pre, $args, $url ) use ( &$ls_clicks ) {
	if ( ! str_contains( $url, 'googleapis.com' ) ) {
		return $pre;
	}
	$body = str_contains( $url, 'oauth2' )
		? array( 'access_token' => 'test', 'expires_in' => 3600 )
		: array( 'rows' => array( array( 'clicks' => $ls_clicks ) ), 'errors' => $ls_clicks );
	return array( 'response' => array( 'code' => 200, 'message' => '' ), 'body' => wp_json_encode( $body ), 'headers' => array(), 'cookies' => array() );
};
add_filter( 'pre_http_request', $ls_google, 10, 3 );
openssl_pkey_export( openssl_pkey_new( array( 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA ) ), $ls_pem );
$ls_key = wp_json_encode( array( 'type' => 'service_account', 'client_email' => 'seo@example.iam.gserviceaccount.com', 'private_key' => $ls_pem ) );
$ls_seen = static fn(): array => array( SearchConsole::performance()['clicks'] ?? null, SearchConsole::performance( 7 )['clicks'] ?? null, SearchConsole::sitemap_status()['errors'] ?? null );

SearchConsole::connect( $ls_key );
$check( array( 1, 1, 1 ) === $ls_seen(), 'connected Search Console answers', $ls_seen() );
$ls_clicks = 2;
$check( array( 1, 1, 1 ) === $ls_seen(), 'Search Console answers are cached', $ls_seen() );
SearchConsole::connect( $ls_key );
$check( array( 2, 2, 2 ) === $ls_seen(), 'connecting again drops cached answers', $ls_seen() );
$ls_clicks = 3;
SearchConsole::disconnect();
SearchConsole::connect( $ls_key );
$check( array( 3, 3, 3 ) === $ls_seen(), 'disconnecting drops cached answers', $ls_seen() );
SearchConsole::disconnect();
remove_filter( 'pre_http_request', $ls_google, 10 );
