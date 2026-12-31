<?php
/**
 * Integration checks for Sitemap lastmod, FreezeModifiedDate, CleanFilenames,
 * BlockBindings, PreferredSource, MetadataCsv, SeoAlerts, BrokenLinks,
 * shipping markup, Expanded Schemas, AgentReady and Builtin MCP / OAuth 2.1.
 *
 * phpcs:disable
 */

use NowOpenSeo\Data\Database;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Feature\AgentReady;
use NowOpenSeo\Feature\BlockBindings;
use NowOpenSeo\Feature\BrokenLinks;
use NowOpenSeo\Feature\CleanFilenames;
use NowOpenSeo\Feature\FreezeModifiedDate;
use NowOpenSeo\Feature\PreferredSource;
use NowOpenSeo\Feature\SeoAlerts;
use NowOpenSeo\Integration\MetadataCsv;
use NowOpenSeo\Mcp\OauthStore;

wp_set_current_user( 1 );
$nf_settings = get_option( Settings::OPTION );

/* 1. XML Sitemap <lastmod> */
$nf_map = $get( '/wp-sitemap-posts-post-1.xml' )['body'];
$check( str_contains( $nf_map, '<lastmod>' ) && 1 === preg_match( '/<lastmod>\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00<\/lastmod>/', $nf_map ), 'sitemap entries include UTC ISO 8601 lastmod', substr( $nf_map, 0, 500 ) );

/* 2. CleanFilenames */
Settings::update( array( 'clean_filename' => true ) );
$check( 'cafe-茶-2026.jpg' === CleanFilenames::filter( 'Café • 茶 2026?.JPG' ), 'CleanFilenames normalizes diacritics and preserves CJK' );
Settings::update( array( 'clean_filename' => false ) );

/* 3. FreezeModifiedDate (including ISO Z timezone handling & bool true save) */
$nf_post = $post( array( 'post_title' => 'Freeze Me', 'post_name' => 'freeze-me' ) );
global $wpdb;
$wpdb->update( $wpdb->posts, array( 'post_modified' => '2022-05-01 10:00:00', 'post_modified_gmt' => '2022-05-01 10:00:00' ), array( 'ID' => $nf_post ) );
clean_post_cache( $nf_post );
SeoMetaStore::save( 'post', $nf_post, array( 'freeze_modified_date' => true ) );
$check( '1' === SeoMetaStore::get( 'post', $nf_post )->text( 'freeze_modified_date' ), 'freeze_modified_date accepts boolean true' );
wp_update_post( array( 'ID' => $nf_post, 'post_title' => 'Freeze Me Updated' ) );
$check( '2022-05-01 10:00:00' === get_post( $nf_post )->post_modified, 'FreezeModifiedDate preserves modified date', get_post( $nf_post )->post_modified );
$nf_parsed = FreezeModifiedDate::parse_custom( '2026-12-25T10:30:00Z' );
$check( '2026-12-25 10:30:00' === ( $nf_parsed['post_modified_gmt'] ?? '' ), 'parse_custom preserves UTC instant on Z timestamps', $nf_parsed );
SeoMetaStore::save( 'post', $nf_post, array( 'custom_modified_date' => '2024-07-15' ) );
wp_update_post( array( 'ID' => $nf_post, 'post_title' => 'Freeze Me Custom' ) );
$check( str_starts_with( get_post( $nf_post )->post_modified, '2024-07-15' ), 'custom_modified_date overrides modified date', get_post( $nf_post )->post_modified );

/* 4. BlockBindings (draft privacy guard + resolved value) */
SeoMetaStore::save( 'post', $nf_post, array( 'title' => 'Bound SEO Title', 'description' => 'Bound desc' ) );
$nf_block = (object) array( 'context' => array( 'postId' => $nf_post ) );
$check( 'Bound SEO Title' === BlockBindings::get_value( array( 'key' => 'seo_title' ), $nf_block ) && 'Bound desc' === BlockBindings::get_value( array( 'key' => 'meta_description' ), $nf_block ), 'BlockBindings returns resolved SEO title and description' );
$nf_draft = $post( array( 'post_title' => 'Secret Draft', 'post_status' => 'draft' ) );
SeoMetaStore::save( 'post', $nf_draft, array( 'title' => 'Draft SEO Secret' ) );
wp_set_current_user( 0 );
$check( null === BlockBindings::get_value( array( 'key' => 'seo_title' ), (object) array( 'context' => array( 'postId' => $nf_draft ) ) ), 'BlockBindings hides draft SEO metadata from visitors' );
wp_set_current_user( 1 );
wp_delete_post( $nf_draft, true );

