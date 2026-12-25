<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Meta;

use NowOpenSeo\Domain\Text;
use NowOpenSeo\Domain\Url;

defined( 'ABSPATH' ) || exit;

/**
 * The single fallback order for every SEO value:
 * manual override, then the page's own facts, then the site default.
 */
final class SeoResolver {

	public static function resolve( PageFacts $page, SiteDefaults $site, SeoOverrides $overrides ): ResolvedSeo {
		$override = static fn( string ...$fields ): array => array_map(
			static fn( string $field ): array => array( $overrides->text( $field ), 'override' ),
			$fields
		);
		$titles   = array( array( $page->title, 'page' ), array( $site->site_name, 'site' ) );
		$texts    = array( array( $page->description, 'page' ), array( $site->description, 'site' ) );
		$images   = array( array( $page->image, 'page' ), array( $site->image, 'site' ) );

		$picked = array(
			'title'               => self::first( $override( 'title' ), $titles ),
			'description'         => self::first( $override( 'description' ), $texts ),
			'og_title'            => self::first( $override( 'og_title', 'title' ), $titles ),
			'og_description'      => self::first( $override( 'og_description', 'description' ), $texts ),
			'og_image'            => self::first_image( $site->origin, $override( 'og_image' ), $images ),
			'twitter_title'       => self::first( $override( 'twitter_title', 'og_title', 'title' ), $titles ),
			'twitter_description' => self::first( $override( 'twitter_description', 'og_description', 'description' ), $texts ),
			'twitter_image'       => self::first_image( $site->origin, $override( 'twitter_image', 'og_image' ), $images ),
		);

		$canonical_override  = $overrides->text( 'canonical' );
		$canonical           = Url::http( $canonical_override );
		$picked['canonical'] = null !== $canonical
			? array( $canonical, 'override' )
			: array( $page->url, '' === $page->url ? 'none' : 'page' );

		$robots = array(
			'index'      => $page->indexable && $site->indexable && $overrides->allows( 'robots_index' ),
			'follow'     => $page->followable && $site->followable && $overrides->allows( 'robots_follow' ),
			'snippet'    => $overrides->allows( 'robots_snippet' ),
			'imageindex' => $overrides->allows( 'robots_imageindex' ),
		);

		$limits = $robots['index'] ? array_filter(
			array(
				'max-snippet'       => $robots['snippet'] ? $overrides->text( 'max_snippet' ) : null,
				'max-image-preview' => $robots['imageindex'] ? $overrides->text( 'max_image_preview' ) : null,
				'max-video-preview' => $overrides->text( 'max_video_preview' ),
				'unavailable_after' => $overrides->text( 'unavailable_after' ),
			),
			'is_string'
		) : array();

		$warnings = array_keys(
			array_filter(
				array(
					'title_missing'        => null === $picked['title'][0],
					'description_missing'  => null === $picked['description'][0],
					'social_image_missing' => null === $picked['og_image'][0],
					'canonical_invalid'    => null !== $canonical_override && null === $canonical,
					'not_indexable'        => ! $robots['index'],
				)
			)
		);

		return new ResolvedSeo(
			(string) $picked['title'][0],
			(string) $picked['description'][0],
			$picked['canonical'][0],
			array(
				'title'       => (string) $picked['og_title'][0],
				'description' => (string) $picked['og_description'][0],
				'image'       => $picked['og_image'][0],
			),
			array(
				'title'       => (string) $picked['twitter_title'][0],
				'description' => (string) $picked['twitter_description'][0],
				'image'       => $picked['twitter_image'][0],
			),
			$robots,
			$limits,
			array_map( static fn( array $value ): string => $value[1], $picked ),
			$warnings
		);
	}

	/**
	 * @param array<int,array{0:?string,1:string}> ...$groups Candidates in priority order.
	 * @return array{0:?string,1:string}
	 */
	private static function first( array ...$groups ): array {
		foreach ( array_merge( ...$groups ) as list( $value, $source ) ) {
			$text = Text::clean( $value );
			if ( null !== $text ) {
				return array( $text, $source );
			}
		}

		return array( null, 'none' );
	}

	/**
	 * An unusable image falls through to the next candidate.
	 *
	 * @param array<int,array{0:?string,1:string}> ...$groups Candidates in priority order.
	 * @return array{0:?string,1:string}
	 */
	private static function first_image( string $origin, array ...$groups ): array {
		return self::first(
			array_map(
				static fn( array $candidate ): array => array( Url::public_image( $candidate[0], $origin ), $candidate[1] ),
				array_merge( ...$groups )
			)
		);
	}
}
