<?php
/**
 * Keyword research results store.
 *
 * @package StatuteSeo\Services\KeywordResearch
 * @since   1.0.0
 */

namespace StatuteSeo\Services\KeywordResearch;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps each user's latest keyword research run in user meta.
 *
 * One record per user, so the results survive page loads and sessions
 * until the user runs a new search. Record shape:
 * `{ status, source, seed, job_id, keywords, message, updated_at }` where
 * `status` is `idle`, `pending`, `completed` or `failed`.
 *
 * @since 1.0.0
 */
final class KeywordResearchStore {

    /**
     * User meta key holding the record.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META_KEY = '_statute_seo_keyword_research';

    /**
     * The user's latest run.
     *
     * @since 1.0.0
     *
     * @param int $user_id User ID.
     *
     * @return array{status: string, source: string, seed: string, job_id: string, keywords: array<int, array<string, mixed>>, message: string, updated_at: int} Record; status `idle` when the user never ran one.
     */
    public static function get( int $user_id ): array {
        $stored = $user_id > 0 ? get_user_meta( $user_id, self::META_KEY, true ) : array();
        $stored = is_array( $stored ) ? $stored : array();

        return array(
            'status'     => isset( $stored['status'] ) ? (string) $stored['status'] : 'idle',
            'source'     => isset( $stored['source'] ) ? (string) $stored['source'] : '',
            'seed'       => isset( $stored['seed'] ) ? (string) $stored['seed'] : '',
            'job_id'     => isset( $stored['job_id'] ) ? (string) $stored['job_id'] : '',
            'keywords'   => isset( $stored['keywords'] ) && is_array( $stored['keywords'] ) ? $stored['keywords'] : array(),
            'message'    => isset( $stored['message'] ) ? (string) $stored['message'] : '',
            'updated_at' => isset( $stored['updated_at'] ) ? (int) $stored['updated_at'] : 0,
        );
    }

    /**
     * Replace the user's record.
     *
     * @since 1.0.0
     *
     * @param int                  $user_id User ID.
     * @param array<string, mixed> $record  Record fields; missing fields are left empty.
     *
     * @return void
     */
    public static function save( int $user_id, array $record ): void {
        if ( $user_id < 1 ) {
            return;
        }

        update_user_meta(
            $user_id,
            self::META_KEY,
            wp_slash(
                array(
                    'status'     => (string) ( $record['status'] ?? 'idle' ),
                    'source'     => (string) ( $record['source'] ?? '' ),
                    'seed'       => (string) ( $record['seed'] ?? '' ),
                    'job_id'     => (string) ( $record['job_id'] ?? '' ),
                    'keywords'   => isset( $record['keywords'] ) && is_array( $record['keywords'] ) ? array_values( $record['keywords'] ) : array(),
                    'message'    => (string) ( $record['message'] ?? '' ),
                    'updated_at' => time(),
                )
            )
        );
    }
}
