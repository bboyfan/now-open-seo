<?php
/**
 * Addresses without taxonomy bases, loaded by tests/integration.php.
 *
 * phpcs:disable
 */

use NowOpenSeo\Data\Settings;

wp_set_current_user( 1 );
$tu_saved = array();
foreach ( array( 'strip_category_base', 'strip_product_cat_base', 'strip_tag_base', 'strip_product_tag_base', 'strip_replytocom' ) as $tu_setting ) {
	$tu_saved[ $tu_setting ] = Settings::enabled( $tu_setting );
}
$tu_sizes = array();
foreach ( array( 'posts_per_page', 'woocommerce_catalog_columns', 'woocommerce_catalog_rows' ) as $tu_option ) {
	$tu_sizes[ $tu_option ] = get_option( $tu_option );
	update_option( $tu_option, 1 );
}
$tu_go    = static function ( string $path ) use ( $get ): array {
	$response = $get( $path );
	return array( $response['code'], $response['location'] );
};
$tu_term  = static fn( string $taxonomy, string $slug, int $parent = 0 ): int => wp_insert_term( $slug, $taxonomy, array( 'slug' => $slug, 'parent' => $parent ) )['term_id'];
$tu_shows = static fn( string $html, string $class ): bool => 1 === preg_match( '#<body[^>]*\sclass="(?:[^"]*\s)?' . preg_quote( $class, '#' ) . '[\s"]#', $html );

$tu_category = $tu_term( 'category', 'tu-sub', $tu_term( 'category', 'tu-cat' ) );
$tu_shelf    = $tu_term( 'product_cat', 'tu-shelf-sub', $tu_term( 'product_cat', 'tu-shelf' ) );
$tu_term( 'post_tag', 'tu-tag' );
$tu_label = $tu_term( 'product_tag', 'tu-label' );
$tu_items = array();
foreach ( array( 'a', 'b' ) as $tu_n ) {
	$post( array( 'post_title' => "TU entry {$tu_n}", 'post_name' => "tu-entry-{$tu_n}", 'post_category' => array( $tu_category ), 'tags_input' => array( 'tu-tag' ) ) );
	$tu_product = new WC_Product_Simple();
	$tu_product->set_props( array( 'name' => "TU item {$tu_n}", 'slug' => "tu-item-{$tu_n}", 'regular_price' => '10', 'status' => 'publish', 'category_ids' => array( $tu_shelf ), 'tag_ids' => array( $tu_label ) ) );
	$tu_items[] = $tu_product->save();
}

// Term slugs that content already uses: taxonomy, long base, slug, body class of the content.
$tu_held = array();
foreach ( array(
	array( 'category', 'category', 'tu-held', 'page' ),
	array( 'post_tag', 'tag', 'tu-story', 'post' ),
	array( 'product_cat', 'product-category', 'tu-aisle', 'page' ),
	array( 'product_tag', 'product-tag', 'tu-deal', 'post' ),
) as list( $tu_taxonomy, $tu_base, $tu_slug, $tu_type ) ) {
	$tu_term( $tu_taxonomy, $tu_slug );
	$tu_id     = $post( array( 'post_type' => $tu_type, 'post_title' => $tu_slug, 'post_name' => $tu_slug ) );
	$tu_held[] = array( $tu_taxonomy, "/{$tu_base}/{$tu_slug}/", "/{$tu_slug}/", ( 'page' === $tu_type ? 'page-id-' : 'postid-' ) . $tu_id );
}
foreach ( array( 'category', 'product_cat', 'post_tag', 'product_tag' ) as $tu_taxonomy ) {
	$tu_term( $tu_taxonomy, 'tu-both' );
}
$tu_term( 'product_cat', 'tu-pair' );
$tu_term( 'post_tag', 'tu-pair' );

