<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\Database;
use NowOpenSeo\Data\PostContent;
use NowOpenSeo\Domain\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Background, rate-limited, SSRF-safe broken links scanner stored in its own
 * table (never polluting wp_posts).
 */
final class BrokenLinks {

	public const BATCH_EVENT = 'now_open_seo_broken_links_batch';
	public const STATE_OPT   = 'now_open_seo_broken_links_state';

	private const BATCH_SIZE = 5;
	private const TIMEOUT    = 5;
	// Seconds after which a batch hands the rest to the next one; cron requests are time limited.
	private const BATCH_SECONDS = 20;

	public static function register(): void {
		add_action( self::BATCH_EVENT, array( self::class, 'run_batch' ), 10, 1 );
	}

	/**
	 * @return array{running:bool,offset:int,total:int,last_scan:int,found:int}
	 */
	public static function status(): array {
		$state = get_option( self::STATE_OPT, array() );
		$state = is_array( $state ) ? $state : array();
		global $wpdb;
		$table = Database::broken_links();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$found = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );

		return array(
			'running'   => ! empty( $state['running'] ),
			'offset'    => (int) ( $state['offset'] ?? 0 ),
			'total'     => (int) ( $state['total'] ?? 0 ),
			'last_scan' => (int) ( $state['last_scan'] ?? 0 ),
			'found'     => $found,
		);
	}

	/**
	 * @return array<int,object>
	 */
	public static function results( int $limit = 100, int $offset = 0 ): array {
		global $wpdb;
		$table = Database::broken_links();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, url, status, content_type, anchor, source_id, source_title, source_url, hits, last_checked FROM {$table} ORDER BY last_checked DESC, id DESC LIMIT %d OFFSET %d", max( 1, min( 500, $limit ) ), max( 0, $offset ) ) );
	}

	public static function start(): void {
		self::clear();
		$total = count( self::post_ids( 0, -1 ) );
		update_option(
			self::STATE_OPT,
			array(
				'running'   => true,
				'offset'    => 0,
				'total'     => $total,
				'last_scan' => 0,
				'run'       => wp_generate_uuid4(),
			),
			false
		);
		wp_unschedule_hook( self::BATCH_EVENT );
		wp_schedule_single_event( time() + 1, self::BATCH_EVENT, array( 0 ) );
	}

	public static function stop(): void {
		$state            = get_option( self::STATE_OPT, array() );
		$state            = is_array( $state ) ? $state : array();
		$state['running'] = false;
		update_option( self::STATE_OPT, $state, false );
		wp_unschedule_hook( self::BATCH_EVENT );
	}

	public static function clear(): void {
		global $wpdb;
		$table = Database::broken_links();
		// DELETE works even when the DB user lacks DROP privilege for TRUNCATE.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM {$table}" );
		delete_option( self::STATE_OPT );
	}

	public static function run_batch( int $offset = 0 ): void {
		$state = get_option( self::STATE_OPT, array() );
		if ( ! is_array( $state ) || empty( $state['running'] ) ) {
			return;
		}
		$max   = (int) apply_filters( 'now_open_seo_broken_links_max_posts', PHP_INT_MAX );
		$limit = min( self::BATCH_SIZE, $max - $offset );
		$run   = (string) ( $state['run'] ?? '' );
		$ids   = $limit > 0 ? self::post_ids( $offset, $limit ) : array();

		$checked  = array();
		$done     = 0;
		$deadline = time() + self::BATCH_SECONDS;
		foreach ( $ids as $post_id ) {
			if ( null === self::active( $run ) ) {
				return;
			}
			// Should PHP end this request inside the post, the scan resumes after it.
			wp_unschedule_hook( self::BATCH_EVENT );
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::BATCH_EVENT, array( $offset + $done + 1 ) );
			$post = get_post( $post_id );
			if ( $post instanceof \WP_Post ) {
				self::scan_post( $post, $checked );
			}
			++$done;
			if ( time() >= $deadline ) {
				break;
			}
		}

		$state = self::active( $run );
		if ( null === $state ) {
			return;
		}
		wp_unschedule_hook( self::BATCH_EVENT );
		$next            = $offset + $done;
		$state['offset'] = $next;
		if ( ( $done === count( $ids ) && $done < self::BATCH_SIZE ) || $next >= $max ) {
			self::finish( $state );
			return;
		}
		update_option( self::STATE_OPT, $state, false );
		wp_schedule_single_event( time() + 5, self::BATCH_EVENT, array( $next ) );
	}

	/**
	 * Published content without a password, oldest first so that new posts do
	 * not shift the offsets of a running scan. Content in every language is
	 * included: get_posts() skips query filters.
	 *
	 * @return int[]
	 */
	private static function post_ids( int $offset, int $limit ): array {
		return get_posts(
			array(
				'post_type'    => array_keys( ContentTypes::post_types() ),
				'post_status'  => 'publish',
				'has_password' => false,
				'numberposts'  => $limit,
				'offset'       => $offset,
				'fields'       => 'ids',
				'orderby'      => 'ID',
				'order'        => 'ASC',
			)
		);
	}

	/**
	 * The state of one run, read past the object cache: stopping or restarting
	 * happens in another request while a batch is checking links.
	 *
	 * @return ?array<string,mixed> Null when this run is no longer wanted.
	 */
	private static function active( string $run ): ?array {
		wp_cache_delete( self::STATE_OPT, 'options' );
		$state = get_option( self::STATE_OPT, array() );

		return is_array( $state ) && ! empty( $state['running'] ) && ( $state['run'] ?? '' ) === $run ? $state : null;
	}

	/**
	 * @param array<string,array{broken:bool,status:string,type:string}> $checked Per-batch HTTP cache.
	 */
	private static function scan_post( \WP_Post $post, array &$checked ): void {
		$html = PostContent::html( $post );
		if ( '' === trim( $html ) || ! class_exists( '\DOMDocument' ) ) {
			return;
		}
		$prev = libxml_use_internal_errors( true );
		$doc  = new \DOMDocument();
		$doc->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		$seen = array();
		foreach ( $doc->getElementsByTagName( 'a' ) as $node ) {
			$href = trim( $node->getAttribute( 'href' ) );
			if ( '' === $href || str_starts_with( $href, '#' ) || preg_match( '/^(?:mailto|tel|javascript|data):/i', $href ) ) {
				continue;
			}
			if ( str_starts_with( $href, '/' ) ) {
				// A root-relative path already holds the subdirectory of the site.
				$href = \WP_Http::make_absolute_url( $href, home_url( '/' ) );
			}
			$scheme = strtolower( (string) wp_parse_url( $href, PHP_URL_SCHEME ) );
			if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || isset( $seen[ $href ] ) ) {
				continue;
			}
			$seen[ $href ] = true;

			if ( ! isset( $checked[ $href ] ) ) {
				$checked[ $href ] = self::check_url( $href );
			}
			if ( $checked[ $href ]['broken'] ) {
				self::record( $post, $href, Text::plain( $node->textContent ), $checked[ $href ]['status'], $checked[ $href ]['type'] );
			}
		}
	}

	/**
	 * Uses wp_safe_remote_* so private/loopback SSRF targets are blocked and TLS
	 * certificates remain verified.
	 *
	 * @return array{broken:bool,status:string,type:string}
	 */
	private static function check_url( string $url ): array {
		$args = array(
			'timeout'     => self::TIMEOUT,
			'redirection' => 4,
			'sslverify'   => true,
			'user-agent'  => 'NOW-Open-SEO/' . NOW_OPEN_SEO_VERSION . ' (+link-check)',
		);
		$resp = wp_safe_remote_head( $url, $args );
		if ( ! is_wp_error( $resp ) && in_array( (int) wp_remote_retrieve_response_code( $resp ), array( 405, 501 ), true ) ) {
			$resp = wp_safe_remote_get( $url, $args + array( 'limit_response_size' => 4096 ) );
		}
		if ( is_wp_error( $resp ) ) {
			// Refused addresses, timeouts and unknown hosts all end here; only the last is the link's fault.
			$missing = self::host_missing( $url );

			return array(
				'broken' => $missing,
				'status' => $missing ? (string) $resp->get_error_code() : '',
				'type'   => '',
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		$type = strtolower( (string) wp_remote_retrieve_header( $resp, 'content-type' ) );

		return array(
			'broken' => 404 === $code || 410 === $code || ( $code >= 500 && $code < 600 ),
			'status' => (string) $code,
			'type'   => substr( $type, 0, 120 ),
		);
	}

	/**
	 * Whether DNS knows no address for the host. IP addresses and names outside
	 * ASCII cannot be looked up this way and count as known.
	 */
	private static function host_missing( string $url ): bool {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );

		return 1 === preg_match( '/^[a-z0-9_.-]*[a-z][a-z0-9_.-]*$/i', $host ) && false === gethostbynamel( $host ) && ! checkdnsrr( $host, 'AAAA' );
	}

	private static function record( \WP_Post $post, string $url, string $anchor, string $status, string $content_type ): void {
		global $wpdb;
		$table = Database::broken_links();
		$hash  = md5( $url );
		$now   = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (url, url_hash, status, content_type, anchor, source_id, source_type, source_title, source_url, hits, last_checked)
				VALUES (%s, %s, %s, %s, %s, %d, %s, %s, %s, 1, %s)
				ON DUPLICATE KEY UPDATE status = VALUES(status), content_type = VALUES(content_type), anchor = VALUES(anchor), hits = hits + 1, last_checked = VALUES(last_checked)",
				$url,
				$hash,
				$status,
				$content_type,
				$anchor,
				$post->ID,
				$post->post_type,
				Text::plain( $post->post_title ),
				(string) get_permalink( $post ),
				$now
			)
		);
	}

	/**
	 * @param array<string,mixed> $state
	 */
	private static function finish( array $state ): void {
		$state['running']   = false;
		$state['last_scan'] = time();
		update_option( self::STATE_OPT, $state, false );
	}
}
