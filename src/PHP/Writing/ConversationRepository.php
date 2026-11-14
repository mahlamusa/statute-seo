<?php
/**
 * AI chat conversation repository.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the AI chat conversations and messages tables.
 *
 * A conversation belongs to one user and one post. Every read that takes a
 * conversation ID also takes the user ID, so a user only ever reaches their
 * own conversations. Messages are saved in pairs: the user's message and the
 * AI's reply, after the reply has finished.
 *
 * @since 1.0.0
 */
class ConversationRepository {

    /**
     * Most conversations listed for a post.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const LIST_MAX = 50;

    /**
     * Most messages read for a conversation, the newest kept.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MESSAGES_MAX = 500;

    /**
     * Save a user message and the AI reply to it.
     *
     * Starts a conversation for the post when `conversation_id` is 0, titled
     * after the message.
     *
     * @since 1.0.0
     *
     * @param int                                                                                                   $user_id  User.
     * @param array{conversation_id: int, post_id: int, title: string, message: string, reply: string, run_id: int} $exchange Clean exchange from {@see ChatExchangeRequest::clean()}.
     *
     * @return array<string, mixed>|null The conversation, or null when it is not the user's or could not be saved.
     */
    public function save_exchange( int $user_id, array $exchange ): ?array {
        global $wpdb;

        $now = gmdate( 'Y-m-d H:i:s' );
        $id  = $exchange['conversation_id'];
        if ( 0 === $id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; written, never cached.
            $inserted = $wpdb->insert(
                Database::get_ai_conversations_table(),
                array(
                    'user_id'    => $user_id,
                    'post_id'    => $exchange['post_id'],
                    'title'      => $exchange['title'],
                    'created_at' => $now,
                    'updated_at' => $now,
                )
            );
            if ( false === $inserted ) {
                return null;
            }
            $id = (int) $wpdb->insert_id;
        } elseif ( null === $this->find( $user_id, $id ) ) {
            return null;
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; written, never cached.
            $wpdb->update( Database::get_ai_conversations_table(), array( 'updated_at' => $now ), array( 'id' => $id ) );
        }

        $this->add_message( $id, 'user', $exchange['message'], 0, $now );
        $this->add_message( $id, 'assistant', $exchange['reply'], $exchange['run_id'], $now );

        return $this->find( $user_id, $id );
    }

    /**
     * A user's conversation.
     *
     * @since 1.0.0
     *
     * @param int $user_id User.
     * @param int $id      Conversation ID.
     *
     * @return array<string, mixed>|null The conversation, or null when the user has none with that ID.
     */
    public function find( int $user_id, int $id ): ?array {
        global $wpdb;

        $table = Database::get_ai_conversations_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; name from an internal helper.
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND user_id = %d LIMIT 1", $id, $user_id ), ARRAY_A );

        return is_array( $row ) ? $this->present_conversation( $row ) : null;
    }

    /**
     * A user's conversations about a post, the most recent first.
     *
     * @since 1.0.0
     *
     * @param int $user_id User.
     * @param int $post_id Post.
     *
     * @return array<int, array<string, mixed>> Conversations.
     */
    public function for_post( int $user_id, int $post_id ): array {
        global $wpdb;

        $table = Database::get_ai_conversations_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; name from an internal helper.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d AND post_id = %d ORDER BY updated_at DESC, id DESC LIMIT %d", $user_id, $post_id, self::LIST_MAX ), ARRAY_A );

        return array_map( array( $this, 'present_conversation' ), is_array( $rows ) ? $rows : array() );
    }

    /**
     * The messages of a conversation, oldest first.
     *
     * Reads the newest `$limit` messages. The caller checks the conversation
     * belongs to the user first.
     *
     * @since 1.0.0
     *
     * @param int $conversation_id Conversation.
     * @param int $limit           Most messages to read; the personal data export reads them all.
     *
     * @return array<int, array{id: int, role: string, content: string, run_id: int, created_at: string}> Messages.
     */
    public function messages( int $conversation_id, int $limit = self::MESSAGES_MAX ): array {
        global $wpdb;

        $table = Database::get_ai_messages_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; name from an internal helper.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE conversation_id = %d ORDER BY id DESC LIMIT %d", $conversation_id, $limit ), ARRAY_A );

        return array_reverse( array_map( array( $this, 'present_message' ), is_array( $rows ) ? $rows : array() ) );
    }

