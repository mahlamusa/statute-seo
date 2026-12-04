<?php
/**
 * Personal data exporter for the jobs started by abilities.
 *
 * @package StatuteSeo\Abilities\Support
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a user's ability jobs, with the input they were started with, to the
 * WordPress personal data export.
 *
 * The input holds what the user typed, such as seed keywords, and the
 * eraser deletes it as personal data, so the export shows it too. Registered
 * on `wp_privacy_personal_data_exporters` whether or not the AI Agent Access
 * module is on. Exports in pages of {@see self::PER_PAGE} jobs, the way
 * WordPress asks.
 *
 * @since 1.0.0
 */
class JobPrivacyExporter {

    /**
     * Jobs exported per page.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PER_PAGE = 100;

    /**
     * Exporter, eraser and group ID.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ID = 'statute-seo-ability-jobs';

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
     * Add this exporter to the registered exporters.
     *
     * @since 1.0.0
     *
     * @param array<string, array<string, mixed>> $exporters Registered exporters.
     *
     * @return array<string, array<string, mixed>> Exporters.
     */
    public function register( array $exporters ): array {
        $exporters[ self::ID ] = array(
            'exporter_friendly_name' => __( 'Statute SEO AI agent jobs', 'statute-seo' ),
            'callback'               => array( $this, 'export' ),
        );

        return $exporters;
    }

    /**
     * Export one page of the jobs of the user with an email address.
     *
     * @since 1.0.0
     *
     * @param string $email Email address of the user.
     * @param int    $page  Page number, from 1.
     *
     * @return array{data: array<int, array<string, mixed>>, done: bool} Export items and whether this was the last page.
     */
    public function export( string $email, int $page = 1 ): array {
        $user = get_user_by( 'email', $email );
        $jobs = $user ? $this->jobs->stored_for_user( (int) $user->ID ) : array();
        $page = max( 1, $page );

        $items = array();
        foreach ( array_slice( $jobs, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE, true ) as $job_id => $job ) {
            $items[] = array(
                'group_id'    => self::ID,
                'group_label' => __( 'Statute SEO AI agent jobs', 'statute-seo' ),
                'item_id'     => self::ID . '-' . $job_id,
                'data'        => array(
                    array(
                        'name'  => __( 'Job ID', 'statute-seo' ),
                        'value' => (string) $job_id,
                    ),
                    array(
                        'name'  => __( 'Job type', 'statute-seo' ),
                        'value' => (string) ( $job['type'] ?? '' ),
                    ),
                    array(
                        'name'  => __( 'Started', 'statute-seo' ),
                        'value' => isset( $job['created_at'] ) ? gmdate( 'Y-m-d H:i:s', (int) $job['created_at'] ) : '',
                    ),
                    array(
                        'name'  => __( 'Input', 'statute-seo' ),
                        'value' => isset( $job['input'] ) ? (string) wp_json_encode( $job['input'] ) : '',
                    ),
                ),
            );
        }

        return array(
            'data' => $items,
            'done' => count( $jobs ) <= $page * self::PER_PAGE,
        );
    }
}
