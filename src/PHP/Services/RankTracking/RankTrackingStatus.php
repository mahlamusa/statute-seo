<?php
/**
 * Rank tracking status.
 *
 * @package StatuteSeo\Services\RankTracking
 * @since   1.0.0
 */

namespace StatuteSeo\Services\RankTracking;

defined( 'ABSPATH' ) || exit;

/**
 * Reads whether Statute Cloud runs the daily rank check, from the `tracking`
 * block of a positions answer.
 *
 * `status` is `active`, `limited` (the credit balance is below the daily
 * cost, so only the oldest keywords it covers, in whole batches, are
 * checked) or `paused` (the balance is below one batch, so nothing is
 * checked). `reason` is `credits_exhausted` or null. A cloud that does not
 * send the block yet, or sends it malformed, has no status.
 *
 * @since 1.0.0
 */
final class RankTrackingStatus {

    /**
     * Statuses Statute Cloud reports.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const STATUSES = array( 'active', 'limited', 'paused' );

    /**
     * Reasons Statute Cloud reports for a limited or paused check.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const REASONS = array( 'credits_exhausted' );

    /**
     * Tracking status from a positions answer.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $response Positions answer.
     *
     * @return array{status: string, reason: string|null, price: array{credits: int, per_keywords: int}|null, daily_cost: int|null, credit_balance: int|null}|null Status, or null when the answer has none.
     */
    public static function from_response( array $response ): ?array {
        $tracking = $response['tracking'] ?? null;
        if ( ! is_array( $tracking ) || ! in_array( $tracking['status'] ?? null, self::STATUSES, true ) ) {
            return null;
        }

        return array(
            'status'         => $tracking['status'],
            'reason'         => in_array( $tracking['reason'] ?? null, self::REASONS, true ) ? $tracking['reason'] : null,
            'price'          => RankCheckPricing::from_value( $tracking['price'] ?? null ),
            'daily_cost'     => isset( $tracking['daily_cost'] ) && is_numeric( $tracking['daily_cost'] ) ? max( 0, (int) $tracking['daily_cost'] ) : null,
            'credit_balance' => isset( $tracking['credit_balance'] ) && is_numeric( $tracking['credit_balance'] ) ? (int) $tracking['credit_balance'] : null,
        );
    }
}
