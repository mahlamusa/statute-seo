<?php
/**
 * Users as filter options.
 *
 * @package StatuteSeo\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Turns user IDs into the options of a user filter, for the Content AI
 * history and the AI agent log.
 *
 * @since 1.0.0
 */
class UserOptions {

    /**
     * The users a filter can pick, as options.
     *
     * @since 1.0.0
     *
     * @param int[] $user_ids User IDs.
     *
     * @return array<int, array{id: int, name: string}> Users that still exist, by name.
     */
    public static function from_ids( array $user_ids ): array {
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
