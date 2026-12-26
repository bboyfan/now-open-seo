<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * The frame every screen of the plugin shares: header, navigation, notices and cards.
 */
final class Screen {

	/**
	 * @param string $current Page as used by Menu::url().
	 */
	public static function open( string $current, string $title, string $intro = '' ): void {
		echo '<div class="wrap now-open-seo"><header class="now-open-seo-header"><div class="now-admin-brand"><img width="60" height="25" src="' . esc_url( plugins_url( 'assets/now-admin/wordmark.svg', NOW_OPEN_SEO_FILE ) ) . '" alt="NOW"> Open SEO</div><nav aria-label="' . esc_attr__( 'SEO pages', 'now-open-seo' ) . '">';
		foreach ( Menu::pages() as $page => $label ) {
			printf( '<a href="%s"%s>%s</a>', esc_url( Menu::url( $page ) ), $page === $current ? ' aria-current="page"' : '', esc_html( $label ) );
		}
		echo '</nav></header><h1>' . esc_html( $title ) . '</h1>';
		if ( '' !== $intro ) {
			echo '<p class="now-open-seo-intro">' . esc_html( $intro ) . '</p>';
		}
		// WordPress moves notices behind this line.
		echo '<hr class="wp-header-end" />';
		settings_errors();
	}

	public static function close(): void {
		echo '</div>';
	}

	public static function open_card( string $title, string $help = '', string $attributes = '' ): void {
		echo '<section class="now-open-seo-box" ' . $attributes . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller.
		if ( '' !== $title ) {
			echo '<h2>' . esc_html( $title ) . '</h2>';
		}
		if ( '' !== $help ) {
			self::help( $help );
		}
	}

	public static function close_card(): void {
		echo '</section>';
	}

	/**
	 * @param string $html Text that may contain links and code.
	 */
	public static function help( string $html ): void {
		echo '<p class="now-open-seo-help">' . wp_kses( $html, array( 'code' => array(), 'a' => array( 'href' => array() ) ) ) . '</p>'; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}
}
