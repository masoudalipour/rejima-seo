<?php
/**
 * Display-only Toman to rial conversion for WooCommerce offers.
 *
 * @package Rejima_SEO
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Rejima_SEO_Offer_Price {
	const RIALS_PER_TOMAN = 10;

	public static function init() {
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'product_html' ), 30, 2 );
		add_filter( 'woocommerce_available_variation', array( __CLASS__, 'variation_html' ), 30, 3 );
	}

	public static function settings( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'currency' => 'IRR' === ( $raw['currency'] ?? 'IRR' ) ? 'IRR' : 'store',
			'show_rials' => (int) in_array( $raw['show_rials'] ?? 1, array( 1, '1' ), true ),
		);
	}

	public static function render_settings() {
		if ( ! function_exists( 'get_woocommerce_currency' ) ) { return; }
		$settings = self::settings( get_option( 'rejima_seo_settings', array() )['offer_price'] ?? array() );
		?>
		<h2><?php esc_html_e( 'WooCommerce offer currency', 'rejima-seo' ); ?></h2>
		<p><?php esc_html_e( 'Applies only when WooCommerce reports IRT and Rejima SEO manages output. Store prices, checkout, orders and payments keep their existing currency.', 'rejima-seo' ); ?></p>
		<table class="form-table">
			<tr><th scope="row"><label for="rejima-offer-currency"><?php esc_html_e( 'SEO currency override', 'rejima-seo' ); ?></label></th>
			<td><select id="rejima-offer-currency" name="rejima_seo_settings[offer_price][currency]">
				<option value="IRR" <?php selected( $settings['currency'], 'IRR' ); ?>><?php esc_html_e( 'Iranian rial (IRR) for Toman prices', 'rejima-seo' ); ?></option>
				<option value="store" <?php selected( $settings['currency'], 'store' ); ?>><?php esc_html_e( 'Use store currency', 'rejima-seo' ); ?></option>
			</select></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Price conversion multiplier', 'rejima-seo' ); ?></th>
			<td><?php echo esc_html( self::RIALS_PER_TOMAN ); ?> <?php esc_html_e( 'rials per Toman (fixed)', 'rejima-seo' ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Secondary price', 'rejima-seo' ); ?></th>
			<td><input type="hidden" name="rejima_seo_settings[offer_price][show_rials]" value="0">
			<label><input type="checkbox" name="rejima_seo_settings[offer_price][show_rials]" value="1" <?php checked( $settings['show_rials'] ); ?>> <?php esc_html_e( 'Show the equivalent rial amount alongside the Toman price on product pages', 'rejima-seo' ); ?></label>
			<p class="description"><?php esc_html_e( 'Keep this enabled unless your theme already shows the same rial amount and currency.', 'rejima-seo' ); ?></p></td></tr>
		</table>
		<?php
	}

	private static function converts( $currency, $display = false ) {
		if ( 'IRT' !== $currency || ! Rejima_SEO::toolkit_owns_output() ) { return false; }
		$settings = self::settings( get_option( 'rejima_seo_settings', array() )['offer_price'] ?? array() );
		return 'IRR' === $settings['currency'] && ( ! $display || $settings['show_rials'] );
	}

	private static function rials( $price ) {
		// Respect WooCommerce's displayed tax/decimal rounding before converting.
		return round( round( (float) $price, wc_get_price_decimals() ) * self::RIALS_PER_TOMAN );
	}

	public static function amounts( $product ) {
		$currency = get_woocommerce_currency();
		$convert = self::converts( $currency );
		$active = wc_get_price_to_display( $product );
		$amounts = array(
			'priceCurrency' => $convert ? 'IRR' : $currency,
			'price' => $convert ? self::rials( $active ) : $active,
		);
		if ( $convert && ! $product->is_type( 'variable' ) && $product->is_on_sale() && '' !== $product->get_regular_price() ) {
			$regular = self::rials( wc_get_price_to_display( $product, array( 'price' => $product->get_regular_price() ) ) );
			if ( $regular > $amounts['price'] ) {
				$amounts['priceSpecification'] = array(
					'@type' => 'UnitPriceSpecification',
					'priceType' => 'https://schema.org/StrikethroughPrice',
					'priceCurrency' => 'IRR',
					'price' => $regular,
				);
			}
		}
		return $amounts;
	}

	private static function label( $amount ) {
		return '<bdi dir="ltr">' . esc_html( number_format_i18n( $amount, 0 ) ) . ' IRR</bdi>';
	}

	private static function secondary( $amounts ) {
		$price = self::label( $amounts['price'] );
		if ( isset( $amounts['priceSpecification'] ) ) {
			$price = '<del>' . self::label( $amounts['priceSpecification']['price'] ) . '</del> <ins>' . $price . '</ins>';
		}
		return ' <small class="rejima-seo-rials">' . $price . '</small>';
	}

	public static function product_html( $html, $product ) {
		if ( '' === $html || is_admin() || ! is_product() || get_queried_object_id() !== $product->get_id()
			|| '' === $product->get_price() || ! self::converts( get_woocommerce_currency(), true ) ) {
			return $html;
		}
		if ( $product->is_type( 'variable' ) ) {
			$low = $product->get_variation_price( 'min', true );
			$high = $product->get_variation_price( 'max', true );
			if ( '' === $low || '' === $high ) { return $html; }
			if ( $low !== $high ) {
				$range = self::label( self::rials( $low ) ) . ' – ' . self::label( self::rials( $high ) );
				return $html . ' <small class="rejima-seo-rials">' . $range . '</small>';
			}
			// WooCommerce hides the variation price when every option costs the same.
			$amounts = array( 'price' => self::rials( $low ) );
			$regular = $product->get_variation_regular_price( 'min', true );
			if ( $regular === $product->get_variation_regular_price( 'max', true )
				&& $product->is_on_sale() && self::rials( $regular ) > $amounts['price'] ) {
				$amounts['priceSpecification'] = array( 'price' => self::rials( $regular ) );
			}
			return $html . self::secondary( $amounts );
		}
		if ( $product->is_type( 'grouped' ) ) { return $html; }
		return $html . self::secondary( self::amounts( $product ) );
	}

	public static function variation_html( $data, $parent, $variation ) {
		// This payload also serves AJAX-loaded variations. Leave numeric fields untouched.
		if ( ! wp_doing_ajax() && ( is_admin() || ! is_product() || get_queried_object_id() !== $parent->get_id() ) ) {
			return $data;
		}
		if ( empty( $data['price_html'] ) || '' === $variation->get_price()
			|| ! self::converts( get_woocommerce_currency(), true ) ) { return $data; }
		$data['price_html'] .= self::secondary( self::amounts( $variation ) );
		return $data;
	}
}
