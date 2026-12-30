<?php
/**
 * Google Gemini provider adapter.
 *
 * @package AICBIO
 */

namespace AICBIO\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Sends conversations to the Gemini generateContent API.
 */
final class GeminiProvider extends AbstractProvider {

	/**
	 * Provider ID.
	 */
	public function get_id(): string {
		return 'gemini';
	}

	/**
	 * Provider label.
	 */
	public function get_label(): string {
		return __( 'Google Gemini', 'chatquip' );
	}

	/**
	 * Admin description.
	 */
	public function get_description(): string {
		return __( 'Google’s Gemini models, accessed through the Gemini API.', 'chatquip' );
	}

	/**
	 * API key page.
	 */
	public function get_docs_url(): string {
		return 'https://aistudio.google.com/app/apikey';
	}

	/**
	 * Default model.
	 */
	public function get_default_model(): string {
		return 'gemini-3.8-flash';
	}

	/**
	 * Gemini endpoint, including the URL-encoded model.
	 */
	protected function endpoint(): string {
		$url = sprintf(
			'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
			rawurlencode( $this->get_model() )
		);

		return (string) apply_filters( 'aicbio_gemini_endpoint', $url, $this );
	}

	/**
	 * Gemini authenticates with the x-goog-api-key header.
	 *
	 * @return array<string, string>
	 */
	protected function auth_headers(): array {
		return array( 'x-goog-api-key' => $this->get_api_key() );
	}

	/**
	 * Build a generateContent request.
	 *
	 * @param array<int, array{role: string, content: string}> $messages Normalized conversation.
	 * @param array<string, mixed>                             $context  Context.
	 * @return array<string, mixed>
	 */
	protected function build_payload( array $messages, array $context ): array {
		$contents = array();

		foreach ( $messages as $message ) {
			$contents[] = array(
				'role'  => 'assistant' === $message['role'] ? 'model' : 'user',
				'parts' => array(
					array( 'text' => $message['content'] ),
				),
			);
		}

		$max_tokens = $this->max_output_tokens( $context );

		// Thinking tokens count toward maxOutputTokens. Leave enough room for
		// the lightweight connection test to produce a visible reply.
		if ( ! empty( $context['test'] ) ) {
			$max_tokens = max( 512, $max_tokens );
		}

		$generation_config = array(
			'maxOutputTokens' => $max_tokens,
		);

		// Gemini 3.6+ replaced thinkingBudget with thinkingLevel and ignores
		// temperature/topP/topK. Low effort keeps chat responses fast and cheap.
		if ( $this->supports_thinking_level() ) {
			/**
			 * Filter the Gemini thinking level (low, medium or high).
			 *
			 * @param string         $level    Thinking level.
			 * @param GeminiProvider $provider Provider instance.
			 */
			$level = (string) apply_filters( 'aicbio_gemini_thinking_level', 'low', $this );

			if ( in_array( $level, array( 'low', 'medium', 'high' ), true ) ) {
				$generation_config['thinkingConfig'] = array( 'thinkingLevel' => $level );
			}
		}

		return array(
			'systemInstruction' => array(
				'parts' => array(
					array( 'text' => $this->system_prompt( $context ) ),
				),
			),
			'contents'          => $contents,
			'generationConfig'  => $generation_config,
		);
	}

	/**
	 * Whether the selected model supports the thinkingLevel parameter.
	 */
	private function supports_thinking_level(): bool {
		return (bool) preg_match( '/^gemini-(?:3\.[6-9]|[4-9](?:[.-]|$))/', $this->get_model() );
	}

	/**
	 * Parse a generateContent response.
	 *
	 * @param array<string, mixed> $body Decoded response.
	 * @return array<string, mixed>|\WP_Error
	 */
	protected function parse_response( array $body ): array|\WP_Error {
		if ( ! empty( $body['promptFeedback']['blockReason'] ) ) {
			return new \WP_Error(
				'aicbio_gemini_blocked',
				__( 'The request was blocked by Gemini safety settings.', 'chatquip' )
			);
		}

		$parts = $body['candidates'][0]['content']['parts'] ?? null;

		if ( ! is_array( $parts ) ) {
			return new \WP_Error(
				'aicbio_gemini_invalid_response',
				__( 'Gemini returned an unexpected response. Please try again.', 'chatquip' )
			);
		}

		$text = '';

		foreach ( $parts as $part ) {
			if ( is_array( $part ) && isset( $part['text'] ) && is_string( $part['text'] ) && empty( $part['thought'] ) ) {
				$text .= $part['text'];
			}
		}

		$usage = isset( $body['usageMetadata'] ) && is_array( $body['usageMetadata'] )
			? $body['usageMetadata']
			: array();

		return array(
			'reply'         => trim( $text ),
			'model'         => (string) ( $body['modelVersion'] ?? $this->get_model() ),
			'finish_reason' => (string) ( $body['candidates'][0]['finishReason'] ?? '' ),
			'usage'         => array(
				'prompt_tokens'     => (int) ( $usage['promptTokenCount'] ?? 0 ),
				'completion_tokens' => (int) ( $usage['candidatesTokenCount'] ?? 0 ),
				'total_tokens'      => (int) ( $usage['totalTokenCount'] ?? 0 ),
			),
		);
	}
}
