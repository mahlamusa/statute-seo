<?php
/**
 * Personal data eraser for AI chat conversations.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

defined( 'ABSPATH' ) || exit;

/**
 * Deletes a user's AI chat conversations when WordPress erases their personal data.
 *
 * Registered on `wp_privacy_personal_data_erasers` next to the AI runs
 * eraser. Deletes {@see self::BATCH} conversations and their messages at a
 * time, and reports it is done when a batch was not full.
 *
 * @since 1.0.0
 */
class ChatPrivacyEraser {

    /**
     * Conversations deleted per batch.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const BATCH = 100;

    /**
     * Conversation repository.
     *
     * @since 1.0.0
     *
     * @var ConversationRepository
     */
    private ConversationRepository $conversations;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ConversationRepository $conversations Conversation repository.
     */
    public function __construct( ConversationRepository $conversations ) {
        $this->conversations = $conversations;
    }

    /**
     * Add this eraser to the registered erasers.
     *
     * @since 1.0.0
     *
     * @param array<string, array<string, mixed>> $erasers Registered erasers.
     *
     * @return array<string, array<string, mixed>> Erasers.
     */
    public function register( array $erasers ): array {
        $erasers['statute-seo-ai-chats'] = array(
            'eraser_friendly_name' => __( 'Statute SEO Content AI chats', 'statute-seo' ),
            'callback'             => array( $this, 'erase' ),
        );

        return $erasers;
    }

    /**
     * Erase one batch of the conversations of the user with an email address.
     *
     * WordPress also passes the page number, which is not needed because each
     * batch deletes the oldest conversations left.
     *
     * @since 1.0.0
     *
     * @param string $email Email address of the user.
     *
     * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool} Eraser response.
     */
    public function erase( string $email ): array {
        $user    = get_user_by( 'email', $email );
        $removed = $user ? $this->conversations->delete_for_user( (int) $user->ID, self::BATCH ) : 0;

        return array(
            'items_removed'  => $removed > 0,
            'items_retained' => false,
            'messages'       => array(),
            'done'           => $removed < self::BATCH,
        );
    }
}
