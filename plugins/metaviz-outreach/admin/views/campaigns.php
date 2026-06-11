<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var MVO_Admin $this */

/* --------------------------------------------------------------------- */
/* Create / Edit form (?new=1 or ?edit=ID)                               */
/* --------------------------------------------------------------------- */
$edit_id = isset( $_GET['edit'] ) ? (int) $_GET['edit'] : 0;
$is_new  = isset( $_GET['new'] );
if ( $is_new || $edit_id ) {
	$c = $edit_id ? MVO_Campaign::get( $edit_id ) : null;
	$this->v_header( $edit_id ? 'Edit Campaign' : 'New Campaign' );
	if ( $edit_id && ! $c ) {
		echo '<p>' . esc_html__( 'Campaign not found.', 'metaviz-outreach' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( $this->v_url( 'mvo-campaigns' ) ) . '">&larr; ' . esc_html__( 'Back to campaigns', 'metaviz-outreach' ) . '</a></p>';
		$this->v_footer();
		return;
	}

	$templates = MVO_Templates::all_custom();
	$cur_name  = $c ? $c->name : '';
	$cur_mode  = $c ? $c->mode : 'hybrid';
	$cur_tpl   = $c ? (int) $c->template_id : 0;

	// Follow-up rows to pre-fill: existing steps when editing, else sensible defaults.
	$step_rows = array();
	if ( $edit_id ) {
		foreach ( MVO_Campaign::followup_steps( $edit_id ) as $s ) {
			$step_rows[] = array( 'delay' => (int) $s->delay_days, 'mode' => $s->mode, 'tpl' => (int) $s->template_id, 'subj' => $s->subject_override );
		}
	}
	if ( ! $step_rows ) {
		foreach ( array( 2, 4, 7, 14 ) as $d ) {
			$step_rows[] = array( 'delay' => $d, 'mode' => 'inherit', 'tpl' => 0, 'subj' => '' );
		}
	}
	?>
	<div class="mvo-detail-head">
		<a class="button" href="<?php echo esc_url( $this->v_url( 'mvo-campaigns' ) ); ?>">&larr; <?php esc_html_e( 'Back to campaigns', 'metaviz-outreach' ); ?></a>
	</div>

	<form method="post" class="mvo-panel mvo-contact-form">
		<?php $this->nonce_field(); ?>
		<input type="hidden" name="mvo_action" value="create_campaign" />
		<input type="hidden" name="id" value="<?php echo (int) $edit_id; ?>" />

		<div class="mvo-panel-head">
			<span class="dashicons dashicons-megaphone"></span>
			<h2><?php echo $edit_id ? esc_html__( 'Edit campaign', 'metaviz-outreach' ) : esc_html__( 'Campaign details', 'metaviz-outreach' ); ?></h2>
		</div>

		<div class="mvo-field">
			<label for="name"><?php esc_html_e( 'Name', 'metaviz-outreach' ); ?> <span class="mvo-req">*</span></label>
			<input name="name" id="name" value="<?php echo esc_attr( $cur_name ); ?>" placeholder="e.g. June Agency Outreach" required />
		</div>
		<div class="mvo-field">
			<label for="mode"><?php esc_html_e( 'Generation mode', 'metaviz-outreach' ); ?></label>
			<select name="mode" id="mode">
				<option value="hybrid" <?php selected( $cur_mode, 'hybrid' ); ?>><?php esc_html_e( 'Hybrid (AI if available, else template)', 'metaviz-outreach' ); ?></option>
				<option value="ai" <?php selected( $cur_mode, 'ai' ); ?>><?php esc_html_e( 'AI only', 'metaviz-outreach' ); ?></option>
				<option value="template" <?php selected( $cur_mode, 'template' ); ?>><?php esc_html_e( 'Template only', 'metaviz-outreach' ); ?></option>
			</select>
		</div>
		<div class="mvo-field">
			<label for="template_id"><?php esc_html_e( 'Template (initial email)', 'metaviz-outreach' ); ?></label>
			<select name="template_id" id="template_id">
				<option value="0"><?php esc_html_e( '— Auto by industry —', 'metaviz-outreach' ); ?></option>
				<?php foreach ( $templates as $t ) : ?>
					<option value="<?php echo (int) $t->id; ?>" <?php selected( $cur_tpl, (int) $t->id ); ?>><?php echo esc_html( $t->name ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="description">
				<?php esc_html_e( 'Used in Template / Hybrid mode. "Auto by industry" picks the best matching template per contact.', 'metaviz-outreach' ); ?>
				<?php if ( ! $templates ) : ?>
					<?php
					printf(
						/* translators: %s: link to templates page */
						' ' . esc_html__( 'No custom templates yet — %s.', 'metaviz-outreach' ),
						'<a href="' . esc_url( $this->v_url( 'mvo-templates', array( 'new' => 1 ) ) ) . '">' . esc_html__( 'create one', 'metaviz-outreach' ) . '</a>'
					);
					?>
				<?php endif; ?>
			</p>
		</div>

		<?php if ( ! $edit_id ) : ?>
			<div class="mvo-field">
				<label for="filter_industry"><?php esc_html_e( 'Filter by industry', 'metaviz-outreach' ); ?></label>
				<input name="filter_industry" id="filter_industry" value="" placeholder="<?php esc_attr_e( '(optional, e.g. agency)', 'metaviz-outreach' ); ?>" />
				<p class="description"><?php esc_html_e( 'Leave empty to include all active, sendable contacts.', 'metaviz-outreach' ); ?></p>
			</div>
		<?php endif; ?>

		<div class="mvo-subhead">
			<span class="dashicons dashicons-controls-repeat"></span>
			<strong><?php esc_html_e( 'Follow-up sequence', 'metaviz-outreach' ); ?></strong>
		</div>
		<p class="mvo-panel-hint"><?php esc_html_e( 'Sent only if the contact has not replied / unsubscribed / bounced. Days are counted from the previous email. Clear a delay to skip that step.', 'metaviz-outreach' ); ?></p>
		<table class="widefat striped" id="mvo-followups">
			<thead><tr>
				<th style="width:110px"><?php esc_html_e( 'Delay (days)', 'metaviz-outreach' ); ?></th>
				<th style="width:170px"><?php esc_html_e( 'Mode', 'metaviz-outreach' ); ?></th>
				<th><?php esc_html_e( 'Template (optional)', 'metaviz-outreach' ); ?></th>
				<th><?php esc_html_e( 'Subject override (optional)', 'metaviz-outreach' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $step_rows as $r ) : ?>
				<tr>
					<td><input type="number" name="delay_days[]" value="<?php echo esc_attr( $r['delay'] ); ?>" min="1" /></td>
					<td>
						<select name="step_mode[]">
							<option value="inherit" <?php selected( $r['mode'], 'inherit' ); ?>><?php esc_html_e( 'Inherit campaign', 'metaviz-outreach' ); ?></option>
							<option value="template" <?php selected( $r['mode'], 'template' ); ?>><?php esc_html_e( 'Template', 'metaviz-outreach' ); ?></option>
							<option value="ai" <?php selected( $r['mode'], 'ai' ); ?>><?php esc_html_e( 'AI', 'metaviz-outreach' ); ?></option>
						</select>
					</td>
					<td>
						<select name="step_template[]">
							<option value="0"><?php esc_html_e( '— auto —', 'metaviz-outreach' ); ?></option>
							<?php foreach ( $templates as $t ) : ?>
								<option value="<?php echo (int) $t->id; ?>" <?php selected( $r['tpl'], (int) $t->id ); ?>><?php echo esc_html( $t->name ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
					<td><input name="step_subject[]" value="<?php echo esc_attr( $r['subj'] ); ?>" placeholder="<?php esc_attr_e( '(optional)', 'metaviz-outreach' ); ?>" /></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<div class="mvo-form-actions">
			<button class="button button-primary"><?php echo $edit_id ? esc_html__( 'Save changes', 'metaviz-outreach' ) : esc_html__( 'Create & start campaign', 'metaviz-outreach' ); ?></button>
			<a class="button" href="<?php echo esc_url( $this->v_url( 'mvo-campaigns' ) ); ?>"><?php esc_html_e( 'Cancel', 'metaviz-outreach' ); ?></a>
		</div>
	</form>
	<?php
	$this->v_footer();
	return;
}

/* --------------------------------------------------------------------- */
/* List view                                                             */
/* --------------------------------------------------------------------- */
$campaigns = MVO_Campaign::all();

$this->v_header( 'Campaigns' );
?>
<div class="mvo-list-top">
	<span class="mvo-detail-spacer"></span>
	<a class="button button-primary" href="<?php echo esc_url( $this->v_url( 'mvo-campaigns', array( 'new' => 1 ) ) ); ?>"><span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e( 'Add campaign', 'metaviz-outreach' ); ?></a>
</div>

<form method="post" id="mvo-campaigns-form">
	<?php $this->nonce_field(); ?>
	<input type="hidden" name="mvo_action" value="bulk_campaigns" />

	<div class="mvo-bulkbar">
		<select name="bulk_action">
			<option value=""><?php esc_html_e( 'Bulk actions', 'metaviz-outreach' ); ?></option>
			<option value="resume"><?php esc_html_e( 'Resume', 'metaviz-outreach' ); ?></option>
			<option value="pause"><?php esc_html_e( 'Pause', 'metaviz-outreach' ); ?></option>
			<option value="delete"><?php esc_html_e( 'Delete', 'metaviz-outreach' ); ?></option>
		</select>
		<button class="button" onclick="return confirm('Apply this action to the selected campaigns?')"><?php esc_html_e( 'Apply', 'metaviz-outreach' ); ?></button>
	</div>

	<table class="wp-list-table widefat fixed striped">
		<thead><tr>
			<td class="check-column"><input type="checkbox" class="mvo-check-all" title="Select all" /></td>
			<th><?php esc_html_e( 'Name', 'metaviz-outreach' ); ?></th>
			<th><?php esc_html_e( 'Mode', 'metaviz-outreach' ); ?></th>
			<th><?php esc_html_e( 'Status', 'metaviz-outreach' ); ?></th>
			<th><?php esc_html_e( 'Progress', 'metaviz-outreach' ); ?></th>
			<th><?php esc_html_e( 'Failed', 'metaviz-outreach' ); ?></th>
			<th><?php esc_html_e( 'Actions', 'metaviz-outreach' ); ?></th>
		</tr></thead>
		<tbody>
		<?php if ( ! $campaigns ) : ?>
			<tr><td colspan="7">No campaigns yet — click <strong>Add campaign</strong> to create one.</td></tr>
		<?php else : ?>
			<?php foreach ( $campaigns as $c ) :
				$pct = $c->total > 0 ? round( $c->sent / $c->total * 100 ) : 0; ?>
				<tr>
					<th scope="row" class="check-column"><input type="checkbox" class="mvo-row-check" name="ids[]" value="<?php echo (int) $c->id; ?>" /></th>
					<td><strong><a href="<?php echo esc_url( $this->v_url( 'mvo-campaigns', array( 'edit' => $c->id ) ) ); ?>"><?php echo esc_html( $c->name ); ?></a></strong></td>
					<td><?php echo esc_html( ucfirst( $c->mode ) ); ?></td>
					<td><span class="mvo-badge mvo-<?php echo esc_attr( $c->status ); ?>"><?php echo esc_html( $c->status ); ?></span></td>
					<td>
						<?php echo (int) $c->sent . ' / ' . (int) $c->total; ?>
						<span style="color:#94a3b8">(<?php echo (int) $pct; ?>%)</span>
					</td>
					<td><?php echo (int) $c->failed; ?></td>
					<td>
						<a href="<?php echo esc_url( $this->v_url( 'mvo-campaigns', array( 'edit' => $c->id ) ) ); ?>"><?php esc_html_e( 'Edit', 'metaviz-outreach' ); ?></a>
						| <a href="<?php echo esc_url( $this->v_url( 'mvo-reports', array( 'campaign' => $c->id ) ) ); ?>"><?php esc_html_e( 'Report', 'metaviz-outreach' ); ?></a>
						<?php if ( 'running' === $c->status ) : ?>
							| <?php echo $this->v_action_link( 'mvo-campaigns', 'campaign_status', array( 'id' => $c->id, 'status' => 'paused' ), __( 'Pause', 'metaviz-outreach' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php elseif ( in_array( $c->status, array( 'paused', 'draft' ), true ) ) : ?>
							| <?php echo $this->v_action_link( 'mvo-campaigns', 'campaign_status', array( 'id' => $c->id, 'status' => 'running' ), __( 'Resume', 'metaviz-outreach' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php endif; ?>
						| <?php echo $this->v_action_link( 'mvo-campaigns', 'delete_campaign', array( 'id' => $c->id ), __( 'Delete', 'metaviz-outreach' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</td>
				</tr>
			<?php endforeach; ?>
		<?php endif; ?>
		</tbody>
	</table>
</form>
<?php
$this->v_footer();
