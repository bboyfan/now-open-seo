<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

use NowOpenSeo\Domain\Meta\SeoOverrides;
use NowOpenSeo\Domain\Schema\JsonLd;

defined( 'ABSPATH' ) || exit;

/**
 * Stores manual overrides as one meta row per non-empty field. Only `false`
 * robots flags are written, so "has a robots_index row" means "noindex" and
 * sitemap queries can filter on it directly.
 */
final class SeoMetaStore {

	public const PREFIX = '_now_open_seo_';

	public const SCHEMA_TYPES = SeoOverrides::SCHEMA_TYPES;

	/**
	 * @param string $type post or term.
	 */
	public static function get( string $type, int $id ): SeoOverrides {
		$values = array();
		$meta   = $id > 0 ? get_metadata( $type, $id ) : array();
		foreach ( SeoOverrides::fields() as $field ) {
			if ( isset( $meta[ self::PREFIX . $field ][0] ) ) {
				$values[ $field ] = $meta[ self::PREFIX . $field ][0];
			}
		}

		return SeoOverrides::from_array( $values );
	}

	/**
	 * Patch overrides: fields missing from the input are left alone, empty ones
	 * are removed, and invalid ones keep their stored value.
	 *
	 * @param string              $type  post or term.
	 * @param array<string,mixed> $input Field values.
	 * @return string[] Names of the refused fields.
	 */
	public static function save( string $type, int $id, array $input ): array {
		$touched = false;
		$refused = array();
		foreach ( array_intersect( SeoOverrides::fields(), array_keys( $input ) ) as $field ) {
			$key   = self::PREFIX . $field;
			$value = self::clean( $type, $id, $field, $input[ $field ] );
			if ( null === $value ) {
				$refused[] = $field;
			} elseif ( '' === $value ) {
				$touched = delete_metadata( $type, $id, $key ) || $touched;
			} else {
				$touched = ( false !== update_metadata( $type, $id, $key, wp_slash( $value ) ) ) || $touched;
			}
		}
		if ( $touched ) {
			/**
			 * Fires after one or more NOW Open SEO meta values are saved or removed.
			 *
			 * @param string $type Object type (`post` or `term`).
			 * @param int    $id   Object ID.
			 */
			do_action( 'now_open_seo_meta_saved', $type, $id );
		}

		return $refused;
	}

	/**
	 * The fields save() would refuse, without saving anything.
	 *
	 * @param array<string,mixed> $input Field values.
	 * @return string[]
	 */
	public static function refused( string $type, int $id, array $input ): array {
		return array_values(
			array_filter(
				array_intersect( SeoOverrides::fields(), array_keys( $input ) ),
				static fn( string $field ): bool => null === self::clean( $type, $id, $field, $input[ $field ] )
			)
		);
	}

	/**
	 * Meta clause that keeps items which are not excluded from search.
	 *
	 * @return array<int|string,mixed>
	 */
	public static function indexable_meta_query(): array {
		return array(
			'relation' => 'AND',
			array(
				'key'     => self::PREFIX . 'robots_index',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => self::PREFIX . 'canonical',
				'compare' => 'NOT EXISTS',
			),
		);
	}

	/**
	 * Sanitize an override set without saving it, for previews. Keeps an
	 * invalid canonical text so SeoResolver can report `canonical_invalid`.
	 *
	 * @param array<string,mixed> $input Field values.
	 */
	public static function draft( string $type, int $id, array $input ): SeoOverrides {
		$values = array();
		foreach ( array_intersect( SeoOverrides::fields(), array_keys( $input ) ) as $field ) {
			$value = self::clean( $type, $id, $field, $input[ $field ] );
			if ( null === $value && 'canonical' === $field && is_string( $input[ $field ] ) ) {
				$value = trim( $input[ $field ] );
			}
			$values[ $field ] = (string) $value;
		}

		return SeoOverrides::from_array( array_filter( $values, 'strlen' ) );
	}

	/**
	 * @return ?string The value to store, '' to remove the field, or null when the value is invalid.
	 */
	private static function clean( string $type, int $id, string $field, mixed $value ): ?string {
		if ( 'freeze_modified_date' === $field ) {
			return in_array( $value, array( true, 1, '1', 'yes', 'true' ), true ) ? '1' : '';
		}
		if ( in_array( $field, SeoOverrides::FLAGS, true ) ) {
			return SeoOverrides::from_array( array( $field => $value ) )->allows( $field ) ? '' : '0';
		}
		if ( null === $value || ( is_string( $value ) && '' === trim( $value ) ) ) {
			return '';
		}
		if ( ! is_scalar( $value ) || is_bool( $value ) ) {
			return null;
		}

		switch ( $field ) {
			case 'og_image':
			case 'twitter_image':
				$clean = Sanitize::url( $value );
				break;
			case 'canonical':
				$clean     = Sanitize::url( $value );
				$permalink = 'post' === $type ? get_permalink( $id ) : get_term_link( $id );
				// A canonical that points at the page itself is the default, not an override.
				if ( '' !== $clean && is_string( $permalink ) && untrailingslashit( $permalink ) === untrailingslashit( $clean ) ) {
					return '';
				}
				break;
			case 'schema_type':
				$clean = in_array( $value, SeoOverrides::SCHEMA_TYPES, true ) ? (string) $value : '';
				break;
			case 'primary_term':
				// Other SEO plugins export "no choice" as 0 or none.
				if ( '0' === (string) $value || 'none' === $value ) {
					return '';
				}
				$clean = absint( $value ) ? (string) absint( $value ) : '';
				break;
			case 'max_snippet':
			case 'max_video_preview':
				$clean = SeoOverrides::valid_limit( (string) $value );
				break;
			case 'max_image_preview':
				$clean = in_array( $value, SeoOverrides::IMAGE_PREVIEWS, true ) ? (string) $value : '';
				break;
			case 'unavailable_after':
				$clean = SeoOverrides::valid_unavailable_after( (string) $value );
				break;
			case 'custom_modified_date':
				$clean = SeoOverrides::valid_date( (string) $value );
				break;
			case 'schema_data':
				return self::clean_schema_data( (string) $value );
			case 'custom_schema':
				$nodes = JsonLd::parse( (string) $value );
				$clean = null === $nodes ? '' : (string) wp_json_encode( $nodes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
				break;
			default:
				$clean = Sanitize::line( $value );
		}

		return '' === (string) $clean ? null : $clean;
	}

	/**
	 * A flat JSON object of fields; a value may be a list of lines. Sanitize
	 * keeps percent sequences, so encoded addresses survive.
	 */
	private static function clean_schema_data( string $json ): ?string {
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) || ( array() !== $decoded && array_is_list( $decoded ) ) ) {
			return null;
		}
		$clean = array();
		foreach ( $decoded as $key => $value ) {
			$key = sanitize_key( $key );
			if ( is_array( $value ) ) {
				if ( ! array_is_list( $value ) ) {
					return null;
				}
				$value = array_values( array_filter( array_map( array( Sanitize::class, 'lines' ), $value ), 'strlen' ) );
			} elseif ( ! is_bool( $value ) ) {
				$value = Sanitize::lines( $value );
			}
			if ( '' !== $key && '' !== $value && array() !== $value ) {
				$clean[ $key ] = $value;
			}
		}

		return array() === $clean ? '' : (string) wp_json_encode( $clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}
}
