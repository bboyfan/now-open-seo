<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Mcp\Tools;

use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\PostContent;
use NowOpenSeo\Data\Sanitize;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Domain\Meta\SeoOverrides;
use NowOpenSeo\Feature\ContentAudit;
use NowOpenSeo\Feature\PostAnalysis;
use NowOpenSeo\Mcp\AbilitiesRegistrar;
use NowOpenSeo\Mcp\ToolResult;

defined( 'ABSPATH' ) || exit;

/**
 * SEO values of single items, and the published content with its problems.
 */
final class ContentTools {

	private const ISSUES = array(
		'hidden',
		'title_missing',
		'title_long',
		'description_missing',
		'description_long',
		'social_image_missing',
		'canonical_invalid',
		'image_alt',
		'image_weight',
	);

	private const SCAN_LIMIT = 1000;
	private const SCAN_BATCH = 100;

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function definitions(): array {
		$item     = array(
			'type' => array(
				'type'        => 'string',
				'enum'        => array( 'post', 'term' ),
				'description' => __( 'What the ID refers to. Pages and products are posts; categories and tags are terms.', 'now-open-seo' ),
			),
			'id'   => array(
				'type'        => 'integer',
				'description' => __( 'Post or term ID.', 'now-open-seo' ),
			),
		);
		$values   = array();
		foreach ( SeoOverrides::TEXT as $field ) {
			$values[ $field ] = array(
				'type'      => 'string',
				'maxLength' => match ( true ) {
					'custom_schema' === $field => 20000,
					'canonical' === $field || str_ends_with( $field, '_image' ) || str_ends_with( $field, 'description' ) => 2000,
					'focus_keywords' === $field || str_ends_with( $field, 'title' ) => 500,
					default => 200,
				},
			);
		}
		$values  += array_fill_keys( SeoOverrides::FLAGS, array( 'type' => 'boolean' ) );
		$can_edit = static fn( mixed $input ): bool => is_array( $input ) && current_user_can( 'term' === ( $input['type'] ?? '' ) ? 'edit_term' : 'edit_post', (int) ( $input['id'] ?? 0 ) );

		return array(
			array(
				'name'        => 'get-seo',
				'label'       => __( 'Get SEO values', 'now-open-seo' ),
				'description' => __( 'Returns the manual SEO values of a post or term, the final values search engines see, and for posts the content analysis.', 'now-open-seo' ),
				'properties'  => $item,
				'required'    => array( 'type', 'id' ),
				'annotations' => AbilitiesRegistrar::READ,
				'permission'  => $can_edit,
				'execute'     => self::get_seo( ... ),
			),
			array(
				'name'        => 'update-seo',
				'label'       => __( 'Update SEO values', 'now-open-seo' ),
				'description' => __( 'Changes manual SEO values of a post or term and returns the values before and after. Published content changes at once, so call with dry_run true first. Fields that are left out stay as they are; an empty string removes a value. A robots field set to false restricts; true inherits the site rule.', 'now-open-seo' ),
				'properties'  => $item + array(
					'values'  => array(
						'type'                 => 'object',
						'properties'           => $values,
						'additionalProperties' => false,
					),
					'dry_run' => array(
						'type'        => 'boolean',
						'default'     => false,
						'description' => __( 'Only show what would change; store nothing.', 'now-open-seo' ),
					),
				),
				'required'    => array( 'type', 'id', 'values' ),
				'annotations' => AbilitiesRegistrar::REPLACE,
				'permission'  => $can_edit,
				'execute'     => self::update_seo( ... ),
			),
			array(
				'name'        => 'list-content',
				'label'       => __( 'List content', 'now-open-seo' ),
				'description' => __( 'Published posts, pages and products with their final title, description, warnings and analysis score. With issue set, at most the first 1000 items are checked: total counts the matches among the total_scanned items, and has_more says whether another page of matches follows.', 'now-open-seo' ),
				'properties'  => array(
					'post_type' => array(
						'type'      => 'string',
						'maxLength' => 200,
					),
					'search'    => array(
						'type'        => 'string',
						'maxLength'   => 200,
						'description' => __( 'Words to look for, for example part of the title.', 'now-open-seo' ),
					),
					'issue'     => array(
						'type' => 'string',
						'enum' => self::ISSUES,
					),
				) + AbilitiesRegistrar::PAGING,
				'required'    => array(),
				'annotations' => AbilitiesRegistrar::READ,
				'permission'  => array( AbilitiesRegistrar::class, 'can_manage' ),
				'execute'     => self::list_content( ... ),
			),
		);
	}

