<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Site-wide fallbacks used when neither the page nor an override has a value.
 */
final class SiteDefaults {

	public function __construct(
		public readonly string $site_name,
		public readonly string $origin,
		public readonly string $description = '',
		public readonly ?string $image = null,
		public readonly bool $indexable = true,
		public readonly bool $followable = true,
	) {}
}
