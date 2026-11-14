<?php
/**
 * AI run and chat history pruner.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Deletes the AI runs and chat history older than the history retention setting.
 *
 * The setting (Content AI group, `history_retention`) keeps runs, chat
 * messages and chat conversations for 30, 90 (the default), 180 or 365
 * days, or forever. A conversation counts from its last message. Rows are
 * deleted oldest first in batches of {@see self::BATCH}, so one statement
 * never locks a large part of a table, and at most {@see self::MAX_BATCHES}
 * batches run per table at a time; whatever is left goes on the next daily
 * run.
 *
 * @since 1.0.0
 */
class HistoryPruner {

    /**
     * Settings group of the retention setting.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SETTINGS_GROUP = 'content_ai';

    /**
     * Retention setting key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SETTING = 'history_retention';

    /**
     * Retention used when the setting holds a value that is not an option.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const DEFAULT_DAYS = 90;

    /**
     * Retention options in days; `forever` keeps every run.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    public const DAYS = array( 30, 90, 180, 365 );

    /**
     * Runs deleted per batch.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const BATCH = 500;

    /**
     * Most batches per table in one run.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_BATCHES = 50;

    /**
     * History repository.
     *
     * @since 1.0.0
     *
     * @var HistoryRepository
     */
    private HistoryRepository $history;

    /**
     * Chat conversation repository.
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
     * @param HistoryRepository      $history       History repository.
     * @param ConversationRepository $conversations Chat conversation repository.
     */
    public function __construct( HistoryRepository $history, ConversationRepository $conversations ) {
        $this->history       = $history;
        $this->conversations = $conversations;
    }

    /**
     * How many days runs are kept.
     *
     * @since 1.0.0
     *
     * @return int|null Days, or null when runs are kept forever.
     */
    public static function retention_days(): ?int {
        $value = (string) Settings::get( self::SETTINGS_GROUP, self::SETTING, (string) self::DEFAULT_DAYS );
        if ( 'forever' === $value ) {
            return null;
        }

        return in_array( (int) $value, self::DAYS, true ) ? (int) $value : self::DEFAULT_DAYS;
    }

    /**
     * Delete the runs, chat messages and chat conversations older than the retention setting.
     *
     * @since 1.0.0
     *
     * @return int Rows deleted, across the three tables.
     */
    public function prune(): int {
        $days = self::retention_days();
        if ( null === $days ) {
            return 0;
        }

        $before = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

        return $this->in_batches( array( $this->history, 'delete_older_than' ), $before )
            + $this->in_batches( array( $this->conversations, 'delete_messages_older_than' ), $before )
            + $this->in_batches( array( $this->conversations, 'delete_conversations_older_than' ), $before );
    }

    /**
     * Run a delete in batches until a batch is not full or the batch cap is reached.
     *
     * @since 1.0.0
     *
     * @param callable $delete Takes the cutoff time and a batch size; returns the rows deleted.
     * @param string   $before Time, in UTC; rows older than it are deleted.
     *
     * @return int Rows deleted.
     */
    private function in_batches( callable $delete, string $before ): int {
        $deleted = 0;
        for ( $batch = 0; $batch < self::MAX_BATCHES; $batch++ ) {
            $count    = (int) $delete( $before, self::BATCH );
            $deleted += $count;
            if ( $count < self::BATCH ) {
                break;
            }
        }

        return $deleted;
    }
}
