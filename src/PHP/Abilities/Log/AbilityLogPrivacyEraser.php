<?php
/**
 * Personal data eraser for the AI agent log.
 *
 * @package StatuteSeo\Abilities\Log
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Deletes a user's AI agent log rows when WordPress erases their personal data.
 *
 * Registered on `wp_privacy_personal_data_erasers` whether or not the AI
 * Agent Access module is on. Deletes in batches of {@see self::BATCH} and
 * reports it is done when a batch was not full.
 *
 * @since 1.0.0
 */
class AbilityLogPrivacyEraser {

    /**
     * Rows deleted per batch.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const BATCH = 500;

    /**
     * Agent log.
     *
     * @since 1.0.0
     *
     * @var AbilityLogRepository
     */
    private AbilityLogRepository $log;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param AbilityLogRepository $log Agent log.
     */
    public function __construct( AbilityLogRepository $log ) {
        $this->log = $log;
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
        $erasers[ AbilityLogPrivacyExporter::ID ] = array(
            'eraser_friendly_name' => __( 'Statute SEO AI agent log', 'statute-seo' ),
            'callback'             => array( $this, 'erase' ),
        );

        return $erasers;
    }

    /**
     * Erase one batch of the rows of the user with an email address.
     *
     * WordPress also passes the page number, which is not needed because each
     * batch deletes the oldest rows left.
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

        $removed = $this->log->delete_for_user( (int) $user->ID, self::BATCH );

        return array(
            'items_removed'  => $removed > 0,
            'items_retained' => false,
            'messages'       => array(),
            'done'           => $removed < self::BATCH,
        );
    }
}
