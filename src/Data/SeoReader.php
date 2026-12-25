<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

use NowOpenSeo\Domain\Meta\PageFacts;
use NowOpenSeo\Domain\Meta\ResolvedSeo;
use NowOpenSeo\Domain\Meta\SeoOverrides;
use NowOpenSeo\Domain\Meta\SeoResolver;
use NowOpenSeo\Domain\Meta\SiteDefaults;

defined( 'ABSPATH' ) || exit;

/**
 * Collects WordPress facts and runs them through the resolver. Every output
 * (head, structured data, REST, reports) reads SEO values from here.
 */
final class SeoReader {

	/**
	 * @var array<int,ResolvedSeo>
	 */
	private static array $cache = array();

	public static function current(): ResolvedSeo {
		$blog = get_current_blog_id();
		if ( isset( self::$cache[ $blog ] ) ) {
			return self::$cache[ $blog ];
		}
		$resolved = self::read( PageContext::current() );
		if ( did_action( 'wp' ) ) {
			self::$cache[ $blog ] = $resolved;
		}

		return $resolved;
	}

	public static function reset(): void {
		self::$cache = array();
	}

	/**
	 * @param ?SeoOverrides                                         $overrides Unsaved overrides; stored ones when null.
	 * @param ?array{title?:string,excerpt?:string,content?:string} $draft     Unsaved editor values.
	 */
	public static function read( PageContext $context, ?SeoOverrides $overrides = null, ?array $draft = null ): ResolvedSeo {
		$overrides ??= SeoMetaStore::get( $context->object_type(), $context->object_id() );
		$overrides   = $overrides->map( static fn( string $text ): string => TemplateVariables::render( $text, $context, $draft ), SeoOverrides::TEMPLATED );
		$hidden      = array();
		if ( $context->page > 1 ) {
			// Page 2 of a list is its own page; a manual canonical describes page 1.
			$hidden['canonical'] = 1;
		}
		if ( $context->post && '' !== $context->post->post_password ) {
			// Password-protected posts never expose manual descriptions or share images.
			$hidden += array(
				'description'         => 1,
				'og_description'      => 1,
				'og_image'            => 1,
				'twitter_description' => 1,
				'twitter_image'       => 1,
			);
		}
		if ( $hidden ) {
			$overrides = SeoOverrides::from_array( array_diff_key( $overrides->to_array(), $hidden ) );
		}

		$resolved = SeoResolver::resolve( self::facts( $context, $draft ), self::defaults( Settings::text( self::settings_prefix( $context ) . '_image' ) ), $overrides );

		/**
		 * Filters the final SEO values before any output uses them.
		 *
		 * @param ResolvedSeo $resolved Resolved values.
		 * @param PageContext $context  Page being described.
		 */
		return apply_filters( 'now_open_seo_resolved', $resolved, $context );
	}

	/**
	 * @param string $image Share image of a content type, used before the site's own.
	 */
	public static function defaults( string $image = '' ): SiteDefaults {
		$fallback = $image ?: ( Settings::text( 'default_image' ) ?: get_site_icon_url( 512 ) );

		return new SiteDefaults(
			site_name: html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			origin: home_url( '/' ),
			image: (string) $fallback,
			indexable: (bool) get_option( 'blog_public' ),
			followable: (bool) get_option( 'blog_public' )
		);
	}

	/**
	 * Setting ID prefix that holds this page's templates and index rule.
	 */
	private static function settings_prefix( PageContext $context ): string {
		return match ( $context->kind ) {
			'post'    => 'pt_' . $context->post_type,
			'term'    => 'tax_' . $context->term->taxonomy,
			'archive' => 'archive_' . $context->post_type,
			default   => $context->kind,
		};
	}

	/**
	 * @param ?array{title?:string,excerpt?:string,content?:string} $draft Unsaved editor values.
	 */
	private static function facts( PageContext $context, ?array $draft ): PageFacts {
		$prefix = $context->front ? 'home' : self::settings_prefix( $context );
		$render = static fn( string $id ): string => TemplateVariables::render( Settings::text( $id ), $context, $draft );

		return new PageFacts(
			title: 'other' === $context->kind ? '' : $render( $prefix . '_title' ),
			url: self::url( $context ),
			description: in_array( $context->kind, array( 'other', 'date', 'search', 'notfound' ), true ) ? '' : $render( $prefix . '_description' ),
			image: self::image( $context, $draft ),
			indexable: self::is_indexable( $context ),
		);
	}

