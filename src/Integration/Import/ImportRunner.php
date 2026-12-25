<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\Import;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\RedirectStore;
use NowOpenSeo\Data\Sanitize;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Import\FieldMap;
use NowOpenSeo\Domain\Import\SettingsMap;
use NowOpenSeo\Domain\Redirect\RedirectRule;
use NowOpenSeo\Domain\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Copies another plugin's data in batches. Only empty fields, settings still at
 * their default and unknown redirects are written, so running it again is safe.
 */
final class ImportRunner {

	/**
	 * Sources that have something to import, keyed by ID.
	 *
	 * @return array<string,Source>
	 */
	public static function sources(): array {
		$sources = array();
		foreach ( array( new SeoPress(), new Yoast(), new RankMath() ) as $source ) {
			if ( $source->has_data() ) {
				$sources[ $source->id() ] = $source;
			}
		}

		return $sources;
	}

	/**
	 * Import one batch of posts. The first batch also brings settings, terms and redirects.
	 *
	 * @param string $source Source ID, as listed by sources().
	 * @param int    $cursor Cursor returned by the previous batch, 0 to start.
	 * @return array{cursor:int,done:bool,posts:int,terms:int,redirects:int,settings:int,skipped:int} Counts of items written.
	 */
	public static function run( string $source, int $cursor = 0, int $limit = 100 ): array {
		$reader = match ( $source ) {
			'seopress' => new SeoPress(),
			'yoast'    => new Yoast(),
			'rankmath' => new RankMath(),
			default    => null,
		};
		$result = array(
			'cursor'    => $cursor,
			'done'      => true,
			'posts'     => 0,
			'terms'     => 0,
			'redirects' => 0,
			'settings'  => 0,
			'skipped'   => 0,
		);
		if ( null === $reader ) {
			return $result;
		}
		$result['done'] = false;

		if ( 0 === $cursor ) {
			$result['settings'] = self::settings( $reader );
			foreach ( $reader->terms() as $id => $meta ) {
				$result['terms'] += (int) self::fill( 'term', $id, $source, $meta );
			}
			self::redirects( $reader, $result );
		}

		$posts = $reader->posts( $cursor, $limit );
		foreach ( $posts as $id => $meta ) {
			$filled           = self::fill( 'post', $id, $source, $meta );
			$barcode          = 'seopress' === $source && self::fill_seopress_product_ids( $id, $meta );
			$result['posts'] += (int) ( $filled || $barcode );
		}
		$result['cursor'] = array_key_last( $posts ) ?? $cursor;
		$result['done']   = count( $posts ) < $limit;

		return $result;
	}

	/**
	 * Copy SEOPress Pro WooCommerce barcode fields (MPN / GTIN) when empty.
	 *
	 * @param array<string,mixed> $meta Stored SEOPress product/variation meta.
	 */
	private static function fill_seopress_product_ids( int $post_id, array $meta ): bool {
		$type  = strtolower( Sanitize::line( $meta['sp_wc_barcode_type_field'] ?? $meta['seopress_global_ids'] ?? '' ) );
		$value = Sanitize::line( $meta['sp_wc_barcode_field'] ?? $meta['seopress_barcode'] ?? '' );
		if ( '' === $value || 'none' === $type ) {
			return false;
		}
		if ( 'mpn' === $type ) {
			if ( '' === (string) get_post_meta( $post_id, \NowOpenSeo\Integration\WooCommerce\ProductFields::MPN, true ) ) {
				update_post_meta( $post_id, \NowOpenSeo\Integration\WooCommerce\ProductFields::MPN, $value );

				return true;
			}

			return false;
		}
		// Through WooCommerce, which keeps its lookup table current and refuses duplicates.
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $post_id ) : null;
		if ( ! $product || ! method_exists( $product, 'set_global_unique_id' ) || '' !== (string) $product->get_global_unique_id( 'edit' ) ) {
			return false;
		}
		try {
			$product->set_global_unique_id( $value );
		} catch ( \WC_Data_Exception ) {
			return false;
		}
		// WooCommerce drops the characters a barcode cannot have, which may leave nothing.
		if ( '' === (string) $product->get_global_unique_id( 'edit' ) ) {
			return false;
		}
		$product->save();

		return true;
	}

	/**
	 * Write the site-wide settings that are still at our default.
	 *
	 * @return int Number of settings written.
	 */
	private static function settings( Source $reader ): int {
		$options  = $reader->options();
		$defaults = array();
		// Without defaults nothing is left out, so this names every setting the source has.
		foreach ( array_keys( SettingsMap::convert( $reader->id(), $options, array() ) ) as $id ) {
			$default = Settings::default( $id );
			if ( null !== $default && self::offered( $id ) ) {
				$defaults[ $id ] = $default;
			}
		}
		$incoming = array_intersect_key( SettingsMap::convert( $reader->id(), $options, $defaults ), $defaults );
		// Sanitized first, so a value the option would drop is not counted.
		$clean   = Settings::sanitize( $incoming );
		$changes = array();
		foreach ( array_keys( $incoming ) as $id ) {
			$default = $defaults[ $id ];
			$current = is_bool( $default ) ? Settings::enabled( $id ) : Settings::text( $id );
			if ( $current === $default && $clean[ $id ] !== $default && '' !== $clean[ $id ] ) {
				$changes[ $id ] = $clean[ $id ];
			}
		}
		if ( $changes ) {
			Settings::update( $changes );
		}

		return count( $changes );
	}

	/**
	 * False for a setting of a post type or taxonomy this site does not have.
	 */
	private static function offered( string $id ): bool {
		if ( ! preg_match( '/^(pt|tax|archive)_(.+)_[a-z]+$/', $id, $part ) ) {
			return true;
		}

		return isset( ( 'tax' === $part[1] ? ContentTypes::taxonomies() : ContentTypes::post_types() )[ $part[2] ] );
	}

	/**
	 * Write the fields our store does not have yet.
	 *
	 * @param string              $type post or term.
	 * @param array<string,mixed> $meta The source's values.
	 * @return bool Whether anything was written.
	 */
	private static function fill( string $type, int $id, string $source, array $meta ): bool {
		// Sanitized first, so a value the store would drop is not counted.
		$incoming = SeoMetaStore::draft( $type, $id, FieldMap::overrides( $source, $meta ) )->to_array();
		if ( isset( $incoming['canonical'] ) && null === Url::http( $incoming['canonical'] ) ) {
			unset( $incoming['canonical'] );
		}
		$patch    = array_diff_key( $incoming, SeoMetaStore::get( $type, $id )->to_array() );
		if ( $patch ) {
			SeoMetaStore::save( $type, $id, $patch );
		}

		return array() !== $patch;
	}

	/**
	 * @param array{redirects:int,skipped:int} $result Counters to add to.
	 */
	private static function redirects( Source $reader, array &$result ): void {
		$known = array();
		foreach ( RedirectStore::all() as $rule ) {
			$known[ $rule->match . ' ' . $rule->source ] = true;
		}
		foreach ( $reader->redirects() as $rule ) {
			if ( null === $rule || null !== $rule->error() ) {
				++$result['skipped'];
				continue;
			}
			// The same form the store saves, to recognize an existing rule.
			$key = $rule->match . ' ' . ( 'regex' === $rule->match ? trim( $rule->source ) : RedirectRule::normalize_path( $rule->source ) );
			if ( isset( $known[ $key ] ) ) {
				continue;
			}
			if ( null === RedirectStore::save( $rule ) ) {
				$known[ $key ] = true;
				++$result['redirects'];
			} else {
				++$result['skipped'];
			}
		}
	}
}
