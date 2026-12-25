<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\Database;
use NowOpenSeo\Data\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Monitors critical search-engine health conditions (homepage noindex,
 * robots.txt reachability, and XML sitemap validity), integrates them into
 * WordPress Site Health, and sends state-transition email alerts when enabled.
 */
final class SeoAlerts {

	public const STATE_OPTION = 'now_open_seo_alerts_state';
	// Hyphens only: Site Health rewrites just the first underscore of an Ajax action.
	private const AJAX_TEST   = 'now-open-seo-health';

	public static function register(): void {
		add_filter( 'site_status_tests', array( self::class, 'register_site_health' ) );
		add_action( 'wp_ajax_health-check-' . self::AJAX_TEST, array( self::class, 'ajax_site_health' ) );
		add_action( Database::DAILY_EVENT, array( self::class, 'run_cron' ) );
	}

	/**
	 * @param array<string,array<string,mixed>> $tests Registered Site Health tests.
	 * @return array<string,array<string,mixed>>
	 */
	public static function register_site_health( array $tests ): array {
		// The checks request this site, so they must not run while the Site Health screen loads.
		$tests['async']['now_open_seo_health'] = array(
			'label'             => __( 'NOW Open SEO health', 'now-open-seo' ),
			'test'              => self::AJAX_TEST,
			'has_rest'          => false,
			'async_direct_test' => array( self::class, 'site_health_test' ),
		);

		return $tests;
	}

