<?php
/**
 * Starts the AI fixes an agent asks for.
 *
 * @package StatuteSeo\Abilities\CloudAi
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\CloudAi;

use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\Support\AbilityError;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\BulkMeta\BulkMetaFields;
use StatuteSeo\BulkMeta\BulkMetaService;
use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\ImageAlt\ImageAltService;
use StatuteSeo\Optimize\OptimizeMetrics;
use StatuteSeo\Services\BulkOptimizeService;
use StatuteSeo\TrackedPostTypes;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Runs bulk titles and descriptions, bulk Optimize and alt text for the AI
 * agent abilities, through the services the Posts list and the Media Library
 * use, and records each run as a job.
 *
 * Runs only after the credit guard accepted the call. The services skip the
 * posts and images the user may not edit, so each item is checked as in the
 * screens. Bulk titles and descriptions keep their rule: an empty field is
 * filled, a field that has a value waits for review.
 *
 * @since 1.0.0
 */
class AiFixService {

    /**
     * Bulk titles and descriptions.
     *
     * @since 1.0.0
     *
     * @var BulkMetaService
     */
    private BulkMetaService $meta;

    /**
     * Bulk Optimize.
     *
     * @since 1.0.0
     *
     * @var BulkOptimizeService
     */
    private BulkOptimizeService $optimize;

    /**
     * Alt text.
     *
     * @since 1.0.0
     *
     * @var ImageAltService
     */
    private ImageAltService $alt_text;

    /**
     * Statute Cloud check, for the connect URL of a refusal.
     *
     * @since 1.0.0
     *
     * @var CloudRequirement
     */
    private CloudRequirement $cloud;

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
     * @param BulkMetaService     $meta     Bulk titles and descriptions.
     * @param BulkOptimizeService $optimize Bulk Optimize.
     * @param ImageAltService     $alt_text Alt text.
     * @param CloudRequirement    $cloud    Statute Cloud check.
     * @param JobRegistry         $jobs     Job registry.
     */
    public function __construct( BulkMetaService $meta, BulkOptimizeService $optimize, ImageAltService $alt_text, CloudRequirement $cloud, JobRegistry $jobs ) {
        $this->meta     = $meta;
        $this->optimize = $optimize;
        $this->alt_text = $alt_text;
        $this->cloud    = $cloud;
        $this->jobs     = $jobs;
    }

    /**
     * Queue titles and descriptions for posts.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Input with `post_ids`, and optionally `fields` and `mode`.
     *
     * @return AbilityOutcome|WP_Error Job and counts, or the error.
     */
    public function titles_descriptions( array $input ) {
        $user_id  = get_current_user_id();
        $post_ids = AiFixEstimates::ids( $input['post_ids'] ?? array() );

        // The service sanitizes the fields; the input schema already limits the mode to its values.
        $result = $this->meta->start( $post_ids, $user_id, (array) ( $input['fields'] ?? BulkMetaFields::keys() ), (string) ( $input['mode'] ?? BulkMetaFields::MODE_EMPTY ) );
        if ( is_wp_error( $result ) ) {
            return $this->cloud_error( $result );
        }

        $job_id = $this->jobs->create( AiFixJobStatus::META, $result['receipt']->batch_id, $user_id );
        $counts = array(
            'queued'      => $result['queued'],
            'skipped'     => $result['skipped'],
            'in_progress' => $result['in_progress'],
            'not_audited' => $result['not_audited'],
        );

        return $this->outcome( $job_id, $counts, $post_ids, $result['queued'] < count( $post_ids ) );
    }

    /**
     * Queue Optimize for posts.
     *
     * Only posts of the tracked post types are handed to the service, as the
     * Posts list offers Optimize for no others: an attachment or a post of
     * another type could otherwise be audited and then charged for. Every
     * other ID, a missing one included, is counted as skipped, the same as a
     * post the user cannot edit, so the answer never tells whether it exists.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Input with `post_ids`, and optionally `groups` and `featured_image`.
     *
     * @return AbilityOutcome|WP_Error Job and counts, or the error.
     */
    public function optimize( array $input ) {
        $user_id  = get_current_user_id();
        $post_ids = AiFixEstimates::ids( $input['post_ids'] ?? array() );
        $groups   = OptimizeMetrics::sanitize_groups( $input['groups'] ?? OptimizeMetrics::group_keys() );

        // Only the post types the Posts list offers Optimize for; any other ID, a missing one included, is skipped as uneditable.
        $tracked = array_values(
            array_filter(
                $post_ids,
                static function ( int $id ): bool {
                    return in_array( get_post_type( $id ), TrackedPostTypes::get(), true );
                }
            )
        );

        $result = $this->optimize->queue( $tracked, $user_id, $groups, rest_sanitize_boolean( (string) ( $input['featured_image'] ?? '' ) ) );
        if ( is_wp_error( $result ) ) {
            return $this->cloud_error( $result );
        }

        $job_id = $this->jobs->create( AiFixJobStatus::OPTIMIZE, $result['batch_id'], $user_id );
        $counts = array(
            'queued'      => $result['queued'],
            'skipped'     => $result['skipped'] + count( $post_ids ) - count( $tracked ),
            'too_long'    => $result['too_long'],
            'in_progress' => $result['in_progress'],
            'not_audited' => $result['not_audited'],
        );

        return $this->outcome( $job_id, $counts, $post_ids, $result['queued'] < count( $post_ids ) );
    }

