<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\Database;
use NowOpenSeo\Data\NotFoundStore;
use NowOpenSeo\Data\Settings;

defined( 'ABSPATH' ) || exit;

final class NotFoundLog {

	private const IGNORE_PATHS = '#(?:/\.env|/\.git(?:/|$)|/wp-login\.php|/xmlrpc\.php|\.(?:php|phtml|map|sql|bak|zip|tar|gz|rar|ico)$|/apple-touch-icon)#i';

	private const BOT_AGENTS = '/(?:bot|crawl|spider|slurp|mediapartners|facebookexternalhit|bytespider|ahrefs|semrush|mj12bot|dotbot|petalbot|yandex|bingpreview|curl|wget|python-requests|go-http-client|libwww-perl|scanner|nikto|sqlmap|masscan)/i';

	public static function register(): void {
		// After every redirect had its chance.
		add_action( 'template_redirect', array( self::class, 'record' ), 99 );
		add_action( Database::DAILY_EVENT, static fn() => NotFoundStore::prune( (int) Settings::text( 'log_404_days' ) ) );
	}

	public static function record(): void {
		if ( ! is_404() || Redirects::is_gone() || ! Settings::enabled( 'log_404' ) ) {
			return;
		}
		$path = Request::path();
		if ( self::should_ignore( $path ) ) {
			return;
		}
		NotFoundStore::record( $path, (string) wp_get_raw_referer() );
	}

	private static function should_ignore( string $path ): bool {
		$ua     = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$ignore = 1 === preg_match( self::IGNORE_PATHS, $path ) || ( '' !== $ua && 1 === preg_match( self::BOT_AGENTS, $ua ) );

		/**
		 * Filters whether a 404 request should be skipped from the 404 log.
		 *
		 * @param bool   $ignore True to skip recording.
		 * @param string $path   Request path.
		 * @param string $ua     User-Agent header.
		 */
		return (bool) apply_filters( 'now_open_seo_log_404_ignore', $ignore, $path, $ua );
	}
}
