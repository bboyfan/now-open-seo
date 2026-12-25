<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\BreadcrumbTrail;
use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\PrimaryTerm;
use NowOpenSeo\Integration\OtherSeoPlugin;

defined( 'ABSPATH' ) || exit;

/**
 * Visible breadcrumbs: the Breadcrumbs block, the [now_open_seo_breadcrumbs]
 * shortcode and the now_open_seo_breadcrumbs() template function.
 */
final class Breadcrumbs {

	public static function register(): void {
		add_action( 'init', array( self::class, 'register_block' ) );
		add_shortcode( 'now_open_seo_breadcrumbs', array( self::class, 'render' ) );
		if ( null === OtherSeoPlugin::active() ) {
			add_filter( 'post_link_category', array( self::class, 'permalink_category' ), 10, 3 );
		}
	}

	public static function register_block(): void {
		wp_register_style( 'now-open-seo-breadcrumbs', plugins_url( 'assets/breadcrumbs.css', NOW_OPEN_SEO_FILE ), array(), NOW_OPEN_SEO_VERSION );
		wp_register_script( 'now-open-seo-breadcrumbs-block', plugins_url( 'assets/blocks/breadcrumbs/editor.js', NOW_OPEN_SEO_FILE ), array( 'wp-blocks', 'wp-block-editor', 'wp-element', 'wp-i18n' ), NOW_OPEN_SEO_VERSION, true );
		wp_set_script_translations( 'now-open-seo-breadcrumbs-block', 'now-open-seo', dirname( NOW_OPEN_SEO_FILE ) . '/languages' );
		register_block_type( dirname( NOW_OPEN_SEO_FILE ) . '/assets/blocks/breadcrumbs', array( 'render_callback' => array( self::class, 'render_block' ) ) );
	}

	public static function render(): string {
		return self::markup( 'class="now-open-seo-breadcrumbs"' );
	}

	public static function render_block(): string {
		return self::markup( get_block_wrapper_attributes( array( 'class' => 'now-open-seo-breadcrumbs' ) ) );
	}

	/**
	 * @param string $attributes Escaped HTML attributes of the wrapper.
	 */
	private static function markup( string $attributes ): string {
		if ( ! did_action( 'wp' ) || is_admin() ) {
			return '';
		}
		$trail = array_values( array_filter( BreadcrumbTrail::of( PageContext::current() ), static fn( array $item ): bool => '' !== trim( $item['name'] ) ) );
		if ( count( $trail ) < 2 ) {
			return '';
		}
		$last  = array_key_last( $trail );
		$items = '';
		foreach ( $trail as $index => $item ) {
			$label  = esc_html( $item['name'] );
			$url    = null !== $item['url'] ? trim( $item['url'] ) : '';
			$items .= '<li>' . match ( true ) {
				$index === $last => '<span aria-current="page">' . $label . '</span>',
				'' === $url      => $label,
				default          => '<a href="' . esc_url( $url ) . '">' . $label . '</a>',
			} . '</li>';
		}

		wp_enqueue_style( 'now-open-seo-breadcrumbs' );

		return '<nav ' . $attributes . ' aria-label="' . esc_attr__( 'Breadcrumbs', 'now-open-seo' ) . '"><ol>' . $items . '</ol></nav>';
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
