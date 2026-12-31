<?php
/**
 * Integration tests on a disposable site. Run through tests/run.sh.
 *
 * phpcs:disable
 */

use NowOpenSeo\Admin\EditorPanel;
use NowOpenSeo\Data\RedirectStore;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Redirect\RedirectRule;
use NowOpenSeo\Feature\IndexNowSubmitter;
use NowOpenSeo\Integration\Import\ImportRunner;
use NowOpenSeo\Integration\RedirectCsv;
use NowOpenSeo\Integration\Transfer;

if ( 'http://localhost:8899' !== home_url() ) {
	WP_CLI::error( 'Refusing to run: this is not the disposable test site.' );
}

$failures = 0;
$count    = 0;
$check    = static function ( bool $ok, string $label, mixed $detail = null ) use ( &$failures, &$count ): void {
	++$count;
	if ( ! $ok ) {
		++$failures;
		WP_CLI::log( "FAIL {$label}" . ( null === $detail ? '' : "\n  " . substr( is_string( $detail ) ? $detail : wp_json_encode( $detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 0, 1500 ) ) );
	}
};
$get   = static function ( string $path, array $args = array() ): array {
	$response = wp_remote_get( str_starts_with( $path, 'http' ) ? $path : home_url( $path ), $args + array( 'redirection' => 0, 'timeout' => 30 ) );
	if ( is_wp_error( $response ) ) {
		WP_CLI::error( $path . ': ' . $response->get_error_message() );
	}
	return array(
		'code'     => (int) wp_remote_retrieve_response_code( $response ),
		'body'     => wp_remote_retrieve_body( $response ),
		'location' => (string) wp_remote_retrieve_header( $response, 'location' ),
	);
};
$graph = static function ( string $html ): array {
	preg_match_all( '#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $found );
	return array( 'count' => count( $found[1] ), 'nodes' => array_column( json_decode( $found[1][0] ?? '', true )['@graph'] ?? array(), null, '@type' ) );
};
$post  = static fn( array $data ): int => wp_insert_post( wp_slash( $data + array( 'post_status' => 'publish', 'post_author' => 1 ) ), true );
wp_set_current_user( 1 );

/* Head tags and structured data of a post. */
$parent = wp_insert_term( '茶', 'category', array( 'slug' => 'tea' ) )['term_id'];
$child  = wp_insert_term( '烏龍', 'category', array( 'slug' => 'oolong', 'parent' => $parent ) )['term_id'];
$id     = $post( array( 'post_title' => 'Brew "Oolong" & relax', 'post_name' => 'brew', 'post_content' => '<!-- wp:paragraph --><p>Boil water first.</p><!-- /wp:paragraph -->', 'post_category' => array( $child ) ) );
$html   = $get( '/brew/' )['body'];
$check( str_contains( $html, '<title>Brew “Oolong” &amp; relax – Open SEO Test</title>' ), 'default title', strstr( $html, '<title>' ) );
$check( 1 === substr_count( $html, 'rel="canonical"' ) && str_contains( $html, '<link rel="canonical" href="http://localhost:8899/brew/" />' ), 'one canonical' );
$check( str_contains( $html, '<meta name="description" content="Boil water first." />' ), 'description from content' );
$check( 1 === substr_count( $html, 'property="og:title"' ) && str_contains( $html, 'property="og:type" content="article"' ), 'Open Graph' );
$data = $graph( $html );
$check( 1 === $data['count'] && isset( $data['nodes']['Organization'], $data['nodes']['WebSite'], $data['nodes']['WebPage'], $data['nodes']['BlogPosting'] ), 'one connected graph', $data );
$check( array( 'Home', '茶', '烏龍', 'Brew “Oolong” & relax' ) === array_column( $data['nodes']['BreadcrumbList']['itemListElement'] ?? array(), 'name' ), 'breadcrumb trail', $data['nodes']['BreadcrumbList'] ?? null );

/* Manual values through the REST API, the way the block editor saves them. */
$rest = static function ( string $method, string $route, array $body = array() ): WP_REST_Response {
	$request = new WP_REST_Request( $method, $route );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	if ( 'GET' === $method ) {
		$request->set_query_params( $body );
	}
	return rest_do_request( $request );
};
$saved = $rest( 'POST', "/wp/v2/posts/{$id}", array( 'now_open_seo' => array( 'title' => '%%title%% | %%date%%', 'description' => '折扣 50%off <b>x</b>', 'robots_index' => false, 'custom_schema' => '{"@type":"Event","name":"%%title%%"}', 'canonical' => home_url( '/brew/' ) ) ) );
$check( 200 === $saved->get_status(), 'REST save', $saved->get_data() );
$stored = SeoMetaStore::get( 'post', $id )->to_array();
$check( '%%title%% | %%date%%' === ( $stored['title'] ?? '' ) && '折扣 50%off x' === $stored['description'], 'percent signs survive sanitizing', $stored );
$check( ! isset( $stored['canonical'] ), 'a canonical to itself is not stored' );
$html = $get( '/brew/' )['body'];
$check( str_contains( $html, get_the_date( '', $id ) . '</title>' ), 'template variables in a manual title', strstr( $html, '<title>' ) );
$check( (bool) preg_match( "/<meta name='robots' content='[^']*noindex/", $html ), 'noindex tag' );
$check( 'Brew “Oolong” & relax' === ( $graph( $html )['nodes']['Event']['name'] ?? '' ), 'custom structured data' );
$rest( 'POST', "/wp/v2/posts/{$id}", array( 'now_open_seo' => array( 'title' => '', 'robots_index' => true ) ) );
$check( array( 'description', 'custom_schema' ) === array_keys( SeoMetaStore::get( 'post', $id )->to_array() ), 'empty values are removed, others stay' );
wp_set_current_user( 0 );
$check( 401 === $rest( 'POST', '/now-open-seo/v1/preview', array( 'type' => 'post', 'id' => $id ) )->get_status(), 'preview needs edit permission' );
$check( ! isset( $rest( 'GET', "/wp/v2/posts/{$id}" )->get_data()['now_open_seo'] ), 'manual values are not public' );
wp_set_current_user( 1 );
$preview = $rest( 'POST', '/now-open-seo/v1/preview', array( 'type' => 'post', 'id' => $id, 'overrides' => array( 'focus_keywords' => 'tea' ), 'draft' => array( 'title' => 'Unsaved', 'content' => '<p>Tea draft</p>' ) ) )->get_data();
$check( 'Unsaved – Open SEO Test' === ( $preview['seo']['title'] ?? '' ) && 'Tea draft' === $preview['seo']['description'] && $preview['analysis']['score'] > 0, 'preview uses unsaved values', $preview );

/* The classic editor and term editor send JSON in a nonce-protected form. */
$original_post = $_POST;
$_POST = array( 'now_open_seo' => wp_slash( wp_json_encode( array( 'title' => '<b>Tea</b> "50%off"', 'robots_index' => array( false ), 'unknown_field' => 'ignored' ) ) ) );
EditorPanel::save_post( $id );
$check( ! isset( SeoMetaStore::get( 'post', $id )->to_array()['title'] ), 'classic editor rejects a missing nonce' );
$_POST['now_open_seo_nonce'] = wp_create_nonce( "now_open_seo_term_{$child}" );
EditorPanel::save_post( $id );
$check( ! isset( SeoMetaStore::get( 'post', $id )->to_array()['title'] ), 'classic editor rejects a nonce for another object' );
$_POST['now_open_seo_nonce'] = wp_create_nonce( "now_open_seo_post_{$id}" );
$valid_form = $_POST['now_open_seo'];
$_POST['now_open_seo'] = array( $valid_form );
EditorPanel::save_post( $id );
$check( ! isset( SeoMetaStore::get( 'post', $id )->to_array()['title'] ), 'classic editor ignores array-shaped form data' );
$_POST['now_open_seo'] = '{';
EditorPanel::save_post( $id );
$check( ! isset( SeoMetaStore::get( 'post', $id )->to_array()['title'] ), 'classic editor ignores malformed JSON' );
$_POST['now_open_seo'] = $valid_form;
EditorPanel::save_post( $id );
$stored = SeoMetaStore::get( 'post', $id )->to_array();
$check( 'Tea "50%off"' === ( $stored['title'] ?? '' ) && ! isset( $stored['robots_index'] ) && ! metadata_exists( 'post', $id, '_now_open_seo_unknown_field' ), 'classic editor sanitizes field values and preserves quotes and percent sequences', $stored );
SeoMetaStore::save( 'post', $id, array( 'title' => '' ) );
$_POST = $original_post;

/* FAQ blocks. */
$faq = $post( array( 'post_type' => 'page', 'post_title' => 'FAQ', 'post_name' => 'faq', 'post_content' => '<!-- wp:details --><details class="wp-block-details"><summary>Is it hot?</summary><!-- wp:paragraph --><p>Yes.</p><!-- /wp:paragraph --></details><!-- /wp:details -->' ) );
SeoMetaStore::save( 'post', $faq, array( 'schema_type' => 'FAQPage' ) );
$check( 'Is it hot?' === ( $graph( $get( '/faq/' )['body'] )['nodes']['FAQPage']['mainEntity'][0]['name'] ?? '' ), 'FAQ from Details block' );

/* Password-protected content must not leak. */
$post( array( 'post_title' => 'Private', 'post_name' => 'locked', 'post_content' => 'SECRETWORD', 'post_password' => 'x' ) );
$html = $get( '/locked/' )['body'];
$check( ! str_contains( $html, 'SECRETWORD' ) && str_contains( $html, 'noindex' ), 'protected post stays private' );

$locked_faq = $post( array( 'post_type' => 'page', 'post_title' => 'Locked FAQ', 'post_name' => 'locked-faq', 'post_password' => 'x', 'post_content' => get_post( $faq )->post_content ) );
SeoMetaStore::save( 'post', $locked_faq, array( 'schema_type' => 'FAQPage' ) );
$check( ! str_contains( $get( '/locked-faq/' )['body'], 'Is it hot?' ), 'protected FAQ stays private' );

/* Sitemaps. */
$hidden = $post( array( 'post_title' => 'Hidden', 'post_name' => 'hidden' ) );
SeoMetaStore::save( 'post', $hidden, array( 'robots_index' => false ) );
$map = $get( '/wp-sitemap-posts-post-1.xml' );
$check( 200 === $map['code'] && str_contains( $map['body'], '/brew/' ) && ! str_contains( $map['body'], '/hidden/' ) && ! str_contains( $map['body'], '/locked/' ), 'sitemap lists only indexable posts', $map['body'] );
SeoMetaStore::save( 'term', $child, array( 'robots_index' => false ) );
$check( ! str_contains( $get( '/wp-sitemap-taxonomies-category-1.xml' )['body'], '/oolong/' ), 'sitemap skips hidden terms' );
SeoMetaStore::save( 'term', $child, array( 'robots_index' => true ) );
$check( ! str_contains( $get( '/wp-sitemap.xml' )['body'], 'users' ), 'no author sitemap by default' );

/* Generated files. */
Settings::update( array( 'ai_training' => false, 'robots_extra' => "User-agent: BadBot\nDisallow: /", 'llms_enabled' => true, 'news_enabled' => true, 'indexnow_enabled' => true ) );
$robots = $get( '/robots.txt' )['body'];
$check( str_contains( $robots, "User-agent: GPTBot\n" ) && str_contains( $robots, 'BadBot' ) && str_contains( $robots, 'wp-sitemap.xml' ) && str_contains( $robots, 'news-sitemap.xml' ), 'robots.txt', $robots );
$llms = $get( '/llms.txt' );
$check( 200 === $llms['code'] && str_contains( $llms['body'], '](http://localhost:8899/brew/)' ) && ! str_contains( $llms['body'], 'Hidden' ), 'llms.txt', $llms['body'] );
$news = $get( '/news-sitemap.xml' );
$check( 200 === $news['code'] && false !== simplexml_load_string( $news['body'] ) && str_contains( $news['body'], '<news:language>en</news:language>' ), 'news sitemap', $news['body'] );
$indexnow_key = $get( '/indexnow-key.txt' )['body'];
$check( 1 === preg_match( '/^[a-f0-9]{64}$/D', $indexnow_key ) && $indexnow_key === get_option( 'now_open_seo_indexnow_key' ), 'IndexNow serves its stored random key' );
$check( $indexnow_key === $get( '/indexnow-key.txt' )['body'], 'IndexNow serves the same key on subsequent requests' );
Settings::update( array( 'llms_enabled' => false ) );
$check( 404 === $get( '/llms.txt' )['code'], 'disabled file is missing' );
$check( false === Settings::enabled( 'ai_training' ) && Settings::enabled( 'news_enabled' ), 'partial updates keep other settings' );

/* IndexNow. */
$sent   = array();
$status = 429;
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) use ( &$sent, &$status ) {
	if ( ! str_contains( $url, 'indexnow.org' ) ) {
		return $pre;
	}
	$sent[] = json_decode( $args['body'], true );
	return array( 'response' => array( 'code' => $status, 'message' => '' ), 'body' => '', 'headers' => array(), 'cookies' => array() );
}, 10, 3 );
wp_update_post( array( 'ID' => $id, 'post_content' => 'changed' ) );
IndexNowSubmitter::schedule();
$jobs = array();
foreach ( _get_cron_array() as $events ) {
	foreach ( $events[ IndexNowSubmitter::EVENT ] ?? array() as $event ) {
		$jobs[] = $event['args'];
	}
}
$check( in_array( home_url( '/brew/' ), $jobs[0][0] ?? array(), true ), 'saving queues the URL', $jobs );
wp_unschedule_hook( IndexNowSubmitter::EVENT );
IndexNowSubmitter::submit( array( home_url( '/brew/' ) ) );
$check( false !== wp_next_scheduled( IndexNowSubmitter::EVENT, array( array( home_url( '/brew/' ) ), 2 ) ), 'busy service is retried later' );
IndexNowSubmitter::submit( array( home_url( '/brew/' ) ), 3 );
$check( false === wp_next_scheduled( IndexNowSubmitter::EVENT, array( array( home_url( '/brew/' ) ), 4 ) ), 'retries end' );
$check( 'localhost:8899' === $sent[0]['host'] && 429 === get_option( IndexNowSubmitter::LOG )[0]['status'], 'submission is logged' );
$check( $indexnow_key === ( $sent[0]['key'] ?? null ) && home_url( '/indexnow-key.txt' ) === ( $sent[0]['keyLocation'] ?? null ), 'IndexNow submits the published key and its URL' );

