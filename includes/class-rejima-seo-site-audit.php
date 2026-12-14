<?php
/**
 * Local WordPress SEO health checks for Rejima SEO.
 *
 * @package Rejima_SEO
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Rejima_SEO_Site_Audit {
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 120 );
	}

	public static function add_menu() {
		add_submenu_page( 'rejima-seo', __( 'SEO Audit', 'rejima-seo' ), __( 'SEO Audit', 'rejima-seo' ), 'manage_options', 'rejima-seo-site-audit', array( __CLASS__, 'render_page' ) );
	}

	private static function active_seo_plugins() {
		$known = array( 'wordpress-seo', 'wordpress-seo-premium', 'surerank', 'seo-by-rank-math', 'all-in-one-seo-pack', 'aioseo', 'autodescription', 'wp-seopress', 'slim-seo' );
		$active = (array) get_option( 'active_plugins', array() );
		$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		$found = array();
		foreach ( $active as $plugin_file ) {
			$directory = strtolower( dirname( $plugin_file ) );
			if ( in_array( $directory, $known, true ) ) { $found[] = $directory; }
		}
		return array_values( array_unique( $found ) );
	}

	private static function count_missing_descriptions() {
		global $wpdb;
		$post_types = array_values( array_diff( get_post_types( array( 'public' => true ), 'names' ), array( 'attachment' ) ) );
		if ( ! $post_types ) { return 0; }
		$placeholders = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );
		$args = array_merge( array( $wpdb->posts, $wpdb->postmeta, '_rejima_seo_meta_description' ), $post_types );
		$key = 'descriptions:' . md5( wp_cache_get_last_changed( 'posts' ) . implode( ',', $post_types ) );
		$count = wp_cache_get( $key, 'rejima_seo_audit' );
		if ( false !== $count ) { return $count; }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Cached aggregate of missing or blank descriptions across public post types.
		$count = (int) $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The argument array includes one bound value for each generated post-type placeholder.
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only a generated list of %s tokens is interpolated.
				"SELECT COUNT(DISTINCT p.ID) FROM %i p LEFT JOIN %i m ON p.ID = m.post_id AND m.meta_key = %s WHERE p.post_status = 'publish' AND p.post_type IN ({$placeholders}) AND (m.meta_id IS NULL OR TRIM(m.meta_value) = '')",
				$args
			)
		);
		if ( ! $wpdb->last_error ) { wp_cache_set( $key, $count, 'rejima_seo_audit', 5 * MINUTE_IN_SECONDS ); }
		return $count;
	}

	private static function count_images_without_alt() {
		global $wpdb;
		$key = 'alt:' . md5( wp_cache_get_last_changed( 'posts' ) );
		$count = wp_cache_get( $key, 'rejima_seo_audit' );
		if ( false !== $count ) { return $count; }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Cached aggregate includes whitespace-only alt text without loading attachments.
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID) FROM %i p LEFT JOIN %i m ON p.ID = m.post_id AND m.meta_key = '_wp_attachment_image_alt' WHERE p.post_type = 'attachment' AND p.post_status = 'inherit' AND p.post_mime_type LIKE %s AND (m.meta_id IS NULL OR TRIM(m.meta_value) = '')",
				$wpdb->posts,
				$wpdb->postmeta,
				'image/%'
			)
		);
		if ( ! $wpdb->last_error ) { wp_cache_set( $key, $count, 'rejima_seo_audit', 5 * MINUTE_IN_SECONDS ); }
		return $count;
	}

	private static function findings() {
		$findings = array();
		$public = '1' === (string) get_option( 'blog_public', '1' );
		$findings[] = array(
			'tone' => $public ? 'good' : 'warning',
			'label' => __( 'Search engine visibility', 'rejima-seo' ),
			'detail' => $public ? __( 'WordPress allows search engines to index the site.', 'rejima-seo' ) : __( 'WordPress is discouraging search engines from indexing the site. Check this setting before expecting public pages to appear in search.', 'rejima-seo' ),
			'action' => __( 'Review Reading settings', 'rejima-seo' ),
			'url' => admin_url( 'options-reading.php' ),
		);

		$scheme = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) );
		$secure = 'https' === $scheme;
		$findings[] = array(
			'tone' => $secure ? 'good' : 'warning',
			'label' => __( 'Secure site URL', 'rejima-seo' ),
			'detail' => $secure ? __( 'The public site URL uses HTTPS.', 'rejima-seo' ) : __( 'The public site URL does not use HTTPS. Configure a valid TLS certificate before changing WordPress URLs.', 'rejima-seo' ),
			'action' => __( 'Review General settings', 'rejima-seo' ),
			'url' => admin_url( 'options-general.php' ),
		);

		$pretty = (bool) get_option( 'permalink_structure' );
		$findings[] = array(
			'tone' => $pretty ? 'good' : 'warning',
			'label' => __( 'Readable permalink structure', 'rejima-seo' ),
			'detail' => $pretty ? __( 'Pretty permalinks are enabled. Rejima SEO redirects and path-based 404 logging can work.', 'rejima-seo' ) : __( 'Plain permalinks are enabled. Rejima SEO path redirects and 404 logging need pretty permalinks.', 'rejima-seo' ),
			'action' => __( 'Review Permalink settings', 'rejima-seo' ),
			'url' => admin_url( 'options-permalink.php' ),
		);

		$other_plugins = self::active_seo_plugins();
		$single_owner = empty( $other_plugins );
		$findings[] = array(
			'tone' => $single_owner ? 'good' : 'warning',
			'label' => __( 'SEO output owner', 'rejima-seo' ),
			'detail' => $single_owner ? __( 'No other supported SEO plugin was detected.', 'rejima-seo' ) : __( 'Another supported SEO plugin is active. Rejima SEO suppresses output where it detects conflicts, but choose one plugin to own SEO output after importing your settings.', 'rejima-seo' ),
			'action' => __( 'Review installed plugins', 'rejima-seo' ),
			'url' => admin_url( 'plugins.php' ),
		);

		$missing_alt = self::count_images_without_alt();
		$findings[] = array(
			'tone' => $missing_alt ? 'info' : 'good',
			'label' => __( 'Media library alt text', 'rejima-seo' ),
			'detail' => $missing_alt ? sprintf(
				/* translators: %s is the localized number of image attachments without saved alt text. */
				_n(
					'%s image has no saved alt text. It may be decorative, so review before adding text.',
					'%s images have no saved alt text. Some may be decorative, so review before adding text.',
					$missing_alt,
					'rejima-seo'
				),
				number_format_i18n( $missing_alt )
			) : __( 'Every image attachment has saved alt text.', 'rejima-seo' ),
			'action' => __( 'Review image alt text', 'rejima-seo' ),
			'url' => admin_url( 'admin.php?page=rejima-seo-image-alt-editor' ),
		);

		$missing_descriptions = self::count_missing_descriptions();
		$findings[] = array(
			'tone' => $missing_descriptions ? 'info' : 'good',
			'label' => __( 'Custom meta descriptions', 'rejima-seo' ),
			'detail' => $missing_descriptions ? sprintf(
				/* translators: %s is the localized number of published items without a saved custom description. */
				_n(
					'%s published item uses the generated description instead of a saved custom description. Review important landing pages; generated descriptions remain available.',
					'%s published items use generated descriptions instead of saved custom descriptions. Review important landing pages; generated descriptions remain available.',
					$missing_descriptions,
					'rejima-seo'
				),
				number_format_i18n( $missing_descriptions )
			) : __( 'Every published public item has a saved custom meta description.', 'rejima-seo' ),
			'action' => __( 'Review metadata', 'rejima-seo' ),
			'url' => admin_url( 'admin.php?page=rejima-seo-bulk-editor' ),
		);

		return $findings;
	}

	private static function product_identifiers() {
		if ( ! function_exists( 'wc_get_product' ) || ! current_user_can( 'edit_products' ) ) { return; }
		// Read-only pagination of the catalog, with bounded work per admin request.
		$page = max( 1, Rejima_SEO::query_number( 'identifier_page' ) );
		$query = new WP_Query( array(
			'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 100,
			'orderby' => 'ID', 'order' => 'ASC', 'paged' => $page,
		) );
		if ( ! $query->posts ) { return; }
		echo '<h2 id="product-identifiers">' . esc_html__( 'Merchant listings · Product data', 'rejima-seo' ) . '</h2>';
		echo '<p>' . esc_html__( 'Add a real product photo and price where missing. Review suggested details against the catalog and manufacturer records. Check variations separately.', 'rejima-seo' ) . '</p>';
		$missing = array();
		foreach ( $query->posts as $post ) {
			$product = wc_get_product( $post->ID );
			if ( ! $product ) { continue; }
			$issues = array();
			if ( ! Rejima_SEO::product_images( $product ) ) { $issues[] = __( 'Missing product photo', 'rejima-seo' ); }
			if ( '' === $product->get_price() || (float) $product->get_price() <= 0 ) { $issues[] = __( 'Check offer price', 'rejima-seo' ); }
			if ( ! Rejima_SEO::has_product_identifier( $product ) ) { $issues[] = __( 'Check brand or valid GTIN', 'rejima-seo' ); }
			if ( ! $product->get_sku() ) { $issues[] = __( 'No SKU', 'rejima-seo' ); }
			if ( ! trim( wp_strip_all_tags( strip_shortcodes( $product->get_short_description() . ' ' . $product->get_description() ) ) ) ) {
				$issues[] = __( 'No catalog description', 'rejima-seo' );
			}
			if ( $issues ) { $missing[] = array( $post, $issues ); }
		}
		/* translators: 1: number to review, 2: products on this page. */
		echo '<p>' . esc_html( sprintf( __( 'Products to review on this page: %1$d of %2$d.', 'rejima-seo' ), count( $missing ), count( $query->posts ) ) ) . '</p>';
		echo '<ul>';
		foreach ( $missing as list( $post, $issues ) ) {
			$url = get_edit_post_link( $post->ID, 'raw' );
			$name = get_the_title( $post );
			echo '<li>' . ( $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name ) ) . ' — ' . esc_html( implode( ' · ', $issues ) ) . '</li>';
		}
		echo '</ul>';
		echo wp_kses_post( (string) paginate_links( array(
			'base' => admin_url( 'admin.php?page=rejima-seo-site-audit&identifier_page=%#%' ),
			'current' => $page, 'total' => $query->max_num_pages, 'add_fragment' => '#product-identifiers',
		) ) );
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to view this page.', 'rejima-seo' ) ); }
		$findings = self::findings();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'SEO Audit', 'rejima-seo' ); ?></h1>
			<p><?php esc_html_e( 'These checks use local WordPress settings and content metadata. They do not crawl public pages, test external links, validate rich results, or measure page speed. Review each finding and make changes only when they fit your site.', 'rejima-seo' ); ?></p>
			<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Check', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Finding', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Review', 'rejima-seo' ); ?></th></tr></thead><tbody>
			<?php foreach ( $findings as $finding ) : ?>
				<tr><th scope="row"><?php echo esc_html( $finding['label'] ); ?></th><td><span class="rejima-seo-audit-status rejima-seo-audit-status-<?php echo esc_attr( $finding['tone'] ); ?>"><?php echo esc_html( ucfirst( $finding['tone'] ) ); ?></span> <?php echo esc_html( $finding['detail'] ); ?></td><td><a class="button button-secondary" href="<?php echo esc_url( $finding['url'] ); ?>"><?php echo esc_html( $finding['action'] ); ?></a></td></tr>
			<?php endforeach; ?>
			</tbody></table>
			<?php self::product_identifiers(); ?>
		</div>
		<?php
	}
}
