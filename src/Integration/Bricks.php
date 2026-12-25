<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration;

use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Integrates Bricks Builder: reads `_bricks_page_content_2` without running
 * full template renders, excludes Bricks templates from SEO management, and
 * disables Bricks' duplicate SEO/Open Graph meta tags.
 */
final class Bricks {

	private const CONTENT_META = '_bricks_page_content_2';
	private const MODE_META    = '_bricks_editor_mode';

	/**
	 * @var array<int,array<int,array<int,mixed>>>
	 */
	private static array $lock_cache = array();

	public static function register(): void {
		add_action( 'switch_blog', array( self::class, 'reset_lock_cache' ) );
		add_action( 'clean_post_cache', array( self::class, 'reset_lock_cache' ) );
		add_filter( 'now_open_seo_post_types', array( self::class, 'exclude_templates' ) );
		add_filter( 'now_open_seo_post_content', array( self::class, 'post_content' ), 10, 2 );
		add_filter( 'now_open_seo_post_images', array( self::class, 'post_images' ), 10, 3 );
		add_filter( 'now_open_seo_post_videos', array( self::class, 'post_videos' ), 10, 3 );
		if ( null === OtherSeoPlugin::active() ) {
			add_filter( 'bricks/frontend/disable_seo', '__return_true' );
			if ( Settings::enabled( 'social_enabled' ) ) {
				add_filter( 'bricks/frontend/disable_opengraph', '__return_true' );
			}
		}
	}

	/**
	 * @param array<string,\WP_Post_Type> $types Managed post types.
	 * @return array<string,\WP_Post_Type>
	 */
	public static function exclude_templates( array $types ): array {
		unset( $types['bricks_template'] );

		return $types;
	}

	/**
	 * Extract semantic HTML from Bricks elements when the post is edited with Bricks.
	 */
	public static function post_content( string $html, \WP_Post $post ): string {
		if ( self::locked( $post ) ) {
			return '';
		}
		$elements = self::elements( $post );
		if ( array() === $elements ) {
			return $html;
		}
		$parts = array();
		foreach ( $elements as $element ) {
			$name     = (string) ( $element['name'] ?? '' );
			$settings = is_array( $element['settings'] ?? null ) ? $element['settings'] : array();
			$chunk    = self::element_html( $name, $settings );
			if ( '' !== $chunk ) {
				$parts[] = $chunk;
			}
		}
		$extracted = trim( implode( "\n", $parts ) );

		return '' !== $extracted ? $extracted : $html;
	}

	/**
	 * Add public image URLs stored in Bricks image/gallery/carousel elements.
	 *
	 * @param string[] $images Images already extracted from HTML.
	 * @return string[]
	 */
	public static function post_images( array $images, \WP_Post $post, string $origin ): array {
		$elements = self::elements( $post );
		if ( array() === $elements ) {
			return $images;
		}
		foreach ( $elements as $element ) {
			$settings = is_array( $element['settings'] ?? null ) ? $element['settings'] : array();
			foreach ( self::extract_image_urls( $settings, $origin ) as $url ) {
				$images[] = $url;
			}
		}

		return array_values( array_unique( array_filter( $images ) ) );
	}

	/**
	 * Add videos configured in Bricks Video elements.
	 *
	 * @param array<int,array{thumbnail:?string,content:?string,player:?string}> $videos Videos already extracted.
	 * @return array<int,array{thumbnail:?string,content:?string,player:?string}>
	 */
	public static function post_videos( array $videos, \WP_Post $post, string $origin ): array {
		$elements = self::elements( $post );
		if ( array() === $elements ) {
			return $videos;
		}
		$seen = array();
		foreach ( $videos as $video ) {
			$seen[ $video['content'] ?? $video['player'] ] = true;
		}
		foreach ( $elements as $element ) {
			if ( 'video' !== ( $element['name'] ?? '' ) ) {
				continue;
			}
			$settings = is_array( $element['settings'] ?? null ) ? $element['settings'] : array();
			$found    = self::extract_video( $settings, $origin );
			if ( null !== $found ) {
				$key = $found['content'] ?? $found['player'];
				if ( ! isset( $seen[ $key ] ) ) {
					$seen[ $key ] = true;
					$videos[]     = $found;
				}
			}
		}

		return $videos;
	}