// Taxonomy, long address, short address, body class of the archive.
$tu_archives = array(
	array( 'category', '/category/tu-cat/tu-sub/', '/tu-cat/tu-sub/', 'category-tu-sub' ),
	array( 'post_tag', '/tag/tu-tag/', '/tu-tag/', 'tag-tu-tag' ),
	array( 'product_cat', '/product-category/tu-shelf/tu-shelf-sub/', '/tu-shelf/tu-shelf-sub/', 'term-tu-shelf-sub' ),
	array( 'product_tag', '/product-tag/tu-label/', '/tu-label/', 'term-tu-label' ),
);

Settings::update( array( 'strip_category_base' => true, 'strip_product_cat_base' => true, 'strip_tag_base' => true, 'strip_product_tag_base' => true ) );
$check( array() === array_diff( array( 'category', 'product_cat', 'post_tag', 'product_tag' ), (array) get_option( 'now_open_seo_short_urls' ) ), 'switched on taxonomies are remembered', get_option( 'now_open_seo_short_urls' ) );
foreach ( $tu_archives as list( $tu_taxonomy, $tu_long, $tu_short, $tu_class ) ) {
	$tu_page = $get( $tu_short );
	$check( 200 === $tu_page['code'] && $tu_shows( $tu_page['body'], $tu_class ) && ( ! str_starts_with( $tu_taxonomy, 'product_' ) || $tu_shows( $tu_page['body'], 'woocommerce-page' ) ), "{$tu_taxonomy}: short address shows the archive", array( $tu_page['code'], strstr( $tu_page['body'], '<body' ) ) );
	$check( str_contains( $tu_page['body'], '<link rel="canonical" href="' . home_url( $tu_short ) . '" />' ), "{$tu_taxonomy}: canonical is the short address", strstr( $tu_page['body'], 'rel="canonical"' ) );
	$check( array( 301, home_url( $tu_short ) ) === $tu_go( $tu_long ), "{$tu_taxonomy}: long address redirects", $tu_go( $tu_long ) );
	$check( array( 301, home_url( $tu_short . 'page/2/?a=b' ) ) === $tu_go( $tu_long . 'page/2/?a=b' ), "{$tu_taxonomy}: long paged address redirects", $tu_go( $tu_long . 'page/2/?a=b' ) );
	$check( array( 301, home_url( $tu_short . 'feed/' ) ) === $tu_go( $tu_long . 'feed/' ), "{$tu_taxonomy}: long feed redirects", $tu_go( $tu_long . 'feed/' ) );
	$tu_second = $get( $tu_short . 'page/2/' );
	$check( 200 === $tu_second['code'] && $tu_shows( $tu_second['body'], $tu_class ), "{$tu_taxonomy}: page 2", $tu_second['code'] );
	$tu_feed = $get( $tu_short . 'feed/' );
	$check( 200 === $tu_feed['code'] && str_contains( $tu_feed['body'], '<rss' ), "{$tu_taxonomy}: feed", $tu_feed['code'] );
}
$tu_qfeed = $get( '/tu-tag/?feed=rss2' );
$check( 200 === $tu_qfeed['code'] && str_contains( $tu_qfeed['body'], '<rss' ), 'query-string ?feed=rss2 on short URL stays RSS', $tu_qfeed['code'] );
$tu_upper = $get( '/TU-TAG/' );
$check( 200 === $tu_upper['code'] && $tu_shows( $tu_upper['body'], 'tag-tu-tag' ), 'uppercase short URL resolves', $tu_upper['code'] );
$tu_feed_child = $tu_term( 'category', 'feed', get_term_by( 'slug', 'tu-cat', 'category' )->term_id );
$tu_feed_term  = $get( '/tu-cat/feed/' );
$check( 200 === $tu_feed_term['code'] && $tu_shows( $tu_feed_term['body'], 'category-feed' ), 'child term named feed wins over parent feed suffix', $tu_feed_term['code'] );
wp_delete_term( $tu_feed_child, 'category' );
$check( 'max-age=3600' === wp_remote_retrieve_header( wp_remote_get( home_url( '/tag/tu-tag/' ), array( 'redirection' => 0 ) ), 'cache-control' ), 'the redirect expires in browsers' );
foreach ( $tu_held as list( $tu_taxonomy, $tu_long, $tu_short, $tu_class ) ) {
	$tu_page = $get( $tu_short );
	$check( 200 === $tu_page['code'] && $tu_shows( $tu_page['body'], $tu_class ), "{$tu_taxonomy}: content keeps its address", array( $tu_page['code'], strstr( $tu_page['body'], '<body' ) ) );
	$check( 200 === $get( $tu_long )['code'], "{$tu_taxonomy}: colliding term stays on its long address", $tu_go( $tu_long ) );
}
$check( $tu_shows( $get( '/tu-both/' )['body'], 'category-tu-both' ) && 200 === $get( '/product-category/tu-both/' )['code'] && 200 === $get( '/tag/tu-both/' )['code'] && 200 === $get( '/product-tag/tu-both/' )['code'], 'categories win a shared slug' );
$check( $tu_shows( $get( '/tu-pair/' )['body'], 'tax-product_cat' ) && 200 === $get( '/tag/tu-pair/' )['code'], 'product categories win over tags' );
Settings::update( array( 'strip_category_base' => false ) );
$check( $tu_shows( $get( '/tu-both/' )['body'], 'tax-product_cat' ), 'a switched off taxonomy does not compete', $tu_go( '/tu-both/' ) );
$check( 404 === $get( '/tu-nothing/' )['code'] && 200 === $get( '/tu-entry-a/' )['code'] && 200 === $get( '/product/tu-item-a/' )['code'], 'other addresses are untouched' );

