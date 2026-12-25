<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\SearchConsole;

use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Google Search Console for this site's property: performance, sitemap and URL
 * inspection.
 */
final class SearchConsole {

	public const OPTION = 'now_open_seo_gsc_account';

	private const WEBMASTERS  = 'https://www.googleapis.com/webmasters/v3';
	private const INSPECT_URL = 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect';

	public static function is_constant_configured(): bool {
		return defined( 'NOW_OPEN_SEO_GSC_KEY' );
	}

	/**
	 * The key in use. A key in wp-config.php wins over the stored one.
	 *
	 * @internal
	 * @return ?array{client_email:string,private_key:string}
	 */
	public static function account(): ?array {
		if ( self::is_constant_configured() ) {
			$key = (string) NOW_OPEN_SEO_GSC_KEY;
			if ( path_is_absolute( $key ) ) {
				$key = is_readable( $key ) ? (string) file_get_contents( $key ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
			}

			return ServiceAccount::parse( $key );
		}
		$stored = get_option( self::OPTION );
		if ( ! is_array( $stored ) || empty( $stored['client_email'] ) ) {
			return null;
		}
		if ( isset( $stored['private_key_enc'] ) && is_string( $stored['private_key_enc'] ) ) {
			$decrypted = self::decrypt( $stored['private_key_enc'] );

			return null === $decrypted ? null : array(
				'client_email' => (string) $stored['client_email'],
				'private_key'  => $decrypted,
			);
		}

		return isset( $stored['private_key'] ) && is_string( $stored['private_key'] ) ? $stored : null;
	}

	public static function account_email(): ?string {
		return self::account()['client_email'] ?? null;
	}

	/**
	 * Store the key, then prove it can read the property. The key is kept when
	 * it cannot, because access is usually granted in Search Console afterwards.
	 */
	public static function connect( string $json ): bool|\WP_Error {
		if ( self::is_constant_configured() ) {
			return new \WP_Error( 'gsc_constant', __( 'Search Console is configured via NOW_OPEN_SEO_GSC_KEY in wp-config.php.', 'now-open-seo' ) );
		}
		$account = ServiceAccount::parse( $json );
		if ( null === $account ) {
			return new \WP_Error( 'gsc_rejected', __( 'This is not a usable service account key. Paste the whole JSON key file downloaded from Google Cloud.', 'now-open-seo' ) );
		}
		$encrypted = self::encrypt( $account['private_key'] );
		$record    = null !== $encrypted
			? array(
				'client_email'    => $account['client_email'],
				'private_key_enc' => $encrypted,
			)
			: $account;
		update_option( self::OPTION, $record, false );
		self::forget_results();
		$site = GoogleClient::request( 'GET', self::site_endpoint() );

		return is_wp_error( $site ) ? $site : true;
	}

	public static function disconnect(): void {
		if ( self::is_constant_configured() ) {
			return;
		}
		// The token and the results are filed under the key, so they go while the key is still readable.
		GoogleClient::forget_token();
		self::forget_results();
		delete_option( self::OPTION );
	}

	/**
	 * Totals and top queries and pages. Search Console data lags, so the range
	 * ends two days ago.
	 *
	 * @return array{clicks:int,impressions:int,ctr:float,position:float,queries:array<int,array{key:string,clicks:int,impressions:int,ctr:float,position:float}>,pages:array<int,array{key:string,clicks:int,impressions:int,ctr:float,position:float}>}|\WP_Error
	 */
	public static function performance( int $days = 28 ): array|\WP_Error {
		// All asked periods share one transient, so a new connection can drop every one of them.
		$cache   = self::cache_keys()['performance'];
		$periods = get_transient( $cache );
		$periods = is_array( $periods ) ? array_filter( $periods, static fn( array $period ): bool => $period['until'] > time() ) : array();
		if ( isset( $periods[ $days ] ) ) {
			$report = $periods[ $days ]['report'];

			return 'error' === ( $report['state'] ?? '' )
				? new \WP_Error( (string) ( $report['code'] ?? 'gsc_unavailable' ), (string) ( $report['message'] ?? '' ) )
				: $report;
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
				self::keep_report(
					$cache,
					$periods,
					$days,
					array(
						'state'   => 'error',
						'code'    => $response->get_error_code(),
						'message' => $response->get_error_message(),
					),
					2 * MINUTE_IN_SECONDS
				);

				return $response;
			}
			$rows[ $name ] = $response['rows'] ?? array();
		}
		$report = self::metrics( $rows['totals'][0] ?? array() ) + array(
			'queries' => array_map( array( self::class, 'row' ), $rows['queries'] ),
			'pages'   => array_map( array( self::class, 'row' ), $rows['pages'] ),
		);
		self::keep_report( $cache, $periods, $days, $report, 6 * HOUR_IN_SECONDS );

		return $report;
	}

	/**
	 * @param array<int,array{until:int,report:array<string,mixed>}> $periods Reports still fresh, by number of days.
	 * @param array<string,mixed>                                    $report  Report or error of this period.
	 */
	private static function keep_report( string $cache, array $periods, int $days, array $report, int $seconds ): void {
		$periods[ $days ] = array(
			'until'  => time() + $seconds,
			'report' => $report,
		);
		set_transient( $cache, $periods, 6 * HOUR_IN_SECONDS );
	}

