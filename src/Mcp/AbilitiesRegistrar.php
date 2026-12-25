<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Mcp;

use NowOpenSeo\Data\RateLimit;

defined( 'ABSPATH' ) || exit;

/**
 * Registers every tool as a WordPress ability. Calls run with the permissions
 * of the current user; the `mcp_access` setting decides which tools MCP clients
 * see and whether anything may be changed.
 *
 * A tool is an array with name, label, description, properties, required,
 * annotations, permission and execute.
 */
final class AbilitiesRegistrar {

	public const CATEGORY = 'now-open-seo';

	public const READ = array( 'readonly' => true );

	// Not marked idempotent: core would then expect the DELETE method over REST.
	public const REPLACE = array(
		'readonly'    => false,
		'destructive' => true,
	);

	public const DELETE = array(
		'readonly'    => false,
		'destructive' => true,
		'idempotent'  => true,
	);

	public const PAGING = array(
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

	private const CALLS_PER_MINUTE = 120;

	public static function register(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$access = McpSettings::access();
		foreach ( self::tools() as $tool ) {
			$schema = array(
				'type'                 => 'object',
				'additionalProperties' => false,
			);
			// An empty list would be published as a JSON array.
			if ( $tool['properties'] ) {
				$schema['properties'] = $tool['properties'];
			}

			wp_register_ability(
				self::CATEGORY . '/' . $tool['name'],
				array(
					'label'               => $tool['label'],
					'description'         => $tool['description'],
					'category'            => self::CATEGORY,
					// Without required fields, a call without any input is valid.
					'input_schema'        => $schema + ( $tool['required'] ? array( 'required' => $tool['required'] ) : array( 'default' => array() ) ),
					'output_schema'       => array( 'type' => 'object' ),
					'execute_callback'    => self::execute( $tool['execute'] ),
					'permission_callback' => self::permission( $tool['permission'], $tool['annotations']['readonly'] ),
					'meta'                => array(
						'show_in_rest' => 'off' !== $access,
						'annotations'  => $tool['annotations'],
						'mcp'          => array( 'public' => self::is_public( $tool['annotations'], $access ) ),
					),
				)
			);
		}

		// Core checks the input before a tool runs; its errors take the same shape.
		add_filter( 'wp_ability_validate_input', array( self::class, 'invalid_input' ), 10, 3 );
	}

	/**
	 * Permission of the tools that are for administrators.
	 */
	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * @return string[] Abilities that MCP clients may use with the current access.
	 */
	public static function names(): array {
		$access = McpSettings::access();
		$names  = array();
		foreach ( self::tools() as $tool ) {
			if ( self::is_public( $tool['annotations'], $access ) ) {
				$names[] = self::CATEGORY . '/' . $tool['name'];
			}
		}

		return $names;
	}

	public static function invalid_input( mixed $valid, mixed $input, string $name ): mixed {
		if ( ! is_wp_error( $valid ) || ! str_starts_with( $name, self::CATEGORY . '/' ) ) {
			return $valid;
		}

		return ToolResult::format( ToolResult::error( 'invalid_param', $valid->get_error_message() ) );
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function tools(): array {
		return array_merge(
			Tools\ContextTools::definitions(),
			Tools\ContentTools::definitions(),
			Tools\TermTools::definitions(),
			Tools\SettingsTools::definitions(),
			Tools\RedirectTools::definitions(),
			Tools\SearchTools::definitions()
		);
	}

	/**
	 * @param array<string,bool> $annotations
	 */
	private static function is_public( array $annotations, string $access ): bool {
		return 'write' === $access || ( 'read' === $access && $annotations['readonly'] );
	}

	private static function permission( callable $permission, bool $readonly ): \Closure {
		return static fn( mixed $input = null ): bool => ( $readonly || 'write' === McpSettings::access() ) && $permission( $input );
	}

	private static function execute( callable $execute ): \Closure {
		return static function ( mixed $input = null ) use ( $execute ): array|\WP_Error {
			if ( ! RateLimit::allow( 'mcp', self::CALLS_PER_MINUTE, MINUTE_IN_SECONDS ) ) {
				return ToolResult::format( ToolResult::error( 'rate_limited', __( 'Too many calls. Wait a minute and try again.', 'now-open-seo' ), array(), true, 429 ) );
			}
			$result = $execute( is_array( $input ) ? $input : array() );

			return is_wp_error( $result ) ? ToolResult::format( $result ) : ToolResult::success( $result );
		};
	}
}
