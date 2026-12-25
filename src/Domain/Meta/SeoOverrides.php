<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Meta;

use NowOpenSeo\Domain\Text;

defined( 'ABSPATH' ) || exit;

/**
 * What an editor set by hand for one post or term. This field list is the only
 * contract shared by storage, REST, the editor panel, importers and WP-CLI.
 */
final class SeoOverrides {

	public const TEXT = array(
		'title',
		'description',
		'canonical',
		'og_title',
		'og_description',
		'og_image',
		'twitter_title',
		'twitter_description',
		'twitter_image',
		'breadcrumb_title',
		'focus_keywords',
		'schema_type',
		'primary_term',
		'custom_schema',
		'max_snippet',
		'max_image_preview',
		'max_video_preview',
		'unavailable_after',
		'freeze_modified_date',
		'custom_modified_date',
		'schema_data',
	);

	/**
	 * Fields whose values may contain `%%variables%%`.
	 */
	public const TEMPLATED = array(
		'title',
		'description',
		'og_title',
		'og_description',
		'twitter_title',
		'twitter_description',
	);

	public const SCHEMA_TYPES = array(
		'WebPage',
		'AboutPage',
		'ContactPage',
		'FAQPage',
		'Article',
		'BlogPosting',
		'NewsArticle',
		'TechArticle',
		'LocalBusiness',
		'Event',
		'Recipe',
		'Course',
		'JobPosting',
		'SoftwareApplication',
		'Service',
		'Review',
		'VideoObject',
		'None',
	);

	public const IMAGE_PREVIEWS = array( 'none', 'standard', 'large' );

	/**
	 * Flags can only restrict. `false` blocks; anything else means "inherit",
	 * so a page can never opt out of a stricter site-wide rule.
	 */
	public const FLAGS = array(
		'robots_index',
		'robots_follow',
		'robots_snippet',
		'robots_imageindex',
	);

	/**
	 * Validate a max-snippet or max-video-preview value (-1 means no limit).
	 */
	public static function valid_limit( string $value ): ?string {
		$value = trim( $value );

		return 1 === preg_match( '/^(?:-1|\d{1,6})$/', $value ) ? (string) (int) $value : null;
	}

	/**
	 * Validate a robots unavailable_after value: YYYY-MM-DD or ISO 8601 datetime with timezone.
	 */
	public static function valid_unavailable_after( string $value ): ?string {
		$value = trim( $value );
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $date ) ) {
			return checkdate( (int) $date[2], (int) $date[3], (int) $date[1] ) ? $date[0] : null;
		}
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2}))?(Z|[+-]\d{2}:\d{2})$/', $value, $dt ) ) {
			$valid_date = checkdate( (int) $dt[2], (int) $dt[3], (int) $dt[1] );
			$valid_time = (int) $dt[4] < 24 && (int) $dt[5] < 60 && ( '' === $dt[6] || (int) $dt[6] < 60 );

			return $valid_date && $valid_time ? $dt[0] : null;
		}

		return null;
	}

	/**
	 * Validate a custom modified date: YYYY-MM-DD, YYYY-MM-DD HH:MM(:SS), or ISO datetime.
	 */
	public static function valid_date( string $value ): ?string {
		$value = trim( $value );
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $date ) ) {
			return checkdate( (int) $date[2], (int) $date[3], (int) $date[1] ) ? $date[0] : null;
		}
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?(?:Z|[+-]\d{2}:\d{2})?$/', $value, $dt ) ) {
			$valid_date = checkdate( (int) $dt[2], (int) $dt[3], (int) $dt[1] );
			$valid_time = (int) $dt[4] < 24 && (int) $dt[5] < 60 && (int) ( $dt[6] ?? 0 ) < 60;

			return $valid_date && $valid_time ? $dt[0] : null;
		}

		return null;
	}

	/**
	 * @param array<string,string|false> $values Normalized non-empty values.
	 */
	private function __construct( private readonly array $values ) {}

	public static function from_array( mixed $input ): self {
		$values = array();
		if ( is_array( $input ) ) {
			foreach ( self::TEXT as $field ) {
				$text = Text::clean( $input[ $field ] ?? null );
				if ( null !== $text ) {
					$values[ $field ] = $text;
				}
			}
			foreach ( self::FLAGS as $field ) {
				if ( array_key_exists( $field, $input ) && in_array( $input[ $field ], array( false, 0, '0', 'false' ), true ) ) {
					$values[ $field ] = false;
				}
			}
		}

		return new self( $values );
	}

	/**
	 * @return string[]
	 */
	public static function fields(): array {
		return array_merge( self::TEXT, self::FLAGS );
	}

	public function text( string $field ): ?string {
		$value = $this->values[ $field ] ?? null;

		return is_string( $value ) ? $value : null;
	}

	public function allows( string $flag ): bool {
		return ! array_key_exists( $flag, $this->values );
	}

	/**
	 * @return string[]
	 */
	public function keywords(): array {
		$parts = preg_split( '/[,，、\n]+/u', Text::utf8( $this->text( 'focus_keywords' ) ?? '' ) );

		return is_array( $parts ) ? array_values( array_unique( array_filter( array_map( 'trim', $parts ), 'strlen' ) ) ) : array();
	}

	/**
	 * @return array<string,string|false>
	 */
	public function to_array(): array {
		return $this->values;
	}

	/**
	 * Copy with some text values replaced, used to render template variables.
	 *
	 * @param callable(string):string $transform Applied to each listed field.
	 * @param string[]                $fields    Text fields to transform.
	 */
	public function map( callable $transform, array $fields ): self {
		$values = $this->values;
		foreach ( $fields as $field ) {
			if ( isset( $values[ $field ] ) && is_string( $values[ $field ] ) ) {
				$values[ $field ] = $transform( $values[ $field ] );
			}
		}

		return self::from_array( $values );
	}
}
