<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

defined( 'ABSPATH' ) || exit;

/**
 * Serves generated files such as /llms.txt at their exact path. Matching the
 * path directly needs no rewrite rules, so nothing has to be flushed.
 */
final class VirtualFiles {

	/**
	 * @var array<string,array{type:string,render:callable():string}>
	 */
	private static array $files = array();

	public static function register(): void {
		add_action( 'parse_request', array( self::class, 'serve' ), 0 );
	}

	/**
	 * @param string            $path   Path below the home URL, such as "/llms.txt".
	 * @param string            $type   Content type.
	 * @param callable():string $render Returns the whole body, or '' for "not found".
	 */
	public static function add( string $path, string $type, callable $render ): void {
		self::$files[ $path ] = compact( 'type', 'render' );
	}

	public static function serve(): void {
		$file = self::$files[ Request::path() ] ?? null;
		if ( null === $file ) {
			return;
		}
		$body = ( $file['render'] )();
		if ( '' === $body ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: ' . $file['type'] . '; charset=utf-8' );
		header( 'Content-Length: ' . strlen( $body ) );
		header( 'Cache-Control: public, max-age=0, s-maxage=300' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex' );
		if ( 'HEAD' !== strtoupper( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderers escape for their own format (plain text or XML).
		}
		exit;
	}
}
