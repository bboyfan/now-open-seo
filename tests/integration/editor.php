<?php
/**
 * Editor preview, REST field, password-protected scores and the Breadcrumbs
 * block, loaded by tests/integration.php.
 *
 * phpcs:disable
 */

use NowOpenSeo\Admin\ListColumns;
use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\PostContent;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Feature\PostAnalysis;

wp_set_current_user( 1 );
$ed_saved   = '<!-- wp:paragraph --><p>Saved words stay here.</p><!-- /wp:paragraph -->';
$ed_id      = $post( array( 'post_title' => 'Draft states', 'post_name' => 'draft-states', 'post_content' => $ed_saved ) );
$ed_preview = static fn( int $id, array $draft ): array => $rest( 'POST', '/now-open-seo/v1/preview', array( 'type' => 'post', 'id' => $id, 'draft' => $draft ) )->get_data();
$ed_words   = static function ( array $data, int $words ): bool {
	return (bool) preg_grep( '/^The content has only ' . $words . ' words\./', array_column( $data['analysis']['checks'] ?? array(), 'message' ) );
};

/* The draft the editor holds. */
$ed_data = $ed_preview( $ed_id, array( 'title' => 'Draft states' ) );
$check( 'Saved words stay here.' === ( $ed_data['seo']['description'] ?? '' ) && $ed_words( $ed_data, 4 ), 'a draft without content uses the saved text', $ed_data );
$ed_data = $ed_preview( $ed_id, array( 'title' => 'Draft states', 'excerpt' => '', 'content' => '' ) );
$check( '' === ( $ed_data['seo']['description'] ?? null ) && $ed_words( $ed_data, 0 ), 'an emptied draft is empty, not the saved text', $ed_data );

$ed_builder = static fn( string $html, WP_Post $read ): string => $read->ID === $ed_id ? '<p>Built by the page builder.</p>' : $html;
add_filter( 'now_open_seo_post_content', $ed_builder, 10, 2 );
$ed_data = $ed_preview( $ed_id, array( 'title' => 'Draft states', 'content' => '<p>Left in the editor.</p>' ) );
$check( 'Built by the page builder.' === ( $ed_data['seo']['description'] ?? '' ) && $ed_words( $ed_data, 5 ), 'builder content wins over the draft', $ed_data );
remove_filter( 'now_open_seo_post_content', $ed_builder, 10 );

/* A password-protected post is scored from its real text, only in private. */
$ed_locked = $post( array( 'post_title' => 'Locked score', 'post_name' => 'locked-score', 'post_password' => 'x', 'post_content' => '<h2>Part</h2><p>' . str_repeat( 'word ', 318 ) . '<a href="/brew/">here</a></p>' ) );
$ed_data   = $ed_preview( $ed_locked, array() );
$check( (bool) preg_grep( '/^The content has 320 words\./', array_column( $ed_data['analysis']['checks'] ?? array(), 'message' ) ), 'the preview analyzes a protected post', $ed_data );
$ed_item      = get_post( $ed_locked );
$ed_overrides = SeoMetaStore::get( 'post', $ed_locked );
$ed_score     = PostAnalysis::of( $ed_item->post_content, SeoReader::read( PageContext::for_post( $ed_item ), $ed_overrides ), $ed_overrides )['score'];
ob_start();
ListColumns::render( 'now_open_seo', $ed_locked );
$ed_cell = ob_get_clean();
$check( str_contains( $ed_cell, "Score: {$ed_score} of 100" ), 'the list scores a protected post from its text', $ed_cell );
$check( '' === PostContent::html( $ed_item ), 'public readers get nothing from a protected post' );

/* Manual values in collections narrowed by _fields. */
SeoMetaStore::save( 'post', $ed_id, array( 'title' => 'In a list' ) );
$ed_list = $rest( 'GET', '/wp/v2/posts', array( 'context' => 'edit', '_fields' => 'now_open_seo', 'include' => array( $ed_id ) ) )->get_data();
$check( 'In a list' === ( $ed_list[0]['now_open_seo']->title ?? '' ), 'a post collection with _fields has the values', $ed_list );
$ed_term = wp_insert_term( 'Listed term', 'post_tag' )['term_id'];
SeoMetaStore::save( 'term', $ed_term, array( 'title' => 'Term in a list' ) );
$ed_list = $rest( 'GET', '/wp/v2/tags', array( 'context' => 'edit', '_fields' => 'now_open_seo', 'include' => array( $ed_term ), 'hide_empty' => false ) )->get_data();
$check( 'Term in a list' === ( $ed_list[0]['now_open_seo']->title ?? '' ), 'a term collection with _fields has the values', $ed_list );

/* The Breadcrumbs block and the shortcode show one trail. */
$ed_top  = $post( array( 'post_type' => 'page', 'post_title' => 'Trail top', 'post_name' => 'trail-top' ) );
$post( array( 'post_type' => 'page', 'post_title' => 'Trail leaf', 'post_name' => 'trail-leaf', 'post_parent' => $ed_top, 'post_content' => "<!-- wp:now-open-seo/breadcrumbs {\"align\":\"wide\"} /-->\n\n<!-- wp:shortcode -->[now_open_seo_breadcrumbs]<!-- /wp:shortcode -->" ) );
$ed_page = $get( '/trail-top/trail-leaf/' )['body'];
preg_match_all( '#<nav ([^>]*now-open-seo-breadcrumbs[^>]*)>(<ol>.*?</ol>)</nav>#s', $ed_page, $ed_trails );
$check( 2 === count( $ed_trails[2] ) && $ed_trails[2][0] === $ed_trails[2][1] && str_contains( $ed_trails[2][0], '>Trail top</a>' ), 'block and shortcode render the same trail', $ed_trails );
$check( str_contains( $ed_trails[1][0] ?? '', 'wp-block-now-open-seo-breadcrumbs' ) && str_contains( $ed_trails[1][0] ?? '', 'alignwide' ), 'the block wrapper carries its supports', $ed_trails );
