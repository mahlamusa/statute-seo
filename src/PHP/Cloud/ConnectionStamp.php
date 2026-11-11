<?php
/**
 * Stamp of the current Statute Cloud connection.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Tells apart the AI work queued before and after the site disconnected from Statute Cloud.
 *
 * Results that arrive while the site is disconnected are refused, so a job
 * queued before a disconnect never finishes. Each disconnect, by the user or
 * after a failed token refresh or an undecryptable token, writes a new stamp;
 * pending jobs, bulk batches and queued optimize and FAQ generator statuses
 * keep the stamp they were recorded with and are ignored once it no longer
 * matches.
 * After reconnecting, a post can then be sent again at once instead of
 * waiting on a job that can no longer finish.
 *
 * @since 1.0.0
 */
final class ConnectionStamp {

    /**
     * Option holding the stamp.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const OPTION = 'statute_seo_cloud_connection_stamp';

    /**
     * The stamp of the current connection.
     *
     * @since 1.0.0
     *
     * @return string Stamp, empty until the site first disconnects.
     */
    public static function current(): string {
        $stamp = get_option( self::OPTION, '' );
        return is_string( $stamp ) ? $stamp : '';
    }

    /**
     * Write a new stamp, so everything recorded before it is ignored.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function rotate(): void {
        update_option( self::OPTION, wp_generate_uuid4(), true );
    }

    /**
     * Whether a record was made under the current connection.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $record Record holding the stamp under `connection`.
     *
     * @return bool True when the record's stamp is the current one.
     */
    public static function matches( array $record ): bool {
        return isset( $record['connection'] ) && self::current() === $record['connection'];
    }

    /**
     * Message for a queued run whose result was lost to a disconnect.
     *
     * Shown by the optimize and FAQ generator statuses.
     *
     * @since 1.0.0
     *
     * @return string Translated message.
     */
    public static function disconnected_message(): string {
        return __( 'The site was disconnected from Statute Cloud before the result arrived. Run it again.', 'statute-seo' );
    }
}
