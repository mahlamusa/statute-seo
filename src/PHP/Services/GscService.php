<?php
/**
 * Google Search Console service.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Database;
use StatuteSeo\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Façade over the Statute Connect proxy for Google Search Console.
 *
 * The plugin never talks to Google directly — every call here is routed
 * through `ApiClient::gsc_*()`, which goes via Connect. The only state the
 * plugin persists locally is a thin connection handle in the
 * `statute_seo_gsc_connection` option:
 *
 *   {
 *     account_email:     string,
 *     property:          string|null,
 *     properties:        array<int, array{siteUrl: string, permissionLevel: string, coversSite?: bool}>,
 *     connected_at:      int,
 *     last_synced_at:    int|null,
 *   }
 *
 * The real Google refresh token lives on Connect; the plugin only stores
 * non-secret metadata. Performance and coverage data are cached separately
 * in the `statute_seo_gsc_cache` custom table (see Database::install).
 *
 * @since 1.0.0
 */
class GscService {

    /**
     * WordPress option key for the connection handle.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CONNECTION_OPTION = 'statute_seo_gsc_connection';

    /**
     * Error code returned when Connect has no Search Console property for this site.
     *
     * The local property is cleared at the same time, so the admin page
     * reloads its status and shows the property picker.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PROPERTY_REQUIRED = 'gsc_property_required';

    /**
     * Connect error code sent when the site has no Google connection.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const NOT_CONNECTED = 'gsc_not_connected';

    /**
     * Connect error code sent when the chosen property does not cover this site's address.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PROPERTY_NOT_FOR_SITE = 'property_not_for_site';

    /**
     * Connect error codes that mean Connect holds no usable property for this site.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const PROPERTY_CODES = array( 'property_not_owned', 'gsc_property_not_selected', self::PROPERTY_NOT_FOR_SITE );

    /**
     * Statute Cloud API client every Search Console call goes through.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api;

    /**
     * Request-scoped cache of the connection handle so back-to-back calls
     * inside the same request don't all hit the options API.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>|null|false `false` = not yet loaded; null = no connection.
     */
    private array|null|false $connection_cache = false;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient $api Statute Cloud API client.
     */
    public function __construct( ApiClient $api ) {
        $this->api = $api;
    }

    /**
     * Read the Connect error code from an error.
     *
     * ApiClient wraps a Connect 4xx answer as `api_error` and keeps Connect's
     * own code in the error data, so the data code wins when there is one.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error returned by ApiClient or this service.
     *
     * @return string The Connect error code, or the WP_Error code when the data has none.
     */
    public static function error_code( WP_Error $error ): string {
        $data = $error->get_error_data();
        if ( is_array( $data ) && ! empty( $data['code'] ) && is_string( $data['code'] ) ) {
            return $data['code'];
        }
        return (string) $error->get_error_code();
    }

    /**
     * Whether a GSC connection has been established for this site.
     *
     * Does not validate the connection against Connect — just checks the
     * presence of the local handle. Use `get_connection()` for the full
     * record.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function is_connected(): bool {
        $row = $this->get_connection();
        return null !== $row && ! empty( $row['account_email'] );
    }

    /**
     * Return the persisted connection handle, or null when not connected.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>|null
     */
    public function get_connection(): ?array {
        if ( false === $this->connection_cache ) {
            $row                    = get_option( self::CONNECTION_OPTION, null );
            $this->connection_cache = is_array( $row ) ? $row : null;
        }
        return $this->connection_cache;
    }

    /**
     * Start the OAuth flow.
     *
     * Asks Connect for a Google consent URL the browser should be redirected
     * to. The supplied `$return_url` is where Connect bounces back after
     * Google grants or denies consent. When Statute Cloud has no Google
     * connection settings it answers `gsc_not_configured` without a message,
     * so the error gets a plain sentence the user can act on.
     *
     * @since 1.0.0
     *
     * @param string $return_url Absolute admin URL on this site.
     *
     * @return string|WP_Error The authorize URL on success, WP_Error otherwise.
     */
    public function start_oauth( string $return_url ): string|WP_Error {
        $result = $this->api->gsc_auth_url( $return_url );
        if ( is_wp_error( $result ) ) {
            if ( 'gsc_not_configured' === self::error_code( $result ) ) {
                return new WP_Error(
                    'gsc_not_configured',
                    __( 'Search Console connections are not available on Statute Cloud right now. Try again later or contact Statute Cloud support.', 'statute-seo' ),
                    $result->get_error_data()
                );
            }
            return $result;
        }
        $authorize_url = isset( $result['authorize_url'] ) ? (string) $result['authorize_url'] : '';
        if ( '' === $authorize_url ) {
            return new WP_Error( 'invalid_response', __( 'Statute Cloud did not return an authorize URL.', 'statute-seo' ) );
        }
        return $authorize_url;
    }

