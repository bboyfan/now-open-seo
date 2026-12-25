<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Domain\Import\VariableMap;
use NowOpenSeo\Domain\Meta\SeoOverrides;

defined( 'ABSPATH' ) || exit;

/**
 * Exports and imports post and term SEO metadata as UTF-8 CSV (with BOM for
 * spreadsheets and formula-injection escaping on both directions).
 */
final class MetadataCsv {

	// phpcs:disable WordPress.WP.AlternativeFunctions -- php://temp is memory, not a file.

	private const BOM     = "\xEF\xBB\xBF";
	private const ESCAPED = array( '=', '+', '-', '@', "\t", "\r", "'" );

	private const HEADERS = array(
		'id',
		'type',
		'post_type',
		'taxonomy',
		'title',
		'slug',
		'url',
		'seo_title',
		'seo_description',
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
		'robots_index',
		'robots_follow',
		'robots_snippet',
		'robots_imageindex',
		'max_snippet',
		'max_image_preview',
		'max_video_preview',
		'unavailable_after',
		'freeze_modified_date',
		'custom_modified_date',
	);

	/**
	 * Maps SEOPress CSV column names to NOW Open SEO column names so merchants
	 * can import SEOPress metadata exports directly.
	 */
	private const ALIASES = array(
		'post_title'            => 'title',
		'meta_title'            => 'seo_title',
		'meta title'            => 'seo_title',
		'meta_desc'             => 'seo_description',
		'meta description'      => 'seo_description',
		'fb_title'              => 'og_title',
		'facebook title'        => 'og_title',
		'fb_desc'               => 'og_description',
		'facebook description'  => 'og_description',
		'fb_img'                => 'og_image',
		'facebook thumbnail'    => 'og_image',
		'tw_title'              => 'twitter_title',
		'x title'               => 'twitter_title',
		'tw_desc'               => 'twitter_description',
		'x description'         => 'twitter_description',
		'tw_img'                => 'twitter_image',
		'x thumbnail'           => 'twitter_image',
		'canonical_url'         => 'canonical',
		'canonical url'         => 'canonical',
		'primary_cat'           => 'primary_term',
		'primary category'      => 'primary_term',
		'target_kw'             => 'focus_keywords',
		'target keyword'        => 'focus_keywords',
		'breadcrumbs'           => 'breadcrumb_title',
		'custom breadcrumbs'    => 'breadcrumb_title',
		'noindex'               => 'robots_index',
		'nofollow'              => 'robots_follow',
		'nosnippet'             => 'robots_snippet',
		'noimageindex'          => 'robots_imageindex',
		'post / term title'     => 'title',
		'post type'             => 'post_type',
	);

	private const INVERTED_FLAGS = array( 'noindex', 'nofollow', 'nosnippet', 'noimageindex' );

	private const BATCH = 200;

	/**
	 * Write the CSV in batches, so memory does not grow with the size of the site.
	 *
	 * @param resource $stream     Where the CSV is written.
	 * @param string[] $post_types Post types to export; empty means all managed types.
	 * @param string[] $taxonomies Taxonomies to export; empty means all managed taxonomies.
	 */
	public static function export( $stream, array $post_types = array(), array $taxonomies = array() ): void {
		$managed_posts = ContentTypes::post_types();
		$managed_terms = ContentTypes::taxonomies();
		$types         = $post_types ? array_values( array_intersect( $post_types, array_keys( $managed_posts ) ) ) : array_keys( $managed_posts );
		$taxes         = $taxonomies ? array_values( array_intersect( $taxonomies, array_keys( $managed_terms ) ) ) : array_keys( $managed_terms );

		fwrite( $stream, self::BOM );
		fputcsv( $stream, self::HEADERS, ',', '"', '' );

		if ( $types ) {
			$page = 1;
			do {
				$posts = get_posts(
					array(
						'post_type'      => $types,
						'post_status'    => array( 'publish', 'pending', 'draft', 'future', 'private' ),
						'posts_per_page' => self::BATCH,
						'paged'          => $page++,
						'orderby'        => 'ID',
						'order'          => 'ASC',
					)
				);
				foreach ( $posts as $post ) {
					$row = self::build_row( 'post', $post->ID, $post->post_type, '', $post->post_title, $post->post_name, (string) get_permalink( $post ) );
					fputcsv( $stream, array_map( self::safe_cell( ... ), $row ), ',', '"', '' );
				}
				self::release_cache();
			} while ( self::BATCH === count( $posts ) );
		}

		foreach ( $taxes as $taxonomy ) {
			$offset = 0;
			do {
				$terms = get_terms(
					array(
						'taxonomy'     => $taxonomy,
						'hide_empty'   => false,
						// A hierarchical query reads every term before it applies the limit.
						'hierarchical' => false,
						'orderby'      => 'term_id',
						'number'       => self::BATCH,
						'offset'       => $offset,
					)
				);
				if ( ! is_array( $terms ) ) {
					break;
				}
				foreach ( $terms as $term ) {
					$link = get_term_link( $term );
					$row  = self::build_row( 'term', $term->term_id, '', $taxonomy, $term->name, $term->slug, is_string( $link ) ? $link : '' );
					fputcsv( $stream, array_map( self::safe_cell( ... ), $row ), ',', '"', '' );
				}
				$offset += self::BATCH;
				self::release_cache();
			} while ( self::BATCH === count( $terms ) );
		}
	}

