<?php
/**
 * Reports dropped optimize content edits to Statute Cloud for a refund.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Jobs\JobException;
use StatuteSeo\Plugin;
use StatuteSeo\Utils\Logger;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Tells Statute Cloud that an optimize result's content edits were not applied.
 *
 * When the post changed while the AI worked, the plugin keeps the post
 * content and Statute Cloud refunds the content-edit part of the job once
 * it is told. A refund is added to the post's content-kept message while
 * that run of the job is still the post's latest optimize status. A network
 * error, a rate limit or a server error is thrown so the job is retried
 * later; Statute Cloud
 * never refunds a job twice, so a retry is safe. Any other answer (job not
 * found, not completed, refund window closed, or a Statute Cloud version
 * without the endpoint) is final and only logged.
 *
 * @since 1.0.0
 */
final class UnappliedEditsReporter {

    /**
     * Statute Cloud API client.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient $api Statute Cloud API client.
     */
    public function __construct( ApiClient $api ) {
        $this->api = $api;
    }

    /**
     * Build the reporter with the plugin's shared API client.
     *
     * @since 1.0.0
     *
     * @return self Reporter.
     */
    public static function create(): self {
        return new self( Plugin::get_instance()->get_cloud_api() );
    }

    /**
     * Report a job's dropped content edits and show the refund on the post.
     *
     * @since 1.0.0
     *
     * @param string $job_id  Statute Cloud job ID of the optimize result.
     * @param int    $post_id Post whose content edits were dropped.
     *
     * @return void
     * @throws JobException When Statute Cloud could not be reached or failed, so the job is retried.
     */
    public function report( string $job_id, int $post_id ): void {
        $response = $this->api->report_unapplied_edits( $job_id );
        if ( is_wp_error( $response ) ) {
            if ( self::is_transient( $response ) ) {
                throw new JobException( esc_html( $response->get_error_message() ) );
            }
            $data = $response->get_error_data();
            Logger::log(
                'optimize_unapplied',
                'error',
                array(
                    'job_id'  => $job_id,
                    'post_id' => $post_id,
                    'code'    => is_array( $data ) && ! empty( $data['code'] ) ? (string) $data['code'] : $response->get_error_code(),
                    'status'  => is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0,
                )
            );
            return;
        }

        OptimizeStatus::refunded( $post_id, $job_id, (int) ( $response['refunded'] ?? 0 ) );
    }

    /**
     * Whether an error is worth retrying: Statute Cloud was unreachable, busy or failed.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from the API client.
     *
     * @return bool True for a network error, a token refresh already running, a rate limit or a server error.
     */
    private static function is_transient( WP_Error $error ): bool {
        $data   = $error->get_error_data();
        $status = is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0;

        return in_array( $error->get_error_code(), array( 'cloud_unreachable', 'refresh_in_progress' ), true )
            || 429 === $status
            || $status >= 500;
    }
}