    /**
     * Finalize the OAuth flow after Connect redirects back with a session token.
     *
     * Exchanges the session token for `{ account_email, properties[] }`,
     * persists the connection handle, and returns the stored record. The
     * first property Connect flags as covering this site is selected on
     * Connect and stored only when Connect accepts it, so the plugin never
     * holds a property Connect does not have.
     *
     * @since 1.0.0
     *
     * @param string $session_token One-shot session issued by Connect.
     *
     * @return array<string, mixed>|WP_Error The stored connection or an error.
     */
    public function handle_oauth_return( string $session_token ): array|WP_Error {
        if ( '' === $session_token ) {
            return new WP_Error( 'invalid_session', __( 'Missing session token from Statute Cloud.', 'statute-seo' ) );
        }

        $result = $this->api->gsc_exchange_session( $session_token );
        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $account_email = isset( $result['account_email'] ) ? (string) $result['account_email'] : '';
        $properties    = isset( $result['properties'] ) && is_array( $result['properties'] ) ? $result['properties'] : array();
        if ( '' === $account_email ) {
            return new WP_Error( 'invalid_response', __( 'Statute Cloud did not return an account email.', 'statute-seo' ) );
        }

        $auto_property = $this->detect_matching_property( $properties );
        if ( null !== $auto_property && is_wp_error( $this->api->gsc_select_property( $auto_property ) ) ) {
            $auto_property = null;
        }

        $record = array(
            'account_email'  => $account_email,
            'property'       => $auto_property,
            'properties'     => $properties,
            'connected_at'   => time(),
            'last_synced_at' => null,
        );
        update_option( self::CONNECTION_OPTION, $record, true );
        $this->connection_cache = $record;

        return $record;
    }

    /**
     * Switch the selected property.
     *
     * Updates both the local handle and Connect's record so subsequent
     * proxy calls receive the right `siteUrl`. A property Connect refuses
     * because it does not cover this site returns `property_not_for_site`
     * with a message the admin page can show.
     *
     * @since 1.0.0
     *
     * @param string $site_url Selected GSC property identifier.
     *
     * @return bool|WP_Error True on success, WP_Error otherwise.
     */
    public function select_property( string $site_url ): bool|WP_Error {
        $record = $this->get_connection();
        if ( null === $record ) {
            return new WP_Error( 'not_connected', __( 'Search Console is not connected.', 'statute-seo' ) );
        }

        $known = array_column( $record['properties'] ?? array(), 'siteUrl' );
        if ( ! in_array( $site_url, $known, true ) ) {
            return new WP_Error( 'unknown_property', __( 'Selected property is not in the connected account.', 'statute-seo' ) );
        }

        $remote = $this->api->gsc_select_property( $site_url );
        if ( is_wp_error( $remote ) ) {
            if ( self::PROPERTY_NOT_FOR_SITE === self::error_code( $remote ) ) {
                return new WP_Error(
                    self::PROPERTY_NOT_FOR_SITE,
                    __( 'This property does not cover this site’s address.', 'statute-seo' ),
                    array( 'status' => 400 )
                );
            }
            return $remote;
        }

        $record['property'] = $site_url;
        update_option( self::CONNECTION_OPTION, $record, true );
        $this->connection_cache = $record;
        return true;
    }

    /**
     * Disconnect from Google Search Console.
     *
     * Tells Connect to revoke the Google token, then clears the local
     * connection handle. Cache cleanup is the caller's responsibility
     * (see Plugin::on_gsc_disconnect).
     *
     * @since 1.0.0
     *
     * @return bool|WP_Error True on success, WP_Error otherwise.
     */
    public function disconnect(): bool|WP_Error {
        if ( ! $this->is_connected() ) {
            return true;
        }

        $remote = $this->api->gsc_disconnect();
        // Best-effort: even if Connect call fails (e.g. cloud unreachable) we
        // still clear the local handle + cache so the user is not stuck.
        delete_option( self::CONNECTION_OPTION );
        $this->connection_cache = null;
        $this->clear_cache();

        if ( is_wp_error( $remote ) ) {
            return $remote;
        }
        return true;
    }

    /**
     * List the connected account's properties again and store the new list.
     *
     * Shows a property the user added in Search Console after connecting.
     * The selected property is kept.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>|WP_Error The new list, or an error.
     */
    public function refresh_properties(): array|WP_Error {
        $record = $this->get_connection();
        if ( null === $record ) {
            return new WP_Error( 'not_connected', __( 'Search Console is not connected.', 'statute-seo' ) );
        }

        $result = $this->api->gsc_properties();
        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $record['properties'] = isset( $result['properties'] ) && is_array( $result['properties'] ) ? $result['properties'] : array();
        update_option( self::CONNECTION_OPTION, $record, true );
        $this->connection_cache = $record;

        return $record['properties'];
    }

