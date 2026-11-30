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
 * site's time zone and format, and the user's display name.
 *
 * @since 1.0.0
 */
class AbilityLogPresenter {

    /**
     * A row with its date and user name.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $row Row from {@see AbilityLogRepository}.
     *
     * @return array<string, mixed> Row plus `date` and `user_name` (empty when the user no longer exists).
     */
    public function present( array $row ): array {
        $user  = get_userdata( (int) $row['user_id'] );
        $saved = strtotime( (string) $row['created_at'] . ' UTC' );

        return $row + array(
            'date'      => false === $saved ? '' : (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $saved ),
            'user_name' => $user ? (string) $user->display_name : '',
        );
    }
}