	/**
	 * @return array{saved:int,skipped:int,failed:int[]}
	 */
	public static function import( string $csv ): array {
		if ( str_starts_with( $csv, self::BOM ) ) {
			$csv = substr( $csv, strlen( self::BOM ) );
		}
		if ( function_exists( 'mb_convert_encoding' ) && ! mb_check_encoding( $csv, 'UTF-8' ) ) {
			$detected = mb_detect_encoding( $csv, array( 'UTF-8', 'CP950', 'BIG-5', 'Windows-1252', 'ISO-8859-1' ), true ) ?: 'CP950';
			$csv      = mb_convert_encoding( $csv, 'UTF-8', $detected );
		}
		$first     = substr( $csv, 0, strcspn( $csv, "\r\n" ) );
		$delimiter = ',';
		if ( ! str_contains( $first, ',' ) ) {
			if ( str_contains( $first, ';' ) ) {
				$delimiter = ';';
			} elseif ( str_contains( $first, "\t" ) ) {
				$delimiter = "\t";
			}
		}

		$stream = fopen( 'php://temp', 'r+' );
		fwrite( $stream, $csv );
		rewind( $stream );

		$result   = array(
			'saved'   => 0,
			'skipped' => 0,
			'failed'  => array(),
		);
		$columns  = array();
		$inverted = array();
		$seopress = false;

		for ( $line = 1; false !== ( $cells = fgetcsv( $stream, null, $delimiter, '"', '' ) ); $line++ ) {
			$cells = array_map( static fn( ?string $cell ): string => trim( wp_check_invalid_utf8( (string) $cell, true ) ), $cells );
			if ( 1 === $line ) {
				foreach ( $cells as $index => $header ) {
					$lower    = strtolower( $header );
					$name     = self::ALIASES[ $lower ] ?? $lower;
					$seopress = $seopress || isset( self::ALIASES[ $lower ] );
					if ( in_array( $name, self::HEADERS, true ) && ! isset( $columns[ $name ] ) ) {
						$columns[ $name ] = $index;
						// Only invert if the adopted column itself used a SEOPress negative header (e.g. "noindex").
						if ( in_array( $lower, self::INVERTED_FLAGS, true ) ) {
							$inverted[ $name ] = true;
						}
					}
				}
				if ( ! isset( $columns['id'] ) ) {
					fclose( $stream );
					$result['failed'][] = 1;
					return $result;
				}
				continue;
			}
			if ( '' === implode( '', $cells ) ) {
				continue;
			}
			if ( 0 === $line % 200 ) {
				self::release_cache();
			}
			// A blank cell reads like a missing column: it never changes a stored value.
			$get = static function ( string $name ) use ( $columns, $cells ): ?string {
				$cell = self::plain_cell( $cells[ $columns[ $name ] ?? -1 ] ?? '' );

				return '' === $cell ? null : $cell;
			};
			$id  = absint( $get( 'id' ) ?? 0 );
			if ( $id <= 0 ) {
				$result['failed'][] = $line;
				continue;
			}
			$raw_type = strtolower( (string) ( $get( 'type' ) ?? '' ) );
			$taxonomy = (string) ( $get( 'taxonomy' ) ?? '' );
			$type     = 'term' === $raw_type || ( '' === $raw_type && '' !== $taxonomy ) ? 'term' : 'post';

			if ( 'term' === $type ) {
				$term = get_term( $id );
				if ( ! $term instanceof \WP_Term || ! isset( ContentTypes::taxonomies()[ $term->taxonomy ] ) || ! current_user_can( 'edit_term', $id ) ) {
					++$result['skipped'];
					continue;
				}
			} else {
				$post = get_post( $id );
				if ( ! $post instanceof \WP_Post || ! isset( ContentTypes::post_types()[ $post->post_type ] ) || ! current_user_can( 'edit_post', $id ) ) {
					++$result['skipped'];
					continue;
				}
			}

			$values = array();
			foreach ( array( 'seo_title' => 'title', 'seo_description' => 'description' ) as $csv_col => $meta_field ) {
				$val = $get( $csv_col );
				if ( null !== $val ) {
					$values[ $meta_field ] = $val;
				}
			}
			foreach ( SeoOverrides::TEXT as $field ) {
				if ( in_array( $field, array( 'title', 'description', 'custom_schema', 'schema_data' ), true ) ) {
					continue;
				}
				$val = $get( $field );
				if ( null !== $val ) {
					$values[ $field ] = $val;
				}
			}
			foreach ( SeoOverrides::FLAGS as $flag ) {
				$val = $get( $flag );
				if ( null === $val ) {
					continue;
				}
				$lower = strtolower( $val );
				if ( isset( $inverted[ $flag ] ) ) {
					// SEOPress uses 'yes'/'1' to mean blocked (noindex).
					$values[ $flag ] = ! in_array( $lower, array( 'yes', '1', 'true' ), true );
				} else {
					$values[ $flag ] = ! in_array( $lower, array( '0', 'no', 'false' ), true );
				}
			}

			if ( $seopress ) {
				foreach ( array_intersect( SeoOverrides::TEMPLATED, array_keys( $values ) ) as $field ) {
					$values[ $field ] = VariableMap::convert( 'seopress', $values[ $field ] );
				}
				// A text made only of variables without an equivalent counts as blank.
				$values = array_filter( $values, static fn( mixed $value ): bool => '' !== $value );
			}

			if ( array() === $values ) {
				++$result['skipped'];
				continue;
			}
			if ( SeoMetaStore::save( $type, $id, $values ) ) {
				$result['failed'][] = $line;
			} else {
				++$result['saved'];
			}
		}

		fclose( $stream );

		return $result;
	}

