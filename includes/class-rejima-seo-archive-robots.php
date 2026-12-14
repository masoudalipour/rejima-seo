<?php
/**
 * Site-wide noindex controls for archive views.
 *
 * @package Rejima_SEO
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Rejima_SEO_Archive_Robots {
	const OPTION_KEY = 'rejima_seo_archive_robots';
	const SAVE_ACTION = 'rejima_seo_save_archive_robots';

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

	private static function taxonomies() {
		return get_taxonomies( array( 'public' => true, 'publicly_queryable' => true ), 'objects' );
	}

	private static function selected( $value, $registered ) {
		$value = is_array( $value ) ? array_filter( $value, 'is_string' ) : array();
		return array_values( array_intersect( array_keys( $registered ), $value ) );
	}

	private static function settings() {
		$stored = get_option( self::OPTION_KEY, array() );
		return array(
			'search'       => ! empty( $stored['search'] ),
			'author'       => ! empty( $stored['author'] ),
			'author_ids'   => wp_parse_id_list( $stored['author_ids'] ?? array() ),
			'empty_author' => ! empty( $stored['empty_author'] ),
			'date'         => ! empty( $stored['date'] ),
			'post_types'   => self::selected( $stored['post_types'] ?? array(), self::public_archive_types() ),
			'taxonomies'   => self::selected( $stored['taxonomies'] ?? array(), self::taxonomies() ),
		);
	}

	public static function import_yoast( $source ) {
		$stored = get_option( self::OPTION_KEY, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$changes = array();
		$flags = array(
			'author'       => 'noindex-author-wpseo',
			'empty_author' => 'noindex-author-noposts-wpseo',
			'date'         => 'noindex-archive-wpseo',
		);
		foreach ( $flags as $field => $key ) {
			if ( ! array_key_exists( $field, $stored ) && isset( $source[ $key ] ) && in_array( $source[ $key ], array( true, false, 1, 0, '1', '0' ), true ) ) {
				$changes[ $field ] = (int) $source[ $key ];
			}
		}

		if ( ! array_key_exists( 'author_ids', $stored ) ) {
			$authors = get_users( array(
				'fields'     => 'ID',
				'count_total' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One-time administrator import of an external metadata flag. Return only matching IDs.
				'meta_query' => array( array( 'key' => 'wpseo_noindex_author', 'value' => 'on' ) ),
			) );
			if ( $authors ) {
				$changes['author_ids'] = wp_parse_id_list( $authors );
			}
		}

		$groups = array(
			'post_types' => array( 'noindex-ptarchive-', self::public_archive_types() ),
			'taxonomies' => array( 'noindex-tax-', self::taxonomies() ),
		);
		foreach ( $groups as $field => $group ) {
			if ( array_key_exists( $field, $stored ) ) {
				continue;
			}
			list( $prefix, $objects ) = $group;
			foreach ( array_keys( $objects ) as $name ) {
				if ( in_array( $source[ $prefix . $name ] ?? null, array( true, 1, '1' ), true ) ) {
					$changes[ $field ][] = $name;
				}
			}
		}
		if ( $changes && update_option( self::OPTION_KEY, $stored + $changes, false ) ) {
			return count( $changes );
		}
		return 0;
	}

	public static function sitemap_exclusions( $taxonomies, $excluded ) {
		$hidden = array_intersect( $taxonomies, self::settings()['taxonomies'] );
		if ( ! $hidden ) {
			return $excluded;
		}
		// Explicit term-level index choices override the taxonomy default.
		$ids = get_terms( array(
			'taxonomy'   => array_values( $hidden ),
			'fields'     => 'ids',
			'hide_empty' => true,
			'update_term_meta_cache' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only hidden taxonomies need this ID lookup to honor explicit per-term opt-ins.
			'meta_query' => array(
				'relation' => 'OR',
				array( 'key' => '_rejima_seo_noindex', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_rejima_seo_noindex', 'compare' => '!=', 'value' => '0' ),
			),
		) );
		return is_wp_error( $ids ) ? $excluded : array_unique( array_merge( $excluded, $ids ) );
	}

	public static function archive_hidden( $type ) {
		return in_array( $type, self::settings()['post_types'], true );
	}

	public static function add_menu() {
		add_submenu_page( 'rejima-seo', __( 'Archive robots', 'rejima-seo' ), __( 'Archive robots', 'rejima-seo' ), 'manage_options', 'rejima-seo-archive-robots', array( __CLASS__, 'render_page' ) );
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to change archive robots settings.', 'rejima-seo' ) ); }
		$settings = self::settings();
		$notice = Rejima_SEO::query_key( 'rejima_seo_archive_robots_notice' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Archive robots', 'rejima-seo' ); ?></h1>
			<p><?php esc_html_e( 'Choose archive views that should include a noindex directive. Existing per-post and per-term controls continue to apply. Rejima SEO only adds these directives while it owns SEO output; if another supported SEO plugin is active, its robots settings take precedence.', 'rejima-seo' ); ?></p>
			<?php if ( 'saved' === $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Archive robots settings saved.', 'rejima-seo' ); ?></p></div><?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>">
				<?php wp_nonce_field( self::SAVE_ACTION ); ?>
				<fieldset><legend><strong><?php esc_html_e( 'Built-in archive views', 'rejima-seo' ); ?></strong></legend>
					<label style="display:block;margin:8px 0"><input type="checkbox" name="archive_robots[search]" value="1" <?php checked( $settings['search'] ); ?>> <?php esc_html_e( 'Search results', 'rejima-seo' ); ?></label>
					<label style="display:block;margin:8px 0"><input type="checkbox" name="archive_robots[author]" value="1" <?php checked( $settings['author'] ); ?>> <?php esc_html_e( 'Author archives', 'rejima-seo' ); ?></label>
					<label style="display:block;margin:8px 0"><input type="checkbox" name="archive_robots[empty_author]" value="1" <?php checked( $settings['empty_author'] ); ?>> <?php esc_html_e( 'Author archives without published posts', 'rejima-seo' ); ?></label>
					<label for="rejima-seo-noindex-author-ids"><?php esc_html_e( 'Additional author IDs to noindex, separated by commas', 'rejima-seo' ); ?></label>
					<input type="text" class="regular-text" id="rejima-seo-noindex-author-ids" name="archive_robots[author_ids]" value="<?php echo esc_attr( implode( ', ', $settings['author_ids'] ) ); ?>">
					<label style="display:block;margin:8px 0"><input type="checkbox" name="archive_robots[date]" value="1" <?php checked( $settings['date'] ); ?>> <?php esc_html_e( 'Date archives', 'rejima-seo' ); ?></label>
				</fieldset>
				<?php if ( self::public_archive_types() ) : ?>
					<fieldset style="margin-top:20px"><legend><strong><?php esc_html_e( 'Public post type archives', 'rejima-seo' ); ?></strong></legend>
						<?php foreach ( self::public_archive_types() as $name => $object ) : ?><label style="display:block;margin:8px 0"><input type="checkbox" name="archive_robots[post_types][]" value="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $name, $settings['post_types'], true ) ); ?>> <?php echo esc_html( $object->labels->name ); ?></label><?php endforeach; ?>
					</fieldset>
				<?php endif; ?>
				<fieldset style="margin-top:20px">
					<legend><strong><?php esc_html_e( 'Taxonomy archives', 'rejima-seo' ); ?></strong></legend>
					<p><?php esc_html_e( 'Selected taxonomies are excluded from sitemaps. Individual terms can override this setting.', 'rejima-seo' ); ?></p>
					<?php foreach ( self::taxonomies() as $name => $taxonomy ) : ?>
						<label style="display:block;margin:8px 0">
							<input type="checkbox" name="archive_robots[taxonomies][]" value="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $name, $settings['taxonomies'], true ) ); ?>>
							<?php echo esc_html( $taxonomy->labels->name ); ?>
						</label>
					<?php endforeach; ?>
				</fieldset>
				<?php submit_button( __( 'Save archive robots settings', 'rejima-seo' ) ); ?>
			</form>
		</div>
		<?php
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to save archive robots settings.', 'rejima-seo' ) ); }
		check_admin_referer( self::SAVE_ACTION );
		$posted = isset( $_POST['archive_robots'] ) && is_array( $_POST['archive_robots'] ) ? map_deep( wp_unslash( $_POST['archive_robots'] ), 'sanitize_text_field' ) : array();
		$settings = array(
			'author_ids' => isset( $posted['author_ids'] ) && is_string( $posted['author_ids'] ) ? array_filter( wp_parse_id_list( $posted['author_ids'] ) ) : array(),
			'post_types' => self::selected( $posted['post_types'] ?? array(), self::public_archive_types() ),
			'taxonomies' => self::selected( $posted['taxonomies'] ?? array(), self::taxonomies() ),
		);
		foreach ( array( 'search', 'author', 'empty_author', 'date' ) as $flag ) {
			$settings[ $flag ] = (int) ( '1' === ( $posted[ $flag ] ?? '' ) );
		}
		update_option( self::OPTION_KEY, $settings, false );
		wp_safe_redirect( add_query_arg( array( 'page' => 'rejima-seo-archive-robots', 'rejima_seo_archive_robots_notice' => 'saved' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function filter_robots( $robots ) {
		if ( is_admin() || ! is_array( $robots ) || ! Rejima_SEO::toolkit_owns_output() ) { return $robots; }
		$settings = self::settings();
		$should_noindex = ( is_search() && $settings['search'] ) || ( is_author() && $settings['author'] ) || ( is_date() && $settings['date'] );
		if ( is_author() && ! $should_noindex ) {
			$author = get_queried_object_id();
			$should_noindex = in_array( $author, $settings['author_ids'], true ) || ( $settings['empty_author'] && ( ! $author || ! count_user_posts( $author, 'post', true ) ) );
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term && in_array( $term->taxonomy, $settings['taxonomies'], true ) ) {
				$should_noindex = $should_noindex || '0' !== get_term_meta( $term->term_id, '_rejima_seo_noindex', true );
			}
		} elseif ( is_post_type_archive() && ! is_search() ) {
			$types = (array) get_query_var( 'post_type' );
			$should_noindex = $should_noindex || in_array( reset( $types ), $settings['post_types'], true );
		}
		if ( $should_noindex ) { unset( $robots['index'] ); $robots['noindex'] = true; }
		return $robots;
	}
}
