<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\Import;

use NowOpenSeo\Domain\Import\FieldMap;
use NowOpenSeo\Domain\Redirect\RedirectRule;

defined( 'ABSPATH' ) || exit;

/**
 * Yoast SEO keeps term fields and Premium redirects in options.
 */
final class Yoast implements Source {

	private const TERMS     = 'wpseo_taxonomy_meta';
	private const REDIRECTS = 'wpseo-premium-redirects-base';

	public function id(): string {
		return 'yoast';
	}

	public function label(): string {
		return 'Yoast SEO';
	}

	public function has_data(): bool {
		return array() !== $this->options() || StoredMeta::has_meta( FieldMap::keys( 'yoast' ) ) || array() !== $this->terms() || array() !== $this->redirects();
	}

	public function options(): array {
		return StoredMeta::options( array( 'wpseo_titles', 'wpseo_social', 'wpseo' ) );
	}

	public function posts( int $after_id, int $limit ): array {
		return StoredMeta::post_meta( FieldMap::keys( 'yoast' ), $after_id, $limit );
	}

	public function terms(): array {
		$terms = array();
		// Stored as taxonomy, then term ID, then fields.
		foreach ( (array) get_option( self::TERMS, array() ) as $taxonomy ) {
			if ( is_array( $taxonomy ) ) {
				$terms += array_filter( $taxonomy, 'is_array' );
			}
		}

		return $terms;
	}

	public function redirects(): array {
		$rules = array();
		foreach ( (array) get_option( self::REDIRECTS, array() ) as $item ) {
			if ( is_array( $item ) ) {
				$is_regex = 'regex' === ( $item['format'] ?? '' );
				$origin   = (string) ( $item['origin'] ?? '' );
				if ( $is_regex ) {
					$origin = (string) preg_replace( '#^\^(?!/)#', '^/', $origin );
				}
				$rules[] = new RedirectRule(
					$origin,
					StoredMeta::target( (string) ( $item['url'] ?? '' ) ),
					(int) ( $item['type'] ?? 0 ),
					$is_regex ? 'regex' : 'exact'
				);
			}
		}

		return $rules;
	}
}
