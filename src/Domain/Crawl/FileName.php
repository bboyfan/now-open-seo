<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Crawl;

use NowOpenSeo\Domain\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Normalizes uploaded filenames: removes Latin diacritics and special symbols,
 * replaces bullet separators with hyphens, strips question marks, preserves
 * valid CJK characters, and lowercases ASCII letters.
 */
final class FileName {

	private const REPLACE = array(
		'•' => '-',
		'·' => '-',
		'©' => 'copy',
		'ñ' => 'n',
		'Ñ' => 'n',
		'ß' => 'ss',
		'æ' => 'ae',
		'Æ' => 'ae',
		'œ' => 'oe',
		'Œ' => 'oe',
		'ø' => 'o',
		'Ø' => 'o',
		'ł' => 'l',
		'Ł' => 'l',
		'ð' => 'd',
		'Ð' => 'd',
		'À' => 'a',
		'Á' => 'a',
		'Â' => 'a',
		'Ã' => 'a',
		'Ä' => 'a',
		'Å' => 'a',
		'à' => 'a',
		'á' => 'a',
		'â' => 'a',
		'ã' => 'a',
		'ä' => 'a',
		'å' => 'a',
		'Ç' => 'c',
		'ç' => 'c',
		'È' => 'e',
		'É' => 'e',
		'Ê' => 'e',
		'Ë' => 'e',
		'è' => 'e',
		'é' => 'e',
		'ê' => 'e',
		'ë' => 'e',
		'Ì' => 'i',
		'Í' => 'i',
		'Î' => 'i',
		'Ï' => 'i',
		'ì' => 'i',
		'í' => 'i',
		'î' => 'i',
		'ï' => 'i',
		'Ò' => 'o',
		'Ó' => 'o',
		'Ô' => 'o',
		'Õ' => 'o',
		'Ö' => 'o',
		'ò' => 'o',
		'ó' => 'o',
		'ô' => 'o',
		'õ' => 'o',
		'ö' => 'o',
		'Ù' => 'u',
		'Ú' => 'u',
		'Û' => 'u',
		'Ü' => 'u',
		'ù' => 'u',
		'ú' => 'u',
		'û' => 'u',
		'ü' => 'u',
		'Ý' => 'y',
		'ý' => 'y',
		'ÿ' => 'y',
	);

	public static function clean( string $filename ): string {
		$clean = Text::utf8( $filename );
		$clean = strtr( $clean, self::REPLACE );
		$dot   = strrpos( $clean, '.' );
		if ( false !== $dot && $dot > 0 ) {
			$name = substr( $clean, 0, $dot );
			$ext  = strtolower( str_replace( '?', '', substr( $clean, $dot ) ) );
		} else {
			$name = $clean;
			$ext  = '';
		}
		$name = str_replace( '?', '', $name );
		// Marks carry the vowels of Thai and Indic scripts.
		$name = (string) preg_replace( '/[\x{00A0}\s]+/u', '-', $name );
		$name = (string) preg_replace( '/[^\p{L}\p{M}\p{N}._-]+/u', '', $name );
		$name = (string) preg_replace( '/-{2,}/', '-', $name );
		$name = trim( $name, '-._' );
		if ( '' === $name ) {
			$name = 'file';
		}

		return strtolower( $name ) === $name ? $name . $ext : (string) preg_replace_callback( '/[A-Z]+/', static fn( array $m ): string => strtolower( $m[0] ), $name ) . $ext;
	}
}
