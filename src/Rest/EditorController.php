<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Rest;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\PostContent;
use NowOpenSeo\Data\PrimaryTerm;
use NowOpenSeo\Data\RateLimit;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Domain\Analysis\ContentAnalyzer;
use NowOpenSeo\Feature\PostAnalysis;
use NowOpenSeo\Integration\AiSuggester;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoints behind the editor panel. The preview runs the same resolver as the
 * front end on unsaved values, so what editors see is what gets published.
 */
final class EditorController {

	public const NAMESPACE = 'now-open-seo/v1';

	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes(): void {
		$target = array(
			'type'  => array(
				'type'     => 'string',
				'enum'     => array( 'post', 'term' ),
				'required' => true,
			),
			'id'    => array(
				'type'     => 'integer',
				'required' => true,
			),
			'draft' => array(
				'type'       => 'object',
				'default'    => array(),
				'properties' => array(
					'title'   => array( 'type' => 'string' ),
					'excerpt' => array( 'type' => 'string' ),
					'content' => array( 'type' => 'string' ),
				),
			),
		);
		register_rest_route(
			self::NAMESPACE,
			'/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'preview' ),
				'permission_callback' => array( self::class, 'can_edit' ),
				'args'                => $target + array(
					'overrides' => array(
						'type'    => 'object',
						'default' => array(),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/suggest',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'suggest' ),
				'permission_callback' => array( self::class, 'can_edit' ),
				'args'                => $target,
			)
		);
	}

	public static function can_edit( \WP_REST_Request $request ): bool {
		return current_user_can( 'term' === $request['type'] ? 'edit_term' : 'edit_post', (int) $request['id'] );
	}

	public static function suggest( \WP_REST_Request $request ): array|\WP_Error {
		if ( 'post' !== $request['type'] ) {
			return new \WP_Error( 'ai_unsupported', __( 'AI suggestions are available for posts only.', 'now-open-seo' ), array( 'status' => 400 ) );
		}
		$post = get_post( (int) $request['id'] );
		if ( ! $post instanceof \WP_Post || ! isset( ContentTypes::post_types()[ $post->post_type ] ) ) {
			return new \WP_Error( 'not_found', __( 'This item no longer exists.', 'now-open-seo' ), array( 'status' => 404 ) );
		}
		if ( ! RateLimit::allow( 'ai', 20, 5 * MINUTE_IN_SECONDS ) ) {
			return new \WP_Error( 'ai_rate_limited', __( 'Too many suggestion requests. Please try again in a few minutes.', 'now-open-seo' ), array( 'status' => 429 ) );
		}

		$draft = self::draft( $request, $post );
		$title = isset( $draft['title'] ) && '' !== trim( (string) $draft['title'] ) ? (string) $draft['title'] : get_the_title( $post );

		return AiSuggester::suggest( $title, (string) ( $draft['content'] ?? PostContent::html( $post ) ) );
	}

	/**
	 * Unsaved values as visitors would get them. What a page builder stores wins
	 * over the text in the editor, so that text is dropped.
	 *
	 * @return array{title?:string,excerpt?:string,content?:string}
	 */
	private static function draft( \WP_REST_Request $request, ?\WP_Post $post ): array {
		$draft = (array) $request['draft'];
		if ( $post && isset( $draft['content'] ) && PostContent::is_built( $post ) ) {
			unset( $draft['content'] );
		}

		return $draft;
	}

	public static function preview( \WP_REST_Request $request ): array|\WP_Error {
		$context = PageContext::find( $request['type'], $request['id'] );
		if ( ! $context ) {
			return new \WP_Error( 'not_found', __( 'This item no longer exists.', 'now-open-seo' ), array( 'status' => 404 ) );
		}
		$draft     = self::draft( $request, $context->post );
		$overrides = SeoMetaStore::draft( $request['type'], $request['id'], (array) $request['overrides'] );
		$seo       = SeoReader::read( $context, $overrides, $draft );
		$response  = array(
			'seo'          => $seo->to_array(),
			// The panel shows missing values and visibility in place.
			'warnings'     => AnalysisMessages::warnings( array_values( array_intersect( $seo->warnings, array( 'canonical_invalid' ) ) ) ),
			'lengths'      => array_column( ContentAnalyzer::lengths( $seo->title, $seo->description ), null, 'id' ),
			'primaryTerms' => array(),
			'analysis'     => null,
		);
		// An unparsable snippet would be dropped on save, so say it now.
		if ( ! empty( $request['overrides']['custom_schema'] ) && null === $overrides->text( 'custom_schema' ) ) {
			$response['warnings'][] = __( 'The custom structured data is not valid JSON-LD and will not be saved.', 'now-open-seo' );
		}
		if ( $context->post ) {
			$analysis                 = PostAnalysis::of( (string) ( $draft['content'] ?? PostContent::html( $context->post, true ) ), $seo, $overrides );
			$response['analysis']     = array(
				'score'  => $analysis['score'],
				'checks' => array_map( array( AnalysisMessages::class, 'check' ), $analysis['checks'] ),
			);
			$response['primaryTerms'] = array_map(
				static fn( \WP_Term $term ): array => array(
					'id'   => $term->term_id,
					'name' => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				),
				PrimaryTerm::candidates( $context->post )
			);
		}

		return $response;
	}
}
