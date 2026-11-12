<?php
/**
 * Statute Cloud client for rank tracking.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use StatuteSeo\Services\RankTracking\RankTrackingStatus;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Tracks and untracks keywords, lists the tracked keywords and reads their
 * positions on Statute Cloud (`POST` and `DELETE /v1/rankings/track`,
 * `GET /v1/rankings/tracked`, `GET /v1/rankings/positions`).
 *
 * Statute Cloud checks the positions of tracked keywords once a day. A
 * keyword list for positions goes in the query string, which the cloud caps
 * at 8192 characters and web servers cap at about 8 KB per request line, so
 * long lists are split over several requests. Each answer also carries the
 * account's rank tracking status ({@see RankTrackingStatus}), which is the
 * same for every request, so the last one read is kept. A cloud
 * that does not offer rank tracking yet (HTTP 404 or 405) becomes a
 * `not_available` error; every other error passes through for
 * {@see CloudErrorMapper}.
 *
 * @since 1.0.0
 */
class RankingsClient {

    /**
     * Longest URL encoded keyword list, in bytes, sent in one positions request.
     *
     * Measured encoded, because multibyte keywords grow several times when URL
     * encoded; that keeps the request line within web server limits and the
     * decoded list below the 8192 characters the cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const POSITIONS_CHUNK_LENGTH = 6000;

    /**
     * Statute Cloud client.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient $api Statute Cloud client.
     */
    public function __construct( ApiClient $api ) {
        $this->api = $api;
    }

    /**
     * Start tracking keywords for a site.
     *
     * @since 1.0.0
     *
     * @param string[] $keywords      Normalised keywords.
     * @param string   $site_url      Site the positions are checked for.
     * @param int      $location_code DataForSEO location code the positions are checked for.
     * @param string   $language_code Language code the positions are checked for.
     *
     * @return array<string, mixed>|WP_Error `{ tracked, skipped }`, or error.
     */
    public function track( array $keywords, string $site_url, int $location_code, string $language_code ): array|WP_Error {
        return $this->call( 'POST', 'track', $this->track_body( $keywords, $site_url, $location_code, $language_code ) );
    }

    /**
     * Stop tracking keywords for a site; the cloud keeps their history.
     *
     * @since 1.0.0
     *
     * @param string[] $keywords      Normalised keywords.
     * @param string   $site_url      Site the keywords were tracked for.
     * @param int      $location_code DataForSEO location code they were tracked for.
     * @param string   $language_code Language code they were tracked for.
     *
     * @return array<string, mixed>|WP_Error `{ untracked }`, or error.
     */
    public function untrack( array $keywords, string $site_url, int $location_code, string $language_code ): array|WP_Error {
        return $this->call( 'DELETE', 'track', $this->track_body( $keywords, $site_url, $location_code, $language_code ) );
    }

    /**
     * Every keyword Statute Cloud tracks for this site.
     *
     * Free; the site is the one the request is signed for. Entries that are
     * not objects with a keyword are left out.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>|WP_Error Entries `{ keyword, location_code, language_code, tracked_since, position, checked_at }`, or error.
     */
    public function tracked(): array|WP_Error {
        $response = $this->call( 'GET', 'tracked', array() );
        if ( is_wp_error( $response ) ) {
            return $response;
        }
        if ( ! isset( $response['data'] ) || ! is_array( $response['data'] ) ) {
            return new WP_Error( 'invalid_response', __( 'Statute Cloud sent an unexpected list of tracked keywords.', 'statute-seo' ), array( 'status' => 502 ) );
        }

        return array_values(
            array_filter(
                $response['data'],
                static function ( $entry ): bool {
                    return is_array( $entry ) && isset( $entry['keyword'] ) && is_string( $entry['keyword'] );
                }
            )
        );
    }

    /**
     * Body of a track or untrack request.
     *
     * @since 1.0.0
     *
     * @param string[] $keywords      Normalised keywords.
     * @param string   $site_url      Site the keywords are tracked for.
     * @param int      $location_code DataForSEO location code.
     * @param string   $language_code Language code.
     *
     * @return array<string, mixed> Body.
     */
    private function track_body( array $keywords, string $site_url, int $location_code, string $language_code ): array {
        return array(
            'site_url'      => $site_url,
            'keywords'      => array_values( $keywords ),
            'location_code' => $location_code,
            'language_code' => $language_code,
        );
    }

    /**
     * Current position, change and history of each keyword, and the rank tracking status.
     *
     * @since 1.0.0
     *
     * @param string[] $keywords Normalised keywords.
     * @param string   $from     First day of the history, as Y-m-d.
     *
     * @return array{keywords: array<string, array<string, mixed>>, tracking: array<string, mixed>|null}|WP_Error Positions keyed by keyword and the tracking status (null when the cloud does not send it), or error.
     */
    public function positions( array $keywords, string $from ): array|WP_Error {
        $positions = array();
        $tracking  = null;
        foreach ( $this->chunks( $keywords ) as $chunk ) {
            $response = $this->call(
                'GET',
                'positions',
                array(
                    'keywords' => implode( ',', $chunk ),
                    'from'     => $from,
                )
            );
            if ( is_wp_error( $response ) ) {
                return $response;
            }
            if ( isset( $response['keywords'] ) && is_array( $response['keywords'] ) ) {
                // Union keeps numeric keywords such as `404`, which array_merge() would renumber.
                $positions += $response['keywords'];
            }
            $tracking = RankTrackingStatus::from_response( $response ) ?? $tracking;
        }

        return array(
            'keywords' => $positions,
            'tracking' => $tracking,
        );
    }

    /**
     * Split keywords into lists that fit in one positions request.
     *
     * @since 1.0.0
     *
     * @param string[] $keywords Keywords.
     *
     * @return array<int, string[]> Keyword lists.
     */
    private function chunks( array $keywords ): array {
        $chunks  = array();
        $current = array();
        $length  = 0;
        foreach ( $keywords as $keyword ) {
            // The keyword plus the encoded comma (`%2C`) that separates it.
            $size = strlen( rawurlencode( $keyword ) ) + 3;
            if ( $current && $length + $size > self::POSITIONS_CHUNK_LENGTH ) {
                $chunks[] = $current;
                $current  = array();
                $length   = 0;
            }
            $current[] = $keyword;
            $length   += $size;
        }
        if ( $current ) {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /**
     * Call an endpoint and turn a missing one into `not_available`.
     *
     * @since 1.0.0
     *
     * @param string               $method HTTP method.
     * @param string               $path   URL segment under /v1/rankings.
     * @param array<string, mixed> $params Query parameters or request body.
     *
     * @return array<string, mixed>|WP_Error Decoded response, or error.
     */
    private function call( string $method, string $path, array $params ): array|WP_Error {
        $response = $this->api->rankings( $method, $path, $params );
        if ( is_wp_error( $response ) && $this->not_deployed( $response ) ) {
            return new WP_Error(
                'not_available',
                __( 'Rank tracking is not available on Statute Cloud yet.', 'statute-seo' ),
                array( 'status' => 501 )
            );
        }

        return $response;
    }

    /**
     * Whether an error means Statute Cloud does not offer the endpoint yet.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from the request.
     *
     * @return bool True for a 404 or 405 answer.
     */
    private function not_deployed( WP_Error $error ): bool {
        $data = $error->get_error_data();
        return is_array( $data ) && in_array( (int) ( $data['status'] ?? 0 ), array( 404, 405 ), true );
    }
}
