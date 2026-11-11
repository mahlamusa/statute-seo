<?php
/**
 * Cross-process lock stored as a row in the options table.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Lets only one request at a time hold a named lock.
 *
 * The lock is a row in the options table inserted with INSERT IGNORE: the
 * unique option name makes the insert succeed for one request only.
 * add_option() is not used because it checks for the option through the
 * cache first and then upserts, so two overlapping requests can both get
 * true.
 *
 * A lock older than its stale age was left by a request that died (out of
 * memory or time), so a later request takes it over. The takeover deletes
 * only the exact row it read, so of two requests taking over the same stale
 * lock only one succeeds.
 *
 * Used by the webhook job claim and the access token refresh.
 *
 * @since 1.0.0
 */
final class OptionLock {

    /**
     * Take a lock for this request.
     *
     * @since 1.0.0
     *
     * @param string $name        Option name of the lock.
     * @param int    $stale_after Seconds after which a held lock counts as abandoned.
     *
     * @return bool True when this request holds the lock, false when another request holds a fresh one.
     */
    public static function acquire( string $name, int $stale_after ): bool {
        if ( self::insert( $name ) ) {
            return true;
        }

        global $wpdb;
        $held_since = $wpdb->get_var(
            $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name )
        );
        if ( null === $held_since || time() - (int) $held_since <= $stale_after ) {
            return false;
        }

        // Delete only the stale lock that was read, so of two requests taking it over only one succeeds.
        $removed = $wpdb->delete(
            $wpdb->options,
            array(
                'option_name'  => $name,
                'option_value' => $held_since,
            )
        );

        return 1 === $removed && self::insert( $name );
    }

    /**
     * Release a lock.
     *
     * @since 1.0.0
     *
     * @param string $name Option name of the lock.
     *
     * @return void
     */
    public static function release( string $name ): void {
        global $wpdb;
        $wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
    }

    /**
     * Insert the lock row unless one exists.
     *
     * @since 1.0.0
     *
     * @param string $name Option name of the lock.
     *
     * @return bool True when the row was inserted.
     */
    private static function insert( string $name ): bool {
        global $wpdb;
        $inserted = $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
                $name,
                (string) time()
            )
        );

        return 1 === $inserted;
    }
}
