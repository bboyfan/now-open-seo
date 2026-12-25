<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

use NowOpenSeo\Domain\Meta\SeoOverrides;

defined( 'ABSPATH' ) || exit;

/**
 * All settings live in one autoloaded option. Defaults and value types are
 * defined here; labels belong to the admin form.
 */
final class Settings {

	public const OPTION = 'now_open_seo_settings';

	public const ORG_TYPES = array( 'Organization', 'OnlineStore', 'LocalBusiness', 'Store', 'Restaurant', 'Person' );

	private const DEFAULTS = array(
		'separator'               => '–',
		'home_title'              => '%%sitename%% %%page%% %%sep%% %%tagline%%',
		'home_description'        => '%%tagline%%',
		'default_image'           => '',
		'author_title'            => '%%title%% %%page%% %%sep%% %%sitename%%',
		'author_description'      => '%%author_bio%%',
		'author_index'            => true,
		'date_title'              => '%%title%% %%page%% %%sep%% %%sitename%%',
		'date_index'              => false,
		'search_title'            => '%%search%% %%page%% %%sep%% %%sitename%%',
		'notfound_title'          => '%%title%% %%sep%% %%sitename%%',
		'paged_noindex'           => false,
		'social_enabled'          => true,
		'twitter_card'            => 'summary_large_image',
		'twitter_site'            => '',
		'facebook_app_id'         => '',
		'schema_enabled'          => true,
		'org_type'                => 'Organization',
		'org_name'                => '',
		'org_alternate_name'      => '',
		'org_description'         => '',
		'org_legal_name'          => '',
		'org_logo'                => '',
		'org_email'               => '',
		'org_phone'               => '',
		'org_street'              => '',
		'org_locality'            => '',
		'org_region'              => '',
		'org_postal_code'         => '',
		'org_country'             => '',
		'org_tax_id'              => '',
		'org_iso6523'             => '',
		'org_price_range'         => '',
		'org_opening_hours'       => '',
		'org_latitude'            => '',
		'org_longitude'           => '',
		'org_cuisine'             => '',
		'org_menu'                => '',
		'org_accepts_reservations' => '',
		'org_same_as'             => '',
		'sitemap_enabled'         => true,
		'sitemap_authors'         => false,
		'sitemap_media'           => true,
		'news_enabled'            => false,
		'news_name'               => '',
		'ai_search'               => true,
		'ai_training'             => true,
		'robots_extra'            => '',
		'llms_enabled'            => false,
		'llms_intro'              => '',
		'agent_ready_enabled'     => false,
		'indexnow_enabled'        => false,
		'clean_filename'          => false,
		'freeze_modified_date'    => false,
		'seo_alerts_enabled'      => false,
		'seo_alerts_recipients'   => '',
		'redirect_on_move'        => true,
		'attachment_redirect'     => true,
		'strip_category_base'     => false,
		'strip_tag_base'          => false,
		'strip_product_cat_base'  => false,
		'strip_product_tag_base'  => false,
		'strip_replytocom'        => false,
		// Parameters added by ads, newsletters and social networks; * matches any ending.
		'redirect_ignored_params' => "utm_*\ngclid\ngbraid\nwbraid\nfbclid\nmsclkid\nttclid\nmc_cid\nmc_eid",
		'log_404'                 => true,
		'log_404_days'            => '30',
		'verify_google'           => '',
		'verify_bing'             => '',
		'verify_yandex'           => '',
		'verify_baidu'            => '',
		'verify_naver'            => '',
		'verify_pinterest'        => '',
		'verify_facebook'         => '',
		'return_policy_url'       => '',
		'return_policy_country'   => '',
		'return_policy_category'  => '',
		'return_policy_days'      => '',
		'return_policy_method'    => '',
		'return_policy_fees'      => '',
		'return_policy_refund'    => '',
		'handling_days_min'       => '',
		'handling_days_max'       => '',
		'transit_days_min'        => '',
		'transit_days_max'        => '',
		'feed_google'             => false,
		'feed_meta'               => false,
		'feed_reviews'            => false,
		'feed_condition'          => '',
		'gsc_property'            => '',
		'mcp_access'              => 'read',
		'mcp_builtin_enabled'     => false,
		'mcp_oauth_enabled'       => false,
	);

	private const URLS = array( 'default_image', 'org_logo', 'return_policy_url', 'org_menu' );

	private const MULTILINE = array( 'org_same_as', 'robots_extra', 'llms_intro', 'org_opening_hours', 'redirect_ignored_params' );

	private const DAYS = array( 'handling_days_min', 'handling_days_max', 'transit_days_min', 'transit_days_max' );

	private const CHOICES = array(
		'twitter_card'           => array( 'summary_large_image', 'summary' ),
		'org_type'               => self::ORG_TYPES,
		'feed_condition'         => array( '', 'new', 'refurbished', 'used' ),
		'mcp_access'             => array( 'off', 'read', 'write' ),
		'return_policy_category' => array( '', 'finite', 'unlimited', 'not_permitted' ),
		'return_policy_method'   => array( '', 'mail', 'in_store', 'kiosk' ),
		'return_policy_fees'     => array( '', 'free', 'customer_shipping' ),
		'return_policy_refund'   => array( '', 'full', 'credit', 'exchange' ),
	);

