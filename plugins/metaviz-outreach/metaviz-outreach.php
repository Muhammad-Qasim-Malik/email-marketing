<?php
/**
 * Plugin Name: Metaviz Outreach
 * Description: AI + Template email outreach system with multi-SMTP rotation, peer-to-peer warm-up, email verification, tracking and follow-up sequences.
 * Version: 1.0.0
 * Author: Metaviz
 * Text Domain: metaviz-outreach
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MVO_VERSION', '1.1.2' );
define( 'MVO_FILE', __FILE__ );
define( 'MVO_DIR', plugin_dir_path( __FILE__ ) );
define( 'MVO_URL', plugin_dir_url( __FILE__ ) );
define( 'MVO_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Simple class autoloader for MVO_* classes.
 */
spl_autoload_register(
	function ( $class ) {
		if ( strpos( $class, 'MVO_' ) !== 0 ) {
			return;
		}
		$slug = strtolower( str_replace( '_', '-', substr( $class, 4 ) ) );
		$candidates = array(
			MVO_DIR . 'includes/class-mvo-' . $slug . '.php',
			MVO_DIR . 'admin/class-mvo-' . $slug . '.php',
		);
		foreach ( $candidates as $file ) {
			if ( file_exists( $file ) ) {
				require_once $file;
				return;
			}
		}
	}
);

register_activation_hook( __FILE__, array( 'MVO_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MVO_Activator', 'deactivate' ) );

/**
 * Boot the plugin.
 */
function mvo() {
	static $plugin = null;
	if ( null === $plugin ) {
		$plugin = new MVO_Plugin();
	}
	return $plugin;
}

add_action( 'plugins_loaded', 'mvo' );
