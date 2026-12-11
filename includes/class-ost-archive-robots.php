<?php
/**
 * Site-wide noindex controls for archive views.
 *
 * @package Open_SEO_Toolkit
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class OST_Archive_Robots {
	const OPTION_KEY = 'ost_archive_robots';
	const SAVE_ACTION = 'ost_save_archive_robots';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 140 );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( __CLASS__, 'save' ) );
		add_filter( 'wp_robots', array( __CLASS__, 'filter_robots' ), 30 );
	}

	private static function public_archive_types() {
		$registered = get_post_types( array( 'public' => true, 'publicly_queryable' => true ), 'objects' );
		$types = array();
		foreach ( $registered as $name => $object ) {
			if ( 'attachment' !== $name && ! empty( $object->has_archive ) ) { $types[ $name ] = $object; }
		}
		return $types;
	}

	private static function settings() {
		$stored = get_option( self::OPTION_KEY, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$archive_types = self::public_archive_types();
		$selected = isset( $stored['post_types'] ) && is_array( $stored['post_types'] ) ? array_filter( $stored['post_types'], 'is_scalar' ) : array();
		return array(
			'search' => ! empty( $stored['search'] ),
			'author' => ! empty( $stored['author'] ),
			'date' => ! empty( $stored['date'] ),
			'post_types' => array_values( array_intersect( array_unique( array_map( 'sanitize_key', $selected ) ), array_keys( $archive_types ) ) ),
		);
	}

	public static function add_menu() {
		add_submenu_page( 'open-seo-toolkit', __( 'Archive robots', 'open-seo-toolkit' ), __( 'Archive robots', 'open-seo-toolkit' ), 'manage_options', 'ost-archive-robots', array( __CLASS__, 'render_page' ) );
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to change archive robots settings.', 'open-seo-toolkit' ) ); }
		$settings = self::settings();
		$notice = isset( $_GET['ost_archive_robots_notice'] ) && is_string( $_GET['ost_archive_robots_notice'] ) ? sanitize_key( wp_unslash( $_GET['ost_archive_robots_notice'] ) ) : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Archive robots', 'open-seo-toolkit' ); ?></h1>
			<p><?php esc_html_e( 'Choose archive views that should include a noindex directive. Existing per-post and per-term controls continue to apply. Rejima SEO only adds these directives while it owns SEO output; if another supported SEO plugin is active, its robots settings take precedence.', 'open-seo-toolkit' ); ?></p>
			<?php if ( 'saved' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Archive robots settings saved.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>">
				<?php wp_nonce_field( self::SAVE_ACTION ); ?>
				<fieldset><legend><strong><?php esc_html_e( 'Built-in archive views', 'open-seo-toolkit' ); ?></strong></legend>
					<label style="display:block;margin:8px 0"><input type="checkbox" name="archive_robots[search]" value="1" <?php checked( $settings['search'] ); ?>> <?php esc_html_e( 'Search results', 'open-seo-toolkit' ); ?></label>
					<label style="display:block;margin:8px 0"><input type="checkbox" name="archive_robots[author]" value="1" <?php checked( $settings['author'] ); ?>> <?php esc_html_e( 'Author archives', 'open-seo-toolkit' ); ?></label>
					<label style="display:block;margin:8px 0"><input type="checkbox" name="archive_robots[date]" value="1" <?php checked( $settings['date'] ); ?>> <?php esc_html_e( 'Date archives', 'open-seo-toolkit' ); ?></label>
				</fieldset>
				<?php if ( self::public_archive_types() ) : ?>
					<fieldset style="margin-top:20px"><legend><strong><?php esc_html_e( 'Public post type archives', 'open-seo-toolkit' ); ?></strong></legend>
						<?php foreach ( self::public_archive_types() as $name => $object ) : ?><label style="display:block;margin:8px 0"><input type="checkbox" name="archive_robots[post_types][]" value="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $name, $settings['post_types'], true ) ); ?>> <?php echo esc_html( $object->labels->name ); ?></label><?php endforeach; ?>
					</fieldset>
				<?php endif; ?>
				<?php submit_button( __( 'Save archive robots settings', 'open-seo-toolkit' ) ); ?>
			</form>
		</div>
		<?php
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to save archive robots settings.', 'open-seo-toolkit' ) ); }
		check_admin_referer( self::SAVE_ACTION );
		$posted = isset( $_POST['archive_robots'] ) && is_array( $_POST['archive_robots'] ) ? wp_unslash( $_POST['archive_robots'] ) : array();
		$posted_types = isset( $posted['post_types'] ) && is_array( $posted['post_types'] ) ? array_filter( $posted['post_types'], 'is_scalar' ) : array();
		$settings = array(
			'search' => isset( $posted['search'] ) && is_scalar( $posted['search'] ) && '1' === (string) $posted['search'] ? 1 : 0,
			'author' => isset( $posted['author'] ) && is_scalar( $posted['author'] ) && '1' === (string) $posted['author'] ? 1 : 0,
			'date' => isset( $posted['date'] ) && is_scalar( $posted['date'] ) && '1' === (string) $posted['date'] ? 1 : 0,
			'post_types' => array_values( array_intersect( array_unique( array_map( 'sanitize_key', $posted_types ) ), array_keys( self::public_archive_types() ) ) ),
		);
		update_option( self::OPTION_KEY, $settings, false );
		wp_safe_redirect( add_query_arg( array( 'page' => 'ost-archive-robots', 'ost_archive_robots_notice' => 'saved' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function filter_robots( $robots ) {
		if ( is_admin() || ! is_array( $robots ) || ! Open_SEO_Toolkit::toolkit_owns_output() ) { return $robots; }
		$settings = self::settings();
		$should_noindex = ( is_search() && $settings['search'] ) || ( is_author() && $settings['author'] ) || ( is_date() && $settings['date'] );
		if ( ! $should_noindex && is_post_type_archive() ) {
			$archive = get_queried_object();
			$should_noindex = $archive instanceof WP_Post_Type && in_array( $archive->name, $settings['post_types'], true );
		}
		if ( $should_noindex ) { unset( $robots['index'] ); $robots['noindex'] = true; }
		return $robots;
	}
}
