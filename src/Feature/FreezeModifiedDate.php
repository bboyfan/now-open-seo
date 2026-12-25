<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps a published post's modified date when frozen, or sets a chosen custom
 * date, across classic editor, block editor and WooCommerce product saves.
 */
final class FreezeModifiedDate {

	private const TRANSIENT_PREFIX = 'now_open_seo_freeze_';
	private const TRANSIENT_TTL    = 30;

	/**
	 * Posts as they were before this request changed them.
	 *
	 * @var array<int,array{dates:array{post_modified:string,post_modified_gmt:string},published:bool}>
	 */
	private static array $originals = array();

	/**
	 * Dates WordPress meant to write where a kept or custom date replaced them.
	 *
	 * @var array<int,array{post_modified:string,post_modified_gmt:string}>
	 */
	private static array $replaced = array();

	public static function register(): void {
		add_action( 'woocommerce_before_product_object_save', array( self::class, 'capture_product' ) );
		add_filter( 'wp_insert_post_data', array( self::class, 'preserve_data' ), 9999, 2 );
		add_action( 'wp_after_insert_post', array( self::class, 'restore_date' ), 9999, 2 );
		// REST fields and meta boxes store the SEO values after the post row is written.
		add_action( 'now_open_seo_meta_saved', array( self::class, 'on_meta_saved' ), 10, 2 );
		// WooCommerce writes post_modified straight to the database in some saves.
		add_action( 'woocommerce_update_product', array( self::class, 'apply_dates' ) );
	}

	public static function capture( int $post_id ): void {
		if ( $post_id <= 0 || isset( self::$originals[ $post_id ] ) ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! self::managed( $post ) ) {
			return;
		}
		$first = false;
		// The block editor posts meta boxes in a second request that belongs to the same save.
		if ( isset( $_REQUEST['meta-box-loader'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only detects the request.
			$first = get_transient( self::TRANSIENT_PREFIX . $post_id );
			delete_transient( self::TRANSIENT_PREFIX . $post_id );
		}
		self::$originals[ $post_id ] = is_array( $first ) ? $first : array(
			'dates'     => array(
				'post_modified'     => $post->post_modified,
				'post_modified_gmt' => $post->post_modified_gmt,
			),
			'published' => 'publish' === $post->post_status,
		);
	}

	public static function capture_product( \WC_Product $product ): void {
		self::capture( $product->get_id() );
	}

	/**
	 * @param array<string,mixed> $data    Slashed post data.
	 * @param array<string,mixed> $postarr Sanitized post array.
	 * @return array<string,mixed>
	 */
	public static function preserve_data( array $data, array $postarr ): array {
		$post_id = absint( $postarr['ID'] ?? 0 );
		// Runs before the row is written, and before pre_post_update.
		self::capture( $post_id );
		$target  = isset( self::$originals[ $post_id ] ) ? self::target_dates( $post_id ) : null;
		if ( null === $target ) {
			return $data;
		}
		self::$replaced[ $post_id ] = array(
			'post_modified'     => (string) $data['post_modified'],
			'post_modified_gmt' => (string) $data['post_modified_gmt'],
		);

		return $target + $data;
	}

	public static function restore_date( int $post_id, \WP_Post $post ): void {
		if ( ! self::managed( $post ) ) {
			return;
		}
		self::apply_dates( $post_id );
		$stored = get_post( $post_id );
		// The REST API answers with this object.
		$post->post_modified     = $stored->post_modified;
		$post->post_modified_gmt = $stored->post_modified_gmt;

		if ( null !== self::target_dates( $post_id ) ) {
			// An autosave newer than a kept or custom date would be offered to the editor as unsaved work.
			$user_id  = get_current_user_id();
			$autosave = $user_id ? wp_get_post_autosave( $post_id, $user_id ) : false;
			if ( $autosave ) {
				wp_delete_post_revision( $autosave );
			}
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST && isset( self::$originals[ $post_id ] ) ) {
			set_transient( self::TRANSIENT_PREFIX . $post_id, self::$originals[ $post_id ], self::TRANSIENT_TTL );
		}
	}

	public static function on_meta_saved( string $type, int $id ): void {
		if ( 'post' === $type ) {
			self::apply_dates( $id );
		}
	}

	/**
	 * Write the date the post should have now, if the stored one differs.
	 */
	public static function apply_dates( int $post_id ): void {
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! self::managed( $post ) ) {
			return;
		}
		$dates = self::target_dates( $post_id );
		if ( null === $dates ) {
			// The freeze or custom date was removed after it had replaced the new date.
			$dates = self::$replaced[ $post_id ] ?? null;
			unset( self::$replaced[ $post_id ] );
		}
		if ( null === $dates || ( $dates['post_modified'] === $post->post_modified && $dates['post_modified_gmt'] === $post->post_modified_gmt ) ) {
			return;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $wpdb->posts, $dates, array( 'ID' => $post_id ), array( '%s', '%s' ), array( '%d' ) );
		clean_post_cache( $post_id );
	}

	private static function managed( ?\WP_Post $post ): bool {
		// Revisions and autosaves have their own post type, which is never managed.
		return $post && isset( ContentTypes::post_types()[ $post->post_type ] );
	}

	/**
	 * @return ?array{post_modified:string,post_modified_gmt:string}
	 */
	private static function target_dates( int $post_id ): ?array {
		$custom = SeoMetaStore::get( 'post', $post_id )->text( 'custom_modified_date' );

		return ( null === $custom ? null : self::parse_custom( $custom ) ) ?? self::kept_dates( $post_id );
	}

	/**
	 * The date a freeze holds on to. A first publication has none to keep.
	 *
	 * @return ?array{post_modified:string,post_modified_gmt:string}
	 */
	private static function kept_dates( int $post_id ): ?array {
		$original = self::$originals[ $post_id ] ?? null;
		if ( null === $original || ! $original['published'] ) {
			return null;
		}
		$frozen = Settings::enabled( 'freeze_modified_date' ) || '1' === SeoMetaStore::get( 'post', $post_id )->text( 'freeze_modified_date' );

		return $frozen ? $original['dates'] : null;
	}

	/**
	 * Converts custom date input to both site-local and GMT timestamps.
	 * Explicitly shifts to wp_timezone() so inputs carrying Z/+08:00 are never
	 * offset twice by get_gmt_from_date().
	 *
	 * @return ?array{post_modified:string,post_modified_gmt:string}
	 */
	public static function parse_custom( string $raw ): ?array {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return null;
		}
		$tz = wp_timezone();
		$dt = date_create_immutable( $raw, $tz );
		if ( false === $dt ) {
			return null;
		}
		$local = $dt->setTimezone( $tz )->format( 'Y-m-d H:i:s' );
		$gmt   = $dt->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );

		return array(
			'post_modified'     => $local,
			'post_modified_gmt' => $gmt,
		);
	}
}
