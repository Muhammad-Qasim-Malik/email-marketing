<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var MVO_Admin $this */

/* --------------------------------------------------------------------- */
/* Add / Edit contact form (?new=1 or ?edit=ID)                          */
/* --------------------------------------------------------------------- */
$edit_id = isset( $_GET['edit'] ) ? (int) $_GET['edit'] : 0;
$is_new  = isset( $_GET['new'] );
if ( $is_new || $edit_id ) {
	$c = $edit_id ? MVO_Contacts::get( $edit_id ) : null;
	$this->v_header( $edit_id ? 'Edit Contact' : 'Add Contact' );
	if ( $edit_id && ! $c ) {
		echo '<p>' . esc_html__( 'Contact not found.', 'metaviz-outreach' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( $this->v_url( 'mvo-contacts' ) ) . '">&larr; ' . esc_html__( 'Back to contacts', 'metaviz-outreach' ) . '</a></p>';
		$this->v_footer();
		return;
	}
	$back = $edit_id ? $this->v_url( 'mvo-contacts', array( 'view' => $edit_id ) ) : $this->v_url( 'mvo-contacts' );
	$val  = function ( $field ) use ( $c ) {
		return $c && isset( $c->$field ) ? $c->$field : '';
	};
	$text_fields = array(
		'name'     => __( 'Name', 'metaviz-outreach' ),
		'company'  => __( 'Company', 'metaviz-outreach' ),
		'website'  => __( 'Website', 'metaviz-outreach' ),
		'phone'    => __( 'Phone', 'metaviz-outreach' ),
		'industry' => __( 'Industry', 'metaviz-outreach' ),
	);
	$meta = $c ? MVO_Contacts::meta( $c ) : array();
	?>
	<div class="mvo-detail-head">
		<a class="button" href="<?php echo esc_url( $back ); ?>">&larr; <?php esc_html_e( 'Back', 'metaviz-outreach' ); ?></a>
	</div>
	<form method="post" class="mvo-panel mvo-contact-form">
		<?php $this->nonce_field(); ?>
		<input type="hidden" name="mvo_action" value="save_contact" />
		<input type="hidden" name="id" value="<?php echo (int) ( $c ? $c->id : 0 ); ?>" />

		<div class="mvo-panel-head">
			<span class="dashicons <?php echo $edit_id ? 'dashicons-edit' : 'dashicons-plus-alt'; ?>"></span>
			<h2><?php echo $edit_id ? esc_html__( 'Edit contact', 'metaviz-outreach' ) : esc_html__( 'New contact', 'metaviz-outreach' ); ?></h2>
		</div>

		<div class="mvo-field">
			<label for="mvo-email"><?php esc_html_e( 'Email', 'metaviz-outreach' ); ?> <span class="mvo-req">*</span></label>
			<input id="mvo-email" type="email" name="email" required value="<?php echo esc_attr( $val( 'email' ) ); ?>" placeholder="name@example.com" />
		</div>
		<?php foreach ( $text_fields as $key => $label ) : ?>
			<div class="mvo-field">
				<label for="mvo-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
				<input id="mvo-<?php echo esc_attr( $key ); ?>" type="text" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $val( $key ) ); ?>" />
			</div>
		<?php endforeach; ?>
		<div class="mvo-field">
			<label for="mvo-status"><?php esc_html_e( 'Status', 'metaviz-outreach' ); ?></label>
			<select id="mvo-status" name="status">
				<?php foreach ( MVO_Contacts::statuses() as $st ) : ?>
					<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $val( 'status' ) ? $val( 'status' ) : 'active', $st ); ?>><?php echo esc_html( ucfirst( $st ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>

		<div class="mvo-cf">
			<div class="mvo-cf-title">
				<strong><?php esc_html_e( 'Custom fields', 'metaviz-outreach' ); ?></strong>
				<span class="mvo-cf-hint"><?php esc_html_e( 'Extra data used as merge variables in templates.', 'metaviz-outreach' ); ?></span>
			</div>
			<div class="mvo-cf-rows">
				<?php foreach ( $meta as $mk => $mv ) : ?>
					<div class="mvo-cf-row">
						<input type="text" name="meta_key[]" value="<?php echo esc_attr( $mk ); ?>" placeholder="<?php esc_attr_e( 'Field name', 'metaviz-outreach' ); ?>" />
						<input type="text" name="meta_val[]" value="<?php echo esc_attr( $mv ); ?>" placeholder="<?php esc_attr_e( 'Value', 'metaviz-outreach' ); ?>" />
						<button type="button" class="button mvo-cf-remove" title="<?php esc_attr_e( 'Remove', 'metaviz-outreach' ); ?>"><span class="dashicons dashicons-no-alt"></span></button>
					</div>
				<?php endforeach; ?>
				<div class="mvo-cf-row">
					<input type="text" name="meta_key[]" value="" placeholder="<?php esc_attr_e( 'Field name', 'metaviz-outreach' ); ?>" />
					<input type="text" name="meta_val[]" value="" placeholder="<?php esc_attr_e( 'Value', 'metaviz-outreach' ); ?>" />
					<button type="button" class="button mvo-cf-remove" title="<?php esc_attr_e( 'Remove', 'metaviz-outreach' ); ?>"><span class="dashicons dashicons-no-alt"></span></button>
				</div>
			</div>
			<button type="button" class="button mvo-cf-add"><span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e( 'Add field', 'metaviz-outreach' ); ?></button>
		</div>

		<p class="mvo-form-actions">
			<button class="button button-primary button-hero"><?php echo $edit_id ? esc_html__( 'Update contact', 'metaviz-outreach' ) : esc_html__( 'Add contact', 'metaviz-outreach' ); ?></button>
			<a class="button" href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Cancel', 'metaviz-outreach' ); ?></a>
		</p>
	</form>
	<?php
	$this->v_footer();
	return;
}

/* --------------------------------------------------------------------- */
/* Single contact detail view (?page=mvo-contacts&view=ID)               */
/* --------------------------------------------------------------------- */
$view_id = isset( $_GET['view'] ) ? (int) $_GET['view'] : 0;
if ( $view_id ) {
	$contact = MVO_Contacts::get( $view_id );
	$this->v_header( 'Contact' );
	if ( ! $contact ) {
		echo '<p>' . esc_html__( 'Contact not found.', 'metaviz-outreach' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( $this->v_url( 'mvo-contacts' ) ) . '">&larr; ' . esc_html__( 'Back to contacts', 'metaviz-outreach' ) . '</a></p>';
		$this->v_footer();
		return;
	}

	$fields = array(
		'name'     => __( 'Name', 'metaviz-outreach' ),
		'email'    => __( 'Email', 'metaviz-outreach' ),
		'company'  => __( 'Company', 'metaviz-outreach' ),
		'website'  => __( 'Website', 'metaviz-outreach' ),
		'phone'    => __( 'Phone', 'metaviz-outreach' ),
		'industry' => __( 'Industry', 'metaviz-outreach' ),
		'source'   => __( 'Source', 'metaviz-outreach' ),
	);
	$meta     = MVO_Contacts::meta( $contact );
	$datetime = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
	?>
	<div class="mvo-detail-head">
		<a class="button" href="<?php echo esc_url( $this->v_url( 'mvo-contacts' ) ); ?>">&larr; <?php esc_html_e( 'Back to contacts', 'metaviz-outreach' ); ?></a>
		<span class="mvo-detail-spacer"></span>
		<a class="button button-primary" href="<?php echo esc_url( $this->v_url( 'mvo-contacts', array( 'edit' => $contact->id ) ) ); ?>"><span class="dashicons dashicons-edit"></span> <?php esc_html_e( 'Edit', 'metaviz-outreach' ); ?></a>
		<?php echo $this->v_action_link( 'mvo-contacts', 'delete_contact', array( 'id' => $contact->id ), __( 'Delete', 'metaviz-outreach' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>

	<div class="mvo-panel" style="max-width:680px">
		<div class="mvo-panel-head">
			<span class="dashicons dashicons-admin-users"></span>
			<h2><?php echo esc_html( $contact->name ? $contact->name : $contact->email ); ?></h2>
			<span class="mvo-badge mvo-<?php echo esc_attr( $contact->status ); ?>"><?php echo esc_html( $contact->status ); ?></span>
		</div>
		<table class="mvo-detail-table">
			<tbody>
			<?php foreach ( $fields as $key => $label ) : ?>
				<tr>
					<th><?php echo esc_html( $label ); ?></th>
					<td>
						<?php
						if ( 'website' === $key && $contact->website ) {
							echo '<a href="' . esc_url( $contact->website ) . '" target="_blank" rel="noreferrer noopener">' . esc_html( $contact->website ) . '</a>';
						} elseif ( 'email' === $key ) {
							echo '<a href="' . esc_attr( 'mailto:' . $contact->email ) . '">' . esc_html( $contact->email ) . '</a>';
						} else {
							echo $contact->$key ? esc_html( $contact->$key ) : '&mdash;';
						}
						?>
					</td>
				</tr>
			<?php endforeach; ?>
				<tr>
					<th><?php esc_html_e( 'Verification', 'metaviz-outreach' ); ?></th>
					<td>
						<span class="mvo-badge mvo-v-<?php echo esc_attr( $contact->verification_status ); ?>"><?php echo esc_html( $contact->verification_status ); ?></span>
						<?php if ( $contact->verified_at ) : ?>
							<small style="color:#646970">&nbsp;<?php echo esc_html( mysql2date( $datetime, $contact->verified_at ) ); ?></small>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Created', 'metaviz-outreach' ); ?></th>
					<td><?php echo $contact->created_at ? esc_html( mysql2date( $datetime, $contact->created_at ) ) : '&mdash;'; ?></td>
				</tr>
			</tbody>
		</table>

		<?php if ( $meta ) : ?>
			<div class="mvo-var-note">
				<strong><?php esc_html_e( 'Custom fields', 'metaviz-outreach' ); ?></strong>
				<table class="mvo-detail-table">
					<tbody>
					<?php foreach ( $meta as $var => $val2 ) : ?>
						<tr>
							<th><?php echo esc_html( $var ); ?></th>
							<td><?php echo '' !== $val2 ? esc_html( $val2 ) : '&mdash;'; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</div>
	<?php
	$this->v_footer();
	return;
}

/* --------------------------------------------------------------------- */
/* List view                                                             */
/* --------------------------------------------------------------------- */
$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$status = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '';
$paged  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
$per     = 50;
$filters = array( 'search' => $search, 'status' => $status );
$total   = MVO_Contacts::count_query( $filters );
$pages   = max( 1, (int) ceil( $total / $per ) );
$paged   = min( $paged, $pages );
$rows    = MVO_Contacts::query(
	array_merge(
		$filters,
		array(
			'limit'  => $per,
			'offset' => ( $paged - 1 ) * $per,
		)
	)
);

$available = MVO_Contacts::available_columns();
$columns   = $this->contacts_columns();

/**
 * Render one table cell for a contact and a column key.
 *
 * @param object $c   Contact row.
 * @param string $key Column key.
 * @return string HTML.
 */
$render_cell = function ( $c, $key ) {
	if ( 0 === strpos( $key, 'meta:' ) ) {
		$m   = MVO_Contacts::meta( $c );
		$var = substr( $key, 5 );
		return isset( $m[ $var ] ) ? esc_html( $m[ $var ] ) : '&mdash;';
	}
	switch ( $key ) {
		case 'email':
			$url = $this->v_url( 'mvo-contacts', array( 'view' => $c->id ) );
			return '<a href="' . esc_url( $url ) . '">' . esc_html( $c->email ) . '</a>';
		case 'status':
			return '<span class="mvo-badge mvo-' . esc_attr( $c->status ) . '">' . esc_html( $c->status ) . '</span>';
		case 'verification_status':
			return '<span class="mvo-badge mvo-v-' . esc_attr( $c->verification_status ) . '">' . esc_html( $c->verification_status ) . '</span>';
		case 'created_at':
		case 'verified_at':
			return $c->$key ? esc_html( mysql2date( get_option( 'date_format' ), $c->$key ) ) : '&mdash;';
		default:
			return ( isset( $c->$key ) && '' !== $c->$key ) ? esc_html( $c->$key ) : '&mdash;';
	}
};

$this->v_header( 'Contacts' );
?>
<div class="mvo-list-top">
	<form method="get" class="mvo-filter">
		<input type="hidden" name="page" value="mvo-contacts" />
		<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Search name / email / company" />
		<select name="status">
			<option value="">All statuses</option>
			<?php foreach ( array( 'active', 'unsubscribed', 'bounced' ) as $st ) : ?>
				<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $status, $st ); ?>><?php echo esc_html( ucfirst( $st ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<button class="button">Filter</button>
	</form>
	<a class="button button-primary" href="<?php echo esc_url( $this->v_url( 'mvo-contacts', array( 'new' => 1 ) ) ); ?>"><span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e( 'Add contact', 'metaviz-outreach' ); ?></a>
</div>

<details class="mvo-columns">
	<summary><span class="dashicons dashicons-screenoptions"></span> <?php esc_html_e( 'Columns', 'metaviz-outreach' ); ?></summary>
	<form method="post" class="mvo-columns-form">
		<?php $this->nonce_field(); ?>
		<input type="hidden" name="mvo_action" value="save_columns" />
		<div class="mvo-columns-grid">
			<?php foreach ( $available as $key => $label ) : ?>
				<label>
					<input type="checkbox" name="columns[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $columns, true ) ); ?> />
					<?php echo esc_html( $label ); ?>
					<?php if ( 0 === strpos( $key, 'meta:' ) ) : ?><em>(custom)</em><?php endif; ?>
				</label>
			<?php endforeach; ?>
		</div>
		<button class="button button-primary"><?php esc_html_e( 'Apply columns', 'metaviz-outreach' ); ?></button>
	</form>
</details>

<form method="post" id="mvo-contacts-form">
	<?php $this->nonce_field(); ?>
	<input type="hidden" name="mvo_action" value="bulk_contacts" />

	<div class="mvo-bulkbar">
		<select name="bulk_action">
			<option value=""><?php esc_html_e( 'Bulk actions', 'metaviz-outreach' ); ?></option>
			<option value="delete"><?php esc_html_e( 'Delete', 'metaviz-outreach' ); ?></option>
		</select>
		<button class="button" onclick="return confirm('Apply this action to the selected contacts?')"><?php esc_html_e( 'Apply', 'metaviz-outreach' ); ?></button>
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
			<tr><td colspan="<?php echo (int) ( count( $columns ) + 2 ); ?>">No contacts yet. <a href="<?php echo esc_url( $this->v_url( 'mvo-import' ) ); ?>">Import a CSV</a>.</td></tr>
		<?php else : ?>
			<?php foreach ( $rows as $c ) : ?>
				<tr>
					<th scope="row" class="check-column"><input type="checkbox" class="mvo-row-check" name="ids[]" value="<?php echo (int) $c->id; ?>" /></th>
					<?php foreach ( $columns as $key ) : ?>
						<td><?php echo $render_cell( $c, $key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<?php endforeach; ?>
					<td>
						<a href="<?php echo esc_url( $this->v_url( 'mvo-contacts', array( 'view' => $c->id ) ) ); ?>">View</a>
						|
						<a href="<?php echo esc_url( $this->v_url( 'mvo-contacts', array( 'edit' => $c->id ) ) ); ?>">Edit</a>
						|
						<?php echo $this->v_action_link( 'mvo-contacts', 'delete_contact', array( 'id' => $c->id ), 'Delete', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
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
			<span class="displaying-num"><?php echo esc_html( sprintf( _n( '%s contact', '%s contacts', $total, 'metaviz-outreach' ), number_format_i18n( $total ) ) ); ?></span>
			<?php
			$base = add_query_arg(
				array_filter(
					array(
						'page'   => 'mvo-contacts',
						's'      => $search,
						'status' => $status,
						'paged'  => '%#%',
					),
					function ( $v ) {
						return '' !== $v;
					}
				),
				admin_url( 'admin.php' )
			);
			$links = paginate_links(
				array(
					'base'      => $base,
					'format'    => '',
					'current'   => $paged,
					'total'     => $pages,
					'prev_text' => '&laquo;',
					'next_text' => '&raquo;',
					'type'      => 'plain',
				)
			);
			echo wp_kses_post( $links );
			?>
		</div>
	</div>
<?php endif; ?>
<?php
$this->v_footer();
