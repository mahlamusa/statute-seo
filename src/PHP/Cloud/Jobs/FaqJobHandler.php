<?php
/**
 * Statute Cloud FAQ job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

use StatuteSeo\Cloud\Faq\FaqStatus;
use StatuteSeo\Cloud\LatestPostJob;

defined( 'ABSPATH' ) || exit;

/**
 * Handles FAQ generator webhooks from Statute Cloud.
 *
 * Cleans the plain-text question and answer pairs and records them on the
 * post's FAQ status, where the editor drawer picks them up for review. A
 * failure webhook marks the status as failed. A job that a newer FAQ request
 * for the post replaced writes nothing, so its pairs or failure never show
 * as the newer job's.
 *
 * @since 1.0.0
 */
final class FaqJobHandler {

    /**
     * Job-type slug shared with ApiClient and WebhookReceiver.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TYPE = 'faq';

    /**
     * Most pairs kept from one result.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_PAIRS = 10;

    /**
     * Longest question kept, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_QUESTION = 200;

    /**
     * Longest answer kept, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_ANSWER = 1000;

    /**
     * Register the job-failure listener.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function register_hooks(): void {
        add_action( 'statute_seo_cloud_job_failed', array( self::class, 'failed' ), 10, 3 );
    }

    /**
     * Record a completed FAQ job.
     *
     * @since 1.0.0
     *
     * @param string               $job_id  Job ID.
     * @param int                  $post_id Post the FAQ was generated for.
     * @param array<string, mixed> $result  Webhook result (`faqs` list of question and answer pairs).
     *
     * @return bool False when the result holds no usable pair; true when a newer job replaced this one.
     */
    public static function handle( string $job_id, int $post_id, array $result ): bool {
        if ( ! LatestPostJob::is_latest( $post_id, self::TYPE, $job_id ) ) {
            return true;
        }

        $faqs = self::clean_pairs( $result['faqs'] ?? array() );
        if ( empty( $faqs ) ) {
            FaqStatus::set( $post_id, FaqStatus::FAILED, array(), __( 'Statute Cloud returned no questions for this post.', 'statute-seo' ) );
            return false;
        }

        FaqStatus::set( $post_id, FaqStatus::COMPLETED, $faqs );
        return true;
    }

    /**
     * Mark a post's FAQ status failed when its job failed.
     *
     * @since 1.0.0
     *
     * @param string               $job_id  Failed job ID.
     * @param array<string, mixed> $job     Pending job record.
     * @param array<string, mixed> $payload Failure payload (`error.message`).
     *
     * @return void
     */
    public static function failed( string $job_id, array $job, array $payload ): void {
        $post_id = (int) ( $job['post_id'] ?? 0 );
        if ( self::TYPE !== ( $job['type'] ?? '' ) || ! LatestPostJob::is_latest( $post_id, self::TYPE, $job_id ) ) {
            return;
        }

        $message = isset( $payload['error']['message'] ) ? (string) $payload['error']['message'] : '';
        FaqStatus::set(
            $post_id,
            FaqStatus::FAILED,
            array(),
            '' !== $message ? $message : __( 'The FAQ could not be generated.', 'statute-seo' )
        );
    }

    /**
     * Turn the raw pairs into clean plain-text pairs.
     *
     * The sanitizers strip tags but encode a stray "<" as "&lt;"; that is
     * decoded again because the pairs are plain text, escaped where they are
     * shown or inserted.
     *
     * @since 1.0.0
     *
     * @param mixed $raw Raw `faqs` value from the webhook.
     *
     * @return array<int, array{question: string, answer: string}> Pairs with both a question and an answer.
     */
    public static function clean_pairs( $raw ): array {
        if ( ! is_array( $raw ) ) {
            return array();
        }

        $pairs = array();
        foreach ( $raw as $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }
            $question = mb_substr( wp_specialchars_decode( sanitize_text_field( (string) ( $item['question'] ?? '' ) ), ENT_QUOTES ), 0, self::MAX_QUESTION );
            $answer   = mb_substr( wp_specialchars_decode( sanitize_textarea_field( (string) ( $item['answer'] ?? '' ) ), ENT_QUOTES ), 0, self::MAX_ANSWER );
            if ( '' === $question || '' === $answer ) {
                continue;
            }
            $pairs[] = array(
                'question' => $question,
                'answer'   => $answer,
            );
            if ( count( $pairs ) >= self::MAX_PAIRS ) {
                break;
            }
        }

        return $pairs;
    }
}
