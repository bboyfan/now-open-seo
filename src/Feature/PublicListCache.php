<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\Language;
use NowOpenSeo\Data\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the generated lists of public content until something in them may
 * have changed. A change raises the version, which is part of every key.
 */
final class PublicListCache {

	private const VERSION = 'now_open_seo_list_version';

	/**
	 * Safe to call from every list: WordPress adds the same callback only once.
	 */
	public static function register(): void {
		$changes = array(
			'update_option_' . Settings::OPTION,
			'add_option_' . Settings::OPTION,
			'update_option_blog_public',
			'now_open_seo_url_saved',
			'now_open_seo_meta_saved',
			'deleted_post',
			'trashed_post',
		);
		foreach ( $changes as $hook ) {
			add_action( $hook, array( self::class, 'flush' ) );
		}
	}

	public static function flush(): void {
		update_option( self::VERSION, (int) get_option( self::VERSION ) + 1, true );
	}

	/**
	 * @param string   $key   Names the list and whatever changes its content.
	 * @param callable $build Returns the list when no fresh copy is kept.
	 */
	public static function get( string $key, callable $build ): string {
		$name   = 'now_open_seo_list_' . md5( implode( '|', array( $key, home_url( '/' ), get_locale(), Language::current(), get_option( self::VERSION ) ) ) );
		$cached = get_transient( $name );
		if ( is_string( $cached ) ) {
			return $cached;
		}
		$list = (string) $build();
		set_transient( $name, $list, 15 * MINUTE_IN_SECONDS );

		return $list;
	}
}
