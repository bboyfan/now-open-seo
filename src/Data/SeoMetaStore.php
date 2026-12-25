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
	 * are removed.
	 *
	 * @param string              $type  post or term.
	 * @param array<string,mixed> $input Field values.
	 */
	public static function save( string $type, int $id, array $input ): void {
		$touched = false;
		foreach ( array_intersect( SeoOverrides::fields(), array_keys( $input ) ) as $field ) {
			$key   = self::PREFIX . $field;
			$value = self::clean( $type, $id, $field, $input[ $field ] );
			if ( '' === $value ) {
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
			if ( 'canonical' === $field && is_scalar( $input[ $field ] ) && ! is_bool( $input[ $field ] ) ) {
				$raw = trim( (string) $input[ $field ] );
				if ( '' !== $raw && '' === Sanitize::url( $raw ) ) {
					$values[ $field ] = $raw;
					continue;
				}
			}
			$values[ $field ] = self::clean( $type, $id, $field, $input[ $field ] );
		}

		return SeoOverrides::from_array( array_filter( $values, 'strlen' ) );
	}

	private static function clean( string $type, int $id, string $field, mixed $value ): string {
		if ( in_array( $field, SeoOverrides::FLAGS, true ) ) {
			return SeoOverrides::from_array( array( $field => $value ) )->allows( $field ) ? '' : '0';
		}
		if ( ! is_scalar( $value ) || is_bool( $value ) ) {
			return '';
		}

		switch ( $field ) {
			case 'og_image':
			case 'twitter_image':
				return Sanitize::url( $value );
			case 'canonical':
				$url = Sanitize::url( $value );
				if ( '' === $url ) {
					return '';
				}
				$permalink = 'post' === $type ? get_permalink( $id ) : get_term_link( $id );
				// A canonical that points at the page itself is the default, not an override.
				return is_string( $permalink ) && untrailingslashit( $permalink ) === untrailingslashit( $url ) ? '' : $url;
			case 'schema_type':
				return in_array( $value, SeoOverrides::SCHEMA_TYPES, true ) ? (string) $value : '';
			case 'primary_term':
				return absint( $value ) ? (string) absint( $value ) : '';
			case 'max_snippet':
			case 'max_video_preview':
				return SeoOverrides::valid_limit( (string) $value ) ?? '';
			case 'max_image_preview':
				return in_array( $value, SeoOverrides::IMAGE_PREVIEWS, true ) ? (string) $value : '';
			case 'unavailable_after':
				return SeoOverrides::valid_unavailable_after( (string) $value ) ?? '';
			case 'custom_schema':
				$nodes = JsonLd::parse( (string) $value );
				return null === $nodes ? '' : (string) wp_json_encode( $nodes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
			default:
				return Sanitize::line( $value );
		}
	}
}