/* Redirects. */
$go = static fn( string $path ): array => array_values( array_intersect_key( $get( $path ), array( 'code' => 1, 'location' => 1 ) ) );
RedirectStore::save( new RedirectRule( '/舊頁/', '/brew/' ) );
$check( array( 301, home_url( '/brew/?utm_source=x' ) ) === $go( '/' . rawurlencode( '舊頁' ) . '/?utm_source=x' ), 'exact redirect keeps the query', $go( '/' . rawurlencode( '舊頁' ) . '/?utm_source=x' ) );
RedirectStore::save( new RedirectRule( '/gone', '', 410 ) );
$check( 410 === $get( '/gone/' )['code'], '410 page' );
RedirectStore::save( new RedirectRule( '/BREW', '/brew/' ) );
$check( 200 === $get( '/brew/' )['code'], 'a rule never redirects a page to itself' );
wp_update_post( array( 'ID' => $id, 'post_name' => 'brew-two' ) );
$check( array( 301, home_url( '/brew-two/' ) ) === $go( '/brew/' ), 'moved post redirects', $go( '/brew/' ) );
wp_update_post( array( 'ID' => $id, 'post_name' => 'brew-three' ) );
$check( array( 301, home_url( '/brew-three/' ) ) === $go( '/brew/' ), 'chains are flattened', $go( '/brew/' ) );
wp_update_post( array( 'ID' => $id, 'post_name' => 'brew' ) );
$check( 200 === $get( '/brew/' )['code'] && array( 301, home_url( '/brew/' ) ) === $go( '/brew-two/' ), 'moving back does not loop' );
$check( 200 === $get( '/brew/' )['code'], 'moved back' );
wp_update_post( array( 'ID' => $id, 'post_name' => 'brew-old' ) );
$post( array( 'post_title' => 'New brew', 'post_name' => 'brew' ) );
$check( 200 === $get( '/brew/' )['code'], 'a new page takes over an old address' );
$post( array( 'post_title' => 'Sale 2026', 'post_name' => 'sale-2026' ) );
RedirectStore::save( new RedirectRule( '/sale', '', 410 ) );
$check( 410 === $get( '/sale/' )['code'], '410 wins over a similar address' );
RedirectStore::save( new RedirectRule( home_url( '/full/' ), 'brew/' ) );
$check( array( 301, home_url( '/brew/' ) ) === $go( '/full/' ), 'full source addresses and bare targets work', $go( '/full/' ) );
$check( 'loop' === RedirectStore::save( new RedirectRule( '/shop', home_url( '/shop/all/' ), 301, 'prefix' ) ), 'prefix loop is refused' );
$top = $post( array( 'post_type' => 'page', 'post_title' => 'Top', 'post_name' => 'top' ) );
$post( array( 'post_type' => 'page', 'post_title' => 'Sub', 'post_name' => 'sub', 'post_parent' => $top ) );
wp_update_post( array( 'ID' => $top, 'post_name' => 'summit' ) );
$check( array( 301, home_url( '/summit/sub/' ) ) === $go( '/top/sub/' ), 'children of a moved page redirect', $go( '/top/sub/' ) );
$get( '/nothing-here/', array( 'headers' => array( 'Referer' => 'https://example.org/' ) ) );
$get( '/nothing-here/' );
$get( '/nothing-here/', array( 'headers' => array( 'User-Agent' => 'ExampleCrawler/1.0' ) ) );
$log = NowOpenSeo\Data\NotFoundStore::page( 'nothing-here', 10, 0 );
$check( 1 === $log['total'] && 2 === (int) $log['rows'][0]->hits && 'https://example.org/' === $log['rows'][0]->referrer, '404 log counts', $log );

