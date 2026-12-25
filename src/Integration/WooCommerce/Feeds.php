<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\WooCommerce;

use NowOpenSeo\Data\Language;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Commerce\FeedChannel;
use NowOpenSeo\Domain\Commerce\GoogleMerchantFeed;
use NowOpenSeo\Domain\Commerce\MetaCatalogFeed;
use NowOpenSeo\Domain\Commerce\Product;
use NowOpenSeo\Domain\Commerce\ReviewsFeed;
use NowOpenSeo\Domain\Text;
use NowOpenSeo\Feature\VirtualFiles;

defined( 'ABSPATH' ) || exit;

/**
 * Google Merchant, Meta Catalog and Google Product Reviews feeds of the public
 * catalog.
 */
final class Feeds {

	public const GOOGLE_PATH  = '/feeds/google-merchant.xml';
	public const META_PATH    = '/feeds/meta-catalog.xml';
	public const REVIEWS_PATH = '/feeds/google-product-reviews.xml';

	private const PAGE_SIZE = 100;

	private const CACHE_SECONDS = 15 * MINUTE_IN_SECONDS;

	public static function register(): void {
		VirtualFiles::add( self::GOOGLE_PATH, 'application/xml', static fn(): string => self::cached( 'google', self::google( ... ) ) );
		VirtualFiles::add( self::META_PATH, 'application/xml', static fn(): string => self::cached( 'meta', self::meta( ... ) ) );
		VirtualFiles::add( self::REVIEWS_PATH, 'application/xml', static fn(): string => self::cached( 'reviews', self::reviews( ... ) ) );
	}

	public static function cache_key( string $feed ): string {
		return 'now_open_seo_feed_' . md5( implode( '|', array( $feed, home_url( '/' ), get_locale(), Language::current() ) ) );
	}

	/**
	 * Anyone can request a feed and building one reads the whole catalog, so
	 * repeated requests get the same copy for a few minutes.
	 *
	 * @param callable():string $render Builds the feed.
	 */
	private static function cached( string $feed, callable $render ): string {
		if ( ! Settings::enabled( 'feed_' . $feed ) ) {
			return '';
		}
		$key = self::cache_key( $feed );
		$xml = get_transient( $key );
		if ( ! is_string( $xml ) ) {
			$xml = $render();
			set_transient( $key, $xml, self::CACHE_SECONDS );
		}

		return $xml;
	}

	private static function google(): string {
		$rates = ShippingServices::rates();

		return self::channel(
			__( 'Google Merchant Center product feed', 'now-open-seo' ),
			static fn( Product $product ): string => GoogleMerchantFeed::items( $product, $rates )
		);
	}

	private static function meta(): string {
		return self::channel( __( 'Meta catalog product feed', 'now-open-seo' ), array( MetaCatalogFeed::class, 'items' ) );
	}

	private static function reviews(): string {
		$language = get_bloginfo( 'language' );
		$reviews  = array();
		foreach ( self::pages( false ) as $products ) {
			// The count is zero where reviews are switched off.
			$reviewed = array_filter( $products, static fn( Product $product ): bool => $product->review_count > 0 );
			if ( ! $reviewed ) {
				continue;
			}
			foreach ( ProductReader::rated_reviews( array_keys( $reviewed ) ) as $comment ) {
				$id      = (int) $comment->comment_ID;
				$author  = Text::plain( $comment->comment_author );
				$content = Text::plain( $comment->comment_content );
				if ( '' === $author || '' === $content ) {
					continue;
				}
				$reviews[] = array(
					'id'       => (string) $id,
					'author'   => $author,
					'date'     => (string) mysql2date( 'c', $comment->comment_date, false ),
					'content'  => $content,
					'rating'   => (int) get_comment_meta( $id, 'rating', true ),
					'verified' => wc_review_is_from_verified_owner( $id ),
					'language' => $language,
					'product'  => $reviewed[ (int) $comment->comment_post_ID ],
				);
			}
		}

		return ReviewsFeed::render( SeoReader::defaults()->site_name, $reviews );
	}

	/**
	 * How many variants each product feed carries, why the others are left out
	 * and what Google will soon require of the included ones.
	 *
	 * @return array{google:array{eligible:int,reasons:array<string,int>,warnings:array<string,int>},meta:array{eligible:int,reasons:array<string,int>,warnings:array<string,int>}}
	 */
	public static function diagnostics(): array {
		$feeds  = array(
			'google' => GoogleMerchantFeed::class,
			'meta'   => MetaCatalogFeed::class,
		);
		$report = array_fill_keys(
			array_keys( $feeds ),
			array(
				'eligible' => 0,
				'reasons'  => array(),
				'warnings' => array(),
			)
		);
		foreach ( self::pages() as $products ) {
			foreach ( $products as $product ) {
				foreach ( $product->variants as $variant ) {
					foreach ( $feeds as $channel => $feed ) {
						$issues                          = $feed::issues( $product, $variant );
						$report[ $channel ]['eligible'] += $issues ? 0 : 1;
						foreach ( $issues as $reason ) {
							$report[ $channel ]['reasons'][ $reason ] = ( $report[ $channel ]['reasons'][ $reason ] ?? 0 ) + 1;
						}
						if ( ! $issues && 'google' === $channel ) {
							foreach ( GoogleMerchantFeed::warnings( $product, $variant ) as $warning ) {
								$report[ $channel ]['warnings'][ $warning ] = ( $report[ $channel ]['warnings'][ $warning ] ?? 0 ) + 1;
							}
						}
					}
				}
			}
		}

		return $report;
	}

	/**
	 * @param callable(Product):string $items Renders one product.
	 */
	private static function channel( string $description, callable $items ): string {
		$xml = FeedChannel::open( SeoReader::defaults()->site_name, home_url( '/' ), $description );
		foreach ( self::pages() as $products ) {
			foreach ( $products as $product ) {
				$xml .= $items( $product );
			}
		}

		return $xml . FeedChannel::close();
	}

	/**
	 * Published, catalog-visible products without a password, one page at a time
	 * so memory does not grow with the catalog.
	 *
	 * @param bool $sold_here Only what the shop itself sells: an external product is sold elsewhere and
	 *                        a grouped one only lists products that are in the catalog on their own.
	 * @return \Generator<int,array<int,Product>> Products keyed by ID.
	 */
	private static function pages( bool $sold_here = true ): \Generator {
		$page = 1;
		do {
			$ids = wc_get_products(
				array(
					'status'     => 'publish',
					'visibility' => 'catalog',
					'orderby'    => 'ID',
					'order'      => 'ASC',
					'limit'      => self::PAGE_SIZE,
					'page'       => $page++,
					'return'     => 'ids',
				)
			);
			_prime_post_caches( $ids );
			$products = array();
			foreach ( $ids as $id ) {
				$product = '' === get_post_field( 'post_password', $id ) ? wc_get_product( $id ) : null;
				if ( $product && ! ( $sold_here && ( $product instanceof \WC_Product_External || $product instanceof \WC_Product_Grouped ) ) ) {
					$products[ $id ] = ProductReader::read( $product, false, true );
				}
			}
			yield $products;
			if ( ! is_admin() ) {
				wp_cache_flush_runtime();
			}
		} while ( self::PAGE_SIZE === count( $ids ) );
	}
}
