<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Anthropic Claude (Messages API) provider.
 */
class MVO_AI_Anthropic implements MVO_AI_Provider_Interface {

	const ENDPOINT = 'https://api.anthropic.com/v1/messages';
	const VERSION  = '2023-06-01';

	/**
	 * {@inheritDoc}
	 */
	public function is_available() {
		$s = MVO_Settings::all();
		return ! empty( $s['ai_enabled'] ) && ! empty( $s['anthropic_api_key'] );
	}

	/**
	 * {@inheritDoc}
	 */
	public function generate( $contact, $website_context, $settings ) {
		$key = isset( $settings['anthropic_api_key'] ) ? $settings['anthropic_api_key'] : '';
		if ( ! $key ) {
			return null;
		}
		$model  = ! empty( $settings['anthropic_model'] ) ? $settings['anthropic_model'] : 'claude-haiku-4-5';
		$prompt = MVO_AI_Provider::build_prompt( $contact, $website_context, $settings );

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 45,
				'headers' => array(
					'x-api-key'         => $key,
					'anthropic-version' => self::VERSION,
					'content-type'      => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'      => $model,
						'max_tokens' => 600,
						'messages'   => array(
							array( 'role' => 'user', 'content' => $prompt ),
						),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			MVO_Logger::log( 'Anthropic error: ' . $response->get_error_message() );
			return null;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code ) {
			$msg = isset( $data['error']['message'] ) ? $data['error']['message'] : 'HTTP ' . $code;
			MVO_Logger::log( 'Anthropic API error: ' . $msg );
			return null;
		}
		// Messages API returns content as an array of blocks; concatenate text blocks.
		$text = '';
		if ( ! empty( $data['content'] ) && is_array( $data['content'] ) ) {
			foreach ( $data['content'] as $block ) {
				if ( isset( $block['type'] ) && 'text' === $block['type'] && isset( $block['text'] ) ) {
					$text .= $block['text'];
				}
			}
		}
		return MVO_AI_Provider::parse_json_email( $text );
	}
}
