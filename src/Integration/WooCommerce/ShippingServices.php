<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\WooCommerce;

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
		$nodes = array();
		foreach ( self::zone_services() as $service ) {
			$node = Entities::shipping_service(
				$home,
				array(
					'id'       => $service['id'] . '-' . strtolower( $service['country'] ),
					'currency' => get_woocommerce_currency(),
					'decimals' => wc_get_price_decimals(),
				) + $service
			);
			if ( null !== $node ) {
				$nodes[] = $node;
			}
		}

		return $nodes;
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
	 * Every usable service once for each country of its zone.
	 *
	 * @return \Generator<int,array{country:string,id:string,name:string,pickup:bool,rate:float,free_from:?float}>
	 */
	private static function zone_services(): \Generator {
		foreach ( \WC_Shipping_Zones::get_zones() as $zone ) {
			$countries = self::countries( $zone['zone_locations'] );
			if ( ! $countries ) {
				continue;
			}
			foreach ( self::services( $zone['shipping_methods'] ) as $service ) {
				foreach ( $countries as $country ) {
					yield array( 'country' => $country ) + $service;
				}
			}
		}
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
	 * @return array<int,array{id:string,name:string,pickup:bool,rate:float,free_from:?float}>
	 */
	private static function services( array $methods ): array {
		$services   = array();
		$flat       = array();
		$thresholds = array();
		foreach ( $methods as $method ) {
			if ( 'yes' !== $method->enabled ) {
				continue;
			}
			$rate = null;
			if ( 'flat_rate' === $method->id ) {
				$flat[] = $method->instance_id;
				$rate   = self::flat_cost( $method );
			} elseif ( 'free_shipping' === $method->id ) {
				$requires = $method->get_option( 'requires' );
				$minimum  = 'min_amount' === $requires ? self::number( $method->get_option( 'min_amount' ) ) : null;
				if ( '' === $requires || ( null !== $minimum && $minimum <= 0 ) ) {
					$rate = 0.0;
				} elseif ( null !== $minimum ) {
					// On its own a threshold cannot be expressed; it joins the flat rate below.
					$thresholds[] = $minimum;
				}
			} elseif ( 'local_pickup' === $method->id ) {
				$cost = trim( (string) $method->get_option( 'cost' ) );
				$rate = '' === $cost ? 0.0 : self::number( $cost );
			}
			// A taxed cost is not what the buyer pays, and the tax depends on the address.
			if ( null !== $rate && ! ( $rate > 0 && $method->is_taxable() ) ) {
				$services[ $method->instance_id ] = array(
					'id'        => (string) $method->instance_id,
					'name'      => Text::plain( $method->get_title() ),
					'pickup'    => 'local_pickup' === $method->id,
					'rate'      => $rate,
					'free_from' => null,
				);
			}
		}
		if ( 1 === count( $flat ) && 1 === count( $thresholds ) && isset( $services[ $flat[0] ] ) ) {
			$services[ $flat[0] ]['free_from'] = $thresholds[0];
		}

		return $services;
	}

	/**
	 * The flat rate, or null when it is a formula or varies by shipping class.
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

		return self::number( $method->get_option( 'cost' ) );
	}

	private static function number( mixed $value ): ?float {
		$value = str_replace( wc_get_price_decimal_separator(), '.', trim( (string) $value ) );

		return is_numeric( $value ) ? (float) $value : null;
	}
}
