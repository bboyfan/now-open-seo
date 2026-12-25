<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

use NowOpenSeo\Domain\Crawl\PageMedia;
use NowOpenSeo\Domain\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Single owner for extracting a post's public HTML, images and videos.
 * Page builders such as Bricks hook into the filters here so excerpts,
 * analysis, sitemaps, schema and social fallbacks all see the same content.
 */
final class PostContent {

	/**
	 * Public HTML of a post, or '' when password-protected.
	 *
	 * @param bool $for_editor Also read a password-protected post, for private output shown to somebody who may edit it.
	 */
	public static function html( \WP_Post $post, bool $for_editor = false ): string {
		if ( '' !== $post->post_password && ! $for_editor ) {
			return '';
		}

		/**
		 * Filters the HTML content used for excerpts, analysis, word count and media detection.
		 *
		 * @param string   $html Stored post content.
		 * @param \WP_Post $post Post being read.
		 */
		return (string) apply_filters( 'now_open_seo_post_content', (string) $post->post_content, $post );
	}

	/**
	 * Whether a page builder supplies content other than what the editor stored.
	 */
	public static function is_built( \WP_Post $post ): bool {
		return self::html( $post, true ) !== (string) $post->post_content;
	}

	/**
	 * Plain text of a post without shortcodes or markup.
	 */
	public static function text( \WP_Post $post ): string {
		return Text::plain( strip_shortcodes( self::html( $post ) ) );
	}

	/**
	 * Public image URLs shown in the post's content.
	 *
	 * @return string[]
	 */
	public static function images( \WP_Post $post, string $origin ): array {
		if ( '' !== $post->post_password ) {
			return array();
		}
		$images = PageMedia::images( self::html( $post ), $origin );

		/**
		 * Filters public image URLs extracted from a post's content.
		 *
		 * @param string[] $images Absolute public image URLs.
		 * @param \WP_Post $post   Post being read.
		 * @param string   $origin Site origin URL.
		 */
		return array_values( array_unique( array_filter( (array) apply_filters( 'now_open_seo_post_images', $images, $post, $origin ) ) ) );
	}

	/**
	 * Videos embedded or hosted in the post's content.
	 *
	 * @return array<int,array{thumbnail:?string,content:?string,player:?string}>
	 */
	public static function videos( \WP_Post $post, string $origin ): array {
		if ( '' !== $post->post_password ) {
			return array();
		}
		$videos = PageMedia::videos( self::html( $post ), $origin );

		/**
		 * Filters videos extracted from a post's content.
		 *
		 * @param array<int,array{thumbnail:?string,content:?string,player:?string}> $videos Extracted video entries.
		 * @param \WP_Post                                                           $post   Post being read.
		 * @param string                                                             $origin Site origin URL.
		 */
		return array_values( (array) apply_filters( 'now_open_seo_post_videos', $videos, $post, $origin ) );
	}
}
