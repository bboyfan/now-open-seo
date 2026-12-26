<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Integration\OtherSeoPlugin;

defined( 'ABSPATH' ) || exit;

final class Menu {

	public const SLUG = 'now-open-seo';

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_pages' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_notices', array( self::class, 'conflict_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( NOW_OPEN_SEO_FILE ), array( self::class, 'action_links' ) );
	}

	public static function url( string $page = '', array $args = array() ): string {
		return add_query_arg( array( 'page' => self::SLUG . ( '' === $page ? '' : '-' . $page ) ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * @return array<string,string> Labels keyed by page.
	 */
	public static function pages(): array {
		return array(
			''          => __( 'Overview', 'now-open-seo' ),
			'content'   => __( 'Content', 'now-open-seo' ),
			'redirects' => __( 'Redirects', 'now-open-seo' ),
			'settings'  => __( 'Settings', 'now-open-seo' ),
			'tools'     => __( 'Tools', 'now-open-seo' ),
		);
	}

	/** @var string[] Registered screen hooks for this plugin. */
	private static array $hooks = array();

	public static function add_pages(): void {
		self::$hooks = array();
		$main        = add_menu_page( 'NOW Open SEO', 'Open SEO', 'manage_options', self::SLUG, array( OverviewPage::class, 'render' ), 'dashicons-search', 81 );
		if ( is_string( $main ) ) {
			self::$hooks[''] = $main;
		}
		$screens = array(
			''          => OverviewPage::class,
			'content'   => ContentPage::class,
			'redirects' => RedirectsPage::class,
			'settings'  => SettingsPage::class,
			'tools'     => ToolsPage::class,
		);
		foreach ( self::pages() as $page => $label ) {
			$hook = add_submenu_page( self::SLUG, $label . ' ‹ NOW Open SEO', $label, 'manage_options', self::SLUG . ( '' === $page ? '' : '-' . $page ), array( $screens[ $page ], 'render' ) );
			if ( is_string( $hook ) ) {
				self::$hooks[ $page ] = $hook;
			}
		}
	}

	public static function enqueue_styles( array $dependencies ): void {
		wp_enqueue_style( 'now-open-seo-brand', plugins_url( 'assets/now-admin/brand.css', NOW_OPEN_SEO_FILE ), $dependencies, NOW_OPEN_SEO_VERSION );
		wp_enqueue_style( 'now-open-seo-admin', plugins_url( 'assets/admin.css', NOW_OPEN_SEO_FILE ), array( 'now-open-seo-brand' ), NOW_OPEN_SEO_VERSION );
	}

	public static function assets( string $hook ): void {
		$page = array_search( $hook, self::$hooks, true );
		if ( false === $page ) {
			return;
		}
		if ( in_array( $page, array( '', 'content', 'settings' ), true ) ) {
			wp_enqueue_media();
		}
		self::enqueue_styles( array( 'wp-components' ) );
		wp_enqueue_script( 'now-open-seo-admin', plugins_url( 'assets/pages.js', NOW_OPEN_SEO_FILE ), array( 'wp-api-fetch', 'wp-i18n' ), NOW_OPEN_SEO_VERSION, true );
		wp_set_script_translations( 'now-open-seo-admin', 'now-open-seo', dirname( NOW_OPEN_SEO_FILE ) . '/languages' );
	}

	public static function conflict_notice(): void {
		$other  = OtherSeoPlugin::active();
		$screen = get_current_screen();
		if ( null === $other || ! $screen || ! ( 'plugins' === $screen->id || in_array( $screen->id, self::$hooks, true ) ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			/* translators: %s: name of another SEO plugin. */
			esc_html( sprintf( __( '%s is active, so NOW Open SEO prints no tags or sitemaps to avoid duplicates. Import your data, then deactivate the other plugin.', 'now-open-seo' ), $other ) ),
			esc_url( self::url( 'tools' ) ),
			esc_html__( 'Open the importer', 'now-open-seo' )
		);
	}

	/**
	 * @param string[] $links Plugin row links.
	 * @return string[]
	 */
	public static function action_links( array $links ): array {
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( self::url( 'settings' ) ), esc_html__( 'Settings', 'now-open-seo' ) ) );

		return $links;
	}
}
