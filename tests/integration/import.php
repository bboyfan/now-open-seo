<?php
/**
 * What an import writes and how the imported or typed rules behave over HTTP.
 * Loaded by tests/integration.php.
 *
 * phpcs:disable
 */

use NowOpenSeo\Data\RedirectStore;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Redirect\RedirectRule;
use NowOpenSeo\Integration\Import\ImportRunner;
use NowOpenSeo\Integration\RedirectCsv;

$import_answer = static function ( string $path ) use ( $get ): array {
	$response = $get( $path );
	return array( $response['code'], $response['location'] );
};
$import_all    = static function (): void {
	$cursor = 0;
	do {
		$batch  = ImportRunner::run( 'seopress', $cursor );
		$cursor = $batch['cursor'];
	} while ( ! $batch['done'] );
};
$import_rules  = static fn(): array => array_map( static fn( RedirectRule $rule ): array => array( $rule->source, $rule->target, $rule->status, $rule->match, $rule->enabled ), RedirectStore::all() );
$import_delete = static fn( array $sources ) => RedirectStore::delete(
	array_map( static fn( RedirectRule $rule ): int => $rule->id, array_filter( RedirectStore::all(), static fn( RedirectRule $rule ): bool => in_array( $rule->source, $sources, true ) ) )
);

/* Custom JSON-LD, barcodes, switches and a target that is only a group. */
$schema_post = $post( array( 'post_title' => 'Schema import', 'post_name' => 'schema-import' ) );
update_post_meta( $schema_post, '_seopress_pro_rich_snippets_custom', 'manual_custom_global' );
update_post_meta( $schema_post, '_seopress_pro_rich_snippets_custom_manual_custom_global', '<script type="application/ld+json">{"@type":"Event","name":"Import gala"}</script>' );
update_post_meta( $schema_post, '_seopress_pro_schemas_manual', array( array( '_seopress_pro_rich_snippets_type' => 'custom', '_seopress_pro_rich_snippets_custom' => '{"@type":"Person","name":"Ada"}' ) ) );

$barcode_products = array();
foreach ( array( 'first' => '', 'duplicate' => '', 'filled' => '96385074' ) as $barcode_name => $barcode_own ) {
	$barcode_product = new WC_Product_Simple();
	$barcode_product->set_props( array( 'name' => "Barcode {$barcode_name}", 'status' => 'publish', 'global_unique_id' => $barcode_own ) );
	$barcode_products[ $barcode_name ] = $barcode_product->save();
	update_post_meta( $barcode_products[ $barcode_name ], 'sp_wc_barcode_type_field', 'gtin13' );
	update_post_meta( $barcode_products[ $barcode_name ], 'sp_wc_barcode_field', '5901234123457' );
}

$dollar_redirect = $post( array( 'post_type' => 'seopress_404', 'post_title' => '^dollar-go(/.*)$' ) );
foreach ( array( 'value' => '$1', 'type' => '301', 'enabled' => 'yes', 'enabled_regex' => 'yes' ) as $dollar_key => $dollar_value ) {
	update_post_meta( $dollar_redirect, '_seopress_redirections_' . $dollar_key, $dollar_value );
}
$product_base_before = Settings::enabled( 'strip_product_cat_base' );
Settings::update( array( 'strip_product_cat_base' => false ) );
update_option( 'seopress_advanced_option_name', array( 'seopress_advanced_advanced_product_cat_url' => '1' ) );

$import_all();

$schema_stored = (string) ( SeoMetaStore::get( 'post', $schema_post )->to_array()['custom_schema'] ?? '' );
$check( array( 'Event', 'Person' ) === array_column( (array) json_decode( $schema_stored, true ), '@type' ), 'import SEOPress custom JSON-LD', $schema_stored );
$barcode_stored = array_map( static fn( int $product_id ): string => wc_get_product( $product_id )->get_global_unique_id( 'edit' ), $barcode_products );
$check( array( 'first' => '5901234123457', 'duplicate' => '', 'filled' => '96385074' ) === $barcode_stored, 'import barcodes without duplicates or overwrites', $barcode_stored );
$check( $barcode_products['first'] === wc_get_product_id_by_global_unique_id( '5901234123457' ), 'imported barcode is known to WooCommerce' );
$check( Settings::enabled( 'strip_product_cat_base' ), 'import the product category address switch' );
$check( array( 301, home_url( '/brew/' ) ) === $import_answer( '/dollar-go/brew/' ), 'imported target made of a group', $import_answer( '/dollar-go/brew/' ) );

delete_option( 'seopress_advanced_option_name' );
Settings::update( array( 'strip_product_cat_base' => $product_base_before ) );
$import_delete( array( '^/dollar-go(/.*)$' ) );

/* Redirects that differ from the request only by slash, case or encoding. */
$post( array( 'post_type' => 'page', 'post_title' => 'Slashed', 'post_name' => 'slashed-page' ) );
RedirectStore::save( new RedirectRule( '^/(slashed-page|qzx-missing)/?$', '/$1/', 301, 'regex' ) );
RedirectStore::save( new RedirectRule( '^/qzx-case/$', '/QZX-Case/', 301, 'regex' ) );
RedirectStore::save( new RedirectRule( '^/(qzx-é)/$', '/$1/', 301, 'regex' ) );
$check( array( 301, home_url( '/slashed-page/' ) ) === $import_answer( '/slashed-page' ) && 200 === $get( '/slashed-page/' )['code'], 'slash-adding redirect to a page', $import_answer( '/slashed-page/' ) );
$check( array( 301, home_url( '/qzx-missing/' ) ) === $import_answer( '/qzx-missing' ) && 404 === $get( '/qzx-missing/' )['code'], 'slash-adding redirect does not loop', $import_answer( '/qzx-missing/' ) );
// WordPress adds a slash itself, so only the hit count shows that the rule did: once per bare address.
$check( 2 === (int) RedirectStore::page( 'qzx-missing', 1, 0 )['rows'][0]->hits, 'slash-adding rule fires only for the address without it' );
$check( array( 301, home_url( '/QZX-Case/' ) ) === $import_answer( '/qzx-case/' ) && 404 === $get( '/QZX-Case/' )['code'], 'case-only redirect fires once', $import_answer( '/QZX-Case/' ) );
$check( 404 === $get( '/qzx-%c3%a9/' )['code'], 'an encoding difference is the same address', $import_answer( '/qzx-%c3%a9/' ) );
$import_delete( array( '^/(slashed-page|qzx-missing)/?$', '^/qzx-case/$', '^/(qzx-é)/$' ) );

/* CSV cells that look like formulas or start with an apostrophe. */
foreach ( array( '=1+1', '-old$', "'x" ) as $csv_source ) {
	RedirectStore::save( new RedirectRule( $csv_source, '/brew/', 301, 'regex' ) );
}
RedirectStore::save( new RedirectRule( '/csv-normal', '/brew/' ) );
$csv_text   = RedirectCsv::export();
$csv_before = $import_rules();
$check( str_contains( $csv_text, "'=1+1" ) && str_contains( $csv_text, "'-old$" ) && str_contains( $csv_text, "''x" ), 'CSV escapes formula and apostrophe cells', $csv_text );
RedirectStore::delete( array_map( static fn( RedirectRule $rule ): int => $rule->id, RedirectStore::all() ) );
$csv_result = RedirectCsv::import( $csv_text );
$check( array() === $csv_result['failed'] && $csv_before === $import_rules(), 'CSV round trip of escaped cells', $import_rules() );
$import_delete( array( '=1+1', '-old$', "'x", '/csv-normal' ) );
