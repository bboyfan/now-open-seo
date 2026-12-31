<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Domain\Schema\ExpandedEntities;
use NowOpenSeo\Integration\AiSuggester;

defined( 'ABSPATH' ) || exit;

/**
 * Loads one shared panel component into the block editor sidebar, the classic
 * editor and the term edit screen.
 */
final class EditorPanel {

	private const FIELD = 'now_open_seo';
	private const NONCE = 'now_open_seo_nonce';

	private static bool $enqueued = false;

	public static function register(): void {
		add_action( 'enqueue_block_editor_assets', array( self::class, 'block_editor' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'classic_assets' ) );
		add_action( 'add_meta_boxes', array( self::class, 'meta_box' ) );
		add_action( 'save_post', array( self::class, 'save_post' ) );
		add_action( 'edited_term', array( self::class, 'save_term' ) );
		add_action( 'admin_init', array( self::class, 'term_fields' ) );
	}

	public static function classic_assets( string $hook ): void {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && ! $screen->is_block_editor() && isset( ContentTypes::post_types()[ $screen->post_type ] ) ) {
			self::enqueue();
		} elseif ( 'term.php' === $hook && isset( ContentTypes::taxonomies()[ $screen->taxonomy ] ) ) {
			self::enqueue();
		}
	}

	public static function block_editor(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base || ! isset( ContentTypes::post_types()[ $screen->post_type ] ) ) {
			return;
		}
		self::enqueue();
		wp_enqueue_script( 'now-open-seo-block-editor', plugins_url( 'assets/block-editor.js', NOW_OPEN_SEO_FILE ), array( 'now-open-seo-panel', 'wp-plugins', 'wp-editor', 'wp-data' ), NOW_OPEN_SEO_VERSION, true );
		wp_set_script_translations( 'now-open-seo-block-editor', 'now-open-seo', dirname( NOW_OPEN_SEO_FILE ) . '/languages' );
	}

	public static function meta_box( string $post_type ): void {
		if ( ! isset( ContentTypes::post_types()[ $post_type ] ) ) {
			return;
		}
		add_meta_box(
			'now-open-seo',
			__( 'Search and sharing (SEO)', 'now-open-seo' ),
			static fn( \WP_Post $post ) => self::mount( 'post', $post->ID ),
			$post_type,
			'normal',
			'default',
			// The block editor shows the sidebar instead.
			array( '__back_compat_meta_box' => true )
		);
	}

	public static function term_fields(): void {
		foreach ( array_keys( ContentTypes::taxonomies() ) as $taxonomy ) {
			add_action(
				$taxonomy . '_edit_form_fields',
				static function ( \WP_Term $term ): void {
					echo '<tr class="form-field"><th scope="row">' . esc_html__( 'Search and sharing (SEO)', 'now-open-seo' ) . '</th><td>';
					self::mount( 'term', $term->term_id );
					echo '</td></tr>';
				},
				20
			);
		}
	}

	public static function save_post( int $post_id ): void {
		if ( ! wp_is_post_autosave( $post_id ) && ! wp_is_post_revision( $post_id ) && current_user_can( 'edit_post', $post_id ) ) {
			self::save( 'post', $post_id );
		}
	}

	public static function save_term( int $term_id ): void {
		if ( current_user_can( 'edit_term', $term_id ) ) {
			self::save( 'term', $term_id );
		}
	}

	private static function save( string $type, int $id ): void {
		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ?? '' ) );
		// The nonce names the object, so saving one post never writes to another one saved by a hook.
		if ( ! wp_verify_nonce( $nonce, self::nonce_action( $type, $id ) ) || ! isset( $_POST[ self::FIELD ] ) || ! is_string( $_POST[ self::FIELD ] ) ) {
			return;
		}
		// Text sanitizers would alter JSON strings, including encoded URLs and schema values.
		$values = json_decode( wp_unslash( $_POST[ self::FIELD ] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Check field types here, then SeoMetaStore allowlists and sanitizes each field before storage.
		if ( ! is_array( $values ) || array_is_list( $values ) ) {
			return;
		}
		$values = array_filter( $values, static fn( mixed $value ): bool => is_scalar( $value ) || null === $value );
		SeoMetaStore::save( $type, $id, $values );
	}

	private static function mount( string $type, int $id ): void {
		self::enqueue();
		wp_nonce_field( self::nonce_action( $type, $id ), self::NONCE, false );
		$values = wp_json_encode( (object) SeoMetaStore::get( $type, $id )->to_array() );
		if ( ! is_string( $values ) ) {
			$values = '{}';
		}
		printf(
			'<input type="hidden" name="%1$s" value="%2$s" /><div class="now-open-seo-panel" data-type="%3$s" data-id="%4$d"></div>',
			esc_attr( self::FIELD ),
			// esc_attr() keeps entities such as &quot; as they are, which would break the JSON.
			htmlspecialchars( $values, ENT_QUOTES, 'UTF-8' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_attr( $type ),
			absint( $id )
		);
	}

	private static function nonce_action( string $type, int $id ): string {
		return "now_open_seo_{$type}_{$id}";
	}

	public static function enqueue(): void {
		if ( self::$enqueued ) {
			return;
		}
		self::$enqueued = true;
		wp_enqueue_media();
		Menu::enqueue_styles( array( 'wp-components' ) );
		wp_enqueue_script( 'now-open-seo-panel', plugins_url( 'assets/seo-panel.js', NOW_OPEN_SEO_FILE ), array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n' ), NOW_OPEN_SEO_VERSION, true );
		wp_set_script_translations( 'now-open-seo-panel', 'now-open-seo', dirname( NOW_OPEN_SEO_FILE ) . '/languages' );
		wp_add_inline_script(
			'now-open-seo-panel',
			'window.nowOpenSeoConfig = ' . wp_json_encode(
				array(
					'ai'            => AiSuggester::is_available(),
					'schemaTypes'   => SeoMetaStore::SCHEMA_TYPES,
					'schemaFields'  => self::schema_fields(),
					'siteName'      => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
					'siteHidden'    => ! get_option( 'blog_public' ),
					'siteIcon'      => get_site_icon_url( 64 ),
					'variables'     => TemplateField::variables( 'pt' ) + TemplateField::variables( 'pt', true ),
					'termVariables' => TemplateField::variables( 'tax' ) + TemplateField::variables( 'tax', true ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * The typed fields of each structured data type, in the editor's language.
	 *
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	private static function schema_fields(): array {
		$labels  = array(
			'accepts_reservations' => __( 'Accepts reservations', 'now-open-seo' ),
			'area_served'          => __( 'Area served', 'now-open-seo' ),
			'attendance_mode'      => __( 'How people attend', 'now-open-seo' ),
			'author'               => __( 'Author', 'now-open-seo' ),
			'availability'         => __( 'Tickets', 'now-open-seo' ),
			'best_rating'          => __( 'Highest possible rating', 'now-open-seo' ),
			'calories'             => __( 'Calories per serving', 'now-open-seo' ),
			'category'             => __( 'Category', 'now-open-seo' ),
			'cook_minutes'         => __( 'Cooking time (minutes)', 'now-open-seo' ),
			'country'              => __( 'Country', 'now-open-seo' ),
			'course_mode'          => __( 'How it is taught', 'now-open-seo' ),
			'cuisine'              => __( 'Cuisine', 'now-open-seo' ),
			'currency'             => __( 'Currency', 'now-open-seo' ),
			'date_posted'          => __( 'Date posted', 'now-open-seo' ),
			'date_published'       => __( 'Review date', 'now-open-seo' ),
			'description'          => __( 'Description', 'now-open-seo' ),
			'direct_apply'         => __( 'People can apply on this page', 'now-open-seo' ),
			'duration'             => __( 'Length', 'now-open-seo' ),
			'duration_hours'       => __( 'Hours of study', 'now-open-seo' ),
			'employment_type'      => __( 'Employment type', 'now-open-seo' ),
			'end_date'             => __( 'Ends', 'now-open-seo' ),
			'event_status'         => __( 'Event status', 'now-open-seo' ),
			'hiring_org'           => __( 'Employer', 'now-open-seo' ),
			'hiring_url'           => __( 'Employer website', 'now-open-seo' ),
			'image'                => __( 'Image URL', 'now-open-seo' ),
			'ingredients'          => __( 'Ingredients', 'now-open-seo' ),
			'instructions'         => __( 'Steps', 'now-open-seo' ),
			'item_name'            => __( 'Name of what is reviewed', 'now-open-seo' ),
			'item_type'            => __( 'What is reviewed', 'now-open-seo' ),
			'keywords'             => __( 'Keywords', 'now-open-seo' ),
			'latitude'             => __( 'Latitude', 'now-open-seo' ),
			'locality'             => __( 'City', 'now-open-seo' ),
			'location'             => __( 'Location', 'now-open-seo' ),
			'location_address'     => __( 'Venue address', 'now-open-seo' ),
			'location_name'        => __( 'Venue name', 'now-open-seo' ),
			'location_url'         => __( 'Online event link', 'now-open-seo' ),
			'longitude'            => __( 'Longitude', 'now-open-seo' ),
			'menu'                 => __( 'Menu URL', 'now-open-seo' ),
			'name'                 => __( 'Name', 'now-open-seo' ),
			'negative_notes'       => __( 'Disadvantages', 'now-open-seo' ),
			'offer_url'            => __( 'Ticket page', 'now-open-seo' ),
			'opening_hours'        => __( 'Opening hours', 'now-open-seo' ),
			'organizer'            => __( 'Organizer', 'now-open-seo' ),
			'organizer_url'        => __( 'Organizer website', 'now-open-seo' ),
			'os'                   => __( 'Operating system', 'now-open-seo' ),
			'performer'            => __( 'Performer', 'now-open-seo' ),
			'phone'                => __( 'Phone', 'now-open-seo' ),
			'positive_notes'       => __( 'Advantages', 'now-open-seo' ),
			'postal_code'          => __( 'Postal code', 'now-open-seo' ),
			'prep_minutes'         => __( 'Preparation time (minutes)', 'now-open-seo' ),
			'previous_start_date'  => __( 'Original start', 'now-open-seo' ),
			'price'                => __( 'Price', 'now-open-seo' ),
			'price_range'          => __( 'Price range', 'now-open-seo' ),
			'provider'             => __( 'Offered by', 'now-open-seo' ),
			'provider_mobility'    => __( 'Where the service is provided', 'now-open-seo' ),
			'provider_url'         => __( 'Provider website', 'now-open-seo' ),
			'rating'               => __( 'Rating', 'now-open-seo' ),
			'region'               => __( 'State or region', 'now-open-seo' ),
			'remote'               => __( 'Fully remote job', 'now-open-seo' ),
			'review_body'          => __( 'Review text', 'now-open-seo' ),
			'salary'               => __( 'Salary', 'now-open-seo' ),
			'salary_unit'          => __( 'Salary period', 'now-open-seo' ),
			'service_type'         => __( 'Kind of service', 'now-open-seo' ),
			'slogan'               => __( 'Slogan', 'now-open-seo' ),
			'start_date'           => __( 'Starts', 'now-open-seo' ),
			'street'               => __( 'Street address', 'now-open-seo' ),
			'subtype'              => __( 'Kind of business', 'now-open-seo' ),
			'thumbnail'            => __( 'Thumbnail URL', 'now-open-seo' ),
			'title'                => __( 'Job title', 'now-open-seo' ),
			'upload_date'          => __( 'Upload date', 'now-open-seo' ),
			'url'                  => __( 'Video URL', 'now-open-seo' ),
			'valid_from'           => __( 'Tickets on sale from', 'now-open-seo' ),
			'valid_through'        => __( 'Apply before', 'now-open-seo' ),
			'yield'                => __( 'Servings', 'now-open-seo' ),
		);
		$own     = array(
			'LocalBusiness'       => array( 'name' => __( 'Business name', 'now-open-seo' ) ),
			'Event'               => array( 'name' => __( 'Event name', 'now-open-seo' ) ),
			'Recipe'              => array( 'name' => __( 'Dish name', 'now-open-seo' ) ),
			'Course'              => array( 'name' => __( 'Course name', 'now-open-seo' ) ),
			'SoftwareApplication' => array(
				'name'   => __( 'App name', 'now-open-seo' ),
				'author' => __( 'Reviewer name', 'now-open-seo' ),
			),
			'Service'             => array( 'name' => __( 'Service name', 'now-open-seo' ) ),
			'Review'              => array( 'author' => __( 'Reviewer name', 'now-open-seo' ) ),
			'VideoObject'         => array( 'name' => __( 'Video title', 'now-open-seo' ) ),
		);
		$date    = __( 'Times are in the site’s time zone.', 'now-open-seo' );
		$lines   = __( 'One per line.', 'now-open-seo' );
		$hints   = array(
			'accepts_reservations' => __( 'Yes, No or a reservation URL.', 'now-open-seo' ),
			'country'              => __( 'Two letters, for example TW.', 'now-open-seo' ),
			'currency'             => __( 'Three letters, for example USD.', 'now-open-seo' ),
			'duration'             => __( 'Minutes and seconds, for example 5:30.', 'now-open-seo' ),
			'ingredients'          => $lines,
			'instructions'         => $lines,
			'item_type'            => __( 'Reviews of your own business are not added.', 'now-open-seo' ),
			'negative_notes'       => $lines,
			'opening_hours'        => __( 'One line per rule, for example Mo-Fr 09:00-12:00, 13:00-18:00', 'now-open-seo' ),
			'positive_notes'       => $lines,
			'rating'               => __( 'From 1 to 5, or up to the highest possible rating.', 'now-open-seo' ),
			'remote'               => __( 'Only when all of the work is done from home.', 'now-open-seo' ),
			'start_date'           => $date,
			'valid_through'        => __( 'The job is left out after this day.', 'now-open-seo' ),
		);
		$notes   = array(
			'title'           => __( 'Uses the page title if left empty.', 'now-open-seo' ),
			'description'     => __( 'Uses the SEO description if left empty.', 'now-open-seo' ),
			'image'           => __( 'Uses the share image, usually the featured image, if left empty.', 'now-open-seo' ),
			'content'         => __( 'Uses the page content if left empty.', 'now-open-seo' ),
			'published'       => __( 'Uses the publish date if left empty.', 'now-open-seo' ),
			'site_name'       => __( 'Uses the site name if left empty.', 'now-open-seo' ),
			'home'            => __( 'Uses the home page address if left empty.', 'now-open-seo' ),
			'url'             => __( 'Uses this page’s address if left empty.', 'now-open-seo' ),
			'video'           => __( 'Uses the first video on the page if left empty.', 'now-open-seo' ),
			'video_thumbnail' => __( 'Uses the video’s own picture or the share image if left empty.', 'now-open-seo' ),
		);
		$choices = array(
			'OfflineEventAttendanceMode'  => __( 'In person', 'now-open-seo' ),
			'MixedEventAttendanceMode'    => __( 'In person and online', 'now-open-seo' ),
			'EventScheduled'              => __( 'Scheduled', 'now-open-seo' ),
			'EventRescheduled'            => __( 'Rescheduled', 'now-open-seo' ),
			'EventPostponed'              => __( 'Postponed', 'now-open-seo' ),
			'EventCancelled'              => __( 'Cancelled', 'now-open-seo' ),
			'InStock'                     => __( 'Available', 'now-open-seo' ),
			'SoldOut'                     => __( 'Sold out', 'now-open-seo' ),
			'PreOrder'                    => __( 'Not on sale yet', 'now-open-seo' ),
			'FULL_TIME'                   => __( 'Full-time', 'now-open-seo' ),
			'PART_TIME'                   => __( 'Part-time', 'now-open-seo' ),
			'CONTRACTOR'                  => __( 'Contract', 'now-open-seo' ),
			'TEMPORARY'                   => __( 'Temporary', 'now-open-seo' ),
			'INTERN'                      => __( 'Internship', 'now-open-seo' ),
			'VOLUNTEER'                   => __( 'Volunteer', 'now-open-seo' ),
			'PER_DIEM'                    => __( 'Paid by the day', 'now-open-seo' ),
			'OTHER'                       => __( 'Other', 'now-open-seo' ),
			'HOUR'                        => __( 'Per hour', 'now-open-seo' ),
			'DAY'                         => __( 'Per day', 'now-open-seo' ),
			'WEEK'                        => __( 'Per week', 'now-open-seo' ),
			'MONTH'                       => __( 'Per month', 'now-open-seo' ),
			'YEAR'                        => __( 'Per year', 'now-open-seo' ),
			'Book'                        => __( 'Book', 'now-open-seo' ),
			'Course'                      => __( 'Course', 'now-open-seo' ),
			'CreativeWorkSeason'          => __( 'Season of a series', 'now-open-seo' ),
			'CreativeWorkSeries'          => __( 'Series', 'now-open-seo' ),
			'Episode'                     => __( 'Episode', 'now-open-seo' ),
			'Event'                       => __( 'Event', 'now-open-seo' ),
			'Game'                        => __( 'Game', 'now-open-seo' ),
			'LocalBusiness'               => __( 'Local business', 'now-open-seo' ),
			'MediaObject'                 => __( 'Video, audio or image', 'now-open-seo' ),
			'Movie'                       => __( 'Movie', 'now-open-seo' ),
			'MusicPlaylist'               => __( 'Playlist', 'now-open-seo' ),
			'MusicRecording'              => __( 'Song or recording', 'now-open-seo' ),
			'Organization'                => __( 'Organization', 'now-open-seo' ),
			'Product'                     => __( 'Product', 'now-open-seo' ),
			'Recipe'                      => __( 'Recipe', 'now-open-seo' ),
			'SoftwareApplication'         => __( 'Software or app', 'now-open-seo' ),
			'Store'                       => __( 'Store', 'now-open-seo' ),
			'Restaurant'                  => __( 'Restaurant', 'now-open-seo' ),
			'CafeOrCoffeeShop'            => __( 'Café or coffee shop', 'now-open-seo' ),
			'Bakery'                      => __( 'Bakery', 'now-open-seo' ),
			'BarOrPub'                    => __( 'Bar or pub', 'now-open-seo' ),
			'Brewery'                     => __( 'Brewery', 'now-open-seo' ),
			'FastFoodRestaurant'          => __( 'Fast food restaurant', 'now-open-seo' ),
			'IceCreamShop'                => __( 'Ice cream shop', 'now-open-seo' ),
			'Winery'                      => __( 'Winery', 'now-open-seo' ),
			'FoodEstablishment'           => __( 'Other food business', 'now-open-seo' ),
			'AutomotiveBusiness'          => __( 'Car business', 'now-open-seo' ),
			'ChildCare'                   => __( 'Child care', 'now-open-seo' ),
			'Dentist'                     => __( 'Dentist', 'now-open-seo' ),
			'EntertainmentBusiness'       => __( 'Entertainment', 'now-open-seo' ),
			'FinancialService'            => __( 'Financial service', 'now-open-seo' ),
			'HealthAndBeautyBusiness'     => __( 'Health and beauty', 'now-open-seo' ),
			'HomeAndConstructionBusiness' => __( 'Home and construction', 'now-open-seo' ),
			'LegalService'                => __( 'Legal service', 'now-open-seo' ),
			'LodgingBusiness'             => __( 'Lodging', 'now-open-seo' ),
			'MedicalBusiness'             => __( 'Medical business', 'now-open-seo' ),
			'ProfessionalService'         => __( 'Professional service', 'now-open-seo' ),
			'RealEstateAgent'             => __( 'Real estate agent', 'now-open-seo' ),
			'SportsActivityLocation'      => __( 'Sports venue', 'now-open-seo' ),
			'TravelAgency'                => __( 'Travel agency', 'now-open-seo' ),
			'BusinessApplication'         => __( 'Business', 'now-open-seo' ),
			'BrowserApplication'          => __( 'Browser', 'now-open-seo' ),
			'CommunicationApplication'    => __( 'Communication', 'now-open-seo' ),
			'DesignApplication'           => __( 'Design', 'now-open-seo' ),
			'DesktopEnhancementApplication' => __( 'Desktop enhancement', 'now-open-seo' ),
			'DeveloperApplication'        => __( 'Developer tool', 'now-open-seo' ),
			'DriverApplication'           => __( 'Driver', 'now-open-seo' ),
			'EducationalApplication'      => __( 'Education', 'now-open-seo' ),
			'EntertainmentApplication'    => __( 'Entertainment', 'now-open-seo' ),
			'FinanceApplication'          => __( 'Finance', 'now-open-seo' ),
			'GameApplication'             => __( 'Game', 'now-open-seo' ),
			'HealthApplication'           => __( 'Health', 'now-open-seo' ),
			'HomeApplication'             => __( 'Home', 'now-open-seo' ),
			'LifestyleApplication'        => __( 'Lifestyle', 'now-open-seo' ),
			'MultimediaApplication'       => __( 'Multimedia', 'now-open-seo' ),
			'ReferenceApplication'        => __( 'Reference', 'now-open-seo' ),
			'SecurityApplication'         => __( 'Security', 'now-open-seo' ),
			'ShoppingApplication'         => __( 'Shopping', 'now-open-seo' ),
			'SocialNetworkingApplication' => __( 'Social networking', 'now-open-seo' ),
			'SportsApplication'           => __( 'Sports', 'now-open-seo' ),
			'TravelApplication'           => __( 'Travel', 'now-open-seo' ),
			'UtilitiesApplication'        => __( 'Utilities', 'now-open-seo' ),
		);

		$types = array();
		foreach ( ExpandedEntities::FIELDS as $type => $fields ) {
			foreach ( $fields as $key => $field ) {
				$entry = array(
					'key'   => $key,
					'kind'  => $field['kind'],
					'label' => $own[ $type ][ $key ] ?? $labels[ $key ],
					'help'  => trim(
						( 'SoftwareApplication' === $type && 'price' === $key ? __( 'Enter 0 if it is free.', 'now-open-seo' ) : ( $hints[ $key ] ?? '' ) )
						. ' ' . ( $notes[ $field['fallback'] ?? '' ] ?? '' )
					),
				);
				if ( isset( $field['options'] ) ) {
					$entry['options'] = array_map(
						static fn( string $value ): array => array(
							'value' => $value,
							'label' => $choices[ $value ],
						),
						$field['options']
					);
					if ( ! isset( $field['default'] ) ) {
						array_unshift(
							$entry['options'],
							array(
								'value' => '',
								'label' => __( 'Choose…', 'now-open-seo' ),
							)
						);
					}
				}
				$types[ $type ][] = $entry + array_intersect_key( $field, array_flip( array( 'default', 'unless', 'when' ) ) );
			}
		}

		return $types;
	}
}
