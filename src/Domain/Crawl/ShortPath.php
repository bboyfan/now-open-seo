<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Crawl;

defined( 'ABSPATH' ) || exit;

/**
 * Which term may use an address without its taxonomy base.
 */
final class ShortPath {

	/**
	 * @param string   $path     Decoded path without surrounding slashes.
	 * @param string[] $reserved Addresses of WordPress and the shop, each with everything below it.
	 * @param string[] $archives Post type archive paths.
	 * @param bool     $content  A page or post has this address.
	 * @param string   $taxonomy Taxonomy of the term that wants the path.
	 * @param string[] $holders  Taxonomies with a term at this path, the strongest first.
	 */
	public static function is_free( string $path, array $reserved, array $archives, bool $content, string $taxonomy, array $holders ): bool {
		if ( $content || ( $holders[0] ?? '' ) !== $taxonomy || '' === $path || in_array( $path, $archives, true ) ) {
			return false;
		}
		// Date archives.
		if ( preg_match( '#^\d{4}(/\d{1,2}){0,2}$#', $path ) ) {
			return false;
		}
		foreach ( $reserved as $taken ) {
			if ( $path === $taken || str_starts_with( $path, $taken . '/' ) ) {
				return false;
			}
		}

		return true;
	}
}
