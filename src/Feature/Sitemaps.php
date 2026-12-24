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
 * Adjusts the sitemap WordPress already generates: only pages that search
 * engines may index are listed.
 */
final class Sitemaps {

	public static function register(): void {
		add_filter( 'wp_sitemaps_enabled', static fn( bool $enabled ): bool => $enabled && Settings::enabled( 'sitemap_enabled' ) );
		add_filter( 'wp_sitemaps_post_types', static fn( array $types ): array => self::indexable( array_intersect_key( $types, ContentTypes::post_types() ), 'pt_' ) );
		add_filter( 'wp_sitemaps_taxonomies', static fn( array $types ): array => self::indexable( array_intersect_key( $types, ContentTypes::taxonomies() ), 'tax_' ) );
		add_filter( 'wp_sitemaps_add_provider', array( self::class, 'provider' ), 10, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( self::class, 'post_query' ) );
		add_filter( 'wp_sitemaps_taxonomies_query_args', array( self::class, 'term_query' ) );
	}

	public static function provider( mixed $provider, string $name ): mixed {
		return 'users' === $name && ! ( Settings::enabled( 'sitemap_authors' ) && Settings::enabled( 'author_index' ) ) ? false : $provider;
	}

	/**
	 * @param array<string,mixed> $args WP_Query arguments.
	 * @return array<string,mixed>
	 */
	public static function post_query( array $args ): array {
		$args['has_password'] = false;
		$args['meta_query'][] = SeoMetaStore::indexable_meta_query(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Reads the same rule the robots tag uses.

		return $args;
	}

	/**
	 * @param array<string,mixed> $args WP_Term_Query arguments.
	 * @return array<string,mixed>
	 */
	public static function term_query( array $args ): array {
		$args['meta_query'][] = SeoMetaStore::indexable_meta_query(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query

		return $args;
	}

	/**
	 * @param array<string,object> $types Post types or taxonomies keyed by name.
	 * @return array<string,object>
	 */
	private static function indexable( array $types, string $prefix ): array {
		return array_filter( $types, static fn( string $name ): bool => Settings::enabled( $prefix . $name . '_index' ), ARRAY_FILTER_USE_KEY );
	}
}
