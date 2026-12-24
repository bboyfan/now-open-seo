<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Commerce;

defined( 'ABSPATH' ) || exit;

/**
 * Google Merchant Center items. Nothing is invented: a variant that lacks a
 * required fact is left out and `issues()` says why.
 */
final class GoogleMerchantFeed {

	private const LIMITS = array(
		'id'          => 50,
		'title'       => 150,
		'description' => 5000,
		'brand'       => 70,
		'mpn'         => 70,
		'attribute'   => 100,
	);

	/**
	 * @return string[] Reason codes; empty when the variant is eligible.
	 */
	public static function issues( Product $product, Variant $variant ): array {
		$issues = FeedChannel::issues( $product, $variant, self::LIMITS['id'] );
		// Google requires the date a backordered item ships, which is unknown.
		if ( 'backorder' === $variant->availability ) {
			$issues[] = 'backorder_date_missing';
		}
		if ( $variant->gtin_invalid ) {
			$issues[] = 'identifier_invalid';
		} elseif ( '' === $variant->gtin && '' === $variant->mpn && ! $product->no_identifier ) {
			$issues[] = 'identifier_unconfirmed';
		}

		return $issues;
	}

	public static function items( Product $product ): string {
		$xml = '';
		foreach ( $product->variants as $variant ) {
			if ( self::issues( $product, $variant ) ) {
				continue;
			}
			$xml .= "<item>\n"
				. FeedChannel::offer( $product, $variant, self::LIMITS, $variant->availability )
				. FeedChannel::identifiers( $product, $variant, self::LIMITS )
				. ( '' === $variant->gtin && '' === $variant->mpn ? FeedChannel::element( 'identifier_exists', 'no' ) : '' )
				. FeedChannel::grouping( $product, self::LIMITS )
				. FeedChannel::element( 'condition', $product->condition )
				. FeedChannel::attributes( $variant, self::LIMITS['attribute'] )
				. FeedChannel::element( 'canonical_link', $product->url )
				. "</item>\n";
		}

		return $xml;
	}
}
