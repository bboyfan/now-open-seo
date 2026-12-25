<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\WooCommerce;

use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Schema\Entities;
use NowOpenSeo\Domain\Text;

defined( 'ABSPATH' ) || exit;

/**
 * ShippingService nodes from the shipping zones. A method whose price depends
 * on anything structured data cannot say is left out.
 */
final class ShippingServices {

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function nodes( string $home ): array {
		$nodes    = array();
		$handling = self::days( 'handling' );
		$transit  = self::days( 'transit' );
		foreach ( self::zone_services() as $service ) {
			$node = Entities::shipping_service(
				$home,
				array(
					'id'       => $service['id'] . '-' . strtolower( $service['country'] ),
					'currency' => get_woocommerce_currency(),
					'decimals' => wc_get_price_decimals(),
					'handling' => $handling,
					'transit'  => $transit,
				) + $service
			);
			if ( null !== $node ) {
				$nodes[] = $node;
			}
		}

		return $nodes;
	}

	/**
	 * @param string $kind handling or transit.
	 * @return ?array{0:int,1:int} Minimum and maximum days, or null without a maximum: a minimum alone
	 *                             promises no latest date. A blank minimum is 0.
	 */
	private static function days( string $kind ): ?array {
		$max = Settings::text( $kind . '_days_max' );
		if ( '' === $max ) {
			return null;
		}
		$days = array( (int) Settings::text( $kind . '_days_min' ), (int) $max );

		return array( min( $days ), max( $days ) );
	}

	/**
	 * Delivery rates for the product feed; pickup is not delivery.
	 *
	 * @return array<int,array{country:string,service:string,price:string,free_from:?float}>
	 */
	public static function rates(): array {
		$rates = array();
		foreach ( self::zone_services() as $service ) {
			if ( ! $service['pickup'] ) {
				$rates[] = array(
					'country'   => $service['country'],
					'service'   => $service['name'],
					'price'     => wc_format_decimal( $service['rate'], wc_get_price_decimals() ),
					'free_from' => $service['free_from'],
				);
			}
		}

		return $rates;
	}

	/**
	 * Every usable service once for each country (first matching zone wins,
	 * matching WooCommerce's zone resolution).
	 *
	 * @return array<int,array{country:string,id:string,name:string,pickup:bool,rate:float,free_from:?float}>
	 */
	private static function zone_services(): array {
		static $cache = array();
		$blog_id      = get_current_blog_id();
		if ( isset( $cache[ $blog_id ] ) ) {
			return $cache[ $blog_id ];
		}
		$all     = array();
		$claimed = array();
		foreach ( \WC_Shipping_Zones::get_zones() as $zone ) {
			$countries = self::countries( $zone['zone_locations'] );
			if ( ! $countries ) {
				continue;
			}
			foreach ( $countries as $country ) {
				if ( isset( $claimed[ $country ] ) ) {
					continue;
				}
				$claimed[ $country ] = true;
				foreach ( self::services( $zone['shipping_methods'], $country ) as $service ) {
					$all[] = array( 'country' => $country ) + $service;
				}
			}
		}

		/**
		 * Filters shipping services published to JSON-LD and Google Merchant feeds
		 * (for third-party carriers such as Taiwan CVS pickup plugins).
		 *
		 * @param array<int,array{country:string,id:string,name:string,pickup:bool,rate:float,free_from:?float}> $all Services.
		 */
		$cache[ $blog_id ] = (array) apply_filters( 'now_open_seo_shipping_services', $all );

		return $cache[ $blog_id ];
	}

	/**
	 * A price for one state is not a price for its country.
	 *
	 * @param object[] $locations Zone locations with a type and a code.
	 * @return string[] Empty when the zone covers continents, states or postcodes.
	 */
	private static function countries( array $locations ): array {
		$countries = array();
		foreach ( $locations as $location ) {
			if ( 'country' !== $location->type ) {
				return array();
			}
			$countries[] = $location->code;
		}

		return $countries;
	}