	public static function ajax_site_health(): void {
		check_ajax_referer( 'health-check-site-status' );
		if ( ! current_user_can( 'view_site_health_checks' ) ) {
			wp_send_json_error( null, 403 );
		}
		wp_send_json_success( self::site_health_test() );
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function site_health_test(): array {
		$checks   = self::diagnose();
		$statuses = array_column( $checks, 'status' );
		if ( in_array( 'error', $statuses, true ) ) {
			list( $status, $color, $title ) = array( 'critical', 'red', __( 'Critical SEO issues detected', 'now-open-seo' ) );
		} elseif ( in_array( 'warning', $statuses, true ) ) {
			list( $status, $color, $title ) = array( 'recommended', 'orange', __( 'Some SEO checks could not be completed', 'now-open-seo' ) );
		} else {
			list( $status, $color, $title ) = array( 'good', 'green', __( 'Your site can be crawled and indexed', 'now-open-seo' ) );
		}
		$items = '';
		foreach ( $checks as $check ) {
			if ( 'good' === $status || 'pass' !== $check['status'] ) {
				$items .= '<li>' . esc_html( $check['label'] . ': ' . $check['message'] ) . '</li>';
			}
		}

		return array(
			'label'       => $title,
			'status'      => $status,
			'badge'       => array(
				'label' => 'SEO',
				'color' => $color,
			),
			'description' => '<ul>' . $items . '</ul>',
			'actions'     => 'good' === $status ? '' : '<a href="' . esc_url( admin_url( 'admin.php?page=now-open-seo' ) ) . '">' . esc_html__( 'Open NOW Open SEO Overview', 'now-open-seo' ) . '</a>',
			'test'        => 'now_open_seo_health',
		);
	}

	/**
	 * @return array<string,array{status:string,label:string,message:string}>
	 */
	public static function diagnose(): array {
		$results = array(
			'visibility' => self::check_visibility(),
			'robots_txt' => self::check_robots_txt(),
		);
		if ( Settings::enabled( 'sitemap_enabled' ) && (bool) get_option( 'blog_public' ) ) {
			$results['sitemap'] = self::check_sitemap();
		}

		return $results;
	}

	public static function run_cron(): void {
		if ( ! Settings::enabled( 'seo_alerts_enabled' ) ) {
			return;
		}
		$results    = self::diagnose();
		$last_state = get_option( self::STATE_OPTION, array() );
		$last_state = is_array( $last_state ) ? $last_state : array();
		$new_state  = array();
		$alerts     = array();

		foreach ( $results as $key => $check ) {
			$failing = 'error' === $check['status'];
			// A check that could not run says nothing, so the last known state stays.
			$new_state[ $key ] = 'warning' === $check['status'] ? ! empty( $last_state[ $key ] ) : $failing;
			// Only notify on ok -> error transition to prevent inbox spam.
			if ( $failing && empty( $last_state[ $key ] ) ) {
				$alerts[] = $check;
			}
		}

		if ( ! $alerts ) {
			update_option( self::STATE_OPTION, $new_state, false );
			return;
		}

		$raw        = Settings::text( 'seo_alerts_recipients' ) ?: (string) get_option( 'admin_email' );
		$recipients = array_values( array_filter( array_map( 'sanitize_email', preg_split( '/[,\s]+/', $raw ) ?: array() ), 'is_email' ) );
		if ( ! $recipients ) {
			return;
		}

		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array(
			/* translators: %s: site title. */
			sprintf( __( 'NOW Open SEO detected new problems on %s:', 'now-open-seo' ), $site ),
			'',
		);
		foreach ( $alerts as $alert ) {
			$lines[] = '- ' . $alert['label'] . ': ' . $alert['message'];
		}
		$lines[] = '';
		$lines[] = admin_url( 'admin.php?page=now-open-seo' );

		$sent = wp_mail(
			$recipients,
			/* translators: %s: site title. */
			sprintf( __( '[SEO Alert] %s', 'now-open-seo' ), $site ),
			implode( "\n", $lines )
		);
		if ( $sent ) {
			update_option( self::STATE_OPTION, $new_state, false );
		}
	}

	/**
	 * @return array{status:string,label:string,message:string}
	 */
	private static function check_visibility(): array {
		$label = __( 'Indexing', 'now-open-seo' );
		if ( ! get_option( 'blog_public' ) ) {
			return array(
				'status'  => 'error',
				'label'   => $label,
				'message' => __( 'WordPress discourages search engines from indexing this site (blog_public is off).', 'now-open-seo' ),
			);
		}
		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'     => 10,
				'redirection' => 2,
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'status'  => 'warning',
				'label'   => $label,
				'message' => $response->get_error_message(),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 400 ) {
			return array(
				'status'  => 'error',
				'label'   => $label,
				/* translators: %d: HTTP status code. */
				'message' => sprintf( __( 'Returned HTTP %d.', 'now-open-seo' ), $code ),
			);
		}
		$body = (string) wp_remote_retrieve_body( $response );
		if ( '' !== $body && class_exists( '\DOMDocument' ) ) {
			$prev = libxml_use_internal_errors( true );
			$doc  = new \DOMDocument();
			$doc->loadHTML( '<?xml encoding="utf-8" ?>' . $body );
			libxml_clear_errors();
			libxml_use_internal_errors( $prev );
			$xpath = new \DOMXPath( $doc );
			// Check every robots meta tag case-insensitively (unlike SEOPress checking only item(0)).
			$metas = $xpath->query( '//meta[translate(@name,"ROBOTS","robots")="robots"]/@content' );
			if ( $metas ) {
				foreach ( $metas as $meta ) {
					if ( str_contains( strtolower( (string) $meta->nodeValue ), 'noindex' ) ) {
						return array(
							'status'  => 'error',
							'label'   => $label,
							'message' => __( 'The homepage outputs a noindex robots meta tag.', 'now-open-seo' ),
						);
					}
				}
			}
		}

		return array(
			'status'  => 'pass',
			'label'   => $label,
			'message' => __( 'Homepage allows indexing.', 'now-open-seo' ),
		);
	}