/* Archives and pagination. */
update_option( 'posts_per_page', 1 );
$paged = $get( '/category/tea/page/2/' )['body'];
$check( str_contains( $get( '/category/tea/' )['body'], 'href="http://localhost:8899/category/tea/" />' ), 'term canonical' );
$home = $get( '/page/2/' )['body'];
$check( str_contains( $home, '<link rel="canonical" href="http://localhost:8899/page/2/" />' ) && str_contains( $home, 'Page 2' ), 'paginated home page', strstr( $home, '<title>' ) );
update_option( 'posts_per_page', 10 );
$post( array( 'post_title' => 'Old', 'post_name' => 'old-post', 'post_date' => '2024-01-15 10:00:00' ) );
update_option( 'permalink_structure', '' );
$month_noindex = $get( '/?m=202401' )['body'];
$check( str_contains( $month_noindex, 'noindex' ) && ! str_contains( $month_noindex, 'rel="canonical"' ), 'noindex date archive omits canonical', strstr( $month_noindex, 'rel="canonical"' ) );
Settings::update( array( 'date_index' => true ) );
$month = $get( '/?m=202401' )['body'];
Settings::update( array( 'date_index' => false ) );
update_option( 'permalink_structure', '/%postname%/' );
$check( str_contains( $month, 'rel="canonical" href="http://localhost:8899/?m=202401"' ) && ! str_contains( $month, 'noindex' ), 'indexable date archive keeps plain permalink canonical', strstr( $month, 'rel="canonical"' ) );
$check( str_contains( $get( '/?s=tea' )['body'], 'noindex' ) && str_contains( $get( '/author/admin/' )['body'], '"ProfilePage"' ), 'search is hidden, author page has a profile' );

/* WooCommerce. */
wp_insert_term( 'NOW Tea', 'product_brand' );
$image_file = wp_upload_bits( 'tea.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) );
$image      = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'tea', 'post_status' => 'inherit' ), $image_file['file'] );
$simple     = new WC_Product_Simple();
$simple->set_props( array( 'name' => 'Tea & Cup', 'slug' => 'tea-cup', 'regular_price' => '300', 'sale_price' => '250', 'image_id' => $image, 'sku' => 'TEA', 'global_unique_id' => '4006381333931', 'status' => 'publish' ) );
$simple->save();
wp_set_object_terms( $simple->get_id(), 'NOW Tea', 'product_brand' );
wp_set_object_terms( $simple->get_id(), 'Tea', 'product_cat' );
$bare = new WC_Product_Simple();
$bare->set_props( array( 'name' => 'Bare product', 'regular_price' => '10', 'status' => 'publish' ) );
$bare->save();
$color = new WC_Product_Attribute();
$color->set_name( '顏色' );
$color->set_options( array( '紅', '藍' ) );
$color->set_visible( true );
$color->set_variation( true );
$variable = new WC_Product_Variable();
$variable->set_props( array( 'name' => 'Pot', 'slug' => 'pot', 'attributes' => array( $color ), 'image_id' => $image, 'status' => 'publish' ) );
$variable->save();
foreach ( array( '紅', '藍' ) as $value ) {
	$variation = new WC_Product_Variation();
	$variation->set_props( array( 'parent_id' => $variable->get_id(), 'attributes' => array( sanitize_title( '顏色' ) => $value ), 'regular_price' => '900', 'status' => 'publish' ) );
	$variation->save();
}
WC_Product_Variable::sync( $variable->get_id() );
wp_set_object_terms( $variable->get_id(), 'NOW Tea', 'product_brand' );

$html    = $get( get_permalink( $simple->get_id() ) )['body'];
$data    = $graph( $html );
$product = $data['nodes']['Product'] ?? array();
$check( 1 === $data['count'] && 'NOW Tea' === ( $product['brand']['name'] ?? '' ) && '250.00' === ( $product['offers']['price'] ?? '' ) && array( 'Home', 'Shop', 'Tea', 'Tea & Cup' ) === array_column( $data['nodes']['BreadcrumbList']['itemListElement'] ?? array(), 'name' ) && '4006381333931' === ( $product['gtin'] ?? '' ), 'one Product graph without the WooCommerce duplicate', $data );
$check( str_contains( $html, 'property="product:price:amount" content="250' ), 'product price tag' );
$group = $graph( $get( get_permalink( $variable->get_id() ) )['body'] )['nodes']['ProductGroup'] ?? array();
$check( 2 === count( $group['hasVariant'] ?? array() ) && array( '紅', '藍' ) === array_column( $group['hasVariant'], 'color' ), 'ProductGroup with variants', $group );
$shop = $get( '/shop/' )['body'];
$check( str_contains( $shop, '<link rel="canonical" href="http://localhost:8899/shop/" />' ) && isset( $graph( $shop )['nodes']['CollectionPage'] ), 'shop page', $graph( $shop ) );

