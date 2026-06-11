<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interface for AI providers + factory.
 */
interface MVO_AI_Provider_Interface {
	/**
	 * Whether the provider is configured and usable.
	 *
	 * @return bool
	 */
	public function is_available();

	/**
	 * Generate a personalized email.
	 *
	 * @param object $contact         Contact row.
	 * @param string $website_context Website text for context (may be empty).
	 * @param array  $settings        Settings array.
	 * @return array|null { subject, body } or null on failure.
	 */
	public function generate( $contact, $website_context, $settings );
}

/**
 * Factory + shared prompt helpers for AI providers.
 */
class MVO_AI_Provider {

	/**
	 * Build the active provider based on settings.
	 *
	 * @param array $settings Settings.
	 * @return MVO_AI_Provider_Interface
	 */
	public static function make( $settings ) {
		$provider = isset( $settings['ai_provider'] ) ? $settings['ai_provider'] : 'openai';
		if ( 'anthropic' === $provider ) {
			return new MVO_AI_Anthropic();
		}
		return new MVO_AI_OpenAI();
	}

	/**
	 * Build the shared prompt for any provider.
	 *
	 * @param object $contact         Contact row.
	 * @param string $website_context Website text.
	 * @param array  $settings        Settings.
	 * @return string
	 */
	public static function build_prompt( $contact, $website_context, $settings ) {
		$sender_name    = isset( $settings['sender_name'] ) ? $settings['sender_name'] : '';
		$sender_company = isset( $settings['sender_company'] ) ? $settings['sender_company'] : '';
		$company        = $contact->company ? $contact->company : 'the company';
		$name           = $contact->name ? $contact->name : 'there';
		$context        = $website_context ? "\n\nWebsite content (for reference):\n" . substr( $website_context, 0, 2500 ) : '';

		return "You are an expert cold-outreach copywriter for {$sender_company}. "
			. "Write a short, personalized B2B outreach email.\n\n"
			. "Recipient name: {$name}\n"
			. "Recipient company: {$company}\n"
			. "Recipient website: {$contact->website}\n"
			. "Recipient industry: {$contact->industry}\n"
			. "Sender name: {$sender_name}\n"
			. "Sender company: {$sender_company}{$context}\n\n"
			. "Requirements:\n"
			. "- Reference a specific, plausible opportunity for their business.\n"
			. "- Keep it under 130 words, friendly and non-salesy.\n"
			. "- End with a soft call to action and sign off as {$sender_name}.\n"
			. "- Return ONLY valid JSON: {\"subject\": \"...\", \"body\": \"...\"} with no extra text.";
	}

	/**
	 * Extract {subject, body} from a raw model text response.
	 *
	 * @param string $text Raw model output.
	 * @return array|null
	 */
	public static function parse_json_email( $text ) {
		$text = trim( (string) $text );
		// Strip code fences if present.
		$text = preg_replace( '/^```(?:json)?\s*|\s*```$/m', '', $text );
		// Find the first {...} block.
		if ( preg_match( '/\{.*\}/s', $text, $m ) ) {
			$data = json_decode( $m[0], true );
			if ( is_array( $data ) && ! empty( $data['subject'] ) && ! empty( $data['body'] ) ) {
				return array(
					'subject' => sanitize_text_field( $data['subject'] ),
					'body'    => wp_kses_post( $data['body'] ),
				);
			}
		}
		return null;
	}
}