/* 5. PreferredSource (strips path without scheme) */
$nf_ps = PreferredSource::render_shortcode( array( 'domain' => 'example.com/news', 'label' => 'Follow us' ) );
$check( str_contains( $nf_ps, 'https://www.google.com/preferences/favorites?q=example.com"' ) && str_contains( $nf_ps, 'Follow us' ), 'PreferredSource strips bare subpath and renders link', $nf_ps );
$nf_ps = PreferredSource::render_shortcode( array( 'mode' => 'google', 'theme' => 'dark' ) );
$check( 1 === preg_match( '#<div google-favorites-btn [^>]*data-theme="dark"[^>]*></div>#', $nf_ps ), 'PreferredSource renders the documented empty element for Google\'s button', $nf_ps );

/* 6. MetadataCsv export + formula neutralization + SEOPress aliases + duplicate header & blank flag guards */
$nf_stream = fopen( 'php://temp', 'r+' );
MetadataCsv::export( $nf_stream, array( 'post' ) );
$nf_csv = stream_get_contents( $nf_stream, null, 0 );
fclose( $nf_stream );
$check( str_starts_with( $nf_csv, "\xEF\xBB\xBF" ) && str_contains( $nf_csv, 'Bound SEO Title' ), 'MetadataCsv exports UTF-8 BOM CSV' );
$nf_res = MetadataCsv::import( "id,type,meta_title,noindex\n{$nf_post},post,=SUM(1),yes\n" );
$check( 1 === $nf_res['saved'] && '=SUM(1)' === SeoMetaStore::get( 'post', $nf_post )->text( 'title' ) && ! SeoMetaStore::get( 'post', $nf_post )->allows( 'robots_index' ), 'MetadataCsv imports SEOPress aliases and inverted noindex', $nf_res );
// Blank robots_index must NOT clear existing noindex.
MetadataCsv::import( "id,type,robots_index\n{$nf_post},post,\n" );
$check( ! SeoMetaStore::get( 'post', $nf_post )->allows( 'robots_index' ), 'MetadataCsv leaves existing noindex when cell is blank' );
// Dual headers (robots_index + noindex): robots_index wins and must NOT be inverted.
MetadataCsv::import( "id,type,robots_index,noindex\n{$nf_post},post,1,yes\n" );
$check( SeoMetaStore::get( 'post', $nf_post )->allows( 'robots_index' ), 'MetadataCsv does not invert adopted robots_index when noindex column also exists' );

/* 7. Expanded Schema output on frontend */
SeoMetaStore::save( 'post', $nf_post, array( 'schema_type' => 'Event', 'schema_data' => wp_json_encode( array( 'start_date' => '2026-12-31T19:00+08:00', 'location_name' => 'Tea Hall', 'location_address' => '1 Main St, Taipei' ) ) ) );
$nf_graph = $graph( $get( get_permalink( $nf_post ) )['body'] );
$check( isset( $nf_graph['nodes']['Event'] ) && 'PostalAddress' === ( $nf_graph['nodes']['Event']['location']['address']['@type'] ?? '' ), 'Event schema rendered in JSON-LD graph', $nf_graph['nodes'] );

/* 8. SeoAlerts & robots.txt group parsing */
$check( false === SeoAlerts::blocks_all_crawlers( "User-agent: *\nAllow: /\n\nUser-agent: GPTBot\nDisallow: /\n" ), 'SeoAlerts does not flag bot-specific Disallow: / as sitewide block' );
$check( true === SeoAlerts::blocks_all_crawlers( "User-agent: *\nDisallow: /\n" ), 'SeoAlerts detects real User-agent: * Disallow: /' );
$nf_health = SeoAlerts::site_health_test();
$check( in_array( $nf_health['status'] ?? '', array( 'good', 'recommended', 'critical' ), true ), 'SeoAlerts integrates with Site Health', $nf_health );

/* 9. BrokenLinks table & status */
$nf_table = Database::broken_links();
$check( $nf_table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $nf_table ) ), 'BrokenLinks table created' );
$check( is_int( BrokenLinks::status()['found'] ), 'BrokenLinks status returns count' );

