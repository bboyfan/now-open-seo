<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Crawl;

use NowOpenSeo\Domain\Url;

defined( 'ABSPATH' ) || exit;

final class IndexNow {

	public const ENDPOINT   = 'https://api.indexnow.org/indexnow';
	public const BATCH_SIZE = 1000;

	/**
	 * The key is derived from the site secret, so it needs no storage and
	 * changes when the site moves to another address.
	 */
	public static function key( string $secret, string $home ): string {
		return hash_hmac( 'sha256', "now-open-seo:indexnow:v1\0" . $home, $secret );
	}

	/**
	 * URLs to submit after a page changed. A page that moved or stopped being
	 * public is submitted under its old URL so engines drop it.
	 *
	 * @param ?string $before Public URL before the change, null when it was not public.
	 * @param ?string $after  Public URL after the change, null when it is not public.
	 * @return string[]
	 */
	public static function changed_urls( ?string $before, ?string $after ): array {
		return array_values( array_unique( array_filter( array( $before, $after ) ) ) );
	}

	/**
	 * @param string[] $urls Absolute URLs.
	 * @return array<int,array<string,mixed>> Request bodies for this host only.
	 */
	public static function payloads( string $key, string $key_location, array $urls ): array {
		$origin = Url::origin( $key_location );
		$urls   = array_map( static fn( string $url ): string => explode( '#', $url, 2 )[0], $urls );
		$urls   = array_values( array_unique( array_filter( $urls, static fn( string $url ): bool => null !== $origin && Url::origin( $url ) === $origin ) ) );

		return array_map(
			static fn( array $batch ): array => array(
				'host'        => explode( '://', $origin )[1],
				'key'         => $key,
				'keyLocation' => $key_location,
				'urlList'     => $batch,
			),
			array_chunk( $urls, self::BATCH_SIZE )
		);
	}

	public static function is_retryable( int $status ): bool {
		return 0 === $status || 408 === $status || 429 === $status || $status >= 500;
	}
}
