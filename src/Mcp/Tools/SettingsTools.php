<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Mcp\Tools;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Mcp\AbilitiesRegistrar;
use NowOpenSeo\Mcp\ToolResult;

defined( 'ABSPATH' ) || exit;

/**
 * Site-wide settings an AI agent may read and change. Access rules,
 * verification codes, credentials, logging and raw robots.txt rules are not
 * among them.
 */
final class SettingsTools {

	/**
	 * Besides these, the templates and rules of each content type.
	 */
	private const KEYS = array(
		'separator',
		'home_title',
		'home_description',
		'search_title',
		'notfound_title',
		'date_title',
		'date_index',
		'author_title',
		'author_description',
		'author_index',
		'paged_noindex',
		'default_image',
		'social_enabled',
		'twitter_card',
		'twitter_site',
		'schema_enabled',
		'org_type',
		'org_name',
		'org_alternate_name',
		'org_description',
		'org_legal_name',
		'org_logo',
		'org_email',
		'org_phone',
		'org_street',
		'org_locality',
		'org_region',
		'org_postal_code',
		'org_country',
		'org_tax_id',
		'org_iso6523',
		'org_price_range',
		'org_opening_hours',
		'org_latitude',
		'org_longitude',
		'org_cuisine',
		'org_menu',
		'org_accepts_reservations',
		'org_same_as',
		'sitemap_enabled',
		'sitemap_authors',
		'sitemap_media',
		'news_enabled',
		'news_name',
		'ai_search',
		'ai_training',
		'llms_enabled',
		'llms_intro',
		'agent_ready_enabled',
		'clean_filename',
		'freeze_modified_date',
		'strip_category_base',
		'strip_tag_base',
		'strip_product_cat_base',
		'strip_product_tag_base',
		'strip_replytocom',
		'attachment_redirect',
		'redirect_on_move',
		'return_policy_url',
		'return_policy_country',
		'return_policy_category',
		'return_policy_days',
		'return_policy_method',
		'return_policy_fees',
		'return_policy_refund',
		'handling_days_min',
		'handling_days_max',
		'transit_days_min',
		'transit_days_max',
		'feed_google',
		'feed_meta',
		'feed_reviews',
		'feed_condition',
	);

	/**
	 * Settings that also take a JSON number.
	 */
	private const NUMERIC = array(
		'return_policy_days',
		'handling_days_min',
		'handling_days_max',
		'transit_days_min',
		'transit_days_max',
		'org_latitude',
		'org_longitude',
	);

