<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * The final SEO values of a page. Head tags, structured data, previews and
 * reports all read this object, so they can never disagree.
 */
final class ResolvedSeo {

	/**
	 * @param array{title:string,description:string,image:?string} $og       Open Graph values.
	 * @param array{title:string,description:string,image:?string} $twitter  X card values.
	 * @param array<string,bool>                                   $robots   index, follow, snippet, imageindex.
	 * @param array<string,string>                                 $limits   Preview limits and end date, keyed by robots directive.
	 * @param array<string,string>                                 $sources  Where each value came from: override, page, site or none.
	 * @param string[]                                             $warnings Readiness warning codes.
	 */
	public function __construct(
		public readonly string $title,
		public readonly string $description,
		public readonly string $canonical,
		public readonly array $og,
		public readonly array $twitter,
		public readonly array $robots,
		public readonly array $limits,
		public readonly array $sources,
		public readonly array $warnings,
	) {}

	/**
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return get_object_vars( $this );
	}
}
