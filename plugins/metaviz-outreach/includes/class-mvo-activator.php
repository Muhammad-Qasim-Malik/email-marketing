<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles activation: table creation, default options, cron scheduling.
 */
class MVO_Activator {

	/**
	 * Run on plugin activation.
	 */
	public static function activate() {
		self::create_tables();
		self::seed_options();
		MVO_Cron::schedule_events();
		flush_rewrite_rules();
	}

	/**
	 * Run on plugin deactivation.
	 */
	public static function deactivate() {
		MVO_Cron::clear_events();
		flush_rewrite_rules();
	}

	/**
	 * Run pending schema upgrades when the stored DB version is behind.
	 * Hooked to admin_init so existing installs migrate without reactivation.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'mvo_db_version' ) !== MVO_VERSION ) {
			self::create_tables();
		}
	}

	/**
	 * Create all custom tables via dbDelta.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix . 'mvo_';

		$sql = array();

		$sql[] = "CREATE TABLE {$p}contacts (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(191) DEFAULT '',
			email VARCHAR(191) NOT NULL,
			company VARCHAR(191) DEFAULT '',
			website VARCHAR(255) DEFAULT '',
			phone VARCHAR(64) DEFAULT '',
			industry VARCHAR(64) DEFAULT '',
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			verification_status VARCHAR(20) NOT NULL DEFAULT 'unverified',
			verified_at DATETIME DEFAULT NULL,
			meta LONGTEXT,
			source VARCHAR(40) DEFAULT '',
			created_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY email (email),
			KEY status (status),
			KEY verification_status (verification_status)
		) $charset;";

		$sql[] = "CREATE TABLE {$p}templates (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(191) NOT NULL DEFAULT '',
			category VARCHAR(64) NOT NULL DEFAULT 'generic',
			subject TEXT,
			body LONGTEXT,
			is_custom TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
			PRIMARY KEY  (id),
			KEY category (category)
		) $charset;";

		$sql[] = "CREATE TABLE {$p}campaigns (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(191) NOT NULL DEFAULT '',
			mode VARCHAR(20) NOT NULL DEFAULT 'hybrid',
			template_id BIGINT UNSIGNED DEFAULT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'draft',
			total INT NOT NULL DEFAULT 0,
			sent INT NOT NULL DEFAULT 0,
			failed INT NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
			PRIMARY KEY  (id),
			KEY status (status)
		) $charset;";

		$sql[] = "CREATE TABLE {$p}queue (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			campaign_id BIGINT UNSIGNED NOT NULL,
			contact_id BIGINT UNSIGNED NOT NULL,
			smtp_account_id BIGINT UNSIGNED DEFAULT NULL,
			step_no INT NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			subject TEXT,
			body LONGTEXT,
			error TEXT,
			sent_at DATETIME DEFAULT NULL,
			tracking_token VARCHAR(64) DEFAULT '',
			opened TINYINT(1) NOT NULL DEFAULT 0,
			opened_at DATETIME DEFAULT NULL,
			open_count INT NOT NULL DEFAULT 0,
			clicked TINYINT(1) NOT NULL DEFAULT 0,
			clicked_at DATETIME DEFAULT NULL,
			click_count INT NOT NULL DEFAULT 0,
			replied TINYINT(1) NOT NULL DEFAULT 0,
			bounced TINYINT(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY campaign_id (campaign_id),
			KEY contact_id (contact_id),
			KEY status (status),
			KEY tracking_token (tracking_token)
		) $charset;";

		$sql[] = "CREATE TABLE {$p}followup_steps (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			campaign_id BIGINT UNSIGNED NOT NULL,
			step_no INT NOT NULL DEFAULT 1,
			delay_days INT NOT NULL DEFAULT 2,
			mode VARCHAR(20) NOT NULL DEFAULT 'inherit',
			template_id BIGINT UNSIGNED DEFAULT NULL,
			subject_override TEXT,
			PRIMARY KEY  (id),
			KEY campaign_id (campaign_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$p}enrollments (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			campaign_id BIGINT UNSIGNED NOT NULL,
			contact_id BIGINT UNSIGNED NOT NULL,
			current_step INT NOT NULL DEFAULT 0,
			next_send_at DATETIME DEFAULT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			PRIMARY KEY  (id),
			KEY campaign_id (campaign_id),
			KEY status_next (status, next_send_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$p}smtp_accounts (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			label VARCHAR(191) DEFAULT '',
			host VARCHAR(191) DEFAULT '',
			port INT NOT NULL DEFAULT 587,
			username VARCHAR(191) DEFAULT '',
			password TEXT,
			encryption VARCHAR(10) NOT NULL DEFAULT 'tls',
			from_email VARCHAR(191) DEFAULT '',
			from_name VARCHAR(191) DEFAULT '',
			imap_host VARCHAR(191) DEFAULT '',
			imap_port INT NOT NULL DEFAULT 993,
			imap_username VARCHAR(191) DEFAULT '',
			imap_password TEXT,
			imap_encryption VARCHAR(10) NOT NULL DEFAULT 'ssl',
			daily_limit INT NOT NULL DEFAULT 25,
			warmup_enabled TINYINT(1) NOT NULL DEFAULT 0,
			warmup_start_date DATE DEFAULT NULL,
			warmup_step INT NOT NULL DEFAULT 5,
			warmup_target INT NOT NULL DEFAULT 25,
			warmup_reply_rate INT NOT NULL DEFAULT 30,
			sent_today INT NOT NULL DEFAULT 0,
			warmup_sent_today INT NOT NULL DEFAULT 0,
			sent_total BIGINT NOT NULL DEFAULT 0,
			last_sent_at DATETIME DEFAULT NULL,
			today_date DATE DEFAULT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			PRIMARY KEY  (id),
			KEY status (status)
		) $charset;";

		$sql[] = "CREATE TABLE {$p}events (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			queue_id BIGINT UNSIGNED NOT NULL,
			type VARCHAR(20) NOT NULL DEFAULT 'open',
			url TEXT,
			ip VARCHAR(64) DEFAULT '',
			user_agent VARCHAR(255) DEFAULT '',
			created_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
			PRIMARY KEY  (id),
			KEY queue_id (queue_id),
			KEY type (type)
		) $charset;";

		$sql[] = "CREATE TABLE {$p}warmup_log (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			from_account_id BIGINT UNSIGNED NOT NULL,
			to_account_id BIGINT UNSIGNED NOT NULL,
			status VARCHAR(30) NOT NULL DEFAULT 'sent',
			token VARCHAR(64) DEFAULT '',
			created_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00',
			PRIMARY KEY  (id),
			KEY token (token)
		) $charset;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		update_option( 'mvo_db_version', MVO_VERSION );
	}

	/**
	 * Seed default options if not present.
	 */
	public static function seed_options() {
		if ( false === get_option( 'mvo_settings', false ) ) {
			add_option( 'mvo_settings', MVO_Settings::defaults() );
		}
		if ( false === get_option( 'mvo_rotation_pointer', false ) ) {
			add_option( 'mvo_rotation_pointer', 0 );
		}
	}
}
