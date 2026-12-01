<?php
/**
 * Bulk image alt text service.
 *
 * @package StatuteSeo\ImageAlt
 * @since   1.0.0
 */

namespace StatuteSeo\ImageAlt;

use StatuteSeo\Cloud\Jobs\ImageAltHandler;
use StatuteSeo\Cloud\PostJobClaims;
use StatuteSeo\Plugin;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Queues Statute Cloud alt text jobs for the images a user picked.
 *
 * Only images without alt text are sent, so alt text someone wrote is never
 * replaced and never charged for. An image whose alt text job is still
 * running, or that an overlapping run is still sending ({@see PostJobClaims}),
 * is not sent again either, so it is never paid for twice. Images on a public https site are sent as
 * URLs; images on a local or private site, or URLs the cloud refuses as
 * unsafe, are sent as data in batches under the cloud's size cap. A batch the
 * cloud finds too large, or that holds an image it cannot read, is split in
 * half until the bad image is isolated and dropped. Any other cloud error
 * (connection, credits, plan, outage) stops the run; batches queued before it
 * stay queued. Uploads of image data can take a while each, so once a run has
 * used its time budget no further batch is started: the images left are
 * counted as out of time and the user selects them again.
 *
 * There is no undo, by design: alt text is only written where there was none
 * (in the Media Library and, when asked, in the posts that show the image),
 * so no text someone wrote is lost.
 *
 * The bulk action exists only in the list view of the Media Library: the grid
 * view offers no hook for bulk actions, so the AI page links to the list view.
 *
 * @since 1.0.0
 */
class ImageAltService {

    /**
     * Most images one run sends.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_PER_RUN = 50;

    /**
     * Attachment meta holding the image alt text.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ALT_META_KEY = '_wp_attachment_image_alt';

    /**
     * Cloud error codes answered by splitting the batch.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const SPLIT_CODES = array( 'batch_too_large', 'invalid_image' );

    /**
     * Seconds of a run after which no further batch is started.
     *
     * One upload can still take up to the API client's upload timeout after
     * this, so the whole request stays well below common web server limits.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const TIME_BUDGET = 20;

    /**
     * Image describer.
     *
     * @since 1.0.0
     *
     * @var ImageAltRequestBuilder
     */
    private ImageAltRequestBuilder $builder;

    /**
     * Cloud client.
     *
     * @since 1.0.0
     *
     * @var ImageAltClient
     */
    private ImageAltClient $client;

    /**
     * Seconds of a run after which no further batch is started.
     *
     * @since 1.0.0
     *
     * @var float
     */
    private float $time_budget;

    /**
     * Time the current run must stop starting batches, as a Unix timestamp; null before the first batch.
     *
     * @since 1.0.0
     *
     * @var float|null
     */
    private ?float $deadline = null;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ImageAltRequestBuilder $builder     Image describer.
     * @param ImageAltClient         $client      Cloud client.
     * @param float                  $time_budget Seconds of a run after which no further batch is started.
     */
    public function __construct( ImageAltRequestBuilder $builder, ImageAltClient $client, float $time_budget ) {
        $this->builder     = $builder;
        $this->client      = $client;
        $this->time_budget = $time_budget;
    }

    /**
     * Build the service with the plugin's shared API client.
     *
     * @since 1.0.0
     *
     * @return self Service.
     */
    public static function create(): self {
        return new self( new ImageAltRequestBuilder(), new ImageAltClient( Plugin::get_instance()->get_cloud_api() ), self::TIME_BUDGET );
    }

    /**
     * Whether the current user may start an alt text run.
     *
     * The check of the Media Library bulk action and the AI agent ability.
     * Each image is checked again with `edit_post` when the run is queued.
     *
     * @since 1.0.0
     *
     * @return bool True when the user can upload files.
     */
    public static function can_run(): bool {
        return current_user_can( 'upload_files' );
    }

    /**
     * Whether an attachment already has alt text.
     *
     * @since 1.0.0
     *
     * @param int $attachment_id Attachment ID.
     *
     * @return bool True when the alt text is not empty.
     */
    public static function has_alt( int $attachment_id ): bool {
        return '' !== trim( (string) get_post_meta( $attachment_id, self::ALT_META_KEY, true ) );
    }

