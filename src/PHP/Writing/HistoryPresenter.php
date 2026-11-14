<?php
/**
 * AI run history presenter.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

defined( 'ABSPATH' ) || exit;

/**
 * Adds what the History tab shows next to a run: when, who ran it and the post it was for.
 *
 * The date is in the site's time zone, the same zone the date filters use.
 *
 * The post title is shown only when the current user may read the post,
 * and the edit and view links only when they may edit or read it, so the
 * history never reveals a post the user cannot open.
 *
 * @since 1.0.0
 */
class HistoryPresenter {

    /**
     * A run with its user and post details.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $run Run or run summary from {@see HistoryRepository}.
     *
     * @return array<string, mixed> Run plus `date` (in the site's time zone and date format), `user_name`, `post_title`, `edit_link` and `view_link`.
     */
    public function present( array $run ): array {
        $user    = get_userdata( (int) $run['user_id'] );
        $post_id = (int) $run['post_id'];
        $post    = $post_id > 0 ? get_post( $post_id ) : null;

        $readable = null !== $post && current_user_can( 'read_post', $post_id );

        $saved = strtotime( (string) $run['created_at'] . ' UTC' );

        return $run + array(
            'date'       => false === $saved ? '' : (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $saved ),
            'user_name'  => $user ? (string) $user->display_name : '',
            'post_title' => $readable ? html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) : '',
            'edit_link'  => null !== $post && current_user_can( 'edit_post', $post_id ) ? (string) get_edit_post_link( $post_id, 'raw' ) : '',
            'view_link'  => $readable ? (string) get_permalink( $post ) : '',
        );
    }

    /**
     * The users a filter can pick, as options.
     *
     * @since 1.0.0
     *
     * @param int[] $user_ids User IDs.
     *
     * @return array<int, array{id: int, name: string}> Users that still exist, by name.
     */
    public function users( array $user_ids ): array {
        $users = array();
        foreach ( $user_ids as $user_id ) {
            $user = get_userdata( $user_id );
            if ( $user ) {
                $users[] = array(
                    'id'   => (int) $user_id,
                    'name' => (string) $user->display_name,
                );
            }
        }
        usort(
            $users,
            static function ( array $a, array $b ): int {
                return strcasecmp( $a['name'], $b['name'] );
            }
        );

        return $users;
    }
}
