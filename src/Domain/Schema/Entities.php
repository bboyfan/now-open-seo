<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Schema;

use NowOpenSeo\Domain\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Schema.org node builders. Nodes point at each other by stable @id, so one
 * page always emits one connected graph.
 */
final class Entities {

	/**
	 * Publisher types that describe a place customers can visit.
	 */
	public const LOCAL_TYPES = array( 'LocalBusiness', 'Store', 'Restaurant' );

	public static function id( string $url, string $fragment ): string {
		return rtrim( $url, '/' ) . '/#' . $fragment;
	}

	/**
	 * @return array{'@id':string}
	 */
	public static function ref( string $url, string $fragment ): array {
		return array( '@id' => self::id( $url, $fragment ) );
	}

	/**
	 * The person or organization that publishes the site.
	 *
	 * @param array<string,mixed> $data type, name, logo, email, phone, address, same_as, and local business details.
	 * @return array<string,mixed>
	 */
	public static function publisher( string $home, array $data ): array {
		$type    = $data['type'] ?? 'Organization';
		$email   = $data['email'] ?? '';
		$logo    = Url::http( $data['logo'] ?? null );
		$address = self::address( $data['address'] ?? array() );
		$local   = in_array( $type, self::LOCAL_TYPES, true );
		if ( $local && null === $address ) {
			// Google requires the address of a local business.
			$local = false;
			$type  = 'Organization';
		}
		$node = array(
			'@type'     => $type,
			'@id'       => self::id( $home, 'organization' ),
			'name'      => $data['name'],
			'url'       => $home,
			'email'     => preg_match( '/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $email ) ? $email : null,
			'telephone' => $data['phone'] ?? null,
			'address'   => $address,
			'sameAs'    => array_values( array_unique( array_filter( array_map( Url::http( ... ), $data['same_as'] ?? array() ) ) ) ),
		);
		$node[ 'Person' === $type ? 'image' : 'logo' ] = $logo;
		if ( 'Person' !== $type ) {
			$node['legalName'] = $data['legal_name'] ?? null;
			$node['taxID']     = $data['tax_id'] ?? null;
		}
		if ( $local ) {
			$node['image']                     = $logo;
			$node['priceRange']                = $data['price_range'] ?? null;
			$node['openingHoursSpecification'] = array_merge( ...array_filter( array_map( OpeningHours::parse( ... ), $data['opening_hours'] ?? array() ) ) );
			if ( is_numeric( $data['latitude'] ?? null ) && is_numeric( $data['longitude'] ?? null ) ) {
				$node['geo'] = array(
					'@type'     => 'GeoCoordinates',
					'latitude'  => (float) $data['latitude'],
					'longitude' => (float) $data['longitude'],
				);
			}
		}

		return $node;
	}

	/**
	 * @param array<string,?string> $address street, locality, region, postal_code, country.
	 * @return array<string,mixed>|null
	 */
	public static function address( array $address ): ?array {
		$node = JsonLd::compact(
			array(
				'streetAddress'   => $address['street'] ?? null,
				'addressLocality' => $address['locality'] ?? null,
				'addressRegion'   => $address['region'] ?? null,
				'postalCode'      => $address['postal_code'] ?? null,
				'addressCountry'  => $address['country'] ?? null,
			)
		);

		return null === $node ? null : array( '@type' => 'PostalAddress' ) + $node;
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function website( string $home, string $name, string $language ): array {
		return array(
			'@type'      => 'WebSite',
			'@id'        => self::id( $home, 'website' ),
			'name'       => $name,
			'url'        => $home,
			'inLanguage' => $language,
			'publisher'  => self::ref( $home, 'organization' ),
		);
	}

	/**
	 * @param array<string,mixed> $data type, name, description, image, published, modified, language, main_entity, about.
	 * @return array<string,mixed>
	 */
	public static function web_page( string $home, string $url, array $data ): array {
		return array(
			'@type'              => $data['type'] ?? 'WebPage',
			'@id'                => self::id( $url, 'webpage' ),
			'name'               => $data['name'],
			'url'                => $url,
			'description'        => $data['description'] ?? null,
			'inLanguage'         => $data['language'] ?? null,
			'isPartOf'           => self::ref( $home, 'website' ),
			'about'              => $data['about'] ?? null,
			'primaryImageOfPage' => empty( $data['image'] ) ? null : array(
				'@type' => 'ImageObject',
				'url'   => $data['image'],
			),
			'datePublished'      => $data['published'] ?? null,
			'dateModified'       => $data['modified'] ?? null,
			'breadcrumb'         => $data['breadcrumb'] ?? null,
			'mainEntity'         => $data['main_entity'] ?? null,
		);
	}

	/**
	 * @param array<int,array{name:string,url:?string}> $items Trail from the home page to the current page.
	 * @return array<string,mixed>|null
	 */
	public static function breadcrumb( string $url, array $items ): ?array {
		return self::numbered_list( 'BreadcrumbList', self::id( $url, 'breadcrumb' ), $items, 'item' );
	}

	/**
	 * @param array<int,array{name:string,url:?string}> $items Entries in display order.
	 * @return array<string,mixed>|null
	 */
	public static function item_list( string $url, array $items ): ?array {
		return self::numbered_list( 'ItemList', self::id( $url, 'itemlist' ), $items, 'url' );
	}

	/**
	 * @param array<string,mixed> $data type, headline, description, images, published, modified, author, section, keywords, words, language.
	 * @return array<string,mixed>
	 */
	public static function article( string $home, string $url, array $data ): array {
		return array(
			'@type'            => $data['type'],
			'@id'              => self::id( $url, 'article' ),
			'headline'         => $data['headline'],
			'description'      => $data['description'] ?? null,
			'image'            => $data['images'] ?? null,
			'datePublished'    => $data['published'],
			'dateModified'     => $data['modified'],
			'author'           => $data['author'] ?? null,
			'publisher'        => self::ref( $home, 'organization' ),
			'mainEntityOfPage' => self::ref( $url, 'webpage' ),
			'articleSection'   => $data['section'] ?? null,
			'keywords'         => $data['keywords'] ?? null,
			'wordCount'        => $data['words'] ?? null,
			'inLanguage'       => $data['language'] ?? null,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function person( string $url, string $name, string $bio = '', ?string $image = null, array $same_as = array() ): array {
		return array(
			'@type'       => 'Person',
			'@id'         => self::id( $url, 'person' ),
			'name'        => $name,
			'url'         => $url,
			'description' => $bio,
			'image'       => $image,
			'sameAs'      => array_values( array_filter( array_map( Url::http( ... ), $same_as ) ) ),
		);
	}

	/**
	 * @param array<int,array{question:string,answer:string}> $items Questions visible on the page.
	 * @return array<int,array<string,mixed>>
	 */
	public static function questions( array $items ): array {
		return array_map(
			static fn( array $item ): array => array(
				'@type'          => 'Question',
				'name'           => $item['question'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $item['answer'],
				),
			),
			$items
		);
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function return_policy( string $home, ?string $link ): ?array {
		$link = Url::http( $link );

		return null === $link ? null : array(
			'@type'              => 'MerchantReturnPolicy',
			'@id'                => self::id( $home, 'merchant-return-policy' ),
			'merchantReturnLink' => $link,
		);
	}

	/**
	 * A free-shipping threshold becomes two conditions: paid below, free above.
	 *
	 * @param array{id:string,name:string,pickup:bool,country:string,currency:string,rate:float,free_from:?float,decimals:int} $service Shipping method facts.
	 * @return array<string,mixed>|null
	 */
	public static function shipping_service( string $home, array $service ): ?array {
		if ( '' === $service['name'] || '' === $service['country'] || $service['rate'] < 0 ) {
			return null;
		}
		$money     = static fn( string $key, float $value ): array => array(
			'@type'    => 'MonetaryAmount',
			'currency' => $service['currency'],
			$key       => round( $value, $service['decimals'] ),
		);
		$condition = static fn( float $rate, ?array $order_value = null ): array => array(
			'@type'               => 'ShippingConditions',
			'shippingDestination' => array(
				'@type'          => 'DefinedRegion',
				'addressCountry' => $service['country'],
			),
			'shippingRate'        => $money( 'value', $rate ),
			'orderValue'          => $order_value,
		);

		$free_from  = $service['free_from'];
		$conditions = match ( true ) {
			null === $free_from => array( $condition( $service['rate'] ) ),
			$free_from <= 0     => array( $condition( 0.0 ) ),
			default             => array(
				$condition( $service['rate'], $money( 'maxValue', $free_from - 10 ** -$service['decimals'] ) ),
				$condition( 0.0, $money( 'minValue', $free_from ) ),
			),
		};

		return array(
			'@type'              => 'ShippingService',
			'@id'                => self::id( $home, 'shipping-service-' . rawurlencode( $service['id'] ) ),
			'name'               => $service['name'],
			'fulfillmentType'    => 'https://schema.org/' . ( $service['pickup'] ? 'FulfillmentTypeCollectionPoint' : 'FulfillmentTypeDelivery' ),
			'shippingConditions' => $conditions,
		);
	}

	/**
	 * @param array<int,array{name:string,url:?string}> $items Entries.
	 * @return array<string,mixed>|null
	 */
	private static function numbered_list( string $type, string $id, array $items, string $url_key ): ?array {
		$items = array_values( array_filter( $items, static fn( array $item ): bool => '' !== trim( $item['name'] ) ) );

		return array() === $items ? null : array(
			'@type'           => $type,
			'@id'             => $id,
			'itemListElement' => array_map(
				static fn( array $item, int $index ): array => array(
					'@type'    => 'ListItem',
					'position' => $index + 1,
					'name'     => $item['name'],
					$url_key   => Url::http( $item['url'] ?? null ),
				),
				$items,
				array_keys( $items )
			),
		);
	}
}
