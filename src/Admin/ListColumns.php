<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\PostContent;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Domain\Text;
use NowOpenSeo\Feature\PostAnalysis;

defined( 'ABSPATH' ) || exit;

/**
 * Shows in post lists what search engines get: title, description and the
 * writing score.
 */
final class ListColumns {

	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'add' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'load-edit.php', static fn() => add_filter( 'the_posts', array( self::class, 'prime' ), 10, 2 ) );
	}

	public static function add(): void {
		foreach ( array_keys( ContentTypes::post_types() ) as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", static fn( array $columns ): array => $columns + array( 'now_open_seo' => __( 'SEO', 'now-open-seo' ) ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( self::class, 'render' ), 10, 2 );
		}
	}

	public static function assets( string $hook ): void {
		$screen = get_current_screen();
		if ( 'edit.php' === $hook && $screen && isset( ContentTypes::post_types()[ $screen->post_type ] ) ) {
			wp_enqueue_style( 'now-open-seo-admin', plugins_url( 'assets/admin.css', NOW_OPEN_SEO_FILE ), array(), NOW_OPEN_SEO_VERSION );
		}
	}

	/**
	 * @param \WP_Post[] $posts Posts the query found.
	 * @return \WP_Post[]
	 */
	public static function prime( array $posts, \WP_Query $query ): array {
		if ( $query->is_main_query() && isset( ContentTypes::post_types()[ $query->get( 'post_type' ) ] ) ) {
			PostAnalysis::prime( $posts );
		}

		return $posts;
	}

	public static function render( string $column, int $post_id ): void {
		// Contributors see the titles of other drafts, but not their text.
		if ( 'now_open_seo' !== $column || ! current_user_can( 'read_post', $post_id ) ) {
			return;
		}
		$post      = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		$overrides = SeoMetaStore::get( 'post', $post_id );
		$seo       = SeoReader::read( PageContext::for_post( $post ), $overrides );
		$score     = PostAnalysis::of( PostContent::html( $post, current_user_can( 'edit_post', $post_id ) ), $seo, $overrides )['score'];

		printf(
			'<div class="now-open-seo-cell"><strong>%s</strong><p>%s</p><span class="now-open-seo-pill is-%s">%s</span>%s</div>',
			esc_html( $seo->title ),
			esc_html( Text::truncate( $seo->description, 100 ) ?: __( 'No description', 'now-open-seo' ) ),
			esc_attr( $score >= 80 ? 'good' : ( $score >= 50 ? 'warn' : 'bad' ) ),
			/* translators: %d: score from 0 to 100. */
			esc_html( sprintf( __( 'Score: %d of 100', 'now-open-seo' ), $score ) ),
			$seo->robots['index'] || ! get_option( 'blog_public' ) ? '' : ' <span class="now-open-seo-pill">' . esc_html__( 'Hidden from search', 'now-open-seo' ) . '</span>'
		);
	}
}
