<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Which page is being described: the current request, or one post or term.
 */
final class PageContext {

	/**
	 * @var array<int,self>
	 */
	private static array $cache = array();

	/**
	 * @param string $kind home, post, term, author, date, archive, search, notfound or other.
	 * @param bool   $front   Is this the site's front page?
	 * @param bool   $listing Does this post represent a list of posts (blog or shop page)?
	 */
	public function __construct(
		public readonly string $kind,
		public readonly ?\WP_Post $post = null,
		public readonly ?\WP_Term $term = null,
		public readonly ?\WP_User $user = null,
		public readonly string $post_type = '',
		public readonly int $page = 1,
		public readonly bool $front = false,
		public readonly bool $listing = false,
	) {}

	public static function for_post( \WP_Post $post ): self {
		$static_front = 'page' === get_option( 'show_on_front' );

		return new self(
			'post',
			post: $post,
			post_type: $post->post_type,
			front: $static_front && (int) get_option( 'page_on_front' ) === $post->ID,
			listing: $static_front && (int) get_option( 'page_for_posts' ) === $post->ID
		);
	}

	/**
	 * Context of an existing item the plugin manages. REST, WP-CLI and MCP look items up here.
	 *
	 * @param string $type post or term.
	 */
	public static function find( string $type, int $id ): ?self {
		$item = 'term' === $type ? get_term( $id ) : get_post( $id );

		return match ( true ) {
			$item instanceof \WP_Term && isset( ContentTypes::taxonomies()[ $item->taxonomy ] ) => self::for_term( $item ),
			$item instanceof \WP_Post && isset( ContentTypes::post_types()[ $item->post_type ] ) => self::for_post( $item ),
			default => null,
		};
	}

	public static function for_term( \WP_Term $term ): self {
		return new self( 'term', term: $term );
	}

	/**
	 * Context of the current front-end request. Call after the main query ran.
	 */
	public static function current(): self {
		$blog = get_current_blog_id();
		if ( isset( self::$cache[ $blog ] ) ) {
			return self::$cache[ $blog ];
		}
		/**
		 * Filters the detected page, for routes WordPress describes differently.
		 *
		 * @param PageContext $context Detected context.
		 */
		$context = apply_filters( 'now_open_seo_context', self::detect() );
		if ( did_action( 'wp' ) ) {
			self::$cache[ $blog ] = $context;
		}

		return $context;
	}

	/**
	 * Clear cached request context (for example after set_404() or blog switch).
	 */
	public static function reset(): void {
		self::$cache = array();
		SeoReader::reset();
		do_action( 'now_open_seo_context_reset' );
	}

	public function object_type(): string {
		return $this->term ? 'term' : 'post';
	}

	public function object_id(): int {
		return $this->term->term_id ?? $this->post->ID ?? 0;
	}

	/**
	 * Copy for another object with this request's page number.
	 */
	public function with_post( \WP_Post $post, bool $listing ): self {
		return new self( 'post', post: $post, post_type: $post->post_type, page: $this->page, front: $this->front || is_front_page(), listing: $listing );
	}

	private static function detect(): self {
		$object = get_queried_object();
		$page   = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ), (int) get_query_var( 'cpage' ) );

		return match ( true ) {
			is_404()                                                   => new self( 'notfound' ),
			is_search()                                                => new self( 'search', page: $page, listing: true ),
			is_front_page() && is_home()                               => new self( 'home', page: $page, front: true, listing: true ),
			( is_singular() || is_home() ) && $object instanceof \WP_Post => new self( 'post', post: $object, post_type: $object->post_type, page: $page, front: is_front_page(), listing: is_home() ),
			$object instanceof \WP_Term                                => new self( 'term', term: $object, page: $page, listing: true ),
			is_author() && $object instanceof \WP_User                 => new self( 'author', user: $object, page: $page, listing: true ),
			is_date()                                                  => new self( 'date', page: $page, listing: true ),
			is_post_type_archive() && $object instanceof \WP_Post_Type => new self( 'archive', post_type: $object->name, page: $page, listing: true ),
			default                                                    => new self( 'other', page: $page ),
		};
	}
}
