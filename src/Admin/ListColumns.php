<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\SeoMetaStore;

defined( 'ABSPATH' ) || exit;

/**
 * A compact SEO column in post lists.
 */
final class ListColumns {

	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'add' ) );
	}

	public static function add(): void {
		foreach ( array_keys( ContentTypes::post_types() ) as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", static fn( array $columns ): array => $columns + array( 'now_open_seo' => __( 'SEO', 'now-open-seo' ) ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( self::class, 'render' ), 10, 2 );
		}
	}

	public static function render( string $column, int $post_id ): void {
		if ( 'now_open_seo' !== $column ) {
			return;
		}
		$overrides = SeoMetaStore::get( 'post', $post_id );
		if ( ! $overrides->allows( 'robots_index' ) ) {
			echo '<strong>' . esc_html__( 'Hidden from search', 'now-open-seo' ) . '</strong>';
			return;
		}
		$has_text = null !== $overrides->text( 'title' ) || null !== $overrides->text( 'description' );
		echo esc_html( $has_text ? __( 'Custom', 'now-open-seo' ) : __( 'Automatic', 'now-open-seo' ) );
	}
}
