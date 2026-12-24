<?php
/** Run with wp eval-file on a disposable site with pretty permalinks. */
if ( ! defined( 'ABSPATH' ) || 'cli' !== PHP_SAPI ) { exit; }

global $wpdb;
$check = static function ( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
};
$invoke = static function ( $class, $method, ...$args ) {
	$ref = new ReflectionMethod( $class, $method );
	if ( PHP_VERSION_ID < 80100 ) { $ref->setAccessible( true ); }
	return $ref->invoke( null, ...$args );
};
$rule = static function ( $method, ...$args ) use ( $invoke ) {
	return $invoke( Rejima_SEO_Redirect_Manager::class, $method, ...$args );
};
$links = Rejima_SEO_Internal_Link_Index::class;
$audit = Rejima_SEO_Site_Audit::class;
$schema = Rejima_SEO_Schema_Builder::class;
$before = array( get_current_user_id(), $_POST, $_REQUEST, $_SERVER );
$templates = get_option( $schema::OPTION_KEY, null );
$suggestions = get_option( Rejima_SEO_Redirect_Manager::PENDING_OPTION, null );
$redirect = static function ( $url ) { throw new UnexpectedValueException( $url ); };
$posts = array();
$rules = array();
$prefix = '/cache-test-' . wp_generate_password( 12, false, false );
try {
	wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
	$check( ! $rule( 'find_redirect_for_path', $prefix ), 'Unexpected match' );
	$check( 'added' === $rule( 'store_redirect', '^' . $prefix . '/(.*)$', '/new/$1', 301, false, true, false, true ), 'Insert regex' );
	$regex = $rule( 'find_redirect_for_path', $prefix . '/1' );
	$check( '/new/1' === $regex['resolved_target'], 'Refresh empty regex cache' );
	$rules[] = $regex['id'];
	$check( 'added' === $rule( 'store_redirect', $prefix . '/1', '/exact', 301, false ), 'Insert exact' );
	$exact = $rule( 'find_redirect_for_path', $prefix . '/1' );
	$rules[] = $exact['id'];
	$count = $wpdb->num_queries;
	$check( '/exact' === $rule( 'find_redirect_for_path', $prefix . '/1' )['resolved_target'] && $count === $wpdb->num_queries, 'Reuse exact rule' );
	$check( 'disabled' === $rule( 'change_rule', $exact['id'], false ), 'Disable exact' );
	$check( '/new/1' === $rule( 'find_redirect_for_path', $prefix . '/1' )['resolved_target'], 'Use regex after disable' );
	$check( 'enabled' === $rule( 'change_rule', $exact['id'], true ), 'Reenable exact' );
	$check( '/exact' === $rule( 'find_redirect_for_path', $prefix . '/1' )['resolved_target'], 'Invalidate disabled result' );
	foreach ( $rules as $id ) { $rule( 'delete_rule', $id ); }
	$rules = array();
	$check( ! $rule( 'find_redirect_for_path', $prefix . '/1' ), 'Invalidate deleted rules' );

	$target = wp_insert_post( array( 'post_status' => 'publish', 'post_title' => 'Link target ' . $prefix ) );
	$posts[] = $target;
	$source = wp_insert_post( array( 'post_status' => 'publish', 'post_title' => 'Link source ' . $prefix, 'post_content' => '<a href="' . get_permalink( $target ) . '">Test</a>' ) );
	$posts[] = $source;
	$check( $target && $source, 'Create fixtures' );
	$links::counts( $target );
	$links::index_saved_post_async( $source );
	$check( 1 === $links::counts( $target )['inbound'] && 1 === $links::counts( $source )['outbound'], 'Refresh link counts' );
	$count = $wpdb->num_queries;
	$links::counts( $source );
	$check( $count === $wpdb->num_queries, 'Reuse link counts' );
	$links::remove_deleted_post( $source );
	$check( 0 === $links::counts( $target )['inbound'], 'Invalidate inbound counts' );
	$ids = $invoke( $links, 'next_batch_ids', $target - 1 );
	$check( in_array( $target, $ids, true ), 'Batch cursor and post type bindings' );
	$missing = $invoke( $audit, 'count_missing_descriptions' );
	update_post_meta( $target, Rejima_SEO::META_DESCRIPTION, 'Verified' );
	$check( $missing - 1 === $invoke( $audit, 'count_missing_descriptions' ), 'Refresh audit after edit' );

	$query = static function ( $excluded = '', $news = false ) use ( $prefix ) {
		// WP_Query ignores exclusions when post__in is set. Scope fixtures by their unique titles.
		return get_posts( array( 'fields' => 'ids', 's' => substr( $prefix, 1 ) ) + Rejima_SEO::sitemap_filters( $excluded, null, $news ) );
	};
	$check( array( $target ) === $query( (string) $source ), 'Manual exclusion' );
	update_post_meta( $target, '_rejima_seo_noindex', '1' );
	$check( array( $source ) === $query(), 'Noindex exclusion' );
	update_post_meta( $source, Rejima_SEO_News::EXCLUDE_META, '1' );
	$check( ! $query( '', true ) && array( $source ) === $query(), 'News-only exclusion' );
	update_post_meta( $source, Rejima_SEO::META_CANONICAL, 'https://example.test/other/' );
	$check( ! $query(), 'Canonical exclusion' );

	add_filter( 'wp_redirect', $redirect, -100 );
	$save = static function ( $rows ) use ( $schema ) {
		$_POST = $_REQUEST = array( '_wpnonce' => wp_create_nonce( $schema::SAVE_ACTION ), 'templates' => wp_slash( $rows ) );
		try { $schema::save_templates(); } catch ( UnexpectedValueException $result ) {
			parse_str( wp_parse_url( $result->getMessage(), PHP_URL_QUERY ), $query );
			return $query['rejima_seo_schema_notice'];
		}
	};
	$rows = array_fill( 0, $schema::MAX_TEMPLATES, array( 'name' => '', 'type' => '', 'properties' => '{}' ) );
	$rows[0] = array( 'name' => 'Recipe', 'type' => 'Recipe', 'properties' => '{"name":"{{title}}"}', 'post_types' => array( 'post' ) );
	$check( 'saved' === $save( $rows ), 'Complete schema form' );
	$saved = get_option( $schema::OPTION_KEY );
	$check( 'Recipe' === $saved[0]['name'], 'Persist valid schema' );
	$rows[0]['properties'] = '{bad';
	$check( 'invalid' === $save( $rows ) && 'invalid' === $save( array() ) && 'invalid' === $save( array_slice( $rows, 1 ) ), 'Reject malformed schemas' );
	$check( $saved === get_option( $schema::OPTION_KEY ), 'Keep valid schema on failure' );
	echo "Cache, sitemap and schema form checks passed.\n";
} finally {
	remove_filter( 'wp_redirect', $redirect, -100 );
	foreach ( $rules as $id ) { $rule( 'delete_rule', $id ); }
	foreach ( $posts as $id ) { if ( $id ) { wp_delete_post( $id, true ); } }
	if ( null === $suggestions ) { delete_option( Rejima_SEO_Redirect_Manager::PENDING_OPTION ); }
	else { update_option( Rejima_SEO_Redirect_Manager::PENDING_OPTION, $suggestions, false ); }
	if ( null === $templates ) { delete_option( $schema::OPTION_KEY ); }
	else { update_option( $schema::OPTION_KEY, $templates, false ); }
	list( $user_id, $_POST, $_REQUEST, $_SERVER ) = $before;
	wp_set_current_user( $user_id );
}
