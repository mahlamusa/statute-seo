<?php
/**
 * Image alt text batch splitter.
 *
 * @package StatuteSeo\ImageAlt
 * @since   1.0.0
 */

namespace StatuteSeo\ImageAlt;

defined( 'ABSPATH' ) || exit;

/**
 * Splits images into Statute Cloud alt text batches.
 *
 * A batch holds at most 20 images, and the images sent as data stay under
 * the cloud's 6 MB body cap with room left for the JSON around them. An image
 * larger than the cap on its own still gets a batch of its own; the cloud
 * answers it with a 413 and the caller drops it.
 *
 * @since 1.0.0
 */
final class ImageAltBatcher {

    /**
     * Most images Statute Cloud accepts in one batch.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_IMAGES = 20;

    /**
     * Most image bytes sent in one batch; below the cloud's 6 MB cap.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_BYTES = 5500000;

    /**
     * Split image items into batches, keeping their order.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $items   Image items from ImageAltRequestBuilder::build().
     * @param bool                             $as_data Whether the images are sent as data.
     *
     * @return array<int, array<int, array<string, mixed>>> Batches of items.
     */
    public static function split( array $items, bool $as_data ): array {
        $batches = array();
        $batch   = array();
        $bytes   = 0;

        foreach ( $items as $item ) {
            $size = ImageAltRequestBuilder::payload_bytes( $item, $as_data );
            if ( ! empty( $batch ) && ( count( $batch ) >= self::MAX_IMAGES || $bytes + $size > self::MAX_BYTES ) ) {
                $batches[] = $batch;
                $batch     = array();
                $bytes     = 0;
            }
            $batch[] = $item;
            $bytes  += $size;
        }

        if ( ! empty( $batch ) ) {
            $batches[] = $batch;
        }

        return $batches;
    }
}
