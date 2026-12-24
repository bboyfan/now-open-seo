<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Commerce;

defined( 'ABSPATH' ) || exit;

final class Variant {

	/**
	 * @param ?string              $price         Current price as a plain decimal string, or null when not sellable.
	 * @param string               $regular_price Price before discount as a plain decimal string.
	 * @param string               $availability  in_stock, backorder or out_of_stock.
	 * @param string               $gtin          Valid GTIN or ''.
	 * @param ?string              $sale_ends     ISO 8601 date the current price ends.
	 * @param array<string,string> $attributes    Known attributes keyed by color, size, material or pattern.
	 * @param string[]             $images        Images that belong to this variant.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $title,
		public readonly string $url,
		public readonly ?string $price,
		public readonly string $regular_price,
		public readonly string $availability,
		public readonly string $sku = '',
		public readonly string $gtin = '',
		public readonly bool $gtin_invalid = false,
		public readonly string $mpn = '',
		public readonly ?string $sale_ends = null,
		public readonly array $attributes = array(),
		public readonly array $images = array(),
	) {}

	/**
	 * Map a merchant's option label to the attribute search engines know.
	 */
	public static function attribute_kind( string $label ): ?string {
		return match ( strtolower( trim( $label ) ) ) {
			'color', 'colour', '顏色', '颜色' => 'color',
			'size', '尺寸', '尺碼', '尺码'    => 'size',
			'material', '材質', '材质'        => 'material',
			'pattern', '圖案', '图案'         => 'pattern',
			default                           => null,
		};
	}
}
