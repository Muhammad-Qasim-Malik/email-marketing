<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var MVO_Admin $this */

/* --------------------------------------------------------------------- */
/* Add / Edit account form (?new=1 or ?edit=ID)                          */
/* --------------------------------------------------------------------- */
$edit_id = isset( $_GET['edit'] ) ? (int) $_GET['edit'] : 0;
$is_new  = isset( $_GET['new'] );
if ( $is_new || $edit_id ) {
	$a = $edit_id ? MVO_SMTP_Pool::get( $edit_id ) : null;
	$this->v_header( $edit_id ? 'Edit SMTP Account' : 'Add SMTP Account' );
	if ( $edit_id && ! $a ) {
		echo '<p>' . esc_html__( 'Account not found.', 'metaviz-outreach' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( $this->v_url( 'mvo-smtp' ) ) . '">&larr; ' . esc_html__( 'Back to accounts', 'metaviz-outreach' ) . '</a></p>';
		$this->v_footer();
		return;
	}
	$val = function ( $field, $default = '' ) use ( $a ) {
		return $a && isset( $a->$field ) && '' !== $a->$field ? $a->$field : $default;
	};
	?>
	<div class="mvo-detail-head">
		<a class="button" href="<?php echo esc_url( $this->v_url( 'mvo-smtp' ) ); ?>">&larr; <?php esc_html_e( 'Back to accounts', 'metaviz-outreach' ); ?></a>
	</div>

	<form method="post" class="mvo-panel mvo-contact-form">
		<?php $this->nonce_field(); ?>
		<input type="hidden" name="mvo_action" value="save_smtp" />
		<input type="hidden" name="id" value="<?php echo (int) ( $a ? $a->id : 0 ); ?>" />

		<div class="mvo-panel-head">
			<span class="dashicons <?php echo $edit_id ? 'dashicons-edit' : 'dashicons-plus-alt'; ?>"></span>
			<h2><?php echo $edit_id ? esc_html__( 'Edit SMTP account', 'metaviz-outreach' ) : esc_html__( 'New SMTP account', 'metaviz-outreach' ); ?></h2>
		</div>

		<div class="mvo-subhead">
			<span class="dashicons dashicons-email"></span>
			<strong><?php esc_html_e( 'SMTP (sending)', 'metaviz-outreach' ); ?></strong>
		</div>
		<div class="mvo-form-stack">
			<div class="mvo-field">
				<label for="mvo-label"><?php esc_html_e( 'Label', 'metaviz-outreach' ); ?></label>
				<input id="mvo-label" type="text" name="label" value="<?php echo esc_attr( $val( 'label' ) ); ?>" placeholder="e.g. Outreach #1" />
			</div>
			<div class="mvo-field">
				<label for="mvo-host"><?php esc_html_e( 'Host', 'metaviz-outreach' ); ?> <span class="mvo-req">*</span></label>
				<input id="mvo-host" type="text" name="host" required value="<?php echo esc_attr( $val( 'host' ) ); ?>" />
			</div>
			<div class="mvo-field">
				<label for="mvo-username"><?php esc_html_e( 'Username', 'metaviz-outreach' ); ?> <span class="mvo-req">*</span></label>
				<input id="mvo-username" type="text" name="username" required value="<?php echo esc_attr( $val( 'username' ) ); ?>" />
			</div>
			<div class="mvo-field">
				<label for="mvo-password"><?php esc_html_e( 'Password', 'metaviz-outreach' ); ?></label>
				<input id="mvo-password" type="password" name="password" placeholder="<?php echo $edit_id ? esc_attr__( '(unchanged)', 'metaviz-outreach' ) : ''; ?>" />
			</div>
			<div class="mvo-field">
				<label for="mvo-port"><?php esc_html_e( 'Port', 'metaviz-outreach' ); ?></label>
				<input id="mvo-port" type="number" name="port" value="<?php echo esc_attr( $val( 'port', 587 ) ); ?>" />
			</div>
			<div class="mvo-field">
				<label for="mvo-encryption"><?php esc_html_e( 'Encryption', 'metaviz-outreach' ); ?></label>
				<select id="mvo-encryption" name="encryption">
					<?php foreach ( array( 'tls', 'ssl', 'none' ) as $e ) : ?>
						<option value="<?php echo esc_attr( $e ); ?>" <?php selected( $val( 'encryption', 'tls' ), $e ); ?>><?php echo esc_html( strtoupper( $e ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="mvo-field">
				<label for="mvo-from-email"><?php esc_html_e( 'From email', 'metaviz-outreach' ); ?></label>
				<input id="mvo-from-email" type="email" name="from_email" value="<?php echo esc_attr( $val( 'from_email' ) ); ?>" />
			</div>
			<div class="mvo-field">
				<label for="mvo-from-name"><?php esc_html_e( 'From name', 'metaviz-outreach' ); ?></label>
				<input id="mvo-from-name" type="text" name="from_name" value="<?php echo esc_attr( $val( 'from_name' ) ); ?>" />
			</div>
		</div>

		<div class="mvo-subhead">
			<span class="dashicons dashicons-download"></span>
			<strong><?php esc_html_e( 'IMAP (warm-up & reply/bounce)', 'metaviz-outreach' ); ?></strong>
		</div>
		<div class="mvo-form-stack">
			<div class="mvo-field">
				<label for="mvo-imap-host"><?php esc_html_e( 'IMAP host', 'metaviz-outreach' ); ?></label>
				<input id="mvo-imap-host" type="text" name="imap_host" value="<?php echo esc_attr( $val( 'imap_host' ) ); ?>" />
			</div>
			<div class="mvo-field">
				<label for="mvo-imap-username"><?php esc_html_e( 'IMAP username', 'metaviz-outreach' ); ?></label>
				<input id="mvo-imap-username" type="text" name="imap_username" value="<?php echo esc_attr( $val( 'imap_username' ) ); ?>" placeholder="<?php esc_attr_e( '(defaults to SMTP username)', 'metaviz-outreach' ); ?>" />
			</div>
			<div class="mvo-field">
				<label for="mvo-imap-password"><?php esc_html_e( 'IMAP password', 'metaviz-outreach' ); ?></label>
				<input id="mvo-imap-password" type="password" name="imap_password" placeholder="<?php echo $edit_id ? esc_attr__( '(unchanged)', 'metaviz-outreach' ) : esc_attr__( '(defaults to SMTP password)', 'metaviz-outreach' ); ?>" />
			</div>
			<div class="mvo-field">
				<label for="mvo-imap-port"><?php esc_html_e( 'IMAP port', 'metaviz-outreach' ); ?></label>
				<input id="mvo-imap-port" type="number" name="imap_port" value="<?php echo esc_attr( $val( 'imap_port', 993 ) ); ?>" />
			</div>
			<div class="mvo-field">
				<label for="mvo-imap-encryption"><?php esc_html_e( 'IMAP encryption', 'metaviz-outreach' ); ?></label>
				<select id="mvo-imap-encryption" name="imap_encryption">
					<?php foreach ( array( 'ssl', 'tls', 'none' ) as $e ) : ?>
						<option value="<?php echo esc_attr( $e ); ?>" <?php selected( $val( 'imap_encryption', 'ssl' ), $e ); ?>><?php echo esc_html( strtoupper( $e ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>

		<div class="mvo-subhead">
			<span class="dashicons dashicons-chart-line"></span>
			<strong><?php esc_html_e( 'Limits & warm-up', 'metaviz-outreach' ); ?></strong>
		</div>
		<div class="mvo-form-stack">
			<div class="mvo-field">
				<label for="mvo-daily-limit"><?php esc_html_e( 'Daily limit', 'metaviz-outreach' ); ?></label>
				<input id="mvo-daily-limit" type="number" name="daily_limit" value="<?php echo esc_attr( $val( 'daily_limit', 25 ) ); ?>" />
			</div>
			<div class="mvo-field">
				<label for="mvo-status"><?php esc_html_e( 'Status', 'metaviz-outreach' ); ?></label>
				<select id="mvo-status" name="status">
					<?php foreach ( array( 'active', 'paused' ) as $s ) : ?>
						<option value="<?php echo esc_attr( $s ); ?>" <?php selected( $val( 'status', 'active' ), $s ); ?>><?php echo esc_html( ucfirst( $s ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="mvo-field">
				<label for="mvo-warmup-step"><?php esc_html_e( 'Warm-up daily step', 'metaviz-outreach' ); ?></label>
				<input id="mvo-warmup-step" type="number" name="warmup_step" value="<?php echo esc_attr( $val( 'warmup_step', 5 ) ); ?>" />
			</div>
			<div class="mvo-field">
				<label for="mvo-warmup-target"><?php esc_html_e( 'Warm-up target/day', 'metaviz-outreach' ); ?></label>
				<input id="mvo-warmup-target" type="number" name="warmup_target" value="<?php echo esc_attr( $val( 'warmup_target', 25 ) ); ?>" />
			</div>
			<div class="mvo-field mvo-col-span">
				<label class="mvo-check"><input type="checkbox" name="warmup_enabled" value="1" <?php checked( $a ? $a->warmup_enabled : 0, 1 ); ?> /> <?php esc_html_e( 'Enable peer-to-peer warm-up for this account', 'metaviz-outreach' ); ?></label>
			</div>
		</div>

		<div class="mvo-form-actions mvo-smtp-actions">
			<button class="button button-primary button-hero"><?php echo $edit_id ? esc_html__( 'Update account', 'metaviz-outreach' ) : esc_html__( 'Add account', 'metaviz-outreach' ); ?></button>
			<a class="button" href="<?php echo esc_url( $this->v_url( 'mvo-smtp' ) ); ?>"><?php esc_html_e( 'Cancel', 'metaviz-outreach' ); ?></a>
			<button type="button" class="button mvo-test-conn"><span class="dashicons dashicons-randomize"></span> <?php esc_html_e( 'Test connection', 'metaviz-outreach' ); ?></button>
			<span class="mvo-test-result" aria-live="polite"></span>
		</div>
		<p class="mvo-panel-hint"><?php esc_html_e( 'Test connection checks SMTP login and (if set) IMAP login — no email is sent. You can test before saving.', 'metaviz-outreach' ); ?></p>

		<div class="mvo-test-bar">
			<div class="mvo-field mvo-test-field" style="margin:0">
				<label for="mvo-test-to"><?php esc_html_e( 'Send a test email to', 'metaviz-outreach' ); ?></label>
				<input id="mvo-test-to" type="email" name="test_to" class="regular-text" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>" placeholder="you@example.com" />
			</div>
			<button type="button" class="button mvo-send-test"><span class="dashicons dashicons-email"></span> <?php esc_html_e( 'Send test email', 'metaviz-outreach' ); ?></button>
			<span class="mvo-send-test-result" aria-live="polite"></span>
		</div>
		<p class="mvo-panel-hint"><?php esc_html_e( 'Sends a real test email using THIS account to the address above (your login email is pre-filled). Confirms delivery — check the inbox and Spam.', 'metaviz-outreach' ); ?></p>
	</form>
	<?php
	$this->v_footer();
	return;
}

/* --------------------------------------------------------------------- */
/* Import CSV (?action=import)                                            */
/* --------------------------------------------------------------------- */
if ( isset( $_GET['action'] ) && 'import' === sanitize_key( wp_unslash( $_GET['action'] ) ) ) {
	$this->v_header( 'Import SMTP Accounts' );
	?>
	<p><a class="button" href="<?php echo esc_url( $this->v_url( 'mvo-smtp' ) ); ?>">&larr; <?php esc_html_e( 'Back to accounts', 'metaviz-outreach' ); ?></a></p>
	<form method="post" enctype="multipart/form-data" class="mvo-panel" style="max-width:760px">
		<?php $this->nonce_field(); ?>
		<input type="hidden" name="mvo_action" value="import_smtp" />
		<p><?php esc_html_e( 'Columns:', 'metaviz-outreach' ); ?> <code>label,host,port,username,password,encryption,from_email,from_name,imap_host,imap_port,imap_username,imap_password,imap_encryption,daily_limit</code></p>
		<div class="mvo-field">
			<label for="mvo-csv"><?php esc_html_e( 'CSV file', 'metaviz-outreach' ); ?></label>
			<input id="mvo-csv" type="file" name="csv" accept=".csv" required />
		</div>
		<button class="button button-primary"><?php esc_html_e( 'Import CSV', 'metaviz-outreach' ); ?></button>
	</form>
	<?php
	$this->v_footer();
	return;
}

/* --------------------------------------------------------------------- */
/* List view                                                             */
/* --------------------------------------------------------------------- */
$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$statusf = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '';
$paged   = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
$per     = 50;

$all = MVO_SMTP_Pool::all();
if ( $search || $statusf ) {
	$needle = strtolower( $search );
	$all    = array_values( array_filter( $all, function ( $a ) use ( $needle, $statusf ) {
		if ( $statusf && $a->status !== $statusf ) {
			return false;
		}
		if ( $needle && false === strpos( strtolower( $a->label . ' ' . $a->host . ' ' . $a->from_email . ' ' . $a->username ), $needle ) ) {
			return false;
		}
		return true;
	} ) );
}
$total = count( $all );
$pages = max( 1, (int) ceil( $total / $per ) );
$paged = min( $paged, $pages );
$rows  = array_slice( $all, ( $paged - 1 ) * $per, $per );

$test = get_transient( 'mvo_test_result_' . get_current_user_id() );
if ( $test ) {
	delete_transient( 'mvo_test_result_' . get_current_user_id() );
}

$available = MVO_SMTP_Pool::available_columns();
$columns   = $this->smtp_columns();

/**
 * Render one table cell for an account and a column key.
 *
 * @param object $a   Account row.
 * @param string $key Column key.
 * @return string HTML.
 */
$render_cell = function ( $a, $key ) {
	switch ( $key ) {
		case 'label':
			$url = $this->v_url( 'mvo-smtp', array( 'edit' => $a->id ) );
			return '<strong><a href="' . esc_url( $url ) . '">' . esc_html( $a->label ? $a->label : '(no label)' ) . '</a></strong>';
		case 'host':
			return esc_html( $a->host . ':' . $a->port );
		case 'usage':
			return (int) $a->sent_today . ' / ' . (int) MVO_SMTP_Pool::effective_cap( $a );
		case 'warmup':
			return $a->warmup_enabled ? 'on (&rarr;' . (int) $a->warmup_target . ')' : 'off';
		case 'status':
			return '<span class="mvo-badge mvo-' . esc_attr( $a->status ) . '">' . esc_html( $a->status ) . '</span>';
		case 'last_sent_at':
			return $a->last_sent_at ? esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $a->last_sent_at ) ) : '&mdash;';
		default:
			return ( isset( $a->$key ) && '' !== $a->$key ) ? esc_html( $a->$key ) : '&mdash;';
	}
};

$this->v_header( 'SMTP Accounts' );

if ( $test ) {
	$cls = ( $test['smtp'] && $test['imap'] ) ? 'notice-success' : 'notice-warning';
	echo '<div class="notice ' . esc_attr( $cls ) . '"><p>SMTP: <strong>' . ( $test['smtp'] ? 'OK' : 'FAIL' ) . '</strong> &nbsp; IMAP: <strong>' . ( $test['imap'] ? 'OK' : 'FAIL' ) . '</strong> ' . ( $test['message'] ? '— ' . esc_html( $test['message'] ) : '' ) . '</p></div>';
}
?>
<div class="mvo-list-top">
	<form method="get" class="mvo-filter">
		<input type="hidden" name="page" value="mvo-smtp" />
		<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Search label / host / email" />
		<select name="status">
			<option value="">All statuses</option>
			<?php foreach ( array( 'active', 'paused' ) as $st ) : ?>
				<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $statusf, $st ); ?>><?php echo esc_html( ucfirst( $st ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<button class="button">Filter</button>
	</form>
	<span class="mvo-detail-spacer"></span>
	<a class="button" href="<?php echo esc_url( $this->v_url( 'mvo-smtp', array( 'action' => 'import' ) ) ); ?>"><span class="dashicons dashicons-upload"></span> <?php esc_html_e( 'Import CSV', 'metaviz-outreach' ); ?></a>
	<a class="button button-primary" href="<?php echo esc_url( $this->v_url( 'mvo-smtp', array( 'new' => 1 ) ) ); ?>"><span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e( 'Add account', 'metaviz-outreach' ); ?></a>
</div>

<details class="mvo-columns">
	<summary><span class="dashicons dashicons-screenoptions"></span> <?php esc_html_e( 'Columns', 'metaviz-outreach' ); ?></summary>
	<form method="post" class="mvo-columns-form">
		<?php $this->nonce_field(); ?>
		<input type="hidden" name="mvo_action" value="save_smtp_columns" />
		<div class="mvo-columns-grid">
			<?php foreach ( $available as $key => $label ) : ?>
				<label>
					<input type="checkbox" name="columns[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $columns, true ) ); ?> />
					<?php echo esc_html( $label ); ?>
				</label>
			<?php endforeach; ?>
		</div>
		<button class="button button-primary"><?php esc_html_e( 'Apply columns', 'metaviz-outreach' ); ?></button>
	</form>
</details>

<form method="post" id="mvo-smtp-form">
	<?php $this->nonce_field(); ?>
	<input type="hidden" name="mvo_action" value="bulk_smtp" />

	<div class="mvo-bulkbar">
		<select name="bulk_action">
			<option value=""><?php esc_html_e( 'Bulk actions', 'metaviz-outreach' ); ?></option>
			<option value="activate"><?php esc_html_e( 'Activate', 'metaviz-outreach' ); ?></option>
			<option value="pause"><?php esc_html_e( 'Pause', 'metaviz-outreach' ); ?></option>
			<option value="delete"><?php esc_html_e( 'Delete', 'metaviz-outreach' ); ?></option>
		</select>
		<button class="button" onclick="return confirm('Apply this action to the selected accounts?')"><?php esc_html_e( 'Apply', 'metaviz-outreach' ); ?></button>
	</div>

	<table class="wp-list-table widefat fixed striped">
		<thead><tr>
			<td class="check-column"><input type="checkbox" class="mvo-check-all" title="Select all" /></td>
			<?php foreach ( $columns as $key ) : ?>
				<th><?php echo esc_html( $available[ $key ] ); ?></th>
			<?php endforeach; ?>
			<th><?php esc_html_e( 'Actions', 'metaviz-outreach' ); ?></th>
		</tr></thead>
		<tbody>
		<?php if ( ! $rows ) : ?>
			<tr><td colspan="<?php echo (int) ( count( $columns ) + 2 ); ?>">No accounts yet — click <strong>Add account</strong> or <strong>Import CSV</strong>.</td></tr>
		<?php else : ?>
			<?php foreach ( $rows as $a ) : ?>
				<tr>
					<th scope="row" class="check-column"><input type="checkbox" class="mvo-row-check" name="ids[]" value="<?php echo (int) $a->id; ?>" /></th>
					<?php foreach ( $columns as $key ) : ?>
						<td><?php echo $render_cell( $a, $key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<?php endforeach; ?>
					<td>
						<a href="<?php echo esc_url( $this->v_url( 'mvo-smtp', array( 'edit' => $a->id ) ) ); ?>">Edit</a>
						|
						<?php echo $this->v_action_link( 'mvo-smtp', 'test_smtp', array( 'id' => $a->id ), 'Test' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						|
						<?php echo $this->v_action_link( 'mvo-smtp', 'delete_smtp', array( 'id' => $a->id ), 'Delete', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</td>
				</tr>
			<?php endforeach; ?>
		<?php endif; ?>
		</tbody>
	</table>
</form>

<?php if ( $total > 0 ) : ?>
	<div class="tablenav bottom mvo-tablenav">
		<div class="tablenav-pages">
			<span class="displaying-num"><?php echo esc_html( sprintf( _n( '%s account', '%s accounts', $total, 'metaviz-outreach' ), number_format_i18n( $total ) ) ); ?></span>
			<?php
			$base = add_query_arg(
				array_filter(
					array(
						'page'   => 'mvo-smtp',
						's'      => $search,
						'status' => $statusf,
						'paged'  => '%#%',
					),
					function ( $v ) {
						return '' !== $v;
					}
				),
				admin_url( 'admin.php' )
			);
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => $base,
						'format'    => '',
						'current'   => $paged,
						'total'     => $pages,
						'prev_text' => '&laquo;',
						'next_text' => '&raquo;',
						'type'      => 'plain',
					)
				)
			);
			?>
		</div>
	</div>
<?php endif; ?>
<?php
$this->v_footer();