    /**
     * Queue alt text jobs for the picked images.
     *
     * The counts are what the Media Library reports.
     *
     * @since 1.0.0
     *
     * @param int[] $attachment_ids Picked attachment IDs.
     * @param int   $user_id        User who started the run.
     * @param bool  $update_content Also fill the missing alt text of the image in posts that use it.
     *
     * @return array{queued: int, has_alt: int, in_progress: int, unsupported: int, over_limit: int, failed: int, out_of_time: int, error: WP_Error|null} Counts per outcome
     *         (in_progress: an alt text job is still running for the image) and the cloud error that stopped the run, if any.
     */
    public function queue( array $attachment_ids, int $user_id, bool $update_content ): array {
        return $this->queue_with_outcomes( $attachment_ids, $user_id, $update_content )['result'];
    }

    /**
     * Queue alt text jobs as {@see self::queue()} does, and name the outcome of each image.
     *
     * The outcome of an image is `queued`, or why it was not: `not_editable`
     * (missing, not a Media Library item or not editable by the user),
     * `unsupported`, `has_alt`, `in_progress`, `failed` (the cloud did not
     * take it), `out_of_time` or `not_sent` (a cloud error stopped the run
     * first). Images past the run limit are not named.
     *
     * @since 1.0.0
     *
     * @param int[] $attachment_ids Picked attachment IDs.
     * @param int   $user_id        User who started the run.
     * @param bool  $update_content Also fill the missing alt text of the image in posts that use it.
     *
     * @return array{result: array{queued: int, has_alt: int, in_progress: int, unsupported: int, over_limit: int, failed: int, out_of_time: int, error: WP_Error|null}, outcomes: array<int, string>}
     *         What {@see self::queue()} returns, and the outcome by attachment ID in the order the images were named.
     */
    public function queue_with_outcomes( array $attachment_ids, int $user_id, bool $update_content ): array {
        $ids    = array_values( array_unique( array_filter( array_map( 'absint', $attachment_ids ) ) ) );
        $result = array(
            'queued'      => 0,
            'has_alt'     => 0,
            'in_progress' => 0,
            'unsupported' => 0,
            'over_limit'  => max( 0, count( $ids ) - self::MAX_PER_RUN ),
            'failed'      => 0,
            'out_of_time' => 0,
            'error'       => null,
        );
        $ids    = array_slice( $ids, 0, self::MAX_PER_RUN );

        // Each image is claimed before its running-job check, so an overlapping run never sends it too.
        $claims = new PostJobClaims( ImageAltHandler::TYPE );
        try {
            $outcomes = array();
            $public   = array();
            $private  = array();
            foreach ( $ids as $id ) {
                // A missing ID reads like one the user cannot edit, so the outcome never tells whether it exists.
                if ( 'attachment' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
                    ++$result['unsupported'];
                    $outcomes[ $id ] = 'not_editable';
                    continue;
                }
                if ( ! wp_attachment_is_image( $id ) ) {
                    ++$result['unsupported'];
                    $outcomes[ $id ] = 'unsupported';
                    continue;
                }
                if ( self::has_alt( $id ) ) {
                    ++$result['has_alt'];
                    $outcomes[ $id ] = 'has_alt';
                    continue;
                }
                if ( ! $claims->claim( $id ) ) {
                    ++$result['in_progress'];
                    $outcomes[ $id ] = 'in_progress';
                    continue;
                }
                $item = $this->builder->build( $id );
                if ( null === $item ) {
                    ++$result['unsupported'];
                    $outcomes[ $id ] = 'unsupported';
                    continue;
                }
                // Until its batch is sent; an image left when a cloud error stops the run keeps it.
                $outcomes[ $id ] = 'not_sent';
                if ( $item['public'] ) {
                    $public[] = $item;
                } else {
                    $private[] = $item;
                }
            }

            $job            = array(
                'user_id'        => $user_id,
                'update_content' => $update_content,
            );
            $this->deadline = null;
            $this->send( $public, false, $job, $result, $outcomes );
            $this->send( $private, true, $job, $result, $outcomes );

            return array(
                'result'   => $result,
                'outcomes' => $outcomes,
            );
        } finally {
            $claims->release();
        }
    }

