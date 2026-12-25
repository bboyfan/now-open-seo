<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\ContentTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Turns post and term changes into one event with the public URL before and
 * after, so redirects and IndexNow share the same facts.
 */
final class UrlWatcher {

	/**
	 * @var array<int,?string> Public URLs of posts before they are updated, by post ID.
	 */
	private static array $post_urls = array();

	/**
	 * @var array<int,?string> Public URLs of terms being edited or deleted, by term ID.
	 */
	private static array $term_urls = array();

	public static function register(): void {
		add_action( 'pre_post_update', array( self::class, 'remember_post' ), 10, 1 );
		add_action( 'wp_after_insert_post', array( self::class, 'post_saved' ), 10, 4 );
		add_action( 'before_delete_post', array( self::class, 'post_deleted' ), 10, 2 );
		add_action( 'edit_terms', array( self::class, 'remember_term' ), 10, 2 );
		add_action( 'pre_delete_term', array( self::class, 'remember_term' ), 10, 2 );
		add_action( 'created_term', array( self::class, 'term_saved' ), 20, 3 );
		add_action( 'edited_term', array( self::class, 'term_saved' ), 20, 3 );
		add_action( 'delete_term', array( self::class, 'term_deleted' ), 20, 4 );
	}

	public static function remember_post( int $post_id ): void {
		$post = get_post( $post_id );
		if ( $post instanceof \WP_Post && isset( ContentTypes::post_types()[ $post->post_type ] ) ) {
			// Capture before terms/meta/slug change so /%category%/%postname%/ moves are detected.
			self::$post_urls[ $post_id ] = self::post_url( $post );
		}
	}

	public static function post_saved( int $post_id, \WP_Post $post, bool $update, ?\WP_Post $before ): void {
		if ( ! isset( ContentTypes::post_types()[ $post->post_type ] ) ) {
			return;
		}
		$previous = array_key_exists( $post_id, self::$post_urls )
			? self::$post_urls[ $post_id ]
			: ( $before ? self::post_url( $before ) : null );
		unset( self::$post_urls[ $post_id ] );

		self::announce( $previous, self::post_url( $post ), $post );
	}

	public static function post_deleted( int $post_id, \WP_Post $post ): void {
		if ( isset( ContentTypes::post_types()[ $post->post_type ] ) ) {
			self::announce( self::post_url( $post ), null, $post );
		}
	}

	public static function remember_term( int $term_id, string $taxonomy ): void {
		self::$term_urls[ $term_id ] = self::term_url( $term_id, $taxonomy );
	}

	public static function term_saved( int $term_id, int $tt_id, string $taxonomy ): void {
		$before = self::$term_urls[ $term_id ] ?? null;
		unset( self::$term_urls[ $term_id ] );
		$term = get_term( $term_id, $taxonomy );
		if ( $term instanceof \WP_Term ) {
			self::announce( $before, self::term_url( $term_id, $taxonomy ), $term );
		}
	}

	public static function term_deleted( int $term_id, int $tt_id, string $taxonomy, mixed $deleted_term ): void {
		$before = self::$term_urls[ $term_id ] ?? null;
		unset( self::$term_urls[ $term_id ] );
		if ( $deleted_term instanceof \WP_Term ) {
			self::announce( $before, null, $deleted_term );
		}
	}

	private static function announce( ?string $before, ?string $after, object $changed ): void {
		if ( null !== $before || null !== $after ) {
			/**
			 * Fires after public content was saved.
			 *
			 * @param ?string           $before  Public URL before the change, null when it was not public.
			 * @param ?string           $after   Public URL after the change, null when it is not public.
			 * @param \WP_Post|\WP_Term $changed Saved object.
			 */
			do_action( 'now_open_seo_url_saved', $before, $after, $changed );
		}
	}

	private static function post_url( \WP_Post $post ): ?string {
		return is_post_publicly_viewable( $post ) && '' === $post->post_password ? ( get_permalink( $post ) ?: null ) : null;
	}

	private static function term_url( int $term_id, string $taxonomy ): ?string {
		$url = isset( ContentTypes::taxonomies()[ $taxonomy ] ) ? get_term_link( $term_id, $taxonomy ) : null;

		return is_string( $url ) ? $url : null;
	}
}