	private static function is_indexable( PageContext $context ): bool {
		if ( $context->listing && $context->page > 1 && Settings::enabled( 'paged_noindex' ) ) {
			return false;
		}

		return match ( $context->kind ) {
			'home'               => true,
			'search', 'notfound' => false,
			'other'              => true,
			'post'               => '' === $context->post->post_password && ( $context->front || ( isset( ContentTypes::post_types()[ $context->post_type ] ) && Settings::enabled( 'pt_' . $context->post_type . '_index' ) ) ),
			default              => Settings::enabled( self::settings_prefix( $context ) . '_index' ),
		};
	}

	private static function url( PageContext $context ): string {
		$url = match ( $context->kind ) {
			// Handles paginated posts and comment pages of the current request.
			'post'    => $context->listing ? get_permalink( $context->post ) : ( wp_get_canonical_url( $context->post ) ?: get_permalink( $context->post ) ),
			'term'    => get_term_link( $context->term ),
			'author'  => get_author_posts_url( $context->user->ID ),
			'archive' => get_post_type_archive_link( $context->post_type ),
			'home'    => home_url( '/' ),
			'date'    => self::date_url(),
			'search'  => get_search_link(),
			default   => '',
		};
		if ( ! is_string( $url ) ) {
			return '';
		}

		return $context->listing && $context->page > 1 ? self::paged_url( $url, $context->page ) : $url;
	}

	private static function date_url(): string {
		// Plain permalinks carry the whole date in one value, such as ?m=20240131.
		$compact = (string) get_query_var( 'm' );
		$year    = (int) ( get_query_var( 'year' ) ?: substr( $compact, 0, 4 ) );
		$month   = (int) ( get_query_var( 'monthnum' ) ?: substr( $compact, 4, 2 ) );
		$day     = (int) ( get_query_var( 'day' ) ?: substr( $compact, 6, 2 ) );

		return match ( true ) {
			$day > 0   => get_day_link( $year, $month, $day ),
			$month > 0 => get_month_link( $year, $month ),
			default    => get_year_link( $year ),
		};
	}

	private static function paged_url( string $url, int $page ): string {
		global $wp_rewrite;
		if ( ! $wp_rewrite->using_permalinks() || str_contains( $url, '?' ) ) {
			return add_query_arg( 'paged', $page, $url );
		}

		return user_trailingslashit( trailingslashit( $url ) . $wp_rewrite->pagination_base . '/' . $page, 'paged' );
	}

	/**
	 * @param ?array{content?:string} $draft Unsaved editor values.
	 */
	private static function image( PageContext $context, ?array $draft ): ?string {
		$image = null;
		if ( $context->post && '' === $context->post->post_password ) {
			$image = get_the_post_thumbnail_url( $context->post, 'full' ) ?: null;
			if ( null === $image ) {
				$images = isset( $draft['content'] )
					? \NowOpenSeo\Domain\Crawl\PageMedia::images( (string) $draft['content'], home_url( '/' ) )
					: PostContent::images( $context->post, home_url( '/' ) );
				$image  = $images[0] ?? null;
			}
		}

		if ( $context->term ) {
			$thumb = (int) get_term_meta( $context->term->term_id, 'thumbnail_id', true );
			$image = ( $thumb ? wp_get_attachment_image_url( $thumb, 'full' ) : null ) ?: self::newest_image( $context->term );
		}

		/**
		 * Filters the page's own share image, used before the site default.
		 *
		 * @param ?string     $image   Image URL.
		 * @param PageContext $context Page being described.
		 */
		return apply_filters( 'now_open_seo_page_image', $image, $context );
	}

	/**
	 * Picture of the newest item in a term.
	 */
	private static function newest_image( \WP_Term $term ): ?string {
		$taxonomy = get_taxonomy( $term->taxonomy );
		if ( ! $taxonomy ) {
			return null;
		}
		$types = array_values( array_intersect( (array) $taxonomy->object_type, array_keys( ContentTypes::post_types() ) ) );
		if ( array() === $types ) {
			return null;
		}
		$newest = get_posts(
			array(
				'post_type'    => $types,
				'numberposts'  => 1,
				'has_password' => false,
				'fields'       => 'ids',
				'meta_key'     => '_thumbnail_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One row for one page.
				'tax_query'    => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => $term->taxonomy,
						'terms'    => $term->term_id,
					),
				),
			)
		);

		return $newest ? ( get_the_post_thumbnail_url( $newest[0], 'full' ) ?: null ) : null;
	}
}
