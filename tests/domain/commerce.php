<?php
/**
 * Shop structured data checks, loaded by tests/domain.php.
 */

use NowOpenSeo\Domain\Schema\Entities;
use NowOpenSeo\Domain\Schema\JsonLd;

// Return policy values Google accepts.
$return_values = static function ( string $fees, string $refund ): array {
	$node = Entities::return_policy( 'https://a.test/', array( 'country' => 'TW', 'category' => 'unlimited', 'fees' => $fees, 'refund' => $refund ) );

	return array( $node['returnFees'], $node['refundType'] );
};
$same( array( 'https://schema.org/ReturnFeesCustomerResponsibility', 'https://schema.org/StoreCreditRefund' ), $return_values( 'customer_shipping', 'credit' ), 'customer pays the return, store credit' );
$same( array( null, 'https://schema.org/ExchangeRefund' ), $return_values( 'original_shipping', 'exchange' ), 'exchange refund, no unsupported fee type' );

// Delivery times.
$days     = static fn( int $min, int $max ): array => array(
	'@type'    => 'ServicePeriod',
	'duration' => array(
		'@type'    => 'QuantitativeValue',
		'minValue' => $min,
		'maxValue' => $max,
		'unitCode' => 'DAY',
	),
);
$delivery = array( 'id' => '2', 'name' => 'Courier', 'pickup' => false, 'country' => 'TW', 'currency' => 'TWD', 'rate' => 60.0, 'free_from' => 1000.0, 'decimals' => 0 );
$timed    = array( 'handling' => array( 0, 1 ), 'transit' => array( 2, 4 ) ) + $delivery;
$node     = JsonLd::compact( Entities::shipping_service( 'https://a.test/', $timed ) );
$same( array( $days( 0, 1 ), array( $days( 2, 4 ), $days( 2, 4 ) ) ), array( $node['handlingTime'], array_column( $node['shippingConditions'], 'transitTime' ) ), 'handling on the service, transit in every condition' );
$node = JsonLd::compact( Entities::shipping_service( 'https://a.test/', $delivery ) );
$same( array( false, array() ), array( isset( $node['handlingTime'] ), array_column( $node['shippingConditions'], 'transitTime' ) ), 'no delivery times unless the merchant gave them' );
$node = JsonLd::compact( Entities::shipping_service( 'https://a.test/', array( 'pickup' => true ) + $timed ) );
$same( array( $days( 0, 1 ), array() ), array( $node['handlingTime'], array_column( $node['shippingConditions'], 'transitTime' ) ), 'pickup has handling time only' );
