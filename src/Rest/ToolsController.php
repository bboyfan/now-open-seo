<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Rest;

use NowOpenSeo\Integration\Import\ImportRunner;

defined( 'ABSPATH' ) || exit;

/**
 * Runs one import batch per request; the browser repeats until it is done.
 */
final class ToolsController {

	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes(): void {
		register_rest_route(
			EditorController::NAMESPACE,
			'/import',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'import' ),
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'args'                => array(
					'source' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'seopress', 'yoast', 'rankmath' ),
					),
					'cursor' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
				),
			)
		);
	}

	public static function import( \WP_REST_Request $request ): array|\WP_Error {
		if ( 0 === (int) $request['cursor'] && ! isset( ImportRunner::sources()[ $request['source'] ] ) ) {
			return new \WP_Error( 'unknown_source', __( 'There is no data to import from this plugin.', 'now-open-seo' ), array( 'status' => 400 ) );
		}

		return ImportRunner::run( $request['source'], (int) $request['cursor'] );
	}
}
