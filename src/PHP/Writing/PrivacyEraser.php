<?php
/**
 * Personal data eraser for AI runs.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

defined( 'ABSPATH' ) || exit;

/**
 * Deletes a user's AI runs when WordPress erases their personal data.
 *
 * Registered on `wp_privacy_personal_data_erasers`. Deletes in batches of
 * {@see self::BATCH}, the way WordPress asks, and reports it is done when a
 * batch was not full. It also drops the user's background writing jobs that
 * are still waiting for their result, so their input is erased and a result
 * that arrives later cannot save a run again. Other Content AI data (chat
 * conversations) registers its own eraser next to this one.
 *
 * @since 1.0.0
 */
class PrivacyEraser {

    /**
     * Runs deleted per batch.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const BATCH = 500;

    /**
     * History repository.
     *
     * @since 1.0.0
     *
     * @var HistoryRepository
     */
    private HistoryRepository $history;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param HistoryRepository $history History repository.
     */
    public function __construct( HistoryRepository $history ) {
        $this->history = $history;
    }

    /**
     * Add this eraser to the registered erasers.
     *
     * @since 1.0.0
     *
     * @param array<string, array<string, mixed>> $erasers Registered erasers.
     *
     * @return array<string, array<string, mixed>> Erasers.
     */
    public function register( array $erasers ): array {
        $erasers['statute-seo-ai-runs'] = array(
            'eraser_friendly_name' => __( 'Statute SEO Content AI history', 'statute-seo' ),
            'callback'             => array( $this, 'erase' ),
        );

        return $erasers;
    }

    /**
     * Erase one batch of the runs of the user with an email address.
     *
     * WordPress also passes the page number, which is not needed because each
     * batch deletes the oldest runs left.
     *
     * @since 1.0.0
     *
     * @param string $email Email address of the user.
     *
     * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool} Eraser response.
     */
    public function erase( string $email ): array {
        $user = get_user_by( 'email', $email );
        if ( ! $user ) {
            return array(
                'items_removed'  => false,
                'items_retained' => false,
                'messages'       => array(),
                'done'           => true,
            );
        }

        $dropped = PendingWriteJobs::drop_for_user( (int) $user->ID );
        $removed = $this->history->delete_for_user( (int) $user->ID, self::BATCH );

        return array(
            'items_removed'  => $removed > 0 || $dropped > 0,
            'items_retained' => false,
            'messages'       => array(),
            'done'           => $removed < self::BATCH,
        );
    }
}
