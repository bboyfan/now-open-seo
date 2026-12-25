<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Schema;

use NowOpenSeo\Domain\Text;

defined( 'ABSPATH' ) || exit;

final class JsonLd {

	/**
	 * Drop empty values so the output never contains blank properties.
	 */
	public static function compact( mixed $value ): mixed {
		if ( is_string( $value ) ) {
			return Text::clean( $value );
		}
		if ( is_float( $value ) ) {
			return is_finite( $value ) ? $value : null;
		}
		if ( ! is_array( $value ) ) {
			return is_bool( $value ) || is_int( $value ) ? $value : null;
		}
		$list = array_is_list( $value );
		$out  = array_filter( array_map( self::compact( ... ), $value ), static fn( mixed $item ): bool => null !== $item );
		if ( array() === $out ) {
			return null;
		}

		return $list ? array_values( $out ) : $out;
	}

	/**
	 * @param array<int,array<string,mixed>|null> $entities Graph nodes; null entries are skipped.
	 * @return string JSON that is safe inside a script element, or '' when empty.
	 */
	public static function graph( array $entities ): string {
		$graph = self::compact( array_values( array_filter( $entities ) ) );
		if ( null === $graph ) {
			return '';
		}

		return (string) json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Domain code runs without WordPress.
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			),
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION
		);
	}

	/**
	 * Parse JSON-LD typed by an editor into graph nodes.
	 *
	 * @return array<int,array<string,mixed>>|null Null when the JSON is invalid.
	 */
	public static function parse( string $json ): ?array {
		$json = preg_replace( '#^\s*<script[^>]*>|</script>\s*$#i', '', $json ) ?? '';
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || array() === $data ) {
			return null;
		}
		$nodes = $data['@graph'] ?? ( array_is_list( $data ) ? $data : array( $data ) );
		if ( ! is_array( $nodes ) || array() === $nodes || ! array_is_list( $nodes ) ) {
			return null;
		}
		foreach ( $nodes as $index => $node ) {
			$type       = is_array( $node ) ? ( $node['@type'] ?? null ) : null;
			$valid_type = ( is_string( $type ) && '' !== trim( $type ) )
				|| ( is_array( $type ) && array() !== $type && array_is_list( $type ) && array() === array_filter( $type, static fn( mixed $t ): bool => ! is_string( $t ) || '' === trim( $t ) ) );
			if ( ! $valid_type ) {
				return null;
			}
			unset( $nodes[ $index ]['@context'] );
		}

		return $nodes;
	}
}
