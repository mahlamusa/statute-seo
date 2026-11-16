<?php
/**
 * Broken Link Detection service.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Database;
use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Orchestrates broken-link extraction, HTTP checking, and persistence.
 *
 * Reads/writes the {prefix}statute_seo_broken_links table. Reuses
 * {@see LinkExtractor::extract()} for content parsing and site transients
 * for URL-level result caching so the same external URL linked from
 * multiple posts is only HEADed once per cache window.
 *
 * @since 1.0.0
 */
class BrokenLinkService {

    /**
     * Transient prefix for cached per-URL check results.
     *
     * @since 1.0.0
     */
    const CACHE_PREFIX = 'statute_seo_link_check_';

    /**
     * Outbound HTTP request timeout in seconds.
     *
     * @since 1.0.0
     */
    const REQUEST_TIMEOUT = 10;

    /**
     * Minimum delay between requests to the same domain, in seconds.
     *
     * @since 1.0.0
     */
    const PER_DOMAIN_DELAY = 0.2;

    /**
     * Extract the set of checkable URLs referenced in a post's content.
     *
     * Pulls anchor hrefs through {@see LinkExtractor::extract()}, filters them
     * to http/https URLs, resolves protocol-relative and root-relative paths
     * against home_url(), optionally drops external URLs when the user has
     * disabled external checking, and deduplicates the result.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID to inspect.
     *
     * @return string[] Absolute URLs ready for HTTP checking.
     */
    public function extract_links( int $post_id ): array {
        $content = (string) get_post_field( 'post_content', $post_id );
        if ( '' === $content ) {
            return array();
        }

        $check_external = (bool) Settings::get( 'broken_links', 'check_external', true );
        $extracted      = LinkExtractor::extract( $content, true );

        $urls = array();
        foreach ( $extracted['links'] as $link ) {
            if ( 'external' === $link['type'] && ! $check_external ) {
                continue;
            }

            $absolute = $this->resolve_url( (string) $link['url'] );
            if ( '' === $absolute || ! $this->is_checkable_url( $absolute ) ) {
                continue;
            }

            $urls[ $absolute ] = $absolute;
        }

        return array_values( $urls );
    }

    /**
     * Whether a URL is eligible for broken-link checking.
     *
     * Only http and https URLs are considered checkable; mailto, tel, javascript,
     * fragments, and empty values are rejected.
     *
     * @since 1.0.0
     *
     * @param string $url Candidate URL.
     *
     * @return bool
     */
    public function is_checkable_url( string $url ): bool {
        $url = trim( $url );
        if ( '' === $url ) {
            return false;
        }

        $scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );

        return 'http' === $scheme || 'https' === $scheme;
    }

    /**
     * Resolve a possibly-relative URL to an absolute http(s) URL.
     *
     * Handles protocol-relative URLs (//example.com/path) and root-relative
     * URLs (/path) by joining against home_url(). URLs that already carry a
     * scheme are returned unchanged. Fragments, mailto, tel, and javascript
     * URLs return an empty string so the caller drops them.
     *
     * @since 1.0.0
     *
     * @param string $url Candidate URL.
     *
     * @return string Absolute URL, or '' when the URL is not resolvable.
     */
    public function resolve_url( string $url ): string {
        $url = trim( $url );
        if ( '' === $url ) {
            return '';
        }

        if ( '#' === $url[0] ) {
            return '';
        }

        if ( preg_match( '#^(?:javascript|mailto|tel|skype|sms):#i', $url ) ) {
            return '';
        }

        if ( str_starts_with( $url, '//' ) ) {
            $scheme = (string) wp_parse_url( home_url(), PHP_URL_SCHEME );
            return ( '' !== $scheme ? $scheme : 'https' ) . ':' . $url;
        }

        if ( str_starts_with( $url, '/' ) ) {
            return rtrim( home_url(), '/' ) . $url;
        }

        $scheme = (string) wp_parse_url( $url, PHP_URL_SCHEME );
        if ( '' === $scheme ) {
            return '';
        }

        return $url;
    }

    /**
     * Stable hash used as the index key for the (post_id, url) composite.
     *
     * @since 1.0.0
     *
     * @param string $url URL to hash.
     *
     * @return string sha1 hex digest (40 chars).
     */
    protected function hash_url( string $url ): string {
        return sha1( $url );
    }

    /**
     * Perform a single HTTP check of one URL.
     *
     * Tries HEAD first; on 405 (Method Not Allowed) retries with GET so
     * servers that block HEAD still get checked. WP_Error responses are
     * reported as broken with no status code so the caller can still surface
     * the underlying reason (DNS failure, SSL error, timeout).
     *
     * @since 1.0.0
     *
     * @param string $url Absolute URL to check.
     *
     * @return array{ok: bool, status_code: int|null, error_message: string|null}
     */
    protected function perform_check( string $url ): array {
        $args = array(
            'timeout'     => self::REQUEST_TIMEOUT,
            'redirection' => 5,
            'sslverify'   => true,
            'user-agent'  => 'Statute SEO Broken Link Checker',
        );

        $response = wp_safe_remote_head( $url, $args );
        if ( is_wp_error( $response ) ) {
            return array(
                'ok'            => false,
                'status_code'   => null,
                'error_message' => $this->truncate_error( $response->get_error_message() ),
            );
        }

        $code = (int) wp_remote_retrieve_response_code( $response );

        if ( 405 === $code ) {
            $response = wp_safe_remote_get( $url, $args );
            if ( is_wp_error( $response ) ) {
                return array(
                    'ok'            => false,
                    'status_code'   => null,
                    'error_message' => $this->truncate_error( $response->get_error_message() ),
                );
            }
            $code = (int) wp_remote_retrieve_response_code( $response );
        }

        if ( $code >= 400 ) {
            return array(
                'ok'            => false,
                'status_code'   => $code,
                'error_message' => null,
            );
        }

        return array(
            'ok'            => true,
            'status_code'   => $code,
            'error_message' => null,
        );
    }

    /**
     * Truncate an error message to the column's storage budget.
     *
     * @since 1.0.0
     *
     * @param string $message Raw error message.
     *
     * @return string Message capped at 500 chars.
     */
    private function truncate_error( string $message ): string {
        if ( strlen( $message ) <= 500 ) {
            return $message;
        }
        return substr( $message, 0, 500 );
    }

    /**
     * Read a previously cached check result for a URL.
     *
     * @since 1.0.0
     *
     * @param string $url URL to look up.
     *
     * @return array|null Cached result, or null when no entry exists.
     */
    protected function get_cached_result( string $url ) {
        $cached = get_site_transient( self::CACHE_PREFIX . md5( $url ) );
        if ( ! is_array( $cached ) ) {
            return null;
        }
        return $cached;
    }

    /**
     * Persist a check result in a site transient.
     *
     * @since 1.0.0
     *
     * @param string $url    URL that was checked.
     * @param array  $result Result array from perform_check().
     *
     * @return void
     */
    protected function cache_result( string $url, array $result ): void {
        $days = (int) Settings::get( 'broken_links', 'cache_days', 7 );
        if ( $days < 1 ) {
            $days = 1;
        } elseif ( $days > 30 ) {
            $days = 30;
        }
        set_site_transient( self::CACHE_PREFIX . md5( $url ), $result, $days * DAY_IN_SECONDS );
    }

    /**
     * Check a list of URLs with per-domain rate limiting and result caching.
     *
     * URLs already present in the URL-level transient cache are returned
     * without an outbound request. Requests to the same domain are spaced at
     * least {@see self::PER_DOMAIN_DELAY} seconds apart to be a polite client.
     *
     * @since 1.0.0
     *
     * @param string[] $urls Absolute URLs to check.
     *
     * @return array<string, array> Map of url => check result.
     */
    public function check_links( array $urls ): array {
        $results             = array();
        $domain_last_request = array();

        foreach ( $urls as $url ) {
            $cached = $this->get_cached_result( $url );
            if ( null !== $cached ) {
                $results[ $url ] = $cached;
                continue;
            }

            $domain = (string) wp_parse_url( $url, PHP_URL_HOST );
            if ( '' !== $domain && isset( $domain_last_request[ $domain ] ) ) {
                $elapsed = microtime( true ) - $domain_last_request[ $domain ];
                if ( $elapsed < self::PER_DOMAIN_DELAY ) {
                    usleep( (int) ( ( self::PER_DOMAIN_DELAY - $elapsed ) * 1000000 ) );
                }
            }

            $result          = $this->perform_check( $url );
            $results[ $url ] = $result;
            $this->cache_result( $url, $result );

            if ( '' !== $domain ) {
                $domain_last_request[ $domain ] = microtime( true );
            }
        }

        return $results;
    }

    /**
     * Extract, check, and persist broken links for a post.
     *
     * Compares the fresh broken-link set against existing DB rows for the
     * post. Rows whose URL is no longer broken (URL fixed or removed from
     * content) are deleted. Newly broken URLs are inserted; already-recorded
     * broken URLs have their last_checked / status / error_message updated
     * while preserving the original first_detected timestamp.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post to scan.
     *
     * @return array{checked: int, broken: int, removed: int} Counts useful for callers and logging.
     */
    public function check_post( int $post_id ): array {
        $summary = array(
            'checked' => 0,
            'broken'  => 0,
            'removed' => 0,
        );

        if ( $post_id <= 0 ) {
            return $summary;
        }

        $urls = $this->extract_links( $post_id );
        if ( empty( $urls ) ) {
            $summary['removed'] = $this->delete_rows_for_post( $post_id );
            return $summary;
        }

        $results            = $this->check_links( $urls );
        $summary['checked'] = count( $results );

        $fresh_broken = array();
        foreach ( $results as $url => $result ) {
            if ( empty( $result['ok'] ) ) {
                $fresh_broken[ $this->hash_url( $url ) ] = array(
                    'url'           => $url,
                    'status_code'   => isset( $result['status_code'] ) ? $result['status_code'] : null,
                    'error_message' => isset( $result['error_message'] ) ? $result['error_message'] : null,
                );
            }
        }

        $existing           = $this->get_existing_rows_by_hash( $post_id );
        $summary['broken']  = count( $fresh_broken );
        $summary['removed'] = $this->delete_stale_rows( $post_id, $existing, $fresh_broken );

        $this->upsert_broken_rows( $post_id, $fresh_broken, $existing );

        return $summary;
    }

    /**
     * Read existing broken-link rows for a post, keyed by url_hash.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<string, array{id: int, first_detected: string}>
     */
    private function get_existing_rows_by_hash( int $post_id ): array {
        global $wpdb;

        $table = Database::get_broken_links_table();
        if ( ! Database::table_exists( $table ) ) {
            return array();
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from internal helper; query is prepared.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, url_hash, first_detected FROM {$table} WHERE post_id = %d", $post_id ), ARRAY_A );

        $by_hash = array();
        foreach ( $rows as $row ) {
            $by_hash[ (string) $row['url_hash'] ] = array(
                'id'             => (int) $row['id'],
                'first_detected' => (string) $row['first_detected'],
            );
        }

        return $by_hash;
    }

    /**
     * Delete rows for a post whose URL is no longer in the fresh broken set.
     *
     * @since 1.0.0
     *
     * @param int   $post_id      Post ID.
     * @param array $existing     Rows keyed by url_hash (id, first_detected).
     * @param array $fresh_broken Fresh broken set keyed by url_hash.
     *
     * @return int Number of rows deleted.
     */
    private function delete_stale_rows( int $post_id, array $existing, array $fresh_broken ): int {
        global $wpdb;

        $stale_ids = array();
        foreach ( $existing as $hash => $row ) {
            if ( ! isset( $fresh_broken[ $hash ] ) ) {
                $stale_ids[] = (int) $row['id'];
            }
        }

        if ( empty( $stale_ids ) ) {
            return 0;
        }

        $table        = Database::get_broken_links_table();
        $placeholders = implode( ',', array_fill( 0, count( $stale_ids ), '%d' ) );
        $args         = array_merge( array( $post_id ), $stale_ids );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from internal helper; placeholders generated from integer-cast IDs.
        $deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE post_id = %d AND id IN ({$placeholders})", $args ) );

        return $deleted;
    }

    /**
     * Delete every row for a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return int Number of rows deleted.
     */
    private function delete_rows_for_post( int $post_id ): int {
        global $wpdb;

        $table = Database::get_broken_links_table();
        if ( ! Database::table_exists( $table ) ) {
            return 0;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from internal helper; query is prepared.
        return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE post_id = %d", $post_id ) );
    }

    /**
     * Insert new broken rows or update existing ones in place.
     *
     * Preserves first_detected on rows that already existed for the
     * (post_id, url_hash) pair.
     *
     * @since 1.0.0
     *
     * @param int   $post_id  Post ID.
     * @param array $broken   Fresh broken set keyed by url_hash (url, status_code, error_message).
     * @param array $existing Existing rows keyed by url_hash (id, first_detected).
     *
     * @return void
     */
    private function upsert_broken_rows( int $post_id, array $broken, array $existing ): void {
        global $wpdb;

        $table = Database::get_broken_links_table();
        $now   = current_time( 'mysql', true );

        foreach ( $broken as $hash => $row ) {
            $url = (string) $row['url'];
            // The URL column is varchar(2048); truncate defensively.
            if ( strlen( $url ) > 2048 ) {
                $url = substr( $url, 0, 2048 );
            }

            $data   = array(
                'post_id'       => $post_id,
                'url_hash'      => $hash,
                'url'           => $url,
                'status_code'   => isset( $row['status_code'] ) ? $row['status_code'] : null,
                'error_message' => isset( $row['error_message'] ) ? $row['error_message'] : null,
                'last_checked'  => $now,
                'is_resolved'   => 0,
            );
            $format = array( '%d', '%s', '%s', '%d', '%s', '%s', '%d' );

            if ( isset( $existing[ $hash ] ) ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $wpdb->update is the higher-level safe wrapper.
                $wpdb->update(
                    $table,
                    $data,
                    array( 'id' => (int) $existing[ $hash ]['id'] ),
                    $format,
                    array( '%d' )
                );
            } else {
                $data['first_detected'] = $now;
                $format[]               = '%s';
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $wpdb->insert is the higher-level safe wrapper.
                $wpdb->insert( $table, $data, $format );
            }
        }
    }

    /**
     * Look up the post a broken-link row belongs to.
     *
     * Used by the REST controller's per-link permission check so the
     * controller doesn't need to reach into the table directly.
     *
     * @since 1.0.0
     *
     * @param int $link_id Row ID in the broken_links table.
     *
     * @return int Post ID (0 when the row is unknown).
     */
    public function get_post_id_for_link( int $link_id ): int {
        if ( $link_id <= 0 ) {
            return 0;
        }

        global $wpdb;

        $table = Database::get_broken_links_table();
        if ( ! Database::table_exists( $table ) ) {
            return 0;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from internal helper; query is prepared.
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$table} WHERE id = %d", $link_id ) );
    }

    /**
     * Get broken links currently recorded for a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<int, array> Row arrays in last_checked DESC order.
     */
    public function get_broken_links( int $post_id ): array {
        global $wpdb;

        $table = Database::get_broken_links_table();
        if ( ! Database::table_exists( $table ) ) {
            return array();
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from internal helper; query is prepared.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, post_id, url, status_code, error_message, first_detected, last_checked, is_resolved FROM {$table} WHERE post_id = %d AND is_resolved = 0 ORDER BY last_checked DESC, id DESC", $post_id ), ARRAY_A );

        return array_map(
            static function ( $row ) {
                return array(
                    'id'             => (int) $row['id'],
                    'post_id'        => (int) $row['post_id'],
                    'url'            => (string) $row['url'],
                    'status_code'    => null === $row['status_code'] ? null : (int) $row['status_code'],
                    'error_message'  => null === $row['error_message'] ? null : (string) $row['error_message'],
                    'first_detected' => (string) $row['first_detected'],
                    'last_checked'   => (string) $row['last_checked'],
                    'is_resolved'    => (bool) $row['is_resolved'],
                );
            },
            $rows
        );
    }

    /**
     * Get the count of currently-broken links for a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return int
     */
    public function get_broken_count( int $post_id ): int {
        global $wpdb;

        $table = Database::get_broken_links_table();
        if ( ! Database::table_exists( $table ) ) {
            return 0;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from internal helper; query is prepared.
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE post_id = %d AND is_resolved = 0", $post_id ) );
    }

    /**
     * Get the pages with the most broken links.
     *
     * Used by the SiteAuditor "Pages with Broken Links" widget.
     *
     * @since 1.0.0
     *
     * @param int $limit Maximum number of pages to return.
     *
     * @return array<int, array{post_id: int, title: string, edit_url: string, broken_count: int}>
     */
    public function get_pages_with_broken_links( int $limit = 10 ): array {
        global $wpdb;

        $table = Database::get_broken_links_table();
        if ( ! Database::table_exists( $table ) ) {
            return array();
        }

        $limit = max( 1, min( 100, $limit ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from internal helper; query is prepared.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, COUNT(*) AS broken_count FROM {$table} WHERE is_resolved = 0 GROUP BY post_id ORDER BY broken_count DESC, post_id ASC LIMIT %d", $limit ), ARRAY_A );

        $out = array();
        foreach ( $rows as $row ) {
            $post_id = (int) $row['post_id'];
            $post    = get_post( $post_id );
            if ( ! $post ) {
                continue;
            }
            $out[] = array(
                'post_id'      => $post_id,
                'title'        => (string) get_the_title( $post ),
                'edit_url'     => (string) get_edit_post_link( $post_id, 'raw' ),
                'broken_count' => (int) $row['broken_count'],
            );
        }

        return $out;
    }

    /**
     * Recheck a single broken-link row synchronously.
     *
     * Skips the URL-level cache (force-refresh semantics requested by the
     * editor "Recheck" button) and updates the row in place. When the URL is
     * no longer broken, the row is deleted and the method returns `ok=true`
     * so the caller can drop the entry from its UI.
     *
     * @since 1.0.0
     *
     * @param int $link_id Row ID to recheck.
     *
     * @return array{ok: bool, link_id: int, post_id: int, url: string, status_code: int|null, error_message: string|null, resolved: bool}|null Null when the row does not exist.
     */
    public function recheck_link( int $link_id ): ?array {
        global $wpdb;

        $table = Database::get_broken_links_table();
        if ( ! Database::table_exists( $table ) || $link_id <= 0 ) {
            return null;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from internal helper; query is prepared.
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT id, post_id, url, url_hash FROM {$table} WHERE id = %d", $link_id ), ARRAY_A );

        if ( ! $row ) {
            return null;
        }

        $url = (string) $row['url'];
        // Force a fresh check by ignoring the cached value.
        $result = $this->perform_check( $url );
        $this->cache_result( $url, $result );

        $now = current_time( 'mysql', true );

        if ( ! empty( $result['ok'] ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $wpdb->delete is the higher-level safe wrapper.
            $wpdb->delete( $table, array( 'id' => (int) $row['id'] ), array( '%d' ) );

            return array(
                'ok'            => true,
                'link_id'       => (int) $row['id'],
                'post_id'       => (int) $row['post_id'],
                'url'           => $url,
                'status_code'   => isset( $result['status_code'] ) ? $result['status_code'] : null,
                'error_message' => null,
                'last_checked'  => $now,
                'resolved'      => true,
            );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $wpdb->update is the higher-level safe wrapper.
        $wpdb->update(
            $table,
            array(
                'status_code'   => isset( $result['status_code'] ) ? $result['status_code'] : null,
                'error_message' => isset( $result['error_message'] ) ? $result['error_message'] : null,
                'last_checked'  => $now,
                'is_resolved'   => 0,
            ),
            array( 'id' => (int) $row['id'] ),
            array( '%d', '%s', '%s', '%d' ),
            array( '%d' )
        );

        return array(
            'ok'            => false,
            'link_id'       => (int) $row['id'],
            'post_id'       => (int) $row['post_id'],
            'url'           => $url,
            'status_code'   => isset( $result['status_code'] ) ? $result['status_code'] : null,
            'error_message' => isset( $result['error_message'] ) ? $result['error_message'] : null,
            'last_checked'  => $now,
            'resolved'      => false,
        );
    }

    /**
     * Cleanup hook target for delete_post.
     *
     * Removes every broken-link row associated with the deleted post so the
     * editor panel and dashboard widget don't surface stale data.
     *
     * @since 1.0.0
     *
     * @param int $post_id Deleted post ID.
     *
     * @return void
     */
    public function cleanup_for_post( int $post_id ): void {
        if ( $post_id <= 0 ) {
            return;
        }
        $this->delete_rows_for_post( $post_id );
    }
}
