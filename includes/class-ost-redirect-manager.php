<?php
/**
 * Local path and regular-expression redirects for Rejima SEO.
 *
 * @package Open_SEO_Toolkit
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OST_Redirect_Manager {
	const DB_VERSION = 5;
	const MAX_ENABLED_REGEX_RULES = 500;
	const MAX_404_PATHS = 500;
	const NOT_FOUND_RETENTION_DAYS = 30;
	const ADD_ACTION = 'ost_add_redirect';
	const DELETE_ACTION = 'ost_delete_redirect';
	const TOGGLE_ACTION = 'ost_toggle_redirect';
	const BULK_ACTION = 'ost_bulk_redirects';
	const IMPORT_ACTION = 'ost_import_redirects';
	const YOAST_IMPORT_ACTION = 'ost_import_yoast_redirects';
	const DISMISS_PENDING_ACTION = 'ost_dismiss_pending_redirect';
	const SAVE_SLUG_PROMPT_ACTION = 'ost_save_slug_redirect_prompt';
	const DISMISS_SLUG_PENDING_ACTION = 'ost_dismiss_slug_redirect';
	const SLUG_PENDING_TRANSIENT = 'ost_pending_slug_redirects';
	const EXPORT_ACTION = 'ost_export_redirects';
	const SAVE_404_SETTINGS_ACTION = 'ost_save_404_settings';
	const CLEAR_404_LOG_ACTION = 'ost_clear_404_log';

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
		add_action( 'admin_notices', array( __CLASS__, 'render_pending_redirect_notices' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_pending_slug_redirect_notices' ) );
		add_action( 'init', array( __CLASS__, 'ensure_cleanup_schedule' ), 5 );
		add_action( 'ost_cleanup_404_log', array( __CLASS__, 'cleanup_expired_not_found_log' ) );
		add_action( 'post_updated', array( __CLASS__, 'maybe_add_slug_redirect' ), 10, 3 );
		add_action( 'wp_trash_post', array( __CLASS__, 'maybe_queue_deleted_url' ), 5, 1 );
		add_action( 'before_delete_post', array( __CLASS__, 'maybe_queue_deleted_url' ), 5, 2 );
		add_action( 'untrash_post', array( __CLASS__, 'clear_pending_on_restore' ), 10, 1 );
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
		update_option( 'ost_redirect_db_version', self::DB_VERSION, false );
	}

	public static function maybe_upgrade() {
		if ( (int) get_option( 'ost_redirect_db_version', 0 ) < self::DB_VERSION ) {
			self::activate();
		}
	}

	private static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'ost_redirects';
	}

	private static function not_found_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'ost_404_log';
	}

	public static function add_menu() {
		add_submenu_page(
			'open-seo-toolkit',
			__( 'Redirects', 'open-seo-toolkit' ),
			__( 'Redirects', 'open-seo-toolkit' ),
			'manage_options',
			'ost-redirects',
			array( __CLASS__, 'render_page' )
		);
	}

	private static function pending_redirect_key() { return 'ost_pending_redirects_' . get_current_user_id(); }

	private static function pending_redirects() {
		$stored = get_transient( self::pending_redirect_key() );
		if ( ! is_array( $stored ) ) { return array(); }
		$items = array();
		$now = time();
		foreach ( $stored as $item ) {
			if ( ! is_array( $item ) || empty( $item['post_id'] ) || empty( $item['source_path'] ) || ! isset( $item['created'] ) ) { continue; }
			$created = absint( $item['created'] );
			$source = self::normalize_path( (string) $item['source_path'] );
			if ( ! $created || $now - $created > DAY_IN_SECONDS || ! $source ) { continue; }
			$items[] = array( 'post_id' => absint( $item['post_id'] ), 'source_path' => $source, 'title' => isset( $item['title'] ) && is_scalar( $item['title'] ) ? sanitize_text_field( (string) $item['title'] ) : '', 'created' => $created );
		}
		return array_slice( $items, 0, 10 );
	}

	private static function remove_pending_redirect( $post_id ) {
		$items = self::pending_redirects();
		$items = array_values( array_filter( $items, function( $item ) use ( $post_id ) { return (int) $item['post_id'] !== absint( $post_id ); } ) );
		if ( $items ) { set_transient( self::pending_redirect_key(), $items, DAY_IN_SECONDS ); }
		else { delete_transient( self::pending_redirect_key() ); }
	}

	private static function pending_slug_redirects() {
		$stored = get_transient( self::SLUG_PENDING_TRANSIENT );
		if ( ! is_array( $stored ) ) { return array(); }
		$items = array();
		$now = time();
		foreach ( $stored as $item ) {
			if ( ! is_array( $item ) || empty( $item['post_id'] ) || empty( $item['source_path'] ) || empty( $item['target_path'] ) || ! isset( $item['created'] ) ) { continue; }
			$created = absint( $item['created'] );
			$source = self::normalize_path( (string) $item['source_path'] );
			$target = self::normalize_path( (string) $item['target_path'] );
			if ( ! $created || $now - $created > DAY_IN_SECONDS || ! $source || ! $target || $source === $target ) { continue; }
			$items[] = array( 'post_id' => absint( $item['post_id'] ), 'source_path' => $source, 'target_path' => $target, 'title' => isset( $item['title'] ) && is_scalar( $item['title'] ) ? sanitize_text_field( (string) $item['title'] ) : '', 'created' => $created );
		}
		return array_slice( $items, 0, 10 );
	}

	private static function remove_pending_slug_redirect( $source_path ) {
		$source = self::normalize_path( (string) $source_path );
		if ( ! $source ) { return; }
		$items = self::pending_slug_redirects();
		$items = array_values( array_filter( $items, function( $item ) use ( $source ) { return $item['source_path'] !== $source; } ) );
		if ( $items ) { set_transient( self::SLUG_PENDING_TRANSIENT, $items, DAY_IN_SECONDS ); }
		else { delete_transient( self::SLUG_PENDING_TRANSIENT ); }
	}

	private static function queue_pending_slug_redirect( $post_id, $source_path, $target_path, $title ) {
		$source = self::normalize_path( $source_path );
		$target = self::normalize_path( $target_path );
		if ( ! $source || ! $target || $source === $target ) { return; }
		$items = self::pending_slug_redirects();
		foreach ( $items as &$item ) { if ( (int) $item['post_id'] === absint( $post_id ) ) { $item['target_path'] = $target; } }
		unset( $item );
		$items = array_values( array_filter( $items, function( $item ) use ( $source ) { return $item['source_path'] !== $source; } ) );
		array_unshift( $items, array( 'post_id' => absint( $post_id ), 'source_path' => $source, 'target_path' => $target, 'title' => sanitize_text_field( (string) $title ), 'created' => time() ) );
		set_transient( self::SLUG_PENDING_TRANSIENT, array_slice( $items, 0, 10 ), DAY_IN_SECONDS );
	}

	public static function save_slug_redirect_prompt() {
		self::require_admin_action( self::SAVE_SLUG_PROMPT_ACTION );
		$enabled = isset( $_POST['enabled'] ) && is_scalar( $_POST['enabled'] ) && '1' === (string) wp_unslash( $_POST['enabled'] );
		update_option( 'ost_slug_redirect_prompt', $enabled ? 1 : 0, false );
		self::redirect_to_page( 'slug_prompt_saved' );
	}

	public static function render_pending_slug_redirect_notices() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		foreach ( self::pending_slug_redirects() as $item ) :
			$nonce_key = substr( hash( 'sha256', $item['source_path'] ), 0, 12 );
			?>
			<div class="notice notice-warning">
				<p><strong><?php printf(
					/* translators: %s is the title of the published item whose URL changed. */
					esc_html__( 'The published URL for “%s” changed.', 'open-seo-toolkit' ),
					esc_html( $item['title'] )
				); ?></strong> <?php esc_html_e( 'Create a 301 redirect from the old path to the new path, or dismiss. This prompt expires after one day.', 'open-seo-toolkit' ); ?></p>
				<p><code><?php echo esc_html( $item['source_path'] ); ?></code> &rarr; <code><?php echo esc_html( $item['target_path'] ); ?></code></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ADD_ACTION ); ?>"><input type="hidden" name="source_path" value="<?php echo esc_attr( $item['source_path'] ); ?>"><input type="hidden" name="status_code" value="301"><input type="hidden" name="preserve_query" value="0"><input type="hidden" name="is_regex" value="0"><input type="hidden" name="pending_type" value="slug">
					<?php wp_nonce_field( self::ADD_ACTION ); ?>
					<label for="ost-slug-target-<?php echo esc_attr( $nonce_key ); ?>"><?php esc_html_e( 'Redirect to', 'open-seo-toolkit' ); ?></label>
					<input id="ost-slug-target-<?php echo esc_attr( $nonce_key ); ?>" name="target_path" type="text" value="<?php echo esc_attr( $item['target_path'] ); ?>" required>
					<button class="button button-primary" type="submit"><?php esc_html_e( 'Create 301 redirect', 'open-seo-toolkit' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::DISMISS_SLUG_PENDING_ACTION ); ?>"><input type="hidden" name="source_path" value="<?php echo esc_attr( $item['source_path'] ); ?>">
					<?php wp_nonce_field( self::DISMISS_SLUG_PENDING_ACTION . '_' . $nonce_key ); ?>
					<button class="button button-link" type="submit"><?php esc_html_e( 'Dismiss', 'open-seo-toolkit' ); ?></button>
				</form>
			</div>
		<?php endforeach;
	}

	public static function dismiss_pending_slug_redirect() {
		$source = isset( $_POST['source_path'] ) && is_string( $_POST['source_path'] ) ? self::normalize_path( wp_unslash( $_POST['source_path'] ) ) : false;
		if ( ! $source ) { self::redirect_to_page( 'invalid' ); }
		$nonce_key = substr( hash( 'sha256', $source ), 0, 12 );
		self::require_admin_action( self::DISMISS_SLUG_PENDING_ACTION . '_' . $nonce_key );
		self::remove_pending_slug_redirect( $source );
		self::redirect_to_page( 'pending_dismissed' );
	}

	public static function maybe_queue_deleted_url( $post_id, $post = null ) {
		if ( ! current_user_can( 'manage_options' ) || ! Open_SEO_Toolkit::toolkit_owns_output() ) { return; }
		$post = $post instanceof WP_Post ? $post : get_post( $post_id );
		$was_public = $post instanceof WP_Post && ( 'publish' === $post->post_status || ( 'trash' === $post->post_status && 'publish' === get_post_meta( $post->ID, '_wp_trash_meta_status', true ) ) );
		if ( ! ( $post instanceof WP_Post ) || ! $was_public || ! empty( $post->post_password ) || 'attachment' === $post->post_type ) { return; }
		$post_type = get_post_type_object( $post->post_type );
		if ( ! $post_type || ! $post_type->public || ! $post_type->publicly_queryable ) { return; }
		$source = self::normalize_path( get_permalink( $post ) );
		if ( ! $source || '/' === $source ) { return; }
		global $wpdb;
		$existing_source = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE source_hash = %s LIMIT 1', self::table_name(), hash( 'sha256', $source ) ) );
		if ( $existing_source ) { self::remove_pending_redirect( $post->ID ); return; }
		$items = self::pending_redirects();
		$items = array_values( array_filter( $items, function( $item ) use ( $post_id ) { return (int) $item['post_id'] !== absint( $post_id ); } ) );
		array_unshift( $items, array( 'post_id' => absint( $post_id ), 'source_path' => $source, 'title' => sanitize_text_field( get_the_title( $post ) ), 'created' => time() ) );
		set_transient( self::pending_redirect_key(), array_slice( $items, 0, 10 ), DAY_IN_SECONDS );
	}

	public static function render_pending_redirect_notices() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$items = self::pending_redirects();
		foreach ( $items as $item ) : ?>
			<div class="notice notice-warning">
				<p><strong><?php printf(
					/* translators: %s is the title of the public item that was moved to Trash or deleted. */
					esc_html__( 'A public item, “%s”, was moved to Trash or deleted.', 'open-seo-toolkit' ),
					esc_html( $item['title'] )
				); ?></strong> <?php esc_html_e( 'Choose whether its old URL should redirect to another page or return a 410 Gone response.', 'open-seo-toolkit' ); ?></p>
				<p><code><?php echo esc_html( $item['source_path'] ); ?></code></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ADD_ACTION ); ?>"><input type="hidden" name="source_path" value="<?php echo esc_attr( $item['source_path'] ); ?>"><input type="hidden" name="status_code" value="301"><input type="hidden" name="preserve_query" value="0"><input type="hidden" name="is_regex" value="0"><input type="hidden" name="pending_id" value="<?php echo esc_attr( (string) $item['post_id'] ); ?>">
					<?php wp_nonce_field( self::ADD_ACTION ); ?>
					<label for="ost-pending-target-<?php echo esc_attr( (string) $item['post_id'] ); ?>"><?php esc_html_e( 'Redirect to', 'open-seo-toolkit' ); ?></label>
					<input id="ost-pending-target-<?php echo esc_attr( (string) $item['post_id'] ); ?>" name="target_path" type="text" placeholder="/destination/" required>
					<button class="button button-primary" type="submit"><?php esc_html_e( 'Create 301 redirect', 'open-seo-toolkit' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ADD_ACTION ); ?>"><input type="hidden" name="source_path" value="<?php echo esc_attr( $item['source_path'] ); ?>"><input type="hidden" name="target_path" value=""><input type="hidden" name="status_code" value="410"><input type="hidden" name="preserve_query" value="0"><input type="hidden" name="is_regex" value="0"><input type="hidden" name="pending_id" value="<?php echo esc_attr( (string) $item['post_id'] ); ?>">
					<?php wp_nonce_field( self::ADD_ACTION ); ?>
					<button class="button" type="submit"><?php esc_html_e( 'Return 410 Gone', 'open-seo-toolkit' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::DISMISS_PENDING_ACTION ); ?>"><input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $item['post_id'] ); ?>">
					<?php wp_nonce_field( self::DISMISS_PENDING_ACTION . '_' . $item['post_id'] ); ?>
					<button class="button button-link" type="submit"><?php esc_html_e( 'Dismiss', 'open-seo-toolkit' ); ?></button>
				</form>
			</div>
		<?php endforeach;
	}

	public static function dismiss_pending_redirect() {
		$post_id = isset( $_POST['post_id'] ) && is_scalar( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		self::require_admin_action( self::DISMISS_PENDING_ACTION . '_' . $post_id );
		if ( $post_id ) { self::remove_pending_redirect( $post_id ); }
		self::redirect_to_page( 'pending_dismissed' );
	}

	public static function clear_pending_on_restore( $post_id ) {
		if ( current_user_can( 'manage_options' ) ) { self::remove_pending_redirect( $post_id ); }
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'open-seo-toolkit' ) );
		}

		global $wpdb;
		$search = isset( $_GET['redirect_search'] ) && is_string( $_GET['redirect_search'] ) ? sanitize_text_field( wp_unslash( $_GET['redirect_search'] ) ) : '';
		$status_filter = isset( $_GET['redirect_status'] ) && is_scalar( $_GET['redirect_status'] ) ? absint( wp_unslash( $_GET['redirect_status'] ) ) : 0;
		$valid_statuses = array( 301, 302, 307, 308, 410, 451 );
		if ( ! in_array( $status_filter, $valid_statuses, true ) ) { $status_filter = 0; }
		$current_page = max( 1, isset( $_GET['redirect_page'] ) && is_scalar( $_GET['redirect_page'] ) ? absint( wp_unslash( $_GET['redirect_page'] ) ) : 1 );
		$per_page = 100;
		$has_search = '' !== $search ? 1 : 0;
		$like = $has_search ? '%' . $wpdb->esc_like( $search ) . '%' : '';
		$has_status = $status_filter ? 1 : 0;
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE ( %d = 0 OR source_path LIKE %s OR target_path LIKE %s ) AND ( %d = 0 OR status_code = %d )',
				self::table_name(),
				$has_search,
				$like,
				$like,
				$has_status,
				$status_filter
			)
		);
		$redirects = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, source_path, target_path, status_code, auto_created, enabled, preserve_query, is_regex, hits, last_hit FROM %i WHERE ( %d = 0 OR source_path LIKE %s OR target_path LIKE %s ) AND ( %d = 0 OR status_code = %d ) ORDER BY updated_at DESC LIMIT %d OFFSET %d',
				self::table_name(),
				$has_search,
				$like,
				$like,
				$has_status,
				$status_filter,
				$per_page,
				( $current_page - 1 ) * $per_page
			),
			ARRAY_A
		);
		$total_pages = (int) ceil( $total / $per_page );
		if ( $total_pages > 0 && $current_page > $total_pages ) {
			$current_page = $total_pages;
			$redirects = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, source_path, target_path, status_code, auto_created, enabled, preserve_query, is_regex, hits, last_hit FROM %i WHERE ( %d = 0 OR source_path LIKE %s OR target_path LIKE %s ) AND ( %d = 0 OR status_code = %d ) ORDER BY updated_at DESC LIMIT %d OFFSET %d',
					self::table_name(),
					$has_search,
					$like,
					$like,
					$has_status,
					$status_filter,
					$per_page,
					( $current_page - 1 ) * $per_page
				),
				ARRAY_A
			);
		}
		$notice    = isset( $_GET['ost_redirect_notice'] ) ? sanitize_key( wp_unslash( $_GET['ost_redirect_notice'] ) ) : '';
		$report = get_transient( 'ost_redirect_import_' . get_current_user_id() );
		if ( false !== $report ) { delete_transient( 'ost_redirect_import_' . get_current_user_id() ); }
		$yoast_report = get_transient( 'ost_redirect_yoast_import_' . get_current_user_id() );
		if ( false !== $yoast_report ) { delete_transient( 'ost_redirect_yoast_import_' . get_current_user_id() ); }
		$logging_enabled = (bool) get_option( 'ost_404_logging_enabled', 0 );
		$slug_prompt_enabled = (bool) get_option( 'ost_slug_redirect_prompt', 0 );
		$not_found_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT request_path, hits, first_seen, last_seen FROM %i ORDER BY last_seen DESC LIMIT 100', self::not_found_table_name() ), ARRAY_A );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Redirects', 'open-seo-toolkit' ); ?></h1>
			<p><?php esc_html_e( 'Create exact or regular-expression redirects for paths on this site. Targets stay on this site. Source query strings are ignored when matching. Destination query strings are dropped by default; each rule can opt to carry the incoming query parameters. Rules are stored locally and require pretty permalinks.', 'open-seo-toolkit' ); ?></p>
			<?php if ( 'added' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Redirect added.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>
			<?php if ( 'deleted' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Redirect deleted.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>
			<?php if ( 'invalid' === $notice ) : ?><div class="notice notice-error"><p><?php esc_html_e( 'Enter valid same-site paths (or a valid anchored regex source), choose a supported status, and use a different source and target. 410 and 451 rules do not need a target.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>
			<?php if ( 'duplicate' === $notice ) : ?><div class="notice notice-error"><p><?php esc_html_e( 'A redirect for that source path already exists. Delete the old rule before adding another.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>
			<?php if ( 'bulk_invalid' === $notice ) : ?><div class="notice notice-error"><p><?php esc_html_e( 'Choose a bulk action and select at least one redirect rule.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>
			<?php if ( 'loop' === $notice ) : ?><div class="notice notice-error"><p><?php esc_html_e( 'That target would create a redirect loop. Choose a different target.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>
			<?php if ( 'limit' === $notice ) : ?><div class="notice notice-error"><p><?php esc_html_e( 'The limit of 500 enabled regular-expression rules has been reached. Disable one before adding or enabling another.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>
			<?php if ( 'enabled' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Redirect enabled.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>
			<?php if ( 'disabled' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Redirect disabled.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>
			<?php if ( 'bulk_deleted' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php printf(
					/* translators: %d is the number of redirect rules deleted. */
					esc_html__( '%d redirect rules deleted.', 'open-seo-toolkit' ),
					esc_html( (string) ( isset( $_GET['ost_redirect_updated'] ) ? absint( wp_unslash( $_GET['ost_redirect_updated'] ) ) : 0 ) )
				); ?></p></div><?php endif; ?>
			<?php if ( 'bulk_enabled' === $notice ) : ?><div class="notice notice-info is-dismissible"><p><?php printf(
					/* translators: %1$d is the count enabled; %2$d is the count skipped by limits or loop protection. */
					esc_html__( '%1$d redirect rules enabled. %2$d were skipped because of redirect limits or loop protection.', 'open-seo-toolkit' ),
					esc_html( (string) ( isset( $_GET['ost_redirect_updated'] ) ? absint( wp_unslash( $_GET['ost_redirect_updated'] ) ) : 0 ) ),
					esc_html( (string) ( isset( $_GET['ost_redirect_skipped'] ) ? absint( wp_unslash( $_GET['ost_redirect_skipped'] ) ) : 0 ) )
				); ?></p></div><?php endif; ?>
			<?php if ( 'bulk_disabled' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php printf(
					/* translators: %d is the number of redirect rules disabled. */
					esc_html__( '%d redirect rules disabled.', 'open-seo-toolkit' ),
					esc_html( (string) ( isset( $_GET['ost_redirect_updated'] ) ? absint( wp_unslash( $_GET['ost_redirect_updated'] ) ) : 0 ) )
				); ?></p></div><?php endif; ?>
			<?php if ( 'imported' === $notice && is_array( $report ) ) : ?><div class="notice notice-info"><p><?php printf(
					/* translators: %1$d is the count added; %2$d is the count skipped as duplicates; %3$d is the count rejected as invalid. */
					esc_html__( 'Import finished: %1$d added, %2$d skipped, %3$d invalid.', 'open-seo-toolkit' ),
					esc_html( (string) absint( $report['added'] ) ),
					esc_html( (string) absint( $report['skipped'] ) ),
					esc_html( (string) absint( $report['invalid'] ) )
				); ?></p></div><?php endif; ?>
			<?php if ( 'import_error' === $notice ) : ?><div class="notice notice-error"><p><?php esc_html_e( 'The CSV file could not be read. Use the Rejima SEO redirect CSV format and try again.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>
			<?php if ( 'yoast_imported' === $notice && is_array( $yoast_report ) ) : ?><div class="notice notice-info"><p><?php printf(
					/* translators: %1$d is the count added as disabled rules; %2$d is the duplicate count; %3$d is the invalid rule count. */
					esc_html__( 'Yoast redirect import finished: %1$d added as disabled rules for review, %2$d duplicates skipped, %3$d invalid rules skipped.', 'open-seo-toolkit' ),
					esc_html( (string) absint( $yoast_report['added'] ) ),
					esc_html( (string) absint( $yoast_report['skipped'] ) ),
					esc_html( (string) absint( $yoast_report['invalid'] ) )
				); ?></p></div><?php endif; ?>
			<?php if ( 'yoast_empty' === $notice ) : ?><div class="notice notice-warning"><p><?php esc_html_e( 'No supported Yoast redirect data was found in the local options.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>
			<?php if ( '404_settings_saved' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( '404 logging settings saved.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>
			<?php if ( '404_log_cleared' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'The 404 log was cleared.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>
			<?php if ( 'slug_prompt_saved' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Published URL change behavior saved.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>
			<?php if ( 'pending_dismissed' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'The redirect prompt was dismissed.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>

			<h2><?php esc_html_e( 'Published URL changes', 'open-seo-toolkit' ); ?></h2>
			<p><?php esc_html_e( 'By default, the plugin creates a 301 redirect automatically when a published post URL changes. Enable this option to ask an administrator to confirm or edit the redirect instead. Unresolved prompts expire after one day.', 'open-seo-toolkit' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_SLUG_PROMPT_ACTION ); ?>">
				<?php wp_nonce_field( self::SAVE_SLUG_PROMPT_ACTION ); ?>
				<input type="hidden" name="enabled" value="0">
				<label><input type="checkbox" name="enabled" value="1" <?php checked( $slug_prompt_enabled ); ?>> <?php esc_html_e( 'Ask before creating a redirect when a published URL changes', 'open-seo-toolkit' ); ?></label>
				<?php submit_button( __( 'Save URL change setting', 'open-seo-toolkit' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2><?php esc_html_e( '404 log', 'open-seo-toolkit' ); ?></h2>
			<p><?php esc_html_e( 'Logging is off by default. When enabled, the plugin stores up to 500 distinct request paths that returned a 404 and expires each path after 30 days without another hit. It does not store query strings, IP addresses, user agents, or referrers. A request path can still contain personal information, so disclose this feature in your privacy policy when you enable it.', 'open-seo-toolkit' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_404_SETTINGS_ACTION ); ?>">
				<?php wp_nonce_field( self::SAVE_404_SETTINGS_ACTION ); ?>
				<input type="hidden" name="enabled" value="0">
				<label><input type="checkbox" name="enabled" value="1" <?php checked( $logging_enabled ); ?>> <?php esc_html_e( 'Enable local 404 path logging', 'open-seo-toolkit' ); ?></label>
				<?php submit_button( __( 'Save logging setting', 'open-seo-toolkit' ), 'secondary', 'submit', false ); ?>
			</form>
			<?php if ( ! $logging_enabled ) : ?>
				<p class="description"><?php esc_html_e( 'Logging is currently disabled. Previously recorded paths remain available here until they expire or you clear them.', 'open-seo-toolkit' ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $not_found_rows ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::CLEAR_404_LOG_ACTION ); ?>">
					<?php wp_nonce_field( self::CLEAR_404_LOG_ACTION ); ?>
					<?php submit_button( __( 'Clear 404 log', 'open-seo-toolkit' ), 'delete', 'submit', false ); ?>
				</form>
					<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Request path', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Hits', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'First seen (UTC)', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Last seen (UTC)', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Create redirect', 'open-seo-toolkit' ); ?></th></tr></thead><tbody>
					<?php foreach ( $not_found_rows as $row ) : ?>
						<tr><td><code><?php echo esc_html( $row['request_path'] ); ?></code></td><td><?php echo esc_html( number_format_i18n( (int) $row['hits'] ) ); ?></td><td><?php echo esc_html( $row['first_seen'] ); ?></td><td><?php echo esc_html( $row['last_seen'] ); ?></td><td><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="<?php echo esc_attr( self::ADD_ACTION ); ?>"><input type="hidden" name="source_path" value="<?php echo esc_attr( $row['request_path'] ); ?>"><input type="hidden" name="status_code" value="301"><input type="hidden" name="preserve_query" value="0"><input type="hidden" name="is_regex" value="0"><?php wp_nonce_field( self::ADD_ACTION ); ?><label class="screen-reader-text" for="ost-404-target-<?php echo esc_attr( substr( hash( 'sha256', $row['request_path'] ), 0, 12 ) ); ?>"><?php esc_html_e( 'Destination path', 'open-seo-toolkit' ); ?></label><input id="ost-404-target-<?php echo esc_attr( substr( hash( 'sha256', $row['request_path'] ), 0, 12 ) ); ?>" name="target_path" type="text" placeholder="/destination/" required><button class="button button-secondary" type="submit"><?php esc_html_e( 'Add 301', 'open-seo-toolkit' ); ?></button></form></td></tr>
					<?php endforeach; ?>
					</tbody></table>
					<p class="description"><?php printf(
					/* translators: %d is the number of recently seen 404 paths displayed. */
					esc_html__( 'Showing the %d most recently seen paths. Entries expire after 30 days without another hit, and the log retains at most 500 distinct paths.', 'open-seo-toolkit' ),
					esc_html( (string) count( $not_found_rows ) )
				); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'No 404 paths have been recorded.', 'open-seo-toolkit' ); ?></p>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Add a redirect', 'open-seo-toolkit' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ADD_ACTION ); ?>">
				<?php wp_nonce_field( self::ADD_ACTION ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="ost-redirect-source"><?php esc_html_e( 'Source path', 'open-seo-toolkit' ); ?></label></th><td><input class="regular-text" id="ost-redirect-source" name="source_path" type="text" placeholder="/old-page/" required><p class="description"><?php esc_html_e( 'Use a path on this site, such as /old-page/. Do not include a query string.', 'open-seo-toolkit' ); ?></p></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Match type', 'open-seo-toolkit' ); ?></th><td><input type="hidden" name="is_regex" value="0"><label><input type="checkbox" name="is_regex" value="1"> <?php esc_html_e( 'Treat the source as a regular expression', 'open-seo-toolkit' ); ?></label><p class="description"><?php esc_html_e( 'Regex sources must begin with ^ and end with $. Use $1, $2, and so on in the target to reuse capture groups. Keep expressions specific; evaluation has match and depth limits. Up to 500 enabled regex rules are allowed.', 'open-seo-toolkit' ); ?></p></td></tr>
					<tr><th scope="row"><label for="ost-redirect-target"><?php esc_html_e( 'Target path', 'open-seo-toolkit' ); ?></label></th><td><input class="regular-text" id="ost-redirect-target" name="target_path" type="text" placeholder="/new-page/"><p class="description"><?php esc_html_e( 'Required for 301, 302, 307, and 308. Leave blank for 410 or 451.', 'open-seo-toolkit' ); ?></p></td></tr>
				<tr><th scope="row"><label for="ost-redirect-status"><?php esc_html_e( 'Response', 'open-seo-toolkit' ); ?></label></th><td><select id="ost-redirect-status" name="status_code"><option value="301">301 — <?php esc_html_e( 'Permanent', 'open-seo-toolkit' ); ?></option><option value="302">302 — <?php esc_html_e( 'Temporary', 'open-seo-toolkit' ); ?></option><option value="307">307 — <?php esc_html_e( 'Temporary, preserve method', 'open-seo-toolkit' ); ?></option><option value="308">308 — <?php esc_html_e( 'Permanent, preserve method', 'open-seo-toolkit' ); ?></option><option value="410">410 — <?php esc_html_e( 'Gone', 'open-seo-toolkit' ); ?></option><option value="451">451 — <?php esc_html_e( 'Unavailable for legal reasons', 'open-seo-toolkit' ); ?></option></select></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Query parameters', 'open-seo-toolkit' ); ?></th><td><input type="hidden" name="preserve_query" value="0"><label><input type="checkbox" name="preserve_query" value="1"> <?php esc_html_e( 'Carry incoming query parameters to the destination URL', 'open-seo-toolkit' ); ?></label><p class="description"><?php esc_html_e( 'Off by default. This applies only to redirect responses, not 410 or 451 rules.', 'open-seo-toolkit' ); ?></p></td></tr>
				</table>
				<?php submit_button( __( 'Add redirect', 'open-seo-toolkit' ) ); ?>
			</form>

			<h2><?php esc_html_e( 'Current rules', 'open-seo-toolkit' ); ?></h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="search-form">
				<input type="hidden" name="page" value="ost-redirects">
				<label class="screen-reader-text" for="ost-redirect-search"><?php esc_html_e( 'Search redirect paths', 'open-seo-toolkit' ); ?></label>
				<input type="search" id="ost-redirect-search" name="redirect_search" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search paths', 'open-seo-toolkit' ); ?>">
				<label class="screen-reader-text" for="ost-redirect-status-filter"><?php esc_html_e( 'Filter by response', 'open-seo-toolkit' ); ?></label>
				<select id="ost-redirect-status-filter" name="redirect_status"><option value="0"><?php esc_html_e( 'All responses', 'open-seo-toolkit' ); ?></option><?php foreach ( $valid_statuses as $filter_status ) : ?><option value="<?php echo esc_attr( (string) $filter_status ); ?>" <?php selected( $status_filter, $filter_status ); ?>><?php echo esc_html( (string) $filter_status ); ?></option><?php endforeach; ?></select>
				<?php submit_button( __( 'Filter', 'open-seo-toolkit' ), 'secondary', 'submit', false ); ?>
			</form>
			<?php if ( empty( $redirects ) ) : ?>
				<p><?php esc_html_e( 'No redirect rules yet.', 'open-seo-toolkit' ); ?></p>
			<?php else : ?>
				<form id="ost-bulk-redirects" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::BULK_ACTION ); ?>">
					<?php wp_nonce_field( self::BULK_ACTION ); ?>
					<label for="ost-redirect-bulk-action"><?php esc_html_e( 'With selected rules', 'open-seo-toolkit' ); ?></label>
					<select id="ost-redirect-bulk-action" name="bulk_action"><option value=""><?php esc_html_e( 'Choose an action', 'open-seo-toolkit' ); ?></option><option value="enable"><?php esc_html_e( 'Enable', 'open-seo-toolkit' ); ?></option><option value="disable"><?php esc_html_e( 'Disable', 'open-seo-toolkit' ); ?></option><option value="delete"><?php esc_html_e( 'Delete', 'open-seo-toolkit' ); ?></option></select>
					<?php submit_button( __( 'Apply', 'open-seo-toolkit' ), 'secondary', 'submit', false ); ?>
				</form>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Select', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Source', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Target', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Response', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Rule type', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Query parameters', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Hits', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Last hit (UTC)', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Action', 'open-seo-toolkit' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $redirects as $redirect ) : ?>
						<tr>
							<td><input type="checkbox" form="ost-bulk-redirects" name="redirect_ids[]" value="<?php echo esc_attr( (string) $redirect['id'] ); ?>" aria-label="<?php echo esc_attr(
								sprintf(
									/* translators: %s is the redirect source path. */
									__( 'Select redirect from %s', 'open-seo-toolkit' ),
									$redirect['source_path']
								)
							); ?>"></td>
							<td><code><?php echo esc_html( $redirect['source_path'] ); ?></code></td>
							<td><?php echo '' === $redirect['target_path'] ? '&mdash;' : '<code>' . esc_html( $redirect['target_path'] ) . '</code>'; // Escaped path; em dash is static. ?></td>
							<td><?php echo esc_html( (string) $redirect['status_code'] ); ?><?php if ( ! $redirect['enabled'] ) : ?> <span class="description"><?php esc_html_e( '(disabled)', 'open-seo-toolkit' ); ?></span><?php endif; ?></td>
							<td><?php echo ! empty( $redirect['is_regex'] ) ? esc_html__( 'Regular expression', 'open-seo-toolkit' ) : ( $redirect['auto_created'] ? esc_html__( 'Automatic', 'open-seo-toolkit' ) : esc_html__( 'Exact match', 'open-seo-toolkit' ) ); ?></td>
							<td><?php echo ! empty( $redirect['preserve_query'] ) ? esc_html__( 'Preserve', 'open-seo-toolkit' ) : esc_html__( 'Drop', 'open-seo-toolkit' ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $redirect['hits'] ) ); ?></td>
							<td><?php echo $redirect['last_hit'] ? esc_html( $redirect['last_hit'] ) : '&mdash;'; // Timestamp escaped; em dash is static. ?></td>
							<td><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="<?php echo esc_attr( self::TOGGLE_ACTION ); ?>"><input type="hidden" name="redirect_id" value="<?php echo esc_attr( (string) $redirect['id'] ); ?>"><?php wp_nonce_field( self::TOGGLE_ACTION . '_' . (int) $redirect['id'] ); ?><button class="button button-secondary" type="submit"><?php echo $redirect['enabled'] ? esc_html__( 'Disable', 'open-seo-toolkit' ) : esc_html__( 'Enable', 'open-seo-toolkit' ); ?></button></form><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="<?php echo esc_attr( self::DELETE_ACTION ); ?>"><input type="hidden" name="redirect_id" value="<?php echo esc_attr( (string) $redirect['id'] ); ?>"><?php wp_nonce_field( self::DELETE_ACTION . '_' . (int) $redirect['id'] ); ?><button class="button button-link-delete" type="submit"><?php esc_html_e( 'Delete', 'open-seo-toolkit' ); ?></button></form></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php printf(
					/* translators: %1$d is the number of rules shown; %2$d is the total number of matching rules. */
					esc_html__( 'Showing %1$d of %2$d rules. Redirects are checked on front-end requests only.', 'open-seo-toolkit' ),
					esc_html( (string) count( $redirects ) ),
					esc_html( (string) absint( $total ) )
				); ?></p>
				<?php if ( $total_pages > 1 ) : ?><p class="tablenav-pages"><?php if ( $current_page > 1 ) : ?><a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'ost-redirects', 'redirect_search' => $search, 'redirect_status' => $status_filter, 'redirect_page' => $current_page - 1 ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Previous', 'open-seo-toolkit' ); ?></a><?php endif; ?> <span><?php printf(
							/* translators: %1$d is the current results page; %2$d is the total number of results pages. */
							esc_html__( 'Page %1$d of %2$d', 'open-seo-toolkit' ),
							esc_html( (string) absint( $current_page ) ),
							esc_html( (string) absint( $total_pages ) )
						); ?></span> <?php if ( $current_page < $total_pages ) : ?><a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'ost-redirects', 'redirect_search' => $search, 'redirect_status' => $status_filter, 'redirect_page' => $current_page + 1 ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Next', 'open-seo-toolkit' ); ?></a><?php endif; ?></p><?php endif; ?>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Import and export', 'open-seo-toolkit' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:12px">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::EXPORT_ACTION ); ?>">
				<?php wp_nonce_field( self::EXPORT_ACTION ); ?>
				<?php submit_button( __( 'Download CSV', 'open-seo-toolkit' ), 'secondary', 'submit', false ); ?>
			</form>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::IMPORT_ACTION ); ?>">
				<?php wp_nonce_field( self::IMPORT_ACTION ); ?>
				<input type="file" name="redirect_csv" accept=".csv,text/csv" required>
				<?php submit_button( __( 'Import CSV', 'open-seo-toolkit' ), 'secondary', 'submit', false ); ?>
				<p class="description"><?php esc_html_e( 'Imports up to 1,000 rules from a CSV exported here (maximum file size 1 MB). Older CSV files without regex columns remain supported. Existing source rules are skipped; no more than 500 regex rules can be enabled.', 'open-seo-toolkit' ); ?></p>
			</form>
			<h3><?php esc_html_e( 'Import Yoast SEO Premium redirects', 'open-seo-toolkit' ); ?></h3>
			<p><?php esc_html_e( 'Read the local Yoast redirect options and copy up to 5,000 supported same-site rules into Rejima SEO as disabled rules. Review them before enabling. The import leaves Yoast data unchanged; source query matching and unsupported rule formats are skipped.', 'open-seo-toolkit' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::YOAST_IMPORT_ACTION ); ?>">
				<?php wp_nonce_field( self::YOAST_IMPORT_ACTION ); ?>
				<?php submit_button( __( 'Import Yoast redirects as disabled', 'open-seo-toolkit' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	public static function add_redirect() {
		self::require_admin_action( self::ADD_ACTION );
		$source_value = isset( $_POST['source_path'] ) && is_string( $_POST['source_path'] ) ? wp_unslash( $_POST['source_path'] ) : '';
		$target_value = isset( $_POST['target_path'] ) && is_string( $_POST['target_path'] ) ? wp_unslash( $_POST['target_path'] ) : '';
		$status_value = isset( $_POST['status_code'] ) && is_scalar( $_POST['status_code'] ) ? wp_unslash( $_POST['status_code'] ) : 0;
		$preserve_query = isset( $_POST['preserve_query'] ) && is_scalar( $_POST['preserve_query'] ) && '1' === (string) wp_unslash( $_POST['preserve_query'] );
		$is_regex = isset( $_POST['is_regex'] ) && is_scalar( $_POST['is_regex'] ) && '1' === (string) wp_unslash( $_POST['is_regex'] );
		$result = self::store_redirect( $source_value, $target_value, absint( $status_value ), false, true, $preserve_query, $is_regex );
		$pending_id = isset( $_POST['pending_id'] ) && is_scalar( $_POST['pending_id'] ) ? absint( wp_unslash( $_POST['pending_id'] ) ) : 0;
		$pending_type = isset( $_POST['pending_type'] ) && is_scalar( $_POST['pending_type'] ) ? sanitize_key( wp_unslash( $_POST['pending_type'] ) ) : '';
		if ( 'added' === $result && 'slug' === $pending_type ) { self::remove_pending_slug_redirect( $source_value ); }
		elseif ( 'added' === $result && $pending_id ) { self::remove_pending_redirect( $pending_id ); }
		self::redirect_to_page( 'added' === $result ? 'added' : ( 'loop' === $result ? 'loop' : ( 'limit' === $result ? 'limit' : ( 'duplicate' === $result ? 'duplicate' : 'invalid' ) ) ) );
	}

	private static function store_redirect( $source_value, $target_value, $status, $auto_created, $enabled = true, $preserve_query = false, $is_regex = false ) {
		$source = $is_regex ? self::normalize_regex( $source_value ) : self::normalize_path( $source_value );
		$target = self::normalize_path( $target_value );
		if ( ! $source || ! in_array( (int) $status, array( 301, 302, 307, 308, 410, 451 ), true ) ) { return 'invalid'; }
		$status = (int) $status;
		if ( in_array( $status, array( 410, 451 ), true ) ) { $target = ''; $preserve_query = false; }
		elseif ( ! $target || $source === $target ) { return 'invalid'; }
		if ( ! $is_regex && $enabled && $target && self::would_loop( $source, $target ) ) { return 'loop'; }

		global $wpdb;
		if ( $is_regex && $enabled && (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE enabled = 1 AND is_regex = 1', self::table_name() ) ) >= self::MAX_ENABLED_REGEX_RULES ) { return 'limit'; }
		$now = current_time( 'mysql', true );
		$insert = $wpdb->insert(
			self::table_name(),
			array( 'source_hash' => $is_regex ? hash( 'sha256', 'regex:' . $source ) : hash( 'sha256', $source ), 'source_path' => $source, 'target_path' => $target, 'status_code' => $status, 'enabled' => $enabled ? 1 : 0, 'auto_created' => $auto_created ? 1 : 0, 'preserve_query' => $preserve_query ? 1 : 0, 'is_regex' => $is_regex ? 1 : 0, 'created_at' => $now, 'updated_at' => $now ),
			array( '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s' )
		);
		return false === $insert ? 'duplicate' : 'added';
	}

	public static function export_redirects() {
		self::require_admin_action( self::EXPORT_ACTION );
		global $wpdb;
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="open-seo-redirects.csv"' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- php://output is the CSV download response stream.
		$output = fopen( 'php://output', 'w' );
		fputcsv( $output, array( 'source_path', 'target_path', 'status_code', 'enabled', 'preserve_query', 'is_regex' ) );
		$offset = 0;
		do {
			$redirects = $wpdb->get_results( $wpdb->prepare( 'SELECT source_path, target_path, status_code, enabled, preserve_query, is_regex FROM %i ORDER BY id ASC LIMIT %d OFFSET %d', self::table_name(), 500, $offset ), ARRAY_A );
			foreach ( $redirects as $redirect ) { fputcsv( $output, array( $redirect['source_path'], $redirect['target_path'], (int) $redirect['status_code'], (int) $redirect['enabled'], (int) $redirect['preserve_query'], (int) $redirect['is_regex'] ) ); }
			$offset += count( $redirects );
		} while ( count( $redirects ) === 500 );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the php://output CSV response stream.
		fclose( $output );
		exit;
	}

	public static function import_redirects() {
		self::require_admin_action( self::IMPORT_ACTION );
		if ( ! isset( $_FILES['redirect_csv'] ) || ! is_array( $_FILES['redirect_csv'] ) || ! isset( $_FILES['redirect_csv']['error'], $_FILES['redirect_csv']['size'], $_FILES['redirect_csv']['tmp_name'] ) || ! is_string( $_FILES['redirect_csv']['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $_FILES['redirect_csv']['error'] || (int) $_FILES['redirect_csv']['size'] > 1048576 || ! is_uploaded_file( $_FILES['redirect_csv']['tmp_name'] ) ) {
			self::redirect_to_page( 'import_error' );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reads the temporary file from a verified WordPress upload.
		$handle = fopen( $_FILES['redirect_csv']['tmp_name'], 'rb' );
		if ( false === $handle ) { self::redirect_to_page( 'import_error' ); }
		$headers = fgetcsv( $handle, 4096, ',' );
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
		while ( ( $row = fgetcsv( $handle, 4096, ',' ) ) !== false && $row_count < 1000 ) {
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
		if ( $row_count >= 1000 && false !== fgetcsv( $handle, 4096, ',' ) ) { ++$report['invalid']; }
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the verified uploaded CSV stream.
		fclose( $handle );
		set_transient( 'ost_redirect_import_' . get_current_user_id(), $report, MINUTE_IN_SECONDS );
		self::redirect_to_page( 'imported' );
	}

	public static function import_yoast_redirects() {
		self::require_admin_action( self::YOAST_IMPORT_ACTION );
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
				$result = self::store_redirect( $source, $target ? $target : '', $status, false, false, false, $is_regex );
				if ( 'added' === $result ) { ++$report['added']; }
				elseif ( 'duplicate' === $result ) { ++$report['skipped']; }
				else { ++$report['invalid']; }
			}
		}
		if ( 0 === $processed ) { self::redirect_to_page( 'yoast_empty' ); }
		set_transient( 'ost_redirect_yoast_import_' . get_current_user_id(), $report, MINUTE_IN_SECONDS );
		self::redirect_to_page( 'yoast_imported' );
	}

	public static function delete_redirect() {
		$id = isset( $_POST['redirect_id'] ) && is_scalar( $_POST['redirect_id'] ) ? absint( wp_unslash( $_POST['redirect_id'] ) ) : 0;
		self::require_admin_action( self::DELETE_ACTION . '_' . $id );
		if ( ! $id ) {
			self::redirect_to_page( 'invalid' );
		}

		global $wpdb;
		$wpdb->delete( self::table_name(), array( 'id' => $id ), array( '%d' ) );
		self::redirect_to_page( 'deleted' );
	}

	public static function toggle_redirect() {
		$id = isset( $_POST['redirect_id'] ) && is_scalar( $_POST['redirect_id'] ) ? absint( wp_unslash( $_POST['redirect_id'] ) ) : 0;
		self::require_admin_action( self::TOGGLE_ACTION . '_' . $id );
		if ( ! $id ) { self::redirect_to_page( 'invalid' ); }

		global $wpdb;
		$table = self::table_name();
		$redirect = $wpdb->get_row( $wpdb->prepare( "SELECT source_path, target_path, status_code, enabled, is_regex FROM {$table} WHERE id = %d LIMIT 1", $id ), ARRAY_A );
		if ( ! $redirect ) { self::redirect_to_page( 'invalid' ); }
		$enable = ! (int) $redirect['enabled'];
		if ( $enable && ! empty( $redirect['is_regex'] ) && (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE enabled = 1 AND is_regex = 1" ) >= self::MAX_ENABLED_REGEX_RULES ) { self::redirect_to_page( 'limit' ); }
		if ( $enable && empty( $redirect['is_regex'] ) && $redirect['target_path'] && self::would_loop( $redirect['source_path'], $redirect['target_path'] ) ) { self::redirect_to_page( 'loop' ); }
		$wpdb->update( $table, array( 'enabled' => $enable ? 1 : 0, 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $id ), array( '%d', '%s' ), array( '%d' ) );
		self::redirect_to_page( $enable ? 'enabled' : 'disabled' );
	}

	public static function bulk_redirects() {
		self::require_admin_action( self::BULK_ACTION );
		$action = isset( $_POST['bulk_action'] ) && is_scalar( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$raw_ids = isset( $_POST['redirect_ids'] ) && is_array( $_POST['redirect_ids'] ) ? wp_unslash( $_POST['redirect_ids'] ) : array();
		$raw_ids = array_filter( $raw_ids, 'is_scalar' );
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $raw_ids ) ) ) );
		$ids = array_slice( $ids, 0, 100 );
		if ( ! in_array( $action, array( 'enable', 'disable', 'delete' ), true ) || ! $ids ) { self::redirect_to_page( 'bulk_invalid' ); }

		global $wpdb;
		$table = self::table_name();
		$updated = 0;
		$skipped = 0;
		if ( 'delete' === $action ) {
			foreach ( $ids as $id ) { $deleted = $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) ); if ( false !== $deleted && $deleted > 0 ) { ++$updated; } }
			self::redirect_to_page( 'bulk_deleted', array( 'ost_redirect_updated' => $updated ) );
		}
		if ( 'disable' === $action ) {
			foreach ( $ids as $id ) { $result = $wpdb->update( $table, array( 'enabled' => 0, 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $id ), array( '%d', '%s' ), array( '%d' ) ); if ( false !== $result && $result > 0 ) { ++$updated; } }
			self::redirect_to_page( 'bulk_disabled', array( 'ost_redirect_updated' => $updated ) );
		}

		foreach ( $ids as $id ) {
			$redirect = $wpdb->get_row( $wpdb->prepare( "SELECT source_path, target_path, enabled, is_regex FROM {$table} WHERE id = %d LIMIT 1", $id ), ARRAY_A );
			if ( ! $redirect ) { ++$skipped; continue; }
			if ( ! (int) $redirect['enabled'] ) {
				if ( ! empty( $redirect['is_regex'] ) && (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE enabled = 1 AND is_regex = 1" ) >= self::MAX_ENABLED_REGEX_RULES ) { ++$skipped; continue; }
				if ( empty( $redirect['is_regex'] ) && $redirect['target_path'] && self::would_loop( $redirect['source_path'], $redirect['target_path'] ) ) { ++$skipped; continue; }
				$result = $wpdb->update( $table, array( 'enabled' => 1, 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $id ), array( '%d', '%s' ), array( '%d' ) );
				if ( false !== $result && $result > 0 ) { ++$updated; } else { ++$skipped; }
			}
		}
		self::redirect_to_page( 'bulk_enabled', array( 'ost_redirect_updated' => $updated, 'ost_redirect_skipped' => $skipped ) );
	}

	public static function save_404_settings() {
		self::require_admin_action( self::SAVE_404_SETTINGS_ACTION );
		$enabled = isset( $_POST['enabled'] ) && is_scalar( $_POST['enabled'] ) && '1' === (string) wp_unslash( $_POST['enabled'] );
		update_option( 'ost_404_logging_enabled', $enabled ? 1 : 0, false );
		if ( $enabled ) { self::ensure_cleanup_schedule(); }
		if ( ! $enabled && ! self::has_not_found_rows() ) { wp_clear_scheduled_hook( 'ost_cleanup_404_log' ); }
		self::redirect_to_page( '404_settings_saved' );
	}

	public static function ensure_cleanup_schedule() {
		if ( get_option( 'ost_404_logging_enabled', 0 ) && ! wp_next_scheduled( 'ost_cleanup_404_log' ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ost_cleanup_404_log' ); }
	}

	public static function deactivate_cleanup() {
		wp_clear_scheduled_hook( 'ost_cleanup_404_log' );
	}

	public static function clear_404_log() {
		self::require_admin_action( self::CLEAR_404_LOG_ACTION );
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::not_found_table_name() ) );
		if ( ! get_option( 'ost_404_logging_enabled', 0 ) ) { wp_clear_scheduled_hook( 'ost_cleanup_404_log' ); }
		self::redirect_to_page( '404_log_cleared' );
	}

	private static function has_not_found_rows() {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i LIMIT 1', self::not_found_table_name() ) );
	}

	public static function cleanup_expired_not_found_log() {
		self::cleanup_not_found_log();
		if ( ! get_option( 'ost_404_logging_enabled', 0 ) && ! self::has_not_found_rows() ) { wp_clear_scheduled_hook( 'ost_cleanup_404_log' ); }
	}

	public static function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) || ! get_option( 'ost_404_logging_enabled', 0 ) ) { return; }
		$content = '<p>' . esc_html__( 'Rejima SEO can optionally log paths that return a 404 response. When enabled, it stores up to 500 distinct request paths and hit counts locally. A path expires 30 days after its last hit. It does not store query strings, IP addresses, user agents, or referrers. Request paths may contain personal information. Site administrators can view and clear the log under Rejima SEO → Redirects.', 'open-seo-toolkit' ) . '</p>';
		wp_add_privacy_policy_content( __( 'Rejima SEO', 'open-seo-toolkit' ), $content );
	}

	private static function cleanup_not_found_log() {
		if ( get_transient( 'ost_404_log_cleanup' ) ) { return; }
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::NOT_FOUND_RETENTION_DAYS * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_seen < %s', self::not_found_table_name(), $cutoff ) );
		set_transient( 'ost_404_log_cleanup', 1, DAY_IN_SECONDS );
	}

	private static function log_not_found_path() {
		if ( ! get_option( 'ost_404_logging_enabled', 0 ) || ! get_option( 'permalink_structure' ) || ! is_404() ) { return; }
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( $_SERVER['REQUEST_METHOD'] ) : '';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) { return; }
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		$request_path = wp_parse_url( $request_uri, PHP_URL_PATH );
		$path = self::normalize_path( is_string( $request_path ) ? $request_path : '/' );
		if ( ! $path || '/' === $path ) { return; }

		self::cleanup_not_found_log();
		global $wpdb;
		$table = self::not_found_table_name();
		$hash = hash( 'sha256', $path );
		$now = current_time( 'mysql', true );
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (path_hash, request_path, hits, first_seen, last_seen) VALUES (%s, %s, 1, %s, %s) ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = %s', $table, $hash, $path, $now, $now, $now ) );
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		$overflow = max( 0, $count - self::MAX_404_PATHS );
		if ( $overflow ) { $wpdb->query( $wpdb->prepare( 'DELETE FROM %i ORDER BY last_seen ASC, id ASC LIMIT %d', $table, $overflow ) ); }
	}

	private static function require_admin_action( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'open-seo-toolkit' ) );
		}
		check_admin_referer( $action );
	}

	private static function redirect_to_page( $notice, $extra_args = array() ) {
		$args = array_merge( array( 'page' => 'ost-redirects', 'ost_redirect_notice' => sanitize_key( $notice ) ), is_array( $extra_args ) ? $extra_args : array() );
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function normalize_path( $value ) {
		if ( ! is_string( $value ) ) {
			return false;
		}
		$value = trim( $value );
		if ( '' === $value || strlen( $value ) > 4096 || false !== strpos( $value, '\\' ) || preg_match( '/[\x00-\x20\x7f]/', $value ) ) {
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

		$home_path = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		if ( '' !== $home_path && ( $path === $home_path || 0 === strpos( $path, $home_path . '/' ) ) ) {
			$path = substr( $path, strlen( $home_path ) );
		}
		$path = '/' . ltrim( $path, '/' );
		$path = untrailingslashit( $path );
		if ( '' === $path ) {
			$path = '/';
		}

		return strlen( $path ) <= 2048 ? $path : false;
	}

	private static function normalize_regex( $value ) {
		if ( ! is_string( $value ) ) { return false; }
		$value = trim( $value );
		if ( '' === $value || strlen( $value ) > 2048 || preg_match( '/[\x00-\x20\x7f]/', $value ) || false !== strpos( $value, '~' ) || '^' !== substr( $value, 0, 1 ) || '$' !== substr( $value, -1 ) ) { return false; }
		$backslashes = 0;
		for ( $index = strlen( $value ) - 2; $index >= 0 && '\\' === $value[ $index ]; --$index ) { ++$backslashes; }
		if ( 1 === $backslashes % 2 ) { return false; }
		$home_path = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		if ( '' !== $home_path && 0 === strpos( $value, '^' . $home_path ) ) {
			$after_prefix = substr( $value, 1 + strlen( $home_path ), 1 );
			if ( '' === $after_prefix || '/' === $after_prefix ) { $value = '^' . substr( $value, 1 + strlen( $home_path ) ); }
		}
		return false === @preg_match( self::compiled_regex( $value ), '' ) ? false : $value;
	}

	private static function compiled_regex( $pattern ) {
		return '(*LIMIT_MATCH=10000)(*LIMIT_DEPTH=1000)~' . $pattern . '~';
	}

	private static function find_redirect_for_path( $path ) {
		global $wpdb;
		$exact = $wpdb->get_row(
			$wpdb->prepare( 'SELECT id, source_path, target_path, status_code, preserve_query, is_regex FROM %i WHERE source_hash = %s AND source_path = %s AND enabled = 1 AND is_regex = 0 LIMIT 1', self::table_name(), hash( 'sha256', $path ), $path ),
			ARRAY_A
		);
		if ( $exact ) { $exact['resolved_target'] = $exact['target_path']; return $exact; }
		$regexes = $wpdb->get_results( $wpdb->prepare( 'SELECT id, source_path, target_path, status_code, preserve_query, is_regex FROM %i WHERE enabled = 1 AND is_regex = 1 ORDER BY id ASC LIMIT 500', self::table_name() ), ARRAY_A );
		foreach ( $regexes as $regex ) {
			$matches = array();
			if ( 1 !== @preg_match( self::compiled_regex( $regex['source_path'] ), $path, $matches ) ) { continue; }
			$resolved = preg_replace_callback(
				'/\$(?:\{([0-9]+)\}|([0-9]+))/',
				function( $capture ) use ( $matches ) { $group = isset( $capture[1] ) && '' !== $capture[1] ? $capture[1] : ( $capture[2] ?? '0' ); $index = (int) $group; return isset( $matches[ $index ] ) ? $matches[ $index ] : ''; },
				$regex['target_path']
			);
			$regex['resolved_target'] = in_array( (int) $regex['status_code'], array( 410, 451 ), true ) ? '' : self::normalize_path( is_string( $resolved ) ? $resolved : '' );
			if ( false !== $regex['resolved_target'] ) { return $regex; }
		}
		return false;
	}

	private static function would_loop( $source, $target ) {
		$seen = array();
		$path = $target;

		for ( $hop = 0; $hop < 10; ++$hop ) {
			if ( $source === $path || isset( $seen[ $path ] ) ) {
				return true;
			}
			$seen[ $path ] = true;
			$next = self::find_redirect_for_path( $path );
			if ( ! $next || in_array( (int) $next['status_code'], array( 410, 451 ), true ) || '' === $next['resolved_target'] ) {
				return false;
			}
			$path = $next['resolved_target'];
		}

		// Reject very long chains rather than risk hiding a loop beyond the scan limit.
		return true;
	}

	public static function maybe_add_slug_redirect( $post_id, $post_after, $post_before ) {
		if ( ! get_option( 'permalink_structure' ) || ! $post_before instanceof WP_Post || ! $post_after instanceof WP_Post || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( 'publish' !== $post_before->post_status || 'publish' !== $post_after->post_status || $post_before->post_type !== $post_after->post_type || $post_before->post_name === $post_after->post_name ) {
			return;
		}

		$source = self::normalize_path( wp_parse_url( get_permalink( $post_before ), PHP_URL_PATH ) );
		$target = self::normalize_path( wp_parse_url( get_permalink( $post_after ), PHP_URL_PATH ) );
		if ( ! $source || ! $target || $source === $target || self::would_loop( $source, $target ) ) {
			return;
		}
		if ( get_option( 'ost_slug_redirect_prompt', 0 ) ) {
			global $wpdb;
			$existing_source = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE source_hash = %s AND source_path = %s AND is_regex = 0 LIMIT 1', self::table_name(), hash( 'sha256', $source ), $source ) );
			if ( ! $existing_source ) { self::queue_pending_slug_redirect( $post_id, $source, $target, get_the_title( $post_after ) ); }
			return;
		}

		self::store_redirect( $source, $target, 301, true );
	}

	public static function maybe_redirect() {
		if ( is_admin() || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() || is_robots() ) {
			return;
		}
		if ( ! get_option( 'permalink_structure' ) ) { self::log_not_found_path(); return; }

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		$request_path = wp_parse_url( $request_uri, PHP_URL_PATH );
		$source       = self::normalize_path( is_string( $request_path ) ? $request_path : '/' );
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
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_hit = %s WHERE id = %d', self::table_name(), current_time( 'mysql', true ), (int) $redirect['id'] ) );
		if ( in_array( $status, array( 410, 451 ), true ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The validated status is wp_die() response metadata, not output content.
			wp_die( esc_html__( 'This URL is no longer available.', 'open-seo-toolkit' ), esc_html__( 'Content unavailable', 'open-seo-toolkit' ), array( 'response' => absint( $status ), 'back_link' => false ) );
		}

		if ( ! $redirect['resolved_target'] || self::would_loop( $source, $redirect['resolved_target'] ) ) { return; }
		$destination = home_url( $redirect['resolved_target'] );
		if ( ! empty( $redirect['preserve_query'] ) && isset( $_SERVER['QUERY_STRING'] ) && is_string( $_SERVER['QUERY_STRING'] ) && '' !== $_SERVER['QUERY_STRING'] ) {
			$query_args = array();
			wp_parse_str( wp_unslash( $_SERVER['QUERY_STRING'] ), $query_args );
			if ( $query_args ) { $destination = add_query_arg( $query_args, $destination ); }
		}
		wp_safe_redirect( $destination, $status, 'Rejima SEO' );
		exit;
	}
}