	/**
	 * Default of a setting, including the per-type families
	 * `pt_{post_type}_*` and `tax_{taxonomy}_*`. Null means unknown.
	 */
	public static function default( string $id ): string|bool|null {
		if ( isset( self::DEFAULTS[ $id ] ) ) {
			return self::DEFAULTS[ $id ];
		}
		if ( ! preg_match( '/^(pt|tax|archive)_([a-z0-9_-]+)_(title|description|index|schema|image)$/', $id, $part ) ) {
			return null;
		}

		return match ( $part[3] ) {
			'title'       => '%%title%% %%page%% %%sep%% %%sitename%%',
			'description' => 'pt' === $part[1] ? '%%excerpt%%' : '%%term_description%%',
			'index'       => true,
			'image'       => '',
			'schema'      => 'post' === $part[2] ? 'BlogPosting' : 'WebPage',
		};
	}

	public static function text( string $id ): string {
		return (string) self::value( $id );
	}

	public static function enabled( string $id ): bool {
		return (bool) self::value( $id );
	}

	/**
	 * Non-empty lines of a multi-line setting.
	 *
	 * @return string[]
	 */
	public static function lines( string $id ): array {
		return array_values( array_filter( array_map( 'trim', explode( "\n", self::text( $id ) ) ), 'strlen' ) );
	}

	/**
	 * Merge changes into the stored option. Always sanitizes and merges even if
	 * called before `init` registers the option's sanitize callback.
	 *
	 * @param array<string,mixed> $changes Values keyed by setting ID.
	 */
	public static function update( array $changes ): void {
		update_option( self::OPTION, self::sanitize( $changes ) );
	}

	/**
	 * Registered as the option's sanitize callback, so options.php, WP-CLI and
	 * imports share it. Settings that were not submitted keep their value, also
	 * those of a post type whose plugin is currently inactive.
	 *
	 * @return array<string,string|bool>
	 */
	public static function sanitize( mixed $input ): array {
		$stored = get_option( self::OPTION );
		$stored = is_array( $stored ) ? $stored : array();
		if ( ! is_array( $input ) ) {
			return $stored;
		}
		foreach ( $input as $id => $value ) {
			$id      = (string) $id;
			$default = self::default( $id );
			if ( null === $default ) {
				continue;
			}
			$stored[ $id ] = match ( true ) {
				is_bool( $default )                                                     => rest_sanitize_boolean( is_scalar( $value ) ? $value : false ),
				isset( self::CHOICES[ $id ] )                                           => in_array( $value, self::CHOICES[ $id ], true ) ? $value : $default,
				str_ends_with( $id, '_schema' )                                         => in_array( $value, SeoOverrides::SCHEMA_TYPES, true ) ? (string) $value : (string) $default,
				in_array( $id, self::URLS, true ) || str_ends_with( $id, '_image' )     => Sanitize::url( $value ),
				'log_404_days' === $id                                                  => is_numeric( $value ) && (int) $value > 0 ? (string) min( 365, (int) $value ) : (string) $default,
				'return_policy_days' === $id                                            => is_numeric( $value ) && (int) $value > 0 ? (string) min( 365, (int) $value ) : '',
				in_array( $id, self::DAYS, true )                                       => is_numeric( $value ) && (int) $value >= 0 ? (string) min( 365, (int) $value ) : '',
				'return_policy_country' === $id || 'org_country' === $id                => self::country_code( $value, 'org_country' === $id ),
				'twitter_site' === $id                                                  => self::twitter_handle( $value ),
				'separator' === $id                                                     => mb_substr( Sanitize::line( $value ), 0, 5, 'UTF-8' ),
				str_starts_with( $id, 'verify_' )                                       => self::verification_token( $value ),
				in_array( $id, self::MULTILINE, true )                                  => Sanitize::lines( $value ),
				default                                                                 => Sanitize::line( $value ),
			};
		}

		return $stored;
	}

	private static function country_code( mixed $value, bool $allow_freeform ): string {
		$clean = Sanitize::line( $value );
		if ( '' === $clean ) {
			return '';
		}
		$upper = strtoupper( $clean );
		if ( 1 === preg_match( '/^[A-Z]{2}$/', $upper ) ) {
			return $upper;
		}

		return $allow_freeform ? $clean : '';
	}

	private static function twitter_handle( mixed $value ): string {
		$clean = Sanitize::line( $value );
		if ( '' === $clean ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $clean ) ) {
			$path  = trim( (string) wp_parse_url( $clean, PHP_URL_PATH ), '/' );
			$clean = explode( '/', $path )[0] ?? '';
		}
		$handle = ltrim( trim( $clean ), '@' );

		return preg_match( '/^[A-Za-z0-9_]{1,15}$/', $handle ) ? '@' . $handle : '';
	}

	private static function value( string $id ): string|bool {
		$stored = get_option( self::OPTION );

		return is_array( $stored ) && array_key_exists( $id, $stored ) ? $stored[ $id ] : ( self::default( $id ) ?? '' );
	}

	/**
	 * Accept either the bare token or the whole meta tag copied from the console.
	 */
	private static function verification_token( mixed $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( preg_match( '/content\s*=\s*["\']([^"\']+)["\']/i', $value, $found ) ) {
			$value = $found[1];
		}

		return preg_match( '/^[A-Za-z0-9_\-.=]{4,256}$/', $value ) ? $value : '';
	}
}
