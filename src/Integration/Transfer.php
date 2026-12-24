<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration;

use NowOpenSeo\Data\RedirectStore;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Redirect\RedirectRule;

defined( 'ABSPATH' ) || exit;

/**
 * Moves settings and redirects between sites as one JSON-ready array.
 */
final class Transfer {

	private const FORMAT  = 'now-open-seo';
	private const VERSION = 1;

	/**
	 * @return array{format:string,version:int,settings:array<string,mixed>,redirects:array<int,array{source:string,target:string,status:int,match:string,enabled:bool}>}
	 */
	public static function export(): array {
		return array(
			'format'    => self::FORMAT,
			'version'   => self::VERSION,
			'settings'  => (array) get_option( Settings::OPTION, array() ),
			'redirects' => array_map(
				static fn( RedirectRule $rule ): array => array(
					'source'  => $rule->source,
					'target'  => $rule->target,
					'status'  => $rule->status,
					'match'   => $rule->match,
					'enabled' => $rule->enabled,
				),
				RedirectStore::all()
			),
		);
	}

	/**
	 * All settings return to the exported state; ones the file does not list were
	 * at their default. Redirects are added to the existing ones.
	 *
	 * @param array<string,mixed> $data A decoded export.
	 * @return \WP_Error|array{settings:int,redirects:int,skipped:int}
	 */
	public static function import( array $data ): \WP_Error|array {
		if ( self::FORMAT !== ( $data['format'] ?? null ) || self::VERSION !== ( $data['version'] ?? null ) ) {
			return new \WP_Error( 'unsupported_format', __( 'This file is not a supported NOW Open SEO export.', 'now-open-seo' ) );
		}

		$settings = is_array( $data['settings'] ?? null ) ? $data['settings'] : array();
		delete_option( Settings::OPTION );
		Settings::update( $settings );
		$result = array(
			'settings'  => count( array_filter( array_keys( $settings ), static fn( int|string $id ): bool => null !== Settings::default( (string) $id ) ) ),
			'redirects' => 0,
			'skipped'   => 0,
		);

		foreach ( is_array( $data['redirects'] ?? null ) ? $data['redirects'] : array() as $item ) {
			$rule = new RedirectRule(
				(string) ( $item['source'] ?? '' ),
				(string) ( $item['target'] ?? '' ),
				(int) ( $item['status'] ?? 301 ),
				(string) ( $item['match'] ?? 'exact' ),
				enabled: (bool) ( $item['enabled'] ?? true )
			);
			++$result[ null === RedirectStore::save( $rule ) ? 'redirects' : 'skipped' ];
		}

		return $result;
	}
}
