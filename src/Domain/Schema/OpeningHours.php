<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Reads opening hours the way shop owners write them, for example
 * "Mo-Fr 09:00-12:00, 13:00-18:00" or "週一至週五 09:00-18:00".
 */
final class OpeningHours {

	private const DAYS = array( 'mo', 'tu', 'we', 'th', 'fr', 'sa', 'su' );

	private const NAMES = array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' );

	private const CHINESE = array(
		'每天' => '',
		'每日' => '',
		'星期' => '',
		'週'   => '',
		'周'   => '',
		'一'   => 'mo',
		'二'   => 'tu',
		'三'   => 'we',
		'四'   => 'th',
		'五'   => 'fr',
		'六'   => 'sa',
		'日'   => 'su',
		'天'   => 'su',
		'至'   => '-',
		'到'   => '-',
		'、'   => ',',
		'，'   => ',',
		'：'   => ':',
		'～'   => '-',
		'~'    => '-',
		'–'    => '-',
		'—'    => '-',
	);

	/**
	 * One node per time range; null when the line cannot be understood.
	 *
	 * @return array<int,array<string,mixed>>|null
	 */
	public static function parse( string $line ): ?array {
		$line = (string) preg_replace( '/\s*([,\-])\s*/', '$1', strtolower( strtr( trim( $line ), self::CHINESE ) ) );
		if ( ! preg_match( '/^(\D*?)\s*(\d[\d:,\-]*)$/', $line, $part ) ) {
			return null;
		}
		$days  = '' === $part[1] ? self::NAMES : self::days( $part[1] );
		$nodes = array();
		foreach ( explode( ',', $part[2] ) as $range ) {
			if ( ! $days || ! preg_match( '/^(\d{1,2}):(\d{2})-(\d{1,2}):(\d{2})$/', $range, $time ) ) {
				return null;
			}
			$opens  = self::time( (int) $time[1], (int) $time[2] );
			$closes = array( '24', '00' ) === array( $time[3], $time[4] ) ? '23:59:00' : self::time( (int) $time[3], (int) $time[4] );
			if ( null === $opens || null === $closes ) {
				return null;
			}
			$nodes[] = array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => $days,
				'opens'     => $opens,
				'closes'    => $closes,
			);
		}

		return $nodes;
	}

	/**
	 * @param string $text Such as "mo-fr,su"; full English day names work too.
	 * @return string[] Empty when a day is unknown.
	 */
	private static function days( string $text ): array {
		$found = array();
		foreach ( explode( ',', $text ) as $part ) {
			$ends = array_map( static fn( string $day ): int|false => preg_match( '/^[a-z]+$/', trim( $day ) ) ? array_search( substr( trim( $day ), 0, 2 ), self::DAYS, true ) : false, explode( '-', $part ) );
			if ( in_array( false, $ends, true ) || count( $ends ) > 2 ) {
				return array();
			}
			$first = $ends[0];
			$last  = $ends[1] ?? $first;
			// "Sa-Mo" runs over the end of the week.
			for ( $day = $first; $day <= $last + ( $last < $first ? 7 : 0 ); $day++ ) {
				$found[ $day % 7 ] = self::NAMES[ $day % 7 ];
			}
		}
		ksort( $found );

		return array_values( $found );
	}

	private static function time( int $hour, int $minute ): ?string {
		return $hour < 24 && $minute < 60 ? sprintf( '%02d:%02d:00', $hour, $minute ) : null;
	}
}
