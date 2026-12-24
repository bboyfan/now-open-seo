<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Data\NotFoundStore;
use NowOpenSeo\Data\RedirectStore;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters of a list screen.

final class RedirectsPage {

	private const PER_PAGE = 50;

	public static function render(): void {
		$log    = 'log' === sanitize_key( $_GET['view'] ?? '' );
		$search = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
		$page   = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$offset = ( $page - 1 ) * self::PER_PAGE;
		$result = $log ? NotFoundStore::page( $search, self::PER_PAGE, $offset ) : RedirectStore::page( $search, self::PER_PAGE, $offset );

		echo '<div class="wrap"><h1>' . esc_html__( 'Redirects', 'now-open-seo' ) . '</h1>';
		settings_errors();
		printf(
			'<nav class="nav-tab-wrapper"><a class="nav-tab %s" href="%s">%s</a><a class="nav-tab %s" href="%s">%s</a></nav>',
			$log ? '' : 'nav-tab-active',
			esc_url( Menu::url( 'redirects' ) ),
			esc_html__( 'Rules', 'now-open-seo' ),
			$log ? 'nav-tab-active' : '',
			esc_url( Menu::url( 'redirects', array( 'view' => 'log' ) ) ),
			esc_html__( 'Missing pages (404)', 'now-open-seo' )
		);
		if ( ! $log ) {
			self::form();
		}
		self::search_form( $log, $search );
		$log ? self::log_table( $result['rows'] ) : self::rule_table( $result['rows'] );
		$links = paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%' ),
				'format'  => '',
				'current' => $page,
				'total'   => max( 1, (int) ceil( $result['total'] / self::PER_PAGE ) ),
			)
		);
		if ( $links ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>';
		}
		if ( ! $log ) {
			self::import_export();
		}
		echo '</div>';
	}

	private static function form(): void {
		$source   = wp_strip_all_tags( wp_unslash( $_GET['source'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Prefills an escaped input; encoded paths must stay intact.
		$matches  = array(
			'exact'  => __( 'Exact path', 'now-open-seo' ),
			'prefix' => __( 'Path and everything below', 'now-open-seo' ),
			'regex'  => __( 'Regular expression', 'now-open-seo' ),
		);
		$statuses = array(
			301 => __( '301 Moved permanently', 'now-open-seo' ),
			302 => __( '302 Found (temporary)', 'now-open-seo' ),
			307 => __( '307 Temporary redirect', 'now-open-seo' ),
			308 => __( '308 Permanent redirect', 'now-open-seo' ),
			410 => __( '410 Gone', 'now-open-seo' ),
			451 => __( '451 Unavailable for legal reasons', 'now-open-seo' ),
		);

		Actions::open_form( 'redirect_save', 'class="now-open-seo-redirect-form"' );
		printf( '<label>%s<input type="text" name="source" value="%s" placeholder="/old-page/" required /></label>', esc_html__( 'From', 'now-open-seo' ), esc_attr( $source ) );
		printf( '<label>%s<input type="text" name="target" placeholder="/new-page/" /></label>', esc_html__( 'To', 'now-open-seo' ) );
		self::select( 'match', __( 'Match', 'now-open-seo' ), $matches );
		self::select( 'status', __( 'Type', 'now-open-seo' ), $statuses );
		submit_button( __( 'Add redirect', 'now-open-seo' ), 'primary', 'submit', false );
		echo '</form><p class="description">' . esc_html__( 'Regular expressions can reuse captured groups as $1 to $9 in the target. Saving an existing source replaces it.', 'now-open-seo' ) . '</p>';
	}

	private static function import_export(): void {
		echo '<h2>' . esc_html__( 'Import and export', 'now-open-seo' ) . '</h2>';
		Actions::open_form( 'redirects_export' );
		submit_button( __( 'Download CSV', 'now-open-seo' ), 'secondary', 'submit', false );
		echo '</form><br />';
		Actions::open_form( 'redirects_import', 'enctype="multipart/form-data"' );
		echo '<input type="file" name="file" accept=".csv,text/csv" required aria-label="' . esc_attr__( 'CSV file', 'now-open-seo' ) . '" /> ';
		submit_button( __( 'Import CSV', 'now-open-seo' ), 'secondary', 'submit', false );
		echo '</form><p class="description">' . esc_html__( 'Columns: source, target, status, match (exact, prefix or regex), enabled (1 or 0). Only source and target are needed. A row with an existing source replaces that redirect.', 'now-open-seo' ) . '</p>';
	}

	/**
	 * @param array<int|string,string> $choices Labels keyed by value.
	 */
	private static function select( string $name, string $label, array $choices ): void {
		echo '<label>' . esc_html( $label ) . '<select name="' . esc_attr( $name ) . '">';
		foreach ( $choices as $value => $text ) {
			printf( '<option value="%s">%s</option>', esc_attr( (string) $value ), esc_html( $text ) );
		}
		echo '</select></label>';
	}

	private static function search_form( bool $log, string $search ): void {
		printf(
			'<form method="get" class="search-box"><input type="hidden" name="page" value="%s" />%s<label class="screen-reader-text" for="now-open-seo-search">%s</label><input type="search" id="now-open-seo-search" name="s" value="%s" /> <button class="button">%s</button></form>',
			esc_attr( Menu::SLUG . '-redirects' ),
			$log ? '<input type="hidden" name="view" value="log" />' : '',
			esc_html__( 'Search paths', 'now-open-seo' ),
			esc_attr( $search ),
			esc_html__( 'Search', 'now-open-seo' )
		);
	}

	/**
	 * @param object[] $rows Redirect rows.
	 */
	private static function rule_table( array $rows ): void {
		Actions::open_form( 'redirect_bulk' );
		printf(
			'<div class="tablenav top"><select name="bulk" aria-label="%s"><option value="">%s</option><option value="enable">%s</option><option value="disable">%s</option><option value="delete">%s</option></select> <button class="button">%s</button></div>',
			esc_attr__( 'Bulk actions', 'now-open-seo' ),
			esc_html__( 'Bulk actions', 'now-open-seo' ),
			esc_html__( 'Enable', 'now-open-seo' ),
			esc_html__( 'Disable', 'now-open-seo' ),
			esc_html__( 'Delete', 'now-open-seo' ),
			esc_html__( 'Apply', 'now-open-seo' )
		);
		self::table_head( array( __( 'From', 'now-open-seo' ), __( 'To', 'now-open-seo' ), __( 'Type', 'now-open-seo' ), __( 'Hits', 'now-open-seo' ), __( 'Last used', 'now-open-seo' ) ), true );
		foreach ( $rows as $row ) {
			printf(
				'<tr%s><th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="%d" aria-label="%s" /></th><td><code>%s</code>%s</td><td>%s</td><td>%d</td><td>%s</td><td>%s</td></tr>',
				$row->enabled ? '' : ' class="now-open-seo-disabled"',
				absint( $row->id ),
				esc_attr( $row->source ),
				esc_html( $row->source ),
				'exact' === $row->match_type ? '' : ' <em>' . esc_html( 'prefix' === $row->match_type ? __( 'and below', 'now-open-seo' ) : __( 'regex', 'now-open-seo' ) ) . '</em>',
				esc_html( rawurldecode( $row->target ) ),
				absint( $row->status ),
				esc_html( number_format_i18n( (int) $row->hits ) ),
				esc_html( self::ago( $row->last_hit ) )
			);
		}
		self::table_end( $rows, 6, __( 'No redirects yet.', 'now-open-seo' ) );
		echo '</form>';
	}

	/**
	 * @param object[] $rows Log rows.
	 */
	private static function log_table( array $rows ): void {
		self::table_head( array( __( 'Path', 'now-open-seo' ), __( 'Requests', 'now-open-seo' ), __( 'Last request', 'now-open-seo' ), __( 'Linked from', 'now-open-seo' ), '' ), false );
		foreach ( $rows as $row ) {
			printf(
				'<tr><td><code>%s</code></td><td>%s</td><td>%s</td><td>%s</td><td><a class="button button-small" href="%s">%s</a></td></tr>',
				esc_html( $row->path ),
				esc_html( number_format_i18n( (int) $row->hits ) ),
				esc_html( self::ago( $row->last_seen ) ),
				esc_html( $row->referrer ),
				esc_url( Menu::url( 'redirects', array( 'source' => rawurlencode( $row->path ) ) ) ),
				esc_html__( 'Add redirect', 'now-open-seo' )
			);
		}
		self::table_end( $rows, 5, __( 'No missing pages recorded.', 'now-open-seo' ) );
	}

	/**
	 * @param string[] $headings Column headings.
	 */
	private static function table_head( array $headings, bool $checkboxes ): void {
		echo '<table class="widefat striped"><thead><tr>' . ( $checkboxes ? '<td class="check-column"><input type="checkbox" /></td>' : '' );
		foreach ( $headings as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
	}

	/**
	 * @param object[] $rows Rows that were printed.
	 */
	private static function table_end( array $rows, int $columns, string $empty ): void {
		if ( ! $rows ) {
			printf( '<tr><td colspan="%d">%s</td></tr>', absint( $columns ), esc_html( $empty ) );
		}
		echo '</tbody></table>';
	}

	private static function ago( ?string $utc ): string {
		/* translators: %s: time span, for example "2 hours". */
		return $utc ? sprintf( __( '%s ago', 'now-open-seo' ), human_time_diff( (int) strtotime( $utc . ' UTC' ) ) ) : '–';
	}
}
