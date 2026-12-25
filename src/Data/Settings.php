<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

defined( 'ABSPATH' ) || exit;

/**
 * All settings live in one autoloaded option. Defaults and value types are
 * defined here; labels belong to the admin form.
 */
final class Settings {

	public const OPTION = 'now_open_seo_settings';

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
		'social_enabled'          => true,
		'twitter_card'            => 'summary_large_image',
		'twitter_site'            => '',
		'facebook_app_id'         => '',
		'schema_enabled'          => true,
		'org_type'                => 'Organization',
		'org_name'                => '',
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
		'org_price_range'         => '',
		'org_opening_hours'       => '',
		'org_latitude'            => '',
		'org_longitude'           => '',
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
		'indexnow_enabled'        => false,
		'redirect_on_move'        => true,
		'attachment_redirect'     => true,
		'strip_category_base'     => false,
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
		'feed_google'             => false,
		'feed_meta'               => false,
		'feed_reviews'            => false,
		'feed_condition'          => '',
		'gsc_property'            => '',
		'mcp_access'              => 'read',
	);

	private const URLS = array( 'default_image', 'org_logo', 'return_policy_url' );

	private const MULTILINE = array( 'org_same_as', 'robots_extra', 'llms_intro', 'org_opening_hours', 'redirect_ignored_params' );

	private const CHOICES = array(
		'twitter_card'   => array( 'summary_large_image', 'summary' ),
		'org_type'       => array( 'Organization', 'OnlineStore', 'LocalBusiness', 'Store', 'Restaurant', 'Person' ),
		'feed_condition' => array( '', 'new', 'refurbished', 'used' ),
		'mcp_access'     => array( 'off', 'read', 'write' ),
	);

	/**
	 * Default of a setting, including the per-type families
	 * `pt_{post_type}_*` and `tax_{taxonomy}_*`. Null means unknown.
	 */
	public static function default( string $id ): string|bool|null {
		if ( isset( self::DEFAULTS[ $id ] ) ) {
			return self::DEFAULTS[ $id ];
		}
		if ( ! preg_match( '/^(pt|tax|archive)_(.+)_(title|description|index|schema|image)$/', $id, $part ) ) {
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
	 * Merge changes into the stored option.
	 *
	 * @param array<string,mixed> $changes Values keyed by setting ID.
	 */
	public static function update( array $changes ): void {
		update_option( self::OPTION, $changes );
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
			$default = self::default( (string) $id );
			if ( null === $default ) {
				continue;
			}
			$stored[ $id ] = match ( true ) {
				is_bool( $default )               => rest_sanitize_boolean( is_scalar( $value ) ? $value : false ),
				isset( self::CHOICES[ $id ] )     => in_array( $value, self::CHOICES[ $id ], true ) ? $value : $default,
				in_array( $id, self::URLS, true ) || str_ends_with( (string) $id, '_image' ) => Sanitize::url( $value ),
				'log_404_days' === $id            => (string) min( 365, max( 1, (int) $value ) ),
				str_starts_with( $id, 'verify_' ) => self::verification_token( $value ),
				in_array( $id, self::MULTILINE, true ) => Sanitize::lines( $value ),
				default                           => Sanitize::line( $value ),
			};
		}

		return $stored;
	}

	private static function value( string $id ): string|bool {
		$stored = get_option( self::OPTION );

		return $stored[ $id ] ?? self::default( $id ) ?? '';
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
