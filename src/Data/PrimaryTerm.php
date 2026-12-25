<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

defined( 'ABSPATH' ) || exit;

/**
 * The hierarchical term that represents a post in breadcrumbs, titles and
 * category permalinks: the editor's choice, otherwise the first assigned term.
 */
final class PrimaryTerm {

	/**
	 * Checked before other hierarchical taxonomies such as product brands.
	 */
	private const CATEGORIES = array( 'category', 'product_cat' );

	public static function of( \WP_Post $post ): ?\WP_Term {
		$terms  = self::candidates( $post );
		$chosen = (int) SeoMetaStore::get( 'post', $post->ID )->text( 'primary_term' );
		foreach ( $terms as $term ) {
			if ( $term->term_id === $chosen ) {
				return $term;
			}
		}

		return $terms[0] ?? null;
	}

	/**
	 * Terms the editor can choose from.
	 *
	 * @return \WP_Term[]
	 */
	public static function candidates( \WP_Post $post ): array {
		$taxonomies = ContentTypes::taxonomies();
		/**
		 * Filters prioritized primary taxonomies checked before other hierarchical taxonomies.
		 *
		 * @param string[] $preferred Taxonomy names in priority order.
		 * @param \WP_Post $post      Post being inspected.
		 */
		$preferred  = (array) apply_filters( 'now_open_seo_primary_taxonomies', self::CATEGORIES, $post );
		$categories = array_intersect_key( $taxonomies, array_flip( $preferred ) );
		foreach ( $categories + $taxonomies as $taxonomy ) {
			if ( $taxonomy->hierarchical && in_array( $post->post_type, $taxonomy->object_type, true ) ) {
				$terms = get_the_terms( $post, $taxonomy->name );
				if ( is_array( $terms ) && array() !== $terms ) {
					return array_values( $terms );
				}
			}
		}

		return array();
	}
}
