<?php
/**
 * Remove request-path logging, derived indexes, and Search Console credentials on uninstall.
 * Redirect rules and SEO metadata remain available for data portability.
 *
 * @package Open_SEO_Toolkit
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'ost_404_log' );
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'ost_internal_links' );
delete_option( 'ost_404_logging_enabled' );
delete_transient( 'ost_404_log_cleanup' );
delete_transient( 'ost_pending_slug_redirects' );
wp_clear_scheduled_hook( 'ost_cleanup_404_log' );
delete_option( 'ost_internal_link_db_version' );
delete_option( 'ost_internal_link_scan_cursor' );
delete_option( 'ost_internal_link_scan_status' );
wp_clear_scheduled_hook( 'ost_internal_links_scan_batch' );
if ( function_exists( '_get_cron_array' ) ) {
	$cron = _get_cron_array();
	foreach ( (array) $cron as $timestamp => $hooks ) {
		if ( empty( $hooks['ost_internal_links_index_post'] ) ) { continue; }
		foreach ( $hooks['ost_internal_links_index_post'] as $event ) {
			wp_unschedule_event( $timestamp, 'ost_internal_links_index_post', isset( $event['args'] ) ? $event['args'] : array() );
		}
	}
}
$gsc_refresh_token = get_option( 'ost_gsc_refresh_token', '' );
if ( is_string( $gsc_refresh_token ) && '' !== $gsc_refresh_token ) {
	delete_transient( 'ost_gsc_access_' . substr( hash( 'sha256', $gsc_refresh_token ), 0, 40 ) );
}
$gsc_report_cache_keys = get_option( 'ost_gsc_report_cache_keys', array() );
foreach ( (array) $gsc_report_cache_keys as $gsc_report_cache_key ) {
	if ( is_string( $gsc_report_cache_key ) && 0 === strpos( $gsc_report_cache_key, 'ost_gsc_report_' ) ) { delete_transient( $gsc_report_cache_key ); }
}
foreach ( array( 'ost_gsc_client_id', 'ost_gsc_client_secret', 'ost_gsc_refresh_token', 'ost_gsc_connected_at', 'ost_gsc_site_url', 'ost_gsc_report_cache_keys' ) as $gsc_option ) {
	delete_option( $gsc_option );
}
