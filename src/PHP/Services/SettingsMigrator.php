<?php
/**
 * SettingsMigrator — shared helper for writing migrated plugin-level settings.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Apply settings entries collected from a competitor plugin to Statute SEO settings.
 *
 * Each per-plugin migration service (Yoast, AIOSEO, SEOPress, Rank Math, SureRank)
 * reads the competitor's option(s) and produces a flat list of "entries" — one for
 * each target Statute SEO setting it wants to populate. This class applies that
 * list with these cross-plugin rules:
 *
 *   - Never overwrite a Statute SEO setting the user has chosen. Settings
 *     store only values that differ from the schema default, so a setting
 *     counts as chosen when it is stored, even when it is off, zero or empty.
 *   - Only write settings that exist in the Statute SEO settings schema, and
 *     never write the `modules` group, so an import never changes which
 *     modules are enabled.
 *   - Run template-shaped values (title and description templates) through
 *     {@see TemplateVariableConverter} so competitor placeholder syntax is
 *     translated to Statute SEO's `%token%` shape.
 *
 * The migrator commits all entries with a single `Settings::update_from_nested()`
 * call to avoid hammering the options table.
 *
 * @since 1.0.0
 */
class SettingsMigrator {

    /**
     * Settings group holding the enabled-modules list, which imports never write.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const MODULES_GROUP = 'modules';

    /**
     * Apply a list of settings entries.
     *
     * @since 1.0.0
     *
     * @param string                                                                                        $plugin_key Source plugin key (forwarded to TemplateVariableConverter).
     * @param array<int, array{target_group: string, target_key: string, value: mixed, is_template?: bool}> $entries    Entries to apply.
     *
     * @return int Number of entries written.
     */
    public static function apply( string $plugin_key, array $entries ): int {
        if ( empty( $entries ) ) {
            return 0;
        }

        $payload = array();
        $written = 0;
        $schema  = Settings::get_schema();

        foreach ( $entries as $entry ) {
            if ( ! self::is_valid_entry( $entry ) ) {
                continue;
            }

            $group = $entry['target_group'];
            $key   = $entry['target_key'];
            $value = $entry['value'];

            if ( self::MODULES_GROUP === $group || ! isset( $schema[ $group ]['fields'][ $key ] ) ) {
                continue;
            }

            if ( self::is_empty( $value ) ) {
                continue;
            }

            // Read the raw stored value rather than the merged default: only
            // values the user changed from the default are stored, so any
            // stored value (including off, zero or empty) is a user choice.
            if ( null !== Settings::get_raw( $group, $key, null ) ) {
                continue;
            }

            if ( ! empty( $entry['is_template'] ) && is_string( $value ) ) {
                $value = TemplateVariableConverter::convert( $value, $plugin_key );
            }

            if ( ! isset( $payload[ $group ] ) ) {
                $payload[ $group ] = array();
            }
            $payload[ $group ][ $key ] = $value;
            ++$written;
        }

        if ( $written > 0 ) {
            Settings::update_from_nested( $payload );
        }

        return $written;
    }

    /**
     * Determine whether an entry has the required shape.
     *
     * @since 1.0.0
     *
     * @param mixed $entry Single entry to validate.
     *
     * @return bool True when the entry can be applied.
     */
    private static function is_valid_entry( $entry ): bool {
        return is_array( $entry )
            && isset( $entry['target_group'] )
            && is_string( $entry['target_group'] )
            && '' !== $entry['target_group']
            && isset( $entry['target_key'] )
            && is_string( $entry['target_key'] )
            && '' !== $entry['target_key']
            && array_key_exists( 'value', $entry );
    }

    /**
     * Check if a value is considered empty for migration purposes.
     *
     * Booleans and integer zero are explicitly treated as non-empty so toggles
     * and numeric settings (like "items per page") migrate correctly.
     *
     * @since 1.0.0
     *
     * @param mixed $value Value to inspect.
     *
     * @return bool True when the value is empty and should not be written.
     */
    private static function is_empty( $value ): bool {
        if ( null === $value ) {
            return true;
        }
        if ( is_bool( $value ) ) {
            return false;
        }
        if ( is_numeric( $value ) ) {
            return false;
        }
        if ( is_array( $value ) ) {
            return empty( $value );
        }
        if ( is_string( $value ) ) {
            return '' === trim( $value );
        }
        return empty( $value );
    }

    /**
     * Drill into a nested array via a dotted path (e.g. `social.facebook.homePage.title`).
     *
     * Returns null when any segment is missing or the chain dead-ends on a non-array.
     * Useful for navigating AIOSEO's `aioseo_options` and SureRank's `surerank_settings`
     * deeply-nested option structures without writing five-level isset chains in each
     * service.
     *
     * @since 1.0.0
     *
     * @param array  $source Source data structure.
     * @param string $path   Dotted path.
     *
     * @return mixed Value at the path, or null when missing.
     */
    public static function dig( array $source, string $path ) {
        $segments = explode( '.', $path );
        $current  = $source;
        foreach ( $segments as $segment ) {
            if ( ! is_array( $current ) || ! array_key_exists( $segment, $current ) ) {
                return null;
            }
            $current = $current[ $segment ];
        }
        return $current;
    }

    /**
     * Build a settings entry array consumable by {@see apply()}.
     *
     * Shared helper for the per-plugin migration services so each one doesn't reimplement
     * the same `[ 'target_group' => ..., 'target_key' => ..., 'value' => ..., 'is_template' => ... ]`
     * shape.
     *
     * @since 1.0.0
     *
     * @param string $group       Target settings group.
     * @param string $key         Target settings key.
     * @param mixed  $value       Raw value pulled from the competitor option.
     * @param bool   $is_template Whether the value should run through TemplateVariableConverter.
     *
     * @return array{target_group: string, target_key: string, value: mixed, is_template: bool}
     */
    public static function entry( string $group, string $key, $value, bool $is_template = false ): array {
        return array(
            'target_group' => $group,
            'target_key'   => $key,
            'value'        => $value,
            'is_template'  => $is_template,
        );
    }

    /**
     * Strip a leading "@" or full Twitter URL from a stored handle.
     *
     * Yoast/AIOSEO/SEOPress store the Twitter site value in any of three shapes:
     * a bare handle, an `@handle`, or a full `https://twitter.com/handle` URL. We
     * normalize all three to the bare handle.
     *
     * @since 1.0.0
     *
     * @param mixed $raw Raw value from the competitor option.
     *
     * @return string Bare handle, or empty string when unparseable.
     */
    public static function strip_twitter_handle( $raw ): string {
        if ( ! is_string( $raw ) || '' === $raw ) {
            return '';
        }
        $value = trim( $raw );
        if ( false !== strpos( $value, '://' ) ) {
            $path  = (string) wp_parse_url( $value, PHP_URL_PATH );
            $value = trim( $path, '/' );
        }
        return ltrim( $value, '@' );
    }

    /**
     * Return true when a meta value should be treated as missing for migration purposes.
     *
     * Stricter than {@see is_empty()} — this treats `'0'`, boolean `false`, and
     * integer `0` as blank, suitable for postmeta where the absence of a value is
     * represented by `''` from `get_post_meta()`.
     *
     * @since 1.0.0
     *
     * @param mixed $value Raw meta value.
     *
     * @return bool
     */
    public static function is_blank( $value ): bool {
        if ( null === $value ) {
            return true;
        }
        if ( is_array( $value ) ) {
            return empty( $value );
        }
        return '' === (string) $value;
    }
}