	public static function submit_sitemap(): bool|\WP_Error {
		$endpoint = self::sitemap_endpoint();
		if ( is_wp_error( $endpoint ) ) {
			return $endpoint;
		}
		$response = GoogleClient::request( 'PUT', $endpoint );
		delete_transient( self::cache_keys()['sitemap'] );

		return is_wp_error( $response ) ? $response : true;
	}

	/**
	 * @return array{submitted:?string,downloaded:?string,errors:int,warnings:int,pending:bool}|null|\WP_Error Null when never submitted.
	 */
	public static function sitemap_status(): array|null|\WP_Error {
		$endpoint = self::sitemap_endpoint();
		if ( is_wp_error( $endpoint ) ) {
			return $endpoint;
		}
		$cache  = self::cache_keys()['sitemap'];
		$cached = get_transient( $cache );
		if ( is_array( $cached ) ) {
			if ( 'error' === ( $cached['state'] ?? '' ) ) {
				return new \WP_Error( (string) ( $cached['code'] ?? 'gsc_unavailable' ), (string) ( $cached['message'] ?? '' ) );
			}

			return 'none' === ( $cached['state'] ?? '' ) ? null : $cached['data'];
		}
		$sitemap = GoogleClient::request( 'GET', $endpoint );
		if ( is_wp_error( $sitemap ) ) {
			if ( 'gsc_not_found' === $sitemap->get_error_code() ) {
				set_transient( $cache, array( 'state' => 'none', 'data' => null ), 10 * MINUTE_IN_SECONDS ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

				return null;
			}
			set_transient(
				$cache,
				array(
					'state'   => 'error',
					'code'    => $sitemap->get_error_code(),
					'message' => $sitemap->get_error_message(),
				),
				2 * MINUTE_IN_SECONDS
			);

			return $sitemap;
		}
		$status = array(
			'submitted'  => $sitemap['lastSubmitted'] ?? null,
			'downloaded' => $sitemap['lastDownloaded'] ?? null,
			'errors'     => (int) ( $sitemap['errors'] ?? 0 ),
			'warnings'   => (int) ( $sitemap['warnings'] ?? 0 ),
			'pending'    => (bool) ( $sitemap['isPending'] ?? false ),
		);
		set_transient( $cache, array( 'state' => 'ok', 'data' => $status ), 10 * MINUTE_IN_SECONDS ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		return $status;
	}

	/**
	 * @return array{verdict:string,coverage:string,last_crawl:?string,google_canonical:?string,link:?string}|\WP_Error
	 */
	public static function inspect( string $url ): array|\WP_Error {
		$valid = Url::http( $url );
		if ( null === $valid ) {
			return new \WP_Error( 'gsc_invalid_url', __( 'Enter a valid http(s) URL to inspect.', 'now-open-seo' ) );
		}
		$response = GoogleClient::request(
			'POST',
			self::INSPECT_URL,
			array(
				'inspectionUrl' => $valid,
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

	private static function sitemap_endpoint(): string|\WP_Error {
		$sitemap_url = get_sitemap_url( 'index' );
		if ( ! is_string( $sitemap_url ) || '' === $sitemap_url ) {
			return new \WP_Error( 'gsc_no_sitemap', __( 'The XML sitemap is currently disabled.', 'now-open-seo' ) );
		}

		return self::site_endpoint() . '/sitemaps/' . rawurlencode( $sitemap_url );
	}

	/**
	 * Transients holding what Google answered for this account and property.
	 *
	 * @return array{performance:string,sitemap:string}
	 */
	private static function cache_keys(): array {
		$owner = md5( self::account_email() . "\n" . self::property() );

		return array(
			'performance' => 'now_open_seo_gsc_performance_' . $owner,
			'sitemap'     => 'now_open_seo_gsc_sitemap_' . $owner,
		);
	}

	private static function forget_results(): void {
		array_map( 'delete_transient', array_values( self::cache_keys() ) );
	}

	private static function encrypt( string $plaintext ): ?string {
		if ( ! function_exists( 'openssl_encrypt' ) || ! in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
			return null;
		}
		$iv         = random_bytes( 12 );
		$key        = hash( 'sha256', wp_salt( 'auth' ) . '|now-open-seo-gsc', true );
		$tag        = '';
		$ciphertext = openssl_encrypt( $plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );

		return false === $ciphertext ? null : base64_encode( $iv . $tag . $ciphertext ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary ciphertext transport.
	}

	private static function decrypt( string $encoded ): ?string {
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return null;
		}
		$raw = base64_decode( $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary ciphertext transport.
		if ( false === $raw || strlen( $raw ) < 29 ) {
			return null;
		}
		$iv         = substr( $raw, 0, 12 );
		$tag        = substr( $raw, 12, 16 );
		$ciphertext = substr( $raw, 28 );
		$key        = hash( 'sha256', wp_salt( 'auth' ) . '|now-open-seo-gsc', true );
		$plaintext  = openssl_decrypt( $ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );

		return false === $plaintext ? null : $plaintext;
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
