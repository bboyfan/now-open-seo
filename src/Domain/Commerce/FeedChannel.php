<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Commerce;

use NowOpenSeo\Domain\Text;
use NowOpenSeo\Domain\Xml;

defined( 'ABSPATH' ) || exit;

/**
 * The parts Google Merchant Center and Meta Catalog agree on: the RSS channel
 * and most of each item. Field limits are passed in because they differ.
 */
final class FeedChannel {

	private const MAX_ADDITIONAL_IMAGES = 10;

	private const MAX_IMAGE_LINK = 2000;

	public static function open( string $title, string $link, string $description ): string {
		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">' . "\n<channel>\n"
			. Xml::element( 'title', $title )
			. Xml::element( 'link', $link )
			. Xml::element( 'description', $description );
	}

	public static function close(): string {
		return "</channel>\n</rss>\n";
	}

	/**
	 * One `g:` element cut to the channel's limit, or '' when the value is empty.
	 */
	public static function element( string $name, ?string $value, int $max = 0 ): string {
		$value = trim( (string) $value );
		if ( $max > 0 && preg_match( '/^.{' . $max . '}/us', $value, $found ) ) {
			$value = rtrim( $found[0] );
		}

		return Xml::element( 'g:' . $name, $value );
	}

	private const ALLOWED_ATTRIBUTES = array( 'color', 'size', 'material', 'pattern' );

	/**
	 * Reason codes that exclude a variant from every channel.
	 *
	 * @param bool $require_brand Whether an empty brand excludes the item.
	 * @return string[]
	 */
	public static function issues( Product $product, Variant $variant, int $id_limit, bool $require_brand = true ): array {
		$issues = array();
		if ( null === $variant->price || (float) $variant->price <= 0 ) {
			$issues[] = 'price_missing';
		}
		if ( array() === $variant->images && array() === $product->images ) {
			$issues[] = 'image_missing';
		}
		if ( $require_brand && '' === $product->brand ) {
			$issues[] = 'brand_missing';
		}
		// The ID also identifies the offer to pixels and reviews, so it is never cut.
		if ( Text::length( $variant->id ) > $id_limit ) {
			$issues[] = 'id_too_long';
		}

		return $issues;
	}

	/**
	 * ID, texts, links, availability and price.
	 *
	 * @param array{id:int,title:int,description:int,brand:int,mpn:int,attribute:int} $limits Channel limits.
	 */
	public static function offer( Product $product, Variant $variant, array $limits, string $availability ): string {
		$images = array_values( array_unique( array_merge( $variant->images, $product->images ) ) );
		$xml    = self::element( 'id', $variant->id )
			. self::element( 'title', $variant->title, $limits['title'] )
			. self::element( 'description', '' === $product->description ? $variant->title : $product->description, $limits['description'] )
			. self::element( 'link', $variant->url )
			. self::element( 'image_link', $images[0] ?? '' );
		foreach ( array_slice( $images, 1, self::MAX_ADDITIONAL_IMAGES ) as $image ) {
			// Never slice a URL mid-string; drop it if it exceeds the channel limit.
			if ( Text::length( $image ) <= self::MAX_IMAGE_LINK ) {
				$xml .= self::element( 'additional_image_link', $image );
			}
		}
		$discounted = (float) $variant->price < (float) $variant->regular_price;

		return $xml
			. self::element( 'availability', $availability )
			. self::element( 'price', ( $discounted ? $variant->regular_price : $variant->price ) . ' ' . $product->currency )
			. ( $discounted ? self::element( 'sale_price', $variant->price . ' ' . $product->currency ) : '' )
			. ( $discounted && $variant->sale_starts && $variant->sale_ends ? self::element( 'sale_price_effective_date', $variant->sale_starts . '/' . $variant->sale_ends ) : '' );
	}

	/**
	 * @param array{id:int,title:int,description:int,brand:int,mpn:int,attribute:int} $limits Channel limits.
	 */
	public static function identifiers( Product $product, Variant $variant, array $limits ): string {
		return self::element( 'brand', $product->brand, $limits['brand'] )
			. self::element( 'gtin', $variant->gtin )
			. self::element( 'mpn', $variant->mpn, $limits['mpn'] );
	}

	/**
	 * @param array{id:int,title:int,description:int,brand:int,mpn:int,attribute:int} $limits Channel limits.
	 */
	public static function grouping( Product $product, array $limits ): string {
		return ( $product->has_variants ? self::element( 'item_group_id', $product->id, $limits['id'] ) : '' )
			. self::element( 'google_product_category', $product->google_category );
	}

	/**
	 * Color, size, material and pattern.
	 */
	public static function attributes( Variant $variant, int $max ): string {
		$xml = '';
		foreach ( $variant->attributes as $kind => $value ) {
			if ( in_array( $kind, self::ALLOWED_ATTRIBUTES, true ) ) {
				$xml .= self::element( $kind, $value, $max );
			}
		}

		return $xml;
	}
}
