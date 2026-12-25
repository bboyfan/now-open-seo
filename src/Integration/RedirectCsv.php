<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration;

use NowOpenSeo\Data\RedirectStore;
use NowOpenSeo\Domain\Redirect\RedirectRule;

defined( 'ABSPATH' ) || exit;

/**
 * Redirect rules as CSV, for spreadsheets and other tools.
 */
final class RedirectCsv {

	// phpcs:disable WordPress.WP.AlternativeFunctions -- php://temp is memory, not a file.

	private const COLUMNS = array( 'source', 'target', 'status', 'match', 'enabled' );
	private const BOM     = "\xEF\xBB\xBF";

	/**
	 * A cell starting with one of these is written behind an apostrophe. The
	 * apostrophe itself is listed so that import can tell the two apart.
	 */
	private const ESCAPED = array( '=', '+', '-', '@', "\t", "\r", "'" );

	public static function export(): string {
		$stream = fopen( 'php://temp', 'r+' );
		// The BOM makes spreadsheets read the file as UTF-8.
		fwrite( $stream, self::BOM );
		fputcsv( $stream, self::COLUMNS, ',', '"', '' );
		foreach ( RedirectStore::all() as $rule ) {
			fputcsv( $stream, array( self::safe_cell( $rule->source ), self::safe_cell( $rule->target ), $rule->status, $rule->match, (int) $rule->enabled ), ',', '"', '' );
		}
		rewind( $stream );
		$csv = (string) stream_get_contents( $stream );
		fclose( $stream );

		return $csv;
	}

	/**
	 * Neutralize spreadsheet formula triggers (DDE / CSV injection).
	 */
	private static function safe_cell( string $value ): string {
		return '' !== $value && in_array( $value[0], self::ESCAPED, true ) ? "'" . $value : $value;
	}

	/**
	 * The value safe_cell() was given.
	 */
	private static function plain_cell( string $cell ): string {
		return str_starts_with( $cell, "'" ) && in_array( $cell[1] ?? '', self::ESCAPED, true ) ? substr( $cell, 1 ) : $cell;
	}

	/**
	 * @return array{saved:int,failed:int[]} Failed rows are numbered as in a spreadsheet.
	 */
	public static function import( string $csv ): array {
		if ( str_starts_with( $csv, self::BOM ) ) {
			$csv = substr( $csv, strlen( self::BOM ) );
		}
		// Excel in Taiwan saves CSV as Big5.
		if ( function_exists( 'mb_convert_encoding' ) && ! mb_check_encoding( $csv, 'UTF-8' ) ) {
			$csv = mb_convert_encoding( $csv, 'UTF-8', 'CP950' );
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
		$columns = array_flip( self::COLUMNS );
		$result  = array(
			'saved'  => 0,
			'failed' => array(),
		);
		for ( $row = 1; false !== ( $cells = fgetcsv( $stream, null, $delimiter, '"', '' ) ); $row++ ) {
			$cells = array_map( static fn( ?string $cell ): string => trim( str_replace( array( "\r", "\n" ), '', (string) $cell ) ), $cells );
			if ( 1 === $row ) {
				$names = array_map( 'strtolower', $cells );
				if ( in_array( 'source', $names, true ) ) {
					$columns = array_flip( $names );
					continue;
				}
				if ( array_intersect( array( 'from', 'old_url', 'origin', 'request' ), $names ) && array_intersect( array( 'to', 'new_url', 'destination', 'target' ), $names ) ) {
					$map     = array();
					foreach ( $names as $idx => $name ) {
						$mapped = match ( $name ) {
							'from', 'old_url', 'origin', 'request' => 'source',
							'to', 'new_url', 'destination', 'target' => 'target',
							'code', 'http_status', 'type' => 'status',
							default => $name,
						};
						$map[ $mapped ] ??= $idx;
					}
					$columns = $map;
					continue;
				}
			}
			if ( '' === implode( '', $cells ) ) {
				continue;
			}
			$value = static fn( string $name ): string => isset( $columns[ $name ] ) ? self::plain_cell( $cells[ $columns[ $name ] ] ?? '' ) : '';
			$rule  = new RedirectRule(
				$value( 'source' ),
				$value( 'target' ),
				(int) ( $value( 'status' ) ?: 301 ),
				strtolower( $value( 'match' ) ?: 'exact' ),
				enabled: ! in_array( strtolower( $value( 'enabled' ) ), array( '0', 'no', 'false' ), true )
			);
			if ( null === RedirectStore::save( $rule ) ) {
				++$result['saved'];
			} else {
				$result['failed'][] = $row;
			}
		}
		fclose( $stream );

		return $result;
	}
}
