<?php
/**
 * Owner-placed HTML sitemap shortcode for Rejima SEO.
 *
 * @package Rejima_SEO
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Rejima_SEO_HTML_Sitemap {
	public static function init() {
		add_shortcode( 'rejima_seo_html_sitemap', array( __CLASS__, 'render' ) );
		add_shortcode( 'open_seo_html_sitemap', array( __CLASS__, 'render' ) );
	}

	private static function selected_types( $group ) {
		$settings = get_option( 'ost_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();
		if ( 'posts' === $group ) {
			$available = array_values( array_diff( get_post_types( array( 'public' => true ), 'names' ), array( 'attachment' ) ) );
			$key = 'sitemap_post_types';
		} else {
			$available = array_values( get_taxonomies( array( 'public' => true, 'publicly_queryable' => true ), 'names' ) );
			$key = 'sitemap_taxonomies';
		}
		if ( ! array_key_exists( 'sitemap_types_submitted', $settings ) ) { return $available; }
		$selected = isset( $settings[ $key ] ) && is_array( $settings[ $key ] ) ? array_filter( $settings[ $key ], 'is_scalar' ) : array();
		return array_values( array_intersect( array_map( 'sanitize_key', $selected ), $available ) );
	}

	private static function visibility_meta_query() {
		return array(
			'relation' => 'AND',
			array( 'relation' => 'OR', array( 'key' => '_ost_noindex', 'compare' => 'NOT EXISTS' ), array( 'key' => '_ost_noindex', 'value' => '1', 'compare' => '!=' ) ),
			array( 'relation' => 'OR', array( 'key' => '_ost_canonical_url', 'compare' => 'NOT EXISTS' ), array( 'key' => '_ost_canonical_url', 'value' => '', 'compare' => '=' ) ),
		);
	}

	private static function excluded_ids( $key ) {
		$settings = get_option( 'ost_settings', array() );
		$value = is_array( $settings ) && isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
		$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', explode( ',', $value ) ) ) ) ), 0, 500 );
		if ( 'sitemap_excluded_posts' === $key && class_exists( 'Rejima_SEO' ) ) { $ids = array_values( array_unique( array_merge( $ids, Rejima_SEO::woocommerce_sitemap_page_ids() ) ) ); }
		return $ids;
	}

	private static function section_page( $section_key, $active_section, $page ) {
		return $section_key === $active_section ? $page : 1;
	}

	private static function pagination( $section_key, $page, $total_pages, $base_url ) {
		if ( $total_pages < 2 ) { return ''; }
		$items = array();
		if ( $page > 1 ) {
			$previous = add_query_arg( array( 'ost_html_page' => $page - 1, 'ost_html_type' => $section_key ), $base_url );
			$items[] = '<a rel="prev" href="' . esc_url( $previous ) . '">' . esc_html__( 'Previous', 'rejima-seo' ) . '</a>';
		}
		$items[] = '<span>' . sprintf(
			/* translators: %1$d is the current sitemap page; %2$d is the total number of pages. */
			esc_html__( 'Page %1$d of %2$d', 'rejima-seo' ),
			esc_html( (string) absint( $page ) ),
			esc_html( (string) absint( $total_pages ) )
		) . '</span>';
		if ( $page < $total_pages ) {
			$next = add_query_arg( array( 'ost_html_page' => $page + 1, 'ost_html_type' => $section_key ), $base_url );
			$items[] = '<a rel="next" href="' . esc_url( $next ) . '">' . esc_html__( 'Next', 'rejima-seo' ) . '</a>';
		}
		return '<nav class="ost-html-sitemap__pagination" aria-label="' . esc_attr__( 'Sitemap pages', 'rejima-seo' ) . '">' . implode( ' ', $items ) . '</nav>';
	}

	private static function post_type_section( $post_type, $active_section, $page, $per_page, $base_url ) {
		$object = get_post_type_object( $post_type );
		if ( ! $object ) { return ''; }
		$section_key = 'post_' . $post_type;
		$section_page = self::section_page( $section_key, $active_section, $page );
		$query = new WP_Query( array(
			'post_type' => $post_type,
			'post_status' => 'publish',
			'posts_per_page' => $per_page,
			'paged' => $section_page,
			'orderby' => 'title',
			'order' => 'ASC',
			'ignore_sticky_posts' => true,
			'no_found_rows' => false,
			'post__not_in' => self::excluded_ids( 'sitemap_excluded_posts' ),
			'meta_query' => self::visibility_meta_query(),
		) );
		$html = '<section class="ost-html-sitemap__section"><h2>' . esc_html( $object->labels->name ) . '</h2>';
		if ( $query->have_posts() ) {
			$html .= '<ul>';
			foreach ( $query->posts as $post ) { $html .= '<li><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></li>'; }
			$html .= '</ul>' . self::pagination( $section_key, $section_page, (int) $query->max_num_pages, $base_url );
		} else { $html .= '<p>' . esc_html__( 'No eligible items.', 'rejima-seo' ) . '</p>'; }
		$html .= '</section>';
		wp_reset_postdata();
		return $html;
	}

	private static function taxonomy_section( $taxonomy, $active_section, $page, $per_page, $base_url ) {
		$object = get_taxonomy( $taxonomy );
		if ( ! $object ) { return ''; }
		$section_key = 'term_' . $taxonomy;
		$section_page = self::section_page( $section_key, $active_section, $page );
		$args = array( 'taxonomy' => $taxonomy, 'hide_empty' => true, 'exclude' => self::excluded_ids( 'sitemap_excluded_terms' ), 'meta_query' => self::visibility_meta_query() );
		$total = get_terms( array_merge( $args, array( 'fields' => 'count' ) ) );
		$terms = get_terms( array_merge( $args, array( 'fields' => 'all', 'number' => $per_page, 'offset' => ( $section_page - 1 ) * $per_page, 'orderby' => 'name', 'order' => 'ASC' ) ) );
		$html = '<section class="ost-html-sitemap__section"><h2>' . esc_html( $object->labels->name ) . '</h2>';
		if ( is_wp_error( $terms ) || is_wp_error( $total ) ) { $html .= '<p>' . esc_html__( 'This taxonomy could not be listed.', 'rejima-seo' ) . '</p>'; }
		elseif ( $terms ) {
			$html .= '<ul>';
			foreach ( $terms as $term ) { $url = get_term_link( $term ); if ( ! is_wp_error( $url ) ) { $html .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( $term->name ) . '</a></li>'; } }
			$html .= '</ul>' . self::pagination( $section_key, $section_page, (int) ceil( (int) $total / $per_page ), $base_url );
		} else { $html .= '<p>' . esc_html__( 'No eligible terms.', 'rejima-seo' ) . '</p>'; }
		$html .= '</section>';
		return $html;
	}

	public static function render( $attributes ) {
		$attributes = shortcode_atts( array( 'per_page' => 100 ), is_array( $attributes ) ? $attributes : array(), 'open_seo_html_sitemap' );
		$per_page = isset( $attributes['per_page'] ) && is_scalar( $attributes['per_page'] ) ? min( 200, max( 10, absint( $attributes['per_page'] ) ) ) : 100;
		if ( ! $per_page ) { $per_page = 100; }
		$page = isset( $_GET['ost_html_page'] ) && is_scalar( $_GET['ost_html_page'] ) ? max( 1, absint( wp_unslash( $_GET['ost_html_page'] ) ) ) : 1;
		$active_section = isset( $_GET['ost_html_type'] ) && is_string( $_GET['ost_html_type'] ) ? sanitize_key( wp_unslash( $_GET['ost_html_type'] ) ) : '';
		$queried_id = get_queried_object_id();
		$base_url = $queried_id ? get_permalink( $queried_id ) : home_url( '/' );
		$html = '<div class="ost-html-sitemap">';
		foreach ( self::selected_types( 'posts' ) as $post_type ) { $html .= self::post_type_section( $post_type, $active_section, $page, $per_page, $base_url ); }
		foreach ( self::selected_types( 'taxonomies' ) as $taxonomy ) { $html .= self::taxonomy_section( $taxonomy, $active_section, $page, $per_page, $base_url ); }
		$html .= '</div>';
		return $html;
	}
}
