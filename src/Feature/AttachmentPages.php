<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Pages that only show an uploaded file lead to the content that uses it, or
 * to the file itself.
 */
final class AttachmentPages {

	public static function register(): void {
		// After redirect rules, before WordPress sends every visitor to the file.
		add_action( 'template_redirect', array( self::class, 'redirect' ), 1 );
	}

	public static function redirect(): void {
		if ( ! is_attachment() || ! Settings::enabled( 'attachment_redirect' ) ) {
			return;
		}
		$file = get_queried_object();
		if ( ! $file instanceof \WP_Post ) {
			return;
		}
		$parent = $file->post_parent && $file->post_parent !== $file->ID && is_post_publicly_viewable( $file->post_parent ) ? get_permalink( $file->post_parent ) : false;
		$url    = $parent ?: wp_get_attachment_url( $file->ID );
		if ( $url ) {
			// The file may be stored on another host.
			wp_redirect( $url, 301, 'NOW Open SEO' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			exit;
		}
	}
}
