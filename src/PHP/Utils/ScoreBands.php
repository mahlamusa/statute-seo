<?php
namespace StatuteSeo\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Shared score → band classifier.
 *
 * Single source of truth for the 0-100 → band/label/tone/soft mapping used by
 * the server-side score chip ({@see \StatuteSeo\Admin\ScoreChipRenderer}) and
 * the lazy list-table hydration payload ({@see \StatuteSeo\Services\LazyEvaluationEngine}).
 * Without it the band thresholds would drift between PHP and JS rendering.
 *
 * @since 1.0.0
 */
final class ScoreBands {

    /**
     * Stable band key for a score.
     *
     * The key is used by the JS chip renderer to pick its styling and by API
     * consumers that need a machine-friendly value (translated labels are not
     * stable across locales).
     *
     * @since 1.0.0
     *
     * @param int|null $score 0-100 score, or null when no metric is available.
     *
     * @return string One of: no-data, excellent, good, needs-work, poor, critical.
     */
    public static function band_key( ?int $score ): string {
        if ( null === $score ) {
            return 'no-data';
        }
        if ( $score >= 90 ) {
            return 'excellent';
        }
        if ( $score >= 70 ) {
            return 'good';
        }
        if ( $score >= 50 ) {
            return 'needs-work';
        }
        if ( $score >= 30 ) {
            return 'poor';
        }
        return 'critical';
    }

    /**
     * Classify a score into its band metadata.
     *
     * @since 1.0.0
     *
     * @param int|null $score 0-100 score, or null when no metric is available.
     *
     * @return array{band: string, label: string, tone: string, soft: string} Band metadata.
     */
    public static function classify( ?int $score ): array {
        $band = self::band_key( $score );
        switch ( $band ) {
            case 'excellent':
                return array(
                    'band'  => $band,
                    'label' => __( 'Excellent', 'statute-seo' ),
                    'tone'  => 'var(--green, #1f8a5b)',
                    'soft'  => 'color-mix(in oklab, var(--green, #1f8a5b) 10%, transparent)',
                );
            case 'good':
                return array(
                    'band'  => $band,
                    'label' => __( 'Good', 'statute-seo' ),
                    'tone'  => 'var(--green, #1f8a5b)',
                    'soft'  => 'color-mix(in oklab, var(--green, #1f8a5b) 8%, transparent)',
                );
            case 'needs-work':
                return array(
                    'band'  => $band,
                    'label' => __( 'Needs work', 'statute-seo' ),
                    'tone'  => 'var(--gold, #c89020)',
                    'soft'  => 'color-mix(in oklab, var(--gold, #c89020) 12%, transparent)',
                );
            case 'poor':
                return array(
                    'band'  => $band,
                    'label' => __( 'Poor', 'statute-seo' ),
                    'tone'  => '#d97a2b',
                    'soft'  => 'color-mix(in oklab, #d97a2b 12%, transparent)',
                );
            case 'critical':
                return array(
                    'band'  => $band,
                    'label' => __( 'Critical', 'statute-seo' ),
                    'tone'  => 'var(--red, #c83a3a)',
                    'soft'  => 'color-mix(in oklab, var(--red, #c83a3a) 12%, transparent)',
                );
            case 'no-data':
            default:
                return array(
                    'band'  => 'no-data',
                    'label' => __( 'No data', 'statute-seo' ),
                    'tone'  => 'var(--ink-3, #7d8290)',
                    'soft'  => 'var(--surface-2, #f0f0f1)',
                );
        }
    }
}
