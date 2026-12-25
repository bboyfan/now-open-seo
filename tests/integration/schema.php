<?php
/**
 * Typed structured data: what is stored, what the editor is told and what the
 * page publishes. Loaded by tests/integration.php.
 *
 * phpcs:disable
 */

use NowOpenSeo\Data\SeoMetaStore;

wp_set_current_user( 1 );

/* Storage keeps encoded addresses and never drops data for an invalid value. */
$sd_post = $post( array( 'post_title' => 'Schema Fields', 'post_name' => 'schema-fields' ) );
$sd_url  = 'https://example.com/%E8%8F%9C?q=%ab';
SeoMetaStore::save( 'post', $sd_post, array( 'schema_data' => wp_json_encode( array( 'image' => $sd_url, 'name' => '<b>100%25</b> tea', 'ingredients' => "Flour\nWater" ) ) ) );
$sd_stored = (string) SeoMetaStore::get( 'post', $sd_post )->text( 'schema_data' );
$check( array( 'image' => $sd_url, 'name' => '100%25 tea', 'ingredients' => "Flour\nWater" ) === json_decode( $sd_stored, true ), 'schema data keeps percent sequences and lines and strips tags', $sd_stored );
foreach ( array( '{"name":', '"text"', '["a"]' ) as $sd_invalid ) {
	$sd_refused = SeoMetaStore::save( 'post', $sd_post, array( 'schema_data' => $sd_invalid ) );
	$check( array( 'schema_data' ) === $sd_refused && $sd_stored === SeoMetaStore::get( 'post', $sd_post )->text( 'schema_data' ), "invalid schema data {$sd_invalid} keeps the stored data", $sd_refused );
}
$sd_preview = $rest( 'POST', '/now-open-seo/v1/preview', array( 'type' => 'post', 'id' => $sd_post, 'overrides' => array( 'schema_data' => '{"name":' ) ) )->get_data();
$check( 1 === count( $sd_preview['warnings'] ), 'the editor warns about schema data that will not be saved', $sd_preview['warnings'] );
$check( array() === SeoMetaStore::save( 'post', $sd_post, array( 'schema_data' => '{}' ) ) && null === SeoMetaStore::get( 'post', $sd_post )->text( 'schema_data' ), 'an empty object removes schema data' );

/* The editor hears which values are missing, and the page leaves the type out until then. */
$sd_preview = $rest( 'POST', '/now-open-seo/v1/preview', array( 'type' => 'post', 'id' => $sd_post, 'overrides' => array( 'schema_type' => 'Event' ) ) )->get_data();
$sd_draft = $post( array( 'post_title' => 'Draft job', 'post_status' => 'draft' ) );
$sd_job   = $rest( 'POST', '/now-open-seo/v1/preview', array( 'type' => 'post', 'id' => $sd_draft, 'overrides' => array( 'schema_type' => 'JobPosting' ) ) )->get_data();
$check( ! in_array( 'date_posted', $sd_job['schema']['missing'] ?? array( 'date_posted' ), true ), 'a draft is not asked for the date that publishing supplies', $sd_job['schema'] );
$sd_item = $post( array( 'post_title' => 'Typed product', 'post_type' => 'product' ) );
$sd_shop = $rest( 'POST', '/now-open-seo/v1/preview', array( 'type' => 'post', 'id' => $sd_item, 'overrides' => array( 'schema_type' => 'Review' ) ) )->get_data();
$check( 'Product' === ( $sd_shop['schema']['replaced_by'] ?? '' ), 'the preview says a product page keeps its Product data', $sd_shop['schema'] );
wp_delete_post( $sd_draft, true );
wp_delete_post( $sd_item, true );
$check( array( 'start_date', 'location_name', 'location_address' ) === ( $sd_preview['schema']['missing'] ?? null ) && '' !== ( $sd_preview['schema']['default'] ?? '' ), 'the preview lists the missing Event fields', $sd_preview['schema'] );
SeoMetaStore::save( 'post', $sd_post, array( 'schema_type' => 'Event' ) );
$sd_nodes = $graph( $get( get_permalink( $sd_post ) )['body'] )['nodes'];
$check( ! isset( $sd_nodes['Event'] ) && isset( $sd_nodes['WebPage'] ), 'an incomplete Event is not published', $sd_nodes );

/* A video page describes its embed once. */
wp_update_post( array( 'ID' => $sd_post, 'post_content' => "Watch this.\n\nhttps://www.youtube.com/watch?v=dQw4w9WgXcQ\n" ) );
SeoMetaStore::save( 'post', $sd_post, array( 'schema_type' => 'VideoObject' ) );
$sd_body = $get( get_permalink( $sd_post ) )['body'];
$check( 1 === substr_count( $sd_body, '"@type":"VideoObject"' ) && str_contains( $sd_body, '#videoobject' ), 'the typed video replaces the detected embed', $graph( $sd_body )['nodes'] );

/* The author node carries no login-derived name. */
$sd_person = $graph( $get( get_author_posts_url( 1 ) )['body'] )['nodes']['Person'] ?? array();
$check( isset( $sd_person['name'] ) && ! isset( $sd_person['alternateName'] ), 'Person has no alternateName', $sd_person );

wp_delete_post( $sd_post, true );
