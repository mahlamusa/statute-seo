<?php
namespace StatuteSeo\Meta;

/**
 * Folds the old noindex and nofollow flag meta into the robots directives list.
 *
 * Earlier builds saved the drawer, settings endpoint and importer robots
 * choices as `_statute_seo_robots_noindex` and `_statute_seo_robots_nofollow`
 * flags, which nothing outputs. The `_statute_seo_robots` list is now the
 * single source, so this adds each set flag to the list of its post, term or
 * user once.
 *
 * It runs on admin_init for administrators (not on ajax requests) in batches
 * with a cursor kept in a per-site option, so a large site is spread over
 * several admin requests and an interrupted run picks up where it stopped.
 * User meta is shared by the network, so on multisite only the main site
 * processes users. It only adds directives, never removes
 * them, and leaves the old flags in place so an older build still reads them.
 *
 * @since 1.0.0 Added to fold old robots flags into the directives list.
 */
final class RobotsFlagsMigration {

    /**
     * Option holding the progress: a cursor array, or DONE.
     *
     * @since 1.0.0 Added to fold old robots flags into the directives list.
     *
     * @var string
     */
    public const OPTION = 'statute_seo_robots_flags_migration';

    /**
     * Option value once every object type has been processed.
     *
     * @since 1.0.0 Added to fold old robots flags into the directives list.
     *
     * @var string
     */
    public const DONE = 'done';

    /**
     * Objects processed per run.
     *
     * @since 1.0.0 Added to fold old robots flags into the directives list.
     *
     * @var int
     */
    public const BATCH_SIZE = 200;

    /**
     * Old flag meta keys, keyed by the directive each one stands for.
     *
     * @since 1.0.0 Added to fold old robots flags into the directives list.
     *
     * @var array<string, string>
     */
    private const FLAG_KEYS = array(
        'noindex'  => '_statute_seo_robots_noindex',
        'nofollow' => '_statute_seo_robots_nofollow',
    );

    /**
     * Directive in the list that overrides each flag when both are present.
     *
     * @since 1.0.0 Added to fold old robots flags into the directives list.
     *
     * @var array<string, string>
     */
    private const OPPOSITES = array(
        'noindex'  => 'index',
        'nofollow' => 'follow',
    );

    /**
     * Object types to process, in order.
     *
     * @since 1.0.0 Added to fold old robots flags into the directives list.
     *
     * @var array<int, string>
     */
    private const TYPES = array( 'post', 'term', 'user' );

    /**
     * Hook the batch runner into admin requests.
     *
     * @since 1.0.0 Added to fold old robots flags into the directives list.
     *
     * @return void
     */
    public function register(): void {
        add_action( 'admin_init', array( $this, 'run_batch' ) );
    }

    /**
     * Process the next batch of objects that have an old flag set.
     *
     * @since 1.0.0 Added to fold old robots flags into the directives list.
     *
     * @return void
     */
    public function run_batch(): void {
        if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $state = get_option( self::OPTION, array() );
        if ( self::DONE === $state ) {
            return;
        }

        $state  = is_array( $state ) ? $state : array();
        $type   = in_array( $state['type'] ?? '', self::TYPES, true ) ? $state['type'] : self::TYPES[0];
        $cursor = (int) ( $state['cursor'] ?? 0 );

        $ids = $this->find_flagged_ids( $type, $cursor );
        foreach ( $ids as $id ) {
            $this->fold( $type, $id );
        }

        if ( count( $ids ) >= self::BATCH_SIZE ) {
            $next = array(
                'type'   => $type,
                'cursor' => (int) end( $ids ),
            );
        } else {
            $position = (int) array_search( $type, self::TYPES, true );
            $next     = isset( self::TYPES[ $position + 1 ] )
                ? array(
                    'type'   => self::TYPES[ $position + 1 ],
                    'cursor' => 0,
                )
                : self::DONE;
        }

        update_option( self::OPTION, $next );
    }

    /**
     * Find the next objects of a type with a set flag, after a cursor.
     *
     * @since 1.0.0 Added to fold old robots flags into the directives list.
     *
     * @param string $type  Object type: post, term or user.
     * @param int    $after Only return IDs above this one.
     *
     * @return array<int, int> Object IDs in ascending order, at most BATCH_SIZE. Empty for users on a site other than the main one.
     */
    private function find_flagged_ids( string $type, int $after ): array {
        global $wpdb;

        if ( 'user' === $type && ! is_main_site() ) {
            return array();
        }

        $tables = array(
            'post' => $wpdb->postmeta,
            'term' => $wpdb->termmeta,
            'user' => $wpdb->usermeta,
        );
        $table  = $tables[ $type ];
        $column = $type . '_id';

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table and column come from the fixed map above.
        $ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT DISTINCT {$column} FROM {$table} WHERE meta_key IN (%s, %s) AND meta_value NOT IN ('', '0') AND {$column} > %d ORDER BY {$column} ASC LIMIT %d",
                self::FLAG_KEYS['noindex'],
                self::FLAG_KEYS['nofollow'],
                $after,
                self::BATCH_SIZE
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return array_map( 'intval', (array) $ids );
    }

    /**
     * Add an object's set flags to its directives list.
     *
     * A flag is skipped when the list already holds its opposite (index or
     * follow), since that is an explicit choice made in the list.
     *
     * @since 1.0.0 Added to fold old robots flags into the directives list.
     *
     * @param string $type Object type: post, term or user.
     * @param int    $id   Object ID.
     *
     * @return void
     */
    private function fold( string $type, int $id ): void {
        $stored = RobotsDirectives::normalize( get_metadata( $type, $id, RobotsDirectives::META_KEY, true ) );

        $flags = array();
        foreach ( self::FLAG_KEYS as $directive => $key ) {
            if ( ! empty( get_metadata( $type, $id, $key, true ) ) && ! in_array( self::OPPOSITES[ $directive ], $stored, true ) ) {
                $flags[] = $directive;
            }
        }

        $merged = RobotsDirectives::merge( $stored, $flags );
        if ( $merged !== $stored ) {
            update_metadata( $type, $id, RobotsDirectives::META_KEY, $merged );
        }
    }
}
