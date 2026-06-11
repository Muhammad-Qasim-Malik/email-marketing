<?php
/**
 * Uninstall: drop tables and options.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$tables = array(
	'mvo_contacts', 'mvo_templates', 'mvo_campaigns', 'mvo_queue',
	'mvo_followup_steps', 'mvo_enrollments', 'mvo_smtp_accounts',
	'mvo_events', 'mvo_warmup_log',
);
foreach ( $tables as $t ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . $t ); // phpcs:ignore WordPress.DB
}

delete_option( 'mvo_settings' );
delete_option( 'mvo_rotation_pointer' );
delete_option( 'mvo_last_send_ts' );
delete_option( 'mvo_db_version' );
delete_option( 'mvo_log' );
