<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var MVO_Admin $this */
$pending = $this->pending_import();

$this->v_header( 'Import Contacts' );

if ( $pending ) :
	$preview = MVO_Contacts::read_preview( $pending['path'], 5 );
	$header  = $preview['header'];
	$guess   = MVO_Contacts::guess_mapping( $header );
	$fields  = array(
		'email'    => 'Email *',
		'name'     => 'Name',
		'company'  => 'Company',
		'website'  => 'Website',
		'phone'    => 'Phone',
		'industry' => 'Industry',
	);
	?>
	<p>File: <strong><?php echo esc_html( $pending['name'] ); ?></strong> — match each field to a column from your CSV. We pre-selected the best guesses.</p>

	<form method="post">
		<?php $this->nonce_field(); ?>
		<input type="hidden" name="mvo_action" value="import_mapped" />
		<table class="form-table">
			<?php foreach ( $fields as $field => $label ) : ?>
				<tr>
					<th><label><?php echo esc_html( $label ); ?></label></th>
					<td>
						<select name="map[<?php echo esc_attr( $field ); ?>]">
							<option value="-1"><?php echo ( 'email' === $field ) ? '— select column —' : '— none —'; ?></option>
							<?php foreach ( $header as $i => $col ) : ?>
								<option value="<?php echo (int) $i; ?>" <?php selected( isset( $guess[ $field ] ) ? $guess[ $field ] : null, $i ); ?>>
									<?php echo esc_html( $col ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>

		<?php
		// Columns not auto-matched to a standard field → offer as custom fields.
		$used_cols = array();
		foreach ( $guess as $gi ) {
			if ( null !== $gi ) {
				$used_cols[] = (int) $gi;
			}
		}
		$extra_cols = array();
		foreach ( $header as $i => $col ) {
			if ( ! in_array( (int) $i, $used_cols, true ) ) {
				$extra_cols[ $i ] = $col;
			}
		}
		?>
		<h3>Extra columns &rarr; custom fields <span style="font-weight:400;color:#64748b;">(optional)</span></h3>
		<p class="description">Any column that isn't a standard field can be imported as a custom field. Give it a variable name and use it in templates as <code>{VARNAME}</code>. Leave blank to ignore.</p>
		<table class="wp-list-table widefat fixed striped" style="max-width:640px;">
			<thead><tr><th>CSV column</th><th>Import as variable</th></tr></thead>
			<tbody>
			<?php if ( ! $extra_cols ) : ?>
				<tr><td colspan="2">All columns matched standard fields — nothing extra.</td></tr>
			<?php else : ?>
				<?php foreach ( $extra_cols as $i => $col ) :
					$suggest = strtoupper( trim( preg_replace( '/[^A-Za-z0-9]+/', '_', $col ), '_' ) ); ?>
					<tr>
						<td><strong><?php echo esc_html( $col ); ?></strong></td>
						<td>
							<span style="color:#94a3b8;">{</span><input name="custom[<?php echo (int) $i; ?>]" value="<?php echo esc_attr( $suggest ); ?>" style="width:200px;" placeholder="(leave blank to skip)" /><span style="color:#94a3b8;">}</span>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>

		<h3>Preview (first <?php echo count( $preview['rows'] ); ?> rows)</h3>
		<table class="wp-list-table widefat fixed striped">
			<thead><tr>
				<?php foreach ( $header as $col ) : ?>
					<th><?php echo esc_html( $col ); ?></th>
				<?php endforeach; ?>
			</tr></thead>
			<tbody>
				<?php foreach ( $preview['rows'] as $row ) : ?>
					<tr>
						<?php foreach ( $header as $i => $col ) : ?>
							<td><?php echo esc_html( isset( $row[ $i ] ) ? $row[ $i ] : '' ); ?></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<p style="margin-top:16px;">
			<?php submit_button( 'Import contacts', 'primary', 'submit', false ); ?>
			&nbsp;
			<?php echo $this->v_action_link( 'mvo-import', 'cancel_import', array(), 'Cancel' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</p>
	</form>

<?php else : ?>

	<p>Upload a CSV with a header row. After uploading you can map each column to a contact field. Only <strong>Email</strong> is required.</p>
	<form method="post" enctype="multipart/form-data">
		<?php $this->nonce_field(); ?>
		<input type="hidden" name="mvo_action" value="upload_contacts" />
		<table class="form-table">
			<tr>
				<th><label for="csv">CSV file</label></th>
				<td><input type="file" name="csv" id="csv" accept=".csv" required /></td>
			</tr>
		</table>
		<?php submit_button( 'Upload & map columns' ); ?>
	</form>

	<h3>Sample CSV</h3>
	<p><a class="button" href="<?php echo esc_url( MVO_URL . 'admin/assets/sample-contacts.csv' ); ?>" download>Download sample CSV</a></p>
	<pre>email,name,company,website,phone,industry
jane@acmeagency.com,Jane Doe,Acme Agency,https://acmeagency.com,+1 555 0100,agency
info@citydental.com,City Dental,City Dental Clinic,https://citydental.com,+1 555 0133,medical
hello@bluefoxsaas.com,Sam Lee,BlueFox,https://bluefoxsaas.com,,saas</pre>

<?php endif; ?>
<?php
$this->v_footer();
