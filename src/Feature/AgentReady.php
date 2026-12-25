<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\PageContext;
use NowOpenSeo\Data\PostContent;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\SeoReader;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Crawl\Markdown;
use NowOpenSeo\Domain\Text;
use NowOpenSeo\Mcp\McpSettings;

defined( 'ABSPATH' ) || exit;

/**
 * Agent Readiness (opt-in): HTTP Link headers, robots.txt Content-Signal
 * directive, Markdown content negotiation (`Accept: text/markdown` or
 * `?format=md`), and `/.well-known/*` discovery cards.
 */
final class AgentReady {

	public static function register(): void {
		if ( ! Settings::enabled( 'agent_ready_enabled' ) ) {
			return;
		}
		// Run at template_redirect (after query_posts) so is_singular/is_home/is_front_page work.
		add_action( 'template_redirect', array( self::class, 'send_link_headers' ), 1 );
		add_filter( 'robots_txt', array( self::class, 'content_signal' ), 99, 2 );
		// After access checks and canonical redirects, which also use this hook.
		add_action( 'template_redirect', array( self::class, 'negotiate_markdown' ), 100 );
		VirtualFiles::add( '/.well-known/mcp.json', 'application/json', array( self::class, 'mcp_card' ) );
		VirtualFiles::add( '/.well-known/api-catalog', 'application/linkset+json', array( self::class, 'api_catalog' ) );
		VirtualFiles::add( '/.well-known/agent-card.json', 'application/json', array( self::class, 'agent_card' ) );
		VirtualFiles::add( '/.well-known/agent-skills/index.json', 'application/json', array( self::class, 'skills_index' ) );
		VirtualFiles::add( '/.well-known/agent-skills.json', 'application/json', array( self::class, 'skills_index' ) );
		VirtualFiles::add( '/.well-known/agent-skills/search.json', 'application/json', array( self::class, 'skill_search' ) );
		VirtualFiles::add( '/.well-known/agent-skills/fetch-markdown.json', 'application/json', array( self::class, 'skill_markdown' ) );
	}

	public static function send_link_headers(): void {
		if ( is_admin() || headers_sent() ) {
			return;
		}
		$headers = array();
		$markdown = is_singular( self::markdown_types() ) ? '' !== self::public_html( get_queried_object() ) : is_home() || is_front_page();
		if ( $markdown ) {
			$md_url    = add_query_arg( 'format', 'md', remove_query_arg( 'format', home_url( Request::path() ) ) );
			$headers[] = '<' . esc_url_raw( $md_url ) . '>; rel="alternate"; type="text/markdown"';
			header( 'Vary: Accept', false );
		}
		if ( Settings::enabled( 'sitemap_enabled' ) && (bool) get_option( 'blog_public' ) ) {
			$sitemap = get_sitemap_url( 'index' );
			if ( is_string( $sitemap ) && '' !== $sitemap ) {
				$headers[] = '<' . esc_url_raw( $sitemap ) . '>; rel="sitemap"; type="application/xml"';
			}
		}
		if ( Settings::enabled( 'llms_enabled' ) && (bool) get_option( 'blog_public' ) ) {
			$headers[] = '<' . esc_url_raw( home_url( LlmsTxt::PATH ) ) . '>; rel="describedby"; type="text/plain"';
		}
		foreach ( $headers as $header ) {
			if ( 0 === preg_match( '/[\r\n\0]/', $header ) ) {
				header( 'Link: ' . $header, false );
			}
		}
	}

	public static function content_signal( string $output, mixed $public ): string {
		if ( ! $public || false !== stripos( $output, 'Content-Signal:' ) ) {
			return $output;
		}
		$input    = Settings::enabled( 'ai_search' ) ? 'yes' : 'no';
		$training = Settings::enabled( 'ai_training' ) ? 'yes' : 'no';
		// search=yes: the switches are about AI use, search engines stay welcome.
		$block = "# Content Signals\nUser-agent: *\nContent-Signal: search=yes, ai-input={$input}, ai-train={$training}\n";

		return rtrim( $output ) . "\n\n" . $block;
	}

