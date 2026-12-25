<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Domain\Analysis\ContentAnalyzer;

defined( 'ABSPATH' ) || exit;

/**
 * Published content and terms with what search engines get and what to improve.
 */
final class ContentAudit {

	/**
	 * @return array{items:array<int,array<string,mixed>>,total:int} Items as described by describe().
	 */
	public static function page( int $page, int $per_page, string $post_type = '' ): array {
		$types = array_keys( ContentTypes::post_types() );
		if ( '' !== $post_type ) {
			$types = array_intersect( $types, array( $post_type ) );
		}
		// WP_Query would read an empty list as "posts".
		if ( array() === $types ) {
			return array(
				'items' => array(),
				'total' => 0,
			);
		}
		$query = new \WP_Query(
			array(
				'post_type'           => $types,
				'post_status'         => 'publish',
				'posts_per_page'      => $per_page,
				'paged'               => $page,
				'orderby'             => 'ID',
				'order'               => 'ASC',
				'ignore_sticky_posts' => true,
			)
		);
		PostAnalysis::prime( $query->posts );

		return array(
			'items' => array_map( static fn( \WP_Post $post ): array => self::describe( PageContext::for_post( $post ) ), $query->posts ),
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * Categories, tags and other terms that have content.
	 *
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public static function terms( int $page, int $per_page ): array {
		$query = array(
			'taxonomy'   => array_keys( ContentTypes::taxonomies() ),
			'hide_empty' => true,
		);
		if ( array() === $query['taxonomy'] ) {
			return array(
				'items' => array(),
				'total' => 0,
			);
		}
		$terms = get_terms(
			$query + array(
				'orderby' => 'term_id',
				'number'  => $per_page,
				'offset'  => ( $page - 1 ) * $per_page,
			)
		);

		return array(
			'items' => array_map( static fn( \WP_Term $term ): array => self::describe( PageContext::for_term( $term ) ), array_values( $terms ) ),
			'total' => (int) wp_count_terms( $query ),
		);
	}

	/**
	 * @return array{id:int,kind:string,type:string,name:string,url:string,title:string,description:string,score:?int,issues:string[],warnings:string[]}
	 */
	public static function describe( PageContext $context ): array {
		$overrides = SeoMetaStore::get( $context->object_type(), $context->object_id() );
		$seo       = SeoReader::read( $context, $overrides );
		$analysis  = $context->post ? PostAnalysis::of( $context->post->post_content, $seo, $overrides ) : null;
		$name      = $context->post ? get_the_title( $context->post ) : $context->term->name;

		return array(
			'id'          => $context->object_id(),
			'kind'        => $context->object_type(),
			'type'        => $context->post->post_type ?? $context->term->taxonomy,
			'name'        => html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ),
			'url'         => (string) $seo->canonical,
			'title'       => $seo->title,
			'description' => $seo->description,
			'score'       => $analysis['score'] ?? null,
			// A site that is hidden as a whole is one problem, not one per page.
			'issues'      => ! $overrides->allows( 'robots_index' ) || ( ! $seo->robots['index'] && get_option( 'blog_public' ) )
				? array( 'hidden' )
				: self::issues( $analysis['checks'] ?? ContentAnalyzer::lengths( $seo->title, $seo->description ), $seo->warnings ),
			'warnings'    => $seo->warnings,
		);
	}

	/**
	 * @param array<int,array{id:string,status:string,values:array<int,int|string>}> $checks   Analyzer results.
	 * @param string[]                                                              $warnings Resolver warning codes.
	 * @return string[]
	 */
	private static function issues( array $checks, array $warnings ): array {
		$issues = array_diff( $warnings, array( 'not_indexable' ) );
		foreach ( $checks as $check ) {
			if ( 'good' === $check['status'] ) {
				continue;
			}
			// A short title is often right, such as a product name; the page's own analysis mentions it.
			if ( in_array( $check['id'], array( 'title_length', 'description_length' ), true ) && $check['values'][0] > $check['values'][2] ) {
				$issues[] = strtok( $check['id'], '_' ) . '_long';
			} elseif ( in_array( $check['id'], array( 'image_alt', 'image_weight' ), true ) ) {
				$issues[] = $check['id'];
			}
		}

		return array_values( $issues );
	}
}
