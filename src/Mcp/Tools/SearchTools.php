<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Mcp\Tools;

use NowOpenSeo\Integration\SearchConsole\SearchConsole;
use NowOpenSeo\Mcp\AbilitiesRegistrar;

defined( 'ABSPATH' ) || exit;

/**
 * What Google Search Console knows about this site.
 */
final class SearchTools {

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function definitions(): array {
		return array(
			array(
				'name'        => 'get-search-performance',
				'label'       => __( 'Get search performance', 'now-open-seo' ),
				'description' => __( 'Returns clicks, impressions, top search terms and top pages from Google Search Console.', 'now-open-seo' ),
				'properties'  => array(
					'days' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 480,
						'default' => 28,
					),
				),
				'required'    => array(),
				'annotations' => AbilitiesRegistrar::READ,
				'permission'  => array( AbilitiesRegistrar::class, 'can_manage' ),
				'execute'     => static fn( array $input ): array|\WP_Error => SearchConsole::performance( $input['days'] ?? 28 ),
			),
			array(
				'name'        => 'inspect-url',
				'label'       => __( 'Inspect a URL in Google', 'now-open-seo' ),
				'description' => __( 'Returns the index status of an address of this site from Google Search Console.', 'now-open-seo' ),
				'properties'  => array(
					'url' => array(
						'type'      => 'string',
						'maxLength' => 2000,
					),
				),
				'required'    => array( 'url' ),
				'annotations' => AbilitiesRegistrar::READ,
				'permission'  => array( AbilitiesRegistrar::class, 'can_manage' ),
				'execute'     => static fn( array $input ): array|\WP_Error => SearchConsole::inspect( $input['url'] ),
			),
		);
	}
}
