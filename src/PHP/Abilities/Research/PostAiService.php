<?php
/**
 * FAQ generation and internal link suggestions for AI agents.
 *
 * @package StatuteSeo\Abilities\Research
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Research;

use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\CloudAi\CloudFailure;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Cloud\Faq\FaqService;
use StatuteSeo\Cloud\Faq\FaqStatus;
use StatuteSeo\Cloud\Jobs\FaqJobHandler;
use StatuteSeo\Cloud\Jobs\InternalLinksHandler;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\InternalLinks\InternalLinksService;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Asks for a post's FAQ and internal link suggestions through the services
 * the editor drawer uses, records each request as a job, and reports the job
 * from what those services stored for the post.
 *
 * Neither changes the post: the FAQ pairs and the link suggestions wait in
 * the SEO drawer for a person to insert them, as when the drawer asked. The
 * services hold the post's lock while they check for a running job and send
 * a new one, so an agent call that overlaps a drawer request for the same
 * post never pays twice: the same request reuses the running job, and a call
 * made while the other is still sending answers `in_progress`.
 *
 * @since 1.0.0
 */
class PostAiService {

    /**
     * Job type of a FAQ request.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FAQ = 'faq';

    /**
     * Job type of an internal link suggestion request.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const INTERNAL_LINKS = 'internal_links';

    /**
     * FAQ generator.
     *
     * @since 1.0.0
     *
     * @var FaqService
     */
    private FaqService $faq;

    /**
     * Internal link suggestions.
     *
     * @since 1.0.0
     *
     * @var InternalLinksService
     */
    private InternalLinksService $links;

    /**
     * Statute Cloud error mapping.
     *
     * @since 1.0.0
     *
     * @var CloudFailure
     */
    private CloudFailure $failure;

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
     * @param FaqService           $faq     FAQ generator.
     * @param InternalLinksService $links   Internal link suggestions.
     * @param CloudFailure         $failure Statute Cloud error mapping.
     * @param JobRegistry          $jobs    Job registry.
     */
    public function __construct( FaqService $faq, InternalLinksService $links, CloudFailure $failure, JobRegistry $jobs ) {
        $this->faq     = $faq;
        $this->links   = $links;
        $this->failure = $failure;
        $this->jobs    = $jobs;
    }

    /**
     * Ask for a post's FAQ.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Input with `post_id`.
     *
     * @return AbilityOutcome|WP_Error The job, or the error.
     */
    public function faq( array $input ) {
        $post_id = (int) ( $input['post_id'] ?? 0 );
        $receipt = $this->faq->start( $post_id );
        if ( is_wp_error( $receipt ) ) {
            return $this->failure->error( $receipt );
        }

        return $this->started( self::FAQ, $post_id, $receipt->job_id );
    }

    /**
     * Ask for a post's internal link suggestions.
     *
     * Suggestions already made for the same content are answered from the
     * cache at no cost; the job then reads complete at once.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Input with `post_id`.
     *
     * @return AbilityOutcome|WP_Error The job, or the error.
     */
    public function internal_links( array $input ) {
        $post_id = (int) ( $input['post_id'] ?? 0 );
        $result  = $this->links->request( $post_id, false );
        if ( is_wp_error( $result ) ) {
            return $this->failure->error( $result );
        }

        return $this->started( self::INTERNAL_LINKS, $post_id, $result['hash'] );
    }

    /**
     * The status of a FAQ job.
     *
     * @since 1.0.0
     *
     * @param array{ref: string} $job Job record; `ref` is the post ID and the Statute Cloud job ID.
     *
     * @return array{status: string, result?: array<string, mixed>} Status, and the pairs or the failure once known.
     */
    public function faq_status( array $job ): array {
        list( $post_id, $cloud_job_id ) = self::ref( $job['ref'] );

        $latest = LatestPostJob::get( $post_id, FaqJobHandler::TYPE );
        if ( null === $latest || $latest['job_id'] !== $cloud_job_id ) {
            return self::replaced();
        }

        $status = FaqStatus::get( $post_id );
        switch ( null === $status ? '' : $status['status'] ) {
            case FaqStatus::COMPLETED:
                return array(
                    'status' => 'complete',
                    'result' => array(
                        'post_id' => $post_id,
                        'faqs'    => $status['faqs'],
                    ),
                );
            case FaqStatus::FAILED:
                return array(
                    'status' => 'failed',
                    'result' => array( 'message' => $status['message'] ),
                );
            default:
                return array( 'status' => 'running' );
        }
    }

    /**
     * The status of an internal link suggestion job.
     *
     * A job without a result whose post got a newer request reads
     * `cancelled`, not failed, so an agent is not led to pay again for it.
     *
     * @since 1.0.0
     *
     * @param array{ref: string} $job Job record; `ref` is the post ID and the request hash.
     *
     * @return array{status: string, result?: array<string, mixed>} Status, and the suggestions or the failure once known.
     */
    public function internal_links_status( array $job ): array {
        list( $post_id, $hash ) = self::ref( $job['ref'] );

        $status = $this->links->status( $post_id, $hash );
        if ( InternalLinksService::COMPLETED !== $status['status'] ) {
            $latest = LatestPostJob::get( $post_id, InternalLinksHandler::TYPE );
            if ( null !== $latest && $latest['hash'] !== $hash ) {
                return self::replaced();
            }
        }

        switch ( $status['status'] ) {
            case InternalLinksService::COMPLETED:
                return array(
                    'status' => 'complete',
                    'result' => array(
                        'post_id'     => $post_id,
                        'suggestions' => $status['suggestions'],
                    ),
                );
            case InternalLinksService::FAILED:
                return array(
                    'status' => 'failed',
                    'result' => array( 'message' => $status['message'] ?? '' ),
                );
            default:
                return array( 'status' => 'running' );
        }
    }

    /**
     * Record a request as a job.
     *
     * @since 1.0.0
     *
     * @param string $type    Job type.
     * @param int    $post_id Post the request is for.
     * @param string $key     Statute Cloud job ID or request hash.
     *
     * @return AbilityOutcome The job, logged against the post; credits are charged when Statute Cloud answers, so none are recorded yet.
     */
    private function started( string $type, int $post_id, string $key ): AbilityOutcome {
        $job_id = $this->jobs->create( $type, $post_id . ':' . $key, get_current_user_id() );

        return AbilityOutcome::of( array( 'job_id' => $job_id ) )->with_job_id( $job_id )->with_object_ids( array( $post_id ) );
    }

    /**
     * The post ID and the key of a job reference.
     *
     * @since 1.0.0
     *
     * @param string $ref Job reference, `<post ID>:<key>`.
     *
     * @return array{0: int, 1: string} Post ID and key.
     */
    private static function ref( string $ref ): array {
        $parts = explode( ':', $ref, 2 );

        return array( (int) $parts[0], $parts[1] ?? '' );
    }

    /**
     * The status of a job a newer request for the post replaced.
     *
     * @since 1.0.0
     *
     * @return array{status: string, result: array<string, string>} Cancelled status with the reason.
     */
    private static function replaced(): array {
        return array(
            'status' => 'cancelled',
            'result' => array( 'message' => __( 'A newer request for this post replaced this result.', 'statute-seo' ) ),
        );
    }
}
