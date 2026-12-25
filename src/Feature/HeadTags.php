<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Data\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Title, robots, canonical, description, Open Graph and X card tags.
 */
final class HeadTags {

	private const VERIFICATION = array(
		'verify_google'    => 'google-site-verification',
		'verify_bing'      => 'msvalidate.01',
		'verify_yandex'    => 'yandex-verification',
		'verify_baidu'     => 'baidu-site-verification',
		'verify_naver'     => 'naver-site-verification',
		'verify_pinterest' => 'p:domain_verify',
		'verify_facebook'  => 'facebook-domain-verification',
	);

	public static function register(): void {
		remove_action( 'wp_head', 'rel_canonical' );
		add_filter( 'pre_get_document_title', array( self::class, 'title' ), 20 );
		add_filter( 'wp_robots', array( self::class, 'robots' ), 20 );
		add_action( 'wp_head', array( self::class, 'print' ), 1 );
	}

	public static function title( string $title ): string {
		return esc_html( SeoReader::current()->title ) ?: $title;
	}

	/**
	 * Only adds restrictions: a noindex set by WordPress or WooCommerce stays.
	 *
	 * @param array<string,bool|string> $robots Directives collected so far.
	 * @return array<string,bool|string>
	 */
	public static function robots( array $robots ): array {
		$rules = SeoReader::current()->robots;
		foreach ( $rules as $name => $allowed ) {
			if ( ! $allowed ) {
				$robots[ 'no' . $name ] = true;
				unset( $robots[ $name ] );
			}
		}
		if ( ! $rules['index'] ) {
			// Previews and end dates mean nothing for a hidden page.
			unset( $robots['max-image-preview'] );

			return $robots;
		}
		if ( ! $rules['imageindex'] ) {
			unset( $robots['max-image-preview'] );
		}

		return array_merge( $robots, SeoReader::current()->limits );
	}

	public static function print(): void {
		$context = PageContext::current();
		$seo     = SeoReader::current();

		if ( '' !== $seo->canonical ) {
			printf( "<link rel=\"canonical\" href=\"%s\" />\n", esc_url( $seo->canonical ) );
		}
		$tags = array( array( 'name', 'description', $seo->description ) );
		if ( $context->front ) {
			foreach ( self::VERIFICATION as $setting => $name ) {
				$tags[] = array( 'name', $name, Settings::text( $setting ) );
			}
		}
		if ( Settings::enabled( 'social_enabled' ) && 'notfound' !== $context->kind ) {
			$tags = array_merge( $tags, self::social( $context ) );
		}

		/**
		 * Filters head meta tags.
		 *
		 * @param array<int,array{0:string,1:string,2:?string}> $tags    Attribute (name or property), key and content.
		 * @param PageContext                                   $context Page being described.
		 */
		foreach ( apply_filters( 'now_open_seo_head_tags', $tags, $context ) as list( $attribute, $key, $content ) ) {
			if ( null !== $content && '' !== $content ) {
				printf( "<meta %s=\"%s\" content=\"%s\" />\n", 'property' === $attribute ? 'property' : 'name', esc_attr( $key ), esc_attr( $content ) );
			}
		}
	}

	/**
	 * @return array<int,array{0:string,1:string,2:?string}>
	 */
	private static function social( PageContext $context ): array {
		$seo     = SeoReader::current();
		$post    = $context->post;
		$article = $post && ! $context->front && ! $context->listing && 'page' !== $post->post_type;
		$image   = $post && $seo->og['image'] === get_the_post_thumbnail_url( $post, 'full' ) ? wp_get_attachment_metadata( (int) get_post_thumbnail_id( $post ) ) : array();

		return array(
			array( 'property', 'og:type', $article ? 'article' : 'website' ),
			array( 'property', 'og:site_name', SeoReader::defaults()->site_name ),
			array( 'property', 'og:locale', get_locale() ),
			array( 'property', 'og:title', $seo->og['title'] ),
			array( 'property', 'og:description', $seo->og['description'] ),
			array( 'property', 'og:url', $seo->canonical ),
			array( 'property', 'og:image', $seo->og['image'] ),
			array( 'property', 'og:image:width', (string) ( $image['width'] ?? '' ) ),
			array( 'property', 'og:image:height', (string) ( $image['height'] ?? '' ) ),
			array( 'property', 'article:published_time', $article ? get_post_time( 'c', true, $post ) : null ),
			array( 'property', 'article:modified_time', $article ? get_post_modified_time( 'c', true, $post ) : null ),
			array( 'property', 'fb:app_id', Settings::text( 'facebook_app_id' ) ),
			array( 'name', 'twitter:card', Settings::text( 'twitter_card' ) ),
			array( 'name', 'twitter:site', Settings::text( 'twitter_site' ) ),
			array( 'name', 'twitter:title', $seo->twitter['title'] ),
			array( 'name', 'twitter:description', $seo->twitter['description'] ),
			array( 'name', 'twitter:image', $seo->twitter['image'] ),
		);
	}
}
