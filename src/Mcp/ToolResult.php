<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * The shape of every tool answer.
 */
final class ToolResult {

	public const SCHEMA_VERSION = '1';

	/**
	 * @param array<string,mixed> $details Field, refused values or what would change.
	 */
	public static function error( string $code, string $message, array $details = array(), bool $retryable = false, int $status = 400 ): \WP_Error {
		return new \WP_Error(
			$code,
			$message,
			array(
				'status'    => $status,
				'retryable' => $retryable,
				'details'   => $details,
			)
		);
	}

	/**
	 * The MCP Adapter forwards only the message, so the message carries every field.
	 */
	public static function format( \WP_Error $error ): \WP_Error {
		$raw     = $error->get_error_data();
		$data    = is_array( $raw ) ? $raw : array();
		$message = wp_json_encode(
			array(
				'error' => array(
					'code'      => $error->get_error_code(),
					'message'   => $error->get_error_message(),
					'retryable' => ! empty( $data['retryable'] ),
					'details'   => (object) ( $data['details'] ?? array_diff_key( $data, array( 'status' => true, 'retryable' => true ) ) ),
				),
			),
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);

		return false === $message ? $error : new \WP_Error( $error->get_error_code(), $message, $error->get_error_data() );
	}

	/**
	 * @param array<string,mixed> $result
	 * @return array<string,mixed>
	 */
	public static function success( array $result ): array {
		$result['meta'] = array( 'schema_version' => self::SCHEMA_VERSION );

		return $result;
	}
}
