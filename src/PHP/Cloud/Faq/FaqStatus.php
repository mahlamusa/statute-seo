<?php
/**
 * Per-post FAQ generator status.
 *
 * @package StatuteSeo\Cloud\Faq
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Faq;

defined( 'ABSPATH' ) || exit;

/**
 * Records the latest FAQ generator run of a post so the editor drawer can poll it.
 *
 * Written when the job is queued and again when its webhook succeeds or
 * fails. Holds the generated question and answer pairs until the user
 * reviews them and inserts them into the post.
 *
 * @since 1.0.0
 */
final class FaqStatus {

    /**
     * Post meta key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const META_KEY = '_statute_seo_faq_status';

    /**
     * Status while the job runs.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const QUEUED = 'queued';

    /**
     * Status once the pairs arrived.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const COMPLETED = 'completed';

    /**
     * Status after the job failed.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FAILED = 'failed';

    /**
     * Record a post's FAQ generator status.
     *
     * @since 1.0.0
     *
     * @param int                                                 $post_id Post ID.
     * @param string                                              $status  QUEUED, COMPLETED or FAILED.
     * @param array<int, array{question: string, answer: string}> $faqs    Generated pairs (COMPLETED only).
     * @param string                                              $message Message to show (failures).
     *
     * @return void
     */
    public static function set( int $post_id, string $status, array $faqs = array(), string $message = '' ): void {
        if ( $post_id < 1 ) {
            return;
        }
        update_post_meta(
            $post_id,
            self::META_KEY,
            array(
                'status'  => $status,
                'faqs'    => $faqs,
                'message' => $message,
                'at'      => time(),
            )
        );
    }

    /**
     * A post's latest FAQ generator status.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array{status: string, faqs: array<int, array{question: string, answer: string}>, message: string, at: int}|null Status, or null when the generator never ran for the post.
     */
    public static function get( int $post_id ): ?array {
        $value = get_post_meta( $post_id, self::META_KEY, true );
        if ( ! is_array( $value ) || empty( $value['status'] ) ) {
            return null;
        }
        return array(
            'status'  => (string) $value['status'],
            'faqs'    => isset( $value['faqs'] ) && is_array( $value['faqs'] ) ? $value['faqs'] : array(),
            'message' => (string) ( $value['message'] ?? '' ),
            'at'      => (int) ( $value['at'] ?? 0 ),
        );
    }
}
