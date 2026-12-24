<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Commerce;

defined( 'ABSPATH' ) || exit;

/**
 * Public product facts shared by structured data and merchant feeds. A simple
 * product has exactly one variant, which is the product itself.
 */
final class Product {

	/**
	 * @param string[]                                                                $images   Absolute public URLs, main image first.
	 * @param Variant[]                                                               $variants Sellable variants.
	 * @param array<int,array{author:string,date:string,content:string,rating:int}>   $reviews  Approved reviews shown on the page.
	 * @param string                                                                  $condition new, refurbished, used or '' when the merchant has not said.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $title,
		public readonly string $url,
		public readonly string $currency,
		public readonly array $variants,
		public readonly bool $has_variants = false,
		public readonly string $description = '',
		public readonly array $images = array(),
		public readonly string $brand = '',
		public readonly string $condition = '',
		public readonly string $google_category = '',
		public readonly bool $no_identifier = false,
		public readonly float $rating = 0.0,
		public readonly int $review_count = 0,
		public readonly array $reviews = array(),
	) {}
}
