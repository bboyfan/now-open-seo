<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\BreadcrumbTrail;
use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Data\PrimaryTerm;
use NowOpenSeo\Data\TemplateVariables;
use NowOpenSeo\Domain\Schema\Entities;
use NowOpenSeo\Domain\Schema\JsonLd;
use NowOpenSeo\Domain\Text;

defined( 'ABSPATH' ) || exit;

/**
 * One connected JSON-LD graph per page.
 */
final class SchemaGraph {

	private const ARTICLES = array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' );

	public static function register(): void {
		add_action( 'wp_head', array( self::class, 'print' ), 2 );
	}

	public static function print(): void {
		$context = PageContext::current();
		if ( ! Settings::enabled( 'schema_enabled' ) || in_array( $context->kind, array( 'notfound', 'search' ), true ) ) {
			return;
		}
		$json = JsonLd::graph( self::nodes( $context ) );
		if ( '' !== $json ) {
			echo '<script type="application/ld+json">' . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON_HEX_TAG and JSON_HEX_AMP make the JSON safe inside a script element.
		}
	}

	/**
	 * @return array<int|string,array<string,mixed>|null>
	 */
	private static function nodes( PageContext $context ): array {
		$home     = home_url( '/' );
		$seo      = SeoReader::current();
		$url      = '' !== $seo->canonical ? $seo->canonical : $home;
		$post     = $context->post;
		$language = get_bloginfo( 'language' );
		$type     = self::type( $context );
		$trail    = BreadcrumbTrail::of( $context );
		$list     = $context->listing ? Entities::item_list( $url, self::listed_posts() ) : null;
		$faq      = 'FAQPage' === $type && '' === $post->post_password ? Entities::questions( FaqBlocks::extract( $post->post_content ) ) : array();

		/**
		 * Filters the thing a page is about, such as a product. The node needs an @id.
		 *
		 * @param ?array<string,mixed> $entity  Schema.org node.
		 * @param PageContext          $context Page being described.
		 */
		$entity = apply_filters( 'now_open_seo_schema_main_entity', self::author_entity( $context ), $context );
		if ( null === $entity && in_array( $type, self::ARTICLES, true ) ) {
			$entity = self::article( $context, $type, $home, $url, $language );
		}

		$nodes = array(
			'publisher'  => Entities::publisher( $home, self::publisher_data() ),
			'website'    => Entities::website( $home, SeoReader::defaults()->site_name, $language ),
			'webpage'    => Entities::web_page(
				$home,
				$url,
				array(
					'type'        => match ( true ) {
						'author' === $context->kind                              => 'ProfilePage',
						$context->listing                                        => 'CollectionPage',
						in_array( $type, array( 'AboutPage', 'ContactPage' ), true ) => $type,
						array() !== $faq                                         => 'FAQPage',
						default                                                  => 'WebPage',
					},
					'name'        => $seo->title,
					'description' => $seo->description,
					'image'       => $seo->og['image'],
					'language'    => $language,
					'published'   => $post && ! $context->listing ? get_post_time( 'c', true, $post ) : null,
					'modified'    => $post && ! $context->listing ? get_post_modified_time( 'c', true, $post ) : null,
					'about'       => $context->front ? Entities::ref( $home, 'organization' ) : null,
					'breadcrumb'  => count( $trail ) > 1 ? Entities::ref( $url, 'breadcrumb' ) : null,
					'main_entity' => match ( true ) {
						array() !== $faq                       => $faq,
						is_array( $entity ) && isset( $entity['@id'] ) => array( '@id' => $entity['@id'] ),
						null !== $list                         => array( '@id' => $list['@id'] ),
						default                                => null,
					},
				)
			),
			'breadcrumb' => count( $trail ) > 1 ? Entities::breadcrumb( $url, $trail ) : null,
			'entity'     => $entity,
			'list'       => $list,
		);

		/**
		 * Filters the structured data graph.
		 *
		 * @param array<int|string,array<string,mixed>|null> $nodes   Nodes keyed publisher, website, webpage, breadcrumb, entity and list, then custom nodes.
		 * @param PageContext                                $context Page being described.
		 */
		return (array) apply_filters( 'now_open_seo_schema_graph', array_merge( $nodes, self::custom_nodes( $context ) ), $context );
	}