	/**
	 * @param \WC_Shipping_Method[] $methods Methods of one zone.
	 * @param string                $country Two-letter destination country code for base shipping tax lookup.
	 * @return array<int,array{id:string,name:string,pickup:bool,rate:float,free_from:?float}>
	 */
	private static function services( array $methods, string $country ): array {
		$services     = array();
		$flat         = array();
		$thresholds   = array();
		$include_tax  = wc_tax_enabled() && 'incl' === get_option( 'woocommerce_tax_display_shop' );
		$tax_rates    = null;
		foreach ( $methods as $method ) {
			if ( 'yes' !== $method->enabled ) {
				continue;
			}
			$rate = null;
			if ( 'flat_rate' === $method->id ) {
				$flat[] = $method->instance_id;
				$rate   = self::flat_cost( $method );
			} elseif ( 'free_shipping' === $method->id ) {
				$requires = (string) $method->get_option( 'requires' );
				$minimum  = in_array( $requires, array( 'min_amount', 'either' ), true ) ? self::number( $method->get_option( 'min_amount' ) ) : null;
				if ( '' === $requires || ( null !== $minimum && $minimum <= 0 ) ) {
					$rate = 0.0;
				} elseif ( null !== $minimum ) {
					// On its own a threshold cannot be expressed; it joins flat rates below.
					$thresholds[] = $minimum;
				}
			} elseif ( 'local_pickup' === $method->id ) {
				$cost = trim( (string) $method->get_option( 'cost' ) );
				$rate = '' === $cost ? 0.0 : self::number( $cost );
			}
			if ( null !== $rate ) {
				// Use destination-country shipping rates without reading visitor cart or geolocation.
				// Not is_taxable(): that also asks whether this visitor is VAT exempt.
				if ( $rate > 0 && $include_tax && 'taxable' === $method->tax_status ) {
					if ( null === $tax_rates ) {
						$shipping_class = (string) get_option( 'woocommerce_shipping_tax_class', 'inherit' );
						$tax_rates      = \WC_Tax::find_shipping_rates(
							array(
								'country'   => $country,
								'tax_class' => 'inherit' === $shipping_class ? '' : $shipping_class,
							)
						);
					}
					if ( $tax_rates ) {
						$rate += array_sum( \WC_Tax::calc_shipping_tax( $rate, $tax_rates ) );
					}
				}
				$services[ $method->instance_id ] = array(
					'id'        => (string) $method->instance_id,
					'name'      => Text::plain( $method->get_title() ),
					'pickup'    => 'local_pickup' === $method->id,
					'rate'      => $rate,
					'free_from' => null,
				);
			}
		}
		if ( array() !== $flat && array() !== $thresholds ) {
			$threshold = min( $thresholds );
			foreach ( $flat as $instance_id ) {
				if ( isset( $services[ $instance_id ] ) ) {
					$services[ $instance_id ]['free_from'] = $threshold;
				}
			}
		}

		return $services;
	}

	/**
	 * The flat rate, or null when it is blank, a formula or varies by shipping class.
	 */
	private static function flat_cost( \WC_Shipping_Method $method ): ?float {
		$classes = WC()->shipping()->get_shipping_classes();
		if ( $classes && '' !== (string) $method->get_option( 'no_class_cost' ) ) {
			return null;
		}
		foreach ( $classes as $class ) {
			if ( '' !== (string) $method->get_option( 'class_cost_' . $class->term_id ) ) {
				return null;
			}
		}
		$cost = trim( (string) $method->get_option( 'cost' ) );

		// WooCommerce offers no rate for a blank cost.
		return '' === $cost ? null : self::number( $cost );
	}

	/**
	 * Stored amounts use a decimal point or the shop's decimal separator, read
	 * the way WooCommerce evaluates a cost.
	 */
	private static function number( mixed $value ): ?float {
		$text = trim( (string) $value );
		if ( '' === $text ) {
			return null;
		}
		$decimal  = wc_get_price_decimal_separator();
		$thousand = wc_get_price_thousand_separator();
		// Strip explicit thousands separators first so values like "1,000" or "1.000" are not read as 1.0.
		if ( '' !== $thousand && $thousand !== $decimal && str_contains( $text, $thousand ) ) {
			$has_decimal = '' !== $decimal && str_contains( $text, $decimal );
			if ( $has_decimal || 1 === preg_match( '/^\d{1,3}(?:' . preg_quote( $thousand, '/' ) . '\d{3})+$/', $text ) ) {
				$text = str_replace( $thousand, '', $text );
			}
		}
		if ( '' !== $decimal && '.' !== $decimal ) {
			$text = str_replace( $decimal, '.', $text );
		} elseif ( str_contains( $text, ',' ) && ! str_contains( $text, '.' ) ) {
			$text = 1 === preg_match( '/^\d{1,3}(?:,\d{3})+$/', $text )
				? str_replace( ',', '', $text )
				: str_replace( ',', '.', $text );
		}

		return is_numeric( $text ) ? (float) $text : null;
	}
}
