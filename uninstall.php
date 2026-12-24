<?php
/**
 * Remove request-path logging, derived indexes, and Search Console credentials on uninstall.
 * Redirect rules and SEO metadata remain available for data portability.
 *
 * @package Rejima_SEO
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall must remove the private request log, including its schema and cached rows.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'rejima_seo_404_log' ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Remove only the derived link index on uninstall. User-authored rules remain intact.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'rejima_seo_internal_links' ) );
wp_cache_delete( 'recent', 'rejima_seo_404' );
wp_cache_delete( 'last_changed', 'rejima_seo_links' );
wp_cache_delete( 'last_changed', 'rejima_seo_rules' );
delete_option( 'rejima_seo_404_logging_enabled' );
delete_transient( 'rejima_seo_404_log_cleanup' );
delete_transient( 'rejima_seo_pending_slug_redirects' );
delete_option( 'rejima_seo_pending_redirects' );
delete_post_meta_by_key( '_rejima_seo_redirect_handled' );
delete_post_meta_by_key( '_rejima_seo_redirect_released' );
wp_clear_scheduled_hook( 'rejima_seo_cleanup_404_log' );
delete_option( 'rejima_seo_internal_link_db_version' );
delete_option( 'rejima_seo_internal_link_scan_cursor' );
delete_option( 'rejima_seo_internal_link_scan_status' );
wp_clear_scheduled_hook( 'rejima_seo_internal_links_scan_batch' );
wp_unschedule_hook( 'rejima_seo_internal_links_index_post' );
delete_option( 'rejima_seo_ai_api_key' );
delete_option( 'rejima_seo_indexnow_key' );
delete_option( 'rejima_seo_indexnow_history' );
delete_option( 'rejima_seo_redirect_db_version' );
delete_option( 'rejima_seo_route_version' );
$rejima_seo_gsc_refresh_token = get_option( 'rejima_seo_gsc_refresh_token', '' );
if ( is_string( $rejima_seo_gsc_refresh_token ) && '' !== $rejima_seo_gsc_refresh_token ) {
	delete_transient( 'rejima_seo_gsc_access_' . substr( hash( 'sha256', $rejima_seo_gsc_refresh_token ), 0, 40 ) );
}
$rejima_seo_gsc_report_cache_keys = get_option( 'rejima_seo_gsc_report_cache_keys', array() );
foreach ( (array) $rejima_seo_gsc_report_cache_keys as $rejima_seo_gsc_report_cache_key ) {
	if ( is_string( $rejima_seo_gsc_report_cache_key ) && 0 === strpos( $rejima_seo_gsc_report_cache_key, 'rejima_seo_gsc_report_' ) ) { delete_transient( $rejima_seo_gsc_report_cache_key ); }
}
foreach ( array( 'rejima_seo_gsc_client_id', 'rejima_seo_gsc_client_secret', 'rejima_seo_gsc_refresh_token', 'rejima_seo_gsc_connected_at', 'rejima_seo_gsc_site_url', 'rejima_seo_gsc_report_cache_keys' ) as $rejima_seo_gsc_option ) {
	delete_option( $rejima_seo_gsc_option );
}
