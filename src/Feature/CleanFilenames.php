<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Crawl\FileName;

defined( 'ABSPATH' ) || exit;

/**
 * Cleans uploaded filenames when enabled in settings.
 */
final class CleanFilenames {

	public static function register(): void {
		// Before core sanitizes the name, so its double extension protection has the last word.
		add_filter( 'wp_handle_upload_prefilter', array( self::class, 'upload' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( self::class, 'upload' ) );
	}

	/**
	 * @param array<string,mixed> $file One entry of $_FILES.
	 * @return array<string,mixed>
	 */
	public static function upload( array $file ): array {
		$file['name'] = self::filter( (string) $file['name'] );

		return $file;
	}

	public static function filter( string $filename ): string {
		if ( ! Settings::enabled( 'clean_filename' ) ) {
			return $filename;
		}

		return FileName::clean( remove_accents( wp_check_invalid_utf8( $filename, true ) ) );
	}
}
