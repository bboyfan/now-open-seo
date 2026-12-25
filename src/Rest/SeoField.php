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
			self::register_for( $post_type, $post_type, 'post' );
		}
		foreach ( array_keys( ContentTypes::taxonomies() ) as $taxonomy ) {
			// The REST API calls the post_tag resource "tag".
			self::register_for( 'post_tag' === $taxonomy ? 'tag' : $taxonomy, $taxonomy, 'term' );
		}
	}

	/**
	 * Add the stored values to an item in the edit context. A field's own get
	 * callback cannot do this: with `_fields` in a collection it is not told
	 * which item it is reading.
	 */
	public static function prepare( \WP_REST_Response $response, \WP_Post|\WP_Term $item, \WP_REST_Request $request ): \WP_REST_Response {
		$fields = wp_parse_list( $request['_fields'] ?? array() );
		if ( 'edit' === $request['context'] && ( ! $fields || rest_is_field_included( self::NAME, $fields ) ) ) {
			$stored                       = $item instanceof \WP_Post ? SeoMetaStore::get( 'post', $item->ID ) : SeoMetaStore::get( 'term', $item->term_id );
			$response->data[ self::NAME ] = (object) $stored->to_array();
		}

		return $response;
	}

	private static function register_for( string $resource, string $object_name, string $type ): void {
		add_filter( "rest_prepare_{$object_name}", array( self::class, 'prepare' ), 10, 3 );
		register_rest_field(
			$resource,
			self::NAME,
			array(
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
