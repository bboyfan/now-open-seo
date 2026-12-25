<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrites another SEO plugin's site-wide options into our settings. Only what
 * has a counterpart and a value is returned.
 */
final class SettingsMap {

	/**
	 * Yoast stores the separator as a code. Its "gt" and "lt" codes print the
	 * opposite signs.
	 */
	private const YOAST_SEPARATORS = array(
		'sc-dash'   => '-',
		'sc-ndash'  => '–',
		'sc-mdash'  => '—',
		'sc-colon'  => ':',
		'sc-middot' => '·',
		'sc-bull'   => '•',
		'sc-star'   => '*',
		'sc-smstar' => '⋆',
		'sc-pipe'   => '|',
		'sc-tilde'  => '~',
		'sc-laquo'  => '«',
		'sc-raquo'  => '»',
		'sc-lt'     => '>',
		'sc-gt'     => '<',
	);

	private const ORG_TYPES = array( 'Organization', 'OnlineStore', 'LocalBusiness', 'Store', 'Restaurant', 'Person' );

	/**
	 * Schema.org organization types that are not a place to visit.
	 */
	private const NOT_LOCAL = array(
		'Airline',
		'CollegeOrUniversity',
		'Consortium',
		'Cooperative',
		'Corporation',
		'DanceGroup',
		'EducationalOrganization',
		'ElementarySchool',
		'FundingScheme',
		'GovernmentOrganization',
		'HighSchool',
		'LibrarySystem',
		'MedicalOrganization',
		'MiddleSchool',
		'MusicGroup',
		'NewsMediaOrganization',
		'NGO',
		'OnlineBusiness',
		'PerformingGroup',
		'PoliticalParty',
		'Preschool',
		'Project',
		'ResearchOrganization',
		'School',
		'SearchRescueOrganization',
		'SportsOrganization',
		'SportsTeam',
		'TheaterGroup',
		'WorkersUnion',
	);

	/**
	 * Food places whose type name does not end in "Restaurant".
	 */
	private const EATERIES = array( 'CafeOrCoffeeShop', 'FoodEstablishment', 'IceCreamShop' );

	/**
	 * @param string              $source   seopress, yoast or rankmath.
	 * @param array<string,mixed> $options  The source's options keyed by option name.
	 * @param array<string,mixed> $defaults Our defaults keyed by setting ID. A template
	 *                                      that only repeats its default is left out.
	 * @return array<string,string|bool> Keyed by our setting ID.
	 */
	public static function convert( string $source, array $options, array $defaults ): array {
		$found    = match ( $source ) {
			'seopress' => self::seopress( $options ),
			'yoast'    => self::yoast( $options ),
			'rankmath' => self::rankmath( $options ),
		};
		$settings = array();
		foreach ( $found as $id => $value ) {
			if ( is_string( $value ) && ( str_ends_with( $id, '_title' ) || str_ends_with( $id, '_description' ) ) ) {
				$value = VariableMap::convert( $source, $value );
				if ( 'date_title' === $id ) {
					$value = str_replace( '%%date%%', '%%title%%', $value );
				}
				$default = $defaults[ $id ] ?? null;
				// Ours is then the same template, and it also numbers pages.
				$strip = static fn( string $tpl ): string => trim( (string) preg_replace( '/ {2,}/', ' ', str_replace( '%%page%%', '', $tpl ) ) );
				if ( is_string( $default ) && ( $default === $value || $strip( $default ) === $strip( $value ) ) ) {
					continue;
				}
			}
			if ( '' !== $value ) {
				$settings[ $id ] = $value;
			}
		}

		return $settings;
	}

