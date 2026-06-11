<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var MVO_Admin $this */
$campaign_id = isset( $_GET['campaign'] ) ? (int) $_GET['campaign'] : 0;
$campaigns   = MVO_Campaign::all();

$this->v_header( 'Reports' );
?>
<form method="get" class="mvo-filter">
	<input type="hidden" name="page" value="mvo-reports" />
	<select name="campaign" onchange="this.form.submit()">
		<option value="0">— select a campaign —</option>
		<?php foreach ( $campaigns as $c ) : ?>
			<option value="<?php echo (int) $c->id; ?>" <?php selected( $campaign_id, $c->id ); ?>><?php echo esc_html( $c->name ); ?></option>
		<?php endforeach; ?>
	</select>
</form>

<?php if ( $campaign_id ) :
	$stats = MVO_Campaign::stats( $campaign_id );
	$sent  = (int) ( $stats['sent'] ?? 0 );
	$open_rate  = $sent ? round( (int) $stats['opened'] / $sent * 100, 1 ) : 0;
	$click_rate = $sent ? round( (int) $stats['clicked'] / $sent * 100, 1 ) : 0;
	$reply_rate = $sent ? round( (int) $stats['replied'] / $sent * 100, 1 ) : 0;
	?>
	<div class="mvo-cards">
		<div class="mvo-card"><span class="mvo-num"><?php echo (int) ( $stats['total'] ?? 0 ); ?></span><span class="mvo-label">Queued</span></div>
		<div class="mvo-card"><span class="mvo-num"><?php echo $sent; ?></span><span class="mvo-label">Sent</span></div>
		<div class="mvo-card"><span class="mvo-num"><?php echo (int) ( $stats['opened'] ?? 0 ); ?></span><span class="mvo-label">Opened (<?php echo esc_html( $open_rate ); ?>%)</span></div>
		<div class="mvo-card"><span class="mvo-num"><?php echo (int) ( $stats['clicked'] ?? 0 ); ?></span><span class="mvo-label">Clicked (<?php echo esc_html( $click_rate ); ?>%)</span></div>
		<div class="mvo-card"><span class="mvo-num"><?php echo (int) ( $stats['replied'] ?? 0 ); ?></span><span class="mvo-label">Replied (<?php echo esc_html( $reply_rate ); ?>%)</span></div>
		<div class="mvo-card"><span class="mvo-num"><?php echo (int) ( $stats['bounced'] ?? 0 ); ?></span><span class="mvo-label">Bounced</span></div>
		<div class="mvo-card"><span class="mvo-num"><?php echo (int) ( $stats['failed'] ?? 0 ); ?></span><span class="mvo-label">Failed</span></div>
		<div class="mvo-card"><span class="mvo-num"><?php echo (int) ( $stats['skipped'] ?? 0 ); ?></span><span class="mvo-label">Skipped</span></div>
	</div>

	<h2>Recipients</h2>
	<table class="wp-list-table widefat fixed striped">
		<thead><tr><th>Email</th><th>Step</th><th>Status</th><th>Opens</th><th>Clicks</th><th>Replied</th><th>Bounced</th><th>Sent at</th></tr></thead>
		<tbody>
		<?php foreach ( MVO_Campaign::recipients( $campaign_id ) as $r ) : ?>
			<tr>
				<td><?php echo esc_html( $r->email ); ?></td>
				<td><?php echo 0 === (int) $r->step_no ? 'Initial' : 'Follow-up ' . (int) $r->step_no; ?></td>
				<td><span class="mvo-badge mvo-<?php echo esc_attr( $r->status ); ?>"><?php echo esc_html( $r->status ); ?></span></td>
				<td><?php echo (int) $r->open_count; ?></td>
				<td><?php echo (int) $r->click_count; ?></td>
				<td><?php echo $r->replied ? 'yes' : ''; ?></td>
				<td><?php echo $r->bounced ? 'yes' : ''; ?></td>
				<td><?php echo esc_html( $r->sent_at ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>
<?php
$this->v_footer();