    /**
     * A page of a user's conversations, oldest first.
     *
     * @since 1.0.0
     *
     * @param int $user_id  User.
     * @param int $page     Page number, from 1.
     * @param int $per_page Conversations per page.
     *
     * @return array<int, array<string, mixed>> Conversations.
     */
    public function page_for_user( int $user_id, int $page, int $per_page ): array {
        global $wpdb;

        $table = Database::get_ai_conversations_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; name from an internal helper.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d", $user_id, $per_page, max( 0, $page - 1 ) * $per_page ), ARRAY_A );

        return array_map( array( $this, 'present_conversation' ), is_array( $rows ) ? $rows : array() );
    }

    /**
     * Delete up to a number of a user's conversations and their messages.
     *
     * @since 1.0.0
     *
     * @param int $user_id User.
     * @param int $limit   Most conversations to delete.
     *
     * @return int Conversations deleted.
     */
    public function delete_for_user( int $user_id, int $limit ): int {
        global $wpdb;

        $conversations = Database::get_ai_conversations_table();
        $messages      = Database::get_ai_messages_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; name from an internal helper.
        $ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$conversations} WHERE user_id = %d ORDER BY id ASC LIMIT %d", $user_id, $limit ) ) );
        if ( array() === $ids ) {
            return 0;
        }

        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Custom table; one %d placeholder per ID.
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$messages} WHERE conversation_id IN ({$placeholders})", $ids ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Custom table; one %d placeholder per ID.
        $deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$conversations} WHERE id IN ({$placeholders})", $ids ) );

        return is_numeric( $deleted ) ? (int) $deleted : 0;
    }

    /**
     * Delete up to a number of messages written before a time, oldest first.
     *
     * @since 1.0.0
     *
     * @param string $before Time, in UTC; messages written before it are deleted.
     * @param int    $limit  Most messages to delete.
     *
     * @return int Messages deleted.
     */
    public function delete_messages_older_than( string $before, int $limit ): int {
        global $wpdb;

        $table = Database::get_ai_messages_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; name from an internal helper.
        $deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s ORDER BY id ASC LIMIT %d", $before, $limit ) );

        return is_numeric( $deleted ) ? (int) $deleted : 0;
    }

    /**
     * Delete up to a number of conversations last used before a time, oldest first.
     *
     * Their messages are older still, so {@see self::delete_messages_older_than()}
     * with the same time removes them.
     *
     * @since 1.0.0
     *
     * @param string $before Time, in UTC; conversations last used before it are deleted.
     * @param int    $limit  Most conversations to delete.
     *
     * @return int Conversations deleted.
     */
    public function delete_conversations_older_than( string $before, int $limit ): int {
        global $wpdb;

        $table = Database::get_ai_conversations_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; name from an internal helper.
        $deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE updated_at < %s ORDER BY id ASC LIMIT %d", $before, $limit ) );

        return is_numeric( $deleted ) ? (int) $deleted : 0;
    }

    /**
     * Add a message to a conversation.
     *
     * @since 1.0.0
     *
     * @param int    $conversation_id Conversation.
     * @param string $role            `user` or `assistant`.
     * @param string $content         Clean content.
     * @param int    $run_id          AI run that wrote the reply, or 0.
     * @param string $created_at      Time, in UTC.
     *
     * @return void
     */
    private function add_message( int $conversation_id, string $role, string $content, int $run_id, string $created_at ): void {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; written, never cached.
        $wpdb->insert(
            Database::get_ai_messages_table(),
            array(
                'conversation_id' => $conversation_id,
                'role'            => $role,
                'content'         => $content,
                'run_id'          => $run_id,
                'created_at'      => $created_at,
            )
        );
    }

    /**
     * A conversation row as the API and the exporter show it.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $row Database row.
     *
     * @return array{id: int, post_id: int, title: string, created_at: string, updated_at: string} Conversation.
     */
    private function present_conversation( array $row ): array {
        return array(
            'id'         => (int) $row['id'],
            'post_id'    => (int) $row['post_id'],
            'title'      => (string) $row['title'],
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        );
    }

    /**
     * A message row as the API and the exporter show it.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $row Database row.
     *
     * @return array{id: int, role: string, content: string, run_id: int, created_at: string} Message.
     */
    private function present_message( array $row ): array {
        return array(
            'id'         => (int) $row['id'],
            'role'       => (string) $row['role'],
            'content'    => (string) $row['content'],
            'run_id'     => (int) $row['run_id'],
            'created_at' => (string) $row['created_at'],
        );
    }
}
