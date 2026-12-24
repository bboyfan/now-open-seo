<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Rest;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Domain\Meta\SeoOverrides;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a `now_open_seo` object to the core REST resources of posts and terms.
 * The block editor saves it together with the post, and the core controllers
 * already check edit permission.
 */
final class SeoField {

	public const NAME = 'now_open_seo';

	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_fields' ) );
	}

	public static function register_fields(): void {
		foreach ( array_keys( ContentTypes::post_types() ) as $post_type ) {
			self::register_for( $post_type, 'post' );
		}
		foreach ( array_keys( ContentTypes::taxonomies() ) as $taxonomy ) {
			// The REST API calls the post_tag resource "tag".
			self::register_for( 'post_tag' === $taxonomy ? 'tag' : $taxonomy, 'term' );
		}
	}

	private static function register_for( string $resource, string $type ): void {
		register_rest_field(
			$resource,
			self::NAME,
			array(
				'get_callback'    => static fn( array $data ): object => (object) SeoMetaStore::get( $type, (int) $data['id'] )->to_array(),
				'update_callback' => static function ( mixed $value, object $item ) use ( $type ): void {
					SeoMetaStore::save( $type, $item->ID ?? $item->term_id, (array) $value );
				},
				'schema'          => array(
					'description' => __( 'Manual SEO values. Empty values are removed.', 'now-open-seo' ),
					'type'        => 'object',
					'context'     => array( 'edit' ),
					'properties'  => array_fill_keys( SeoOverrides::TEXT, array( 'type' => array( 'string', 'null' ) ) )
						+ array_fill_keys( SeoOverrides::FLAGS, array( 'type' => array( 'boolean', 'null' ) ) ),
				),
			)
		);
	}
}
