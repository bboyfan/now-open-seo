<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Schema\Entities;
use NowOpenSeo\Feature\IndexNowSubmitter;
use NowOpenSeo\Feature\LlmsTxt;
use NowOpenSeo\Feature\NewsSitemap;
use NowOpenSeo\Integration\OtherSeoPlugin;
use NowOpenSeo\Integration\SearchConsole\SearchConsole;
use NowOpenSeo\Integration\WooCommerce\Feeds;

defined( 'ABSPATH' ) || exit;

final class OverviewPage {

	public static function render(): void {
		ContentPage::enqueue();
		Screen::open( '', __( 'Overview', 'now-open-seo' ) );
		self::health();
		Screen::open_card( __( 'Content', 'now-open-seo' ) );
		echo '<div id="now-open-seo-summary"><p class="now-open-seo-loading">' . esc_html__( 'Checking your content…', 'now-open-seo' ) . '</p></div>';
		Screen::close_card();
		self::search_performance();
		echo '<div class="now-open-seo-columns">';
		self::public_files();
		if ( class_exists( 'WooCommerce' ) && ( Settings::enabled( 'feed_google' ) || Settings::enabled( 'feed_meta' ) ) ) {
			self::feeds();
		}
		self::indexnow();
		echo '</div>';
		Screen::close();
	}

	/**
	 * Problems first, each with the place to fix it; what is fine stays folded.
	 */
	private static function health(): void {
		$other    = OtherSeoPlugin::active();
		$settings = static fn( string $tab ): string => Menu::url( 'settings', array( 'tab' => $tab ) );
		$local    = in_array( Settings::text( 'org_type' ), Entities::LOCAL_TYPES, true );
		$checks   = array(
			array(
				(bool) get_option( 'blog_public' ),
				'bad',
				__( 'Search engines may index this site.', 'now-open-seo' ),
				__( 'WordPress asks search engines not to index this site. Nothing here can appear in search results.', 'now-open-seo' ),
				__( 'Open reading settings', 'now-open-seo' ),
				admin_url( 'options-reading.php' ),
			),
			array(
				null === $other,
				'bad',
				__( 'No other SEO plugin prints the same tags.', 'now-open-seo' ),
				/* translators: %s: name of another SEO plugin. */
				sprintf( __( '%s is active, so NOW Open SEO prints nothing yet. Import its data, then deactivate it.', 'now-open-seo' ), (string) $other ),
				__( 'Import data', 'now-open-seo' ),
				Menu::url( 'tools' ),
			),
			array(
				'' !== (string) get_option( 'permalink_structure' ),
				'bad',
				__( 'Permalinks are readable.', 'now-open-seo' ),
				__( 'Addresses look like ?p=123. Choose a readable structure.', 'now-open-seo' ),
				__( 'Open permalink settings', 'now-open-seo' ),
				admin_url( 'options-permalink.php' ),
			),
			array(
				! file_exists( ABSPATH . 'robots.txt' ),
				'warn',
				__( 'WordPress generates robots.txt.', 'now-open-seo' ),
				__( 'A robots.txt file exists on the server, so the crawler settings here have no effect.', 'now-open-seo' ),
				'',
				'',
			),
			array(
				'' !== Settings::text( 'default_image' ),
				'warn',
				__( 'A default share image is set.', 'now-open-seo' ),
				__( 'Pages without an image are shared without a picture.', 'now-open-seo' ),
				__( 'Choose an image', 'now-open-seo' ),
				$settings( 'social' ),
			),
			array(
				'' !== Settings::text( 'org_logo' ) || has_custom_logo() || has_site_icon(),
				'warn',
				__( 'Search engines know your logo.', 'now-open-seo' ),
				__( 'Search engines do not know your logo.', 'now-open-seo' ),
				__( 'Add your logo', 'now-open-seo' ),
				$settings( 'organization' ),
			),
			array(
				! $local || '' !== Settings::text( 'org_street' ) . Settings::text( 'org_locality' ) . Settings::text( 'org_region' ) . Settings::text( 'org_postal_code' ) . Settings::text( 'org_country' ),
				'warn',
				__( 'The business details are complete.', 'now-open-seo' ),
				__( 'A local business needs an address to appear as one.', 'now-open-seo' ),
				__( 'Add the address', 'now-open-seo' ),
				$settings( 'organization' ),
			),
			array(
				null !== SearchConsole::account_email(),
				'tip',
				__( 'Google Search Console is connected.', 'now-open-seo' ),
				__( 'Connect Google Search Console to see clicks and search terms here.', 'now-open-seo' ),
				__( 'Connect', 'now-open-seo' ),
				Menu::url( 'tools' ) . '#search-console',
			),
		);
		$open     = array_filter( $checks, static fn( array $check ): bool => ! $check[0] );
		$problems = array_filter( $open, static fn( array $check ): bool => 'tip' !== $check[1] );

		/* translators: %d: number of things to do. */
		Screen::open_card( $problems ? sprintf( _n( '%d thing to do', '%d things to do', count( $problems ), 'now-open-seo' ), count( $problems ) ) : __( 'Your site is set up well', 'now-open-seo' ) );
		if ( $open ) {
			echo '<ul class="now-open-seo-todo">';
			foreach ( $open as list( , $status, , $text, $action, $url ) ) {
				printf(
					'<li class="is-%s"><span>%s%s</span>%s</li>',
					esc_attr( $status ),
					'tip' === $status ? '<em class="now-open-seo-pill">' . esc_html__( 'Optional', 'now-open-seo' ) . '</em> ' : '',
					esc_html( $text ),
					'' === $url ? '' : '<a class="button' . ( 'bad' === $status ? ' button-primary' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $action ) . '</a>'
				);
			}
			echo '</ul>';
		}
		$passed = array_diff_key( $checks, $open );
		/* translators: %d: number of passed checks. */
		echo '<details class="now-open-seo-passed"><summary>' . esc_html( sprintf( _n( '%d check passed', '%d checks passed', count( $passed ), 'now-open-seo' ), count( $passed ) ) ) . '</summary><ul class="now-open-seo-checks">';
		foreach ( $passed as $check ) {
			echo '<li class="is-good">' . esc_html( $check[2] ) . '</li>';
		}
		echo '</ul></details>';
		Screen::close_card();
	}

