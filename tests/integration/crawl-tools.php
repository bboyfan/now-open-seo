<?php
/**
 * Integration checks for agent Markdown, health alerts and the broken link scan.
 *
 * phpcs:disable
 */

use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Feature\BrokenLinks;
use NowOpenSeo\Feature\SeoAlerts;

$ct_settings = get_option( Settings::OPTION );

/* Agent readiness: nothing for protected or noindex posts, and the signals match the switches. */
Settings::update( array( 'agent_ready_enabled' => true, 'ai_search' => false, 'ai_training' => false, 'mcp_access' => 'off', 'mcp_builtin_enabled' => false ) );
$ct_open   = $post( array( 'post_title' => 'Agent Open', 'post_content' => '<p>Open words.</p>' ) );
$ct_hidden = $post( array( 'post_title' => 'Agent Noindex', 'post_content' => '<p>Noindex words.</p>' ) );
$ct_locked = $post( array( 'post_title' => 'Agent Locked', 'post_content' => '<p>Locked words.</p>', 'post_password' => 'x' ) );
SeoMetaStore::save( 'post', $ct_hidden, array( 'robots_index' => false ) );
foreach ( array( $ct_hidden => 'Noindex words', $ct_locked => 'Locked words' ) as $ct_id => $ct_words ) {
	$ct_body = $get( add_query_arg( 'format', 'md', get_permalink( $ct_id ) ) )['body'];
	$check( ! str_contains( $ct_body, '> URL:' ), "no Markdown for {$ct_words}", substr( $ct_body, 0, 300 ) );
}
$ct_home = $get( '/?format=md' )['body'];
$check( str_contains( $ct_home, '[Agent Open]' ) && ! str_contains( $ct_home, 'Agent Noindex' ) && ! str_contains( $ct_home, 'Agent Locked' ), 'Markdown home list leaves out noindex and protected posts', $ct_home );
$ct_robots = $get( '/robots.txt' )['body'];
$check( str_contains( $ct_robots, 'Content-Signal: search=yes, ai-input=no, ai-train=no' ), 'Content-Signal keeps search allowed when AI use is off', $ct_robots );
$ct_card = json_decode( $get( '/.well-known/mcp.json' )['body'], true );
$check( array() === ( $ct_card['servers'] ?? null ), 'mcp.json names no server while MCP is off', $ct_card );
$ct_block = $post( array( 'post_title' => 'Agent Blocks', 'post_content' => '<!-- wp:paragraph --><p>Shown words.</p><!-- /wp:paragraph --><!-- wp:paragraph {"metadata":{"blockVisibility":false}} --><p>Withheld words.</p><!-- /wp:paragraph -->' ) );
$ct_body  = $get( add_query_arg( 'format', 'md', get_permalink( $ct_block ) ) )['body'];
$check( str_contains( $ct_body, 'Shown words.' ) && ! str_contains( $ct_body, 'Withheld words.' ), 'Markdown leaves out blocks that are hidden on the page', $ct_body );
foreach ( array( $ct_open, $ct_hidden, $ct_locked, $ct_block ) as $ct_id ) {
	wp_delete_post( $ct_id, true );
}

/* Health alerts: answers are faked, so nothing depends on the network. */
Settings::update( array( 'seo_alerts_enabled' => true, 'sitemap_enabled' => true ) );
$ct_answers = array();
$ct_asked   = array();
$ct_fake    = static function ( $pre, $args, $url ) use ( &$ct_answers, &$ct_asked ) {
	$ct_asked[] = $url;
	$kind       = str_ends_with( $url, 'robots.txt' ) ? 'robots' : ( str_contains( $url, 'sitemap' ) ? 'sitemap' : 'home' );
	$code       = $ct_answers[ $kind ] ?? 200;
	if ( 'timeout' === $code ) {
		return new WP_Error( 'http_request_failed', 'Operation timed out' );
	}
	return array( 'response' => array( 'code' => $code ), 'headers' => array(), 'body' => 'sitemap' === $kind ? '<urlset></urlset>' : '' );
};
$ct_mails = 0;
$ct_mail  = static function () use ( &$ct_mails ): bool {
	++$ct_mails;
	return true;
};
add_filter( 'pre_http_request', $ct_fake, 10, 3 );
add_filter( 'pre_wp_mail', $ct_mail );
delete_option( SeoAlerts::STATE_OPTION );

