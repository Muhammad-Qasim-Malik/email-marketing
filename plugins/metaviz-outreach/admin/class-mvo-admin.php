<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI: menus, action handling, and page rendering.
 */
class MVO_Admin {

	const CAP   = 'manage_options';
	const SLUG  = 'mvo-dashboard';
	const NONCE = 'mvo_admin';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_mvo_test_smtp', array( $this, 'ajax_test_smtp' ) );
		add_action( 'wp_ajax_mvo_send_test_smtp', array( $this, 'ajax_send_test_smtp' ) );
		// Standalone "app" chrome on plugin pages.
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_action( 'in_admin_header', array( $this, 'app_chrome' ) );
		add_filter( 'show_admin_bar', array( $this, 'maybe_hide_admin_bar' ) );
	}

	/**
	 * Whether the current request is one of our admin pages.
	 *
	 * @return bool
	 */
	private function is_mvo_page() {
		return isset( $_GET['page'] ) && 0 === strpos( sanitize_key( wp_unslash( $_GET['page'] ) ), 'mvo' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Nav items for the custom sidebar: [ slug, label, dashicon ].
	 *
	 * @return array
	 */
	private function nav_items() {
		return array(
			array( self::SLUG, 'Dashboard', 'dashicons-chart-area' ),
			array( 'mvo-contacts', 'Contacts', 'dashicons-groups' ),
			array( 'mvo-import', 'Import', 'dashicons-upload' ),
			array( 'mvo-templates', 'Templates', 'dashicons-media-text' ),
			array( 'mvo-campaigns', 'Campaigns', 'dashicons-megaphone' ),
			array( 'mvo-smtp', 'SMTP Accounts', 'dashicons-email' ),
			array( 'mvo-warmup', 'Warm-up', 'dashicons-chart-line' ),
			array( 'mvo-reports', 'Reports', 'dashicons-chart-bar' ),
			array( 'mvo-settings', 'Settings', 'dashicons-admin-generic' ),
		);
	}

	/**
	 * Add a body class on our pages so the app CSS can scope itself.
	 *
	 * @param string $classes Existing classes.
	 * @return string
	 */
	public function body_class( $classes ) {
		if ( $this->is_mvo_page() ) {
			$classes .= ' mvo-app';
		}
		return $classes;
	}

	/**
	 * Hide the WP admin bar on our pages for a standalone feel.
	 *
	 * @param bool $show Whether to show the admin bar.
	 * @return bool
	 */
	public function maybe_hide_admin_bar( $show ) {
		return $this->is_mvo_page() ? false : $show;
	}

	/**
	 * Render the branded sidebar + topbar (replaces the WP chrome visually).
	 */
	public function app_chrome() {
		if ( ! $this->is_mvo_page() ) {
			return;
		}
		$current = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::SLUG; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$user    = wp_get_current_user();
		$title   = 'Dashboard';
		foreach ( $this->nav_items() as $item ) {
			if ( $item[0] === $current ) {
				$title = $item[1];
			}
		}
		?>
		<div class="mvo-sidebar">
			<div class="mvo-brand">
				<span class="dashicons dashicons-email-alt"></span>
				<span class="mvo-brand-text"><?php echo esc_html( MVO_Settings::get( 'brand_name', 'Email Marketing' ) ); ?></span>
			</div>
			<nav class="mvo-nav">
				<?php foreach ( $this->nav_items() as $item ) :
					$active = ( $item[0] === $current ) ? ' active' : ''; ?>
					<a class="mvo-nav-link<?php echo esc_attr( $active ); ?>" href="<?php echo esc_url( $this->url( $item[0] ) ); ?>">
						<span class="dashicons <?php echo esc_attr( $item[2] ); ?>"></span>
						<span><?php echo esc_html( $item[1] ); ?></span>
					</a>
				<?php endforeach; ?>
			</nav>
			<div class="mvo-sidebar-foot">
				<a href="<?php echo esc_url( wp_logout_url() ); ?>"><span class="dashicons dashicons-exit"></span> Log out</a>
			</div>
		</div>
		<div class="mvo-topbar">
			<div class="mvo-topbar-title"><?php echo esc_html( $title ); ?></div>
			<div class="mvo-topbar-user">
				<span class="dashicons dashicons-admin-users"></span>
				<?php echo esc_html( $user->display_name ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Register the admin menu + submenus.
	 */
	public function menu() {
		add_menu_page( 'Outreach', 'Outreach', self::CAP, self::SLUG, array( $this, 'page_dashboard' ), 'dashicons-email-alt', 30 );
		add_submenu_page( self::SLUG, 'Dashboard', 'Dashboard', self::CAP, self::SLUG, array( $this, 'page_dashboard' ) );
		add_submenu_page( self::SLUG, 'Contacts', 'Contacts', self::CAP, 'mvo-contacts', array( $this, 'page_contacts' ) );
		add_submenu_page( self::SLUG, 'Import', 'Import', self::CAP, 'mvo-import', array( $this, 'page_import' ) );
		add_submenu_page( self::SLUG, 'Templates', 'Templates', self::CAP, 'mvo-templates', array( $this, 'page_templates' ) );
		add_submenu_page( self::SLUG, 'Campaigns', 'Campaigns', self::CAP, 'mvo-campaigns', array( $this, 'page_campaigns' ) );
		add_submenu_page( self::SLUG, 'SMTP Accounts', 'SMTP Accounts', self::CAP, 'mvo-smtp', array( $this, 'page_smtp' ) );
		add_submenu_page( self::SLUG, 'Warm-up', 'Warm-up', self::CAP, 'mvo-warmup', array( $this, 'page_warmup' ) );
		add_submenu_page( self::SLUG, 'Reports', 'Reports', self::CAP, 'mvo-reports', array( $this, 'page_reports' ) );
		add_submenu_page( self::SLUG, 'Settings', 'Settings', self::CAP, 'mvo-settings', array( $this, 'page_settings' ) );
	}

	/**
	 * Enqueue admin styles/scripts on plugin pages only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function assets( $hook ) {
		if ( false === strpos( $hook, 'mvo-' ) && false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'mvo-app', MVO_URL . 'admin/assets/app.css', array( 'dashicons' ), MVO_VERSION );
		wp_enqueue_style( 'mvo-admin', MVO_URL . 'admin/assets/admin.css', array( 'mvo-app' ), MVO_VERSION );
		wp_enqueue_script( 'mvo-admin', MVO_URL . 'admin/assets/admin.js', array( 'jquery' ), MVO_VERSION, true );
		wp_localize_script(
			'mvo-admin',
			'mvoAdmin',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'testNonce' => wp_create_nonce( 'mvo_test_smtp' ),
			)
		);
	}

	/**
	 * AJAX: test SMTP + IMAP for the credentials currently in the form
	 * (works for unsaved accounts; falls back to saved passwords when blank).
	 */
	public function ajax_test_smtp() {
		check_ajax_referer( 'mvo_test_smtp', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ) );
		}
		$p = wp_unslash( $_POST );

		$id       = isset( $p['id'] ) ? (int) $p['id'] : 0;
		$password = isset( $p['password'] ) ? $p['password'] : '';
		$imap_pw  = isset( $p['imap_password'] ) ? $p['imap_password'] : '';

		// When editing and a password field was left blank, reuse the stored one.
		if ( $id && ( '' === $password || '' === $imap_pw ) ) {
			$saved = MVO_SMTP_Pool::get( $id );
			if ( $saved ) {
				if ( '' === $password ) {
					$password = $saved->password;
				}
				if ( '' === $imap_pw ) {
					$imap_pw = $saved->imap_password;
				}
			}
		}

		$account = (object) array(
			'host'            => isset( $p['host'] ) ? sanitize_text_field( $p['host'] ) : '',
			'port'            => isset( $p['port'] ) ? (int) $p['port'] : 587,
			'username'        => isset( $p['username'] ) ? sanitize_text_field( $p['username'] ) : '',
			'password'        => $password,
			'encryption'      => isset( $p['encryption'] ) ? sanitize_text_field( $p['encryption'] ) : 'tls',
			'imap_host'       => isset( $p['imap_host'] ) ? sanitize_text_field( $p['imap_host'] ) : '',
			'imap_port'       => isset( $p['imap_port'] ) ? (int) $p['imap_port'] : 993,
			'imap_username'   => isset( $p['imap_username'] ) ? sanitize_text_field( $p['imap_username'] ) : '',
			'imap_password'   => $imap_pw,
			'imap_encryption' => isset( $p['imap_encryption'] ) ? sanitize_text_field( $p['imap_encryption'] ) : 'ssl',
		);

		if ( '' === $account->host || '' === $account->username ) {
			wp_send_json_error( array( 'message' => 'Enter at least SMTP host and username first.' ) );
		}

		$result = MVO_IMAP::test_connection( $account );
		wp_send_json_success( $result );
	}

	/**
	 * AJAX: send a real test email using the SMTP account in the form, to a
	 * recipient (defaults to the logged-in user's email). Confirms deliverability
	 * for THIS account without saving.
	 */
	public function ajax_send_test_smtp() {
		check_ajax_referer( 'mvo_test_smtp', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ) );
		}
		$p = wp_unslash( $_POST );

		$id       = isset( $p['id'] ) ? (int) $p['id'] : 0;
		$password = isset( $p['password'] ) ? $p['password'] : '';

		// When editing and the password field was left blank, reuse the stored one.
		if ( $id && '' === $password ) {
			$saved = MVO_SMTP_Pool::get( $id );
			if ( $saved ) {
				$password = $saved->password;
			}
		}

		$account = (object) array(
			'id'         => $id,
			'host'       => isset( $p['host'] ) ? sanitize_text_field( $p['host'] ) : '',
			'port'       => isset( $p['port'] ) ? (int) $p['port'] : 587,
			'username'   => isset( $p['username'] ) ? sanitize_text_field( $p['username'] ) : '',
			'password'   => $password,
			'encryption' => isset( $p['encryption'] ) ? sanitize_text_field( $p['encryption'] ) : 'tls',
			'from_email' => isset( $p['from_email'] ) ? sanitize_email( $p['from_email'] ) : '',
			'from_name'  => isset( $p['from_name'] ) ? sanitize_text_field( $p['from_name'] ) : '',
		);

		if ( '' === $account->host || '' === $account->username ) {
			wp_send_json_error( array( 'message' => 'Enter at least SMTP host and username first.' ) );
		}

		$to = isset( $p['test_to'] ) ? sanitize_email( $p['test_to'] ) : '';
		if ( ! $to || ! is_email( $to ) ) {
			$to = wp_get_current_user()->user_email;
		}
		if ( ! $to || ! is_email( $to ) ) {
			wp_send_json_error( array( 'message' => 'Enter a valid recipient email.' ) );
		}

		// Capture the underlying PHPMailer error if the send fails.
		$err = '';
		$capture = function ( $wp_error ) use ( &$err ) {
			$err = $wp_error->get_error_message();
		};
		add_action( 'wp_mail_failed', $capture );

		$subject = '[TEST] Metaviz Outreach SMTP check';
		$body    = '<p>This is a test email sent from <strong>Metaviz Outreach</strong> using the SMTP account <code>' . esc_html( $account->username ) . '</code>.</p><p>If you received this, sending works.</p>';
		$ok      = MVO_Mailer::send_with_account( $account, $to, $subject, $body );

		remove_action( 'wp_mail_failed', $capture );

		if ( $ok ) {
			wp_send_json_success( array( 'message' => 'Test email sent to ' . $to . '. Check the inbox (and Spam).' ) );
		}
		wp_send_json_error( array( 'message' => 'Send failed' . ( $err ? ': ' . $err : '. Check host/port/encryption and password.' ) ) );
	}

	/* --------------------------------------------------------------------- */
	/* Action handling                                                       */
	/* --------------------------------------------------------------------- */

	/**
	 * Dispatch POST/GET actions (nonce-protected) and redirect with a notice.
	 */
	public function handle_actions() {
		// admin-ajax.php also fires admin_init, and our AJAX requests (Test
		// connection / Send test email) serialize the whole edit form — which
		// carries mvo_action=save_smtp. Without this guard, those AJAX calls
		// would be processed here as a real save+redirect, short-circuiting the
		// actual wp_ajax_* handler. Form saves go through normal page loads, not
		// AJAX, so skipping during AJAX is safe.
		if ( wp_doing_ajax() ) {
			return;
		}
		if ( empty( $_REQUEST['mvo_action'] ) || ! current_user_can( self::CAP ) ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_REQUEST['mvo_action'] ) );
		check_admin_referer( self::NONCE );

		// The template form carries mvo_action=save_template plus its own submit
		// buttons; the "Send test email" button reroutes to the test handler
		// instead of saving.
		if ( ! empty( $_POST['mvo_send_test'] ) ) {
			$action = 'send_test_email';
		}

		$notice = 'ok';
		switch ( $action ) {
			case 'save_settings':
				$this->act_save_settings();
				break;
			case 'upload_contacts':
				$notice = $this->act_upload_contacts();
				break;
			case 'import_mapped':
				$notice = $this->act_import_mapped();
				break;
			case 'cancel_import':
				$this->clear_pending_import();
				break;
			case 'delete_contact':
				MVO_Contacts::delete( (int) $_REQUEST['id'] );
				break;
			case 'save_smtp_columns':
				$this->act_save_smtp_columns();
				break;
			case 'save_columns':
				$this->act_save_columns();
				break;
			case 'bulk_contacts':
				$notice = $this->act_bulk_contacts();
				break;
			case 'save_contact':
				$notice = $this->act_save_contact();
				break;
			case 'verify_contact':
				MVO_Email_Verifier::verify_contact( (int) $_REQUEST['id'] );
				break;
			case 'save_template':
				$notice = $this->act_save_template();
				break;
			case 'delete_template':
				MVO_Templates::delete( (int) $_REQUEST['id'] );
				break;
			case 'bulk_templates':
				$notice = $this->act_bulk_templates();
				break;
			case 'send_test_email':
				$notice = $this->act_send_test_email();
				break;
			case 'create_campaign':
				$notice = $this->act_create_campaign();
				break;
			case 'campaign_status':
				MVO_Campaign::set_status( (int) $_REQUEST['id'], sanitize_text_field( wp_unslash( $_REQUEST['status'] ) ) );
				break;
			case 'delete_campaign':
				MVO_Campaign::delete( (int) $_REQUEST['id'] );
				break;
			case 'bulk_campaigns':
				$notice = $this->act_bulk_campaigns();
				break;
			case 'save_smtp':
				$this->act_save_smtp();
				break;
			case 'delete_smtp':
				MVO_SMTP_Pool::delete( (int) $_REQUEST['id'] );
				break;
			case 'bulk_smtp':
				$notice = $this->act_bulk_smtp();
				break;
			case 'import_smtp':
				$notice = $this->act_import_smtp();
				break;
			case 'test_smtp':
				$notice = $this->act_test_smtp();
				break;
			case 'save_warmup':
				$this->act_save_warmup();
				break;
			case 'clear_log':
				MVO_Logger::clear();
				break;
		}

		$redirect = remove_query_arg( array( 'mvo_action', '_wpnonce', 'id', 'status', 'view' ), wp_get_referer() );
		if ( ! $redirect ) {
			$redirect = admin_url( 'admin.php?page=' . self::SLUG );
		}
		wp_safe_redirect( add_query_arg( 'mvo_notice', rawurlencode( $notice ), $redirect ) );
		exit;
	}

	private function act_save_settings() {
		$in = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in handle_actions().
		$bool = array( 'ai_enabled', 'send_randomize', 'verify_on_import', 'verify_before_send', 'verify_smtp_check', 'send_risky', 'warmup_enabled', 'warmup_spam_rescue' );
		$values = array(
			'generation_mode'   => isset( $in['generation_mode'] ) ? sanitize_text_field( wp_unslash( $in['generation_mode'] ) ) : 'hybrid',
			'ai_provider'       => isset( $in['ai_provider'] ) ? sanitize_text_field( wp_unslash( $in['ai_provider'] ) ) : 'openai',
			'openai_api_key'    => isset( $in['openai_api_key'] ) ? sanitize_text_field( wp_unslash( $in['openai_api_key'] ) ) : '',
			'openai_model'      => isset( $in['openai_model'] ) ? sanitize_text_field( wp_unslash( $in['openai_model'] ) ) : 'gpt-4o-mini',
			'anthropic_api_key' => isset( $in['anthropic_api_key'] ) ? sanitize_text_field( wp_unslash( $in['anthropic_api_key'] ) ) : '',
			'anthropic_model'   => isset( $in['anthropic_model'] ) ? sanitize_text_field( wp_unslash( $in['anthropic_model'] ) ) : 'claude-haiku-4-5',
			'sender_name'       => isset( $in['sender_name'] ) ? sanitize_text_field( wp_unslash( $in['sender_name'] ) ) : '',
			'sender_company'    => isset( $in['sender_company'] ) ? sanitize_text_field( wp_unslash( $in['sender_company'] ) ) : '',
			'reply_to'          => isset( $in['reply_to'] ) ? sanitize_email( wp_unslash( $in['reply_to'] ) ) : '',
			'send_delay_seconds'=> isset( $in['send_delay_seconds'] ) ? max( 1, (int) $in['send_delay_seconds'] ) : 60,
			'batch_size'        => isset( $in['batch_size'] ) ? max( 1, (int) $in['batch_size'] ) : 5,
			'default_daily_cap' => isset( $in['default_daily_cap'] ) ? max( 1, (int) $in['default_daily_cap'] ) : 25,
			'brand_name'        => isset( $in['brand_name'] ) ? sanitize_text_field( wp_unslash( $in['brand_name'] ) ) : 'Email Marketing',
			'frontend_message'  => isset( $in['frontend_message'] ) ? sanitize_text_field( wp_unslash( $in['frontend_message'] ) ) : '',
		);
		$bool = array_merge( $bool, array( 'whitelabel_admin', 'lock_frontend' ) );
		foreach ( $bool as $b ) {
			$values[ $b ] = ! empty( $in[ $b ] ) ? 1 : 0;
		}
		MVO_Settings::update( $values );
	}

	/**
	 * Persist the current user's chosen contact-list columns to user meta.
	 */
	private function act_save_columns() {
		$allowed = array_keys( MVO_Contacts::available_columns() );
		$cols    = array();
		if ( isset( $_POST['columns'] ) && is_array( $_POST['columns'] ) ) {
			foreach ( wp_unslash( $_POST['columns'] ) as $c ) {
				$c = sanitize_text_field( $c );
				if ( in_array( $c, $allowed, true ) && ! in_array( $c, $cols, true ) ) {
					$cols[] = $c;
				}
			}
		}
		if ( ! $cols ) {
			$cols = MVO_Contacts::default_columns();
		}
		update_user_meta( get_current_user_id(), 'mvo_contacts_columns', $cols );
	}

	/**
	 * Persist the user's chosen SMTP-list columns.
	 */
	private function act_save_smtp_columns() {
		$allowed = array_keys( MVO_SMTP_Pool::available_columns() );
		$cols    = array();
		if ( isset( $_POST['columns'] ) && is_array( $_POST['columns'] ) ) {
			foreach ( wp_unslash( $_POST['columns'] ) as $c ) {
				$c = sanitize_text_field( $c );
				if ( in_array( $c, $allowed, true ) && ! in_array( $c, $cols, true ) ) {
					$cols[] = $c;
				}
			}
		}
		if ( ! $cols ) {
			$cols = MVO_SMTP_Pool::default_columns();
		}
		update_user_meta( get_current_user_id(), 'mvo_smtp_columns', $cols );
	}

	/**
	 * Apply a bulk action (verify / delete) to the selected contacts.
	 *
	 * @return string Notice key.
	 */
	private function act_bulk_contacts() {
		$bulk = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$ids  = ( isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ) ? array_map( 'intval', wp_unslash( $_POST['ids'] ) ) : array();
		$ids  = array_filter( array_unique( $ids ) );
		if ( ! $ids || ! in_array( $bulk, array( 'verify', 'delete' ), true ) ) {
			return 'nobulk';
		}
		foreach ( $ids as $id ) {
			if ( 'delete' === $bulk ) {
				MVO_Contacts::delete( $id );
			} else {
				MVO_Email_Verifier::verify_contact( $id );
			}
		}
		return ( 'delete' === $bulk ? 'bulk_deleted_' : 'bulk_verified_' ) . count( $ids );
	}

	/**
	 * Bulk actions for SMTP accounts (delete / pause / activate).
	 *
	 * @return string Notice key.
	 */
	private function act_bulk_smtp() {
		$bulk = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$ids  = ( isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ) ? array_map( 'intval', wp_unslash( $_POST['ids'] ) ) : array();
		$ids  = array_filter( array_unique( $ids ) );
		if ( ! $ids || ! in_array( $bulk, array( 'delete', 'pause', 'activate' ), true ) ) {
			return 'nobulk';
		}
		foreach ( $ids as $id ) {
			if ( 'delete' === $bulk ) {
				MVO_SMTP_Pool::delete( $id );
			} else {
				MVO_SMTP_Pool::set_status( $id, 'pause' === $bulk ? 'paused' : 'active' );
			}
		}
		return 'smtp_bulk_' . $bulk . '_' . count( $ids );
	}

	/**
	 * Bulk actions for campaigns (delete / pause / resume).
	 *
	 * @return string Notice key.
	 */
	private function act_bulk_campaigns() {
		$bulk = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$ids  = ( isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ) ? array_map( 'intval', wp_unslash( $_POST['ids'] ) ) : array();
		$ids  = array_filter( array_unique( $ids ) );
		if ( ! $ids || ! in_array( $bulk, array( 'delete', 'pause', 'resume' ), true ) ) {
			return 'nobulk';
		}
		foreach ( $ids as $id ) {
			if ( 'delete' === $bulk ) {
				MVO_Campaign::delete( $id );
			} else {
				MVO_Campaign::set_status( $id, 'pause' === $bulk ? 'paused' : 'running' );
			}
		}
		return 'camp_bulk_' . $bulk . '_' . count( $ids );
	}

	/**
	 * Create or update a single contact from the add/edit form.
	 *
	 * On success redirects to the saved contact's detail view; on failure
	 * returns a notice key so the caller redirects back to the form.
	 *
	 * @return string Notice key (only used on failure).
	 */
	private function act_save_contact() {
		$in = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in handle_actions().

		// Custom fields: parallel meta_key[] / meta_val[] inputs -> UPPER_SNAKE keys.
		$meta = array();
		$keys = ( isset( $in['meta_key'] ) && is_array( $in['meta_key'] ) ) ? wp_unslash( $in['meta_key'] ) : array();
		$vals = ( isset( $in['meta_val'] ) && is_array( $in['meta_val'] ) ) ? wp_unslash( $in['meta_val'] ) : array();
		foreach ( $keys as $i => $k ) {
			$k = strtoupper( preg_replace( '/[^A-Za-z0-9]+/', '_', trim( (string) $k ) ) );
			$k = trim( $k, '_' );
			$v = isset( $vals[ $i ] ) ? sanitize_text_field( $vals[ $i ] ) : '';
			if ( '' !== $k && '' !== $v ) {
				$meta[ $k ] = $v;
			}
		}

		$res = MVO_Contacts::save(
			array(
				'id'       => isset( $in['id'] ) ? (int) $in['id'] : 0,
				'name'     => isset( $in['name'] ) ? wp_unslash( $in['name'] ) : '',
				'email'    => isset( $in['email'] ) ? wp_unslash( $in['email'] ) : '',
				'company'  => isset( $in['company'] ) ? wp_unslash( $in['company'] ) : '',
				'website'  => isset( $in['website'] ) ? wp_unslash( $in['website'] ) : '',
				'phone'    => isset( $in['phone'] ) ? wp_unslash( $in['phone'] ) : '',
				'industry' => isset( $in['industry'] ) ? wp_unslash( $in['industry'] ) : '',
				'status'   => isset( $in['status'] ) ? wp_unslash( $in['status'] ) : 'active',
				'meta'     => $meta,
			)
		);
		if ( ! $res['ok'] ) {
			if ( 'invalid_email' === $res['error'] ) {
				return 'contact_invalid';
			}
			return 'duplicate' === $res['error'] ? 'contact_dup' : 'contact_failed';
		}
		wp_safe_redirect(
			add_query_arg(
				array( 'page' => 'mvo-contacts', 'view' => $res['id'], 'mvo_notice' => 'contact_saved' ),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Columns the current user has chosen for the contacts list (validated).
	 *
	 * @return array Ordered list of column keys that still exist.
	 */
	public function contacts_columns() {
		$available = MVO_Contacts::available_columns();
		$saved     = get_user_meta( get_current_user_id(), 'mvo_contacts_columns', true );
		if ( ! is_array( $saved ) || ! $saved ) {
			return MVO_Contacts::default_columns();
		}
		$cols = array();
		foreach ( $saved as $key ) {
			if ( isset( $available[ $key ] ) ) {
				$cols[] = $key;
			}
		}
		return $cols ? $cols : MVO_Contacts::default_columns();
	}

	/**
	 * Columns the current user has chosen for the SMTP list (validated).
	 *
	 * @return array Ordered list of column keys that still exist.
	 */
	public function smtp_columns() {
		$available = MVO_SMTP_Pool::available_columns();
		$saved     = get_user_meta( get_current_user_id(), 'mvo_smtp_columns', true );
		if ( ! is_array( $saved ) || ! $saved ) {
			return MVO_SMTP_Pool::default_columns();
		}
		$cols = array();
		foreach ( $saved as $key ) {
			if ( isset( $available[ $key ] ) ) {
				$cols[] = $key;
			}
		}
		return $cols ? $cols : MVO_SMTP_Pool::default_columns();
	}

	private function act_save_warmup() {
		$in = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in handle_actions().
		MVO_Settings::update(
			array(
				'warmup_enabled'        => ! empty( $in['warmup_enabled'] ) ? 1 : 0,
				'warmup_spam_rescue'    => ! empty( $in['warmup_spam_rescue'] ) ? 1 : 0,
				'warmup_default_start'  => isset( $in['warmup_default_start'] ) ? max( 1, (int) $in['warmup_default_start'] ) : 5,
				'warmup_default_step'   => isset( $in['warmup_default_step'] ) ? max( 1, (int) $in['warmup_default_step'] ) : 5,
				'warmup_default_target' => isset( $in['warmup_default_target'] ) ? max( 1, (int) $in['warmup_default_target'] ) : 25,
				'warmup_reply_rate'     => isset( $in['warmup_reply_rate'] ) ? min( 100, max( 0, (int) $in['warmup_reply_rate'] ) ) : 30,
			)
		);
	}

	/**
	 * Transient key holding the pending-import file for the current user.
	 *
	 * @return string
	 */
	private function import_transient_key() {
		return 'mvo_import_' . get_current_user_id();
	}

	/**
	 * Get the pending import descriptor (path + name) if still valid.
	 *
	 * @return array|null
	 */
	public function pending_import() {
		$data = get_transient( $this->import_transient_key() );
		if ( is_array( $data ) && ! empty( $data['path'] ) && file_exists( $data['path'] ) ) {
			return $data;
		}
		return null;
	}

	/**
	 * Remove the pending import file + transient.
	 */
	private function clear_pending_import() {
		$data = get_transient( $this->import_transient_key() );
		if ( is_array( $data ) && ! empty( $data['path'] ) && file_exists( $data['path'] ) ) {
			@unlink( $data['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		delete_transient( $this->import_transient_key() );
	}

	/**
	 * Step 1: store the uploaded CSV and move to the mapping screen.
	 *
	 * @return string Notice key.
	 */
	private function act_upload_contacts() {
		if ( empty( $_FILES['csv']['tmp_name'] ) ) {
			return 'nofile';
		}
		$name = isset( $_FILES['csv']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['csv']['name'] ) ) : 'import.csv';
		if ( ! preg_match( '/\.csv$/i', $name ) ) {
			return 'notcsv';
		}
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'mvo-tmp';
		wp_mkdir_p( $dir );
		$dest = trailingslashit( $dir ) . 'import-' . get_current_user_id() . '-' . wp_generate_password( 8, false ) . '.csv';

		// Clear any previous pending import first.
		$this->clear_pending_import();

		if ( ! @move_uploaded_file( $_FILES['csv']['tmp_name'], $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return 'uploadfail';
		}
		set_transient(
			$this->import_transient_key(),
			array( 'path' => $dest, 'name' => $name ),
			30 * MINUTE_IN_SECONDS
		);
		return 'mapping';
	}

	/**
	 * Step 2: import using the chosen column mapping.
	 *
	 * @return string Notice key.
	 */
	private function act_import_mapped() {
		$pending = $this->pending_import();
		if ( ! $pending ) {
			return 'mapping_expired';
		}
		$raw = isset( $_POST['map'] ) && is_array( $_POST['map'] ) ? wp_unslash( $_POST['map'] ) : array();
		$map = array();
		foreach ( array( 'email', 'name', 'company', 'website', 'phone', 'industry' ) as $field ) {
			$val          = isset( $raw[ $field ] ) ? (int) $raw[ $field ] : -1;
			$map[ $field ] = ( $val >= 0 ) ? $val : null;
		}
		if ( null === $map['email'] ) {
			return 'noemail';
		}
		// Custom fields: column index => UPPER_SNAKE variable name.
		$custom = array();
		if ( isset( $_POST['custom'] ) && is_array( $_POST['custom'] ) ) {
			foreach ( wp_unslash( $_POST['custom'] ) as $i => $var ) {
				$var = strtoupper( preg_replace( '/[^A-Za-z0-9]+/', '_', trim( (string) $var ) ) );
				$var = trim( $var, '_' );
				if ( '' !== $var ) {
					$custom[ (int) $i ] = $var;
				}
			}
		}
		$res = MVO_Contacts::import_with_mapping( $pending['path'], $map, $custom );
		$this->clear_pending_import();
		// Verification runs in the background (cron) so the import never blocks
		// on DNS/MX/SMTP lookups. Nudge cron so it starts soon.
		if ( MVO_Settings::get( 'verify_on_import' ) && function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
		return 'imported_' . (int) $res['imported'] . '_' . (int) $res['skipped'];
	}

	private function act_import_smtp() {
		if ( empty( $_FILES['csv']['tmp_name'] ) ) {
			return 'nofile';
		}
		$res = MVO_SMTP_Pool::import_csv( $_FILES['csv']['tmp_name'] );
		return 'smtp_imported_' . (int) $res['imported'] . '_' . (int) $res['skipped'];
	}

	private function act_save_smtp() {
		$in = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in handle_actions().
		MVO_SMTP_Pool::save(
			array(
				'id'              => isset( $in['id'] ) ? (int) $in['id'] : 0,
				'label'           => isset( $in['label'] ) ? wp_unslash( $in['label'] ) : '',
				'host'            => isset( $in['host'] ) ? wp_unslash( $in['host'] ) : '',
				'port'            => isset( $in['port'] ) ? (int) $in['port'] : 587,
				'username'        => isset( $in['username'] ) ? wp_unslash( $in['username'] ) : '',
				'password'        => isset( $in['password'] ) ? wp_unslash( $in['password'] ) : '',
				'encryption'      => isset( $in['encryption'] ) ? wp_unslash( $in['encryption'] ) : 'tls',
				'from_email'      => isset( $in['from_email'] ) ? wp_unslash( $in['from_email'] ) : '',
				'from_name'       => isset( $in['from_name'] ) ? wp_unslash( $in['from_name'] ) : '',
				'imap_host'       => isset( $in['imap_host'] ) ? wp_unslash( $in['imap_host'] ) : '',
				'imap_port'       => isset( $in['imap_port'] ) ? (int) $in['imap_port'] : 993,
				'imap_username'   => isset( $in['imap_username'] ) ? wp_unslash( $in['imap_username'] ) : '',
				'imap_password'   => isset( $in['imap_password'] ) ? wp_unslash( $in['imap_password'] ) : '',
				'imap_encryption' => isset( $in['imap_encryption'] ) ? wp_unslash( $in['imap_encryption'] ) : 'ssl',
				'daily_limit'     => isset( $in['daily_limit'] ) ? (int) $in['daily_limit'] : 25,
				'warmup_enabled'  => ! empty( $in['warmup_enabled'] ) ? 1 : 0,
				'warmup_step'     => isset( $in['warmup_step'] ) ? (int) $in['warmup_step'] : 5,
				'warmup_target'   => isset( $in['warmup_target'] ) ? (int) $in['warmup_target'] : 25,
				'status'          => isset( $in['status'] ) ? wp_unslash( $in['status'] ) : 'active',
			)
		);
	}

	private function act_test_smtp() {
		$account = MVO_SMTP_Pool::get( (int) $_REQUEST['id'] );
		if ( ! $account ) {
			return 'test_notfound';
		}
		$res = MVO_IMAP::test_connection( $account );
		set_transient( 'mvo_test_result_' . get_current_user_id(), $res, 120 );
		return 'tested';
	}

	/**
	 * Apply a bulk action (delete) to the selected custom templates.
	 *
	 * @return string Notice key.
	 */
	private function act_bulk_templates() {
		$bulk = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$ids  = ( isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ) ? array_map( 'intval', wp_unslash( $_POST['ids'] ) ) : array();
		$ids  = array_filter( array_unique( $ids ) );
		if ( ! $ids || 'delete' !== $bulk ) {
			return 'nobulk';
		}
		foreach ( $ids as $id ) {
			MVO_Templates::delete( $id );
		}
		return 'tpl_bulk_deleted_' . count( $ids );
	}

	/**
	 * Save a custom template, then redirect to its detail view (mirrors the
	 * contacts add/edit flow).
	 *
	 * @return string Notice key (only used if the redirect somehow fails).
	 */
	private function act_save_template() {
		$id = MVO_Templates::save(
			array(
				'id'       => isset( $_POST['id'] ) ? (int) $_POST['id'] : 0,
				'name'     => isset( $_POST['name'] ) ? wp_unslash( $_POST['name'] ) : '',
				'category' => isset( $_POST['category'] ) ? wp_unslash( $_POST['category'] ) : 'generic',
				'subject'  => isset( $_POST['subject'] ) ? wp_unslash( $_POST['subject'] ) : '',
				'body'     => isset( $_POST['body'] ) ? wp_unslash( $_POST['body'] ) : '',
			)
		);
		wp_safe_redirect(
			add_query_arg(
				array( 'page' => 'mvo-templates', 'view' => (int) $id, 'mvo_notice' => 'template_saved' ),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Send the template currently in the editor to a test recipient, rendered
	 * with a real sample contact so variables and conditionals are visible.
	 *
	 * @return string Notice key.
	 */
	private function act_send_test_email() {
		$in = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in handle_actions().

		$to = isset( $in['test_to'] ) ? sanitize_email( wp_unslash( $in['test_to'] ) ) : '';
		if ( ! $to || ! is_email( $to ) ) {
			$to = wp_get_current_user()->user_email;
		}
		if ( ! $to || ! is_email( $to ) ) {
			return 'test_no_recipient';
		}

		$subject = isset( $in['subject'] ) ? wp_unslash( $in['subject'] ) : '';
		$body    = isset( $in['body'] ) ? wp_unslash( $in['body'] ) : '';
		if ( '' === trim( $subject ) && '' === trim( $body ) ) {
			return 'test_no_content';
		}

		// Build a fully-populated sample contact so EVERY variable renders in the
		// test — start from a real contact (if any) for realistic values, then
		// fill any standard field or custom field that's still empty with a
		// sample, so no {TOKEN} comes through blank.
		$sample = MVO_Contacts::query( array( 'limit' => 1 ) );
		$real   = $sample ? $sample[0] : null;
		$meta   = $real ? MVO_Contacts::meta( $real ) : array();
		foreach ( MVO_Contacts::meta_keys() as $k ) {
			if ( empty( $meta[ $k ] ) ) {
				$meta[ $k ] = 'Sample ' . ucwords( strtolower( str_replace( '_', ' ', $k ) ) );
			}
		}
		$pick = function ( $field, $fallback ) use ( $real ) {
			return ( $real && ! empty( $real->$field ) ) ? $real->$field : $fallback;
		};
		$contact = (object) array(
			'name'     => $pick( 'name', 'Jane Doe' ),
			'email'    => $pick( 'email', $to ),
			'company'  => $pick( 'company', 'Sample Company' ),
			'website'  => $pick( 'website', 'https://example.com' ),
			'phone'    => $pick( 'phone', '+1 555-0100' ),
			'industry' => $pick( 'industry', 'generic' ),
			'meta'     => $meta ? wp_json_encode( $meta ) : null,
		);

		$settings = MVO_Settings::all();
		$subject  = MVO_Templates::render( $subject, $contact, $settings );
		$body     = MVO_Templates::render( $body, $contact, $settings );

		// Plain text bodies become simple HTML; HTML passes through untouched.
		$html = ( $body === wp_strip_all_tags( $body ) ) ? wpautop( esc_html( $body ) ) : $body;

		// Use the first active SMTP account (test sends don't consume the daily
		// cap and shouldn't disturb rotation).
		$account = null;
		$all     = MVO_SMTP_Pool::all();
		foreach ( $all as $a ) {
			if ( 'active' === $a->status ) {
				$account = $a;
				break;
			}
		}
		if ( ! $account && $all ) {
			$account = $all[0];
		}
		if ( ! $account ) {
			return 'test_no_smtp';
		}

		$ok = MVO_Mailer::send_with_account( $account, $to, '[TEST] ' . $subject, $html );
		set_transient( 'mvo_test_email_to_' . get_current_user_id(), $to, MINUTE_IN_SECONDS );
		return $ok ? 'test_sent' : 'test_failed';
	}

	private function act_create_campaign() {
		$in   = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in handle_actions().
		$name = isset( $in['name'] ) ? sanitize_text_field( wp_unslash( $in['name'] ) ) : '';
		if ( '' === $name ) {
			return 'noname';
		}
		$edit_id  = isset( $in['id'] ) ? (int) $in['id'] : 0;
		$settings = array(
			'name'        => $name,
			'mode'        => isset( $in['mode'] ) ? sanitize_text_field( wp_unslash( $in['mode'] ) ) : 'hybrid',
			'template_id' => isset( $in['template_id'] ) ? (int) $in['template_id'] : 0,
		);
		$steps = $this->parse_followup_steps( $in );

		if ( $edit_id ) {
			// Edit existing campaign: update settings + steps, keep the queue.
			MVO_Campaign::update( $edit_id, $settings );
			MVO_Campaign::set_followup_steps( $edit_id, $steps );
			wp_safe_redirect( $this->url( 'mvo-campaigns', array( 'mvo_notice' => 'campaign_updated' ) ) );
			exit;
		}

		// New campaign: create, set steps, build queue + start.
		$id = MVO_Campaign::create( $settings );
		if ( $steps ) {
			MVO_Campaign::set_followup_steps( $id, $steps );
		}
		$filters = array(
			'industry' => isset( $in['filter_industry'] ) ? sanitize_text_field( wp_unslash( $in['filter_industry'] ) ) : '',
		);
		$queued = MVO_Campaign::start( $id, $filters );
		wp_safe_redirect( $this->url( 'mvo-campaigns', array( 'mvo_notice' => 'campaign_started_' . (int) $queued ) ) );
		exit;
	}

	/**
	 * Parse the follow-up step rows out of a submitted campaign form.
	 *
	 * @param array $in $_POST array.
	 * @return array
	 */
	private function parse_followup_steps( $in ) {
		$steps = array();
		if ( ! empty( $in['delay_days'] ) && is_array( $in['delay_days'] ) ) {
			foreach ( $in['delay_days'] as $i => $days ) {
				if ( '' === trim( (string) $days ) ) {
					continue;
				}
				$steps[] = array(
					'delay_days'       => (int) $days,
					'mode'             => isset( $in['step_mode'][ $i ] ) ? sanitize_text_field( wp_unslash( $in['step_mode'][ $i ] ) ) : 'inherit',
					'template_id'      => isset( $in['step_template'][ $i ] ) ? (int) $in['step_template'][ $i ] : 0,
					'subject_override' => isset( $in['step_subject'][ $i ] ) ? sanitize_text_field( wp_unslash( $in['step_subject'][ $i ] ) ) : '',
				);
			}
		}
		return $steps;
	}

	/* --------------------------------------------------------------------- */
	/* Shared render helpers                                                  */
	/* --------------------------------------------------------------------- */

	private function header( $title ) {
		echo '<div class="wrap mvo-wrap"><h1>' . esc_html( $title ) . '</h1>';
		$this->notice();
	}

	private function footer() {
		echo '</div>';
	}

	private function notice() {
		if ( empty( $_GET['mvo_notice'] ) ) {
			return;
		}
		$n     = sanitize_text_field( wp_unslash( $_GET['mvo_notice'] ) );
		$msg   = $this->notice_text( $n );
		// Failure-ish notices render as errors (red) instead of success (green).
		$errors = array(
			'nofile', 'notcsv', 'uploadfail', 'mapping_expired', 'noemail', 'noname',
			'test_notfound', 'nobulk', 'test_failed', 'test_no_smtp', 'test_no_content',
			'test_no_recipient',
		);
		$class = in_array( $n, $errors, true ) ? 'notice-error' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
	}

	private function notice_text( $n ) {
		if ( 0 === strpos( $n, 'imported_' ) ) {
			$p = explode( '_', $n );
			return sprintf( 'Imported %d contacts, skipped %d.', (int) $p[1], (int) $p[2] );
		}
		if ( 0 === strpos( $n, 'smtp_imported_' ) ) {
			$p = explode( '_', $n );
			return sprintf( 'Imported %d SMTP accounts, skipped %d.', (int) $p[2], (int) $p[3] );
		}
		if ( 0 === strpos( $n, 'campaign_started_' ) ) {
			$p = explode( '_', $n );
			return sprintf( 'Campaign created and started with %d recipients.', (int) $p[2] );
		}
		if ( 0 === strpos( $n, 'bulk_deleted_' ) ) {
			$p = explode( '_', $n );
			return sprintf( 'Deleted %d contacts.', (int) $p[2] );
		}
		if ( 0 === strpos( $n, 'deleted_' ) ) {
			$p = explode( '_', $n );
			return sprintf( 'Deleted %d account(s).', (int) $p[1] );
		}
		if ( 0 === strpos( $n, 'smtp_bulk_' ) ) {
			$p     = explode( '_', $n );
			$verb  = isset( $p[2] ) ? $p[2] : 'updated';
			$count = (int) end( $p );
			$word  = 'delete' === $verb ? 'Deleted' : ( 'pause' === $verb ? 'Paused' : 'Activated' );
			return sprintf( '%s %d account(s).', $word, $count );
		}
		if ( 0 === strpos( $n, 'camp_bulk_' ) ) {
			$p     = explode( '_', $n );
			$verb  = isset( $p[2] ) ? $p[2] : 'updated';
			$count = (int) end( $p );
			$word  = 'delete' === $verb ? 'Deleted' : ( 'pause' === $verb ? 'Paused' : 'Resumed' );
			return sprintf( '%s %d campaign(s).', $word, $count );
		}
		if ( 0 === strpos( $n, 'bulk_verified_' ) ) {
			$p = explode( '_', $n );
			return sprintf( 'Verified %d contacts.', (int) $p[2] );
		}
		if ( 0 === strpos( $n, 'tpl_bulk_deleted_' ) ) {
			$p = explode( '_', $n );
			return sprintf( 'Deleted %d templates.', (int) $p[3] );
		}
		if ( 'test_sent' === $n ) {
			$to = get_transient( 'mvo_test_email_to_' . get_current_user_id() );
			return $to ? sprintf( 'Test email sent to %s.', $to ) : 'Test email sent.';
		}
		$map = array(
			'ok'             => 'Saved.',
			'nofile'         => 'No file uploaded.',
			'notcsv'         => 'Please upload a .csv file.',
			'uploadfail'     => 'Upload failed — could not store the file.',
			'mapping'        => 'File uploaded. Map your columns below, then import.',
			'mapping_expired'=> 'The upload expired. Please upload the file again.',
			'noemail'        => 'You must map the Email column.',
			'noname'         => 'Campaign name is required.',
			'campaign_updated' => 'Campaign updated.',
			'tested'         => 'Connection test complete — see result below.',
			'test_notfound'  => 'Account not found.',
			'nobulk'         => 'Select at least one contact and a bulk action.',
			'contact_saved'  => 'Contact saved.',
			'contact_invalid'=> 'Please enter a valid email address.',
			'contact_dup'    => 'Another contact already uses that email address.',
			'contact_failed' => 'Could not save the contact.',
			'test_failed'    => 'Test email could not be sent — check your SMTP account settings.',
			'test_no_smtp'   => 'Add an active SMTP account first, then send a test.',
			'test_no_content'=> 'Enter a subject or body before sending a test.',
			'test_no_recipient' => 'Could not determine a recipient for the test email.',
			'template_saved' => 'Template saved.',
		);
		return isset( $map[ $n ] ) ? $map[ $n ] : 'Done.';
	}

	private function url( $page, $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	private function action_link( $page, $action, $args, $label, $confirm = false ) {
		$url = wp_nonce_url( $this->url( $page, array_merge( array( 'mvo_action' => $action ), $args ) ), self::NONCE );
		$c   = $confirm ? ' onclick="return confirm(\'Are you sure?\')"' : '';
		return '<a href="' . esc_url( $url ) . '"' . $c . '>' . esc_html( $label ) . '</a>';
	}

	/* --------------------------------------------------------------------- */
	/* Pages                                                                 */
	/* --------------------------------------------------------------------- */

	public function page_dashboard() {
		require MVO_DIR . 'admin/views/dashboard.php';
	}
	public function page_contacts() {
		require MVO_DIR . 'admin/views/contacts.php';
	}
	public function page_import() {
		require MVO_DIR . 'admin/views/import.php';
	}
	public function page_templates() {
		require MVO_DIR . 'admin/views/templates.php';
	}
	public function page_campaigns() {
		require MVO_DIR . 'admin/views/campaigns.php';
	}
	public function page_smtp() {
		require MVO_DIR . 'admin/views/smtp.php';
	}
	public function page_warmup() {
		require MVO_DIR . 'admin/views/warmup.php';
	}
	public function page_reports() {
		require MVO_DIR . 'admin/views/reports.php';
	}
	public function page_settings() {
		require MVO_DIR . 'admin/views/settings.php';
	}

	/** Expose nonce field for views. */
	public function nonce_field() {
		wp_nonce_field( self::NONCE );
	}

	/** Expose helpers to views. */
	public function v_header( $t ) { $this->header( $t ); }
	public function v_footer() { $this->footer(); }
	public function v_url( $p, $a = array() ) { return $this->url( $p, $a ); }
	public function v_action_link( $p, $ac, $a, $l, $c = false ) { return $this->action_link( $p, $ac, $a, $l, $c ); }
}
