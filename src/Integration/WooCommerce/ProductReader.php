<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\WooCommerce;

use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Commerce\Gtin;
use NowOpenSeo\Domain\Commerce\Product;
use NowOpenSeo\Domain\Commerce\Variant;
use NowOpenSeo\Domain\Text;
use NowOpenSeo\Domain\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a WooCommerce product into the facts structured data and feeds publish.
 */
final class ProductReader {

	public static function read( \WC_Product $product, bool $with_reviews = false, bool $base_tax = false ): Product {
		$id     = $product->get_id();
		$title  = Text::plain( $product->get_name() );
		$url    = (string) $product->get_permalink();
		$images = self::images( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) );
		$rated  = wc_review_ratings_enabled() && $product->get_review_count() > 0;
		// Marked-up reviews must be all the reviews the page shows, which is unknown once comments are paged.
		$paged = get_option( 'page_comments' ) && $product->get_review_count() > (int) get_option( 'comments_per_page' );

		$variable = $product instanceof \WC_Product_Variable;
		if ( $variable ) {
			$variants = array();
			$children = $product->get_visible_children();
			_prime_post_caches( $children, false );
			_prime_post_caches( array_filter( array_map( static fn( int $child_id ): int => (int) get_post_meta( $child_id, '_thumbnail_id', true ), $children ) ), false );
			foreach ( $children as $child_id ) {
				$variation = wc_get_product( $child_id );
				if ( $variation ) {
					$variants[] = self::variation( $variation, $product, $title, $base_tax );
				}
			}
		} else {
			$variants = array( self::variant( $product, $title, $url, array(), $images, array(), (int) $product->get_image_id(), $base_tax ) );
		}