Settings::update( array( 'feed_google' => true, 'feed_meta' => true, 'feed_reviews' => true, 'feed_condition' => 'new' ) );
$review = wp_insert_comment( array( 'comment_post_ID' => $simple->get_id(), 'comment_author' => 'Ann', 'comment_content' => 'Good <tea>', 'comment_type' => 'review', 'comment_approved' => 1 ) );
update_comment_meta( $review, 'rating', 5 );
$feed = $get( '/feeds/google-merchant.xml' )['body'];
$xml  = simplexml_load_string( $feed );
$check( false !== $xml && 1 === count( $xml->channel->item ) && str_contains( $feed, '<g:title>Tea &amp; Cup</g:title>' ) && str_contains( $feed, '<g:sale_price>250' ), 'Google feed holds only complete products', $feed );
$feed = $get( '/feeds/meta-catalog.xml' )['body'];
$xml  = simplexml_load_string( $feed );
$check( false !== $xml && 3 === count( $xml->channel->item ), 'Meta feed includes variants', $feed );
$feed = $get( '/feeds/google-product-reviews.xml' )['body'];
$xml  = simplexml_load_string( $feed );
$check( false !== $xml && 1 === count( $xml->reviews->review ), 'reviews feed', $feed );
$diagnostics = NowOpenSeo\Integration\WooCommerce\Feeds::diagnostics();
$check( 1 === $diagnostics['google']['eligible'] && ( $diagnostics['google']['reasons']['brand_missing'] ?? 0 ) >= 1, 'feed diagnostics explain what is missing', $diagnostics );

