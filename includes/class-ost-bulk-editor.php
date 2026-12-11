<?php
/**
 * Paginated bulk editing for SEO titles and descriptions.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class OST_Bulk_Editor {
	const ACTION = 'ost_save_bulk_metadata';
	const IMAGE_ACTION = 'ost_save_bulk_image_alt';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 110 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
		add_action( 'admin_post_' . self::IMAGE_ACTION, array( __CLASS__, 'save_image_alt' ) );
	}

	public static function add_menu() {
		add_submenu_page( 'open-seo-toolkit', __( 'Bulk SEO editor', 'open-seo-toolkit' ), __( 'Bulk editor', 'open-seo-toolkit' ), 'edit_posts', 'ost-bulk-editor', array( __CLASS__, 'render_page' ) );
		add_submenu_page( 'open-seo-toolkit', __( 'Bulk image alt editor', 'open-seo-toolkit' ), __( 'Image alt editor', 'open-seo-toolkit' ), 'upload_files', 'ost-image-alt-editor', array( __CLASS__, 'render_image_page' ) );
	}

	private static function editable_post_types() {
		$types = get_post_types( array( 'public' => true, 'show_ui' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	public static function render_page() {
		if ( ! current_user_can( 'edit_posts' ) ) { wp_die( esc_html__( 'You do not have permission to edit SEO metadata.', 'open-seo-toolkit' ) ); }
		$types = self::editable_post_types();
		$type = isset( $_GET['post_type'] ) && is_scalar( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post';
		if ( ! isset( $types[ $type ] ) ) { $type = $types ? key( $types ) : ''; }
		$paged = isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$search = isset( $_GET['s'] ) && is_scalar( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$notice = isset( $_GET['ost_bulk_updated'] ) && is_scalar( $_GET['ost_bulk_updated'] ) ? absint( wp_unslash( $_GET['ost_bulk_updated'] ) ) : null;
		$query = new WP_Query( array( 'post_type' => $type ? $type : array( 'ost_no_matching_type' ), 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'posts_per_page' => 25, 'paged' => $paged, 's' => $search, 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => false ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Bulk SEO editor', 'open-seo-toolkit' ); ?></h1>
			<p><?php esc_html_e( 'Update SEO titles and meta descriptions for several posts or products at once. Check a field’s Update box to apply it; unchecked fields are left alone. Selecting Update with a blank value removes that custom value and lets the template apply.', 'open-seo-toolkit' ); ?></p>
			<?php if ( null !== $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php printf(
					/* translators: %d is the number of content items updated. */
					esc_html__( 'Updated SEO metadata on %d items.', 'open-seo-toolkit' ),
					esc_html( (string) absint( $notice ) )
				); ?></p></div><?php endif; ?>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="ost-bulk-editor">
				<label for="ost-bulk-type"><?php esc_html_e( 'Content type', 'open-seo-toolkit' ); ?></label>
				<select id="ost-bulk-type" name="post_type">
					<?php foreach ( $types as $post_type ) : if ( ! current_user_can( $post_type->cap->edit_posts ) ) { continue; } ?>
						<option value="<?php echo esc_attr( $post_type->name ); ?>" <?php selected( $type, $post_type->name ); ?>><?php echo esc_html( $post_type->labels->name ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="ost-bulk-search" class="screen-reader-text"><?php esc_html_e( 'Search content', 'open-seo-toolkit' ); ?></label>
				<input id="ost-bulk-search" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search content', 'open-seo-toolkit' ); ?>">
				<?php submit_button( __( 'Filter', 'open-seo-toolkit' ), 'secondary', '', false ); ?>
			</form>
			<?php if ( $query->have_posts() ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<input type="hidden" name="ost_post_type" value="<?php echo esc_attr( $type ); ?>">
				<input type="hidden" name="ost_paged" value="<?php echo esc_attr( (string) $paged ); ?>">
				<input type="hidden" name="ost_search" value="<?php echo esc_attr( $search ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<div style="overflow-x:auto">
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Content', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'SEO title', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Meta description', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Social title', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Social description', 'open-seo-toolkit' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $query->posts as $post ) :
						if ( ! $post instanceof WP_Post || ! current_user_can( 'edit_post', $post->ID ) ) { continue; }
						$title = get_post_meta( $post->ID, '_ost_seo_title', true );
						$description = get_post_meta( $post->ID, '_ost_meta_description', true );
						$og_title = get_post_meta( $post->ID, '_ost_og_title', true );
						$og_description = get_post_meta( $post->ID, '_ost_og_description', true );
						?>
						<tr>
							<td><a href="<?php echo esc_url( get_edit_post_link( $post->ID ) ); ?>"><strong><?php echo esc_html( get_the_title( $post ) ?: __( '(no title)', 'open-seo-toolkit' ) ); ?></strong></a><br><span class="description"><?php echo esc_html( get_post_status_object( $post->post_status )->label ); ?> · <?php echo esc_html( get_the_modified_date( '', $post ) ); ?></span></td>
							<td><label><input type="checkbox" name="ost_apply_title[]" value="<?php echo esc_attr( (string) $post->ID ); ?>"> <?php esc_html_e( 'Update', 'open-seo-toolkit' ); ?></label><textarea class="large-text" rows="2" name="ost_titles[<?php echo esc_attr( (string) $post->ID ); ?>]"><?php echo esc_textarea( $title ); ?></textarea></td>
							<td><label><input type="checkbox" name="ost_apply_description[]" value="<?php echo esc_attr( (string) $post->ID ); ?>"> <?php esc_html_e( 'Update', 'open-seo-toolkit' ); ?></label><textarea class="large-text" rows="3" name="ost_descriptions[<?php echo esc_attr( (string) $post->ID ); ?>]"><?php echo esc_textarea( $description ); ?></textarea></td>
							<td><label><input type="checkbox" name="ost_apply_og_title[]" value="<?php echo esc_attr( (string) $post->ID ); ?>"> <?php esc_html_e( 'Update', 'open-seo-toolkit' ); ?></label><textarea class="large-text" rows="2" name="ost_og_titles[<?php echo esc_attr( (string) $post->ID ); ?>]"><?php echo esc_textarea( $og_title ); ?></textarea></td>
							<td><label><input type="checkbox" name="ost_apply_og_description[]" value="<?php echo esc_attr( (string) $post->ID ); ?>"> <?php esc_html_e( 'Update', 'open-seo-toolkit' ); ?></label><textarea class="large-text" rows="3" name="ost_og_descriptions[<?php echo esc_attr( (string) $post->ID ); ?>]"><?php echo esc_textarea( $og_description ); ?></textarea></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
				<?php submit_button( __( 'Save selected fields', 'open-seo-toolkit' ) ); ?>
			</form>
			<?php
			$pagination = paginate_links( array( 'base' => add_query_arg( array( 'page' => 'ost-bulk-editor', 'post_type' => $type, 's' => $search, 'paged' => '%#%' ), admin_url( 'admin.php' ) ), 'format' => '', 'current' => $paged, 'total' => max( 1, (int) $query->max_num_pages ), 'type' => 'list' ) );
			if ( $pagination ) { echo '<nav class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $pagination ) . '</div></nav>'; }
			else { echo '<p>' . esc_html__( 'No additional pages.', 'open-seo-toolkit' ) . '</p>'; }
			else : ?>
				<p><?php esc_html_e( 'No content matched this filter.', 'open-seo-toolkit' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function save() {
		if ( ! current_user_can( 'edit_posts' ) ) { wp_die( esc_html__( 'You do not have permission to edit SEO metadata.', 'open-seo-toolkit' ) ); }
		check_admin_referer( self::ACTION );
		$type = isset( $_POST['ost_post_type'] ) && is_scalar( $_POST['ost_post_type'] ) ? sanitize_key( wp_unslash( $_POST['ost_post_type'] ) ) : '';
		$types = self::editable_post_types();
		if ( ! isset( $types[ $type ] ) || ! current_user_can( $types[ $type ]->cap->edit_posts ) ) { wp_die( esc_html__( 'This content type is not available for bulk editing.', 'open-seo-toolkit' ) ); }
		$apply_title = isset( $_POST['ost_apply_title'] ) && is_array( $_POST['ost_apply_title'] ) ? array_map( 'absint', wp_unslash( $_POST['ost_apply_title'] ) ) : array();
		$apply_description = isset( $_POST['ost_apply_description'] ) && is_array( $_POST['ost_apply_description'] ) ? array_map( 'absint', wp_unslash( $_POST['ost_apply_description'] ) ) : array();
		$apply_og_title = isset( $_POST['ost_apply_og_title'] ) && is_array( $_POST['ost_apply_og_title'] ) ? array_map( 'absint', wp_unslash( $_POST['ost_apply_og_title'] ) ) : array();
		$apply_og_description = isset( $_POST['ost_apply_og_description'] ) && is_array( $_POST['ost_apply_og_description'] ) ? array_map( 'absint', wp_unslash( $_POST['ost_apply_og_description'] ) ) : array();
		$titles = isset( $_POST['ost_titles'] ) && is_array( $_POST['ost_titles'] ) ? wp_unslash( $_POST['ost_titles'] ) : array();
		$descriptions = isset( $_POST['ost_descriptions'] ) && is_array( $_POST['ost_descriptions'] ) ? wp_unslash( $_POST['ost_descriptions'] ) : array();
		$og_titles = isset( $_POST['ost_og_titles'] ) && is_array( $_POST['ost_og_titles'] ) ? wp_unslash( $_POST['ost_og_titles'] ) : array();
		$og_descriptions = isset( $_POST['ost_og_descriptions'] ) && is_array( $_POST['ost_og_descriptions'] ) ? wp_unslash( $_POST['ost_og_descriptions'] ) : array();
		$ids = array_unique( array_merge( $apply_title, $apply_description, $apply_og_title, $apply_og_description ) );
		$updated = 0;
		foreach ( $ids as $post_id ) {
			$post = get_post( absint( $post_id ) );
			if ( ! $post instanceof WP_Post || $type !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) { continue; }
			$changed = false;
			if ( in_array( $post->ID, $apply_title, true ) && isset( $titles[ $post->ID ] ) && is_scalar( $titles[ $post->ID ] ) ) {
				$title = self::limit_text( sanitize_text_field( (string) $titles[ $post->ID ] ), 255 );
				if ( '' === $title ) { delete_post_meta( $post->ID, '_ost_seo_title' ); } else { update_post_meta( $post->ID, '_ost_seo_title', $title ); }
				$changed = true;
			}
			if ( in_array( $post->ID, $apply_description, true ) && isset( $descriptions[ $post->ID ] ) && is_scalar( $descriptions[ $post->ID ] ) ) {
				$description = self::limit_text( sanitize_text_field( (string) $descriptions[ $post->ID ] ), 1000 );
				if ( '' === $description ) { delete_post_meta( $post->ID, '_ost_meta_description' ); } else { update_post_meta( $post->ID, '_ost_meta_description', $description ); }
				$changed = true;
			}
			if ( in_array( $post->ID, $apply_og_title, true ) && isset( $og_titles[ $post->ID ] ) && is_scalar( $og_titles[ $post->ID ] ) ) {
				$title = self::limit_text( sanitize_text_field( (string) $og_titles[ $post->ID ] ), 255 );
				if ( '' === $title ) { delete_post_meta( $post->ID, '_ost_og_title' ); } else { update_post_meta( $post->ID, '_ost_og_title', $title ); }
				$changed = true;
			}
			if ( in_array( $post->ID, $apply_og_description, true ) && isset( $og_descriptions[ $post->ID ] ) && is_scalar( $og_descriptions[ $post->ID ] ) ) {
				$description = self::limit_text( sanitize_text_field( (string) $og_descriptions[ $post->ID ] ), 1000 );
				if ( '' === $description ) { delete_post_meta( $post->ID, '_ost_og_description' ); } else { update_post_meta( $post->ID, '_ost_og_description', $description ); }
				$changed = true;
			}
			if ( $changed ) { ++$updated; }
		}
		$paged = isset( $_POST['ost_paged'] ) && is_scalar( $_POST['ost_paged'] ) ? max( 1, absint( wp_unslash( $_POST['ost_paged'] ) ) ) : 1;
		$search = isset( $_POST['ost_search'] ) && is_scalar( $_POST['ost_search'] ) ? sanitize_text_field( wp_unslash( $_POST['ost_search'] ) ) : '';
		$url = add_query_arg( array_filter( array( 'page' => 'ost-bulk-editor', 'post_type' => $type, 'paged' => $paged, 's' => $search, 'ost_bulk_updated' => $updated ), static function( $value ) { return '' !== $value; } ), admin_url( 'admin.php' ) );
		wp_safe_redirect( $url );
		exit;
	}

	public static function render_image_page() {
		if ( ! current_user_can( 'upload_files' ) ) { wp_die( esc_html__( 'You do not have permission to edit image alt text.', 'open-seo-toolkit' ) ); }
		$paged = isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$search = isset( $_GET['s'] ) && is_scalar( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$updated = isset( $_GET['ost_alt_updated'] ) && is_scalar( $_GET['ost_alt_updated'] ) ? absint( wp_unslash( $_GET['ost_alt_updated'] ) ) : null;
		$query = new WP_Query( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image', 'posts_per_page' => 25, 'paged' => $paged, 's' => $search, 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => false ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Bulk image alt editor', 'open-seo-toolkit' ); ?></h1>
			<p><?php esc_html_e( 'Review and edit alt text for existing images. Check Update for each image you want to change. Selecting Update with a blank value clears its alt text; use an empty value only for decorative images.', 'open-seo-toolkit' ); ?></p>
			<?php if ( null !== $updated ) : ?><div class="notice notice-success is-dismissible"><p><?php printf(
					/* translators: %d is the number of images updated. */
					esc_html__( 'Updated alt text on %d images.', 'open-seo-toolkit' ),
					esc_html( (string) absint( $updated ) )
				); ?></p></div><?php endif; ?>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="ost-image-alt-editor">
				<label for="ost-image-alt-search" class="screen-reader-text"><?php esc_html_e( 'Search images', 'open-seo-toolkit' ); ?></label>
				<input id="ost-image-alt-search" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search images', 'open-seo-toolkit' ); ?>">
				<?php submit_button( __( 'Filter', 'open-seo-toolkit' ), 'secondary', '', false ); ?>
			</form>
			<?php if ( $query->have_posts() ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::IMAGE_ACTION ); ?>">
				<input type="hidden" name="ost_paged" value="<?php echo esc_attr( (string) $paged ); ?>">
				<input type="hidden" name="ost_search" value="<?php echo esc_attr( $search ); ?>">
				<?php wp_nonce_field( self::IMAGE_ACTION ); ?>
				<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Image', 'open-seo-toolkit' ); ?></th><th><?php esc_html_e( 'Alt text', 'open-seo-toolkit' ); ?></th></tr></thead><tbody>
				<?php foreach ( $query->posts as $attachment ) :
					if ( ! $attachment instanceof WP_Post || ! wp_attachment_is_image( $attachment->ID ) || ! current_user_can( 'edit_post', $attachment->ID ) ) { continue; }
					$alt = get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true );
					?>
					<tr><td style="width:220px"><a href="<?php echo esc_url( get_edit_post_link( $attachment->ID ) ); ?>"><?php echo wp_kses_post( wp_get_attachment_image( $attachment->ID, array( 160, 120 ), true, array( 'style' => 'max-width:160px;height:auto' ) ) ); ?></a><br><a href="<?php echo esc_url( get_edit_post_link( $attachment->ID ) ); ?>"><strong><?php echo esc_html( get_the_title( $attachment ) ); ?></strong></a></td><td><label><input type="checkbox" name="ost_apply_alt[]" value="<?php echo esc_attr( (string) $attachment->ID ); ?>"> <?php esc_html_e( 'Update', 'open-seo-toolkit' ); ?></label><textarea class="large-text" rows="3" name="ost_image_alts[<?php echo esc_attr( (string) $attachment->ID ); ?>]" maxlength="1000"><?php echo esc_textarea( $alt ); ?></textarea></td></tr>
				<?php endforeach; ?>
				</tbody></table>
				<?php submit_button( __( 'Save selected alt text', 'open-seo-toolkit' ) ); ?>
			</form>
			<?php
			$pagination = paginate_links( array( 'base' => add_query_arg( array( 'page' => 'ost-image-alt-editor', 's' => $search, 'paged' => '%#%' ), admin_url( 'admin.php' ) ), 'format' => '', 'current' => $paged, 'total' => max( 1, (int) $query->max_num_pages ), 'type' => 'list' ) );
			if ( $pagination ) { echo '<nav class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $pagination ) . '</div></nav>'; }
			else { echo '<p>' . esc_html__( 'No additional pages.', 'open-seo-toolkit' ) . '</p>'; }
			else : ?>
				<p><?php esc_html_e( 'No images matched this filter.', 'open-seo-toolkit' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function save_image_alt() {
		if ( ! current_user_can( 'upload_files' ) ) { wp_die( esc_html__( 'You do not have permission to edit image alt text.', 'open-seo-toolkit' ) ); }
		check_admin_referer( self::IMAGE_ACTION );
		$apply = isset( $_POST['ost_apply_alt'] ) && is_array( $_POST['ost_apply_alt'] ) ? array_map( 'absint', wp_unslash( $_POST['ost_apply_alt'] ) ) : array();
		$values = isset( $_POST['ost_image_alts'] ) && is_array( $_POST['ost_image_alts'] ) ? wp_unslash( $_POST['ost_image_alts'] ) : array();
		$updated = 0;
		foreach ( array_unique( $apply ) as $attachment_id ) {
			$attachment = get_post( $attachment_id );
			if ( ! $attachment instanceof WP_Post || 'attachment' !== $attachment->post_type || ! wp_attachment_is_image( $attachment_id ) || ! current_user_can( 'edit_post', $attachment_id ) || ! isset( $values[ $attachment_id ] ) || ! is_scalar( $values[ $attachment_id ] ) ) { continue; }
			$alt = self::limit_text( sanitize_text_field( (string) $values[ $attachment_id ] ), 1000 );
			if ( '' === $alt ) { delete_post_meta( $attachment_id, '_wp_attachment_image_alt' ); } else { update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt ); }
			++$updated;
		}
		$paged = isset( $_POST['ost_paged'] ) && is_scalar( $_POST['ost_paged'] ) ? max( 1, absint( wp_unslash( $_POST['ost_paged'] ) ) ) : 1;
		$search = isset( $_POST['ost_search'] ) && is_scalar( $_POST['ost_search'] ) ? sanitize_text_field( wp_unslash( $_POST['ost_search'] ) ) : '';
		$url = add_query_arg( array_filter( array( 'page' => 'ost-image-alt-editor', 'paged' => $paged, 's' => $search, 'ost_alt_updated' => $updated ), static function( $value ) { return '' !== $value; } ), admin_url( 'admin.php' ) );
		wp_safe_redirect( $url );
		exit;
	}

	private static function limit_text( $value, $limit ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $limit, 'UTF-8' ) : substr( $value, 0, $limit );
	}
}
