<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\SearchConsole;

use NowOpenSeo\Data\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Google Search Console for this site's property: performance, sitemap and URL
 * inspection.
 */
final class SearchConsole {

	public const OPTION = 'now_open_seo_gsc_account';

	private const WEBMASTERS  = 'https://www.googleapis.com/webmasters/v3';
	private const INSPECT_URL = 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect';

	/**
	 * The key in use. A key in wp-config.php wins over the stored one.
	 *
	 * @internal
	 * @return ?array{client_email:string,private_key:string}
	 */
	public static function account(): ?array {
		if ( defined( 'NOW_OPEN_SEO_GSC_KEY' ) ) {
			$key = (string) NOW_OPEN_SEO_GSC_KEY;
			if ( path_is_absolute( $key ) ) {
				$key = is_readable( $key ) ? (string) file_get_contents( $key ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
			}

			return ServiceAccount::parse( $key );
		}
		$stored = get_option( self::OPTION );

		return is_array( $stored ) ? $stored : null;
	}

	public static function account_email(): ?string {
		return self::account()['client_email'] ?? null;
	}

	/**
	 * Store the key, then prove it can read the property. The key is kept when
	 * it cannot, because access is usually granted in Search Console afterwards.
	 */
	public static function connect( string $json ): bool|\WP_Error {
		$account = ServiceAccount::parse( $json );
		if ( null === $account ) {
			return new \WP_Error( 'gsc_rejected', __( 'This is not a usable service account key. Paste the whole JSON key file downloaded from Google Cloud.', 'now-open-seo' ) );
		}
		update_option( self::OPTION, $account, false );
		$site = GoogleClient::request( 'GET', self::site_endpoint() );

		return is_wp_error( $site ) ? $site : true;
	}

	public static function disconnect(): void {
		// The token is filed under the key, so it goes while the key is still readable.
		GoogleClient::forget_token();
		delete_option( self::OPTION );
	}

	/**
	 * Totals and top queries and pages. Search Console data lags, so the range
	 * ends two days ago.
	 *
	 * @return array{clicks:int,impressions:int,ctr:float,position:float,queries:array<int,array{key:string,clicks:int,impressions:int,ctr:float,position:float}>,pages:array<int,array{key:string,clicks:int,impressions:int,ctr:float,position:float}>}|\WP_Error
	 */
	public static function performance( int $days = 28 ): array|\WP_Error {
		$cache  = 'now_open_seo_gsc_performance_' . md5( self::account_email() . "\n" . self::property() . "\n" . $days );
		$report = get_transient( $cache );
		if ( is_array( $report ) ) {
			return $report;
		}
		$end   = time() - 2 * DAY_IN_SECONDS;
		$range = array(
			'startDate' => gmdate( 'Y-m-d', $end - ( $days - 1 ) * DAY_IN_SECONDS ),
			'endDate'   => gmdate( 'Y-m-d', $end ),
		);
		$rows  = array();
		foreach ( array( 'totals' => null, 'queries' => 'query', 'pages' => 'page' ) as $name => $dimension ) {
			$response = GoogleClient::request(
				'POST',
				self::site_endpoint() . '/searchAnalytics/query',
				null === $dimension ? $range : $range + array(
					'dimensions' => array( $dimension ),
					'rowLimit'   => 10,
				)
			);
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$rows[ $name ] = $response['rows'] ?? array();
		}
		$report = self::metrics( $rows['totals'][0] ?? array() ) + array(
			'queries' => array_map( array( self::class, 'row' ), $rows['queries'] ),
			'pages'   => array_map( array( self::class, 'row' ), $rows['pages'] ),
		);
		set_transient( $cache, $report, 6 * HOUR_IN_SECONDS );

		return $report;
	}

	public static function submit_sitemap(): bool|\WP_Error {
		$response = GoogleClient::request( 'PUT', self::sitemap_endpoint() );

		return is_wp_error( $response ) ? $response : true;
	}

	/**
	 * @return array{submitted:?string,downloaded:?string,errors:int,warnings:int,pending:bool}|null|\WP_Error Null when never submitted.
	 */
	public static function sitemap_status(): array|null|\WP_Error {
		$sitemap = GoogleClient::request( 'GET', self::sitemap_endpoint() );
		if ( is_wp_error( $sitemap ) ) {
			return 'gsc_not_found' === $sitemap->get_error_code() ? null : $sitemap;
		}

		return array(
			'submitted'  => $sitemap['lastSubmitted'] ?? null,
			'downloaded' => $sitemap['lastDownloaded'] ?? null,
			'errors'     => (int) ( $sitemap['errors'] ?? 0 ),
			'warnings'   => (int) ( $sitemap['warnings'] ?? 0 ),
			'pending'    => (bool) ( $sitemap['isPending'] ?? false ),
		);
	}

	/**
	 * @return array{verdict:string,coverage:string,last_crawl:?string,google_canonical:?string,link:?string}|\WP_Error
	 */
	public static function inspect( string $url ): array|\WP_Error {
		$response = GoogleClient::request(
			'POST',
			self::INSPECT_URL,
			array(
				'inspectionUrl' => $url,
				'siteUrl'       => self::property(),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$result = $response['inspectionResult'] ?? array();
		$index  = $result['indexStatusResult'] ?? null;
		if ( ! is_array( $index ) ) {
			return new \WP_Error( 'gsc_unavailable', __( 'Google returned no index status for this URL. Try again later.', 'now-open-seo' ) );
		}

		return array(
			'verdict'          => (string) ( $index['verdict'] ?? '' ),
			'coverage'         => (string) ( $index['coverageState'] ?? '' ),
			'last_crawl'       => $index['lastCrawlTime'] ?? null,
			'google_canonical' => $index['googleCanonical'] ?? null,
			'link'             => $result['inspectionResultLink'] ?? null,
		);
	}

	private static function property(): string {
		$property = Settings::text( 'gsc_property' );

		return '' === $property ? home_url( '/' ) : $property;
	}

	private static function site_endpoint(): string {
		return self::WEBMASTERS . '/sites/' . rawurlencode( self::property() );
	}

	private static function sitemap_endpoint(): string {
		return self::site_endpoint() . '/sitemaps/' . rawurlencode( (string) get_sitemap_url( 'index' ) );
	}

	/**
	 * @param array<string,mixed> $row Search analytics row.
	 * @return array{clicks:int,impressions:int,ctr:float,position:float}
	 */
	private static function metrics( array $row ): array {
		return array(
			'clicks'      => (int) ( $row['clicks'] ?? 0 ),
			'impressions' => (int) ( $row['impressions'] ?? 0 ),
			'ctr'         => (float) ( $row['ctr'] ?? 0 ),
			'position'    => (float) ( $row['position'] ?? 0 ),
		);
	}

	/**
	 * @param array<string,mixed> $row Search analytics row of one dimension.
	 * @return array{key:string,clicks:int,impressions:int,ctr:float,position:float}
	 */
	private static function row( array $row ): array {
		return array( 'key' => (string) ( $row['keys'][0] ?? '' ) ) + self::metrics( $row );
	}
}
