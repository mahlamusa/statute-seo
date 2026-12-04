<?php
/**
 * Search Console data for AI agents.
 *
 * @package StatuteSeo\Abilities\SearchData
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\SearchData;

use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\Support\AbilityError;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Admin\GscOAuthReturn;
use StatuteSeo\Jobs\GscSyncJob;
use StatuteSeo\Services\GscService;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Search performance and index coverage of the site, from the same cached
 * Search Console data as the Search Console page.
 *
 * The site must be connected to Statute Cloud, else `not_connected` with the
 * Statute Cloud connect URL. Search Console must then be connected with a
 * property chosen for the site, else `not_connected` with the URL of the
 * Search Console page, where an administrator connects it. Other errors of
 * {@see GscService} keep only their Connect code, message and status. The payloads Statute Cloud
 * sends are cast to the output schemas, so a field it leaves out comes back
 * as 0 or null.
 *
 * @since 1.0.0
 */
class SearchConsoleReport {

    /**
     * Dimensions a performance report groups rows by.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const DIMENSIONS = array( 'query', 'page', 'date', 'totals' );

    /**
     * Most rows a performance report returns, as the service allows.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_ROWS = 100;

    /**
     * Optional fields of an index coverage error row.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const ERROR_FIELDS = array( 'error_type', 'reason', 'last_crawl' );

    /**
     * Error codes of {@see GscService} that mean Search Console is not connected for this site.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const NOT_CONNECTED_CODES = array( 'not_connected', GscService::NOT_CONNECTED, GscService::PROPERTY_REQUIRED );

    /**
     * Search Console service.
     *
     * @since 1.0.0
     *
     * @var GscService
     */
    private GscService $gsc;

    /**
     * Statute Cloud check.
     *
     * @since 1.0.0
     *
     * @var CloudRequirement
     */
    private CloudRequirement $cloud;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param GscService       $gsc   Search Console service.
     * @param CloudRequirement $cloud Statute Cloud check.
     */
    public function __construct( GscService $gsc, CloudRequirement $cloud ) {
        $this->gsc   = $gsc;
        $this->cloud = $cloud;
    }

    /**
     * Clicks, impressions, CTR and position for a date preset, by query, page or date, or in total.
     *
     * The dates are counted back from today (UTC) as the Search Console page
     * and the daily sync ({@see GscSyncJob}) do, so all three share the cached data.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Input with `days`, `dimension` and `row_limit`.
     *
     * @return AbilityOutcome|WP_Error The report, or the error.
     */
    public function performance( array $input ) {
        $days      = (int) ( $input['days'] ?? 28 );
        $dimension = (string) ( $input['dimension'] ?? 'query' );
        $end       = gmdate( 'Y-m-d' );
        $start     = gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS );

        $context = $this->cloud->connected();
        if ( is_wp_error( $context ) ) {
            return $context;
        }

        $result = $this->gsc->get_search_performance( $start, $end, $dimension, (int) ( $input['row_limit'] ?? 10 ) );
        if ( is_wp_error( $result ) ) {
            return $this->error( $result );
        }

        $rows = array();
        foreach ( is_array( $result['rows'] ?? null ) ? $result['rows'] : array() as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }
            $rows[] = array(
                'keys'        => array_map( 'strval', is_array( $row['keys'] ?? null ) ? array_values( $row['keys'] ) : array() ),
                'clicks'      => (float) ( $row['clicks'] ?? 0 ),
                'impressions' => (float) ( $row['impressions'] ?? 0 ),
                'ctr'         => (float) ( $row['ctr'] ?? 0 ),
                'position'    => (float) ( $row['position'] ?? 0 ),
            );
        }

        return AbilityOutcome::of(
            array(
                'start_date' => $start,
                'end_date'   => $end,
                'dimension'  => $dimension,
                'rows'       => $rows,
            )
        );
    }

    /**
     * The index coverage summary: sampled URLs indexed, with errors, with warnings and excluded, and the error rows.
     *
     * @since 1.0.0
     *
     * @return AbilityOutcome|WP_Error The summary, or the error.
     */
    public function coverage() {
        $context = $this->cloud->connected();
        if ( is_wp_error( $context ) ) {
            return $context;
        }

        $result = $this->gsc->get_index_coverage();
        if ( is_wp_error( $result ) ) {
            return $this->error( $result );
        }

        $errors = array();
        foreach ( is_array( $result['errors'] ?? null ) ? $result['errors'] : array() as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }
            $error = array( 'url' => (string) ( $row['url'] ?? '' ) );
            foreach ( self::ERROR_FIELDS as $field ) {
                $error[ $field ] = isset( $row[ $field ] ) && is_scalar( $row[ $field ] ) ? (string) $row[ $field ] : null;
            }
            $errors[] = $error;
        }

        return AbilityOutcome::of(
            array(
                'indexed'  => (int) ( $result['indexed'] ?? 0 ),
                'error'    => (int) ( $result['error'] ?? 0 ),
                'warning'  => (int) ( $result['warning'] ?? 0 ),
                'excluded' => (int) ( $result['excluded'] ?? 0 ),
                'errors'   => $errors,
            )
        );
    }

    /**
     * The error an agent gets for a failed read.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error of the Search Console service.
     *
     * @return WP_Error `not_connected` with the Search Console page as the connect URL when Search Console is not connected,
     *                  otherwise the Connect code, the message and the HTTP status, without the rest of the cloud answer.
     */
    private function error( WP_Error $error ): WP_Error {
        $code = GscService::error_code( $error );
        if ( ! in_array( $code, self::NOT_CONNECTED_CODES, true ) ) {
            // Only the code, message and status reach the agent, as in the REST answer of the Search Console page.
            $data = $error->get_error_data();

            return new WP_Error( $code, $error->get_error_message(), array( 'status' => is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500 ) );
        }

        return AbilityError::create(
            'not_connected',
            array( 'connect_url' => GscOAuthReturn::page_url() ),
            __( 'Search Console is not connected on this site, or no Search Console property is chosen for it. Ask a site administrator to connect it at the connect URL.', 'statute-seo' )
        );
    }
}