$ct_answers = array( 'robots' => 404 );
$ct_checks  = SeoAlerts::diagnose();
$check( 'pass' === $ct_checks['robots_txt']['status'] && in_array( 'http://localhost:8899/robots.txt', $ct_asked, true ), 'a missing robots.txt at the host root is fine', array( $ct_checks, $ct_asked ) );
$ct_answers = array( 'robots' => 503 );
$check( 'error' === SeoAlerts::diagnose()['robots_txt']['status'], 'a failing robots.txt is an error' );
$ct_answers = array( 'home' => 500 );
SeoAlerts::run_cron();
$ct_answers = array( 'home' => 'timeout' );
SeoAlerts::run_cron();
$check( 'recommended' === SeoAlerts::site_health_test()['status'], 'a timeout is reported as unfinished, not as healthy or critical' );
$ct_answers = array( 'home' => 500 );
SeoAlerts::run_cron();
$check( 1 === $ct_mails, 'a broken home page mails once, also across a timeout', $ct_mails );
remove_filter( 'pre_wp_mail', $ct_mail );
remove_filter( 'pre_http_request', $ct_fake, 10 );
delete_option( SeoAlerts::STATE_OPTION );

/* Broken links: only missing pages, server errors and unknown domains. */
$ct_links = array(
	'http://links.example/404',
	'http://links.example/410',
	'http://links.example/500',
	'http://links.example/401',
	'http://links.example/403',
	'http://links.example/429',
	'http://localhost/timeout',
	'http://no-such-host.invalid/',
	'http://127.0.0.1/refused',
);
$ct_source = $post( array( 'post_title' => 'Links', 'post_content' => implode( '', array_map( static fn( string $url ): string => '<a href="' . $url . '">x</a>', $ct_links ) ) ) );
$ct_fake   = static function ( $pre, $args, $url ) {
	if ( str_contains( $url, 'timeout' ) || str_contains( $url, '.invalid' ) || str_contains( $url, 'refused' ) ) {
		return new WP_Error( 'http_request_failed', 'A valid URL was not provided.' );
	}
	$code = preg_match( '#^http://links\.example/(\d{3})$#', $url, $m ) ? (int) $m[1] : 200;
	return array( 'response' => array( 'code' => $code ), 'headers' => array(), 'body' => '' );
};
add_filter( 'pre_http_request', $ct_fake, 10, 3 );
BrokenLinks::start();
for ( $ct_status = BrokenLinks::status(); $ct_status['running']; $ct_status = BrokenLinks::status() ) {
	BrokenLinks::run_batch( $ct_status['offset'] );
}
$ct_found = array();
foreach ( BrokenLinks::results( 500 ) as $ct_row ) {
	if ( (int) $ct_row->source_id === $ct_source ) {
		$ct_found[] = $ct_row->url;
	}
}
sort( $ct_found );
$check( array( 'http://links.example/404', 'http://links.example/410', 'http://links.example/500', 'http://no-such-host.invalid/' ) === $ct_found, 'broken link scan records only real failures', $ct_found );
$check( $ct_status['total'] > 0 && $ct_status['offset'] === $ct_status['total'], 'broken link scan checks every item', $ct_status );
$check( false === wp_next_scheduled( BrokenLinks::BATCH_EVENT, array( $ct_status['offset'] ) ) && ! array_filter( (array) _get_cron_array(), static fn( $hooks ): bool => isset( $hooks[ BrokenLinks::BATCH_EVENT ] ) ), 'a finished scan leaves no batch scheduled', _get_cron_array() );
/* Stop arrives from another request while a batch is checking links. */
$ct_stop = static function ( $pre ) {
	BrokenLinks::stop();
	return $pre;
};
add_filter( 'pre_http_request', $ct_stop, 9 );
BrokenLinks::start();
BrokenLinks::run_batch( 0 );
$check( ! BrokenLinks::status()['running'], 'a running batch does not undo Stop', BrokenLinks::status() );
remove_filter( 'pre_http_request', $ct_stop, 9 );
remove_filter( 'pre_http_request', $ct_fake, 10 );
BrokenLinks::clear();
wp_unschedule_hook( BrokenLinks::BATCH_EVENT );
wp_delete_post( $ct_source, true );

false === $ct_settings ? delete_option( Settings::OPTION ) : update_option( Settings::OPTION, $ct_settings );
