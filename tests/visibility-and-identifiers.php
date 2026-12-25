<?php
/**
 * Run with wp eval-file tests/visibility-and-identifiers.php on a test site
 * with WooCommerce, Rejima SEO, and at least one published product.
 * No product or post changes are saved.
 */

if ( ! defined( 'ABSPATH' ) || 'cli' !== PHP_SAPI ) { exit; }

$check = static function ( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
};

$page = new WP_Post( (object) array(
	'ID'            => 99999999,
	'post_type'     => 'page',
	'filter'        => 'raw',
	'post_title'    => 'Sample Page',
	'post_name'     => 'sample-page',
	'post_date'     => '2025-01-01 10:00:00',
	'post_modified' => '2025-01-01 10:00:00',
	'post_content'  => "This is an example page. It's different from a blog post ... Most people start with an About page",
) );
$check( Rejima_SEO::is_utility_page( $page ), 'Starter page' );
$page->post_modified = '2025-01-02 10:00:00';
$check( ! Rejima_SEO::is_utility_page( $page ), 'Edited starter page' );
foreach ( array( 'Real content', '[[woocommerce_cart]]', '<!-- wp:woocommerce/mini-cart /-->', '[woocommerce_product_search]' ) as $content ) {
	$page->post_content = $content;
	$check( ! Rejima_SEO::is_utility_page( $page ), $content );
}
foreach ( array( '[woocommerce_cart]', '[woocommerce_checkout]', '[woocommerce_my_account]', '<!-- wp:woocommerce/cart /-->', '<!-- wp:woocommerce/checkout /-->' ) as $content ) {
	$page->post_content = $content;
	$check( Rejima_SEO::is_utility_page( $page ), $content );
}

$gtin = new ReflectionMethod( Rejima_SEO::class, 'verified_gtin' );
$gtin->setAccessible( true );
foreach ( array( '96385074', '036000291452', '4006381333931', '00012345600012' ) as $digits ) {
	$check( array( 'gtin' . strlen( $digits ) => $digits ) === $gtin->invoke( null, $digits ), $digits );
}
foreach ( array( '00000000', '4006381333932', 'SKU-036000291452', '123', '9638,5074', null, array() ) as $bad ) {
	$check( array() === $gtin->invoke( null, $bad ), 'Invalid GTIN accepted' );
}

$products = wc_get_products( array( 'status' => 'publish', 'limit' => 1 ) );
$check( ! empty( $products ), 'A test product is required' );
$parent = clone $products[0];
$parent->update_meta_data( '_rejima_seo_brand', 'Explicit test brand' );
$parent->update_meta_data( '_rejima_seo_gtin', '4006381333931' );
$variation = new WC_Product_Variation();
$variation->set_parent_id( $parent->get_id() );
$variation->set_name( 'Test variant' );
$schema = new ReflectionMethod( Rejima_SEO::class, 'variation_schema' );
$schema->setAccessible( true );
$node = $schema->invoke( null, $variation, $parent );
$check( 'Explicit test brand' === $node['brand']['name'], 'Inherit the parent brand' );
$check( ! isset( $node['gtin13'] ), 'Do not copy the parent GTIN' );
$variation->update_meta_data( '_rejima_seo_brand', 'Variant brand' );
$variation->update_meta_data( '_rejima_seo_gtin', '036000291452' );
$node = $schema->invoke( null, $variation, $parent );
$check( 'Variant brand' === $node['brand']['name'] && '036000291452' === $node['gtin12'], 'Variant identifiers' );
$invoke = static function ( $method, ...$args ) {
	$ref = new ReflectionMethod( Rejima_SEO::class, $method );
	$ref->setAccessible( true );
	return $ref->invoke( null, ...$args );
};
$business = $invoke( 'local_business_settings', array( 'local_business_enabled' => '1', 'local_business_type' => 'Bakery', 'local_business_opening_hours' => "Sa-Th 17:00-22:00\nFr 10:00-12:30\nJomeh 9-12" ) );
$node = $invoke( 'local_business_node', array_merge( $invoke( 'settings' ), $business ), home_url( '/' ), home_url( '/#organization' ) );
$check( 'Bakery' === $node['@type'] && ! isset( $node['openingHours'] ), 'Bakery type' );
$check( array(
	array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => array( 'Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday' ), 'opens' => '17:00', 'closes' => '22:00' ),
	array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => array( 'Friday' ), 'opens' => '10:00', 'closes' => '12:30' ),
) === $node['openingHoursSpecification'], 'Opening hours across the end of the week' );
echo "Visibility and identifier checks passed.\n";
