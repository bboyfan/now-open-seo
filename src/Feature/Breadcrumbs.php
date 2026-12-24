<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\BreadcrumbTrail;
use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\PrimaryTerm;

defined( 'ABSPATH' ) || exit;

/**
 * Visible breadcrumbs: the [now_open_seo_breadcrumbs] shortcode and the
 * now_open_seo_breadcrumbs() template function.
 */
final class Breadcrumbs {

	public static function register(): void {
		add_shortcode( 'now_open_seo_breadcrumbs', array( self::class, 'render' ) );
		add_filter( 'post_link_category', array( self::class, 'permalink_category' ), 10, 3 );
	}

	public static function render(): string {
		if ( ! did_action( 'wp' ) || is_admin() ) {
			return '';
		}
		$trail = BreadcrumbTrail::of( PageContext::current() );
		if ( count( $trail ) < 2 ) {
			return '';
		}
		$last  = array_key_last( $trail );
		$items = '';
		foreach ( $trail as $index => $item ) {
			$label  = esc_html( $item['name'] );
			$items .= '<li>' . match ( true ) {
				$index === $last      => '<span aria-current="page">' . $label . '</span>',
				null === $item['url'] => $label,
				default               => '<a href="' . esc_url( $item['url'] ) . '">' . $label . '</a>',
			} . '</li>';
		}

		wp_enqueue_style( 'now-open-seo-breadcrumbs', plugins_url( 'assets/breadcrumbs.css', NOW_OPEN_SEO_FILE ), array(), NOW_OPEN_SEO_VERSION );

		return '<nav class="now-open-seo-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumbs', 'now-open-seo' ) . '"><ol>' . $items . '</ol></nav>';
	}

	/**
	 * Use the editor's primary category in /%category%/ permalinks.
	 *
	 * @param \WP_Term   $category   Category WordPress picked.
	 * @param \WP_Term[] $categories Categories of the post.
	 */
	public static function permalink_category( \WP_Term $category, array $categories, \WP_Post $post ): \WP_Term {
		$primary = PrimaryTerm::of( $post );

		return $primary && in_array( $primary->term_id, wp_list_pluck( $categories, 'term_id' ), true ) ? $primary : $category;
	}
}
