<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var MVO_Admin $this */

$defaults   = MVO_Templates::defaults();
$categories = array( 'generic', 'agency', 'directory', 'medical', 'real_estate', 'law_firm', 'saas', 'ecommerce', 'education', 'nonprofit', 'local_business' );

$cat_label = function ( $slug ) {
	return ucwords( str_replace( '_', ' ', (string) $slug ) );
};

/**
 * Render the collapsible variable + conditional reference panels (used in the
 * add/edit form so the click-to-insert chips can target the form fields).
 */
$render_help = function () use ( $cat_label ) {
	// Build variable groups; the Custom group is read live from the DB so only
	// fields that actually exist appear.
	$var_groups = array(
		'Contact' => array(
			'{COMPANY_NAME}' => 'Contact\'s company name',
			'{CONTACT_NAME}' => 'Contact\'s full name',
			'{WEBSITE_URL}'  => 'Contact\'s website',
			'{EMAIL}'        => 'Contact\'s email address',
			'{PHONE}'        => 'Contact\'s phone number',
			'{INDUSTRY}'     => 'Detected industry / category',
		),
		'Sender'  => array(
			'{SENDER_NAME}'    => 'Your name (from Settings)',
			'{SENDER_COMPANY}' => 'Your company (from Settings)',
		),
		'General' => array(
			'{CURRENT_DATE}' => 'Today\'s date',
		),
	);
	$meta_keys = MVO_Contacts::meta_keys();
	if ( $meta_keys ) {
		$var_groups['Custom'] = array();
		foreach ( $meta_keys as $k ) {
			$var_groups['Custom'][ '{' . strtoupper( $k ) . '}' ] = 'From your imported data';
		}
	}
	?>
	<details class="mvo-panel mvo-collapsible">
		<summary class="mvo-panel-head">
			<span class="dashicons dashicons-editor-code"></span>
			<h2>Available Variables</h2>
		</summary>
		<p class="mvo-panel-hint">Click a variable to insert it into the last subject/body field you clicked into.</p>
		<?php foreach ( $var_groups as $group => $vars ) : ?>
			<div class="mvo-var-group">
				<span class="mvo-var-group-label"><?php echo esc_html( $group ); ?></span>
				<div class="mvo-var-grid">
					<?php foreach ( $vars as $token => $desc ) : ?>
						<button type="button" class="mvo-var" data-var="<?php echo esc_attr( $token ); ?>" title="Click to insert">
							<code><?php echo esc_html( $token ); ?></code>
							<span class="mvo-var-desc"><?php echo esc_html( $desc ); ?></span>
						</button>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endforeach; ?>
		<p class="mvo-panel-hint mvo-var-note">
			<span class="dashicons dashicons-info-outline"></span>
			<?php if ( $meta_keys ) : ?>
				The <strong>Custom</strong> variables above are read live from your imported contacts — only fields that exist in the database appear here.
			<?php else : ?>
				Custom CSV columns imported with your contacts automatically become variables (e.g. <code>{LOCATION}</code>) and will show up here once you import data with extra columns.
			<?php endif; ?>
		</p>
	</details>

	<details class="mvo-panel mvo-collapsible">
		<summary class="mvo-panel-head">
			<span class="dashicons dashicons-randomize"></span>
			<h2>Conditional Lines</h2>
		</summary>
		<p class="mvo-panel-hint">
			Wrap a line (or any text) in <code>{IF&nbsp;VARIABLE}…{ENDIF}</code> and it only appears when that variable
			has a value for the contact. If the contact has no value, the whole line is dropped (no blank gap left behind).
		</p>
		<div class="mvo-cond-examples">
			<div class="mvo-cond-ex">
				<span class="mvo-cond-label">Show a line only if the field exists</span>
				<pre>{IF LOCATION}I noticed you're based in {LOCATION}.{ENDIF}</pre>
			</div>
			<div class="mvo-cond-ex">
				<span class="mvo-cond-label">Fallback with {ELSE}</span>
				<pre>{IF PHONE}Or call me at {PHONE}.{ELSE}Just reply to this email.{ENDIF}</pre>
			</div>
			<div class="mvo-cond-ex">
				<span class="mvo-cond-label">Show only when a field is empty — {IF NOT …}</span>
				<pre>{IF NOT COMPANY_NAME}Hope you're doing well!{ENDIF}</pre>
			</div>
			<div class="mvo-cond-ex">
				<span class="mvo-cond-label">Optional link with a URL parameter</span>
				<pre>{IF WEBSITE_URL}See ideas for {WEBSITE_URL}?ref=outreach{ENDIF}</pre>
			</div>
		</div>
		<p class="mvo-panel-hint mvo-var-note">
			<span class="dashicons dashicons-info-outline"></span>
			The condition name has <strong>no braces</strong> (<code>{IF LOCATION}</code>), but inside the block you still use the normal <code>{LOCATION}</code> token to print the value. Blocks can be nested.
		</p>
	</details>
	<?php
};

