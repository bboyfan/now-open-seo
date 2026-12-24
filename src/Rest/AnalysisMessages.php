<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Turns analysis codes into sentences for editors.
 */
final class AnalysisMessages {

	/**
	 * @param array{id:string,status:string,values:array<int,int|string>} $check Analyzer result.
	 * @return array{id:string,status:string,message:string}
	 */
	public static function check( array $check ): array {
		$ok       = 'good' === $check['status'];
		$template = match ( $check['id'] ) {
			/* translators: 1: current width, 2: minimum width, 3: maximum width. */
			'title_length'        => $ok ? __( 'The title has a good length (%1$s columns).', 'now-open-seo' ) : __( 'The title is %1$s columns wide; aim for %2$s to %3$s. A Chinese character counts as two.', 'now-open-seo' ),
			/* translators: 1: current width, 2: minimum width, 3: maximum width. */
			'description_length'  => $ok ? __( 'The description has a good length (%1$s columns).', 'now-open-seo' ) : __( 'The description is %1$s columns wide; aim for %2$s to %3$s. A Chinese character counts as two.', 'now-open-seo' ),
			/* translators: %1$s: number of words. */
			'content_length'      => $ok ? __( 'The content has %1$s words.', 'now-open-seo' ) : __( 'The content has only %1$s words. 300 or more usually answers a question better.', 'now-open-seo' ),
			'indexable'           => $ok ? __( 'Search engines may index this page.', 'now-open-seo' ) : __( 'Search engines are asked not to index this page.', 'now-open-seo' ),
			'social_image'        => $ok ? __( 'A share image is set.', 'now-open-seo' ) : __( 'There is no share image. Set a featured image or a default image.', 'now-open-seo' ),
			'heading_h1'          => __( 'The content contains an H1. The page title is usually the only H1.', 'now-open-seo' ),
			/* translators: 1: heading level before the gap, 2: heading level after the gap. */
			'heading_order'       => __( 'Headings jump from H%1$s to H%2$s.', 'now-open-seo' ),
			'headings'            => $ok ? __( 'Headings are in order.', 'now-open-seo' ) : __( 'Long content without subheadings is hard to scan.', 'now-open-seo' ),
			/* translators: 1: images without alternative text, 2: total images. */
			'image_alt'           => $ok ? __( 'All images have alternative text.', 'now-open-seo' ) : __( '%1$s of %2$s images have no alternative text.', 'now-open-seo' ),
			/* translators: 1: number of images, 2: size in kilobytes. */
			'image_weight'        => $ok ? __( 'No image is larger than %2$s KB.', 'now-open-seo' ) : __( 'Images larger than %2$s KB: %1$s. Smaller files load faster.', 'now-open-seo' ),
			/* translators: %1$s: number of links. */
			'internal_links'      => $ok ? __( 'Links to this site: %1$s.', 'now-open-seo' ) : __( 'There are no links to other pages of this site.', 'now-open-seo' ),
			/* translators: %1$s: number of links. */
			'external_links'      => __( 'Links to other sites: %1$s.', 'now-open-seo' ),
			/* translators: 1: focus keyword, 2: number of uses, 3: percentage of the text. */
			'keyword_content'     => $ok ? __( '“%1$s” appears %2$s times (%3$s%%).', 'now-open-seo' ) : ( 'bad' === $check['status'] ? __( '“%1$s” does not appear in the content.', 'now-open-seo' ) : __( '“%1$s” appears %2$s times (%3$s%%), which reads as repetitive.', 'now-open-seo' ) ),
			/* translators: %1$s: focus keyword. */
			'keyword_title'       => $ok ? __( '“%1$s” is in the title.', 'now-open-seo' ) : __( '“%1$s” is not in the title.', 'now-open-seo' ),
			/* translators: %1$s: focus keyword. */
			'keyword_description' => $ok ? __( '“%1$s” is in the description.', 'now-open-seo' ) : __( '“%1$s” is not in the description.', 'now-open-seo' ),
			/* translators: %1$s: focus keyword. */
			'keyword_subheading'  => $ok ? __( '“%1$s” is in a subheading.', 'now-open-seo' ) : __( '“%1$s” is not in any H2 or H3 subheading.', 'now-open-seo' ),
			/* translators: %1$s: focus keyword. */
			'keyword_url'         => $ok ? __( '“%1$s” is in the URL.', 'now-open-seo' ) : __( '“%1$s” is not in the URL.', 'now-open-seo' ),
			/* translators: %1$s: focus keyword. */
			'keyword_intro'       => $ok ? __( '“%1$s” appears in the introduction.', 'now-open-seo' ) : __( '“%1$s” does not appear in the introduction.', 'now-open-seo' ),
			'keyword_missing'     => __( 'Add a focus keyword to check how well the page covers it.', 'now-open-seo' ),
			default               => $check['id'],
		};

		return array(
			'id'      => $check['id'],
			'status'  => $check['status'],
			'message' => vsprintf( $template, $check['values'] ),
		);
	}

	/**
	 * @param string[] $codes Readiness warning codes.
	 * @return string[]
	 */
	public static function warnings( array $codes ): array {
		return array_map(
			static fn( string $code ): string => match ( $code ) {
				'title_missing'        => __( 'This page has no title.', 'now-open-seo' ),
				'description_missing'  => __( 'This page has no description.', 'now-open-seo' ),
				'social_image_missing' => __( 'This page has no share image.', 'now-open-seo' ),
				'canonical_invalid'    => __( 'The canonical URL is not a full web address. The page address is used instead.', 'now-open-seo' ),
				'not_indexable'        => __( 'Search engines are asked not to index this page.', 'now-open-seo' ),
				default                => $code,
			},
			$codes
		);
	}
}
