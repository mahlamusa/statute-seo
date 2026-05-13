<?php
/**
 * Statute Cloud keyword-research job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * Handles completed keyword-research job callbacks from Statute Cloud.
 *
 * Stores the results in a user-scoped transient so the admin UI can
 * retrieve them without polling the cloud. The transient expires after
 * one hour, matching typical session lifetime.
 *
 * @since 1.0.0 Added as part of Phase B cloud connector.
 */
final class KeywordResearchHandler {

    /**
     * Transient key prefix for keyword research results.
     *
     * Full key: statute_seo_keyword_research_{user_id}
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TRANSIENT_PREFIX = 'statute_seo_keyword_research_';

    /**
     * Handle a completed keyword-research webhook payload.
     *
     * @since 1.0.0
     *
     * @param int                  $user_id The user who initiated the research.
     * @param array<string, mixed> $payload Decoded webhook JSON body.
     *
     * @return void
     */
    public static function handle( int $user_id, array $payload ): void {
        if ( $user_id < 1 ) {
            return;
        }

        $keywords = isset( $payload['keywords'] ) && is_array( $payload['keywords'] )
            ? $payload['keywords']
            : array();

        set_transient( self::TRANSIENT_PREFIX . $user_id, $keywords, HOUR_IN_SECONDS );
    }

    /**
     * Retrieve stored keyword research results for a user.
     *
     * @since 1.0.0
     *
     * @param int $user_id User ID.
     *
     * @return array<int, array<string, mixed>>|null Keywords array or null when not found.
     */
    public static function get_results( int $user_id ): ?array {
        if ( $user_id < 1 ) {
            return null;
        }

        $results = get_transient( self::TRANSIENT_PREFIX . $user_id );
        return is_array( $results ) ? $results : null;
    }
}