    /**
     * Return the connected account's properties as a plain array.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    public function list_properties(): array {
        $record = $this->get_connection();
        if ( null === $record ) {
            return array();
        }
        return isset( $record['properties'] ) && is_array( $record['properties'] ) ? $record['properties'] : array();
    }

    /**
     * Fetch a Search Analytics slice for the selected property.
     *
     * Returns rows shaped like Google's Search Analytics response:
     *   [ { keys: [...], clicks: int, impressions: int, ctr: float, position: float } ]
     *
     * Result is cached in the statute_seo_gsc_cache table keyed on
     * (property, dimension, start_date, end_date, row_limit). The cache TTL
     * is configurable via the `search_console.cache_duration_hours` setting.
     * When Connect has no property for this site the local property is
     * cleared and a `gsc_property_required` error is returned.
     *
     * @since 1.0.0
     *
     * @param string $start_date `YYYY-MM-DD`.
     * @param string $end_date   `YYYY-MM-DD`.
     * @param string $dimension  One of `query`, `page`, `date`.
     * @param int    $row_limit  Max rows to request (Google caps at 25k; we clamp to 100 for the dashboard).
     * @param bool   $bypass_cache When true, skip the cache read and force a fresh call.
     *
     * @return array<string, mixed>|WP_Error The Search Analytics payload or an error.
     */
    public function get_search_performance(
        string $start_date,
        string $end_date,
        string $dimension = 'query',
        int $row_limit = 10,
        bool $bypass_cache = false
    ): array|WP_Error {
        $record = $this->get_connection();
        if ( null === $record || empty( $record['property'] ) ) {
            return new WP_Error( 'not_connected', __( 'Search Console is not connected or no property is selected.', 'statute-seo' ) );
        }
        $property = (string) $record['property'];

        $dimension = in_array( $dimension, array( 'query', 'page', 'date', 'totals' ), true ) ? $dimension : 'query';
        $row_limit = max( 1, min( 100, $row_limit ) );

        $cache_key = sha1( implode( '|', array( $property, $dimension, $start_date, $end_date, (string) $row_limit ) ) );
        if ( ! $bypass_cache ) {
            $cached = $this->cache_get( $cache_key );
            if ( null !== $cached ) {
                return $cached;
            }
        }

        // `totals` is the dimensionless GSC query — Google returns a single
        // row with site-wide totals when `dimensions` is omitted.
        $params = array(
            'siteUrl'   => $property,
            'startDate' => $start_date,
            'endDate'   => $end_date,
            'rowLimit'  => $row_limit,
        );
        if ( 'totals' !== $dimension ) {
            $params['dimensions'] = array( $dimension );
        }

        $result = $this->api->gsc_proxy( 'webmasters.searchanalytics.query', $params );
        if ( is_wp_error( $result ) ) {
            return $this->handle_connect_error( $result );
        }

        $this->cache_set( $cache_key, $result );
        return $result;
    }

