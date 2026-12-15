<?php
/**
 * Read-only Google Search Console reports for Rejima SEO.
 *
 * @package Rejima_SEO
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Rejima_SEO_Search_Console {
	const SAVE_ACTION = 'rejima_seo_gsc_save_credentials';
	const CONNECT_ACTION = 'rejima_seo_gsc_connect';
	const DISCONNECT_ACTION = 'rejima_seo_gsc_disconnect';
	const SITE_ACTION = 'rejima_seo_gsc_save_site';
	const EXPORT_ACTION = 'rejima_seo_gsc_export_report';
	const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';
	const OAUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
	const TOKEN_URL = 'https://oauth2.googleapis.com/token';
	const API_URL = 'https://www.googleapis.com/webmasters/v3';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 100 );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( __CLASS__, 'save_credentials' ) );
		add_action( 'admin_post_' . self::CONNECT_ACTION, array( __CLASS__, 'start_oauth' ) );
		add_action( 'admin_post_' . self::DISCONNECT_ACTION, array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_post_' . self::SITE_ACTION, array( __CLASS__, 'save_site' ) );
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( __CLASS__, 'export_report' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_callback_route' ) );
	}

	private static function callback_url() {
		return rest_url( 'rejima-seo/v1/google-search-console/callback' );
	}

	private static function page_url( $notice = '' ) {
		$url = admin_url( 'admin.php?page=rejima-seo-google-search-console' );
		return $notice ? add_query_arg( 'rejima_seo_gsc_notice', sanitize_key( $notice ), $url ) : $url;
	}

	private static function client_id() {
		$value = get_option( 'rejima_seo_gsc_client_id', '' );
		return is_string( $value ) ? trim( $value ) : '';
	}

	private static function client_secret() {
		$value = get_option( 'rejima_seo_gsc_client_secret', '' );
		return is_string( $value ) ? trim( $value ) : '';
	}

	private static function refresh_token() {
		$value = get_option( 'rejima_seo_gsc_refresh_token', '' );
		return is_string( $value ) ? trim( $value ) : '';
	}

	private static function access_cache_key() {
		return 'rejima_seo_gsc_access_' . substr( hash( 'sha256', self::refresh_token() ), 0, 40 );
	}

	public static function register_callback_route() {
		register_rest_route( 'rejima-seo/v1', '/google-search-console/callback', array(
			'methods' => 'GET',
			'callback' => array( __CLASS__, 'oauth_callback' ),
			'permission_callback' => '__return_true',
		) );
	}

	public static function add_menu() {
		add_submenu_page( 'rejima-seo', __( 'Google Search Console', 'rejima-seo' ), __( 'Search Console', 'rejima-seo' ), 'manage_options', 'rejima-seo-google-search-console', array( __CLASS__, 'render_page' ) );
	}

	public static function save_credentials() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to change these credentials.', 'rejima-seo' ) ); }
		check_admin_referer( self::SAVE_ACTION );
		$client_id = isset( $_POST['client_id'] ) && is_scalar( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
		$secret = isset( $_POST['client_secret'] ) && is_scalar( $_POST['client_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['client_secret'] ) ) : '';
		$client_id = substr( trim( $client_id ), 0, 255 );
		$secret = substr( trim( $secret ), 0, 512 );
		$old_client_id = self::client_id();
		if ( '' === $client_id || ( '' === $secret && ( '' === self::client_secret() || $client_id !== $old_client_id ) ) ) {
			wp_safe_redirect( self::page_url( 'credentials_required' ) );
			exit;
		}
		if ( $client_id !== $old_client_id ) { self::clear_tokens(); delete_option( 'rejima_seo_gsc_site_url' ); }
		update_option( 'rejima_seo_gsc_client_id', $client_id, false );
		if ( '' !== $secret ) { update_option( 'rejima_seo_gsc_client_secret', $secret, false ); }
		wp_safe_redirect( self::page_url( 'credentials_saved' ) );
		exit;
	}

	public static function start_oauth() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to connect Google Search Console.', 'rejima-seo' ) ); }
		check_admin_referer( self::CONNECT_ACTION );
		if ( '' === self::client_id() || '' === self::client_secret() ) { wp_safe_redirect( self::page_url( 'credentials_required' ) ); exit; }
		$state = wp_generate_password( 48, false, false );
		$transient_key = 'rejima_seo_gsc_state_' . hash( 'sha256', $state );
		set_transient( $transient_key, array( 'user_id' => get_current_user_id(), 'client_id_hash' => hash( 'sha256', self::client_id() ) ), 10 * MINUTE_IN_SECONDS );
		$authorization_url = add_query_arg( array(
			'client_id' => self::client_id(),
			'redirect_uri' => self::callback_url(),
			'response_type' => 'code',
			'scope' => self::SCOPE,
			'access_type' => 'offline',
			'include_granted_scopes' => 'true',
			'prompt' => 'consent',
			'state' => $state,
		), self::OAUTH_URL );
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_google_oauth_host' ) );
		wp_safe_redirect( $authorization_url, 302, 'Rejima SEO' );
		remove_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_google_oauth_host' ) );
		exit;
	}

	public static function allow_google_oauth_host( $hosts ) {
		$hosts[] = 'accounts.google.com';
		return array_values( array_unique( $hosts ) );
	}

	private static function callback_response( $notice ) {
		return new WP_REST_Response( null, 302, array( 'Location' => self::page_url( $notice ) ) );
	}

	public static function oauth_callback( $request ) {
		$state = $request->get_param( 'state' );
		if ( ! is_string( $state ) || ! preg_match( '/^[a-zA-Z0-9]{48}$/D', $state ) ) { return self::callback_response( 'invalid_state' ); }
		$transient_key = 'rejima_seo_gsc_state_' . hash( 'sha256', $state );
		$state_data = get_transient( $transient_key );
		delete_transient( $transient_key );
		if ( ! is_array( $state_data ) || empty( $state_data['user_id'] ) || ! user_can( (int) $state_data['user_id'], 'manage_options' ) || empty( $state_data['client_id_hash'] ) || ! hash_equals( (string) $state_data['client_id_hash'], hash( 'sha256', self::client_id() ) ) ) {
			return self::callback_response( 'invalid_state' );
		}
		if ( $request->get_param( 'error' ) ) { return self::callback_response( 'authorization_denied' ); }
		$code = $request->get_param( 'code' );
		if ( ! is_string( $code ) || '' === $code || strlen( $code ) > 2048 || sanitize_text_field( $code ) !== $code ) { return self::callback_response( 'authorization_error' ); }
		$response = wp_remote_post( self::TOKEN_URL, array(
			'timeout' => 15, 'redirection' => 0,
			'body' => array(
				'code' => sanitize_text_field( $code ),
				'client_id' => self::client_id(),
				'client_secret' => self::client_secret(),
				'redirect_uri' => self::callback_url(),
				'grant_type' => 'authorization_code',
			),
		) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) { return self::callback_response( 'authorization_error' ); }
		$tokens = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $tokens ) || empty( $tokens['access_token'] ) ) { return self::callback_response( 'authorization_error' ); }
		$refresh_token = isset( $tokens['refresh_token'] ) && is_string( $tokens['refresh_token'] ) ? $tokens['refresh_token'] : self::refresh_token();
		if ( '' === $refresh_token ) { return self::callback_response( 'authorization_error' ); }
		if ( self::refresh_token() && self::refresh_token() !== $refresh_token ) {
			self::clear_tokens();
			delete_option( 'rejima_seo_gsc_site_url' );
		}
		update_option( 'rejima_seo_gsc_refresh_token', $refresh_token, false );
		set_transient( self::access_cache_key(), sanitize_text_field( $tokens['access_token'] ), max( 60, absint( $tokens['expires_in'] ?? 3600 ) - 60 ) );
		update_option( 'rejima_seo_gsc_connected_at', current_time( 'mysql', true ), false );
		return self::callback_response( 'connected' );
	}

	private static function clear_tokens() {
		$cache_key = self::access_cache_key();
		delete_transient( $cache_key );
		delete_option( 'rejima_seo_gsc_refresh_token' );
		delete_option( 'rejima_seo_gsc_connected_at' );
		self::clear_report_cache();
	}

	private static function clear_report_cache() {
		$keys = get_option( 'rejima_seo_gsc_report_cache_keys', array() );
		foreach ( (array) $keys as $key ) {
			if ( is_string( $key ) && 0 === strpos( $key, 'rejima_seo_gsc_report_' ) ) { delete_transient( $key ); }
		}
		delete_option( 'rejima_seo_gsc_report_cache_keys' );
	}

	public static function disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to disconnect Google Search Console.', 'rejima-seo' ) ); }
		check_admin_referer( self::DISCONNECT_ACTION );
		self::clear_tokens();
		delete_option( 'rejima_seo_gsc_client_id' );
		delete_option( 'rejima_seo_gsc_client_secret' );
		delete_option( 'rejima_seo_gsc_site_url' );
		wp_safe_redirect( self::page_url( 'disconnected' ) );
		exit;
	}

	private static function access_token() {
		$refresh_token = self::refresh_token();
		if ( '' === $refresh_token || '' === self::client_id() || '' === self::client_secret() ) { return new WP_Error( 'rejima_seo_gsc_not_connected', __( 'Connect a Google account first.', 'rejima-seo' ) ); }
		$cache_key = self::access_cache_key();
		$cached = get_transient( $cache_key );
		if ( is_string( $cached ) && '' !== $cached ) { return $cached; }
		$response = wp_remote_post( self::TOKEN_URL, array(
			'timeout' => 15, 'redirection' => 0,
			'body' => array(
				'client_id' => self::client_id(),
				'client_secret' => self::client_secret(),
				'refresh_token' => $refresh_token,
				'grant_type' => 'refresh_token',
			),
		) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) { return new WP_Error( 'rejima_seo_gsc_token_refresh', __( 'Google could not refresh the Search Console connection. Reconnect the account and try again.', 'rejima-seo' ) ); }
		$tokens = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $tokens ) || empty( $tokens['access_token'] ) ) { return new WP_Error( 'rejima_seo_gsc_token_refresh', __( 'Google returned an invalid access token. Reconnect the account and try again.', 'rejima-seo' ) ); }
		$access_token = sanitize_text_field( $tokens['access_token'] );
		set_transient( $cache_key, $access_token, max( 60, absint( $tokens['expires_in'] ?? 3600 ) - 60 ) );
		return $access_token;
	}

	private static function api_request( $url, $method = 'GET', $body = null, $retry = false ) {
		$token = self::access_token();
		if ( is_wp_error( $token ) ) { return $token; }
		$args = array( 'method' => $method, 'timeout' => 15, 'redirection' => 0, 'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json' ) );
		if ( null !== $body ) { $args['headers']['Content-Type'] = 'application/json'; $args['body'] = wp_json_encode( $body ); }
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) { return new WP_Error( 'rejima_seo_gsc_api_request', __( 'Google Search Console could not be reached. Try again later.', 'rejima-seo' ) ); }
		if ( 401 === (int) wp_remote_retrieve_response_code( $response ) ) {
			delete_transient( self::access_cache_key() );
			if ( ! $retry ) { return self::api_request( $url, $method, $body, true ); }
			return new WP_Error( 'rejima_seo_gsc_reauthorize', __( 'Google no longer accepts this connection. Reconnect the account and try again.', 'rejima-seo' ) );
		}
		if ( (int) wp_remote_retrieve_response_code( $response ) < 200 || (int) wp_remote_retrieve_response_code( $response ) >= 300 ) {
			return new WP_Error( 'rejima_seo_gsc_api_response', __( 'Google Search Console could not return this report. Confirm the selected property and account permissions.', 'rejima-seo' ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $data ) ? $data : new WP_Error( 'rejima_seo_gsc_api_json', __( 'Google Search Console returned unreadable report data.', 'rejima-seo' ) );
	}

	private static function sites() {
		$data = self::api_request( self::API_URL . '/sites' );
		if ( is_wp_error( $data ) ) { return $data; }
		$sites = isset( $data['siteEntry'] ) && is_array( $data['siteEntry'] ) ? $data['siteEntry'] : array();
		$result = array();
		foreach ( $sites as $site ) {
			if ( ! is_array( $site ) || empty( $site['siteUrl'] ) || ! is_string( $site['siteUrl'] ) ) { continue; }
			$result[] = array( 'site_url' => $site['siteUrl'], 'permission' => isset( $site['permissionLevel'] ) ? sanitize_text_field( $site['permissionLevel'] ) : '' );
		}
		return $result;
	}

	public static function save_site() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to change this Search Console property.', 'rejima-seo' ) ); }
		check_admin_referer( self::SITE_ACTION );
		$site_url = isset( $_POST['site_url'] ) && is_scalar( $_POST['site_url'] ) ? sanitize_text_field( wp_unslash( $_POST['site_url'] ) ) : '';
		$sites = self::sites();
		if ( is_wp_error( $sites ) ) { wp_safe_redirect( self::page_url( 'property_error' ) ); exit; }
		$allowed = array();
		foreach ( $sites as $site ) { $allowed[] = $site['site_url']; }
		if ( ! in_array( $site_url, $allowed, true ) ) { wp_safe_redirect( self::page_url( 'property_error' ) ); exit; }
		update_option( 'rejima_seo_gsc_site_url', $site_url, false );
		wp_safe_redirect( self::page_url( 'property_saved' ) );
		exit;
	}

	private static function parse_report_date( $value, $timezone ) {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) { return false; }
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, $timezone );
		$errors = DateTimeImmutable::getLastErrors();
		if ( ! $date || ( is_array( $errors ) && ( $errors['warning_count'] || $errors['error_count'] ) ) || $date->format( 'Y-m-d' ) !== $value ) { return false; }
		return $date;
	}

	private static function report_input( $key, $default = '' ) {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['rejima_seo_report_nonce'] )
			|| ! is_string( $_GET['rejima_seo_report_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['rejima_seo_report_nonce'] ) ), 'rejima_seo_report_filters' )
		) { return $default; }
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $default;
	}

	private static function date_ranges( $start_date = null, $end_date = null ) {
		$timezone = new DateTimeZone( 'America/Los_Angeles' );
		$now = new DateTimeImmutable( 'now', $timezone );
		$latest_available = $now->modify( '-3 days' );
		$earliest_available = $now->modify( '-16 months' );
		if ( null === $start_date ) { $start_date = self::report_input( 'start_date', '' ); }
		if ( null === $end_date ) { $end_date = self::report_input( 'end_date', '' ); }
		$start_date = is_scalar( $start_date ) ? trim( (string) $start_date ) : '';
		$end_date = is_scalar( $end_date ) ? trim( (string) $end_date ) : '';
		$has_custom_range = '' !== $start_date || '' !== $end_date;
		$selection_valid = ! $has_custom_range;
		$current_end = $latest_available;
		$current_start = $current_end->modify( '-27 days' );
		$previous_end = $current_start->modify( '-1 day' );
		$previous_start = $previous_end->modify( '-27 days' );
		$requested_start = self::parse_report_date( $start_date, $timezone );
		$requested_end = self::parse_report_date( $end_date, $timezone );
		if ( $has_custom_range && $requested_start && $requested_end && $requested_start <= $requested_end && $requested_start >= $earliest_available && $requested_end <= $latest_available ) {
			$period_days = (int) $requested_start->diff( $requested_end )->days + 1;
			$candidate_previous_end = $requested_start->modify( '-1 day' );
			$candidate_previous_start = $candidate_previous_end->modify( '-' . ( $period_days - 1 ) . ' days' );
			if ( $candidate_previous_start >= $earliest_available ) {
				$current_start = $requested_start;
				$current_end = $requested_end;
				$previous_end = $candidate_previous_end;
				$previous_start = $candidate_previous_start;
				$selection_valid = true;
			}
		}
		elseif ( $has_custom_range ) { $selection_valid = false; }
		return array(
			'current_start' => $current_start->format( 'Y-m-d' ),
			'current_end' => $current_end->format( 'Y-m-d' ),
			'previous_start' => $previous_start->format( 'Y-m-d' ),
			'previous_end' => $previous_end->format( 'Y-m-d' ),
			'earliest_available' => $earliest_available->format( 'Y-m-d' ),
			'latest_available' => $latest_available->format( 'Y-m-d' ),
			'selection_valid' => $selection_valid,
		);
	}

	private static function search_types() {
		return array( 'web' => __( 'Web', 'rejima-seo' ), 'webMultimodal' => __( 'Web multimodal', 'rejima-seo' ), 'image' => __( 'Image', 'rejima-seo' ), 'video' => __( 'Video', 'rejima-seo' ), 'news' => __( 'News tab', 'rejima-seo' ), 'discover' => __( 'Discover', 'rejima-seo' ), 'googleNews' => __( 'Google News', 'rejima-seo' ) );
	}

	private static function selected_search_type( $value = null ) {
		if ( null === $value ) { $value = self::report_input( 'search_type', 'web' ); }
		$value = is_scalar( $value ) ? (string) $value : 'web';
		return array_key_exists( $value, self::search_types() ) ? $value : 'web';
	}

	private static function selected_scope( $value = null, $search_type = null ) {
		if ( null === $search_type ) { $search_type = self::selected_search_type(); }
		$search_type = self::selected_search_type( $search_type );
		if ( null === $value ) { $value = self::report_input( 'scope', 'overall' ); }
		$value = is_scalar( $value ) ? trim( sanitize_text_field( (string) $value ) ) : 'overall';
		$generative_types = array( 'web', 'webMultimodal', 'discover' );
		return 'generativeAi' === $value && in_array( $search_type, $generative_types, true ) ? 'generativeAi' : 'overall';
	}

	private static function selected_filter_dimension( $value = null ) {
		if ( null === $value ) { $value = self::report_input( 'filter_dimension', '' ); }
		$value = is_scalar( $value ) ? sanitize_key( (string) $value ) : '';
		return in_array( $value, array( 'query', 'page' ), true ) ? $value : '';
	}

	private static function selected_filter_expression( $value = null ) {
		if ( null === $value ) { $value = self::report_input( 'filter_expression', '' ); }
		return is_scalar( $value ) ? substr( sanitize_text_field( (string) $value ), 0, 512 ) : '';
	}

	private static function query_report( $site_url, $start_date, $end_date, $dimension = '', $search_type = 'web', $filter_dimension = '', $filter_expression = '', $scope = 'overall', $row_limit = 20 ) {
		$search_type = self::selected_search_type( $search_type );
		$scope = self::selected_scope( $scope, $search_type );
		$filter_dimension = self::selected_filter_dimension( $filter_dimension );
		$filter_expression = self::selected_filter_expression( $filter_expression );
		$row_limit = max( 1, min( 1000, absint( $row_limit ) ) );
		$body = array( 'startDate' => $start_date, 'endDate' => $end_date, 'rowLimit' => $row_limit, 'type' => $search_type, 'scope' => $scope );
		if ( $dimension ) { $body['dimensions'] = array( $dimension ); }
		if ( $filter_dimension && '' !== $filter_expression ) { $body['dimensionFilterGroups'] = array( array( 'groupType' => 'and', 'filters' => array( array( 'dimension' => $filter_dimension, 'operator' => 'contains', 'expression' => $filter_expression ) ) ) ); }
		$cache_key = 'rejima_seo_gsc_report_' . substr( hash( 'sha256', self::refresh_token() . '|' . $site_url . '|' . wp_json_encode( $body ) ), 0, 40 );
		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) ) { return $cached; }
		$url = self::API_URL . '/sites/' . rawurlencode( $site_url ) . '/searchAnalytics/query';
		$data = self::api_request( $url, 'POST', $body );
		if ( is_wp_error( $data ) ) { return $data; }
		$rows = isset( $data['rows'] ) && is_array( $data['rows'] ) ? $data['rows'] : array();
		set_transient( $cache_key, $rows, 10 * MINUTE_IN_SECONDS );
		$cache_keys = get_option( 'rejima_seo_gsc_report_cache_keys', array() );
		$cache_keys = is_array( $cache_keys ) ? $cache_keys : array();
		if ( ! in_array( $cache_key, $cache_keys, true ) ) { $cache_keys[] = $cache_key; }
		if ( count( $cache_keys ) > 100 ) {
			$expired_keys = array_splice( $cache_keys, 0, count( $cache_keys ) - 100 );
			foreach ( $expired_keys as $expired_key ) { delete_transient( $expired_key ); }
		}
		update_option( 'rejima_seo_gsc_report_cache_keys', $cache_keys, false );
		return $rows;
	}

	private static function insights( $site_url, $search_type, $filter_dimension, $filter_expression, $scope, $ranges ) {
		$current = self::query_report( $site_url, $ranges['current_start'], $ranges['current_end'], '', $search_type, $filter_dimension, $filter_expression, $scope );
		$previous = self::query_report( $site_url, $ranges['previous_start'], $ranges['previous_end'], '', $search_type, $filter_dimension, $filter_expression, $scope );
		$pages = self::query_report( $site_url, $ranges['current_start'], $ranges['current_end'], 'page', $search_type, $filter_dimension, $filter_expression, $scope );
		$queries = self::query_report( $site_url, $ranges['current_start'], $ranges['current_end'], 'query', $search_type, $filter_dimension, $filter_expression, $scope );
		$current_daily = self::query_report( $site_url, $ranges['current_start'], $ranges['current_end'], 'date', $search_type, $filter_dimension, $filter_expression, $scope, 1000 );
		$previous_daily = self::query_report( $site_url, $ranges['previous_start'], $ranges['previous_end'], 'date', $search_type, $filter_dimension, $filter_expression, $scope, 1000 );
		foreach ( array( $current, $previous, $pages, $queries, $current_daily, $previous_daily ) as $result ) { if ( is_wp_error( $result ) ) { return $result; } }
		return array( 'ranges' => $ranges, 'current' => isset( $current[0] ) ? $current[0] : array(), 'previous' => isset( $previous[0] ) ? $previous[0] : array(), 'pages' => $pages, 'queries' => $queries, 'current_daily' => $current_daily, 'previous_daily' => $previous_daily );
	}

	private static function csv_safe_text( $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		return preg_match( '/^[\s]*[=+@-]/u', $value ) ? "'" . $value : $value;
	}

	public static function export_report() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to export Search Console reports.', 'rejima-seo' ) ); }
		check_admin_referer( self::EXPORT_ACTION );
		$report_type = isset( $_POST['report_type'] ) && is_scalar( $_POST['report_type'] ) ? sanitize_key( wp_unslash( $_POST['report_type'] ) ) : '';
		$site_url = isset( $_POST['site_url'] ) && is_scalar( $_POST['site_url'] ) ? sanitize_text_field( wp_unslash( $_POST['site_url'] ) ) : '';
		$search_type = self::selected_search_type( isset( $_POST['search_type'] ) && is_scalar( $_POST['search_type'] ) ? sanitize_text_field( wp_unslash( $_POST['search_type'] ) ) : 'web' );
		$scope = self::selected_scope( isset( $_POST['scope'] ) && is_scalar( $_POST['scope'] ) ? sanitize_text_field( wp_unslash( $_POST['scope'] ) ) : 'overall', $search_type );
		$filter_dimension = self::selected_filter_dimension( isset( $_POST['filter_dimension'] ) && is_scalar( $_POST['filter_dimension'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_dimension'] ) ) : '' );
		$filter_expression = self::selected_filter_expression( isset( $_POST['filter_expression'] ) && is_scalar( $_POST['filter_expression'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_expression'] ) ) : '' );
		if ( ! in_array( $report_type, array( 'page', 'query' ), true ) || '' === $site_url ) { wp_die( esc_html__( 'Choose a valid Search Console report before exporting.', 'rejima-seo' ) ); }
		$sites = self::sites();
		if ( is_wp_error( $sites ) ) { wp_die( esc_html( $sites->get_error_message() ) ); }
		$allowed = false;
		foreach ( $sites as $site ) { if ( $site_url === $site['site_url'] ) { $allowed = true; break; } }
		if ( ! $allowed ) { wp_die( esc_html__( 'The selected Search Console property is no longer available.', 'rejima-seo' ) ); }
		$requested_start = isset( $_POST['start_date'] ) && is_scalar( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$requested_end = isset( $_POST['end_date'] ) && is_scalar( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
		$ranges = self::date_ranges( $requested_start, $requested_end );
		$rows = self::query_report( $site_url, $ranges['current_start'], $ranges['current_end'], $report_type, $search_type, $filter_dimension, $filter_expression, $scope );
		if ( is_wp_error( $rows ) ) { wp_die( esc_html( $rows->get_error_message() ) ); }
		$filename = 'rejima-seo-search-console-' . $search_type . '-' . $report_type . '-' . $ranges['current_start'] . '-to-' . $ranges['current_end'] . '.csv';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- php://output is the CSV download response stream.
		$output = fopen( 'php://output', 'w' );
		if ( false === $output ) { wp_die( esc_html__( 'The CSV report could not be created.', 'rejima-seo' ) ); }
		fputcsv( $output, array( 'Property', self::csv_safe_text( $site_url ) ), ',', '"', '' );
		fputcsv( $output, array( 'Search type', self::search_types()[ $search_type ] ), ',', '"', '' );
		fputcsv( $output, array( 'Scope', 'generativeAi' === $scope ? 'Generative AI features' : 'Overall performance' ), ',', '"', '' );
		if ( $filter_dimension && '' !== $filter_expression ) { fputcsv( $output, array( 'Filter', $filter_dimension . ' contains ' . self::csv_safe_text( $filter_expression ) ), ',', '"', '' ); }
		fputcsv( $output, array( 'Date range', $ranges['current_start'] . ' through ' . $ranges['current_end'] ), ',', '"', '' );
		fputcsv( $output, array( 'Report', 'query' === $report_type ? 'Top queries' : 'Top landing pages' ), ',', '"', '' );
		$has_position = ! in_array( $search_type, array( 'discover', 'googleNews' ), true ) && 'generativeAi' !== $scope;
		fputcsv( $output, $has_position ? array( 'Query or page', 'Clicks', 'Impressions', 'CTR', 'Average position' ) : array( 'Query or page', 'Clicks', 'Impressions', 'CTR' ), ',', '"', '' );
		foreach ( $rows as $row ) {
			$key = isset( $row['keys'][0] ) && is_string( $row['keys'][0] ) ? self::csv_safe_text( $row['keys'][0] ) : '';
			$csv_row = array( $key, self::metric_value( $row, 'clicks' ), self::metric_value( $row, 'impressions' ), self::metric_value( $row, 'ctr' ) );
			if ( $has_position ) { $csv_row[] = self::metric_value( $row, 'position' ); }
			fputcsv( $output, $csv_row, ',', '"', '' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the php://output CSV response stream.
		fclose( $output );
		exit;
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to view this page.', 'rejima-seo' ) ); }
		$notice = Rejima_SEO::query_key( 'rejima_seo_gsc_notice' );
		$notices = array(
			'credentials_saved' => __( 'Google OAuth credentials saved.', 'rejima-seo' ),
			'credentials_required' => __( 'Enter a client ID and client secret. If you change the client ID, enter the matching client secret too.', 'rejima-seo' ),
			'connected' => __( 'Google Search Console is connected with read-only access.', 'rejima-seo' ),
			'authorization_denied' => __( 'Google authorization was declined.', 'rejima-seo' ),
			'authorization_error' => __( 'Google authorization did not complete. Check your OAuth client and redirect URI, then try again.', 'rejima-seo' ),
			'invalid_state' => __( 'This Google connection request expired or could not be verified. Start again from this page.', 'rejima-seo' ),
			'disconnected' => __( 'Stored Google credentials and tokens were removed from this site.', 'rejima-seo' ),
			'property_error' => __( 'The property could not be confirmed. Refresh the site list and choose a property available to the connected Google account.', 'rejima-seo' ),
			'property_saved' => __( 'Search Console property saved.', 'rejima-seo' ),
		);
		$errors = array( 'credentials_required', 'authorization_denied', 'authorization_error', 'invalid_state', 'property_error' );
		$post_url = admin_url( 'admin-post.php' );
		Rejima_SEO_Admin_UI::page_start( __( 'Google Search Console', 'rejima-seo' ), __( 'Connect a Google account to view read-only clicks, impressions, queries, and landing pages. Reports support web, web multimodal, image, video, News tab, Discover, and Google News results, plus query or page URL substring filters. Overall performance includes generative AI results where Google reports them; a generative AI only scope is available for web, web multimodal, and Discover. Reports default to the latest 28 completed days in Google Search Console time (Pacific Time); custom date ranges can be selected within the latest 16 months and are compared with the immediately preceding equal-length period. Google returns top rows and may omit low-volume data.', 'rejima-seo' ) );
		if ( isset( $notices[ $notice ] ) ) { Rejima_SEO_Admin_UI::notice( $notices[ $notice ], in_array( $notice, $errors, true ) ? 'error' : 'success' ); }
		Rejima_SEO_Admin_UI::card_start( __( 'Google OAuth setup', 'rejima-seo' ), array( 'id' => 'rejima-seo-gsc-setup' ) );
		?>
			<p><?php esc_html_e( 'Create a Google OAuth web application client for this site and enable the Search Console API in its Google Cloud project. Add this exact redirect URI to the OAuth client:', 'rejima-seo' ); ?><br><code><?php echo esc_html( self::callback_url() ); ?></code></p>
			<p><?php esc_html_e( 'The plugin requests only the webmasters.readonly scope. The client secret and refresh token are stored in this WordPress site’s database. Disconnecting removes them locally; revoke the app’s access from your Google Account if you also want to remove Google’s authorization grant.', 'rejima-seo' ); ?></p>
			<form method="post" action="<?php echo esc_url( $post_url ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>">
				<?php wp_nonce_field( self::SAVE_ACTION ); ?>
				<table class="form-table"><tbody>
					<tr><th scope="row"><label for="rejima-seo-gsc-client-id"><?php esc_html_e( 'OAuth client ID', 'rejima-seo' ); ?></label></th><td><input class="regular-text" type="text" id="rejima-seo-gsc-client-id" name="client_id" value="<?php echo esc_attr( self::client_id() ); ?>" autocomplete="off"></td></tr>
					<tr><th scope="row"><label for="rejima-seo-gsc-client-secret"><?php esc_html_e( 'OAuth client secret', 'rejima-seo' ); ?></label></th><td><input class="regular-text" type="password" id="rejima-seo-gsc-client-secret" name="client_secret" value="" autocomplete="new-password" placeholder="<?php echo self::client_secret() ? esc_attr__( 'Saved; leave blank to keep it', 'rejima-seo' ) : ''; ?>"></td></tr>
				</tbody></table>
				<div class="rj-actions"><?php submit_button( __( 'Save Google credentials', 'rejima-seo' ), 'secondary', 'submit', false ); ?></div>
			</form>
			<?php if ( self::client_id() && self::client_secret() && ! self::refresh_token() ) : ?>
				<div class="rj-actions">
					<form method="post" action="<?php echo esc_url( $post_url ); ?>"><input type="hidden" name="action" value="<?php echo esc_attr( self::CONNECT_ACTION ); ?>"><?php wp_nonce_field( self::CONNECT_ACTION ); ?><?php submit_button( __( 'Connect Google account', 'rejima-seo' ), 'primary', 'submit', false ); ?></form>
				</div>
			<?php elseif ( self::refresh_token() ) : ?>
				<p><?php Rejima_SEO_Admin_UI::badge( __( 'Connection status: connected', 'rejima-seo' ), 'ok' ); ?></p>
				<div class="rj-actions">
					<form method="post" action="<?php echo esc_url( $post_url ); ?>"><input type="hidden" name="action" value="<?php echo esc_attr( self::CONNECT_ACTION ); ?>"><?php wp_nonce_field( self::CONNECT_ACTION ); ?><?php submit_button( __( 'Reconnect Google account', 'rejima-seo' ), 'secondary', 'submit', false ); ?></form>
					<form method="post" action="<?php echo esc_url( $post_url ); ?>"><input type="hidden" name="action" value="<?php echo esc_attr( self::DISCONNECT_ACTION ); ?>"><?php wp_nonce_field( self::DISCONNECT_ACTION ); ?><?php submit_button( __( 'Disconnect and clear credentials', 'rejima-seo' ), 'secondary', 'submit', false ); ?></form>
				</div>
			<?php endif; ?>
		<?php
		Rejima_SEO_Admin_UI::card_end();
		if ( self::refresh_token() ) { self::render_site_selector(); }
		Rejima_SEO_Admin_UI::page_end();
	}

	private static function render_site_selector() {
		$sites = self::sites();
		Rejima_SEO_Admin_UI::card_start( __( 'Search Console property', 'rejima-seo' ), array( 'id' => 'rejima-seo-gsc-property' ) );
		if ( is_wp_error( $sites ) ) { Rejima_SEO_Admin_UI::notice( $sites->get_error_message(), 'error' ); Rejima_SEO_Admin_UI::card_end(); return; }
		if ( ! $sites ) { Rejima_SEO_Admin_UI::empty_state( __( 'No Search Console properties are available to this Google account.', 'rejima-seo' ) ); Rejima_SEO_Admin_UI::card_end(); return; }
		$selected = get_option( 'rejima_seo_gsc_site_url', '' );
		$allowed = false;
		foreach ( $sites as $site ) { if ( $selected && $selected === $site['site_url'] ) { $allowed = true; break; } }
		?>
		<form class="rj-filters" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::SITE_ACTION ); ?>">
			<?php wp_nonce_field( self::SITE_ACTION ); ?>
			<div class="rj-field">
				<label class="screen-reader-text" for="rejima-seo-gsc-site-url"><?php esc_html_e( 'Search Console property', 'rejima-seo' ); ?></label>
				<select name="site_url" id="rejima-seo-gsc-site-url">
					<option value=""><?php esc_html_e( 'Select a Search Console property', 'rejima-seo' ); ?></option>
					<?php foreach ( $sites as $site ) : ?><option value="<?php echo esc_attr( $site['site_url'] ); ?>" <?php selected( $selected, $site['site_url'] ); ?>><?php echo esc_html( $site['site_url'] . ( $site['permission'] ? ' — ' . $site['permission'] : '' ) ); ?></option><?php endforeach; ?>
				</select>
			</div>
			<?php submit_button( __( 'Use this property', 'rejima-seo' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
		if ( $selected && ! $allowed ) { Rejima_SEO_Admin_UI::notice( __( 'The saved property is no longer available. Choose an available property above.', 'rejima-seo' ), 'warning' ); }
		Rejima_SEO_Admin_UI::card_end();
		if ( $allowed ) {
			$ranges = self::date_ranges();
			$search_type = self::selected_search_type();
			$scope = self::selected_scope( null, $search_type );
			$filter_dimension = self::selected_filter_dimension();
			$filter_expression = self::selected_filter_expression();
			self::render_report_filters( $search_type, $scope, $filter_dimension, $filter_expression, $ranges );
			self::render_insights( $selected, $search_type, $scope, $filter_dimension, $filter_expression, $ranges );
		}
	}

	private static function render_report_filters( $search_type, $scope, $filter_dimension, $filter_expression, $ranges ) {
		Rejima_SEO_Admin_UI::card_start( __( 'Report filters', 'rejima-seo' ), array( 'id' => 'rejima-seo-gsc-filters' ) );
		?>
		<form class="rj-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="rejima-seo-google-search-console">
			<?php wp_nonce_field( 'rejima_seo_report_filters', 'rejima_seo_report_nonce', false ); ?>
			<div class="rj-field">
				<label for="rejima-seo-gsc-search-type"><?php esc_html_e( 'Search type', 'rejima-seo' ); ?></label>
				<select id="rejima-seo-gsc-search-type" name="search_type"><?php foreach ( self::search_types() as $type => $label ) : ?><option value="<?php echo esc_attr( $type ); ?>" <?php selected( $search_type, $type ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select>
			</div>
			<div class="rj-field">
				<label for="rejima-seo-gsc-scope"><?php esc_html_e( 'Scope', 'rejima-seo' ); ?></label>
				<select id="rejima-seo-gsc-scope" name="scope"><option value="overall" <?php selected( $scope, 'overall' ); ?>><?php esc_html_e( 'Overall performance', 'rejima-seo' ); ?></option><?php if ( in_array( $search_type, array( 'web', 'webMultimodal', 'discover' ), true ) ) : ?><option value="generativeAi" <?php selected( $scope, 'generativeAi' ); ?>><?php esc_html_e( 'Generative AI features', 'rejima-seo' ); ?></option><?php endif; ?></select>
			</div>
			<div class="rj-field">
				<label for="rejima-seo-gsc-start-date"><?php esc_html_e( 'From', 'rejima-seo' ); ?></label>
				<input id="rejima-seo-gsc-start-date" type="date" name="start_date" value="<?php echo esc_attr( $ranges['current_start'] ); ?>" min="<?php echo esc_attr( $ranges['earliest_available'] ); ?>" max="<?php echo esc_attr( $ranges['latest_available'] ); ?>">
			</div>
			<div class="rj-field">
				<label for="rejima-seo-gsc-end-date"><?php esc_html_e( 'To', 'rejima-seo' ); ?></label>
				<input id="rejima-seo-gsc-end-date" type="date" name="end_date" value="<?php echo esc_attr( $ranges['current_end'] ); ?>" min="<?php echo esc_attr( $ranges['earliest_available'] ); ?>" max="<?php echo esc_attr( $ranges['latest_available'] ); ?>">
			</div>
			<div class="rj-field">
				<label for="rejima-seo-gsc-filter-dimension"><?php esc_html_e( 'Filter', 'rejima-seo' ); ?></label>
				<select id="rejima-seo-gsc-filter-dimension" name="filter_dimension"><option value=""><?php esc_html_e( 'No filter', 'rejima-seo' ); ?></option><option value="query" <?php selected( $filter_dimension, 'query' ); ?>><?php esc_html_e( 'Query contains', 'rejima-seo' ); ?></option><option value="page" <?php selected( $filter_dimension, 'page' ); ?>><?php esc_html_e( 'Page URL contains', 'rejima-seo' ); ?></option></select>
			</div>
			<div class="rj-field">
				<label class="screen-reader-text" for="rejima-seo-gsc-filter-expression"><?php esc_html_e( 'Filter text', 'rejima-seo' ); ?></label>
				<input id="rejima-seo-gsc-filter-expression" type="search" name="filter_expression" value="<?php echo esc_attr( $filter_expression ); ?>" maxlength="512" placeholder="<?php esc_attr_e( 'Optional text to match', 'rejima-seo' ); ?>">
			</div>
			<?php submit_button( __( 'Apply filters', 'rejima-seo' ), 'secondary', 'submit', false ); ?>
		</form>
		<p class="description"><?php esc_html_e( 'Choose a custom range whose selected and comparison periods both fit within the latest 16 months, ending at least three days ago. The comparison uses the immediately preceding period of equal length. Generative AI performance data is available from May 18, 2026. Google may omit low-volume rows and data availability can lag by 2–3 days.', 'rejima-seo' ); ?></p>
		<?php
		if ( ! $ranges['selection_valid'] ) { Rejima_SEO_Admin_UI::notice( __( 'That date range is invalid or outside the available window. The default 28-day range is shown.', 'rejima-seo' ), 'warning' ); }
		Rejima_SEO_Admin_UI::card_end();
	}

	private static function metric_value( $row, $key ) {
		return isset( $row[ $key ] ) && is_numeric( $row[ $key ] ) ? (float) $row[ $key ] : 0.0;
	}

	private static function daily_values( $rows, $start_date, $end_date, $metric ) {
		$by_date = array();
		foreach ( (array) $rows as $row ) {
			$date = isset( $row['keys'][0] ) && is_string( $row['keys'][0] ) ? $row['keys'][0] : '';
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) { $by_date[ $date ] = self::metric_value( $row, $metric ); }
		}
		$timezone = new DateTimeZone( 'America/Los_Angeles' );
		$day = self::parse_report_date( $start_date, $timezone );
		$last_day = self::parse_report_date( $end_date, $timezone );
		$values = array();
		if ( ! $day || ! $last_day ) { return $values; }
		while ( $day <= $last_day && count( $values ) < 1000 ) {
			$key = $day->format( 'Y-m-d' );
			$values[] = isset( $by_date[ $key ] ) ? $by_date[ $key ] : 0.0;
			$day = $day->modify( '+1 day' );
		}
		return $values;
	}

	private static function trend_points( $values, $scale ) {
		$points = array();
		$count = count( $values );
		foreach ( $values as $index => $value ) {
			$x = 36 + ( 748 * $index / max( 1, $count - 1 ) );
			$y = 190 - ( 160 * ( (float) $value / $scale ) );
			$points[] = round( $x, 1 ) . ',' . round( $y, 1 );
		}
		return implode( ' ', $points );
	}

	private static function render_trend_chart( $metric, $heading, $current_rows, $previous_rows, $ranges ) {
		if ( ! $current_rows && ! $previous_rows ) { Rejima_SEO_Admin_UI::empty_state( __( 'No daily data is available for this period.', 'rejima-seo' ) ); return; }
		$current_values = self::daily_values( $current_rows, $ranges['current_start'], $ranges['current_end'], $metric );
		$previous_values = self::daily_values( $previous_rows, $ranges['previous_start'], $ranges['previous_end'], $metric );
		$all_values = array_merge( $current_values, $previous_values );
		$scale = max( 1, $all_values ? max( $all_values ) : 0 );
		$id = 'rejima-seo-gsc-chart-' . sanitize_key( $metric );
		?>
		<figure class="rj-chart">
			<figcaption><strong><?php echo esc_html( $heading ); ?></strong></figcaption>
			<svg role="img" aria-labelledby="<?php echo esc_attr( $id ); ?>-title <?php echo esc_attr( $id ); ?>-description" viewBox="0 0 800 220">
				<title id="<?php echo esc_attr( $id ); ?>-title"><?php echo esc_html( $heading ); ?></title>
				<desc id="<?php echo esc_attr( $id ); ?>-description"><?php printf(
					/* translators: %1$s and %2$s are the selected period dates; %3$s and %4$s are the previous period dates. */
					esc_html__( 'Daily values by day offset. Solid line: %1$s through %2$s. Dashed line: %3$s through %4$s.', 'rejima-seo' ),
					esc_html( $ranges['current_start'] ),
					esc_html( $ranges['current_end'] ),
					esc_html( $ranges['previous_start'] ),
					esc_html( $ranges['previous_end'] )
			); ?></desc>
				<line class="rj-chart-grid" x1="36" y1="30" x2="784" y2="30" />
				<line class="rj-chart-grid" x1="36" y1="110" x2="784" y2="110" />
				<line class="rj-chart-axis" x1="36" y1="190" x2="784" y2="190" />
				<text x="0" y="34" font-size="11"><?php echo esc_html( number_format_i18n( $scale ) ); ?></text>
				<text x="22" y="194" font-size="11">0</text>
				<polyline class="rj-chart-current" points="<?php echo esc_attr( self::trend_points( $current_values, $scale ) ); ?>" />
				<polyline class="rj-chart-previous" points="<?php echo esc_attr( self::trend_points( $previous_values, $scale ) ); ?>" />
				<text x="36" y="212" font-size="12"><?php esc_html_e( 'First day', 'rejima-seo' ); ?></text>
				<text x="730" y="212" font-size="12"><?php esc_html_e( 'Last day', 'rejima-seo' ); ?></text>
			</svg>
			<ul class="rj-legend">
				<li><span class="rj-legend-swatch" aria-hidden="true"></span><?php printf(
					/* translators: %1$s and %2$s are the start and end dates of the selected period. */
					esc_html__( 'Selected: %1$s to %2$s', 'rejima-seo' ),
					esc_html( $ranges['current_start'] ),
					esc_html( $ranges['current_end'] )
				); ?></li>
				<li><span class="rj-legend-swatch rj-legend-swatch--previous" aria-hidden="true"></span><?php printf(
					/* translators: %1$s and %2$s are the start and end dates of the previous period. */
					esc_html__( 'Previous: %1$s to %2$s', 'rejima-seo' ),
					esc_html( $ranges['previous_start'] ),
					esc_html( $ranges['previous_end'] )
				); ?></li>
			</ul>
		</figure>
		<?php
	}

	private static function render_insights( $site_url, $search_type, $scope, $filter_dimension, $filter_expression, $ranges ) {
		$data = self::insights( $site_url, $search_type, $filter_dimension, $filter_expression, $scope, $ranges );
		Rejima_SEO_Admin_UI::card_start( __( 'Search performance', 'rejima-seo' ), array( 'id' => 'rejima-seo-gsc-performance' ) );
		if ( is_wp_error( $data ) ) { Rejima_SEO_Admin_UI::notice( $data->get_error_message(), 'error' ); Rejima_SEO_Admin_UI::card_end(); return; }
		$current = $data['current'];
		$previous = $data['previous'];
		$ranges = $data['ranges'];
		$has_position = ! in_array( $search_type, array( 'discover', 'googleNews' ), true ) && 'generativeAi' !== $scope;
		?>
		<p><?php printf(
			/* translators: %1$s is the search type; %2$s is the report scope; %3$s and %4$s are the selected period dates; %5$s and %6$s are the previous period dates. */
			esc_html__( '%1$s (%2$s), %3$s through %4$s compared with %5$s through %6$s.', 'rejima-seo' ),
			esc_html( self::search_types()[ $search_type ] ),
			esc_html( 'generativeAi' === $scope ? __( 'Generative AI features', 'rejima-seo' ) : __( 'Overall performance', 'rejima-seo' ) ),
			esc_html( $ranges['current_start'] ),
			esc_html( $ranges['current_end'] ),
			esc_html( $ranges['previous_start'] ),
			esc_html( $ranges['previous_end'] )
		); ?></p>
		<div class="rj-table-wrap"><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Metric', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Selected period', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Previous period', 'rejima-seo' ); ?></th></tr></thead><tbody>
			<tr><th><?php esc_html_e( 'Clicks', 'rejima-seo' ); ?></th><td><?php echo esc_html( number_format_i18n( self::metric_value( $current, 'clicks' ) ) ); ?></td><td><?php echo esc_html( number_format_i18n( self::metric_value( $previous, 'clicks' ) ) ); ?></td></tr>
			<tr><th><?php esc_html_e( 'Impressions', 'rejima-seo' ); ?></th><td><?php echo esc_html( number_format_i18n( self::metric_value( $current, 'impressions' ) ) ); ?></td><td><?php echo esc_html( number_format_i18n( self::metric_value( $previous, 'impressions' ) ) ); ?></td></tr>
			<tr><th><?php esc_html_e( 'Click-through rate', 'rejima-seo' ); ?></th><td><?php echo esc_html( number_format_i18n( self::metric_value( $current, 'ctr' ) * 100, 1 ) . '%' ); ?></td><td><?php echo esc_html( number_format_i18n( self::metric_value( $previous, 'ctr' ) * 100, 1 ) . '%' ); ?></td></tr>
			<?php if ( $has_position ) : ?><tr><th><?php esc_html_e( 'Average position', 'rejima-seo' ); ?></th><td><?php echo esc_html( number_format_i18n( self::metric_value( $current, 'position' ), 1 ) ); ?></td><td><?php echo esc_html( number_format_i18n( self::metric_value( $previous, 'position' ), 1 ) ); ?></td></tr><?php endif; ?>
		</tbody></table></div>
		<?php self::render_trend_chart( 'clicks', __( 'Clicks by day', 'rejima-seo' ), $data['current_daily'], $data['previous_daily'], $ranges ); ?>
		<?php self::render_trend_chart( 'impressions', __( 'Impressions by day', 'rejima-seo' ), $data['current_daily'], $data['previous_daily'], $ranges ); ?>
		<?php Rejima_SEO_Admin_UI::card_end(); ?>
		<?php self::render_rows( __( 'Top landing pages', 'rejima-seo' ), __( 'Page', 'rejima-seo' ), $data['pages'], true, $site_url, 'page', $search_type, $scope, $filter_dimension, $filter_expression, $ranges, $has_position ); ?>
		<?php self::render_rows( __( 'Top search queries', 'rejima-seo' ), __( 'Query', 'rejima-seo' ), $data['queries'], false, $site_url, 'query', $search_type, $scope, $filter_dimension, $filter_expression, $ranges, $has_position ); ?>
		<?php
	}

	private static function render_rows( $heading, $key_heading, $rows, $urls, $site_url, $report_type, $search_type, $scope, $filter_dimension, $filter_expression, $ranges, $has_position ) {
		if ( ! $rows ) {
			Rejima_SEO_Admin_UI::card_start( $heading );
			Rejima_SEO_Admin_UI::empty_state( __( 'No report rows are available for this period.', 'rejima-seo' ) );
			Rejima_SEO_Admin_UI::card_end();
			return;
		}
		$export = static function () use ( $site_url, $report_type, $search_type, $scope, $filter_dimension, $filter_expression, $ranges ) {
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::EXPORT_ACTION ); ?>">
				<input type="hidden" name="site_url" value="<?php echo esc_attr( $site_url ); ?>">
				<input type="hidden" name="report_type" value="<?php echo esc_attr( $report_type ); ?>">
				<input type="hidden" name="search_type" value="<?php echo esc_attr( $search_type ); ?>">
				<input type="hidden" name="scope" value="<?php echo esc_attr( $scope ); ?>">
				<input type="hidden" name="start_date" value="<?php echo esc_attr( $ranges['current_start'] ); ?>">
				<input type="hidden" name="end_date" value="<?php echo esc_attr( $ranges['current_end'] ); ?>">
				<input type="hidden" name="filter_dimension" value="<?php echo esc_attr( $filter_dimension ); ?>">
				<input type="hidden" name="filter_expression" value="<?php echo esc_attr( $filter_expression ); ?>">
				<?php wp_nonce_field( self::EXPORT_ACTION ); ?>
				<?php submit_button( __( 'Export top rows as CSV', 'rejima-seo' ), 'secondary', 'submit', false ); ?>
			</form>
			<?php
		};
		Rejima_SEO_Admin_UI::card_start( $heading, array( 'actions' => $export ) );
		?>
		<div class="rj-table-wrap"><table class="widefat striped"><thead><tr><th><?php echo esc_html( $key_heading ); ?></th><th><?php esc_html_e( 'Clicks', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Impressions', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'CTR', 'rejima-seo' ); ?></th><?php if ( $has_position ) : ?><th><?php esc_html_e( 'Position', 'rejima-seo' ); ?></th><?php endif; ?></tr></thead><tbody>
		<?php foreach ( $rows as $row ) :
			$key = isset( $row['keys'][0] ) && is_string( $row['keys'][0] ) ? $row['keys'][0] : '';
			?>
			<tr><td><?php if ( $urls && $key ) : ?><a href="<?php echo esc_url( $key ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $key ); ?></a><?php else : echo esc_html( $key ); endif; ?></td><td><?php echo esc_html( number_format_i18n( self::metric_value( $row, 'clicks' ) ) ); ?></td><td><?php echo esc_html( number_format_i18n( self::metric_value( $row, 'impressions' ) ) ); ?></td><td><?php echo esc_html( number_format_i18n( self::metric_value( $row, 'ctr' ) * 100, 1 ) . '%' ); ?></td><?php if ( $has_position ) : ?><td><?php echo esc_html( number_format_i18n( self::metric_value( $row, 'position' ), 1 ) ); ?></td><?php endif; ?></tr>
		<?php endforeach; ?>
		</tbody></table></div>
		<?php
		Rejima_SEO_Admin_UI::card_end();
	}
}
