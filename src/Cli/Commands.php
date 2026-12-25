<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Cli;

use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\RedirectStore;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Domain\Meta\SeoOverrides;
use NowOpenSeo\Domain\Redirect\RedirectRule;
use NowOpenSeo\Feature\ContentAudit;
use NowOpenSeo\Feature\IndexNowSubmitter;
use NowOpenSeo\Integration\Import\ImportRunner;
use NowOpenSeo\Integration\SearchConsole\SearchConsole;
use NowOpenSeo\Integration\Transfer;

defined( 'ABSPATH' ) || exit;

/**
 * Manages NOW Open SEO data.
 *
 * WP-CLI turns each public instance method into a subcommand and reads its
 * arguments from the docblock.
 */
final class Commands {

	public static function register(): void {
		\WP_CLI::add_command( 'now-open-seo', self::class );
	}

	/**
	 * Shows the resolved SEO values of a post or term.
	 *
	 * ## OPTIONS
	 *
	 * <type>
	 * : What the ID refers to.
	 * ---
	 * options:
	 *   - post
	 *   - term
	 * ---
	 *
	 * <id>
	 * : Post or term ID.
	 */
	public function get( array $args ): void {
		list( $type, $id ) = $args;
		$context           = self::context( $type, (int) $id );
		$json              = wp_json_encode( SeoReader::read( $context )->to_array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) ) {
			\WP_CLI::error( __( 'Could not encode SEO data as JSON.', 'now-open-seo' ) );
		}

