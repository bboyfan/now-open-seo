<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration;

use NowOpenSeo\Data\NotFoundStore;
use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\RedirectStore;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Analysis\ContentAnalyzer;
use NowOpenSeo\Domain\Meta\SeoOverrides;
use NowOpenSeo\Domain\Redirect\RedirectRule;
use NowOpenSeo\Feature\ContentAudit;
use NowOpenSeo\Integration\SearchConsole\SearchConsole;

defined( 'ABSPATH' ) || exit;

/**
 * What AI agents can do, registered with the WordPress Abilities API
 * (WordPress 6.9+). Every call runs with the permissions of the current user.
 * The `mcp_access` setting decides which abilities MCP clients see.
 */
final class Abilities {

	private const CATEGORY = 'now-open-seo';

	private const READ = array( 'readonly' => true );

	// Not marked idempotent: core would then expect the DELETE method over REST.
	private const REPLACE = array(
		'readonly'    => false,
		'destructive' => true,
	);

	private const DELETE = array(
		'readonly'    => false,
		'destructive' => true,
		'idempotent'  => true,
	);

	public static function register(): void {
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	/**
	 * @return string[]
	 */
	public static function mcp_names(): array {
		$public = array_filter( wp_get_abilities(), static fn( \WP_Ability $ability ): bool => self::CATEGORY === $ability->get_category() && true === ( $ability->get_meta()['mcp']['public'] ?? false ) );

		return array_values( array_map( static fn( \WP_Ability $ability ): string => $ability->get_name(), $public ) );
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
		$item      = array(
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
		$paging    = array(
			'page'     => array(
				'type'    => 'integer',
				'minimum' => 1,
				'default' => 1,
			),
			'per_page' => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 100,
				'default' => 20,
			),
		);
		$search    = array( 'search' => array( 'type' => 'string' ) );
		$can_edit  = static fn( mixed $input ): bool => is_array( $input ) && current_user_can( 'term' === ( $input['type'] ?? '' ) ? 'edit_term' : 'edit_post', (int) ( $input['id'] ?? 0 ) );
		$can_write = static fn(): bool => current_user_can( 'edit_posts' );
		$can_admin = static fn(): bool => current_user_can( 'manage_options' );

		self::add(
			'get-seo',
			__( 'Get SEO values', 'now-open-seo' ),
			__( 'Returns the manual SEO values of a post or term, the final values search engines see, and for posts the content analysis.', 'now-open-seo' ),
			$item,
			array( 'type', 'id' ),
			self::READ,
			$can_edit,
			static fn( array $input ): array|\WP_Error => self::describe( $input['type'], (int) $input['id'] )
		);
		self::add(
			'update-seo',
			__( 'Update SEO values', 'now-open-seo' ),
			__( 'Changes manual SEO values of a post or term. Published content changes at once. Fields that are left out stay as they are; an empty string removes a value. A robots field set to false restricts; true inherits the site rule.', 'now-open-seo' ),
			$item + array(
				'values' => array(
					'type'                 => 'object',
					'properties'           => array_fill_keys( SeoOverrides::TEXT, array( 'type' => 'string' ) ) + array_fill_keys( SeoOverrides::FLAGS, array( 'type' => 'boolean' ) ),
					'additionalProperties' => false,
				),
			),
			array( 'type', 'id', 'values' ),
			self::REPLACE,
			$can_edit,
			static function ( array $input ): array|\WP_Error {
				$id = (int) $input['id'];
				if ( null !== self::context( $input['type'], $id ) ) {
					SeoMetaStore::save( $input['type'], $id, (array) $input['values'] );
				}

				return self::describe( $input['type'], $id );
			}
		);
		self::add(
			'list-content',
			__( 'List content with SEO warnings', 'now-open-seo' ),
			__( 'Lists published content with its final title, description and warnings.', 'now-open-seo' ),
			array( 'post_type' => array( 'type' => 'string' ) ) + $paging,
			array(),
			self::READ,
			$can_write,
			static fn( array $input ): array => ContentAudit::page( $input['page'] ?? 1, $input['per_page'] ?? 20, $input['post_type'] ?? '' )
		);
		self::add(
			'list-redirects',
			__( 'List redirects', 'now-open-seo' ),
			__( 'Lists redirect rules, newest first.', 'now-open-seo' ),
			$search + $paging,
			array(),
			self::READ,
			$can_admin,
			static fn( array $input ): array => self::rows( RedirectStore::page( ...self::slice( $input ) ), array( 'id', 'status', 'enabled', 'hits' ) )
		);
		self::add(
			'save-redirect',
			__( 'Save a redirect', 'now-open-seo' ),
			__( 'Adds a redirect. A rule with the same source and match type is replaced. Statuses 410 and 451 need no target.', 'now-open-seo' ),
			array(
				'source' => array(
					'type'        => 'string',
					'description' => __( 'Path on this site, for example /old-page/, or a regular expression.', 'now-open-seo' ),
				),
				'target' => array(
					'type'        => 'string',
					'description' => __( 'Path on this site or a full URL.', 'now-open-seo' ),
				),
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
			array( 'source' ),
			self::REPLACE,
			$can_admin,
			static function ( array $input ): array|\WP_Error {
				$error = RedirectStore::save( new RedirectRule( $input['source'], $input['target'] ?? '', $input['status'] ?? 301, $input['match'] ?? 'exact' ) );

				/* translators: %s: error code. */
				return null === $error ? array( 'saved' => true ) : new \WP_Error( $error, sprintf( __( 'The redirect was not saved: %s', 'now-open-seo' ), $error ) );
			}
		);
		self::add(
			'delete-redirect',
			__( 'Delete a redirect', 'now-open-seo' ),
			__( 'Deletes a redirect rule by its ID.', 'now-open-seo' ),
			array( 'id' => array( 'type' => 'integer' ) ),
			array( 'id' ),
			self::DELETE,
			$can_admin,
			static function ( array $input ): array {
				RedirectStore::delete( array( $input['id'] ) );

				return array( 'deleted' => true );
			}
		);
		self::add(
			'list-not-found',
			__( 'List missing pages', 'now-open-seo' ),
			__( 'Lists addresses visitors requested that do not exist, most requested first.', 'now-open-seo' ),
			$search + $paging,
			array(),
			self::READ,
			$can_admin,
			static fn( array $input ): array => self::rows( NotFoundStore::page( ...self::slice( $input ) ), array( 'id', 'hits' ) )
		);
		self::add(
			'get-search-performance',
			__( 'Get search performance', 'now-open-seo' ),
			__( 'Returns clicks, impressions, top search terms and top pages from Google Search Console.', 'now-open-seo' ),
			array(
				'days' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 480,
					'default' => 28,
				),
			),
			array(),
			self::READ,
			$can_admin,
			static fn( array $input ): array|\WP_Error => SearchConsole::performance( $input['days'] ?? 28 )
		);
		self::add(
			'inspect-url',
			__( 'Inspect a URL in Google', 'now-open-seo' ),
			__( 'Returns the index status of an address of this site from Google Search Console.', 'now-open-seo' ),
			array( 'url' => array( 'type' => 'string' ) ),
			array( 'url' ),
			self::READ,
			$can_admin,
			static fn( array $input ): array|\WP_Error => SearchConsole::inspect( $input['url'] )
		);
	}

	/**
	 * @param array<string,array<string,mixed>> $properties
	 * @param string[]                          $required
	 * @param array<string,bool>                $annotations
	 */
	private static function add( string $name, string $label, string $description, array $properties, array $required, array $annotations, callable $permission, callable $execute ): void {
		$access = Settings::text( 'mcp_access' );
		$schema = array(
			'type'                 => 'object',
			'properties'           => $properties,
			'additionalProperties' => false,
		);

		wp_register_ability(
			self::CATEGORY . '/' . $name,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				// Without required fields, a call without any input is valid.
				'input_schema'        => $schema + ( $required ? array( 'required' => $required ) : array( 'default' => array() ) ),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => $execute,
				'permission_callback' => $permission,
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => $annotations,
					'mcp'          => array( 'public' => 'write' === $access || ( 'read' === $access && $annotations['readonly'] ) ),
				),
			)
		);
	}

	private static function context( string $type, int $id ): ?PageContext {
		$item = 'term' === $type ? get_term( $id ) : get_post( $id );

		return match ( true ) {
			$item instanceof \WP_Term => PageContext::for_term( $item ),
			$item instanceof \WP_Post => PageContext::for_post( $item ),
			default                   => null,
		};
	}

	/**
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function describe( string $type, int $id ): array|\WP_Error {
		$context = self::context( $type, $id );
		if ( null === $context ) {
			return new \WP_Error( 'not_found', __( 'This item no longer exists.', 'now-open-seo' ) );
		}
		$manual = SeoMetaStore::get( $type, $id );
		$seo    = SeoReader::read( $context );
		$result = array(
			'manual'   => (object) $manual->to_array(),
			'resolved' => $seo->to_array(),
		);
		if ( 'post' === $type ) {
			$result['analysis'] = ContentAnalyzer::analyze( $seo, get_post( $id )->post_content, $manual->keywords(), home_url() );
		}

		return $result;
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