	/**
	 * @return array{status:string,label:string,message:string}
	 */
	private static function check_robots_txt(): array {
		// Crawlers only read robots.txt at the root of the host, also for a site in a subdirectory.
		$home = (array) wp_parse_url( (string) get_option( 'home' ) );
		$url  = ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . '/robots.txt';
		$resp = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 2,
			)
		);
		if ( is_wp_error( $resp ) ) {
			return array(
				'status'  => 'warning',
				'label'   => 'robots.txt',
				'message' => $resp->get_error_message(),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		if ( $code >= 500 ) {
			return array(
				'status'  => 'error',
				'label'   => 'robots.txt',
				/* translators: %d: HTTP status code. */
				'message' => sprintf( __( 'Returned HTTP %d.', 'now-open-seo' ), $code ),
			);
		}
		// With a 4xx answer there are no rules, so crawlers may read everything.
		if ( $code < 400 && self::blocks_all_crawlers( (string) wp_remote_retrieve_body( $resp ) ) ) {
			return array(
				'status'  => 'error',
				'label'   => 'robots.txt',
				'message' => __( 'robots.txt blocks all crawlers from the entire site (Disallow: /).', 'now-open-seo' ),
			);
		}

		return array(
			'status'  => 'pass',
			'label'   => 'robots.txt',
			'message' => __( 'robots.txt does not block crawling.', 'now-open-seo' ),
		);
	}

	/**
	 * Parses robots.txt group by group so a Disallow: / under a specific AI bot
	 * (e.g. GPTBot) never triggers a false positive for User-agent: *.
	 */
	public static function blocks_all_crawlers( string $body ): bool {
		$in_star   = false;
		$seen_rule = false;
		foreach ( preg_split( '/\r?\n/', $body ) ?: array() as $raw ) {
			$line = trim( explode( '#', $raw, 2 )[0] );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^user-agent\s*:\s*(.+)$/i', $line, $m ) ) {
				if ( $seen_rule ) {
					$in_star   = false;
					$seen_rule = false;
				}
				if ( '*' === trim( $m[1] ) ) {
					$in_star = true;
				}
				continue;
			}
			$seen_rule = true;
			if ( $in_star && preg_match( '/^disallow\s*:\s*\/\s*$/i', $line ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return array{status:string,label:string,message:string}
	 */
	private static function check_sitemap(): array {
		$label = __( 'XML sitemap', 'now-open-seo' );
		$url   = get_sitemap_url( 'index' );
		if ( ! is_string( $url ) || '' === $url ) {
			return array(
				'status'  => 'error',
				'label'   => $label,
				'message' => __( 'Core sitemap URL is empty.', 'now-open-seo' ),
			);
		}
		$resp = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'redirection' => 3,
				'headers'     => array( 'Accept' => 'application/xml,text/xml,*/*;q=0.8' ),
			)
		);
		if ( is_wp_error( $resp ) ) {
			return array(
				'status'  => 'warning',
				'label'   => $label,
				'message' => $resp->get_error_message(),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		if ( 200 !== $code ) {
			return array(
				'status'  => 'error',
				'label'   => $label,
				/* translators: %d: HTTP status code. */
				'message' => sprintf( __( 'Returned HTTP %d.', 'now-open-seo' ), $code ),
			);
		}
		$body = (string) wp_remote_retrieve_body( $resp );
		if ( str_starts_with( $body, "\xEF\xBB\xBF" ) ) {
			return array(
				'status'  => 'error',
				'label'   => $label,
				'message' => __( 'Sitemap starts with a UTF-8 BOM, which can break XML parsers.', 'now-open-seo' ),
			);
		}
		$ctype = strtolower( (string) wp_remote_retrieve_header( $resp, 'content-type' ) );
		if ( str_contains( $ctype, 'html' ) ) {
			return array(
				'status'  => 'error',
				'label'   => $label,
				'message' => __( 'Sitemap returned HTML instead of XML.', 'now-open-seo' ),
			);
		}
		$prev = libxml_use_internal_errors( true );
		$xml  = simplexml_load_string( ltrim( $body ), 'SimpleXMLElement', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		if ( false === $xml || ! in_array( $xml->getName(), array( 'sitemapindex', 'urlset' ), true ) ) {
			return array(
				'status'  => 'error',
				'label'   => $label,
				'message' => __( 'Sitemap is not valid XML.', 'now-open-seo' ),
			);
		}

		return array(
			'status'  => 'pass',
			'label'   => $label,
			'message' => __( 'XML sitemap is reachable and valid.', 'now-open-seo' ),
		);
	}
}
