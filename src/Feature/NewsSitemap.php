<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Xml;

defined( 'ABSPATH' ) || exit;

/**
 * Google News sitemap: posts published in the last two days.
 */
final class NewsSitemap {

	public const PATH = '/news-sitemap.xml';

	public static function register(): void {
		VirtualFiles::add( self::PATH, 'application/xml', array( self::class, 'render' ) );
	}

	public static function is_enabled(): bool {
		return Settings::enabled( 'news_enabled' ) && Settings::enabled( 'pt_post_index' ) && get_option( 'blog_public' );
	}

	public static function render(): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		$args  = (array) apply_filters(
			'now_open_seo_news_sitemap_query_args',
			array(
				'post_type'              => 'post',
				'numberposts'            => 1000,
				'has_password'           => false,
				'suppress_filters'       => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'date_query'             => array(
					array(
						'column' => 'post_date_gmt',
						// Relative dates would be read as site time.
						'after'  => gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ),
					),
				),
				'meta_query'             => SeoMetaStore::indexable_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);
		$posts    = get_posts( $args );
		$name     = trim( Settings::text( 'news_name' ) ?: SeoReader::defaults()->site_name );
		$language = strtolower( get_bloginfo( 'language' ) );
		// Google expects a two-letter code, except for Chinese.
		$language = str_starts_with( $language, 'zh' ) ? ( preg_match( '/tw|hk|hant/', $language ) ? 'zh-tw' : 'zh-cn' ) : substr( $language, 0, 2 );

		$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";
		if ( '' !== $name ) {
			foreach ( $posts as $post ) {
				$title = trim( html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				$loc   = get_permalink( $post );
				if ( '' === $title || ! is_string( $loc ) || '' === $loc ) {
					continue;
				}
				$xml .= "<url>\n" . Xml::element( 'loc', $loc ) . "<news:news>\n<news:publication>\n"
					. Xml::element( 'news:name', $name ) . Xml::element( 'news:language', $language ) . "</news:publication>\n"
					. Xml::element( 'news:publication_date', (string) get_post_time( 'c', true, $post ) )
					. Xml::element( 'news:title', $title )
					. "</news:news>\n</url>\n";
			}
		}

		return $xml . "</urlset>\n";
	}
}
