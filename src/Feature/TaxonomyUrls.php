<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\Language;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Crawl\ShortPath;

defined( 'ABSPATH' ) || exit;

/**
 * Term addresses without their base, such as "/category/". No rewrite rules:
 * links are shortened when they are built and looked up when they are
 * requested. Also removes ?replytocom= from addresses.
 */
final class TaxonomyUrls {

	/**
	 * Taxonomy => setting that removes its base. An earlier entry wins an
	 * address that several of them could use.
	 */
	private const TAXONOMIES = array(
		'category'    => 'strip_category_base',
		'product_cat' => 'strip_product_cat_base',
		'post_tag'    => 'strip_tag_base',
		'product_tag' => 'strip_product_tag_base',
	);

	/**
	 * Taxonomies whose base was ever removed: their short addresses may be known
	 * to visitors and search engines.
	 */
	private const OPTION = 'now_open_seo_short_urls';

	/**
	 * @var array<string,bool>
	 */
	private static array $free_cache = array();

	/**
	 * @var array<string,array<string,object[]>>
	 */
	private static array $content_cache = array();

	/**
	 * @var array<string,array<string,true>>
	 */
	private static array $shared_cache = array();

	/**
	 * @var array<string,array{0:string[],1:string[]}>
	 */
	private static array $rules_cache = array();

	public static function register(): void {
		add_action( 'add_option_' . Settings::OPTION, array( self::class, 'remember_added' ), 10, 2 );
		add_action( 'update_option_' . Settings::OPTION, array( self::class, 'remember' ), 10, 2 );
		add_action( 'switch_blog', array( self::class, 'reset' ) );
		add_action( 'clean_post_cache', array( self::class, 'reset' ) );
		add_action( 'clean_term_cache', array( self::class, 'reset' ) );
		add_filter( 'term_link', array( self::class, 'shorten' ), 10, 3 );
		add_filter( 'request', array( self::class, 'resolve' ) );
		// After redirect rules.
		add_action( 'template_redirect', array( self::class, 'redirect' ), 1 );
	}

	public static function reset(): void {
		self::$free_cache    = array();
		self::$content_cache = array();
		self::$shared_cache  = array();
		self::$rules_cache   = array();
	}

	public static function remember_added( string $option, mixed $value ): void {
		self::remember( array(), $value );
	}

	public static function remember( mixed $old, mixed $value ): void {
		self::reset();
		$old_arr = is_array( $old ) ? $old : array();
		$new_arr = is_array( $value ) ? $value : array();
		$stored  = (array) get_option( self::OPTION, array() );
		$used    = array_keys( array_filter( self::TAXONOMIES, static fn( string $setting ): bool => ! empty( $old_arr[ $setting ] ) || ! empty( $new_arr[ $setting ] ) ) );
		$all     = array_values( array_unique( array_merge( $stored, $used ) ) );
		if ( $all !== $stored ) {
			update_option( self::OPTION, $all );
		}
	}

	public static function shorten( string $link, \WP_Term $term, string $taxonomy ): string {
		if ( ! isset( self::TAXONOMIES[ $taxonomy ] ) ) {
			return $link;
		}
		$active = self::active();
		$rank   = array_search( $taxonomy, $active, true );
		if ( false === $rank ) {
			return $link;
		}
		$prefix         = home_url( self::base( $taxonomy ) );
		$decoded_link   = rawurldecode( $link );
		$decoded_prefix = rawurldecode( $prefix );
		if ( ! str_starts_with( $decoded_link, $decoded_prefix ) ) {
			return $link;
		}
		$rest     = str_starts_with( $link, $prefix )
			? substr( $link, strlen( $prefix ) )
			: substr( $decoded_link, strlen( $decoded_prefix ) );
		$path     = trim( rawurldecode( $rest ), '/' );
		$language = Language::of_term( $term );
		$key      = self::context() . ':' . $taxonomy . ':' . $language . ':' . $path;
		if ( ! isset( self::$free_cache[ $key ] ) ) {
			$holders  = array();
			$stronger = array_slice( $active, 0, $rank );
			if ( $stronger && isset( self::shared_slugs()[ wp_basename( $path ) ] ) ) {
				foreach ( self::terms_at( $path, $stronger, $language ) as $other ) {
					$holders[] = $other->taxonomy;
				}
			}
			$holders[]                = $taxonomy;
			self::$free_cache[ $key ] = self::may_use( $path, $taxonomy, $language, $holders );
		}

		return self::$free_cache[ $key ] ? home_url( '/' . ltrim( $rest, '/' ) ) : $link;
	}

