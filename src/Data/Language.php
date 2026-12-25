<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Language of the request and of content, as WPML or Polylang sees it.
 * Without either plugin everything has the same, empty language.
 */
final class Language {

	public static function current(): string {
		if ( function_exists( 'pll_current_language' ) ) {
			return (string) pll_current_language();
		}

		return (string) apply_filters( 'wpml_current_language', '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public API.
	}

	public static function of_post( int $id, string $post_type ): string {
		if ( function_exists( 'pll_get_post_language' ) ) {
			return (string) pll_get_post_language( $id );
		}

		return self::wpml( $id, $post_type );
	}

	public static function of_term( \WP_Term $term ): string {
		if ( function_exists( 'pll_get_term_language' ) ) {
			return (string) pll_get_term_language( $term->term_id );
		}

		return self::wpml( $term->term_taxonomy_id, $term->taxonomy );
	}

	private static function wpml( int $id, string $type ): string {
		return (string) apply_filters(
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public API.
			'wpml_element_language_code',
			'',
			array(
				'element_id'   => $id,
				'element_type' => $type,
			)
		);
	}
}
