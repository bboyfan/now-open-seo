<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

use NowOpenSeo\Domain\Meta\TitleTemplate;
use NowOpenSeo\Domain\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Values for `%%variable%%` templates. Costly values are closures, so only
 * the variables a template uses are computed.
 */
final class TemplateVariables {

	private const DESCRIPTION_WIDTH = 160;

	/**
	 * @param ?array{title?:string,excerpt?:string,content?:string} $draft Unsaved editor values that replace the stored post.
	 */
	public static function render( string $template, PageContext $context, ?array $draft = null ): string {
		return str_contains( $template, '%%' )
			? TitleTemplate::render( $template, self::values( $context, $draft ), Settings::text( 'separator' ) )
			: $template;
	}

	/**
	 * @param ?array{title?:string,excerpt?:string,content?:string} $draft Unsaved editor values.
	 * @return array<string,string|callable>
	 */
	private static function values( PageContext $context, ?array $draft ): array {
		$post      = $context->post;
		$author_id = $context->user->ID ?? (int) ( $post->post_author ?? 0 );
		$values    = array(
			'title'            => static fn(): string => $draft['title'] ?? self::title( $context ),
			'sitename'         => static fn(): string => self::decode( get_bloginfo( 'name' ) ),
			'tagline'          => static fn(): string => self::decode( get_bloginfo( 'description' ) ),
			/* translators: %d: page number of a paginated list. */
			'page'             => static fn(): string => $context->page > 1 ? sprintf( __( 'Page %d', 'now-open-seo' ), $context->page ) : '',
			'excerpt'          => static fn(): string => $post ? self::excerpt( $post, $draft ) : '',
			'category'         => static fn(): string => $post ? self::decode( (string) ( PrimaryTerm::of( $post )->name ?? '' ) ) : '',
			'tags'             => static fn(): string => $post ? self::term_names( $post, 'post_tag' ) : '',
			'author'           => static fn(): string => $author_id ? self::decode( (string) get_the_author_meta( 'display_name', $author_id ) ) : '',
			'author_bio'       => static fn(): string => $author_id ? Text::truncate( Text::plain( (string) get_the_author_meta( 'description', $author_id ) ), self::DESCRIPTION_WIDTH ) : '',
			'date'             => static fn(): string => $post ? (string) get_the_date( '', $post ) : ( 'date' === $context->kind ? self::title( $context ) : '' ),
			'modified'         => static fn(): string => $post ? (string) get_the_modified_date( '', $post ) : '',
			'year'             => static fn(): string => wp_date( 'Y' ),
			'month'            => static fn(): string => wp_date( 'F' ),
			'post_type'        => static fn(): string => $context->post_type ? self::decode( (string) ( get_post_type_object( $context->post_type )->labels->singular_name ?? '' ) ) : '',
			'post_type_plural' => static fn(): string => $context->post_type ? self::decode( (string) ( get_post_type_object( $context->post_type )->labels->name ?? '' ) ) : '',
			'parent'           => static fn(): string => $post && $post->post_parent ? self::decode( get_the_title( $post->post_parent ) ) : '',
			'term_description' => static fn(): string => $context->term ? Text::truncate( Text::plain( $draft['content'] ?? $context->term->description ), self::DESCRIPTION_WIDTH ) : self::archive_description( $context ),
			'search'           => static fn(): string => 'search' === $context->kind ? (string) get_search_query( false ) : '',
			'meta:'            => static function ( string $key ) use ( $context, $post ): string {
				if ( $post && '' === $post->post_password && ! is_protected_meta( $key, 'post' ) ) {
					return Text::plain( Text::clean( get_post_meta( $post->ID, $key, true ) ) ?? '' );
				}
				if ( $context->term && ! is_protected_meta( $key, 'term' ) ) {
					return Text::plain( Text::clean( get_term_meta( $context->term->term_id, $key, true ) ) ?? '' );
				}

				return '';
			},
			'tax:'             => static fn( string $taxonomy ): string => $post ? self::term_names( $post, $taxonomy ) : '',
		);

		/**
		 * Filters template variables.
		 *
		 * @param array<string,string|callable> $values  Strings, or callables evaluated on use.
		 * @param PageContext                   $context Page being described.
		 */
		return (array) apply_filters( 'now_open_seo_template_variables', $values, $context );
	}

	public static function title( PageContext $context ): string {
		return self::decode(
			match ( $context->kind ) {
				'home'     => get_bloginfo( 'name' ),
				'post'     => get_the_title( $context->post ),
				'term'     => $context->term->name,
				'author'   => $context->user->display_name,
				'date'     => wp_strip_all_tags( get_the_archive_title() ),
				'archive'  => (string) ( get_post_type_object( $context->post_type )->labels->name ?? '' ),
				'search'   => (string) get_search_query( false ),
				'notfound' => __( 'Page not found', 'now-open-seo' ),
				default    => '',
			}
		);
	}

	/**
	 * @param ?array{excerpt?:string,content?:string} $draft Unsaved editor values.
	 */
	private static function excerpt( \WP_Post $post, ?array $draft ): string {
		if ( '' !== $post->post_password ) {
			return '';
		}
		$excerpt = trim( $draft['excerpt'] ?? $post->post_excerpt );
		$content = isset( $draft['content'] ) ? (string) $draft['content'] : PostContent::html( $post );
		$source  = '' !== $excerpt ? $excerpt : excerpt_remove_blocks( $content );

		return Text::truncate( Text::plain( strip_shortcodes( $source ) ), self::DESCRIPTION_WIDTH );
	}

	private static function archive_description( PageContext $context ): string {
		return 'archive' === $context->kind ? Text::truncate( Text::plain( (string) ( get_post_type_object( $context->post_type )->description ?? '' ) ), self::DESCRIPTION_WIDTH ) : '';
	}

	private static function term_names( \WP_Post $post, string $taxonomy ): string {
		$terms = get_the_terms( $post, $taxonomy );

		return is_array( $terms ) ? implode( ', ', array_map( static fn( \WP_Term $term ): string => self::decode( $term->name ), $terms ) ) : '';
	}

	private static function decode( string $text ): string {
		return trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}
}
