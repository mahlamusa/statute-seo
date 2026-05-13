<?php
namespace StatuteSeo\Audit;

/**
 * Weighted score calculation for audit criteria.
 *
 * Formula:
 *   status_factor = { pass: 1.0, warning: 0.5, fail: 0.0 }
 *   score = round(
 *     sum(weight * status_factor) / sum(weight) * 100
 *   ) over criteria where status IN (pass, warning, fail)
 *
 * info and na criteria are excluded from both numerator and denominator.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class ScoreCalculator {

    /**
     * Status factor map.
     *
     * @var array<string, float>
     */
    private const STATUS_FACTORS = array(
        'pass'    => 1.0,
        'warning' => 0.5,
        'fail'    => 0.0,
    );

    /**
     * Calculate a weighted score from a list of criterion results.
     *
     * @since 1.0.0
     *
     * @param CriterionResult[] $results List of criterion results.
     *
     * @return int Score between 0 and 100.
     */
    public function calculate( array $results ): int {
        $earned_weight = 0.0;
        $total_weight  = 0.0;

        foreach ( $results as $result ) {
            if ( ! isset( self::STATUS_FACTORS[ $result->status ] ) ) {
                continue; // info and na excluded.
            }
            $total_weight  += $result->weight;
            $earned_weight += $result->weight * self::STATUS_FACTORS[ $result->status ];
        }

        if ( $total_weight <= 0.0 ) {
            return 0;
        }

        return (int) round( ( $earned_weight / $total_weight ) * 100 );
    }

    /**
     * Calculate scores broken down by section.
     *
     * @since 1.0.0
     *
     * @param CriterionResult[] $results List of criterion results.
     *
     * @return array{by_section: array<string, int>, total_weight: float, earned_weight: float} Score breakdown.
     */
    public function breakdown( array $results ): array {
        $sections      = array();
        $total_weight  = 0.0;
        $earned_weight = 0.0;

        foreach ( $results as $result ) {
            if ( ! isset( self::STATUS_FACTORS[ $result->status ] ) ) {
                continue;
            }

            $section = $result->section;
            if ( ! isset( $sections[ $section ] ) ) {
                $sections[ $section ] = array(
                    'earned' => 0.0,
                    'total'  => 0.0,
                );
            }

            $factor                          = self::STATUS_FACTORS[ $result->status ];
            $sections[ $section ]['earned'] += $result->weight * $factor;
            $sections[ $section ]['total']  += $result->weight;
            $total_weight                   += $result->weight;
            $earned_weight                  += $result->weight * $factor;
        }

        $by_section = array();
        foreach ( $sections as $name => $data ) {
            if ( $data['total'] > 0.0 ) {
                $by_section[ $name ] = (int) round( ( $data['earned'] / $data['total'] ) * 100 );
            } else {
                $by_section[ $name ] = 0;
            }
        }

        return array(
            'by_section'    => $by_section,
            'total_weight'  => $total_weight,
            'earned_weight' => $earned_weight,
        );
    }
}