	/**
	 * @param array<string,mixed> $options Options by name.
	 * @return array<string,string|bool> Templates still in SEOPress variables.
	 */
	private static function seopress( array $options ): array {
		$titles   = self::group( $options, 'seopress_titles_option_name' );
		$social   = self::group( $options, 'seopress_social_option_name' );
		$advanced = self::group( $options, 'seopress_advanced_option_name' );
		$pro      = self::group( $options, 'seopress_pro_option_name' );
		$sitemap  = self::group( $options, 'seopress_xml_sitemap_option_name' );
		$toggle   = self::group( $options, 'seopress_toggle' );
		$indexing = self::group( $options, 'seopress_instant_indexing_option_name' );

		$found = self::copy(
			$titles,
			array(
				'separator'          => 'seopress_titles_sep',
				'home_title'         => 'seopress_titles_home_site_title',
				'home_description'   => 'seopress_titles_home_site_desc',
				'author_title'       => 'seopress_titles_archives_author_title',
				'author_description' => 'seopress_titles_archives_author_desc',
				'date_title'         => 'seopress_titles_archives_date_title',
				'search_title'       => 'seopress_titles_archives_search_title',
				'notfound_title'     => 'seopress_titles_archives_404_title',
			)
		) + self::copy(
			$social,
			array(
				'org_name'        => 'seopress_social_knowledge_name',
				'org_legal_name'  => 'seopress_social_knowledge_legal_name',
				'org_logo'        => 'seopress_social_knowledge_img',
				'org_email'       => 'seopress_social_knowledge_email',
				'org_phone'       => 'seopress_social_knowledge_phone',
				'org_street'      => 'seopress_social_knowledge_street',
				'org_locality'    => 'seopress_social_knowledge_locality',
				'org_region'      => 'seopress_social_knowledge_region',
				'org_postal_code' => 'seopress_social_knowledge_postal_code',
				'org_country'     => 'seopress_social_knowledge_country',
				'org_tax_id'      => 'seopress_social_knowledge_tax_id',
				'facebook_app_id' => 'seopress_social_facebook_app_id',
				'default_image'   => 'seopress_social_facebook_img',
			)
		) + self::copy(
			$advanced,
			array(
				'verify_google'    => 'seopress_advanced_advanced_google',
				'verify_bing'      => 'seopress_advanced_advanced_bing',
				'verify_yandex'    => 'seopress_advanced_advanced_yandex',
				'verify_baidu'     => 'seopress_advanced_advanced_baidu',
				'verify_pinterest' => 'seopress_advanced_advanced_pinterest',
				'verify_facebook'  => 'seopress_advanced_advanced_facebook',
			)
		);

		// SEOPress Pro local business, news, robots.txt and GSC settings. llms.txt stays
		// behind: its switch is on for every SEOPress site, and its file is a template.
		$pro_copy = self::copy(
			$pro,
			array(
				'org_street'      => 'seopress_local_business_street_address',
				'org_locality'    => 'seopress_local_business_address_locality',
				'org_region'      => 'seopress_local_business_address_region',
				'org_postal_code' => 'seopress_local_business_postal_code',
				'org_country'     => 'seopress_local_business_address_country',
				'org_latitude'    => 'seopress_local_business_lat',
				'org_longitude'   => 'seopress_local_business_lon',
				'org_phone'       => 'seopress_local_business_phone',
				'org_price_range' => 'seopress_local_business_price_range',
				'news_name'       => 'seopress_news_name',
				'gsc_property'    => 'seopress_gsc_site_url',
			)
		);
		foreach ( $pro_copy as $id => $value ) {
			if ( '' !== $value && '' === ( $found[ $id ] ?? '' ) ) {
				$found[ $id ] = $value;
			}
		}
		if ( ! empty( $pro['seopress_news_enable'] ) ) {
			$found['news_enabled'] = true;
		}
		if ( ! empty( $pro['seopress_robots_enable'] ) && '' !== self::text( $pro['seopress_robots_file'] ?? '' ) ) {
			$found['robots_extra'] = self::text( $pro['seopress_robots_file'] );
		}
		if ( ! empty( $pro['seopress_404_disable_automatic_redirects'] ) ) {
			$found['redirect_on_move'] = false;
		}

		if ( array_key_exists( 'seopress_xml_sitemap_general_enable', $sitemap ) && empty( $sitemap['seopress_xml_sitemap_general_enable'] ) ) {
			$found['sitemap_enabled'] = false;
		}
		if ( ! empty( $sitemap['seopress_xml_sitemap_author_enable'] ) ) {
			$found['sitemap_authors'] = true;
		}
		if ( array_key_exists( 'seopress_xml_sitemap_img_enable', $sitemap ) && empty( $sitemap['seopress_xml_sitemap_img_enable'] ) ) {
			$found['sitemap_media'] = false;
		}
		if ( '0' === (string) ( $toggle['toggle-social'] ?? '' ) ) {
			$found['social_enabled'] = false;
		}
		if ( '0' === (string) ( $toggle['toggle-rich-snippets'] ?? '' ) ) {
			$found['schema_enabled'] = false;
		}
		if ( '0' === (string) ( $toggle['toggle-xml-sitemap'] ?? '' ) ) {
			$found['sitemap_enabled'] = false;
		}
		// SEOPress submits nothing while the feature itself is off.
		if ( '1' === (string) ( $toggle['toggle-instant-indexing'] ?? '' ) && ! empty( self::group( $indexing, 'engines' )['bing'] ) ) {
			$found['indexnow_enabled'] = true;
		}

		$families = array(
			'pt'      => 'seopress_titles_single_titles',
			'tax'     => 'seopress_titles_tax_titles',
			'archive' => 'seopress_titles_archive_titles',
		);
		foreach ( $families as $family => $key ) {
			foreach ( self::group( $titles, $key ) as $name => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$found[ "{$family}_{$name}_title" ]       = self::text( $row['title'] ?? '' );
				$found[ "{$family}_{$name}_description" ] = self::text( $row['description'] ?? '' );
				if ( ! empty( $row['noindex'] ) ) {
					$found[ "{$family}_{$name}_index" ] = false;
				}
			}
		}
		foreach ( self::group( $social, 'seopress_social_facebook_img_cpt' ) as $name => $row ) {
			if ( is_array( $row ) ) {
				// SEOPress stores CPT archive share images here; fall back to pt_ for post.
				$prefix                        = 'post' === $name ? 'pt' : 'archive';
				$found[ "{$prefix}_{$name}_image" ] = self::text( $row['url'] ?? '' );
			}
		}

		if ( ! empty( $titles['seopress_titles_archives_author_noindex'] ) || ! empty( $titles['seopress_titles_archives_author_disable'] ) ) {
			$found['author_index'] = false;
		}
		if ( ! empty( $titles['seopress_titles_archives_date_noindex'] ) || ! empty( $titles['seopress_titles_archives_date_disable'] ) ) {
			$found['date_index'] = false;
		}
		$switches = array(
			'strip_category_base'    => 'seopress_advanced_advanced_category_url',
			'strip_product_cat_base' => 'seopress_advanced_advanced_product_cat_url',
			'strip_replytocom'       => 'seopress_advanced_advanced_replytocom',
		);
		foreach ( $switches as $id => $key ) {
			if ( ! empty( $advanced[ $key ] ) ) {
				$found[ $id ] = true;
			}
		}

		$local_type            = self::text( $pro['seopress_local_business_type'] ?? '' );
		$knowledge_type        = self::text( $social['seopress_social_knowledge_type'] ?? '' );
		$found['org_type']     = self::org_type( '' !== $local_type && 'none' !== strtolower( $local_type ) ? $local_type : $knowledge_type );
		$found['twitter_site'] = self::handle( $social['seopress_social_accounts_twitter'] ?? '' );
		$card                  = self::text( $social['seopress_social_twitter_card_img_size'] ?? '' );
		$found['twitter_card'] = '' === $card ? '' : ( in_array( $card, array( 'large', 'summary_large_image' ), true ) ? 'summary_large_image' : 'summary' );
		$twitter_url           = '' !== $found['twitter_site'] ? 'https://x.com/' . ltrim( $found['twitter_site'], '@' ) : '';
		$found['org_same_as']  = self::profiles(
			array(
				$social['seopress_social_accounts_facebook'] ?? '',
				$twitter_url,
				$social['seopress_social_accounts_pinterest'] ?? '',
				$social['seopress_social_accounts_instagram'] ?? '',
				$social['seopress_social_accounts_youtube'] ?? '',
				$social['seopress_social_accounts_linkedin'] ?? '',
				$social['seopress_social_accounts_extra'] ?? '',
			)
		);

		return $found;
	}

