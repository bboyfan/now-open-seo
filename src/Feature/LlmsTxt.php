<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Data\TemplateVariables;

defined( 'ABSPATH' ) || exit;

/**
 * A Markdown index of public content for AI assistants (llmstxt.org).
 */
final class LlmsTxt {

	public const PATH = '/llms.txt';

	private const PER_TYPE = 50;

	public static function register(): void {
		VirtualFiles::add( self::PATH, 'text/plain', array( self::class, 'render' ) );
		PublicListCache::register();
	}

	public static function render(): string {
		if ( ! Settings::enabled( 'llms_enabled' ) || ! get_option( 'blog_public' ) ) {
			return '';
		}

		return PublicListCache::get( 'llms', static fn(): string => self::build() );
	}

	private static function build(): string {
		$site    = SeoReader::defaults();
		$tagline = trim( html_entity_decode( get_bloginfo( 'description' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$text    = '# ' . $site->site_name . "\n" . ( '' === $tagline ? '' : "\n> " . $tagline . "\n" );
		$intro   = Settings::text( 'llms_intro' );
		$text   .= '' === $intro ? '' : "\n" . $intro . "\n";

		foreach ( ContentTypes::post_types() as $type ) {
			if ( ! Settings::enabled( 'pt_' . $type->name . '_index' ) ) {
				continue;
			}
			$args  = (array) apply_filters(
				'now_open_seo_llms_query_args',
				array(
					'post_type'        => $type->name,
					'numberposts'      => self::PER_TYPE,
					'has_password'     => false,
					'suppress_filters' => false,
					'meta_query'       => SeoMetaStore::indexable_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				),
				$type->name
			);
			$posts = get_posts( $args );
			if ( ! $posts ) {
				continue;
			}
			$text .= "\n## " . $type->labels->name . "\n\n";
			foreach ( $posts as $post ) {
				$context = PageContext::for_post( $post );
				$title   = trim( preg_replace( '/[\r\n]+/', ' ', str_replace( array( '[', ']' ), array( '\[', '\]' ), TemplateVariables::title( $context ) ) ) ?? '' );
				$url     = str_replace( array( '(', ')' ), array( '%28', '%29' ), (string) get_permalink( $post ) );
				$summary = trim( preg_replace( '/[\r\n]+/', ' ', SeoReader::read( $context )->description ) ?? '' );
				$text   .= '- [' . $title . '](' . $url . ')' . ( '' === $summary ? '' : ': ' . $summary ) . "\n";
			}
		}

		return $text;
	}
}
