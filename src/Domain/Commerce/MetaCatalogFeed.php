<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Commerce;

defined( 'ABSPATH' ) || exit;

/**
 * Meta Catalog items. Unlike Google, Meta requires a condition, accepts
 * backorders without a date and does not require a GTIN or MPN.
 */
final class MetaCatalogFeed {

	private const LIMITS = array(
		'id'          => 100,
		'title'       => 200,
		'description' => 9999,
		'brand'       => 100,
		'mpn'         => 100,
		'attribute'   => 200,
	);

	/**
	 * @return string[] Reason codes; empty when the variant is eligible.
	 */
	public static function issues( Product $product, Variant $variant ): array {
		$issues = FeedChannel::issues( $product, $variant, self::LIMITS['id'] );
		if ( '' === $product->condition ) {
			$issues[] = 'condition_missing';
		}

		return $issues;
	}

	public static function items( Product $product ): string {
		$xml = '';
		foreach ( $product->variants as $variant ) {
			if ( self::issues( $product, $variant ) ) {
				continue;
			}
			$availability = match ( $variant->availability ) {
				'in_stock'  => 'in stock',
				'backorder' => 'available for order',
				default     => 'out of stock',
			};
			$xml         .= "<item>\n"
				. FeedChannel::offer( $product, $variant, self::LIMITS, $availability )
				. FeedChannel::element( 'condition', $product->condition )
				. FeedChannel::identifiers( $product, $variant, self::LIMITS )
				. FeedChannel::grouping( $product, self::LIMITS )
				. FeedChannel::attributes( $variant, self::LIMITS['attribute'] )
				. "</item>\n";
		}

		return $xml;
	}
}
