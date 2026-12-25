<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Feature\TemplatePreview;

defined( 'ABSPATH' ) || exit;

/**
 * A title or description template with variable buttons and a live example.
 */
final class TemplateField {

	/**
	 * Variables worth offering for a family of pages.
	 *
	 * @param string $family      pt, tax, archive, home, author, date, search or notfound.
	 * @param bool   $description For a description instead of a title.
	 * @return array<string,string> Labels keyed by variable name.
	 */
	public static function variables( string $family, bool $description = false ): array {
		$labels = array(
			'title'            => __( 'Title', 'now-open-seo' ),
			'sitename'         => __( 'Site title', 'now-open-seo' ),
			'tagline'          => __( 'Tagline', 'now-open-seo' ),
			'sep'              => __( 'Separator', 'now-open-seo' ),
			'page'             => __( 'Page number', 'now-open-seo' ),
			'excerpt'          => __( 'Excerpt', 'now-open-seo' ),
			'category'         => __( 'Category', 'now-open-seo' ),
			'author'           => __( 'Author', 'now-open-seo' ),
			'author_bio'       => __( 'Author biography', 'now-open-seo' ),
			'year'             => __( 'Current year', 'now-open-seo' ),
			'term_description' => __( 'Term description', 'now-open-seo' ),
			'search'           => __( 'Search term', 'now-open-seo' ),
		);
		$names  = $description
			? match ( $family ) {
				'pt'     => array( 'excerpt', 'title', 'category', 'sitename' ),
				'tax'    => array( 'term_description', 'title', 'sitename' ),
				'home'   => array( 'tagline', 'sitename' ),
				'author' => array( 'author_bio', 'title', 'sitename' ),
				default  => array( 'title', 'sitename' ),
			}
			: match ( $family ) {
				'pt'       => array( 'title', 'sitename', 'sep', 'category', 'author', 'year', 'page' ),
				'home'     => array( 'sitename', 'tagline', 'sep', 'page' ),
				'search'   => array( 'search', 'sitename', 'sep', 'page' ),
				'notfound' => array( 'title', 'sitename', 'sep' ),
				default    => array( 'title', 'sitename', 'sep', 'page' ),
			};

		return array_replace( array_flip( $names ), array_intersect_key( $labels, array_flip( $names ) ) );
	}

	public static function render( string $id, string $name, string $value, bool $multiline ): void {
		$sample = TemplatePreview::preview( $id, $value );
		printf( '<div class="now-open-seo-template" data-setting="%s">', esc_attr( $id ) );
		if ( $multiline ) {
			printf( '<textarea rows="2" id="%s" name="%s">%s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( $value ) );
		} else {
			printf( '<input type="text" id="%s" name="%s" value="%s" />', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
		}
		echo '<div class="now-open-seo-variables" role="group" aria-label="' . esc_attr__( 'Insert a variable', 'now-open-seo' ) . '">';
		foreach ( self::variables( strtok( $id, '_' ), str_ends_with( $id, '_description' ) ) as $variable => $label ) {
			printf( '<button type="button" data-variable="%s">%s</button>', esc_attr( $variable ), esc_html( $label ) );
		}
		echo '</div>';
		if ( null !== $sample['text'] ) {
			list( $width, , $max ) = $sample['length']['values'];
			printf(
				'<p class="now-open-seo-sample"><span>%s</span> <output for="%s">%s</output> <small class="is-%s" data-max="%d">%s</small></p>',
				esc_html__( 'Example:', 'now-open-seo' ),
				esc_attr( $id ),
				esc_html( '' === $sample['text'] ? '–' : $sample['text'] ),
				esc_attr( $sample['length']['status'] ),
				absint( $max ),
				esc_html( $width . ' / ' . $max )
			);
		}
		echo '</div>';
	}
}
