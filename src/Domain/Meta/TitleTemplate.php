<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Meta;

use NowOpenSeo\Domain\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Renders `%%variable%%` templates. Unknown or empty variables disappear, and
 * separators left dangling next to them are removed.
 */
final class TitleTemplate {

	/**
	 * @param array<string,string|callable():string> $variables Values keyed by variable name; callables run only when used.
	 */
	public static function render( string $template, array $variables, string $separator ): string {
		$mark = "\x1F";
		$text = preg_replace_callback(
			'/%%([a-z0-9_]+(?::[^%\r\n]+)?)%%/i',
			static function ( array $matched ) use ( $variables, $mark ): string {
				$name = strtolower( $matched[1] );
				if ( 'sep' === $name ) {
					return $mark;
				}
				// `%%meta:field_name%%` style variables keep the case of their argument.
				if ( str_contains( $matched[1], ':' ) ) {
					list( $group, $argument ) = explode( ':', $matched[1], 2 );
					$resolver                 = $variables[ strtolower( $group ) . ':' ] ?? null;

					return is_callable( $resolver ) ? trim( (string) $resolver( $argument ) ) : '';
				}
				$value = $variables[ $name ] ?? '';
				if ( is_callable( $value ) ) {
					return trim( (string) $value() );
				}

				return is_scalar( $value ) ? trim( (string) $value ) : '';
			},
			Text::utf8( $template )
		) ?? '';

		$text  = Text::utf8( $text );
		$text  = preg_replace( '/\s+/u', ' ', $text ) ?? '';
		$text  = preg_replace( "/(?:\s*{$mark}\s*)+/u", $mark, $text ) ?? '';
		$glue  = '' === trim( $separator ) ? ' ' : ' ' . trim( $separator ) . ' ';

		return str_replace( $mark, $glue, trim( $text, " {$mark}" ) );
	}
}
