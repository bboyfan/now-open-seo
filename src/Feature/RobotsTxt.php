<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Crawl\AiCrawlerPolicy;

defined( 'ABSPATH' ) || exit;

/**
 * Extends the robots.txt WordPress generates. A physical file takes precedence.
 */
final class RobotsTxt {

	public static function register(): void {
		add_filter( 'robots_txt', array( self::class, 'extend' ), 20, 2 );
	}

	public static function extend( string $output, mixed $public ): string {
		if ( ! $public ) {
			return $output;
		}
		$extra = trim( Settings::text( 'robots_extra' ) );
		// Ensure bare Disallow/Allow lines belong to User-agent: * rather than an AI bot group or Sitemap block.
		if ( '' !== $extra && ! preg_match( '/^(?:user-agent|sitemap)\s*:/i', $extra ) ) {
			$extra = "User-agent: *\n" . $extra;
		}
		$parts = array(
			trim( $output ),
			$extra,
			trim( AiCrawlerPolicy::robots_rules( Settings::enabled( 'ai_search' ), Settings::enabled( 'ai_training' ) ) ),
			NewsSitemap::is_enabled() ? 'Sitemap: ' . home_url( NewsSitemap::PATH ) : '',
		);

		return implode( "\n\n", array_filter( $parts, 'strlen' ) ) . "\n";
	}
}
