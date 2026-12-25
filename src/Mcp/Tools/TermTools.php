<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Mcp\Tools;

use NowOpenSeo\Feature\ContentAudit;
use NowOpenSeo\Mcp\AbilitiesRegistrar;

defined( 'ABSPATH' ) || exit;

/**
 * Categories, tags and other terms with their problems.
 */
final class TermTools {

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function definitions(): array {
		return array(
			array(
				'name'        => 'list-terms',
				'label'       => __( 'List terms', 'now-open-seo' ),
				'description' => __( 'Categories, tags and other terms that have content, with their final title, description, issues and warnings.', 'now-open-seo' ),
				'properties'  => array(
					'taxonomy' => array(
						'type'      => 'string',
						'maxLength' => 200,
					),
					'search'   => array(
						'type'        => 'string',
						'maxLength'   => 200,
						'description' => __( 'Words to look for, for example part of the title.', 'now-open-seo' ),
					),
				) + AbilitiesRegistrar::PAGING,
				'required'    => array(),
				'annotations' => AbilitiesRegistrar::READ,
				'permission'  => array( AbilitiesRegistrar::class, 'can_manage' ),
				'execute'     => static fn( array $input ): array => ContentAudit::terms( $input['page'] ?? 1, $input['per_page'] ?? 20, $input['taxonomy'] ?? '', $input['search'] ?? '' ),
			),
		);
	}
}
