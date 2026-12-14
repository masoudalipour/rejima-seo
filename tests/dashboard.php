<?php
/** Run with wp eval-file tests/dashboard.php on a disposable WordPress site. */
if ( ! defined( 'ABSPATH' ) || 'cli' !== PHP_SAPI ) { exit; }
require_once ABSPATH . 'wp-admin/includes/admin.php';

$check = static function ( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
};
$before = get_current_user_id();
try {
	wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
	ob_start();
	Rejima_SEO::render_dashboard();
	$html = ob_get_clean();
	$check( 1 === substr_count( $html, 'action="options.php"' ), 'Settings must share one form' );
	$check( false !== strpos( $html, 'form="rj-settings"' ), 'Save button must submit the settings form' );
	$check( function_exists( 'get_woocommerce_currency' ) === ( false !== strpos( $html, 'id="rj-store"' ) ), 'Conditional store panel' );
	preg_match_all( '/\sid="([^"]+)"/', $html, $ids );
	$check( count( array_unique( $ids[1] ) ) === count( $ids[1] ), 'Duplicate IDs' );
	preg_match_all( '/href="#(rj-[^"]+)"/', $html, $targets );
	$check( count( $targets[1] ) >= 10 && ! array_diff( $targets[1], $ids[1] ), 'Navigation targets exist' );
	preg_match( '~<form[^>]+id="rj-settings"[^>]*>(.*?)</form>~s', $html, $form );
	$check( ! empty( $form[1] ) && false === strpos( $form[1], '<form' ), 'Independent actions must remain outside settings' );
	foreach ( array( 'site_title', 'description', 'schema_type', 'local_business_enabled', 'sitemap_types_submitted', 'redirect_attachments', 'ai_enabled', 'llms_enabled', 'indexnow_enabled' ) as $key ) {
		$check( false !== strpos( $form[1], 'name="rejima_seo_settings[' . $key . ']"' ), 'Missing ' . $key );
	}
	foreach ( array( 'title', 'description' ) as $group ) {
		preg_match_all( '/name="rejima_seo_settings\[templates\]\[' . $group . '\]\[([^\]]+)\]"/', $form[1], $matches );
		$keys[ $group ] = $matches[1];
	}
	$check( ! empty( $keys['title'] ) && $keys['title'] === $keys['description'], 'Every title has a matching description' );
	echo "Dashboard form and navigation checks passed.\n";
} finally {
	wp_set_current_user( $before );
}
