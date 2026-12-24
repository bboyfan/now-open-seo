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
	 * @return array<int,array{name:string,url:?string}>
	 */
	public static function of( PageContext $context ): array {
		$trail = array( self::item( __( 'Home', 'now-open-seo' ), home_url( '/' ) ) );
		if ( $context->front ) {
			return $trail;
		}

		if ( $context->post ) {
			$trail = array_merge( $trail, self::section( $context->post->post_type ), self::ancestors_of_post( $context->post ) );
		} elseif ( $context->term ) {
			$types = get_taxonomy( $context->term->taxonomy )->object_type ?? array();
			$trail = array_merge( $trail, self::section( (string) ( $types[0] ?? '' ) ), self::term_line( $context->term, false ) );
		}
		$own_title = $context->object_id() ? SeoMetaStore::get( $context->object_type(), $context->object_id() )->text( 'breadcrumb_title' ) : null;
		$trail[]   = self::item( $own_title ?? TemplateVariables::title( $context ), SeoReader::read( $context )->canonical );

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

			return $blog ? array( self::item( get_the_title( $blog ), get_permalink( $blog ) ) ) : array();
		}
		$link = $post_type ? get_post_type_archive_link( $post_type ) : false;

		return $link ? array( self::item( (string) get_post_type_object( $post_type )->labels->name, $link ) ) : array();
	}

	/**
	 * @return array<int,array{name:string,url:?string}>
	 */
	private static function ancestors_of_post( \WP_Post $post ): array {
		if ( is_post_type_hierarchical( $post->post_type ) ) {
			return array_map( static fn( int $id ): array => self::item( get_the_title( $id ), get_permalink( $id ) ), array_reverse( get_post_ancestors( $post ) ) );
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

		return array_map(
			static function ( int $id ) use ( $term ): array {
				$link = get_term_link( $id, $term->taxonomy );

				return self::item( (string) get_term( $id, $term->taxonomy )->name, is_string( $link ) ? $link : null );
			},
			$ids
		);
	}

	/**
	 * @return array{name:string,url:?string}
	 */
	private static function item( string $name, string|false|null $url ): array {
		return array(
			'name' => trim( html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES, 'UTF-8' ) ),
			'url'  => $url ?: null,
		);
	}
}
