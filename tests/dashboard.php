<?php
/** Run with wp eval-file tests/dashboard.php on a disposable WordPress site. */
if ( ! defined( 'ABSPATH' ) || 'cli' !== PHP_SAPI ) { exit; }
require_once ABSPATH . 'wp-admin/includes/admin.php';

$check = static function ( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
};
$before = get_current_user_id();
$public = get_option( 'blog_public' );
$news_enabled = static function () {
	return array( 'news' => array( 'enabled' => '1', 'post_types' => array( 'post' ) ) );
};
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
	// Privacy plugins store non-zero private values; they must not read as public.
	update_option( 'blog_public', '-1' );
	ob_start();
	Rejima_SEO::render_dashboard();
	$private = ob_get_clean();
	$check( false !== strpos( $private, 'rj-alert"><a href="' . esc_url( admin_url( 'options-reading.php' ) ) ), 'Private site reported as indexable' );
	// WordPress passes (bool) blog_public to robots_txt, so -1 arrives as true.
	add_filter( 'pre_option_rejima_seo_settings', $news_enabled );
	foreach ( array( '-1', '0', '2', '1' ) as $value ) {
		update_option( 'blog_public', $value );
		$flag = (bool) get_option( 'blog_public' );
		$expected = '1' === $value;
		$check( $expected === Rejima_SEO::site_is_public(), 'Visibility mismatch for ' . $value );
		$check( $expected === ( '' !== Rejima_SEO::advertise_sitemap( '', $flag ) ), 'Sitemap advertisement mismatch for ' . $value );
		$check( $expected === ( '' !== Rejima_SEO_News::add_sitemap_to_robots( '', $flag ) ), 'News advertisement mismatch for ' . $value );
	}
	echo "Dashboard form and navigation checks passed.\n";
} finally {
	remove_filter( 'pre_option_rejima_seo_settings', $news_enabled );
	update_option( 'blog_public', $public );
	wp_set_current_user( $before );
}
