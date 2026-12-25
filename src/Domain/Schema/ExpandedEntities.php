<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Schema;

use NowOpenSeo\Domain\Crawl\PageMedia;
use NowOpenSeo\Domain\Meta\SeoOverrides;
use NowOpenSeo\Domain\Text;
use NowOpenSeo\Domain\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Pure PHP builders for expanded Schema.org types (Event, Recipe, Course,
 * JobPosting, SoftwareApplication, Service, Review, VideoObject, LocalBusiness).
 * A node is built only with every property Google requires for it.
 * Deprecated types such as HowTo are intentionally excluded.
 */
final class ExpandedEntities {

	public const FOOD_TYPES = array(
		'FoodEstablishment',
		'Bakery',
		'BarOrPub',
		'Brewery',
		'CafeOrCoffeeShop',
		'FastFoodRestaurant',
		'IceCreamShop',
		'Restaurant',
		'Winery',
	);

	private const FOOD_ONLY = array( 'subtype', self::FOOD_TYPES );

	/**
	 * The fields of each type, in form order, stored in `schema_data`.
	 *
	 * - `kind`: text, textarea, lines, url, number, date, datetime, select or toggle.
	 * - `fallback`: the page value used while the field is empty.
	 * - `unless`: a toggle that makes the field irrelevant.
	 * - `when`: a select field and the values the field belongs to.
	 */
	public const FIELDS = array(
		'LocalBusiness'       => array(
			'name'                 => array(
				'kind'     => 'text',
				'required' => true,
				'fallback' => 'title',
			),
			'subtype'              => array(
				'kind'    => 'select',
				'default' => 'LocalBusiness',
				'options' => array(
					'LocalBusiness',
					'Store',
					'Restaurant',
					'CafeOrCoffeeShop',
					'Bakery',
					'BarOrPub',
					'Brewery',
					'FastFoodRestaurant',
					'IceCreamShop',
					'Winery',
					'FoodEstablishment',
					'AutomotiveBusiness',
					'ChildCare',
					'Dentist',
					'EntertainmentBusiness',
					'FinancialService',
					'HealthAndBeautyBusiness',
					'HomeAndConstructionBusiness',
					'LegalService',
					'LodgingBusiness',
					'MedicalBusiness',
					'ProfessionalService',
					'RealEstateAgent',
					'SportsActivityLocation',
					'TravelAgency',
				),
			),
			'street'               => array(
				'kind'     => 'text',
				'required' => true,
			),
			'locality'             => array( 'kind' => 'text' ),
			'region'               => array( 'kind' => 'text' ),
			'postal_code'          => array( 'kind' => 'text' ),
			'country'              => array( 'kind' => 'text' ),
			'phone'                => array( 'kind' => 'text' ),
			'price_range'          => array( 'kind' => 'text' ),
			'opening_hours'        => array( 'kind' => 'lines' ),
			'latitude'             => array( 'kind' => 'number' ),
			'longitude'            => array( 'kind' => 'number' ),
			'image'                => array(
				'kind'     => 'url',
				'fallback' => 'image',
			),
			'cuisine'              => array(
				'kind' => 'text',
				'when' => self::FOOD_ONLY,
			),
			'menu'                 => array(
				'kind' => 'url',
				'when' => self::FOOD_ONLY,
			),
			'accepts_reservations' => array(
				'kind' => 'text',
				'when' => self::FOOD_ONLY,
			),
		),
		'Event'               => array(
			'name'                => array(
				'kind'     => 'text',
				'required' => true,
				'fallback' => 'title',
			),
			'start_date'          => array(
				'kind'     => 'datetime',
				'required' => true,
			),
			'end_date'            => array( 'kind' => 'datetime' ),
			// Google does not support events without a physical location.
			'attendance_mode'     => array(
				'kind'    => 'select',
				'default' => 'OfflineEventAttendanceMode',
				'options' => array( 'OfflineEventAttendanceMode', 'MixedEventAttendanceMode' ),
			),
			'location_name'       => array(
				'kind'     => 'text',
				'required' => true,
			),
			'location_address'    => array(
				'kind'     => 'text',
				'required' => true,
			),
			'location_url'        => array(
				'kind' => 'url',
				'when' => array( 'attendance_mode', array( 'MixedEventAttendanceMode' ) ),
			),
			'event_status'        => array(
				'kind'    => 'select',
				'default' => 'EventScheduled',
				'options' => array( 'EventScheduled', 'EventRescheduled', 'EventPostponed', 'EventCancelled' ),
			),
			'previous_start_date' => array(
				'kind' => 'datetime',
				'when' => array( 'event_status', array( 'EventRescheduled' ) ),
			),
			'description'         => array(
				'kind'     => 'textarea',
				'fallback' => 'description',
			),
			'image'               => array(
				'kind'     => 'url',
				'fallback' => 'image',
			),
			'price'               => array( 'kind' => 'number' ),
			'currency'            => array( 'kind' => 'text' ),
			'availability'        => array(
				'kind'    => 'select',
				'options' => array( 'InStock', 'SoldOut', 'PreOrder' ),
			),
			'offer_url'           => array(
				'kind'     => 'url',
				'fallback' => 'url',
			),
			'valid_from'          => array( 'kind' => 'datetime' ),
			'performer'           => array( 'kind' => 'text' ),
			'organizer'           => array( 'kind' => 'text' ),
			'organizer_url'       => array( 'kind' => 'url' ),
		),
		'Recipe'              => array(
			'name'         => array(
				'kind'     => 'text',
				'required' => true,
				'fallback' => 'title',
			),
			'image'        => array(
				'kind'     => 'url',
				'required' => true,
				'fallback' => 'image',
			),
			'description'  => array(
				'kind'     => 'textarea',
				'fallback' => 'description',
			),
			'author'       => array( 'kind' => 'text' ),
			'ingredients'  => array( 'kind' => 'lines' ),
			'instructions' => array( 'kind' => 'lines' ),
			'prep_minutes' => array( 'kind' => 'number' ),
			'cook_minutes' => array( 'kind' => 'number' ),
			'yield'        => array( 'kind' => 'text' ),
			'calories'     => array( 'kind' => 'text' ),
			'category'     => array( 'kind' => 'text' ),
			'cuisine'      => array( 'kind' => 'text' ),
			'keywords'     => array( 'kind' => 'text' ),
		),
		'Course'              => array(
			'name'           => array(
				'kind'     => 'text',
				'required' => true,
				'fallback' => 'title',
			),
			'description'    => array(
				'kind'     => 'textarea',
				'required' => true,
				'fallback' => 'description',
			),
			'provider'       => array(
				'kind'     => 'text',
				'fallback' => 'site_name',
			),
			'provider_url'   => array(
				'kind'     => 'url',
				'fallback' => 'home',
			),
			'course_mode'    => array( 'kind' => 'text' ),
			'duration_hours' => array( 'kind' => 'number' ),
			'start_date'     => array( 'kind' => 'date' ),
			'end_date'       => array( 'kind' => 'date' ),
			'location'       => array( 'kind' => 'text' ),
			'price'          => array( 'kind' => 'number' ),
			'currency'       => array( 'kind' => 'text' ),
		),
		'JobPosting'          => array(
			'title'           => array(
				'kind'     => 'text',
				'required' => true,
				'fallback' => 'title',
			),
			'description'     => array(
				'kind'     => 'textarea',
				'required' => true,
				'fallback' => 'content',
			),
			'date_posted'     => array(
				'kind'     => 'date',
				'required' => true,
				'fallback' => 'published',
			),
			'valid_through'   => array( 'kind' => 'date' ),
			'hiring_org'      => array(
				'kind'     => 'text',
				'required' => true,
				'fallback' => 'site_name',
			),
			'hiring_url'      => array(
				'kind'     => 'url',
				'fallback' => 'home',
			),
			'remote'          => array( 'kind' => 'toggle' ),
			'country'         => array(
				'kind'     => 'text',
				'required' => true,
			),
			'locality'        => array(
				'kind'     => 'text',
				'required' => true,
				'unless'   => 'remote',
			),
			'street'          => array(
				'kind'   => 'text',
				'unless' => 'remote',
			),
			'region'          => array(
				'kind'   => 'text',
				'unless' => 'remote',
			),
			'postal_code'     => array(
				'kind'   => 'text',
				'unless' => 'remote',
			),
			'employment_type' => array(
				'kind'    => 'select',
				'options' => array( 'FULL_TIME', 'PART_TIME', 'CONTRACTOR', 'TEMPORARY', 'INTERN', 'VOLUNTEER', 'PER_DIEM', 'OTHER' ),
			),
			'salary'          => array( 'kind' => 'number' ),
			'currency'        => array( 'kind' => 'text' ),
			'salary_unit'     => array(
				'kind'    => 'select',
				'default' => 'MONTH',
				'options' => array( 'HOUR', 'DAY', 'WEEK', 'MONTH', 'YEAR' ),
			),
			'direct_apply'    => array( 'kind' => 'toggle' ),
		),
		'SoftwareApplication' => array(
			'name'        => array(
				'kind'     => 'text',
				'required' => true,
				'fallback' => 'title',
			),
			'price'       => array(
				'kind'     => 'number',
				'required' => true,
			),
			'currency'    => array( 'kind' => 'text' ),
			'rating'      => array(
				'kind'     => 'number',
				'required' => true,
			),
			'author'      => array(
				'kind'     => 'text',
				'required' => true,
			),
			'os'          => array( 'kind' => 'text' ),
			'category'    => array(
				'kind'    => 'select',
				'options' => array(
					'BusinessApplication',
					'BrowserApplication',
					'CommunicationApplication',
					'DesignApplication',
					'DesktopEnhancementApplication',
					'DeveloperApplication',
					'DriverApplication',
					'EducationalApplication',
					'EntertainmentApplication',
					'FinanceApplication',
					'GameApplication',
					'HealthApplication',
					'HomeApplication',
					'LifestyleApplication',
					'MultimediaApplication',
					'ReferenceApplication',
					'SecurityApplication',
					'ShoppingApplication',
					'SocialNetworkingApplication',
					'SportsApplication',
					'TravelApplication',
					'UtilitiesApplication',
				),
			),
			'description' => array(
				'kind'     => 'textarea',
				'fallback' => 'description',
			),
		),
		'Service'             => array(
			'name'              => array(
				'kind'     => 'text',
				'required' => true,
				'fallback' => 'title',
			),
			'service_type'      => array( 'kind' => 'text' ),
			'description'       => array(
				'kind'     => 'textarea',
				'fallback' => 'description',
			),
			'image'             => array(
				'kind'     => 'url',
				'fallback' => 'image',
			),
			'area_served'       => array( 'kind' => 'text' ),
			'provider_mobility' => array( 'kind' => 'text' ),
			'slogan'            => array( 'kind' => 'text' ),
		),
		'Review'              => array(
			'item_name'      => array(
				'kind'     => 'text',
				'required' => true,
				'fallback' => 'title',
			),
			// The types Google shows review stars for.
			'item_type'      => array(
				'kind'     => 'select',
				'required' => true,
				'options'  => array(
					'Book',
					'Course',
					'CreativeWorkSeason',
					'CreativeWorkSeries',
					'Episode',
					'Event',
					'Game',
					'LocalBusiness',
					'MediaObject',
					'Movie',
					'MusicPlaylist',
					'MusicRecording',
					'Organization',
					'Product',
					'Recipe',
					'SoftwareApplication',
				),
			),
			'rating'         => array(
				'kind'     => 'number',
				'required' => true,
			),
			'best_rating'    => array( 'kind' => 'number' ),
			'author'         => array(
				'kind'     => 'text',
				'required' => true,
			),
			'review_body'    => array(
				'kind'     => 'textarea',
				'fallback' => 'description',
			),
			'date_published' => array(
				'kind'     => 'date',
				'fallback' => 'published',
			),
			'positive_notes' => array( 'kind' => 'lines' ),
			'negative_notes' => array( 'kind' => 'lines' ),
		),
		'VideoObject'         => array(
			'name'        => array(
				'kind'     => 'text',
				'required' => true,
				'fallback' => 'title',
			),
			'url'         => array(
				'kind'     => 'url',
				'required' => true,
				'fallback' => 'video',
			),
			'thumbnail'   => array(
				'kind'     => 'url',
				'required' => true,
				'fallback' => 'video_thumbnail',
			),
			'upload_date' => array(
				'kind'     => 'datetime',
				'required' => true,
				'fallback' => 'published',
			),
			'description' => array(
				'kind'     => 'textarea',
				'fallback' => 'description',
			),
			'duration'    => array( 'kind' => 'text' ),
		),
	);

