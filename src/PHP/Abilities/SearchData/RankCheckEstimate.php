<?php
/**
 * Worst-case credit estimate of tracking keywords.
 *
 * @package StatuteSeo\Abilities\SearchData
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\SearchData;

use StatuteSeo\Services\RankTracking\RankCheckPricing;
use StatuteSeo\Services\RankTracking\RankTrackingService;

defined( 'ABSPATH' ) || exit;

/**
 * The most 30 days of daily rank checks of the keywords a call adds could
 * cost, from the `rank_check` price in the Statute Cloud context.
 *
 * Adding a keyword charges nothing at once: Statute Cloud charges the
 * `rank_check` price for every started batch of `per_keywords` tracked
 * keywords each day. The estimate is that price times the batches the new
 * keywords fill on their own, times 30 days, which is at least what they add
 * to the daily cost however many keywords are already tracked. Keywords are
 * counted the way {@see RankTrackingService::add()} sends them
 * ({@see RankTrackingService::new_keywords()}). A price the context does not report gives null, which the credit
 * guard answers with `pricing_unavailable`.
 *
 * @since 1.0.0
 */
final class RankCheckEstimate {

    /**
     * Days of daily rank checks the estimate covers.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const DAYS = 30;

    /**
     * Statute Cloud action of the rank check price and its plan gate (`pricing.required_plans`).
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ACTION = 'rank_check';

    /**
     * The 30-day estimate of a track keywords call.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input   Input with `keywords`.
     * @param array<string, mixed> $context Statute Cloud context.
     *
     * @return int|null Credits, or null when the rank check price is unknown.
     */
    public static function estimate( array $input, array $context ): ?int {
        $price = RankCheckPricing::from_value( $context['pricing']['rank_check'] ?? null );
        if ( null === $price ) {
            return null;
        }

        $batches = (int) ceil( count( RankTrackingService::new_keywords( (array) ( $input['keywords'] ?? array() ) ) ) / $price['per_keywords'] );

        return $price['credits'] * $batches * self::DAYS;
    }
}
