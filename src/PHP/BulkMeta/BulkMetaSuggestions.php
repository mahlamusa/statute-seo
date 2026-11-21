<?php
/**
 * Stored title and description suggestions waiting for review.
 *
 * @package StatuteSeo\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\BulkMeta;

use StatuteSeo\TrackedPostTypes;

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
     * Posts listed per page of the review screen.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PAGE_SIZE = 20;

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
            wp_slash(
                array(
                    'created_at' => time(),
                    'fields'     => array_merge( null !== $existing ? $existing['fields'] : array(), $fields ),
                )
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
     * Forget some fields of a post's suggestions, keeping the others.
     *
     * @since 1.0.0
     *
     * @param int      $post_id Post ID.
     * @param string[] $fields  Field keys to forget.
     *
     * @return void
     */
    public function forget_fields( int $post_id, array $fields ): void {
        $existing = $this->get( $post_id );
        if ( null === $existing ) {
            return;
        }
        $left = array_diff_key( $existing['fields'], array_flip( $fields ) );
        if ( empty( $left ) ) {
            $this->delete( $post_id );
            return;
        }
        update_post_meta(
            $post_id,
            self::META_KEY,
            wp_slash(
                array(
                    'created_at' => $existing['created_at'],
                    'fields'     => $left,
                )
            )
        );
    }

    /**
     * Whether the current user has suggestions waiting on a post they may edit.
     *
     * A cheap check for the screens that offer the review list: at most one
     * query per group of post types, each reading only post IDs with the
     * suggestion key. Covers the post types the review list covers. On a type
     * where the user may not edit others' posts, only their own posts are
     * read. Each found post is checked with `edit_post`, as the review list
     * does; only the first PAGE_SIZE posts of each group are checked.
     *
     * @since 1.0.0
     *
     * @return bool True when at least one post with suggestions is editable by the user.
     */
    public function has_pending(): bool {
        $all_posts = array();
        $own_posts = array();
        foreach ( TrackedPostTypes::get() as $post_type ) {
            $type = get_post_type_object( $post_type );
            if ( ! $type || ! current_user_can( $type->cap->edit_posts ) ) {
                continue;
            }
            if ( current_user_can( $type->cap->edit_others_posts ) ) {
                $all_posts[] = $post_type;
            } else {
                $own_posts[] = $post_type;
            }
        }

        $groups = array();
        if ( ! empty( $all_posts ) ) {
            $groups[] = array( 'post_type' => $all_posts );
        }
        if ( ! empty( $own_posts ) ) {
            $groups[] = array(
                'post_type' => $own_posts,
                'author'    => get_current_user_id(),
            );
        }

        foreach ( $groups as $group ) {
            $ids = get_posts(
                array_merge(
                    $group,
                    array(
                        'post_status'    => 'any',
                        'posts_per_page' => self::PAGE_SIZE,
                        'fields'         => 'ids',
                        'no_found_rows'  => true,
                        'orderby'        => 'none',
                        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only posts with pending suggestions carry the key.
                        'meta_key'       => self::META_KEY,
                    )
                )
            );
            foreach ( $ids as $post_id ) {
                if ( current_user_can( 'edit_post', (int) $post_id ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * One page of the posts with suggestions the current user may edit, most recently modified first.
     *
     * Covers the post types with SEO enabled, the only ones the bulk tool
     * selects. A post the user may not edit is left out of its page, so a
     * page can list fewer than PAGE_SIZE posts.
     *
     * @since 1.0.0
     *
     * @param int $page Page number, from 1.
     *
     * @return array{ids: int[], has_more: bool} Post IDs of the page, and whether a later page has posts.
     */
    public function pending_page( int $page ): array {
        $ids = array_map(
            'intval',
            get_posts(
                array(
                    'post_type'      => TrackedPostTypes::get(),
                    'post_status'    => 'any',
                    // One more than a page tells whether a later page has posts.
                    'posts_per_page' => self::PAGE_SIZE + 1,
                    'offset'         => ( max( 1, $page ) - 1 ) * self::PAGE_SIZE,
                    'fields'         => 'ids',
                    'no_found_rows'  => true,
                    // The ID breaks ties, so pages never overlap.
                    'orderby'        => array(
                        'modified' => 'DESC',
                        'ID'       => 'DESC',
                    ),
                    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only posts with pending suggestions carry the key; one page is read at a time.
                    'meta_key'       => self::META_KEY,
                )
            )
        );

        return array(
            'ids'      => array_values(
                array_filter(
                    array_slice( $ids, 0, self::PAGE_SIZE ),
                    static function ( int $post_id ): bool {
                        return current_user_can( 'edit_post', $post_id );
                    }
                )
            ),
            'has_more' => count( $ids ) > self::PAGE_SIZE,
        );
    }
}
