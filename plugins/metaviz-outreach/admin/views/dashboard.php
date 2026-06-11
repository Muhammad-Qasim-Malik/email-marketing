<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var MVO_Admin $this */
global $wpdb;
$contacts   = MVO_Contacts::count();
$active      = MVO_Contacts::count( 'active' );
$unsub       = MVO_Contacts::count( 'unsubscribed' );
$bounced     = MVO_Contacts::count( 'bounced' );
$campaigns   = count( MVO_Campaign::all() );
$smtp        = MVO_SMTP_Pool::count();
$q           = $wpdb->prefix . 'mvo_queue';
$sent_total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $q WHERE status='sent'" );
$opened      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $q WHERE opened=1" );
$replied     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $q WHERE replied=1" );
$sent_today  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $q WHERE status='sent' AND sent_at >= %s", current_time( 'Y-m-d' ) . ' 00:00:00' ) );
$open_rate   = $sent_total ? round( $opened / $sent_total * 100, 1 ) : 0;

$this->v_header( 'Outreach Dashboard' );

if ( ! MVO_IMAP::available() ) {
	echo '<div class="notice notice-warning"><p><strong>Note:</strong> The PHP <code>imap</code> extension is not enabled on this server. Peer-to-peer warm-up and reply/bounce detection are disabled until it is installed. Email sending, AI/template generation and open/click tracking still work.</p></div>';
}
?>
<div class="mvo-cards">
	<div class="mvo-card"><span class="mvo-num"><?php echo (int) $contacts; ?></span><span class="mvo-label">Contacts</span></div>
	<div class="mvo-card"><span class="mvo-num"><?php echo (int) $active; ?></span><span class="mvo-label">Active</span></div>
	<div class="mvo-card"><span class="mvo-num"><?php echo (int) $unsub; ?></span><span class="mvo-label">Unsubscribed</span></div>
	<div class="mvo-card"><span class="mvo-num"><?php echo (int) $bounced; ?></span><span class="mvo-label">Bounced</span></div>
	<div class="mvo-card"><span class="mvo-num"><?php echo (int) $campaigns; ?></span><span class="mvo-label">Campaigns</span></div>
	<div class="mvo-card"><span class="mvo-num"><?php echo (int) $smtp; ?></span><span class="mvo-label">SMTP Accounts</span></div>
	<div class="mvo-card"><span class="mvo-num"><?php echo (int) $sent_today; ?></span><span class="mvo-label">Sent Today</span></div>
	<div class="mvo-card"><span class="mvo-num"><?php echo (int) $sent_total; ?></span><span class="mvo-label">Sent Total</span></div>
	<div class="mvo-card"><span class="mvo-num"><?php echo esc_html( $open_rate ); ?>%</span><span class="mvo-label">Open Rate</span></div>
	<div class="mvo-card"><span class="mvo-num"><?php echo (int) $replied; ?></span><span class="mvo-label">Replies</span></div>
</div>

<h2>Getting started</h2>
<ol class="mvo-steps">
	<li><a href="<?php echo esc_url( $this->v_url( 'mvo-settings' ) ); ?>">Settings</a> — choose generation mode (AI / Template / Hybrid), sender identity, AI keys, and timing.</li>
	<li><a href="<?php echo esc_url( $this->v_url( 'mvo-smtp' ) ); ?>">SMTP Accounts</a> — add or CSV-import your sending mailboxes (with IMAP for warm-up).</li>
	<li><a href="<?php echo esc_url( $this->v_url( 'mvo-import' ) ); ?>">Import</a> — upload your contacts CSV.</li>
	<li><a href="<?php echo esc_url( $this->v_url( 'mvo-campaigns' ) ); ?>">Campaigns</a> — create a campaign with follow-ups and start sending.</li>
</ol>
<?php
$this->v_footer();
