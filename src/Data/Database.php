<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

defined( 'ABSPATH' ) || exit;

final class Database {

	public const DAILY_EVENT = 'now_open_seo_daily';

	private const VERSION = '3';
	private const OPTION  = 'now_open_seo_db_version';

	public static function redirects(): string {
		global $wpdb;

		return $wpdb->prefix . 'now_open_seo_redirects';
	}

	public static function not_found(): string {
		global $wpdb;

		return $wpdb->prefix . 'now_open_seo_404';
	}

	public static function broken_links(): string {
		global $wpdb;

		return $wpdb->prefix . 'now_open_seo_broken_links';
	}

	/**
	 * Runs on every load; also covers new sites of a network and updates.
	 */
	public static function maybe_install(): void {
		if ( self::VERSION !== (string) get_option( self::OPTION ) ) {
			self::install();
		}
	}

	public static function install( bool $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'deleted' => 0, 'number' => 0 ) ) as $site_id ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				switch_to_blog( (int) $site_id );
				self::install_site();
				restore_current_blog();
			}

			return;
		}
		self::install_site();
	}

	private static function install_site(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset   = $wpdb->get_charset_collate();
		$redirects    = self::redirects();
		$not_found    = self::not_found();
		$broken_links = self::broken_links();

		dbDelta(
			"CREATE TABLE {$redirects} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source text NOT NULL,
			source_hash char(32) NOT NULL,
			match_type varchar(10) NOT NULL DEFAULT 'exact',
			target text NOT NULL,
			status smallint(5) unsigned NOT NULL DEFAULT 301,
			enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			last_hit datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY source_match (source_hash,match_type),
			KEY match_type (match_type),
			KEY enabled_match (enabled,match_type)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$not_found} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			path text NOT NULL,
			path_hash char(32) NOT NULL,
			referrer text NOT NULL,
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY path_hash (path_hash),
			KEY last_seen (last_seen),
			KEY hits_seen (hits,last_seen)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$broken_links} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url text NOT NULL,
			url_hash char(32) NOT NULL,
			status varchar(40) NOT NULL DEFAULT '',
			content_type varchar(120) NOT NULL DEFAULT '',
			anchor text NOT NULL,
			source_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source_type varchar(32) NOT NULL DEFAULT 'post',
			source_title text NOT NULL,
			source_url text NOT NULL,
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			last_checked datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY url_source (url_hash,source_id),
			KEY status (status),
			KEY last_checked (last_checked)
			) {$charset};"
		);
		if ( ! wp_next_scheduled( self::DAILY_EVENT ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::DAILY_EVENT );
		}
		update_option( self::OPTION, self::VERSION );
	}
}
