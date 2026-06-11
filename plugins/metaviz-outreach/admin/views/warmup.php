<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var MVO_Admin $this */
$s        = MVO_Settings::all();
$activity = MVO_Warmup_Engine::recent_activity( 60 );

$this->v_header( 'Warm-up' );

if ( ! MVO_IMAP::available() ) {
	echo '<div class="notice notice-warning"><p>The PHP <code>imap</code> extension is not enabled, so spam-rescue and replies cannot run. Warm-up emails can still be sent, but the receiving side (inbox move + reply) needs IMAP.</p></div>';
}
?>
<p>Peer-to-peer warm-up: accounts with warm-up enabled email each other, the receiver rescues the message from spam (via IMAP) and replies to a percentage — building sender reputation gradually.</p>

<form method="post">
	<?php $this->nonce_field(); ?>
	<input type="hidden" name="mvo_action" value="save_warmup" />
	<table class="form-table">
		<tr><th>Warm-up engine</th><td><label><input type="checkbox" name="warmup_enabled" value="1" <?php checked( $s['warmup_enabled'], 1 ); ?> /> Globally enable warm-up cron</label></td></tr>
		<tr><th>Spam rescue</th><td><label><input type="checkbox" name="warmup_spam_rescue" value="1" <?php checked( $s['warmup_spam_rescue'], 1 ); ?> /> Move warm-up mail from Spam/Junk to Inbox &amp; mark important</label></td></tr>
		<tr><th>Ramp start / day</th><td><input type="number" name="warmup_default_start" value="<?php echo (int) $s['warmup_default_start']; ?>" /></td></tr>
		<tr><th>Ramp step / day</th><td><input type="number" name="warmup_default_step" value="<?php echo (int) $s['warmup_default_step']; ?>" /></td></tr>
		<tr><th>Ramp target / day</th><td><input type="number" name="warmup_default_target" value="<?php echo (int) $s['warmup_default_target']; ?>" /></td></tr>
		<tr><th>Reply rate (%)</th><td><input type="number" name="warmup_reply_rate" value="<?php echo (int) $s['warmup_reply_rate']; ?>" min="0" max="100" /></td></tr>
	</table>
	<?php submit_button( 'Save warm-up settings' ); ?>
</form>

<h2>Recent warm-up activity</h2>
<table class="wp-list-table widefat fixed striped">
	<thead><tr><th>When</th><th>From acct</th><th>To acct</th><th>Status</th></tr></thead>
	<tbody>
	<?php if ( ! $activity ) : ?>
		<tr><td colspan="4">No warm-up activity yet.</td></tr>
	<?php else : ?>
		<?php foreach ( $activity as $row ) : ?>
			<tr>
				<td><?php echo esc_html( $row->created_at ); ?></td>
				<td>#<?php echo (int) $row->from_account_id; ?></td>
				<td>#<?php echo (int) $row->to_account_id; ?></td>
				<td><span class="mvo-badge"><?php echo esc_html( $row->status ); ?></span></td>
			</tr>
		<?php endforeach; ?>
	<?php endif; ?>
	</tbody>
</table>
<?php
$this->v_footer();
