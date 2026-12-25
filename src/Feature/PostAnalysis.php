<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Domain\Analysis\ContentAnalyzer;
use NowOpenSeo\Domain\Meta\ResolvedSeo;
use NowOpenSeo\Domain\Meta\SeoOverrides;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the writing checks on a post, with the image sizes WordPress knows.
 */
final class PostAnalysis {

	private const LIBRARY_IMAGE = '/<img\b[^>]*\bwp-image-(\d+)[^>]*>/i';

	/**
	 * @param string $content Stored or unsaved post content.
	 * @return array{score:int,checks:array<int,array{id:string,status:string,values:array<int,int|string>}>}
	 */
	public static function of( string $content, ResolvedSeo $seo, SeoOverrides $overrides ): array {
		return ContentAnalyzer::analyze( $seo, strip_shortcodes( $content ), $overrides->keywords(), home_url(), self::image_sizes( $content ) );
	}

	/**
	 * Load the images of a whole list at once.
	 *
	 * @param \WP_Post[] $posts Posts about to be analyzed.
	 */
	public static function prime( array $posts ): void {
		if ( array() === $posts ) {
			return;
		}
		update_meta_cache( 'post', wp_list_pluck( $posts, 'ID' ) );
		$ids = array();
		foreach ( $posts as $post ) {
			preg_match_all( self::LIBRARY_IMAGE, $post->post_content, $images );
			array_push( $ids, (int) get_post_meta( $post->ID, '_thumbnail_id', true ), ...array_map( 'intval', $images[1] ) );
			if ( $post->post_parent > 0 ) {
				$ids[] = (int) $post->post_parent;
			}
		}
		_prime_post_caches( array_unique( array_filter( $ids ) ), false );
		$authors = array_values( array_unique( array_filter( array_map( static fn( \WP_Post $post ): int => (int) $post->post_author, $posts ) ) ) );
		if ( $authors ) {
			cache_users( $authors );
		}
	}

	/**
	 * File sizes of the library images in the content. Images from elsewhere are
	 * unknown, because asking for them would slow down the editor.
	 *
	 * @return int[] Bytes.
	 */
	private static function image_sizes( string $html ): array {
		preg_match_all( self::LIBRARY_IMAGE, $html, $images, PREG_SET_ORDER );
		_prime_post_caches( array_map( 'intval', array_column( $images, 1 ) ), false );
		$sizes = array();
		foreach ( $images as list( $tag, $id ) ) {
			$meta = wp_get_attachment_metadata( (int) $id );
			if ( ! is_array( $meta ) || ! preg_match( '/\ssrc=["\']([^"\'?]+)/i', $tag, $src ) ) {
				continue;
			}
			$used    = array_column( $meta['sizes'] ?? array(), 'filesize', 'file' )[ wp_basename( $src[1] ) ] ?? null;
			$sizes[] = (int) ( $used ?? $meta['filesize'] ?? 0 );
		}

		return array_filter( $sizes );
	}
}
