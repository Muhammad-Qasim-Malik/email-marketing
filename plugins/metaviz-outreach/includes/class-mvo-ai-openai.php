<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OpenAI Chat Completions provider.
 */
class MVO_AI_OpenAI implements MVO_AI_Provider_Interface {

	const ENDPOINT = 'https://api.openai.com/v1/chat/completions';

	/**
	 * {@inheritDoc}
	 */
	public function is_available() {
		$s = MVO_Settings::all();
		return ! empty( $s['ai_enabled'] ) && ! empty( $s['openai_api_key'] );
	}

	/**
	 * {@inheritDoc}
	 */
	public function generate( $contact, $website_context, $settings ) {
		$key = isset( $settings['openai_api_key'] ) ? $settings['openai_api_key'] : '';
		if ( ! $key ) {
			return null;
		}
		$model  = ! empty( $settings['openai_model'] ) ? $settings['openai_model'] : 'gpt-4o-mini';
		$prompt = MVO_AI_Provider::build_prompt( $contact, $website_context, $settings );

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 45,
				'headers' => array(
					'Authorization' => 'Bearer ' . $key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'       => $model,
						'messages'    => array(
							array( 'role' => 'user', 'content' => $prompt ),
						),
						'max_tokens'  => 600,
						'temperature' => 0.7,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			MVO_Logger::log( 'OpenAI error: ' . $response->get_error_message() );
			return null;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code ) {
			$msg = isset( $data['error']['message'] ) ? $data['error']['message'] : 'HTTP ' . $code;
			MVO_Logger::log( 'OpenAI API error: ' . $msg );
			return null;
		}
		$text = isset( $data['choices'][0]['message']['content'] ) ? $data['choices'][0]['message']['content'] : '';
		return MVO_AI_Provider::parse_json_email( $text );
	}
}
