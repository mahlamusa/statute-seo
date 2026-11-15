<?php
/**
 * OgImageRenderJob — renders a post's social image again after an update.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use StatuteSeo\Cloud\OgImage\OgImageErrors;
use StatuteSeo\Cloud\OgImage\OgImageFields;
use StatuteSeo\Cloud\OgImage\OgImageService;
use StatuteSeo\Cloud\OgImage\OgImageStatus;
use StatuteSeo\Utils\Logger;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Action Scheduler job: the free social image re-render of a published post.
 *
 * The first run (attempt 0) is queued by OgImageAutoRender ten seconds
 * after the last update. While a render of the post is queued, each run asks
 * Statute Cloud how it is doing (the result webhook may bring it first) and
 * runs again later, up to MAX_CHECKS times. Otherwise it asks for a new
 * render only when the post still uses a generated social image and
 * something the image draws changed since the last render, so an update
 * without such a change sends nothing. Renders are free, so it never spends
 * credits, and it never makes an AI background.
 *
 * @since 1.0.0
 */
class OgImageRenderJob extends AbstractJob {

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     */
    public const HOOK = 'statute_seo_og_image_render';

    /**
     * Status checks of a queued render before the job leaves it to the webhook.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_CHECKS = 20;

    /**
     * Seconds between status checks.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const CHECK_DELAY = 15;

    /**
     * Seconds to wait when Statute Cloud is busy with other renders of the organization.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const BUSY_DELAY = 60;

    /**
     * Post to render.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $post_id;

    /**
     * 0 for the render, then the number of the status check.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $attempt;

    /**
     * Construct a job instance for dispatch, or the registration singleton without arguments.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post to render.
     * @param int $attempt 0 for the render, then the number of the status check.
     */
    public function __construct( int $post_id = 0, int $attempt = 0 ) {
        $this->post_id = $post_id;
        $this->attempt = $attempt;
    }

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string Hook name.
     */
    public function get_hook(): string {
        return self::HOOK;
    }

    /**
     * Action Scheduler group.
     *
     * @since 1.0.0
     *
     * @return string Group name.
     */
    public function get_group(): string {
        return JobDispatcher::GROUP_AI;
    }

    /**
     * Arguments for this job instance.
     *
     * @since 1.0.0
     *
     * @return array<int, int> Post ID and attempt.
     */
    public function get_args(): array {
        return array( $this->post_id, $this->attempt );
    }

    /**
     * Render the post's social image again when it changed, or check the queued render.
     *
     * Cloud errors are logged: nobody asked for this render directly, so
     * there is nobody to show them to; the SEO panel shows the failed render.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Post ID and attempt from Action Scheduler.
     *
     * @return void
     */
    public function handle( ...$args ): void {
        $post_id = isset( $args[0] ) ? (int) $args[0] : 0;
        $attempt = isset( $args[1] ) ? (int) $args[1] : 0;
        if ( $post_id < 1 || 'publish' !== get_post_status( $post_id ) ) {
            return;
        }

        // One run per post at a time: a run that finds another one working checks again later.
        $this->with_lock(
            'statute_seo_og_image_render_' . $post_id,
            MINUTE_IN_SECONDS,
            function () use ( $post_id, $attempt ): void {
                $this->run( $post_id, $attempt );
            },
            function () use ( $post_id, $attempt ): void {
                $this->check_later( $post_id, $attempt, self::CHECK_DELAY );
            }
        );
    }

    /**
     * Check the queued render, or render again when the social image changed.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     * @param int $attempt This run's attempt.
     *
     * @return void
     */
    private function run( int $post_id, int $attempt ): void {
        $service = $this->service();
        $status  = $service->check( $post_id );
        if ( null !== $status && OgImageStatus::QUEUED === $status['status'] ) {
            $this->check_later( $post_id, $attempt, self::CHECK_DELAY );
            return;
        }

        if ( ! ( new OgImageFields() )->uses_generated( $post_id ) || ! $service->changed( $post_id ) ) {
            return;
        }

        $result = $service->generate( $post_id );
        if ( is_wp_error( $result ) ) {
            $this->failed( $post_id, $attempt, $result );
            return;
        }
        if ( OgImageService::QUEUED === $result['status'] ) {
            $this->check_later( $post_id, $attempt, max( self::CHECK_DELAY, (int) $result['eta_seconds'] ) );
        }
    }

    /**
     * Handle a render request that failed.
     *
     * Statute Cloud being busy with other renders of the organization is
     * retried a minute later. A request it refused for good was recorded by
     * the service; any other failure is recorded here. Both are logged:
     * nobody asked for this render directly, and the SEO panel shows the
     * failed render.
     *
     * @since 1.0.0
     *
     * @param int      $post_id Post ID.
     * @param int      $attempt This run's attempt.
     * @param WP_Error $error   The failure.
     *
     * @return void
     */
    private function failed( int $post_id, int $attempt, WP_Error $error ): void {
        $data = $error->get_error_data();
        $code = is_array( $data ) ? (string) ( $data['code'] ?? '' ) : '';
        if ( 'too_many_pending' === $code ) {
            $this->check_later( $post_id, $attempt, self::BUSY_DELAY );
            return;
        }
        if ( ! in_array( $code, OgImageErrors::PERMANENT, true ) ) {
            OgImageStatus::failed( $post_id, $error->get_error_message(), '' );
        }
        Logger::log(
            'cloud_job',
            'error',
            array(
                'post_id' => $post_id,
                'type'    => 'og_image_render',
                'message' => $error->get_error_message(),
            )
        );
    }

    /**
     * The social image service.
     *
     * @since 1.0.0
     *
     * @return OgImageService Service wired to the plugin API client.
     */
    protected function service(): OgImageService {
        return OgImageService::make();
    }

    /**
     * Run the job again later to check the queued render, unless it ran MAX_CHECKS times.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     * @param int $attempt This run's attempt.
     * @param int $delay   Seconds to wait.
     *
     * @return void
     */
    private function check_later( int $post_id, int $attempt, int $delay ): void {
        if ( $attempt < self::MAX_CHECKS ) {
            JobDispatcher::single( new self( $post_id, $attempt + 1 ), $delay );
        }
    }
}
