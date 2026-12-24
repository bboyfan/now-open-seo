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
	}

	public static function render(): string {
		if ( ! Settings::enabled( 'llms_enabled' ) || ! get_option( 'blog_public' ) ) {
			return '';
		}
		$site  = SeoReader::defaults();
		$text  = '# ' . $site->site_name . "\n\n> " . html_entity_decode( get_bloginfo( 'description' ), ENT_QUOTES, 'UTF-8' ) . "\n";
		$intro = Settings::text( 'llms_intro' );
		$text .= '' === $intro ? '' : "\n" . $intro . "\n";

		foreach ( ContentTypes::post_types() as $type ) {
			if ( ! Settings::enabled( 'pt_' . $type->name . '_index' ) ) {
				continue;
			}
			$posts = get_posts(
				array(
					'post_type'    => $type->name,
					'numberposts'  => self::PER_TYPE,
					'has_password' => false,
					'meta_query'   => SeoMetaStore::indexable_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				)
			);
			if ( ! $posts ) {
				continue;
			}
			$text .= "\n## " . $type->labels->name . "\n\n";
			foreach ( $posts as $post ) {
				$context = PageContext::for_post( $post );
				$title   = str_replace( array( '[', ']' ), array( '\[', '\]' ), TemplateVariables::title( $context ) );
				$summary = SeoReader::read( $context )->description;
				$text   .= '- [' . $title . '](' . get_permalink( $post ) . ')' . ( '' === $summary ? '' : ': ' . $summary ) . "\n";
			}
		}

		return $text;
	}
}
