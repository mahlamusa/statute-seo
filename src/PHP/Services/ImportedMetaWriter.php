<?php
/**
 * ImportedMetaWriter — writes meta imported from another SEO plugin.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Fill empty Statute SEO post, term and user meta with imported values.
 *
 * Every importer writes through this class so they all share one rule: an
 * imported value is written only when the Statute SEO meta key has no value
 * yet. Values the site owner already set in Statute SEO are never changed.
 * For on/off flags a stored off reads back as an empty string, so a flag
 * counts as set whenever a meta row exists for it.
 *
 * @since 1.0.0
 */
class ImportedMetaWriter {

    /**
     * Write an imported meta value when the Statute SEO key is still empty.
     *
     * Blank imported values are skipped too, so an empty source field never
     * creates an empty Statute SEO meta row. Importers pass on/off flags as
     * booleans; a boolean is written only when no meta row exists for the
     * key, so a flag the user switched off stays off. The value is slashed
     * here, so callers pass it unslashed.
     *
     * @since 1.0.0
     *
     * @param string $object_type One of post, term or user.
     * @param int    $object_id   Post, term or user ID.
     * @param string $key         Statute SEO meta key.
     * @param mixed  $value       Imported value, unslashed.
     *
     * @return bool True when the value was written.
     */
    public static function fill( string $object_type, int $object_id, string $key, $value ): bool {
        if ( SettingsMigrator::is_blank( $value ) ) {
            return false;
        }
        if ( is_bool( $value ) && metadata_exists( $object_type, $object_id, $key ) ) {
            return false;
        }
        if ( ! SettingsMigrator::is_blank( self::read( $object_type, $object_id, $key ) ) ) {
            return false;
        }

        $value = wp_slash( $value );
        if ( 'term' === $object_type ) {
            update_term_meta( $object_id, $key, $value );
        } elseif ( 'user' === $object_type ) {
            update_user_meta( $object_id, $key, $value );
        } else {
            update_post_meta( $object_id, $key, $value );
        }

        return true;
    }

    /**
     * Read the current single meta value for a post, term or user.
     *
     * @since 1.0.0
     *
     * @param string $object_type One of post, term or user.
     * @param int    $object_id   Post, term or user ID.
     * @param string $key         Meta key.
     *
     * @return mixed Stored value, or an empty string when none is stored.
     */
    private static function read( string $object_type, int $object_id, string $key ) {
        if ( 'term' === $object_type ) {
            return get_term_meta( $object_id, $key, true );
        }
        if ( 'user' === $object_type ) {
            return get_user_meta( $object_id, $key, true );
        }
        return get_post_meta( $object_id, $key, true );
    }
}