/* 10. Shipping is published once, by the Organization, not on every product offer */
$nf_zone = new WC_Shipping_Zone();
$nf_zone->set_zone_name( 'TW Test' );
$nf_zone->add_location( 'TW', 'country' );
$nf_zone->save();
$nf_method = $nf_zone->add_shipping_method( 'flat_rate' );
update_option( "woocommerce_flat_rate_{$nf_method}_settings", array( 'title' => 'Home Delivery', 'tax_status' => 'none', 'cost' => '80' ) );
Settings::update( array( 'handling_days_min' => '1', 'handling_days_max' => '2', 'transit_days_min' => '2', 'transit_days_max' => '3' ) );
$nf_prod = new WC_Product_Simple();
$nf_prod->set_props( array( 'name' => 'Shipped Mug', 'slug' => 'shipped-mug', 'regular_price' => '300', 'status' => 'publish' ) );
$nf_prod_id  = $nf_prod->save();
$nf_pbody    = $get( get_permalink( $nf_prod_id ) )['body'];
$check( isset( $graph( $nf_pbody )['nodes']['Product']['offers'] ) && ! str_contains( $nf_pbody, 'shippingDetails' ), 'product offers carry no shippingDetails', $graph( $nf_pbody )['nodes'] );
$nf_home = $graph( $get( '/' )['body'] );
$check( isset( $nf_home['nodes']['ShippingService'] ), 'the front page publishes the shipping service', $nf_home['nodes'] );
wp_delete_post( $nf_prod_id, true );
delete_option( "woocommerce_flat_rate_{$nf_method}_settings" );
$nf_zone->delete();

/* 11. AgentReady */
Settings::update( array( 'agent_ready_enabled' => true ) );
wp_update_post( array( 'ID' => $nf_post, 'post_content' => '<!-- wp:paragraph --><p>Agent body.</p><!-- /wp:paragraph -->' ) );
$nf_md = $get( add_query_arg( 'format', 'md', get_permalink( $nf_post ) ) );
$check( 200 === $nf_md['code'] && str_contains( $nf_md['body'], '# Freeze Me Custom' ) && str_contains( $nf_md['body'], "\n\nAgent body." ) && ! str_contains( $nf_md['body'], 'wp:paragraph' ), 'AgentReady serves Markdown negotiation on ?format=md', $nf_md );
$nf_md = $get( get_permalink( $nf_post ), array( 'headers' => array( 'Accept' => 'text/html, text/markdown' ) ) );
$check( 200 === $nf_md['code'] && str_starts_with( $nf_md['body'], '# Freeze Me Custom' ), 'AgentReady serves Markdown on the Accept header', $nf_md['code'] );
$nf_robots = $get( '/robots.txt' )['body'];
$check( str_contains( $nf_robots, 'Content-Signal:' ), 'AgentReady injects Content-Signal into robots.txt', $nf_robots );
$nf_well = $get( '/.well-known/agent-card.json' );
$check( 200 === $nf_well['code'] && str_contains( $nf_well['body'], 'fetch-markdown' ), 'AgentReady serves /.well-known/agent-card.json', $nf_well['code'] );

/* 12. Built-in MCP Server + OAuth 2.1 (distinct namespace now-open-seo-mcp) */
Settings::update( array( 'mcp_access' => 'write', 'mcp_builtin_enabled' => true, 'mcp_oauth_enabled' => true ) );
$nf_meta = $get( '/.well-known/oauth-protected-resource/wp-json/now-open-seo-mcp/v1' );
$check( 200 === $nf_meta['code'] && str_contains( $nf_meta['body'], 'mcp.read' ), 'OAuth 2.1 protected resource metadata served on dedicated path', $nf_meta['code'] );
$nf_other = $get( '/.well-known/oauth-protected-resource/wp-json/other-plugin/v1' );
$check( 404 === $nf_other['code'], 'OAuth discovery does not hijack other plugins well-known paths', $nf_other['code'] );
$nf_unauth = $get( '/wp-json/now-open-seo-mcp/v1' );
$check( 401 === $nf_unauth['code'], 'Built-in MCP rejects anonymous GET with 401', $nf_unauth['code'] );

