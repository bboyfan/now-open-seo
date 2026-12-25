<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Commerce;

use NowOpenSeo\Domain\Xml;

defined( 'ABSPATH' ) || exit;

/**
 * Google Product Reviews feed, schema 2.5. Element order follows the XSD.
 */
final class ReviewsFeed {

	private const SCHEMA = 'http://www.google.com/shopping/reviews/schema/product/2.5/product_reviews.xsd';

	/**
	 * @param array<int,array{id:string,author:string,date:string,content:string,rating:int,verified:bool,language:string,product:Product}> $reviews Reviews with an author and text.
	 */
	public static function render( string $publisher, array $reviews ): string {
		$items = '';
		foreach ( $reviews as $review ) {
			$items .= self::review( $review );
		}

		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<feed xmlns:vc="http://www.w3.org/2007/XMLSchema-versioning" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:noNamespaceSchemaLocation="' . self::SCHEMA . '">' . "\n"
			. "<version>2.5</version>\n<publisher>\n" . Xml::element( 'name', $publisher ) . "</publisher>\n"
			. ( '' === $items ? '' : "<reviews>\n" . $items . "</reviews>\n" )
			. "</feed>\n";
	}

	/**
	 * @param array{id:string,author:string,date:string,content:string,rating:int,verified:bool,language:string,product:Product} $review Review.
	 */
	private static function review( array $review ): string {
		$product = $review['product'];
		$rating  = (int) ( $review['rating'] ?? 0 );
		if ( '' === trim( $review['author'] ?? '' ) || '' === trim( $review['content'] ?? '' ) || '' === trim( $review['date'] ?? '' ) || $rating < 1 || $rating > 5 ) {
			return '';
		}
		$method = in_array( $review['collection_method'] ?? '', array( 'unsolicited', 'post_fulfillment' ), true )
			? $review['collection_method']
			: 'unsolicited';

		return "<review>\n"
			. Xml::element( 'review_id', $review['id'] )
			. "<reviewer>\n" . Xml::element( 'name', $review['author'] ) . "</reviewer>\n"
			. Xml::element( 'review_language', $review['language'] )
			. Xml::element( 'review_timestamp', $review['date'] )
			. Xml::element( 'content', $review['content'] )
			. '<review_url type="group">' . Xml::escape( $product->url ) . "</review_url>\n"
			. "<ratings>\n" . '<overall min="1" max="5">' . $rating . "</overall>\n</ratings>\n"
			. "<products>\n<product>\n" . self::product_ids( $product )
			. Xml::element( 'product_name', $product->title )
			. Xml::element( 'product_url', $product->url )
			. "</product>\n</products>\n"
			. Xml::element( 'is_verified_purchase', $review['verified'] ? 'true' : 'false' )
			. Xml::element( 'collection_method', $method )
			. "</review>\n";
	}

	private static function product_ids( Product $product ): string {
		$brand = '' === $product->brand ? array() : array( $product->brand );
		$ids   = self::group( 'gtin', array_column( $product->variants, 'gtin' ) )
			// An MPN only identifies a product together with its brand.
			. self::group( 'mpn', $brand ? array_column( $product->variants, 'mpn' ) : array() )
			. self::group( 'sku', array_column( $product->variants, 'sku' ) )
			. self::group( 'brand', $brand )
			// The item ID of the merchant feed.
			. self::group( 'offer_id', array_column( $product->variants, 'id' ) );

		return '' === $ids ? '' : "<product_ids>\n" . $ids . "</product_ids>\n";
	}

	/**
	 * @param string[] $values Identifiers, possibly empty or repeated.
	 */
	private static function group( string $name, array $values ): string {
		$xml = '';
		foreach ( array_unique( $values ) as $value ) {
			$xml .= Xml::element( $name, $value );
		}

		return '' === $xml ? '' : "<{$name}s>\n" . $xml . "</{$name}s>\n";
	}
}
