<?php
/**
 * Paginated bulk editing for SEO titles and descriptions.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Rejima_SEO_Bulk_Editor {
	const ACTION = 'rejima_seo_save_bulk_metadata';
	const IMAGE_ACTION = 'rejima_seo_save_bulk_image_alt';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 110 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
		add_action( 'admin_post_' . self::IMAGE_ACTION, array( __CLASS__, 'save_image_alt' ) );
	}

	public static function add_menu() {
		add_submenu_page( 'rejima-seo', __( 'Bulk SEO editor', 'rejima-seo' ), __( 'Bulk editor', 'rejima-seo' ), 'edit_posts', 'rejima-seo-bulk-editor', array( __CLASS__, 'render_page' ) );
		add_submenu_page( 'rejima-seo', __( 'Bulk image alt editor', 'rejima-seo' ), __( 'Image alt editor', 'rejima-seo' ), 'upload_files', 'rejima-seo-image-alt-editor', array( __CLASS__, 'render_image_page' ) );
	}

	private static function editable_post_types() {
		$types = get_post_types( array( 'public' => true, 'show_ui' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	public static function render_page() {
		if ( ! current_user_can( 'edit_posts' ) ) { wp_die( esc_html__( 'You do not have permission to edit SEO metadata.', 'rejima-seo' ) ); }
		$types = self::editable_post_types();
		$type = Rejima_SEO::query_key( 'post_type', 'post' );
		if ( ! isset( $types[ $type ] ) ) { $type = $types ? key( $types ) : ''; }
		$paged = max( 1, Rejima_SEO::query_number( 'paged' ) );
		$search = Rejima_SEO::query_text( 's' );
		$notice = Rejima_SEO::query_number( 'rejima_seo_bulk_updated', null );
		$query = new WP_Query( array( 'post_type' => $type ? $type : array( 'rejima_seo_no_matching_type' ), 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'posts_per_page' => 25, 'paged' => $paged, 's' => $search, 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => false ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Bulk SEO editor', 'rejima-seo' ); ?></h1>
			<p><?php esc_html_e( 'Update SEO titles and meta descriptions for several posts or products at once. Check a field’s Update box to apply it; unchecked fields are left alone. Selecting Update with a blank value removes that custom value and lets the template apply.', 'rejima-seo' ); ?></p>
			<?php if ( null !== $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php printf(
					/* translators: %d is the number of content items updated. */
					esc_html__( 'Updated SEO metadata on %d items.', 'rejima-seo' ),
					esc_html( (string) absint( $notice ) )
				); ?></p></div><?php endif; ?>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="rejima-seo-bulk-editor">
				<label for="rejima-seo-bulk-type"><?php esc_html_e( 'Content type', 'rejima-seo' ); ?></label>
				<select id="rejima-seo-bulk-type" name="post_type">
					<?php foreach ( $types as $post_type ) : if ( ! current_user_can( $post_type->cap->edit_posts ) ) { continue; } ?>
						<option value="<?php echo esc_attr( $post_type->name ); ?>" <?php selected( $type, $post_type->name ); ?>><?php echo esc_html( $post_type->labels->name ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="rejima-seo-bulk-search" class="screen-reader-text"><?php esc_html_e( 'Search content', 'rejima-seo' ); ?></label>
				<input id="rejima-seo-bulk-search" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search content', 'rejima-seo' ); ?>">
				<?php submit_button( __( 'Filter', 'rejima-seo' ), 'secondary', '', false ); ?>
			</form>
			<?php if ( $query->have_posts() ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<input type="hidden" name="rejima_seo_post_type" value="<?php echo esc_attr( $type ); ?>">
				<input type="hidden" name="rejima_seo_paged" value="<?php echo esc_attr( (string) $paged ); ?>">
				<input type="hidden" name="rejima_seo_search" value="<?php echo esc_attr( $search ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<div style="overflow-x:auto">
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Content', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'SEO title', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Meta description', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Social title', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Social description', 'rejima-seo' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $query->posts as $post ) :
						if ( ! $post instanceof WP_Post || ! current_user_can( 'edit_post', $post->ID ) ) { continue; }
						$title = get_post_meta( $post->ID, '_rejima_seo_seo_title', true );
						$description = get_post_meta( $post->ID, '_rejima_seo_meta_description', true );
						$og_title = get_post_meta( $post->ID, '_rejima_seo_og_title', true );
						$og_description = get_post_meta( $post->ID, '_rejima_seo_og_description', true );
						?>
						<tr>
							<td><a href="<?php echo esc_url( get_edit_post_link( $post->ID ) ); ?>"><strong><?php echo esc_html( get_the_title( $post ) ?: __( '(no title)', 'rejima-seo' ) ); ?></strong></a><br><span class="description"><?php echo esc_html( get_post_status_object( $post->post_status )->label ); ?> · <?php echo esc_html( get_the_modified_date( '', $post ) ); ?></span></td>
							<td><label><input type="checkbox" name="rejima_seo_apply_title[]" value="<?php echo esc_attr( (string) $post->ID ); ?>"> <?php esc_html_e( 'Update', 'rejima-seo' ); ?></label><textarea class="large-text" rows="2" name="rejima_seo_titles[<?php echo esc_attr( (string) $post->ID ); ?>]"><?php echo esc_textarea( $title ); ?></textarea></td>
							<td><label><input type="checkbox" name="rejima_seo_apply_description[]" value="<?php echo esc_attr( (string) $post->ID ); ?>"> <?php esc_html_e( 'Update', 'rejima-seo' ); ?></label><textarea class="large-text" rows="3" name="rejima_seo_descriptions[<?php echo esc_attr( (string) $post->ID ); ?>]"><?php echo esc_textarea( $description ); ?></textarea></td>
							<td><label><input type="checkbox" name="rejima_seo_apply_og_title[]" value="<?php echo esc_attr( (string) $post->ID ); ?>"> <?php esc_html_e( 'Update', 'rejima-seo' ); ?></label><textarea class="large-text" rows="2" name="rejima_seo_og_titles[<?php echo esc_attr( (string) $post->ID ); ?>]"><?php echo esc_textarea( $og_title ); ?></textarea></td>
							<td><label><input type="checkbox" name="rejima_seo_apply_og_description[]" value="<?php echo esc_attr( (string) $post->ID ); ?>"> <?php esc_html_e( 'Update', 'rejima-seo' ); ?></label><textarea class="large-text" rows="3" name="rejima_seo_og_descriptions[<?php echo esc_attr( (string) $post->ID ); ?>]"><?php echo esc_textarea( $og_description ); ?></textarea></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
				<?php submit_button( __( 'Save selected fields', 'rejima-seo' ) ); ?>
			</form>
			<?php
			$pagination = paginate_links( array( 'base' => add_query_arg( array( 'page' => 'rejima-seo-bulk-editor', 'post_type' => $type, 's' => rawurlencode( $search ), 'paged' => '%#%' ), admin_url( 'admin.php' ) ), 'format' => '', 'current' => $paged, 'total' => max( 1, (int) $query->max_num_pages ), 'type' => 'list' ) );
			if ( $pagination ) { echo '<nav class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $pagination ) . '</div></nav>'; }
			else { echo '<p>' . esc_html__( 'No additional pages.', 'rejima-seo' ) . '</p>'; }
			else : ?>
				<p><?php esc_html_e( 'No content matched this filter.', 'rejima-seo' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function save() {
		if ( ! current_user_can( 'edit_posts' ) ) { wp_die( esc_html__( 'You do not have permission to edit SEO metadata.', 'rejima-seo' ) ); }
		check_admin_referer( self::ACTION );
		$type = isset( $_POST['rejima_seo_post_type'] ) && is_scalar( $_POST['rejima_seo_post_type'] ) ? sanitize_key( wp_unslash( $_POST['rejima_seo_post_type'] ) ) : '';
		$types = self::editable_post_types();
		if ( ! isset( $types[ $type ] ) || ! current_user_can( $types[ $type ]->cap->edit_posts ) ) { wp_die( esc_html__( 'This content type is not available for bulk editing.', 'rejima-seo' ) ); }
		$apply_title = isset( $_POST['rejima_seo_apply_title'] ) && is_array( $_POST['rejima_seo_apply_title'] ) ? array_filter( map_deep( wp_unslash( $_POST['rejima_seo_apply_title'] ), 'absint' ), 'is_int' ) : array();
		$apply_description = isset( $_POST['rejima_seo_apply_description'] ) && is_array( $_POST['rejima_seo_apply_description'] ) ? array_filter( map_deep( wp_unslash( $_POST['rejima_seo_apply_description'] ), 'absint' ), 'is_int' ) : array();
		$apply_og_title = isset( $_POST['rejima_seo_apply_og_title'] ) && is_array( $_POST['rejima_seo_apply_og_title'] ) ? array_filter( map_deep( wp_unslash( $_POST['rejima_seo_apply_og_title'] ), 'absint' ), 'is_int' ) : array();
		$apply_og_description = isset( $_POST['rejima_seo_apply_og_description'] ) && is_array( $_POST['rejima_seo_apply_og_description'] ) ? array_filter( map_deep( wp_unslash( $_POST['rejima_seo_apply_og_description'] ), 'absint' ), 'is_int' ) : array();
		$titles = isset( $_POST['rejima_seo_titles'] ) && is_array( $_POST['rejima_seo_titles'] ) ? array_filter( map_deep( wp_unslash( $_POST['rejima_seo_titles'] ), 'sanitize_text_field' ), 'is_string' ) : array();
		$descriptions = isset( $_POST['rejima_seo_descriptions'] ) && is_array( $_POST['rejima_seo_descriptions'] ) ? array_filter( map_deep( wp_unslash( $_POST['rejima_seo_descriptions'] ), 'sanitize_text_field' ), 'is_string' ) : array();
		$og_titles = isset( $_POST['rejima_seo_og_titles'] ) && is_array( $_POST['rejima_seo_og_titles'] ) ? array_filter( map_deep( wp_unslash( $_POST['rejima_seo_og_titles'] ), 'sanitize_text_field' ), 'is_string' ) : array();
		$og_descriptions = isset( $_POST['rejima_seo_og_descriptions'] ) && is_array( $_POST['rejima_seo_og_descriptions'] ) ? array_filter( map_deep( wp_unslash( $_POST['rejima_seo_og_descriptions'] ), 'sanitize_text_field' ), 'is_string' ) : array();
		$ids = array_unique( array_merge( $apply_title, $apply_description, $apply_og_title, $apply_og_description ) );
		$updated = 0;
		foreach ( $ids as $post_id ) {
			$post = get_post( absint( $post_id ) );
			if ( ! $post instanceof WP_Post || $type !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) { continue; }
			$changed = false;
			if ( in_array( $post->ID, $apply_title, true ) && isset( $titles[ $post->ID ] ) && is_scalar( $titles[ $post->ID ] ) ) {
				$title = self::limit_text( $titles[ $post->ID ], 255 );
				if ( '' === $title ) { delete_post_meta( $post->ID, '_rejima_seo_seo_title' ); } else { update_post_meta( $post->ID, '_rejima_seo_seo_title', $title ); }
				$changed = true;
			}
			if ( in_array( $post->ID, $apply_description, true ) && isset( $descriptions[ $post->ID ] ) && is_scalar( $descriptions[ $post->ID ] ) ) {
				$description = self::limit_text( $descriptions[ $post->ID ], 1000 );
				if ( '' === $description ) { delete_post_meta( $post->ID, '_rejima_seo_meta_description' ); } else { update_post_meta( $post->ID, '_rejima_seo_meta_description', $description ); }
				$changed = true;
			}
			if ( in_array( $post->ID, $apply_og_title, true ) && isset( $og_titles[ $post->ID ] ) && is_scalar( $og_titles[ $post->ID ] ) ) {
				$title = self::limit_text( $og_titles[ $post->ID ], 255 );
				if ( '' === $title ) { delete_post_meta( $post->ID, '_rejima_seo_og_title' ); } else { update_post_meta( $post->ID, '_rejima_seo_og_title', $title ); }
				$changed = true;
			}
			if ( in_array( $post->ID, $apply_og_description, true ) && isset( $og_descriptions[ $post->ID ] ) && is_scalar( $og_descriptions[ $post->ID ] ) ) {
				$description = self::limit_text( $og_descriptions[ $post->ID ], 1000 );
				if ( '' === $description ) { delete_post_meta( $post->ID, '_rejima_seo_og_description' ); } else { update_post_meta( $post->ID, '_rejima_seo_og_description', $description ); }
				$changed = true;
			}
			if ( $changed ) { ++$updated; }
		}
		$paged = isset( $_POST['rejima_seo_paged'] ) && is_scalar( $_POST['rejima_seo_paged'] ) ? max( 1, absint( wp_unslash( $_POST['rejima_seo_paged'] ) ) ) : 1;
		$search = isset( $_POST['rejima_seo_search'] ) && is_scalar( $_POST['rejima_seo_search'] ) ? sanitize_text_field( wp_unslash( $_POST['rejima_seo_search'] ) ) : '';
		$url = add_query_arg( array_filter( array( 'page' => 'rejima-seo-bulk-editor', 'post_type' => $type, 'paged' => $paged, 's' => rawurlencode( $search ), 'rejima_seo_bulk_updated' => $updated ), static function( $value ) { return '' !== $value; } ), admin_url( 'admin.php' ) );
		wp_safe_redirect( $url );
		exit;
	}

	public static function render_image_page() {
		if ( ! current_user_can( 'upload_files' ) ) { wp_die( esc_html__( 'You do not have permission to edit image alt text.', 'rejima-seo' ) ); }
		$paged = max( 1, Rejima_SEO::query_number( 'paged' ) );
		$search = Rejima_SEO::query_text( 's' );
		$updated = Rejima_SEO::query_number( 'rejima_seo_alt_updated', null );
		$query = new WP_Query( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image', 'posts_per_page' => 25, 'paged' => $paged, 's' => $search, 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => false ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Bulk image alt editor', 'rejima-seo' ); ?></h1>
			<p><?php esc_html_e( 'Review and edit alt text for existing images. Check Update for each image you want to change. Selecting Update with a blank value clears its alt text; use an empty value only for decorative images.', 'rejima-seo' ); ?></p>
			<?php if ( null !== $updated ) : ?><div class="notice notice-success is-dismissible"><p><?php printf(
					/* translators: %d is the number of images updated. */
					esc_html__( 'Updated alt text on %d images.', 'rejima-seo' ),
					esc_html( (string) absint( $updated ) )
				); ?></p></div><?php endif; ?>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="rejima-seo-image-alt-editor">
				<label for="rejima-seo-image-alt-search" class="screen-reader-text"><?php esc_html_e( 'Search images', 'rejima-seo' ); ?></label>
				<input id="rejima-seo-image-alt-search" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search images', 'rejima-seo' ); ?>">
				<?php submit_button( __( 'Filter', 'rejima-seo' ), 'secondary', '', false ); ?>
			</form>
			<?php if ( $query->have_posts() ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::IMAGE_ACTION ); ?>">
				<input type="hidden" name="rejima_seo_paged" value="<?php echo esc_attr( (string) $paged ); ?>">
				<input type="hidden" name="rejima_seo_search" value="<?php echo esc_attr( $search ); ?>">
				<?php wp_nonce_field( self::IMAGE_ACTION ); ?>
				<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Image', 'rejima-seo' ); ?></th><th><?php esc_html_e( 'Alt text', 'rejima-seo' ); ?></th></tr></thead><tbody>
				<?php foreach ( $query->posts as $attachment ) :
					if ( ! $attachment instanceof WP_Post || ! wp_attachment_is_image( $attachment->ID ) || ! current_user_can( 'edit_post', $attachment->ID ) ) { continue; }
					$alt = get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true );
					?>
					<tr><td style="width:220px"><a href="<?php echo esc_url( get_edit_post_link( $attachment->ID ) ); ?>"><?php echo wp_kses_post( wp_get_attachment_image( $attachment->ID, array( 160, 120 ), true, array( 'style' => 'max-width:160px;height:auto' ) ) ); ?></a><br><a href="<?php echo esc_url( get_edit_post_link( $attachment->ID ) ); ?>"><strong><?php echo esc_html( get_the_title( $attachment ) ); ?></strong></a></td><td><label><input type="checkbox" name="rejima_seo_apply_alt[]" value="<?php echo esc_attr( (string) $attachment->ID ); ?>"> <?php esc_html_e( 'Update', 'rejima-seo' ); ?></label><textarea class="large-text" rows="3" name="rejima_seo_image_alts[<?php echo esc_attr( (string) $attachment->ID ); ?>]" maxlength="1000"><?php echo esc_textarea( $alt ); ?></textarea></td></tr>
				<?php endforeach; ?>
				</tbody></table>
				<?php submit_button( __( 'Save selected alt text', 'rejima-seo' ) ); ?>
			</form>
			<?php
			$pagination = paginate_links( array( 'base' => add_query_arg( array( 'page' => 'rejima-seo-image-alt-editor', 's' => rawurlencode( $search ), 'paged' => '%#%' ), admin_url( 'admin.php' ) ), 'format' => '', 'current' => $paged, 'total' => max( 1, (int) $query->max_num_pages ), 'type' => 'list' ) );
			if ( $pagination ) { echo '<nav class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $pagination ) . '</div></nav>'; }
			else { echo '<p>' . esc_html__( 'No additional pages.', 'rejima-seo' ) . '</p>'; }
			else : ?>
				<p><?php esc_html_e( 'No images matched this filter.', 'rejima-seo' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function save_image_alt() {
		if ( ! current_user_can( 'upload_files' ) ) { wp_die( esc_html__( 'You do not have permission to edit image alt text.', 'rejima-seo' ) ); }
		check_admin_referer( self::IMAGE_ACTION );
		$apply = isset( $_POST['rejima_seo_apply_alt'] ) && is_array( $_POST['rejima_seo_apply_alt'] ) ? array_filter( map_deep( wp_unslash( $_POST['rejima_seo_apply_alt'] ), 'absint' ), 'is_int' ) : array();
		$values = isset( $_POST['rejima_seo_image_alts'] ) && is_array( $_POST['rejima_seo_image_alts'] ) ? array_filter( map_deep( wp_unslash( $_POST['rejima_seo_image_alts'] ), 'sanitize_text_field' ), 'is_string' ) : array();
		$updated = 0;
		foreach ( array_unique( $apply ) as $attachment_id ) {
			$attachment = get_post( $attachment_id );
			if ( ! $attachment instanceof WP_Post || 'attachment' !== $attachment->post_type || ! wp_attachment_is_image( $attachment_id ) || ! current_user_can( 'edit_post', $attachment_id ) || ! isset( $values[ $attachment_id ] ) || ! is_scalar( $values[ $attachment_id ] ) ) { continue; }
			$alt = self::limit_text( $values[ $attachment_id ], 1000 );
			if ( '' === $alt ) { delete_post_meta( $attachment_id, '_wp_attachment_image_alt' ); } else { update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt ); }
			++$updated;
		}
		$paged = isset( $_POST['rejima_seo_paged'] ) && is_scalar( $_POST['rejima_seo_paged'] ) ? max( 1, absint( wp_unslash( $_POST['rejima_seo_paged'] ) ) ) : 1;
		$search = isset( $_POST['rejima_seo_search'] ) && is_scalar( $_POST['rejima_seo_search'] ) ? sanitize_text_field( wp_unslash( $_POST['rejima_seo_search'] ) ) : '';
		$url = add_query_arg( array_filter( array( 'page' => 'rejima-seo-image-alt-editor', 'paged' => $paged, 's' => rawurlencode( $search ), 'rejima_seo_alt_updated' => $updated ), static function( $value ) { return '' !== $value; } ), admin_url( 'admin.php' ) );
		wp_safe_redirect( $url );
		exit;
	}

	private static function limit_text( $value, $limit ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $limit, 'UTF-8' ) : substr( $value, 0, $limit );
	}
}
