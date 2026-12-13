<?php
/**
 * Keep WooCommerce brand archives distinct from media attachment pages.
 *
 * @package Rejima_SEO
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Rejima_SEO_Media {
	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'resolve_brand_archive' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'redirect_attachment' ), 5 );
	}

	/**
	 * A translated WooCommerce base can differ from the stored rewrite rules.
	 * Only recover a fallback match when the full permalink belongs to a real brand.
	 */
	public static function resolve_brand_archive( $wp ) {
		$vars = $wp->query_vars;
		if ( is_admin() || ! $wp->request || isset( $vars['attachment_id'] ) || isset( $vars['product_brand'] ) ) {
			return;
		}
		if ( empty( $vars['attachment'] ) && '404' !== ( $vars['error'] ?? '' ) ) {
			return;
		}
		$taxonomy = get_taxonomy( 'product_brand' );
		if ( ! $taxonomy || ! $taxonomy->publicly_queryable || empty( $taxonomy->rewrite['slug'] ) ) {
			return;
		}

		$path = trim( rawurldecode( $wp->request ), '/' );
		$base = trim( rawurldecode( $taxonomy->rewrite['slug'] ), '/' ) . '/';
		if ( 0 !== strpos( $path, $base ) ) {
			return;
		}
		$slug = wp_basename( $path );
		$term = get_term_by( 'slug', $slug, 'product_brand' );
		if ( ! $term ) {
			return;
		}
		$link = get_term_link( $term );
		if ( is_wp_error( $link ) ) {
			return;
		}
		$canonical = wp_parse_url( $link, PHP_URL_PATH );
		$requested = wp_parse_url( home_url( '/' . $wp->request ), PHP_URL_PATH );
		if ( ! $canonical || ! $requested || untrailingslashit( rawurldecode( $canonical ) ) !== untrailingslashit( rawurldecode( $requested ) ) ) {
			return;
		}

		unset( $wp->query_vars['attachment'], $wp->query_vars['error'] );
		$wp->query_vars['product_brand'] = $term->slug;
	}

	public static function redirect_attachment() {
		if ( ! is_attachment() || is_404() || is_preview() || is_feed() || is_embed() || is_trackback() || is_admin() || wp_doing_ajax() ) {
			return;
		}
		if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) || ! Rejima_SEO::toolkit_owns_output() ) {
			return;
		}
		$settings = get_option( 'ost_settings', array() );
		if ( ! in_array( $settings['redirect_attachments'] ?? 0, array( 1, '1' ), true ) ) {
			return;
		}
		$attachment = get_queried_object();
		if ( ! $attachment instanceof WP_Post || 'attachment' !== $attachment->post_type || 'publish' !== get_post_status( $attachment ) || post_password_required( $attachment ) ) {
			return;
		}
		if ( $attachment->post_parent && post_password_required( $attachment->post_parent ) ) {
			return;
		}

		$url = wp_get_attachment_url( $attachment->ID );
		if ( ! $url || ! wp_validate_redirect( $url, '' ) ) {
			return;
		}
		$target = wp_parse_url( $url, PHP_URL_PATH );
		$request = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
		if ( ! $target || ! $request || untrailingslashit( rawurldecode( $request ) ) === untrailingslashit( rawurldecode( $target ) ) ) {
			return;
		}
		if ( wp_safe_redirect( $url, 301, 'Rejima SEO' ) ) {
			exit;
		}
	}
}
