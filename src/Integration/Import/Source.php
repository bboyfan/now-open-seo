<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\Import;

use NowOpenSeo\Domain\Redirect\RedirectRule;

defined( 'ABSPATH' ) || exit;

/**
 * The stored data of another SEO plugin. It is read directly from the database,
 * so that plugin does not have to be active.
 */
interface Source {

	public function id(): string;

	public function label(): string;

	public function has_data(): bool;

	/**
	 * The site-wide settings, as stored.
	 *
	 * @return array<string,mixed> Keyed by option name; options that do not exist are left out.
	 */
	public function options(): array;

	/**
	 * The next posts that have data, in ID order.
	 *
	 * @return array<int,array<string,mixed>> Meta values keyed by key, keyed by post ID.
	 */
	public function posts( int $after_id, int $limit ): array;

	/**
	 * @return array<int,array<string,mixed>> Meta values keyed by key, keyed by term ID.
	 */
	public function terms(): array;

	/**
	 * @return iterable<?RedirectRule> Null for a redirect that cannot be expressed as a rule.
	 */
	public function redirects(): iterable;
}
