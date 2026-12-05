<?php
/**
 * FAQ generator service.
 *
 * @package StatuteSeo\Cloud\Faq
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Faq;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\JobReceipt;
use StatuteSeo\Cloud\Jobs\FaqJobHandler;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Cloud\PostJobClaims;
use StatuteSeo\Cloud\ProtectedPostRefusal;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Starts FAQ generator jobs on Statute Cloud.
 *
 * Builds the request from the saved post, submits it and marks the post's
 * FAQ status as queued; the webhook fills in the pairs later.
 *
 * @since 1.0.0
 */
final class FaqService {

    /**
     * Error code for a post another request is still sending a FAQ job for.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const IN_PROGRESS = 'in_progress';

    /**
     * Cloud API client.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api_client;

    /**
     * Request builder.
     *
     * @since 1.0.0
     *
     * @var FaqRequestBuilder
     */
    private FaqRequestBuilder $builder;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient         $api_client Cloud API client.
     * @param FaqRequestBuilder $builder    Request builder.
     */
    public function __construct( ApiClient $api_client, FaqRequestBuilder $builder ) {
        $this->api_client = $api_client;
        $this->builder    = $builder;
    }

    /**
     * Queue a FAQ generator job for a post.
     *
     * While a FAQ job for the same request is still running for the post,
     * that job is returned instead of paying for a second one. The post's
     * {@see PostJobClaims} lock is held from that check until the new job is
     * remembered, so two overlapping requests (the editor drawer and an AI
     * agent, say) never both pay for it: while another request holds it,
     * `in_progress` is returned and nothing is sent.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return JobReceipt|WP_Error Receipt (the running job's when one exists), or an error: `post_not_found` (404), `password_protected` (422), `no_content` (422),
     *                             `in_progress` (409) while another request is sending a FAQ job for the post,
     *                             `not_available` (501) when Statute Cloud has no FAQ endpoint yet,
     *                             or the cloud error from ApiClient.
     */
    public function start( int $post_id ) {
        $post = get_post( $post_id );
        if ( ! $post ) {
            return new WP_Error( 'post_not_found', __( 'Post not found.', 'statute-seo' ), array( 'status' => 404 ) );
        }
        $refusal = ProtectedPostRefusal::for_post( $post );
        if ( null !== $refusal ) {
            return $refusal;
        }

        $body = $this->builder->build( $post );
        if ( '' === $body['content'] ) {
            return new WP_Error( 'no_content', __( 'Add some content to the post before generating a FAQ.', 'statute-seo' ), array( 'status' => 422 ) );
        }

        $claims = new PostJobClaims( FaqJobHandler::TYPE );
        if ( ! $claims->hold( $post_id ) ) {
            return new WP_Error( self::IN_PROGRESS, __( 'A FAQ for this post is already being requested. Wait a moment, then check its status.', 'statute-seo' ), array( 'status' => 409 ) );
        }

        try {
            return $this->submit( $post_id, $body );
        } finally {
            $claims->release();
        }
    }

    /**
     * Send the FAQ job, or reuse the one running for the same request, while the caller holds the post's lock.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id Post ID.
     * @param array<string, mixed> $body    Request body from the builder.
     *
     * @return JobReceipt|WP_Error Receipt (the running job's, marked reused, when one exists), or the error.
     */
    private function submit( int $post_id, array $body ) {
        $running = LatestPostJob::in_flight( $post_id, FaqJobHandler::TYPE );
        if ( null !== $running && FaqRequestBuilder::hash( $body ) === $running['hash'] ) {
            return JobReceipt::reused( $running['job_id'] );
        }

        $receipt = $this->api_client->faq( $body );
        if ( is_wp_error( $receipt ) ) {
            return self::is_missing_endpoint( $receipt )
                ? new WP_Error( 'not_available', __( 'The FAQ generator is not available on Statute Cloud yet.', 'statute-seo' ), array( 'status' => 501 ) )
                : $receipt;
        }

        FaqStatus::set( $post_id, FaqStatus::QUEUED );

        return $receipt;
    }

    /**
     * Whether a cloud error means the FAQ endpoint does not exist there.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from ApiClient.
     *
     * @return bool True for an HTTP 404 or 405 from the cloud.
     */
    private static function is_missing_endpoint( WP_Error $error ): bool {
        $data = $error->get_error_data();
        return 'api_error' === $error->get_error_code()
            && is_array( $data )
            && in_array( (int) ( $data['status'] ?? 0 ), array( 404, 405 ), true );
    }
}
