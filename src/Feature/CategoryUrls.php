<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Category addresses without the "/category/" part. No rewrite rules: links are
 * shortened when they are built and looked up when they are requested.
 */
final class CategoryUrls {

	public static function register(): void {
		$structure = (string) get_option( 'permalink_structure' );
		// Plain and "/index.php/" addresses cannot be shortened.
		if ( Settings::enabled( 'strip_category_base' ) && '' !== $structure && ! str_starts_with( $structure, '/index.php' ) ) {
			add_filter( 'term_link', array( self::class, 'shorten' ), 10, 3 );
			add_filter( 'request', array( self::class, 'resolve' ) );
			// After redirect rules.
			add_action( 'template_redirect', array( self::class, 'redirect' ), 1 );
		}
	}

	public static function shorten( string $link, \WP_Term $term, string $taxonomy ): string {
		if ( 'category' !== $taxonomy ) {
			return $link;
		}
		$base = home_url( self::base() );
		$path = str_starts_with( $link, $base ) ? substr( $link, strlen( $base ) ) : '';

		return '' !== $path && self::is_free( $path ) ? home_url( '/' . $path ) : $link;
	}

	/**
	 * Send visitors of the long address to the short one, on the same page or feed.
	 */
	public static function redirect(): void {
		$path = Request::path();
		if ( ! is_category() || ! str_starts_with( $path, self::base() ) ) {
			return;
		}
		$link = get_term_link( get_queried_object() );
		if ( is_wp_error( $link ) || str_starts_with( $link, home_url( self::base() ) ) ) {
			return;
		}
		global $wp_rewrite;
		$rest = preg_match( '#/(?:' . preg_quote( $wp_rewrite->pagination_base, '#' ) . '/\d+|feed(?:/[a-z0-9]+)?)/?$#', $path, $found ) ? $found[0] : '';
		$url  = '' === $rest ? $link : user_trailingslashit( untrailingslashit( $link ) . untrailingslashit( $rest ) );
		wp_safe_redirect( $url . ( '' === Request::query() ? '' : '?' . Request::query() ), 301, 'NOW Open SEO' );
		exit;
	}

	/**
	 * @param array<string,mixed> $vars Query variables WordPress found for the request.
	 * @return array<string,mixed>
	 */
	public static function resolve( array $vars ): array {
		global $wp_rewrite;
		$path = trim( Request::path(), '/' );
		if ( '' === $path || is_admin() || isset( $vars['post_type'] ) || isset( $vars['rest_route'] ) ) {
			return $vars;
		}
		$list = array();
		if ( preg_match( '#^(.+)/' . preg_quote( $wp_rewrite->pagination_base, '#' ) . '/(\d+)$#', $path, $found ) ) {
			$path = $found[1];
			$list = array( 'paged' => $found[2] );
		} elseif ( preg_match( '#^(.+)/feed(?:/(rdf|rss|rss2|atom))?$#', $path, $found ) ) {
			$path = $found[1];
			$list = array( 'feed' => $found[2] ?? 'feed' );
		}
		$category = get_category_by_path( $path );
		if ( ! $category instanceof \WP_Term || ! self::is_free( $path ) ) {
			return $vars;
		}

		return array( 'category_name' => $category->slug ) + $list + array_diff_key( $vars, array_flip( array( 'name', 'pagename', 'page', 'attachment', 'error', 'feed' ) ) );
	}

	/**
	 * A page, post or archive with the same address keeps it; that category then
	 * keeps its long address.
	 */
	private static function is_free( string $path ): bool {
		static $free = array();
		$path = trim( rawurldecode( $path ), '/' );
		if ( isset( $free[ $path ] ) ) {
			return $free[ $path ];
		}
		$structure = (string) get_option( 'permalink_structure' );
		$slug      = wp_basename( $path );
		$used      = self::used_slugs();
		$archives  = array_map(
			static fn( string $type ): string => trim( rawurldecode( Request::relative( (string) get_post_type_archive_link( $type ) ) ), '/' ),
			get_post_types( array( 'has_archive' => true ) )
		);
		// Posts share the address space of categories only in these structures.
		$posts = ( $slug === $path && str_starts_with( $structure, '/%postname%' ) ) || str_contains( $structure, '%category%' );

		$free[ $path ] = ! in_array( $path, $archives, true )
			// Date archives.
			&& ! preg_match( '#^\d{4}(/\d{1,2}){0,2}$#', $path )
			&& ! ( $posts && isset( $used['post'][ $slug ] ) )
			&& ! ( isset( $used['page'][ $slug ] ) && get_page_by_path( $path, OBJECT, array( 'page' ) ) );

		return $free[ $path ];
	}

	/**
	 * Category slugs that a post or page also uses, read once because lists build many links.
	 *
	 * @return array<string,array<string,true>> Keyed by post type and decoded slug.
	 */
	private static function used_slugs(): array {
		static $used = null;
		if ( null === $used ) {
			global $wpdb;
			$used = array();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- No API compares both tables.
			foreach ( $wpdb->get_results( "SELECT DISTINCT p.post_type, p.post_name FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t ON t.term_id = tt.term_id JOIN {$wpdb->posts} p ON p.post_name = t.slug WHERE tt.taxonomy = 'category' AND p.post_type IN ( 'post', 'page' )" ) as $row ) {
				$used[ $row->post_type ][ rawurldecode( $row->post_name ) ] = true;
			}
		}

		return $used;
	}

	/**
	 * The part in front of a category's own path, such as "/category/".
	 */
	private static function base(): string {
		global $wp_rewrite;

		return (string) strstr( (string) $wp_rewrite->get_extra_permastruct( 'category' ), '%category%', true );
	}
}
