<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\SeoReader;

defined( 'ABSPATH' ) || exit;

/**
 * Published content with its final title and SEO warnings, one page at a time.
 */
final class ContentAudit {

	/**
	 * @return array{items:array<int,array{id:int,type:string,url:string,title:string,description:?string,warnings:string[]}>,total:int}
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

		return array(
			'items' => array_map(
				static function ( \WP_Post $post ): array {
					$seo = SeoReader::read( PageContext::for_post( $post ) );

					return array(
						'id'          => $post->ID,
						'type'        => $post->post_type,
						'url'         => (string) get_permalink( $post ),
						'title'       => $seo->title,
						'description' => $seo->description,
						'warnings'    => $seo->warnings,
					);
				},
				$query->posts
			),
			'total' => (int) $query->found_posts,
		);
	}
}
