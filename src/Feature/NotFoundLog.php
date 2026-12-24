<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\Database;
use NowOpenSeo\Data\NotFoundStore;
use NowOpenSeo\Data\Settings;

defined( 'ABSPATH' ) || exit;

final class NotFoundLog {

	public static function register(): void {
		// After every redirect had its chance.
		add_action( 'template_redirect', array( self::class, 'record' ), 99 );
		add_action( Database::DAILY_EVENT, static fn() => NotFoundStore::prune( (int) Settings::text( 'log_404_days' ) ) );
	}

	public static function record(): void {
		if ( is_404() && ! Redirects::is_gone() && Settings::enabled( 'log_404' ) ) {
			NotFoundStore::record( Request::path(), (string) wp_get_raw_referer() );
		}
	}
}
