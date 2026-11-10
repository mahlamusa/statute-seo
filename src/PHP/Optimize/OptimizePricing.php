<?php
/**
 * Optimize credit pricing.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the optimize credit pricing Statute Cloud reports on the account.
 *
 * A post costs `min(max, base + per_metric × metrics sent)`; posts with no
 * metric to send are skipped and cost nothing.
 *
 * @since 1.0.0
 */
final class OptimizePricing {

    /**
     * Optimize pricing from a GET /v1/account response.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed>|WP_Error $account Account response, or the error the request returned.
     *
     * @return array{base: int, per_metric: int, max: int}|null Pricing, or null when the account does not report it.
     */
    public static function from_account( $account ): ?array {
        if ( ! is_array( $account ) || ! isset( $account['pricing']['optimize'] ) || ! is_array( $account['pricing']['optimize'] ) ) {
            return null;
        }

        $pricing = $account['pricing']['optimize'];
        foreach ( array( 'base', 'per_metric', 'max' ) as $key ) {
            if ( ! isset( $pricing[ $key ] ) || ! is_numeric( $pricing[ $key ] ) ) {
                return null;
            }
        }

        return array(
            'base'       => max( 0, (int) $pricing['base'] ),
            'per_metric' => max( 0, (int) $pricing['per_metric'] ),
            'max'        => max( 0, (int) $pricing['max'] ),
        );
    }
}