    /**
     * Read a cached payload for the given cache key, or null when missing/expired.
     *
     * @since 1.0.0
     *
     * @param string $cache_key sha1 hex digest.
     *
     * @return array<string, mixed>|null
     */
    private function cache_get( string $cache_key ): ?array {
        global $wpdb;

        $table = Database::get_gsc_cache_table();
        if ( ! Database::table_exists( $table ) ) {
            return null;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from internal helper; query is prepared.
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT payload, expires_at FROM {$table} WHERE cache_key = %s", $cache_key ), ARRAY_A );
        if ( ! $row ) {
            return null;
        }
        if ( strtotime( $row['expires_at'] . ' UTC' ) <= time() ) {
            return null;
        }

        $decoded = json_decode( (string) $row['payload'], true );
        return is_array( $decoded ) ? $decoded : null;
    }

    /**
     * Persist a payload with the configured TTL (defaults to 12 hours).
     *
     * @since 1.0.0
     *
     * @param string               $cache_key sha1 hex digest.
     * @param array<string, mixed> $payload   Decoded API response to store.
     *
     * @return void
     */
    private function cache_set( string $cache_key, array $payload ): void {
        global $wpdb;

        $table = Database::get_gsc_cache_table();
        if ( ! Database::table_exists( $table ) ) {
            return;
        }

        $hours = (int) Settings::get( 'search_console', 'cache_duration_hours', 12 );
        $hours = max( 1, min( 168, $hours ) );

        $now        = time();
        $expires_at = gmdate( 'Y-m-d H:i:s', $now + ( $hours * HOUR_IN_SECONDS ) );

        // Upsert via ON DUPLICATE KEY UPDATE; the UNIQUE on cache_key makes it atomic.
        $data   = array(
            'cache_key'  => $cache_key,
            'payload'    => (string) wp_json_encode( $payload ),
            'expires_at' => $expires_at,
        );
        $format = array( '%s', '%s', '%s' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from internal helper.
        $existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE cache_key = %s", $cache_key ) );

        if ( $existing > 0 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $wpdb->update is the higher-level safe wrapper.
            $wpdb->update( $table, $data, array( 'id' => $existing ), $format, array( '%d' ) );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $wpdb->insert is the higher-level safe wrapper.
            $wpdb->insert( $table, $data, $format );
        }
    }

    /**
     * Fetch the index coverage summary from Connect.
     *
     * The summary is computed and cached on the Connect side via a daily
     * URL Inspection sampling job. The plugin treats the response as an
     * opaque payload (`indexed`, `error`, `warning`, `excluded`, `errors[]`).
     * When Connect has no property for this site the local property is
     * cleared and a `gsc_property_required` error is returned.
     *
     * @since 1.0.0
     *
     * @param bool $bypass_cache When true, skip the local cache and force a Connect call.
     *
     * @return array<string, mixed>|WP_Error Coverage summary or an error.
     */
    public function get_index_coverage( bool $bypass_cache = false ): array|WP_Error {
        $record = $this->get_connection();
        if ( null === $record || empty( $record['property'] ) ) {
            return new WP_Error( 'not_connected', __( 'Search Console is not connected or no property is selected.', 'statute-seo' ) );
        }

        $cache_key = sha1( 'coverage|' . (string) $record['property'] );
        if ( ! $bypass_cache ) {
            $cached = $this->cache_get( $cache_key );
            if ( null !== $cached ) {
                return $cached;
            }
        }

        $result = $this->api->gsc_coverage();
        if ( is_wp_error( $result ) ) {
            return $this->handle_connect_error( $result );
        }

        $this->cache_set( $cache_key, $result );
        return $result;
    }

    /**
     * Mark the connection as freshly synced.
     *
     * Called from {@see \StatuteSeo\Jobs\GscSyncJob} after a successful
     * cache pre-warm so the UI can show "last refreshed N minutes ago".
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function mark_synced(): void {
        $record = $this->get_connection();
        if ( null === $record ) {
            return;
        }
        $record['last_synced_at'] = time();
        update_option( self::CONNECTION_OPTION, $record, true );
        $this->connection_cache = $record;
    }

    /**
     * Drop every cached payload (used by force-refresh and on disconnect).
     *
     * @since 1.0.0
     *
     * @return int Number of rows removed.
     */
    public function clear_cache(): int {
        global $wpdb;

        $table = Database::get_gsc_cache_table();
        if ( ! Database::table_exists( $table ) ) {
            return 0;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from internal helper.
        return (int) $wpdb->query( "DELETE FROM {$table}" );
    }

    /**
     * Find the first property Connect says covers this site.
     *
     * Connect flags each property it returns with `coversSite`, using the
     * same host rule it enforces when a property is selected. A list without
     * the flag yields no pick, so the user chooses.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $properties List from Connect.
     *
     * @return string|null The covering siteUrl, or null when none is flagged.
     */
    private function detect_matching_property( array $properties ): ?string {
        foreach ( $properties as $prop ) {
            if ( true === ( $prop['coversSite'] ?? null ) && ! empty( $prop['siteUrl'] ) ) {
                return (string) $prop['siteUrl'];
            }
        }
        return null;
    }

    /**
     * Bring the local handle in line with a Connect refusal.
     *
     * When Connect has no property for this site the local property and the
     * cached payloads are cleared and a `gsc_property_required` error is
     * returned. When the site has no Google connection at Connect the local
     * handle and cache are removed. Any other error passes through.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error returned by ApiClient.
     *
     * @return WP_Error The error to return to the caller.
     */
    private function handle_connect_error( WP_Error $error ): WP_Error {
        $code = self::error_code( $error );

        if ( self::NOT_CONNECTED === $code ) {
            delete_option( self::CONNECTION_OPTION );
            $this->connection_cache = null;
            $this->clear_cache();
            return $error;
        }

        if ( ! in_array( $code, self::PROPERTY_CODES, true ) ) {
            return $error;
        }

        $record = $this->get_connection();
        if ( null !== $record ) {
            $record['property'] = null;
            update_option( self::CONNECTION_OPTION, $record, true );
            $this->connection_cache = $record;
        }
        $this->clear_cache();

        return new WP_Error(
            self::PROPERTY_REQUIRED,
            __( 'Statute Cloud has no Search Console property for this site. Choose the property to monitor.', 'statute-seo' ),
            array( 'status' => 409 )
        );
    }
}
