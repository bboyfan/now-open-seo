<?php
/**
 * Shop data and Bricks checks, loaded by tests/integration.php.
 *
 * phpcs:disable
 */

use NowOpenSeo\Data\PostContent;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Integration\WooCommerce\Feeds;
use NowOpenSeo\Integration\WooCommerce\ProductReader;
use NowOpenSeo\Integration\WooCommerce\ShippingServices;

wp_set_current_user( 1 );
$commerce_settings = get_option( 'now_open_seo_settings' );
$commerce_options  = array();
foreach ( array( 'woocommerce_price_decimal_sep', 'woocommerce_price_thousand_sep', 'woocommerce_price_num_decimals' ) as $commerce_option ) {
	$commerce_options[ $commerce_option ] = get_option( $commerce_option );
}

/* Shipping costs and delivery times. */
update_option( 'woocommerce_price_decimal_sep', ',' );
update_option( 'woocommerce_price_thousand_sep', '.' );
update_option( 'woocommerce_price_num_decimals', 2 );
$japan = new WC_Shipping_Zone();
$japan->set_zone_name( 'Japan' );
$japan->add_location( 'JP', 'country' );
$japan->save();
$japan_add = static function ( string $type, array $settings ) use ( $japan ): int {
	$instance = $japan->add_shipping_method( $type );
	update_option( "woocommerce_{$type}_{$instance}_settings", $settings );
	return $instance;
};
$japan_add( 'flat_rate', array( 'title' => 'Blank', 'tax_status' => 'none', 'cost' => '' ) );
$parcel = $japan_add( 'flat_rate', array( 'title' => 'Parcel', 'tax_status' => 'none', 'cost' => '4.90' ) );
$japan_add( 'free_shipping', array( 'title' => 'Free over 1000', 'requires' => 'min_amount', 'min_amount' => '1.000' ) );
$pickup = $japan_add( 'local_pickup', array( 'title' => 'Counter', 'tax_status' => 'none', 'cost' => '' ) );
$japan_rates = array_values( array_filter( ShippingServices::rates(), static fn( array $rate ): bool => 'JP' === $rate['country'] ) );
$check( array( 'Parcel' ) === array_column( $japan_rates, 'service' ), 'a blank flat rate is not free shipping', $japan_rates );
$check( 4.9 === (float) ( $japan_rates[0]['price'] ?? 0 ) && 1000.0 === (float) ( $japan_rates[0]['free_from'] ?? 0 ), '4.90 stays 4.90 and 1.000 thousand-grouped threshold stays 1000', $japan_rates );

$japan_nodes = static function ( int $instance ): array {
	$nodes = array_column( ShippingServices::nodes( home_url( '/' ) ), null, '@id' );
	return $nodes[ home_url( "/#shipping-service-{$instance}-jp" ) ] ?? array();
};
$day_range = static fn( ?array $period ): array => array( $period['duration']['minValue'] ?? null, $period['duration']['maxValue'] ?? null );
Settings::update( array( 'handling_days_min' => '', 'handling_days_max' => '', 'transit_days_min' => '', 'transit_days_max' => '' ) );
$node = $japan_nodes( $parcel );
$check( $node && ! isset( $node['handlingTime'] ) && ! isset( $node['shippingConditions'][0]['transitTime'] ), 'delivery times are absent when not set', $node );
Settings::update( array( 'handling_days_min' => '3', 'handling_days_max' => '0', 'transit_days_max' => '5' ) );
$node = $japan_nodes( $parcel );
$check( array( 0, 3 ) === $day_range( $node['handlingTime'] ?? null ) && array( 0, 5 ) === $day_range( $node['shippingConditions'][0]['transitTime'] ?? null ), 'swapped days are ordered and a maximum alone starts at 0', $node );
Settings::update( array( 'handling_days_min' => '2', 'handling_days_max' => '', 'transit_days_min' => '4', 'transit_days_max' => '' ) );
$node = $japan_nodes( $parcel );
$check( $node && ! isset( $node['handlingTime'] ) && ! isset( $node['shippingConditions'][0]['transitTime'] ), 'a minimum alone promises nothing', $node );
Settings::update( array( 'handling_days_min' => '', 'handling_days_max' => '2' ) );
$node = $japan_nodes( $pickup );
$check( isset( $node['handlingTime'] ) && ! isset( $node['shippingConditions'][0]['transitTime'] ), 'pickup publishes handling time only', $node );
$japan->delete();
foreach ( $commerce_options as $commerce_option => $value ) {
	update_option( $commerce_option, $value );
}

