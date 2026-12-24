<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

defined( 'ABSPATH' ) || exit;

/**
 * The public post types and taxonomies this plugin manages.
 */
final class ContentTypes {

	/**
	 * @return array<string,\WP_Post_Type>
	 */
	public static function post_types(): array {
		$types = array_filter( get_post_types( array( 'public' => true ), 'objects' ), 'is_post_type_viewable' );
		unset( $types['attachment'] );

		/**
		 * Filters the post types that get SEO fields, settings and sitemaps.
		 *
		 * @param array<string,\WP_Post_Type> $types Post type objects keyed by name.
		 */
		return (array) apply_filters( 'now_open_seo_post_types', $types );
	}

	/**
	 * @return array<string,\WP_Taxonomy>
	 */
	public static function taxonomies(): array {
		$taxonomies = array_filter( get_taxonomies( array( 'public' => true ), 'objects' ), 'is_taxonomy_viewable' );
		unset( $taxonomies['post_format'] );

		/**
		 * Filters the taxonomies that get SEO fields, settings and sitemaps.
		 *
		 * @param array<string,\WP_Taxonomy> $taxonomies Taxonomy objects keyed by name.
		 */
		return (array) apply_filters( 'now_open_seo_taxonomies', $taxonomies );
	}
}
