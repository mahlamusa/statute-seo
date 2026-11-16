<?php
namespace StatuteSeo\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and edits the per-object robots directives list.
 *
 * The `_statute_seo_robots` meta (post, term and user) is the single source of
 * the object's robots directives, stored as a list such as
 * array( 'noindex', 'nofollow' ). The drawer, the audit and the importers all
 * go through this class so they agree on its shape.
 *
 * @since 1.0.0
 */
final class RobotsDirectives {

    /**
     * Meta key holding the directives list.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META_KEY = '_statute_seo_robots';

    /**
     * Turn a stored or submitted value into a clean list of directives.
     *
     * Drops non-string and empty entries and duplicates, so a missing meta
     * (an empty string) becomes an empty list. Does not sanitize the text;
     * callers that accept request input sanitize it too.
     *
     * @since 1.0.0
     *
     * @param mixed $value Stored meta value or request value.
     *
     * @return array<int, string> Directives in their original order.
     */
    public static function normalize( $value ): array {
        if ( ! is_array( $value ) ) {
            return array();
        }

        $directives = array();
        foreach ( $value as $directive ) {
            if ( is_string( $directive ) && '' !== $directive && ! in_array( $directive, $directives, true ) ) {
                $directives[] = $directive;
            }
        }

        return $directives;
    }

    /**
     * Whether a stored value contains a directive.
     *
     * @since 1.0.0
     *
     * @param mixed  $value     Stored meta value.
     * @param string $directive Directive to look for, for example 'noindex'.
     *
     * @return bool
     */
    public static function has( $value, string $directive ): bool {
        return in_array( $directive, self::normalize( $value ), true );
    }

    /**
     * Add directives to a stored value, keeping the ones already there.
     *
     * @since 1.0.0
     *
     * @param mixed              $value      Stored meta value.
     * @param array<int, string> $directives Directives to add.
     *
     * @return array<int, string> The existing directives followed by any new ones.
     */
    public static function merge( $value, array $directives ): array {
        return self::normalize( array_merge( self::normalize( $value ), $directives ) );
    }
}
