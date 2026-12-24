<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Import;

use NowOpenSeo\Domain\Text;

defined( 'ABSPATH' ) || exit;

/**
 * The storage keys of other SEO plugins and what they mean in our overrides.
 */
final class FieldMap {

	/**
	 * Override field to stored key. Yoast names term fields differently, so it
	 * lists the post key and the term key.
	 */
	private const TEXT = array(
		'seopress' => array(
			'title'               => '_seopress_titles_title',
			'description'         => '_seopress_titles_desc',
			'canonical'           => '_seopress_robots_canonical',
			'og_title'            => '_seopress_social_fb_title',
			'og_description'      => '_seopress_social_fb_desc',
			'og_image'            => '_seopress_social_fb_img',
			'twitter_title'       => '_seopress_social_twitter_title',
			'twitter_description' => '_seopress_social_twitter_desc',
			'twitter_image'       => '_seopress_social_twitter_img',
			'breadcrumb_title'    => '_seopress_robots_breadcrumbs',
			'focus_keywords'      => '_seopress_analysis_target_kw',
			'primary_term'        => '_seopress_robots_primary_cat',
		),
		'yoast'    => array(
			'title'               => array( '_yoast_wpseo_title', 'wpseo_title' ),
			'description'         => array( '_yoast_wpseo_metadesc', 'wpseo_desc' ),
			'canonical'           => array( '_yoast_wpseo_canonical', 'wpseo_canonical' ),
			'og_title'            => array( '_yoast_wpseo_opengraph-title', 'wpseo_opengraph-title' ),
			'og_description'      => array( '_yoast_wpseo_opengraph-description', 'wpseo_opengraph-description' ),
			'og_image'            => array( '_yoast_wpseo_opengraph-image', 'wpseo_opengraph-image' ),
			'twitter_title'       => array( '_yoast_wpseo_twitter-title', 'wpseo_twitter-title' ),
			'twitter_description' => array( '_yoast_wpseo_twitter-description', 'wpseo_twitter-description' ),
			'twitter_image'       => array( '_yoast_wpseo_twitter-image', 'wpseo_twitter-image' ),
			'breadcrumb_title'    => array( '_yoast_wpseo_bctitle', 'wpseo_bctitle' ),
			'focus_keywords'      => array( '_yoast_wpseo_focuskw', 'wpseo_focuskw' ),
			'primary_term'        => '_yoast_wpseo_primary_category',
		),
		'rankmath' => array(
			'title'               => 'rank_math_title',
			'description'         => 'rank_math_description',
			'canonical'           => 'rank_math_canonical_url',
			'og_title'            => 'rank_math_facebook_title',
			'og_description'      => 'rank_math_facebook_description',
			'og_image'            => 'rank_math_facebook_image',
			'twitter_title'       => 'rank_math_twitter_title',
			'twitter_description' => 'rank_math_twitter_description',
			'twitter_image'       => 'rank_math_twitter_image',
			'breadcrumb_title'    => 'rank_math_breadcrumb_title',
			'focus_keywords'      => 'rank_math_focus_keyword',
			'primary_term'        => 'rank_math_primary_category',
		),
	);

	private const ROBOTS = array(
		'seopress' => array(
			'_seopress_robots_index',
			'_seopress_robots_follow',
			'_seopress_robots_snippet',
			'_seopress_robots_imageindex',
		),
		'yoast'    => array(
			'_yoast_wpseo_meta-robots-noindex',
			'_yoast_wpseo_meta-robots-nofollow',
			'_yoast_wpseo_meta-robots-adv',
			'wpseo_noindex',
		),
		'rankmath' => array( 'rank_math_robots' ),
	);

	private const DIRECTIVES = array(
		'noindex'      => 'robots_index',
		'nofollow'     => 'robots_follow',
		'noarchive'    => 'robots_archive',
		'nosnippet'    => 'robots_snippet',
		'noimageindex' => 'robots_imageindex',
	);

	/**
	 * Fields that may hold variables. URLs and keywords are copied as stored.
	 */
	private const TEMPLATED = array( 'title', 'description', 'og_title', 'og_description', 'twitter_title', 'twitter_description' );

	/**
	 * Every meta key a source may have stored.
	 *
	 * @param string $source seopress, yoast or rankmath.
	 * @return string[]
	 */
	public static function keys( string $source ): array {
		$keys = self::ROBOTS[ $source ];
		foreach ( self::TEXT[ $source ] as $names ) {
			array_push( $keys, ...(array) $names );
		}

		return $keys;
	}

	/**
	 * @param string              $source seopress, yoast or rankmath.
	 * @param array<string,mixed> $meta   Unserialized values keyed by meta key.
	 * @return array<string,string|false> Overrides patch.
	 */
	public static function overrides( string $source, array $meta ): array {
		$patch = array();
		foreach ( self::TEXT[ $source ] as $field => $names ) {
			foreach ( (array) $names as $name ) {
				$value = Text::clean( $meta[ $name ] ?? null );
				if ( null !== $value && in_array( $field, self::TEMPLATED, true ) ) {
					$value = VariableMap::convert( $source, $value );
				}
				// "none" and 0 mean that no primary term was chosen.
				if ( null === $value || '' === $value || ( 'primary_term' === $field && (int) $value < 1 ) ) {
					continue;
				}
				$patch[ $field ] = $value;
				break;
			}
		}
		foreach ( self::directives( $source, $meta ) as $directive ) {
			if ( isset( self::DIRECTIVES[ $directive ] ) ) {
				$patch[ self::DIRECTIVES[ $directive ] ] = false;
			}
		}

		return $patch;
	}

	/**
	 * The restrictions that are switched on, named like robots directives.
	 *
	 * @param array<string,mixed> $meta Values keyed by meta key.
	 * @return array<int,mixed>
	 */
	private static function directives( string $source, array $meta ): array {
		if ( 'rankmath' === $source ) {
			return array_values( (array) ( $meta['rank_math_robots'] ?? array() ) );
		}

		$found = array();
		if ( 'seopress' === $source ) {
			foreach ( array( 'index', 'follow', 'snippet', 'imageindex' ) as $name ) {
				if ( 'yes' === ( $meta[ '_seopress_robots_' . $name ] ?? null ) ) {
					$found[] = 'no' . $name;
				}
			}

			return $found;
		}

		$found = array_map( 'trim', explode( ',', (string) Text::clean( $meta['_yoast_wpseo_meta-robots-adv'] ?? null ) ) );
		if ( '1' === Text::clean( $meta['_yoast_wpseo_meta-robots-noindex'] ?? null ) || 'noindex' === ( $meta['wpseo_noindex'] ?? null ) ) {
			$found[] = 'noindex';
		}
		if ( '1' === Text::clean( $meta['_yoast_wpseo_meta-robots-nofollow'] ?? null ) ) {
			$found[] = 'nofollow';
		}

		return $found;
	}
}
