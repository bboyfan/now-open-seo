<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Integration\Import\ImportRunner;
use NowOpenSeo\Integration\OtherSeoPlugin;
use NowOpenSeo\Integration\SearchConsole\SearchConsole;

defined( 'ABSPATH' ) || exit;

final class ToolsPage {

	public static function render(): void {
		Screen::open( 'tools', __( 'Tools', 'now-open-seo' ) );
		self::import();
		self::search_console();

		Screen::open_card( __( 'Backup and restore', 'now-open-seo' ), esc_html__( 'Holds all settings and redirects. SEO values of single pages stay with the pages.', 'now-open-seo' ) );
		echo '<div class="now-open-seo-actions"><div><strong>' . esc_html__( 'Backup', 'now-open-seo' ) . '</strong>';
		Actions::open_form( 'export' );
		submit_button( __( 'Download JSON', 'now-open-seo' ), 'secondary', 'submit', false );
		echo '</form></div><div><strong>' . esc_html__( 'Restore', 'now-open-seo' ) . '</strong>';
		Actions::open_form( 'import_file', 'enctype="multipart/form-data"' );
		echo '<input type="file" name="file" accept=".json,application/json" required aria-label="' . esc_attr__( 'JSON file', 'now-open-seo' ) . '" /> ';
		submit_button( __( 'Restore from file', 'now-open-seo' ), 'secondary', 'submit', false );
		echo '<small>' . esc_html__( 'Replaces all settings of this site and adds the redirects.', 'now-open-seo' ) . '</small></form></div></div>';
		Screen::close_card();
		Screen::close();
	}

	private static function import(): void {
		$sources = ImportRunner::sources();
		Screen::open_card(
			__( 'Move from another SEO plugin', 'now-open-seo' ),
			$sources
				? esc_html__( 'Copies titles, descriptions, social and robots values, redirects, title templates and business details. Values you already set here stay, and the other plugin’s data is not changed.', 'now-open-seo' )
				: esc_html__( 'No data from SEOPress, Yoast SEO or Rank Math was found.', 'now-open-seo' )
		);
		foreach ( $sources as $source ) {
			printf(
				'<div class="now-open-seo-import"><strong>%s</strong><button type="button" class="button button-primary" data-now-open-seo-import="%s">%s</button><p role="status"></p></div>',
				esc_html( $source->label() ),
				esc_attr( $source->id() ),
				esc_html__( 'Import', 'now-open-seo' )
			);
		}
		$other = OtherSeoPlugin::active();
		if ( $sources && null !== $other ) {
			/* translators: 1: name of another SEO plugin, 2: link to the plugin list. */
			Screen::help( sprintf( esc_html__( 'After the import, deactivate %1$s under %2$s. NOW Open SEO then takes over.', 'now-open-seo' ), esc_html( $other ), '<a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Plugins', 'now-open-seo' ) . '</a>' ) );
		}
		Screen::close_card();
	}

	private static function search_console(): void {
		Screen::open_card( 'Google Search Console', '', 'id="search-console"' );
		$email = SearchConsole::account_email();
		if ( null === $email ) {
			echo '<ol><li>' . esc_html__( 'In Google Cloud, enable the Search Console API and create a service account with a JSON key.', 'now-open-seo' ) . '</li><li>' . esc_html__( 'In Search Console, add the service account’s e-mail address as a full user of your property.', 'now-open-seo' ) . '</li><li>' . esc_html__( 'Paste the JSON key here. It is stored in your database and only sent to Google.', 'now-open-seo' ) . '</li></ol>';
			Actions::open_form( 'gsc_connect', 'class="now-open-seo-key"' );
			echo '<label for="now-open-seo-key">' . esc_html__( 'Service account key', 'now-open-seo' ) . '</label><textarea id="now-open-seo-key" name="key" rows="4" class="code" required autocomplete="off" spellcheck="false" placeholder="{ &quot;type&quot;: &quot;service_account&quot;, … }"></textarea>';
			submit_button( __( 'Connect', 'now-open-seo' ), 'primary', 'submit', false );
			echo '</form>';
			Screen::close_card();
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
		echo '</form>';
		if ( SearchConsole::is_constant_configured() ) {
			echo '<p class="description">' . esc_html__( 'Configured via NOW_OPEN_SEO_GSC_KEY in wp-config.php.', 'now-open-seo' ) . '</p>';
		} else {
			echo ' ';
			Actions::open_form( 'gsc_disconnect', 'class="now-open-seo-inline"' );
			submit_button( __( 'Disconnect', 'now-open-seo' ), 'delete', 'submit', false );
			echo '</form>';
		}
		Screen::close_card();
	}
}
