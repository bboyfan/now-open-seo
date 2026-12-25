<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Integration\AiSuggester;

defined( 'ABSPATH' ) || exit;

/**
 * Loads one shared panel component into the block editor sidebar, the classic
 * editor and the term edit screen.
 */
final class EditorPanel {

	private const FIELD = 'now_open_seo';
	private const NONCE = 'now_open_seo_nonce';

	private static bool $enqueued = false;

	public static function register(): void {
		add_action( 'enqueue_block_editor_assets', array( self::class, 'block_editor' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'classic_assets' ) );
		add_action( 'add_meta_boxes', array( self::class, 'meta_box' ) );
		add_action( 'save_post', array( self::class, 'save_post' ) );
		add_action( 'edited_term', array( self::class, 'save_term' ) );
		add_action( 'admin_init', array( self::class, 'term_fields' ) );
	}

	public static function classic_assets( string $hook ): void {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && ! $screen->is_block_editor() && isset( ContentTypes::post_types()[ $screen->post_type ] ) ) {
			self::enqueue();
		} elseif ( 'term.php' === $hook && isset( ContentTypes::taxonomies()[ $screen->taxonomy ] ) ) {
			self::enqueue();
		}
	}

	public static function block_editor(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base || ! isset( ContentTypes::post_types()[ $screen->post_type ] ) ) {
			return;
		}
		self::enqueue();
		wp_enqueue_script( 'now-open-seo-block-editor', plugins_url( 'assets/block-editor.js', NOW_OPEN_SEO_FILE ), array( 'now-open-seo-panel', 'wp-plugins', 'wp-editor', 'wp-data' ), NOW_OPEN_SEO_VERSION, true );
		wp_set_script_translations( 'now-open-seo-block-editor', 'now-open-seo', dirname( NOW_OPEN_SEO_FILE ) . '/languages' );
	}

	public static function meta_box( string $post_type ): void {
		if ( ! isset( ContentTypes::post_types()[ $post_type ] ) ) {
			return;
		}
		add_meta_box(
			'now-open-seo',
			__( 'Search and sharing (SEO)', 'now-open-seo' ),
			static fn( \WP_Post $post ) => self::mount( 'post', $post->ID ),
			$post_type,
			'normal',
			'default',
			// The block editor shows the sidebar instead.
			array( '__back_compat_meta_box' => true )
		);
	}

	public static function term_fields(): void {
		foreach ( array_keys( ContentTypes::taxonomies() ) as $taxonomy ) {
			add_action(
				$taxonomy . '_edit_form_fields',
				static function ( \WP_Term $term ): void {
					echo '<tr class="form-field"><th scope="row">' . esc_html__( 'Search and sharing (SEO)', 'now-open-seo' ) . '</th><td>';
					self::mount( 'term', $term->term_id );
					echo '</td></tr>';
				},
				20
			);
		}
	}

	public static function save_post( int $post_id ): void {
		if ( ! wp_is_post_autosave( $post_id ) && ! wp_is_post_revision( $post_id ) && current_user_can( 'edit_post', $post_id ) ) {
			self::save( 'post', $post_id );
		}
	}

	public static function save_term( int $term_id ): void {
		if ( current_user_can( 'edit_term', $term_id ) ) {
			self::save( 'term', $term_id );
		}
	}

	private static function save( string $type, int $id ): void {
		$nonce = isset( $_POST[ self::NONCE ] ) ? sanitize_key( $_POST[ self::NONCE ] ) : '';
		// The nonce names the object, so saving one post never writes to another one saved by a hook.
		if ( ! isset( $_POST[ self::FIELD ] ) || ! wp_verify_nonce( $nonce, self::nonce_action( $type, $id ) ) ) {
			return;
		}
		$values = json_decode( wp_unslash( $_POST[ self::FIELD ] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- SeoMetaStore sanitizes each field.
		if ( is_array( $values ) ) {
			SeoMetaStore::save( $type, $id, $values );
		}
	}

	private static function mount( string $type, int $id ): void {
		self::enqueue();
		wp_nonce_field( self::nonce_action( $type, $id ), self::NONCE, false );
		$values = wp_json_encode( (object) SeoMetaStore::get( $type, $id )->to_array() );
		if ( ! is_string( $values ) ) {
			$values = '{}';
		}
		printf(
			'<input type="hidden" name="%1$s" value="%2$s" /><div class="now-open-seo-panel" data-type="%3$s" data-id="%4$d"></div>',
			esc_attr( self::FIELD ),
			// esc_attr() keeps entities such as &quot; as they are, which would break the JSON.
			htmlspecialchars( $values, ENT_QUOTES, 'UTF-8' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_attr( $type ),
			absint( $id )
		);
	}

	private static function nonce_action( string $type, int $id ): string {
		return "now_open_seo_{$type}_{$id}";
	}

	public static function enqueue(): void {
		if ( self::$enqueued ) {
			return;
		}
		self::$enqueued = true;
		wp_enqueue_media();
		wp_enqueue_style( 'now-open-seo-admin', plugins_url( 'assets/admin.css', NOW_OPEN_SEO_FILE ), array( 'wp-components' ), NOW_OPEN_SEO_VERSION );
		wp_enqueue_script( 'now-open-seo-panel', plugins_url( 'assets/seo-panel.js', NOW_OPEN_SEO_FILE ), array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n' ), NOW_OPEN_SEO_VERSION, true );
		wp_set_script_translations( 'now-open-seo-panel', 'now-open-seo', dirname( NOW_OPEN_SEO_FILE ) . '/languages' );
		wp_add_inline_script(
			'now-open-seo-panel',
			'window.nowOpenSeoConfig = ' . wp_json_encode(
				array(
					'ai'            => AiSuggester::is_available(),
					'schemaTypes'   => SeoMetaStore::SCHEMA_TYPES,
					'siteName'      => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
					'siteHidden'    => ! get_option( 'blog_public' ),
					'siteIcon'      => get_site_icon_url( 64 ),
					'variables'     => TemplateField::variables( 'pt' ) + TemplateField::variables( 'pt', true ),
					'termVariables' => TemplateField::variables( 'tax' ) + TemplateField::variables( 'tax', true ),
				)
			) . ';',
			'before'
		);
	}
}