	/**
	 * @param array<string,mixed> $options Options by name.
	 * @return array<string,string|bool> Templates still in Yoast variables.
	 */
	private static function yoast( array $options ): array {
		$titles = self::group( $options, 'wpseo_titles' );
		$social = self::group( $options, 'wpseo_social' );
		$main   = self::group( $options, 'wpseo' );

		$found = self::copy(
			$titles,
			array(
				'home_title'         => 'title-home-wpseo',
				'home_description'   => 'metadesc-home-wpseo',
				'author_title'       => 'title-author-wpseo',
				'author_description' => 'metadesc-author-wpseo',
				'date_title'         => 'title-archive-wpseo',
				'search_title'       => 'title-search-wpseo',
				'notfound_title'     => 'title-404-wpseo',
				'org_legal_name'     => 'org-legal-name',
				'org_email'          => 'org-email',
				'org_phone'          => 'org-phone',
				'org_tax_id'         => 'org-tax-id',
			)
		) + self::copy(
			$social,
			array(
				'default_image'    => 'og_default_image',
				'facebook_app_id'  => 'fbadminapp',
				'verify_pinterest' => 'pinterestverify',
			)
		);
		// Newer versions keep every verification code in the main option.
		$found = array_filter(
			self::copy(
				$main,
				array(
					'verify_google'    => 'googleverify',
					'verify_bing'      => 'msverify',
					'verify_yandex'    => 'yandexverify',
					'verify_baidu'     => 'baiduverify',
					'verify_pinterest' => 'pinterestverify',
				)
			),
			'strlen'
		) + $found;

		$families = array(
			''           => 'pt',
			'ptarchive-' => 'archive',
			'tax-'       => 'tax',
		);
		$fields   = array(
			'title'            => 'title',
			'metadesc'         => 'description',
			'social-image-url' => 'image',
			'noindex'          => 'index',
		);
		foreach ( $titles as $key => $value ) {
			// Keys ending in "-wpseo" are the special pages mapped above.
			if ( ! preg_match( '/^(title|metadesc|social-image-url|noindex)-(ptarchive-|tax-)?(.+)$/', (string) $key, $part ) || str_ends_with( $part[3], '-wpseo' ) ) {
				continue;
			}
			$id = $families[ $part[2] ] . "_{$part[3]}_{$fields[ $part[1] ]}";
			if ( 'noindex' !== $part[1] ) {
				$found[ $id ] = self::text( $value );
			} elseif ( ! empty( $value ) ) {
				$found[ $id ] = false;
			}
		}

		if ( ! empty( $titles['noindex-author-wpseo'] ) ) {
			$found['author_index'] = false;
		}
		if ( ! empty( $titles['noindex-archive-wpseo'] ) ) {
			$found['date_index'] = false;
		}
		if ( ! empty( $titles['stripcategorybase'] ) ) {
			$found['strip_category_base'] = true;
		}

		$found['separator'] = self::YOAST_SEPARATORS[ self::text( $titles['separator'] ?? '' ) ] ?? '';
		if ( 'person' === ( $titles['company_or_person'] ?? '' ) ) {
			$found['org_type'] = 'Person';
			$found['org_name'] = self::text( $titles['person_name'] ?? '' );
			$found['org_logo'] = self::text( $titles['person_logo'] ?? '' );
		} else {
			$found['org_type'] = 'company' === ( $titles['company_or_person'] ?? '' ) ? 'Organization' : '';
			$found['org_name'] = self::text( $titles['company_name'] ?? '' );
			$found['org_logo'] = self::text( $titles['company_logo'] ?? '' );
		}

		$found['twitter_site'] = self::handle( $social['twitter_site'] ?? '' );
		$card                  = self::text( $social['twitter_card_type'] ?? '' );
		$found['twitter_card'] = '' === $card ? '' : ( 'summary_large_image' === $card ? $card : 'summary' );
		$found['org_same_as']  = self::profiles(
			array(
				$social['facebook_site'] ?? '',
				$social['instagram_url'] ?? '',
				$social['linkedin_url'] ?? '',
				$social['youtube_url'] ?? '',
				$social['pinterest_url'] ?? '',
				$social['wikipedia_url'] ?? '',
				$social['mastodon_url'] ?? '',
				$social['myspace_url'] ?? '',
				...array_values( self::group( $social, 'other_social_urls' ) ),
			)
		);

		return $found;
	}