	/**
	 * @return array<int,string>
	 */
	private static function build_row( string $type, int $id, string $post_type, string $taxonomy, string $title, string $slug, string $url ): array {
		$manual = SeoMetaStore::get( $type, $id );

		return array(
			(string) $id,
			$type,
			$post_type,
			$taxonomy,
			$title,
			$slug,
			$url,
			$manual->text( 'title' ) ?? '',
			$manual->text( 'description' ) ?? '',
			$manual->text( 'canonical' ) ?? '',
			$manual->text( 'og_title' ) ?? '',
			$manual->text( 'og_description' ) ?? '',
			$manual->text( 'og_image' ) ?? '',
			$manual->text( 'twitter_title' ) ?? '',
			$manual->text( 'twitter_description' ) ?? '',
			$manual->text( 'twitter_image' ) ?? '',
			$manual->text( 'breadcrumb_title' ) ?? '',
			$manual->text( 'focus_keywords' ) ?? '',
			$manual->text( 'schema_type' ) ?? '',
			$manual->text( 'primary_term' ) ?? '',
			$manual->allows( 'robots_index' ) ? '1' : '0',
			$manual->allows( 'robots_follow' ) ? '1' : '0',
			$manual->allows( 'robots_snippet' ) ? '1' : '0',
			$manual->allows( 'robots_imageindex' ) ? '1' : '0',
			$manual->text( 'max_snippet' ) ?? '',
			$manual->text( 'max_image_preview' ) ?? '',
			$manual->text( 'max_video_preview' ) ?? '',
			$manual->text( 'unavailable_after' ) ?? '',
			$manual->text( 'freeze_modified_date' ) ?? '',
			$manual->text( 'custom_modified_date' ) ?? '',
		);
	}

	private static function release_cache(): void {
		if ( wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}

	private static function safe_cell( string $value ): string {
		return '' !== $value && in_array( $value[0], self::ESCAPED, true ) ? "'" . $value : $value;
	}

	private static function plain_cell( string $cell ): string {
		return str_starts_with( $cell, "'" ) && in_array( $cell[1] ?? '', self::ESCAPED, true ) ? substr( $cell, 1 ) : $cell;
	}
}
