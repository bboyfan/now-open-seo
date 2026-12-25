<?php
/**
 * Plugin Name:       NOW Open SEO
 * Plugin URI:        https://github.com/bboyfan/now-open-seo
 * Description:       Titles, social cards, structured data, sitemaps, redirects, IndexNow and product feeds. No upsells, no tracking.
 * Version:           0.3.0
 * Requires at least: 6.7
 * Requires PHP:      8.1
 * Author:            WENSZU
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       now-open-seo
 * Domain Path:       /languages
 *
 * Copyright (C) 2026 WENSZU.
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * @package NowOpenSeo
 */

defined( 'ABSPATH' ) || exit;

define( 'NOW_OPEN_SEO_VERSION', '0.3.0' );
define( 'NOW_OPEN_SEO_FILE', __FILE__ );

spl_autoload_register(
	static function ( string $class_name ): void {
		if ( str_starts_with( $class_name, 'NowOpenSeo\\' ) ) {
			$path = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, 11 ) ) . '.php';
			if ( is_file( $path ) ) {
				require $path;
			}
		}
	}
);

register_activation_hook( __FILE__, array( \NowOpenSeo\Data\Database::class, 'install' ) );
register_deactivation_hook( __FILE__, array( \NowOpenSeo\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \NowOpenSeo\Plugin::class, 'boot' ) );

/**
 * Print the breadcrumb trail from a theme template.
 */
function now_open_seo_breadcrumbs(): void {
	// The renderer escapes every label and URL.
	echo \NowOpenSeo\Feature\Breadcrumbs::render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