	/**
	 * @param array<string,mixed> $data    Structured fields stored in `_now_open_seo_schema_data`.
	 * @param array<string,mixed> $context Page values: `home`, `url`, `title`, `description`, `image`, `published`,
	 *                                     `site_name`, `publisher_name`, `publisher_type`, `timezone`, `now`,
	 *                                     `content` (HTML, job postings) and `videos` (detected, video pages).
	 * @return array<string,mixed>|null Null while a required value is missing.
	 */
	public static function build( string $type, array $data, array $context ): ?array {
		if ( ! isset( self::FIELDS[ $type ] ) ) {
			return null;
		}
		[ $values, $missing ] = self::resolve( $type, $data, $context );
		if ( $missing ) {
			return null;
		}
		$id = Entities::id( (string) $context['url'], strtolower( $type ) );

		return match ( $type ) {
			'Event'               => self::event( $id, $values, $context ),
			'Recipe'              => self::recipe( $id, $values, $context ),
			'Course'              => self::course( $id, $values ),
			'JobPosting'          => self::job( $id, $values ),
			'SoftwareApplication' => self::software( $id, $values ),
			'Service'             => self::service( $id, $values, $context ),
			'Review'              => self::review( $id, $values ),
			'VideoObject'         => self::video( $id, $values, $context ),
			'LocalBusiness'       => self::local_business( $id, $values, $context ),
		};
	}