		return new Product(
			id: (string) $id,
			title: $title,
			url: $url,
			currency: get_woocommerce_currency(),
			variants: $variants,
			has_variants: $variable,
			description: Text::plain( strip_shortcodes( $product->get_short_description() ) ) ?: Text::plain( strip_shortcodes( $product->get_description() ) ),
			images: $images,
			brand: self::brand( $product ),
			condition: (string) $product->get_meta( ProductFields::CONDITION ) ?: Settings::text( 'feed_condition' ),
			google_category: (string) $product->get_meta( ProductFields::GOOGLE_CATEGORY ),
			no_identifier: 'yes' === $product->get_meta( ProductFields::NO_IDENTIFIER ),
			rating: $rated ? (float) $product->get_average_rating() : 0.0,
			review_count: $rated ? (int) $product->get_review_count() : 0,
			reviews: $rated && $with_reviews && ! $paged ? self::page_reviews( $id ) : array(),
		);
	}

	/**
	 * Brand name explicitly assigned to the product, never invented from the shop name.
	 */
	public static function brand( \WC_Product $product ): string {
		$brand  = '';
		$brands = taxonomy_exists( 'product_brand' ) ? get_the_terms( $product->get_id(), 'product_brand' ) : false;
		if ( is_array( $brands ) && array() !== $brands ) {
			$first = reset( $brands );
			$brand = $first instanceof \WP_Term ? Text::plain( $first->name ) : '';
		}

		/**
		 * Filters the brand name of a WooCommerce product (for third-party brand taxonomies).
		 *
		 * @param string      $brand   Resolved brand name.
		 * @param \WC_Product $product Product being read.
		 */
		return Text::plain( (string) apply_filters( 'now_open_seo_product_brand', $brand, $product ) );
	}

	/**
	 * The price a shopper sees, or null when the product cannot be bought at a price.
	 * A grouped product starts at its cheapest published child.
	 */
	public static function price( \WC_Product $product, bool $base_tax = false ): ?string {
		$sellable = $product->is_purchasable() || $product instanceof \WC_Product_External;
		if ( $product instanceof \WC_Product_Grouped ) {
			$prices = array();
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				// WooCommerce also shows editors their drafts; published data must not depend on the visitor.
				if ( $child && 'publish' === $child->get_status() && '' !== $child->get_price() && (float) $child->get_price() > 0 ) {
					$prices[] = (float) self::amount( $child, $child->get_price(), $base_tax );
				}
			}

			return $prices ? wc_format_decimal( min( $prices ), wc_get_price_decimals() ) : null;
		}

		return '' === $product->get_price() || ! $sellable ? null : self::amount( $product, $product->get_price(), $base_tax );
	}

	/**
	 * Approved reviews that carry a star rating, newest first.
	 *
	 * @param int[] $product_ids Products to read; must not be empty.
	 * @return \WP_Comment[]
	 */
	public static function rated_reviews( array $product_ids ): array {
		return get_comments(
			array(
				'post__in'   => $product_ids,
				'status'     => 'approve',
				'type'       => 'review',
				'orderby'    => 'comment_date_gmt',
				'order'      => 'DESC',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => 'rating',
						'value'   => array( 1, 5 ),
						'compare' => 'BETWEEN',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
	}

	/**
	 * @return array<int,array{author:string,date:string,content:string,rating:int}>
	 */
	private static function page_reviews( int $product_id ): array {
		return array_map(
			static fn( \WP_Comment $comment ): array => array(
				'author'  => Text::plain( $comment->comment_author ),
				'date'    => (string) mysql2date( 'c', $comment->comment_date, false ),
				'content' => Text::plain( $comment->comment_content ),
				'rating'  => (int) get_comment_meta( (int) $comment->comment_ID, 'rating', true ),
			),
			self::rated_reviews( array( $product_id ) )
		);
	}

	private static function variation( \WC_Product $variation, \WC_Product $parent_product, string $title, bool $base_tax = false ): Variant {
		$values     = array();
		$attributes = array();
		$options    = array();
		foreach ( $variation->get_attributes() as $name => $slug ) {
			// An empty value means "any", which describes no particular variant.
			if ( '' === (string) $slug ) {
				continue;
			}
			$value    = Text::plain( $variation->get_attribute( $name ) );
			$values[] = $value;
			$label    = Text::plain( wc_attribute_label( $name, $parent_product ) );
			$kind     = Variant::attribute_kind( $label );
			if ( null !== $kind ) {
				$attributes += array( $kind => $value );
			} else {
				$options[ $label ] = $value;
			}
		}

		return self::variant(
			$variation,
			$values ? $title . ' - ' . implode( ', ', $values ) : $title,
			(string) $variation->get_permalink(),
			$attributes,
			// The "edit" context does not fall back to the parent's image.
			self::images( array( $variation->get_image_id( 'edit' ) ) ),
			$options,
			(int) ( $variation->get_image_id( 'edit' ) ?: $parent_product->get_image_id() ),
			$base_tax
		);
	}

	/**
	 * @param array<string,string> $attributes Known attributes.
	 * @param string[]             $images     Image URLs.
	 * @param array<string,string> $options    Other options keyed by label.
	 * @param int                  $image_id   Main image shown for the item, or 0.
	 */
	private static function variant( \WC_Product $item, string $title, string $url, array $attributes, array $images, array $options, int $image_id, bool $base_tax = false ): Variant {
		$price   = self::price( $item, $base_tax );
		$regular = '';
		if ( null !== $price ) {
			$regular = '' === $item->get_regular_price() ? $price : self::amount( $item, $item->get_regular_price(), $base_tax );
		}
		$raw_gtin = method_exists( $item, 'get_global_unique_id' ) ? (string) $item->get_global_unique_id() : (string) $item->get_meta( '_global_unique_id' );
		$gtin     = str_replace( array( ' ', '-' ), '', $raw_gtin );
		$valid    = Gtin::is_valid( $gtin );
		$on_sale  = null !== $price && $item->is_on_sale();
		// WC_DateTime prints ISO 8601 with its offset; no date casts to ''.
		$sale_starts = $on_sale ? (string) $item->get_date_on_sale_from() : '';
		$sale_ends   = $on_sale ? (string) $item->get_date_on_sale_to() : '';
		$size        = $image_id ? wp_get_attachment_metadata( $image_id ) : false;

		return new Variant(
			id: (string) $item->get_id(),
			title: $title,
			url: $url,
			price: $price,
			regular_price: $regular,
			availability: match ( $item->get_stock_status() ) {
				'outofstock'  => 'out_of_stock',
				'onbackorder' => 'backorder',
				default       => 'in_stock',
			},
			sku: (string) $item->get_sku(),
			gtin: $valid ? $gtin : '',
			gtin_invalid: ! $valid && '' !== $gtin,
			mpn: (string) $item->get_meta( ProductFields::MPN ),
			sale_ends: $sale_ends ?: null,
			attributes: $attributes,
			images: $images,
			sale_starts: $sale_starts ?: null,
			options: $options,
			ships: $item->needs_shipping(),
			small_image: ! empty( $size['width'] ) && ! empty( $size['height'] ) && min( $size['width'], $size['height'] ) < 500,
		);
	}

	private static function amount( \WC_Product $product, string $price, bool $base_tax = false ): string {
		if ( ! $base_tax || ! wc_tax_enabled() ) {
			return wc_format_decimal( wc_get_price_to_display( $product, array( 'price' => $price ) ), wc_get_price_decimals() );
		}
		// Cached feeds must not leak a single visitor's geolocation tax session.
		$display = 'incl' === get_option( 'woocommerce_tax_display_shop' );
		$raw     = (float) $price;
		if ( $display && ! wc_prices_include_tax() && $product->is_taxable() ) {
			$rates = \WC_Tax::get_base_tax_rates( $product->get_tax_class( 'unfiltered' ) );
			$raw  += array_sum( \WC_Tax::calc_exclusive_tax( $raw, $rates ) );
		} elseif ( ! $display && wc_prices_include_tax() && $product->is_taxable() ) {
			$rates = \WC_Tax::get_base_tax_rates( $product->get_tax_class( 'unfiltered' ) );
			$raw  -= array_sum( \WC_Tax::calc_inclusive_tax( $raw, $rates ) );
		}

		return wc_format_decimal( $raw, wc_get_price_decimals() );
	}

	/**
	 * @param array<int,int|string> $ids Attachment IDs in display order.
	 * @return string[]
	 */
	private static function images( array $ids ): array {
		$ids    = array_filter( array_map( 'intval', $ids ) );
		$origin = home_url( '/' );
		$urls   = array();
		_prime_post_caches( $ids, false );
		foreach ( $ids as $id ) {
			$url = Url::public_image( wp_get_attachment_image_url( $id, 'full' ), $origin );
			if ( null !== $url ) {
				$urls[] = $url;
			}
		}

		return array_values( array_unique( $urls ) );
	}
}
