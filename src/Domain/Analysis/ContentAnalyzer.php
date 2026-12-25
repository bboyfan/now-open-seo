<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Analysis;

use NowOpenSeo\Domain\Meta\ResolvedSeo;
use NowOpenSeo\Domain\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Advisory writing checks. Returns codes and numbers only; the WordPress layer
 * turns them into translated sentences.
 */
final class ContentAnalyzer {

	private const TITLE_WIDTH       = array( 30, 60 );
	private const DESCRIPTION_WIDTH = array( 70, 160 );
	private const IMAGE_BYTES       = 300 * 1024;

	/**
	 * @param string   $html     Rendered main content.
	 * @param string[] $keywords Focus keywords.
	 * @param int[]    $image_sizes Known file sizes of the content's images in bytes.
	 * @return array{score:int,checks:array<int,array{id:string,status:string,values:array<int,int|string>}>}
	 */
	public static function analyze( ResolvedSeo $seo, string $html, array $keywords, string $home, array $image_sizes = array() ): array {
		$text   = Text::plain( $html );
		$words  = Text::word_count( $text );
		$checks = array(
			...self::lengths( $seo->title, $seo->description ),
			self::check( 'content_length', $words >= 300 ? 'good' : ( $words >= 120 ? 'warn' : 'bad' ), $words ),
			self::check( 'indexable', $seo->robots['index'] ? 'good' : 'bad' ),
			self::check( 'social_image', null === $seo->og['image'] ? 'warn' : 'good' ),
			self::headings( $html, $words ),
			self::images( $html ),
			...self::links( $html, $home, $words ),
		);
		if ( $image_sizes ) {
			$heavy    = count( array_filter( $image_sizes, static fn( int $bytes ): bool => $bytes > self::IMAGE_BYTES ) );
			$checks[] = self::check( 'image_weight', $heavy > 0 ? 'warn' : 'good', $heavy, self::IMAGE_BYTES / 1024 );
		}
		preg_match_all( '#<h[23]\b[^>]*>(.*?)</h[23]>#is', $html, $subheadings );

		foreach ( $keywords as $index => $keyword ) {
			$uses     = self::uses( $text, $keyword );
			$density  = $words > 0 ? round( $uses * Text::word_count( $keyword ) / $words * 100, 1 ) : 0.0;
			$checks[] = self::check( 'keyword_content', 0 === $uses ? 'bad' : ( $density > 4 ? 'warn' : 'good' ), $keyword, $uses, (string) $density );
			if ( 0 === $index ) {
				$checks[] = self::check( 'keyword_title', self::uses( $seo->title, $keyword ) ? 'good' : 'bad', $keyword );
				$checks[] = self::check( 'keyword_description', self::uses( $seo->description, $keyword ) ? 'good' : 'warn', $keyword );
				if ( $subheadings[1] ) {
					$checks[] = self::check( 'keyword_subheading', self::uses( Text::plain( implode( ' ', $subheadings[1] ) ), $keyword ) ? 'good' : 'warn', $keyword );
				}
				$checks[] = self::check( 'keyword_url', self::uses( str_replace( array( '-', '_' ), ' ', rawurldecode( $seo->canonical ) ), str_replace( '-', ' ', $keyword ) ) ? 'good' : 'warn', $keyword );
				$checks[] = self::check( 'keyword_intro', self::uses( implode( '', array_slice( preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ), 0, 300 ) ), $keyword ) ? 'good' : 'warn', $keyword );
			}
		}
		if ( array() === $keywords ) {
			$checks[] = self::check( 'keyword_missing', 'warn' );
		}

		$points = array_sum( array_map( static fn( array $check ): float => array( 'good' => 1.0, 'warn' => 0.5, 'bad' => 0.0 )[ $check['status'] ], $checks ) );

		return array(
			'score'  => (int) round( $points / count( $checks ) * 100 ),
			'checks' => $checks,
		);
	}

	/**
	 * Width of a title and a description against what search results show.
	 *
	 * @return array<int,array{id:string,status:string,values:array<int,int|string>}>
	 */
	public static function lengths( string $title, string $description ): array {
		return array(
			self::range( 'title_length', Text::width( $title ), self::TITLE_WIDTH ),
			self::range( 'description_length', Text::width( $description ), self::DESCRIPTION_WIDTH ),
		);
	}

	/**
	 * @return array{id:string,status:string,values:array<int,int|string>}
	 */
	private static function check( string $id, string $status, int|string ...$values ): array {
		return compact( 'id', 'status', 'values' );
	}

	/**
	 * @param array{0:int,1:int} $range Recommended minimum and maximum width.
	 * @return array{id:string,status:string,values:array<int,int|string>}
	 */
	private static function range( string $id, int $width, array $range ): array {
		$status = 0 === $width ? 'bad' : ( $width < $range[0] || $width > $range[1] ? 'warn' : 'good' );

		return self::check( $id, $status, $width, $range[0], $range[1] );
	}

	/**
	 * @return array{id:string,status:string,values:array<int,int|string>}
	 */
	private static function headings( string $html, int $words ): array {
		preg_match_all( '/<h([1-6])\b/i', $html, $found );
		$levels = array_map( 'intval', $found[1] );
		if ( in_array( 1, $levels, true ) ) {
			return self::check( 'heading_h1', 'warn' );
		}
		$previous = 1;
		foreach ( $levels as $level ) {
			if ( $level > $previous + 1 ) {
				return self::check( 'heading_order', 'warn', $previous, $level );
			}
			$previous = $level;
		}

		return self::check( 'headings', array() === $levels && $words >= 300 ? 'warn' : 'good', count( $levels ) );
	}

	/**
	 * @return array{id:string,status:string,values:array<int,int|string>}
	 */
	private static function images( string $html ): array {
		preg_match_all( '/<img\b[^>]*>/i', $html, $images );
		// An explicit alt="" marks a decorative image and is valid.
		$missing = count( array_filter( $images[0], static fn( string $tag ): bool => ! preg_match( '/\salt\s*=/i', $tag ) ) );

		return self::check( 'image_alt', $missing > 0 ? 'bad' : 'good', $missing, count( $images[0] ) );
	}

	/**
	 * @return array<int,array{id:string,status:string,values:array<int,int|string>}>
	 */
	private static function links( string $html, string $home, int $words ): array {
		preg_match_all( '/<a\b[^>]*\shref\s*=\s*["\']([^"\'#][^"\']*)["\']/i', $html, $found );
		$host     = parse_url( $home, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$internal = 0;
		$external = 0;
		foreach ( $found[1] as $href ) {
			$link_host = parse_url( html_entity_decode( $href ), PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
			if ( ! $link_host || $link_host === $host ) {
				$internal += preg_match( '/^(mailto|tel|javascript):/i', $href ) ? 0 : 1;
			} else {
				++$external;
			}
		}

		return array(
			self::check( 'internal_links', 0 === $internal && $words >= 120 ? 'warn' : 'good', $internal ),
			self::check( 'external_links', 'good', $external ),
		);
	}

	private static function uses( string $text, string $keyword ): int {
		$keyword = preg_quote( Text::lower( $keyword ), '/' );
		// Latin keywords match whole words; CJK text has no word boundaries.
		$pattern = preg_match( '/^[\p{Latin}\p{N}\s\-\\\\]+$/u', $keyword ) ? '/(?<![\p{Latin}\p{N}])' . $keyword . '(?![\p{Latin}\p{N}])/u' : '/' . $keyword . '/u';

		return (int) preg_match_all( $pattern, Text::lower( $text ) );
	}
}
