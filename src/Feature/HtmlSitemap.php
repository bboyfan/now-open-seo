<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The [now_open_seo_sitemap] shortcode: links for visitors to the same content
 * search engines are offered.
 */
final class HtmlSitemap {

	private const PER_TYPE = 500;

	public static function register(): void {
		add_shortcode( 'now_open_seo_sitemap', array( self::class, 'render' ) );
		PublicListCache::register();
	}

	/**
	 * @param array<string,string>|string $atts Shortcode attributes; `types` is a comma-separated list of post types.
	 */
	public static function render( array|string $atts = array() ): string {
		$atts    = shortcode_atts( array( 'types' => '' ), $atts, 'now_open_seo_sitemap' );
		$managed = ContentTypes::post_types();
		$types   = array();
		foreach ( wp_parse_list( $atts['types'] ) ?: array_keys( $managed ) as $name ) {
			if ( isset( $managed[ $name ] ) && Settings::enabled( 'pt_' . $name . '_index' ) ) {
				$types[ $name ] = $managed[ $name ];
			}
		}
		// The page showing the list is left out of it.
		$current = (int) get_the_ID();

		return PublicListCache::get( 'sitemap|' . implode( ',', array_keys( $types ) ) . '|' . $current, static fn(): string => self::build( $types, $current ) );
	}

	/**
	 * @param array<string,\WP_Post_Type> $types Post types in the order to show them.
	 */
	private static function build( array $types, int $current ): string {
		$html = '';
		foreach ( $types as $name => $type ) {
			$nested = is_post_type_hierarchical( $name );
			$args   = (array) apply_filters(
				'now_open_seo_html_sitemap_query_args',
				array(
					'post_type'        => $name,
					'numberposts'      => self::PER_TYPE,
					'orderby'          => $nested ? 'menu_order title' : 'date',
					'order'            => $nested ? 'ASC' : 'DESC',
					'has_password'     => false,
					'suppress_filters' => false,
					'post__not_in'     => array_filter( array( $current ) ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- One ID, the page being shown.
					'meta_query'       => SeoMetaStore::indexable_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				),
				$name
			);
			$posts = get_posts( $args );
			if ( ! $posts ) {
				continue;
			}
			// A child whose parent is not listed moves to the top level.
			$listed   = $nested ? array_flip( wp_list_pluck( $posts, 'ID' ) ) : array();
			$children = array();
			foreach ( $posts as $post ) {
				$children[ isset( $listed[ $post->post_parent ] ) ? $post->post_parent : 0 ][] = $post;
			}
			$html .= '<h2>' . esc_html( $type->labels->name ) . '</h2>' . self::items( $children, 0 );
		}

		return '' === $html ? '' : '<div class="now-open-seo-sitemap">' . $html . '</div>';
	}

	/**
	 * @param array<int,\WP_Post[]> $children Listed posts by the ID of their listed parent, 0 at the top.
	 */
	private static function items( array $children, int $parent_id ): string {
		$html = '';
		foreach ( $children[ $parent_id ] ?? array() as $post ) {
			$url   = (string) get_permalink( $post );
			$title = trim( html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			$html .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( '' === $title ? $url : $title ) . '</a>' . self::items( $children, $post->ID ) . '</li>';
		}

		return '' === $html ? '' : '<ul>' . $html . '</ul>';
	}
}
