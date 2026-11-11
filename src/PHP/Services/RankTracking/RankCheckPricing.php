<?php
/**
 * Rank check credit pricing.
 *
 * @package StatuteSeo\Services\RankTracking
 * @since   1.0.0
 */

namespace StatuteSeo\Services\RankTracking;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the rank check credit price Statute Cloud reports.
 *
 * Each daily rank check costs `credits` for every started batch of
 * `per_keywords` tracked keywords. The account reports the price under
 * `pricing.actions.rank_check` and the positions answer repeats it in its
 * `tracking` block. A price of 0 credits means rank checks are free.
 *
 * @since 1.0.0
 */
final class RankCheckPricing {

    /**
     * Rank check price from a GET /v1/account response.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $account Account response.
     *
     * @return array{credits: int, per_keywords: int}|null Price, or null when the account does not report it.
     */
    public static function from_account( array $account ): ?array {
        return self::from_value( $account['pricing']['actions']['rank_check'] ?? null );
    }

    /**
     * Rank check price from a `{credits, per_keywords}` value.
     *
     * @since 1.0.0
     *
     * @param mixed $price Price as Statute Cloud sent it.
     *
     * @return array{credits: int, per_keywords: int}|null Price, or null when it is missing or malformed.
     */
    public static function from_value( $price ): ?array {
        if ( ! is_array( $price ) || ! isset( $price['credits'], $price['per_keywords'] ) || ! is_numeric( $price['credits'] ) || ! is_numeric( $price['per_keywords'] ) ) {
            return null;
        }
        if ( (int) $price['per_keywords'] < 1 ) {
            return null;
        }

        return array(
            'credits'      => max( 0, (int) $price['credits'] ),
            'per_keywords' => (int) $price['per_keywords'],
        );
    }
}
