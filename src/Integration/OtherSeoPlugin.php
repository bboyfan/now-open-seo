<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration;

defined( 'ABSPATH' ) || exit;

/**
 * Detects an active SEO plugin that prints the same tags.
 */
final class OtherSeoPlugin {

	private const CONSTANTS = array(
		'SEOPRESS_VERSION'          => 'SEOPress',
		'WPSEO_VERSION'             => 'Yoast SEO',
		'RANK_MATH_VERSION'         => 'Rank Math',
		'AIOSEO_VERSION'            => 'All in One SEO',
		'THE_SEO_FRAMEWORK_VERSION' => 'The SEO Framework',
		'SLIM_SEO_VER'              => 'Slim SEO',
		'SURERANK_VERSION'          => 'SureRank',
	);

	/**
	 * @return ?string Plugin name, or null when this plugin owns SEO output.
	 */
	public static function active(): ?string {
		foreach ( self::CONSTANTS as $constant => $name ) {
			if ( defined( $constant ) ) {
				return $name;
			}
		}

		return null;
	}
}
