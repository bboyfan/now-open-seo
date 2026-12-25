<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\TemplateVariables;
use NowOpenSeo\Domain\Analysis\ContentAnalyzer;

defined( 'ABSPATH' ) || exit;

/**
 * Shows what a title or description template makes of real content.
 */
final class TemplatePreview {

	/**
	 * @var array<string,?PageContext>
	 */
	private static array $samples = array();

	/**
	 * @param string $setting Setting ID the template belongs to, such as pt_post_title.
	 * @return ?string Null when the site has no content to try it on.
	 */
	public static function render( string $setting, string $template ): ?string {
		$context = self::sample( $setting );

		return null === $context ? null : TemplateVariables::render( $template, $context );
	}

	/**
	 * Rendered example and length check for one template setting.
	 *
	 * @return array{text:?string,length:?array{id:string,status:string,values:array<int,int|string>}}
	 */
	public static function preview( string $setting, string $template ): array {
		$text        = self::render( $setting, $template );
		$description = str_ends_with( $setting, '_description' );
		$lengths     = ContentAnalyzer::lengths( $description ? '' : (string) $text, $description ? (string) $text : '' );

		return array(
			'text'   => $text,
			'length' => null === $text ? null : $lengths[ $description ? 1 : 0 ],
		);
	}

	public static function reset(): void {
		self::$samples = array();
	}

	private static function sample( string $setting ): ?PageContext {
		$prefix = (string) preg_replace( '/_(title|description)$/', '', $setting );
		$key    = get_current_blog_id() . ':' . $prefix;
		if ( array_key_exists( $key, self::$samples ) ) {
			return self::$samples[ $key ];
		}
		list( $family, $name ) = array_pad( explode( '_', $prefix, 2 ), 2, '' );

		self::$samples[ $key ] = match ( $family ) {
			'home'     => self::home_context(),
			'pt'       => isset( ContentTypes::post_types()[ $name ] ) ? self::newest_post( $name ) : null,
			'tax'      => isset( ContentTypes::taxonomies()[ $name ] ) ? self::largest_term( $name ) : null,
			'archive'  => isset( ContentTypes::post_types()[ $name ] ) ? new PageContext( 'archive', post_type: $name ) : null,
			'author'   => new PageContext( 'author', user: wp_get_current_user() ),
			'notfound' => new PageContext( 'notfound' ),
			// Date and search titles need a request to describe.
			default    => null,
		};

		return self::$samples[ $key ];
	}

	private static function home_context(): PageContext {
		if ( 'page' === get_option( 'show_on_front' ) ) {
			$front = get_post( (int) get_option( 'page_on_front' ) );
			if ( $front instanceof \WP_Post ) {
				return PageContext::for_post( $front );
			}
		}

		return new PageContext( 'home', front: true, listing: true );
	}

	private static function newest_post( string $post_type ): ?PageContext {
		$posts = get_posts(
			array(
				'post_type'    => $post_type,
				'numberposts'  => 1,
				'has_password' => false,
			)
		);

		return $posts ? PageContext::for_post( $posts[0] ) : null;
	}

	private static function largest_term( string $taxonomy ): ?PageContext {
		$terms = get_terms(
			array(
				'taxonomy' => $taxonomy,
				'orderby'  => 'count',
				'order'    => 'DESC',
				'number'   => 1,
			)
		);

		return is_array( $terms ) && $terms ? PageContext::for_term( $terms[0] ) : null;
	}
}