/* Prices, options, reviews, shipping and image size. */
$bare->set_props( array( 'regular_price' => '0' ) );
$bare->save();
$check( ! isset( $graph( $get( get_permalink( $bare->get_id() ) )['body'] )['nodes']['Product']['offers'] ), 'a free product has no offer' );
$simple->set_props( array( 'date_on_sale_from' => gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ), 'date_on_sale_to' => gmdate( 'Y-m-d', time() + 5 * DAY_IN_SECONDS ) ) );
$simple->save();
for ( $number = 0; $number < 11; $number++ ) {
	update_comment_meta( wp_insert_comment( array( 'comment_post_ID' => $simple->get_id(), 'comment_author' => 'B' . $number, 'comment_content' => 'Fine ' . $number, 'comment_type' => 'review', 'comment_approved' => 1 ) ), 'rating', 4 );
}
WC_Comments::clear_transients( $simple->get_id() );
$product = $graph( $get( get_permalink( $simple->get_id() ) )['body'] )['nodes']['Product'] ?? array();
$offer   = $product['offers'] ?? array();
$check( '300.00' === ( $offer['priceSpecification']['price'] ?? '' ) && (bool) preg_match( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+\-]\d\d:\d\d$/', $offer['validFrom'] ?? '' ) && ( $offer['validFrom'] ?? '' ) < ( $offer['priceValidUntil'] ?? '' ), 'sale with original price and period', $offer );
$check( 12 === count( $product['review'] ?? array() ), 'all visible reviews', $product );
update_option( 'page_comments', 1 );
update_option( 'comments_per_page', 5 );
$product = $graph( $get( get_permalink( $simple->get_id() ) )['body'] )['nodes']['Product'] ?? array();
$check( ! isset( $product['review'] ) && isset( $product['aggregateRating'] ), 'paged reviews leave only the average', $product );
update_option( 'page_comments', 0 );

$weight = new WC_Product_Attribute();
$weight->set_name( '重量' );
$weight->set_options( array( '75g', '150g' ) );
$weight->set_variation( true );
$bag = new WC_Product_Variable();
$bag->set_props( array( 'name' => 'Bag', 'slug' => 'bag', 'attributes' => array( $weight ), 'image_id' => $image, 'gallery_image_ids' => array( $image ), 'status' => 'publish' ) );
$bag->save();
foreach ( array( '75g', '150g' ) as $value ) {
	$variation = new WC_Product_Variation();
	$variation->set_props( array( 'parent_id' => $bag->get_id(), 'attributes' => array( sanitize_title( '重量' ) => $value ), 'regular_price' => '90', 'status' => 'publish' ) );
	$variation->save();
}
WC_Product_Variable::sync( $bag->get_id() );
$group = $graph( $get( get_permalink( $bag->get_id() ) )['body'] )['nodes']['ProductGroup'] ?? array();
$check( ! isset( $group['variesBy'] ) && array( '@type' => 'PropertyValue', 'name' => '重量', 'value' => '75g' ) === ( $group['hasVariant'][0]['additionalProperty'][0] ?? null ), 'other options become additional properties', $group );

update_option( 'woocommerce_currency', 'TWD' );
$zone = new WC_Shipping_Zone();
$zone->set_zone_name( 'Taiwan' );
$zone->add_location( 'TW', 'country' );
$zone->save();
update_option( 'woocommerce_flat_rate_' . $zone->add_shipping_method( 'flat_rate' ) . '_settings', array( 'title' => 'Home', 'tax_status' => 'none', 'cost' => '80' ) );
update_option( 'woocommerce_free_shipping_' . $zone->add_shipping_method( 'free_shipping' ) . '_settings', array( 'title' => 'Free', 'requires' => 'min_amount', 'min_amount' => '200' ) );
$state = new WC_Shipping_Zone();
$state->set_zone_name( 'California' );
$state->add_location( 'US:CA', 'state' );
$state->save();
$state->add_shipping_method( 'flat_rate' );
wp_update_attachment_metadata( $image, array( 'width' => 400, 'height' => 800, 'file' => 'tea.png', 'filesize' => 400 * 1024 ) );
delete_transient( \NowOpenSeo\Integration\WooCommerce\Feeds::cache_key( 'google' ) );
delete_transient( \NowOpenSeo\Integration\WooCommerce\Feeds::cache_key( 'reviews' ) );
$feed = $get( '/feeds/google-merchant.xml' )['body'];
$item = simplexml_load_string( $feed )->channel->item[0]->children( 'http://base.google.com/ns/1.0' );
$check( 1 === count( $item->shipping ) && 'TW' === (string) $item->shipping->country && '0 TWD' === (string) $item->shipping->price && str_contains( (string) $item->sale_price_effective_date, '/' ), 'feed shipping above the free threshold', $feed );
$feed = $get( '/feeds/google-product-reviews.xml' )['body'];
$check( str_contains( $feed, '<version>2.5</version>' ) && str_contains( $feed, '<offer_id>' . $simple->get_id() . '</offer_id>' ), 'reviews name the offer', $feed );
$check( 1 === ( NowOpenSeo\Integration\WooCommerce\Feeds::diagnostics()['google']['warnings']['image_small'] ?? 0 ), 'small images are reported' );

/* Images and videos in the sitemap. */
$video = $post( array( 'post_title' => 'Brew & film', 'post_name' => 'film', 'post_content' => '<!-- wp:image {"id":' . $image . '} --><figure><img src="' . wp_get_attachment_url( $image ) . '" class="wp-image-' . $image . '" alt="x"/></figure><!-- /wp:image --><!-- wp:embed {"url":"https://www.youtube.com/watch?v=dQw4w9WgXcQ"} --><figure><div class="wp-block-embed__wrapper">' . "\nhttps://www.youtube.com/watch?v=dQw4w9WgXcQ\n" . '</div></figure><!-- /wp:embed -->' ) );
$map   = $get( '/wp-sitemap-posts-post-1.xml' )['body'];
$xml   = simplexml_load_string( $map );
$entry = null;
foreach ( false === $xml ? array() : $xml->url as $url ) {
	$entry = str_ends_with( (string) $url->loc, '/film/' ) ? $url : $entry;
}
$film = $entry ? $entry->children( 'http://www.google.com/schemas/sitemap-video/1.1' )->video : null;
$check( $film && 'Brew & film' === (string) $film->title && 'https://www.youtube.com/embed/dQw4w9WgXcQ' === (string) $film->player_loc, 'sitemap video', $map );
$check( $entry && 1 === count( $entry->children( 'http://www.google.com/schemas/sitemap-image/1.1' )->image ), 'sitemap image is listed once', $map );
$map = $get( '/wp-sitemap-posts-product-1.xml' )['body'];
$check( false !== simplexml_load_string( $map ) && str_contains( $map, '<image:loc>' ), 'product images in the sitemap', $map );
$check( ! str_contains( $get( '/wp-sitemap-taxonomies-category-1.xml' )['body'], 'sitemap-image' ), 'other sitemaps stay as they are' );
$weights = array_column( $rest( 'POST', '/now-open-seo/v1/preview', array( 'type' => 'post', 'id' => $video ) )->get_data()['analysis']['checks'], 'status', 'id' );
$check( 'warn' === ( $weights['image_weight'] ?? '' ), 'heavy images are reported in the editor', $weights );

/* Preview limits. */
SeoMetaStore::save( 'post', $video, array( 'max_snippet' => '50', 'max_image_preview' => 'huge', 'max_video_preview' => '-3', 'unavailable_after' => '2030-02-30' ) );
$check( array( 'max_snippet' => '50' ) === SeoMetaStore::get( 'post', $video )->to_array(), 'unusable limits are not stored', SeoMetaStore::get( 'post', $video )->to_array() );
SeoMetaStore::save( 'post', $video, array( 'max_image_preview' => 'standard', 'unavailable_after' => '2030-02-28' ) );
$html = $get( '/film/' )['body'];
$check( 1 === preg_match( "/<meta name='robots' content='([^']*)'/", $html, $found ) && array() === array_diff( array( 'max-snippet:50', 'max-image-preview:standard', 'unavailable_after:2030-02-28' ), explode( ', ', $found[1] ) ), 'preview limits', $found );

/* Default share images. */
Settings::update( array( 'default_image' => 'http://localhost:8899/site.png', 'pt_page_image' => 'http://localhost:8899/page.png' ) );
$check( str_contains( $get( '/summit/' )['body'], 'property="og:image" content="http://localhost:8899/page.png"' ) && str_contains( $get( '/brew/' )['body'], 'property="og:image" content="http://localhost:8899/site.png"' ), 'share image per content type' );

/* Attachment pages. */
update_option( 'wp_attachment_pages_enabled', 1 );
$check( array( 301, wp_get_attachment_url( $image ) ) === $go( '/?attachment_id=' . $image ), 'unattached file', $go( '/?attachment_id=' . $image ) );
wp_update_post( array( 'ID' => $image, 'post_parent' => $video ) );
$check( array( 301, home_url( '/film/' ) ) === $go( '/?attachment_id=' . $image ), 'attached file leads to its post', $go( '/?attachment_id=' . $image ) );
Settings::update( array( 'attachment_redirect' => false ) );
$check( home_url( '/film/' ) !== $go( '/?attachment_id=' . $image )[1], 'attachment redirect can be turned off' );

/* Category addresses. */
$tea = $post( array( 'post_title' => 'Oolong post', 'post_name' => 'oolong-post', 'post_category' => array( $child ) ) );
$post( array( 'post_type' => 'page', 'post_title' => 'Taken', 'post_name' => 'taken' ) );
$post( array( 'post_title' => 'In taken', 'post_name' => 'in-taken', 'post_category' => array( wp_insert_term( 'Taken', 'category', array( 'slug' => 'taken' ) )['term_id'] ) ) );
$post( array( 'post_title' => 'More', 'post_name' => 'more', 'post_category' => array( $child ) ) );
wp_update_post( array( 'ID' => $image, 'post_parent' => 0 ) );
Settings::update( array( 'strip_category_base' => true ) );
$short = $get( '/tea/oolong/' );
$check( 200 === $short['code'] && str_contains( $short['body'], '<link rel="canonical" href="http://localhost:8899/tea/oolong/" />' ), 'short category address', $short['code'] . strstr( $short['body'], '<title>' ) );
$check( 'tea' === get_post( $image )->post_name && array( 301, home_url( '/tea/' ) ) === $go( '/category/tea/' ), 'a file with the same name does not block a category', $go( '/category/tea/' ) );
$check( array( 301, home_url( '/tea/oolong/' ) ) === $go( '/category/tea/oolong/' ), 'long category address redirects', $go( '/category/tea/oolong/' ) );
update_option( 'posts_per_page', 1 );
$check( array( 301, home_url( '/tea/oolong/page/2/?a=b' ) ) === $go( '/category/tea/oolong/page/2/?a=b' ), 'long paged address redirects', $go( '/category/tea/oolong/page/2/?a=b' ) );
$check( 200 === $get( '/tea/oolong/page/2/' )['code'] && 404 === $get( '/tea/oolong/page/99/' )['code'], 'paged short category address' );
update_option( 'posts_per_page', 10 );
$check( str_contains( $get( '/tea/oolong/feed/' )['body'], '<rss' ), 'category feed' );
$check( str_contains( $get( '/taken/' )['body'], '"name":"Taken' ) && ! str_contains( $get( '/taken/' )['body'], 'CollectionPage' ) && 200 === $get( '/category/taken/' )['code'], 'a page keeps its address' );
$check( 200 === $get( '/oolong-post/' )['code'] && 200 === $get( '/shop/' )['code'] && 200 === $get( '/' )['code'] && 404 === $get( '/no-such-thing/' )['code'], 'other addresses are untouched' );
Settings::update( array( 'strip_category_base' => false ) );
$check( 200 === $get( '/category/tea/oolong/' )['code'], 'long addresses return' );

/* Tracking parameters and CSV. */
RedirectStore::save( new RedirectRule( '/?promo=1', '/brew/' ) );
$check( array( 301, home_url( '/brew/?utm_source=x' ) ) === $go( '/?utm_source=x&promo=1' ) && 200 === $get( '/?promo=2' )['code'], 'tracking parameters are ignored', $go( '/?utm_source=x&promo=1' ) );
RedirectStore::save( new RedirectRule( '/flyer?utm_source=print', '/film/' ) );
$check( array( 301, home_url( '/film/' ) ) === $go( '/flyer/?utm_source=print' ), 'a rule may name an ignored parameter', $go( '/flyer/?utm_source=print' ) );
$csv    = RedirectCsv::export();
$before = array_map( static fn( RedirectRule $rule ): array => array( $rule->source, $rule->target, $rule->status, $rule->match, $rule->enabled ), RedirectStore::all() );
RedirectStore::delete( array_map( static fn( RedirectRule $rule ): int => $rule->id, RedirectStore::all() ) );
$result = RedirectCsv::import( $csv );
$check( array() === $result['failed'] && $before === array_map( static fn( RedirectRule $rule ): array => array( $rule->source, $rule->target, $rule->status, $rule->match, $rule->enabled ), RedirectStore::all() ), 'CSV round trip', $result );
$result = RedirectCsv::import( mb_convert_encoding( "source,target\n/恒生碁/,/brew/\n", 'CP950', 'UTF-8' ) );
$check( 1 === $result['saved'] && array( 301, home_url( '/brew/' ) ) === $go( '/' . rawurlencode( '恒生碁' ) . '/' ), 'CSV saved by Excel in Taiwan', $result );
$result = RedirectCsv::import( "Target;Source\n/brew/;/csv-old/\n;/csv-broken/\n" );
$check( array( 'saved' => 1, 'failed' => array( 3 ) ) === $result && array( 301, home_url( '/brew/' ) ) === $go( '/csv-old/' ), 'CSV with other columns and a broken row', $result );

/* Post list column. */
ob_start();
NowOpenSeo\Admin\ListColumns::render( 'now_open_seo', $video );
$cell = ob_get_clean();
wp_set_current_user( wp_insert_user( array( 'user_login' => 'helper', 'user_pass' => 'x', 'user_email' => 'h@example.org', 'role' => 'contributor' ) ) );
ob_start();
NowOpenSeo\Admin\ListColumns::render( 'now_open_seo', $post( array( 'post_title' => 'Draft', 'post_status' => 'draft', 'post_author' => 1 ) ) );
$check( '' === ob_get_clean(), 'drafts of others stay private in lists' );
wp_set_current_user( 1 );
$check( str_contains( $cell, 'Brew &amp; film' ) && str_contains( $cell, 'of 100' ), 'list column', $cell );

/* Imports. */
$legacy = $post( array( 'post_title' => 'Legacy', 'post_name' => 'legacy' ) );
foreach ( array( '_seopress_titles_title' => '%%post_title%% %%sep%% %%sitetitle%%', '_seopress_titles_desc' => 'Old text', '_seopress_robots_index' => 'yes', '_yoast_wpseo_title' => '%%title%% %%page%% %%sep%% %%sitename%%', '_yoast_wpseo_opengraph-title' => 'Yoast share', 'rank_math_title' => '%title% %sep% %sitename%', 'rank_math_robots' => array( 'noindex', 'nofollow' ) ) as $key => $value ) {
	update_post_meta( $legacy, $key, $value );
}
register_post_type( 'seopress_404' );
$old = $post( array( 'post_type' => 'seopress_404', 'post_title' => 'from-seopress' ) );
foreach ( array( 'value' => home_url( '/legacy/' ), 'type' => '301', 'enabled' => 'yes' ) as $key => $value ) {
	update_post_meta( $old, '_seopress_redirections_' . $key, $value );
}
$run = static function ( string $source ): array {
	$cursor = 0;
	$posts  = 0;
	do {
		$result = ImportRunner::run( $source, $cursor, 1 );
		$cursor = $result['cursor'];
		$posts += $result['posts'];
	} while ( ! $result['done'] );
	return array( $posts );
};
$before = get_option( Settings::OPTION );
Settings::update( array( 'home_title' => 'Ours stays' ) );
update_option(
	'seopress_titles_option_name',
	array(
		'seopress_titles_sep'             => '|',
		'seopress_titles_home_site_title' => 'Theirs',
		'seopress_titles_single_titles'   => array(
			'post' => array( 'title' => '%%post_title%% %%sep%% %%sitetitle%%' ),
			'page' => array( 'title' => '%%post_title%% only' ),
		),
	)
);
$imported = ImportRunner::run( 'seopress' )['settings'];
$check( 2 === $imported && '|' === Settings::text( 'separator' ) && '%%title%% only' === Settings::text( 'pt_page_title' ) && '%%title%% %%page%% %%sep%% %%sitename%%' === Settings::text( 'pt_post_title' ), 'import SEOPress settings', get_option( Settings::OPTION ) );
$check( 'Ours stays' === Settings::text( 'home_title' ), 'a changed setting stays' );
$check( 0 === ImportRunner::run( 'seopress' )['settings'], 'a second run writes no settings' );
delete_option( 'seopress_titles_option_name' );
delete_option( Settings::OPTION );
if ( is_array( $before ) ) {
	Settings::update( $before );
}
$run( 'seopress' );
$first = SeoMetaStore::get( 'post', $legacy )->to_array();
$check( '%%title%% %%sep%% %%sitename%%' === ( $first['title'] ?? '' ) && 'Old text' === ( $first['description'] ?? '' ) && false === ( $first['robots_index'] ?? null ), 'import SEOPress', $first );
$check( 301 === $get( '/from-seopress/' )['code'], 'import SEOPress redirects' );
$run( 'yoast' );
$second = SeoMetaStore::get( 'post', $legacy )->to_array();
$check( $first['title'] === $second['title'] && 'Yoast share' === ( $second['og_title'] ?? '' ), 'a second import only fills gaps', $second );
$run( 'rankmath' );
$check( false === ( SeoMetaStore::get( 'post', $legacy )->to_array()['robots_follow'] ?? null ), 'import Rank Math robots' );

/* Export and restore. */
$export = json_decode( wp_json_encode( Transfer::export() ), true );
$rules  = count( RedirectStore::all() );
RedirectStore::delete( array_map( static fn( RedirectRule $rule ): int => $rule->id, RedirectStore::all() ) );
Settings::update( array( 'separator' => '*' ) );
$check( ! is_wp_error( Transfer::import( $export ) ) && $rules === count( RedirectStore::all() ) && '–' === Settings::text( 'separator' ) && Settings::enabled( 'news_enabled' ), 'restore redirects and settings' );
$check( is_wp_error( Transfer::import( array( 'format' => 'other' ) ) ), 'reject foreign files' );

// The admin checks below try what a subscriber reaches.
wp_insert_user( array( 'user_login' => 'reader', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );

/* Admin data: list, inline saving and template examples. */
wp_set_current_user( 1 );
$plain = $post( array( 'post_title' => 'Audit me', 'post_name' => 'audit-me', 'post_content' => '' ) );
$post( array( 'post_title' => 'Audit me', 'post_name' => 'audit-me-hidden', 'post_content' => '' ) );
$rows  = static function ( string $kind ) use ( $rest ): array {
	$items = array();
	$page  = 1;
	do {
		$data  = $rest( 'GET', '/now-open-seo/v1/audit', array( 'type' => $kind, 'page' => $page ) )->get_data();
		$items = array_merge( $items, $data['items'] ?? array() );
	} while ( ++$page <= ( $data['pages'] ?? 0 ) );
	return array_column( $items, null, 'id' );
};
$found = $rows( 'post' );
$check( in_array( 'description_missing', $found[ $plain ]['issues'] ?? array(), true ), 'the list names a missing description', $found[ $plain ] ?? null );
$check( isset( $rows( 'term' )[ $child ] ), 'the list contains terms' );
$saved = $rest( 'POST', '/now-open-seo/v1/values', array( 'type' => 'post', 'id' => $plain, 'values' => array( 'title' => str_repeat( '長', 40 ), 'description' => 'Written by hand' ) ) );
$row   = $saved->get_data();
$check( 200 === $saved->get_status() && 'Written by hand' === SeoMetaStore::get( 'post', $plain )->text( 'description' ), 'inline saving', $row );
$check( in_array( 'title_long', $row['issues'] ?? array(), true ) && ! in_array( 'description_missing', $row['issues'], true ), 'the saved row is judged again', $row );
$row = $rest( 'POST', '/now-open-seo/v1/values', array( 'type' => 'post', 'id' => $plain, 'values' => array( 'robots_index' => false ) ) )->get_data();
$check( array( 'hidden' ) === ( $row['issues'] ?? null ), 'a hidden page lists only that', $row );
$check( 404 === $rest( 'POST', '/now-open-seo/v1/values', array( 'type' => 'post', 'id' => 999999, 'values' => array() ) )->get_status() || 403 === $rest( 'POST', '/now-open-seo/v1/values', array( 'type' => 'post', 'id' => 999999, 'values' => array() ) )->get_status(), 'saving a missing item fails' );
$example = $rest( 'POST', '/now-open-seo/v1/template', array( 'setting' => 'pt_post_title', 'template' => 'X %%title%%' ) )->get_data();
$check( str_starts_with( (string) ( $example['text'] ?? '' ), 'X ' ) && ! str_contains( $example['text'], '%%' ) && isset( $example['length']['status'] ), 'template example', $example );
wp_set_current_user( get_user_by( 'login', 'reader' )->ID );
$check( 403 === $rest( 'GET', '/now-open-seo/v1/audit', array( 'type' => 'post' ) )->get_status() && 403 === $rest( 'POST', '/now-open-seo/v1/template', array( 'setting' => 'pt_post_title', 'template' => 'X' ) )->get_status() && 403 === $rest( 'POST', '/now-open-seo/v1/values', array( 'type' => 'post', 'id' => $plain, 'values' => array( 'title' => 'x' ) ) )->get_status(), 'a subscriber reaches none of it' );
wp_set_current_user( 1 );

/* A redirect edited by ID keeps its row, also when its source changes. */
RedirectStore::save( new RedirectRule( '/edit-a', '/brew/' ) );
$rule = RedirectStore::page( 'edit-a', 1, 0 )['rows'][0];
RedirectStore::record_hit( (int) $rule->id );
$check( null === RedirectStore::save( new RedirectRule( '/edit-b', '/brew/', 302, 'exact', (int) $rule->id ) ), 'redirect edited' );
$check( 0 === RedirectStore::page( 'edit-a', 1, 0 )['total'] && '/edit-b' === RedirectStore::find( (int) $rule->id )?->source, 'the old source is gone' );
$check( 1 === (int) RedirectStore::page( 'edit-b', 1, 0 )['rows'][0]->hits, 'the count stays' );
RedirectStore::save( new RedirectRule( '/edit-c', '/brew/' ) );
$check( null === RedirectStore::save( new RedirectRule( '/edit-c', '/brew/', 301, 'exact', (int) $rule->id ) ) && 1 === RedirectStore::page( 'edit-c', 9, 0 )['total'], 'an edit onto an existing source leaves one rule' );

/* A term without its own picture shares the one of its newest item. */
$upload = wp_upload_bits( 'term.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) );
$image  = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'term', 'post_status' => 'inherit' ), $upload['file'] );
$pics   = wp_insert_term( 'Pictures', 'category', array( 'slug' => 'pictures' ) )['term_id'];
set_post_thumbnail( $post( array( 'post_title' => 'With picture', 'post_category' => array( $pics ) ) ), $image );
$check( str_contains( $get( get_term_link( $pics ) )['body'], 'property="og:image" content="' . $upload['url'] ), 'share image of a term' );

/* Phase 1-4 regression tests: schema_type=None, Bricks, WooCommerce, REST, CSV, Transfer, SEOPress Pro. */
$none_post = $post( array( 'post_title' => 'Schema None', 'post_name' => 'schema-none', 'post_content' => '<p>Plain page.</p>' ) );
SeoMetaStore::save( 'post', $none_post, array( 'schema_type' => 'None' ) );
$none_graph = $graph( $get( '/schema-none/' )['body'] )['nodes'];
$check( isset( $none_graph['Organization'], $none_graph['WebSite'], $none_graph['WebPage'], $none_graph['BreadcrumbList'] ) && ! isset( $none_graph['BlogPosting'], $none_graph['Article'] ), 'schema_type None suppresses main content entity only', $none_graph );

/* Bricks Builder content extraction. */
@mkdir( WPMU_PLUGIN_DIR );
file_put_contents( WPMU_PLUGIN_DIR . '/bricks-version.php', "<?php define( 'BRICKS_VERSION', 'test' );" );
defined( 'BRICKS_VERSION' ) || define( 'BRICKS_VERSION', 'test' );
$bricks_post = $post( array( 'post_type' => 'page', 'post_title' => 'Bricks Tea', 'post_name' => 'bricks-tea', 'post_content' => '' ) );
update_post_meta(
	$bricks_post,
	'_bricks_page_content_2',
	array(
		array( 'id' => 'a', 'name' => 'heading', 'settings' => array( 'text' => 'Oolong Guide {post_title}', 'tag' => 'h2' ) ),
		array( 'id' => 'b', 'name' => 'text-basic', 'settings' => array( 'text' => '<p>Steep oolong leaves at ninety degrees for fragrant tea.</p>' ) ),
		array( 'id' => 'c', 'name' => 'image', 'settings' => array( 'image' => array( 'id' => $image, 'url' => wp_get_attachment_url( $image ) ) ) ),
		array( 'id' => 'd', 'name' => 'video', 'settings' => array( 'videoType' => 'youtube', 'youTubeId' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' ) ),
		array( 'id' => 'e', 'name' => 'video', 'settings' => array( 'videoType' => 'vimeo', 'youTubeId' => '5DGo0AYOJ7s', 'vimeoId' => 'https://vimeo.com/76979871', 'previewImageCustom' => array( 'id' => $image, 'url' => wp_get_attachment_url( $image ) ) ) ),
	)
);
$bricks_html = $get( '/bricks-tea/' )['body'];
$check( str_contains( $bricks_html, 'Steep oolong leaves' ) && ! str_contains( $bricks_html, '{post_title}' ), 'Bricks text used for meta description without dynamic tag tokens', strstr( $bricks_html, 'meta name="description"' ) );
$bricks_map = $get( '/wp-sitemap-posts-page-1.xml' )['body'];
$check( str_contains( $bricks_map, '/bricks-tea/' ) && str_contains( $bricks_map, 'https://www.youtube.com/embed/dQw4w9WgXcQ' ) && str_contains( $bricks_map, 'https://player.vimeo.com/video/76979871' ) && ! str_contains( $bricks_map, '5DGo0AYOJ7s' ), 'Bricks videoType, full URLs and previewImageCustom extracted accurately', $bricks_map );
$bricks_preview = $rest( 'POST', '/now-open-seo/v1/preview', array( 'type' => 'post', 'id' => $bricks_post, 'draft' => array( 'title' => 'Bricks Tea', 'excerpt' => '', 'content' => '' ) ) )->get_data();
$check( ( $bricks_preview['analysis']['score'] ?? 0 ) > 0 && str_contains( $bricks_preview['seo']['description'] ?? '', 'Steep oolong leaves' ) && ! empty( $bricks_preview['seo']['og']['image'] ), 'Bricks editor preview keeps Bricks description and image when draft content is empty', $bricks_preview );
// Without Bricks its stored data counts for nothing; the commerce checks rely on that.
unlink( WPMU_PLUGIN_DIR . '/bricks-version.php' );

/* WooCommerce sitemap/llms exclusions, Product OG, structured return policy, and shipping. */
$cart_page = $post( array( 'post_type' => 'page', 'post_title' => 'Cart', 'post_name' => 'wc-cart', 'post_content' => '' ) );
update_option( 'woocommerce_cart_page_id', $cart_page );
$hidden_product = new WC_Product_Simple();
$hidden_product->set_props( array( 'name' => 'Hidden Tea', 'slug' => 'hidden-tea', 'regular_price' => '120', 'catalog_visibility' => 'hidden', 'status' => 'publish' ) );
$hidden_product->save();
$catalog_product = new WC_Product_Simple();
$catalog_product->set_props( array( 'name' => 'Catalog Tea', 'slug' => 'catalog-tea', 'regular_price' => '180', 'catalog_visibility' => 'catalog', 'status' => 'publish' ) );
$catalog_product->save();
Settings::update( array( 'llms_enabled' => true ) );
$page_map    = $get( '/wp-sitemap-posts-page-1.xml' )['body'];
$product_map = $get( '/wp-sitemap-posts-product-1.xml' )['body'];
$llms_wc     = $get( '/llms.txt' )['body'];
$check( ! str_contains( $page_map, '/wc-cart/' ) && ! str_contains( $llms_wc, '/wc-cart/' ), 'WooCommerce cart page excluded from sitemap and llms.txt' );
$check( ! str_contains( $product_map, '/hidden-tea/' ) && ! str_contains( $llms_wc, '/hidden-tea/' ), 'hidden WooCommerce product excluded from sitemap and llms.txt' );
$check( str_contains( $product_map, '/catalog-tea/' ) && str_contains( $llms_wc, '/catalog-tea/' ), 'shop-only WooCommerce product stays in sitemap and llms.txt', $llms_wc );
SeoMetaStore::save( 'post', $catalog_product->get_id(), array( 'robots_index' => false ) );
$check( ! str_contains( $get( '/llms.txt' )['body'], '/catalog-tea/' ), 'llms.txt invalidates immediately when robots_index meta changes' );
SeoMetaStore::save( 'post', $catalog_product->get_id(), array( 'robots_index' => true ) );
Settings::update( array( 'llms_enabled' => false ) );

Settings::update(
	array(
		'return_policy_url'      => home_url( '/returns/' ),
		'return_policy_country'  => 'TW',
		'return_policy_category' => 'finite',
		'return_policy_days'     => '7',
		'return_policy_method'   => 'mail',
		'return_policy_fees'     => 'free',
		'return_policy_refund'   => 'full',
	)
);
$front_nodes   = $graph( $get( '/' )['body'] )['nodes'];
$product_html  = $get( get_permalink( $simple->get_id() ) )['body'];
$product_nodes = $graph( $product_html )['nodes'];
$check( str_contains( $product_html, 'property="og:type" content="product"' ) && str_contains( $product_html, 'property="product:availability"' ) && str_contains( $product_html, 'property="product:brand" content="NOW Tea"' ) && ! str_contains( $product_html, 'article:published_time' ), 'WooCommerce product OG drops article tags and prints product tags' );
$check( ! empty( $front_nodes['Organization']['hasMerchantReturnPolicy']['@id'] ) && 'TW' === ( $product_nodes['MerchantReturnPolicy']['applicableCountry'] ?? '' ) && 7 === ( $product_nodes['MerchantReturnPolicy']['merchantReturnDays'] ?? 0 ) && ! empty( $product_nodes['Product']['offers']['hasMerchantReturnPolicy']['@id'] ), 'structured MerchantReturnPolicy attached to Organization and Product Offer', array( 'front' => $front_nodes['Organization'] ?? null, 'product' => $product_nodes ) );

/* CJK redirect loop prevention & CSV formula neutralization & Transfer safety. */
$check( 'loop' === RedirectStore::save( new RedirectRule( '/茶/', '/' . rawurlencode( '茶' ) . '/' ) ), 'CJK encoded redirect loop is refused' );
$check( null === RedirectStore::save( new RedirectRule( '=1+1', '/brew/', 301, 'regex' ) ), 'save regex rule starting with =' );
$check( str_contains( RedirectCsv::export(), "'=1+1" ), 'CSV neutralizes formula-leading cell' );
$check( is_wp_error( Transfer::import( array( 'format' => 'now-open-seo', 'version' => 1, 'settings' => 'bad', 'redirects' => 'bad' ) ) ), 'Transfer rejects malformed settings/redirects' );

/* REST _fields=now_open_seo works without dropping the SEO field. */
$fields_resp = $rest( 'GET', "/wp/v2/posts/{$id}", array( 'context' => 'edit', '_fields' => 'now_open_seo' ) );
$check( 200 === $fields_resp->get_status() && array_key_exists( 'now_open_seo', $fields_resp->get_data() ), 'REST _fields=now_open_seo returns the SEO field', $fields_resp->get_data() );

/* SEOPress per-post redirect, regex ^ normalization, and WC barcode import. */
$sp_post = $post( array( 'post_title' => 'SP Redirect', 'post_name' => 'sp-redirect' ) );
update_post_meta( $sp_post, '_seopress_redirections_enabled', 'yes' );
update_post_meta( $sp_post, '_seopress_redirections_type', '301' );
update_post_meta( $sp_post, '_seopress_redirections_value', home_url( '/brew/' ) );
$sp_re = $post( array( 'post_type' => 'seopress_404', 'post_title' => '^sp-re/(\d+)$' ) );
update_post_meta( $sp_re, '_seopress_redirections_value', '/brew/?n=$1' );
update_post_meta( $sp_re, '_seopress_redirections_type', '301' );
update_post_meta( $sp_re, '_seopress_redirections_enabled', 'yes' );
update_post_meta( $sp_re, '_seopress_redirections_enabled_regex', 'yes' );
$sp_prod = new WC_Product_Simple();
$sp_prod->set_props( array( 'name' => 'SP Barcode', 'slug' => 'sp-barcode', 'regular_price' => '150', 'status' => 'publish' ) );
$sp_prod->save();
update_post_meta( $sp_prod->get_id(), 'sp_wc_barcode_type_field', 'mpn' );
update_post_meta( $sp_prod->get_id(), 'sp_wc_barcode_field', 'MPN-999' );
$run( 'seopress' );
$check( array( 301, home_url( '/brew/' ) ) === $go( '/sp-redirect/' ), 'SEOPress per-post redirect imported', $go( '/sp-redirect/' ) );
$check( array( 301, home_url( '/brew/?n=77' ) ) === $go( '/sp-re/77' ), 'SEOPress ^ regex normalized with leading slash', $go( '/sp-re/77' ) );
$check( 'MPN-999' === get_post_meta( $sp_prod->get_id(), '_now_open_seo_mpn', true ), 'SEOPress Pro WC MPN barcode imported' );

/* Paginated archive breadcrumb links parent item to page 1, not page 2. */
update_option( 'posts_per_page', 1 );
$paged_bc = $graph( $get( '/category/tea/page/2/' )['body'] )['nodes']['BreadcrumbList']['itemListElement'] ?? array();
update_option( 'posts_per_page', 10 );
$check( 'http://localhost:8899/category/tea/' === ( $paged_bc[1]['item'] ?? '' ) && 'http://localhost:8899/category/tea/page/2/' === ( $paged_bc[2]['item'] ?? '' ), 'paginated archive breadcrumb links parent to page 1', $paged_bc );

/* REST API slug move creates auto-redirect (Gutenberg save flow). */
$rest_move = $post( array( 'post_title' => 'REST Move', 'post_name' => 'rest-before' ) );
$rest( 'POST', "/wp/v2/posts/{$rest_move}", array( 'slug' => 'rest-after' ) );
$check( array( 301, home_url( '/rest-after/' ) ) === $go( '/rest-before/' ), 'REST post slug change creates auto-redirect', $go( '/rest-before/' ) );

// Each file adds the checks of one area and shares the helpers above.
foreach ( glob( __DIR__ . '/integration/*.php' ) as $part ) {
	require $part;
}

/* Another SEO plugin takes over output. */
@mkdir( WPMU_PLUGIN_DIR );
file_put_contents( WPMU_PLUGIN_DIR . '/fake.php', "<?php define( 'WPSEO_VERSION', '1' );" );
$html = $get( '/legacy/' )['body'];
unlink( WPMU_PLUGIN_DIR . '/fake.php' );
$check( ! str_contains( $html, 'og:title' ), 'no duplicate tags next to another SEO plugin' );

WP_CLI::log( 0 === $failures ? "OK, {$count} checks" : "{$failures} of {$count} checks failed" );
if ( $failures ) {
	WP_CLI::halt( 1 );
}
