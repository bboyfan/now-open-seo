<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

defined( 'ABSPATH' ) || exit;

/**
 * Google favorites button (formerly Preferred Sources): Gutenberg block
 * `now-open-seo/preferred-source` and shortcode `[now_open_seo_preferred_source]`.
 *
 * @link https://developers.google.com/search/docs/appearance/favorites
 */
final class PreferredSource {

	private const MODES  = array( 'link', 'custom', 'google' );
	private const THEMES = array( 'light', 'dark' );

	private static bool $style_printed = false;

	public static function register(): void {
		add_action( 'init', array( self::class, 'register_block' ) );
		add_shortcode( 'now_open_seo_preferred_source', array( self::class, 'render_shortcode' ) );
	}

	public static function register_block(): void {
		wp_register_script(
			'now-open-seo-preferred-source-block',
			plugins_url( 'assets/blocks/preferred-source/editor.js', NOW_OPEN_SEO_FILE ),
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n' ),
			NOW_OPEN_SEO_VERSION,
			true
		);
		wp_set_script_translations( 'now-open-seo-preferred-source-block', 'now-open-seo', dirname( NOW_OPEN_SEO_FILE ) . '/languages' );
		wp_register_script(
			'now-open-seo-preferred-source-view',
			plugins_url( 'assets/preferred-source.js', NOW_OPEN_SEO_FILE ),
			array(),
			NOW_OPEN_SEO_VERSION,
			true
		);
		register_block_type(
			dirname( NOW_OPEN_SEO_FILE ) . '/assets/blocks/preferred-source',
			array(
				'render_callback' => array( self::class, 'render_block' ),
			)
		);
	}

	/**
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	public static function render_block( array $attributes = array() ): string {
		$args = array(
			'label'  => (string) ( $attributes['label'] ?? '' ),
			'domain' => (string) ( $attributes['domain'] ?? '' ),
			'icon'   => ! array_key_exists( 'showIcon', $attributes ) || (bool) $attributes['showIcon'],
			'mode'   => (string) ( $attributes['mode'] ?? 'link' ),
			'theme'  => (string) ( $attributes['theme'] ?? 'light' ),
			'lang'   => (string) ( $attributes['lang'] ?? '' ),
		);

		return self::markup( $args, get_block_wrapper_attributes( array( 'class' => 'now-open-seo-preferred-source' ) ) );
	}

	/**
	 * @param array<string,string>|string $atts Shortcode attributes.
	 */
	public static function render_shortcode( array|string $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'label'  => '',
				'domain' => '',
				'icon'   => 'true',
				'mode'   => 'link',
				'theme'  => 'light',
				'lang'   => '',
			),
			$atts,
			'now_open_seo_preferred_source'
		);
		$atts['icon'] = filter_var( $atts['icon'], FILTER_VALIDATE_BOOLEAN );

		return self::markup( $atts, 'class="now-open-seo-preferred-source"' );
	}

	/**
	 * @param array{label:string,domain:string,icon:bool,mode:string,theme:string,lang:string} $args
	 */
	private static function markup( array $args, string $wrapper_attrs ): string {
		$mode   = in_array( $args['mode'], self::MODES, true ) ? $args['mode'] : 'link';
		$theme  = in_array( $args['theme'], self::THEMES, true ) ? $args['theme'] : 'light';
		$lang   = substr( (string) preg_replace( '/[^A-Za-z0-9-]/', '', $args['lang'] ), 0, 10 );
		$domain = self::clean_domain( $args['domain'] );
		$url    = '' !== $domain ? 'https://www.google.com/preferences/favorites?q=' . rawurlencode( $domain ) : '';
		if ( '' === $url && 'google' !== $mode ) {
			return '';
		}
		$label = trim( $args['label'] );
		if ( '' === $label ) {
			$label = __( 'Add to favorites', 'now-open-seo' );
		}

		$css = '';
		if ( ! self::$style_printed ) {
			self::$style_printed = true;
			$css                 = '<style>.now-open-seo-preferred-source__link{display:inline-flex;align-items:center;gap:8px;padding:8px 16px;border:1px solid #dadce0;border-radius:999px;background:#fff;color:#202124;text-decoration:none;font-size:14px;font-weight:500;line-height:1.2}.now-open-seo-preferred-source__link:hover{background:#f8f9fa}.now-open-seo-preferred-source__icon{flex:0 0 auto}</style>';
		}
		if ( 'link' !== $mode ) {
			wp_enqueue_script( 'now-open-seo-preferred-source-view' );
		}

		$icon_svg = $args['icon']
			? '<svg class="now-open-seo-preferred-source__icon" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.4H12v4.6h6.5c-.3 1.5-1.1 2.8-2.4 3.6v3h3.9c2.3-2.1 3.5-5.2 3.5-8.8z"/><path fill="#34A853" d="M12 24c3.2 0 6-1.1 8-2.9l-3.9-3c-1.1.7-2.5 1.2-4.1 1.2-3.2 0-5.8-2.1-6.8-5H1.2v3.1C3.2 21.4 7.3 24 12 24z"/><path fill="#FBBC05" d="M5.2 14.3a7.2 7.2 0 0 1 0-4.6V6.6H1.2a12 12 0 0 0 0 10.8l4-3.1z"/><path fill="#EA4335" d="M12 4.8c1.8 0 3.3.6 4.6 1.8l3.4-3.4C17.9 1.2 15.2 0 12 0 7.3 0 3.2 2.6 1.2 6.6l4 3.1c1-2.9 3.6-4.9 6.8-4.9z"/></svg>'
			: '';
		$data     = ' data-theme="' . esc_attr( $theme ) . '"' . ( '' !== $lang ? ' data-lang="' . esc_attr( $lang ) . '"' : '' );
		$link     = '' !== $url
			? '<a class="now-open-seo-preferred-source__link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener nofollow"'
				. ( 'custom' === $mode ? ' data-now-open-seo-preferred-source="custom"' . $data : '' )
				. '>' . $icon_svg . '<span>' . esc_html( $label ) . '</span></a>'
			: '';

		// Google draws its button into the empty element; the link serves visitors without JavaScript.
		$inner = 'google' === $mode
			? '<div google-favorites-btn data-now-open-seo-preferred-source="google"' . $data . '></div>' . ( '' !== $link ? '<noscript>' . $link . '</noscript>' : '' )
			: $link;

		return $css . '<div ' . $wrapper_attrs . '>' . $inner . '</div>';
	}

	private static function clean_domain( string $raw ): string {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			$raw = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		} elseif ( str_contains( $raw, '://' ) ) {
			$raw = (string) wp_parse_url( $raw, PHP_URL_HOST );
		} else {
			$raw = (string) wp_parse_url( 'https://' . ltrim( $raw, '/' ), PHP_URL_HOST );
		}
		$raw = (string) preg_replace( '/^www\./i', '', $raw );

		return sanitize_text_field( $raw );
	}
}
