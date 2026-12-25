<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\WooCommerce;

use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\PrimaryTerm;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Meta\ResolvedSeo;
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
		add_action( 'before_woocommerce_init', array( self::class, 'declare_hpos_compatibility' ) );
		add_filter( 'now_open_seo_context', array( self::class, 'shop_context' ) );
		add_filter( 'now_open_seo_template_variables', array( self::class, 'template_variables' ), 10, 2 );
		add_filter( 'now_open_seo_breadcrumbs', array( self::class, 'breadcrumbs' ), 10, 2 );

		if ( null !== OtherSeoPlugin::active() ) {
			return;
		}
		add_filter( 'now_open_seo_resolved', array( self::class, 'endpoint_robots' ), 10, 2 );
		add_filter( 'now_open_seo_schema_main_entity', array( self::class, 'product_entity' ), 10, 2 );
		add_filter( 'now_open_seo_schema_graph', array( self::class, 'shop_policies' ), 10, 2 );
		add_action( 'template_redirect', array( self::class, 'silence_woocommerce_schema' ) );
		add_filter( 'now_open_seo_head_tags', array( self::class, 'head_tags' ), 10, 2 );
		add_filter( 'now_open_seo_sitemap_image_ids', array( self::class, 'sitemap_image_ids' ), 10, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( self::class, 'exclude_from_sitemap' ), 20, 2 );
		add_filter( 'now_open_seo_llms_query_args', array( self::class, 'exclude_from_sitemap' ), 20, 2 );
		add_filter( 'now_open_seo_html_sitemap_query_args', array( self::class, 'exclude_from_sitemap' ), 20, 2 );
		add_filter( 'wc_product_post_type_link_product_cat', array( self::class, 'permalink_product_cat' ), 10, 3 );
		Feeds::register();
		ProductFields::register();
	}

	public static function declare_hpos_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', NOW_OPEN_SEO_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', NOW_OPEN_SEO_FILE, true );
		}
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
	 * WooCommerce endpoints (order-received, my-account/orders, etc.) are private
	 * workflow screens and must never be indexed.
	 */
	public static function endpoint_robots( ResolvedSeo $resolved, PageContext $context ): ResolvedSeo {
		if ( ! did_action( 'wp' ) || $context !== PageContext::current() || ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url() ) {
			return $resolved;
		}
		if ( ! $resolved->robots['index'] ) {
			return $resolved;
		}
		$robots          = $resolved->robots;
		$robots['index'] = false;

		return new ResolvedSeo(
			$resolved->title,
			$resolved->description,
			$resolved->canonical,
			$resolved->og,
			$resolved->twitter,
			$robots,
			array(),
			$resolved->sources,
			array_values( array_unique( array_merge( $resolved->warnings, array( 'not_indexable' ) ) ) )
		);
	}

	/**
	 * Provide WooCommerce product template variables (`%%wc_price%%`, `%%wc_sku%%`, `%%wc_price_ex_tax%%`).
	 *
	 * @param array<string,string|callable> $values  Variables collected so far.
	 * @param PageContext                   $context Page being described.
	 * @return array<string,string|callable>
	 */
	public static function template_variables( array $values, PageContext $context ): array {
		if ( ! $context->post || 'product' !== $context->post->post_type || '' !== $context->post->post_password ) {
			return $values;
		}
		$post_id = $context->post->ID;
		$product = static function () use ( $post_id ): ?\WC_Product {
			static $cache = array();
			if ( ! array_key_exists( $post_id, $cache ) ) {
				$cache[ $post_id ] = wc_get_product( $post_id ) ?: null;
			}

			return $cache[ $post_id ];
		};

		return $values + array(
			'wc_price'        => static function () use ( $product ): string {
				$item = $product();

				return $item && '' !== $item->get_price() ? Text::plain( wc_price( wc_get_price_to_display( $item ) ) ) : '';
			},
			'wc_price_ex_tax' => static function () use ( $product ): string {
				$item = $product();

				return $item && '' !== $item->get_price() ? Text::plain( wc_price( wc_get_price_excluding_tax( $item ) ) ) : '';
			},
			'wc_sku'          => static function () use ( $product ): string {
				$item = $product();

				return $item ? (string) $item->get_sku() : '';
			},
		);
	}

	/**
	 * @param ?array<string,mixed> $entity Node chosen so far.
	 * @return ?array<string,mixed>
	 */
	public static function product_entity( ?array $entity, PageContext $context ): ?array {
		$product = self::viewed_product( $context );
		if ( ! $product ) {
			return $entity;
		}
		$policy_node = self::return_policy_node( home_url( '/' ) );
		$policy_ref  = $policy_node ? array( '@id' => $policy_node['@id'] ) : null;

		$facts = ProductReader::read( $product, true );
		$node  = ProductEntity::build( $facts, $policy_ref );
		if ( has_filter( 'now_open_seo_product_offer' ) ) {
			if ( isset( $node['offers'] ) ) {
				$node['offers'] = self::offer( $node['offers'], $product );
			}
			foreach ( $node['hasVariant'] ?? array() as $index => $variant ) {
				$variation = isset( $variant['offers'] ) ? wc_get_product( (int) $facts->variants[ $index ]->id ) : null;
				if ( $variation ) {
					$node['hasVariant'][ $index ]['offers'] = self::offer( $variant['offers'], $variation );
				}
			}
		}

		return $node;
	}

	/**
	 * @param array<string,mixed> $offer Offer node.
	 * @return array<string,mixed>
	 */
	private static function offer( array $offer, \WC_Product $product ): array {
		/**
		 * Filters each Offer built from WooCommerce data, once for a product or for
		 * each variation. This is the extension point for what WooCommerce does not
		 * hold, for example member prices (a price specification with validForMemberTier).
		 *
		 * @param array<string,mixed> $offer   Offer node.
		 * @param \WC_Product         $product Product or variation the offer sells.
		 */
		return (array) apply_filters( 'now_open_seo_product_offer', $offer, $product );
	}

	/**
	 * Return and shipping terms apply to the whole shop; emit them on the front
	 * page's Organization node, and include the MerchantReturnPolicy node on
	 * product pages when offers reference it.
	 *
	 * @param array<int|string,array<string,mixed>|null> $nodes Graph nodes.
	 * @return array<int|string,array<string,mixed>|null>
	 */
	public static function shop_policies( array $nodes, PageContext $context ): array {
		$home   = home_url( '/' );
		$policy = self::return_policy_node( $home );

		if ( $context->front && isset( $nodes['publisher'] ) ) {
			if ( $policy ) {
				$nodes['publisher']['hasMerchantReturnPolicy'] = array( '@id' => $policy['@id'] );
				$nodes[]                                       = $policy;
			}
			foreach ( ShippingServices::nodes( $home ) as $service ) {
				$nodes['publisher']['hasShippingService'][] = array( '@id' => $service['@id'] );
				$nodes[]                                    = $service;
			}
		} elseif ( $policy && ! empty( $nodes['entity'] ) && self::viewed_product( $context ) ) {
			$nodes[] = $policy;
		}

		return $nodes;
	}

	/**
	 * Exclude WooCommerce transactional pages (Cart, Checkout, My Account) and
	 * catalog-hidden products from XML sitemaps and llms.txt.
	 *
	 * @param array<string,mixed> $args      WP_Query arguments.
	 * @param string              $post_type Post type being queried.
	 * @return array<string,mixed>
	 */
	public static function exclude_from_sitemap( array $args, string $post_type = '' ): array {
		$type = '' !== $post_type ? $post_type : ( is_string( $args['post_type'] ?? null ) ? $args['post_type'] : '' );
		if ( 'page' === $type ) {
			$system_pages = self::system_page_ids();
			if ( $system_pages ) {
				$args['post__not_in'] = array_values( array_unique( array_merge( (array) ( $args['post__not_in'] ?? array() ), $system_pages ) ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- The few shop system pages.
			}
		} elseif ( 'product' === $type ) {
			// Exclude only 'hidden' products (having BOTH exclude-from-catalog and exclude-from-search),
			// keeping "Shop only" (catalog) and "Search only" products discoverable.
			$tax_query         = is_array( $args['tax_query'] ?? null ) ? $args['tax_query'] : array();
			$clause            = array(
				'relation' => 'OR',
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'name',
					'terms'    => array( 'exclude-from-catalog' ),
					'operator' => 'NOT IN',
				),
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'name',
					'terms'    => array( 'exclude-from-search' ),
					'operator' => 'NOT IN',
				),
			);
			$args['tax_query'] = array() === $tax_query ? array( $clause ) : array( 'relation' => 'AND', $tax_query, $clause ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		return $args;
	}

	/**
	 * Use the editor's primary product category in /%product_cat%/ permalinks.
	 *
	 * @param \WP_Term   $term  Term WooCommerce picked.
	 * @param \WP_Term[] $terms Terms assigned to the product.
	 */
	public static function permalink_product_cat( \WP_Term $term, array $terms, \WP_Post $post ): \WP_Term {
		$primary = PrimaryTerm::of( $post );

		return $primary && 'product_cat' === $primary->taxonomy && in_array( $primary->term_id, wp_list_pluck( $terms, 'term_id' ), true ) ? $primary : $term;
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
		// Remove any article:* tags so product pages never mix OG types.
		$tags = array_values(
			array_filter(
				$tags,
				static fn( array $tag ): bool => ! str_starts_with( $tag[1], 'article:' )
			)
		);
		$type = array_search( 'og:type', array_column( $tags, 1 ), true );
		if ( false !== $type ) {
			$tags[ $type ][2] = 'product';
		}
		$price = ProductReader::price( $product );
		if ( null !== $price ) {
			$tags[] = array( 'property', 'product:price:amount', $price );
			$tags[] = array( 'property', 'product:price:currency', get_woocommerce_currency() );
		}
		$availability = match ( $product->get_stock_status() ) {
			'outofstock'  => 'oos',
			'onbackorder' => 'pending',
			default       => 'instock',
		};
		$tags[]       = array( 'property', 'product:availability', $availability );
		$brand        = ProductReader::brand( $product );
		if ( '' !== $brand ) {
			$tags[] = array( 'property', 'product:brand', $brand );
		}

		return $tags;
	}

	/**
	 * Call the product archive by the shop page's name and append WC endpoint labels.
	 *
	 * @param array<int,array{name:string,url:?string}> $trail Breadcrumb items.
	 * @return array<int,array{name:string,url:?string}>
	 */
	public static function breadcrumbs( array $trail, ?PageContext $context = null ): array {
		$shop = wc_get_page_id( 'shop' );
		$name = $shop > 0 ? Text::plain( get_the_title( $shop ) ) : '';
		if ( '' !== $name ) {
			$archive = get_post_type_archive_link( 'product' );
			$object  = get_post_type_object( 'product' );
			$label   = $object ? Text::plain( (string) $object->labels->name ) : '';
			foreach ( $trail as $index => $item ) {
				if ( $item['url'] === $archive && $item['name'] === $label ) {
					$trail[ $index ]['name'] = $name;
				}
			}
		}
		if ( did_action( 'wp' ) && $context === PageContext::current() && function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() && function_exists( 'WC' ) && WC()->query ) {
			$endpoint = WC()->query->get_current_endpoint();
			$ep_title = $endpoint ? WC()->query->get_endpoint_title( $endpoint ) : '';
			if ( '' !== $ep_title ) {
				$trail[] = array(
					'name' => Text::plain( $ep_title ),
					'url'  => null,
				);
			}
		}

		return $trail;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function return_policy_node( string $home ): ?array {
		$org_country = strtoupper( Settings::text( 'org_country' ) );
		$org_code    = 1 === preg_match( '/^[A-Z]{2}$/', $org_country ) ? $org_country : '';
		$country     = Settings::text( 'return_policy_country' )
			?: $org_code
			?: ( function_exists( 'wc_get_base_location' ) ? (string) ( wc_get_base_location()['country'] ?? '' ) : '' );

		return Entities::return_policy(
			$home,
			array(
				'link'     => Settings::text( 'return_policy_url' ),
				'country'  => $country,
				'category' => Settings::text( 'return_policy_category' ),
				'days'     => Settings::text( 'return_policy_days' ),
				'method'   => Settings::text( 'return_policy_method' ),
				'fees'     => Settings::text( 'return_policy_fees' ),
				'refund'   => Settings::text( 'return_policy_refund' ),
			)
		);
	}

	/**
	 * WooCommerce Cart, Checkout and My Account page IDs, including translated
	 * copies under Polylang or WPML so transactional pages never leak into lists.
	 *
	 * @return int[]
	 */
	private static function system_page_ids(): array {
		$ids = array();
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $slug ) {
			$id = (int) wc_get_page_id( $slug );
			if ( $id <= 0 ) {
				continue;
			}
			$ids[] = $id;
			if ( function_exists( 'pll_get_post_translations' ) ) {
				foreach ( (array) pll_get_post_translations( $id ) as $translated ) {
					if ( (int) $translated > 0 ) {
						$ids[] = (int) $translated;
					}
				}
			} elseif ( has_filter( 'wpml_element_trid' ) && has_filter( 'wpml_get_element_translations' ) ) {
				$trid = apply_filters( 'wpml_element_trid', null, $id, 'post_page' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public API.
				foreach ( (array) apply_filters( 'wpml_get_element_translations', array(), $trid, 'post_page' ) as $translation ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public API.
					$tid = is_object( $translation ) ? (int) ( $translation->element_id ?? 0 ) : (int) ( $translation['element_id'] ?? 0 );
					if ( $tid > 0 ) {
						$ids[] = $tid;
					}
				}
			} elseif ( has_filter( 'wpml_object_id' ) ) {
				$translated = (int) apply_filters( 'wpml_object_id', $id, 'page', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public API.
				if ( $translated > 0 ) {
					$ids[] = $translated;
				}
			}
		}

		return array_values( array_unique( $ids ) );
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
