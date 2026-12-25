<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Mcp\Tools;

use NowOpenSeo\Data\NotFoundStore;
use NowOpenSeo\Data\RedirectStore;
use NowOpenSeo\Domain\Redirect\RedirectRule;
use NowOpenSeo\Mcp\AbilitiesRegistrar;
use NowOpenSeo\Mcp\ToolResult;

defined( 'ABSPATH' ) || exit;

/**
 * Redirect rules and the log of missing pages.
 */
final class RedirectTools {

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function definitions(): array {
		$search  = array(
			'search' => array(
				'type'      => 'string',
				'maxLength' => 200,
			),
		);
		$address = array(
			'type'      => 'string',
			'maxLength' => 2000,
		);

		return array(
			array(
				'name'        => 'list-redirects',
				'label'       => __( 'List redirects', 'now-open-seo' ),
				'description' => __( 'Redirect rules with their use counts.', 'now-open-seo' ),
				'properties'  => $search + AbilitiesRegistrar::PAGING,
				'required'    => array(),
				'annotations' => AbilitiesRegistrar::READ,
				'permission'  => array( AbilitiesRegistrar::class, 'can_manage' ),
				'execute'     => static fn( array $input ): array => self::rows( RedirectStore::page( ...self::slice( $input ) ), array( 'id', 'status', 'enabled', 'hits' ) ),
			),
			array(
				'name'        => 'save-redirect',
				'label'       => __( 'Save a redirect', 'now-open-seo' ),
				'description' => __( 'Creates a redirect, or replaces the rule with the same source. Use a path such as /old-page as source.', 'now-open-seo' ),
				'properties'  => array(
					'source' => $address,
					'target' => $address,
					'status' => array(
						'type'    => 'integer',
						'enum'    => RedirectRule::STATUSES,
						'default' => 301,
					),
					'match'  => array(
						'type'    => 'string',
						'enum'    => RedirectRule::MATCHES,
						'default' => 'exact',
					),
				),
				'required'    => array( 'source' ),
				'annotations' => AbilitiesRegistrar::REPLACE,
				'permission'  => array( AbilitiesRegistrar::class, 'can_manage' ),
				'execute'     => self::save( ... ),
			),
			array(
				'name'        => 'delete-redirect',
				'label'       => __( 'Delete a redirect', 'now-open-seo' ),
				'description' => __( 'Deletes a redirect rule by ID. Needs confirm true.', 'now-open-seo' ),
				'properties'  => array(
					'id'      => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'confirm' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'required'    => array( 'id' ),
				'annotations' => AbilitiesRegistrar::DELETE,
				'permission'  => array( AbilitiesRegistrar::class, 'can_manage' ),
				'execute'     => self::delete( ... ),
			),
			array(
				'name'        => 'list-not-found',
				'label'       => __( 'List missing pages', 'now-open-seo' ),
				'description' => __( 'Addresses visitors requested that do not exist, most visited first.', 'now-open-seo' ),
				'properties'  => $search + AbilitiesRegistrar::PAGING,
				'required'    => array(),
				'annotations' => AbilitiesRegistrar::READ,
				'permission'  => array( AbilitiesRegistrar::class, 'can_manage' ),
				'execute'     => static fn( array $input ): array => self::rows( NotFoundStore::page( ...self::slice( $input ) ), array( 'id', 'hits' ) ),
			),
		);
	}

	/**
	 * @param array<string,mixed> $input
	 * @return array{saved:bool}|\WP_Error
	 */
	private static function save( array $input ): array|\WP_Error {
		$error = RedirectStore::save( new RedirectRule( $input['source'], $input['target'] ?? '', $input['status'] ?? 301, $input['match'] ?? 'exact' ) );

		/* translators: %s: error code. */
		return null === $error ? array( 'saved' => true ) : ToolResult::error( $error, sprintf( __( 'The redirect is not usable: %s.', 'now-open-seo' ), $error ) );
	}

	/**
	 * @param array<string,mixed> $input
	 * @return array{deleted:bool}|\WP_Error
	 */
	private static function delete( array $input ): array|\WP_Error {
		$rule = RedirectStore::find( $input['id'] );
		if ( null === $rule ) {
			return ToolResult::error( 'not_found', __( 'This redirect does not exist.', 'now-open-seo' ), array(), false, 404 );
		}
		if ( true !== ( $input['confirm'] ?? false ) ) {
			return ToolResult::error(
				'confirmation_required',
				__( 'Show the user this redirect, then call again with confirm true.', 'now-open-seo' ),
				array(
					'source' => $rule->source,
					'target' => $rule->target,
					'status' => $rule->status,
				)
			);
		}
		RedirectStore::delete( array( $rule->id ) );

		return array( 'deleted' => true );
	}

	/**
	 * Search text, limit and offset of a list request.
	 *
	 * @param array<string,mixed> $input
	 * @return array{string,int,int}
	 */
	private static function slice( array $input ): array {
		$limit = $input['per_page'] ?? 20;

		return array( $input['search'] ?? '', $limit, ( ( $input['page'] ?? 1 ) - 1 ) * $limit );
	}

	/**
	 * Database rows as list items: numbers as numbers, without the lookup hash.
	 *
	 * @param array{rows:object[],total:int} $page
	 * @param string[]                       $numbers
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	private static function rows( array $page, array $numbers ): array {
		$items = array();
		foreach ( $page['rows'] as $row ) {
			$item = array_diff_key( (array) $row, array( 'source_hash' => 0, 'path_hash' => 0 ) );
			foreach ( $numbers as $name ) {
				$item[ $name ] = (int) $item[ $name ];
			}
			$items[] = $item;
		}

		return array(
			'items' => $items,
			'total' => $page['total'],
		);
	}
}
