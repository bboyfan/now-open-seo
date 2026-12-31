<?php
/**
 * Removes everything the plugin stored, on every site of a network.
 *
 * @package NowOpenSeo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Removes this plugin's own rows and tables.
$now_open_seo_clean = static function (): void {
	global $wpdb;
	$prefix = $wpdb->esc_like( '_now_open_seo_' ) . '%';
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $prefix ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $prefix ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key = %s", '_now_open_seo_oauth_tokens' ) );
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_now_open_seo_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_now_open_seo_' ) . '%'
		)
	);
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}now_open_seo_redirects, {$wpdb->prefix}now_open_seo_404, {$wpdb->prefix}now_open_seo_broken_links" );
	foreach ( array( 'settings', 'db_version', 'indexnow_key', 'indexnow_log', 'gsc_account', 'short_urls', 'list_version', 'alerts_state', 'broken_links_state', 'oauth_clients', 'oauth_codes', 'oauth_tokens', 'oauth_token_index' ) as $option ) {
		delete_option( 'now_open_seo_' . $option );
	}
	wp_unschedule_hook( 'now_open_seo_daily' );
	wp_unschedule_hook( 'now_open_seo_indexnow' );
	wp_unschedule_hook( 'now_open_seo_broken_links_batch' );
};

if ( is_multisite() ) {
	// Sites marked as deleted keep their tables, so they are cleaned too.
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $now_open_seo_site ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		switch_to_blog( $now_open_seo_site );
		$now_open_seo_clean();
		restore_current_blog();
	}
	wp_cache_flush();
} else {
	$now_open_seo_clean();
	wp_cache_flush();
}
