<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\PostContent;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Text;
use NowOpenSeo\Domain\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Adjusts the sitemap WordPress already generates: only pages that search
 * engines may index are listed, with the images and videos they show.
 */
final class Sitemaps {

	// Query variable that marks the post queries whose images are primed.
	private const MEDIA_QUERY = 'now_open_seo_media';

	public static function register(): void {
		add_filter( 'wp_sitemaps_enabled', static fn( bool $enabled ): bool => $enabled && Settings::enabled( 'sitemap_enabled' ) );
		add_filter( 'wp_sitemaps_post_types', static fn( array $types ): array => self::indexable( array_intersect_key( $types, ContentTypes::post_types() ), 'pt_' ) );
		add_filter( 'wp_sitemaps_taxonomies', static fn( array $types ): array => self::indexable( array_intersect_key( $types, ContentTypes::taxonomies() ), 'tax_' ) );
		add_filter( 'wp_sitemaps_add_provider', array( self::class, 'provider' ), 10, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( self::class, 'post_query' ) );
		add_filter( 'wp_sitemaps_taxonomies_query_args', array( self::class, 'term_query' ) );
		add_filter( 'wp_sitemaps_posts_entry', array( self::class, 'post_entry' ), 10, 3 );
		if ( Settings::enabled( 'sitemap_media' ) ) {
			add_action(
				'wp_sitemaps_init',
				static function ( \WP_Sitemaps $sitemaps ): void {
					$sitemaps->renderer = new SitemapRenderer();
				}
			);
		}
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
		$args['meta_query']   = self::and_meta_query( $args['meta_query'] ?? array(), SeoMetaStore::indexable_meta_query() ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Reads the same rule the robots tag uses.

		// Core also filters the arguments of its count query and only then asks for IDs. That
		// query never reaches `the_posts`, so the callback acts on marked queries only.
		if ( Settings::enabled( 'sitemap_media' ) && 'ids' !== ( $args['fields'] ?? '' ) ) {
			$args['update_post_meta_cache'] = true;
			$args[ self::MEDIA_QUERY ]      = true;
			if ( ! has_filter( 'the_posts', array( self::class, 'prime_images' ) ) ) {
				add_filter( 'the_posts', array( self::class, 'prime_images' ), 10, 2 );
			}
		}

		return $args;
	}

	/**
	 * @param array<string,mixed> $args WP_Term_Query arguments.
	 * @return array<string,mixed>
	 */
	public static function term_query( array $args ): array {
		$args['meta_query'] = self::and_meta_query( $args['meta_query'] ?? array(), SeoMetaStore::indexable_meta_query() ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query

		return $args;
	}

	/**
	 * Load all attachments of a sitemap page at once.
	 *
	 * @param \WP_Post[] $posts Posts the query found.
	 * @return \WP_Post[]
	 */
	public static function prime_images( array $posts, \WP_Query $query ): array {
		if ( $query->get( self::MEDIA_QUERY ) ) {
			remove_filter( 'the_posts', array( self::class, 'prime_images' ), 10 );
			// Core primes post meta only after this filter.
			update_meta_cache( 'post', wp_list_pluck( $posts, 'ID' ) );
			$ids = array_values( array_unique( array_filter( array_merge( array(), ...array_map( array( self::class, 'image_ids' ), $posts ) ) ) ) );
			if ( $ids ) {
				_prime_post_caches( $ids, false, true );
			}
		}

		return $posts;
	}

	/**
	 * @param array<string,mixed> $entry Sitemap entry.
	 * @return array<string,mixed>
	 */
	public static function post_entry( array $entry, \WP_Post $post, string $post_type ): array {
		$lastmod = self::lastmod( $post );
		if ( '' !== $lastmod ) {
			$entry['lastmod'] = $lastmod;
		}
		if ( ! Settings::enabled( 'sitemap_media' ) ) {
			return $entry;
		}
		$origin = home_url( '/' );
		if ( SeoMetaStore::get( 'post', $post->ID )->allows( 'robots_imageindex' ) ) {
			$images = array();
			foreach ( self::image_ids( $post ) as $id ) {
				$images[] = Url::public_image( wp_get_attachment_image_url( $id, 'full' ), $origin );
			}
			$images = array_unique( array_filter( array_merge( $images, PostContent::images( $post, $origin ) ) ) );
			if ( $images ) {
				$entry['images'] = array_slice( $images, 0, 1000 );
			}
		}

		$videos = self::videos( $post, $origin );
		if ( $videos ) {
			$entry['videos'] = $videos;
		}

		return $entry;
	}

	/**
	 * ISO 8601 UTC modification time, floored at the publish time so edits
	 * imported with an older modified date never mislead crawlers.
	 */
	private static function lastmod( \WP_Post $post ): string {
		$modified_ts  = (int) get_post_modified_time( 'U', true, $post );
		$published_ts = (int) get_post_time( 'U', true, $post );
		$timestamp    = max( $modified_ts, $published_ts );

		return $timestamp > 0 ? gmdate( 'c', $timestamp ) : '';
	}

	/**
	 * @return int[]
	 */
	private static function image_ids( \WP_Post $post ): array {
		/**
		 * Filters the attachments listed as a post's images in the sitemap.
		 *
		 * @param int[]    $ids  Attachment IDs, starting with the featured image.
		 * @param \WP_Post $post Post being listed.
		 */
		return apply_filters( 'now_open_seo_sitemap_image_ids', array_filter( array( (int) get_post_meta( $post->ID, '_thumbnail_id', true ) ) ), $post );
	}

	/**
	 * @return array<int,array{thumbnail:string,title:string,description:string,content:?string,player:?string}>
	 */
	private static function videos( \WP_Post $post, string $origin ): array {
		$found = PostContent::videos( $post, $origin );
		if ( ! $found ) {
			return array();
		}
		$title = Text::plain( get_the_title( $post ) );
		if ( '' === $title ) {
			return array();
		}
		$description = Text::truncate( SeoReader::read( PageContext::for_post( $post ) )->description ?: $title, 2048 );
		$title       = Text::truncate( $title, 100 );
		$featured    = (int) get_post_meta( $post->ID, '_thumbnail_id', true );
		$fallback    = $featured ? Url::public_image( wp_get_attachment_image_url( $featured, 'full' ), $origin ) : null;

		$videos = array();
		foreach ( $found as $video ) {
			$thumbnail = $video['thumbnail'] ?? $fallback;
			if ( null !== $thumbnail ) {
				$videos[] = array(
					'thumbnail'   => $thumbnail,
					'title'       => $title,
					'description' => $description,
					'content'     => $video['content'],
					'player'      => $video['player'],
				);
			}
		}

		return $videos;
	}

	/**
	 * Combine our indexable meta clause with any existing meta_query using AND,
	 * even if another plugin set relation => 'OR'.
	 *
	 * @param mixed               $existing Existing meta_query argument.
	 * @param array<string,mixed> $clause   Required AND clause.
	 * @return array<int|string,mixed>
	 */
	private static function and_meta_query( mixed $existing, array $clause ): array {
		if ( ! is_array( $existing ) || array() === $existing ) {
			return $clause;
		}

		return array(
			'relation' => 'AND',
			$existing,
			$clause,
		);
	}

	/**
	 * @param array<string,object> $types Post types or taxonomies keyed by name.
	 * @return array<string,object>
	 */
	private static function indexable( array $types, string $prefix ): array {
		return array_filter( $types, static fn( string $name ): bool => Settings::enabled( $prefix . $name . '_index' ), ARRAY_FILTER_USE_KEY );
	}
}
