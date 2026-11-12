<?php
/**
 * Keyword research service.
 *
 * @package StatuteSeo\Services\KeywordResearch
 * @since   1.0.0
 */

namespace StatuteSeo\Services\KeywordResearch;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\Jobs\UserJobStatus;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Starts keyword research runs on Statute Cloud for a user.
 *
 * Two sources: `ai` (AI keyword research, always offered) and `dataforseo`
 * (live keyword ideas, offered when the cloud prices it and the plan allows
 * it). The result arrives by webhook and {@see KeywordResearchHandler} stores
 * it for the user.
 *
 * @since 1.0.0
 */
final class KeywordResearchService {

    /**
     * Source: AI keyword research.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SOURCE_AI = 'ai';

    /**
     * Source: DataForSEO keyword ideas.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SOURCE_DATAFORSEO = 'dataforseo';

    /**
     * Longest seed both sources accept.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const SEED_MAX_LENGTH = 80;

    /**
     * Cloud API client.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api_client;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient $api_client Cloud API client.
     */
    public function __construct( ApiClient $api_client ) {
        $this->api_client = $api_client;
    }

    /**
     * Start a run and mark it pending for the user.
     *
     * @since 1.0.0
     *
     * @param int    $user_id User who asked.
     * @param string $seed    Seed keyword.
     * @param string $source  `ai` or `dataforseo`.
     *
     * @return array<string, mixed>|WP_Error The user's record, or the cloud error.
     */
    public function start( int $user_id, string $seed, string $source ): array|WP_Error {
        $seed = trim( $seed );
        if ( '' === $seed || mb_strlen( $seed ) > self::SEED_MAX_LENGTH ) {
            return new WP_Error(
                'invalid_seed',
                /* translators: %d: longest seed keyword allowed, in characters */
                sprintf( __( 'Enter a seed keyword of up to %d characters.', 'statute-seo' ), self::SEED_MAX_LENGTH ),
                array( 'status' => 400 )
            );
        }

        $receipt = self::SOURCE_DATAFORSEO === $source
            ? $this->api_client->dataforseo_keyword_ideas( $seed, $user_id )
            : $this->api_client->keyword_research( $seed, $user_id );

        if ( is_wp_error( $receipt ) ) {
            return $this->unavailable_or( $receipt );
        }

        // A cached cloud result can arrive by webhook before this line; keep it.
        $current = KeywordResearchStore::get( $user_id );
        if ( $current['job_id'] !== $receipt->job_id ) {
            KeywordResearchStore::save(
                $user_id,
                array(
                    'status' => 'pending',
                    'source' => $source,
                    'seed'   => $seed,
                    'job_id' => $receipt->job_id,
                )
            );
        }

        return UserJobStatus::present( KeywordResearchStore::get( $user_id ) );
    }

    /**
     * Turn a missing cloud endpoint into a clear "not available yet" error.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Cloud error.
     *
     * @return WP_Error The not-available error on HTTP 404, otherwise the error unchanged.
     */
    private function unavailable_or( WP_Error $error ): WP_Error {
        $data = $error->get_error_data();
        if ( is_array( $data ) && isset( $data['status'] ) && 404 === (int) $data['status'] ) {
            return new WP_Error(
                'not_available',
                __( 'This keyword research source is not available on Statute Cloud yet.', 'statute-seo' ),
                array( 'status' => 404 )
            );
        }

        return $error;
    }
}
