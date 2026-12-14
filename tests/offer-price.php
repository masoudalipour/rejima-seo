<?php
/**
 * Run with wp eval-file tests/offer-price.php on an isolated WooCommerce
 * site where Rejima SEO manages output. No products or settings are saved.
 */

if ( ! defined( 'ABSPATH' ) || 'cli' !== PHP_SAPI ) { exit; }

$check = static function ( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
};
$check( Rejima_SEO::toolkit_owns_output(), 'Use a test site where Rejima SEO owns output.' );
$currency = 'IRT';
$options = array();
$currency_filter = static function () use ( &$currency ) { return $currency; };
$settings_filter = static function ( $s ) use ( &$options ) {
	$s = is_array( $s ) ? $s : array();
	$s['offer_price'] = $options;
	return $s;
};
add_filter( 'woocommerce_currency', $currency_filter, 999 );
add_filter( 'option_rejima_seo_settings', $settings_filter, 999 );
add_filter( 'default_option_rejima_seo_settings', $settings_filter, 999 );
try {
	$product = new WC_Product_Simple();
	$product->set_tax_status( 'none' );
	$product->set_regular_price( '300000' );
	$product->set_price( '300000' );
	$amounts = Rejima_SEO_Offer_Price::amounts( $product );
	$check( 'IRR' === $amounts['priceCurrency'] && 3000000.0 === (float) $amounts['price'], 'Regular offer' );
	$check( ! isset( $amounts['priceSpecification'] ), 'No inactive sale' );
	$product->set_sale_price( '225000' );
	$product->set_price( '225000' );
	$amounts = Rejima_SEO_Offer_Price::amounts( $product );
	$spec = $amounts['priceSpecification'];
	$check( 2250000.0 === (float) $amounts['price'] && 3000000.0 === (float) $spec['price'], 'Current and regular prices' );
	$check( 'IRR' === $spec['priceCurrency'] && 'https://schema.org/StrikethroughPrice' === $spec['priceType'], 'Sale markup' );
	$check( '225000' === $product->get_price() && 'IRT' === get_woocommerce_currency(), 'Native prices and currency unchanged' );

	$options = array( 'show_rials' => 0 );
	$check( 'IRR' === Rejima_SEO_Offer_Price::amounts( $product )['priceCurrency'], 'Display switch is independent' );
	$options = array( 'currency' => 'store' );
	$check( 'IRT' === Rejima_SEO_Offer_Price::amounts( $product )['priceCurrency'], 'Override disabled' );
	$options = array();
	foreach ( array( 'IRR', 'USD', 'EUR' ) as $currency ) {
		$amounts = Rejima_SEO_Offer_Price::amounts( $product );
		$check( $currency === $amounts['priceCurrency'] && 225000.0 === (float) $amounts['price'], 'No conversion for ' . $currency );
	}
	$currency = 'IRT';
	$product->set_price( '0' );
	$check( 0.0 === (float) Rejima_SEO_Offer_Price::amounts( $product )['price'], 'Preserve zero' );
	$clean = Rejima_SEO::sanitize_settings( array( 'offer_price' => array( 'currency' => 'USD', 'show_rials' => '0' ) ) );
	$check( array( 'currency' => 'store', 'show_rials' => 0 ) === $clean['offer_price'], 'Allow only the supported mapping' );
	echo "Offer price checks passed.\n";
} finally {
	remove_filter( 'woocommerce_currency', $currency_filter, 999 );
	remove_filter( 'option_rejima_seo_settings', $settings_filter, 999 );
	remove_filter( 'default_option_rejima_seo_settings', $settings_filter, 999 );
}