	/**
	 * Fields that keep the type off the page: empty, unusable or, for a closed job
	 * and a review of the site's own business, not allowed.
	 *
	 * @param array<string,mixed> $data    Structured fields.
	 * @param array<string,mixed> $context As for build().
	 * @return string[] Field keys.
	 */
	public static function missing( string $type, array $data, array $context ): array {
		return isset( self::FIELDS[ $type ] ) ? self::resolve( $type, $data, $context )[1] : array();
	}

	/**
	 * @param array<string,mixed> $data
	 * @param array<string,mixed> $ctx
	 * @return array{0:array<string,mixed>,1:string[]} Usable value or null of every field, and the fields that block the node.
	 */
	private static function resolve( string $type, array $data, array $ctx ): array {
		$values = array();
		foreach ( self::FIELDS[ $type ] as $key => $field ) {
			$value    = self::value( $field, $data[ $key ] ?? null, $ctx );
			$fallback = $field['fallback'] ?? '';
			if ( 'content' === $fallback ) {
				// Google wants the full job description as HTML.
				$value = null === $value
					? self::html( (string) ( $ctx['content'] ?? '' ) )
					: '<p>' . implode( '</p><p>', array_map( 'htmlspecialchars', self::lines( $value ) ) ) . '</p>';
			} elseif ( null === $value && '' !== $fallback ) {
				$value = self::value( $field, $ctx[ $fallback ] ?? null, $ctx );
			}
			$values[ $key ] = $value;
		}

		if ( 'VideoObject' === $type ) {
			$video               = self::video_source( $values['url'], $ctx );
			$values['url']       = $video['content'] ?? $video['player'] ?? null;
			$values['thumbnail'] = $values['thumbnail'] ?? $video['thumbnail'] ?? Url::http( $ctx['image'] ?? null );
			$values['video']     = $video;
		}
		if ( ( $values['price'] ?? 0 ) < 0 ) {
			$values['price'] = null;
		}
		if ( array_key_exists( 'rating', $values ) ) {
			$best = ( $values['best_rating'] ?? 0 ) > 0 ? $values['best_rating'] : 5;
			if ( $values['rating'] < 1 || $values['rating'] > $best ) {
				$values['rating'] = null;
			}
			$values['best_rating'] = $best;
		}

		$missing = array();
		foreach ( self::FIELDS[ $type ] as $key => $field ) {
			if ( ! empty( $field['required'] ) && null === $values[ $key ] && ! ( isset( $field['unless'] ) && $values[ $field['unless'] ] ) ) {
				$missing[] = $key;
			}
		}
		if ( 'JobPosting' === $type && null !== $values['valid_through'] ) {
			$closes = $values['valid_through'];
			$closes = new \DateTimeImmutable( str_contains( $closes, 'T' ) ? $closes : $closes . 'T23:59:59', self::timezone( $ctx ) );
			if ( $closes->getTimestamp() < ( $ctx['now'] ?? time() ) ) {
				$missing[] = 'valid_through';
			}
		}
		// Google ignores a business reviewing itself.
		if ( 'Review' === $type && null !== $values['item_name'] && in_array( $values['item_type'], array( 'Organization', 'LocalBusiness' ), true ) ) {
			foreach ( array( $ctx['site_name'] ?? '', $ctx['publisher_name'] ?? '' ) as $own ) {
				if ( 0 === strcasecmp( trim( (string) $own ), $values['item_name'] ) ) {
					$missing[] = 'item_type';
					break;
				}
			}
		}

		return array( $values, $missing );
	}