    /**
     * Queue alt text for the images that have none.
     *
     * Only the images without alt text, the ones the credit guard priced,
     * are handed to the service. A cloud error that stops the run after some
     * images were queued is reported in `error` next to the job, since those
     * images are already charged and are being written; it carries the
     * message the Media Library shows, not the ability error, whose message
     * says nothing was charged.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Input with `attachment_ids`, and optionally `update_content`.
     *
     * @return AbilityOutcome|WP_Error Job (null when nothing was queued) and counts, or the error that stopped the run before any image was queued.
     */
    public function alt_text( array $input ) {
        $user_id = get_current_user_id();
        $ids     = AiFixEstimates::ids( $input['attachment_ids'] ?? array() );
        $missing = AiFixEstimates::without_alt( $ids );

        $result = $this->alt_text->queue( $missing, $user_id, rest_sanitize_boolean( (string) ( $input['update_content'] ?? '' ) ) );
        $error  = $result['error'];
        if ( $error instanceof WP_Error && 0 === $result['queued'] ) {
            return $this->cloud_error( $error );
        }

        $job_id = $result['queued'] > 0 ? $this->jobs->create( AiFixJobStatus::ALT_TEXT, implode( ',', $missing ), $user_id ) : null;
        $counts = array(
            'queued'      => $result['queued'],
            'has_alt'     => count( $ids ) - count( $missing ),
            'in_progress' => $result['in_progress'],
            'unsupported' => $result['unsupported'],
            'failed'      => $result['failed'],
            'out_of_time' => $result['out_of_time'],
            // The mapped message, as the ability error would say nothing was charged.
            'error'       => $error instanceof WP_Error ? CloudErrorMapper::map( $error )['message'] : null,
        );

        return $this->outcome( $job_id, $counts, $ids, $result['queued'] < count( $missing ) );
    }

    /**
     * The outcome of a started run.
     *
     * @since 1.0.0
     *
     * @param string|null          $job_id  Job ID, or null when nothing was queued.
     * @param array<string, mixed> $counts  Counts per outcome.
     * @param int[]                $ids     Posts or images the call named.
     * @param bool                 $partial Whether some items were not queued.
     *
     * @return AbilityOutcome Outcome; credits are charged as the results arrive, so none are recorded yet.
     */
    private function outcome( ?string $job_id, array $counts, array $ids, bool $partial ): AbilityOutcome {
        $outcome = AbilityOutcome::of( array( 'job_id' => $job_id ) + $counts )->with_object_ids( $ids );
        if ( null !== $job_id ) {
            $outcome = $outcome->with_job_id( $job_id );
        }

        return $partial ? $outcome->partial() : $outcome;
    }

    /**
     * The ability error of a Statute Cloud refusal, or the mapped service error.
     *
     * Any other error keeps the code and message {@see CloudErrorMapper}
     * gives it (so a locked site or organization reads as in the screens)
     * and drops the rest of the cloud answer.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from a service.
     *
     * @return WP_Error `not_connected`, `insufficient_credits` or `plan_required`, else the mapped code and
     *                  message with an HTTP status and no other data.
     */
    private function cloud_error( WP_Error $error ): WP_Error {
        $mapped = CloudErrorMapper::map( $error );
        switch ( $mapped['code'] ) {
            case CloudErrorMapper::NOT_CONNECTED:
            case CloudErrorMapper::SITE_MOVED:
                $context = $this->cloud->connected();

                return is_wp_error( $context ) ? $context : AbilityError::create( 'not_connected', array( 'connect_url' => (string) ( $context['urls']['connect'] ?? '' ) ) );
            case CloudErrorMapper::INSUFFICIENT_CREDITS:
                return AbilityError::create(
                    'insufficient_credits',
                    array(
                        'estimate' => null,
                        'balance'  => $mapped['credit_balance'],
                    )
                );
            case CloudErrorMapper::PLAN_REQUIRED:
                return AbilityError::create( 'plan_required', array( 'plan' => $mapped['required_plan'] ) );
            default:
                // Only the code, message and status reach the agent, as in the REST answer of the screens.
                $data   = $error->get_error_data();
                $status = $mapped['status'];
                if ( ! is_array( $data ) || ! isset( $data['status'] ) ) {
                    // A service error without a status refuses the input, such as posts with nothing to fix.
                    $status = 500 === $status ? 400 : $status;
                }

                return new WP_Error( $mapped['code'], $mapped['message'], array( 'status' => $status ) );
        }
    }
}
