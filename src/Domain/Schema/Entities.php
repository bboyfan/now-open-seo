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
		$base = explode( '#', $url, 2 )[0];

		return str_contains( $base, '?' ) ? $base . '#' . $fragment : rtrim( $base, '/' ) . '/#' . $fragment;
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
		$type    = ! empty( $data['type'] ) && is_string( $data['type'] ) ? $data['type'] : 'Organization';
		$email   = $data['email'] ?? '';
		$logo    = Url::public_image( $data['logo'] ?? null, $home );
		$address = self::address( $data['address'] ?? array() );
		$local   = in_array( $type, self::LOCAL_TYPES, true );
		if ( $local && null === $address ) {
			// Google requires the address of a local business.
			$local = false;
			$type  = 'Organization';
		}
		$node = array(
			'@type'         => $type,
			'@id'           => self::id( $home, 'organization' ),
			'name'          => $data['name'],
			'alternateName' => $data['alternate_name'] ?? null,
			'description'   => $data['description'] ?? null,
			'url'           => $home,
			'email'         => preg_match( '/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $email ) ? $email : null,
			'telephone'     => $data['phone'] ?? null,
			'address'       => $address,
			'sameAs'        => array_values( array_unique( array_filter( array_map( Url::http( ... ), $data['same_as'] ?? array() ) ) ) ),
		);
		$node[ 'Person' === $type ? 'image' : 'logo' ] = $logo;
		if ( 'Person' !== $type ) {
			$node['legalName']   = $data['legal_name'] ?? null;
			$node['taxID']       = $data['tax_id'] ?? null;
			$node['iso6523Code'] = $data['iso6523'] ?? null;
			if ( ! empty( $data['phone'] ) || ! empty( $node['email'] ) ) {
				$node['contactPoint'] = array(
					'@type'       => 'ContactPoint',
					'contactType' => 'customer service',
					'telephone'   => $data['phone'] ?? null,
					'email'       => $node['email'],
				);
			}
		}
		if ( $local ) {
			$node['image']                     = $logo;
			$node['priceRange']                = $data['price_range'] ?? null;
			$node['openingHoursSpecification'] = array_merge( array(), ...array_filter( array_map( OpeningHours::parse( ... ), $data['opening_hours'] ?? array() ) ) );
			if ( is_numeric( $data['latitude'] ?? null ) && is_numeric( $data['longitude'] ?? null ) ) {
				$lat = (float) $data['latitude'];
				$lon = (float) $data['longitude'];
				if ( $lat >= -90.0 && $lat <= 90.0 && $lon >= -180.0 && $lon <= 180.0 ) {
					$node['geo'] = array(
						'@type'     => 'GeoCoordinates',
						'latitude'  => $lat,
						'longitude' => $lon,
					);
				}
			}
			if ( 'Restaurant' === $type ) {
				$node['servesCuisine']       = $data['cuisine'] ?? null;
				$node['menu']                = Url::http( $data['menu'] ?? null );
				$node['acceptsReservations'] = ExpandedEntities::reservations( isset( $data['accepts_reservations'] ) && is_string( $data['accepts_reservations'] ) ? $data['accepts_reservations'] : null );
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
	public static function website( string $home, string $name, string $language, ?string $alternate_name = null ): array {
		return array(
			'@type'         => 'WebSite',
			'@id'           => self::id( $home, 'website' ),
			'name'          => $name,
			'alternateName' => $alternate_name,
			'url'           => $home,
			'inLanguage'    => $language,
			'publisher'     => self::ref( $home, 'organization' ),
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
			'dateCreated'        => $data['created'] ?? null,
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
	 * Return policy with structured Google Merchant fields and/or policy URL.
	 *
	 * @param string|array<string,mixed>|null $policy Policy URL or structured rules (link, country, category, days, method, fees, refund).
	 * @return array<string,mixed>|null
	 */
	public static function return_policy( string $home, string|array|null $policy ): ?array {
		$data = is_array( $policy ) ? $policy : array( 'link' => $policy );
		$link = Url::http( $data['link'] ?? null );

		$category_map = array(
			'finite'        => 'https://schema.org/MerchantReturnFiniteReturnWindow',
			'unlimited'     => 'https://schema.org/MerchantReturnUnlimitedWindow',
			'not_permitted' => 'https://schema.org/MerchantReturnNotPermitted',
		);
		$method_map   = array(
			'mail'     => 'https://schema.org/ReturnByMail',
			'in_store' => 'https://schema.org/ReturnInStore',
			'kiosk'    => 'https://schema.org/ReturnAtKiosk',
		);
		$fees_map     = array(
			'free'              => 'https://schema.org/FreeReturn',
			'customer_shipping' => 'https://schema.org/ReturnFeesCustomerResponsibility',
		);
		$refund_map   = array(
			'full'     => 'https://schema.org/FullRefund',
			'credit'   => 'https://schema.org/StoreCreditRefund',
			'exchange' => 'https://schema.org/ExchangeRefund',
		);

		$country  = strtoupper( trim( (string) ( $data['country'] ?? '' ) ) );
		$country  = 1 === preg_match( '/^[A-Z]{2}$/', $country ) ? $country : null;
		$category = $category_map[ $data['category'] ?? '' ] ?? null;
		$days     = isset( $data['days'] ) && is_numeric( $data['days'] ) && (int) $data['days'] > 0 ? (int) $data['days'] : null;

		if ( 'https://schema.org/MerchantReturnFiniteReturnWindow' === $category && null === $days ) {
			$category = null;
		}
		$structured = null !== $country && null !== $category;
		if ( ! $structured && null === $link ) {
			return null;
		}

		$node = array(
			'@type'              => 'MerchantReturnPolicy',
			'@id'                => self::id( $home, 'merchant-return-policy' ),
			'merchantReturnLink' => $link,
		);
		if ( $structured ) {
			$node['applicableCountry']    = $country;
			$node['returnPolicyCategory'] = $category;
			if ( 'https://schema.org/MerchantReturnFiniteReturnWindow' === $category ) {
				$node['merchantReturnDays'] = $days;
			}
			if ( 'https://schema.org/MerchantReturnNotPermitted' !== $category ) {
				$node['returnMethod'] = $method_map[ $data['method'] ?? '' ] ?? null;
				$node['returnFees']   = $fees_map[ $data['fees'] ?? '' ] ?? null;
				$node['refundType']   = $refund_map[ $data['refund'] ?? '' ] ?? null;
			}
		}

		return $node;
	}

	/**
	 * A video shown on the page.
	 *
	 * @param array{name:string,description:?string,thumbnail:string,upload_date:?string,content:?string,player:?string} $video Video facts.
	 * @return array<string,mixed>|null
	 */
	public static function video( string $url, int $index, array $video ): ?array {
		$thumbnail = Url::http( $video['thumbnail'] ?? null );
		$content   = Url::http( $video['content'] ?? null );
		$player    = Url::http( $video['player'] ?? null );
		if ( '' === trim( $video['name'] ) || null === $thumbnail || ( null === $content && null === $player ) ) {
			return null;
		}

		return array(
			'@type'        => 'VideoObject',
			'@id'          => self::id( $url, 'video-' . ( $index + 1 ) ),
			'name'         => $video['name'],
			'description'  => $video['description'] ?? null,
			'thumbnailUrl' => $thumbnail,
			'uploadDate'   => $video['upload_date'] ?? null,
			'contentUrl'   => $content,
			'embedUrl'     => $player,
		);
	}

	/**
	 * A free-shipping threshold becomes two conditions: paid below, free above.
	 *
	 * @param array{id:string,name:string,pickup:bool,country:string,currency:string,rate:float,free_from:?float,decimals:int,handling?:?array{0:int,1:int},transit?:?array{0:int,1:int}} $service Shipping method facts; handling and transit are minimum and maximum days.
	 * @return array<string,mixed>|null
	 */
	public static function shipping_service( string $home, array $service ): ?array {
		if ( '' === $service['name'] || '' === $service['country'] || '' === trim( $service['currency'] ) || $service['rate'] < 0 ) {
			return null;
		}
		$money     = static fn( string $key, float $value ): array => array(
			'@type'    => 'MonetaryAmount',
			'currency' => $service['currency'],
			$key       => round( $value, $service['decimals'] ),
		);
		$period    = static function ( ?array $days ): ?array {
			if ( null === $days ) {
				return null;
			}
			$low  = max( 0, min( (int) $days[0], (int) $days[1] ) );
			$high = max( 0, max( (int) $days[0], (int) $days[1] ) );

			return array(
				'@type'    => 'ServicePeriod',
				'duration' => array(
					'@type'    => 'QuantitativeValue',
					'minValue' => $low,
					'maxValue' => $high,
					'unitCode' => 'DAY',
				),
			);
		};
		// A collection point has no delivery leg to the customer.
		$transit   = $service['pickup'] ? null : $period( $service['transit'] ?? null );
		$condition = static fn( float $rate, ?array $order_value = null ): array => array(
			'@type'               => 'ShippingConditions',
			'shippingDestination' => array(
				'@type'          => 'DefinedRegion',
				'addressCountry' => $service['country'],
			),
			'shippingRate'        => $money( 'value', $rate ),
			'orderValue'          => $order_value,
			'transitTime'         => $transit,
		);

		$step       = 10 ** -$service['decimals'];
		$free_from  = $service['free_from'];
		$conditions = match ( true ) {
			0.0 === (float) $service['rate'] => array( $condition( 0.0 ) ),
			null === $free_from              => array( $condition( $service['rate'] ) ),
			$free_from <= $step              => array( $condition( 0.0 ) ),
			default                          => array(
				$condition( $service['rate'], $money( 'maxValue', $free_from - $step ) ),
				$condition( 0.0, $money( 'minValue', $free_from ) ),
			),
		};

		return array(
			'@type'              => 'ShippingService',
			'@id'                => self::id( $home, 'shipping-service-' . rawurlencode( $service['id'] ) ),
			'name'               => $service['name'],
			'fulfillmentType'    => 'https://schema.org/' . ( $service['pickup'] ? 'FulfillmentTypeCollectionPoint' : 'FulfillmentTypeDelivery' ),
			'handlingTime'       => $period( $service['handling'] ?? null ),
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
