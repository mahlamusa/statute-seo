<?php
/**
 * In-memory stand-in for $wpdb that holds the AI chat tables.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

/**
 * Implements the `$wpdb` methods the conversation repository uses, over arrays of rows.
 *
 * `prepare()` keeps the SQL and its arguments; the read and delete methods
 * tell the queries apart by the table and the columns in the SQL, and filter
 * the rows by the arguments, so a test sees the same lookups the real
 * queries make.
 *
 * @since 1.0.0
 */
class FakeChatDb {

    use InlinesIdentifiers;

    /**
     * Table prefix.
     *
     * @var string
     */
    public string $prefix = 'wp_';

    /**
     * ID of the last inserted row.
     *
     * @var int
     */
    public int $insert_id = 0;

    /**
     * Conversations by ID.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $conversations = array();

    /**
     * Messages by ID.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $messages = array();

    /**
     * Whether insert() fails.
     *
     * @var bool
     */
    public bool $fail_insert = false;

    /**
     * Keep a query and its arguments.
     *
     * Table names passed as `%i` arguments are written into the SQL.
     *
     * @since 1.0.0
     *
     * @param string $query   SQL.
     * @param mixed  ...$args Arguments; a single array argument is spread.
     *
     * @return array{0: string, 1: array<int, mixed>} Prepared query.
     */
    public function prepare( $query, ...$args ) {
        if ( 1 === count( $args ) && is_array( $args[0] ) ) {
            $args = $args[0];
        }

        return $this->inline_identifiers( $query, $args );
    }

    /**
     * Insert a row.
     *
     * @param string               $table Table.
     * @param array<string, mixed> $row   Row.
     *
     * @return int|false Rows inserted, or false.
     */
    public function insert( string $table, array $row ) {
        if ( $this->fail_insert ) {
            return false;
        }
        if ( false !== strpos( $table, 'ai_conversations' ) ) {
            $this->insert_id                         = count( $this->conversations ) + 1;
            $this->conversations[ $this->insert_id ] = array( 'id' => $this->insert_id ) + $row;
        } else {
            $this->insert_id                    = count( $this->messages ) + 1;
            $this->messages[ $this->insert_id ] = array( 'id' => $this->insert_id ) + $row;
        }

        return 1;
    }

    /**
     * Update a conversation.
     *
     * @param string               $table Table.
     * @param array<string, mixed> $row   New values.
     * @param array<string, mixed> $where Match.
     *
     * @return int Rows updated.
     */
    public function update( string $table, array $row, array $where ): int {
        $id = (int) $where['id'];
        if ( isset( $this->conversations[ $id ] ) ) {
            $this->conversations[ $id ] = array_merge( $this->conversations[ $id ], $row );
        }

        return 1;
    }

    /**
     * Read one conversation by ID and user.
     *
     * @param array{0: string, 1: array<int, mixed>} $query Prepared query.
     * @param string                                 $mode  Output mode.
     *
     * @return array<string, mixed>|null Row.
     */
    public function get_row( $query, $mode = null ): ?array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Matches the wpdb signature.
        list( $id, $user_id ) = $query[1];
        $row                  = $this->conversations[ (int) $id ] ?? null;

        return null !== $row && (int) $row['user_id'] === (int) $user_id ? $row : null;
    }

    /**
     * Read conversations of a post, a page of conversations, or the messages of a conversation.
     *
     * @param array{0: string, 1: array<int, mixed>} $query Prepared query.
     * @param string                                 $mode  Output mode.
     *
     * @return array<int, array<string, mixed>> Rows.
     */
    public function get_results( $query, $mode = null ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Matches the wpdb signature.
        list( $sql, $args ) = $query;

        if ( false !== strpos( $sql, 'ai_messages' ) ) {
            list( $conversation_id, $limit ) = $args;
            $rows                            = array_values( array_filter( $this->messages, static fn( $row ) => (int) $row['conversation_id'] === (int) $conversation_id ) );

            return array_slice( array_reverse( $rows ), 0, (int) $limit );
        }

        if ( false !== strpos( $sql, 'post_id = %d' ) ) {
            list( $user_id, $post_id, $limit ) = $args;
            $rows                              = array_values( array_filter( $this->conversations, static fn( $row ) => (int) $row['user_id'] === (int) $user_id && (int) $row['post_id'] === (int) $post_id ) );
            usort( $rows, static fn( $a, $b ) => array( $b['updated_at'], $b['id'] ) <=> array( $a['updated_at'], $a['id'] ) );

            return array_slice( $rows, 0, (int) $limit );
        }

        list( $user_id, $limit, $offset ) = $args;
        $rows                             = array_values( array_filter( $this->conversations, static fn( $row ) => (int) $row['user_id'] === (int) $user_id ) );

        return array_slice( $rows, (int) $offset, (int) $limit );
    }

    /**
     * Read the IDs of a user's oldest conversations.
     *
     * @param array{0: string, 1: array<int, mixed>} $query Prepared query.
     *
     * @return array<int, int> IDs.
     */
    public function get_col( $query ): array {
        list( $user_id, $limit ) = $query[1];
        $ids                     = array();
        foreach ( $this->conversations as $row ) {
            if ( (int) $row['user_id'] === (int) $user_id ) {
                $ids[] = (int) $row['id'];
            }
        }

        return array_slice( $ids, 0, (int) $limit );
    }

    /**
     * Delete messages by conversation or age, or conversations by ID or age.
     *
     * @param array{0: string, 1: array<int, mixed>} $query Prepared query.
     *
     * @return int Rows deleted.
     */
    public function query( $query ): int {
        list( $sql, $ids ) = $query;

        if ( preg_match( '/WHERE (created_at|updated_at) < %s/', $sql, $match ) ) {
            list( $before, $limit ) = $ids;
            $table                  = false !== strpos( $sql, 'ai_messages' ) ? 'messages' : 'conversations';
            $deleted                = 0;
            foreach ( $this->$table as $id => $row ) {
                if ( $deleted < (int) $limit && $row[ $match[1] ] < $before ) {
                    unset( $this->$table[ $id ] );
                    ++$deleted;
                }
            }

            return $deleted;
        }

        $ids     = array_map( 'intval', $ids );
        $deleted = 0;

        if ( false !== strpos( $sql, 'ai_messages' ) ) {
            foreach ( $this->messages as $id => $row ) {
                if ( in_array( (int) $row['conversation_id'], $ids, true ) ) {
                    unset( $this->messages[ $id ] );
                    ++$deleted;
                }
            }

            return $deleted;
        }

        foreach ( $ids as $id ) {
            if ( isset( $this->conversations[ $id ] ) ) {
                unset( $this->conversations[ $id ] );
                ++$deleted;
            }
        }

        return $deleted;
    }
}
