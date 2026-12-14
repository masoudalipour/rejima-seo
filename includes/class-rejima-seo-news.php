<?php
/**
 * Google News sitemap and article controls for Rejima SEO.
 *
 * @package Rejima_SEO
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Rejima_SEO_News {
	const EXCLUDE_META = '_rejima_seo_news_excluded';
	const PAGE_SIZE = 1000;
	const MAX_PAGES = 50000;

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'output_sitemap' ), -1 );
		add_action( 'wp_head', array( __CLASS__, 'output_news_robots' ), 2 );
		add_filter( 'robots_txt', array( __CLASS__, 'add_sitemap_to_robots' ), 20, 2 );
	}

	public static function register_route() {
		add_rewrite_rule( '^rejima-seo-news-sitemap\.xml$', 'index.php?rejima_seo_news_sitemap=1', 'top' );
	}

	private static function post_types() {
		$types = get_post_types( array( 'public' => true, 'publicly_queryable' => true ), 'objects' );
		unset( $types['attachment'], $types['product'] );
		return $types;
	}

	private static function language_from_locale() {
		$locale = strtolower( str_replace( '_', '-', get_locale() ) );
		$language = explode( '-', $locale, 2 )[0];
		if ( 'zh' === $language ) {
			return preg_match( '/-(tw|hk|mo|hant)(?:-|$)/', $locale ) ? 'zh-tw' : 'zh-cn';
		}
		return preg_match( '/^[a-z]{2,3}$/D', $language ) ? $language : 'en';
	}

	public static function sanitize_settings( $settings ) {
		$settings = is_array( $settings ) ? $settings : array();
		$name = isset( $settings['publication_name'] ) && is_string( $settings['publication_name'] ) ? sanitize_text_field( $settings['publication_name'] ) : '';
		$language = isset( $settings['language'] ) && is_string( $settings['language'] ) ? strtolower( trim( $settings['language'] ) ) : '';
		if ( 'zh' === $language || ( '' !== $language && ! preg_match( '/^(?:[a-z]{2,3}|zh-cn|zh-tw)$/D', $language ) ) ) {
			$language = '';
		}
		$selected = isset( $settings['post_types'] ) && is_array( $settings['post_types'] ) ? array_filter( $settings['post_types'], 'is_string' ) : array();
		$excluded = isset( $settings['excluded_categories'] ) && is_string( $settings['excluded_categories'] ) ? $settings['excluded_categories'] : '';
		$ids = preg_split( '/[\s,]+/', trim( $excluded ), 501, PREG_SPLIT_NO_EMPTY );
		$ids = array_filter( $ids ? $ids : array(), static function ( $id ) { return preg_match( '/^[0-9]+$/D', $id ); } );
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		sort( $ids, SORT_NUMERIC );
		return array(
			'enabled' => isset( $settings['enabled'] ) && is_scalar( $settings['enabled'] ) && '1' === (string) $settings['enabled'],
			'publication_name' => $name,
			'language' => $language,
			'post_types' => array_values( array_intersect( array_keys( self::post_types() ), array_map( 'sanitize_key', $selected ) ) ),
			'excluded_categories' => implode( ',', array_slice( $ids, 0, 500 ) ),
		);
	}

	private static function settings() {
		$settings = get_option( 'rejima_seo_settings', array() );
		return self::sanitize_settings( is_array( $settings ) ? ( $settings['news'] ?? array() ) : array() );
	}

	private static function sitemap_url( $page = 0 ) {
		$url = get_option( 'permalink_structure' ) ? home_url( '/rejima-seo-news-sitemap.xml' ) : add_query_arg( 'rejima_seo_news_sitemap', '1', home_url( '/' ) );
		return $page ? add_query_arg( 'rejima_seo_news_page', $page, $url ) : $url;
	}

	private static function excluded_category_ids( $settings ) {
		return array_filter( array_map( 'absint', explode( ',', $settings['excluded_categories'] ) ) );
	}

	public static function render_settings() {
		$settings = self::settings();
		?>
		<h2><?php esc_html_e( 'Google News sitemap', 'rejima-seo' ); ?></h2>
		<p><?php esc_html_e( 'Use this for news articles. It lists eligible articles published in the last two days and adds NewsArticle structured data to eligible articles of any age.', 'rejima-seo' ); ?></p>
		<table class="form-table"><tbody>
			<tr><th scope="row"><?php esc_html_e( 'Enable News SEO', 'rejima-seo' ); ?></th><td><label>
				<input type="checkbox" name="rejima_seo_settings[news][enabled]" value="1" <?php checked( $settings['enabled'] ); ?>>
				<?php esc_html_e( 'Publish a separate News sitemap and add NewsArticle structured data', 'rejima-seo' ); ?>
			</label></td></tr>
			<tr><th scope="row"><label for="rejima-news-name"><?php esc_html_e( 'Publication name', 'rejima-seo' ); ?></label></th><td>
				<input class="regular-text" id="rejima-news-name" name="rejima_seo_settings[news][publication_name]" value="<?php echo esc_attr( $settings['publication_name'] ); ?>">
				<p class="description"><?php esc_html_e( 'Use the name shown on your articles in Google News. Leave blank to use the site title.', 'rejima-seo' ); ?></p>
			</td></tr>
			<tr><th scope="row"><label for="rejima-news-language"><?php esc_html_e( 'Publication language', 'rejima-seo' ); ?></label></th><td>
				<input id="rejima-news-language" name="rejima_seo_settings[news][language]" maxlength="5" pattern="[A-Za-z]{2,3}|[Zz][Hh]-[Cc][Nn]|[Zz][Hh]-[Tt][Ww]" placeholder="<?php echo esc_attr( self::language_from_locale() ); ?>" value="<?php echo esc_attr( $settings['language'] ); ?>">
				<p class="description"><?php esc_html_e( 'Enter a two- or three-letter ISO 639 code, zh-cn, or zh-tw. Leave blank to use the site language.', 'rejima-seo' ); ?></p>
			</td></tr>
			<tr><th scope="row"><?php esc_html_e( 'News post types', 'rejima-seo' ); ?></th><td>
				<?php foreach ( self::post_types() as $type => $object ) : ?>
					<label><input type="checkbox" name="rejima_seo_settings[news][post_types][]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, $settings['post_types'], true ) ); ?>> <?php echo esc_html( $object->labels->name ); ?></label><br>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'Select at least one post type to publish the News sitemap.', 'rejima-seo' ); ?></p>
			</td></tr>
			<tr><th scope="row"><label for="rejima-news-categories"><?php esc_html_e( 'Exclude categories', 'rejima-seo' ); ?></label></th><td>
				<input class="regular-text" id="rejima-news-categories" name="rejima_seo_settings[news][excluded_categories]" value="<?php echo esc_attr( $settings['excluded_categories'] ); ?>">
				<p class="description"><?php esc_html_e( 'Optional category IDs, separated by commas or spaces. This also excludes articles in their subcategories from the News sitemap and automatic NewsArticle structured data.', 'rejima-seo' ); ?></p>
			</td></tr>
		</tbody></table>
		<?php if ( $settings['enabled'] && $settings['post_types'] ) : ?>
			<p><a href="<?php echo esc_url( self::sitemap_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open News sitemap', 'rejima-seo' ); ?></a></p>
		<?php endif; ?>
		<?php
	}

	private static function selected_post( $post, $settings ) {
		return $post instanceof WP_Post && $settings['enabled'] && in_array( $post->post_type, $settings['post_types'], true );
	}

	public static function render_editor_control( $post ) {
		if ( ! self::selected_post( $post, self::settings() ) ) { return; }
		?>
		<p>
			<input type="hidden" name="_rejima_seo_news_excluded" value="0">
			<label><input type="checkbox" name="_rejima_seo_news_excluded" value="1" <?php checked( '1', get_post_meta( $post->ID, self::EXCLUDE_META, true ) ); ?>>
				<?php esc_html_e( 'Exclude this article from the News sitemap and ask Google News to omit it from news results', 'rejima-seo' ); ?>
			</label>
		</p>
		<?php
	}

	public static function is_news_article( $post ) {
		$settings = self::settings();
		if ( ! self::selected_post( $post, $settings ) || Rejima_SEO::is_utility_page( $post ) || 'publish' !== $post->post_status || '' !== $post->post_password
			|| '1' === get_post_meta( $post->ID, self::EXCLUDE_META, true ) || '1' === get_post_meta( $post->ID, '_rejima_seo_noindex', true )
			|| '' !== get_post_meta( $post->ID, Rejima_SEO::META_CANONICAL, true ) ) {
			return false;
		}
		$excluded = self::excluded_category_ids( $settings );
		if ( ! $excluded || ! is_object_in_taxonomy( $post->post_type, 'category' ) ) { return true; }
		foreach ( get_the_category( $post->ID ) as $category ) {
			if ( array_intersect( $excluded, array_merge( array( $category->term_id ), get_ancestors( $category->term_id, 'category', 'taxonomy' ) ) ) ) {
				return false;
			}
		}
		return true;
	}

	public static function output_news_robots() {
		if ( ! is_singular() || ! Rejima_SEO::toolkit_owns_output() ) { return; }
		$post = get_queried_object();
		if ( self::selected_post( $post, self::settings() ) && 'publish' === $post->post_status && '1' === get_post_meta( $post->ID, self::EXCLUDE_META, true ) ) {
			echo '<meta name="googlebot-news" content="noindex">' . "\n";
		}
	}

	public static function add_sitemap_to_robots( $output, $public ) {
		$settings = self::settings();
		if ( $public && Rejima_SEO::toolkit_owns_output() && $settings['enabled'] && $settings['post_types'] ) {
			$output = rtrim( $output ) . "\nSitemap: " . esc_url_raw( self::sitemap_url() ) . "\n";
		}
		return $output;
	}

	private static function meta_absent_or( $key, $compare, $value ) {
		return array(
			'relation' => 'OR',
			array( 'key' => $key, 'compare' => 'NOT EXISTS' ),
			array( 'key' => $key, 'compare' => $compare, 'value' => $value ),
		);
	}

	public static function output_sitemap() {
		if ( ! get_query_var( 'rejima_seo_news_sitemap' ) ) { return; }
		$settings = self::settings();
		$page_raw = get_query_var( 'rejima_seo_news_page', '' );
		$valid_page = is_scalar( $page_raw ) && ( '' === $page_raw || preg_match( '/^[1-9][0-9]{0,4}$/D', (string) $page_raw ) );
		$page = $valid_page ? (int) $page_raw : 0;
		if ( ! get_option( 'blog_public' ) || ! Rejima_SEO::toolkit_owns_output() || ! $settings['enabled'] || ! $settings['post_types']
			|| ! $valid_page || $page > self::MAX_PAGES ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
		$all_settings = get_option( 'rejima_seo_settings', array() );
		$excluded_posts = is_array( $all_settings ) && is_string( $all_settings['sitemap_excluded_posts'] ?? null ) ? explode( ',', $all_settings['sitemap_excluded_posts'] ) : array();
		$publication = $settings['publication_name'] ? $settings['publication_name'] : trim( wp_strip_all_tags( get_bloginfo( 'name' ) ) );
		$language = $settings['language'] ? $settings['language'] : self::language_from_locale();
		$now = time();
		$args = array(
			'post_type' => $settings['post_types'],
			'post_status' => 'publish',
			'has_password' => false,
			'ignore_sticky_posts' => true,
			'post__not_in' => array_values( array_unique( array_merge( array_filter( array_map( 'absint', $excluded_posts ) ), Rejima_SEO::sitemap_excluded_page_ids() ) ) ),
			'posts_per_page' => self::PAGE_SIZE,
			'paged' => $page ? $page : 1,
			'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ),
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'date_query' => array( array(
				'column' => 'post_date_gmt',
				'after' => gmdate( 'Y-m-d H:i:s', $now - 2 * DAY_IN_SECONDS ),
				'before' => gmdate( 'Y-m-d H:i:s', $now ),
				'inclusive' => true,
			) ),
			'meta_query' => array(
				'relation' => 'AND',
				self::meta_absent_or( '_rejima_seo_noindex', '!=', '1' ),
				self::meta_absent_or( self::EXCLUDE_META, '!=', '1' ),
				self::meta_absent_or( Rejima_SEO::META_CANONICAL, '=', '' ),
			),
		);
		$categories = self::excluded_category_ids( $settings );
		if ( $categories ) {
			$args['tax_query'] = array( array( 'taxonomy' => 'category', 'field' => 'term_id', 'terms' => $categories, 'operator' => 'NOT IN', 'include_children' => true ) );
		}
		$query = new WP_Query( $args );
		$pages = min( self::MAX_PAGES, (int) $query->max_num_pages );
		if ( $page && $page > $pages ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: application/xml; charset=UTF-8' );
		echo '<?xml version="1.0" encoding="UTF-8"?>';
		if ( ! $page && $pages > 1 ) {
			echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
			for ( $i = 1; $i <= $pages; ++$i ) {
				echo '<sitemap><loc>' . esc_xml( esc_url_raw( self::sitemap_url( $i ) ) ) . '</loc></sitemap>';
			}
			echo '</sitemapindex>';
			exit;
		}
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">';
		foreach ( $query->posts as $post ) {
			$title = trim( wp_strip_all_tags( get_the_title( $post ) ) );
			$loc = esc_url_raw( get_permalink( $post ), array( 'http', 'https' ) );
			$published = get_post_datetime( $post, 'date', 'gmt' );
			if ( '' === $publication || '' === $title || ! $loc || ! $published ) { continue; }
			echo '<url><loc>' . esc_xml( $loc ) . '</loc><news:news><news:publication><news:name>' . esc_xml( $publication ) . '</news:name>';
			echo '<news:language>' . esc_xml( $language ) . '</news:language></news:publication>';
			echo '<news:publication_date>' . esc_xml( $published->format( DATE_W3C ) ) . '</news:publication_date>';
			echo '<news:title>' . esc_xml( $title ) . '</news:title></news:news></url>';
		}
		echo '</urlset>';
		exit;
	}
}
