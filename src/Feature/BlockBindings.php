<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\SeoReader;

defined( 'ABSPATH' ) || exit;

/**
 * Exposes resolved and manual SEO values to the WordPress Block Bindings API
 * (WordPress 6.5+) under the source name `now-open-seo/seo-data`.
 */
final class BlockBindings {

	public const SOURCE = 'now-open-seo/seo-data';

	public static function register(): void {
		add_action( 'init', array( self::class, 'register_source' ) );
	}

	public static function register_source(): void {
		if ( ! function_exists( 'register_block_bindings_source' ) ) {
			return;
		}
		register_block_bindings_source(
			self::SOURCE,
			array(
				'label'              => __( 'NOW Open SEO Data', 'now-open-seo' ),
				'get_value_callback' => array( self::class, 'get_value' ),
				'uses_context'       => array( 'postId', 'postType' ),
			)
		);
	}

	/**
	 * @param array<string,mixed> $source_args Binding arguments (`key`).
	 * @param \WP_Block|null      $block       Block instance.
	 */
	public static function get_value( array $source_args, mixed $block = null, string $attribute_name = '' ): mixed {
		$key = isset( $source_args['key'] ) && is_string( $source_args['key'] ) ? sanitize_key( $source_args['key'] ) : '';
		if ( '' === $key ) {
			return null;
		}
		$post_id = 0;
		if ( is_object( $block ) && isset( $block->context['postId'] ) ) {
			$post_id = absint( $block->context['postId'] );
		}
		if ( ! $post_id ) {
			$post_id = (int) get_the_ID();
		}
		if ( ! $post_id ) {
			return null;
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || '' !== $post->post_password || ( 'publish' !== $post->post_status && ! current_user_can( 'read_post', $post->ID ) ) ) {
			return null;
		}
		$manual = SeoMetaStore::get( 'post', $post_id );
		$value  = match ( $key ) {
			'seo_title'           => SeoReader::read( PageContext::for_post( $post ), $manual )->title,
			'meta_description'    => SeoReader::read( PageContext::for_post( $post ), $manual )->description,
			'canonical'           => SeoReader::read( PageContext::for_post( $post ), $manual )->canonical,
			'og_title'            => SeoReader::read( PageContext::for_post( $post ), $manual )->og['title'],
			'og_description'      => SeoReader::read( PageContext::for_post( $post ), $manual )->og['description'],
			'twitter_title'       => SeoReader::read( PageContext::for_post( $post ), $manual )->twitter['title'],
			'twitter_description' => SeoReader::read( PageContext::for_post( $post ), $manual )->twitter['description'],
			'focus_keywords'      => $manual->text( 'focus_keywords' ) ?? '',
			'noindex'             => $manual->allows( 'robots_index' ) ? '' : '1',
			'nofollow'            => $manual->allows( 'robots_follow' ) ? '' : '1',
			default               => null,
		};

		return ( null === $value || '' === $value ) ? null : $value;
	}
}
