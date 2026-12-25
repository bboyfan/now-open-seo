<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Data\ContentTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Every published page with its search result, problems and an editor in place.
 */
final class ContentPage {

	public static function render(): void {
		self::enqueue();
		Screen::open( 'content', __( 'Content', 'now-open-seo' ), __( 'How each page appears in search results and what to improve. Changes are saved at once and do not touch the content itself.', 'now-open-seo' ) );
		echo '<div id="now-open-seo-content"><p class="now-open-seo-loading">' . esc_html__( 'Loading…', 'now-open-seo' ) . '</p></div>';
		Screen::close();
	}

	/**
	 * Scripts for the content list and the summary on the overview.
	 */
	public static function enqueue(): void {
		EditorPanel::enqueue();
		wp_enqueue_script( 'now-open-seo-content', plugins_url( 'assets/content.js', NOW_OPEN_SEO_FILE ), array( 'now-open-seo-panel', 'wp-url' ), NOW_OPEN_SEO_VERSION, true );
		wp_set_script_translations( 'now-open-seo-content', 'now-open-seo', dirname( NOW_OPEN_SEO_FILE ) . '/languages' );
		$types = array_map( static fn( object $type ): string => $type->labels->name, ContentTypes::post_types() + ContentTypes::taxonomies() );
		wp_add_inline_script(
			'now-open-seo-content',
			'window.nowOpenSeoContent = ' . wp_json_encode(
				array(
					'types' => $types,
					'url'   => Menu::url( 'content' ),
				)
			) . ';',
			'before'
		);
	}
}
