<?php
/**
 * Integration checks that CSV import keeps stored data, uploads keep safe
 * names and the frozen modified date only holds for published managed posts.
 *
 * phpcs:disable
 */

use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Integration\MetadataCsv;

global $wpdb;
wp_set_current_user( 1 );
$df_settings = get_option( Settings::OPTION );

/* CSV import */
$df_post = $post( array( 'post_title' => 'CSV Target' ) );
SeoMetaStore::save( 'post', $df_post, array( 'title' => 'Kept title', 'description' => 'Kept description', 'canonical' => 'https://example.com/original/', 'robots_index' => false ) );
MetadataCsv::import( "id,type,seo_title,seo_description,canonical,robots_index\n{$df_post},post,New title,,,\n" );
$df_seo = SeoMetaStore::get( 'post', $df_post );
$check( 'New title' === $df_seo->text( 'title' ) && 'Kept description' === $df_seo->text( 'description' ) && 'https://example.com/original/' === $df_seo->text( 'canonical' ) && ! $df_seo->allows( 'robots_index' ), 'CSV import keeps stored values for blank cells', $df_seo->to_array() );

MetadataCsv::import( "id;meta_title;meta_desc\n{$df_post};%%post_title%% %%sep%% %%sitetitle%%;\n" );
$df_seo = SeoMetaStore::get( 'post', $df_post );
$check( '%%title%% %%sep%% %%sitename%%' === $df_seo->text( 'title' ) && 'Kept description' === $df_seo->text( 'description' ), 'CSV import converts SEOPress variables', $df_seo->to_array() );
MetadataCsv::import( "id,seo_title\n{$df_post},%%year%% deals\n" );
$check( '%%year%% deals' === SeoMetaStore::get( 'post', $df_post )->text( 'title' ), 'CSV import leaves our own variables alone', SeoMetaStore::get( 'post', $df_post )->to_array() );

$df_result = MetadataCsv::import( "id,canonical\n{$df_post},javascript:alert(1)\n" );
$check( 0 === $df_result['saved'] && array( 2 ) === $df_result['failed'] && 'https://example.com/original/' === SeoMetaStore::get( 'post', $df_post )->text( 'canonical' ), 'CSV import reports a refused value as a failed row', $df_result );

/* Upload names */
require_once ABSPATH . 'wp-admin/includes/file.php';
Settings::update( array( 'clean_filename' => true ) );
$df_tmp = wp_tempnam( 'shell.jpg' );
imagejpeg( imagecreatetruecolor( 1, 1 ), $df_tmp );
$df_file   = array( 'name' => 'shell.php.jpg', 'tmp_name' => $df_tmp );
$df_upload = wp_handle_sideload( $df_file, array( 'test_form' => false ) );
$check( 'shell.php_.jpg' === basename( $df_upload['file'] ?? '' ), 'a cleaned upload keeps the double extension protection', $df_upload );
if ( isset( $df_upload['file'] ) ) {
	wp_delete_file( $df_upload['file'] );
}

/* Frozen modified date */
$df_old      = '2022-05-01 10:00:00';
$df_age      = static function ( int $id ) use ( $wpdb, $df_old ): void {
	$wpdb->update( $wpdb->posts, array( 'post_modified' => $df_old, 'post_modified_gmt' => $df_old ), array( 'ID' => $id ) );
	clean_post_cache( $id );
};
Settings::update( array( 'freeze_modified_date' => true ) );

$df_draft = $post( array( 'post_title' => 'Not yet public', 'post_status' => 'draft' ) );
$df_age( $df_draft );
wp_update_post( array( 'ID' => $df_draft, 'post_status' => 'publish' ) );
$check( get_post( $df_draft )->post_modified > $df_old, 'first publication gets a fresh modified date under global freeze', get_post( $df_draft )->post_modified );

$df_published = $post( array( 'post_title' => 'Already public' ) );
$df_age( $df_published );
wp_update_post( array( 'ID' => $df_published, 'post_title' => 'Already public, edited' ) );
$check( $df_old === get_post( $df_published )->post_modified, 'a published post keeps its date under global freeze', get_post( $df_published )->post_modified );

$df_block = $post( array( 'post_title' => 'Reusable block', 'post_type' => 'wp_block' ) );
$df_age( $df_block );
wp_update_post( array( 'ID' => $df_block, 'post_title' => 'Reusable block, edited' ) );
SeoMetaStore::save( 'post', $df_block, array( 'custom_modified_date' => '2024-07-15' ) );
$check( get_post( $df_block )->post_modified > '2024-07-16', 'post types without SEO fields are untouched', get_post( $df_block )->post_modified );

// The WooCommerce product screen: the product is saved first, then the SEO values.
Settings::update( array( 'freeze_modified_date' => false ) );
$df_product = $post( array( 'post_title' => 'Frozen product', 'post_type' => 'product' ) );
$df_age( $df_product );
$df_wc_save  = static function ( int $id ) use ( $df_product ): void {
	if ( $id === $df_product ) {
		$product = wc_get_product( $id );
		$product->set_regular_price( '50' );
		$product->save();
	}
};
$df_seo_save = static function ( int $id ) use ( $df_product ): void {
	if ( $id === $df_product ) {
		SeoMetaStore::save( 'post', $id, array( 'freeze_modified_date' => '1' ) );
	}
};
add_action( 'save_post', $df_wc_save, 1 );
add_action( 'save_post', $df_seo_save, 10 );
wp_update_post( array( 'ID' => $df_product, 'post_title' => 'Frozen product, edited' ) );
remove_action( 'save_post', $df_wc_save, 1 );
remove_action( 'save_post', $df_seo_save, 10 );
$check( $df_old === get_post( $df_product )->post_modified, 'ticking Freeze on the product screen keeps the date', get_post( $df_product )->post_modified );

// Unticking on the product screen: the same order of saves, with the freeze removed.
$df_seo_thaw = static function ( int $id ) use ( $df_product ): void {
	if ( $id === $df_product ) {
		SeoMetaStore::save( 'post', $id, array( 'freeze_modified_date' => '' ) );
	}
};
add_action( 'save_post', $df_wc_save, 1 );
add_action( 'save_post', $df_seo_thaw, 10 );
wp_update_post( array( 'ID' => $df_product, 'post_title' => 'Thawed product' ) );
remove_action( 'save_post', $df_wc_save, 1 );
remove_action( 'save_post', $df_seo_thaw, 10 );
$check( get_post( $df_product )->post_modified > $df_old, 'unticking Freeze on the product screen records the new date', get_post( $df_product )->post_modified );

$df_result = MetadataCsv::import( "id,meta_title,primary_cat\n{$df_post},Primary none,none\n" );
$check( 1 === $df_result['saved'] && array() === $df_result['failed'], 'CSV import reads primary_cat none as no choice', $df_result );

foreach ( array( $df_post, $df_draft, $df_published, $df_block, $df_product ) as $df_id ) {
	wp_delete_post( $df_id, true );
}
false === $df_settings ? delete_option( Settings::OPTION ) : update_option( Settings::OPTION, $df_settings );
