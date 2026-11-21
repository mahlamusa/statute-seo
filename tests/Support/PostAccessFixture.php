<?php
/**
 * Test helper with posts of several owners and statuses and a role model.
 *
 * @package StatuteSeo\Tests\Support
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Support;

use Brain\Monkey\Functions;
use WP_Post;

/**
 * Stubs get_post() and current_user_can() for the per-post access checks.
 *
 * The current user is an author (ID 2), an editor, an administrator, a
 * subscriber or nobody. Reusable blocks are the post type the public
 * cannot view. `read_post` on a published post needs `read`;
 * `edit_post` needs the post's author or an editor or administrator, as
 * WordPress maps those capabilities for the default roles.
 *
 * @since 1.0.0
 */
trait PostAccessFixture {

    /**
     * Post IDs by name.
     *
     * @since 1.0.0
     *
     * @var array<string, int>
     */
    protected static array $post_ids = array(
        'own draft'       => 10,
        'other draft'     => 11,
        'other private'   => 12,
        'other published' => 13,
        'other pending'   => 14,
        'other scheduled' => 15,
        'other password'  => 16,
        'own published'   => 17,
        'other block'     => 18,
        'other trashed'   => 19,
        'nonexistent'     => 999,
    );

    /**
     * Posts that exist, by ID.
     *
     * @since 1.0.0
     *
     * @return array<int, WP_Post> Posts.
     */
    protected static function fixture_posts(): array {
        $rows  = array(
            10 => array( 2, 'draft', '' ),
            11 => array( 3, 'draft', '' ),
            12 => array( 3, 'private', '' ),
            13 => array( 3, 'publish', '' ),
            14 => array( 3, 'pending', '' ),
            15 => array( 3, 'future', '' ),
            16 => array( 3, 'publish', 'secret' ),
            17 => array( 2, 'publish', '' ),
            18 => array( 3, 'publish', '', 'wp_block' ),
            19 => array( 3, 'trash', '' ),
        );
        $posts = array();
        foreach ( $rows as $id => $row ) {
            $post                = new WP_Post();
            $post->ID            = $id;
            $post->post_author   = $row[0];
            $post->post_status   = $row[1];
            $post->post_password = $row[2];
            $post->post_type     = $row[3] ?? 'post';
            $post->post_title    = 'Post ' . $id;
            $post->post_date     = '2026-11-01 00:00:00';
            $posts[ $id ]        = $post;
        }

        return $posts;
    }

    /**
     * Stub get_post(), current_user_can() and the hidden posts lookup for a role.
     *
     * @since 1.0.0
     *
     * @param string              $role  author, editor, administrator, subscriber or anonymous.
     * @param array<int, WP_Post> $extra More posts, by ID, besides the fixture posts.
     *
     * @return void
     */
    protected function act_as( string $role, array $extra = array() ): void {
        $posts = self::fixture_posts() + $extra;
        $caps  = array(
            'administrator' => array( 'read', 'statute_seo_optimizer', 'manage_options', 'edit_others_posts' ),
            'editor'        => array( 'read', 'statute_seo_optimizer', 'edit_others_posts' ),
            'author'        => array( 'read', 'statute_seo_optimizer' ),
            'subscriber'    => array( 'read' ),
            'anonymous'     => array(),
        )[ $role ];

        Functions\when( 'get_post' )->alias(
            static function ( $post_id ) use ( $posts ) {
                return $posts[ (int) $post_id ] ?? null;
            }
        );
        Functions\when( 'get_current_user_id' )->justReturn( 'author' === $role ? 2 : 0 );
        Functions\when( 'get_post_type_object' )->justReturn( (object) array( 'cap' => (object) array( 'edit_others_posts' => 'edit_others_posts' ) ) );
        // Published password protected posts of other authors, as the hidden posts lookup asks for them.
        Functions\when( 'get_posts' )->alias(
            static function ( array $args ) use ( $posts ): array {
                $ids = array();
                foreach ( $posts as $id => $post ) {
                    if ( 'publish' === $post->post_status && '' !== $post->post_password && ! in_array( (int) $post->post_author, $args['author__not_in'] ?? array(), true ) ) {
                        $ids[] = $id;
                    }
                }

                return $ids;
            }
        );
        Functions\when( 'is_post_type_viewable' )->alias(
            static function ( $post_type ): bool {
                return 'wp_block' !== $post_type;
            }
        );
        Functions\when( 'current_user_can' )->alias(
            static function ( string $cap, $post_id = null ) use ( $posts, $caps, $role ): bool {
                if ( 'read_post' === $cap || 'edit_post' === $cap ) {
                    $post = $posts[ (int) $post_id ] ?? null;
                    if ( ! $post ) {
                        return false;
                    }
                    if ( 'read_post' === $cap && 'publish' === $post->post_status ) {
                        return in_array( 'read', $caps, true );
                    }

                    return in_array( 'edit_others_posts', $caps, true ) || ( 'author' === $role && 2 === (int) $post->post_author );
                }

                return in_array( $cap, $caps, true );
            }
        );
    }
}
