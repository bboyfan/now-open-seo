<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Commerce;

use NowOpenSeo\Domain\Xml;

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
		// Custom goods with identifier_exists=no are eligible without a brand on Google Merchant Center.
		$issues = FeedChannel::issues( $product, $variant, self::LIMITS['id'], ! $product->no_identifier );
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

	/**
	 * Codes for what Google will soon reject but still accepts.
	 *
	 * @return string[]
	 */
	public static function warnings( Product $product, Variant $variant ): array {
		return $variant->small_image ? array( 'image_small' ) : array();
	}

	/**
	 * @param array<int,array{country:string,service:string,price:string,free_from:?float}> $shipping Shipping rates of the shop.
	 */
	public static function items( Product $product, array $shipping = array() ): string {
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
				. ( $variant->ships ? self::shipping( $product, $variant, $shipping ) : '' )
				. FeedChannel::element( 'canonical_link', $product->url )
				. "</item>\n";
		}

		return $xml;
	}

	/**
	 * @param array<int,array{country:string,service:string,price:string,free_from:?float}> $rates Shipping rates of the shop.
	 */
	private static function shipping( Product $product, Variant $variant, array $rates ): string {
		$xml = '';
		foreach ( $rates as $rate ) {
			$free = null !== $rate['free_from'] && (float) $variant->price >= $rate['free_from'];
			$xml .= "<g:shipping>\n"
				. Xml::element( 'g:country', $rate['country'] )
				. Xml::element( 'g:service', $rate['service'] )
				. Xml::element( 'g:price', ( $free ? '0' : $rate['price'] ) . ' ' . $product->currency )
				. "</g:shipping>\n";
		}

		return $xml;
	}
}
