<?php
/**
 * Content brief service.
 *
 * @package StatuteSeo\Services\ContentBrief
 * @since   1.0.0
 */

namespace StatuteSeo\Services\ContentBrief;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\Jobs\UserJobStatus;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Starts content brief jobs on Statute Cloud for a user.
 *
 * The brief is written from the live search results for a keyword in a
 * country. The result arrives by webhook and {@see ContentBriefHandler}
 * stores it for the user.
 *
 * @since 1.0.0
 */
final class ContentBriefService {

    /**
     * Longest keyword Statute Cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const KEYWORD_MAX_LENGTH = 80;

    /**
     * Country used when none is given.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DEFAULT_COUNTRY = 'US';

    /**
     * Cloud error code: live search data is not configured on Statute Cloud.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SERP_NOT_CONFIGURED = 'serp_not_configured';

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
     * Start a brief and mark it pending for the user.
     *
     * @since 1.0.0
     *
     * @param int    $user_id  User who asked.
     * @param string $keyword  Target keyword.
     * @param string $country  ISO 3166-1 alpha-2 country code.
     * @param string $language Two-letter language code of the search results.
     *
     * @return array<string, mixed>|WP_Error The user's record, or the cloud error.
     */
    public function start( int $user_id, string $keyword, string $country, string $language ): array|WP_Error {
        $keyword = trim( $keyword );
        if ( '' === $keyword || mb_strlen( $keyword ) > self::KEYWORD_MAX_LENGTH ) {
            return new WP_Error(
                'invalid_keyword',
                /* translators: %d: longest keyword allowed, in characters */
                sprintf( __( 'Enter a keyword of up to %d characters.', 'statute-seo' ), self::KEYWORD_MAX_LENGTH ),
                array( 'status' => 400 )
            );
        }

        $country = strtoupper( trim( $country ) );
        if ( 1 !== preg_match( '/^[A-Z]{2}$/', $country ) ) {
            return new WP_Error(
                'invalid_country',
                __( 'Choose the country whose search results the brief should use.', 'statute-seo' ),
                array( 'status' => 400 )
            );
        }

        $language = strtolower( $language );
        $language = 1 === preg_match( '/^[a-z]{2}$/', $language ) ? $language : 'en';

        $receipt = $this->api_client->content_brief( $keyword, $country, $language, $user_id );
        if ( is_wp_error( $receipt ) ) {
            return $this->explain( $receipt );
        }

        // A cached cloud result can arrive by webhook before this line; keep it.
        $current = ContentBriefStore::get( $user_id );
        if ( $current['job_id'] !== $receipt->job_id ) {
            ContentBriefStore::save(
                $user_id,
                array(
                    'status'  => 'pending',
                    'keyword' => $keyword,
                    'country' => $country,
                    'job_id'  => $receipt->job_id,
                )
            );
        }

        return UserJobStatus::present( ContentBriefStore::get( $user_id ) );
    }

    /**
     * Give the cloud errors this tool expects a clear message.
     *
     * A missing endpoint reads as not available yet. Live search data that is
     * not configured on Statute Cloud is not an outage: the cloud answered,
     * charged nothing, and the tool says so.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Cloud error.
     *
     * @return WP_Error The explained error, or the error unchanged.
     */
    private function explain( WP_Error $error ): WP_Error {
        $data   = $error->get_error_data();
        $data   = is_array( $data ) ? $data : array();
        $status = isset( $data['status'] ) ? (int) $data['status'] : 0;

        if ( 404 === $status ) {
            return new WP_Error(
                'not_available',
                __( 'Content briefs are not available on Statute Cloud yet.', 'statute-seo' ),
                array( 'status' => 404 )
            );
        }

        if ( self::SERP_NOT_CONFIGURED === ( $data['code'] ?? '' ) ) {
            return new WP_Error(
                self::SERP_NOT_CONFIGURED,
                __( 'Live search data is not configured on Statute Cloud yet, so content briefs cannot run. No credits were charged.', 'statute-seo' ),
                array( 'status' => 503 )
            );
        }

        return $error;
    }
}
