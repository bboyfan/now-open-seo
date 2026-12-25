<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Crawl;

defined( 'ABSPATH' ) || exit;

/**
 * Site owners decide by intent: may AI assistants cite the site, and may AI
 * companies train on it. Crawler names stay here, so new bots need no migration.
 */
final class AiCrawlerPolicy {

	private const SEARCH = array( 'OAI-SearchBot', 'ChatGPT-User', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'Meta-ExternalFetcher', 'MistralAI-User' );

	private const TRAINING = array( 'GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'Meta-ExternalAgent', 'Bytespider', 'Amazonbot' );

	/**
	 * Only blocked groups are written: allowed crawlers already follow `User-agent: *`.
	 */
	public static function robots_rules( bool $allow_search, bool $allow_training ): string {
		$blocked = array_merge( $allow_search ? array() : self::SEARCH, $allow_training ? array() : self::TRAINING );
		if ( array() === $blocked ) {
			return '';
		}

		return implode( "\n", array_map( static fn( string $agent ): string => 'User-agent: ' . $agent, $blocked ) ) . "\nDisallow: /\n";
	}
}
