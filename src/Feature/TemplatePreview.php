<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\TemplateVariables;

defined( 'ABSPATH' ) || exit;

/**
 * Shows what a title or description template makes of real content.
 */
final class TemplatePreview {

	/**
	 * @param string $setting Setting ID the template belongs to, such as pt_post_title.
	 * @return ?string Null when the site has no content to try it on.
	 */
	public static function render( string $setting, string $template ): ?string {
		$context = self::sample( $setting );

		return null === $context ? null : TemplateVariables::render( $template, $context );
	}

	private static function sample( string $setting ): ?PageContext {
		static $samples = array();
		$prefix = (string) preg_replace( '/_(title|description)$/', '', $setting );
		if ( array_key_exists( $prefix, $samples ) ) {
			return $samples[ $prefix ];
		}
		list( $family, $name ) = array_pad( explode( '_', $prefix, 2 ), 2, '' );

		$samples[ $prefix ] = match ( $family ) {
			'home'     => new PageContext( 'home' ),
			'pt'       => self::newest_post( $name ),
			'tax'      => self::largest_term( $name ),
			'archive'  => new PageContext( 'archive', post_type: $name ),
			'author'   => new PageContext( 'author', user: wp_get_current_user() ),
			'notfound' => new PageContext( 'notfound' ),
			// Date and search titles need a request to describe.
			default    => null,
		};

		return $samples[ $prefix ];
	}

	private static function newest_post( string $post_type ): ?PageContext {
		$posts = get_posts(
			array(
				'post_type'   => $post_type,
				'numberposts' => 1,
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