/* External and grouped products, and drafts inside a group. */
Settings::update( array( 'feed_google' => true, 'feed_meta' => true, 'feed_condition' => 'new' ) );
$commerce_file  = wp_upload_bits( 'commerce.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) );
$commerce_image = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'commerce', 'post_status' => 'inherit' ), $commerce_file['file'] );
$commerce_save  = static function ( WC_Product $item, array $props ): WC_Product {
	$item->set_props( $props + array( 'status' => 'publish' ) );
	$item->save();
	return $item;
};
$group_child = $commerce_save( new WC_Product_Simple(), array( 'name' => 'Group child', 'regular_price' => '50' ) );
$group_draft = $commerce_save( new WC_Product_Simple(), array( 'name' => 'Draft child', 'regular_price' => '5', 'status' => 'draft' ) );
$before      = Feeds::diagnostics();
$external    = $commerce_save( new WC_Product_External(), array( 'name' => 'Sold elsewhere', 'regular_price' => '70', 'image_id' => $commerce_image, 'product_url' => 'https://example.com/buy' ) );
$grouped     = $commerce_save( new WC_Product_Grouped(), array( 'name' => 'Tea set group', 'children' => array( $group_child->get_id(), $group_draft->get_id() ), 'image_id' => $commerce_image ) );
foreach ( array( $external, $grouped ) as $item ) {
	wp_set_object_terms( $item->get_id(), 'NOW Tea', 'product_brand' );
	update_post_meta( $item->get_id(), '_now_open_seo_mpn', 'SET-1' );
}
$check( 50.0 === (float) ProductReader::price( wc_get_product( $grouped->get_id() ) ), 'a draft child does not set the grouped price', ProductReader::price( wc_get_product( $grouped->get_id() ) ) );
$check( $before === Feeds::diagnostics(), 'external and grouped products are not reported as incomplete', array( $before, Feeds::diagnostics() ) );
foreach ( array( 'google-merchant' => 'google', 'meta-catalog' => 'meta' ) as $file => $channel ) {
	delete_transient( Feeds::cache_key( $channel ) );
	$feed = $get( "/feeds/{$file}.xml" )['body'];
	$check( str_contains( $feed, '<channel>' ) && ! str_contains( $feed, 'Sold elsewhere' ) && ! str_contains( $feed, 'Tea set group' ), "no external or grouped products in the {$channel} feed", $feed );
}

/* The offer filter runs once for a product and once for each variation. */
$size = new WC_Product_Attribute();
$size->set_name( 'Size' );
$size->set_options( array( 'S', 'L' ) );
$size->set_visible( true );
$size->set_variation( true );
$mug    = $commerce_save( new WC_Product_Variable(), array( 'name' => 'Offer mug', 'attributes' => array( $size ) ) );
$mug_ids = array();
foreach ( array( 'S', 'L' ) as $value ) {
	$mug_ids[] = $commerce_save( new WC_Product_Variation(), array( 'parent_id' => $mug->get_id(), 'attributes' => array( 'size' => $value ), 'regular_price' => '90' ) )->get_id();
}
WC_Product_Variable::sync( $mug->get_id() );
@mkdir( WPMU_PLUGIN_DIR );
file_put_contents( WPMU_PLUGIN_DIR . '/offer-filter.php', '<?php add_filter( "now_open_seo_product_offer", function ( $offer, $product ) { $offer["testProducts"][] = $product->get_id(); return $offer; }, 10, 2 );' );
$single = $graph( $get( get_permalink( $group_child->get_id() ) )['body'] )['nodes']['Product']['offers'] ?? array();
$family = $graph( $get( get_permalink( $mug->get_id() ) )['body'] )['nodes']['ProductGroup']['hasVariant'] ?? array();
unlink( WPMU_PLUGIN_DIR . '/offer-filter.php' );
$check( array( $group_child->get_id() ) === ( $single['testProducts'] ?? null ), 'offer filter on a simple product', $single );
$check( array( array( $mug_ids[0] ), array( $mug_ids[1] ) ) === array_column( array_column( $family, 'offers' ), 'testProducts' ), 'offer filter on every variation', $family );

foreach ( array_merge( array( $external->get_id(), $grouped->get_id(), $group_child->get_id(), $group_draft->get_id() ), $mug_ids, array( $mug->get_id(), $commerce_image ) ) as $commerce_id ) {
	wp_delete_post( $commerce_id, true );
}
delete_transient( Feeds::cache_key( 'google' ) );
delete_transient( Feeds::cache_key( 'meta' ) );

