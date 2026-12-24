<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Feature\IndexNowSubmitter;
use NowOpenSeo\Feature\LlmsTxt;
use NowOpenSeo\Feature\NewsSitemap;
use NowOpenSeo\Integration\OtherSeoPlugin;
use NowOpenSeo\Integration\SearchConsole\SearchConsole;
use NowOpenSeo\Integration\WooCommerce\Feeds;

defined( 'ABSPATH' ) || exit;

final class OverviewPage {

	public static function render(): void {
		echo '<div class="wrap"><h1>NOW Open SEO</h1>';
		self::health();
		self::public_files();
		self::search_performance();
		if ( class_exists( 'WooCommerce' ) && ( Settings::enabled( 'feed_google' ) || Settings::enabled( 'feed_meta' ) ) ) {
			self::feeds();
		}
		self::indexnow();
		echo '</div>';
	}

	private static function health(): void {
		$hidden = self::hidden_count();
		$checks = array(
			array(
				(bool) get_option( 'blog_public' ),
				__( 'Search engines may index this site.', 'now-open-seo' ),
				__( 'WordPress asks search engines not to index this site. Change this under Settings → Reading.', 'now-open-seo' ),
			),
			array(
				null === OtherSeoPlugin::active(),
				__( 'No other SEO plugin prints the same tags.', 'now-open-seo' ),
				/* translators: %s: name of another SEO plugin. */
				sprintf( __( '%s is active. NOW Open SEO prints nothing until it is deactivated.', 'now-open-seo' ), (string) OtherSeoPlugin::active() ),
			),
			array(
				'' !== (string) get_option( 'permalink_structure' ),
				__( 'Permalinks are readable.', 'now-open-seo' ),
				__( 'Plain permalinks are active. Choose another structure under Settings → Permalinks.', 'now-open-seo' ),
			),
			array(
				! file_exists( ABSPATH . 'robots.txt' ),
				__( 'WordPress generates robots.txt.', 'now-open-seo' ),
				__( 'A robots.txt file exists on the server, so the crawler settings here have no effect.', 'now-open-seo' ),
			),
		);

		echo '<h2>' . esc_html__( 'Status', 'now-open-seo' ) . '</h2><ul class="now-open-seo-checks">';
		foreach ( $checks as list( $ok, $good, $bad ) ) {
			printf( '<li class="%s">%s</li>', $ok ? 'is-good' : 'is-bad', esc_html( $ok ? $good : $bad ) );
		}
		if ( $hidden > 0 ) {
			/* translators: %s: number of posts. */
			printf( '<li class="is-warn">%s</li>', esc_html( sprintf( _n( '%s published item is hidden from search.', '%s published items are hidden from search.', $hidden, 'now-open-seo' ), number_format_i18n( $hidden ) ) ) );
		}
		echo '</ul>';
	}

	/**
	 * The browser requests each file, which tests what crawlers really get.
	 */
	private static function public_files(): void {
		$files = array( home_url( '/robots.txt' ) );
		if ( Settings::enabled( 'sitemap_enabled' ) && get_option( 'blog_public' ) ) {
			$files[] = (string) get_sitemap_url( 'index' );
		}
		if ( NewsSitemap::is_enabled() ) {
			$files[] = home_url( NewsSitemap::PATH );
		}
		if ( Settings::enabled( 'llms_enabled' ) && get_option( 'blog_public' ) ) {
			$files[] = home_url( LlmsTxt::PATH );
		}
		if ( IndexNowSubmitter::is_enabled() ) {
			$files[] = home_url( IndexNowSubmitter::KEY_PATH );
		}

		echo '<h2>' . esc_html__( 'Public files', 'now-open-seo' ) . '</h2><ul class="now-open-seo-checks">';
		foreach ( $files as $url ) {
			printf( '<li data-now-open-seo-check="%1$s"><a href="%1$s">%2$s</a> <span></span></li>', esc_url( $url ), esc_html( $url ) );
		}
		echo '</ul>';
	}

	private static function search_performance(): void {
		if ( null === SearchConsole::account_email() ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Google search, last 28 days', 'now-open-seo' ) . '</h2>';
		$data = SearchConsole::performance();
		if ( is_wp_error( $data ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $data->get_error_message() ) . '</p></div>';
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
	}

	private static function feeds(): void {
		echo '<h2>' . esc_html__( 'Product feeds', 'now-open-seo' ) . '</h2>';
		if ( ! isset( $_GET['check_feeds'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only report.
			// Reads the whole catalog, so only on request.
			printf( '<p><a class="button" href="%s">%s</a></p>', esc_url( Menu::url( '', array( 'check_feeds' => 1 ) ) ), esc_html__( 'Check products', 'now-open-seo' ) );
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
	}

	private static function indexnow(): void {
		$log = get_option( IndexNowSubmitter::LOG, array() );
		if ( ! $log ) {
			return;
		}
		echo '<h2>IndexNow</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Time', 'now-open-seo' ) . '</th><th>' . esc_html__( 'Pages', 'now-open-seo' ) . '</th><th>' . esc_html__( 'Result', 'now-open-seo' ) . '</th></tr></thead><tbody>';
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
	}

	private static function hidden_count(): int {
		global $wpdb;

		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_status = 'publish'", SeoMetaStore::PREFIX . 'robots_index' )
		);
	}
}
