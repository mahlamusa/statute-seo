<?php
namespace StatuteSeo;

use StatuteSeo\Services\RedirectionService;

/**
 * Handles custom database table creation and management.
 *
 * @since 1.0.0
 */
class Database {

    /**
     * Current database schema version.
     *
     * From the first tagged release on, bump it whenever a create_*_table()
     * helper changes so existing installs run install() again through
     * maybe_upgrade(). tables_exist() confirms only that the tables exist, so
     * a bump that only adds columns or indexes needs its own completion check
     * in install(). Until that release it stays 1.0 and table changes reach a
     * site only when the plugin is activated again.
     *
     * @since 1.0.0
     */
    const SCHEMA_VERSION = '1.0';

    /**
     * Option holding the schema version the site's tables were built with.
     *
     * @since 1.0.0
     */
    const SCHEMA_VERSION_OPTION = 'statute_seo_db_version';

    /**
     * Transient set while a failed schema upgrade waits before its retry.
     *
     * @since 1.0.0
     */
    const UPGRADE_RETRY_TRANSIENT = 'statute_seo_db_upgrade_retry';

    /**
     * Create or upgrade the custom tables.
     *
     * Runs every create_*_table() helper. dbDelta() handles add-column /
     * add-index changes idempotently, so this is safe to repeat. Records the
     * schema version once every table exists; otherwise the failed install
     * is retried after UPGRADE_RETRY_TRANSIENT expires. Clears the cached
     * redirect list, which may hold rows read before the upgrade.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function install(): void {
        self::create_404_logs_table();
        self::create_broken_links_table();
        self::create_gsc_cache_table();
        self::create_redirections_table();
        self::create_redirect_hits_table();
        self::create_ai_runs_table();
        self::create_ai_conversations_table();
        self::create_ai_messages_table();
        self::create_ability_log_table();

        if ( self::tables_exist() ) {
            update_option( self::SCHEMA_VERSION_OPTION, self::SCHEMA_VERSION, true );
        } else {
            set_transient( self::UPGRADE_RETRY_TRANSIENT, 1, 15 * MINUTE_IN_SECONDS );
        }

        RedirectionService::clear_cache();
    }

    /**
     * Run install() when the stored schema version is not the current one.
     *
     * A plugin update does not fire the activation hook, so without this an
     * updated install keeps its old tables and queries for new columns fail.
     * Runs on plugins_loaded, before any front-end redirect lookup. Waits
     * while a failed upgrade backs off, so a database user without ALTER
     * rights does not rerun dbDelta() on every request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function maybe_upgrade(): void {
        if ( self::SCHEMA_VERSION === get_option( self::SCHEMA_VERSION_OPTION ) || get_transient( self::UPGRADE_RETRY_TRANSIENT ) ) {
            return;
        }

        self::install();
    }

    /**
     * Whether every table the plugin creates exists.
     *
     * The install records the schema version only when this is true, so a
     * table dbDelta() could not create is tried again later.
     *
     * @since 1.0.0
     *
     * @return bool True when all tables exist.
     */
    public static function tables_exist(): bool {
        foreach ( self::tables() as $table ) {
            if ( ! self::table_exists( $table ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Create or update a table from its CREATE TABLE statement.
     *
     * Loads dbDelta() from wp-admin when it is not loaded yet.
     *
     * @since 1.0.0
     *
     * @param string $sql CREATE TABLE statement.
     *
     * @return void
     */
    private static function apply_schema( string $sql ): void {
        if ( ! function_exists( 'dbDelta' ) ) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        dbDelta( $sql );
    }

    /**
     * Create or upgrade the 404 logs table.
     *
     * Runs through dbDelta() so additive schema changes (new columns or
     * indexes) are applied idempotently on activation. The
     * (status, created_at) composite index supports
     * EmailReportJob::count_404s_since() at scale. Every write sets both
     * times with the site time, so updated_at does not follow the database
     * clock on update.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private static function create_404_logs_table(): void {
        global $wpdb;

        $table_name      = $wpdb->prefix . 'statute_seo_404_logs';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            uri varchar(255) NOT NULL,
            hits int(10) unsigned NOT NULL DEFAULT 1,
            status varchar(20) NOT NULL DEFAULT 'active',
            redirect_to varchar(2048) DEFAULT NULL,
            redirect_type int(3) unsigned DEFAULT NULL,
            referer varchar(255) DEFAULT NULL,
            user_agent varchar(255) DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY uri (uri),
            KEY status (status),
            KEY status_created (status, created_at)
        ) $charset_collate;";

        self::apply_schema( $sql );
    }

    /**
     * Get the 404 logs table name.
     *
     * @return string
     */
    public static function get_404_logs_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'statute_seo_404_logs';
    }

    /**
     * Create or upgrade the broken links table.
     *
     * Stores one row per (post_id, url) pair flagged as broken by the broken
     * link detection service. Uses dbDelta() so additive schema tweaks stay
     * idempotent on activation. The url_hash column carries a sha1 of the
     * URL so the (post_id, url_hash) composite stays indexable even when
     * url itself exceeds index length limits on utf8mb4.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private static function create_broken_links_table(): void {
        global $wpdb;

        $table_name      = $wpdb->prefix . 'statute_seo_broken_links';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            post_id bigint(20) unsigned NOT NULL,
            url_hash char(40) NOT NULL,
            url varchar(2048) NOT NULL,
            status_code smallint(5) unsigned DEFAULT NULL,
            error_message varchar(500) DEFAULT NULL,
            first_detected datetime NOT NULL,
            last_checked datetime NOT NULL,
            is_resolved tinyint(1) NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY post_url (post_id, url_hash),
            KEY is_resolved (is_resolved),
            KEY last_checked (last_checked)
        ) $charset_collate;";

        self::apply_schema( $sql );
    }

    /**
     * Get the broken links table name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public static function get_broken_links_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'statute_seo_broken_links';
    }

    /**
     * Create or upgrade the Google Search Console cache table.
     *
     * Stores opaque JSON-encoded payloads keyed by a sha1 of the query
     * parameters (property + dimension + date range). dbDelta() keeps
     * add-column / add-index changes idempotent across activations.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private static function create_gsc_cache_table(): void {
        global $wpdb;

        $table_name      = $wpdb->prefix . 'statute_seo_gsc_cache';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            cache_key char(40) NOT NULL,
            payload longtext NOT NULL,
            expires_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY cache_key (cache_key),
            KEY expires_at (expires_at)
        ) $charset_collate;";

        self::apply_schema( $sql );
    }

    /**
     * Get the GSC cache table name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public static function get_gsc_cache_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'statute_seo_gsc_cache';
    }

    /**
     * Create or upgrade the redirections table.
     *
     * Stores one row per managed URL redirect. source_hash is a
     * sha1 of source_url so the UNIQUE key works regardless of charset/length
     * limits — varchar(2048) cannot be indexed directly under utf8mb4 even
     * with the 191-char prefix workaround. dbDelta() keeps add-column /
     * add-index changes idempotent across activations.
     *
     * The is_regex, conditions and group_id columns carry Statute SEO Pro
     * extension data (regex matching, conditional rules, redirect groups).
     * They are written through RedirectionService and read by the
     * statute_seo_redirect_match / statute_seo_redirect_pre_process filters;
     * the free plugin leaves them untouched otherwise.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private static function create_redirections_table(): void {
        global $wpdb;

        $table_name      = $wpdb->prefix . 'statute_seo_redirections';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            source_url varchar(2048) NOT NULL,
            source_hash char(40) NOT NULL,
            target_url varchar(2048) DEFAULT NULL,
            header_code smallint(5) unsigned NOT NULL DEFAULT 301,
            status varchar(20) NOT NULL DEFAULT 'active',
            position int(10) unsigned NOT NULL DEFAULT 0,
            is_regex tinyint(1) NOT NULL DEFAULT 0,
            conditions longtext,
            group_id bigint(20) unsigned DEFAULT NULL,
            hits int(10) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            last_accessed datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY source_hash (source_hash),
            KEY status (status),
            KEY position (position),
            KEY group_id (group_id)
        ) $charset_collate;";

        self::apply_schema( $sql );
    }

    /**
     * Get the redirections table name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public static function get_redirections_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'statute_seo_redirections';
    }

    /**
     * Create or upgrade the redirect hits table.
     *
     * One row per individual redirect hit so admins can see the access trail
     * for a redirect. IP is stored hashed (wp_hash) for privacy; the row is
     * pruned by RedirectHitsPruneJob after the configured retention window.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private static function create_redirect_hits_table(): void {
        global $wpdb;

        $table_name      = $wpdb->prefix . 'statute_seo_redirect_hits';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            redirect_id bigint(20) unsigned NOT NULL,
            ip_hash varchar(64) NOT NULL,
            user_agent varchar(500) DEFAULT NULL,
            referer varchar(2048) DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY redirect_id (redirect_id),
            KEY created_at (created_at)
        ) $charset_collate;";

        self::apply_schema( $sql );
    }

    /**
     * Get the redirect hits table name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public static function get_redirect_hits_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'statute_seo_redirect_hits';
    }

    /**
     * Create or upgrade the AI runs table.
     *
     * One row per finished or stopped Content AI run: inline command, writing
     * tool, article, chat reply, image or voice. Holds what the AI wrote on
     * this site, so it can be listed, exported and erased per user. The
     * `input` and `sources` columns hold JSON. A run Statute Cloud
     * identified is unique per user, so two saves of the same run can never
     * add two rows; a run without a cloud run ID stores NULL there, which
     * the unique key allows any number of times.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private static function create_ai_runs_table(): void {
        global $wpdb;

        $table_name      = self::get_ai_runs_table();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            post_id bigint(20) unsigned NOT NULL DEFAULT 0,
            kind varchar(16) NOT NULL,
            tool varchar(64) NOT NULL DEFAULT '',
            voice_id varchar(64) NOT NULL DEFAULT '',
            language varchar(16) NOT NULL DEFAULT '',
            tier varchar(16) NOT NULL DEFAULT '',
            input longtext DEFAULT NULL,
            output longtext DEFAULT NULL,
            sources longtext DEFAULT NULL,
            words int(10) unsigned NOT NULL DEFAULT 0,
            credits int(10) unsigned NOT NULL DEFAULT 0,
            status varchar(16) NOT NULL DEFAULT 'done',
            cloud_run_id varchar(64) DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY user_run (user_id,cloud_run_id),
            KEY user_created (user_id,created_at),
            KEY post_id (post_id),
            KEY created_at (created_at)
        ) $charset_collate;";

        self::apply_schema( $sql );
    }

    /**
     * Get the AI runs table name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public static function get_ai_runs_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'statute_seo_ai_runs';
    }

    /**
     * Create or upgrade the AI chat conversations table.
     *
     * One row per chat a user had about a post in the drawer Chat tab. The
     * messages are in the AI messages table.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private static function create_ai_conversations_table(): void {
        global $wpdb;

        $table_name      = self::get_ai_conversations_table();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            post_id bigint(20) unsigned NOT NULL DEFAULT 0,
            title varchar(255) NOT NULL DEFAULT '',
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY user_post (user_id,post_id)
        ) $charset_collate;";

        self::apply_schema( $sql );
    }

    /**
     * Get the AI chat conversations table name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public static function get_ai_conversations_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'statute_seo_ai_conversations';
    }

    /**
     * Create or upgrade the AI chat messages table.
     *
     * One row per message in a chat conversation: the user's question or the
     * AI's reply. A reply names the AI run that wrote it (`run_id`, a row of
     * the AI runs table), or 0.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private static function create_ai_messages_table(): void {
        global $wpdb;

        $table_name      = self::get_ai_messages_table();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            conversation_id bigint(20) unsigned NOT NULL,
            role varchar(16) NOT NULL,
            content longtext DEFAULT NULL,
            run_id bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY conversation_id (conversation_id,id)
        ) $charset_collate;";

        self::apply_schema( $sql );
    }

    /**
     * Get the AI chat messages table name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public static function get_ai_messages_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'statute_seo_ai_messages';
    }

    /**
     * Create or upgrade the AI agent log table.
     *
     * One row per run of a Statute SEO ability that writes, made by an AI
     * agent through the Abilities API: who ran which ability on which
     * objects, the credits charged and the result. Reads and refused calls
     * are not logged. `object_ids` holds a JSON array of at most 500 IDs.
     * `credit_estimate` holds the most a run that spends credits could
     * charge, as the credit guard worked it out; the Logs tab shows it while
     * a run billed as it finishes has charged nothing yet. It is null for
     * free runs and failed runs. Rows older than 90 days are pruned daily.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private static function create_ability_log_table(): void {
        global $wpdb;

        $table_name      = self::get_ability_log_table();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            ability varchar(100) NOT NULL,
            object_type varchar(20) NOT NULL DEFAULT 'none',
            object_ids text DEFAULT NULL,
            credits int(10) unsigned NOT NULL DEFAULT 0,
            credit_estimate int(10) unsigned DEFAULT NULL,
            result varchar(20) NOT NULL,
            error_code varchar(50) DEFAULT NULL,
            job_id char(36) DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY created_at (created_at),
            KEY user_id (user_id),
            KEY ability (ability)
        ) $charset_collate;";

        self::apply_schema( $sql );
    }

    /**
     * Get the AI agent log table name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public static function get_ability_log_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'statute_seo_ability_log';
    }

    /**
     * Get the name of every table the plugin creates.
     *
     * Uninstall drops these when the site chose to delete its data, so a
     * table added to install() must be added here too.
     *
     * @since 1.0.0
     *
     * @return string[] Prefixed table names.
     */
    public static function tables(): array {
        return array(
            self::get_404_logs_table(),
            self::get_broken_links_table(),
            self::get_gsc_cache_table(),
            self::get_redirections_table(),
            self::get_redirect_hits_table(),
            self::get_ai_runs_table(),
            self::get_ai_conversations_table(),
            self::get_ai_messages_table(),
            self::get_ability_log_table(),
        );
    }

    /**
     * Get the most recent last_checked timestamp recorded for a post.
     *
     * Returns null when the post has never been scanned. Used by the broken
     * link scan job to pick the least-recently-checked posts first and by
     * the save_post drain to debounce rapid resaves.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID to look up.
     *
     * @return string|null MySQL datetime string, or null when unknown.
     */
    public static function last_checked_for_post( int $post_id ): ?string {
        $map = self::last_checked_for_posts( array( $post_id ) );
        return $map[ $post_id ] ?? null;
    }

    /**
     * Bulk-fetch the most recent last_checked timestamp for many posts.
     *
     * Single SQL round-trip indexed on the table's UNIQUE (post_id, url_hash)
     * key. Returns a map of post_id => MySQL datetime string for posts that
     * have at least one row. Posts with no rows are absent from the result.
     *
     * Avoids the N×SELECT MAX pattern that would otherwise hit on the
     * shutdown drain when many posts are saved at once.
     *
     * @since 1.0.0
     *
     * @param int[] $post_ids Post IDs to look up.
     *
     * @return array<int, string> post_id => MySQL datetime string.
     */
    public static function last_checked_for_posts( array $post_ids ): array {
        global $wpdb;

        $ids = array_values( array_unique( array_filter( array_map( 'intval', $post_ids ) ) ) );
        if ( empty( $ids ) ) {
            return array();
        }

        $table = self::get_broken_links_table();
        if ( ! self::table_exists( $table ) ) {
            return array();
        }

        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; $placeholders is array_fill() of literal '%d' strings; $ids is an array of integers.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, MAX(last_checked) AS last_checked FROM %i WHERE post_id IN ({$placeholders}) GROUP BY post_id", array_merge( array( $table ), $ids ) ), ARRAY_A );

        $out = array();
        foreach ( $rows as $row ) {
            $out[ (int) $row['post_id'] ] = (string) $row['last_checked'];
        }
        return $out;
    }

    /**
     * Check whether a given table exists in the WordPress database.
     *
     * @since 1.0.0
     *
     * @param string $name Fully-qualified table name (with the `$wpdb->prefix`).
     *
     * @return bool
     */
    public static function table_exists( string $name ): bool {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-shot existence check.
        return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) ) === $name;
    }

    /**
     * Check whether a URI already has a row in the 404 logs table.
     *
     * Used by migrators to skip rows that would collide with an existing entry.
     *
     * @since 1.0.0
     *
     * @param string $uri URI to look up.
     *
     * @return bool
     */
    public static function logs_404_uri_exists( string $uri ): bool {
        global $wpdb;
        $table = self::get_404_logs_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
        return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE uri = %s', $table, $uri ) ) > 0;
    }

    /**
     * Count active 404 entries created after a given unix timestamp.
     *
     * The created_at column holds the site time, so the timestamp is compared
     * in the site time zone. Powered by the (status, created_at) composite index.
     * Returns 0 when the table is missing (404 monitor never installed) so
     * the caller does not need its own existence guard.
     *
     * @since 1.0.0
     *
     * @param int $since_ts Unix timestamp; rows with created_at > this are counted. Pass 0 to count everything.
     *
     * @return int
     */
    public static function count_404s_since( int $since_ts ): int {
        global $wpdb;
        $table = self::get_404_logs_table();
        if ( ! self::table_exists( $table ) ) {
            return 0;
        }
        $since_sql = $since_ts > 0 ? wp_date( 'Y-m-d H:i:s', $since_ts ) : '1970-01-01 00:00:00';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'active' AND created_at > %s", $table, $since_sql ) );
    }
}
