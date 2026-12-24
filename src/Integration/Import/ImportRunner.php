<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\Import;

use NowOpenSeo\Data\RedirectStore;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Domain\Import\FieldMap;
use NowOpenSeo\Domain\Redirect\RedirectRule;

defined( 'ABSPATH' ) || exit;

/**
 * Copies another plugin's data in batches. Only empty fields and unknown
 * redirects are written, so running it again is safe.
 */
final class ImportRunner {

	/**
	 * Sources that have something to import, keyed by ID.
	 *
	 * @return array<string,Source>
	 */
	public static function sources(): array {
		$sources = array();
		foreach ( array( new SeoPress(), new Yoast(), new RankMath() ) as $source ) {
			if ( $source->has_data() ) {
				$sources[ $source->id() ] = $source;
			}
		}

		return $sources;
	}

	/**
	 * Import one batch of posts. The first batch also brings terms and redirects.
	 *
	 * @param string $source Source ID, as listed by sources().
	 * @param int    $cursor Cursor returned by the previous batch, 0 to start.
	 * @return array{cursor:int,done:bool,posts:int,terms:int,redirects:int,skipped:int} Counts of items written.
	 */
	public static function run( string $source, int $cursor = 0, int $limit = 100 ): array {
		$reader = match ( $source ) {
			'seopress' => new SeoPress(),
			'yoast'    => new Yoast(),
			'rankmath' => new RankMath(),
		};
		$result = array(
			'cursor'    => $cursor,
			'done'      => false,
			'posts'     => 0,
			'terms'     => 0,
			'redirects' => 0,
			'skipped'   => 0,
		);

		if ( 0 === $cursor ) {
			foreach ( $reader->terms() as $id => $meta ) {
				$result['terms'] += (int) self::fill( 'term', $id, $source, $meta );
			}
			self::redirects( $reader, $result );
		}

		$posts = $reader->posts( $cursor, $limit );
		foreach ( $posts as $id => $meta ) {
			$result['posts'] += (int) self::fill( 'post', $id, $source, $meta );
		}
		$result['cursor'] = array_key_last( $posts ) ?? $cursor;
		$result['done']   = count( $posts ) < $limit;

		return $result;
	}

	/**
	 * Write the fields our store does not have yet.
	 *
	 * @param string              $type post or term.
	 * @param array<string,mixed> $meta The source's values.
	 * @return bool Whether anything was written.
	 */
	private static function fill( string $type, int $id, string $source, array $meta ): bool {
		// Sanitized first, so a value the store would drop is not counted.
		$incoming = SeoMetaStore::draft( $type, $id, FieldMap::overrides( $source, $meta ) )->to_array();
		$patch    = array_diff_key( $incoming, SeoMetaStore::get( $type, $id )->to_array() );
		if ( $patch ) {
			SeoMetaStore::save( $type, $id, $patch );
		}

		return array() !== $patch;
	}

	/**
	 * @param array{redirects:int,skipped:int} $result Counters to add to.
	 */
	private static function redirects( Source $reader, array &$result ): void {
		$known = array();
		foreach ( RedirectStore::all() as $rule ) {
			$known[ $rule->match . ' ' . $rule->source ] = true;
		}
		foreach ( $reader->redirects() as $rule ) {
			if ( null === $rule || null !== $rule->error() ) {
				++$result['skipped'];
				continue;
			}
			// The same form the store saves, to recognize an existing rule.
			$key = $rule->match . ' ' . ( 'regex' === $rule->match ? trim( $rule->source ) : RedirectRule::normalize_path( $rule->source ) );
			if ( isset( $known[ $key ] ) ) {
				continue;
			}
			if ( null === RedirectStore::save( $rule ) ) {
				$known[ $key ] = true;
				++$result['redirects'];
			} else {
				++$result['skipped'];
			}
		}
	}
}