	/**
	 * The browser requests each file, which tests what crawlers really get.
	 */
	private static function public_files(): void {
		$public = (bool) get_option( 'blog_public' );
		$files  = array( 'robots.txt' => home_url( '/robots.txt' ) );
		if ( Settings::enabled( 'sitemap_enabled' ) && $public ) {
			$sitemap = get_sitemap_url( 'index' );
			if ( is_string( $sitemap ) && '' !== $sitemap ) {
				$files[ __( 'Sitemap', 'now-open-seo' ) ] = $sitemap;
			}
		}
		if ( NewsSitemap::is_enabled() ) {
			$files[ __( 'News sitemap', 'now-open-seo' ) ] = home_url( NewsSitemap::PATH );
		}
		if ( Settings::enabled( 'llms_enabled' ) && $public ) {
			$files['llms.txt'] = home_url( LlmsTxt::PATH );
		}
		if ( IndexNowSubmitter::is_enabled() ) {
			$files['IndexNow'] = home_url( IndexNowSubmitter::KEY_PATH );
		}

		Screen::open_card( __( 'Files for search engines', 'now-open-seo' ) );
		echo '<ul class="now-open-seo-checks">';
		foreach ( $files as $label => $url ) {
			printf( '<li data-now-open-seo-check="%1$s"><a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a> <span></span></li>', esc_url( $url ), esc_html( $label ) );
		}
		echo '</ul>';
		Screen::close_card();
	}