/* Bricks: nothing without Bricks, and nothing a visitor does not get. */
$bricks_elements = array(
	array( 'id' => 'inner', 'parent' => 'box', 'name' => 'text-basic', 'settings' => array( 'text' => 'GRANDCHILDWORD' ) ),
	array( 'id' => 'box', 'parent' => 'gone', 'name' => 'container', 'settings' => array() ),
	array( 'id' => 'gone', 'parent' => 0, 'name' => 'section', 'settings' => array( '_hideElementFrontend' => true ) ),
	array( 'id' => 'child', 'parent' => 'gone', 'name' => 'text-basic', 'settings' => array( 'text' => 'CHILDWORD' ) ),
	array( 'id' => 'member', 'parent' => 0, 'name' => 'text-basic', 'settings' => array( 'text' => 'MEMBERWORD', '_conditions' => array( array( array( 'key' => 'user_logged_in', 'compare' => '==', 'value' => '1' ) ) ) ) ),
	array( 'id' => 'open', 'parent' => 0, 'name' => 'text-basic', 'settings' => array( 'text' => 'Everyone reads this.' ) ),
);
$bricks_hidden = $post( array( 'post_type' => 'page', 'post_title' => 'Bricks Hidden', 'post_name' => 'bricks-hidden', 'post_content' => '' ) );
update_post_meta( $bricks_hidden, '_bricks_page_content_2', $bricks_elements );
$html = $get( get_permalink( $bricks_hidden ) )['body'];
$check( ! str_contains( $html, 'Everyone reads this.' ), 'stored Bricks data is ignored when Bricks is not active', $html );

defined( 'BRICKS_VERSION' ) || define( 'BRICKS_VERSION', 'test' );
$preview     = $rest( 'POST', '/now-open-seo/v1/preview', array( 'type' => 'post', 'id' => $bricks_hidden, 'draft' => array( 'title' => 'Bricks Hidden', 'excerpt' => '', 'content' => '' ) ) )->get_data();
$description = $preview['seo']['description'] ?? '';
$check( str_contains( $description, 'Everyone reads this.' ) && ! preg_match( '/CHILDWORD|MEMBERWORD/', $description ), 'hidden and conditional Bricks elements and their children are left out', $description );
$check( 'Everyone reads this.' === PostContent::text( get_post( $bricks_hidden ) ), 'the extracted text holds only what every visitor gets', PostContent::text( get_post( $bricks_hidden ) ) );
wp_delete_post( $bricks_hidden, true );

/* Bricks password protection template: no post_password, yet visitors are locked out. */
$locked_built = $post( array( 'post_type' => 'page', 'post_title' => 'Members Built', 'post_name' => 'members-built', 'post_content' => 'CONTENTWORD behind the template.' ) );
update_post_meta( $locked_built, '_bricks_page_content_2', array( array( 'id' => 'a', 'parent' => 0, 'name' => 'text-basic', 'settings' => array( 'text' => 'BRICKSWORD behind the template.' ) ) ) );
$locked_plain = $post( array( 'post_type' => 'page', 'post_title' => 'Members Plain', 'post_name' => 'members-plain', 'post_content' => 'CONTENTWORD behind the template.' ) );
$unlisted     = $post( array( 'post_type' => 'page', 'post_title' => 'Not Members', 'post_name' => 'not-members', 'post_content' => 'Open words stay readable.' ) );
$lock         = $post( array( 'post_type' => 'bricks_template', 'post_title' => 'Lock' ) );
update_post_meta( $lock, '_bricks_template_type', 'password_protection' );
update_post_meta( $lock, '_bricks_template_settings', array( 'passwordProtectionPassword' => 'secret', 'templateConditions' => array( array( 'main' => 'ids', 'ids' => array( $locked_built, $locked_plain ), 'exclude' => false ) ) ) );
file_put_contents( WPMU_PLUGIN_DIR . '/commerce-bricks.php', "<?php define( 'BRICKS_VERSION', 'test' );" );
$page_head = static fn( int $id ): string => (string) strstr( $get( get_permalink( $id ) )['body'], '</head>', true );
$head      = $page_head( $locked_built );
$check( str_contains( $head, 'Members Built' ) && ! preg_match( '/BRICKSWORD|CONTENTWORD/', $head ), 'a template-locked page publishes neither Bricks nor stored content', $head );
$head = $page_head( $locked_plain );
$check( str_contains( $head, 'Members Plain' ) && ! str_contains( $head, 'CONTENTWORD' ), 'a template-locked page without Bricks data stays private', $head );
$head = $page_head( $unlisted );
$check( str_contains( $head, 'Open words stay readable.' ), 'a page the template does not list stays readable', $head );
unlink( WPMU_PLUGIN_DIR . '/commerce-bricks.php' );
foreach ( array( $lock, $locked_built, $locked_plain, $unlisted ) as $commerce_id ) {
	wp_delete_post( $commerce_id, true );
}

Settings::update( $commerce_settings );
