<?php
/** Dashboard view, loaded inside Rejima_SEO::render_dashboard(). */
if ( ! defined( 'ABSPATH' ) ) { exit; }

$rejima_seo_owns_output = self::toolkit_owns_output();
$rejima_seo_visible = self::site_is_public();
$rejima_seo_shop = function_exists( 'get_woocommerce_currency' );
$rejima_seo_sections = array(
	'overview' => array( 'dashboard', __( 'Overview', 'rejima-seo' ) ),
	'general' => array( 'admin-settings', __( 'Site defaults', 'rejima-seo' ) ),
	'templates' => array( 'editor-textcolor', __( 'Titles & descriptions', 'rejima-seo' ) ),
	'identity' => array( 'id', __( 'Site identity', 'rejima-seo' ) ),
	'local' => array( 'location', __( 'Local business', 'rejima-seo' ) ),
	'store' => array( 'cart', __( 'WooCommerce', 'rejima-seo' ) ),
	'sitemaps' => array( 'networking', __( 'Sitemaps', 'rejima-seo' ) ),
	'media' => array( 'format-image', __( 'Media', 'rejima-seo' ) ),
	'publishing' => array( 'rss', __( 'IndexNow & LLMs', 'rejima-seo' ) ),
	'ai' => array( 'edit', __( 'AI suggestions', 'rejima-seo' ) ),
	'import' => array( 'download', __( 'Import metadata', 'rejima-seo' ) ),
);
if ( ! $rejima_seo_shop ) { unset( $rejima_seo_sections['store'] ); }
$rejima_seo_tools = array(
	'bulk-editor'           => array( 'edit-page', __( 'Bulk editor', 'rejima-seo' ), __( 'Edit titles and descriptions together.', 'rejima-seo' ), 'edit_posts' ),
	'redirects'             => array( 'randomize', __( 'Redirects', 'rejima-seo' ), __( 'Manage URL rules and review 404s.', 'rejima-seo' ) ),
	'google-search-console' => array( 'chart-area', __( 'Search Console', 'rejima-seo' ), __( 'Check clicks and search queries.', 'rejima-seo' ) ),
	'internal-links'        => array( 'admin-links', __( 'Internal links', 'rejima-seo' ), __( 'Find pages that need more links.', 'rejima-seo' ) ),
	'schema-builder'        => array( 'editor-code', __( 'Schema Builder', 'rejima-seo' ), __( 'Create structured data templates.', 'rejima-seo' ) ),
	'archive-robots'        => array( 'visibility', __( 'Archive indexing', 'rejima-seo' ), __( 'Choose which archives can be indexed.', 'rejima-seo' ) ),
);
$rejima_seo_initial = 'overview';
foreach ( array(
	'rejima_seo_imported' => 'import', 'rejima_seo_alt_filled' => 'media',
	'rejima_seo_ai_key' => 'ai', 'rejima_seo_indexnow' => 'publishing', 'rejima_seo_refreshed' => 'sitemaps',
) as $rejima_seo_param => $rejima_seo_destination ) {
	if ( '' !== self::query_key( $rejima_seo_param ) ) { $rejima_seo_initial = $rejima_seo_destination; }
}
$rejima_seo_audit_url = admin_url( 'admin.php?page=rejima-seo-site-audit' );
?>
<div class="wrap rejima-ui" data-initial="<?php echo esc_attr( $rejima_seo_initial ); ?>">
	<header class="rj-header">
		<h1><span class="rj-mark" aria-hidden="true"><span></span></span><?php esc_html_e( 'Rejima SEO', 'rejima-seo' ); ?><small><?php echo esc_html( self::VERSION ); ?></small></h1>
		<div class="rj-search" hidden>
			<span class="dashicons dashicons-search" aria-hidden="true"></span>
			<label class="screen-reader-text" for="rj-find"><?php esc_html_e( 'Search settings', 'rejima-seo' ); ?></label>
			<input id="rj-find" type="search" autocomplete="off" placeholder="<?php esc_attr_e( 'Search settings…', 'rejima-seo' ); ?>" aria-controls="rj-results">
			<div id="rj-results" hidden></div>
			<span class="screen-reader-text" role="status" id="rj-search-status"></span>
			<template id="rj-empty"><?php esc_html_e( 'No matching settings. Try a different keyword.', 'rejima-seo' ); ?></template>
		</div>
	</header>
	<hr class="wp-header-end">
	<?php settings_errors(); ?>
	<?php if ( ! $rejima_seo_owns_output ) : ?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'Another SEO plugin is active. Rejima pauses metadata, sitemaps and product markup to prevent duplicates. You can still import metadata.', 'rejima-seo' ); ?></p></div>
	<?php endif; ?>
	<div class="rj-layout">
		<nav class="rj-nav" aria-label="<?php esc_attr_e( 'Rejima SEO sections', 'rejima-seo' ); ?>">
			<button type="button" class="rj-menu" aria-expanded="false" aria-controls="rj-links" hidden><span class="dashicons dashicons-menu" aria-hidden="true"></span><strong></strong><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
			<div id="rj-links">
			<?php foreach ( $rejima_seo_sections as $rejima_seo_slug => list( $rejima_seo_icon, $rejima_seo_label ) ) : ?>
				<?php if ( 'general' === $rejima_seo_slug ) : ?><h2><?php esc_html_e( 'Settings', 'rejima-seo' ); ?></h2><?php endif; ?>
				<?php if ( 'publishing' === $rejima_seo_slug ) : ?><h2><?php esc_html_e( 'Integrations', 'rejima-seo' ); ?></h2><?php endif; ?>
				<a href="#rj-<?php echo esc_attr( $rejima_seo_slug ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( $rejima_seo_icon ); ?>" aria-hidden="true"></span><?php echo esc_html( $rejima_seo_label ); ?></a>
			<?php endforeach; ?>
			</div>
		</nav>
		<div class="rj-content">
			<section id="rj-overview" tabindex="-1">
				<div class="rj-overview">
					<div class="rj-hero">
						<div class="rj-art" aria-hidden="true"><i></i></div>
						<h2><?php esc_html_e( 'Site overview', 'rejima-seo' ); ?></h2>
						<p dir="auto"><?php echo esc_html( get_bloginfo( 'name' ) ); ?> · <bdi><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></bdi></p>
						<a class="button button-primary" href="<?php echo esc_url( $rejima_seo_audit_url ); ?>"><?php esc_html_e( 'Open SEO audit', 'rejima-seo' ); ?><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a>
						<?php if ( $rejima_seo_owns_output && $rejima_seo_visible ) : ?>
							<a class="rj-map" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( get_option( 'permalink_structure' ) ? home_url( '/sitemap_index.xml' ) : self::sitemap_url() ); ?>"><?php esc_html_e( 'View sitemap', 'rejima-seo' ); ?> <span class="dashicons dashicons-external" aria-hidden="true"></span></a>
						<?php endif; ?>
					</div>
					<dl class="rj-status">
						<div><dt><?php esc_html_e( 'Rejima SEO output', 'rejima-seo' ); ?></dt><dd class="<?php echo $rejima_seo_owns_output ? 'rj-ok' : 'rj-alert'; ?>"><?php echo $rejima_seo_owns_output ? esc_html__( 'Active', 'rejima-seo' ) : esc_html__( 'Paused', 'rejima-seo' ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Search engine visibility', 'rejima-seo' ); ?></dt><dd class="<?php echo $rejima_seo_visible ? 'rj-ok' : 'rj-alert'; ?>"><a href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>"><?php echo $rejima_seo_visible ? esc_html__( 'Indexing allowed', 'rejima-seo' ) : esc_html__( 'Indexing discouraged', 'rejima-seo' ); ?></a></dd></div>
						<?php if ( $rejima_seo_shop ) :
							$rejima_seo_currency = get_woocommerce_currency();
							$rejima_seo_offers = Rejima_SEO_Offer_Price::settings( $s['offer_price'] ?? array() );
							?>
							<div><dt><?php esc_html_e( 'Product offer currency', 'rejima-seo' ); ?></dt><dd><a href="#rj-store"><?php echo $rejima_seo_owns_output ? esc_html( 'IRT' === $rejima_seo_currency && 'IRR' === $rejima_seo_offers['currency'] ? 'IRR' : $rejima_seo_currency ) : esc_html__( 'Paused', 'rejima-seo' ); ?> <span class="dashicons dashicons-edit" aria-hidden="true"></span></a></dd></div>
						<?php endif; ?>
					</dl>
				</div>
				<h2 class="rj-tools-title"><?php esc_html_e( 'Quick access', 'rejima-seo' ); ?></h2>
				<div class="rj-tools">
				<?php foreach ( $rejima_seo_tools as $rejima_seo_page => $rejima_seo_tool ) :
					if ( ! current_user_can( $rejima_seo_tool[3] ?? 'manage_options' ) ) { continue; }
					?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=rejima-seo-' . $rejima_seo_page ) ); ?>">
						<span class="dashicons dashicons-<?php echo esc_attr( $rejima_seo_tool[0] ); ?>" aria-hidden="true"></span>
						<span><strong><?php echo esc_html( $rejima_seo_tool[1] ); ?></strong><?php echo esc_html( $rejima_seo_tool[2] ); ?></span>
						<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
					</a>
				<?php endforeach; ?>
				</div>
			</section>
			<form method="post" action="options.php" id="rj-settings" data-return="<?php echo esc_url( admin_url( 'admin.php?page=rejima-seo' ) ); ?>">
				<?php settings_fields( 'rejima_seo_settings' ); ?>
				<section class="rj-card" id="rj-general" tabindex="-1">
					<h2><?php esc_html_e( 'Site defaults', 'rejima-seo' ); ?></h2>
					<p><?php esc_html_e( 'Individual pages can override these defaults. Leave the description blank to use available page content.', 'rejima-seo' ); ?></p>
					<table class="form-table"><tbody>
						<tr><th scope="row"><label for="rejima-seo-site-title"><?php esc_html_e( 'Site title', 'rejima-seo' ); ?></label></th>
							<td><input class="regular-text" type="text" id="rejima-seo-site-title" name="rejima_seo_settings[site_title]" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" value="<?php echo esc_attr( $s['site_title'] ); ?>"></td></tr>
						<tr><th scope="row"><label for="rejima-seo-description"><?php esc_html_e( 'Default description', 'rejima-seo' ); ?></label></th>
							<td><textarea class="large-text" rows="4" id="rejima-seo-description" name="rejima_seo_settings[description]"><?php echo esc_textarea( $s['description'] ); ?></textarea></td></tr>
						<tr><th scope="row"><label for="rejima-seo-image"><?php esc_html_e( 'Default social image URL', 'rejima-seo' ); ?></label></th>
							<td><input class="regular-text" type="url" id="rejima-seo-image" name="rejima_seo_settings[social_image]" placeholder="https://" value="<?php echo esc_attr( $s['social_image'] ); ?>"></td></tr>
					</tbody></table>
				</section>
				<section class="rj-card" id="rj-templates" tabindex="-1"><?php self::render_template_settings( $s['templates'] ); ?></section>
				<section class="rj-card" id="rj-identity" tabindex="-1"><?php self::render_schema_settings( $s ); ?></section>
				<section class="rj-card" id="rj-local" tabindex="-1"><?php self::render_business_settings( $s ); ?></section>
				<?php if ( $rejima_seo_shop ) : ?>
					<section class="rj-card" id="rj-store" tabindex="-1">
						<?php Rejima_SEO_Offer_Price::render_settings(); ?>
						<a href="<?php echo esc_url( $rejima_seo_audit_url . '#product-identifiers' ); ?>"><?php esc_html_e( 'Review Merchant listing data', 'rejima-seo' ); ?></a>
					</section>
				<?php endif; ?>
				<section class="rj-card" id="rj-sitemaps" tabindex="-1"><?php self::render_sitemap_settings( $s ); Rejima_SEO_News::render_settings(); ?></section>
				<section class="rj-card" id="rj-media" tabindex="-1">
					<?php self::render_image_settings( $s ); ?>
					<?php if ( current_user_can( 'upload_files' ) ) : ?><a href="<?php echo esc_url( admin_url( 'admin.php?page=rejima-seo-image-alt-editor' ) ); ?>"><?php esc_html_e( 'Open image alt editor', 'rejima-seo' ); ?></a><?php endif; ?>
				</section>
				<section class="rj-card" id="rj-publishing" tabindex="-1"><?php self::render_indexnow_settings( $s ); self::render_llms_settings( $s ); ?></section>
				<section class="rj-card" id="rj-ai" tabindex="-1"><?php self::render_ai_settings( $s ); ?></section>
			</form>
			<?php if ( self::show_legacy_ai( $s ) ) : ?><section class="rj-card" data-extra="ai"><?php self::render_ai_key_settings(); ?></section><?php endif; ?>
			<section class="rj-card" data-extra="publishing"><h2><?php esc_html_e( 'IndexNow setup', 'rejima-seo' ); ?></h2><?php self::render_indexnow_tools(); ?></section>
			<section class="rj-card" data-extra="media"><?php self::render_image_alt_tools(); ?></section>
			<section class="rj-card" id="rj-import" tabindex="-1">
				<?php self::render_import_tools(); ?>
			</section>
			<section class="rj-card" data-extra="sitemaps">
				<?php if ( self::query_number( 'rejima_seo_refreshed' ) ) : ?><div class="notice notice-success inline"><p><?php esc_html_e( 'Rewrite rules refreshed.', 'rejima-seo' ); ?></p></div><?php endif; ?>
				<?php self::render_sitemap_tools(); ?>
			</section>
			<div class="rj-save">
				<span role="status" data-clean="<?php esc_attr_e( 'No unsaved changes', 'rejima-seo' ); ?>" data-dirty="<?php esc_attr_e( 'Unsaved changes', 'rejima-seo' ); ?>"></span>
				<button type="submit" form="rj-settings" class="button button-primary"><?php esc_html_e( 'Save changes', 'rejima-seo' ); ?></button>
			</div>
		</div>
	</div>
</div>