Settings::update( array( 'strip_product_cat_base' => false, 'strip_tag_base' => false, 'strip_product_tag_base' => false ) );
foreach ( $tu_archives as list( $tu_taxonomy, $tu_long, $tu_short, $tu_class ) ) {
	$check( 200 === $get( $tu_long )['code'], "{$tu_taxonomy}: long address returns", $tu_go( $tu_long ) );
	$check( array( 301, home_url( $tu_long ) ) === $tu_go( $tu_short ), "{$tu_taxonomy}: former short address redirects", $tu_go( $tu_short ) );
	$check( array( 301, home_url( $tu_long . 'page/2/?a=b' ) ) === $tu_go( $tu_short . 'page/2/?a=b' ), "{$tu_taxonomy}: former short paged address redirects", $tu_go( $tu_short . 'page/2/?a=b' ) );
	$check( array( 301, home_url( $tu_long . 'feed/' ) ) === $tu_go( $tu_short . 'feed/' ), "{$tu_taxonomy}: former short feed redirects", $tu_go( $tu_short . 'feed/' ) );
}
$check( 200 === $get( '/tu-held/' )['code'] && 404 === $get( '/tu-nothing/' )['code'] && 200 === $get( '/tu-entry-a/' )['code'], 'content and missing pages stay after switching off' );

/* Bases of other post types, and content visitors cannot see yet. */
Settings::update( array( 'strip_category_base' => true, 'strip_product_cat_base' => true ) );
@mkdir( WPMU_PLUGIN_DIR );
file_put_contents( WPMU_PLUGIN_DIR . '/tu-work.php', "<?php add_action( 'init', static fn() => register_post_type( 'tu_work', array( 'public' => true, 'rewrite' => array( 'slug' => 'tu-portfolio' ) ) ) );" );
delete_option( 'rewrite_rules' );
$tu_term( 'category', 'tu-portfolio' );
$post( array( 'post_type' => 'tu_work', 'post_title' => 'TU work', 'post_name' => 'tu-work' ) );
$check( array( 200, '' ) === $tu_go( '/category/tu-portfolio/' ) && 200 === $get( '/tu-portfolio/tu-work/' )['code'], 'a term named like a post type base keeps its long address', $tu_go( '/category/tu-portfolio/' ) );
unlink( WPMU_PLUGIN_DIR . '/tu-work.php' );
delete_option( 'rewrite_rules' );

