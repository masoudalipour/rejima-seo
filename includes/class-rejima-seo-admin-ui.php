<?php
/**
 * Shared admin UI: design token and component styles plus small render helpers.
 *
 * Pages opt in by rendering through page_start() / page_end(), which adds the
 * .rejima-ui scope that assets/admin-ui.css styles. Pages that do not opt in
 * keep the stock WP Admin look. See assets/admin-tokens.css for the tokens.
 *
 * @package Rejima_SEO
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Rejima_SEO_Admin_UI {
	const TOKENS_HANDLE = 'rejima-seo-admin-tokens';
	const STYLE_HANDLE = 'rejima-seo-admin-ui';
	const NOTICE_TYPES = array( 'success', 'error', 'warning', 'info' );
	const BADGE_TONES = array( 'ok', 'warning', 'neutral' );

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/** Registered early so page stylesheets can depend on STYLE_HANDLE. */
	public static function register_assets() {
		$base = plugin_dir_url( __DIR__ ) . 'assets/';
		wp_register_style( self::TOKENS_HANDLE, $base . 'admin-tokens.css', array(), Rejima_SEO::VERSION );
		wp_register_style( self::STYLE_HANDLE, $base . 'admin-ui.css', array( self::TOKENS_HANDLE, 'dashicons' ), Rejima_SEO::VERSION );
	}

	public static function enqueue_assets() {
		if ( self::is_plugin_page() ) { wp_enqueue_style( self::STYLE_HANDLE ); }
	}

	/** Uses the page slug rather than the hook suffix, which changes when the menu title is translated. */
	public static function is_plugin_page() {
		$page = Rejima_SEO::query_key( 'page' );
		return 'rejima-seo' === $page || 0 === strpos( $page, 'rejima-seo-' );
	}

	/** Opens a Rejima page: the scoped wrapper, the branded header and an optional intro paragraph. */
	public static function page_start( $title, $intro = '' ) {
		?>
		<div class="wrap rejima-ui">
			<header class="rj-header">
				<h1><span class="rj-mark" aria-hidden="true"><span></span></span><?php echo esc_html( $title ); ?></h1>
			</header>
			<?php if ( '' !== $intro ) : ?><p class="rj-intro"><?php echo esc_html( $intro ); ?></p><?php endif; ?>
			<hr class="wp-header-end">
		<?php
	}

	public static function page_end() {
		echo '</div>';
	}

	/**
	 * Opens a card section.
	 *
	 * @param string $heading Optional visible heading.
	 * @param array  $args    id: element id. actions: callable that echoes controls shown beside the heading.
	 */
	public static function card_start( $heading = '', $args = array() ) {
		$id = isset( $args['id'] ) ? sanitize_html_class( $args['id'] ) : '';
		$actions = isset( $args['actions'] ) && is_callable( $args['actions'] ) ? $args['actions'] : null;
		echo '<section class="rj-card"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>';
		if ( '' === $heading ) { return; }
		if ( $actions ) {
			echo '<div class="rj-card-header"><h2>' . esc_html( $heading ) . '</h2>';
			call_user_func( $actions );
			echo '</div>';
			return;
		}
		echo '<h2>' . esc_html( $heading ) . '</h2>';
	}

	public static function card_end() {
		echo '</section>';
	}

	/** Inline WP notice. $type is success, error, warning or info. */
	public static function notice( $message, $type = 'info' ) {
		$type = in_array( $type, self::NOTICE_TYPES, true ) ? $type : 'info';
		echo '<div class="notice notice-' . esc_attr( $type ) . ' inline"><p>' . esc_html( $message ) . '</p></div>';
	}

	/** Status label with a colored dot. $tone is ok, warning or neutral. */
	public static function badge( $label, $tone = 'ok' ) {
		$tone = in_array( $tone, self::BADGE_TONES, true ) ? $tone : 'neutral';
		echo '<span class="rj-badge rj-badge--' . esc_attr( $tone ) . '">' . esc_html( $label ) . '</span>';
	}

	/** Placeholder shown when a report or list has nothing to display. */
	public static function empty_state( $message ) {
		echo '<p class="rj-empty">' . esc_html( $message ) . '</p>';
	}
}
