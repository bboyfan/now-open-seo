<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Crawl\IndexNow;

defined( 'ABSPATH' ) || exit;

/**
 * Tells IndexNow engines (Bing, Yandex, Naver and others) about changed URLs.
 */
final class IndexNowSubmitter {

	public const EVENT    = 'now_open_seo_indexnow';
	public const LOG      = 'now_open_seo_indexnow_log';
	public const KEY_PATH = '/indexnow-key.txt';

	private const KEY_OPTION   = 'now_open_seo_indexnow_key';
	private const MAX_ATTEMPTS = 3;
	private const LOG_ENTRIES  = 20;

	/**
	 * @var string[] URLs changed during this request.
	 */
	private static array $changed = array();

	public static function register(): void {
		VirtualFiles::add( self::KEY_PATH, 'text/plain', static fn(): string => self::is_enabled() ? self::key() : '' );
		add_action( 'now_open_seo_url_saved', array( self::class, 'collect' ), 10, 3 );
		add_action( 'shutdown', array( self::class, 'schedule' ) );
		add_action( self::EVENT, array( self::class, 'submit' ), 10, 2 );
	}

	public static function is_enabled(): bool {
		return Settings::enabled( 'indexnow_enabled' ) && get_option( 'blog_public' );
	}

	public static function collect( ?string $before, ?string $after, \WP_Post|\WP_Term $changed ): void {
		if ( ! self::is_enabled() ) {
			return;
		}
		$context = $changed instanceof \WP_Post ? PageContext::for_post( $changed ) : PageContext::for_term( $changed );
		if ( null !== $after ) {
			$seo = SeoReader::read( $context );
			if ( ! $seo->robots['index'] || 'override' === ( $seo->sources['canonical'] ?? '' ) ) {
				// Newly hidden or canonical-elsewhere pages are submitted once under their old URL.
				$after = null;
			}
		}
		array_push( self::$changed, ...IndexNow::changed_urls( $before, $after ) );
	}

	/**
	 * One background job per request, so bulk edits become one submission.
	 */
	public static function schedule(): void {
		if ( self::$changed ) {
			wp_schedule_single_event( time(), self::EVENT, array( array_values( array_unique( self::$changed ) ), 1 ) );
			self::$changed = array();
		}
	}

	/**
	 * @param string[] $urls    Absolute URLs.
	 * @param int      $attempt Which try this is.
	 * @return int Last HTTP status, 0 when the service was unreachable.
	 */
	public static function submit( array $urls, int $attempt = 1 ): int {
		if ( ! self::is_enabled() ) {
			return 0;
		}
		$key = self::key();
		if ( '' === $key ) {
			return 0;
		}
		$status = 0;
		foreach ( IndexNow::payloads( $key, home_url( self::KEY_PATH ), $urls ) as $payload ) {
			$response = wp_remote_post(
				IndexNow::ENDPOINT,
				array(
					'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
					'body'    => wp_json_encode( $payload ),
					'timeout' => 15,
				)
			);
			$status = (int) wp_remote_retrieve_response_code( $response );
			self::log( $payload['urlList'], $status );
			if ( IndexNow::is_retryable( $status ) && $attempt < self::MAX_ATTEMPTS ) {
				wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS * $attempt, self::EVENT, array( $payload['urlList'], $attempt + 1 ) );
			}
		}

		return $status;
	}

	private static function key(): string {
		$key = get_option( self::KEY_OPTION, '' );
		if ( '' !== $key ) {
			return is_string( $key ) ? $key : '';
		}

		// Insert once so simultaneous cron and key-file requests use the same key.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The option must not be overwritten by a concurrent first request.
		$result = $wpdb->query( $wpdb->prepare( "INSERT INTO $wpdb->options (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_name = option_name", self::KEY_OPTION, bin2hex( random_bytes( 32 ) ) ) );
		if ( false === $result ) {
			return '';
		}
		wp_cache_delete( 'notoptions', 'options' );
		$key = get_option( self::KEY_OPTION, '' );

		return is_string( $key ) ? $key : '';
	}

	/**
	 * @param string[] $urls Submitted URLs.
	 */
	private static function log( array $urls, int $status ): void {
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'time'   => time(),
				'status' => $status,
				'count'  => count( $urls ),
				'url'    => $urls[0],
			)
		);
		update_option( self::LOG, array_slice( $log, 0, self::LOG_ENTRIES ), false );
	}
}
