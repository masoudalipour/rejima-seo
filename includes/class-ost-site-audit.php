<?php
/**
 * Local WordPress SEO health checks for Rejima SEO.
 *
 * @package Open_SEO_Toolkit
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class OST_Site_Audit {
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 120 );
	}

	public static function add_menu() {
		add_submenu_page( 'open-seo-toolkit', __( 'SEO Audit', 'open-seo-toolkit' ), __( 'SEO Audit', 'open-seo-toolkit' ), 'manage_options', 'ost-site-audit', array( __CLASS__, 'render_page' ) );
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
		$args = array_merge( array( $wpdb->posts, $wpdb->postmeta, '_ost_meta_description' ), $post_types );
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID) FROM %i p LEFT JOIN %i m ON p.ID = m.post_id AND m.meta_key = %s WHERE p.post_status = 'publish' AND p.post_type IN ({$placeholders}) AND (m.meta_id IS NULL OR TRIM(m.meta_value) = '')",
				$args
			)
		);
	}

	private static function count_images_without_alt() {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID) FROM %i p LEFT JOIN %i m ON p.ID = m.post_id AND m.meta_key = '_wp_attachment_image_alt' WHERE p.post_type = 'attachment' AND p.post_status = 'inherit' AND p.post_mime_type LIKE %s AND (m.meta_id IS NULL OR TRIM(m.meta_value) = '')",
				$wpdb->posts,
				$wpdb->postmeta,
				'image/%'
			)
		);
	}

	private static function findings() {
		$findings = array();
		$public = '1' === (string) get_option( 'blog_public', '1' );
		$findings[] = array(
			'tone' => $public ? 'good' : 'warning',
			'label' => __( 'Search engine visibility', 'open-seo-toolkit' ),
			'detail' => $public ? __( 'WordPress allows search engines to index the site.', 'open-seo-toolkit' ) : __( 'WordPress is discouraging search engines from indexing the site. Check this setting before expecting public pages to appear in search.', 'open-seo-toolkit' ),
			'action' => __( 'Review Reading settings', 'open-seo-toolkit' ),
			'url' => admin_url( 'options-reading.php' ),
		);

		$scheme = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) );
		$secure = 'https' === $scheme;
		$findings[] = array(
			'tone' => $secure ? 'good' : 'warning',
			'label' => __( 'Secure site URL', 'open-seo-toolkit' ),
			'detail' => $secure ? __( 'The public site URL uses HTTPS.', 'open-seo-toolkit' ) : __( 'The public site URL does not use HTTPS. Configure a valid TLS certificate before changing WordPress URLs.', 'open-seo-toolkit' ),
			'action' => __( 'Review General settings', 'open-seo-toolkit' ),
			'url' => admin_url( 'options-general.php' ),
		);

		$pretty = (bool) get_option( 'permalink_structure' );
		$findings[] = array(
			'tone' => $pretty ? 'good' : 'warning',
			'label' => __( 'Readable permalink structure', 'open-seo-toolkit' ),
			'detail' => $pretty ? __( 'Pretty permalinks are enabled. Rejima SEO redirects and path-based 404 logging can work.', 'open-seo-toolkit' ) : __( 'Plain permalinks are enabled. Rejima SEO path redirects and 404 logging need pretty permalinks.', 'open-seo-toolkit' ),
			'action' => __( 'Review Permalink settings', 'open-seo-toolkit' ),
			'url' => admin_url( 'options-permalink.php' ),
		);

		$other_plugins = self::active_seo_plugins();
		$single_owner = empty( $other_plugins );
		$findings[] = array(
			'tone' => $single_owner ? 'good' : 'warning',
			'label' => __( 'SEO output owner', 'open-seo-toolkit' ),
			'detail' => $single_owner ? __( 'No other supported SEO plugin was detected.', 'open-seo-toolkit' ) : __( 'Another supported SEO plugin is active. Rejima SEO suppresses output where it detects conflicts, but choose one plugin to own SEO output after importing your settings.', 'open-seo-toolkit' ),
			'action' => __( 'Review installed plugins', 'open-seo-toolkit' ),
			'url' => admin_url( 'plugins.php' ),
		);

		$missing_alt = self::count_images_without_alt();
		$findings[] = array(
			'tone' => $missing_alt ? 'info' : 'good',
			'label' => __( 'Media library alt text', 'open-seo-toolkit' ),
			'detail' => $missing_alt ? sprintf(
				/* translators: %s is the localized number of image attachments without saved alt text. */
				_n(
					'%s image has no saved alt text. It may be decorative, so review before adding text.',
					'%s images have no saved alt text. Some may be decorative, so review before adding text.',
					$missing_alt,
					'open-seo-toolkit'
				),
				number_format_i18n( $missing_alt )
			) : __( 'Every image attachment has saved alt text.', 'open-seo-toolkit' ),
			'action' => __( 'Review image alt text', 'open-seo-toolkit' ),
			'url' => admin_url( 'admin.php?page=ost-image-alt-editor' ),
		);

		$missing_descriptions = self::count_missing_descriptions();
		$findings[] = array(
			'tone' => $missing_descriptions ? 'info' : 'good',
			'label' => __( 'Custom meta descriptions', 'open-seo-toolkit' ),
			'detail' => $missing_descriptions ? sprintf(
				/* translators: %s is the localized number of published items without a saved custom description. */
				_n(
					'%s published item uses the generated description instead of a saved custom description. Review important landing pages; generated descriptions remain available.',
					'%s published items use generated descriptions instead of saved custom descriptions. Review important landing pages; generated descriptions remain available.',
					$missing_descriptions,
					'open-seo-toolkit'
				),
				number_format_i18n( $missing_descriptions )
			) : __( 'Every published public item has a saved custom meta description.', 'open-seo-toolkit' ),
			'action' => __( 'Review metadata', 'open-seo-toolkit' ),
			'url' => admin_url( 'admin.php?page=ost-bulk-editor' ),
		);

		return $findings;
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to view this page.', 'open-seo-toolkit' ) ); }
		$findings = self::findings();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'SEO Audit', 'open-seo-toolkit' ); ?></h1>
			<p><?php esc_html_e( 'These checks use local WordPress settings and content metadata. They do not crawl public pages, test external links, validate rich results, or measure page speed. Review each finding and make changes only when they fit your site.', 'open-seo-toolkit' ); ?></p>
			<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Check', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Finding', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Review', 'open-seo-toolkit' ); ?></th></tr></thead><tbody>
			<?php foreach ( $findings as $finding ) : ?>
				<tr><th scope="row"><?php echo esc_html( $finding['label'] ); ?></th><td><span class="ost-audit-status ost-audit-status-<?php echo esc_attr( $finding['tone'] ); ?>"><?php echo esc_html( ucfirst( $finding['tone'] ) ); ?></span> <?php echo esc_html( $finding['detail'] ); ?></td><td><a class="button button-secondary" href="<?php echo esc_url( $finding['url'] ); ?>"><?php echo esc_html( $finding['action'] ); ?></a></td></tr>
			<?php endforeach; ?>
			</tbody></table>
		</div>
		<?php
	}
}