	/**
	 * @param array<string,mixed> $options Options by name.
	 * @return array<string,string|bool> Templates still in Rank Math variables.
	 */
	private static function rankmath( array $options ): array {
		$titles  = self::group( $options, 'rank-math-options-titles' );
		$general = self::group( $options, 'rank-math-options-general' );

		$found = self::copy(
			$titles,
			array(
				'separator'          => 'title_separator',
				'home_title'         => 'homepage_title',
				'home_description'   => 'homepage_description',
				'author_title'       => 'author_archive_title',
				'author_description' => 'author_archive_description',
				'date_title'         => 'date_archive_title',
				'search_title'       => 'search_title',
				'notfound_title'     => '404_title',
				'org_name'           => 'knowledgegraph_name',
				'org_logo'           => 'knowledgegraph_logo',
				'org_email'          => 'email',
				'org_phone'          => 'phone',
				'org_price_range'    => 'price_range',
				'facebook_app_id'    => 'facebook_app_id',
				'default_image'      => 'open_graph_image',
			)
		) + self::copy(
			self::group( $titles, 'local_address' ),
			array(
				'org_street'      => 'streetAddress',
				'org_locality'    => 'addressLocality',
				'org_region'      => 'addressRegion',
				'org_postal_code' => 'postalCode',
				'org_country'     => 'addressCountry',
			)
		) + self::copy(
			$general,
			array(
				'verify_google'    => 'google_verify',
				'verify_bing'      => 'bing_verify',
				'verify_yandex'    => 'yandex_verify',
				'verify_baidu'     => 'baidu_verify',
				'verify_pinterest' => 'pinterest_verify',
			)
		);

		$fields = array(
			'title'          => 'title',
			'description'    => 'description',
			'facebook_image' => 'image',
		);
		foreach ( $titles as $key => $value ) {
			if ( preg_match( '/^(pt|tax)_(.+?)(_archive)?_(title|description|facebook_image)$/', (string) $key, $part ) ) {
				$family = '' === $part[3] ? $part[1] : 'archive';

				$found[ "{$family}_{$part[2]}_{$fields[ $part[4] ]}" ] = self::text( $value );
			} elseif ( 'on' === $value && preg_match( '/^(pt|tax)_(.+?)(_archive)?_custom_robots$/', (string) $key, $part ) ) {
				$archive = $part[3] ?? '';
				if ( self::hidden( $titles, "{$part[1]}_{$part[2]}{$archive}_robots" ) ) {
					$family                                = '' === $archive ? $part[1] : 'archive';
					$found[ "{$family}_{$part[2]}_index" ] = false;
				}
			}
		}

		if ( 'on' === ( $titles['author_custom_robots'] ?? '' ) && self::hidden( $titles, 'author_robots' ) ) {
			$found['author_index'] = false;
		}
		if ( self::hidden( $titles, 'date_archive_robots' ) ) {
			$found['date_index'] = false;
		}
		if ( 'on' === ( $general['strip_category_base'] ?? '' ) ) {
			$found['strip_category_base'] = true;
		}

		if ( 'person' === ( $titles['knowledgegraph_type'] ?? '' ) ) {
			$found['org_type'] = 'Person';
		} elseif ( 'company' === ( $titles['knowledgegraph_type'] ?? '' ) ) {
			$found['org_type'] = self::org_type( self::text( $titles['local_business_type'] ?? '' ) ?: 'Organization' );
		}
		if ( empty( $found['org_phone'] ) && is_array( $titles['phone_numbers'][0] ?? null ) ) {
			$found['org_phone'] = self::text( $titles['phone_numbers'][0]['number'] ?? '' );
		}
		$extra = array(
			'legalName' => 'org_legal_name',
			'taxID'     => 'org_tax_id',
		);
		foreach ( self::group( $titles, 'additional_info' ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = $extra[ $row['type'] ?? '' ] ?? null;
			if ( null !== $id ) {
				$found[ $id ] = self::text( $row['value'] ?? '' );
			}
		}

		$found['twitter_site'] = self::handle( $titles['twitter_author_names'] ?? '' );
		$card                  = self::text( $titles['twitter_card_type'] ?? '' );
		$found['twitter_card'] = '' === $card ? '' : ( 'summary_large_image' === $card ? $card : 'summary' );
		$found['org_same_as']  = self::profiles(
			array(
				$titles['social_url_facebook'] ?? '',
				$titles['social_additional_profiles'] ?? '',
			)
		);

		return $found;
	}

	/**
	 * @param array<mixed> $from Array that may hold an array under the key.
	 * @return array<mixed>
	 */
	private static function group( array $from, string $key ): array {
		return is_array( $from[ $key ] ?? null ) ? $from[ $key ] : array();
	}

	/**
	 * @param array<mixed>         $from  One stored option.
	 * @param array<string,string> $table Our setting ID to the source's key.
	 * @return array<string,string>
	 */
	private static function copy( array $from, array $table ): array {
		return array_map( static fn( string $key ): string => self::text( $from[ $key ] ?? '' ), $table );
	}

	/**
	 * A stored value as plain text; some are saved with HTML entities.
	 */
	private static function text( mixed $value ): string {
		return is_scalar( $value ) ? trim( html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
	}

	/**
	 * @param array<mixed> $titles Rank Math titles option.
	 */
	private static function hidden( array $titles, string $key ): bool {
		return in_array( 'noindex', self::group( $titles, $key ), true );
	}

	/**
	 * @param string $type A schema.org type, or empty or "none" when not set.
	 */
	private static function org_type( string $type ): string {
		return match ( true ) {
			'' === $type || 'none' === strtolower( $type ) => '',
			in_array( $type, self::ORG_TYPES, true )       => $type,
			in_array( $type, self::NOT_LOCAL, true )       => 'Organization',
			str_ends_with( $type, 'Restaurant' ) || in_array( $type, self::EATERIES, true ) => 'Restaurant',
			str_ends_with( $type, 'Store' ) || str_ends_with( $type, 'Shop' ) => 'Store',
			default                                        => 'LocalBusiness',
		};
	}

	/**
	 * An X account as "@name", from a handle or a profile address.
	 */
	private static function handle( mixed $value ): string {
		$raw = self::text( $value );
		if ( '' === $raw ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $raw ) ) {
			$path = trim( (string) parse_url( $raw, PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
			$raw  = explode( '/', $path )[0] ?? '';
		}
		$name = ltrim( trim( $raw ), '@' );

		return preg_match( '/^[A-Za-z0-9_]{1,15}$/', $name ) ? "@{$name}" : '';
	}

	/**
	 * The web addresses among the values, one per line. A value may hold several.
	 *
	 * @param array<mixed> $values Stored profile fields.
	 */
	private static function profiles( array $values ): string {
		$addresses = preg_split( '/\s+/', implode( "\n", array_map( self::text( ... ), $values ) ), -1, PREG_SPLIT_NO_EMPTY );

		return implode( "\n", array_unique( preg_grep( '#^https?://#i', $addresses ) ) );
	}
}
