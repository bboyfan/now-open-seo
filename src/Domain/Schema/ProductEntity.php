<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Schema;

use NowOpenSeo\Domain\Commerce\Product;
use NowOpenSeo\Domain\Commerce\Variant;

defined( 'ABSPATH' ) || exit;

/**
 * Product and ProductGroup nodes. The brand is only what the merchant saved on
 * the product; the shop is never presented as the manufacturer.
 */
final class ProductEntity {

	/**
	 * @param ?array{'@id':string} $return_policy Reference to the shop's MerchantReturnPolicy node.
	 * @return array<string,mixed>
	 */
	public static function build( Product $product, ?array $return_policy = null ): array {
		$shared = array(
			'@id'         => self::id( $product ),
			'name'        => $product->title,
			'description' => $product->description,
			'image'       => $product->images,
			'brand'       => '' === $product->brand ? null : array(
				'@type' => 'Brand',
				'name'  => $product->brand,
			),
			'url'         => $product->url,
		) + self::reviews( $product );

		if ( ! $product->has_variants || array() === $product->variants ) {
			$variant = $product->variants[0] ?? null;

			return array( '@type' => 'Product' ) + $shared + ( $variant ? self::identifiers( $variant ) + array( 'offers' => self::offer( $product, $variant, $return_policy ) ) : array() );
		}

		$varies_by = array();
		foreach ( $product->variants as $variant ) {
			foreach ( array_keys( $variant->attributes ) as $kind ) {
				$varies_by[ $kind ] = 'https://schema.org/' . $kind;
			}
		}

		return array(
			'@type'          => 'ProductGroup',
			'productGroupID' => $product->id,
			'variesBy'       => array_values( $varies_by ),
			'hasVariant'     => array_map(
				static fn( Variant $variant ): array => array(
					'@type'               => 'Product',
					'@id'                 => Entities::id( $product->url, 'variant-' . rawurlencode( $variant->id ) ),
					'name'                => $variant->title,
					'url'                 => $variant->url,
					'inProductGroupWithID' => $product->id,
					'image'               => $variant->images,
					'offers'              => self::offer( $product, $variant, $return_policy ),
				) + self::identifiers( $variant ) + $variant->attributes + array( 'additionalProperty' => self::options( $variant ) ),
				$product->variants
			),
		) + $shared;
	}

	public static function id( Product $product ): string {
		return Entities::id( $product->url, 'product' );
	}

	/**
	 * @return array<string,string>
	 */
	private static function identifiers( Variant $variant ): array {
		return array(
			'sku'  => $variant->sku,
			'gtin' => $variant->gtin,
			'mpn'  => $variant->mpn,
		);
	}

	/**
	 * Options search engines have no property for; `variesBy` must not list them.
	 *
	 * @return array<int,array<string,string>>
	 */
	private static function options( Variant $variant ): array {
		$properties = array();
		foreach ( $variant->options as $name => $value ) {
			if ( '' !== (string) $name && '' !== $value ) {
				$properties[] = array(
					'@type' => 'PropertyValue',
					'name'  => (string) $name,
					'value' => $value,
				);
			}
		}

		return $properties;
	}

	/**
	 * @param ?array{'@id':string} $return_policy Optional MerchantReturnPolicy reference.
	 * @return array<string,mixed>|null
	 */
	private static function offer( Product $product, Variant $variant, ?array $return_policy = null ): ?array {
		// Merchant listings need a price above zero.
		if ( null === $variant->price || (float) $variant->price <= 0 ) {
			return null;
		}
		$discounted = (float) $variant->price < (float) $variant->regular_price;

		return array(
			'@type'                   => 'Offer',
			'url'                     => $variant->url,
			'price'                   => $variant->price,
			'priceCurrency'           => $product->currency,
			'priceSpecification'      => $discounted ? array(
				'@type'         => 'UnitPriceSpecification',
				'priceType'     => 'https://schema.org/StrikethroughPrice',
				'price'         => $variant->regular_price,
				'priceCurrency' => $product->currency,
			) : null,
			'validFrom'               => $discounted ? $variant->sale_starts : null,
			'priceValidUntil'         => $discounted ? $variant->sale_ends : null,
			'availability'            => 'https://schema.org/' . match ( $variant->availability ) {
				'in_stock'  => 'InStock',
				'backorder' => 'BackOrder',
				default     => 'OutOfStock',
			},
			'itemCondition'           => match ( $product->condition ) {
				'new'         => 'https://schema.org/NewCondition',
				'refurbished' => 'https://schema.org/RefurbishedCondition',
				'used'        => 'https://schema.org/UsedCondition',
				default       => null,
			},
			'hasMerchantReturnPolicy' => $return_policy,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function reviews( Product $product ): array {
		if ( $product->review_count < 1 || $product->rating <= 0 ) {
			return array();
		}
		$rating = static fn( float|int $value ): array => array(
			'ratingValue' => $value,
			'bestRating'  => 5,
			'worstRating' => 1,
		);
		$named  = array_values( array_filter( $product->reviews, static fn( array $review ): bool => '' !== trim( (string) ( $review['author'] ?? '' ) ) ) );

		return array(
			'aggregateRating' => array(
				'@type'       => 'AggregateRating',
				'reviewCount' => $product->review_count,
			) + $rating( $product->rating ),
			'review'          => array_map(
				static fn( array $review ): array => array(
					'@type'         => 'Review',
					'author'        => array(
						'@type' => 'Person',
						'name'  => $review['author'],
					),
					'datePublished' => $review['date'],
					'reviewBody'    => $review['content'],
					'reviewRating'  => array( '@type' => 'Rating' ) + $rating( $review['rating'] ),
				),
				$named
			),
		);
	}
}
