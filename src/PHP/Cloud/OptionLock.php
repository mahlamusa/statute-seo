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
 * The row holds a token unique to the holder: the time it was taken, then a
 * random suffix. A lock older than its stale age was left by a request that
 * died (out of memory or time), so a later request takes it over. The
 * takeover deletes only the exact row it read, so of two requests taking over
 * the same stale lock only one succeeds. Release deletes only the row holding
 * the caller's token, so a holder that outlived the stale age and lost the
 * lock cannot release the new holder's lock.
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
     * @return string|null The token this request holds the lock with, or null when another request holds a fresh one.
     */
    public static function acquire( string $name, int $stale_after ): ?string {
        $token = time() . '-' . bin2hex( random_bytes( 8 ) );
        if ( self::insert( $name, $token ) ) {
            return $token;
        }

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock row: must read and write the database itself, never a cache.
        $held_since = $wpdb->get_var(
            $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name )
        );
        // The token starts with the time it was taken.
        if ( null === $held_since || time() - (int) $held_since <= $stale_after ) {
            return null;
        }

        // Delete only the stale lock that was read, so of two requests taking it over only one succeeds.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock row: must read and write the database itself, never a cache.
        $removed = $wpdb->delete(
            $wpdb->options,
            array(
                'option_name'  => $name,
                'option_value' => $held_since,
            )
        );

        return 1 === $removed && self::insert( $name, $token ) ? $token : null;
    }

    /**
     * Release a lock this request holds.
     *
     * Does nothing when the lock was taken over by another request meanwhile.
     *
     * @since 1.0.0
     *
     * @param string $name  Option name of the lock.
     * @param string $token Token returned by {@see self::acquire()}.
     *
     * @return void
     */
    public static function release( string $name, string $token ): void {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock row: must read and write the database itself, never a cache.
        $wpdb->delete(
            $wpdb->options,
            array(
                'option_name'  => $name,
                'option_value' => $token,
            )
        );
    }

    /**
     * Insert the lock row unless one exists.
     *
     * @since 1.0.0
     *
     * @param string $name  Option name of the lock.
     * @param string $token Value identifying this holder.
     *
     * @return bool True when the row was inserted.
     */
    private static function insert( string $name, string $token ): bool {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock row: must read and write the database itself, never a cache.
        $inserted = $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
                $name,
                $token
            )
        );

        return 1 === $inserted;
    }
}
