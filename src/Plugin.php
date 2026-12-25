<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo;

use NowOpenSeo\Data\Database;
use NowOpenSeo\Data\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Wires modules to WordPress. Each module owns its hooks in `register()`.
 */
final class Plugin {

	/**
	 * Modules that print or change public output. They stay off while another
	 * SEO plugin does the same job, so a site never gets duplicate tags or
	 * competing automatic redirects. Rules somebody added by hand keep working.
	 */
	private const OUTPUT = array(
		Feature\HeadTags::class,
		Feature\SchemaGraph::class,
		Feature\Sitemaps::class,
		Feature\NewsSitemap::class,
		Feature\RobotsTxt::class,
		Feature\LlmsTxt::class,
		Feature\AgentReady::class,
		Feature\IndexNowSubmitter::class,
		Feature\AttachmentPages::class,
		Feature\TaxonomyUrls::class,
		Feature\UrlWatcher::class,
	);

	private const ALWAYS = array(
		Feature\VirtualFiles::class,
		Feature\Redirects::class,
		Feature\NotFoundLog::class,
		Feature\HtmlSitemap::class,
		Feature\Breadcrumbs::class,
		Feature\PreferredSource::class,
		Feature\BlockBindings::class,
		Feature\CleanFilenames::class,
		Feature\FreezeModifiedDate::class,
		Feature\SeoAlerts::class,
		Feature\BrokenLinks::class,
		Rest\SeoField::class,
		Rest\EditorController::class,
		Rest\ToolsController::class,
		Rest\AuditController::class,
		Mcp\McpInit::class,
		Integration\Bricks::class,
	);

	private const ADMIN = array(
		Admin\Menu::class,
		Admin\EditorPanel::class,
		Admin\ListColumns::class,
		Admin\Actions::class,
	);

	public static function boot(): void {
		// WordPress loads bundled translations by itself only since 6.8.
		add_action( 'init', static fn(): bool => load_plugin_textdomain( 'now-open-seo', false, dirname( plugin_basename( NOW_OPEN_SEO_FILE ) ) . '/languages' ), 0 ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- WordPress 6.7 needs it for the bundled translations.
		add_action( 'init', array( Database::class, 'maybe_install' ), 1 );
		add_action( 'init', array( self::class, 'register_settings' ) );

		$modules = self::ALWAYS;
		if ( null === Integration\OtherSeoPlugin::active() ) {
			$modules = array_merge( $modules, self::OUTPUT );
		}
		if ( class_exists( 'WooCommerce' ) ) {
			$modules[] = Integration\WooCommerce\WooCommerce::class;
		}
		if ( is_admin() ) {
			$modules = array_merge( $modules, self::ADMIN );
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$modules[] = Cli\Commands::class;
		}
		foreach ( $modules as $module ) {
			$module::register();
		}
	}

	public static function register_settings(): void {
		register_setting(
			'now_open_seo',
			Settings::OPTION,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
			)
		);
	}

	public static function deactivate(): void {
		wp_unschedule_hook( Database::DAILY_EVENT );
		wp_unschedule_hook( Feature\IndexNowSubmitter::EVENT );
		wp_unschedule_hook( Feature\BrokenLinks::BATCH_EVENT );
	}
}