		\WP_CLI::line( $json );
	}

	/**
	 * Sets the SEO overrides of a post or term. An empty value removes one.
	 *
	 * ## OPTIONS
	 *
	 * <type>
	 * : What the ID refers to.
	 * ---
	 * options:
	 *   - post
	 *   - term
	 * ---
	 *
	 * <id>
	 * : Post or term ID.
	 *
	 * [--<field>=<value>]
	 * : title, description, canonical, og_title, og_description, og_image,
	 * twitter_title, twitter_description, twitter_image, breadcrumb_title,
	 * focus_keywords, schema_type, primary_term, custom_schema, max_snippet,
	 * max_image_preview, max_video_preview, unavailable_after, robots_index,
	 * robots_follow, robots_snippet or robots_imageindex.
	 * A robots field set to false restricts; true inherits the site rule.
	 *
	 * ## EXAMPLES
	 *
	 *     wp now-open-seo set post 12 --title="%%title%% %%sep%% %%sitename%%" --robots_index=false
	 */
	public function set( array $args, array $assoc_args ): void {
		list( $type, $id ) = $args;
		self::context( $type, (int) $id );

		$unknown = array_diff( array_keys( $assoc_args ), SeoOverrides::fields() );
		if ( $unknown ) {
			/* translators: %s: comma separated field names. */
			\WP_CLI::error( sprintf( __( 'Unknown fields: %s', 'now-open-seo' ), implode( ', ', $unknown ) ) );
		}
		$refused = SeoMetaStore::save( $type, (int) $id, $assoc_args );
		if ( $refused ) {
			/* translators: %s: comma separated field names. */
			\WP_CLI::error( sprintf( __( 'Invalid values, not saved: %s', 'now-open-seo' ), implode( ', ', $refused ) ) );
		}

		\WP_CLI::success( __( 'SEO values saved.', 'now-open-seo' ) );
	}

	/**
	 * Imports the data of another SEO plugin. Existing values are kept.
	 *
	 * ## OPTIONS
	 *
	 * <source>
	 * : seopress, yoast or rankmath.
	 */
	public function import( array $args ): void {
		$source = $args[0];
		if ( ! isset( ImportRunner::sources()[ $source ] ) ) {
			\WP_CLI::error( __( 'There is no data to import from this plugin.', 'now-open-seo' ) );
		}

		$totals = array(
			'posts'     => 0,
			'terms'     => 0,
			'redirects' => 0,
			'settings'  => 0,
			'skipped'   => 0,
		);
		$cursor = 0;
		do {
			$batch  = ImportRunner::run( $source, $cursor );
			$cursor = $batch['cursor'];
			foreach ( $totals as $name => $total ) {
				$totals[ $name ] = $total + $batch[ $name ];
			}
			/* translators: 1: number of posts, 2: last post ID. */
			\WP_CLI::log( sprintf( __( 'Posts imported: %1$d (up to ID %2$d)', 'now-open-seo' ), $totals['posts'], $cursor ) );
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		} while ( ! $batch['done'] );

		/* translators: 1: posts, 2: terms, 3: redirects, 4: settings, 5: skipped redirects. */
		\WP_CLI::success( sprintf( __( 'Imported posts: %1$d, terms: %2$d, redirects: %3$d, settings: %4$d. Skipped: %5$d.', 'now-open-seo' ), $totals['posts'], $totals['terms'], $totals['redirects'], $totals['settings'], $totals['skipped'] ) );
	}

	/**
	 * Exports settings and redirects as JSON.
	 *
	 * ## OPTIONS
	 *
	 * [<file>]
	 * : File to write. Prints to the screen when omitted.
	 */
	public function export( array $args ): void {
		$json = wp_json_encode( Transfer::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) ) {
			\WP_CLI::error( __( 'Could not encode export data as JSON.', 'now-open-seo' ) );
		}
		if ( ! isset( $args[0] ) ) {
			\WP_CLI::line( $json );

			return;
		}
		if ( false === file_put_contents( $args[0], $json . "\n" ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A path typed on the command line.
			/* translators: %s: file path. */
			\WP_CLI::error( sprintf( __( 'Cannot write %s.', 'now-open-seo' ), $args[0] ) );
		}

		/* translators: %s: file path. */
		\WP_CLI::success( sprintf( __( 'Exported to %s.', 'now-open-seo' ), $args[0] ) );
	}

	/**
	 * Restores settings and redirects from an export.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : JSON file written by the export command.
	 */
	public function restore( array $args ): void {
		if ( ! is_readable( $args[0] ) ) {
			/* translators: %s: file path. */
			\WP_CLI::error( sprintf( __( 'Cannot read %s.', 'now-open-seo' ), $args[0] ) );
		}
		$data = json_decode( (string) file_get_contents( $args[0] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local path typed on the command line.
		if ( ! is_array( $data ) ) {
			\WP_CLI::error( __( 'The file does not contain valid JSON.', 'now-open-seo' ) );
		}
		$result = Transfer::import( $data );
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result );
		}

		/* translators: 1: settings, 2: redirects, 3: skipped redirects. */
		\WP_CLI::success( sprintf( __( 'Restored settings: %1$d, redirects: %2$d. Skipped: %3$d.', 'now-open-seo' ), $result['settings'], $result['redirects'], $result['skipped'] ) );
	}

	/**
	 * Adds or lists redirects.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : What to do.
	 * ---
	 * options:
	 *   - add
	 *   - list
	 * ---
	 *
	 * [<source>]
	 * : Path to redirect from. Required for add.
	 *
	 * [<target>]
	 * : Path or URL to redirect to. Not needed for status 410 and 451.
	 *
	 * [--status=<status>]
	 * : 301, 302, 307, 308, 410 or 451.
	 * ---
	 * default: 301
	 * ---
	 *
	 * [--match=<match>]
	 * : exact, prefix or regex.
	 * ---
	 * default: exact
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp now-open-seo redirect add /old-page /new-page
	 *     wp now-open-seo redirect list
	 */
	public function redirect( array $args, array $assoc_args ): void {
		if ( 'list' === $args[0] ) {
			// A table cell shows false as nothing, so the flag is printed as 1 or 0.
			$rows = array_map( static fn( RedirectRule $rule ): array => array_merge( get_object_vars( $rule ), array( 'enabled' => (int) $rule->enabled ) ), RedirectStore::all() );
			\WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'source', 'target', 'status', 'match', 'enabled' ) );

			return;
		}

		$error = RedirectStore::save( new RedirectRule( $args[1] ?? '', $args[2] ?? '', (int) $assoc_args['status'], $assoc_args['match'] ) );
		if ( null !== $error ) {
			/* translators: %s: error code. */
			\WP_CLI::error( sprintf( __( 'The redirect was not saved: %s', 'now-open-seo' ), $error ) );
		}

		\WP_CLI::success( __( 'Redirect saved.', 'now-open-seo' ) );
	}

	/**
	 * Submits URLs of this site to IndexNow.
	 *
	 * ## OPTIONS
	 *
	 * [<url>...]
	 * : Absolute URLs.
	 */
	public function indexnow( array $args ): void {
		if ( ! $args ) {
			\WP_CLI::error( __( 'Provide at least one URL to submit.', 'now-open-seo' ) );
		}
		if ( ! IndexNowSubmitter::is_enabled() ) {
			\WP_CLI::error( __( 'IndexNow is disabled, or search engines are discouraged from indexing this site.', 'now-open-seo' ) );
		}
		$status = IndexNowSubmitter::submit( $args );
		if ( 200 !== $status && 202 !== $status ) {
			/* translators: %d: HTTP status code. */
			\WP_CLI::error( sprintf( __( 'IndexNow accepted nothing (HTTP status %d). Only URLs of this site are submitted.', 'now-open-seo' ), $status ) );
		}

		\WP_CLI::success( __( 'URLs submitted.', 'now-open-seo' ) );
	}

	/**
	 * Shows how Google indexes a URL of this site. Needs Search Console.
	 *
	 * ## OPTIONS
	 *
	 * <url>
	 * : Absolute URL.
	 */
	public function inspect( array $args ): void {
		$result = SearchConsole::inspect( $args[0] );
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result );
		}
		$json = wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $json ) ) {
			\WP_CLI::error( __( 'Could not encode inspection result as JSON.', 'now-open-seo' ) );
		}
		\WP_CLI::log( $json );
	}

	/**
	 * Lists published content with its SEO warnings.
	 *
	 * ## OPTIONS
	 *
	 * [--type=<type>]
	 * : Content kind to audit.
	 * ---
	 * default: post
	 * options:
	 *   - post
	 *   - term
	 *   - all
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 */
	public function audit( array $args, array $assoc_args ): void {
		$kind  = $assoc_args['type'] ?? 'post';
		$kinds = 'all' === $kind ? array( 'post', 'term' ) : array( $kind );
		$rows  = array();
		foreach ( $kinds as $current ) {
			$page = 1;
			do {
				$items = 'term' === $current ? ContentAudit::terms( $page++, 200 )['items'] : ContentAudit::page( $page++, 200 )['items'];
				foreach ( $items as $item ) {
					$rows[] = array_merge( $item, array( 'warnings' => implode( ', ', $item['warnings'] ) ) );
				}
				if ( function_exists( 'wp_cache_flush_runtime' ) ) {
					wp_cache_flush_runtime();
				}
			} while ( 200 === count( $items ) );
		}

		\WP_CLI\Utils\format_items( $assoc_args['format'], $rows, array( 'id', 'type', 'title', 'warnings' ) );
	}

	/**
	 * The page context of an existing managed item; stops the command otherwise.
	 */
	private static function context( string $type, int $id ): PageContext {
		$context = PageContext::find( $type, $id );
		if ( null === $context ) {
			\WP_CLI::error( __( 'This item does not exist or is not managed by NOW Open SEO.', 'now-open-seo' ) );
		}

		return $context;
	}
}
