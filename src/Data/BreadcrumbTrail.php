<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

defined( 'ABSPATH' ) || exit;

/**
 * The path from the home page to a page. The visible breadcrumb and the
 * structured data both use it.
 */
final class BreadcrumbTrail {

	/**
	 * @param ?string $canonical Pre-resolved canonical URL for the current page, avoiding a second read.
	 * @return array<int,array{name:string,url:?string}>
	 */
	public static function of( PageContext $context, ?string $canonical = null ): array {
		$trail = array( self::item( __( 'Home', 'now-open-seo' ), home_url( '/' ) ) );
		if ( ! $context->front ) {
			if ( $context->post ) {
				$trail = array_merge( $trail, self::section( $context->post->post_type ), self::ancestors_of_post( $context->post ) );
			} elseif ( $context->term ) {
				$taxonomy = get_taxonomy( $context->term->taxonomy );
				$types    = $taxonomy ? (array) $taxonomy->object_type : array();
				$trail    = array_merge( $trail, self::section( (string) ( $types[0] ?? '' ) ), self::term_line( $context->term, false ) );
			} elseif ( 'date' === $context->kind ) {
				$trail = array_merge( $trail, self::date_ancestors() );
			}
			$own_title = $context->object_id() ? SeoMetaStore::get( $context->object_type(), $context->object_id() )->text( 'breadcrumb_title' ) : null;
			$url       = $canonical ?? ( $context === PageContext::current() ? SeoReader::current()->canonical : SeoReader::read( $context )->canonical );
			if ( $context->listing && $context->page > 1 ) {
				$first_url = SeoReader::read(
					new PageContext( $context->kind, $context->post, $context->term, $context->user, $context->post_type, 1, $context->front, $context->listing )
				)->canonical;
				$trail[]   = self::item( $own_title ?? TemplateVariables::title( $context ), $first_url ?: $url );
				/* translators: %d: page number of a paginated list. */
				$trail[] = self::item( sprintf( __( 'Page %d', 'now-open-seo' ), $context->page ), $url );
			} else {
				$trail[] = self::item( $own_title ?? TemplateVariables::title( $context ), $url );
			}
		}

		/**
		 * Filters the breadcrumb trail.
		 *
		 * @param array<int,array{name:string,url:?string}> $trail   Items from the home page to the current page.
		 * @param PageContext                               $context Page being described.
		 */
		return (array) apply_filters( 'now_open_seo_breadcrumbs', $trail, $context );
	}

	/**
	 * The listing page of a post type: the blog page or its archive.
	 *
	 * @return array<int,array{name:string,url:?string}>
	 */
	private static function section( string $post_type ): array {
		if ( 'post' === $post_type ) {
			$blog = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;
			if ( ! $blog ) {
				return array();
			}
			$label = SeoMetaStore::get( 'post', $blog )->text( 'breadcrumb_title' ) ?? get_the_title( $blog );

			return array( self::item( $label, get_permalink( $blog ) ) );
		}
		$link   = $post_type ? get_post_type_archive_link( $post_type ) : false;
		$object = $link ? get_post_type_object( $post_type ) : null;

		return $link && $object ? array( self::item( (string) $object->labels->name, $link ) ) : array();
	}

	/**
	 * @return array<int,array{name:string,url:?string}>
	 */
	private static function ancestors_of_post( \WP_Post $post ): array {
		if ( is_post_type_hierarchical( $post->post_type ) ) {
			$items = array();
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $id ) {
				if ( 'publish' !== get_post_status( $id ) ) {
					continue;
				}
				$label   = SeoMetaStore::get( 'post', $id )->text( 'breadcrumb_title' ) ?? get_the_title( $id );
				$items[] = self::item( $label, get_permalink( $id ) );
			}

			return $items;
		}
		$term = PrimaryTerm::of( $post );

		return $term ? self::term_line( $term, true ) : array();
	}

	/**
	 * @return array<int,array{name:string,url:?string}>
	 */
	private static function term_line( \WP_Term $term, bool $include_self ): array {
		$ids = array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) );
		if ( $include_self ) {
			$ids[] = $term->term_id;
		}

		$items = array();
		foreach ( $ids as $id ) {
			$ancestor = get_term( $id, $term->taxonomy );
			if ( ! $ancestor instanceof \WP_Term ) {
				continue;
			}
			$link    = get_term_link( $ancestor );
			$label   = SeoMetaStore::get( 'term', $ancestor->term_id )->text( 'breadcrumb_title' ) ?? $ancestor->name;
			$items[] = self::item( $label, is_string( $link ) ? $link : null );
		}

		return $items;
	}

	/**
	 * @return array<int,array{name:string,url:?string}>
	 */
	private static function date_ancestors(): array {
		$compact = (string) get_query_var( 'm' );
		$year    = (int) ( get_query_var( 'year' ) ?: substr( $compact, 0, 4 ) );
		$month   = (int) ( get_query_var( 'monthnum' ) ?: substr( $compact, 4, 2 ) );
		$day     = (int) ( get_query_var( 'day' ) ?: substr( $compact, 6, 2 ) );
		$items   = array();
		if ( $year > 0 && ( $month > 0 || $day > 0 ) ) {
			$items[] = self::item( (string) $year, get_year_link( $year ) );
		}
		if ( $year > 0 && $month > 0 && $day > 0 ) {
			$items[] = self::item( (string) wp_date( 'F', gmmktime( 0, 0, 0, $month, 1, $year ), new \DateTimeZone( 'UTC' ) ), get_month_link( $year, $month ) );
		}

		return $items;
	}

	/**
	 * @return array{name:string,url:?string}
	 */
	private static function item( string $name, string|false|null $url ): array {
		return array(
			'name' => trim( html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ),
			'url'  => $url ?: null,
		);
	}
}
