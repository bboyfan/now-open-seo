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

		Screen::open( 'redirects', __( 'Redirects', 'now-open-seo' ), __( 'Send visitors and search engines from old addresses to new ones. Changed addresses of posts and pages are handled for you.', 'now-open-seo' ) );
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
		if ( $result['rows'] || '' !== $search ) {
			self::search_form( $log, $search );
		}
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
		$log ? self::clear_log( $result['total'] ) : self::import_export();
		Screen::close();
	}

	private static function form(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Prefills the form.
		$rule     = RedirectStore::find( absint( $_GET['edit'] ?? 0 ) );
		$source   = $rule->source ?? wp_strip_all_tags( wp_unslash( $_GET['source'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Escaped below; encoded paths must stay intact.
		// phpcs:enable
		$matches  = array(
			'exact'  => __( 'This address only', 'now-open-seo' ),
			'prefix' => __( 'This address and everything below', 'now-open-seo' ),
			'regex'  => __( 'Regular expression', 'now-open-seo' ),
		);
		$statuses = array(
			301 => __( 'Permanent (301)', 'now-open-seo' ),
			302 => __( 'Temporary (302)', 'now-open-seo' ),
			307 => __( 'Temporary, keeps the request method (307)', 'now-open-seo' ),
			308 => __( 'Permanent, keeps the request method (308)', 'now-open-seo' ),
			410 => __( 'Gone for good (410)', 'now-open-seo' ),
			451 => __( 'Unavailable for legal reasons (451)', 'now-open-seo' ),
		);

		Screen::open_card( $rule ? __( 'Edit redirect', 'now-open-seo' ) : __( 'Add a redirect', 'now-open-seo' ) );
		Actions::open_form( 'redirect_save', 'class="now-open-seo-redirect-form"' );
		printf( '<input type="hidden" name="id" value="%d" />', absint( $rule->id ?? 0 ) );
		printf( '<label>%s<input type="text" name="source" value="%s" placeholder="/old-page/" required /></label>', esc_html__( 'Old address', 'now-open-seo' ), esc_attr( $source ) );
		printf( '<label data-when="status=301,302,307,308">%s<input type="text" name="target" value="%s" placeholder="/new-page/" /></label>', esc_html__( 'New address', 'now-open-seo' ), esc_attr( self::readable( $rule->target ?? '' ) ) );
		self::select( 'match', __( 'Applies to', 'now-open-seo' ), $matches, $rule->match ?? 'exact' );
		self::select( 'status', __( 'Type', 'now-open-seo' ), $statuses, (string) ( $rule->status ?? 301 ) );
		submit_button( $rule ? __( 'Save', 'now-open-seo' ) : __( 'Add redirect', 'now-open-seo' ), 'primary', 'submit', false );
		if ( $rule ) {
			printf( ' <a class="button" href="%s">%s</a>', esc_url( Menu::url( 'redirects' ) ), esc_html__( 'Cancel', 'now-open-seo' ) );
		}
		echo '</form><p class="description" data-when="match=regex">' . esc_html__( 'The new address can reuse captured groups as $1 to $9.', 'now-open-seo' ) . '</p>';
		Screen::close_card();
	}

	private static function clear_log( int $total ): void {
		if ( $total > 0 ) {
			Actions::open_form( 'log_clear' );
			submit_button( __( 'Empty the log', 'now-open-seo' ), 'delete', 'submit', false );
			echo '</form>';
		}
	}

	private static function import_export(): void {
		Screen::open_card( __( 'Import and export', 'now-open-seo' ), esc_html__( 'Columns: source, target, status, match (exact, prefix or regex), enabled (1 or 0). Only source and target are needed. A row with an existing source replaces that redirect.', 'now-open-seo' ) );
		echo '<div class="now-open-seo-actions"><div><strong>' . esc_html__( 'Import', 'now-open-seo' ) . '</strong>';
		Actions::open_form( 'redirects_import', 'enctype="multipart/form-data"' );
		echo '<input type="file" name="file" accept=".csv,text/csv" required aria-label="' . esc_attr__( 'CSV file', 'now-open-seo' ) . '" /> ';
		submit_button( __( 'Import CSV', 'now-open-seo' ), 'secondary', 'submit', false );
		echo '</form></div><div><strong>' . esc_html__( 'Export', 'now-open-seo' ) . '</strong>';
		Actions::open_form( 'redirects_export' );
		submit_button( __( 'Download CSV', 'now-open-seo' ), 'secondary', 'submit', false );
		echo '</form></div></div>';
		Screen::close_card();
	}

	/**
	 * @param array<int|string,string> $choices Labels keyed by value.
	 */
	private static function select( string $name, string $label, array $choices, string $current ): void {
		echo '<label>' . esc_html( $label ) . '<select name="' . esc_attr( $name ) . '">';
		foreach ( $choices as $value => $text ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( (string) $value ), selected( $current, (string) $value, false ), esc_html( $text ) );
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
		if ( ! $rows ) {
			self::nothing( __( 'No redirects. When you change the address of a post, one appears here by itself.', 'now-open-seo' ) );
			return;
		}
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

		self::table_head( array( __( 'Old address', 'now-open-seo' ), __( 'New address', 'now-open-seo' ), __( 'Type', 'now-open-seo' ), __( 'Visits', 'now-open-seo' ), __( 'Last used', 'now-open-seo' ) ), true );
		foreach ( $rows as $row ) {
			printf(
				'<tr%s><th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="%d" aria-label="%s" /></th><td><code>%s</code>%s%s</td><td>%s</td><td>%d</td><td>%s</td><td>%s</td></tr>',
				$row->enabled ? '' : ' class="now-open-seo-disabled"',
				absint( $row->id ),
				esc_attr( $row->source ),
				esc_html( $row->source ),
				'exact' === $row->match_type ? '' : ' <em>' . esc_html( 'prefix' === $row->match_type ? __( 'and below', 'now-open-seo' ) : __( 'regex', 'now-open-seo' ) ) . '</em>',
				self::row_actions( $row ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped there.
				'' === $row->target ? '–' : esc_html( self::readable( $row->target ) ),
				absint( $row->status ),
				esc_html( number_format_i18n( (int) $row->hits ) ),
				esc_html( self::ago( $row->last_hit ) )
			);
		}
		echo '</tbody></table>';
		echo '</form>';
	}

	private static function row_actions( object $row ): string {
		$actions = array( sprintf( '<a href="%s">%s</a>', esc_url( Menu::url( 'redirects', array( 'edit' => $row->id ) ) ), esc_html__( 'Edit', 'now-open-seo' ) ) );
		if ( 'regex' !== $row->match_type && $row->enabled ) {
			$actions[] = sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url( home_url( $row->source ) ), esc_html__( 'Test', 'now-open-seo' ) );
		}
		$button    = '<button type="submit" name="row" value="%s:%d" class="button-link%s">%s</button>';
		$actions[] = sprintf( $button, $row->enabled ? 'disable' : 'enable', absint( $row->id ), '', $row->enabled ? esc_html__( 'Disable', 'now-open-seo' ) : esc_html__( 'Enable', 'now-open-seo' ) );
		$actions[] = sprintf( $button, 'delete', absint( $row->id ), ' button-link-delete', esc_html__( 'Delete', 'now-open-seo' ) );

		return '<div class="row-actions visible">' . implode( ' | ', $actions ) . '</div>';
	}

	/**
	 * @param object[] $rows Log rows.
	 */
	private static function log_table( array $rows ): void {
		if ( ! $rows ) {
			self::nothing( __( 'Nobody asked for a missing page yet.', 'now-open-seo' ) );
			return;
		}
		self::table_head( array( __( 'Path', 'now-open-seo' ), __( 'Requests', 'now-open-seo' ), __( 'Last request', 'now-open-seo' ), __( 'Linked from', 'now-open-seo' ), '' ), false );
		foreach ( $rows as $row ) {
			printf(
				'<tr><td><code>%s</code></td><td class="is-short">%s</td><td class="is-short">%s</td><td>%s</td><td class="is-short"><a class="button button-small" href="%s">%s</a></td></tr>',
				esc_html( $row->path ),
				esc_html( number_format_i18n( (int) $row->hits ) ),
				esc_html( self::ago( $row->last_seen ) ),
				esc_html( '' === $row->referrer ? '–' : $row->referrer ),
				esc_url( Menu::url( 'redirects', array( 'source' => rawurlencode( $row->path ) ) ) ),
				esc_html__( 'Add redirect', 'now-open-seo' )
			);
		}
		echo '</tbody></table>';
	}

	/**
	 * @param string[] $headings Column headings.
	 */
	private static function table_head( array $headings, bool $checkboxes ): void {
		echo '<table class="widefat striped"><thead><tr>' . ( $checkboxes ? '<td class="check-column"><input type="checkbox" aria-label="' . esc_attr__( 'Select all', 'now-open-seo' ) . '" /></td>' : '' );
		foreach ( $headings as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
	}

	/**
	 * Shows letters such as Chinese ones; encoded delimiters like %26 keep their meaning.
	 */
	private static function readable( string $url ): string {
		return preg_replace_callback(
			'/(?:%[89A-F][0-9A-F])+/i',
			static fn( array $found ): string => 1 === preg_match( '//u', rawurldecode( $found[0] ) ) ? rawurldecode( $found[0] ) : $found[0],
			$url
		);
	}

	private static function nothing( string $text ): void {
		echo '<p class="now-open-seo-box">' . esc_html( $text ) . '</p>';
	}

	private static function ago( ?string $utc ): string {
		/* translators: %s: time span, for example "2 hours". */
		return $utc ? sprintf( __( '%s ago', 'now-open-seo' ), human_time_diff( (int) strtotime( $utc . ' UTC' ) ) ) : '–';
	}
}