	/**
	 * @param array<string,mixed> $input
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function get_seo( array $input ): array|\WP_Error {
		$context = PageContext::find( $input['type'], (int) $input['id'] );
		if ( null === $context ) {
			return self::not_found();
		}
		$manual = SeoMetaStore::get( $input['type'], (int) $input['id'] );
		$seo    = SeoReader::read( $context, $manual );
		$result = self::snapshot( $manual, $seo->to_array() );
		if ( $context->post ) {
			$result['analysis'] = PostAnalysis::of( PostContent::html( $context->post, current_user_can( 'edit_post', $context->post->ID ) ), $seo, $manual );
		}

		return $result;
	}

	/**
	 * @param array<string,mixed> $input
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function update_seo( array $input ): array|\WP_Error {
		$type    = $input['type'];
		$id      = (int) $input['id'];
		$context = PageContext::find( $type, $id );
		if ( null === $context ) {
			return self::not_found();
		}
		$values  = (array) $input['values'];
		$invalid = self::invalid_fields( $type, $id, $values );
		if ( $invalid ) {
			return ToolResult::error( 'invalid_param', __( 'Some values are not valid. Nothing was saved.', 'now-open-seo' ), array( 'fields' => $invalid ) );
		}
		$manual = SeoMetaStore::get( $type, $id );
		$before = self::snapshot( $manual, SeoReader::read( $context, $manual )->to_array() );
		if ( $input['dry_run'] ?? false ) {
			$manual = SeoMetaStore::draft( $type, $id, array_merge( $manual->to_array(), $values ) );
		} else {
			SeoMetaStore::save( $type, $id, $values );
			$manual = SeoMetaStore::get( $type, $id );
		}

		return array(
			'before' => $before,
			'after'  => self::snapshot( $manual, SeoReader::read( $context, $manual )->to_array() ),
		);
	}

	/**
	 * Fields with a value the store would drop, which would delete the stored one.
	 *
	 * @param array<string,mixed> $values
	 * @return string[]
	 */
	private static function invalid_fields( string $type, int $id, array $values ): array {
		return array_values(
			array_filter(
				array_intersect( SeoOverrides::TEXT, array_keys( $values ) ),
				// The item's own address is a valid canonical although nothing is stored for it, so only its form counts.
				static fn( string $field ): bool => '' !== $values[ $field ] && ( 'canonical' === $field
					? '' === Sanitize::url( $values[ $field ] )
					: null === SeoMetaStore::draft( $type, $id, array( $field => $values[ $field ] ) )->text( $field ) )
			)
		);
	}

	/**
	 * @param array<string,mixed> $input
	 * @return array<string,mixed>
	 */
	private static function list_content( array $input ): array {
		$page      = $input['page'] ?? 1;
		$per_page  = $input['per_page'] ?? 20;
		$post_type = $input['post_type'] ?? '';
		$search    = $input['search'] ?? '';
		$issue     = $input['issue'] ?? '';
		if ( '' === $issue ) {
			return ContentAudit::page( $page, $per_page, $post_type, $search );
		}

		// Issues are judged per page, so the database cannot filter or page them.
		$offset  = ( $page - 1 ) * $per_page;
		$items   = array();
		$total   = 0;
		$scanned = 0;
		for ( $batch = 1; $scanned < self::SCAN_LIMIT; ++$batch ) {
			$found    = ContentAudit::page( $batch, self::SCAN_BATCH, $post_type, $search )['items'];
			$scanned += count( $found );
			foreach ( $found as $item ) {
				if ( in_array( $issue, $item['issues'], true ) && ++$total > $offset && count( $items ) < $per_page ) {
					$items[] = $item;
				}
			}
			if ( count( $found ) < self::SCAN_BATCH ) {
				break;
			}
		}

		return array(
			'items'         => $items,
			'total'         => $total,
			'total_scanned' => $scanned,
			'has_more'      => $offset + $per_page < $total,
		);
	}

	/**
	 * @param array<string,mixed> $resolved
	 * @return array{manual:object,resolved:array<string,mixed>}
	 */
	private static function snapshot( SeoOverrides $manual, array $resolved ): array {
		return array(
			'manual'   => (object) $manual->to_array(),
			'resolved' => $resolved,
		);
	}

	private static function not_found(): \WP_Error {
		return ToolResult::error( 'not_found', __( 'This item no longer exists.', 'now-open-seo' ), array(), false, 404 );
	}
}
