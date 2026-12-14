<?php
/** wp eval-file on a disposable WooCommerce site with pretty permalinks. */
if ( ! defined( 'ABSPATH' ) || 'cli' !== PHP_SAPI ) { exit; }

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
$ids = array();
$posts = array();
$old = array( $_GET, $_SERVER, $GLOBALS['wp_query'], $GLOBALS['post'] ?? null );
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
		$ids[] = $rule( 'find_redirect_for_path', $prefix . $from )['id'];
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
	$protected = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_password' => 'protected', 'post_title' => 'Private', 'post_content' => 'Secret text' ) );
	$posts[] = $protected;
	$GLOBALS['wp_query'] = new WP_Query( array( 'page_id' => $protected ) );
	$check( '' === $seo( 'current_metadata' )['description'], 'Protected content' );
	echo "Description, product and redirect checks passed.\n";
} finally {
	remove_filter( 'wp_redirect', $intercept, -100 );
	foreach ( $ids as $rule_id ) { $rule( 'delete_rule', $rule_id ); }
	foreach ( $posts as $post_id ) { wp_delete_post( $post_id, true ); }
	list( $_GET, $_SERVER, $GLOBALS['wp_query'], $GLOBALS['post'] ) = $old;
}
