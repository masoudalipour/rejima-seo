<?php
/**
 * Reusable, site-owner-authored Schema.org JSON-LD templates.
 *
 * @package Open_SEO_Toolkit
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class OST_Schema_Builder {
	const OPTION_KEY = 'ost_schema_templates';
	const SAVE_ACTION = 'ost_save_schema_templates';
	const POST_NONCE_ACTION = 'ost_save_schema_assignment';
	const MAX_TEMPLATES = 10;
	const MAX_PROPERTIES_BYTES = 10000;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 130 );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( __CLASS__, 'save_templates' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ), 20 );
		add_action( 'save_post', array( __CLASS__, 'save_assignment' ), 20 );
		add_action( 'wp_head', array( __CLASS__, 'output_schema' ), 31 );
	}

	private static function reserved_types() {
		return array( 'Organization', 'Person', 'WebSite', 'WebPage', 'ItemPage', 'BreadcrumbList', 'BlogPosting', 'Article', 'ItemList', 'Product', 'ProductGroup', 'LocalBusiness', 'Store', 'Restaurant', 'FoodEstablishment', 'MedicalBusiness', 'AutomotiveBusiness', 'ProfessionalService', 'LegalService', 'HomeAndConstructionBusiness', 'TravelAgency' );
	}

	private static function is_reserved_type( $type ) {
		foreach ( self::reserved_types() as $reserved ) { if ( 0 === strcasecmp( (string) $type, $reserved ) ) { return true; } }
		return false;
	}

	private static function placeholders() {
		return array( 'title', 'description', 'url', 'site_name', 'author', 'date_published', 'date_modified', 'image', 'product_name', 'price', 'currency', 'sku', 'availability' );
	}

	private static function templates() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) { return array(); }
		$public_types = array_keys( self::public_post_types() );
		$clean = array();
		$seen_ids = array();
		$seen_types = array();
		foreach ( array_slice( $stored, 0, self::MAX_TEMPLATES ) as $template ) {
			if ( ! is_array( $template ) || ! isset( $template['id'], $template['name'], $template['type'], $template['properties'] ) || ! is_array( $template['properties'] ) ) { continue; }
			$id = isset( $template['id'] ) && is_scalar( $template['id'] ) ? sanitize_key( (string) $template['id'] ) : '';
			$name = isset( $template['name'] ) && is_scalar( $template['name'] ) ? sanitize_text_field( (string) $template['name'] ) : '';
			$type = isset( $template['type'] ) && is_scalar( $template['type'] ) ? trim( (string) $template['type'] ) : '';
			if ( '' === $id || '' === $name || ! preg_match( '/^[A-Za-z][A-Za-z0-9]{0,63}$/', $type ) || self::is_reserved_type( $type ) || in_array( $id, $seen_ids, true ) ) { continue; }
			$raw_post_types = isset( $template['post_types'] ) && is_array( $template['post_types'] ) ? $template['post_types'] : array();
			$raw_post_types = array_filter( $raw_post_types, 'is_scalar' );
			$post_types = array_values( array_intersect( array_unique( array_map( 'sanitize_key', $raw_post_types ) ), $public_types ) );
			if ( ! $post_types ) { continue; }
			$properties_json = wp_json_encode( $template['properties'] );
			$properties = self::sanitize_properties_json( $properties_json );
			if ( is_wp_error( $properties ) ) { continue; }
			$type_key = strtolower( $type );
			$duplicate_type = false;
			foreach ( $post_types as $post_type ) {
				if ( isset( $seen_types[ $post_type ][ $type_key ] ) ) { $duplicate_type = true; break; }
			}
			if ( $duplicate_type ) { continue; }
			foreach ( $post_types as $post_type ) { $seen_types[ $post_type ][ $type_key ] = true; }
			$seen_ids[] = $id;
			$clean[] = array( 'id' => $id, 'name' => substr( $name, 0, 100 ), 'type' => $type, 'post_types' => $post_types, 'properties' => $properties );
		}
		return $clean;
	}

	private static function public_post_types() {
		$types = get_post_types( array( 'public' => true, 'publicly_queryable' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	public static function add_menu() {
		add_submenu_page( 'open-seo-toolkit', __( 'Schema Builder', 'open-seo-toolkit' ), __( 'Schema Builder', 'open-seo-toolkit' ), 'manage_options', 'ost-schema-builder', array( __CLASS__, 'render_page' ) );
	}

	public static function add_meta_boxes() {
		foreach ( self::public_post_types() as $type => $object ) {
			add_meta_box( 'ost-schema-builder', __( 'Structured data templates', 'open-seo-toolkit' ), array( __CLASS__, 'render_meta_box' ), $type, 'normal', 'default' );
		}
	}

	public static function render_meta_box( $post ) {
		$templates = self::templates();
		$mode = get_post_meta( $post->ID, '_ost_schema_mode', true );
		if ( ! in_array( $mode, array( 'default', 'none', 'custom' ), true ) ) { $mode = 'default'; }
		$selected = get_post_meta( $post->ID, '_ost_schema_template_ids', true );
		$selected = is_array( $selected ) ? array_filter( $selected, 'is_scalar' ) : array();
		$selected = array_map( 'sanitize_key', $selected );
		wp_nonce_field( self::POST_NONCE_ACTION, 'ost_schema_builder_nonce' );
		?>
		<p><?php esc_html_e( 'Choose reusable custom JSON-LD for this item. Built-in site, page, article, breadcrumb, and WooCommerce schema continues to be managed separately.', 'open-seo-toolkit' ); ?></p>
		<fieldset>
			<label><input type="radio" name="_ost_schema_mode" value="default" <?php checked( 'default', $mode ); ?>> <?php esc_html_e( 'Use templates assigned to this content type', 'open-seo-toolkit' ); ?></label><br>
			<label><input type="radio" name="_ost_schema_mode" value="none" <?php checked( 'none', $mode ); ?>> <?php esc_html_e( 'Do not add custom schema to this item', 'open-seo-toolkit' ); ?></label><br>
			<label><input type="radio" name="_ost_schema_mode" value="custom" <?php checked( 'custom', $mode ); ?>> <?php esc_html_e( 'Choose templates for this item', 'open-seo-toolkit' ); ?></label>
		</fieldset>
		<?php if ( $templates ) : ?>
			<p><strong><?php esc_html_e( 'Custom template choices', 'open-seo-toolkit' ); ?></strong></p>
			<?php foreach ( $templates as $template ) : if ( ! is_array( $template ) || empty( $template['id'] ) ) { continue; } ?>
				<label style="display:block"><input type="checkbox" name="_ost_schema_template_ids[]" value="<?php echo esc_attr( $template['id'] ); ?>" <?php checked( in_array( $template['id'], $selected, true ) ); ?>> <?php echo esc_html( $template['name'] . ' (' . $template['type'] . ')' ); ?></label>
			<?php endforeach; ?>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Create a reusable template in Rejima SEO → Schema Builder first.', 'open-seo-toolkit' ); ?></p>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'Custom schema is added alongside the toolkit graph. Check the rendered page for duplicates from themes or other plugins.', 'open-seo-toolkit' ); ?></p>
		<?php
	}

	public static function save_assignment( $post_id ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) { return; }
		if ( ! isset( $_POST['ost_schema_builder_nonce'] ) || ! is_string( $_POST['ost_schema_builder_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ost_schema_builder_nonce'] ) ), self::POST_NONCE_ACTION ) || ! current_user_can( 'edit_post', $post_id ) ) { return; }
		$mode = isset( $_POST['_ost_schema_mode'] ) && is_scalar( $_POST['_ost_schema_mode'] ) ? sanitize_key( wp_unslash( $_POST['_ost_schema_mode'] ) ) : 'default';
		if ( ! in_array( $mode, array( 'default', 'none', 'custom' ), true ) ) { $mode = 'default'; }
		$available = array();
		foreach ( self::templates() as $template ) { if ( is_array( $template ) && isset( $template['id'] ) ) { $available[] = $template['id']; } }
		$selected_input = isset( $_POST['_ost_schema_template_ids'] ) && is_array( $_POST['_ost_schema_template_ids'] ) ? wp_unslash( $_POST['_ost_schema_template_ids'] ) : array();
		$selected_input = array_filter( $selected_input, 'is_scalar' );
		$selected = array_filter( array_map( 'sanitize_key', $selected_input ), 'strlen' );
		$selected = array_values( array_unique( array_intersect( $selected, $available ) ) );
		update_post_meta( $post_id, '_ost_schema_mode', $mode );
		update_post_meta( $post_id, '_ost_schema_template_ids', $selected );
	}

	private static function clean_property_value( $value, $depth, &$node_count ) {
		++$node_count;
		if ( $node_count > 500 || $depth > 6 ) { return new WP_Error( 'ost_schema_too_complex', __( 'Schema properties exceed the allowed nesting or item limit.', 'open-seo-toolkit' ) ); }
		if ( is_object( $value ) ) {
			$clean = array();
			foreach ( get_object_vars( $value ) as $key => $child ) {
				$key = (string) $key;
				if ( ! preg_match( '/^(?:[A-Za-z][A-Za-z0-9]{0,63}|@type|@id)$/', $key ) ) { return new WP_Error( 'ost_schema_property_name', __( 'Schema property names must be Schema.org-style names. Nested objects may use only @type and @id keywords.', 'open-seo-toolkit' ) ); }
				if ( '@type' === $key && ( ! is_string( $child ) || ! preg_match( '/^[A-Za-z][A-Za-z0-9]{0,63}$/', $child ) ) ) { return new WP_Error( 'ost_schema_nested_type', __( 'Nested @type values must be simple type names.', 'open-seo-toolkit' ) ); }
				if ( '@id' === $key && ! is_string( $child ) ) { return new WP_Error( 'ost_schema_nested_id', __( 'Nested @id values must be text.', 'open-seo-toolkit' ) ); }
				$clean_child = self::clean_property_value( $child, $depth + 1, $node_count );
				if ( is_wp_error( $clean_child ) ) { return $clean_child; }
				$clean[ $key ] = $clean_child;
			}
			return (object) $clean;
		}
		if ( is_array( $value ) ) {
			$clean = array();
			foreach ( $value as $child ) {
				$clean_child = self::clean_property_value( $child, $depth + 1, $node_count );
				if ( is_wp_error( $clean_child ) ) { return $clean_child; }
				$clean[] = $clean_child;
			}
			return $clean;
		}
		if ( is_string( $value ) ) {
			if ( strlen( $value ) > 2000 ) { return new WP_Error( 'ost_schema_value_long', __( 'Schema text values must be 2,000 characters or fewer.', 'open-seo-toolkit' ) ); }
			preg_match_all( '/\{\{\s*([a-z_]+)\s*\}\}/', $value, $matches );
			foreach ( $matches[1] as $placeholder ) { if ( ! in_array( $placeholder, self::placeholders(), true ) ) { return new WP_Error( 'ost_schema_placeholder', __( 'A schema template contains an unsupported placeholder.', 'open-seo-toolkit' ) ); } }
			return sanitize_text_field( $value );
		}
		if ( is_null( $value ) || is_bool( $value ) || is_int( $value ) || is_float( $value ) ) { return $value; }
		return new WP_Error( 'ost_schema_value_type', __( 'Schema values must be text, numbers, booleans, null, lists, or objects.', 'open-seo-toolkit' ) );
	}

	private static function sanitize_properties_json( $json ) {
		if ( ! is_string( $json ) || strlen( $json ) > self::MAX_PROPERTIES_BYTES ) { return new WP_Error( 'ost_schema_json_size', __( 'Schema properties must be valid JSON under 10,000 bytes.', 'open-seo-toolkit' ) ); }
		$decoded = json_decode( $json );
		if ( ! is_object( $decoded ) ) { return new WP_Error( 'ost_schema_json', __( 'Schema properties must be a JSON object, for example {"name":"{{title}}"}.', 'open-seo-toolkit' ) ); }
		foreach ( array_keys( get_object_vars( $decoded ) ) as $key ) {
			if ( 0 === strpos( $key, '@' ) ) { return new WP_Error( 'ost_schema_reserved_property', __( 'Top-level properties cannot set @context, @type, or @id; the builder manages these fields.', 'open-seo-toolkit' ) ); }
		}
		$node_count = 0;
		$properties = self::clean_property_value( $decoded, 0, $node_count );
		return is_wp_error( $properties ) ? $properties : get_object_vars( $properties );
	}

	private static function generated_id( $name, $forbidden_ids ) {
		$base = sanitize_key( sanitize_title( $name ) );
		if ( '' === $base ) { $base = 'schema'; }
		$id = $base;
		$suffix = 2;
		while ( in_array( $id, $forbidden_ids, true ) ) { $id = $base . '-' . $suffix++; }
		return $id;
	}

	private static function prepare_templates( $posted ) {
		if ( ! is_array( $posted ) ) { return new WP_Error( 'ost_schema_rows', __( 'Schema templates could not be read.', 'open-seo-toolkit' ) ); }
		$posted = array_slice( $posted, 0, self::MAX_TEMPLATES );
		$types = self::public_post_types();
		$existing = self::templates();
		$existing_ids = array();
		foreach ( $existing as $template ) { if ( is_array( $template ) && isset( $template['id'] ) ) { $existing_ids[] = sanitize_key( $template['id'] ); } }
		$clean = array();
		$ids = array();
		$used_types = array();
		foreach ( $posted as $row ) {
			if ( ! is_array( $row ) ) { continue; }
			$name = isset( $row['name'] ) && is_scalar( $row['name'] ) ? sanitize_text_field( wp_unslash( (string) $row['name'] ) ) : '';
			$type = isset( $row['type'] ) && is_scalar( $row['type'] ) ? trim( sanitize_text_field( wp_unslash( (string) $row['type'] ) ) ) : '';
			$properties_json = isset( $row['properties'] ) && is_string( $row['properties'] ) ? wp_unslash( $row['properties'] ) : '';
			$raw_id = isset( $row['id'] ) && is_scalar( $row['id'] ) ? sanitize_key( wp_unslash( (string) $row['id'] ) ) : '';
			$raw_types = isset( $row['post_types'] ) && is_array( $row['post_types'] ) ? wp_unslash( $row['post_types'] ) : array();
			$raw_types = array_filter( $raw_types, 'is_scalar' );
			$raw_types = array_filter( array_map( function( $value ) { return sanitize_key( (string) $value ); }, $raw_types ), 'strlen' );
			$post_types = array_values( array_intersect( array_unique( $raw_types ), array_keys( $types ) ) );
			$properties_empty = '' === trim( $properties_json ) || '{}' === trim( $properties_json );
			if ( '' === $name && '' === $type && $properties_empty && ! $raw_types ) { continue; }
			if ( '' === trim( $properties_json ) ) { $properties_json = '{}'; }
			if ( '' === $name || ! preg_match( '/^[A-Za-z][A-Za-z0-9]{0,63}$/', $type ) || self::is_reserved_type( $type ) || ! $post_types ) { return new WP_Error( 'ost_schema_template_fields', __( 'Each template needs a name, an unused Schema.org type, and at least one public content type.', 'open-seo-toolkit' ) ); }
			$id = $raw_id && in_array( $raw_id, $existing_ids, true ) ? $raw_id : self::generated_id( $name, array_merge( $existing_ids, $ids ) );
			if ( in_array( $id, $ids, true ) ) { return new WP_Error( 'ost_schema_duplicate_id', __( 'Template IDs must be unique. Check duplicate rows.', 'open-seo-toolkit' ) ); }
			$properties = self::sanitize_properties_json( $properties_json );
			if ( is_wp_error( $properties ) ) { return $properties; }
			foreach ( $post_types as $post_type ) {
				$type_key = strtolower( $type );
				if ( isset( $used_types[ $post_type ][ $type_key ] ) ) { return new WP_Error( 'ost_schema_duplicate_type', __( 'Two templates use the same schema type for the same content type. Remove the duplicate to avoid duplicate structured data.', 'open-seo-toolkit' ) ); }
				$used_types[ $post_type ][ $type_key ] = true;
			}
			$ids[] = $id;
			$clean[] = array( 'id' => $id, 'name' => substr( $name, 0, 100 ), 'type' => $type, 'post_types' => $post_types, 'properties' => $properties );
		}
		return $clean;
	}

	private static function redirect_notice( $notice ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'ost-schema-builder', 'ost_schema_notice' => sanitize_key( $notice ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function save_templates() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to change schema templates.', 'open-seo-toolkit' ) ); }
		check_admin_referer( self::SAVE_ACTION );
		$posted = isset( $_POST['templates'] ) && is_array( $_POST['templates'] ) ? $_POST['templates'] : array();
		$templates = self::prepare_templates( $posted );
		if ( is_wp_error( $templates ) ) { self::redirect_notice( 'invalid' ); }
		update_option( self::OPTION_KEY, $templates, false );
		self::redirect_notice( 'saved' );
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to manage schema templates.', 'open-seo-toolkit' ) ); }
		$templates = self::templates();
		$post_types = self::public_post_types();
		$notice = isset( $_GET['ost_schema_notice'] ) && is_string( $_GET['ost_schema_notice'] ) ? sanitize_key( wp_unslash( $_GET['ost_schema_notice'] ) ) : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Schema Builder', 'open-seo-toolkit' ); ?></h1>
			<p><?php esc_html_e( 'Create reusable JSON-LD property templates and assign them to public content types. The builder checks JSON syntax, property names, placeholders, and duplicate types within each content type. It does not validate Schema.org vocabularies or guarantee search rich-result eligibility.', 'open-seo-toolkit' ); ?></p>
			<p><?php esc_html_e( 'Allowed placeholders: {{title}}, {{description}}, {{url}}, {{site_name}}, {{author}}, {{date_published}}, {{date_modified}}, {{image}}, {{product_name}}, {{price}}, {{currency}}, {{sku}}, and {{availability}}. Use a placeholder where each item needs its own value.', 'open-seo-toolkit' ); ?></p>
			<?php if ( 'saved' === $notice ) : ?><div class="notice notice-success inline"><p><?php esc_html_e( 'Schema templates saved.', 'open-seo-toolkit' ); ?></p></div><?php elseif ( 'invalid' === $notice ) : ?><div class="notice notice-error inline"><p><?php esc_html_e( 'The templates were not saved. Check that each row is complete, the JSON is valid, and no content type has duplicate schema types.', 'open-seo-toolkit' ); ?></p></div><?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>">
				<?php wp_nonce_field( self::SAVE_ACTION ); ?>
				<?php for ( $index = 0; $index < self::MAX_TEMPLATES; $index++ ) :
					$template = isset( $templates[ $index ] ) && is_array( $templates[ $index ] ) ? $templates[ $index ] : array( 'id' => '', 'name' => '', 'type' => '', 'post_types' => array(), 'properties' => array() );
				$properties_for_editor = $template['properties'] ? $template['properties'] : (object) array();
				$properties_json = wp_json_encode( $properties_for_editor, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
				?>
					<fieldset style="margin:20px 0;padding:16px;border:1px solid #c3c4c7;max-width:1100px">
						<legend><strong><?php
							/* translators: %d is the one-based template number. */
							printf( esc_html__( 'Template %d', 'open-seo-toolkit' ), esc_html( (string) ( absint( $index ) + 1 ) ) );
						?></strong></legend>
						<input type="hidden" name="templates[<?php echo esc_attr( (string) $index ); ?>][id]" value="<?php echo esc_attr( $template['id'] ); ?>">
						<p><label><strong><?php esc_html_e( 'Template name', 'open-seo-toolkit' ); ?></strong><br><input class="regular-text" name="templates[<?php echo esc_attr( (string) $index ); ?>][name]" value="<?php echo esc_attr( $template['name'] ); ?>" maxlength="100"></label></p>
						<p><label><strong><?php esc_html_e( 'Schema.org type', 'open-seo-toolkit' ); ?></strong><br><input class="regular-text" name="templates[<?php echo esc_attr( (string) $index ); ?>][type]" value="<?php echo esc_attr( $template['type'] ); ?>" placeholder="FAQPage" maxlength="64"></label></p>
						<p><strong><?php esc_html_e( 'Apply by default to', 'open-seo-toolkit' ); ?></strong></p>
						<?php foreach ( $post_types as $post_type => $object ) : ?><label style="display:inline-block;margin:0 16px 8px 0"><input type="checkbox" name="templates[<?php echo esc_attr( (string) $index ); ?>][post_types][]" value="<?php echo esc_attr( $post_type ); ?>" <?php checked( in_array( $post_type, $template['post_types'], true ) ); ?>> <?php echo esc_html( $object->labels->name ); ?></label><?php endforeach; ?>
						<p><label><strong><?php esc_html_e( 'JSON properties object', 'open-seo-toolkit' ); ?></strong><br><textarea class="large-text code" rows="8" name="templates[<?php echo esc_attr( (string) $index ); ?>][properties]" spellcheck="false"><?php echo esc_textarea( is_string( $properties_json ) ? $properties_json : '{}' ); ?></textarea></label></p>
						<p class="description"><?php esc_html_e( 'Clear the template name and save to remove this row. Top-level @type, @id, and @context are managed by the builder. Nested objects may use @type and @id.', 'open-seo-toolkit' ); ?></p>
					</fieldset>
				<?php endfor; ?>
				<?php submit_button( __( 'Save schema templates', 'open-seo-toolkit' ) ); ?>
			</form>
		</div>
		<?php
	}

	private static function site_owns_output() {
		return Open_SEO_Toolkit::toolkit_owns_output();
	}

	private static function resolve_value( $value, $context ) {
		if ( is_string( $value ) ) {
			return preg_replace_callback( '/\{\{\s*([a-z_]+)\s*\}\}/', function( $match ) use ( $context ) { return isset( $context[ $match[1] ] ) ? (string) $context[ $match[1] ] : ''; }, $value );
		}
		if ( is_array( $value ) ) { foreach ( $value as $key => $child ) { $value[ $key ] = self::resolve_value( $child, $context ); } }
		if ( is_object( $value ) ) { foreach ( get_object_vars( $value ) as $key => $child ) { $value->{$key} = self::resolve_value( $child, $context ); } }
		return $value;
	}

	private static function post_context( $post ) {
		$post_id = $post->ID;
		$canonical = get_post_meta( $post_id, '_ost_canonical_url', true );
		$url = $canonical ? esc_url_raw( $canonical ) : '';
		if ( ! $url ) { $url = get_permalink( $post_id ); }
		$title = get_post_meta( $post_id, '_ost_seo_title', true );
		$title = $title ? $title : get_the_title( $post );
		$description = get_post_meta( $post_id, '_ost_meta_description', true );
		$description = $description ? $description : get_the_excerpt( $post );
		$image = get_post_meta( $post_id, '_ost_og_image', true );
		if ( ! $image && has_post_thumbnail( $post_id ) ) { $image = get_the_post_thumbnail_url( $post_id, 'full' ); }
		$context = array(
			'title' => wp_strip_all_tags( $title ),
			'description' => wp_trim_words( wp_strip_all_tags( strip_shortcodes( $description ) ), 60, '' ),
			'url' => esc_url_raw( $url ),
			'site_name' => get_bloginfo( 'name' ),
			'author' => get_the_author_meta( 'display_name', (int) $post->post_author ),
			'date_published' => get_post_time( DATE_W3C, true, $post_id ),
			'date_modified' => get_post_modified_time( DATE_W3C, true, $post_id ),
			'image' => $image ? esc_url_raw( $image ) : '',
			'product_name' => '',
			'price' => '',
			'currency' => '',
			'sku' => '',
			'availability' => '',
		);
		if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post_id );
			if ( $product ) {
				$context['product_name'] = wp_strip_all_tags( $product->get_name() );
				$context['price'] = (string) wc_get_price_to_display( $product );
				$context['currency'] = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
				$context['sku'] = (string) $product->get_sku();
				$context['availability'] = $product->is_in_stock() ? 'InStock' : 'OutOfStock';
			}
		}
		return $context;
	}

	public static function output_schema() {
		if ( ! self::site_owns_output() || is_feed() || is_robots() || ! is_singular() ) { return; }
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || '1' === (string) get_post_meta( $post->ID, '_ost_noindex', true ) ) { return; }
		$templates = self::templates();
		if ( ! $templates ) { return; }
		$mode = get_post_meta( $post->ID, '_ost_schema_mode', true );
		if ( ! in_array( $mode, array( 'default', 'none', 'custom' ), true ) ) { $mode = 'default'; }
		if ( 'none' === $mode ) { return; }
		$selected = get_post_meta( $post->ID, '_ost_schema_template_ids', true );
		$selected = is_array( $selected ) ? array_filter( $selected, 'is_scalar' ) : array();
		$selected = array_map( 'sanitize_key', $selected );
		$context = self::post_context( $post );
		if ( '' === $context['url'] ) { return; }
		$nodes = array();
		$seen_types = array();
		foreach ( $templates as $template ) {
			if ( ! is_array( $template ) || empty( $template['id'] ) || empty( $template['type'] ) || ! isset( $template['properties'] ) ) { continue; }
			if ( 'default' === $mode && ! in_array( $post->post_type, (array) $template['post_types'], true ) ) { continue; }
			if ( 'custom' === $mode && ! in_array( $template['id'], $selected, true ) ) { continue; }
			$type_key = strtolower( $template['type'] );
			if ( self::is_reserved_type( $template['type'] ) || in_array( $type_key, $seen_types, true ) ) { continue; }
			$seen_types[] = $type_key;
			$node = array( '@type' => $template['type'], '@id' => $context['url'] . '#ost-schema-' . rawurlencode( $template['id'] ) );
			$properties = self::resolve_value( $template['properties'], $context );
			foreach ( $properties as $key => $value ) { $node[ $key ] = $value; }
			if ( ! isset( $node['url'] ) ) { $node['url'] = $context['url']; }
			$nodes[] = $node;
		}
		if ( ! $nodes ) { return; }
		$json = wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $nodes ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( ! is_string( $json ) ) { return; }
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON_HEX flags escape HTML-sensitive characters in the encoded JSON-LD.
		echo '<script type="application/ld+json">' . $json . '</script>' . "\n";
	}
}
