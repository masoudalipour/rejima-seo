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
$check( '/%d8%b1' === $rule( 'normalize_path', '/%D8%B1/' ), 'Percent-encoded slug' );
$encoded = strtolower( rawurlencode( 'رژیما' ) );
foreach ( array( 'رژیما', strtoupper( $encoded ), $encoded ) as $form ) {
	$check( '/' . $encoded === $rule( 'normalize_path', home_url( '/' . $form . '/' ) ), 'One saved form for ' . $form );
}
$check( '/رژیما-a%2fb' === $rule( 'readable_path', '/' . strtoupper( $encoded ) . '-a%2fb' ), 'Readable address' );
$check( '/کرم‌دار' === $rule( 'readable_path', '/' . strtolower( rawurlencode( 'کرم‌دار' ) ) ), 'Readable half-space' );
// An invisible character must not make two addresses look the same.
foreach ( array( '/a%20b', '/%d8', '/%e2%80%ae%d8%b1', '/a%d8%9c', '/a%e2%80%8b', '/a%c2%ad', '/a%e2%81%a0', '/a%c2%a0b', '/a%e2%80%8c' ) as $kept ) {
	$check( $kept === $rule( 'readable_path', $kept ), 'Keep encoded: ' . $kept );
}
$check( ! $rule( 'normalize_regex', '^/<tag>$' ) && ! $rule( 'normalize_regex', '^/([$' ), 'Bad regex' );
$check( array( 'Camp' => 'OK', 'tags' => array( 'id' => '0' ) ) === $rule( 'sanitize_query_args', array(
	'Camp' => '<b>OK</b>', 'tags' => array( 'id' => '0', 'bad?' => 'ignored' ), '_wpnonce' => 'ignored', 'bad key' => 'ignored', "bad\nkey" => 'ignored',
) ), 'Recursive query filtering' );
$choices = array( 'attribute_pa_%d9%88%d8%b2%d9%86' => '%db%b5%db%b0%db%b0-%da%af%d8%b1%d9%85', 'filter_رنگ' => 'آبی' );
$check( array( 'utm_term' => '50% off X-Test: 1' ) + $choices === $rule( 'sanitize_query_args', array( 'utm_term' => "50% off\r\nX-Test: 1" ) + $choices ), 'Keep the choices of a variation link' );

