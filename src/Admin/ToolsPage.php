<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Integration\Import\ImportRunner;
use NowOpenSeo\Integration\SearchConsole\SearchConsole;

defined( 'ABSPATH' ) || exit;

final class ToolsPage {

	public static function render(): void {
		echo '<div class="wrap"><h1>' . esc_html__( 'SEO tools', 'now-open-seo' ) . '</h1>';
		settings_errors();

		echo '<h2>' . esc_html__( 'Import from another SEO plugin', 'now-open-seo' ) . '</h2>';
		$sources = ImportRunner::sources();
		if ( ! $sources ) {
			echo '<p>' . esc_html__( 'No data from SEOPress, Yoast SEO or Rank Math was found.', 'now-open-seo' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Copies titles, descriptions, social and robots values and redirects. Values already set here stay, and the other plugin’s data is not changed.', 'now-open-seo' ) . '</p>';
			foreach ( $sources as $source ) {
				/* translators: %s: name of another SEO plugin. */
				printf( '<p><button type="button" class="button" data-now-open-seo-import="%s">%s</button> <span role="status"></span></p>', esc_attr( $source->id() ), esc_html( sprintf( __( 'Import from %s', 'now-open-seo' ), $source->label() ) ) );
			}
		}

		echo '<h2>' . esc_html__( 'Settings and redirects', 'now-open-seo' ) . '</h2>';
		Actions::open_form( 'export' );
		submit_button( __( 'Download JSON', 'now-open-seo' ), 'secondary', 'submit', false );
		echo '</form><br />';
		Actions::open_form( 'import_file', 'enctype="multipart/form-data"' );
		echo '<input type="file" name="file" accept=".json,application/json" required aria-label="' . esc_attr__( 'JSON file', 'now-open-seo' ) . '" /> ';
		submit_button( __( 'Restore from file', 'now-open-seo' ), 'secondary', 'submit', false );
		echo '</form>';

		self::search_console();
		echo '</div>';
	}

	private static function search_console(): void {
		echo '<h2>Google Search Console</h2>';
		$email = SearchConsole::account_email();
		if ( null === $email ) {
			echo '<ol><li>' . esc_html__( 'In Google Cloud, enable the Search Console API and create a service account with a JSON key.', 'now-open-seo' ) . '</li><li>' . esc_html__( 'In Search Console, add the service account’s e-mail address as a full user of your property.', 'now-open-seo' ) . '</li><li>' . esc_html__( 'Paste the JSON key here. It is stored in your database and only sent to Google.', 'now-open-seo' ) . '</li></ol>';
			Actions::open_form( 'gsc_connect' );
			echo '<textarea name="key" rows="6" class="large-text code" required autocomplete="off" spellcheck="false" aria-label="' . esc_attr__( 'Service account key', 'now-open-seo' ) . '"></textarea>';
			submit_button( __( 'Connect', 'now-open-seo' ) );
			echo '</form>';
			return;
		}

		/* translators: %s: e-mail address of the service account. */
		echo '<p>' . esc_html( sprintf( __( 'Connected as %s.', 'now-open-seo' ), $email ) ) . '</p>';
		$status = SearchConsole::sitemap_status();
		if ( is_wp_error( $status ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $status->get_error_message() ) . '</p></div>';
		} else {
			$text = null === $status
				? __( 'The sitemap has not been submitted yet.', 'now-open-seo' )
				/* translators: 1: submission date, 2: number of errors, 3: number of warnings. */
				: sprintf( __( 'Sitemap submitted %1$s; %2$d errors, %3$d warnings.', 'now-open-seo' ), $status['submitted'] ? wp_date( get_option( 'date_format' ), (int) strtotime( $status['submitted'] ) ) : '–', $status['errors'], $status['warnings'] );
			echo '<p>' . esc_html( $text ) . '</p>';
		}
		Actions::open_form( 'gsc_sitemap', 'class="now-open-seo-inline"' );
		submit_button( __( 'Submit sitemap', 'now-open-seo' ), 'secondary', 'submit', false );
		echo '</form> ';
		Actions::open_form( 'gsc_disconnect', 'class="now-open-seo-inline"' );
		submit_button( __( 'Disconnect', 'now-open-seo' ), 'delete', 'submit', false );
		echo '</form>';
	}
}
