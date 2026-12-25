<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\RedirectStore;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Redirect\RedirectRule;
use NowOpenSeo\Domain\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Applies redirect rules and creates one when a public address changes.
 */
final class Redirects {

	private static bool $gone = false;

	public static function register(): void {
		// Before WordPress guesses a similar URL for a missing page.
		add_action( 'template_redirect', array( self::class, 'apply' ), 0 );
		add_action( 'now_open_seo_url_saved', array( self::class, 'follow_move' ), 5, 3 );
	}

	public static function apply(): void {
		if ( is_preview() || is_customize_preview() ) {
			return;
		}
		$path  = Request::path();
		$query = Request::query();
		list( $matched, $ignored ) = RedirectRule::split_query( $query, Settings::lines( 'redirect_ignored_params' ) );
		foreach ( RedirectStore::candidates( $path, $query, $matched ) as $rule ) {
			$target = $rule->resolve( $path, $matched, $ignored )
				// A rule may name an ignored parameter itself.
				?? $rule->resolve( $path, $query );
			if ( null === $target ) {
				continue;
			}
			if ( $rule->status >= 400 ) {
				RedirectStore::record_hit( $rule->id );
				self::send_gone( $rule->status );

				return;
			}
			$url = str_starts_with( $target, '/' ) ? home_url( $target ) : $target;
			if ( self::is_same_destination( $path, $query, $url ) ) {
				continue;
			}
			RedirectStore::record_hit( $rule->id );
			// Administrators may redirect to other sites on purpose.
			wp_redirect( $url, $rule->status, 'NOW Open SEO' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			exit;
		}
	}

	/**
	 * Prevent self-redirect loops. Only percent-encoding may differ: a redirect
	 * that changes the case or the trailing slash goes somewhere else.
	 */
	private static function is_same_destination( string $path, string $query, string $target_url ): bool {
		$rel = Url::relative( $target_url, home_url( '/' ) );
		if ( null === $rel ) {
			return false;
		}
		list( $target_path, $target_query ) = array_pad( explode( '?', explode( '#', $rel, 2 )[0], 2 ), 2, '' );

		return rawurldecode( $target_path ) === rawurldecode( $path ) && rawurldecode( $target_query ) === rawurldecode( $query );
	}

	public static function is_gone(): bool {
		return self::$gone;
	}

	public static function follow_move( ?string $before, ?string $after, \WP_Post|\WP_Term $changed ): void {
		if ( null === $after || $before === $after || ! Settings::enabled( 'redirect_on_move' ) || str_contains( $before . $after, '?' ) ) {
			return;
		}
		$new = Request::relative( $after );
		RedirectStore::release( $new );
		if ( null === $before ) {
			return;
		}
		$old          = Request::relative( $before );
		$has_children = $changed instanceof \WP_Post
			? is_post_type_hierarchical( $changed->post_type ) && get_children( array( 'post_parent' => $changed->ID, 'post_type' => $changed->post_type, 'numberposts' => 1, 'fields' => 'ids' ) ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			: true; // Term archives have paginated URLs below them.

		RedirectStore::retarget( $old, $new );
		RedirectStore::save( new RedirectRule( $old, $new, 301, $has_children ? 'prefix' : 'exact' ) );
	}

	/**
	 * Show the theme's 404 page with a "gone" status.
	 */
	private static function send_gone( int $status ): void {
		global $wp_query;
		self::$gone = true;
		$wp_query->set_404();
		PageContext::reset();
		// WordPress would otherwise redirect to a page with a similar address.
		remove_action( 'template_redirect', 'wp_old_slug_redirect' );
		remove_action( 'template_redirect', 'redirect_canonical' );
		status_header( $status );
		nocache_headers();
	}
}
