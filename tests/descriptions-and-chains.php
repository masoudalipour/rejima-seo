<?php
/** wp eval-file on a disposable WooCommerce site with pretty permalinks. */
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
$seo = static function ( $method, ...$args ) use ( $invoke ) { return $invoke( Rejima_SEO::class, $method, ...$args ); };
$rule = static function ( $method, ...$args ) use ( $invoke ) { return $invoke( Rejima_SEO_Redirect_Manager::class, $method, ...$args ); };
$check( '4006381333931' === $seo( 'verified_gtin', '۴۰۰۶۳۸۱۳۳۳۹۳۱' )['gtin13'], 'Persian GTIN' );
$check( ! $seo( 'verified_gtin', '٤٠٠٦٣٨١٣٣٣٩٣٢' ), 'Bad Arabic check digit' );
$summary = $seo( 'short_description', '<p>چای</p><p>سبز</p>' . str_repeat( ' یک محصول', 45 ) );
$check( 0 === strpos( $summary, 'چای سبز' ) && preg_match( '/^.{1,159}…$/u', $summary ), 'Unicode and block spacing' );
$prefix = '/r52-' . wp_generate_password( 9, false, false );
$posts = array();
$suggestions = get_option( Rejima_SEO_Redirect_Manager::PENDING_OPTION, null );
$old = array( $_GET, $_POST, $_REQUEST, $_SERVER, $GLOBALS['wp_query'], $GLOBALS['post'] ?? null );
$user_id = get_current_user_id();
$member = 0;
$term = 0;
$extra_term = 0;
$plugins = static function () { return array( 'wordpress-seo/wp-seo.php' ); };
$on = static function () { return 1; };
$intercept = static function ( $url, $status ) { throw new UnexpectedValueException( $url, $status ); };
add_filter( 'wp_redirect', $intercept, -100, 2 );
try {
	$product = new WC_Product_Simple();
	$product->set_status( 'publish' );
	$product->set_name( 'چای سبز' );
	$product->set_regular_price( '300000' );
	$product->set_sku( ltrim( $prefix, '/' ) );
	$product->update_meta_data( '_rejima_seo_size', '500 g' );
	$product->update_meta_data( '_rejima_seo_brand', 'Test Brand' );
	$id = $product->save();
	$posts[] = $id;
	$url = get_permalink( $id );
	$GLOBALS['wp_query'] = new WP_Query( array( 'post_type' => 'product', 'p' => $id ) );
	$GLOBALS['post'] = get_post( $id );
	$meta = $seo( 'current_metadata' );
	$check( false !== strpos( $meta['description'], 'چای سبز' ) && false !== strpos( $meta['description'], 'Test Brand' ) && false !== strpos( $meta['description'], '500 g' ), 'Sparse catalog fallback' );
	$check( $meta['description'] === $meta['og_description'] && $meta['description'] === $meta['twitter_description'], 'Social defaults' );
	$check( ! metadata_exists( 'post', $id, Rejima_SEO::META_DESCRIPTION ), 'Render without writing' );
	ob_start();
	Rejima_SEO::product_schema();
	$node = json_decode( wp_strip_all_tags( str_replace( array( '<script type="application/ld+json">', '</script>' ), '', ob_get_clean() ) ), true );
	$check( $node && $meta['description'] === $node['description'] && ! isset( $node['image'] ) && $product->get_sku() === $node['sku'], 'Factual structured data' );
	$variant = new WC_Product_Variation();
	$variant->set_parent_id( $id );
	$variant->set_name( 'Sample variant' );
	$child = $seo( 'variation_schema', $variant, $product, 'Shared description', array( home_url( '/photo.jpg' ) ) );
	$check( 'Shared description' === $child['description'] && home_url( '/photo.jpg' ) === $child['image'] && ! isset( $child['sku'] ), 'Variant fallback without copying SKU' );
	$attr = new WC_Product_Attribute();
	$attr->set_name( 'برند' );
	$attr->set_options( array( 'Example' ) );
	$sample = new WC_Product_Simple();
	$sample->set_attributes( array( $attr ) );
	$check( 'Example' === $seo( 'product_fact_value', $sample, 'brand' ), 'Localized brand' );
	$attr->set_options( array( 'One', 'Two' ) );
	$sample->set_attributes( array( $attr ) );
	$check( '' === $seo( 'product_fact_value', $sample, 'brand' ), 'Ambiguous brands' );
	update_post_meta( $id, Rejima_SEO::META_DESCRIPTION, 'Editor copy' );
	update_post_meta( $id, '_rejima_seo_og_description', 'Social copy' );
	$meta = $seo( 'current_metadata' );
	$check( 'Editor copy' === $meta['description'] && 'Social copy' === $meta['og_description'], 'Manual overrides' );

	foreach ( array(
		array( '/a', '/b', 301, true ), array( '/b', '/c', 301, true ), array( '/c', $url, 301, true ),
		array( '/drop', '/b', 301, false ), array( '/temp', '/b', 302, true ), array( '/mixed', '/temp', 301, true ),
		array( '/gone', '', 410, false ), array( '/before', '/gone', 301, false ),
		array( '/keep', '/drop', 301, true ), array( '/file', '/asset.pdf', 301, true ),
	) as list( $from, $to, $code, $query ) ) {
		$target = $url === $to || '/asset.pdf' === $to ? $to : $prefix . $to;
		$check( 'added' === $rule( 'store_redirect', $prefix . $from, $target, $code, false, true, $query ), 'Create ' . $from );
	}
	$_GET = array( 'src' => 'test' );
	foreach ( array(
		'/a' => array( 301, $url . '?src=test' ), '/keep' => array( 301, $url ),
		'/temp' => array( 302, home_url( $prefix . '/b?src=test' ) ), '/mixed' => array( 301, home_url( $prefix . '/temp?src=test' ) ),
		'/before' => array( 301, home_url( $prefix . '/gone' ) ), '/file' => array( 301, home_url( '/asset.pdf?src=test' ) ),
	) as $path => $expect ) {
		$_SERVER['REQUEST_URI'] = $prefix . $path;
		try {
			Rejima_SEO_Redirect_Manager::maybe_redirect();
			throw new RuntimeException( 'No redirect' );
		} catch ( UnexpectedValueException $e ) {
			$check( $expect === array( $e->getCode(), $e->getMessage() ), $path . ' got ' . $e->getMessage() . ' expected ' . $expect[1] );
		}
	}
	$check( 'loop' === $rule( 'store_redirect', $url, $prefix . '/a', 301, false ), 'Cycle detection' );

	// Persian addresses as people type them, as browsers and Google send them, and as WordPress saves them.
	$visit = static function ( $path ) {
		$_SERVER['REQUEST_URI'] = $path;
		try { Rejima_SEO_Redirect_Manager::maybe_redirect(); } catch ( UnexpectedValueException $e ) { return array( $e->getCode(), $e->getMessage() ); }
		return array();
	};
	$check( 'added' === $rule( 'store_redirect', $prefix . '/مربای-هویج/', '/product-category/' . 'مربا' . '/', 301, false, true, true ), 'Create a Persian rule' );
	$category = array( 301, home_url( '/product-category/' . strtolower( rawurlencode( 'مربا' ) ) . '/?src=test' ) );
	foreach ( array( 'مربای-هویج', rawurlencode( 'مربای-هویج' ), strtolower( rawurlencode( 'مربای-هویج' ) ) . '/' ) as $form ) {
		$check( $category === $visit( $prefix . '/' . $form ), 'Persian address, one hop, query kept: ' . $form );
	}

	// A page that moves and moves back must open again.
	$slug = substr( strtolower( $prefix ), 1 );
	$moved = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'کیک', 'post_name' => $slug . '-کیک' ) );
	$posts[] = $moved;
	$first = $rule( 'normalize_path', get_permalink( $moved ) );
	wp_update_post( array( 'ID' => $moved, 'post_name' => $slug . '-new' ) );
	$second = $rule( 'normalize_path', get_permalink( $moved ) );
	$check( array( 301, get_permalink( $moved ) . '?src=test' ) === $visit( $first ), 'Redirect a changed address and keep the query' );
	wp_update_post( array( 'ID' => $moved, 'post_name' => $slug . '-کیک' ) );
	$check( ! $rule( 'exact_rule', $first ) && array( 301, get_permalink( $moved ) . '?src=test' ) === $visit( $second ), 'Change an address back' );

	// Deleted pages stay on the list until someone acts, and an old rule never hides a restored page.
	$pending = static function () use ( $rule, $first ) { return wp_list_filter( $rule( 'pending_redirects' ), array( 'source_path' => $first ) ); };
	wp_trash_post( $moved );
	$check( array( $moved ) === array_values( wp_list_pluck( $pending(), 'post_id' ) ), 'Suggest a redirect after deletion' );
	wp_untrash_post( $moved );
	$check( (bool) $pending(), 'Keep the suggestion while the restored page is a draft' );
	wp_update_post( array( 'ID' => $moved, 'post_status' => 'publish' ) );
	$check( ! $pending(), 'Forget the suggestion when the page is public again' );
	wp_trash_post( $moved );
	$check( 'added' === $rule( 'store_redirect', $first, '/', 301, false ) && ! $pending() && $rule( 'exact_rule', $first ), 'Handle the suggestion with a redirect' );
	wp_untrash_post( $moved );
	$check( (bool) $rule( 'exact_rule', $first ), 'Keep the rule while the page is a draft' );
	wp_update_post( array( 'ID' => $moved, 'post_status' => 'publish' ) );
	$check( ! $rule( 'exact_rule', $first ), 'Open the restored page' );
	$check( 'added' === $rule( 'store_redirect', $first, '/', 302, false ), 'Redirect a live page on purpose' );
	wp_update_post( array( 'ID' => $moved, 'post_content' => 'Edited' ) );
	$check( (bool) $rule( 'exact_rule', $first ), 'Editing the page keeps that rule' );
	$rule( 'delete_rule', $rule( 'exact_rule', $first )['id'] );

	// A regular expression, or a rule that is switched on again, also handles a suggestion.
	wp_trash_post( $moved );
	$check( (bool) $pending(), 'Suggest again after the next deletion' );
	$check( 'added' === $rule( 'store_redirect', '^' . strtolower( $prefix ) . '-(?:کیک|نان)$', '/', 301, false, true, true, true ) && ! $pending(), 'Handle the suggestion with a regex' );
	$rule( 'delete_rule', $rule( 'find_redirect_for_path', $first )['id'] );
	wp_untrash_post( $moved );
	wp_update_post( array( 'ID' => $moved, 'post_status' => 'publish' ) );
	$check( 'added' === $rule( 'store_redirect', $first, '/', 301, false, false ), 'Rule that is switched off' );
	wp_trash_post( $moved );
	$check( (bool) $pending(), 'A rule that is switched off does not help visitors' );
	$check( 'enabled' === $rule( 'change_rule', $rule( 'exact_rule', $first )['id'], true ) && ! $pending(), 'Handle the suggestion by switching the rule on' );
	$rule( 'delete_rule', $rule( 'exact_rule', $first )['id'] );
	wp_delete_post( $moved, true );
	$check( ! $pending(), 'Emptying the trash does not repeat a handled suggestion' );

	// WordPress shortens long names in the trash. The suggestion must keep the address that visitors know.
	$page = static function ( $name, $more = array() ) use ( &$posts, $slug ) {
		$id = wp_insert_post( $more + array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $name, 'post_name' => $slug . '-' . $name ) );
		$posts[] = $id;
		return $id;
	};
	$listed = static function ( $id ) use ( $rule ) { return implode( ',', wp_list_pluck( wp_list_filter( $rule( 'pending_redirects' ), array( 'post_id' => $id ) ), 'source_path' ) ); };
	$forget = static function ( $id ) use ( $rule ) { $rule( 'remove_pending_redirect', 'post_id', $id ); delete_post_meta( $id, Rejima_SEO_Redirect_Manager::HANDLED_META ); };
	$long = $page( str_repeat( 'نان-جو-', 6 ) );
	$address = $rule( 'normalize_path', get_permalink( $long ) );
	$check( strlen( basename( $address ) ) > 191, 'Long address' );
	wp_trash_post( $long );
	$check( $address === $listed( $long ), 'Suggest the full address' );
	$forget( $long ); // As if it was deleted before the update.
	wp_delete_post( $long, true );
	$check( $address === $listed( $long ), 'Suggest the full address when the trash is emptied: ' . $listed( $long ) );

	// Handle two deleted URLs belonging to one post independently, through the actual forms.
	$submit = static function ( $method, $action, $fields ) {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST = $fields;
		$_REQUEST = $_POST + array( '_wpnonce' => wp_create_nonce( $action ) );
		try { Rejima_SEO_Redirect_Manager::$method(); }
		catch ( UnexpectedValueException $result ) { return $result->getMessage(); }
		throw new RuntimeException( 'No redirect after ' . $method );
	};
	wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
	$twice = $page( 'once' );
	$once = $rule( 'normalize_path', get_permalink( $twice ) );
	wp_trash_post( $twice );
	wp_untrash_post( $twice );
	wp_update_post( array( 'ID' => $twice, 'post_name' => $slug . '-twice', 'post_status' => 'publish' ) );
	$again_path = $rule( 'normalize_path', get_permalink( $twice ) );
	wp_trash_post( $twice );
	$check( $again_path . ',' . $once === $listed( $twice ), 'Keep both deleted addresses' );
	$key = hash( 'sha256', $again_path );
	ob_start();
	Rejima_SEO_Redirect_Manager::render_pending_redirect_notices();
	$html = ob_get_clean();
	$check( false !== strpos( $html, 'name="pending_key" value="' . $key . '"' ), 'Address-specific dismiss button' );
	$submit( 'dismiss_pending_redirect', Rejima_SEO_Redirect_Manager::DISMISS_PENDING_ACTION . '_' . $key, array( 'pending_key' => $key ) );
	$check( $once === $listed( $twice ), 'Dismiss only the selected address' );
	wp_set_current_user( $user_id );

	// A parent and its child, deleted together.
	$parent = $page( 'parent' );
	$child = $page( 'child', array( 'post_parent' => $parent ) );
	$address = $rule( 'normalize_path', get_permalink( $child ) );
	wp_trash_post( $parent );
	wp_trash_post( $child );
	$check( $address === $listed( $child ), 'Address below a deleted parent: ' . $listed( $child ) );

	// A new page at the old address needs no redirect.
	$gone = $page( 'again' );
	wp_trash_post( $gone );
	$again = $page( 'again' );
	$check( ! $listed( $gone ), 'The address has a page again' );
	$forget( $gone );
	wp_delete_post( $gone, true );
	$check( ! $listed( $gone ) && 'publish' === get_post_status( $again ), 'Do not suggest hiding the new page' );

	// Members who delete their own posts are left out, also when the trash is emptied later.
	$member = wp_insert_user( array( 'user_login' => $slug, 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
	wp_set_current_user( $member );
	$own = $page( 'own', array( 'post_type' => 'post', 'post_author' => $member ) );
	wp_trash_post( $own );
	wp_set_current_user( 0 );
	$check( ! $listed( $own ), 'Leave out posts that members delete' );
	wp_delete_post( $own, true );
	$check( ! $listed( $own ), 'Leave them out when the trash is emptied' );
	$check( 'added' === $rule( 'store_redirect', '/' . $slug . '-offer', '/', 301, false ), 'Rule of an administrator' );
	wp_set_current_user( $member );
	$own = $page( 'offer', array( 'post_type' => 'post', 'post_author' => $member ) );
	$check( ! $rule( 'exact_rule', '/' . $slug . '-offer' ), 'A post of a member replaces the rule' );
	wp_trash_post( $own );
	wp_set_current_user( 0 );
	$check( '/' . $slug . '-offer' === $listed( $own ), 'List a member\'s post that had replaced a rule' );
	wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
	register_post_type( 'r55_book', array( 'public' => true, 'capability_type' => 'r55_book' ) );
	$book = $page( 'book', array( 'post_type' => 'r55_book' ) );
	wp_trash_post( $book );
	$check( '' !== $listed( $book ), 'Post types with their own permissions' );
	unregister_post_type( 'r55_book' );

	// Pages that are open again: through their parent, next to another SEO plugin, or before the update.
	$about = $page( 'about' );
	$address = $rule( 'normalize_path', get_permalink( $about ) );
	wp_update_post( array( 'ID' => $about, 'post_parent' => $again ) );
	$check( 'added' === $rule( 'store_redirect', $address, wp_parse_url( get_permalink( $about ), PHP_URL_PATH ), 301, false ), 'Rule for a page that moved below another' );
	wp_update_post( array( 'ID' => $about, 'post_parent' => 0 ) );
	$check( ! $rule( 'exact_rule', $address ), 'Open a page that moved back to the top' );
	wp_update_post( array( 'ID' => $about, 'post_name' => $slug . '-about-us' ) );
	$check( (bool) $rule( 'exact_rule', $address ), 'Automatic rule' );
	add_filter( 'pre_option_active_plugins', $plugins );
	wp_update_post( array( 'ID' => $about, 'post_name' => $slug . '-about' ) );
	remove_filter( 'pre_option_active_plugins', $plugins );
	$check( ! $rule( 'exact_rule', $address ) && ! $rule( 'exact_rule', $address . '-us' ), 'Open the page next to another SEO plugin, without a new rule' );
	$check( 'added' === $rule( 'store_redirect', $address, '/', 301, true ) && 'added' === $rule( 'store_redirect', $rule( 'normalize_path', get_permalink( $again ) ), '/', 302, false ), 'Rules from older versions' );
	Rejima_SEO_Redirect_Manager::activate();
	$check( ! $rule( 'exact_rule', $address ), 'The update opens a page behind an automatic rule' );
	$check( (bool) $rule( 'exact_rule', $rule( 'normalize_path', get_permalink( $again ) ) ), 'The update keeps a rule that someone added' );

	// Child pages move with their parent.
	$team = $page( 'team', array( 'post_parent' => $about ) );
	$below = $rule( 'normalize_path', get_permalink( $team ) );
	wp_update_post( array( 'ID' => $about, 'post_name' => $slug . '-company' ) );
	$check( 'added' === $rule( 'store_redirect', $below, '/', 301, false ), 'Rule for a child page' );
	wp_update_post( array( 'ID' => $about, 'post_name' => $slug . '-about' ) );
	$check( $below === $rule( 'normalize_path', get_permalink( $team ) ) && ! $rule( 'exact_rule', $below ), 'Open a child page when its parent moves back' );

	// A page and a post can share an address. Renaming the post must not hide the page.
	$note = $page( 'note' );
	$twin = $page( 'note', array( 'post_type' => 'post' ) );
	$shared = $rule( 'normalize_path', get_permalink( $note ) );
	$check( $shared === $rule( 'normalize_path', get_permalink( $twin ) ), 'One address for a page and a post' );
	wp_update_post( array( 'ID' => $twin, 'post_name' => $slug . '-note-2' ) );
	$check( ! $rule( 'exact_rule', $shared ), 'Do not hide the page' );

	// A rule that is switched off does not stop the redirect of a renamed page.
	$check( 'added' === $rule( 'store_redirect', $shared, '/', 301, false, false ), 'Switched-off rule' );
	wp_update_post( array( 'ID' => $note, 'post_name' => $slug . '-note-3' ) );
	$check( ! empty( $rule( 'exact_rule', $shared )['enabled'] ), 'Replace a switched-off rule' );

	// The link of an item can lead somewhere else.
	$check( 'added' === $rule( 'store_redirect', '/' . $slug . '-sale', '/', 301, false ), 'Short address' );
	$elsewhere = static function () use ( $slug ) { return home_url( '/' . $slug . '-sale/' ); };
	add_filter( 'post_link', $elsewhere );
	$page( 'link', array( 'post_type' => 'post' ) );
	remove_filter( 'post_link', $elsewhere );
	$check( (bool) $rule( 'exact_rule', '/' . $slug . '-sale' ), 'Keep the rule of another address' );

	// WordPress opens the shop page and the posts page as lists.
	$blog = $page( 'blog' );
	$as_blog = static function () use ( $blog ) { return $blog; };
	$as_page = static function () { return 'page'; };
	add_filter( 'pre_option_page_for_posts', $as_blog );
	add_filter( 'pre_option_show_on_front', $as_page );
	$found = array( $rule( 'live_page', get_permalink( $blog ) ), $rule( 'live_page', get_permalink( wc_get_page_id( 'shop' ) ) ) );
	remove_filter( 'pre_option_page_for_posts', $as_blog );
	remove_filter( 'pre_option_show_on_front', $as_page );
	$check( array( $blog, wc_get_page_id( 'shop' ) ) === $found, 'Know the posts page and the shop page: ' . wp_json_encode( $found ) );

	// A question about a changed address is void once another page lives there.
	add_filter( 'pre_option_rejima_seo_slug_redirect_prompt', $on );
	wp_update_post( array( 'ID' => $about, 'post_name' => $slug . '-about-us' ) );
	$asked = static function () use ( $rule, $address ) { return wp_list_filter( $rule( 'pending_slug_redirects' ), array( 'source_path' => $address ) ); };
	$check( (bool) $asked(), 'Ask about a changed address' );
	$page( 'about' );
	$check( ! $asked(), 'Withdraw the question' );
	// An unconfirmed rename must keep the original disabled rule, even after an invalid submission.
	foreach ( array( 'dismiss', 'approve' ) as $choice ) {
		$waiting = $page( 'wait-' . $choice );
		$from = $rule( 'normalize_path', get_permalink( $waiting ) );
		$check( 'added' === $rule( 'store_redirect', $from, '/original', 302, false, false ), 'Save disabled redirect' );
		$disabled = $rule( 'exact_rule', $from );
		wp_update_post( array( 'ID' => $waiting, 'post_name' => $slug . '-changed-' . $choice ) );
		$check( $disabled === $rule( 'exact_rule', $from ), 'Keep disabled rule while waiting' );
		ob_start();
		Rejima_SEO_Redirect_Manager::render_pending_slug_redirect_notices();
		$html = ob_get_clean();
		$check( false !== strpos( $html, 'name="replace_disabled" value="' . $disabled['id'] . '"' ), 'Offer explicit replacement' );
		if ( 'dismiss' === $choice ) {
			$submit( 'dismiss_pending_slug_redirect', Rejima_SEO_Redirect_Manager::DISMISS_SLUG_PENDING_ACTION . '_' . substr( hash( 'sha256', $from ), 0, 12 ), array( 'source_path' => $from ) );
			$check( $disabled === $rule( 'exact_rule', $from ), 'Dismissal keeps the disabled rule' );
			continue;
		}
		$action = Rejima_SEO_Redirect_Manager::ADD_ACTION . '_' . $disabled['id'];
		$form = array( 'source_path' => $from, 'status_code' => '301', 'replace_disabled' => $disabled['id'], 'preserve_query' => '1' );
		$submit( 'add_redirect', $action, $form + array( 'target_path' => $from ) );
		$check( $disabled === $rule( 'exact_rule', $from ), 'Invalid target leaves disabled rule intact' );
		$submit( 'add_redirect', $action, $form + array( 'target_path' => '/approved/' ) );
		$approved = $rule( 'exact_rule', $from );
		$check( $approved['enabled'] && 301 === (int) $approved['status_code'] && '/approved/' === $approved['target_path'], 'Approve the replacement' );
		$check( ! wp_list_filter( $rule( 'pending_slug_redirects' ), array( 'source_path' => $from ) ), 'Clear the approved prompt' );
	}
	remove_filter( 'pre_option_rejima_seo_slug_redirect_prompt', $on );

	// WooCommerce sets the category, here part of the address, after it saves the product.
	$struct = $GLOBALS['wp_rewrite']->extra_permastructs['product']['struct'];
	$GLOBALS['wp_rewrite']->extra_permastructs['product']['struct'] = '/product/%product_cat%/%product%';
	$term = wp_insert_term( $slug, 'product_cat' )['term_id'];
	$GLOBALS['wp_rewrite']->matches = 'matches'; // As WordPress does before it saves the rules.
	$product_rules = $GLOBALS['wp_rewrite']->rewrite_rules();
	$with_category = static function () use ( $product_rules ) { return $product_rules; };
	add_filter( 'pre_option_rewrite_rules', $with_category );
	$temporary = '/product/uncategorized/' . $slug . '-bread';
	$check( 'added' === $rule( 'store_redirect', $temporary, '/', 301, false ), 'Rule for a temporary address' );
	$address = '/product/' . $slug . '/' . $slug . '-bread';
	$check( 'added' === $rule( 'store_redirect', $address, '/', 301, false ), 'Rule for a product address' );
	$bread = new WC_Product_Simple();
	$bread->set_props( array( 'name' => 'Bread', 'slug' => $slug . '-bread', 'status' => 'publish', 'category_ids' => array( $term ) ) );
	$posts[] = $bread->save();
	$found = $rule( 'normalize_path', get_permalink( $bread->get_id() ) );
	$opened = ! $rule( 'exact_rule', $address );
	$kept = (bool) $rule( 'exact_rule', $temporary );
	// Moved to another category and back, with a rule added in between.
	wp_set_object_terms( $bread->get_id(), array(), 'product_cat' );
	$fallback = $rule( 'normalize_path', get_permalink( $bread->get_id() ) );
	$rule( 'store_redirect', $address, '/', 301, false );
	$other_live = $rule( 'live_page', home_url( $address ) );
	wp_set_object_terms( $bread->get_id(), array( $term ), 'product_cat' );
	$back = ! $rule( 'exact_rule', $address );
	// A parent category added to a product in its child category cannot change the URL.
	$extra_term = wp_insert_term( $slug . '-child', 'product_cat', array( 'parent' => $term ) )['term_id'];
	wp_set_object_terms( $bread->get_id(), array( $extra_term ), 'product_cat' );
	$manual = $rule( 'normalize_path', get_permalink( $bread->get_id() ) );
	$check( 'added' === $rule( 'store_redirect', $manual, '/sale/', 302, false ), 'Manual redirect on live product' );
	wp_set_object_terms( $bread->get_id(), array( $term ), 'product_cat', true );
	$check( $manual === $rule( 'normalize_path', get_permalink( $bread->get_id() ) ) && $rule( 'exact_rule', $manual ), 'Adding a secondary category preserves the redirect' );
	wp_remove_object_terms( $bread->get_id(), $term, 'product_cat' );
	$check( (bool) $rule( 'exact_rule', $manual ), 'Removing the secondary category preserves the redirect' );
	// Hard deletion briefly gives the still-published row its fallback category.
	$check( 'added' === $rule( 'store_redirect', $fallback, '/sale/', 302, false ), 'Save a rule for the former fallback address' );
	wp_delete_post( $bread->get_id(), true );
	$check( (bool) $rule( 'exact_rule', $fallback ), 'Deleting the product keeps the fallback address rule' );
	remove_filter( 'pre_option_rewrite_rules', $with_category );
	$GLOBALS['wp_rewrite']->extra_permastructs['product']['struct'] = $struct;
	$check( $address === $found && $opened, 'Open a new product with its category in the address' );
	$check( $kept, 'Keep the rule for the temporary address of a new product' );
	$check( ! $other_live, 'An address below another category is not the address of the product' );
	$check( $back, 'Open a product that moved back to its category' );

	// Page 2 of a list has its own address, without sort orders or campaign labels.
	$request = $GLOBALS['wp']->request;
	$GLOBALS['wp']->request = 'shop/page/2';
	$_SERVER['REQUEST_URI'] = '/shop/page/2/?orderby=price';
	$GLOBALS['wp_query'] = new WP_Query( array( 'post_type' => 'product', 'paged' => 2, 'posts_per_page' => 1 ) );
	$canonical = $seo( 'current_metadata' )['canonical'];
	$latest = static function () { return 'posts'; };
	add_filter( 'pre_option_show_on_front', $latest );
	$GLOBALS['wp']->request = 'page/2';
	$GLOBALS['wp_query'] = new WP_Query( array( 'paged' => 2, 'posts_per_page' => 1 ) );
	$front = $seo( 'current_metadata' )['canonical'];
	remove_filter( 'pre_option_show_on_front', $latest );
	$check( home_url( user_trailingslashit( 'page/2' ) ) === $front, 'Canonical of page 2 of the front page: ' . $front );
	$plain = static function () { return ''; };
	$structure = $GLOBALS['wp_rewrite']->permalink_structure;
	$GLOBALS['wp_rewrite']->permalink_structure = '';
	add_filter( 'pre_option_permalink_structure', $plain );
	$_SERVER['REQUEST_URI'] = '/?post_type=product&orderby=price&utm_source=test&paged=2';
	$plain_canonical = $seo( 'current_url' );
	$_SERVER['REQUEST_URI'] = '/?post_type=product&utm_source=summer&orderby=price&gclid=test';
	$GLOBALS['wp']->request = '';
	$GLOBALS['wp_query'] = new WP_Query( array( 'post_type' => 'product' ) );
	$plain_first = $seo( 'current_url' );
	$_SERVER['REQUEST_URI'] = '/?product_cat=tea&orderby=price&utm_medium=email';
	$check( home_url( '/?product_cat=tea' ) === $seo( 'current_url' ), 'Retain the taxonomy query variable' );
	remove_filter( 'pre_option_permalink_structure', $plain );
	$GLOBALS['wp_rewrite']->permalink_structure = '/index.php/%postname%/';
	$_SERVER['REQUEST_URI'] = '/index.php/shop/page/2/?orderby=price';
	$GLOBALS['wp']->request = 'shop/page/2';
	$GLOBALS['wp_query'] = new WP_Query( array( 'post_type' => 'product', 'paged' => 2, 'posts_per_page' => 1 ) );
	$index_second = $seo( 'current_url' );
	$GLOBALS['wp_rewrite']->permalink_structure = $structure;
	$GLOBALS['wp']->request = $request;
	$check( home_url( user_trailingslashit( 'shop/page/2' ) ) === $canonical, 'Canonical of page 2: ' . $canonical );
	$check( home_url( '/?post_type=product' ) === $plain_first, 'Canonical of page 1 with plain permalinks: ' . $plain_first );
	$check( home_url( '/index.php/shop/page/2/' ) === $index_second, 'Canonical of page 2 with index.php permalinks: ' . $index_second );
	$check( home_url( '/?paged=2&post_type=product' ) === $plain_canonical, 'Canonical of page 2 with plain permalinks: ' . $plain_canonical );
	$protected = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_password' => 'protected', 'post_title' => 'Private', 'post_content' => 'Secret text' ) );
	$posts[] = $protected;
	$GLOBALS['wp_query'] = new WP_Query( array( 'page_id' => $protected ) );
	$check( '' === $seo( 'current_metadata' )['description'], 'Protected content' );
	echo "Description, product and redirect checks passed.\n";
} finally {
	remove_filter( 'wp_redirect', $intercept, -100 );
	wp_set_current_user( $user_id );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE source_path LIKE %s', $wpdb->prefix . 'rejima_seo_redirects', '%' . $wpdb->esc_like( substr( $prefix, 1 ) ) . '%' ) );
	wp_cache_delete( 'last_changed', Rejima_SEO_Redirect_Manager::RULE_CACHE );
	foreach ( $posts as $post_id ) { wp_delete_post( $post_id, true ); }
	if ( $extra_term ) { wp_delete_term( $extra_term, 'product_cat' ); }
	if ( $term ) { wp_delete_term( $term, 'product_cat' ); }
	require_once ABSPATH . 'wp-admin/includes/user.php';
	if ( $member ) { wp_delete_user( $member ); }
	if ( null === $suggestions ) { delete_option( Rejima_SEO_Redirect_Manager::PENDING_OPTION ); }
	else { update_option( Rejima_SEO_Redirect_Manager::PENDING_OPTION, $suggestions, false ); }
	list( $_GET, $_POST, $_REQUEST, $_SERVER, $GLOBALS['wp_query'], $GLOBALS['post'] ) = $old;
}
