<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\WooCommerce;

use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Schema\Entities;
use NowOpenSeo\Domain\Schema\ProductEntity;
use NowOpenSeo\Domain\Text;
use NowOpenSeo\Integration\OtherSeoPlugin;

defined( 'ABSPATH' ) || exit;

/**
 * Adds shop knowledge to the pages WooCommerce serves.
 */
final class WooCommerce {

	public static function register(): void {
		add_filter( 'now_open_seo_context', array( self::class, 'shop_context' ) );
		add_filter( 'now_open_seo_schema_main_entity', array( self::class, 'product_entity' ), 10, 2 );
		add_filter( 'now_open_seo_schema_graph', array( self::class, 'shop_policies' ), 10, 2 );
		add_action( 'template_redirect', array( self::class, 'silence_woocommerce_schema' ) );
		add_filter( 'now_open_seo_head_tags', array( self::class, 'head_tags' ), 10, 2 );
		add_filter( 'now_open_seo_breadcrumbs', array( self::class, 'breadcrumbs' ) );
		add_filter( 'now_open_seo_sitemap_image_ids', array( self::class, 'sitemap_image_ids' ), 10, 2 );
		Feeds::register();
		ProductFields::register();
	}

	/**
	 * WordPress reports the shop as a product archive; its title and SEO fields
	 * belong to the shop page. A product search stays a search.
	 */
	public static function shop_context( PageContext $context ): PageContext {
		$shop = 'search' !== $context->kind && is_shop() ? get_post( wc_get_page_id( 'shop' ) ) : null;

		return $shop ? $context->with_post( $shop, true ) : $context;
	}

	/**
	 * @param ?array<string,mixed> $entity Node chosen so far.
	 * @return ?array<string,mixed>
	 */
	public static function product_entity( ?array $entity, PageContext $context ): ?array {
		$product = self::viewed_product( $context );

		return $product ? ProductEntity::build( ProductReader::read( $product, true ) ) : $entity;
	}

	/**
	 * Return and shipping terms apply to the whole shop, so the front page states
	 * them once.
	 *
	 * @param array<int|string,array<string,mixed>|null> $nodes Graph nodes.
	 * @return array<int|string,array<string,mixed>|null>
	 */
	public static function shop_policies( array $nodes, PageContext $context ): array {
		if ( ! $context->front || ! isset( $nodes['publisher'] ) ) {
			return $nodes;
		}
		$home   = home_url( '/' );
		$policy = Entities::return_policy( $home, Settings::text( 'return_policy_url' ) );
		if ( $policy ) {
			$nodes['publisher']['hasMerchantReturnPolicy'] = array( '@id' => $policy['@id'] );
			$nodes[]                                       = $policy;
		}
		foreach ( ShippingServices::nodes( $home ) as $service ) {
			$nodes['publisher']['hasShippingService'][] = array( '@id' => $service['@id'] );
			$nodes[]                                    = $service;
		}

		return $nodes;
	}

	/**
	 * Two Product descriptions would contradict each other. Only the page footer
	 * is affected; order e-mails print WooCommerce's data themselves.
	 */
	public static function silence_woocommerce_schema(): void {
		if ( Settings::enabled( 'schema_enabled' ) && null === OtherSeoPlugin::active() ) {
			remove_action( 'wp_footer', array( WC()->structured_data, 'output_structured_data' ), 10 );
		}
	}

	/**
	 * @param array<int,array{0:string,1:string,2:?string}> $tags Head meta tags.
	 * @return array<int,array{0:string,1:string,2:?string}>
	 */
	public static function head_tags( array $tags, PageContext $context ): array {
		$product = self::viewed_product( $context );
		// No og:type means social tags are switched off.
		$type = $product ? array_search( 'og:type', array_column( $tags, 1 ), true ) : false;
		if ( false === $type ) {
			return $tags;
		}
		$tags[ $type ][2] = 'product';
		$price            = ProductReader::price( $product );
		if ( null !== $price ) {
			$tags[] = array( 'property', 'product:price:amount', $price );
			$tags[] = array( 'property', 'product:price:currency', get_woocommerce_currency() );
		}

		return $tags;
	}

	/**
	 * Call the product archive by the shop page's name.
	 *
	 * @param array<int,array{name:string,url:?string}> $trail Breadcrumb items.
	 * @return array<int,array{name:string,url:?string}>
	 */
	public static function breadcrumbs( array $trail ): array {
		$shop = wc_get_page_id( 'shop' );
		$name = $shop > 0 ? Text::plain( get_the_title( $shop ) ) : '';
		if ( '' === $name ) {
			return $trail;
		}
		$archive = get_post_type_archive_link( 'product' );
		$label   = Text::plain( (string) get_post_type_object( 'product' )->labels->name );
		foreach ( $trail as $index => $item ) {
			if ( $item['url'] === $archive && $item['name'] === $label ) {
				$trail[ $index ]['name'] = $name;
			}
		}

		return $trail;
	}

	/**
	 * Add the product gallery. Read from meta: a sitemap lists up to 2,000
	 * products, too many to load as objects.
	 *
	 * @param int[] $ids Attachment IDs that belong to the post.
	 * @return int[]
	 */
	public static function sitemap_image_ids( array $ids, \WP_Post $post ): array {
		return 'product' === $post->post_type
			? array_merge( $ids, wp_parse_id_list( get_post_meta( $post->ID, '_product_image_gallery', true ) ) )
			: $ids;
	}

	/**
	 * The product whose own page is being viewed. A password-protected one
	 * publishes nothing.
	 */
	private static function viewed_product( PageContext $context ): ?\WC_Product {
		if ( ! is_product() || ! $context->post || '' !== $context->post->post_password ) {
			return null;
		}

		return wc_get_product( $context->post->ID ) ?: null;
	}
}
