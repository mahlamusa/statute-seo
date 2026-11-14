<?php
/**
 * Personal data exporter for AI chat conversations.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a user's AI chat conversations to the WordPress personal data export.
 *
 * Registered on `wp_privacy_personal_data_exporters` next to the AI runs
 * exporter. Exports in pages of {@see self::PER_PAGE} conversations, each
 * one item with its messages as a transcript.
 *
 * @since 1.0.0
 */
class ChatPrivacyExporter {

    /**
     * Conversations exported per page.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PER_PAGE = 5;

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
     * Add this exporter to the registered exporters.
     *
     * @since 1.0.0
     *
     * @param array<string, array<string, mixed>> $exporters Registered exporters.
     *
     * @return array<string, array<string, mixed>> Exporters.
     */
    public function register( array $exporters ): array {
        $exporters['statute-seo-ai-chats'] = array(
            'exporter_friendly_name' => __( 'Statute SEO Content AI chats', 'statute-seo' ),
            'callback'               => array( $this, 'export' ),
        );

        return $exporters;
    }

    /**
     * Export one page of the conversations of the user with an email address.
     *
     * @since 1.0.0
     *
     * @param string $email Email address of the user.
     * @param int    $page  Page number, from 1.
     *
     * @return array{data: array<int, array<string, mixed>>, done: bool} Export items and whether this was the last page.
     */
    public function export( string $email, int $page = 1 ): array {
        $user = get_user_by( 'email', $email );
        if ( ! $user ) {
            return array(
                'data' => array(),
                'done' => true,
            );
        }

        $conversations = $this->conversations->page_for_user( (int) $user->ID, $page, self::PER_PAGE );
        $items         = array();
        foreach ( $conversations as $conversation ) {
            $items[] = array(
                'group_id'    => 'statute-seo-ai-chats',
                'group_label' => __( 'Statute SEO Content AI chats', 'statute-seo' ),
                'item_id'     => 'statute-seo-ai-chat-' . $conversation['id'],
                'data'        => array(
                    array(
                        'name'  => __( 'Title', 'statute-seo' ),
                        'value' => $conversation['title'],
                    ),
                    array(
                        'name'  => __( 'Post ID', 'statute-seo' ),
                        'value' => (string) $conversation['post_id'],
                    ),
                    array(
                        'name'  => __( 'Started', 'statute-seo' ),
                        'value' => $conversation['created_at'],
                    ),
                    array(
                        'name'  => __( 'Last message', 'statute-seo' ),
                        'value' => $conversation['updated_at'],
                    ),
                    array(
                        'name'  => __( 'Messages', 'statute-seo' ),
                        'value' => $this->transcript( $this->conversations->messages( $conversation['id'], PHP_INT_MAX ) ),
                    ),
                ),
            );
        }

        return array(
            'data' => $items,
            'done' => count( $conversations ) < self::PER_PAGE,
        );
    }

    /**
     * The messages of a conversation as text.
     *
     * @since 1.0.0
     *
     * @param array<int, array{role: string, content: string, created_at: string}> $messages Messages, oldest first.
     *
     * @return string One paragraph per message: time, who wrote it, and the text.
     */
    private function transcript( array $messages ): string {
        $lines = array();
        foreach ( $messages as $message ) {
            $who     = 'user' === $message['role'] ? __( 'You', 'statute-seo' ) : __( 'AI', 'statute-seo' );
            $lines[] = $message['created_at'] . ' ' . $who . ': ' . $message['content'];
        }

        return implode( "\n\n", $lines );
    }
}
