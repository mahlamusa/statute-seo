<?php
/**
 * Personal data exporter for the AI agent log.
 *
 * @package StatuteSeo\Abilities\Log
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a user's AI agent log rows to the WordPress personal data export.
 *
 * Registered on `wp_privacy_personal_data_exporters` whether or not the AI
 * Agent Access module is on. Exports in pages of {@see self::PER_PAGE}
 * rows, the way WordPress asks.
 *
 * @since 1.0.0
 */
class AbilityLogPrivacyExporter {

    /**
     * Rows exported per page.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PER_PAGE = 100;

    /**
     * Exporter and group ID.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ID = 'statute-seo-ability-log';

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
            'exporter_friendly_name' => __( 'Statute SEO AI agent log', 'statute-seo' ),
            'callback'               => array( $this, 'export' ),
        );

        return $exporters;
    }

    /**
     * Export one page of the rows of the user with an email address.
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
        if ( ! $user ) {
            return array(
                'data' => array(),
                'done' => true,
            );
        }

        $rows  = $this->log->page_for_user( (int) $user->ID, $page, self::PER_PAGE );
        $items = array();
        foreach ( $rows as $row ) {
            $items[] = array(
                'group_id'    => self::ID,
                'group_label' => __( 'Statute SEO AI agent log', 'statute-seo' ),
                'item_id'     => self::ID . '-' . $row['id'],
                'data'        => array(
                    array(
                        'name'  => __( 'Date', 'statute-seo' ),
                        'value' => $row['created_at'],
                    ),
                    array(
                        'name'  => __( 'Ability', 'statute-seo' ),
                        'value' => $row['ability'],
                    ),
                    array(
                        'name'  => __( 'Object type', 'statute-seo' ),
                        'value' => $row['object_type'],
                    ),
                    array(
                        'name'  => __( 'Object IDs', 'statute-seo' ),
                        'value' => implode( ', ', array_map( 'strval', $row['object_ids'] ) ),
                    ),
                    array(
                        'name'  => __( 'Credits', 'statute-seo' ),
                        'value' => (string) $row['credits'],
                    ),
                    array(
                        'name'  => __( 'Result', 'statute-seo' ),
                        'value' => $row['result'],
                    ),
                    array(
                        'name'  => __( 'Error code', 'statute-seo' ),
                        'value' => $row['error_code'],
                    ),
                    array(
                        'name'  => __( 'Job ID', 'statute-seo' ),
                        'value' => $row['job_id'],
                    ),
                    array(
                        'name'  => __( 'Credit estimate', 'statute-seo' ),
                        'value' => null === $row['credit_estimate'] ? '' : (string) $row['credit_estimate'],
                    ),
                ),
            );
        }

        return array(
            'data' => $items,
            'done' => count( $rows ) < self::PER_PAGE,
        );
    }
}