	/**
	 * @param array<string,mixed> $vars Query variables WordPress found for the request.
	 * @return array<string,mixed>
	 */
	public static function resolve( array $vars ): array {
		// A nested term path can look like a single post to WordPress; a post that
		// really has this address still wins in find().
		if ( is_admin() || ( isset( $vars['post_type'] ) && ! isset( $vars['name'] ) ) || array_intersect_key( $vars, array_flip( array( 'rest_route', 'tag', 'author_name', 's', 'taxonomy', 'year' ) ) ) ) {
			return $vars;
		}
		$found = self::find( self::active() );
		if ( null === $found ) {
			return $vars;
		}
		list( $term, $list ) = $found;
		$parsed              = array( 'name', 'pagename', 'page', 'attachment', 'error', 'category_name', 'product_cat', 'post_type', (string) get_post_type_object( $vars['post_type'] ?? '' )?->query_var );
		if ( isset( $list['feed'] ) || ! isset( $_GET['feed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$parsed[] = 'feed';
		}

		return array( get_taxonomy( $term->taxonomy )->query_var => $term->slug )
			+ $list
			+ array_diff_key( $vars, array_flip( $parsed ) );
	}

	public static function redirect(): void {
		// An address a rule declared gone stays gone.
		if ( Redirects::is_gone() ) {
			return;
		}
		if ( isset( $_GET['replytocom'] ) && is_singular() && Settings::enabled( 'strip_replytocom' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			header( 'Cache-Control: max-age=3600' );
			wp_safe_redirect( remove_query_arg( 'replytocom', user_trailingslashit( home_url( Request::path() ) ) . '?' . Request::query() ), 301, 'NOW Open SEO' );
			exit;
		}
		// WordPress answers a feed of nothing with 200.
		if ( is_404() || ( is_feed() && ! have_posts() && null === get_queried_object() ) ) {
			self::redirect_short();
		} else {
			self::redirect_long();
		}
	}

	/**
	 * Send visitors of the long address to the short one, on the same page or feed.
	 */
	private static function redirect_long(): void {
		$term = get_queried_object();
		if ( ! $term instanceof \WP_Term || ! in_array( $term->taxonomy, self::active(), true ) ) {
			return;
		}
		$base   = self::base( $term->taxonomy );
		$prefix = trim( rawurldecode( $base ), '/' ) . '/';
		$path   = trim( rawurldecode( Request::path() ), '/' );
		if ( ! str_starts_with( $path, $prefix ) ) {
			return;
		}
		$link = get_term_link( $term );
		if ( is_wp_error( $link ) || str_starts_with( rawurldecode( $link ), rawurldecode( home_url( $base ) ) ) ) {
			return;
		}
		$rest      = substr( $path, strlen( $prefix ) );
		list( $own ) = self::split( $rest );
		self::send( $link, substr( $rest, strlen( $own ) ) );
	}

	/**
	 * Send visitors of a short address back to the long one after its switch was
	 * turned off.
	 */
	private static function redirect_short(): void {
		$stored = (array) get_option( self::OPTION, array() );
		$off    = array_values(
			array_filter(
				array_keys( self::TAXONOMIES ),
				static fn( string $taxonomy ): bool => in_array( $taxonomy, $stored, true ) && ! Settings::enabled( self::TAXONOMIES[ $taxonomy ] ) && self::can_shorten( $taxonomy )
			)
		);
		$found  = self::find( $off );
		if ( null === $found ) {
			return;
		}
		$link = get_term_link( $found[0] );
		if ( ! is_wp_error( $link ) ) {
			self::send( $link, $found[2] );
		}
	}

	private static function send( string $link, string $suffix ): void {
		$url   = '' === $suffix ? $link : user_trailingslashit( untrailingslashit( $link ) . $suffix );
		$query = Request::query();
		// Browsers keep a 301 for good and would loop once the switch is changed back.
		header( 'Cache-Control: max-age=3600' );
		wp_safe_redirect( $url . ( '' === $query ? '' : '?' . $query ), 301, 'NOW Open SEO' );
		exit;
	}

	/**
	 * The term whose short address is requested.
	 *
	 * @param string[] $taxonomies Taxonomies to look in, the strongest first.
	 * @return ?array{0:\WP_Term,1:array<string,string>,2:string} Term, paging or feed variables, and that part of the path.
	 */
	private static function find( array $taxonomies ): ?array {
		$full = trim( rawurldecode( Request::path() ), '/' );
		if ( '' === $full || ! $taxonomies ) {
			return null;
		}
		list( $path, $list ) = self::split( $full );
		// A child term whose own slug is "feed" or "atom" wins over a parent's feed suffix.
		if ( $path !== $full && isset( $list['feed'] ) ) {
			$exact = self::terms_at( $full, $taxonomies, Language::current() );
			if ( $exact && self::may_use( $full, $exact[0]->taxonomy, Language::of_term( $exact[0] ), array_column( $exact, 'taxonomy' ) ) ) {
				return array( $exact[0], array(), '' );
			}
		}
		if ( '' === $path ) {
			return null;
		}
		$terms = self::terms_at( $path, $taxonomies, Language::current() );
		if ( ! $terms || ! self::may_use( $path, $terms[0]->taxonomy, Language::of_term( $terms[0] ), array_column( $terms, 'taxonomy' ) ) ) {
			return null;
		}

		return array( $terms[0], $list, substr( $full, strlen( $path ) ) );
	}

	/**
	 * Split paging or a feed off a path.
	 *
	 * @return array{0:string,1:array<string,string>} The path without it, and its query variables.
	 */
	private static function split( string $path ): array {
		global $wp_rewrite;
		if ( preg_match( '#^(.+)/' . preg_quote( $wp_rewrite->pagination_base, '#' ) . '/(\d+)$#', $path, $found ) ) {
			return array( $found[1], array( 'paged' => $found[2] ) );
		}
		if ( preg_match( '#^(.+)/feed(?:/(rdf|rss|rss2|atom))?$#', $path, $found ) ) {
			return array( $found[1], array( 'feed' => $found[2] ?? 'feed' ) );
		}
		if ( preg_match( '#^(.+)/(rdf|rss|rss2|atom)$#', $path, $found ) ) {
			return array( $found[1], array( 'feed' => $found[2] ) );
		}

		return array( $path, array() );
	}

	/**
	 * A page, post or archive with the same address keeps it; that term then
	 * keeps its long address.
	 *
	 * @param string[] $holders Taxonomies with a term at this path, the strongest first.
	 */
	private static function may_use( string $path, string $taxonomy, string $language, array $holders ): bool {
		list( $reserved, $archives ) = self::rules();

		return ShortPath::is_free( $path, $reserved, $archives, self::has_content( $path, $language ), $taxonomy, $holders );
	}

	/**
	 * @param string[] $taxonomies The strongest first.
	 * @return \WP_Term[] Terms at exactly this path, in the order of the taxonomies.
	 */
	private static function terms_at( string $path, array $taxonomies, string $language ): array {
		global $wpdb;
		$in    = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Language plugins would hide the other languages from get_terms().
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT tt.term_id, tt.taxonomy FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE t.slug = %s AND tt.taxonomy IN ( {$in} )", sanitize_title( wp_basename( $path ) ), ...$taxonomies ) );
		$found = array();
		$target = strtolower( $path );
		foreach ( $taxonomies as $taxonomy ) {
			foreach ( $rows as $row ) {
				if ( $row->taxonomy !== $taxonomy ) {
					continue;
				}
				$term = get_term( (int) $row->term_id, $taxonomy );
				if ( $term instanceof \WP_Term && strtolower( self::term_path( $term ) ) === $target && self::same_language( Language::of_term( $term ), $language ) ) {
					$found[] = $term;
				}
			}
		}

		return $found;
	}

	/**
	 * The part of a term's address after the base.
	 */
	private static function term_path( \WP_Term $term ): string {
		$slugs = array( $term->slug );
		if ( ! empty( get_taxonomy( $term->taxonomy )->rewrite['hierarchical'] ) ) {
			foreach ( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) as $ancestor ) {
				array_unshift( $slugs, get_term( $ancestor, $term->taxonomy )->slug );
			}
		}

		return rawurldecode( implode( '/', $slugs ) );
	}

	private static function has_content( string $path, string $language ): bool {
		$candidates = self::content()[ strtolower( wp_basename( $path ) ) ] ?? array();
		if ( ! $candidates ) {
			return false;
		}
		_prime_post_caches( array_map( static fn( object $p ): int => (int) $p->ID, $candidates ), false, false );
		$target = strtolower( $path );
		foreach ( $candidates as $post ) {
			if ( 'page' === $post->post_type ) {
				// A static front page has no address of its own, but keeps its slug.
				$own = get_page_uri( (int) $post->ID );
			} else {
				// Visitors get a "?p=" address for private and scheduled posts.
				$post_obj = get_post( (int) $post->ID );
				if ( ! $post_obj instanceof \WP_Post ) {
					continue;
				}
				$public              = clone $post_obj;
				$public->post_status = 'publish';
				$own                 = Request::relative( (string) get_permalink( $public ) );
			}
			if ( strtolower( trim( rawurldecode( $own ), '/' ) ) === $target && self::same_language( Language::of_post( (int) $post->ID, $post->post_type ), $language ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Published, private and scheduled content that shares its slug with a term.
	 *
	 * @return array<string,object[]> Keyed by decoded slug.
	 */
	private static function content(): array {
		$context = self::context();
		if ( ! isset( self::$content_cache[ $context ] ) ) {
			global $wpdb;
			$taxonomies = array_keys( self::TAXONOMIES );
			$types      = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
			$in_tax     = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
			$in_type    = implode( ',', array_fill( 0, count( $types ), '%s' ) );

			self::$content_cache[ $context ] = array();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- No API compares both tables.
			foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT p.ID, p.post_type, p.post_name FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t ON t.term_id = tt.term_id JOIN {$wpdb->posts} p ON p.post_name = t.slug WHERE tt.taxonomy IN ( {$in_tax} ) AND p.post_type IN ( {$in_type} ) AND p.post_status IN ( 'publish', 'private', 'future' )", ...$taxonomies, ...$types ) ) as $row ) {
				self::$content_cache[ $context ][ strtolower( rawurldecode( $row->post_name ) ) ][] = $row;
			}
		}

		return self::$content_cache[ $context ];
	}

	/**
	 * Slugs that more than one of the taxonomies uses, so that link lists need
	 * no query per term.
	 *
	 * @return array<string,true> Keyed by decoded slug.
	 */
	private static function shared_slugs(): array {
		$context = self::context();
		if ( ! isset( self::$shared_cache[ $context ] ) ) {
			global $wpdb;
			$taxonomies = array_keys( self::TAXONOMIES );
			$in         = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- No API compares taxonomies.
			$slugs = $wpdb->get_col( $wpdb->prepare( "SELECT t.slug FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy IN ( {$in} ) GROUP BY t.slug HAVING COUNT( DISTINCT tt.taxonomy ) > 1", ...$taxonomies ) );

			self::$shared_cache[ $context ] = array_fill_keys( array_map( 'rawurldecode', $slugs ), true );
		}

		return self::$shared_cache[ $context ];
	}

	/**
	 * Addresses that are never a term's.
	 *
	 * @return array{0:string[],1:string[]} Reserved prefixes and post type archive paths.
	 */
	private static function rules(): array {
		$context = self::context();
		if ( ! isset( self::$rules_cache[ $context ] ) ) {
			global $wp_rewrite;
			$reserved = array( $wp_rewrite->author_base, $wp_rewrite->search_base, $wp_rewrite->feed_base, $wp_rewrite->comments_base, $wp_rewrite->pagination_base, 'page', rest_get_url_prefix(), '.well-known', 'wp-admin', 'wp-login.php', 'wp-content', 'wp-includes', 'wp-cron.php', 'xmlrpc.php', 'robots.txt', 'wp-sitemap.xml', 'llms.txt', 'news-sitemap.xml', 'feeds' );
			// Everything below the base of a post type or taxonomy is theirs.
			foreach ( array_merge( get_post_types( array( 'public' => true ) ), get_taxonomies( array( 'public' => true ) ) ) as $owner ) {
				$reserved[] = (string) strstr( (string) $wp_rewrite->get_extra_permastruct( $owner ), '%', true );
			}
			// The shop page need not be under the product base.
			if ( post_type_exists( 'product' ) ) {
				$reserved[] = Request::relative( (string) get_post_type_archive_link( 'product' ) );
			}
			$trim     = static fn( string $path ): string => trim( rawurldecode( $path ), '/' );
			$archives = array_map(
				static fn( string $type ): string => $trim( Request::relative( (string) get_post_type_archive_link( $type ) ) ),
				array_values( get_post_types( array( 'has_archive' => true ) ) )
			);

			self::$rules_cache[ $context ] = array( array_values( array_filter( array_map( $trim, $reserved ) ) ), $archives );
		}

		return self::$rules_cache[ $context ];
	}

	/**
	 * @return string[] Taxonomies whose base is removed, the strongest first.
	 */
	private static function active(): array {
		return array_values(
			array_filter(
				array_keys( self::TAXONOMIES ),
				static fn( string $taxonomy ): bool => Settings::enabled( self::TAXONOMIES[ $taxonomy ] ) && self::can_shorten( $taxonomy )
			)
		);
	}

	private static function can_shorten( string $taxonomy ): bool {
		$structure = (string) get_option( 'permalink_structure' );

		// Plain and "/index.php/" addresses cannot be shortened.
		return '' !== $structure && ! str_starts_with( $structure, '/index.php' ) && '' !== self::base( $taxonomy );
	}

	/**
	 * The part in front of a term's own path, such as "/category/". Empty when
	 * the taxonomy does not exist.
	 */
	private static function base( string $taxonomy ): string {
		global $wp_rewrite;

		return (string) strstr( (string) $wp_rewrite->get_extra_permastruct( $taxonomy ), "%{$taxonomy}%", true );
	}

	private static function same_language( string $first, string $second ): bool {
		return '' === $first || '' === $second || $first === $second;
	}

	private static function context(): string {
		return get_current_blog_id() . ':' . Language::current();
	}
}
