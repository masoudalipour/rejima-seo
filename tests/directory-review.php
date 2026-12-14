<?php
/**
 * Run wp eval-file tests/directory-review.php on an isolated test installation
 * with pretty permalinks. All HTTP calls are intercepted. Uses temporary rules.
 */
if ( ! defined( 'ABSPATH' ) || 'cli' !== PHP_SAPI ) { exit; }

global $wpdb;
$check = static function ( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
};
$invoke = static function ( $class, $method, ...$args ) {
	$ref = new ReflectionMethod( $class, $method );
	if ( PHP_VERSION_ID < 80100 ) { $ref->setAccessible( true ); }
	return $ref->invoke( null, ...$args );
};
$manager = Rejima_SEO_Redirect_Manager::class;
$rule = static function ( $method, ...$args ) use ( $manager, $invoke ) {
	return $invoke( $manager, $method, ...$args );
};
$check( get_option( 'permalink_structure' ) && Rejima_SEO::toolkit_owns_output(), 'Enable pretty permalinks and Rejima output' );
$check( false === has_action( 'admin_notices', array( $manager, 'render_pending_redirect_notices' ) ), 'Scoped deletion prompts' );
$check( false === has_action( 'admin_notices', array( $manager, 'render_pending_slug_redirect_notices' ) ), 'Scoped slug prompts' );
foreach ( array( '/a<b>html</b>', '/%3Cdiv%3E', '/%0aexample', '/a/../b', '/a/%2e%2e/b', '//example.test', 'https://other.invalid/url', '/x?bad', '/x#bad', '/a%5Cb', array() ) as $bad ) {
	$check( false === $rule( 'normalize_path', $bad ), 'Reject invalid path ' . wp_json_encode( $bad ) );
}
$check( '/%D8%B1' === $rule( 'normalize_path', '/%D8%B1/' ), 'Percent-encoded slug' );
$check( '/رژیما' === $rule( 'normalize_path', home_url( '/رژیما/' ) ), 'Persian slug' );
$check( ! $rule( 'normalize_regex', '^/<tag>$' ) && ! $rule( 'normalize_regex', '^/([$' ), 'Bad regex' );
$check( array( 'Camp' => 'OK', 'tags' => array( 'id' => '0' ) ) === $rule( 'sanitize_query_args', array(
	'Camp' => '<b>OK</b>', 'tags' => array( 'id' => '0', 'bad?' => 'ignored' ), '_wpnonce' => 'ignored', 'bad key' => 'ignored',
) ), 'Recursive query filtering' );

