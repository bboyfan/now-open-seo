<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrites the template variables of another SEO plugin into ours. A variable
 * without an equivalent is removed, so it never reaches a page verbatim.
 */
final class VariableMap {

	private const COMMON = array(
		'sep'              => 'sep',
		'sitename'         => 'sitename',
		'sitedesc'         => 'tagline',
		'title'            => 'title',
		'excerpt'          => 'excerpt',
		'date'             => 'date',
		'modified'         => 'modified',
		'page'             => 'page',
		'currentyear'      => 'year',
		'currentmonth'     => 'month',
		'term_description' => 'term_description',
	);

	private const VARIABLES = array(
		'seopress' => array(
			'sitetitle'               => 'sitename',
			'tagline'                 => 'tagline',
			'post_title'              => 'title',
			'term_title'              => 'title',
			'_category_title'         => 'title',
			'tag_title'               => 'title',
			'archive_title'           => 'title',
			'archive_date'            => 'title',
			'post_excerpt'            => 'excerpt',
			'post_content'            => 'excerpt',
			'wc_single_short_desc'    => 'excerpt',
			'wc_single_price'         => 'wc_price',
			'wc_get_price'            => 'wc_price',
			'wc_single_price_exc_tax' => 'wc_price_ex_tax',
			'wc_sku'                  => 'wc_sku',
			'post_category'           => 'category',
			'post_tag'                => 'tags',
			'post_author'             => 'author',
			'author_bio'              => 'author_bio',
			'post_date'               => 'date',
			'post_modified_date'      => 'modified',
			'current_pagination'      => 'page',
			'cpt_plural'              => 'post_type_plural',
			'_category_description'   => 'term_description',
			'tag_description'         => 'term_description',
			'search_keywords'         => 'search',
			'wc_single_cat'           => 'tax:product_cat',
			'wc_single_tag'           => 'tax:product_tag',
		),
		'yoast'    => array(
			'term_title'           => 'title',
			'archive_title'        => 'title',
			'excerpt_only'         => 'excerpt',
			'wc_shortdesc'         => 'excerpt',
			'category'             => 'category',
			'primary_category'     => 'category',
			'tag'                  => 'tags',
			'name'                 => 'author',
			'user_description'     => 'author_bio',
			'pt_single'            => 'post_type',
			'pt_plural'            => 'post_type_plural',
			'parent_title'         => 'parent',
			'category_description' => 'term_description',
			'tag_description'      => 'term_description',
			'searchphrase'         => 'search',
		),
		'rankmath' => array(
			'term'                   => 'title',
			'excerpt_only'           => 'excerpt',
			'wc_shortdesc'           => 'excerpt',
			'category'               => 'category',
			'primary_category'       => 'category',
			'primary_taxonomy_terms' => 'category',
			'categories'             => 'tax:category',
			'tag'                    => 'tags',
			'tags'                   => 'tags',
			'name'                   => 'author',
			'post_author'            => 'author',
			'user_description'       => 'author_bio',
			'pt_single'              => 'post_type',
			'pt_plural'              => 'post_type_plural',
			'parent_title'           => 'parent',
			'search_query'           => 'search',
		),
	);

	/**
	 * Variable families named by a prefix. Longer prefixes come first.
	 */
	private const PREFIXES = array(
		'seopress' => array(
			'_cf_' => 'meta:',
			'_ct_' => 'tax:',
		),
		'yoast'    => array(
			'ct_desc_' => '',
			'cf_'      => 'meta:',
			'ct_'      => 'tax:',
		),
	);

	/**
	 * Rank Math variables that take the field or taxonomy name in parentheses.
	 */
	private const FUNCTIONS = array(
		'customfield' => 'meta:',
		'customterm'  => 'tax:',
	);

	/**
	 * @param string $source seopress, yoast or rankmath.
	 */
	public static function convert( string $source, string $template ): string {
		$pattern   = 'rankmath' === $source
			? '/(?<!\d)%([a-z][a-z0-9_]*)(?:\(([^()%]*)\))?%/i'
			: '/%%((?:_cf|_ct|_ucf|cf|ct)_[^%\r\n]+|[a-z0-9_]+)%%/i';
		$converted = preg_replace_callback(
			$pattern,
			static function ( array $found ) use ( $source ): string {
				$name = self::name( $source, $found[1], $found[2] ?? '' );

				return '' === $name ? '' : "%%{$name}%%";
			},
			$template
		) ?? '';

		return trim( preg_replace( '/ {2,}/', ' ', $converted ) ?? '' );
	}

	/**
	 * Our name for a variable, or an empty string when there is none.
	 */
	private static function name( string $source, string $variable, string $argument ): string {
		$lower = strtolower( $variable );
		if ( 'rankmath' === $source && isset( self::FUNCTIONS[ $lower ] ) ) {
			return '' === trim( $argument ) ? '' : self::FUNCTIONS[ $lower ] . trim( $argument );
		}
		foreach ( self::PREFIXES[ $source ] ?? array() as $prefix => $group ) {
			if ( str_starts_with( $lower, $prefix ) ) {
				$arg = trim( substr( $variable, strlen( $prefix ) ) );

				return '' === $group || '' === $arg ? '' : $group . $arg;
			}
		}

		return self::VARIABLES[ $source ][ $lower ] ?? self::COMMON[ $lower ] ?? '';
	}
}
