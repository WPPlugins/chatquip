<?php
/**
 * Chat provider contract.
 *
 * @package AICBIO
 */

namespace AICBIO\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Base class for AI/chat providers.
 *
 * Implementations are registered through the `aicbio_providers` filter,
 * which lets a separate plugin add an OpenAI, Gemini, or custom provider
 * without modifying this plugin.
 */
abstract class Chat_Provider {

	/**
	 * Unique machine-readable provider ID (lowercase, dashes/underscores).
	 */
	abstract public function get_id(): string;

	/**
	 * Human-readable provider label for the admin dropdown.
	 */
	abstract public function get_label(): string;

	/**
	 * Produce a reply for a conversation.
	 *
	 * @param array<int, array{role: string, content: string}> $messages Conversation, oldest first.
	 * @param array<string, mixed>                             $context  Optional context (settings, request data).
	 * @return Chat_Response|\WP_Error
	 */
	abstract public function respond( array $messages, array $context = array() ): Chat_Response|\WP_Error;
}
