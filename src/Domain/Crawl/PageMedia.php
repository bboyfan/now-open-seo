<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Crawl;

use NowOpenSeo\Domain\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the images and videos a piece of stored content shows, for the sitemap.
 */
final class PageMedia {

	// Attribute values may contain ">", so quoted values are consumed whole.
	private const ADDRESS = 'https?://[^\s<>"\'\[\]]++';

	private const ATTRIBUTES = '(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+';

	private const YOUTUBE = '~^(?:https?:)?//(?:(?:www|m)\.)?(?:youtube\.com/(?:watch/?\?(?:[^#]*?&)?v=|embed/|shorts/)|youtu\.be/|youtube-nocookie\.com/embed/)(?!videoseries)([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])~i';

	private const VIMEO = '~^(?:https?:)?//(?:(?:www\.)?vimeo\.com/|player\.vimeo\.com/video/)(\d+)/?(?:[?#]|$)~i';

	/**
	 * @return string[] Absolute public addresses in document order.
	 */
	public static function images( string $html, string $origin ): array {
		$html = preg_replace( '#<!--.*?-->|<(script|style)(?=[\s/>]).*?</\1\s*>#is', ' ', $html ) ?? '';
		preg_match_all( '#<img(?=[\s/>])' . self::ATTRIBUTES . '>#i', $html, $tags );

		$images = array();
		foreach ( $tags[0] as $tag ) {
			$images[] = Url::public_image( self::attribute( $tag, 'src' ), $origin );
		}

		return array_values( array_unique( array_filter( $images ) ) );
	}

	/**
	 * A link to a video is not a video on the page, so links are dropped first.
	 *
	 * @return array<int,array{thumbnail:?string,content:?string,player:?string}>
	 */
	public static function videos( string $html, string $origin ): array {
		$html = preg_replace( '#<!--.*?-->|<(a|script|style)(?=[\s/>]).*?</\1\s*>#is', ' ', $html ) ?? '';
		// One pass keeps document order: a video element, any other tag, or an address WordPress embeds because it stands alone.
		preg_match_all( '#<video(?=[\s/>])' . self::ATTRIBUTES . '>(?:.*?</video\s*>)?|<p(?:\s[^>]*)?>\s*\K' . self::ADDRESS . '(?=\s*</p>)|\[embed[^\]]*\]\s*\K' . self::ADDRESS . '(?=\s*\[/embed)|<[a-z/!]' . self::ATTRIBUTES . '>|^[ \t]*\K' . self::ADDRESS . '(?=[ \t]*\r?$)#ism', $html, $found );

		$videos = array();
		foreach ( $found[0] as $token ) {
			if ( 0 === stripos( $token, '<video' ) ) {
				$video = self::hosted( $token, $origin );
			} elseif ( 0 === stripos( $token, '<iframe' ) ) {
				$video = self::embedded( self::attribute( $token, 'src' ) ?? '' );
			} elseif ( '<' !== $token[0] ) {
				$video = self::embedded( rtrim( html_entity_decode( $token, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), '.,;:!?)' ) );
			} else {
				continue;
			}
			if ( null !== $video ) {
				$videos[ $video['content'] ?? $video['player'] ] = $video;
			}
		}

		return array_values( $videos );
	}

	/**
	 * @return ?array{thumbnail:?string,content:string,player:null}
	 */
	private static function hosted( string $element, string $origin ): ?array {
		preg_match( '#^<video' . self::ATTRIBUTES . '>#i', $element, $open );
		$tag = $open[0] ?? '';
		$src = self::attribute( $tag, 'src' );
		if ( null === $src && preg_match( '#<source(?=[\s/>])' . self::ATTRIBUTES . '>#i', $element, $source ) ) {
			$src = self::attribute( $source[0], 'src' );
		}
		$content = Url::public_image( $src, $origin );

		return null === $content ? null : array(
			'thumbnail' => Url::public_image( self::attribute( $tag, 'poster' ), $origin ),
			'content'   => $content,
			'player'    => null,
		);
	}

	/**
	 * @return ?array{thumbnail:?string,content:null,player:string}
	 */
	private static function embedded( string $url ): ?array {
		if ( preg_match( self::YOUTUBE, $url, $found ) ) {
			return array(
				'thumbnail' => 'https://i.ytimg.com/vi/' . $found[1] . '/hqdefault.jpg',
				'content'   => null,
				'player'    => 'https://www.youtube.com/embed/' . $found[1],
			);
		}
		if ( preg_match( self::VIMEO, $url, $found ) ) {
			return array(
				'thumbnail' => null,
				'content'   => null,
				'player'    => 'https://player.vimeo.com/video/' . $found[1],
			);
		}

		return null;
	}

	private static function attribute( string $tag, string $name ): ?string {
		// Every attribute is matched in turn, so text inside another value is never read as a name.
		preg_match_all( '#[\s/]([^\s/=<>"\']++)(?:\s*+=\s*+(?:"([^"]*+)"|\'([^\']*+)\'|([^\s>"\']++)))?#', $tag, $attributes, PREG_SET_ORDER );
		foreach ( $attributes as $attribute ) {
			if ( 0 === strcasecmp( $attribute[1], $name ) ) {
				return trim( html_entity_decode( implode( '', array_slice( $attribute, 2 ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			}
		}

		return null;
	}
}