	/**
	 * Whether a Bricks password protection template may stand in front of the
	 * post. It does so without `post_password`, so WordPress cannot tell.
	 */
	private static function locked( \WP_Post $post ): bool {
		if ( ! defined( 'BRICKS_VERSION' ) ) {
			return false;
		}
		foreach ( self::lock_conditions() as $conditions ) {
			if ( self::covers( $conditions, $post ) ) {
				return true;
			}
		}

		return false;
	}

	public static function reset_lock_cache(): void {
		self::$lock_cache = array();
	}

	/**
	 * The conditions of every published template that asks for its own
	 * password, read once per request and site. A schedule is not evaluated.
	 *
	 * @return array<int,array<int,mixed>>
	 */
	private static function lock_conditions(): array {
		$blog_id = get_current_blog_id();
		if ( isset( self::$lock_cache[ $blog_id ] ) ) {
			return self::$lock_cache[ $blog_id ];
		}
		$found     = array();
		$templates = get_posts(
			array(
				'post_type'   => 'bricks_template',
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => '_bricks_template_type', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'  => 'password_protection', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		foreach ( $templates as $template_id ) {
			$settings = get_post_meta( $template_id, '_bricks_template_settings', true );
			if ( is_array( $settings )
				&& 'wordpress' !== ( $settings['passwordProtectionSource'] ?? 'both' )
				&& ! empty( $settings['passwordProtectionPassword'] )
				&& is_array( $settings['templateConditions'] ?? null )
			) {
				$found[] = $settings['templateConditions'];
			}
		}

		return self::$lock_cache[ $blog_id ] = $found;
	}

	/**
	 * Only individual posts and post types are decided here; any other include
	 * condition counts as a match, so doubt keeps the post private.
	 *
	 * @param array<int,mixed> $conditions Template conditions as Bricks stores them.
	 */
	private static function covers( array $conditions, \WP_Post $post ): bool {
		$covered = false;
		foreach ( $conditions as $condition ) {
			if ( ! isset( $condition['main'] ) ) {
				continue;
			}
			$excludes = ! empty( $condition['exclude'] );
			$matches  = match ( $condition['main'] ) {
				'ids'      => (bool) array_intersect(
					isset( $condition['idsIncludeChildren'] ) ? array( $post->ID, ...get_post_ancestors( $post ) ) : array( $post->ID ),
					array_map( 'intval', (array) ( $condition['ids'] ?? array() ) )
				),
				'postType' => in_array( $post->post_type, (array) ( $condition['postType'] ?? array() ), true ),
				default    => ! $excludes,
			};
			if ( $matches ) {
				if ( $excludes ) {
					return false;
				}
				$covered = true;
			}
		}

		return $covered;
	}

	/**
	 * The elements every visitor gets. Without Bricks the stored data is not
	 * shown at all, and a locked post shows none.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function elements( \WP_Post $post ): array {
		if ( ! defined( 'BRICKS_VERSION' ) || self::locked( $post ) || ( 'wordpress' === get_post_meta( $post->ID, self::MODE_META, true ) && '' !== trim( $post->post_content ) ) ) {
			return array();
		}
		$data = get_post_meta( $post->ID, self::CONTENT_META, true );

		return is_array( $data ) ? self::public_elements( array_filter( $data, 'is_array' ) ) : array();
	}

	/**
	 * Leave out elements that are hidden or shown only on a condition, with
	 * everything inside them.
	 *
	 * @param array<int,array<string,mixed>> $elements Flat list; a child names its parent's ID.
	 * @return array<int,array<string,mixed>>
	 */
	private static function public_elements( array $elements ): array {
		$children = array();
		$hidden   = array();
		foreach ( $elements as $index => $element ) {
			$id = (string) ( $element['id'] ?? '' );
			if ( ! empty( $element['settings']['_conditions'] ) || ! empty( $element['settings']['_hideElementFrontend'] ) ) {
				$hidden[] = $id;
				unset( $elements[ $index ] );
			} else {
				$children[ (string) ( $element['parent'] ?? 0 ) ][ $index ] = $id;
			}
		}
		while ( $hidden ) {
			$parent = array_pop( $hidden );
			foreach ( $children[ $parent ] ?? array() as $index => $id ) {
				unset( $elements[ $index ] );
				$hidden[] = $id;
			}
			unset( $children[ $parent ] );
		}

		return $elements;
	}

	/**
	 * @param array<string,mixed> $settings Element settings.
	 */
	private static function element_html( string $name, array $settings ): string {
		$strip_tags = static fn( string $text ): string => trim( (string) preg_replace( '/\{[a-z0-9_:-]+(?::[^}]*)?\}/i', '', $text ) );

		if ( 'heading' === $name ) {
			$text = $strip_tags( (string) ( $settings['text'] ?? '' ) );
			if ( '' === $text ) {
				return '';
			}
			$tag = in_array( $settings['tag'] ?? 'h2', array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $settings['tag'] : 'h2';

			return "<{$tag}>" . $text . "</{$tag}>";
		}

		if ( 'image' === $name ) {
			$img = self::image_tag( $settings['image'] ?? null );

			return '' !== $img ? $img : '';
		}

		$chunks = array();
		foreach ( array( 'text', 'content', 'title', 'subtitle', 'description', 'quote', 'caption' ) as $key ) {
			if ( isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) ) {
				$clean = $strip_tags( $settings[ $key ] );
				if ( '' !== $clean ) {
					$chunks[] = str_contains( $clean, '<' ) ? $clean : '<p>' . $clean . '</p>';
				}
			}
		}
		if ( isset( $settings['items'] ) && is_array( $settings['items'] ) ) {
			foreach ( $settings['items'] as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				foreach ( array( 'title', 'subtitle', 'description', 'content', 'text' ) as $key ) {
					if ( isset( $item[ $key ] ) && is_string( $item[ $key ] ) ) {
						$clean = $strip_tags( $item[ $key ] );
						if ( '' !== $clean ) {
							$chunks[] = str_contains( $clean, '<' ) ? $clean : '<p>' . $clean . '</p>';
						}
					}
				}
			}
		}

		return implode( "\n", $chunks );
	}

	/**
	 * @param mixed $image Bricks image setting array (`id`, `url`, `alt`).
	 */
	private static function image_tag( mixed $image ): string {
		if ( ! is_array( $image ) ) {
			return '';
		}
		$id  = isset( $image['id'] ) ? absint( $image['id'] ) : 0;
		$url = $id ? (string) wp_get_attachment_image_url( $id, 'full' ) : (string) ( $image['url'] ?? '' );
		if ( '' === $url ) {
			return '';
		}
		$alt   = isset( $image['alt'] ) && is_string( $image['alt'] ) ? $image['alt'] : ( $id ? (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) : '' );
		$class = $id ? ' class="wp-image-' . $id . '"' : '';

		return '<img src="' . esc_url( $url ) . '"' . $class . ( '' !== $alt ? ' alt="' . esc_attr( $alt ) . '"' : '' ) . ' />';
	}

	/**
	 * @param array<string,mixed> $settings Element settings.
	 * @return string[]
	 */
	private static function extract_image_urls( array $settings, string $origin ): array {
		$urls   = array();
		$single = array( 'image', 'logo', 'overlay' );
		foreach ( $single as $key ) {
			if ( isset( $settings[ $key ] ) && is_array( $settings[ $key ] ) ) {
				$urls[] = self::resolve_image_setting( $settings[ $key ], $origin );
			}
		}
		if ( isset( $settings['items']['images'] ) && is_array( $settings['items']['images'] ) ) {
			foreach ( $settings['items']['images'] as $img ) {
				if ( is_array( $img ) ) {
					$urls[] = self::resolve_image_setting( $img, $origin );
				}
			}
		}
		if ( isset( $settings['items'] ) && is_array( $settings['items'] ) ) {
			foreach ( $settings['items'] as $item ) {
				if ( is_array( $item ) && isset( $item['image'] ) && is_array( $item['image'] ) ) {
					$urls[] = self::resolve_image_setting( $item['image'], $origin );
				}
			}
		}

		return array_values( array_filter( $urls ) );
	}

	/**
	 * @param array<string,mixed> $image Bricks image setting.
	 */
	private static function resolve_image_setting( array $image, string $origin ): ?string {
		$id  = isset( $image['id'] ) ? absint( $image['id'] ) : 0;
		$url = $id ? wp_get_attachment_image_url( $id, 'full' ) : ( $image['url'] ?? null );

		return Url::public_image( $url, $origin );
	}

	/**
	 * @param array<string,mixed> $settings Bricks Video element settings.
	 * @return ?array{thumbnail:?string,content:?string,player:?string}
	 */
	private static function extract_video( array $settings, string $origin ): ?array {
		$poster = null;
		foreach ( array( 'overlay', 'previewImageCustom', 'videoPoster' ) as $poster_key ) {
			if ( isset( $settings[ $poster_key ] ) && is_array( $settings[ $poster_key ] ) ) {
				$poster = self::resolve_image_setting( $settings[ $poster_key ], $origin );
				if ( null !== $poster ) {
					break;
				}
			}
		}

		$type = strtolower( trim( (string) ( $settings['videoType'] ?? 'youtube' ) ) );

		if ( 'youtube' === $type ) {
			$youtube = self::youtube_id( (string) ( $settings['youTubeId'] ?? '' ) );
			if ( null !== $youtube ) {
				return array(
					'thumbnail' => $poster ?? 'https://i.ytimg.com/vi/' . $youtube . '/hqdefault.jpg',
					'content'   => null,
					'player'    => 'https://www.youtube.com/embed/' . $youtube,
				);
			}

			return null;
		}

		if ( 'vimeo' === $type ) {
			$vimeo = self::vimeo_id( (string) ( $settings['vimeoId'] ?? '' ) );
			if ( null !== $vimeo ) {
				return array(
					'thumbnail' => $poster,
					'content'   => null,
					'player'    => 'https://player.vimeo.com/video/' . $vimeo,
				);
			}

			return null;
		}

		if ( in_array( $type, array( 'media', 'file' ), true ) ) {
			$file = 'media' === $type
				? ( is_array( $settings['media'] ?? null ) ? ( $settings['media']['url'] ?? null ) : null )
				: ( $settings['fileUrl'] ?? $settings['externalUrl'] ?? null );
			$url  = Url::public_image( $file, $origin );
			if ( null !== $url ) {
				return array(
					'thumbnail' => $poster,
					'content'   => $url,
					'player'    => null,
				);
			}
		}

		return null;
	}

	private static function youtube_id( string $raw ): ?string {
		$raw = trim( $raw );
		if ( 1 === preg_match( '/^[A-Za-z0-9_-]{11}$/', $raw ) ) {
			return $raw;
		}
		if ( preg_match( '~(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])~i', $raw, $found ) ) {
			return $found[1];
		}

		return null;
	}

	private static function vimeo_id( string $raw ): ?string {
		$raw = trim( $raw );
		if ( 1 === preg_match( '/^\d+$/', $raw ) ) {
			return $raw;
		}
		if ( preg_match( '#(?:player\.)?vimeo\.com/(?:video/)?(\d+)(?!\d)#i', $raw, $found ) ) {
			return $found[1];
		}

		return null;
	}
}