	private static function search_performance(): void {
		if ( null === SearchConsole::account_email() ) {
			return;
		}
		Screen::open_card( __( 'Google search, last 28 days', 'now-open-seo' ) );
		$data = SearchConsole::performance();
		if ( is_wp_error( $data ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $data->get_error_message() ) . '</p></div>';
			Screen::close_card();
			return;
		}
		$row = static fn( string $label, array $item ): string => sprintf(
			'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s%%</td><td>%s</td></tr>',
			esc_html( rawurldecode( $label ) ),
			esc_html( number_format_i18n( $item['clicks'] ) ),
			esc_html( number_format_i18n( $item['impressions'] ) ),
			esc_html( number_format_i18n( $item['ctr'] * 100, 1 ) ),
			esc_html( number_format_i18n( $item['position'], 1 ) )
		);
		$tables = array(
			__( 'Search term', 'now-open-seo' ) => $data['queries'],
			__( 'Page', 'now-open-seo' )        => $data['pages'],
		);
		echo '<div class="now-open-seo-columns">';
		foreach ( $tables as $heading => $rows ) {
			printf( '<table class="widefat striped"><thead><tr><th>%s</th><th>%s</th><th>%s</th><th>%s</th><th>%s</th></tr></thead><tbody>', esc_html( $heading ), esc_html__( 'Clicks', 'now-open-seo' ), esc_html__( 'Impressions', 'now-open-seo' ), esc_html__( 'CTR', 'now-open-seo' ), esc_html__( 'Position', 'now-open-seo' ) );
			echo $row( __( 'Total', 'now-open-seo' ), $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			foreach ( $rows as $item ) {
				echo $row( $item['key'], $item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</tbody></table>';
		}
		echo '</div>';
		Screen::close_card();
	}

	private static function feeds(): void {
		Screen::open_card( __( 'Product feeds', 'now-open-seo' ) );
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_key( $_GET['_wpnonce'] ) : '';
		if ( ! isset( $_GET['check_feeds'] ) || ! wp_verify_nonce( $nonce, 'now_open_seo_check_feeds' ) ) {
			// Reads the whole catalog, so only on an explicit, nonce-checked request.
			printf( '<p><a class="button" href="%s">%s</a></p>', esc_url( wp_nonce_url( Menu::url( '', array( 'check_feeds' => 1 ) ), 'now_open_seo_check_feeds' ) ), esc_html__( 'Check products', 'now-open-seo' ) );
			Screen::close_card();
			return;
		}
		$reasons = array(
			'price_missing'          => __( 'No price', 'now-open-seo' ),
			'image_missing'          => __( 'No image', 'now-open-seo' ),
			'brand_missing'          => __( 'No brand', 'now-open-seo' ),
			'identifier_invalid'     => __( 'Invalid GTIN', 'now-open-seo' ),
			'identifier_unconfirmed' => __( 'No GTIN or MPN, and not confirmed that none exists', 'now-open-seo' ),
			'condition_missing'      => __( 'No condition', 'now-open-seo' ),
			'backorder_date_missing' => __( 'On backorder without an availability date', 'now-open-seo' ),
			'id_too_long'            => __( 'Product ID is too long', 'now-open-seo' ),
			'image_small'            => __( 'Image smaller than 500 × 500 pixels, which Google requires from 31 January 2027', 'now-open-seo' ),
		);
		$names   = array(
			'google' => 'Google Merchant Center',
			'meta'   => __( 'Meta catalog', 'now-open-seo' ),
		);
		foreach ( Feeds::diagnostics() as $channel => $result ) {
			/* translators: 1: feed name, 2: number of products. */
			echo '<p><strong>' . esc_html( sprintf( __( '%1$s: %2$s included', 'now-open-seo' ), $names[ $channel ], number_format_i18n( $result['eligible'] ) ) ) . '</strong></p><ul class="now-open-seo-checks">';
			foreach ( $result['reasons'] + $result['warnings'] as $code => $count ) {
				printf( '<li class="is-warn">%s: %s</li>', esc_html( $reasons[ $code ] ?? $code ), esc_html( number_format_i18n( $count ) ) );
			}
			echo '</ul>';
		}
		Screen::close_card();
	}

	private static function indexnow(): void {
		$log = get_option( IndexNowSubmitter::LOG, array() );
		if ( ! $log ) {
			return;
		}
		Screen::open_card( 'IndexNow' );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Time', 'now-open-seo' ) . '</th><th>' . esc_html__( 'Pages', 'now-open-seo' ) . '</th><th>' . esc_html__( 'Result', 'now-open-seo' ) . '</th></tr></thead><tbody>';
		foreach ( $log as $entry ) {
			$accepted = in_array( $entry['status'], array( 200, 202 ), true );
			printf(
				'<tr><td>%s</td><td>%s%s</td><td>%s</td></tr>',
				esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $entry['time'] ) ),
				esc_html( rawurldecode( $entry['url'] ) ),
				esc_html( $entry['count'] > 1 ? ' +' . number_format_i18n( $entry['count'] - 1 ) : '' ),
				/* translators: %d: HTTP status code. */
				esc_html( $accepted ? __( 'Accepted', 'now-open-seo' ) : sprintf( __( 'Failed (%d)', 'now-open-seo' ), $entry['status'] ) )
			);
		}
		echo '</tbody></table>';
		Screen::close_card();
	}
}