$tu_term( 'category', 'tu-secret' );
$post( array( 'post_title' => 'TU secret', 'post_name' => 'tu-secret', 'post_status' => 'private' ) );
$tu_term( 'category', 'tu-soon' );
$post( array( 'post_title' => 'TU soon', 'post_name' => 'tu-soon', 'post_status' => 'future', 'post_date' => '2099-01-01 00:00:00' ) );
foreach ( array( 'tu-secret', 'tu-soon' ) as $tu_slug ) {
	$check( array( 200, '' ) === $tu_go( "/category/{$tu_slug}/" ), "{$tu_slug}: hidden content holds its address", $tu_go( "/category/{$tu_slug}/" ) );
}

/* Post addresses that start with a category. */
$tu_permalinks = get_option( 'woocommerce_permalinks' );
update_option( 'woocommerce_permalinks', array_merge( (array) $tu_permalinks, array( 'product_base' => '/%product_cat%' ) ) );
delete_option( 'rewrite_rules' );
$tu_nested = $get( '/tu-shelf/tu-shelf-sub/' );
$check( 200 === $tu_nested['code'] && $tu_shows( $tu_nested['body'], 'term-tu-shelf-sub' ), 'nested product category next to /%product_cat%/ products', $tu_nested['code'] );
$tu_nested = $get( '/tu-shelf/tu-shelf-sub/page/2/' );
$check( 200 === $tu_nested['code'] && $tu_shows( $tu_nested['body'], 'term-tu-shelf-sub' ), 'its second page', $tu_nested['code'] );
$tu_single = $get( '/tu-shelf/tu-shelf-sub/tu-item-a/' );
$check( 200 === $tu_single['code'] && $tu_shows( $tu_single['body'], 'postid-' . $tu_items[0] ), 'a product under its category stays reachable', $tu_single['code'] );
update_option( 'woocommerce_permalinks', $tu_permalinks );

$tu_structure = get_option( 'permalink_structure' );
update_option( 'permalink_structure', '/%category%/%postname%/' );
delete_option( 'rewrite_rules' );
foreach ( array( '/tu-cat/tu-sub/', '/tu-cat/tu-sub/page/2/' ) as $tu_path ) {
	$tu_nested = $get( $tu_path );
	$check( 200 === $tu_nested['code'] && $tu_shows( $tu_nested['body'], 'category-tu-sub' ), "{$tu_path}: category next to /%category%/ posts", $tu_nested['code'] );
}
$tu_single = $get( '/tu-cat/tu-sub/tu-entry-a/' );
$check( 200 === $tu_single['code'] && $tu_shows( $tu_single['body'], 'single-post' ), 'a post under its category stays reachable', $tu_single['code'] );
update_option( 'permalink_structure', $tu_structure );
delete_option( 'rewrite_rules' );

/* Comment reply parameter. */
Settings::update( array( 'strip_replytocom' => true ) );
$check( array( 301, home_url( '/tu-entry-a/?a=b' ) ) === $tu_go( '/tu-entry-a/?replytocom=7&a=b' ), 'replytocom is removed, other parameters stay', $tu_go( '/tu-entry-a/?replytocom=7&a=b' ) );
$check( array( 301, home_url( '/tu-entry-a/' ) ) === $tu_go( '/tu-entry-a/?replytocom=7' ), 'replytocom alone is removed', $tu_go( '/tu-entry-a/?replytocom=7' ) );
Settings::update( array( 'strip_replytocom' => false ) );
$check( 200 === $get( '/tu-entry-a/?replytocom=7' )['code'], 'replytocom stays when the switch is off' );

Settings::update( $tu_saved );
foreach ( $tu_sizes as $tu_option => $tu_value ) {
	false === $tu_value ? delete_option( $tu_option ) : update_option( $tu_option, $tu_value );
}
