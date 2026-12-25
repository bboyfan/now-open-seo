<?php
/**
 * Import mappings. Loaded by tests/domain.php.
 *
 * phpcs:disable
 */

use NowOpenSeo\Domain\Crawl\AiCrawlerPolicy;
use NowOpenSeo\Domain\Import\FieldMap;
use NowOpenSeo\Domain\Import\SettingsMap;

$imported_types = static function ( array $meta ): array {
	$json = FieldMap::overrides( 'seopress', $meta )['custom_schema'] ?? null;

	return null === $json ? array() : array_column( json_decode( $json, true ), '@type' );
};
$global_block   = '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Event","name":"Gala"}</script>';
$manual_rows    = array(
	array( '_seopress_pro_rich_snippets_type' => 'custom', '_seopress_pro_rich_snippets_custom' => '{"@type":"Person","name":"Ada"}' ),
	array( '_seopress_pro_rich_snippets_type' => 'article', '_seopress_pro_rich_snippets_custom' => '{"@type":"Thing"}' ),
	array( '_seopress_pro_rich_snippets_type' => 'custom', '_seopress_pro_rich_snippets_custom' => 'not JSON' ),
);
$pointed        = array(
	'_seopress_pro_rich_snippets_custom'                      => 'manual_custom_global',
	'_seopress_pro_rich_snippets_custom_manual_custom_global' => $global_block,
);
$same( array( 'Event' ), $imported_types( $pointed ), 'custom JSON-LD behind the pointer' );
$same( array( 'Event' ), $imported_types( array( '_seopress_pro_rich_snippets_custom_manual_custom_global' => $global_block ) ), 'custom JSON-LD saved without a pointer' );
$same( array(), $imported_types( array( '_seopress_pro_rich_snippets_custom' => 'manual_custom_single' ) + $pointed ), 'a pointer elsewhere leaves the stored text unused' );
$same( array(), $imported_types( array( '_seopress_pro_rich_snippets_custom' => '{"@type":"Thing"}' ) ), 'the pointer is never content' );
$same( array( 'Person' ), $imported_types( array( '_seopress_pro_schemas_manual' => $manual_rows ) ), 'only valid custom rows of the manual schemas' );
$same( array( 'Event', 'Person' ), $imported_types( $pointed + array( '_seopress_pro_schemas_manual' => $manual_rows ) ), 'both places are combined' );
$variable_block = array( '_seopress_pro_rich_snippets_custom_manual_custom_global' => '{"@type":"Event","%%post_title%%":{"name":"%%post_title%% live"}}' );
$same(
	array( array( '@type' => 'Event', '%%post_title%%' => array( 'name' => '%%title%% live' ) ) ),
	json_decode( FieldMap::overrides( 'seopress', $variable_block )['custom_schema'], true ),
	'variables in JSON-LD values are converted, keys are kept'
);
$same( array(), array_diff( array( '_seopress_pro_rich_snippets_custom', '_seopress_pro_rich_snippets_custom_manual_custom_global', '_seopress_pro_schemas_manual' ), FieldMap::keys( 'seopress' ) ), 'the schema rows are read from the database' );

$seopress_settings = static fn( array $options ): array => SettingsMap::convert( 'seopress', $options, array() );
$bing              = array( 'seopress_instant_indexing_option_name' => array( 'engines' => array( 'bing' => '1' ) ) );
$same( array( 'indexnow_enabled' => true ), $seopress_settings( $bing + array( 'seopress_toggle' => array( 'toggle-instant-indexing' => '1' ) ) ), 'IndexNow from the Bing engine' );
$same( array(), $seopress_settings( $bing + array( 'seopress_toggle' => array( 'toggle-instant-indexing' => '0' ) ) ), 'no IndexNow while the feature is off' );
$same(
	array(),
	$seopress_settings( array( 'seopress_instant_indexing_option_name' => array( 'engines' => array( 'google' => '1' ) ), 'seopress_toggle' => array( 'toggle-instant-indexing' => '1' ) ) ),
	'no IndexNow for Google only'
);
$same(
	array(),
	$seopress_settings( array( 'seopress_toggle' => array( 'toggle-llms' => '1' ), 'seopress_pro_option_name' => array( 'seopress_llms_file' => "# {site_title}\n{posts}" ) ) ),
	'neither the llms.txt switch nor its template is imported'
);
$same(
	array(
		'strip_category_base'    => true,
		'strip_product_cat_base' => true,
		'strip_replytocom'       => true,
	),
	$seopress_settings( array( 'seopress_advanced_option_name' => array( 'seopress_advanced_advanced_category_url' => '1', 'seopress_advanced_advanced_product_cat_url' => '1', 'seopress_advanced_advanced_replytocom' => '1' ) ) ),
	'SEOPress address switches'
);

$training_rules = AiCrawlerPolicy::robots_rules( true, false );
$same( array( true, false ), array( str_contains( $training_rules, 'Google-Extended' ), str_contains( $training_rules, 'Google-CloudVertexBot' ) ), 'a crawler the owner requests is not blocked' );
