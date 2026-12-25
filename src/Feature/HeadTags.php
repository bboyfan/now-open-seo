<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\PrimaryTerm;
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

	private static bool $external_noindex = false;

	public static function register(): void {
		remove_action( 'wp_head', 'rel_canonical' );
		add_action( 'wp', array( self::class, 'reset' ), 0 );
		add_action( 'now_open_seo_context_reset', array( self::class, 'reset' ) );
		add_filter( 'pre_get_document_title', array( self::class, 'title' ), 20 );
		add_filter( 'wp_title', array( self::class, 'legacy_title' ), 20 );
		add_filter( 'wp_robots', array( self::class, 'robots' ), 999 );
		add_action( 'wp_head', array( self::class, 'print' ), 2 );
	}

	public static function reset(): void {
		self::$external_noindex = false;
	}

	public static function title( string $title ): string {
		if ( self::skip_request() ) {
			return $title;
		}
		$resolved = SeoReader::current()->title;

		return '' !== $resolved ? esc_html( $resolved ) : $title;
	}

	/**
	 * Fallback for classic themes that do not declare `title-tag` support.
	 */
	public static function legacy_title( string $title ): string {
		if ( current_theme_supports( 'title-tag' ) || self::skip_request() ) {
			return $title;
		}
		$resolved = SeoReader::current()->title;

		return '' !== $resolved ? esc_html( $resolved ) : $title;
	}

	/**
	 * Only adds restrictions: a noindex set by WordPress or WooCommerce stays.
	 *
	 * @param array<string,bool|string> $robots Directives collected so far.
	 * @return array<string,bool|string>
	 */
	public static function robots( array $robots ): array {
		self::$external_noindex = ! empty( $robots['noindex'] );
		if ( self::skip_request() ) {
			return $robots;
		}
		$seo   = SeoReader::current();
		$rules = $seo->robots;
		foreach ( $rules as $name => $allowed ) {
			if ( ! $allowed ) {
				$robots[ 'no' . $name ] = true;
				unset( $robots[ $name ] );
			}
		}
		if ( ! $rules['index'] || self::$external_noindex ) {
			// Previews and end dates mean nothing for a hidden page.
			unset( $robots['max-image-preview'], $robots['max-snippet'], $robots['max-video-preview'], $robots['unavailable_after'] );

			return $robots;
		}
		if ( ! $rules['imageindex'] ) {
			unset( $robots['max-image-preview'] );
		}

		return array_merge( $robots, $seo->limits );
	}

	public static function print(): void {
		if ( self::skip_request() ) {
			return;
		}
		$context = PageContext::current();
		$seo     = SeoReader::current();
		$indexed = $seo->robots['index'] && ! self::$external_noindex;

		// Google warns against emitting conflicting noindex + canonical signals.
		$print_canonical = '' !== $seo->canonical && ! is_preview() && ( $indexed || (bool) apply_filters( 'now_open_seo_canonical_on_noindex', false, $context ) );
		if ( $print_canonical ) {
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

		$url_keys = array( 'og:url', 'og:image', 'og:image:secure_url', 'twitter:image' );

		/**
		 * Filters head meta tags.
		 *
		 * @param array<int,array{0:string,1:string,2:?string}> $tags    Attribute (name or property), key and content.
		 * @param PageContext                                   $context Page being described.
		 */
		foreach ( apply_filters( 'now_open_seo_head_tags', $tags, $context ) as list( $attribute, $key, $content ) ) {
			if ( null !== $content && '' !== $content ) {
				$value = in_array( $key, $url_keys, true ) ? esc_url( $content ) : esc_attr( $content );
				if ( '' !== $value ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above, by the kind of value.
					printf( "<meta %s=\"%s\" content=\"%s\" />\n", 'property' === $attribute ? 'property' : 'name', esc_attr( $key ), $value );
				}
			}
		}
	}

	/**
	 * @return array<int,array{0:string,1:string,2:?string}>
	 */
	private static function social( PageContext $context ): array {
		$seo           = SeoReader::current();
		$post          = $context->post;
		$article_types = (array) apply_filters( 'now_open_seo_og_article_types', array( 'post' ) );
		$article       = $post && ! $context->front && ! $context->listing && in_array( $post->post_type, $article_types, true );
		$og_image      = $seo->og['image'];
		$image_info    = self::image_details( $og_image, $context );

		$tags = array(
			array( 'property', 'og:type', $article ? 'article' : 'website' ),
			array( 'property', 'og:site_name', SeoReader::defaults()->site_name ),
			array( 'property', 'og:locale', get_locale() ),
			array( 'property', 'og:title', $seo->og['title'] ),
			array( 'property', 'og:description', $seo->og['description'] ),
			array( 'property', 'og:url', $seo->canonical ),
			array( 'property', 'og:image', $og_image ),
			array( 'property', 'og:image:secure_url', is_string( $og_image ) && str_starts_with( $og_image, 'https://' ) ? $og_image : null ),
			array( 'property', 'og:image:width', $image_info['width'] ),
			array( 'property', 'og:image:height', $image_info['height'] ),
			array( 'property', 'og:image:alt', $image_info['alt'] ),
			array( 'property', 'article:published_time', $article ? get_post_time( 'c', true, $post ) : null ),
			array( 'property', 'article:modified_time', $article ? get_post_modified_time( 'c', true, $post ) : null ),
		);
		if ( $article && '' === $post->post_password ) {
			$section = PrimaryTerm::of( $post );
			if ( $section ) {
				$tags[] = array( 'property', 'article:section', html_entity_decode( $section->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			}
			$post_tags = get_the_terms( $post, 'post_tag' );
			if ( is_array( $post_tags ) ) {
				foreach ( array_slice( $post_tags, 0, 10 ) as $tag ) {
					$tags[] = array( 'property', 'article:tag', html_entity_decode( $tag->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				}
			}
		}

		return array_merge(
			$tags,
			array(
				array( 'property', 'fb:app_id', Settings::text( 'facebook_app_id' ) ),
				array( 'name', 'twitter:card', Settings::text( 'twitter_card' ) ),
				array( 'name', 'twitter:site', Settings::text( 'twitter_site' ) ),
				array( 'name', 'twitter:title', $seo->twitter['title'] ),
				array( 'name', 'twitter:description', $seo->twitter['description'] ),
				array( 'name', 'twitter:image', $seo->twitter['image'] ),
			)
		);
	}

	/**
	 * Resolve width, height and alt text for a local Media Library share image.
	 *
	 * @return array{width:?string,height:?string,alt:?string}
	 */
	private static function image_details( ?string $url, PageContext $context ): array {
		$empty = array(
			'width'  => null,
			'height' => null,
			'alt'    => null,
		);
		if ( null === $url || '' === $url ) {
			return $empty;
		}
		$id = 0;
		if ( $context->post && $url === get_the_post_thumbnail_url( $context->post, 'full' ) ) {
			$id = (int) get_post_thumbnail_id( $context->post );
		} elseif ( $context->term ) {
			$thumb = (int) get_term_meta( $context->term->term_id, 'thumbnail_id', true );
			if ( $thumb && $url === wp_get_attachment_image_url( $thumb, 'full' ) ) {
				$id = $thumb;
			}
		}
		if ( 0 === $id && str_starts_with( $url, home_url( '/' ) ) ) {
			// The lookup is an uncached query and would run on every view of the page.
			$key   = 'now_open_seo_image_id_' . md5( $url );
			$found = get_transient( $key );
			if ( false === $found ) {
				$found = attachment_url_to_postid( $url );
				set_transient( $key, $found, DAY_IN_SECONDS );
			}
			$id = (int) $found;
		}
		if ( 0 === $id ) {
			return $empty;
		}
		$meta = wp_get_attachment_metadata( $id );
		$alt  = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );

		return array(
			'width'  => ! empty( $meta['width'] ) ? (string) $meta['width'] : null,
			'height' => ! empty( $meta['height'] ) ? (string) $meta['height'] : null,
			'alt'    => '' !== $alt ? $alt : null,
		);
	}

	private static function skip_request(): bool {
		$pagenow = $GLOBALS['pagenow'] ?? '';

		return is_admin() || is_embed() || in_array( $pagenow, array( 'wp-login.php', 'wp-register.php' ), true );
	}
}
