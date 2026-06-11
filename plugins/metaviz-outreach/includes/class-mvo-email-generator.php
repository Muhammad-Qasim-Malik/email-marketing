<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides how to produce an email for a contact: AI, Template, or Hybrid.
 */
class MVO_Email_Generator {

	/**
	 * Generate {subject, body} for a contact under a given campaign mode.
	 *
	 * @param object $contact       Contact row.
	 * @param string $campaign_mode Campaign mode override (ai|template|hybrid|inherit) or ''.
	 * @param array  $step          Optional follow-up step (mode, template_id, subject_override).
	 * @return array { subject, body, method }
	 */
	public static function generate( $contact, $campaign_mode = '', $step = array() ) {
		$settings = MVO_Settings::all();
		$mode     = $campaign_mode ? $campaign_mode : $settings['generation_mode'];

		// Follow-up step may override the mode.
		if ( ! empty( $step['mode'] ) && 'inherit' !== $step['mode'] ) {
			$mode = $step['mode'];
		}

		$result = null;
		$method = 'template';

		if ( 'ai' === $mode || 'hybrid' === $mode ) {
			$provider = MVO_AI_Provider::make( $settings );
			if ( $provider->is_available() ) {
				$context = '';
				if ( ! empty( $contact->website ) ) {
					$context = MVO_Website_Scanner::get_text( $contact->website );
				}
				$result = $provider->generate( $contact, $context, $settings );
				if ( $result ) {
					$method = 'ai';
				}
			}
			// In pure AI mode, log if it failed; hybrid silently falls back.
			if ( ! $result && 'ai' === $mode ) {
				MVO_Logger::log( 'AI generation failed for contact #' . $contact->id . ' (mode=ai); using template fallback.' );
			}
		}

		// Template path (also the fallback for hybrid/ai).
		if ( ! $result ) {
			$result = self::template_email( $contact, $settings, $step );
			$method = 'template';
		}

		// Follow-up subject override.
		if ( ! empty( $step['subject_override'] ) ) {
			$result['subject'] = MVO_Templates::render( $step['subject_override'], $contact, $settings );
		}

		$result['method'] = $method;
		return $result;
	}

	/**
	 * Build a template-based email.
	 *
	 * @param object $contact  Contact row.
	 * @param array  $settings Settings.
	 * @param array  $step     Optional follow-up step.
	 * @return array { subject, body }
	 */
	protected static function template_email( $contact, $settings, $step = array() ) {
		// Explicit template chosen on the step?
		if ( ! empty( $step['template_id'] ) ) {
			$tpl = MVO_Templates::get( (int) $step['template_id'] );
			if ( $tpl ) {
				return array(
					'subject' => MVO_Templates::render( $tpl->subject, $contact, $settings ),
					'body'    => MVO_Templates::render( $tpl->body, $contact, $settings ),
				);
			}
		}
		$industry = MVO_Industry_Detector::detect( $contact );
		$category = MVO_Industry_Detector::template_category( $industry );
		$tpl      = MVO_Templates::for_category( $category );
		return array(
			'subject' => MVO_Templates::render( $tpl['subject'], $contact, $settings ),
			'body'    => MVO_Templates::render( $tpl['body'], $contact, $settings ),
		);
	}
}
