<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\WooCommerce;

use NowOpenSeo\Data\Sanitize;

defined( 'ABSPATH' ) || exit;

/**
 * Product facts merchant feeds need and WooCommerce does not store.
 */
final class ProductFields {

	public const MPN             = '_now_open_seo_mpn';
	public const CONDITION       = '_now_open_seo_condition';
	public const GOOGLE_CATEGORY = '_now_open_seo_google_category';
	public const NO_IDENTIFIER   = '_now_open_seo_no_identifier';

	/**
	 * Variation inputs are an array, so they cannot share the product input's name.
	 */
	private const VARIATION_MPN_INPUT = '_now_open_seo_variation_mpn';

	public static function register(): void {
		// Inventory tab stays visible on variable, external and grouped products even when taxes are off.
		add_action( 'woocommerce_product_options_inventory_product_data', array( self::class, 'render' ) );
		add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( self::class, 'render_variation' ), 10, 3 );
		add_action( 'woocommerce_admin_process_variation_object', array( self::class, 'save_variation' ), 10, 2 );
	}

	public static function render(): void {
		echo '<div class="options_group">';
		woocommerce_wp_text_input(
			array(
				'id'            => self::MPN,
				'label'         => __( 'MPN', 'now-open-seo' ),
				'description'   => __( 'Manufacturer part number.', 'now-open-seo' ),
				'desc_tip'      => true,
				// Variable products keep the MPN on each variation.
				'wrapper_class' => 'hide_if_variable',
			)
		);
		woocommerce_wp_select(
			array(
				'id'      => self::CONDITION,
				'label'   => __( 'Condition', 'now-open-seo' ),
				'options' => array(
					''            => __( 'Shop default', 'now-open-seo' ),
					'new'         => __( 'New', 'now-open-seo' ),
					'refurbished' => __( 'Refurbished', 'now-open-seo' ),
					'used'        => __( 'Used', 'now-open-seo' ),
				),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'          => self::GOOGLE_CATEGORY,
				'label'       => __( 'Google product category', 'now-open-seo' ),
				'description' => __( 'Numeric category ID or the full category path.', 'now-open-seo' ),
				'desc_tip'    => true,
			)
		);
		woocommerce_wp_checkbox(
			array(
				'id'    => self::NO_IDENTIFIER,
				'label' => __( 'This product has no GTIN or MPN', 'now-open-seo' ),
			)
		);
		echo '</div>';
	}

	public static function save( \WC_Product $product ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WooCommerce checked the nonce and capability before this hook.
		if ( ! isset( $_POST[ self::CONDITION ] ) ) {
			return;
		}
		$condition = sanitize_key( wp_unslash( $_POST[ self::CONDITION ] ) );
		$product->update_meta_data( self::CONDITION, in_array( $condition, array( 'new', 'refurbished', 'used' ), true ) ? $condition : '' );
		$product->update_meta_data( self::MPN, Sanitize::line( wp_unslash( $_POST[ self::MPN ] ?? '' ) ) );
		$product->update_meta_data( self::GOOGLE_CATEGORY, Sanitize::line( wp_unslash( $_POST[ self::GOOGLE_CATEGORY ] ?? '' ) ) );
		$product->update_meta_data( self::NO_IDENTIFIER, isset( $_POST[ self::NO_IDENTIFIER ] ) ? 'yes' : '' );
		// phpcs:enable
	}

	/**
	 * @param int                 $loop      Row index in the variations form.
	 * @param array<string,mixed> $data      Variation meta.
	 * @param \WP_Post            $variation Variation post.
	 */
	public static function render_variation( int $loop, array $data, \WP_Post $variation ): void {
		woocommerce_wp_text_input(
			array(
				'id'            => self::VARIATION_MPN_INPUT . '_' . $loop,
				'name'          => self::VARIATION_MPN_INPUT . '[' . $loop . ']',
				'value'         => (string) get_post_meta( $variation->ID, self::MPN, true ),
				'label'         => __( 'MPN', 'now-open-seo' ),
				'wrapper_class' => 'form-row form-row-full',
			)
		);
	}

	public static function save_variation( \WC_Product $variation, int $loop ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WooCommerce checked the nonce and capability before this hook.
		if ( isset( $_POST[ self::VARIATION_MPN_INPUT ][ $loop ] ) ) {
			$variation->update_meta_data( self::MPN, Sanitize::line( wp_unslash( $_POST[ self::VARIATION_MPN_INPUT ][ $loop ] ) ) );
		}
		// phpcs:enable
	}
}
