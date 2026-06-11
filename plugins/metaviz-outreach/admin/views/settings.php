<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** @var MVO_Admin $this */
$s   = MVO_Settings::all();
$log = MVO_Logger::all();

$this->v_header( 'Settings' );
?>
<form method="post">
	<?php $this->nonce_field(); ?>
	<input type="hidden" name="mvo_action" value="save_settings" />

	<h2>Generation</h2>
	<table class="form-table">
		<tr><th>Mode</th><td>
			<select name="generation_mode">
				<?php foreach ( array( 'hybrid' => 'Hybrid (recommended)', 'ai' => 'AI only', 'template' => 'Template only' ) as $k => $label ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['generation_mode'], $k ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</td></tr>
		<tr><th>AI enabled</th><td><label><input type="checkbox" name="ai_enabled" value="1" <?php checked( $s['ai_enabled'], 1 ); ?> /> Allow AI generation</label></td></tr>
		<tr><th>AI provider</th><td>
			<select name="ai_provider">
				<option value="openai" <?php selected( $s['ai_provider'], 'openai' ); ?>>OpenAI</option>
				<option value="anthropic" <?php selected( $s['ai_provider'], 'anthropic' ); ?>>Anthropic (Claude)</option>
			</select>
		</td></tr>
		<tr><th>OpenAI API key</th><td><input name="openai_api_key" type="password" class="regular-text" value="<?php echo esc_attr( $s['openai_api_key'] ); ?>" /></td></tr>
		<tr><th>OpenAI model</th><td><input name="openai_model" class="regular-text" value="<?php echo esc_attr( $s['openai_model'] ); ?>" /></td></tr>
		<tr><th>Anthropic API key</th><td><input name="anthropic_api_key" type="password" class="regular-text" value="<?php echo esc_attr( $s['anthropic_api_key'] ); ?>" /></td></tr>
		<tr><th>Anthropic model</th><td><input name="anthropic_model" class="regular-text" value="<?php echo esc_attr( $s['anthropic_model'] ); ?>" />
			<p class="description">Default <code>claude-haiku-4-5</code> (cost-efficient for bulk). <code>claude-opus-4-8</code> is the most capable.</p></td></tr>
	</table>

	<h2>Sender identity</h2>
	<table class="form-table">
		<tr><th>Sender name</th><td><input name="sender_name" class="regular-text" value="<?php echo esc_attr( $s['sender_name'] ); ?>" /></td></tr>
		<tr><th>Sender company</th><td><input name="sender_company" class="regular-text" value="<?php echo esc_attr( $s['sender_company'] ); ?>" /></td></tr>
		<tr><th>Reply-to</th><td><input name="reply_to" type="email" class="regular-text" value="<?php echo esc_attr( $s['reply_to'] ); ?>" /></td></tr>
	</table>

	<h2>Sending &amp; timing</h2>
	<table class="form-table">
		<tr><th>Delay between emails (seconds)</th><td><input name="send_delay_seconds" type="number" min="1" value="<?php echo (int) $s['send_delay_seconds']; ?>" />
			<p class="description">~60 keeps roughly one minute between consecutive sends.</p></td></tr>
		<tr><th>Randomize delay</th><td><label><input type="checkbox" name="send_randomize" value="1" <?php checked( $s['send_randomize'], 1 ); ?> /> Add ±20% jitter for a natural pattern</label></td></tr>
		<tr><th>Batch size per cron tick</th><td><input name="batch_size" type="number" min="1" value="<?php echo (int) $s['batch_size']; ?>" /></td></tr>
		<tr><th>Default daily cap (new accounts)</th><td><input name="default_daily_cap" type="number" min="1" value="<?php echo (int) $s['default_daily_cap']; ?>" /></td></tr>
	</table>

	<h2>Verification</h2>
	<table class="form-table">
		<tr><th>Verify on import</th><td><label><input type="checkbox" name="verify_on_import" value="1" <?php checked( $s['verify_on_import'], 1 ); ?> /> Verify imported addresses (in the background after import)</label></td></tr>
		<tr><th>Verify before sending</th><td><label><input type="checkbox" name="verify_before_send" value="1" <?php checked( $s['verify_before_send'], 1 ); ?> /> Verify each unverified contact right before its email is sent</label>
			<p class="description">Recommended: catches dead addresses at send time. Cost is hidden by the inter-send delay, so it won't slow sending.</p></td></tr>
		<tr><th>SMTP mailbox check</th><td><label><input type="checkbox" name="verify_smtp_check" value="1" <?php checked( $s['verify_smtp_check'], 1 ); ?> /> Attempt RCPT handshake (slower, may be blocked — keep OFF on local)</label></td></tr>
		<tr><th>Send to risky</th><td><label><input type="checkbox" name="send_risky" value="1" <?php checked( $s['send_risky'], 1 ); ?> /> Send to risky / catch-all addresses</label></td></tr>
	</table>

	<h2>White-label &amp; access</h2>
	<table class="form-table">
		<tr><th>Brand name</th><td><input name="brand_name" class="regular-text" value="<?php echo esc_attr( $s['brand_name'] ); ?>" />
			<p class="description">Shown in the sidebar and on the locked front-end page.</p></td></tr>
		<tr><th>Hide WordPress UI</th><td><label><input type="checkbox" name="whitelabel_admin" value="1" <?php checked( $s['whitelabel_admin'], 1 ); ?> /> Remove default WordPress menus, admin bar and footer (this tool only)</label>
			<p class="description">Default WP pages stay reachable by direct URL (e.g. <code>/wp-admin/plugins.php</code>) so you can never get locked out.</p></td></tr>
		<tr><th>Lock front-end</th><td><label><input type="checkbox" name="lock_frontend" value="1" <?php checked( $s['lock_frontend'], 1 ); ?> /> Show a "not accessible" page to logged-out visitors</label>
			<p class="description">Tracking pixels, click links and unsubscribe pages stay public so campaigns keep working.</p></td></tr>
		<tr><th>Front-end message</th><td><input name="frontend_message" class="large-text" value="<?php echo esc_attr( $s['frontend_message'] ); ?>" /></td></tr>
	</table>

	<?php submit_button( 'Save settings' ); ?>
</form>

<h2>Recent log</h2>
<p><?php echo $this->v_action_link( 'mvo-settings', 'clear_log', array(), 'Clear log' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
<table class="wp-list-table widefat fixed striped">
	<thead><tr><th style="width:180px">Time</th><th>Message</th></tr></thead>
	<tbody>
	<?php if ( ! $log ) : ?>
		<tr><td colspan="2">Log is empty.</td></tr>
	<?php else : ?>
		<?php foreach ( $log as $line ) : ?>
			<tr><td><?php echo esc_html( $line['time'] ); ?></td><td><?php echo esc_html( $line['msg'] ); ?></td></tr>
		<?php endforeach; ?>
	<?php endif; ?>
	</tbody>
</table>
<?php
$this->v_footer();
