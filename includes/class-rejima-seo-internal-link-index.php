<?php
/**
 * Local internal-link inventory for Rejima SEO.
 *
 * @package Rejima_SEO
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Rejima_SEO_Internal_Link_Index {
	const DB_VERSION = 1;
	const CACHE_GROUP = 'rejima_seo_links';
	const BATCH_SIZE = 5;
	const MAX_LINKS_PER_POST = 100;
	const REBUILD_ACTION = 'rejima_seo_rebuild_internal_link_index';
	private static $target_cache = array();

	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_upgrade' ), 6 );
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 100 );
		add_action( 'admin_post_' . self::REBUILD_ACTION, array( __CLASS__, 'start_rebuild' ) );
		add_action( 'rejima_seo_internal_links_scan_batch', array( __CLASS__, 'scan_batch' ) );
		add_action( 'rejima_seo_internal_links_index_post', array( __CLASS__, 'index_saved_post_async' ) );
		add_action( 'save_post', array( __CLASS__, 'index_saved_post' ), 20, 3 );
		add_action( 'before_delete_post', array( __CLASS__, 'remove_deleted_post' ) );
	}

	public static function activate() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE {$table} (
			source_id bigint(20) unsigned NOT NULL,
			target_id bigint(20) unsigned NOT NULL,
			link_count int(10) unsigned NOT NULL DEFAULT 1,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (source_id,target_id),
			KEY target_id (target_id)
		) {$charset_collate};";
		dbDelta( $sql );
		wp_cache_delete( 'last_changed', self::CACHE_GROUP );
		update_option( 'rejima_seo_internal_link_db_version', self::DB_VERSION, false );
	}

	public static function maybe_upgrade() {
		if ( ! get_option( 'rejima_seo_prefix_migrated' ) ) { return; }
		if ( (int) get_option( 'rejima_seo_internal_link_db_version', 0 ) < self::DB_VERSION ) { self::activate(); }
		if ( 'running' === get_option( 'rejima_seo_internal_link_scan_status' ) && ! wp_next_scheduled( 'rejima_seo_internal_links_scan_batch' ) ) {
			wp_schedule_single_event( time() + 5, 'rejima_seo_internal_links_scan_batch' );
		}
	}

	private static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'rejima_seo_internal_links';
	}

	private static function public_post_types() {
		$types = array_values( get_post_types( array( 'public' => true ), 'names' ) );
		return array_values( array_diff( $types, array( 'attachment' ) ) );
	}

	private static function normalize_host( $host ) {
		$host = strtolower( (string) $host );
		return preg_replace( '/^www\./', '', $host );
	}

	private static function internal_target_id( $href, $source_url, $site_host ) {
		$href = trim( html_entity_decode( (string) $href, ENT_QUOTES | ENT_HTML5, get_option( 'blog_charset' ) ? get_option( 'blog_charset' ) : 'UTF-8' ) );
		if ( '' === $href || preg_match( '/^(?:#|mailto:|tel:|javascript:|data:)/i', $href ) ) { return 0; }
		if ( 0 === strpos( $href, '//' ) ) { $href = wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) . ':' . $href; }
		$parts = wp_parse_url( $href );
		if ( false === $parts ) { return 0; }
		if ( ! empty( $parts['host'] ) ) {
			if ( self::normalize_host( $parts['host'] ) !== $site_host ) { return 0; }
			$url = $href;
		} elseif ( isset( $href[0] ) && '/' === $href[0] ) {
			$url = home_url( $href );
		} else {
			return 0;
		}
		$cache_key = get_current_blog_id() . ':' . wp_cache_get_last_changed( 'posts' ) . ':' . $url;
		if ( array_key_exists( $cache_key, self::$target_cache ) ) { return self::$target_cache[ $cache_key ]; }
		$target_id = url_to_postid( $url );
		if ( ! $target_id && untrailingslashit( $url ) === untrailingslashit( home_url( '/' ) ) ) { $target_id = absint( get_option( 'page_on_front' ) ); }
		if ( ! $target_id ) { self::$target_cache[ $cache_key ] = 0; return 0; }
		$target = get_post( $target_id );
		if ( ! $target || 'publish' !== $target->post_status || ! is_post_type_viewable( $target->post_type ) ) { self::$target_cache[ $cache_key ] = 0; return 0; }
		self::$target_cache[ $cache_key ] = (int) $target_id;
		return (int) $target_id;
	}

	private static function extract_targets( $post ) {
		$targets = array();
		$content = substr( (string) $post->post_content, 0, 1000000 );
		if ( ! preg_match_all( '/<a\b[^>]*\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/is', $content, $matches, PREG_SET_ORDER ) ) { return $targets; }
		$site_host = self::normalize_host( wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$source_url = get_permalink( $post );
		if ( ! $source_url || ! $site_host ) { return $targets; }
		$considered = 0;
		foreach ( $matches as $match ) {
			if ( $considered >= self::MAX_LINKS_PER_POST ) { break; }
			++$considered;
			$href = '';
			foreach ( array( 1, 2, 3 ) as $index ) { if ( isset( $match[ $index ] ) && '' !== $match[ $index ] ) { $href = $match[ $index ]; break; } }
			$target_id = self::internal_target_id( $href, $source_url, $site_host );
			if ( $target_id && $target_id !== (int) $post->ID ) {
				if ( ! isset( $targets[ $target_id ] ) ) { $targets[ $target_id ] = 0; }
				++$targets[ $target_id ];
			}
		}
		return $targets;
	}

	private static function index_post( $post ) {
		global $wpdb;
		$post = $post instanceof WP_Post ? $post : get_post( $post );
		if ( ! $post ) { return; }
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Replace the indexed edges for this source only.
		$wpdb->delete( $table, array( 'source_id' => (int) $post->ID ), array( '%d' ) );
		if ( 'publish' !== $post->post_status || ! is_post_type_viewable( $post->post_type ) || 'attachment' === $post->post_type ) {
			wp_cache_delete( 'last_changed', self::CACHE_GROUP );
			return;
		}
		$now = current_time( 'mysql', true );
		foreach ( self::extract_targets( $post ) as $target_id => $link_count ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert a counted edge in the plugin index, invalidated after the batch.
			$wpdb->insert( $table, array( 'source_id' => (int) $post->ID, 'target_id' => (int) $target_id, 'link_count' => (int) $link_count, 'updated_at' => $now ), array( '%d', '%d', '%d', '%s' ) );
		}
		wp_cache_delete( 'last_changed', self::CACHE_GROUP );
	}

	public static function index_saved_post( $post_id, $post, $update ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) { return; }
		$args = array( (int) $post_id );
		if ( ! wp_next_scheduled( 'rejima_seo_internal_links_index_post', $args ) ) { wp_schedule_single_event( time() + 5, 'rejima_seo_internal_links_index_post', $args ); }
	}

	public static function index_saved_post_async( $post_id ) {
		self::index_post( (int) $post_id );
	}

	public static function remove_deleted_post( $post_id ) {
		global $wpdb;
		$table = self::table_name();
		wp_clear_scheduled_hook( 'rejima_seo_internal_links_index_post', array( (int) $post_id ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Remove both incoming and outgoing edges in one operation.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE source_id = %d OR target_id = %d', $table, (int) $post_id, (int) $post_id ) );
		wp_cache_delete( 'last_changed', self::CACHE_GROUP );
	}

	public static function start_rebuild() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to rebuild this index.', 'rejima-seo' ) ); }
		check_admin_referer( self::REBUILD_ACTION );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Clear the derived index for an explicitly requested rebuild.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table_name() ) );
		wp_cache_delete( 'last_changed', self::CACHE_GROUP );
		update_option( 'rejima_seo_internal_link_scan_cursor', 0, false );
		update_option( 'rejima_seo_internal_link_scan_status', 'running', false );
		wp_clear_scheduled_hook( 'rejima_seo_internal_links_scan_batch' );
		wp_schedule_single_event( time() + 5, 'rejima_seo_internal_links_scan_batch' );
		wp_safe_redirect( admin_url( 'admin.php?page=rejima-seo-internal-links&rejima_seo_scan=started' ) );
		exit;
	}

	private static function next_batch_ids( $after_id ) {
		global $wpdb;
		$types = self::public_post_types();
		if ( ! $types ) { return array(); }
		$placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$args = array_merge( array( $wpdb->posts, (int) $after_id ), $types, array( self::BATCH_SIZE ) );
		return array_map(
			'intval',
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Keyset pagination for a single-use scan cursor. Reusing an old batch could skip posts.
			$wpdb->get_col(
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The argument array includes one bound value for each generated post-type placeholder.
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only a generated list of %s tokens is interpolated.
					"SELECT ID FROM %i WHERE ID > %d AND post_type IN ({$placeholders}) AND post_status = 'publish' ORDER BY ID ASC LIMIT %d",
					$args
				)
			)
		);
	}

	public static function scan_batch() {
		if ( 'running' !== get_option( 'rejima_seo_internal_link_scan_status' ) ) { return; }
		$ids = self::next_batch_ids( (int) get_option( 'rejima_seo_internal_link_scan_cursor', 0 ) );
		if ( ! $ids ) {
			update_option( 'rejima_seo_internal_link_scan_status', 'complete', false );
			wp_clear_scheduled_hook( 'rejima_seo_internal_links_scan_batch' );
			return;
		}
		foreach ( $ids as $post_id ) { self::index_post( $post_id ); }
		update_option( 'rejima_seo_internal_link_scan_cursor', max( $ids ), false );
		if ( count( $ids ) < self::BATCH_SIZE ) {
			update_option( 'rejima_seo_internal_link_scan_status', 'complete', false );
			wp_clear_scheduled_hook( 'rejima_seo_internal_links_scan_batch' );
			return;
		}
		wp_clear_scheduled_hook( 'rejima_seo_internal_links_scan_batch' );
		wp_schedule_single_event( time() + 5, 'rejima_seo_internal_links_scan_batch' );
	}

	public static function counts( $post_id ) {
		global $wpdb;
		$table = self::table_name();
		$key = md5( wp_cache_get_last_changed( self::CACHE_GROUP ) . ':' . (int) $post_id );
		$counts = wp_cache_get( $key, self::CACHE_GROUP );
		if ( false !== $counts ) { return $counts; }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Both edge counts come from the plugin index and share an invalidation key.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COALESCE((SELECT SUM(link_count) FROM %i WHERE target_id = %d), 0) AS inbound, COALESCE((SELECT SUM(link_count) FROM %i WHERE source_id = %d), 0) AS outbound", $table, (int) $post_id, $table, (int) $post_id ), ARRAY_A );
		$counts = array( 'inbound' => $row ? (int) $row['inbound'] : 0, 'outbound' => $row ? (int) $row['outbound'] : 0 );
		if ( $row ) { wp_cache_set( $key, $counts, self::CACHE_GROUP, 5 * MINUTE_IN_SECONDS ); }
		return $counts;
	}

	public static function add_menu() {
		add_submenu_page( 'rejima-seo', __( 'Internal links', 'rejima-seo' ), __( 'Internal links', 'rejima-seo' ), 'manage_options', 'rejima-seo-internal-links', array( __CLASS__, 'render_page' ) );
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to view this page.', 'rejima-seo' ) ); }
		$status = get_option( 'rejima_seo_internal_link_scan_status', 'not_started' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Internal links', 'rejima-seo' ); ?></h1>
			<p><?php esc_html_e( 'This local report counts absolute and root-relative links between saved content on this site. It does not crawl rendered pages or inspect links added only by a theme, shortcode, or external service. Each post stores at most 100 links; the report lists up to 100 items. Background progress depends on WordPress scheduled events.', 'rejima-seo' ); ?></p>
			<?php if ( 'running' === $status ) : ?>
				<div class="notice notice-info inline"><p><?php printf(
					/* translators: %d is the highest content ID processed by the background scan. */
					esc_html__( 'The background scan is running. It has reached content ID %d; this page may be refreshed to see progress.', 'rejima-seo' ),
					esc_html( (string) absint( get_option( 'rejima_seo_internal_link_scan_cursor', 0 ) ) )
				); ?></p></div>
			<?php elseif ( 'complete' === $status ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'The link index is ready and will refresh as published content is saved.', 'rejima-seo' ); ?></p></div>
			<?php else : ?>
				<p><?php esc_html_e( 'Build the index to scan existing published posts, pages, products, and other public content types.', 'rejima-seo' ); ?></p>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Rebuilding clears the current derived index first. The report stays hidden until the background scan is complete.', 'rejima-seo' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::REBUILD_ACTION ); ?>">
				<?php wp_nonce_field( self::REBUILD_ACTION ); ?>
				<?php submit_button( __( 'Build or rebuild link index', 'rejima-seo' ), 'secondary', 'submit', false ); ?>
			</form>
			<?php if ( 'complete' === $status ) : self::render_report(); endif; ?>
		</div>
		<?php
	}

	private static function render_report() {
		global $wpdb;
		$types = self::public_post_types();
		if ( ! $types ) { echo '<p>' . esc_html__( 'No public content types are available.', 'rejima-seo' ) . '</p>'; return; }
		$placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$table = self::table_name();
		$args = array_merge( array( $wpdb->posts, $table, $table, $wpdb->postmeta ), $types );
		$key = 'report:' . md5( wp_cache_get_last_changed( self::CACHE_GROUP ) . ':' . wp_cache_get_last_changed( 'posts' ) . ':' . implode( ',', $types ) );
		$rows = wp_cache_get( $key, self::CACHE_GROUP );
		if ( false === $rows ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Cached report joins both directions of the plugin index and returns only 100 rows.
			$rows = $wpdb->get_results(
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The argument array includes one bound value for each generated post-type placeholder.
				$wpdb->prepare(
					"SELECT p.ID, p.post_title, p.post_type, p.post_modified_gmt, COALESCE(incoming.total, 0) AS inbound, COALESCE(outgoing.total, 0) AS outbound, COALESCE(cornerstone.flag, 0) AS cornerstone
					FROM %i p
					LEFT JOIN ( SELECT target_id, SUM(link_count) AS total FROM %i GROUP BY target_id ) incoming ON incoming.target_id = p.ID
					LEFT JOIN ( SELECT source_id, SUM(link_count) AS total FROM %i GROUP BY source_id ) outgoing ON outgoing.source_id = p.ID
					LEFT JOIN ( SELECT post_id, 1 AS flag FROM %i WHERE meta_key = '_rejima_seo_cornerstone' AND meta_value = '1' GROUP BY post_id ) cornerstone ON cornerstone.post_id = p.ID
					WHERE p.post_status = 'publish' AND p.post_type IN " .
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only %s tokens, with one bound parameter per type.
					"({$placeholders}) ORDER BY inbound ASC, p.post_modified_gmt ASC LIMIT 100",
					$args
				)
			);
			if ( ! $wpdb->last_error ) { wp_cache_set( $key, $rows, self::CACHE_GROUP, 5 * MINUTE_IN_SECONDS ); }
		}
		if ( ! $rows ) { echo '<p>' . esc_html__( 'No published content is available for this report.', 'rejima-seo' ) . '</p>'; return; }
		?>
		<h2><?php esc_html_e( 'Content with the fewest inbound links', 'rejima-seo' ); ?></h2>
		<p><?php esc_html_e( 'Possible orphans appear first. Counts exclude self-links and use the latest indexed post content.', 'rejima-seo' ); ?></p>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Content', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Type', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Inbound', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Outbound', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Cornerstone', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Last updated', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Action', 'rejima-seo' ); ?></th></tr></thead><tbody>
		<?php foreach ( $rows as $row ) : ?>
			<tr>
				<td><?php echo esc_html( $row->post_title ? $row->post_title : __( '(no title)', 'rejima-seo' ) ); ?><?php if ( 0 === (int) $row->inbound ) : ?> <strong><?php esc_html_e( 'Possible orphan', 'rejima-seo' ); ?></strong><?php endif; ?></td>
				<td><?php echo esc_html( $row->post_type ); ?></td>
				<td><?php echo absint( $row->inbound ); ?></td>
				<td><?php echo absint( $row->outbound ); ?></td>
				<td><?php echo (int) $row->cornerstone ? esc_html__( 'Yes', 'rejima-seo' ) : esc_html__( 'No', 'rejima-seo' ); ?></td>
				<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $row->post_modified_gmt, true ) ); ?></td>
				<td><a href="<?php echo esc_url( get_edit_post_link( $row->ID ) ); ?>"><?php esc_html_e( 'Edit', 'rejima-seo' ); ?></a></td>
			</tr>
		<?php endforeach; ?>
		</tbody></table>
		<?php
	}
}
