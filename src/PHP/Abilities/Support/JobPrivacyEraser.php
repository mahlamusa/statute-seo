<?php
/**
 * Personal data eraser for the jobs started by abilities.
 *
 * @package StatuteSeo\Abilities\Support
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Deletes a user's ability jobs, with the input they were started with, when
 * WordPress erases their personal data.
 *
 * Registered on `wp_privacy_personal_data_erasers` whether or not the AI
 * Agent Access module is on. Deletes {@see self::BATCH} jobs at a time and
 * reports it is done when a batch was not full.
 *
 * @since 1.0.0
 */
class JobPrivacyEraser {

    /**
     * Jobs deleted per batch.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const BATCH = 500;

    /**
     * Job registry.
     *
     * @since 1.0.0
     *
     * @var JobRegistry
     */
    private JobRegistry $jobs;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param JobRegistry $jobs Job registry.
     */
    public function __construct( JobRegistry $jobs ) {
        $this->jobs = $jobs;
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
        $erasers[ JobPrivacyExporter::ID ] = array(
            'eraser_friendly_name' => __( 'Statute SEO AI agent jobs', 'statute-seo' ),
            'callback'             => array( $this, 'erase' ),
        );

        return $erasers;
    }

    /**
     * Erase one batch of the jobs of the user with an email address.
     *
     * WordPress also passes the page number, which is not needed because each
     * batch deletes the oldest jobs left.
     *
     * @since 1.0.0
     *
     * @param string $email Email address of the user.
     *
     * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool} Eraser response.
     */
    public function erase( string $email ): array {
        $user    = get_user_by( 'email', $email );
        $removed = $user ? $this->jobs->delete_for_user( (int) $user->ID, self::BATCH ) : 0;

        return array(
            'items_removed'  => $removed > 0,
            'items_retained' => false,
            'messages'       => array(),
            'done'           => $removed < self::BATCH,
        );
    }
}
