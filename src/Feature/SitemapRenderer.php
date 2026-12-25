<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Domain\Xml;

defined( 'ABSPATH' ) || exit;

/**
 * The core renderer only prints the sitemap protocol fields. This one adds the
 * image and video extensions to the XML it produces.
 */
final class SitemapRenderer extends \WP_Sitemaps_Renderer {

	private const IMAGE_NS = 'http://www.google.com/schemas/sitemap-image/1.1';

	private const VIDEO_NS = 'http://www.google.com/schemas/sitemap-video/1.1';

	/**
	 * @param array<int,array<string,mixed>> $url_list Entries, with optional `images` and `videos`.
	 * @return string|false
	 */
	public function get_sitemap_xml( $url_list ) {
		$media     = array();
		$has_media = false;
		foreach ( $url_list as $key => $entry ) {
			$images    = $entry['images'] ?? array();
			$videos    = $entry['videos'] ?? array();
			$media[]   = array( $images, $videos );
			$has_media = $has_media || $images || $videos;
			unset( $url_list[ $key ]['images'], $url_list[ $key ]['videos'] );
		}

		$xml = parent::get_sitemap_xml( $url_list );
		if ( ! $has_media || ! is_string( $xml ) || '' === $xml ) {
			return $xml;
		}

		$previous = libxml_use_internal_errors( true );
		$document = new \DOMDocument();
		$loaded   = $document->loadXML( $xml );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$root = $loaded ? $document->documentElement : null;
		if ( ! $root instanceof \DOMElement ) {
			return $xml;
		}
		$root->setAttributeNS( 'http://www.w3.org/2000/xmlns/', 'xmlns:image', self::IMAGE_NS );
		$root->setAttributeNS( 'http://www.w3.org/2000/xmlns/', 'xmlns:video', self::VIDEO_NS );

		$nodes = $document->getElementsByTagName( 'url' );
		foreach ( $media as $index => list( $images, $videos ) ) {
			$url = $nodes->item( $index );
			if ( ! $url instanceof \DOMElement ) {
				break;
			}
			foreach ( $images as $image ) {
				$node = $url->appendChild( $document->createElementNS( self::IMAGE_NS, 'image:image' ) );
				self::text( $node, self::IMAGE_NS, 'image:loc', $image );
			}
			foreach ( $videos as $video ) {
				$node = $url->appendChild( $document->createElementNS( self::VIDEO_NS, 'video:video' ) );
				// Google requires this element order.
				self::text( $node, self::VIDEO_NS, 'video:thumbnail_loc', $video['thumbnail'] );
				self::text( $node, self::VIDEO_NS, 'video:title', $video['title'] );
				self::text( $node, self::VIDEO_NS, 'video:description', $video['description'] );
				self::text( $node, self::VIDEO_NS, 'video:content_loc', $video['content'] ?? null );
				self::text( $node, self::VIDEO_NS, 'video:player_loc', $video['player'] ?? null );
			}
		}

		return $document->saveXML();
	}

	private static function text( \DOMNode $parent, string $namespace, string $name, ?string $value ): void {
		if ( null !== $value ) {
			$parent->appendChild( $parent->ownerDocument->createElementNS( $namespace, $name ) )->textContent = Xml::clean( $value );
		}
	}
}
