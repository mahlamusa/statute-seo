<?php
/**
 * Stored title and description suggestions waiting for review.
 *
 * @package StatuteSeo\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\BulkMeta;

use StatuteSeo\Admin\BulkActions;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps each post's AI title and description suggestions in its post meta
 * until someone accepts or rejects them on the review screen.
 *
 * Shape: `{created_at: int, fields: {title?: {current: string, options: string[]}, description?: {...}}}`,
 * where `current` is the field value when the suggestion arrived and
 * `options` are the suggestions that pass the field's audit checks.
 *
 * @since 1.0.0
 */
class BulkMetaSuggestions {

    /**
     * Post meta key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META_KEY = '_statute_seo_meta_suggestion';

    /**
     * Most posts listed on the review screen at once.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const LIST_LIMIT = 100;

    /**
     * Store suggestions for a post, replacing those for the same fields.
     *
     * @since 1.0.0
     *
     * @param int                                                      $post_id Post ID.
     * @param array<string, array{current: string, options: string[]}> $fields  Suggestions keyed by field.
     *
     * @return void
     */
    public function save( int $post_id, array $fields ): void {
        $existing = $this->get( $post_id );
        update_post_meta(
            $post_id,
            self::META_KEY,
            array(
                'created_at' => time(),
                'fields'     => array_merge( null !== $existing ? $existing['fields'] : array(), $fields ),
            )
        );
    }

    /**
     * Suggestions stored for a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array{created_at: int, fields: array<string, array{current: string, options: string[]}>}|null Suggestions, or null when none are stored.
     */
    public function get( int $post_id ): ?array {
        $stored = get_post_meta( $post_id, self::META_KEY, true );
        if ( ! is_array( $stored ) || empty( $stored['fields'] ) || ! is_array( $stored['fields'] ) ) {
            return null;
        }

        $fields = array();
        foreach ( BulkMetaFields::keys() as $field ) {
            $entry = $stored['fields'][ $field ] ?? null;
            if ( is_array( $entry ) && ! empty( $entry['options'] ) && is_array( $entry['options'] ) ) {
                $fields[ $field ] = array(
                    'current' => (string) ( $entry['current'] ?? '' ),
                    'options' => array_values( array_map( 'strval', $entry['options'] ) ),
                );
            }
        }

        return empty( $fields ) ? null : array(
            'created_at' => (int) ( $stored['created_at'] ?? 0 ),
            'fields'     => $fields,
        );
    }

    /**
     * Forget a post's suggestions.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return void
     */
    public function delete( int $post_id ): void {
        delete_post_meta( $post_id, self::META_KEY );
    }

    /**
     * IDs of posts with suggestions the current user may edit, most recently modified first.
     *
     * Covers the post types with SEO enabled, the only ones the bulk tool selects.
     *
     * @since 1.0.0
     *
     * @return int[] Post IDs, at most LIST_LIMIT.
     */
    public function pending_post_ids(): array {
        $ids = get_posts(
            array(
                'post_type'      => BulkActions::get_post_types(),
                'post_status'    => 'any',
                'posts_per_page' => self::LIST_LIMIT,
                'fields'         => 'ids',
                'no_found_rows'  => true,
                'orderby'        => 'modified',
                'order'          => 'DESC',
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only posts with pending suggestions carry the key; the list is capped.
                'meta_key'       => self::META_KEY,
            )
        );

        return array_values(
            array_filter(
                array_map( 'intval', $ids ),
                static function ( int $post_id ): bool {
                    return current_user_can( 'edit_post', $post_id );
                }
            )
        );
    }
}
