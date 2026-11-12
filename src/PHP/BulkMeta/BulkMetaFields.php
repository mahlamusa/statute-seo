<?php
/**
 * Fields the bulk titles and descriptions tool writes.
 *
 * @package StatuteSeo\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\BulkMeta;

use StatuteSeo\Utils\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * The SEO title and meta description fields, the selection modes and the
 * audit checks each field must pass.
 *
 * @since 1.0.0
 */
final class BulkMetaFields {

    /**
     * SEO title field key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TITLE = 'title';

    /**
     * Meta description field key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DESCRIPTION = 'description';

    /**
     * Post meta key of each field.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const META_KEYS = array(
        self::TITLE       => '_statute_seo_title',
        self::DESCRIPTION => '_statute_seo_meta_description',
    );

    /**
     * Audit checks that rate each field.
     *
     * @since 1.0.0
     *
     * @var array<string, string[]>
     */
    public const CHECKS = array(
        self::TITLE       => array( 'seo_title_length', 'focus_keyword_in_title' ),
        self::DESCRIPTION => array( 'meta_description_length', 'focus_keyword_in_meta_description' ),
    );

    /**
     * Mode that only fills empty fields.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const MODE_EMPTY = 'empty';

    /**
     * Mode that also rewrites fields failing their audit checks.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const MODE_FAILING = 'failing';

    /**
     * Known field keys.
     *
     * @since 1.0.0
     *
     * @return string[] Field keys.
     */
    public static function keys(): array {
        return array_keys( self::META_KEYS );
    }

    /**
     * Known modes.
     *
     * @since 1.0.0
     *
     * @return string[] Modes.
     */
    public static function modes(): array {
        return array( self::MODE_EMPTY, self::MODE_FAILING );
    }

    /**
     * Keep the known field keys, once each, in field order.
     *
     * @since 1.0.0
     *
     * @param mixed $fields Requested field keys.
     *
     * @return string[] Known field keys.
     */
    public static function sanitize( $fields ): array {
        $fields = is_array( $fields ) ? $fields : array();
        return array_values( array_intersect( self::keys(), $fields ) );
    }

    /**
     * Stored value of a field.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $field   Field key.
     *
     * @return string Value, empty when none is set.
     */
    public static function value( int $post_id, string $field ): string {
        $value = get_post_meta( $post_id, self::META_KEYS[ $field ], true );
        return is_string( $value ) ? trim( $value ) : '';
    }

    /**
     * Sanitize a value for a field the way the editor saves it.
     *
     * @since 1.0.0
     *
     * @param string $field Field key.
     * @param string $value Raw value.
     *
     * @return string Sanitized value.
     */
    public static function clean( string $field, string $value ): string {
        return self::TITLE === $field ? Sanitizer::title( $value ) : Sanitizer::meta_description( $value );
    }
}
