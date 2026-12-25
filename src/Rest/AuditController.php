<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Rest;

use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Domain\Analysis\ContentAnalyzer;
use NowOpenSeo\Feature\ContentAudit;
use NowOpenSeo\Feature\TemplatePreview;

defined( 'ABSPATH' ) || exit;

/**
 * Data for the content, overview and settings screens.
 */
final class AuditController {

	private const PER_PAGE = 50;

	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes(): void {
		$kind = array(
			'type'     => 'string',
			'enum'     => array( 'post', 'term' ),
			'required' => true,
		);
		register_rest_route(
			EditorController::NAMESPACE,
			'/audit',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'audit' ),
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'args'                => array(
					'type' => $kind,
					'page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
				),
			)
		);
		register_rest_route(
			EditorController::NAMESPACE,
			'/values',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'save' ),
				'permission_callback' => array( EditorController::class, 'can_edit' ),
				'args'                => array(
					'type'   => $kind,
					'id'     => array(
						'type'     => 'integer',
						'required' => true,
					),
					'values' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			EditorController::NAMESPACE,
			'/template',
			array(
				'methods'             => 'POST',
				'callback'            => static fn( \WP_REST_Request $request ): array => self::template( $request['setting'], $request['template'] ),
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'args'                => array(
					'setting'  => array(
						'type'     => 'string',
						'required' => true,
					),
					'template' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * @return array{items:array<int,array<string,mixed>>,total:int,pages:int}
	 */
	public static function audit( \WP_REST_Request $request ): array {
		$result = 'term' === $request['type'] ? ContentAudit::terms( $request['page'], self::PER_PAGE ) : ContentAudit::page( $request['page'], self::PER_PAGE );

		return array(
			'items' => array_map( self::row( ... ), $result['items'] ),
			'total' => $result['total'],
			'pages' => (int) ceil( $result['total'] / self::PER_PAGE ),
		);
	}

	public static function save( \WP_REST_Request $request ): array|\WP_Error {
		$object = 'term' === $request['type'] ? get_term( $request['id'] ) : get_post( $request['id'] );
		if ( ! $object instanceof \WP_Post && ! $object instanceof \WP_Term ) {
			return new \WP_Error( 'not_found', __( 'This item no longer exists.', 'now-open-seo' ), array( 'status' => 404 ) );
		}
		SeoMetaStore::save( $request['type'], $request['id'], (array) $request['values'] );

		return self::row( ContentAudit::describe( $object instanceof \WP_Term ? PageContext::for_term( $object ) : PageContext::for_post( $object ) ) );
	}

	/**
	 * @return array{text:?string,length:?array{status:string,values:array<int,int|string>}}
	 */
	public static function template( string $setting, string $template ): array {
		$text = TemplatePreview::render( $setting, $template );
		if ( null === $text ) {
			return array(
				'text'   => null,
				'length' => null,
			);
		}
		$is_title = ! str_ends_with( $setting, '_description' );

		return array(
			'text'   => $text,
			'length' => ContentAnalyzer::lengths( $is_title ? $text : '', $is_title ? '' : $text )[ $is_title ? 0 : 1 ],
		);
	}

	/**
	 * @param array<string,mixed> $item Audit item.
	 * @return array<string,mixed>
	 */
	private static function row( array $item ): array {
		return $item + array(
			'values' => (object) SeoMetaStore::get( $item['kind'], $item['id'] )->to_array(),
			'edit'   => 'term' === $item['kind'] ? get_edit_term_link( $item['id'], $item['type'], '' ) : get_edit_post_link( $item['id'], 'raw' ),
		);
	}
}
