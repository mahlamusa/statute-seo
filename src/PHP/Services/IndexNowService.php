<?php
namespace SeoMaestro\Services;

use SeoMaestro\Settings;

/**
 * IndexNow API integration service.
 */
class IndexNowService {

    const HISTORY_OPTION = 'seo_maestro_indexnow_history';
    const HISTORY_LIMIT  = 1000;
    const API_ENDPOINT   = 'https://api.indexnow.org/indexnow';

    /**
     * Submit URLs to the IndexNow API.
     *
     * @param array  $urls   Array of URLs to submit.
     * @param string $source Submission source ('manual' or 'auto').
     * @return array Array of per-URL results with 'url' and 'response_code'.
     */
    public function submit_urls( array $urls, string $source = 'manual' ): array {
        $api_key = $this->get_api_key();
        if ( empty( $api_key ) ) {
            return array();
        }

        $host       = wp_parse_url( home_url(), PHP_URL_HOST );
        $valid_urls = $this->validate_urls( $urls );

        if ( empty( $valid_urls ) ) {
            return array();
        }

        $body = wp_json_encode(
            array(
                'host'        => $host,
                'key'         => $api_key,
                'keyLocation' => home_url( '/' . $api_key . '.txt' ),
                'urlList'     => array_values( $valid_urls ),
            )
        );

        $response = wp_remote_post(
            self::API_ENDPOINT,
            array(
                'timeout' => 15,
                'headers' => array(
                    'Content-Type' => 'application/json; charset=utf-8',
                ),
                'body'    => $body,
            )
        );

        $response_code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

        $results = array();
        foreach ( $valid_urls as $url ) {
            $results[] = array(
                'url'           => $url,
                'response_code' => $response_code,
            );
            $this->log_submission( $url, $response_code, $source );
        }

        return $results;
    }

    /**
     * Get the IndexNow API key, auto-generating if empty.
     *
     * @return string The API key (UUID format).
     */
    public function get_api_key(): string {
        $key = Settings::get( 'instant_indexing', 'api_key', '' );
        if ( empty( $key ) ) {
            $key = $this->regenerate_key();
        }
        return $key;
    }

    /**
     * Generate a new API key and save it.
     *
     * @return string The new API key.
     */
    public function regenerate_key(): string {
        $key     = wp_generate_uuid4();
        $current = get_option( Settings::OPTION_KEY, array() );
        if ( ! is_array( $current ) ) {
            $current = array();
        }
        if ( ! isset( $current['instant_indexing'] ) || ! is_array( $current['instant_indexing'] ) ) {
            $current['instant_indexing'] = array();
        }
        $current['instant_indexing']['api_key'] = $key;
        update_option( Settings::OPTION_KEY, $current );

        flush_rewrite_rules();

        return $key;
    }

    /**
     * Check if the key verification file is accessible.
     *
     * @return array{status_code: int, url: string}
     */
    public function check_key_file(): array {
        $key = $this->get_api_key();
        $url = home_url( '/' . $key . '.txt' );

        $response    = wp_remote_get(
            $url,
            array(
                'timeout'   => 10,
                'sslverify' => false,
            )
        );
        $status_code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

        return array(
            'status_code' => $status_code,
            'url'         => $url,
        );
    }

    /**
     * Log a submission to history.
     *
     * @param string $url           The submitted URL.
     * @param int    $response_code HTTP response code from IndexNow.
     * @param string $source        'manual' or 'auto'.
     */
    public function log_submission( string $url, int $response_code, string $source ): void {
        $history = get_option( self::HISTORY_OPTION, array() );
        if ( ! is_array( $history ) ) {
            $history = array();
        }

        array_unshift(
            $history,
            array(
                'url'           => esc_url_raw( $url ),
                'response_code' => $response_code,
                'source'        => in_array( $source, array( 'manual', 'auto' ), true ) ? $source : 'manual',
                'timestamp'     => current_time( 'mysql', true ),
            )
        );

        if ( count( $history ) > self::HISTORY_LIMIT ) {
            $history = array_slice( $history, 0, self::HISTORY_LIMIT );
        }

        update_option( self::HISTORY_OPTION, $history, false );
    }

    /**
     * Get paginated submission history with optional filtering.
     *
     * @param string $filter   'all', 'manual', or 'auto'.
     * @param int    $page     Page number (1-based).
     * @param int    $per_page Items per page.
     * @return array{items: array, total: int, pages: int}
     */
    public function get_history( string $filter = 'all', int $page = 1, int $per_page = 20 ): array {
        $history = get_option( self::HISTORY_OPTION, array() );
        if ( ! is_array( $history ) ) {
            $history = array();
        }

        if ( 'all' !== $filter && in_array( $filter, array( 'manual', 'auto' ), true ) ) {
            $history = array_values(
                array_filter(
                    $history,
                    function ( $entry ) use ( $filter ) {
                        return isset( $entry['source'] ) && $entry['source'] === $filter;
                    }
                )
            );
        }

        $total  = count( $history );
        $pages  = (int) ceil( $total / max( 1, $per_page ) );
        $offset = ( max( 1, $page ) - 1 ) * $per_page;
        $items  = array_slice( $history, $offset, $per_page );

        return array(
            'items' => $items,
            'total' => $total,
            'pages' => $pages,
        );
    }

    /**
     * Clear all submission history.
     */
    public function clear_history(): void {
        delete_option( self::HISTORY_OPTION );
    }

    /**
     * Validate URLs belong to the current host.
     *
     * @param array $urls Raw URLs.
     * @return array Valid URLs.
     */
    private function validate_urls( array $urls ): array {
        $site_host = wp_parse_url( home_url(), PHP_URL_HOST );
        $valid     = array();

        foreach ( $urls as $url ) {
            $url = esc_url_raw( trim( $url ) );
            if ( empty( $url ) ) {
                continue;
            }
            $parsed_host = wp_parse_url( $url, PHP_URL_HOST );
            if ( $parsed_host && strtolower( $parsed_host ) === strtolower( $site_host ) ) {
                $valid[] = $url;
            }
        }

        return $valid;
    }

    /**
     * Queue a URL for batched auto-submission via transient + scheduled event.
     *
     * @param string $url The URL to queue.
     */
    public function queue_url_for_submission( string $url ): void {
        $transient_key = 'seo_maestro_indexnow_queue';
        $queue         = get_transient( $transient_key );
        if ( ! is_array( $queue ) ) {
            $queue = array();
        }

        $queue[] = $url;
        $queue   = array_unique( $queue );

        set_transient( $transient_key, $queue, 60 );

        if ( ! wp_next_scheduled( 'seo_maestro_indexnow_batch_submit' ) ) {
            wp_schedule_single_event( time() + 30, 'seo_maestro_indexnow_batch_submit' );
        }
    }

    /**
     * Process the batched URL queue (called by scheduled event).
     */
    public static function process_batch_queue(): void {
        $transient_key = 'seo_maestro_indexnow_queue';
        $queue         = get_transient( $transient_key );
        if ( ! is_array( $queue ) || empty( $queue ) ) {
            return;
        }

        delete_transient( $transient_key );

        $service = new self();
        $service->submit_urls( $queue, 'auto' );
    }
}
