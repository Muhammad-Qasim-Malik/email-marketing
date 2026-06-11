<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns this WordPress install into a dedicated Email Marketing app:
 * - hides all default admin menus + WP chrome,
 * - redirects the WP dashboard to the Outreach tool,
 * - locks the public front-end for anonymous visitors.
 *
 * Pages remain reachable by direct URL (e.g. plugins.php) so the admin can
 * never be fully locked out — only the menus/links are removed.
 */
class MVO_Whitelabel {

	public function __construct() {
		// Manage the bypass cookie as early as possible.
		add_action( 'init', array( $this, 'manage_bypass_cookie' ), 1 );

		if ( MVO_Settings::get( 'whitelabel_admin' ) ) {
			add_action( 'admin_menu', array( $this, 'strip_menus' ), 999 );
			add_action( 'load-index.php', array( $this, 'redirect_dashboard' ) );
			add_filter( 'login_redirect', array( $this, 'login_redirect' ), 10, 3 );
			add_action( 'wp_dashboard_setup', array( $this, 'remove_widgets' ), 999 );
			add_filter( 'show_admin_bar', array( $this, 'maybe_admin_bar' ) );
			add_filter( 'admin_footer_text', array( $this, 'maybe_footer_text' ) );
			add_filter( 'update_footer', array( $this, 'maybe_footer_text' ), 999 );
			add_action( 'admin_head', array( $this, 'admin_css' ) );
		}

		if ( MVO_Settings::get( 'lock_frontend' ) ) {
			add_action( 'template_redirect', array( $this, 'frontend_lock' ), 0 );
		}
	}

	/**
	 * Whether the white-label lockdown is bypassed for this request.
	 * Triggered by ?qasim=1 (also remembered for 1 hour via a cookie).
	 *
	 * @return bool
	 */
	public function is_bypass() {
		if ( isset( $_GET['qasim'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '1' === (string) $_GET['qasim']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		return isset( $_COOKIE['mvo_bypass'] ) && '1' === (string) $_COOKIE['mvo_bypass'];
	}

	/**
	 * Set / clear the bypass cookie based on ?qasim=.
	 */
	public function manage_bypass_cookie() {
		if ( ! isset( $_GET['qasim'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( headers_sent() ) {
			return;
		}
		if ( '1' === (string) $_GET['qasim'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			setcookie( 'mvo_bypass', '1', time() + HOUR_IN_SECONDS, '/' );
			$_COOKIE['mvo_bypass'] = '1';
		} else {
			setcookie( 'mvo_bypass', '', time() - 3600, '/' );
			unset( $_COOKIE['mvo_bypass'] );
		}
	}

	/**
	 * Remove WordPress default top-level admin menus.
	 */
	public function strip_menus() {
		if ( $this->is_bypass() ) {
			return;
		}
		$remove = array(
			'index.php',                 // Dashboard.
			'edit.php',                  // Posts.
			'upload.php',                // Media.
			'edit.php?post_type=page',   // Pages.
			'edit-comments.php',         // Comments.
			'themes.php',                // Appearance.
			'plugins.php',               // Plugins.
			'users.php',                 // Users.
			'tools.php',                 // Tools.
			'options-general.php',       // Settings.
		);
		foreach ( $remove as $slug ) {
			remove_menu_page( $slug );
		}
	}

	/**
	 * Redirect the WP dashboard to the Outreach dashboard.
	 */
	public function redirect_dashboard() {
		if ( wp_doing_ajax() || $this->is_bypass() ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=mvo-dashboard' ) );
		exit;
	}

	/**
	 * Show the admin bar only when bypassed.
	 *
	 * @param bool $show Default.
	 * @return bool
	 */
	public function maybe_admin_bar( $show ) {
		return $this->is_bypass() ? $show : false;
	}

	/**
	 * Empty the WP footer text unless bypassed.
	 *
	 * @param string $text Footer text.
	 * @return string
	 */
	public function maybe_footer_text( $text ) {
		return $this->is_bypass() ? $text : '';
	}

	/**
	 * Send users to the Outreach dashboard after login.
	 *
	 * @param string $redirect_to Default redirect.
	 * @param string $requested   Requested redirect.
	 * @param mixed  $user        WP_User or WP_Error.
	 * @return string
	 */
	public function login_redirect( $redirect_to, $requested, $user ) {
		if ( is_a( $user, 'WP_User' ) && user_can( $user, 'manage_options' ) ) {
			return admin_url( 'admin.php?page=mvo-dashboard' );
		}
		return $redirect_to;
	}

	/**
	 * Remove default dashboard widgets (in case the dashboard is reached).
	 */
	public function remove_widgets() {
		global $wp_meta_boxes;
		$wp_meta_boxes['dashboard'] = array();
	}

	/**
	 * Small admin CSS tweaks: hide WP logo / screen-meta on non-plugin pages too.
	 */
	public function admin_css() {
		if ( $this->is_bypass() ) {
			return;
		}
		echo '<style>#wp-admin-bar-wp-logo,#wpfooter{display:none!important;}</style>';
	}

	/**
	 * Block the public front-end for anonymous visitors, except tracking /
	 * unsubscribe endpoints which recipients must be able to hit.
	 */
	public function frontend_lock() {
		// Allow our own public endpoints (open pixel, click redirect, unsubscribe).
		if ( isset( $_GET['mvo_o'] ) || isset( $_GET['mvo_c'] ) || isset( $_GET['mvo_unsub'] ) ) {
			return;
		}
		// Logged-in users may browse normally.
		if ( is_user_logged_in() ) {
			return;
		}

		$message = MVO_Settings::get( 'frontend_message', 'This website is not accessible. Please log in to continue.' );
		$brand   = MVO_Settings::get( 'brand_name', 'Email Marketing' );
		$login   = wp_login_url();

		$html  = '<div style="max-width:460px;margin:12vh auto;text-align:center;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;">';
		$html .= '<div style="font-size:40px;margin-bottom:12px;">&#128274;</div>';
		$html .= '<h1 style="font-size:22px;color:#0f172a;margin:0 0 10px;">' . esc_html( $brand ) . '</h1>';
		$html .= '<p style="color:#475569;font-size:15px;line-height:1.6;margin:0 0 22px;">' . esc_html( $message ) . '</p>';
		$html .= '<a href="' . esc_url( $login ) . '" style="display:inline-block;background:#6366f1;color:#fff;text-decoration:none;padding:10px 22px;border-radius:8px;font-weight:600;">Log in</a>';
		$html .= '</div>';

		wp_die(
			$html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_* above.
			esc_html( $brand ),
			array( 'response' => 503 )
		);
	}
}