// A site in a folder with a Persian name, typed in any spelling. The folder's name may also start an address.
$home = home_url();
foreach ( array( '/%d9%88%d8%a8', '/وب', '/shop' ) as $folder ) {
	$in_folder = static function () use ( $home, $folder ) { return $home . $folder; };
	add_filter( 'pre_option_home', $in_folder );
	foreach ( '/shop' === $folder ? array( '/shop' ) : array( '/%d9%88%d8%a8', '/%D9%88%D8%A8', '/وب' ) as $form ) {
		$check( '^/قد(.+)$' === $rule( 'normalize_regex', '^' . $form . '/قد(.+)$' ), 'Remove the folder ' . $form . ' from a regex' );
		$check( '/x' === $rule( 'normalize_path', $form . '/x' ), 'Remove the folder ' . $form . ' from an address' );
	}
	$check( '/shop/x' === $rule( 'normalize_path', $rule( 'form_address', '/shop/x' ) ), 'Forms keep an address that repeats the folder' );
	$with_language = static function ( $url ) { return add_query_arg( 'lang', 'en', $url ); };
	add_filter( 'home_url', $with_language );
	$check( '/shop/x' === $rule( 'normalize_path', $rule( 'form_address', '/shop/x' ) ), 'Forms work when a plugin adds a parameter to addresses' );
	remove_filter( 'home_url', $with_language );
	remove_filter( 'pre_option_home', $in_folder );
}
$check( '/a&amp;b' === $rule( 'normalize_path', html_entity_decode( esc_attr( $rule( 'form_address', '/a&amp;b' ) ) ) ) && '/a&b' === $rule( 'normalize_path', html_entity_decode( esc_attr( $rule( 'form_address', '/a&b' ) ) ) ), 'Forms keep an entity in a logged address' );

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
	$errors = $wpdb->suppress_errors();
	$check( 'duplicate' === $rule( 'store_redirect', $prefix . '/gone/', '/other', 301, false ), 'Same address with a final slash' );
	$wpdb->suppress_errors( $errors );
	foreach ( array( 'چای', rawurlencode( 'چای' ), strtolower( rawurlencode( 'چای' ) ) ) as $index => $form ) {
		$check( 'added' === $rule( 'store_redirect', '^' . $prefix . '/r' . $index . '/' . $form . '/([^/]+)$', $prefix . '/new/$1/', 301, false, true, false, true ), 'Save regex with ' . $form );
		$match = $rule( 'find_redirect_for_path', $rule( 'normalize_path', $prefix . '/r' . $index . '/%DA%86%D8%A7%DB%8C/سبز' ) );
		$check( $prefix . '/new/' . strtolower( rawurlencode( 'سبز' ) ) === $match['resolved_target'] && $match['final_slash'], 'Match regex with ' . $form );
		foreach ( array( '50%25', 'a%2fb', 'a%20b' ) as $part ) {
			$match = $rule( 'find_redirect_for_path', $rule( 'normalize_path', $prefix . '/r' . $index . '/چای/' . $part ) );
			$check( $prefix . '/new/' . $part === ( $match['resolved_target'] ?? '' ), 'Keep ' . $part . ' in a target of ' . $form );
		}
	}
	// "Everything except" must hold however the visitor's address and the rule are spelled.
	foreach ( array( '(?!مربا)(.+)', '(?!%d9%85%d8%b1%d8%a8%d8%a7)(.+)', '(?!%D9%85%D8%B1%D8%A8%D8%A7)(.+)', '[^%]+' ) as $index => $except ) {
		$check( 'added' === $rule( 'store_redirect', '^' . $prefix . '/e' . $index . '/' . $except . '$', '/shop/', 301, false, true, false, true ), 'Save ' . $except );
		foreach ( array( 'مربا', '%D9%85%D8%B1%D8%A8%D8%A7', '%d9%85%d8%b1%d8%a8%d8%a7' ) as $form ) {
			$check( ! $rule( 'find_redirect_for_path', $rule( 'normalize_path', $prefix . '/e' . $index . '/' . $form ) ), $except . ' leaves ' . $form . ' alone' );
		}
		$check( (bool) $rule( 'find_redirect_for_path', $prefix . '/e' . $index . '/other' ), $except . ' catches the rest' );
	}

	// A negative lookahead must never fall through to a 410 on a different spelling.
	foreach ( array( '[0123456789ABCDEF]', '[0123456789abcdef]', '[0-9A-F]', '[0-9a-f]', '[\da-f]' ) as $index => $class ) {
		$base = $prefix . '/except' . $index . '/';
		$check( 'added' === $rule( 'store_redirect', '^' . $base . '(?!%' . $class . '{2})(.+)$', '', 410, false, true, false, true ), 'Save exclusion ' . $class );
		foreach ( array( 'چای', rawurlencode( 'چای' ), strtolower( rawurlencode( 'چای' ) ) ) as $form ) {
			$check( ! $rule( 'find_redirect_for_path', $rule( 'normalize_path', $base . $form ) ), 'Exclude ' . $form . ' using ' . $class );
		}
		$check( 410 === (int) $rule( 'find_redirect_for_path', $base . 'plain' )['status_code'], 'Keep the 410 for ordinary slugs' );
	}
	$check( ! $rule( 'match_regex', '^/[a-z]+/%[0-9a-f]{2}%[0-9A-F]{2}$', '/TEA/%d9%85' ), 'Ordinary letters remain case-sensitive' );
	$check( $rule( 'match_regex', '^/[a-z]+/%[0-9a-f]{2}%[0-9A-F]{2}$', '/tea/%d9%85' ), 'Mixed hex classes in one rule' );

	// Both spellings match, whatever classes the expression uses.
	foreach ( array(
		array( '%d9%85/([A-Fa-f0-9]{8})', '%D9%85/ab12CD34' ), array( '%d9%85%2B(.+)', '%D9%85%2Bab' ), array( '([A-Z0-9%-]+)', '%D9%85-A1' ),
		array( '[a-z]+/(?:%[0-9A-F]{2})+', 'tea/%D9%85' ), array( '([%A-Fa-f0-9]+)/x', '%D9%85/x' ), array( 'م%E2%80%8Cم/(.+)', '%D9%85%E2%80%8C%D9%85/x' ), array( '%D9%8[0-9A-F]', '%D9%8A' ), array( '%D[89]%85', '%D9%85' ), array( '[A-Z]+/(?:%[0-9a-f]{2})+', 'TEA/%D9%85' ), array( '%[A-Fa-f0-9]{2}%85', '%D9%85' ),
	) as list( $expression, $address ) ) {
		foreach ( array( $address, preg_replace_callback( '/%../', static function ( $code ) { return strtolower( $code[0] ); }, $address ) ) as $form ) {
			$check( (bool) $rule( 'match_regex', '^/' . $expression . '$', $rule( 'normalize_path', '/' . $form ) ), $expression . ' matches ' . $form );
		}
	}

	// Rules from older versions: one address saved in two spellings, one typed address, one that is already right.
	$persian = strtolower( rawurlencode( 'مربا' ) );
	$old_rules = array(
		array( $prefix . '/' . $persian, '/less-used', 1, 2 ), array( $prefix . '/' . strtoupper( $persian ), '/in-use', 1, 6 ),
		array( $prefix . '/typed-مربا', '/typed', 1, 0 ), array( $prefix . '/off-مربا', '/off', 0, 9 ), array( $prefix . '/off-' . $persian, '/on', 1, 0 ),
		array( $prefix . '/same-' . strtoupper( $persian ), $prefix . '/same-' . $persian, 1, 3 ), array( $prefix . '/also-' . $persian, $prefix . '/also-' . strtoupper( $persian ), 1, 3 ),
	);
	// The second spelling was sent to the first one, and has more visitors.
	$old_rules[] = array( $prefix . '/two-' . strtoupper( $persian ), '/two', 1, 5 );
	$old_rules[] = array( $prefix . '/two-' . $persian, $prefix . '/two-' . strtoupper( $persian ), 1, 9 );
	foreach ( $old_rules as list( $from, $to, $enabled, $hits ) ) {
		$wpdb->insert( $table, array( 'source_hash' => hash( 'sha256', $from ), 'source_path' => $from, 'target_path' => $to, 'status_code' => 301, 'enabled' => $enabled, 'hits' => $hits, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00' ) );
	}
	// A second visitor starts the same upgrade while the first one is reading.
	$busy = false;
	$second_visitor = static function ( $sql ) use ( &$busy, $rule ) {
		if ( ! $busy && false !== strpos( $sql, 'SELECT id, target_path, enabled, hits' ) ) { $busy = true; $rule( 'normalize_saved_rules' ); }
		return $sql;
	};
	add_filter( 'query', $second_visitor );
	foreach ( array( 'first', 'second' ) as $run ) {
		$manager::activate();
		$check( $busy, 'Two upgrades at the same time' );
		$left = $wpdb->get_results( $wpdb->prepare( 'SELECT source_path, source_hash, target_path FROM %i WHERE source_path LIKE %s ORDER BY target_path', $table, $wpdb->esc_like( $prefix ) . '%' . $wpdb->esc_like( $persian ) ), ARRAY_A );
		$check( array( '/in-use', '/on', '/two', '/typed' ) === wp_list_pluck( $left, 'target_path' ), 'Upgrade saved rules, ' . $run . ' run' );
		foreach ( $left as $row ) { $check( hash( 'sha256', $row['source_path'] ) === $row['source_hash'] && strtolower( $row['source_path'] ) === strtolower( $prefix ) . substr( $row['source_path'], strlen( $prefix ) ), 'Address and hash agree' ); }
		$check( '/in-use' === $rule( 'find_redirect_for_path', $rule( 'normalize_path', $prefix . '/مربا' ) )['resolved_target'], 'Find an upgraded rule' );
	}
	remove_filter( 'query', $second_visitor );
	$folder_rule = array( 'source_path' => '/%D9%88%D8%A8' . $prefix . '/old', 'target_path' => '/new', 'status_code' => 301, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00' );
	$wpdb->insert( $table, array( 'source_hash' => hash( 'sha256', $folder_rule['source_path'] ) ) + $folder_rule );
	$folder_id = $wpdb->insert_id;
	$in_folder = static function () use ( $home ) { return $home . '/%d9%88%d8%a8'; };
	add_filter( 'pre_option_home', $in_folder );
	$rule( 'normalize_saved_rules' );
	remove_filter( 'pre_option_home', $in_folder );
	$check( $prefix . '/old' === $wpdb->get_var( $wpdb->prepare( 'SELECT source_path FROM %i WHERE id = %d', $table, $folder_id ) ), 'Remove the folder from an old rule' );
	// A site-relative path can start with the site's own folder, even after reactivation.
	$typed_home = static function () use ( $home ) { return $home . '/وب'; };
	add_filter( 'pre_option_home', $typed_home );
	$repeat = '/%d9%88%d8%a8' . $prefix . '/repeat';
	$short = $prefix . '/repeat';
	$check( 'added' === $rule( 'store_redirect', home_url( '/وب' . $short ), '/repeated', 301, false ), 'Save the repeated folder' );
	$check( 'added' === $rule( 'store_redirect', home_url( $short ), '/ordinary', 301, false ), 'Save the shorter address' );
	$manager::activate();
	$manager::activate();
	remove_filter( 'pre_option_home', $typed_home );
	$check( '/repeated' === ( $rule( 'exact_rule', $repeat )['target_path'] ?? '' ) && '/ordinary' === ( $rule( 'exact_rule', $short )['target_path'] ?? '' ), 'Reactivation keeps both rules distinct' );
	$rule( 'delete_rule', $rule( 'exact_rule', $repeat )['id'] );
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

	// Search accepts typed letters and both encoded forms, also for targets that older versions saved as letters.
	require_once ABSPATH . 'wp-admin/includes/template.php';
	$wpdb->insert( $table, array( 'source_hash' => hash( 'sha256', $prefix . '/old-tea' ), 'source_path' => $prefix . '/old-tea', 'target_path' => '/دسته/چای-آزمایشی', 'status_code' => 301, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00' ) );
	foreach ( array( '/old%20page', '/list%28final%29' ) as $path ) { $check( 'added' === $rule( 'store_redirect', $prefix . $path, '/shop/', 301, false ), 'Save ' . $path ); }
	$found = static function ( $text ) use ( $manager ) {
		$_GET = array( 'redirect_search' => $text );
		ob_start();
		$manager::render_page();
		return ob_get_clean();
	};
	foreach ( array( 'چای-آزمایشی', rawurlencode( 'چای-آزمایشی' ), home_url( '/' . rawurlencode( 'دسته' ) . '/' ) ) as $text ) {
		$check( false !== strpos( $found( $text ), $prefix . '/old-tea</code>' ), 'Find an old target by ' . $text );
	}
	foreach ( array( $prefix . '/old%20page', home_url( $prefix . '/old%20page/' ), $prefix . '/old page' ) as $text ) {
		$check( false !== strpos( $found( $text ), $prefix . '/old%20page</code>' ), 'Find ' . $text );
	}
	foreach ( array( home_url( $prefix . '/old%20page/?utm_source=x' ), home_url( $prefix . '/old%20page#top' ), set_url_scheme( home_url( $prefix . '/old%20page' ), 'http' ) ) as $text ) {
		$check( false !== strpos( $found( $text ), $prefix . '/old%20page</code>' ) && false === strpos( $found( $text ), $prefix . '/old-tea</code>' ), 'Find ' . $text );
	}
	$check( false === strpos( $found( 'https://other.invalid' . $prefix . '/old-tea' ), $prefix . '/old-tea</code>' ), 'Another site has no rules here' );
	$check( false !== strpos( $found( $prefix . '/list%28final%29' ), $prefix . '/list%28final%29</code>' ), 'Find encoded brackets' );
	$check( false === strpos( $found( $prefix . '/missing' ), $prefix . '/old-tea</code>' ), 'Hide the other rules' );

	// Rules copied from Yoast carry the query too, as the screen says.
	$yoast = static function () use ( $prefix ) { return array( array( 'origin' => $prefix . '/yoast', 'url' => '/shop/', 'type' => 301 ) ); };
	add_filter( 'pre_option_wpseo-premium-redirects-export-plain', $yoast );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_REQUEST['_wpnonce'] = wp_create_nonce( $manager::YOAST_IMPORT_ACTION );
	try { $manager::import_yoast_redirects(); } catch ( UnexpectedValueException $result ) { $check( false !== strpos( $result->getMessage(), 'yoast_imported' ), 'Yoast import' ); }
	unset( $_REQUEST['_wpnonce'] );
	remove_filter( 'pre_option_wpseo-premium-redirects-export-plain', $yoast );
	$copied = $rule( 'exact_rule', $prefix . '/yoast' );
	$check( $copied && ! (int) $copied['enabled'] && (int) $copied['preserve_query'], 'Copied rule keeps the query and waits for review' );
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
	delete_transient( 'rejima_seo_redirect_yoast_import_' . get_current_user_id() );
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
