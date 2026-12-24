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
	);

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
		$parts = preg_split( '/[,，、\n]+/u', $this->text( 'focus_keywords' ) ?? '' );

		return array_values( array_unique( array_filter( array_map( 'trim', $parts ), 'strlen' ) ) );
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