	private static function type( PageContext $context ): string {
		if ( ! $context->post || $context->listing ) {
			return 'WebPage';
		}

		return SeoMetaStore::get( 'post', $context->post->ID )->text( 'schema_type' )
			?? ( $context->front ? 'WebPage' : Settings::text( 'pt_' . $context->post_type . '_schema' ) );
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function article( PageContext $context, string $type, string $home, string $url, string $language ): array {
		$post   = $context->post;
		$seo    = SeoReader::current();
		$author = (int) $post->post_author;
		$tags   = get_the_terms( $post, 'post_tag' );

		return Entities::article(
			$home,
			$url,
			array(
				'type'        => $type,
				'headline'    => TemplateVariables::title( $context ),
				'description' => $seo->description,
				'images'      => array_filter( array( $seo->og['image'] ) ),
				'published'   => get_post_time( 'c', true, $post ),
				'modified'    => get_post_modified_time( 'c', true, $post ),
				'author'      => $author ? self::person( $author ) : null,
				'section'     => PrimaryTerm::of( $post )->name ?? null,
				'keywords'    => is_array( $tags ) ? wp_list_pluck( $tags, 'name' ) : null,
				'words'       => Text::word_count( Text::plain( $post->post_content ) ),
				'language'    => $language,
			)
		);
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function author_entity( PageContext $context ): ?array {
		return $context->user ? self::person( $context->user->ID ) : null;
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function person( int $user_id ): array {
		return Entities::person(
			get_author_posts_url( $user_id ),
			(string) get_the_author_meta( 'display_name', $user_id ),
			Text::plain( (string) get_the_author_meta( 'description', $user_id ) ),
			get_avatar_url( $user_id ) ?: null,
			array( (string) get_the_author_meta( 'url', $user_id ) )
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function publisher_data(): array {
		$setting = static fn( string $id ): string => Settings::text( 'org_' . $id );
		$icon    = get_site_icon_url();

		return array(
			'type'          => $setting( 'type' ),
			'name'          => $setting( 'name' ) ?: SeoReader::defaults()->site_name,
			'legal_name'    => $setting( 'legal_name' ),
			'logo'          => $setting( 'logo' ) ?: ( wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'full' ) ?: $icon ),
			'email'         => $setting( 'email' ),
			'phone'         => $setting( 'phone' ),
			'address'       => array(
				'street'      => $setting( 'street' ),
				'locality'    => $setting( 'locality' ),
				'region'      => $setting( 'region' ),
				'postal_code' => $setting( 'postal_code' ),
				'country'     => $setting( 'country' ),
			),
			'tax_id'        => $setting( 'tax_id' ),
			'price_range'   => $setting( 'price_range' ),
			'opening_hours' => Settings::lines( 'org_opening_hours' ),
			'latitude'      => $setting( 'latitude' ),
			'longitude'     => $setting( 'longitude' ),
			'same_as'       => Settings::lines( 'org_same_as' ),
		);
	}

	/**
	 * @return array<int,array{name:string,url:?string}>
	 */
	private static function listed_posts(): array {
		global $wp_query;

		return array_map(
			static fn( \WP_Post $post ): array => array(
				'name' => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				'url'  => get_permalink( $post ) ?: null,
			),
			$wp_query->posts ?? array()
		);
	}

	/**
	 * Nodes an editor wrote by hand. String values may use template variables.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function custom_nodes( PageContext $context ): array {
		$json  = $context->object_id() ? SeoMetaStore::get( $context->object_type(), $context->object_id() )->text( 'custom_schema' ) : null;
		$nodes = null === $json ? null : JsonLd::parse( $json );
		if ( null === $nodes ) {
			return array();
		}
		array_walk_recursive(
			$nodes,
			static function ( mixed &$value ) use ( $context ): void {
				$value = is_string( $value ) ? TemplateVariables::render( $value, $context ) : $value;
			}
		);

		return $nodes;
	}
}