// Issue read-only token and test initialize, tools/list, write block, non-array JSON and batch reject.
$nf_tokens = OauthStore::issue_tokens( 'test-client', 1, 'mcp.read', home_url( '/wp-json/now-open-seo-mcp/v1' ) );
$nf_mcp    = static function ( mixed $payload ) use ( $nf_tokens ): array {
	$resp = wp_remote_post(
		home_url( '/wp-json/now-open-seo-mcp/v1' ),
		array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $nf_tokens['access_token'],
				'Content-Type'  => 'application/json',
			),
			'body'    => is_string( $payload ) ? $payload : wp_json_encode( $payload ),
		)
	);
	return array(
		'code' => (int) wp_remote_retrieve_response_code( $resp ),
		'body' => json_decode( (string) wp_remote_retrieve_body( $resp ), true ),
	);
};
$nf_init = $nf_mcp( array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => array( 'protocolVersion' => '2025-06-18' ) ) );
$check( '2025-06-18' === ( $nf_init['body']['result']['protocolVersion'] ?? '' ), 'Built-in MCP initializes over OAuth Bearer', $nf_init );
$nf_list  = $nf_mcp( array( 'jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list' ) );
$nf_names = array_column( $nf_list['body']['result']['tools'] ?? array(), 'name' );
$check( in_array( 'now-open-seo-get-context', $nf_names, true ) && ! in_array( 'now-open-seo-update-seo', $nf_names, true ), 'Read-only OAuth token hides write tools', $nf_names );
$nf_write = $nf_mcp( array( 'jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => array( 'name' => 'now-open-seo-update-seo', 'arguments' => array( 'type' => 'post', 'id' => $nf_post, 'values' => array( 'title' => 'Nope' ) ) ) ) );
$check( true === ( $nf_write['body']['result']['isError'] ?? false ), 'Read-only OAuth token blocks write tool execution', $nf_write );
$nf_batch = $nf_mcp( array( array( 'jsonrpc' => '2.0', 'id' => 4, 'method' => 'ping' ) ) );
$check( -32600 === ( $nf_batch['body']['error']['code'] ?? 0 ), 'Built-in MCP rejects JSON-RPC batch arrays', $nf_batch );
$nf_null = $nf_mcp( 'null' );
$check( -32700 === ( $nf_null['body']['error']['code'] ?? 0 ), 'Built-in MCP rejects non-object JSON without crashing', $nf_null );

// Full token becomes read-only immediately when site-wide mcp_access is lowered to read.
$nf_full = OauthStore::issue_tokens( 'test-client', 1, 'mcp', home_url( '/wp-json/now-open-seo-mcp/v1' ) );
Settings::update( array( 'mcp_access' => 'read' ) );
$nf_demoted = wp_remote_post(
	home_url( '/wp-json/now-open-seo-mcp/v1' ),
	array(
		'headers' => array(
			'Authorization' => 'Bearer ' . $nf_full['access_token'],
			'Content-Type'  => 'application/json',
		),
		'body'    => wp_json_encode( array( 'jsonrpc' => '2.0', 'id' => 5, 'method' => 'tools/call', 'params' => array( 'name' => 'now-open-seo-update-seo', 'arguments' => array( 'type' => 'post', 'id' => $nf_post, 'values' => array( 'title' => 'No' ) ) ) ) ),
	)
);
$check( true === ( json_decode( (string) wp_remote_retrieve_body( $nf_demoted ), true )['result']['isError'] ?? false ), 'Downgrading mcp_access enforces read-only on existing full token' );
// Revoking refresh token also revokes paired access token.
OauthStore::revoke( $nf_full['refresh_token'] );
$check( null === OauthStore::find_token( $nf_full['access_token'], 'access' ), 'Revoking refresh token immediately revokes paired access token' );
Settings::update( array( 'mcp_access' => 'write' ) );

// Dynamic client registration enforces HTTPS/localhost and rejects unsupported auth methods.
$nf_dcr = wp_remote_post(
	home_url( '/wp-json/now-open-seo-mcp/v1/register' ),
	array(
		'headers' => array( 'Content-Type' => 'application/json' ),
		'body'    => wp_json_encode( array( 'client_name' => 'Test App', 'redirect_uris' => array( 'https://client.example.com/cb' ) ) ),
	)
);
$check( 201 === (int) wp_remote_retrieve_response_code( $nf_dcr ), 'OAuth DCR registers HTTPS client' );
$nf_dcr_bad = wp_remote_post(
	home_url( '/wp-json/now-open-seo-mcp/v1/register' ),
	array(
		'headers' => array( 'Content-Type' => 'application/json' ),
		'body'    => wp_json_encode( array( 'client_name' => 'Bad', 'redirect_uris' => array( 'http://evil.example.com/cb' ) ) ),
	)
);
$check( 400 === (int) wp_remote_retrieve_response_code( $nf_dcr_bad ), 'OAuth DCR rejects non-HTTPS non-localhost redirect URI' );

OauthStore::revoke( $nf_tokens['access_token'] );
delete_option( 'now_open_seo_oauth_clients' );
wp_delete_post( $nf_post, true );
false === $nf_settings ? delete_option( Settings::OPTION ) : update_option( Settings::OPTION, $nf_settings );
