<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * What the site itself says about a page before any manual override.
 */
final class PageFacts {

	public function __construct(
		public readonly string $title,
		public readonly string $url,
		public readonly string $description = '',
		public readonly ?string $image = null,
		public readonly bool $indexable = true,
		public readonly bool $followable = true,
	) {}
}
