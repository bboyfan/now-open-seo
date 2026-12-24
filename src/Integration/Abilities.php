<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration;

use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Domain\Meta\SeoOverrides;

defined( 'ABSPATH' ) || exit;

/**
 * Lets AI agents read and edit the SEO values of posts through the WordPress
 * Abilities API (WordPress 6.9+), with the permissions of the current user.
 */
final class Abilities {

	private const CATEGORY = 'now-open-seo';

	public static function register(): void {
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	public static function register_category(): void {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'SEO', 'now-open-seo' ),
				'description' => __( 'Read and edit search and sharing values.', 'now-open-seo' ),
			)
		);
	}

	public static function register_abilities(): void {
		$post_id = array(
			'type'        => 'integer',
			'description' => __( 'Post ID.', 'now-open-seo' ),
		);
		$can     = static fn( mixed $input ): bool => is_array( $input ) && current_user_can( 'edit_post', (int) ( $input['post_id'] ?? 0 ) );

		wp_register_ability(
			'now-open-seo/get-post-seo',
			array(
				'label'               => __( 'Get post SEO', 'now-open-seo' ),
				'description'         => __( 'Returns the manual SEO values of a post and the final values search engines see.', 'now-open-seo' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'post_id' => $post_id ),
					'required'   => array( 'post_id' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => static fn( array $input ): array|\WP_Error => self::describe( (int) $input['post_id'] ),
				'permission_callback' => $can,
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array( 'readonly' => true ),
				),
			)
		);
		wp_register_ability(
			'now-open-seo/update-post-seo',
			array(
				'label'               => __( 'Update post SEO', 'now-open-seo' ),
				'description'         => __( 'Changes manual SEO values of a post. Fields that are left out stay as they are; an empty string removes a value.', 'now-open-seo' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => $post_id,
						'values'  => array(
							'type'                 => 'object',
							'properties'           => array_fill_keys( SeoOverrides::TEXT, array( 'type' => 'string' ) ) + array_fill_keys( SeoOverrides::FLAGS, array( 'type' => 'boolean' ) ),
							'additionalProperties' => false,
						),
					),
					'required'   => array( 'post_id', 'values' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => static function ( array $input ): array|\WP_Error {
					if ( get_post( $input['post_id'] ) ) {
						SeoMetaStore::save( 'post', (int) $input['post_id'], (array) $input['values'] );
					}

					return self::describe( (int) $input['post_id'] );
				},
				'permission_callback' => $can,
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	/**
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function describe( int $post_id ): array|\WP_Error {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'not_found', __( 'This item no longer exists.', 'now-open-seo' ) );
		}

		return array(
			'manual'   => (object) SeoMetaStore::get( 'post', $post_id )->to_array(),
			'resolved' => SeoReader::read( PageContext::for_post( $post ) )->to_array(),
		);
	}
}
