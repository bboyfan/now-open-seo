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
		$parts = array(
			trim( $output ),
			trim( AiCrawlerPolicy::robots_rules( Settings::enabled( 'ai_search' ), Settings::enabled( 'ai_training' ) ) ),
			Settings::text( 'robots_extra' ),
			NewsSitemap::is_enabled() ? 'Sitemap: ' . home_url( NewsSitemap::PATH ) : '',
		);

		return implode( "\n\n", array_filter( $parts, 'strlen' ) ) . "\n";
	}
}
