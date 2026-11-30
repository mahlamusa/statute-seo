<?php
/**
 * AI agent log presenter.
 *
 * @package StatuteSeo\Abilities\Log
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Adds what the Logs > AI agent tab shows to log rows: the date in the
 * site's time zone and format, the user's display name and edit links for
 * the posts a run touched.
 *
 * Edit links are given only for posts the current user may edit, so the
 * log never links to a post the user cannot open.
 *
 * @since 1.0.0
 */
class AbilityLogPresenter {

    /**
     * Object IDs the tab lists before it counts the rest; only these get links.
     *
     * Keep it equal to `SHOWN_IDS` in `assets/js/pages/logs/agentLog.js`,
     * which lists this many IDs.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const SHOWN_IDS = 5;

    /**
     * A row with its date, user name and edit links.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $row Row from {@see AbilityLogRepository}.
     *
     * @return array<string, mixed> Row plus `date`, `user_name` (empty when the user no longer exists) and `edit_links`.
     */
    public function present( array $row ): array {
        $user  = get_userdata( (int) $row['user_id'] );
        $saved = strtotime( (string) $row['created_at'] . ' UTC' );

        return $row + array(
            'date'       => false === $saved ? '' : (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $saved ),
            'user_name'  => $user ? (string) $user->display_name : '',
            'edit_links' => 'post' === $row['object_type'] ? $this->edit_links( (array) $row['object_ids'] ) : array(),
        );
    }

    /**
     * Edit links for the first posts of a row that the current user may edit.
     *
     * @since 1.0.0
     *
     * @param array<int, int|string> $ids Post IDs.
     *
     * @return array<int, array{id: int, url: string}> Links, in the order of the IDs.
     */
    private function edit_links( array $ids ): array {
        $links = array();
        foreach ( array_slice( $ids, 0, self::SHOWN_IDS ) as $id ) {
            $id = (int) $id;
            if ( $id <= 0 || null === get_post( $id ) || ! current_user_can( 'edit_post', $id ) ) {
                continue;
            }
            $url = (string) get_edit_post_link( $id, 'raw' );
            if ( '' !== $url ) {
                $links[] = array(
                    'id'  => $id,
                    'url' => $url,
                );
            }
        }

        return $links;
    }
}
