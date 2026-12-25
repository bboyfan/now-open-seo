<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Domain\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Reads questions and answers from Details and Accordion blocks. Only content
 * that visitors can see on the page becomes FAQ data.
 */
final class FaqBlocks {

	/**
	 * @return array<int,array{question:string,answer:string}>
	 */
	public static function extract( string $content ): array {
		return self::walk( parse_blocks( $content ) );
	}

	/**
	 * @param array<int,array<string,mixed>> $blocks Parsed blocks.
	 * @return array<int,array{question:string,answer:string}>
	 */
	private static function walk( array $blocks ): array {
		$items = array();
		foreach ( $blocks as $block ) {
			$item = match ( $block['blockName'] ) {
				'core/details'        => self::details( $block ),
				'core/accordion-item' => self::accordion_item( $block ),
				default               => null,
			};
			if ( null === $item ) {
				array_push( $items, ...self::walk( $block['innerBlocks'] ) );
			} elseif ( '' !== $item['question'] && '' !== $item['answer'] ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * @param array<string,mixed> $block Parsed block.
	 * @return array{question:string,answer:string}
	 */
	private static function details( array $block ): array {
		preg_match( '#<summary[^>]*>(.*?)</summary>#is', $block['innerHTML'], $summary );

		return array(
			'question' => Text::plain( $summary[1] ?? '' ),
			'answer'   => self::text( $block['innerBlocks'] ),
		);
	}

	/**
	 * @param array<string,mixed> $block Parsed block.
	 * @return array{question:string,answer:string}
	 */
	private static function accordion_item( array $block ): array {
		$parts = array_column( $block['innerBlocks'], null, 'blockName' );
		// The toggle icon is decorative and must not end up in the question.
		$heading = preg_replace( '#<span[^>]*toggle-icon[^>]*>.*?</span>#is', '', $parts['core/accordion-heading']['innerHTML'] ?? '' );

		return array(
			'question' => Text::plain( (string) $heading ),
			'answer'   => self::text( $parts['core/accordion-panel']['innerBlocks'] ?? array() ),
		);
	}

	/**
	 * Read static block markup without executing dynamic render callbacks inside wp_head.
	 *
	 * @param array<int,array<string,mixed>> $blocks Parsed blocks.
	 */
	private static function text( array $blocks ): string {
		$parts = array();
		foreach ( $blocks as $block ) {
			if ( ! empty( $block['innerHTML'] ) ) {
				$parts[] = $block['innerHTML'];
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$parts[] = self::text( $block['innerBlocks'] );
			}
		}

		return Text::plain( strip_shortcodes( implode( ' ', $parts ) ) );
	}
}
