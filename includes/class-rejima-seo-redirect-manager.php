<?php
/**
 * Local path and regular-expression redirects for Rejima SEO.
 *
 * @package Rejima_SEO
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Rejima_SEO_Redirect_Manager {
	const DB_VERSION = 6;
	const RULE_CACHE = 'rejima_seo_rules';
	const LOG_CACHE = 'rejima_seo_404';
	const MAX_ENABLED_REGEX_RULES = 500;
	const MAX_404_PATHS = 500;
	const NOT_FOUND_RETENTION_DAYS = 30;
	const PENDING_OPTION = 'rejima_seo_pending_redirects';
	const MAX_PENDING = 200;
	const HANDLED_META = '_rejima_seo_redirect_handled';
	const RELEASED_META = '_rejima_seo_redirect_released';
	const ADD_ACTION = 'rejima_seo_add_redirect';
	const DELETE_ACTION = 'rejima_seo_delete_redirect';
	const TOGGLE_ACTION = 'rejima_seo_toggle_redirect';
	const BULK_ACTION = 'rejima_seo_bulk_redirects';
	const IMPORT_ACTION = 'rejima_seo_import_redirects';
	const YOAST_IMPORT_ACTION = 'rejima_seo_import_yoast_redirects';
	const DISMISS_PENDING_ACTION = 'rejima_seo_dismiss_pending_redirect';
	const SAVE_SLUG_PROMPT_ACTION = 'rejima_seo_save_slug_redirect_prompt';
	const DISMISS_SLUG_PENDING_ACTION = 'rejima_seo_dismiss_slug_redirect';
	const SLUG_PENDING_TRANSIENT = 'rejima_seo_pending_slug_redirects';
	const EXPORT_ACTION = 'rejima_seo_export_redirects';
	const SAVE_404_SETTINGS_ACTION = 'rejima_seo_save_404_settings';
	const CLEAR_404_LOG_ACTION = 'rejima_seo_clear_404_log';

	// Validate raw bytes before decoding. Text-field sanitization would strip percent-encoded slugs and damage regexes.
	private const RULE_FILTER = array( 'options' => array( 'regexp' => '/^[^<>\x00-\x1f\x7f]{1,4096}$/D' ) );

	/** Permalinks before the first term change in a batch, keyed by taxonomy and object. */
	private static $term_addresses = array();
	private static $deleting = array();

	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_upgrade' ), 5 );
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 100 );
		add_action( 'admin_post_' . self::ADD_ACTION, array( __CLASS__, 'add_redirect' ) );
		add_action( 'admin_post_' . self::DELETE_ACTION, array( __CLASS__, 'delete_redirect' ) );
		add_action( 'admin_post_' . self::TOGGLE_ACTION, array( __CLASS__, 'toggle_redirect' ) );
		add_action( 'admin_post_' . self::BULK_ACTION, array( __CLASS__, 'bulk_redirects' ) );
		add_action( 'admin_post_' . self::IMPORT_ACTION, array( __CLASS__, 'import_redirects' ) );
		add_action( 'admin_post_' . self::YOAST_IMPORT_ACTION, array( __CLASS__, 'import_yoast_redirects' ) );
		add_action( 'admin_post_' . self::DISMISS_PENDING_ACTION, array( __CLASS__, 'dismiss_pending_redirect' ) );
		add_action( 'admin_post_' . self::SAVE_SLUG_PROMPT_ACTION, array( __CLASS__, 'save_slug_redirect_prompt' ) );
		add_action( 'admin_post_' . self::DISMISS_SLUG_PENDING_ACTION, array( __CLASS__, 'dismiss_pending_slug_redirect' ) );
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( __CLASS__, 'export_redirects' ) );
		add_action( 'admin_post_' . self::SAVE_404_SETTINGS_ACTION, array( __CLASS__, 'save_404_settings' ) );
		add_action( 'admin_post_' . self::CLEAR_404_LOG_ACTION, array( __CLASS__, 'clear_404_log' ) );
		add_action( 'admin_init', array( __CLASS__, 'add_privacy_policy_content' ), 30 );
		add_action( 'init', array( __CLASS__, 'ensure_cleanup_schedule' ), 5 );
		add_action( 'rejima_seo_cleanup_404_log', array( __CLASS__, 'cleanup_expired_not_found_log' ) );
		add_action( 'post_updated', array( __CLASS__, 'maybe_add_slug_redirect' ), 10, 3 );
		add_action( 'wp_trash_post', array( __CLASS__, 'maybe_queue_deleted_url' ), 5, 1 );
		add_action( 'before_delete_post', array( __CLASS__, 'before_delete' ), 5, 2 );
		add_action( 'after_delete_post', array( __CLASS__, 'after_delete' ) );
		add_action( 'untrash_post', array( __CLASS__, 'clear_pending_on_restore' ), 10, 1 );
		add_action( 'wp_after_insert_post', array( __CLASS__, 'release_published_address' ), 10, 4 );
		add_action( 'add_term_relationship', array( __CLASS__, 'remember_term_address' ), 10, 3 );
		add_action( 'delete_term_relationships', array( __CLASS__, 'remember_term_address' ), 10, 3 );
		add_action( 'deleted_term_relationships', array( __CLASS__, 'release_moved_address' ), 10, 3 );
		add_action( 'set_object_terms', array( __CLASS__, 'finish_setting_terms' ), 10, 4 );
		add_action( 'admin_notices', array( __CLASS__, 'render_list_screen_notice' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ), 0 );
	}

	public static function activate() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();
		$sql             = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_hash char(64) NOT NULL,
			source_path varchar(2048) NOT NULL,
			target_path varchar(2048) NOT NULL DEFAULT '',
			status_code smallint(5) unsigned NOT NULL DEFAULT 301,
			auto_created tinyint(1) unsigned NOT NULL DEFAULT 0,
			enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
			preserve_query tinyint(1) unsigned NOT NULL DEFAULT 0,
			is_regex tinyint(1) unsigned NOT NULL DEFAULT 0,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			last_hit datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY source_hash (source_hash),
			KEY enabled_status (enabled,status_code),
			KEY enabled_regex (enabled,is_regex,id)
		) {$charset_collate};";
		$not_found_table = self::not_found_table_name();
		$not_found_sql   = "CREATE TABLE {$not_found_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			path_hash char(64) NOT NULL,
			request_path varchar(2048) NOT NULL,
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY path_hash (path_hash),
			KEY last_seen (last_seen)
		) {$charset_collate};";

		dbDelta( $sql );
		dbDelta( $not_found_sql );
		self::normalize_saved_rules();
		wp_cache_delete( 'last_changed', self::RULE_CACHE );
		wp_cache_delete( 'recent', self::LOG_CACHE );
		// Page addresses are not available before init. If this request ends earlier, the next one repeats the upgrade.
		if ( did_action( 'wp_loaded' ) ) { self::finish_upgrade(); }
		else { add_action( 'wp_loaded', array( __CLASS__, 'finish_upgrade' ) ); }
	}

	public static function maybe_upgrade() {
		if ( ! get_option( 'rejima_seo_prefix_migrated' ) ) { return; }
		if ( (int) get_option( 'rejima_seo_redirect_db_version', 0 ) < self::DB_VERSION ) {
			self::activate();
		}
	}

	/** Save exact rules from older versions in the form that normalize_path() now produces. Safe to run again, or twice at once. */
	private static function normalize_saved_rules() {
		global $wpdb;
		$table = self::table_name();
		$home_path = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		$encoded_home = self::encode_path( $home_path );
		$last_id = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time upgrade of the plugin table in bounded batches.
			$rules = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, source_path, target_path, enabled, hits FROM %i WHERE is_regex = 0 AND id > %d ORDER BY id ASC LIMIT %d', $table, $last_id, 500 ), ARRAY_A );
			foreach ( $rules as $rule ) {
				$last_id = (int) $rule['id'];
				// Canonical rows are already home-relative. A repeated folder is part of the slug.
				$source = self::normalize_path( $rule['source_path'], false );
				if ( $source && '' !== $home_path && 0 !== strpos( $rule['source_path'], $home_path ) && 0 !== strpos( $rule['source_path'], $encoded_home ) ) {
					// Before 0.55.0 a differently spelled folder could survive the initial save.
					$source = self::normalize_path( $rule['source_path'] );
				}
				if ( ! $source ) { continue; }
				if ( $source === self::normalize_path( $rule['target_path'], false ) ) {
					// It led from one spelling to another of the same address, and would now stop every rule that leads there.
					self::delete_rule( $last_id );
					continue;
				}
				if ( $source === $rule['source_path'] ) { continue; }
				$hash = hash( 'sha256', $source );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the live row that already holds this address.
				$twin = $wpdb->get_row( $wpdb->prepare( 'SELECT id, target_path, enabled, hits FROM %i WHERE source_hash = %s AND id <> %d', $table, $hash, $last_id ), ARRAY_A );
				if ( $twin ) {
					// One address was saved in two spellings. Keep the rule that visitors were reaching, but never one that leads back to this address.
					$keep_twin = $source !== self::normalize_path( $twin['target_path'], false ) && array( (int) $twin['enabled'], (int) $twin['hits'] ) >= array( (int) $rule['enabled'], (int) $rule['hits'] );
					self::delete_rule( (int) ( $keep_twin ? $rule['id'] : $twin['id'] ) );
					if ( $keep_twin ) { continue; }
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Update the address and its hash together. The caller clears the rule cache.
				$wpdb->update( $table, array( 'source_path' => $source, 'source_hash' => $hash ), array( 'id' => (int) $rule['id'] ), array( '%s', '%s' ), array( '%d' ) );
			}
		} while ( 500 === count( $rules ) );
	}

	/** Older versions left an automatic rule behind when a page got its old address back. */
	public static function finish_upgrade() {
		global $wpdb;
		// Save the version first. With very many rules, a check that runs out of time must not start again on every visit.
		update_option( 'rejima_seo_redirect_db_version', self::DB_VERSION, false );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time check of the automatic rules after an upgrade.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, source_path FROM %i WHERE auto_created = 1 AND is_regex = 0', self::table_name() ), ARRAY_A ) as $rule ) {
			if ( self::live_page( home_url( $rule['source_path'] ) ) ) { self::delete_rule( (int) $rule['id'] ); }
		}
	}

	private static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'rejima_seo_redirects';
	}

	private static function not_found_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'rejima_seo_404_log';
	}

	public static function add_menu() {
		add_submenu_page(
			'rejima-seo',
			__( 'Redirects', 'rejima-seo' ),
			__( 'Redirects', 'rejima-seo' ),
			'manage_options',
			'rejima-seo-redirects',
			array( __CLASS__, 'render_page' )
		);
	}

	/** Suggestions for deleted pages, newest first. They stay until an administrator handles them. */
	private static function pending_redirects() {
		$items = array();
		foreach ( (array) get_option( self::PENDING_OPTION, array() ) as $item ) {
			if ( ! is_array( $item ) || empty( $item['post_id'] ) || empty( $item['source_path'] ) ) { continue; }
			$source = self::normalize_path( $item['source_path'], false );
			if ( ! $source ) { continue; }
			$items[] = array(
				'post_id'     => absint( $item['post_id'] ),
				'post_type'   => isset( $item['post_type'] ) && is_string( $item['post_type'] ) ? sanitize_key( $item['post_type'] ) : '',
				'source_path' => $source,
				'title'       => isset( $item['title'] ) && is_scalar( $item['title'] ) ? sanitize_text_field( (string) $item['title'] ) : '',
			);
		}
		return array_slice( $items, 0, self::MAX_PENDING );
	}

	private static function save_pending_redirects( $items ) {
		if ( $items ) { update_option( self::PENDING_OPTION, array_slice( array_values( $items ), 0, self::MAX_PENDING ), false ); }
		else { delete_option( self::PENDING_OPTION ); }
	}

	/** Drop the suggestions whose given field has this value, or matches this regular expression. Tells whether there were any. */
	private static function remove_pending_redirect( $field, $value, $is_regex = false ) {
		$items = self::pending_redirects();
		$rest = array_filter( $items, static function( $item ) use ( $field, $value, $is_regex ) { return $is_regex ? ! self::match_regex( $value, $item[ $field ] ) : $item[ $field ] !== $value; } );
		if ( count( $rest ) === count( $items ) ) { return false; }
		self::save_pending_redirects( $rest );
		return true;
	}

	private static function pending_slug_redirects() {
		$stored = get_transient( self::SLUG_PENDING_TRANSIENT );
		if ( ! is_array( $stored ) ) { return array(); }
		$items = array();
		$now = time();
		foreach ( $stored as $item ) {
			if ( ! is_array( $item ) || empty( $item['post_id'] ) || empty( $item['source_path'] ) || empty( $item['target_path'] ) || ! isset( $item['created'] ) ) { continue; }
			$created = absint( $item['created'] );
			$source = self::normalize_path( (string) $item['source_path'], false );
			$target = self::normalize_path( (string) $item['target_path'], false );
			if ( ! $created || $now - $created > DAY_IN_SECONDS || ! $source || ! $target || $source === $target ) { continue; }
			$items[] = array( 'post_id' => absint( $item['post_id'] ), 'source_path' => $source, 'target_path' => $target, 'title' => isset( $item['title'] ) && is_scalar( $item['title'] ) ? sanitize_text_field( (string) $item['title'] ) : '', 'created' => $created );
		}
		return array_slice( $items, 0, 10 );
	}

	private static function remove_pending_slug_redirect( $source ) {
		$items = self::pending_slug_redirects();
		$rest = array_values( array_filter( $items, static function( $item ) use ( $source ) { return $item['source_path'] !== $source; } ) );
		if ( count( $rest ) === count( $items ) ) { return; }
		if ( $rest ) { set_transient( self::SLUG_PENDING_TRANSIENT, $rest, DAY_IN_SECONDS ); }
		else { delete_transient( self::SLUG_PENDING_TRANSIENT ); }
	}

	private static function queue_pending_slug_redirect( $post_id, $source, $target, $title ) {
		$items = self::pending_slug_redirects();
		foreach ( $items as &$item ) { if ( (int) $item['post_id'] === absint( $post_id ) ) { $item['target_path'] = $target; } }
		unset( $item );
		$items = array_values( array_filter( $items, function( $item ) use ( $source ) { return $item['source_path'] !== $source; } ) );
		array_unshift( $items, array( 'post_id' => absint( $post_id ), 'source_path' => $source, 'target_path' => $target, 'title' => sanitize_text_field( (string) $title ), 'created' => time() ) );
		set_transient( self::SLUG_PENDING_TRANSIENT, array_slice( $items, 0, 10 ), DAY_IN_SECONDS );
	}

	public static function save_slug_redirect_prompt() {
		self::require_admin_post();
		check_admin_referer( self::SAVE_SLUG_PROMPT_ACTION );
		$enabled = isset( $_POST['enabled'] ) && is_scalar( $_POST['enabled'] ) && '1' === sanitize_key( wp_unslash( $_POST['enabled'] ) );
		update_option( 'rejima_seo_slug_redirect_prompt', $enabled ? 1 : 0, false );
		self::redirect_to_page( 'slug_prompt_saved' );
	}

	public static function render_pending_slug_redirect_notices() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		foreach ( self::pending_slug_redirects() as $item ) :
			$nonce_key = substr( hash( 'sha256', $item['source_path'] ), 0, 12 );
			$existing = self::exact_rule( $item['source_path'] );
			if ( ! empty( $existing['enabled'] ) ) { continue; }
			$replace_id = (int) ( $existing['id'] ?? 0 );
			?>
			<div class="notice notice-warning inline">
				<p><strong><?php printf(
					/* translators: %s is the title of the published item whose URL changed. */
					esc_html__( 'The published URL for “%s” changed.', 'rejima-seo' ),
					esc_html( $item['title'] )
				); ?></strong> <?php esc_html_e( 'Create a 301 redirect from the old path to the new path, or dismiss. This prompt expires after one day.', 'rejima-seo' ); ?></p>
				<p><code dir="ltr"><?php echo esc_html( self::readable_path( $item['source_path'] ) ); ?></code> &rarr; <code dir="ltr"><?php echo esc_html( self::readable_path( $item['target_path'] ) ); ?></code></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ADD_ACTION ); ?>"><input type="hidden" name="source_path" value="<?php echo esc_attr( self::form_address( $item['source_path'] ) ); ?>"><input type="hidden" name="status_code" value="301"><input type="hidden" name="preserve_query" value="1"><input type="hidden" name="is_regex" value="0">
					<?php if ( $replace_id ) : ?>
						<input type="hidden" name="replace_disabled" value="<?php echo esc_attr( (string) $replace_id ); ?>">
						<p><?php esc_html_e( 'Creating this redirect replaces the disabled rule at this address. Dismiss to keep that rule.', 'rejima-seo' ); ?></p>
					<?php endif; ?>
					<?php wp_nonce_field( $replace_id ? self::ADD_ACTION . '_' . $replace_id : self::ADD_ACTION ); ?>
					<label for="rejima-seo-slug-target-<?php echo esc_attr( $nonce_key ); ?>"><?php esc_html_e( 'Redirect to', 'rejima-seo' ); ?></label>
					<input id="rejima-seo-slug-target-<?php echo esc_attr( $nonce_key ); ?>" name="target_path" type="text" dir="ltr" value="<?php echo esc_attr( self::readable_path( self::form_address( $item['target_path'] ) ) ); ?>" required>
					<button class="button button-primary" type="submit"><?php esc_html_e( 'Create 301 redirect', 'rejima-seo' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::DISMISS_SLUG_PENDING_ACTION ); ?>"><input type="hidden" name="source_path" value="<?php echo esc_attr( self::form_address( $item['source_path'] ) ); ?>">
					<?php wp_nonce_field( self::DISMISS_SLUG_PENDING_ACTION . '_' . $nonce_key ); ?>
					<button class="button button-link" type="submit"><?php esc_html_e( 'Dismiss', 'rejima-seo' ); ?></button>
				</form>
			</div>
		<?php endforeach;
	}

	public static function dismiss_pending_slug_redirect() {
		self::require_admin_post();
		$source = isset( $_POST['source_path'] ) && is_string( $_POST['source_path'] ) ? self::normalize_path( filter_var( wp_unslash( $_POST['source_path'] ), FILTER_VALIDATE_REGEXP, self::RULE_FILTER ) ) : false;
		if ( ! $source ) { self::redirect_to_page( 'invalid' ); }
		$nonce_key = substr( hash( 'sha256', $source ), 0, 12 );
		check_admin_referer( self::DISMISS_SLUG_PENDING_ACTION . '_' . $nonce_key );
		self::remove_pending_slug_redirect( $source );
		self::redirect_to_page( 'pending_dismissed' );
	}

	// WordPress removes all terms before deleting the row, while its status may still be publish.
	public static function before_delete( $post_id, $post ) {
		self::$deleting[ $post_id ] = true;
		self::maybe_queue_deleted_url( $post_id, $post );
	}

	public static function after_delete( $post_id ) {
		unset( self::$deleting[ $post_id ] );
	}

	public static function maybe_queue_deleted_url( $post_id, $post = null ) {
		if ( ! get_option( 'permalink_structure' ) || ! Rejima_SEO::toolkit_owns_output() ) { return; }
		$post = $post instanceof WP_Post ? $post : get_post( $post_id );
		$was_public = $post instanceof WP_Post && ( 'publish' === $post->post_status || ( 'trash' === $post->post_status && 'publish' === get_post_meta( $post->ID, '_wp_trash_meta_status', true ) ) );
		if ( ! ( $post instanceof WP_Post ) || ! $was_public || ! empty( $post->post_password ) || 'attachment' === $post->post_type ) { return; }
		$post_type = get_post_type_object( $post->post_type );
		if ( ! $post_type || ! $post_type->public || ! is_post_type_viewable( $post_type ) ) { return; }
		// Decide once, when the item goes to the trash. Emptying the trash weeks later must not list it again.
		if ( 'trash' !== $post->post_status ) { update_post_meta( $post->ID, self::HANDLED_META, 1 ); }
		elseif ( get_post_meta( $post->ID, self::HANDLED_META, true ) ) { return; }
		// Shop managers and editors count too. Members who remove their own posts do not, unless the post had replaced a rule. WP-CLI and scheduled trash emptying have no user.
		if ( is_user_logged_in() && ! current_user_can( 'manage_options' ) && ! current_user_can( $post_type->cap->delete_others_posts ?? 'do_not_allow' ) && ! get_post_meta( $post->ID, self::RELEASED_META, true ) ) { return; }
		$source = self::normalize_path( self::public_permalink( $post ) );
		if ( ! $source || '/' === $source ) { return; }
		// A restored post may have been published and deleted again under a different slug.
		self::remove_pending_redirect( 'source_path', $source );
		$live = self::live_page( home_url( $source ) );
		if ( ( $live && $live !== $post->ID ) || self::find_redirect_for_path( $source ) ) { return; }
		$items = self::pending_redirects();
		array_unshift( $items, array( 'post_id' => $post->ID, 'post_type' => $post->post_type, 'source_path' => $source, 'title' => sanitize_text_field( get_the_title( $post ) ) ) );
		self::save_pending_redirects( $items );
	}

	/** The address that visitors knew. WordPress adds "__trashed" to the name of a deleted item, cuts long names to make room and keeps the original name. */
	private static function public_permalink( $post ) {
		$name = static function( $item ) {
			$kept = get_post_meta( $item->ID, '_wp_desired_post_slug', true );
			return $kept ? $kept : preg_replace( '/__trashed(?:-\d+)?$/', '', $item->post_name );
		};
		if ( 'trash' === $post->post_status ) {
			$post = clone $post;
			$post->post_status = 'publish';
			$post->post_name = $name( $post );
		}
		$link = get_permalink( $post );
		// A parent that was deleted first has already changed its name.
		foreach ( array_filter( array_map( 'get_post', get_post_ancestors( $post ) ) ) as $parent ) {
			if ( 'trash' === $parent->post_status ) { $link = str_replace( '/' . $parent->post_name . '/', '/' . $name( $parent ) . '/', $link ); }
		}
		return $link;
	}

	/** One line on the list screen where the items were deleted. It goes away once every suggestion is handled. */
	public static function render_list_screen_notice() {
		$screen = get_current_screen();
		if ( ! $screen || 'edit' !== $screen->base || ! current_user_can( 'manage_options' ) ) { return; }
		$count = count( wp_list_filter( self::pending_redirects(), array( 'post_type' => $screen->post_type ) ) );
		if ( ! $count ) { return; }
		?>
		<div class="notice notice-warning"><p><?php echo esc_html( sprintf(
			/* translators: %s is a number. */
			__( 'Deleted items without a redirect: %s. Visitors and search engines get an error page at their old addresses.', 'rejima-seo' ),
			number_format_i18n( $count )
		) ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=rejima-seo-redirects' ) ); ?>"><?php esc_html_e( 'Open Redirects', 'rejima-seo' ); ?></a></p></div>
		<?php
	}

	public static function render_pending_redirect_notices() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$items = self::pending_redirects();
		if ( ! $items ) { return; }
		$shown = array_slice( $items, 0, 50 );
		$hidden_fields = static function( $source, $status ) {
			printf( '<input type="hidden" name="action" value="%s"><input type="hidden" name="source_path" value="%s"><input type="hidden" name="status_code" value="%s"><input type="hidden" name="preserve_query" value="1"><input type="hidden" name="is_regex" value="0">', esc_attr( self::ADD_ACTION ), esc_attr( self::form_address( $source ) ), esc_attr( (string) $status ) );
			wp_nonce_field( self::ADD_ACTION );
		};
		?>
		<h2><?php esc_html_e( 'Deleted pages without a redirect', 'rejima-seo' ); ?></h2>
		<p><?php esc_html_e( 'Old links and search results still lead to these addresses. Send each one to the closest page, or return 410 Gone if nothing replaces it. Suggestions stay here until you handle them.', 'rejima-seo' ); ?></p>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Deleted page', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Redirect to', 'rejima-seo' ); ?></th></tr></thead><tbody>
		<?php foreach ( $shown as $item ) : $key = hash( 'sha256', $item['source_path'] ); $field_id = 'rejima-seo-pending-target-' . $key; ?>
			<tr>
				<td><strong><?php echo esc_html( $item['title'] ); ?></strong><br><code dir="ltr"><?php echo esc_html( self::readable_path( $item['source_path'] ) ); ?></code></td>
				<td><div style="display:flex;flex-wrap:wrap;gap:8px"><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php $hidden_fields( $item['source_path'], 301 ); ?>
					<label class="screen-reader-text" for="<?php echo esc_attr( $field_id ); ?>"><?php esc_html_e( 'Redirect to', 'rejima-seo' ); ?></label>
					<input id="<?php echo esc_attr( $field_id ); ?>" name="target_path" type="text" dir="ltr" placeholder="/destination/" required>
					<button class="button button-primary" type="submit"><?php esc_html_e( 'Create 301 redirect', 'rejima-seo' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php $hidden_fields( $item['source_path'], 410 ); ?>
					<button class="button" type="submit"><?php esc_html_e( 'Return 410 Gone', 'rejima-seo' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="<?php echo esc_attr( self::DISMISS_PENDING_ACTION ); ?>"><input type="hidden" name="pending_key" value="<?php echo esc_attr( $key ); ?>"><?php wp_nonce_field( self::DISMISS_PENDING_ACTION . '_' . $key ); ?>
					<button class="button button-link" type="submit"><?php esc_html_e( 'Dismiss', 'rejima-seo' ); ?></button>
				</form></div></td>
			</tr>
		<?php endforeach; ?>
		</tbody></table>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><p><?php printf(
				/* translators: %1$s is the number of suggestions shown; %2$s is the total number of suggestions. */
				esc_html__( 'Showing %1$s of %2$s.', 'rejima-seo' ),
				esc_html( number_format_i18n( count( $shown ) ) ),
				esc_html( number_format_i18n( count( $items ) ) )
			); ?>
			<?php if ( count( $items ) > 1 ) : ?><input type="hidden" name="action" value="<?php echo esc_attr( self::DISMISS_PENDING_ACTION ); ?>"><input type="hidden" name="pending_key" value="all"><?php wp_nonce_field( self::DISMISS_PENDING_ACTION . '_all' ); ?><button class="button button-link" type="submit"><?php esc_html_e( 'Dismiss all suggestions', 'rejima-seo' ); ?></button><?php endif; ?></p></form>
		<?php
	}

	public static function dismiss_pending_redirect() {
		self::require_admin_post();
		$key = isset( $_POST['pending_key'] ) && is_string( $_POST['pending_key'] ) ? sanitize_key( wp_unslash( $_POST['pending_key'] ) ) : '';
		check_admin_referer( self::DISMISS_PENDING_ACTION . '_' . $key );
		if ( 'all' === $key ) {
			self::save_pending_redirects( array() );
		} else {
			foreach ( self::pending_redirects() as $item ) {
				if ( hash( 'sha256', $item['source_path'] ) === $key ) {
					self::remove_pending_redirect( 'source_path', $item['source_path'] );
					break;
				}
			}
		}
		self::redirect_to_page( 'pending_dismissed' );
	}

	/** WordPress restores pages as drafts. A suggestion stays until the page is public again. */
	public static function clear_pending_on_restore( $post_id ) {
		delete_post_meta( $post_id, self::HANDLED_META );
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'rejima-seo' ) );
		}

		global $wpdb;
		// Check it like a rule: text sanitization would remove percent-encoded letters from an address copied from the browser.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		$search = isset( $_GET['redirect_search'] ) && is_string( $_GET['redirect_search'] ) ? self::sanitize_rule( filter_var( wp_unslash( $_GET['redirect_search'] ), FILTER_VALIDATE_REGEXP, self::RULE_FILTER ) ) : '';
		$address = preg_match( '~^https?://~i', $search ) ? self::normalize_path( str_replace( ' ', '%20', preg_split( '/[?#]/', $search )[0] ) ) : false;
		$search = self::encode_path( untrailingslashit( $address ? $address : str_replace( ' ', '%20', $search ) ) );
		$status_filter = Rejima_SEO::query_number( 'redirect_status' );
		$valid_statuses = array( 301, 302, 307, 308, 410, 451 );
		if ( ! in_array( $status_filter, $valid_statuses, true ) ) { $status_filter = 0; }
		$current_page = max( 1, Rejima_SEO::query_number( 'redirect_page', 1 ) );
		$per_page = 100;
		$has_search = '' !== $search ? 1 : 0;
		// Addresses are saved percent-encoded. Regular expressions, and targets from older versions, are saved as they were typed.
		$like = $has_search ? '%' . $wpdb->esc_like( $search ) . '%' : '';
		$typed = $has_search ? '%' . $wpdb->esc_like( self::readable_path( $search ) ) . '%' : '';
		$has_status = $status_filter ? 1 : 0;
		$count_key = 'total:' . md5( wp_cache_get_last_changed( self::RULE_CACHE ) . ':' . $status_filter . ':' . $search );
		$total = wp_cache_get( $count_key, self::RULE_CACHE );
		if ( false === $total ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Cached filtered count from the plugin rules table.
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i WHERE ( %d = 0 OR CONCAT( source_path, ' ', target_path ) LIKE %s OR CONCAT( source_path, ' ', target_path ) LIKE %s ) AND ( %d = 0 OR status_code = %d )",
					self::table_name(),
					$has_search,
					$like,
					$typed,
					$has_status,
					$status_filter
				)
			);
			if ( ! $wpdb->last_error ) { wp_cache_set( $count_key, $total, self::RULE_CACHE, MINUTE_IN_SECONDS ); }
		}
		// Fetch hit counters live. A matching request updates these independently of rule changes.
		$total_pages = (int) ceil( $total / $per_page );
		$current_page = min( $current_page, max( 1, $total_pages ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The paged administrator view requires current hit counters from the rules table.
		$redirects = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, source_path, target_path, status_code, auto_created, enabled, preserve_query, is_regex, hits, last_hit FROM %i WHERE ( %d = 0 OR CONCAT( source_path, ' ', target_path ) LIKE %s OR CONCAT( source_path, ' ', target_path ) LIKE %s ) AND ( %d = 0 OR status_code = %d ) ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d",
				self::table_name(),
				$has_search,
				$like,
				$typed,
				$has_status,
				$status_filter,
				$per_page,
				( $current_page - 1 ) * $per_page
			),
			ARRAY_A
		);
		$notice    = Rejima_SEO::query_key( 'rejima_seo_redirect_notice' );
		$report = get_transient( 'rejima_seo_redirect_import_' . get_current_user_id() );

		$yoast_report = get_transient( 'rejima_seo_redirect_yoast_import_' . get_current_user_id() );

		$logging_enabled = (bool) get_option( 'rejima_seo_404_logging_enabled', 0 );
		$slug_prompt_enabled = (bool) get_option( 'rejima_seo_slug_redirect_prompt', 0 );
		$not_found_rows = self::recent_404s();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Redirects', 'rejima-seo' ); ?></h1>
			<?php self::render_pending_redirect_notices(); ?>
			<?php self::render_pending_slug_redirect_notices(); ?>
			<p><?php esc_html_e( 'Create exact or regular-expression redirects for paths on this site. Targets stay on this site. Source query strings are ignored when matching. New rules carry incoming query parameters to the destination. When you add a rule here, you can turn that off. Rules are stored locally and require pretty permalinks.', 'rejima-seo' ); ?></p>
			<?php if ( 'added' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Redirect added.', 'rejima-seo' ); ?></p></div><?php endif; ?>
			<?php if ( 'deleted' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Redirect deleted.', 'rejima-seo' ); ?></p></div><?php endif; ?>
			<?php if ( 'invalid' === $notice ) : ?><div class="notice notice-error"><p><?php esc_html_e( 'Enter valid same-site paths (or a valid anchored regex source), choose a supported status, and use a different source and target. 410 and 451 rules do not need a target.', 'rejima-seo' ); ?></p></div><?php endif; ?>
			<?php if ( 'duplicate' === $notice ) : ?><div class="notice notice-error"><p><?php esc_html_e( 'A redirect for that source path already exists. Delete the old rule before adding another.', 'rejima-seo' ); ?></p></div><?php endif; ?>
			<?php if ( 'bulk_invalid' === $notice ) : ?><div class="notice notice-error"><p><?php esc_html_e( 'Choose a bulk action and select at least one redirect rule.', 'rejima-seo' ); ?></p></div><?php endif; ?>
			<?php if ( 'loop' === $notice ) : ?><div class="notice notice-error"><p><?php esc_html_e( 'That target would create a redirect loop. Choose a different target.', 'rejima-seo' ); ?></p></div><?php endif; ?>
			<?php if ( 'limit' === $notice ) : ?><div class="notice notice-error"><p><?php esc_html_e( 'The limit of 500 enabled regular-expression rules has been reached. Disable one before adding or enabling another.', 'rejima-seo' ); ?></p></div><?php endif; ?>
			<?php if ( 'enabled' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Redirect enabled.', 'rejima-seo' ); ?></p></div><?php endif; ?>
			<?php if ( 'disabled' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Redirect disabled.', 'rejima-seo' ); ?></p></div><?php endif; ?>
			<?php if ( 'bulk_deleted' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php printf(
					/* translators: %d is the number of redirect rules deleted. */
					esc_html__( '%d redirect rules deleted.', 'rejima-seo' ),
					esc_html( (string) ( Rejima_SEO::query_number( 'rejima_seo_redirect_updated' ) ) )
				); ?></p></div><?php endif; ?>
			<?php if ( 'bulk_enabled' === $notice ) : ?><div class="notice notice-info is-dismissible"><p><?php printf(
					/* translators: %1$d is the count enabled; %2$d is the count skipped by limits or loop protection. */
					esc_html__( '%1$d redirect rules enabled. %2$d were skipped because of redirect limits or loop protection.', 'rejima-seo' ),
					esc_html( (string) ( Rejima_SEO::query_number( 'rejima_seo_redirect_updated' ) ) ),
					esc_html( (string) ( Rejima_SEO::query_number( 'rejima_seo_redirect_skipped' ) ) )
				); ?></p></div><?php endif; ?>
			<?php if ( 'bulk_disabled' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php printf(
					/* translators: %d is the number of redirect rules disabled. */
					esc_html__( '%d redirect rules disabled.', 'rejima-seo' ),
					esc_html( (string) ( Rejima_SEO::query_number( 'rejima_seo_redirect_updated' ) ) )
				); ?></p></div><?php endif; ?>
			<?php if ( 'imported' === $notice && is_array( $report ) ) : ?><div class="notice notice-info"><p><?php printf(
					/* translators: %1$d is the count added; %2$d is the count skipped as duplicates; %3$d is the count rejected as invalid. */
					esc_html__( 'Import finished: %1$d added, %2$d skipped, %3$d invalid.', 'rejima-seo' ),
					esc_html( (string) absint( $report['added'] ) ),
					esc_html( (string) absint( $report['skipped'] ) ),
					esc_html( (string) absint( $report['invalid'] ) )
				); ?></p></div><?php endif; ?>
			<?php if ( 'import_error' === $notice ) : ?><div class="notice notice-error"><p><?php esc_html_e( 'The CSV file could not be read. Use the Rejima SEO redirect CSV format and try again.', 'rejima-seo' ); ?></p></div><?php endif; ?>
			<?php if ( 'yoast_imported' === $notice && is_array( $yoast_report ) ) : ?><div class="notice notice-info"><p><?php printf(
					/* translators: %1$d is the count added as disabled rules; %2$d is the duplicate count; %3$d is the invalid rule count. */
					esc_html__( 'Yoast redirect import finished: %1$d added as disabled rules for review, %2$d duplicates skipped, %3$d invalid rules skipped.', 'rejima-seo' ),
					esc_html( (string) absint( $yoast_report['added'] ) ),
					esc_html( (string) absint( $yoast_report['skipped'] ) ),
					esc_html( (string) absint( $yoast_report['invalid'] ) )
				); ?></p></div><?php endif; ?>
			<?php if ( 'yoast_empty' === $notice ) : ?><div class="notice notice-warning inline"><p><?php esc_html_e( 'No supported Yoast redirect data was found in the local options.', 'rejima-seo' ); ?></p></div><?php endif; ?>
			<?php if ( '404_settings_saved' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( '404 logging settings saved.', 'rejima-seo' ); ?></p></div><?php endif; ?>
			<?php if ( '404_log_cleared' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'The 404 log was cleared.', 'rejima-seo' ); ?></p></div><?php endif; ?>
			<?php if ( 'slug_prompt_saved' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Published URL change behavior saved.', 'rejima-seo' ); ?></p></div><?php endif; ?>
			<?php if ( 'pending_dismissed' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'The redirect prompt was dismissed.', 'rejima-seo' ); ?></p></div><?php endif; ?>

			<h2><?php esc_html_e( 'Published URL changes', 'rejima-seo' ); ?></h2>
			<p><?php esc_html_e( 'By default, the plugin creates a 301 redirect automatically when a published post URL changes. Enable this option to ask an administrator to confirm or edit the redirect instead. Unresolved prompts expire after one day. When a page is published at an address that already has an exact redirect, that redirect is removed so the page can open.', 'rejima-seo' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_SLUG_PROMPT_ACTION ); ?>">
				<?php wp_nonce_field( self::SAVE_SLUG_PROMPT_ACTION ); ?>
				<input type="hidden" name="enabled" value="0">
				<label><input type="checkbox" name="enabled" value="1" <?php checked( $slug_prompt_enabled ); ?>> <?php esc_html_e( 'Ask before creating a redirect when a published URL changes', 'rejima-seo' ); ?></label>
				<?php submit_button( __( 'Save URL change setting', 'rejima-seo' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2><?php esc_html_e( '404 log', 'rejima-seo' ); ?></h2>
			<p><?php esc_html_e( 'Logging is off by default. When enabled, the plugin stores up to 500 distinct request paths that returned a 404 and expires each path after 30 days without another hit. It does not store query strings, IP addresses, user agents, or referrers. A request path can still contain personal information, so disclose this feature in your privacy policy when you enable it.', 'rejima-seo' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_404_SETTINGS_ACTION ); ?>">
				<?php wp_nonce_field( self::SAVE_404_SETTINGS_ACTION ); ?>
				<input type="hidden" name="enabled" value="0">
				<label><input type="checkbox" name="enabled" value="1" <?php checked( $logging_enabled ); ?>> <?php esc_html_e( 'Enable local 404 path logging', 'rejima-seo' ); ?></label>
				<?php submit_button( __( 'Save logging setting', 'rejima-seo' ), 'secondary', 'submit', false ); ?>
			</form>
			<?php if ( ! $logging_enabled ) : ?>
				<p class="description"><?php esc_html_e( 'Logging is currently disabled. Previously recorded paths remain available here until they expire or you clear them.', 'rejima-seo' ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $not_found_rows ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::CLEAR_404_LOG_ACTION ); ?>">
					<?php wp_nonce_field( self::CLEAR_404_LOG_ACTION ); ?>
					<?php submit_button( __( 'Clear 404 log', 'rejima-seo' ), 'delete', 'submit', false ); ?>
				</form>
					<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Request path', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Hits', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'First seen (UTC)', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Last seen (UTC)', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Create redirect', 'rejima-seo' ); ?></th></tr></thead><tbody>
					<?php foreach ( $not_found_rows as $row ) : ?>
						<tr><td><code dir="ltr"><?php echo esc_html( str_replace( '&', '&amp;', self::readable_path( $row['request_path'] ) ) ); ?></code></td><td><?php echo esc_html( number_format_i18n( (int) $row['hits'] ) ); ?></td><td><?php echo esc_html( $row['first_seen'] ); ?></td><td><?php echo esc_html( $row['last_seen'] ); ?></td><td><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="<?php echo esc_attr( self::ADD_ACTION ); ?>"><input type="hidden" name="source_path" value="<?php echo esc_attr( self::form_address( $row['request_path'] ) ); ?>"><input type="hidden" name="status_code" value="301"><input type="hidden" name="preserve_query" value="1"><input type="hidden" name="is_regex" value="0"><?php wp_nonce_field( self::ADD_ACTION ); ?><label class="screen-reader-text" for="rejima-seo-404-target-<?php echo esc_attr( substr( hash( 'sha256', $row['request_path'] ), 0, 12 ) ); ?>"><?php esc_html_e( 'Destination path', 'rejima-seo' ); ?></label><input id="rejima-seo-404-target-<?php echo esc_attr( substr( hash( 'sha256', $row['request_path'] ), 0, 12 ) ); ?>" name="target_path" type="text" dir="ltr" placeholder="/destination/" required><button class="button button-secondary" type="submit"><?php esc_html_e( 'Add 301', 'rejima-seo' ); ?></button></form></td></tr>
					<?php endforeach; ?>
					</tbody></table>
					<p class="description"><?php printf(
					/* translators: %d is the number of recently seen 404 paths displayed. */
					esc_html__( 'Showing the %d most recently seen paths. Entries expire after 30 days without another hit, and the log retains at most 500 distinct paths.', 'rejima-seo' ),
					esc_html( (string) count( $not_found_rows ) )
				); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'No 404 paths have been recorded.', 'rejima-seo' ); ?></p>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Add a redirect', 'rejima-seo' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ADD_ACTION ); ?>">
				<?php wp_nonce_field( self::ADD_ACTION ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="rejima-seo-redirect-source"><?php esc_html_e( 'Source path', 'rejima-seo' ); ?></label></th><td><input class="regular-text" id="rejima-seo-redirect-source" name="source_path" type="text" dir="ltr" placeholder="/old-page/" required><p class="description"><?php esc_html_e( 'Use a path on this site, such as /old-page/. Do not include a query string.', 'rejima-seo' ); ?></p></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Match type', 'rejima-seo' ); ?></th><td><input type="hidden" name="is_regex" value="0"><label><input type="checkbox" name="is_regex" value="1"> <?php esc_html_e( 'Treat the source as a regular expression', 'rejima-seo' ); ?></label><p class="description"><?php esc_html_e( 'Regex sources must begin with ^ and end with $. Use $1, $2, and so on in the target to reuse capture groups. Keep expressions specific; evaluation has match and depth limits. Up to 500 enabled regex rules are allowed.', 'rejima-seo' ); ?></p></td></tr>
					<tr><th scope="row"><label for="rejima-seo-redirect-target"><?php esc_html_e( 'Target path', 'rejima-seo' ); ?></label></th><td><input class="regular-text" id="rejima-seo-redirect-target" name="target_path" type="text" dir="ltr" placeholder="/new-page/"><p class="description"><?php esc_html_e( 'Required for 301, 302, 307, and 308. Leave blank for 410 or 451.', 'rejima-seo' ); ?></p></td></tr>
				<tr><th scope="row"><label for="rejima-seo-redirect-status"><?php esc_html_e( 'Response', 'rejima-seo' ); ?></label></th><td><select id="rejima-seo-redirect-status" name="status_code"><option value="301">301 — <?php esc_html_e( 'Permanent', 'rejima-seo' ); ?></option><option value="302">302 — <?php esc_html_e( 'Temporary', 'rejima-seo' ); ?></option><option value="307">307 — <?php esc_html_e( 'Temporary, preserve method', 'rejima-seo' ); ?></option><option value="308">308 — <?php esc_html_e( 'Permanent, preserve method', 'rejima-seo' ); ?></option><option value="410">410 — <?php esc_html_e( 'Gone', 'rejima-seo' ); ?></option><option value="451">451 — <?php esc_html_e( 'Unavailable for legal reasons', 'rejima-seo' ); ?></option></select></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Query parameters', 'rejima-seo' ); ?></th><td><input type="hidden" name="preserve_query" value="0"><label><input type="checkbox" name="preserve_query" value="1" checked> <?php esc_html_e( 'Carry incoming query parameters to the destination URL', 'rejima-seo' ); ?></label><p class="description"><?php esc_html_e( 'On by default, so campaign and price comparison labels reach the new page. This applies only to redirect responses, not 410 or 451 rules.', 'rejima-seo' ); ?></p></td></tr>
				</table>
				<?php submit_button( __( 'Add redirect', 'rejima-seo' ) ); ?>
			</form>

			<h2><?php esc_html_e( 'Current rules', 'rejima-seo' ); ?></h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="search-form">
				<input type="hidden" name="page" value="rejima-seo-redirects">
				<label class="screen-reader-text" for="rejima-seo-redirect-search"><?php esc_html_e( 'Search redirect paths', 'rejima-seo' ); ?></label>
				<input type="search" id="rejima-seo-redirect-search" name="redirect_search" value="<?php echo esc_attr( self::readable_path( $search ) ); ?>" placeholder="<?php esc_attr_e( 'Search paths', 'rejima-seo' ); ?>">
				<label class="screen-reader-text" for="rejima-seo-redirect-status-filter"><?php esc_html_e( 'Filter by response', 'rejima-seo' ); ?></label>
				<select id="rejima-seo-redirect-status-filter" name="redirect_status"><option value="0"><?php esc_html_e( 'All responses', 'rejima-seo' ); ?></option><?php foreach ( $valid_statuses as $filter_status ) : ?><option value="<?php echo esc_attr( (string) $filter_status ); ?>" <?php selected( $status_filter, $filter_status ); ?>><?php echo esc_html( (string) $filter_status ); ?></option><?php endforeach; ?></select>
				<?php submit_button( __( 'Filter', 'rejima-seo' ), 'secondary', 'submit', false ); ?>
			</form>
			<?php if ( empty( $redirects ) ) : ?>
				<p><?php esc_html_e( 'No redirect rules yet.', 'rejima-seo' ); ?></p>
			<?php else : ?>
				<form id="rejima-seo-bulk-redirects" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::BULK_ACTION ); ?>">
					<?php wp_nonce_field( self::BULK_ACTION ); ?>
					<label for="rejima-seo-redirect-bulk-action"><?php esc_html_e( 'With selected rules', 'rejima-seo' ); ?></label>
					<select id="rejima-seo-redirect-bulk-action" name="bulk_action"><option value=""><?php esc_html_e( 'Choose an action', 'rejima-seo' ); ?></option><option value="enable"><?php esc_html_e( 'Enable', 'rejima-seo' ); ?></option><option value="disable"><?php esc_html_e( 'Disable', 'rejima-seo' ); ?></option><option value="delete"><?php esc_html_e( 'Delete', 'rejima-seo' ); ?></option></select>
					<?php submit_button( __( 'Apply', 'rejima-seo' ), 'secondary', 'submit', false ); ?>
				</form>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Select', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Source', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Target', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Response', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Rule type', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Query parameters', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Hits', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Last hit (UTC)', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Action', 'rejima-seo' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $redirects as $redirect ) : ?>
						<tr>
							<td><input type="checkbox" form="rejima-seo-bulk-redirects" name="redirect_ids[]" value="<?php echo esc_attr( (string) $redirect['id'] ); ?>" aria-label="<?php echo esc_attr(
								sprintf(
									/* translators: %s is the redirect source path. */
									__( 'Select redirect from %s', 'rejima-seo' ),
									self::readable_path( $redirect['source_path'] )
								)
							); ?>"></td>
							<td><code dir="ltr"><?php echo esc_html( str_replace( '&', '&amp;', self::readable_path( $redirect['source_path'] ) ) ); ?></code></td>
							<td><?php echo '' === $redirect['target_path'] ? '&mdash;' : '<code dir="ltr">' . esc_html( self::readable_path( $redirect['target_path'] ) ) . '</code>'; // Escaped path; em dash is static. ?></td>
							<td><?php echo esc_html( (string) $redirect['status_code'] ); ?><?php if ( ! $redirect['enabled'] ) : ?> <span class="description"><?php esc_html_e( '(disabled)', 'rejima-seo' ); ?></span><?php endif; ?></td>
							<td><?php echo ! empty( $redirect['is_regex'] ) ? esc_html__( 'Regular expression', 'rejima-seo' ) : ( $redirect['auto_created'] ? esc_html__( 'Automatic', 'rejima-seo' ) : esc_html__( 'Exact match', 'rejima-seo' ) ); ?></td>
							<td><?php echo ! empty( $redirect['preserve_query'] ) ? esc_html__( 'Preserve', 'rejima-seo' ) : esc_html__( 'Drop', 'rejima-seo' ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $redirect['hits'] ) ); ?></td>
							<td><?php echo $redirect['last_hit'] ? esc_html( $redirect['last_hit'] ) : '&mdash;'; // Timestamp escaped; em dash is static. ?></td>
							<td><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="<?php echo esc_attr( self::TOGGLE_ACTION ); ?>"><input type="hidden" name="redirect_id" value="<?php echo esc_attr( (string) $redirect['id'] ); ?>"><?php wp_nonce_field( self::TOGGLE_ACTION . '_' . (int) $redirect['id'] ); ?><button class="button button-secondary" type="submit"><?php echo $redirect['enabled'] ? esc_html__( 'Disable', 'rejima-seo' ) : esc_html__( 'Enable', 'rejima-seo' ); ?></button></form><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="<?php echo esc_attr( self::DELETE_ACTION ); ?>"><input type="hidden" name="redirect_id" value="<?php echo esc_attr( (string) $redirect['id'] ); ?>"><?php wp_nonce_field( self::DELETE_ACTION . '_' . (int) $redirect['id'] ); ?><button class="button button-link-delete" type="submit"><?php esc_html_e( 'Delete', 'rejima-seo' ); ?></button></form></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php printf(
					/* translators: %1$d is the number of rules shown; %2$d is the total number of matching rules. */
					esc_html__( 'Showing %1$d of %2$d rules. Redirects are checked on front-end requests only.', 'rejima-seo' ),
					esc_html( (string) count( $redirects ) ),
					esc_html( (string) absint( $total ) )
				); ?></p>
				<?php if ( $total_pages > 1 ) : ?><p class="tablenav-pages"><?php if ( $current_page > 1 ) : ?><a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'rejima-seo-redirects', 'redirect_search' => rawurlencode( $search ), 'redirect_status' => $status_filter, 'redirect_page' => $current_page - 1 ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Previous', 'rejima-seo' ); ?></a><?php endif; ?> <span><?php printf(
							/* translators: %1$d is the current results page; %2$d is the total number of results pages. */
							esc_html__( 'Page %1$d of %2$d', 'rejima-seo' ),
							esc_html( (string) absint( $current_page ) ),
							esc_html( (string) absint( $total_pages ) )
						); ?></span> <?php if ( $current_page < $total_pages ) : ?><a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'rejima-seo-redirects', 'redirect_search' => rawurlencode( $search ), 'redirect_status' => $status_filter, 'redirect_page' => $current_page + 1 ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Next', 'rejima-seo' ); ?></a><?php endif; ?></p><?php endif; ?>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Import and export', 'rejima-seo' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:12px">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::EXPORT_ACTION ); ?>">
				<?php wp_nonce_field( self::EXPORT_ACTION ); ?>
				<?php submit_button( __( 'Download CSV', 'rejima-seo' ), 'secondary', 'submit', false ); ?>
			</form>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::IMPORT_ACTION ); ?>">
				<?php wp_nonce_field( self::IMPORT_ACTION ); ?>
				<input type="file" name="redirect_csv" accept=".csv,text/csv" required>
				<?php submit_button( __( 'Import CSV', 'rejima-seo' ), 'secondary', 'submit', false ); ?>
				<p class="description"><?php esc_html_e( 'Imports up to 1,000 rules from a CSV exported here (maximum file size 1 MB). Older CSV files without regex columns remain supported. Existing source rules are skipped; no more than 500 regex rules can be enabled.', 'rejima-seo' ); ?></p>
			</form>
			<h3><?php esc_html_e( 'Import Yoast SEO Premium redirects', 'rejima-seo' ); ?></h3>
			<p><?php esc_html_e( 'Read the local Yoast redirect options and copy up to 5,000 supported same-site rules into Rejima SEO as disabled rules. Review them before enabling. The import leaves Yoast data unchanged; source query matching and unsupported rule formats are skipped.', 'rejima-seo' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::YOAST_IMPORT_ACTION ); ?>">
				<?php wp_nonce_field( self::YOAST_IMPORT_ACTION ); ?>
				<?php submit_button( __( 'Import Yoast redirects as disabled', 'rejima-seo' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	public static function add_redirect() {
		self::require_admin_post();
		$replace_id = isset( $_POST['replace_disabled'] ) && is_scalar( $_POST['replace_disabled'] ) ? absint( wp_unslash( $_POST['replace_disabled'] ) ) : 0;
		check_admin_referer( $replace_id ? self::ADD_ACTION . '_' . $replace_id : self::ADD_ACTION );
		$source_value = isset( $_POST['source_path'] ) && is_string( $_POST['source_path'] ) ? self::sanitize_rule( filter_var( wp_unslash( $_POST['source_path'] ), FILTER_VALIDATE_REGEXP, self::RULE_FILTER ) ) : '';
		$target_value = isset( $_POST['target_path'] ) && is_string( $_POST['target_path'] ) ? self::sanitize_rule( filter_var( wp_unslash( $_POST['target_path'] ), FILTER_VALIDATE_REGEXP, self::RULE_FILTER ) ) : '';
		$status_value = isset( $_POST['status_code'] ) && is_scalar( $_POST['status_code'] ) ? absint( wp_unslash( $_POST['status_code'] ) ) : 0;
		$preserve_query = isset( $_POST['preserve_query'] ) && is_scalar( $_POST['preserve_query'] ) && '1' === sanitize_key( wp_unslash( $_POST['preserve_query'] ) );
		$is_regex = isset( $_POST['is_regex'] ) && is_scalar( $_POST['is_regex'] ) && '1' === sanitize_key( wp_unslash( $_POST['is_regex'] ) );
		if ( $replace_id && ( $is_regex || 301 !== $status_value || ! in_array( self::normalize_path( $source_value ), wp_list_pluck( self::pending_slug_redirects(), 'source_path' ), true ) ) ) {
			self::redirect_to_page( 'invalid' );
		}
		$result = self::store_redirect( $source_value, $target_value, $status_value, false, true, $preserve_query, $is_regex, $replace_id );
		self::redirect_to_page( 'added' === $result ? 'added' : ( 'loop' === $result ? 'loop' : ( 'limit' === $result ? 'limit' : ( 'duplicate' === $result ? 'duplicate' : 'invalid' ) ) ) );
	}

	private static function store_redirect( $source_value, $target_value, $status, $auto_created, $enabled = true, $preserve_query = false, $is_regex = false, $replace_id = 0 ) {
		$source = $is_regex ? self::normalize_regex( $source_value ) : self::normalize_path( $source_value );
		$target = self::normalize_path( $target_value );
		if ( ! $source || ! in_array( (int) $status, array( 301, 302, 307, 308, 410, 451 ), true ) ) { return 'invalid'; }
		$status = (int) $status;
		if ( in_array( $status, array( 410, 451 ), true ) ) { $target = ''; $preserve_query = false; }
		elseif ( ! $target || $source === $target ) { return 'invalid'; }
		if ( ! $is_regex && $enabled && $target && self::would_loop( $source, $target ) ) { return 'loop'; }
		// Keep the final slash as entered. WordPress would otherwise add it with a second redirect.
		if ( $target && '/' !== $target && '/' === substr( rtrim( $target_value ), -1 ) && strlen( $target ) < 2048 ) { $target .= '/'; }

		global $wpdb;
		if ( $is_regex && $enabled && count( self::regex_rules() ) >= self::MAX_ENABLED_REGEX_RULES ) { return 'limit'; }
		$now = current_time( 'mysql', true );
		$hash = $is_regex ? hash( 'sha256', 'regex:' . $source ) : hash( 'sha256', $source );
		$data = array( 'source_hash' => $hash, 'source_path' => $source, 'target_path' => $target, 'status_code' => $status, 'enabled' => $enabled ? 1 : 0, 'auto_created' => $auto_created ? 1 : 0, 'preserve_query' => $preserve_query ? 1 : 0, 'is_regex' => $is_regex ? 1 : 0, 'created_at' => $now, 'updated_at' => $now );
		$formats = array( '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s' );
		if ( $replace_id ) {
			// A stale prompt must never replace a newly enabled or recreated rule.
			$where = array( 'id' => $replace_id, 'source_hash' => $hash, 'is_regex' => 0, 'enabled' => 0 );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Replace the disabled rule atomically after validation.
			$saved = $wpdb->update( self::table_name(), $data + array( 'hits' => 0, 'last_hit' => null ), $where, array_merge( $formats, array( '%d', '%s' ) ), array( '%d', '%s', '%d', '%d' ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The unique source hash enforces duplicate protection in the plugin table.
			$saved = $wpdb->insert( self::table_name(), $data, $formats );
		}
		if ( ! $saved ) { return 'duplicate'; }
		wp_cache_delete( 'last_changed', self::RULE_CACHE );
		if ( $enabled ) { self::remove_pending_redirect( 'source_path', $source, $is_regex ); }
		if ( ! $is_regex ) { self::remove_pending_slug_redirect( $source ); }
		return 'added';
	}

	public static function export_redirects() {
		self::require_admin_post();
		check_admin_referer( self::EXPORT_ACTION );
		global $wpdb;
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="rejima-seo-redirects.csv"' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- php://output is the CSV download response stream.
		$output = fopen( 'php://output', 'w' );
		fputcsv( $output, array( 'source_path', 'target_path', 'status_code', 'enabled', 'preserve_query', 'is_regex' ), ',', '"', '' );
		$offset = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Stream a current administrator export in bounded batches without retaining every rule.
			$redirects = $wpdb->get_results( $wpdb->prepare( 'SELECT source_path, target_path, status_code, enabled, preserve_query, is_regex FROM %i ORDER BY id ASC LIMIT %d OFFSET %d', self::table_name(), 500, $offset ), ARRAY_A );
			foreach ( $redirects as $redirect ) { fputcsv( $output, array( $redirect['source_path'], $redirect['target_path'], (int) $redirect['status_code'], (int) $redirect['enabled'], (int) $redirect['preserve_query'], (int) $redirect['is_regex'] ), ',', '"', '' ); }
			$offset += count( $redirects );
		} while ( count( $redirects ) === 500 );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the php://output CSV response stream.
		fclose( $output );
		exit;
	}

	public static function import_redirects() {
		self::require_admin_post();
		check_admin_referer( self::IMPORT_ACTION );
		if ( ! isset( $_FILES['redirect_csv'] ) || ! is_array( $_FILES['redirect_csv'] ) || ! isset( $_FILES['redirect_csv']['error'], $_FILES['redirect_csv']['size'], $_FILES['redirect_csv']['tmp_name'] ) || ! is_string( $_FILES['redirect_csv']['tmp_name'] ) || UPLOAD_ERR_OK !== $_FILES['redirect_csv']['error'] || ! is_int( $_FILES['redirect_csv']['size'] ) || $_FILES['redirect_csv']['size'] > 1048576 || $_FILES['redirect_csv']['size'] < 1 ) {
			self::redirect_to_page( 'import_error' );
		}

		// Use the original PHP path exactly as issued. Reject unexpected bytes instead of rewriting a filename.
		$tmp = filter_var( $_FILES['redirect_csv']['tmp_name'], FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[^\x00-\x1f\x7f]+$/D' ) ) );
		if ( false === $tmp || ! is_uploaded_file( $tmp ) ) { self::redirect_to_page( 'import_error' ); }
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reads the temporary file from a verified WordPress upload.
		$handle = fopen( $tmp, 'rb' );
		if ( false === $handle ) { self::redirect_to_page( 'import_error' ); }
		$headers = fgetcsv( $handle, 0, ',', '"', '' );
		if ( ! is_array( $headers ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the verified uploaded CSV after a parse error.
			fclose( $handle );
			self::redirect_to_page( 'import_error' );
		}
		$headers[0] = isset( $headers[0] ) ? preg_replace( '/^\xEF\xBB\xBF/', '', $headers[0] ) : '';
		$columns = array_flip( array_map( 'sanitize_key', $headers ) );
		if ( ! isset( $columns['source_path'], $columns['target_path'], $columns['status_code'] ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the verified uploaded CSV after a header validation failure.
			fclose( $handle );
			self::redirect_to_page( 'import_error' );
		}

		$report = array( 'added' => 0, 'skipped' => 0, 'invalid' => 0 );
		$row_count = 0;
		while ( $row_count < 1000 && ( $row = fgetcsv( $handle, 0, ',', '"', '' ) ) !== false ) {
			++$row_count;
			$source_value = $row[ $columns['source_path'] ] ?? '';
			$target_value = $row[ $columns['target_path'] ] ?? '';
			$source = is_scalar( $source_value ) ? (string) $source_value : '';
			$target = is_scalar( $target_value ) ? (string) $target_value : '';
			$status = isset( $row[ $columns['status_code'] ] ) ? absint( $row[ $columns['status_code'] ] ) : 0;
			$enabled_value = isset( $columns['enabled'], $row[ $columns['enabled'] ] ) ? $row[ $columns['enabled'] ] : '1';
			$enabled = is_scalar( $enabled_value ) && in_array( strtolower( trim( (string) $enabled_value ) ), array( '1', 'true', 'yes', 'on' ), true );
			$preserve_value = isset( $columns['preserve_query'], $row[ $columns['preserve_query'] ] ) ? $row[ $columns['preserve_query'] ] : '0';
			$preserve_query = is_scalar( $preserve_value ) && in_array( strtolower( trim( (string) $preserve_value ) ), array( '1', 'true', 'yes', 'on' ), true );
			$regex_value = isset( $columns['is_regex'], $row[ $columns['is_regex'] ] ) ? $row[ $columns['is_regex'] ] : '0';
			$is_regex = is_scalar( $regex_value ) && in_array( strtolower( trim( (string) $regex_value ) ), array( '1', 'true', 'yes', 'on' ), true );
			$result = self::store_redirect( $source, $target, $status, false, $enabled, $preserve_query, $is_regex );
			if ( 'added' === $result ) { ++$report['added']; }
			elseif ( 'duplicate' === $result ) { ++$report['skipped']; }
			else { ++$report['invalid']; }
		}
		if ( $row_count >= 1000 && false !== fgetcsv( $handle, 0, ',', '"', '' ) ) { ++$report['invalid']; }
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the verified uploaded CSV stream.
		fclose( $handle );
		set_transient( 'rejima_seo_redirect_import_' . get_current_user_id(), $report, MINUTE_IN_SECONDS );
		self::redirect_to_page( 'imported' );
	}

	public static function import_yoast_redirects() {
		self::require_admin_post();
		check_admin_referer( self::YOAST_IMPORT_ACTION );
		$report = array( 'added' => 0, 'skipped' => 0, 'invalid' => 0 );
		$sources = array(
			'base' => get_option( 'wpseo-premium-redirects-base', array() ),
			'plain' => get_option( 'wpseo-premium-redirects-export-plain', array() ),
			'regex' => get_option( 'wpseo-premium-redirects-export-regex', array() ),
		);
		$processed = 0;
		foreach ( $sources as $source_format => $entries ) {
			if ( ! is_array( $entries ) ) { continue; }
			foreach ( $entries as $key => $entry ) {
				if ( $processed >= 5000 ) { break 2; }
				++$processed;
				$row = is_object( $entry ) ? get_object_vars( $entry ) : ( is_array( $entry ) ? $entry : array() );
				$origin_value = isset( $row['origin'] ) && is_scalar( $row['origin'] ) ? $row['origin'] : ( is_scalar( $key ) && ! is_numeric( $key ) ? $key : '' );
				$target_value = isset( $row['url'] ) && is_scalar( $row['url'] ) ? $row['url'] : ( isset( $row['target'] ) && is_scalar( $row['target'] ) ? $row['target'] : ( is_scalar( $entry ) ? $entry : '' ) );
				$status_value = isset( $row['type'] ) && is_scalar( $row['type'] ) ? $row['type'] : ( isset( $row['status_code'] ) && is_scalar( $row['status_code'] ) ? $row['status_code'] : 301 );
				$format_value = isset( $row['format'] ) && is_scalar( $row['format'] ) ? strtolower( (string) $row['format'] ) : '';
				$is_regex = 'regex' === $source_format || 'regex' === $format_value;
				if ( $format_value && ! in_array( $format_value, array( 'plain', 'regex' ), true ) ) { ++$report['invalid']; continue; }
				if ( ! is_scalar( $origin_value ) || ! is_scalar( $target_value ) || ! is_scalar( $status_value ) ) { ++$report['invalid']; continue; }
				$source = $is_regex ? self::normalize_regex( (string) $origin_value ) : self::normalize_path( (string) $origin_value );
				$target = self::normalize_path( (string) $target_value );
				if ( ! $source || ( '' !== (string) $target_value && ! $target ) ) { ++$report['invalid']; continue; }
				$status = absint( $status_value );
				if ( ! $status ) { $status = 301; }
				$result = self::store_redirect( (string) $origin_value, (string) $target_value, $status, false, false, true, $is_regex );
				if ( 'added' === $result ) { ++$report['added']; }
				elseif ( 'duplicate' === $result ) { ++$report['skipped']; }
				else { ++$report['invalid']; }
			}
		}
		if ( 0 === $processed ) { self::redirect_to_page( 'yoast_empty' ); }
		set_transient( 'rejima_seo_redirect_yoast_import_' . get_current_user_id(), $report, MINUTE_IN_SECONDS );
		self::redirect_to_page( 'yoast_imported' );
	}

	public static function delete_redirect() {
		$id = isset( $_POST['redirect_id'] ) && is_scalar( $_POST['redirect_id'] ) ? absint( wp_unslash( $_POST['redirect_id'] ) ) : 0;
		self::require_admin_post();
		check_admin_referer( self::DELETE_ACTION . '_' . $id );
		if ( ! $id ) {
			self::redirect_to_page( 'invalid' );
		}

		self::delete_rule( $id );
		self::redirect_to_page( 'deleted' );
	}

	public static function toggle_redirect() {
		$id = isset( $_POST['redirect_id'] ) && is_scalar( $_POST['redirect_id'] ) ? absint( wp_unslash( $_POST['redirect_id'] ) ) : 0;
		self::require_admin_post();
		check_admin_referer( self::TOGGLE_ACTION . '_' . $id );
		if ( ! $id ) { self::redirect_to_page( 'invalid' ); }

		self::redirect_to_page( self::change_rule( $id ) );
	}

	private static function delete_rule( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Delete a single custom rule, then invalidate the lookup generation.
		$deleted = $wpdb->delete( self::table_name(), array( 'id' => $id ), array( '%d' ) );
		if ( $deleted ) { wp_cache_delete( 'last_changed', self::RULE_CACHE ); }
		return $deleted;
	}

	/** Each enabled rule must be visible to the next loop check in a bulk operation. */
	private static function change_rule( $id, $enable = null ) {
		global $wpdb;
		$table = self::table_name();
		if ( false !== $enable ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current state immediately before the conditional toggle write.
			$rule = $wpdb->get_row( $wpdb->prepare( 'SELECT source_path, target_path, enabled, is_regex FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
			if ( ! $rule ) { return 'invalid'; }
			if ( null === $enable ) { $enable = ! (int) $rule['enabled']; }
			if ( $enable && $rule['enabled'] ) { return 'unchanged'; }
			if ( $enable && $rule['is_regex'] && count( self::regex_rules() ) >= self::MAX_ENABLED_REGEX_RULES ) { return 'limit'; }
			if ( $enable && ! $rule['is_regex'] && $rule['target_path'] && self::would_loop( $rule['source_path'], self::normalize_path( $rule['target_path'], false ) ) ) { return 'loop'; }
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Compare the previous state when updating the plugin rule to avoid concurrent toggles.
		$result = $wpdb->update( $table, array( 'enabled' => $enable ? 1 : 0, 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $id, 'enabled' => $enable ? 0 : 1 ), array( '%d', '%s' ), array( '%d', '%d' ) );
		if ( ! $result ) { return 'invalid'; }
		wp_cache_delete( 'last_changed', self::RULE_CACHE );
		if ( $enable ) { self::remove_pending_redirect( 'source_path', $rule['source_path'], (bool) $rule['is_regex'] ); }
		return $enable ? 'enabled' : 'disabled';
	}

	public static function bulk_redirects() {
		self::require_admin_post();
		check_admin_referer( self::BULK_ACTION );
		$action = isset( $_POST['bulk_action'] ) && is_scalar( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$raw_ids = isset( $_POST['redirect_ids'] ) && is_array( $_POST['redirect_ids'] ) ? array_filter( map_deep( wp_unslash( $_POST['redirect_ids'] ), 'absint' ), 'is_int' ) : array();
		$ids = array_values( array_unique( array_filter( $raw_ids ) ) );
		$ids = array_slice( $ids, 0, 100 );
		if ( ! in_array( $action, array( 'enable', 'disable', 'delete' ), true ) || ! $ids ) { self::redirect_to_page( 'bulk_invalid' ); }

		$updated = 0;
		$skipped = 0;
		foreach ( $ids as $id ) {
			if ( 'delete' === $action ) {
				if ( self::delete_rule( $id ) ) { ++$updated; }
				continue;
			}
			$result = self::change_rule( $id, 'enable' === $action );
			if ( in_array( $result, array( 'enabled', 'disabled' ), true ) ) { ++$updated; }
			elseif ( 'unchanged' !== $result ) { ++$skipped; }
		}
		$notices = array( 'delete' => 'bulk_deleted', 'disable' => 'bulk_disabled', 'enable' => 'bulk_enabled' );
		self::redirect_to_page( $notices[ $action ], array( 'rejima_seo_redirect_updated' => $updated, 'rejima_seo_redirect_skipped' => $skipped ) );
	}

	public static function save_404_settings() {
		self::require_admin_post();
		check_admin_referer( self::SAVE_404_SETTINGS_ACTION );
		$enabled = isset( $_POST['enabled'] ) && is_scalar( $_POST['enabled'] ) && '1' === sanitize_key( wp_unslash( $_POST['enabled'] ) );
		update_option( 'rejima_seo_404_logging_enabled', $enabled ? 1 : 0, false );
		if ( $enabled ) { self::ensure_cleanup_schedule(); }
		if ( ! $enabled && ! self::recent_404s() ) { wp_clear_scheduled_hook( 'rejima_seo_cleanup_404_log' ); }
		self::redirect_to_page( '404_settings_saved' );
	}

	public static function ensure_cleanup_schedule() {
		if ( get_option( 'rejima_seo_404_logging_enabled', 0 ) && ! wp_next_scheduled( 'rejima_seo_cleanup_404_log' ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'rejima_seo_cleanup_404_log' ); }
	}

	public static function deactivate_cleanup() {
		wp_clear_scheduled_hook( 'rejima_seo_cleanup_404_log' );
	}

	public static function clear_404_log() {
		self::require_admin_post();
		check_admin_referer( self::CLEAR_404_LOG_ACTION );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Administrator requested removal of every entry in the private log.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::not_found_table_name() ) );
		wp_cache_delete( 'recent', self::LOG_CACHE );
		if ( ! get_option( 'rejima_seo_404_logging_enabled', 0 ) ) { wp_clear_scheduled_hook( 'rejima_seo_cleanup_404_log' ); }
		self::redirect_to_page( '404_log_cleared' );
	}

	private static function recent_404s() {
		global $wpdb;
		$rows = wp_cache_get( 'recent', self::LOG_CACHE );
		if ( false === $rows ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Cached bounded view of the plugin log, invalidated on writes.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT request_path, hits, first_seen, last_seen FROM %i ORDER BY last_seen DESC, id DESC LIMIT 100', self::not_found_table_name() ), ARRAY_A );
			if ( ! $wpdb->last_error ) { wp_cache_set( 'recent', $rows, self::LOG_CACHE, MINUTE_IN_SECONDS ); }
		}
		return $rows;
	}

	public static function cleanup_expired_not_found_log() {
		self::cleanup_not_found_log();
		if ( ! get_option( 'rejima_seo_404_logging_enabled', 0 ) && ! self::recent_404s() ) { wp_clear_scheduled_hook( 'rejima_seo_cleanup_404_log' ); }
	}

	public static function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) || ! get_option( 'rejima_seo_404_logging_enabled', 0 ) ) { return; }
		$content = '<p>' . esc_html__( 'Rejima SEO can optionally log paths that return a 404 response. When enabled, it stores up to 500 distinct request paths and hit counts locally. A path expires 30 days after its last hit. It does not store query strings, IP addresses, user agents, or referrers. Request paths may contain personal information. Site administrators can view and clear the log under Rejima SEO → Redirects.', 'rejima-seo' ) . '</p>';
		wp_add_privacy_policy_content( __( 'Rejima SEO', 'rejima-seo' ), $content );
	}

	private static function cleanup_not_found_log() {
		if ( get_transient( 'rejima_seo_404_log_cleanup' ) ) { return; }
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::NOT_FOUND_RETENTION_DAYS * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Delete expired private log rows in one statement.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_seen < %s', self::not_found_table_name(), $cutoff ) );
		wp_cache_delete( 'recent', self::LOG_CACHE );
		set_transient( 'rejima_seo_404_log_cleanup', 1, DAY_IN_SECONDS );
	}

	private static function log_not_found_path() {
		if ( ! get_option( 'rejima_seo_404_logging_enabled', 0 ) || ! get_option( 'permalink_structure' ) || ! is_404() ) { return; }
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) { return; }
		$path = self::normalize_path( self::request_path() );
		if ( ! $path || '/' === $path ) { return; }

		self::cleanup_not_found_log();
		global $wpdb;
		$table = self::not_found_table_name();
		$hash = hash( 'sha256', $path );
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Atomic upsert preserves concurrent hit counts in the plugin log.
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (path_hash, request_path, hits, first_seen, last_seen) VALUES (%s, %s, 1, %s, %s) ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = %s', $table, $hash, $path, $now, $now, $now ) );
		$inserted = 1 === $wpdb->rows_affected;
		// An existing path only updates its hit count and cannot increase the row count.
		if ( ! $inserted ) {
			wp_cache_delete( 'recent', self::LOG_CACHE );
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Check the live retention limit only after a new distinct path was inserted.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		$overflow = max( 0, $count - self::MAX_404_PATHS );
		if ( $overflow ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Remove the oldest surplus log records after insertion.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i ORDER BY last_seen ASC, id ASC LIMIT %d', $table, $overflow ) );
		}
		wp_cache_delete( 'recent', self::LOG_CACHE );
	}

	private static function require_admin_post() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'rejima-seo' ) );
		}
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || ! is_string( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) { wp_die( esc_html__( 'A POST request is required.', 'rejima-seo' ) ); }
	}

	private static function redirect_to_page( $notice, $extra_args = array() ) {
		$args = array_merge( array( 'page' => 'rejima-seo-redirects', 'rejima_seo_redirect_notice' => sanitize_key( $notice ) ), is_array( $extra_args ) ? $extra_args : array() );
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/** Reject unsafe rules instead of silently turning them into a different URL.
	 * sanitize_text_field() alone would destroy percent-encoded international slugs.
	 */
	private static function sanitize_rule( $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 4096 ) { return ''; }
		$decoded = rawurldecode( $value );
		if ( preg_match( '/[<>\x00-\x1f\x7f]/', $decoded ) || wp_check_invalid_utf8( $decoded ) !== $decoded ) { return ''; }
		return trim( wp_strip_all_tags( $value ) );
	}

	public static function request_path() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) { return ''; }
		$uri = filter_var( wp_unslash( $_SERVER['REQUEST_URI'] ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '~^/(?!/)[^\x00-\x1f\x7f]*$~D' ) ) );
		if ( false === $uri ) { return ''; }
		$path = self::sanitize_rule( explode( '?', $uri, 2 )[0] );
		return '/' === substr( $path, 0, 1 ) && '//' !== substr( $path, 0, 2 ) ? $path : '';
	}

	private static function sanitize_query_args( $args, $depth = 0 ) {
		$clean = array();
		if ( ! is_array( $args ) || $depth > 5 ) { return $clean; }
		foreach ( $args as $key => $value ) {
			// Preserve case-sensitive campaign keys. Never rewrite a bad key into a good one.
			if ( ! preg_match( '/^[\p{L}\p{M}\p{N}\x{200C}_%-]{1,255}$/Du', (string) $key ) || in_array( strtolower( (string) $key ), array( '_wpnonce', '_wp_http_referer', 'password', 'access_token' ), true ) ) { continue; }
			if ( is_array( $value ) ) {
				$nested = self::sanitize_query_args( $value, $depth + 1 );
				if ( $nested ) { $clean[ $key ] = $nested; }
			} elseif ( is_string( $value ) ) {
				// WooCommerce puts percent-encoded names into its variation links. Text sanitization would remove them.
				$clean[ $key ] = trim( preg_replace( '/[\x00-\x20\x7f]+/', ' ', wp_strip_all_tags( wp_check_invalid_utf8( $value ) ) ) );
			}
		}
		return $clean;
	}

	private static function normalize_path( $value, $strip_home = true ) {
		if ( ! is_string( $value ) ) {
			return false;
		}
		$value = self::sanitize_rule( $value );
		if ( '' === $value || strlen( $value ) > 4096 || false !== strpos( rawurldecode( $value ), '\\' ) || 0 === strpos( $value, '//' ) || preg_match( '/[\x00-\x20\x7f]/', $value ) ) {
			return false;
		}

		$parts = wp_parse_url( $value );
		if ( false === $parts || isset( $parts['query'] ) || isset( $parts['fragment'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		if ( isset( $parts['scheme'] ) || isset( $parts['host'] ) ) {
			$site = wp_parse_url( home_url( '/' ) );
			if ( empty( $parts['host'] ) || empty( $site['host'] ) || strtolower( $parts['host'] ) !== strtolower( $site['host'] ) || ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) ) {
				return false;
			}
		}

		$path = isset( $parts['path'] ) ? $parts['path'] : '/';
		if ( '' === $path || preg_match( '~(?:^|/)\\.{1,2}(?:/|$)~', rawurldecode( $path ) ) ) {
			return false;
		}

		$path = self::encode_path( $path );
		$home_path = self::encode_path( untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) );
		if ( $strip_home && '' !== $home_path && ( $path === $home_path || 0 === strpos( $path, $home_path . '/' ) ) ) {
			$path = substr( $path, strlen( $home_path ) );
		}
		$path = '/' . ltrim( $path, '/' );
		$path = untrailingslashit( $path );
		if ( '' === $path ) {
			$path = '/';
		}

		return strlen( $path ) <= 2048 ? $path : false;
	}

	/** Browsers send %D8, WordPress writes %d8 and people type the letter itself. Use the WordPress form for all three. */
	private static function encode_path( $path ) {
		return preg_replace_callback( '/%[0-9a-fA-F]{2}|[\x80-\xff]/', static function( $match ) { return 3 === strlen( $match[0] ) ? strtolower( $match[0] ) : '%' . bin2hex( $match[0] ); }, $path );
	}

	private static function uppercase_codes( $path ) {
		return preg_replace_callback( '/%[0-9a-f]{2}/', static function( $match ) { return strtoupper( $match[0] ); }, $path );
	}

	/** Value of a form field. It starts with the site's folder, which is removed when the form is sent, and "&amp;" in a logged address stays as it is. */
	private static function form_address( $path ) {
		return str_replace( '&', '&amp;', untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) . $path );
	}

	/** Show international letters the way people type them. Reserved ASCII, spaces and invisible characters stay encoded. */
	private static function readable_path( $path ) {
		return preg_replace_callback(
			'/(?:%[89a-f][0-9a-f])+/i',
			static function( $match ) {
				$text = rawurldecode( $match[0] );
				// A half-space before a letter is readable. preg_match() returns false, not 0, when the bytes are not valid UTF-8.
				return 0 === preg_match( '/(?!\x{200C}\p{L})[\p{Z}\p{C}]/u', $text ) ? $text : $match[0];
			},
			$path
		);
	}

	private static function normalize_regex( $value ) {
		if ( ! is_string( $value ) ) { return false; }
		$value = self::sanitize_rule( $value );
		if ( '' === $value || strlen( $value ) > 2048 || preg_match( '/[\x00-\x20\x7f]/', $value ) || false !== strpos( $value, '~' ) || '^' !== substr( $value, 0, 1 ) || '$' !== substr( $value, -1 ) ) { return false; }
		$backslashes = 0;
		for ( $index = strlen( $value ) - 2; $index >= 0 && '\\' === $value[ $index ]; --$index ) { ++$backslashes; }
		if ( 1 === $backslashes % 2 ) { return false; }
		$home_path = self::encode_path( untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) );
		foreach ( array( $home_path, self::uppercase_codes( $home_path ), rawurldecode( $home_path ) ) as $folder ) {
			if ( '' !== $folder && 0 === strpos( $value, '^' . $folder . '/' ) ) { $value = '^' . substr( $value, 1 + strlen( $folder ) ); break; }
		}
		return false === @preg_match( self::compiled_regex( $value ), '' ) ? false : $value;
	}

	private static function compiled_regex( $pattern ) {
		return '~(*LIMIT_MATCH=10000)(*LIMIT_DEPTH=1000)\A(?:' . $pattern . ')\z~D' . ( preg_match( '/[\x80-\xff]/', $pattern ) ? 'u' : '' );
	}

	/** %D9 and %d9 are the same code. Write the codes of the expression and of the address alike, and turn both into letters if the expression contains typed letters. */
	private static function match_regex( $pattern, $path ) {
		if ( false !== strpos( $path, '%' ) ) {
			// Use a single spelling even inside negative lookaheads. A second attempt in
			// the opposite case could turn an exclusion into a redirect.
			$path = self::uppercase_codes( $path );
			$pattern = preg_replace_callback(
				'/\\\\.|\[(?:\\\\.|[^\]\\\\])*\]|%[0-9a-fA-F]{1,2}/',
				static function( $match ) {
					$token = $match[0];
					if ( '%' === $token[0] ) { return strtoupper( $token ); }
					// Fold character classes only inside %HH. Keep ordinary slug text case-sensitive.
					if ( '[' === $token[0] && preg_match( '/[a-f]/', $token ) ) {
						return '(?(?=(?<=%|%[0-9A-F])[0-9A-F])(?i:' . $token . ')|' . $token . ')';
					}
					return $token;
				},
				$pattern
			);
			if ( preg_match( '/[\x80-\xff]/', $pattern ) ) {
				$decode = static function( $match ) { return rawurldecode( $match[0] ); };
				$pattern = preg_replace_callback( '/(?:%[89A-F][0-9A-F])+/', $decode, $pattern );
				$path = preg_replace_callback( '/(?:%[89A-F][0-9A-F])+/', $decode, $path );
			}
		}
		return 1 === @preg_match( self::compiled_regex( $pattern ), $path, $matches ) ? $matches : array();
	}

	/** Only cache real rules. Arbitrary incoming URLs must not create persistent cache entries. */
	private static function exact_rule( $path ) {
		global $wpdb;
		$hash = hash( 'sha256', $path );
		$key = md5( wp_cache_get_last_changed( self::RULE_CACHE ) ) . ':' . $hash;
		$rule = wp_cache_get( $key, self::RULE_CACHE );
		if ( false === $rule ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Indexed lookup on the plugin source hash. Cache matching rules only.
			$rule = $wpdb->get_row(
				$wpdb->prepare( 'SELECT id, source_path, target_path, status_code, preserve_query, is_regex, enabled FROM %i WHERE source_hash = %s AND source_path = %s AND is_regex = 0 LIMIT 1', self::table_name(), $hash, $path ),
				ARRAY_A
			);
			if ( $rule ) { wp_cache_set( $key, $rule, self::RULE_CACHE, 5 * MINUTE_IN_SECONDS ); }
		}
		return $rule;
	}

	private static function regex_rules() {
		global $wpdb;
		$key = md5( wp_cache_get_last_changed( self::RULE_CACHE ) ) . ':regex';
		$rules = wp_cache_get( $key, self::RULE_CACHE );
		if ( false === $rules ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Cache the bounded list from the plugin regex index, including empty results.
			$rules = $wpdb->get_results( $wpdb->prepare( 'SELECT id, source_path, target_path, status_code, preserve_query, is_regex FROM %i WHERE enabled = 1 AND is_regex = 1 ORDER BY id ASC LIMIT %d', self::table_name(), self::MAX_ENABLED_REGEX_RULES ), ARRAY_A );
			if ( ! $wpdb->last_error ) { wp_cache_set( $key, $rules, self::RULE_CACHE, 5 * MINUTE_IN_SECONDS ); }
		}
		return $rules;
	}

	private static function find_redirect_for_path( $path ) {
		$exact = self::exact_rule( $path );
		if ( ! empty( $exact['enabled'] ) ) {
			$exact['resolved_target'] = $exact['target_path'] ? self::normalize_path( $exact['target_path'], false ) : '';
			$exact['final_slash'] = '/' === substr( $exact['target_path'], -1 );
			return false === $exact['resolved_target'] ? false : $exact;
		}
		foreach ( self::regex_rules() as $regex ) {
			if ( self::sanitize_rule( $regex['source_path'] ) !== $regex['source_path'] || false !== strpos( $regex['source_path'], '~' ) ) { continue; }
			$matches = self::match_regex( $regex['source_path'], $path );
			if ( ! $matches ) { continue; }
			$resolved = preg_replace_callback(
				'/\$(?:\{([0-9]+)\}|([0-9]+))/',
				function( $capture ) use ( $matches ) { $group = isset( $capture[1] ) && '' !== $capture[1] ? $capture[1] : ( $capture[2] ?? '0' ); $index = (int) $group; return isset( $matches[ $index ] ) ? $matches[ $index ] : ''; },
				$regex['target_path']
			);
			$regex['resolved_target'] = in_array( (int) $regex['status_code'], array( 410, 451 ), true ) ? '' : self::normalize_path( is_string( $resolved ) ? $resolved : '', false );
			$regex['final_slash'] = is_string( $resolved ) && '/' === substr( $resolved, -1 );
			if ( false !== $regex['resolved_target'] ) { return $regex; }
		}
		return false;
	}

	/** Walk the same bounded rule graph used by the editor and reject cycles.
	 * Only combine consecutive permanent rules with the same HTTP semantics.
	 */
	private static function redirect_plan( $source, $target, $status = 0, $forward = false, $final_slash = false ) {
		$seen = array( $source => true );
		$plan = array( 'path' => $target, 'forward' => $forward, 'final_slash' => $final_slash, 'terminal' => false );
		$combine = in_array( $status, array( 301, 308 ), true );
		for ( $hop = 0; $hop < 10; ++$hop ) {
			if ( isset( $seen[ $target ] ) ) { return false; }
			$seen[ $target ] = true;
			$next = self::find_redirect_for_path( $target );
			if ( ! $next ) {
				$plan['terminal'] = $combine;
				return $plan;
			}
			if ( in_array( (int) $next['status_code'], array( 410, 451 ), true ) || '' === $next['resolved_target'] ) {
				return $plan;
			}
			$target = $next['resolved_target'];
			$combine = $combine && $status === (int) $next['status_code'];
			if ( $combine ) {
				$plan['path'] = $target;
				$plan['final_slash'] = $next['final_slash'];
				$plan['forward'] = $plan['forward'] && ! empty( $next['preserve_query'] );
			}
		}
		return false;
	}

	private static function would_loop( $source, $target ) {
		return false === self::redirect_plan( $source, $target );
	}

	/** ID of the public page whose own address this is, or 0. */
	private static function live_page( $url ) {
		$path = self::normalize_path( $url );
		$id = $path ? url_to_postid( $url ) : 0;
		// WordPress opens the shop page and the posts page as lists, so it does not name them here.
		$page = $path && ! $id ? get_page_by_path( $path ) : null;
		if ( $page ) { $id = $page->ID; }
		// WordPress also finds a product below a category that it is not in.
		return $id && is_post_publicly_viewable( $id ) && 'attachment' !== get_post_type( $id ) && $path === self::normalize_path( (string) get_permalink( $id ) ) ? $id : 0;
	}

	/** Recover the trailing slash only for a verified public permalink on this site. */
	private static function canonical_destination( $url ) {
		if ( '/' === substr( $url, -1 ) || ! get_option( 'permalink_structure' ) ) { return $url; }
		$id = self::live_page( $url );
		if ( ! $id ) { return $url; }
		$link = get_permalink( $id );
		return $link && rawurldecode( $link ) === rawurldecode( $url ) . '/' ? trailingslashit( $url ) : $url;
	}

	public static function maybe_add_slug_redirect( $post_id, $post_after, $post_before ) {
		if ( ! get_option( 'permalink_structure' ) || ! $post_before instanceof WP_Post || ! $post_after instanceof WP_Post || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! is_post_type_viewable( $post_after->post_type ) || 'attachment' === $post_after->post_type || 'publish' !== $post_before->post_status || 'publish' !== $post_after->post_status || $post_before->post_type !== $post_after->post_type ) {
			return;
		}

		$source_path = wp_parse_url( get_permalink( $post_before ), PHP_URL_PATH );
		$target_path = wp_parse_url( get_permalink( $post_after ), PHP_URL_PATH );
		$source = self::normalize_path( $source_path );
		$target = self::normalize_path( $target_path );
		if ( ! $source || ! $target || $source === $target ) {
			return;
		}
		// The page must open at its new address, also when only its parent changed or another SEO plugin is active.
		self::release_address( $post_after );
		if ( ! Rejima_SEO::toolkit_owns_output() || $post_before->post_password || $post_after->post_password || $post_before->post_name === $post_after->post_name || self::would_loop( $source, $target ) ) {
			return;
		}
		// A page and a post can share one address. The one that stays must not be hidden.
		if ( self::live_page( home_url( $source ) ) ) { return; }
		$existing_source = self::exact_rule( $source );
		if ( ! empty( $existing_source['enabled'] ) ) { return; }
		if ( get_option( 'rejima_seo_slug_redirect_prompt', 0 ) ) {
			self::queue_pending_slug_redirect( $post_id, $source, $target, get_the_title( $post_after ) );
			return;
		}

		self::store_redirect( $source_path, $target_path, 301, true, true, true, false, (int) ( $existing_source['id'] ?? 0 ) );
	}

	/** A page that becomes public must not stay hidden behind an older rule, for example after it is restored. */
	public static function release_published_address( $post_id, $post, $update, $post_before ) {
		if ( ! $post instanceof WP_Post || ( $post_before instanceof WP_Post && 'publish' === $post_before->post_status ) ) { return; }
		// A new product has a temporary address until WooCommerce sets its category. release_moved_address() follows then.
		if ( 'product' === $post->post_type && 'publish' === $post->post_status && ! get_the_terms( $post, 'product_cat' ) && false !== strpos( (string) $GLOBALS['wp_rewrite']->get_extra_permastruct( 'product' ), '%product_cat%' ) ) {
			self::$term_addresses['product_cat'][ $post_id ] = false;
			return;
		}
		self::release_address( $post );
	}

	/** Capture the actual permalink before WordPress adds or removes any terms. */
	public static function remember_term_address( $object_id, $term_ids, $taxonomy ) {
		if ( isset( self::$deleting[ $object_id ] ) || isset( self::$term_addresses[ $taxonomy ][ $object_id ] ) ) { return; }
		$post = get_post( $object_id );
		if ( ! $post || 'publish' !== $post->post_status ) { return; }
		$structure = 'post' === $post->post_type ? get_option( 'permalink_structure' ) : $GLOBALS['wp_rewrite']->get_extra_permastruct( $post->post_type );
		if ( false !== strpos( (string) $structure, '%' . $taxonomy . '%' ) ) {
			self::$term_addresses[ $taxonomy ][ $object_id ] = self::normalize_path( get_permalink( $post ) );
		}
	}

	public static function finish_setting_terms( $object_id, $terms, $tt_ids, $taxonomy ) {
		self::release_moved_address( $object_id, $tt_ids, $taxonomy );
	}

	/** WordPress clears the term cache after additions and after standalone removals. */
	public static function release_moved_address( $object_id, $tt_ids, $taxonomy ) {
		if ( ! isset( self::$term_addresses[ $taxonomy ][ $object_id ] ) ) { return; }
		$before = self::$term_addresses[ $taxonomy ][ $object_id ];
		unset( self::$term_addresses[ $taxonomy ][ $object_id ] );
		$post = get_post( $object_id );
		if ( $post && ! isset( self::$deleting[ $object_id ] ) && $before !== self::normalize_path( get_permalink( $post ) ) ) {
			self::release_address( $post );
		}
	}

	/** Delete the exact rule for the address of a public page. A rule that is only switched off would still block a later redirect. Child pages move with their parent. */
	private static function release_address( $post, $depth = 0 ) {
		if ( 'publish' !== $post->post_status || 'attachment' === $post->post_type || ! is_post_type_viewable( $post->post_type ) || ! get_option( 'permalink_structure' ) ) { return; }
		$path = self::normalize_path( (string) get_permalink( $post ) );
		// A plugin can make the link of an item lead to an address that belongs to something else.
		if ( $path && '/' !== $path && self::live_page( home_url( $path ) ) === $post->ID ) {
			$rule = self::exact_rule( $path );
			if ( $rule ) { self::delete_rule( (int) $rule['id'] ); }
			if ( self::remove_pending_redirect( 'source_path', $path ) || $rule ) { update_post_meta( $post->ID, self::RELEASED_META, 1 ); }
			self::remove_pending_slug_redirect( $path );
		}
		if ( $depth > 9 || ! is_post_type_hierarchical( $post->post_type ) ) { return; }
		foreach ( get_children( array( 'post_parent' => $post->ID, 'post_type' => $post->post_type, 'post_status' => 'publish' ) ) as $child ) { self::release_address( $child, $depth + 1 ); }
	}

	public static function maybe_redirect() {
		if ( is_admin() || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() || is_robots() ) {
			return;
		}
		if ( ! get_option( 'permalink_structure' ) ) { self::log_not_found_path(); return; }

		$source = self::normalize_path( self::request_path() );
		if ( ! $source ) {
			return;
		}

		global $wpdb;
		$redirect = self::find_redirect_for_path( $source );
		if ( ! $redirect ) {
			self::log_not_found_path();
			return;
		}

		$status = absint( $redirect['status_code'] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic increment. The rule cache deliberately excludes counters.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_hit = %s WHERE id = %d', self::table_name(), current_time( 'mysql', true ), (int) $redirect['id'] ) );
		if ( in_array( $status, array( 410, 451 ), true ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The validated status is wp_die() response metadata, not output content.
			wp_die( esc_html__( 'This URL is no longer available.', 'rejima-seo' ), esc_html__( 'Content unavailable', 'rejima-seo' ), array( 'response' => absint( $status ), 'back_link' => false ) );
		}

		if ( ! in_array( $status, array( 301, 302, 307, 308 ), true ) || ! $redirect['resolved_target'] ) { return; }
		$plan = self::redirect_plan( $source, $redirect['resolved_target'], $status, ! empty( $redirect['preserve_query'] ), $redirect['final_slash'] );
		if ( ! $plan ) { return; }
		$destination = home_url( $plan['path'] );
		if ( $plan['final_slash'] && '/' !== $plan['path'] ) { $destination = user_trailingslashit( $destination ); }
		if ( $plan['terminal'] ) { $destination = self::canonical_destination( $destination ); }
		if ( $plan['forward'] ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public GET navigation only. Forward sanitized parameters without requiring a logged-in session.
			$query_args = self::sanitize_query_args( wp_unslash( $_GET ) );
			if ( $query_args ) { $destination .= '?' . http_build_query( $query_args, '', '&', PHP_QUERY_RFC3986 ); }
		}
		if ( wp_safe_redirect( $destination, $status, 'Rejima SEO' ) ) { exit; }
	}
}
