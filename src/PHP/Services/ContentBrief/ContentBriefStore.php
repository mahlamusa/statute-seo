<?php
/**
 * Content brief store.
 *
 * @package StatuteSeo\Services\ContentBrief
 * @since   1.0.0
 */

namespace StatuteSeo\Services\ContentBrief;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps each user's latest content brief in user meta.
 *
 * One record per user, so the brief survives page loads until the user asks
 * for a new one. Record shape:
 * `{ status, keyword, country, job_id, brief, message, draft_post_id, updated_at }`
 * where `status` is `idle`, `pending`, `completed` or `failed`, and `brief`
 * is the normalised brief from {@see ContentBriefHandler} (empty until the
 * job completes).
 *
 * @since 1.0.0
 */
final class ContentBriefStore {

    /**
     * User meta key holding the record.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META_KEY = '_statute_seo_content_brief';

    /**
     * The user's latest brief.
     *
     * @since 1.0.0
     *
     * @param int $user_id User ID.
     *
     * @return array{status: string, keyword: string, country: string, job_id: string, brief: array<string, mixed>, message: string, draft_post_id: int, updated_at: int} Record; status `idle` when the user never asked for one.
     */
    public static function get( int $user_id ): array {
        $stored = $user_id > 0 ? get_user_meta( $user_id, self::META_KEY, true ) : array();
        $stored = is_array( $stored ) ? $stored : array();

        return array(
            'status'        => isset( $stored['status'] ) ? (string) $stored['status'] : 'idle',
            'keyword'       => isset( $stored['keyword'] ) ? (string) $stored['keyword'] : '',
            'country'       => isset( $stored['country'] ) ? (string) $stored['country'] : '',
            'job_id'        => isset( $stored['job_id'] ) ? (string) $stored['job_id'] : '',
            'brief'         => isset( $stored['brief'] ) && is_array( $stored['brief'] ) ? $stored['brief'] : array(),
            'message'       => isset( $stored['message'] ) ? (string) $stored['message'] : '',
            'draft_post_id' => isset( $stored['draft_post_id'] ) ? (int) $stored['draft_post_id'] : 0,
            'updated_at'    => isset( $stored['updated_at'] ) ? (int) $stored['updated_at'] : 0,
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
                    'status'        => (string) ( $record['status'] ?? 'idle' ),
                    'keyword'       => (string) ( $record['keyword'] ?? '' ),
                    'country'       => (string) ( $record['country'] ?? '' ),
                    'job_id'        => (string) ( $record['job_id'] ?? '' ),
                    'brief'         => isset( $record['brief'] ) && is_array( $record['brief'] ) ? $record['brief'] : array(),
                    'message'       => (string) ( $record['message'] ?? '' ),
                    'draft_post_id' => (int) ( $record['draft_post_id'] ?? 0 ),
                    'updated_at'    => time(),
                )
            )
        );
    }
}