	/**
	 * Besides `*_schema`, settings with fixed choices or day counts: sanitizing
	 * replaces what it does not accept, so the value must survive unchanged.
	 */
	private const EXACT = array(
		'twitter_card',
		'org_type',
		'feed_condition',
		'return_policy_category',
		'return_policy_method',
		'return_policy_fees',
		'return_policy_refund',
		'return_policy_days',
		'handling_days_min',
		'handling_days_max',
		'transit_days_min',
		'transit_days_max',
	);

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function definitions(): array {
		$value = array( 'type' => array( 'string', 'boolean', 'number' ) );

		return array(
			array(
				'name'        => 'get-settings',
				'label'       => __( 'Get SEO settings', 'now-open-seo' ),
				'description' => __( 'Returns the site-wide SEO settings that can be changed here: titles and description templates, indexing rules, social, business, sitemap, crawler, address and shop settings.', 'now-open-seo' ),
				'properties'  => array(),
				'required'    => array(),
				'annotations' => AbilitiesRegistrar::READ,
				'permission'  => array( AbilitiesRegistrar::class, 'can_manage' ),
				'execute'     => static fn(): array => array( 'settings' => (object) self::values( self::keys() ) ),
			),
			array(
				'name'        => 'update-settings',
				'label'       => __( 'Update SEO settings', 'now-open-seo' ),
				'description' => __( 'Changes site-wide SEO settings, named as get-settings returns them. Call with dry_run true first, show the user the before and after values, then call with confirm true.', 'now-open-seo' ),
				'properties'  => array(
					'values'  => array(
						'type'                 => 'object',
						'patternProperties'    => array( '_title$' => $value + array( 'maxLength' => 500 ) ),
						'additionalProperties' => $value + array( 'maxLength' => 2000 ),
					),
					'dry_run' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'confirm' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'required'    => array( 'values' ),
				'annotations' => AbilitiesRegistrar::REPLACE,
				'permission'  => array( AbilitiesRegistrar::class, 'can_manage' ),
				'execute'     => self::update( ... ),
			),
		);
	}

	/**
	 * @param array<string,mixed> $input
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function update( array $input ): array|\WP_Error {
		$changes = (array) $input['values'];
		$names   = array_map( 'strval', array_keys( $changes ) );
		$refused = array_values( array_diff( $names, self::keys() ) );
		if ( $refused ) {
			return ToolResult::error( 'setting_not_allowed', __( 'Some settings cannot be changed here. Nothing was saved.', 'now-open-seo' ), array( 'refused' => $refused ), false, 403 );
		}
		$after   = array_intersect_key( Settings::sanitize( $changes ), $changes );
		$invalid = self::invalid_keys( $changes, $after );
		if ( $invalid ) {
			return ToolResult::error( 'invalid_param', __( 'Some values are not valid. Nothing was saved.', 'now-open-seo' ), array( 'fields' => $invalid ) );
		}
		$result = array(
			'before' => (object) self::values( $names ),
			'after'  => (object) $after,
		);
		if ( $input['dry_run'] ?? false ) {
			return $result;
		}
		if ( true !== ( $input['confirm'] ?? false ) ) {
			return ToolResult::error( 'confirmation_required', __( 'Show the user these changes, then call again with confirm true.', 'now-open-seo' ), $result );
		}
		Settings::update( $changes );

		return $result;
	}

	/**
	 * Settings whose value has the wrong type or would be lost or replaced.
	 *
	 * @param array<string,mixed>       $changes
	 * @param array<string,string|bool> $clean   The same settings after sanitizing.
	 * @return string[]
	 */
	private static function invalid_keys( array $changes, array $clean ): array {
		$invalid = array();
		foreach ( $changes as $key => $value ) {
			$valid = match ( true ) {
				is_bool( Settings::default( $key ) )                                                      => is_bool( $value ),
				! is_string( $value ) && ( is_bool( $value ) || ! in_array( $key, self::NUMERIC, true ) ) => false,
				in_array( $key, self::EXACT, true ) || str_ends_with( $key, '_schema' )                   => (string) $value === $clean[ $key ],
				default                                                                                   => '' === $value || '' !== $clean[ $key ],
			};
			if ( ! $valid ) {
				$invalid[] = $key;
			}
		}

		return $invalid;
	}

	/**
	 * @return string[]
	 */
	private static function keys(): array {
		$keys = self::KEYS;
		foreach ( ContentTypes::post_types() as $name => $type ) {
			array_push( $keys, "pt_{$name}_title", "pt_{$name}_description", "pt_{$name}_index", "pt_{$name}_image", "pt_{$name}_schema" );
			if ( $type->has_archive && 'product' !== $name ) {
				array_push( $keys, "archive_{$name}_title", "archive_{$name}_description", "archive_{$name}_index", "archive_{$name}_image" );
			}
		}
		foreach ( array_keys( ContentTypes::taxonomies() ) as $name ) {
			array_push( $keys, "tax_{$name}_title", "tax_{$name}_description", "tax_{$name}_index", "tax_{$name}_image" );
		}

		return $keys;
	}

	/**
	 * @param string[] $keys
	 * @return array<string,string|bool>
	 */
	private static function values( array $keys ): array {
		$values = array();
		foreach ( $keys as $key ) {
			$values[ $key ] = is_bool( Settings::default( $key ) ) ? Settings::enabled( $key ) : Settings::text( $key );
		}

		return $values;
	}
}