    /**
     * Record one outcome for each image of a batch.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $items    Image items.
     * @param string                           $outcome  Outcome.
     * @param array<int, string>               $outcomes Outcome by attachment ID, updated in place.
     *
     * @return void
     */
    private static function record( array $items, string $outcome, array &$outcomes ): void {
        foreach ( $items as $item ) {
            $outcomes[ (int) $item['attachment_id'] ] = $outcome;
        }
    }

    /**
     * Send items in batches until one fails with an error that stops the run.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $items   Image items.
     * @param bool                             $as_data Send the images as data.
     * @param array<string, mixed>             $job     Extra pending-job fields.
     * @param array<string, mixed>             $result   Run outcome, updated in place.
     * @param array<int, string>               $outcomes Outcome by attachment ID, updated in place.
     *
     * @return void
     */
    private function send( array $items, bool $as_data, array $job, array &$result, array &$outcomes ): void {
        foreach ( ImageAltBatcher::split( $items, $as_data ) as $batch ) {
            if ( null !== $result['error'] ) {
                return;
            }
            $this->send_batch( $batch, $as_data, $job, $result, $outcomes );
        }
    }

    /**
     * Send one batch, splitting it or switching to image data when the cloud asks for it.
     *
     * The run's first batch is always sent; a later one is only started while
     * the run is within its time budget, else its images count as out of time.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $batch   Image items.
     * @param bool                             $as_data Send the images as data.
     * @param array<string, mixed>             $job     Extra pending-job fields.
     * @param array<string, mixed>             $result   Run outcome, updated in place.
     * @param array<int, string>               $outcomes Outcome by attachment ID, updated in place.
     *
     * @return void
     */
    private function send_batch( array $batch, bool $as_data, array $job, array &$result, array &$outcomes ): void {
        if ( null === $this->deadline ) {
            $this->deadline = microtime( true ) + $this->time_budget;
        } elseif ( microtime( true ) >= $this->deadline ) {
            $result['out_of_time'] += count( $batch );
            self::record( $batch, 'out_of_time', $outcomes );
            return;
        }

        $language = substr( (string) get_locale(), 0, 2 );
        $bodies   = array();
        $readable = array();
        foreach ( $batch as $item ) {
            $body = ImageAltRequestBuilder::body( $item, $as_data, $language );
            if ( null === $body ) {
                ++$result['failed'];
                self::record( array( $item ), 'failed', $outcomes );
                continue;
            }
            $bodies[]   = $body;
            $readable[] = $item;
        }
        if ( empty( $bodies ) ) {
            return;
        }
        // Split or resend only the images that built a body, so an unreadable
        // image is not counted as failed again in each half.
        $batch = $readable;

        $sent = count( $bodies );
        $jobs = $this->client->queue( $bodies, $job );
        unset( $bodies );
        if ( ! is_wp_error( $jobs ) ) {
            $result['queued'] += count( $jobs );
            $result['failed'] += $sent - count( $jobs );
            foreach ( $batch as $item ) {
                $outcomes[ (int) $item['attachment_id'] ] = isset( $jobs[ (int) $item['attachment_id'] ] ) ? 'queued' : 'failed';
            }
            return;
        }

        $data   = $jobs->get_error_data();
        $status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
        $code   = is_array( $data ) && isset( $data['code'] ) ? (string) $data['code'] : '';

        if ( 413 === $status || ( 422 === $status && in_array( $code, self::SPLIT_CODES, true ) ) ) {
            if ( count( $batch ) < 2 ) {
                ++$result['failed'];
                self::record( $batch, 'failed', $outcomes );
                return;
            }
            $half = (int) ceil( count( $batch ) / 2 );
            $this->send_batch( array_slice( $batch, 0, $half ), $as_data, $job, $result, $outcomes );
            if ( null === $result['error'] ) {
                $this->send_batch( array_slice( $batch, $half ), $as_data, $job, $result, $outcomes );
            }
            return;
        }

        if ( ! $as_data && 422 === $status && 'unsafe_image_url' === $code ) {
            $this->send( $batch, true, $job, $result, $outcomes );
            return;
        }

        $result['error'] = $jobs;
    }
}
