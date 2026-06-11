<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main orchestrator: wires admin, cron, public endpoints (tracking/unsubscribe).
 */
class MVO_Plugin {

	public function __construct() {
		// White-label / access control (admin chrome + front-end lock).
		new MVO_Whitelabel();

		// Admin UI.
		if ( is_admin() ) {
			new MVO_Admin();
			add_action( 'admin_init', array( 'MVO_Activator', 'maybe_upgrade' ) );
		}

		// Cron event handlers.
		MVO_Cron::init();

		// Public-facing endpoints: tracking pixel, click redirect, unsubscribe.
		add_action( 'init', array( $this, 'register_endpoints' ) );
		add_action( 'template_redirect', array( $this, 'handle_endpoints' ) );

		// Inject per-send SMTP credentials.
		add_action( 'phpmailer_init', array( 'MVO_Mailer', 'configure_phpmailer' ) );
	}

	/**
	 * Nothing to rewrite; we use query vars on the front controller.
	 */
	public function register_endpoints() {
		// Endpoints are read directly from $_GET in handle_endpoints().
	}

	/**
	 * Dispatch public endpoints based on query string.
	 */
	public function handle_endpoints() {
		if ( isset( $_GET['mvo_o'] ) ) {
			MVO_Tracker::handle_open( sanitize_text_field( wp_unslash( $_GET['mvo_o'] ) ) );
		}
		if ( isset( $_GET['mvo_c'] ) ) {
			$url = isset( $_GET['u'] ) ? esc_url_raw( urldecode( wp_unslash( $_GET['u'] ) ) ) : '';
			MVO_Tracker::handle_click( sanitize_text_field( wp_unslash( $_GET['mvo_c'] ) ), $url );
		}
		if ( isset( $_GET['mvo_unsub'] ) ) {
			MVO_Unsubscribe::handle( sanitize_text_field( wp_unslash( $_GET['mvo_unsub'] ) ) );
		}
	}
}