	/**
	 * @param array<string,mixed> $field One entry of FIELDS.
	 * @param array<string,mixed> $ctx
	 */
	private static function value( array $field, mixed $raw, array $ctx ): mixed {
		if ( 'toggle' === $field['kind'] ) {
			return filter_var( $raw, FILTER_VALIDATE_BOOLEAN ) ? true : null;
		}
		if ( 'lines' === $field['kind'] ) {
			return self::lines( $raw ) ?: null;
		}
		$text = Text::clean( $raw );
		if ( null === $text ) {
			return $field['default'] ?? null;
		}

		return match ( $field['kind'] ) {
			'url'              => Url::http( $text ),
			'number'           => is_numeric( $text ) ? $text + 0 : null,
			'date', 'datetime' => self::date( $text, $field['kind'], $ctx ),
			'select'           => in_array( $text, $field['options'], true ) ? $text : ( $field['default'] ?? null ),
			default            => $text,
		};
	}

	/**
	 * A time typed without an offset is meant in the site's time zone.
	 *
	 * @param array<string,mixed> $ctx
	 */
	private static function date( string $text, string $kind, array $ctx ): ?string {
		$value = SeoOverrides::valid_date( $text );
		if ( null === $value ) {
			return null;
		}
		$value = str_replace( ' ', 'T', $value );
		if ( 'datetime' === $kind && 1 === preg_match( '/T\d{2}:\d{2}(:\d{2})?$/', $value ) ) {
			$value .= ( new \DateTimeImmutable( $value, self::timezone( $ctx ) ) )->format( 'P' );
		}

		return $value;
	}

