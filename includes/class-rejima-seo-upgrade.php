<?php
/** One-time upgrade from the original Open SEO Toolkit storage names. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Rejima_SEO_Upgrade {
	public static function run() {
		if ( get_option( 'rejima_seo_prefix_migrated' ) ) { return; }
		global $wpdb;

		// A fresh site has no legacy tables or settings. Leave unrelated keys alone.
		if ( ! get_option( 'ost_redirect_db_version' ) && ! get_option( 'ost_internal_link_db_version' )
			&& ! get_option( 'ost_route_version' ) && null === get_option( 'ost_settings', null )
		) {
			update_option( 'rejima_seo_prefix_migrated', 1 );
			return;
		}

		// Run before dbDelta so existing rules and hit counts move with the table.
		foreach ( array( 'redirects', '404_log', 'internal_links' ) as $suffix ) {
			$old = $wpdb->prefix . 'ost_' . $suffix;
			$new = $wpdb->prefix . 'rejima_seo_' . $suffix;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) !== $old ) { continue; }
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $new ) ) ) === $new ) { continue; }
			if ( false === $wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $old, $new ) ) ) {
				return;
			}
		}

		// Never adopt arbitrary keys from another plugin sharing the old prefix.
		$keys = array(
			'seo_title', 'meta_description', 'canonical_url', 'focus_keyphrase', 'related_keyphrases',
			'keyphrase_forms', 'keyphrase_synonyms', 'cornerstone', 'noindex', 'nofollow', 'news_excluded',
			'og_title', 'og_description', 'og_image', 'twitter_title', 'twitter_description', 'twitter_image',
			'schema_mode', 'schema_template_ids', 'brand', 'gtin', 'mpn', 'manufacturer', 'size', 'color',
			'material', 'pattern',
		);
		foreach ( array( 'post', 'term' ) as $type ) {
			foreach ( $keys as $suffix ) {
				if ( ! self::move_meta( $type, $suffix ) ) { return; }
			}
		}

		foreach ( array(
			'settings', 'archive_robots', 'schema_templates', 'slug_redirect_prompt', '404_logging_enabled',
			'indexnow_key', 'indexnow_history', 'ai_api_key', 'internal_link_scan_cursor', 'internal_link_scan_status',
			'gsc_client_id', 'gsc_client_secret', 'gsc_refresh_token', 'gsc_connected_at', 'gsc_site_url',
		) as $suffix ) {
			$old = 'ost_' . $suffix;
			$new = 'rejima_seo_' . $suffix;
			$value = get_option( $old, null );
			if ( null === $value ) { continue; }
			if ( 'settings' === $suffix && is_array( $value ) && ! empty( $value['ai_enabled'] ) ) {
				// Upgrading must not send an existing user's content to a different provider.
				$value['ai_provider'] = 'openai';
			}
			if ( 'gsc_refresh_token' === $suffix && is_string( $value ) ) {
				delete_transient( 'ost_gsc_access_' . substr( hash( 'sha256', $value ), 0, 40 ) );
			}
			if ( null === get_option( $new, null ) && ! add_option( $new, $value, '', false ) ) { return; }
			delete_option( $old );
		}

		foreach ( (array) get_option( 'ost_gsc_report_cache_keys', array() ) as $key ) {
			if ( is_string( $key ) && 0 === strpos( $key, 'ost_gsc_report_' ) ) { delete_transient( $key ); }
		}
		// Cleanup and running scans are re-scheduled by their respective modules.
		foreach ( (array) _get_cron_array() as $timestamp => $hooks ) {
			foreach ( $hooks['ost_internal_links_index_post'] ?? array() as $event ) {
				wp_schedule_single_event( $timestamp, 'rejima_seo_internal_links_index_post', $event['args'] );
			}
		}
		foreach ( array( 'ost_cleanup_404_log', 'ost_internal_links_scan_batch', 'ost_internal_links_index_post' ) as $hook ) {
			wp_unschedule_hook( $hook );
		}
		foreach ( array( 'ost_gsc_report_cache_keys', 'ost_route_version', 'ost_redirect_db_version', 'ost_internal_link_db_version' ) as $key ) {
			delete_option( $key );
		}
		update_option( 'rejima_seo_prefix_migrated', 1 );
	}

	/** Rename in batches, preserving serialized values and invalidating object caches. */
	private static function move_meta( $type, $suffix ) {
		global $wpdb;
		$table = 'post' === $type ? $wpdb->postmeta : $wpdb->termmeta;
		$id    = $type . '_id';
		$old   = '_ost_' . $suffix;
		$new   = '_rejima_seo_' . $suffix;
		$cursor = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare(
				'SELECT a.meta_id, a.%i AS object_id FROM %i a LEFT JOIN %i b ON b.%i = a.%i AND b.meta_key = %s
				WHERE a.meta_key = %s AND a.meta_id > %d AND b.meta_id IS NULL ORDER BY a.meta_id LIMIT 500',
				$id, $table, $table, $id, $id, $new, $old, $cursor
			) );
			if ( $wpdb->last_error ) { return false; }
			if ( ! $rows ) { break; }
			$ids = array_map( 'absint', wp_list_pluck( $rows, 'meta_id' ) );
			$cursor = end( $ids );
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$result = $wpdb->query( $wpdb->prepare(
				"UPDATE %i SET meta_key = %s WHERE meta_key = %s AND meta_id IN ($placeholders)",
				array_merge( array( $table, $new, $old ), $ids )
			) );
			if ( false === $result ) { return false; }
			wp_cache_delete_multiple( wp_list_pluck( $rows, 'object_id' ), $type . '_meta' );
		} while ( 500 === count( $rows ) );
		return true;
	}
}
