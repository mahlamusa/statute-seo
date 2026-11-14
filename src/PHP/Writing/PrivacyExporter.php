<?php
/**
 * Personal data exporter for AI runs.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a user's AI runs to the WordPress personal data export.
 *
 * Registered on `wp_privacy_personal_data_exporters`. Exports in pages of
 * {@see self::PER_PAGE} runs, the way WordPress asks. Other Content AI data
 * (chat conversations) registers its own exporter next to this one.
 *
 * @since 1.0.0
 */
class PrivacyExporter {

    /**
     * Runs exported per page.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PER_PAGE = 50;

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
     * Add this exporter to the registered exporters.
     *
     * @since 1.0.0
     *
     * @param array<string, array<string, mixed>> $exporters Registered exporters.
     *
     * @return array<string, array<string, mixed>> Exporters.
     */
    public function register( array $exporters ): array {
        $exporters['statute-seo-ai-runs'] = array(
            'exporter_friendly_name' => __( 'Statute SEO Content AI history', 'statute-seo' ),
            'callback'               => array( $this, 'export' ),
        );

        return $exporters;
    }

    /**
     * Export one page of the runs of the user with an email address.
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

        $runs  = $this->history->page_for_user( (int) $user->ID, $page, self::PER_PAGE );
        $items = array();
        foreach ( $runs as $run ) {
            $items[] = array(
                'group_id'    => 'statute-seo-ai-runs',
                'group_label' => __( 'Statute SEO Content AI history', 'statute-seo' ),
                'item_id'     => 'statute-seo-ai-run-' . $run['id'],
                'data'        => array(
                    array(
                        'name'  => __( 'Date', 'statute-seo' ),
                        'value' => $run['created_at'],
                    ),
                    array(
                        'name'  => __( 'Kind', 'statute-seo' ),
                        'value' => $run['kind'],
                    ),
                    array(
                        'name'  => __( 'Tool', 'statute-seo' ),
                        'value' => $run['tool'],
                    ),
                    array(
                        'name'  => __( 'Post ID', 'statute-seo' ),
                        'value' => (string) $run['post_id'],
                    ),
                    array(
                        'name'  => __( 'Input', 'statute-seo' ),
                        'value' => (string) wp_json_encode( $run['input'] ),
                    ),
                    array(
                        'name'  => __( 'Output', 'statute-seo' ),
                        'value' => $run['output'],
                    ),
                    array(
                        'name'  => __( 'Status', 'statute-seo' ),
                        'value' => $run['status'],
                    ),
                    array(
                        'name'  => __( 'Language', 'statute-seo' ),
                        'value' => $run['language'],
                    ),
                    array(
                        'name'  => __( 'Voice profile', 'statute-seo' ),
                        'value' => $run['voice_id'],
                    ),
                    array(
                        'name'  => __( 'Sources', 'statute-seo' ),
                        'value' => (string) wp_json_encode( $run['sources'] ),
                    ),
                    array(
                        'name'  => __( 'Words', 'statute-seo' ),
                        'value' => (string) $run['words'],
                    ),
                    array(
                        'name'  => __( 'Credits', 'statute-seo' ),
                        'value' => (string) $run['credits'],
                    ),
                ),
            );
        }

        return array(
            'data' => $items,
            'done' => count( $runs ) < self::PER_PAGE,
        );
    }
}