$old = array( $_GET, $_POST, $_SERVER, get_current_user_id() );
$prefix = '/review-' . wp_generate_password( 12, false, false );
$table = $wpdb->prefix . 'rejima_seo_redirects';
$requests = array();
$http = static function ( $response, $args, $url ) use ( &$requests ) {
	$requests[] = array( $url, json_decode( $args['body'] ?? '', true ) );
	return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'output_text' => '{"title":"Draft","description":"Example"}' ) ) );
};
$fake_key = static function () { return 'fake-test-key'; };
$redirect = static function ( $url, $status ) { throw new UnexpectedValueException( $url, $status ); };
add_filter( 'pre_http_request', $http, 1, 3 );
add_filter( 'pre_option_rejima_seo_ai_api_key', $fake_key );
add_filter( 'pre_option_rejima_seo_indexnow_key', $fake_key );
$history = get_option( 'rejima_seo_indexnow_history', null );
add_filter( 'wp_redirect', $redirect, -100, 2 );
try {
	$check( 'invalid' === $rule( 'store_redirect', $prefix, '/<b>x', 301, false ), 'Reject bad import target' );
	$check( 'invalid' === $rule( 'store_redirect', $prefix . '<b>', '/ok', 301, false ), 'Reject bad import source' );
	$check( 'added' === $rule( 'store_redirect', '^' . $prefix . '/(\d+)$', $prefix . '/new/$1', 301, false, true, true, true ), 'Save regex' );
	$check( $prefix . '/new/23' === $rule( 'find_redirect_for_path', $prefix . '/23' )['resolved_target'], 'Regex capture substitution' );
	$check( 'added' === $rule( 'store_redirect', $prefix . '/42', $prefix . '/special', 302, false ), 'Save exact' );
	$check( 'loop' === $rule( 'store_redirect', $prefix . '/special', $prefix . '/42', 301, false ), 'Loop protection' );
	$check( 'added' === $rule( 'store_redirect', $prefix . '/gone', '', 410, false ), '410 without destination' );
	$_GET = array( 'campaign' => 'a&b=c', 'term' => 'رشت', 'bad<>key' => 'x', 'q' => '<b>ok</b>' );
	foreach ( array( '/23' => array( 301, '/new/23?campaign=a%26b%3Dc&term=' . rawurlencode( 'رشت' ) . '&q=ok' ), '/42' => array( 302, '/special' ) ) as $path => $expected ) {
		$_SERVER['REQUEST_URI'] = $prefix . $path . '?campaign=anything';
		try {
			$manager::maybe_redirect();
			throw new RuntimeException( 'No redirect' );
		} catch ( UnexpectedValueException $result ) {
			$check( $result->getCode() === $expected[0] && home_url( $prefix . $expected[1] ) === $result->getMessage(), 'Location: ' . $result->getMessage() );
		}
	}
	$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
	wp_set_current_user( $admin );
	$_GET = array( 'filter_expression' => 'custom' );
	$check( '' === $invoke( Rejima_SEO_Search_Console::class, 'selected_filter_expression' ), 'Unverified report filter' );
	$_GET['rejima_seo_report_nonce'] = wp_create_nonce( 'rejima_seo_report_filters' );
	$check( 'custom' === $invoke( Rejima_SEO_Search_Console::class, 'selected_filter_expression' ), 'Verified report filter' );
	if ( class_exists( 'WC_Product_Simple' ) ) {
		$products = wc_get_products( array( 'status' => 'publish', 'limit' => 1 ) );
		$check( ! empty( $products ), 'Create one published product' );
		$product = clone $products[0];
		$product->update_meta_data( '_rejima_seo_brand', 'Before' );
		$_POST = array( '_rejima_seo_brand' => '<b>After</b>' );
		Rejima_SEO::save_product_fields( $product );
		$check( 'Before' === $product->get_meta( '_rejima_seo_brand' ), 'Missing product nonce' );
		$_POST['rejima_seo_product_nonce'] = wp_create_nonce( 'rejima_seo_product_0' );
		Rejima_SEO::save_product_fields( $product );
		$check( 'Before' === $product->get_meta( '_rejima_seo_brand' ), 'Wrong product nonce' );
		wp_set_current_user( 0 );
		$_POST['rejima_seo_product_nonce'] = wp_create_nonce( 'rejima_seo_product_' . $product->get_id() );
		Rejima_SEO::save_product_fields( $product );
		$check( 'Before' === $product->get_meta( '_rejima_seo_brand' ), 'Insufficient permission' );
		wp_set_current_user( $admin );
		$_POST['rejima_seo_product_nonce'] = wp_create_nonce( 'rejima_seo_product_' . $product->get_id() );
		Rejima_SEO::save_product_fields( $product );
		$check( 'After' === $product->get_meta( '_rejima_seo_brand' ), 'Valid product save' );
	}
	$settings = array( 'ai_enabled' => 0, 'ai_model' => 'test', 'ai_provider' => 'openai' );
	$requests = array();
	$ai = static function ( $config, $image = '' ) use ( $invoke ) {
		return $invoke( Rejima_SEO::class, 'request_ai_draft', $config, 'test', 'fixture', 100, $image );
	};
	$check( ! $ai( $settings ) && ! $requests, 'Disabled AI' );
	$settings['ai_enabled'] = 1;
	$check( 'Draft' === $ai( $settings )['title'] && false === $requests[0][1]['store'], 'Legacy draft' );
	$ai( $settings, 'https://example.test/a.jpg' );
	$check( 'input_image' === $requests[1][1]['input'][0]['content'][1]['type'], 'Image payload' );
	$settings['ai_provider'] = 'wordpress';
	$before = did_filter( 'wp_ai_client_prevent_prompt' );
	add_filter( 'wp_ai_client_prevent_prompt', '__return_true' );
	$check( ! $ai( $settings ) && ! $ai( $settings, 'https://example.test/a.jpg' ) && 2 === count( $requests ), 'No fallback from blocked core requests' );
	if ( function_exists( 'wp_supports_ai' ) && wp_supports_ai() ) {
		$check( did_filter( 'wp_ai_client_prevent_prompt' ) >= $before + 2, 'Text and image prompts reached WordPress' );
	}
	$check( $invoke( Rejima_SEO::class, 'submit_indexnow_urls', array( home_url( '/eligible' ), 'https://other.invalid/private' ) ), 'IndexNow accepted' );
	$check( 'https://api.indexnow.org/indexnow' === $requests[2][0] && array( home_url( '/eligible' ) ) === $requests[2][1]['urlList'], 'IndexNow same-host filter' );
	echo "Directory review checks passed.\n";
} finally {
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE source_path LIKE %s OR source_path LIKE %s', $table, $wpdb->esc_like( $prefix ) . '%', $wpdb->esc_like( '^' . $prefix ) . '%' ) );
	wp_cache_delete( 'last_changed', Rejima_SEO_Redirect_Manager::RULE_CACHE );
	remove_filter( 'pre_http_request', $http, 1 );
	remove_filter( 'wp_redirect', $redirect, -100 );
	remove_filter( 'wp_ai_client_prevent_prompt', '__return_true' );
	remove_filter( 'pre_option_rejima_seo_ai_api_key', $fake_key );
	remove_filter( 'pre_option_rejima_seo_indexnow_key', $fake_key );
	if ( null === $history ) { delete_option( 'rejima_seo_indexnow_history' ); }
	else { update_option( 'rejima_seo_indexnow_history', $history, false ); }
	list( $_GET, $_POST, $_SERVER, $user_id ) = $old;
	wp_set_current_user( $user_id );
}
