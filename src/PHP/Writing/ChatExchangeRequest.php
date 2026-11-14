<?php
/**
 * Chat exchange request validator.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Utils\Sanitizer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Validates a chat exchange the drawer Chat tab saves: the user's message and the AI's reply.
 *
 * Both are kept as the text the Chat tab shows: the reply is model output,
 * so it is filtered like post content and then its entities are decoded
 * again, because the tab shows it as text and sanitizes it when it goes into
 * the editor. The message is kept as typed, so a question about markup such
 * as `<h2>` keeps it.
 *
 * @since 1.0.0
 */
class ChatExchangeRequest {

    /**
     * Longest user message kept, in characters; the Statute Cloud chat limit.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MESSAGE_MAX = 4000;

    /**
     * Longest reply kept, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const REPLY_MAX = 20000;

    /**
     * Longest conversation title, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const TITLE_MAX = 80;

    /**
     * Validate an exchange.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $params Request parameters: conversation_id, post_id, message, reply, run_id.
     *
     * @return array{conversation_id: int, post_id: int, title: string, message: string, reply: string, run_id: int}|WP_Error The clean exchange, or `invalid_chat` (400).
     */
    public function clean( array $params ): array|WP_Error {
        $message = isset( $params['message'] ) && is_string( $params['message'] ) ? trim( wp_check_invalid_utf8( $params['message'] ) ) : '';
        $reply   = isset( $params['reply'] ) && is_string( $params['reply'] ) ? trim( wp_specialchars_decode( wp_kses_post( Sanitizer::truncate( wp_check_invalid_utf8( $params['reply'] ), self::REPLY_MAX ) ), ENT_QUOTES ) ) : '';
        if ( '' === $message || '' === $reply ) {
            return new WP_Error( 'invalid_chat', __( 'There is no message and reply to save.', 'statute-seo' ), array( 'status' => 400 ) );
        }

        $conversation_id = $this->id( $params['conversation_id'] ?? 0 );
        $post_id         = $this->id( $params['post_id'] ?? 0 );
        if ( 0 === $conversation_id && 0 === $post_id ) {
            return new WP_Error( 'invalid_chat', __( 'Open a post to chat about it.', 'statute-seo' ), array( 'status' => 400 ) );
        }

        $message = Sanitizer::truncate( $message, self::MESSAGE_MAX );

        return array(
            'conversation_id' => $conversation_id,
            'post_id'         => $post_id,
            'title'           => Sanitizer::truncate_words( sanitize_text_field( $message ), self::TITLE_MAX ),
            'message'         => $message,
            'reply'           => $reply,
            'run_id'          => $this->id( $params['run_id'] ?? 0 ),
        );
    }

    /**
     * A row ID.
     *
     * @since 1.0.0
     *
     * @param mixed $value Raw value.
     *
     * @return int ID, or 0.
     */
    private function id( $value ): int {
        return is_numeric( $value ) ? max( 0, (int) $value ) : 0;
    }
}