/* --------------------------------------------------------------------- */
/* Add / Edit form (?new=1 or ?edit=ID)                                  */
/* --------------------------------------------------------------------- */
$edit_id = isset( $_GET['edit'] ) ? (int) $_GET['edit'] : 0;
$is_new  = isset( $_GET['new'] );
if ( $is_new || $edit_id ) {
	$t = $edit_id ? MVO_Templates::get( $edit_id ) : null;
	$this->v_header( $edit_id ? 'Edit Template' : 'Add Template' );
	if ( $edit_id && ! $t ) {
		echo '<p>' . esc_html__( 'Template not found.', 'metaviz-outreach' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( $this->v_url( 'mvo-templates' ) ) . '">&larr; ' . esc_html__( 'Back to templates', 'metaviz-outreach' ) . '</a></p>';
		$this->v_footer();
		return;
	}

	// Optionally seed a brand-new template from a built-in default (?from=slug).
	$from    = isset( $_GET['from'] ) ? sanitize_key( wp_unslash( $_GET['from'] ) ) : '';
	$seed    = ( ! $edit_id && $from && isset( $defaults[ $from ] ) ) ? $defaults[ $from ] : null;
	$cur_name    = $t ? $t->name : ( $seed ? $seed['name'] . ' (custom)' : '' );
	$cur_cat     = $t ? $t->category : ( $from ? $from : 'generic' );
	$cur_subject = $t ? $t->subject : ( $seed ? $seed['subject'] : '' );
	$cur_body    = $t ? $t->body : ( $seed ? $seed['body'] : '' );
	$back        = $this->v_url( 'mvo-templates' );
	?>
	<div class="mvo-detail-head">
		<a class="button" href="<?php echo esc_url( $back ); ?>">&larr; <?php esc_html_e( 'Back', 'metaviz-outreach' ); ?></a>
	</div>

	<?php $render_help(); ?>

	<form method="post" class="mvo-panel mvo-tpl-form">
		<?php $this->nonce_field(); ?>
		<input type="hidden" name="mvo_action" value="save_template" />
		<input type="hidden" name="id" value="<?php echo $t ? (int) $t->id : 0; ?>" />

		<div class="mvo-panel-head">
			<span class="dashicons <?php echo $edit_id ? 'dashicons-edit' : 'dashicons-plus-alt'; ?>"></span>
			<h2><?php echo $edit_id ? esc_html__( 'Edit template', 'metaviz-outreach' ) : esc_html__( 'New template', 'metaviz-outreach' ); ?></h2>
		</div>

		<div class="mvo-field">
			<label for="name">Name <span class="mvo-req">*</span></label>
			<input name="name" id="name" value="<?php echo esc_attr( $cur_name ); ?>" placeholder="e.g. Agency outreach v2" required />
		</div>
		<div class="mvo-field">
			<label for="category">Category</label>
			<select name="category" id="category">
				<?php foreach ( $categories as $cat ) : ?>
					<option value="<?php echo esc_attr( $cat ); ?>" <?php selected( $cur_cat, $cat ); ?>><?php echo esc_html( $cat_label( $cat ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="mvo-field">
			<label for="subject">Subject <span class="mvo-req">*</span></label>
			<input name="subject" id="subject" class="mvo-mergeable" value="<?php echo esc_attr( $cur_subject ); ?>" placeholder="Quick question about {COMPANY_NAME}" required />
		</div>
		<div class="mvo-field">
			<label for="body">Body <span class="mvo-req">*</span></label>
			<textarea name="body" id="body" rows="11" class="mvo-mergeable" placeholder="Hi {CONTACT_NAME},&#10;&#10;Write your email here. Click a variable above to insert it." required><?php echo esc_textarea( $cur_body ); ?></textarea>
		</div>

		<div class="mvo-test-bar">
			<div class="mvo-field mvo-test-field">
				<label for="test_to">Send a test to</label>
				<input type="email" name="test_to" id="test_to" class="regular-text" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>" placeholder="you@example.com" />
			</div>
			<button type="submit" name="mvo_send_test" value="1" formnovalidate class="button mvo-test-btn">
				<span class="dashicons dashicons-email"></span> Send test email
			</button>
		</div>
		<p class="mvo-panel-hint">Sends the current subject &amp; body to this address, rendered with a sample contact's data — using your first active SMTP account. Saving is not required.</p>

		<p class="mvo-form-actions">
			<button class="button button-primary button-hero"><?php echo $edit_id ? esc_html__( 'Update template', 'metaviz-outreach' ) : esc_html__( 'Add template', 'metaviz-outreach' ); ?></button>
			<a class="button" href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Cancel', 'metaviz-outreach' ); ?></a>
		</p>
	</form>
	<?php
	$this->v_footer();
	return;
}

/* --------------------------------------------------------------------- */
/* Single template detail view (?view=ID)                                */
/* --------------------------------------------------------------------- */
$view_id = isset( $_GET['view'] ) ? (int) $_GET['view'] : 0;
if ( $view_id ) {
	$t = MVO_Templates::get( $view_id );
	$this->v_header( 'Template' );
	if ( ! $t ) {
		echo '<p>' . esc_html__( 'Template not found.', 'metaviz-outreach' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( $this->v_url( 'mvo-templates' ) ) . '">&larr; ' . esc_html__( 'Back to templates', 'metaviz-outreach' ) . '</a></p>';
		$this->v_footer();
		return;
	}
	?>
	<div class="mvo-detail-head">
		<a class="button" href="<?php echo esc_url( $this->v_url( 'mvo-templates' ) ); ?>">&larr; <?php esc_html_e( 'Back to templates', 'metaviz-outreach' ); ?></a>
		<span class="mvo-detail-spacer"></span>
		<a class="button button-primary" href="<?php echo esc_url( $this->v_url( 'mvo-templates', array( 'edit' => $t->id ) ) ); ?>"><span class="dashicons dashicons-edit"></span> <?php esc_html_e( 'Edit', 'metaviz-outreach' ); ?></a>
		<?php echo $this->v_action_link( 'mvo-templates', 'delete_template', array( 'id' => $t->id ), __( 'Delete', 'metaviz-outreach' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>

	<div class="mvo-panel" style="max-width:760px">
		<div class="mvo-panel-head">
			<span class="dashicons dashicons-media-text"></span>
			<h2><?php echo esc_html( $t->name ); ?></h2>
			<span class="mvo-cat-chip"><?php echo esc_html( $cat_label( $t->category ) ); ?></span>
		</div>
		<table class="mvo-detail-table">
			<tbody>
				<tr><th><?php esc_html_e( 'Category', 'metaviz-outreach' ); ?></th><td><?php echo esc_html( $cat_label( $t->category ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Subject', 'metaviz-outreach' ); ?></th><td><?php echo esc_html( $t->subject ); ?></td></tr>
			</tbody>
		</table>
		<div class="mvo-var-note">
			<strong><?php esc_html_e( 'Body', 'metaviz-outreach' ); ?></strong>
			<pre class="mvo-body-preview"><?php echo esc_html( $t->body ); ?></pre>
		</div>
	</div>
	<?php
	$this->v_footer();
	return;
}

/* --------------------------------------------------------------------- */
/* List view                                                             */
/* --------------------------------------------------------------------- */
$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$cat    = isset( $_GET['category'] ) ? sanitize_key( wp_unslash( $_GET['category'] ) ) : '';
$custom = MVO_Templates::all_custom();
if ( $search || $cat ) {
	$needle = strtolower( $search );
	$custom = array_values( array_filter(
		$custom,
		function ( $t ) use ( $needle, $cat ) {
			if ( $cat && $t->category !== $cat ) {
				return false;
			}
			if ( '' === $needle ) {
				return true;
			}
			return false !== strpos( strtolower( $t->name ), $needle )
				|| false !== strpos( strtolower( $t->subject ), $needle );
		}
	) );
}
$total = count( $custom );
$this->v_header( 'Templates' );
?>
<div class="mvo-list-top">
	<form method="get" class="mvo-filter">
		<input type="hidden" name="page" value="mvo-templates" />
		<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Search name / subject" />
		<select name="category">
			<option value="">All categories</option>
			<?php foreach ( $categories as $c ) : ?>
				<option value="<?php echo esc_attr( $c ); ?>" <?php selected( $cat, $c ); ?>><?php echo esc_html( $cat_label( $c ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<button class="button">Filter</button>
	</form>
	<a class="button button-primary" href="<?php echo esc_url( $this->v_url( 'mvo-templates', array( 'new' => 1 ) ) ); ?>"><span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e( 'Add Template', 'metaviz-outreach' ); ?></a>
</div>

<form method="post" id="mvo-templates-form">
	<?php $this->nonce_field(); ?>
	<input type="hidden" name="mvo_action" value="bulk_templates" />

	<div class="mvo-bulkbar">
		<select name="bulk_action">
			<option value=""><?php esc_html_e( 'Bulk actions', 'metaviz-outreach' ); ?></option>
			<option value="delete"><?php esc_html_e( 'Delete', 'metaviz-outreach' ); ?></option>
		</select>
		<button class="button" onclick="return confirm('Apply this action to the selected templates?')"><?php esc_html_e( 'Apply', 'metaviz-outreach' ); ?></button>
	</div>

	<table class="wp-list-table widefat fixed striped">
		<thead><tr>
			<td class="check-column"><input type="checkbox" class="mvo-check-all" title="Select all" /></td>
			<th>Name</th>
			<th style="width:150px">Category</th>
			<th>Subject</th>
			<th style="width:160px">Actions</th>
		</tr></thead>
		<tbody>
		<?php if ( ! $custom ) : ?>
			<tr><td colspan="5" class="mvo-empty">
				<?php if ( $search || $cat ) : ?>
					No templates match your filter. <a href="<?php echo esc_url( $this->v_url( 'mvo-templates' ) ); ?>">Clear</a>.
				<?php else : ?>
					No custom templates yet — <a href="<?php echo esc_url( $this->v_url( 'mvo-templates', array( 'new' => 1 ) ) ); ?>">add one</a> to override a default.
				<?php endif; ?>
			</td></tr>
		<?php else : ?>
			<?php foreach ( $custom as $t ) : ?>
				<tr>
					<th scope="row" class="check-column"><input type="checkbox" class="mvo-row-check" name="ids[]" value="<?php echo (int) $t->id; ?>" /></th>
					<td><a href="<?php echo esc_url( $this->v_url( 'mvo-templates', array( 'view' => $t->id ) ) ); ?>"><strong><?php echo esc_html( $t->name ); ?></strong></a></td>
					<td><span class="mvo-cat-chip"><?php echo esc_html( $cat_label( $t->category ) ); ?></span></td>
					<td><?php echo esc_html( $t->subject ); ?></td>
					<td>
						<a href="<?php echo esc_url( $this->v_url( 'mvo-templates', array( 'view' => $t->id ) ) ); ?>">View</a> |
						<a href="<?php echo esc_url( $this->v_url( 'mvo-templates', array( 'edit' => $t->id ) ) ); ?>">Edit</a> |
						<?php echo $this->v_action_link( 'mvo-templates', 'delete_template', array( 'id' => $t->id ), 'Delete', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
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
			<span class="displaying-num"><?php echo esc_html( sprintf( _n( '%s template', '%s templates', $total, 'metaviz-outreach' ), number_format_i18n( $total ) ) ); ?></span>
		</div>
	</div>
<?php endif; ?>

<details class="mvo-columns" style="margin-top:20px">
	<summary><span class="dashicons dashicons-media-text"></span> <?php esc_html_e( 'Default templates (built-in)', 'metaviz-outreach' ); ?></summary>
	<div class="mvo-columns-form">
		<p class="mvo-panel-hint"><?php esc_html_e( 'These ship with the plugin. Use "Customize" to create an editable copy that overrides the default for that category.', 'metaviz-outreach' ); ?></p>
		<table class="wp-list-table widefat fixed striped">
			<thead><tr><th style="width:150px">Category</th><th>Subject</th><th style="width:120px">Actions</th></tr></thead>
			<tbody>
			<?php foreach ( $defaults as $cat => $tpl ) : ?>
				<tr>
					<td><span class="mvo-cat-chip"><?php echo esc_html( $cat_label( $cat ) ); ?></span></td>
					<td><?php echo esc_html( $tpl['subject'] ); ?></td>
					<td><a href="<?php echo esc_url( $this->v_url( 'mvo-templates', array( 'new' => 1, 'from' => $cat ) ) ); ?>">Customize</a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</details>
<?php
$this->v_footer();