	/**
	 * @param array<string,mixed> $ctx
	 */
	private static function timezone( array $ctx ): \DateTimeZone {
		return new \DateTimeZone( (string) ( $ctx['timezone'] ?? 'UTC' ) );
	}

	/**
	 * HTML reduced to the tags a job description may use, or null without text.
	 */
	private static function html( string $html ): ?string {
		$html = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>|<!--.*?-->#is', '', $html ) ?? '';
		if ( '' === Text::plain( $html ) ) {
			return null;
		}
		$html = strip_tags( $html, array( 'p', 'br', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'strong', 'em', 'b', 'i' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Domain code runs without WordPress.

		return trim( preg_replace( '#<([a-z0-9]+)\b[^>]*?(/?)>#i', '<$1$2>', $html ) ?? '' );
	}

	/**
	 * The video a page is about: the given address, else the first video on the page.
	 *
	 * @param array<string,mixed> $ctx
	 * @return array{thumbnail:?string,content:?string,player:?string}|null
	 */
	private static function video_source( ?string $url, array $ctx ): ?array {
		$found = $ctx['videos'] ?? array();
		if ( null === $url ) {
			return $found[0] ?? null;
		}
		// Watch pages such as YouTube links become their player address.
		$video = PageMedia::videos( '<p>' . $url . '</p>', (string) $ctx['home'] )[0] ?? null;
		if ( null === $video ) {
			$is_file = 1 === preg_match( '~\.(?:mp4|m4v|webm|ogv|ogg|mov|m3u8)(?:[?#]|$)~i', $url );
			$video   = array(
				'thumbnail' => null,
				'content'   => $is_file ? $url : null,
				'player'    => $is_file ? null : $url,
			);
		}
		foreach ( $found as $detected ) {
			if ( ( $detected['content'] ?? $detected['player'] ) === ( $video['content'] ?? $video['player'] ) ) {
				$video['thumbnail'] = $detected['thumbnail'] ?? $video['thumbnail'];
				break;
			}
		}

		return $video;
	}

	/**
	 * @param array<string,mixed> $v
	 * @param array<string,mixed> $ctx
	 * @return array<string,mixed>
	 */
	private static function event( string $id, array $v, array $ctx ): array {
		$place  = array(
			'@type'   => 'Place',
			'name'    => $v['location_name'],
			'address' => array(
				'@type'         => 'PostalAddress',
				'streetAddress' => $v['location_address'],
			),
		);
		$online = 'MixedEventAttendanceMode' === $v['attendance_mode'] && null !== $v['location_url'];

		return array(
			'@type'               => 'Event',
			'@id'                 => $id,
			'name'                => $v['name'],
			'description'         => $v['description'],
			'image'               => $v['image'],
			'url'                 => $ctx['url'],
			'startDate'           => $v['start_date'],
			'endDate'             => $v['end_date'],
			'previousStartDate'   => 'EventRescheduled' === $v['event_status'] ? $v['previous_start_date'] : null,
			'eventStatus'         => 'https://schema.org/' . $v['event_status'],
			'eventAttendanceMode' => 'https://schema.org/' . ( $online ? 'MixedEventAttendanceMode' : 'OfflineEventAttendanceMode' ),
			'location'            => $online ? array(
				$place,
				array(
					'@type' => 'VirtualLocation',
					'url'   => $v['location_url'],
				),
			) : $place,
			'offers'              => null === $v['price'] ? null : array(
				'@type'         => 'Offer',
				'url'           => $v['offer_url'],
				'price'         => $v['price'],
				'priceCurrency' => self::currency( $v['currency'] ),
				'availability'  => null === $v['availability'] ? null : 'https://schema.org/' . $v['availability'],
				'validFrom'     => $v['valid_from'],
			),
			'performer'           => null === $v['performer'] ? null : array(
				'@type' => 'Person',
				'name'  => $v['performer'],
			),
			'organizer'           => null === $v['organizer'] ? null : array(
				'@type' => 'Organization',
				'name'  => $v['organizer'],
				'url'   => $v['organizer_url'],
			),
		);
	}

	/**
	 * @param array<string,mixed> $v
	 * @param array<string,mixed> $ctx
	 * @return array<string,mixed>
	 */
	private static function recipe( string $id, array $v, array $ctx ): array {
		$prep  = null !== $v['prep_minutes'] && $v['prep_minutes'] >= 0 ? (int) $v['prep_minutes'] : null;
		$cook  = null !== $v['cook_minutes'] && $v['cook_minutes'] >= 0 ? (int) $v['cook_minutes'] : null;
		$total = (int) $prep + (int) $cook;

		return array(
			'@type'              => 'Recipe',
			'@id'                => $id,
			'name'               => $v['name'],
			'description'        => $v['description'],
			'image'              => $v['image'],
			'datePublished'      => $ctx['published'] ?? null,
			'prepTime'           => null !== $prep ? "PT{$prep}M" : null,
			'cookTime'           => null !== $cook ? "PT{$cook}M" : null,
			'totalTime'          => $total > 0 ? "PT{$total}M" : null,
			'recipeYield'        => $v['yield'],
			'recipeCategory'     => $v['category'],
			'recipeCuisine'      => $v['cuisine'],
			'keywords'           => $v['keywords'],
			'author'             => null === $v['author'] ? null : array(
				'@type' => 'Person',
				'name'  => $v['author'],
			),
			'recipeIngredient'   => $v['ingredients'],
			'recipeInstructions' => null === $v['instructions'] ? null : array_map(
				static fn( string $step ): array => array(
					'@type' => 'HowToStep',
					'text'  => $step,
				),
				$v['instructions']
			),
			// Google reads calories per serving, which needs the number of servings.
			'nutrition'          => null === $v['calories'] || null === $v['yield'] ? null : array(
				'@type'    => 'NutritionInformation',
				'calories' => $v['calories'],
			),
		);
	}

	/**
	 * @param array<string,mixed> $v
	 * @return array<string,mixed>
	 */
	private static function course( string $id, array $v ): array {
		$hours = null !== $v['duration_hours'] && $v['duration_hours'] >= 1 ? (int) $v['duration_hours'] : null;

		return array(
			'@type'             => 'Course',
			'@id'               => $id,
			'name'              => $v['name'],
			'description'       => $v['description'],
			'provider'          => null === $v['provider'] ? null : array(
				'@type' => 'Organization',
				'name'  => $v['provider'],
				'url'   => $v['provider_url'],
			),
			'offers'            => null === $v['price'] ? null : array(
				'@type'         => 'Offer',
				'category'      => $v['price'] > 0 ? 'Paid' : 'Free',
				'price'         => $v['price'],
				'priceCurrency' => self::currency( $v['currency'] ),
			),
			'hasCourseInstance' => null === $v['course_mode'] && null === $hours ? null : array(
				'@type'          => 'CourseInstance',
				'courseMode'     => $v['course_mode'],
				'courseWorkload' => null !== $hours ? "PT{$hours}H" : null,
				'startDate'      => $v['start_date'],
				'endDate'        => $v['end_date'],
				'location'       => $v['location'],
			),
		);
	}

	/**
	 * @param array<string,mixed> $v
	 * @return array<string,mixed>
	 */
	private static function job( string $id, array $v ): array {
		$remote   = (bool) $v['remote'];
		$currency = self::currency( $v['currency'] );

		return array(
			'@type'                         => 'JobPosting',
			'@id'                           => $id,
			'title'                         => $v['title'],
			'description'                   => $v['description'],
			'datePosted'                    => $v['date_posted'],
			'validThrough'                  => $v['valid_through'],
			'employmentType'                => $v['employment_type'],
			'directApply'                   => $v['direct_apply'],
			'hiringOrganization'            => array(
				'@type'  => 'Organization',
				'name'   => $v['hiring_org'],
				'sameAs' => $v['hiring_url'],
			),
			'jobLocation'                   => $remote ? null : array(
				'@type'   => 'Place',
				'address' => Entities::address( $v ),
			),
			'jobLocationType'               => $remote ? 'TELECOMMUTE' : null,
			'applicantLocationRequirements' => $remote ? array(
				'@type' => 'Country',
				'name'  => $v['country'],
			) : null,
			'baseSalary'                    => null === $v['salary'] || null === $currency ? null : array(
				'@type'    => 'MonetaryAmount',
				'currency' => $currency,
				'value'    => array(
					'@type'    => 'QuantitativeValue',
					'value'    => $v['salary'],
					'unitText' => $v['salary_unit'],
				),
			),
		);
	}

	/**
	 * @param array<string,mixed> $v
	 * @return array<string,mixed>
	 */
	private static function software( string $id, array $v ): array {
		return array(
			'@type'               => 'SoftwareApplication',
			'@id'                 => $id,
			'name'                => $v['name'],
			'description'         => $v['description'],
			'operatingSystem'     => $v['os'],
			'applicationCategory' => $v['category'],
			'offers'              => array(
				'@type'         => 'Offer',
				'price'         => $v['price'],
				'priceCurrency' => self::currency( $v['currency'] ),
			),
			'review'              => array(
				'@type'        => 'Review',
				'reviewRating' => self::rating( $v ),
				'author'       => array(
					'@type' => 'Person',
					'name'  => $v['author'],
				),
			),
		);
	}

	/**
	 * @param array<string,mixed> $v
	 * @param array<string,mixed> $ctx
	 * @return array<string,mixed>
	 */
	private static function service( string $id, array $v, array $ctx ): array {
		return array(
			'@type'            => 'Service',
			'@id'              => $id,
			'name'             => $v['name'],
			'serviceType'      => $v['service_type'],
			'description'      => $v['description'],
			'image'            => $v['image'],
			'areaServed'       => $v['area_served'],
			'providerMobility' => $v['provider_mobility'],
			'slogan'           => $v['slogan'],
			'provider'         => Entities::ref( (string) $ctx['home'], 'organization' ),
		);
	}

	/**
	 * @param array<string,mixed> $v
	 * @return array<string,mixed>
	 */
	private static function review( string $id, array $v ): array {
		return array(
			'@type'         => 'Review',
			'@id'           => $id,
			'itemReviewed'  => array(
				'@type' => $v['item_type'],
				'name'  => $v['item_name'],
			),
			'reviewRating'  => self::rating( $v ),
			'author'        => array(
				'@type' => 'Person',
				'name'  => $v['author'],
			),
			'reviewBody'    => $v['review_body'],
			'datePublished' => $v['date_published'],
			'positiveNotes' => null === $v['positive_notes'] ? null : self::note_list( $v['positive_notes'] ),
			'negativeNotes' => null === $v['negative_notes'] ? null : self::note_list( $v['negative_notes'] ),
		);
	}

	/**
	 * @param array<string,mixed> $v
	 * @param array<string,mixed> $ctx
	 * @return array<string,mixed>
	 */
	private static function video( string $id, array $v, array $ctx ): array {
		return array(
			'@type'        => 'VideoObject',
			'@id'          => $id,
			'name'         => $v['name'],
			'description'  => $v['description'] ?? $v['name'],
			'thumbnailUrl' => $v['thumbnail'],
			'uploadDate'   => $v['upload_date'],
			'duration'     => self::iso_duration( $v['duration'] ?? '' ),
			'contentUrl'   => $v['video']['content'],
			'embedUrl'     => $v['video']['player'],
			'publisher'    => Entities::ref( (string) $ctx['home'], 'organization' ),
		);
	}

	/**
	 * @param array<string,mixed> $v
	 * @param array<string,mixed> $ctx
	 * @return array<string,mixed>
	 */
	private static function local_business( string $id, array $v, array $ctx ): array {
		$node = array(
			'@type'                     => $v['subtype'],
			'@id'                       => $id,
			'name'                      => $v['name'],
			'image'                     => $v['image'],
			'url'                       => $ctx['url'],
			'telephone'                 => $v['phone'],
			'priceRange'                => $v['price_range'],
			'address'                   => Entities::address( $v ),
			'openingHoursSpecification' => array_merge( array(), ...array_filter( array_map( OpeningHours::parse( ... ), $v['opening_hours'] ?? array() ) ) ),
			// A person cannot be the parent organization.
			'parentOrganization'        => 'Person' === ( $ctx['publisher_type'] ?? '' ) ? null : Entities::ref( (string) $ctx['home'], 'organization' ),
		);
		$lat  = $v['latitude'];
		$lon  = $v['longitude'];
		if ( null !== $lat && null !== $lon && abs( $lat ) <= 90 && abs( $lon ) <= 180 ) {
			$node['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $lat,
				'longitude' => (float) $lon,
			);
		}
		if ( in_array( $v['subtype'], self::FOOD_TYPES, true ) ) {
			$node['servesCuisine']       = $v['cuisine'];
			$node['menu']                = $v['menu'];
			$node['acceptsReservations'] = self::reservations( $v['accepts_reservations'] );
		}

		return $node;
	}

	public static function reservations( ?string $raw ): bool|string|null {
		if ( null === $raw ) {
			return null;
		}
		$lower = strtolower( trim( $raw ) );
		if ( in_array( $lower, array( 'yes', 'true', '1' ), true ) ) {
			return true;
		}
		if ( in_array( $lower, array( 'no', 'false', '0' ), true ) ) {
			return false;
		}

		return Url::http( $raw );
	}

	/**
	 * Converts `HH:MM:SS` or `MM:SS` into ISO 8601 duration with numeric guards.
	 */
	public static function iso_duration( string $raw ): ?string {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return null;
		}
		if ( 1 === preg_match( '/^P(?:\d+D)?T(?=\d)(\d+H)?(\d+M)?(\d+S)?$/i', $raw ) ) {
			return strtoupper( $raw );
		}
		$parts = explode( ':', $raw );
		foreach ( $parts as $part ) {
			if ( ! ctype_digit( $part ) ) {
				return null;
			}
		}
		if ( 3 === count( $parts ) ) {
			$minutes = (int) $parts[0] * 60 + (int) $parts[1];
			$seconds = (int) $parts[2];

			return "PT{$minutes}M{$seconds}S";
		}
		if ( 2 === count( $parts ) ) {
			$minutes = (int) $parts[0];
			$seconds = (int) $parts[1];

			return "PT{$minutes}M{$seconds}S";
		}

		return null;
	}

	private static function currency( ?string $raw ): ?string {
		return null !== $raw && 1 === preg_match( '/^[A-Za-z]{3}$/', $raw ) ? strtoupper( $raw ) : null;
	}

	/**
	 * @param array<string,mixed> $v Resolved values with `rating` and `best_rating`.
	 * @return array<string,mixed>
	 */
	private static function rating( array $v ): array {
		return array(
			'@type'       => 'Rating',
			'ratingValue' => (float) $v['rating'],
			'bestRating'  => (float) $v['best_rating'],
			'worstRating' => 1,
		);
	}

	/**
	 * @param string[] $notes
	 * @return array<string,mixed>
	 */
	private static function note_list( array $notes ): array {
		return array(
			'@type'           => 'ItemList',
			'itemListElement' => array_map(
				static fn( string $text, int $index ): array => array(
					'@type'    => 'ListItem',
					'position' => $index + 1,
					'name'     => $text,
				),
				$notes,
				array_keys( $notes )
			),
		);
	}

	/**
	 * @return string[]
	 */
	private static function lines( mixed $value ): array {
		if ( is_array( $value ) ) {
			return array_values( array_filter( array_map( 'trim', array_map( 'strval', $value ) ), 'strlen' ) );
		}
		if ( ! is_string( $value ) ) {
			return array();
		}

		return array_values( array_filter( array_map( 'trim', preg_split( '/\r?\n/', $value ) ?: array() ), 'strlen' ) );
	}
}
