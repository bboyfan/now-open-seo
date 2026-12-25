<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\BreadcrumbTrail;
use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\PostContent;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Data\PrimaryTerm;
use NowOpenSeo\Data\TemplateVariables;
use NowOpenSeo\Domain\Crawl\PageMedia;
use NowOpenSeo\Domain\Meta\ResolvedSeo;
use NowOpenSeo\Domain\Schema\Entities;
use NowOpenSeo\Domain\Schema\ExpandedEntities;
use NowOpenSeo\Domain\Schema\JsonLd;
use NowOpenSeo\Domain\Text;
use NowOpenSeo\Domain\Url;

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
		if ( ! Settings::enabled( 'schema_enabled' ) || in_array( $context->kind, array( 'notfound', 'search', 'other' ), true ) ) {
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
		$locked   = $post && '' !== $post->post_password;
		$language = get_bloginfo( 'language' );
		$type     = self::type( $context );
		$suppressed = 'None' === $type;
		$trail    = BreadcrumbTrail::of( $context, $url );
		$faq      = ! $suppressed && ! $locked && $post && 'FAQPage' === $type
			? Entities::questions( FaqBlocks::extract( PostContent::html( $post ) ) )
			: array();

		/**
		 * Filters the thing a page is about, such as a product. The node needs an @id.
		 * When the editor selects `None`, the primary content entity is omitted while
		 * the site skeleton (Organization, WebSite, WebPage, BreadcrumbList) stays.
		 *
		 * @param ?array<string,mixed> $entity  Schema.org node.
		 * @param PageContext          $context Page being described.
		 */
		$entity = $suppressed ? null : apply_filters( 'now_open_seo_schema_main_entity', self::author_entity( $context ), $context );
		if ( ! $suppressed && ! $locked && null === $entity && $post && in_array( $type, self::ARTICLES, true ) ) {
			$entity = self::article( $context, $type, $home, $url, $language );
		} elseif ( ! $suppressed && ! $locked && null === $entity && $post && isset( ExpandedEntities::FIELDS[ $type ] ) ) {
			$data   = json_decode( (string) SeoMetaStore::get( 'post', $post->ID )->text( 'schema_data' ), true );
			$entity = ExpandedEntities::build( $type, is_array( $data ) ? $data : array(), self::entity_context( $context, $seo, $type ) );
		}
		// Author archives already point mainEntity at the Person node; avoid an unreferenced ItemList.
		$list   = $context->listing && 'author' !== $context->kind ? Entities::item_list( $url, self::listed_posts() ) : null;
		$videos = ! $suppressed && ! $locked && $post && ! $context->listing ? self::video_nodes( $post, $url, $seo->og['image'], $seo->description ) : array();
		if ( 'VideoObject' === ( $entity['@type'] ?? '' ) ) {
			// The page's own video already describes this embed.
			$own    = $entity['contentUrl'] ?? $entity['embedUrl'] ?? null;
			$videos = array_filter( $videos, static fn( array $video ): bool => ( $video['contentUrl'] ?? $video['embedUrl'] ) !== $own );
		}

		$nodes = array(
			'publisher'  => Entities::publisher( $home, self::publisher_data() ),
			'website'    => Entities::website( $home, SeoReader::defaults()->site_name, $language, Settings::text( 'org_alternate_name' ) ?: null ),
			'webpage'    => Entities::web_page(
				$home,
				$url,
				array(
					'type'        => match ( true ) {
						'author' === $context->kind                                 => 'ProfilePage',
						$context->listing                                           => 'CollectionPage',
						in_array( $type, array( 'AboutPage', 'ContactPage' ), true ) => $type,
						array() !== $faq                                            => 'FAQPage',
						default                                                     => 'WebPage',
					},
					'name'        => $seo->title,
					'description' => $seo->description,
					'image'       => $seo->og['image'],
					'language'    => $language,
					'published'   => $post && ! $context->listing && ! $locked ? get_post_time( 'c', true, $post ) : null,
					'created'     => 'author' === $context->kind && $context->user && ( $ts = strtotime( $context->user->user_registered . ' UTC' ) ) > 0 ? gmdate( 'c', $ts ) : null,
					'modified'    => 'author' === $context->kind && $context->user
						? self::author_last_modified( $context->user->ID )
						: ( $post && ! $context->listing && ! $locked ? get_post_modified_time( 'c', true, $post ) : null ),
					'about'       => $context->front ? Entities::ref( $home, 'organization' ) : null,
					'breadcrumb'  => count( $trail ) > 1 ? Entities::ref( $url, 'breadcrumb' ) : null,
					'main_entity' => match ( true ) {
						array() !== $faq                              => $faq,
						is_array( $entity ) && isset( $entity['@id'] ) => array( '@id' => $entity['@id'] ),
						null !== $list                                => array( '@id' => $list['@id'] ),
						default                                       => null,
					},
				)
			),
			'breadcrumb' => count( $trail ) > 1 ? Entities::breadcrumb( $url, $trail ) : null,
			'entity'     => $entity,
			'list'       => $list,
		);

		$extra = array_merge( $videos, $locked ? array() : self::custom_nodes( $context ) );

		/**
		 * Filters the structured data graph.
		 *
		 * @param array<int|string,array<string,mixed>|null> $nodes   Nodes keyed publisher, website, webpage, breadcrumb, entity and list, then video and custom nodes.
		 * @param PageContext                                $context Page being described.
		 */
		return (array) apply_filters( 'now_open_seo_schema_graph', array_merge( $nodes, $extra ), $context );
	}

	private static function type( PageContext $context ): string {
		if ( ! $context->post || $context->listing ) {
			return 'WebPage';
		}

		return SeoMetaStore::get( 'post', $context->post->ID )->text( 'schema_type' ) ?? self::default_type( $context );
	}

	/**
	 * The type of a post without its own choice.
	 */
	public static function default_type( PageContext $context ): string {
		return $context->front || $context->listing ? 'WebPage' : Settings::text( 'pt_' . $context->post_type . '_schema' );
	}

	/**
	 * The page values the typed builders of ExpandedEntities read.
	 *
	 * @param ?string $html Unsaved content for an editor preview.
	 * @return array<string,mixed>
	 */
	public static function entity_context( PageContext $context, ResolvedSeo $seo, string $type, ?string $html = null ): array {
		$post      = $context->post;
		$home      = home_url( '/' );
		$site_name = SeoReader::defaults()->site_name;
		$values    = array(
			'home'           => $home,
			'url'            => '' !== $seo->canonical ? $seo->canonical : $home,
			'title'          => TemplateVariables::title( $context ),
			'description'    => $seo->description,
			'image'          => $seo->og['image'],
			// A draft has no date yet; publishing supplies it.
			'published'      => get_post_time( 'c', true, $post ) ?: gmdate( 'c' ),
			'site_name'      => $site_name,
			'publisher_name' => Settings::text( 'org_name' ) ?: $site_name,
			'publisher_type' => Settings::text( 'org_type' ),
			'timezone'       => wp_timezone_string(),
			'now'            => time(),
		);
		if ( 'JobPosting' === $type ) {
			$values['content'] = wpautop( strip_shortcodes( $html ?? PostContent::html( $post ) ) );
		} elseif ( 'VideoObject' === $type ) {
			$values['videos'] = null === $html ? PostContent::videos( $post, $home ) : PageMedia::videos( $html, $home );
		}

		return $values;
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
				'words'       => Text::word_count( PostContent::text( $post ) ),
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
		$same_as = array( (string) get_the_author_meta( 'url', $user_id ) );
		foreach ( array( 'facebook', 'twitter', 'instagram', 'linkedin', 'youtube', 'x', 'pinterest' ) as $network ) {
			$profile = trim( (string) get_user_meta( $user_id, $network, true ) );
			if ( '' !== $profile ) {
				$same_as[] = $profile;
			}
		}

		$person                         = Entities::person(
			get_author_posts_url( $user_id ),
			(string) get_the_author_meta( 'display_name', $user_id ),
			Text::plain( (string) get_the_author_meta( 'description', $user_id ) ),
			get_avatar_url( $user_id, array( 'size' => 512 ) ) ?: null,
			$same_as
		);
		$person['interactionStatistic'] = array(
			'@type'                => 'InteractionCounter',
			'interactionType'      => 'https://schema.org/WriteAction',
			'userInteractionCount' => (int) count_user_posts( $user_id, 'post', true ),
		);

		return $person;
	}

	private static function author_last_modified( int $user_id ): ?string {
		$latest = get_posts(
			array(
				'author'         => $user_id,
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);
		if ( $latest ) {
			return get_post_modified_time( 'c', true, $latest[0] ) ?: null;
		}
		$user = get_userdata( $user_id );
		$ts   = $user ? strtotime( $user->user_registered . ' UTC' ) : false;

		return false !== $ts && $ts > 0 ? gmdate( 'c', $ts ) : null;
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function publisher_data(): array {
		$setting = static fn( string $id ): string => Settings::text( 'org_' . $id );
		$home    = home_url( '/' );
		$logo    = Url::public_image( $setting( 'logo' ), $home )
			?? Url::public_image( wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'full' ), $home )
			?? Url::public_image( get_site_icon_url(), $home );

		return array(
			'type'           => $setting( 'type' ),
			'name'           => $setting( 'name' ) ?: SeoReader::defaults()->site_name,
			'alternate_name' => $setting( 'alternate_name' ),
			'description'    => $setting( 'description' ),
			'legal_name'     => $setting( 'legal_name' ),
			'logo'           => $logo,
			'email'          => $setting( 'email' ),
			'phone'          => $setting( 'phone' ),
			'address'        => array(
				'street'      => $setting( 'street' ),
				'locality'    => $setting( 'locality' ),
				'region'      => $setting( 'region' ),
				'postal_code' => $setting( 'postal_code' ),
				'country'     => $setting( 'country' ),
			),
			'tax_id'         => $setting( 'tax_id' ),
			'iso6523'        => $setting( 'iso6523' ),
			'price_range'    => $setting( 'price_range' ),
			'opening_hours'  => Settings::lines( 'org_opening_hours' ),
			'latitude'             => $setting( 'latitude' ),
			'longitude'            => $setting( 'longitude' ),
			'cuisine'              => $setting( 'cuisine' ),
			'menu'                 => $setting( 'menu' ),
			'accepts_reservations' => $setting( 'accepts_reservations' ),
			'same_as'              => Settings::lines( 'org_same_as' ),
		);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function video_nodes( \WP_Post $post, string $url, ?string $fallback_image, string $description ): array {
		$found = PostContent::videos( $post, home_url( '/' ) );
		if ( array() === $found ) {
			return array();
		}
		$title       = Text::plain( get_the_title( $post ) );
		$upload_date = (string) get_post_time( 'c', true, $post );
		$nodes       = array();
		foreach ( $found as $index => $video ) {
			$node = Entities::video(
				$url,
				$index,
				array(
					'name'        => $title,
					'description' => '' !== $description ? $description : $title,
					'thumbnail'   => $video['thumbnail'] ?? (string) $fallback_image,
					'upload_date' => $upload_date,
					'content'     => $video['content'],
					'player'      => $video['player'],
				)
			);
			if ( null !== $node ) {
				$nodes[] = $node;
			}
		}

		return $nodes;
	}

	/**
	 * @return array<int,array{name:string,url:?string}>
	 */
	private static function listed_posts(): array {
		global $wp_query;
		$posts = array_filter( (array) ( $wp_query->posts ?? array() ), static fn( mixed $item ): bool => $item instanceof \WP_Post );

		return array_values(
			array_map(
				static fn( \WP_Post $post ): array => array(
					'name' => html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					'url'  => get_permalink( $post ) ?: null,
				),
				$posts
			)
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