	public static function negotiate_markdown(): void {
		$singular = is_singular( self::markdown_types() );
		if ( ! ( $singular || is_home() || is_front_page() ) ) {
			return;
		}
		$accept = (string) wp_unslash( $_SERVER['HTTP_ACCEPT'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$format = isset( $_GET['format'] ) ? sanitize_key( $_GET['format'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( false === stripos( $accept, 'text/markdown' ) && ! in_array( $format, array( 'md', 'markdown' ), true ) ) {
			return;
		}

		$body = $singular ? self::singular_markdown( get_queried_object() ) : self::home_markdown();
		if ( '' === $body ) {
			return;
		}
		// Page caches key on the address only and would hand this to browsers.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Name shared by caching plugins.
		}
		nocache_headers();
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'Vary: Accept' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text Markdown output.
		exit;
	}

	/**
	 * @return string[]
	 */
	private static function markdown_types(): array {
		return (array) apply_filters( 'now_open_seo_markdown_post_types', array( 'post', 'page' ) );
	}

	/**
	 * The HTML anybody may get as Markdown; '' for unpublished, noindex,
	 * password-protected and locked posts.
	 */
	private static function public_html( mixed $post ): string {
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || ! SeoReader::read( PageContext::for_post( $post ) )->robots['index'] ) {
			return '';
		}

		if ( '' !== $post->post_password ) {
			return '';
		}
		// A page builder supplies what visitors see. Editor content goes through the_content, so that
		// hidden blocks and member restrictions apply to Markdown as they do to the page.
		if ( PostContent::is_built( $post ) ) {
			return trim( strip_shortcodes( PostContent::html( $post ) ) );
		}

		global $wp_query;
		$main = is_singular() && get_queried_object_id() === $post->ID;
		if ( $main ) {
			$wp_query->the_post();
		} else {
			setup_postdata( $GLOBALS['post'] = $post ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
		$html = (string) apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
		wp_reset_postdata();

		return trim( $html );
	}

	/**
	 * The meta description, which the page already publishes.
	 */
	private static function summary( \WP_Post $post ): string {
		return Text::plain( SeoReader::read( PageContext::for_post( $post ) )->description );
	}

	private static function singular_markdown( mixed $post ): string {
		$html = self::public_html( $post );
		if ( '' === $html ) {
			return '';
		}
		$lines = array(
			'# ' . Text::plain( get_the_title( $post ) ),
			'',
			'> ' . self::summary( $post ),
			'> URL: ' . get_permalink( $post ),
			'> Last modified: ' . get_post_modified_time( 'c', true, $post ),
			'',
			Markdown::from_html( $html ),
			'',
		);

		return implode( "\n", $lines );
	}

	private static function home_markdown(): string {
		if ( ! get_option( 'blog_public' ) ) {
			return '';
		}
		$lines = array(
			'# ' . Text::plain( get_bloginfo( 'name' ) ),
			'',
			'> ' . Text::plain( get_bloginfo( 'description' ) ),
			'> URL: ' . home_url( '/' ),
			'',
			'## Recent Content',
			'',
		);
		$posts = array();
		foreach ( array_intersect( self::markdown_types(), array_keys( ContentTypes::post_types() ) ) as $type ) {
			if ( ! Settings::enabled( 'pt_' . $type . '_index' ) ) {
				continue;
			}
			// The same exclusions as /llms.txt, including those integrations add.
			$args  = (array) apply_filters(
				'now_open_seo_llms_query_args',
				array(
					'post_type'        => $type,
					'numberposts'      => 10,
					'has_password'     => false,
					'suppress_filters' => false,
					'meta_query'       => SeoMetaStore::indexable_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				),
				$type
			);
			$posts = array_merge( $posts, get_posts( $args ) );
		}
		usort( $posts, static fn( \WP_Post $a, \WP_Post $b ): int => strcmp( $b->post_date_gmt, $a->post_date_gmt ) );
		foreach ( array_slice( $posts, 0, 10 ) as $post ) {
			$lines[] = sprintf( '- [%s](%s): %s', Text::plain( get_the_title( $post ) ), get_permalink( $post ), self::summary( $post ) );
		}

		return implode( "\n", $lines ) . "\n";
	}

	public static function mcp_card(): string {
		$endpoint = McpSettings::endpoint();

		return self::encode(
			array(
				'schemaVersion'   => '2025-06-18',
				'protocolVersion' => '2025-06-18',
				'name'            => Text::plain( get_bloginfo( 'name' ) ),
				'version'         => get_bloginfo( 'version' ),
				'description'     => Text::plain( get_bloginfo( 'description' ) ),
				'homepage'        => home_url( '/' ),
				'serverInfo'      => array(
					'name'    => 'now-open-seo',
					'version' => NOW_OPEN_SEO_VERSION,
				),
				'capabilities'    => array(
					'resources' => array( 'listChanged' => false ),
				),
				'resources'       => array_values(
					array_filter(
						array(
							Settings::enabled( 'sitemap_enabled' ) ? array( 'name' => 'sitemap', 'uri' => get_sitemap_url( 'index' ), 'mimeType' => 'application/xml' ) : null,
							Settings::enabled( 'llms_enabled' ) ? array( 'name' => 'llms', 'uri' => home_url( LlmsTxt::PATH ), 'mimeType' => 'text/plain' ) : null,
							array( 'name' => 'api-catalog', 'uri' => home_url( '/.well-known/api-catalog' ), 'mimeType' => 'application/json' ),
							array( 'name' => 'agent-skills', 'uri' => home_url( '/.well-known/agent-skills/index.json' ), 'mimeType' => 'application/json' ),
							array( 'name' => 'rest-api', 'uri' => rest_url(), 'mimeType' => 'application/json' ),
						)
					)
				),
				'servers'         => null === $endpoint ? array() : array(
					array(
						'name'      => 'now-open-seo',
						'transport' => 'streamable-http',
						'url'       => $endpoint,
					),
				),
			)
		);
	}

	public static function api_catalog(): string {
		return self::encode(
			array(
				'linkset' => array(
					array(
						'anchor'       => home_url( '/' ),
						'service-desc' => array(
							array(
								'href' => rest_url(),
								'type' => 'application/json',
							),
						),
					),
				),
			)
		);
	}

	public static function agent_card(): string {
		return self::encode(
			array(
				'schemaVersion'       => '2025-06-18',
				'name'                => Text::plain( get_bloginfo( 'name' ) ),
				'description'         => Text::plain( get_bloginfo( 'description' ) ),
				'url'                 => home_url( '/' ),
				'version'             => get_bloginfo( 'version' ),
				'capabilities'        => array(
					'streaming'              => false,
					'pushNotifications'      => false,
					'stateTransitionHistory' => false,
				),
				'supportedInterfaces' => array(
					array(
						'transport' => 'HTTP+JSON',
						'url'       => rest_url(),
					),
					array(
						'transport' => 'text/markdown',
						'url'       => home_url( '/?format=md' ),
					),
				),
				'defaultInputModes'   => array( 'text/plain' ),
				'defaultOutputModes'  => array( 'text/markdown', 'text/html' ),
				'skills'              => array(
					array(
						'id'          => 'search',
						'name'        => 'Search site content',
						'description' => 'Searches published content using the WordPress REST API.',
					),
					array(
						'id'          => 'fetch-markdown',
						'name'        => 'Fetch page as Markdown',
						'description' => 'Requests a public page with Accept: text/markdown or ?format=md.',
					),
				),
			)
		);
	}

	public static function skills_index(): string {
		return self::encode(
			array(
				'schemaVersion' => '0.2.0',
				'name'          => Text::plain( get_bloginfo( 'name' ) ),
				'description'   => Text::plain( get_bloginfo( 'description' ) ),
				'skills'        => array(
					array(
						'id'          => 'search',
						'name'        => 'Search site content',
						'description' => 'Searches published content via WordPress REST API.',
						'uri'         => home_url( '/.well-known/agent-skills/search.json' ),
					),
					array(
						'id'          => 'fetch-markdown',
						'name'        => 'Fetch page as Markdown',
						'description' => 'Retrieves public pages formatted as Markdown.',
						'uri'         => home_url( '/.well-known/agent-skills/fetch-markdown.json' ),
					),
				),
			)
		);
	}

	public static function skill_search(): string {
		return self::encode(
			array(
				'schemaVersion' => '0.2.0',
				'id'            => 'search',
				'name'          => 'Search site content',
				'description'   => 'Searches published content via WordPress REST API.',
				'invocation'    => array(
					'method' => 'GET',
					'url'    => rest_url( 'wp/v2/search' ),
				),
				'parameters'    => array(
					'search' => array(
						'type'        => 'string',
						'description' => 'Search query.',
					),
				),
			)
		);
	}

	public static function skill_markdown(): string {
		return self::encode(
			array(
				'schemaVersion' => '0.2.0',
				'id'            => 'fetch-markdown',
				'name'          => 'Fetch page as Markdown',
				'description'   => 'Retrieves public pages formatted as Markdown.',
				'invocation'    => array(
					'method' => 'GET',
					'url'    => home_url( '/?format=md' ),
					'accept' => 'text/markdown',
				),
				'parameters'    => array(
					'url' => array(
						'type'        => 'string',
						'description' => 'Public page URL on this site.',
					),
				),
			)
		);
	}

	/**
	 * @param array<string,mixed> $payload
	 */
	private static function encode( array $payload ): string {
		return (string) wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}
}
