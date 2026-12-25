<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Mcp;

use NowOpenSeo\Data\RateLimit;
use NowOpenSeo\Data\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Built-in stateless Streamable HTTP MCP server (`/wp-json/now-open-seo-mcp/v1`)
 * so clients can connect directly with OAuth 2.1 Bearer tokens or Application
 * Passwords without needing the separate MCP Adapter plugin.
 */
final class BuiltinServer {

	private const LATEST    = '2025-06-18';
	private const DEFAULT   = '2025-03-26';
	private const SUPPORTED = array( '2025-06-18', '2025-03-26', '2024-11-05' );

	private static ?string $granted_scope = null;

	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_route' ) );
		add_filter( 'rest_request_after_callbacks', array( self::class, 'add_auth_challenge' ), 10, 3 );
	}

	public static function is_enabled(): bool {
		return Settings::enabled( 'mcp_builtin_enabled' ) && 'off' !== McpSettings::access();
	}

	public static function register_route(): void {
		register_rest_route(
			OauthServer::ROUTE_NAMESPACE,
			'/v1',
			array(
				array(
					'methods'             => 'POST',
					'permission_callback' => array( self::class, 'check_permission' ),
					'callback'            => array( self::class, 'handle_post' ),
				),
				array(
					'methods'             => 'GET, DELETE',
					'permission_callback' => array( self::class, 'check_permission' ),
					'callback'            => static fn(): \WP_Error => new \WP_Error( 'method_not_allowed', 'Stateless MCP accepts POST only.', array( 'status' => 405 ) ),
				),
			)
		);
	}

	public static function check_permission( \WP_REST_Request $request ): bool|\WP_Error {
		self::$granted_scope = null;
		if ( ! self::is_enabled() ) {
			return new \WP_Error( 'now_open_seo_mcp_disabled', 'Built-in MCP server is disabled.', array( 'status' => 403 ) );
		}
		// DNS rebinding guard: validate Origin when sent.
		$origin = (string) $request->get_header( 'origin' );
		if ( '' !== $origin && ! self::origin_allowed( $origin ) ) {
			return new \WP_Error( 'now_open_seo_mcp_origin', 'Origin is not allowed.', array( 'status' => 403 ) );
		}
		$protocol = (string) $request->get_header( 'mcp-protocol-version' );
		if ( '' !== $protocol && 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $protocol ) ) {
			return new \WP_Error( 'now_open_seo_mcp_protocol', 'Invalid MCP-Protocol-Version header.', array( 'status' => 400 ) );
		}

		// 1. OAuth 2.1 Bearer token.
		$auth = (string) $request->get_header( 'authorization' );
		if ( str_starts_with( strtolower( trim( $auth ) ), 'bearer ' ) ) {
			$token = OauthServer::authenticate_bearer( $auth );
			if ( null === $token ) {
				return new \WP_Error( 'now_open_seo_mcp_unauthorized', 'Invalid or expired bearer token.', array( 'status' => 401 ) );
			}
			wp_set_current_user( $token['user_id'] );
			// Never let a previously issued full token exceed the current site-wide mcp_access floor.
			self::$granted_scope = 'write' === McpSettings::access() ? $token['scope'] : 'mcp.read';

			return current_user_can( 'edit_posts' )
				? true
				: new \WP_Error( 'now_open_seo_mcp_forbidden', 'User cannot access MCP.', array( 'status' => 403 ) );
		}

		// 2. Application Password Basic Auth (never browser cookie).
		if ( ! McpInit::can_connect() ) {
			return new \WP_Error(
				'now_open_seo_mcp_unauthorized',
				'Authenticate with an OAuth Bearer token or an Application Password.',
				array( 'status' => get_current_user_id() > 0 ? 403 : 401 )
			);
		}
		self::$granted_scope = 'write' === McpSettings::access() ? 'mcp' : 'mcp.read';

		return true;
	}

	public static function add_auth_challenge( mixed $response, array $handler, \WP_REST_Request $request ): mixed {
		if ( $request->get_route() === '/' . OauthServer::ROUTE_NAMESPACE . '/v1' ) {
			$data   = is_wp_error( $response ) ? $response->get_error_data() : null;
			$status = is_wp_error( $response )
				? (int) ( is_array( $data ) ? ( $data['status'] ?? 500 ) : 500 )
				: ( $response instanceof \WP_REST_Response ? $response->get_status() : 200 );
			if ( 401 === $status && OauthServer::is_enabled() ) {
				$rest = rest_ensure_response( $response );
				if ( is_wp_error( $rest ) ) {
					$rest = rest_convert_error_to_response( $rest );
				}
				$has_bearer = str_starts_with( strtolower( trim( (string) $request->get_header( 'authorization' ) ) ), 'bearer ' );
				$rest->header( 'WWW-Authenticate', OauthServer::www_authenticate( $has_bearer ? 'invalid_token' : '' ) );
				return $rest;
			}
		}

		return $response;
	}

	public static function handle_post( \WP_REST_Request $request ): \WP_REST_Response {
		$raw = trim( $request->get_body() );
		if ( '' === $raw ) {
			return self::rpc_error( null, -32700, 'Parse error' );
		}
		$msg = json_decode( $raw, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $msg ) || array() === $msg ) {
			return self::rpc_error( null, -32700, 'Parse error' );
		}
		// MCP 2025-06-18 rejects batch arrays.
		if ( array_is_list( $msg ) || ( $msg['jsonrpc'] ?? '' ) !== '2.0' ) {
			return self::rpc_error( null, -32600, 'Invalid Request' );
		}
		// Notifications and client JSON-RPC responses -> empty 202 Accepted.
		if ( ! array_key_exists( 'id', $msg ) || ( ! array_key_exists( 'method', $msg ) && ( array_key_exists( 'result', $msg ) || array_key_exists( 'error', $msg ) ) ) ) {
			return new \WP_REST_Response( null, 202 );
		}
		$id = $msg['id'];
		if ( ! is_string( $id ) && ! is_int( $id ) ) {
			return self::rpc_error( null, -32600, 'Invalid Request' );
		}
		if ( ! is_string( $msg['method'] ?? null ) || '' === $msg['method'] ) {
			return self::rpc_error( $id, -32600, 'Invalid Request' );
		}
		$method = $msg['method'];
		$params = is_array( $msg['params'] ?? null ) ? $msg['params'] : array();

		return match ( $method ) {
			'initialize' => self::rpc_result( $id, self::initialize( $params ) ),
			'ping'       => self::rpc_result( $id, new \stdClass() ),
			'tools/list' => self::rpc_result( $id, array( 'tools' => self::tools_list() ) ),
			'tools/call' => self::rpc_result( $id, self::call_tool( $params ) ),
			default      => self::rpc_error( $id, -32601, 'Method not found' ),
		};
	}

	/**
	 * @param array<string,mixed> $params
	 * @return array<string,mixed>
	 */
	private static function initialize( array $params ): array {
		$requested = (string) ( $params['protocolVersion'] ?? self::DEFAULT );
		$version   = in_array( $requested, self::SUPPORTED, true ) ? $requested : self::LATEST;

		return array(
			'protocolVersion' => $version,
			'capabilities'    => array(
				'tools' => array( 'listChanged' => false ),
			),
			'serverInfo'      => array(
				'name'    => 'now-open-seo',
				'title'   => 'NOW Open SEO',
				'version' => NOW_OPEN_SEO_VERSION,
			),
		);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function tools_list(): array {
		$read_only = 'mcp' !== self::$granted_scope;
		$list      = array();
		foreach ( AbilitiesRegistrar::tools() as $tool ) {
			$is_read = ! empty( $tool['annotations']['readonly'] );
			if ( $read_only && ! $is_read ) {
				continue;
			}
			$schema = array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => $tool['properties'] ? $tool['properties'] : new \stdClass(),
			);
			if ( $tool['required'] ) {
				$schema['required'] = $tool['required'];
			}
			$list[] = array(
				'name'        => AbilitiesRegistrar::CATEGORY . '-' . $tool['name'],
				'title'       => $tool['label'],
				'description' => $tool['description'],
				'inputSchema' => $schema,
				'annotations' => array(
					'readOnlyHint'    => $is_read,
					'destructiveHint' => ! empty( $tool['annotations']['destructive'] ),
					'idempotentHint'  => ! empty( $tool['annotations']['idempotent'] ),
				),
			);
		}

		return $list;
	}

	/**
	 * @param array<string,mixed> $params
	 * @return array<string,mixed>
	 */
	private static function call_tool( array $params ): array {
		if ( ! RateLimit::allow( 'mcp', 120, MINUTE_IN_SECONDS ) ) {
			return self::tool_error( ToolResult::error( 'rate_limited', 'Too many calls.', array(), true, 429 ) );
		}
		$name = (string) ( $params['name'] ?? '' );
		$args = is_array( $params['arguments'] ?? null ) ? $params['arguments'] : array();
		foreach ( AbilitiesRegistrar::tools() as $tool ) {
			if ( AbilitiesRegistrar::CATEGORY . '-' . $tool['name'] !== $name ) {
				continue;
			}
			$is_read = ! empty( $tool['annotations']['readonly'] );
			if ( ! $is_read && 'mcp' !== self::$granted_scope ) {
				return self::tool_error( ToolResult::error( 'forbidden', 'This token has read-only scope.', array(), false, 403 ) );
			}
			if ( ! ( $tool['permission'] )( $args ) ) {
				return self::tool_error( ToolResult::error( 'forbidden', 'You are not allowed to run this tool.', array(), false, 403 ) );
			}
			$schema = array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => $tool['properties'] ? $tool['properties'] : array(),
			);
			if ( $tool['required'] ) {
				$schema['required'] = $tool['required'];
			}
			$valid = rest_validate_value_from_schema( $args, $schema, $name );
			if ( is_wp_error( $valid ) ) {
				return self::tool_error( ToolResult::error( 'invalid_param', $valid->get_error_message() ) );
			}
			$result = ( $tool['execute'] )( $args );
			if ( is_wp_error( $result ) ) {
				return self::tool_error( $result );
			}
			$payload = ToolResult::success( $result );

			return array(
				'content'           => array(
					array(
						'type' => 'text',
						'text' => (string) wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
					),
				),
				'structuredContent' => $payload,
				'isError'           => false,
			);
		}

		return self::tool_error( ToolResult::error( 'not_found', 'Unknown tool.', array( 'name' => $name ), false, 404 ) );
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function tool_error( \WP_Error $error ): array {
		$formatted = ToolResult::format( $error );

		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => $formatted->get_error_message(),
				),
			),
			'isError' => true,
		);
	}

	private static function origin_allowed( string $origin ): bool {
		$norm = self::normalize_origin( $origin );
		if ( null === $norm ) {
			return false;
		}
		foreach ( array( home_url(), site_url() ) as $site ) {
			if ( $norm === self::normalize_origin( $site ) ) {
				return true;
			}
		}

		return false;
	}

	private static function normalize_origin( string $url ): ?string {
		$parsed = wp_parse_url( $url );
		if ( ! is_array( $parsed ) || empty( $parsed['scheme'] ) || empty( $parsed['host'] ) ) {
			return null;
		}
		$scheme = strtolower( (string) $parsed['scheme'] );
		$host   = strtolower( (string) $parsed['host'] );
		$port   = isset( $parsed['port'] ) ? (int) $parsed['port'] : null;
		if ( ( 'https' === $scheme && 443 === $port ) || ( 'http' === $scheme && 80 === $port ) ) {
			$port = null;
		}

		return $scheme . '://' . $host . ( null !== $port ? ':' . $port : '' );
	}

	private static function rpc_result( mixed $id, mixed $result ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => $result,
			),
			200
		);
	}

	private static function rpc_error( mixed $id, int $code, string $message ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'error'   => array(
					'code'    => $code,
					'message' => $message,
				),
			),
			200
		);
	}
}
