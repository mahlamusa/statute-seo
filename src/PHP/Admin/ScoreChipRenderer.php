<?php
namespace StatuteSeo\Admin;

/**
 * Shared renderer for the Statute SEO "score chip" — a small status pill
 * with an inline SVG ring, a number, and a band label ("Excellent", "Good",
 * "Needs work", "Poor", "Critical", "No data").
 *
 * The chip doubles as the drawer trigger: clicking it dispatches the
 * `statute-seo:open` browser event that the universal drawer subscribes to,
 * scoped by the (id, type) data attributes on the button. Used in:
 *
 * - Post list table (per-row chip in the SEO Score column)
 * - User list table (per-row chip — neutral, users have no audit score)
 * - User profile screen (single chip in the SEO meta box)
 * - Term list / edit screens (same neutral treatment)
 * - Gutenberg editor header (live chip kept in sync with the drawer)
 *
 * Posts expose a real 0–100 score; users and terms do not (the audit engine
 * is post-only), so for those the chip renders in a neutral "SEO" state.
 *
 * @since 1.0.0
 */
class ScoreChipRenderer {

    /**
     * Render an interactive score chip for an object.
     *
     * @since 1.0.0
     *
     * @param int    $object_id Object ID (post, user, or term).
     * @param string $type      Object type ("post" | "user" | "term").
     * @param bool   $can_edit  Whether the current user can edit; controls
     *                         whether the chip is a clickable trigger or a
     *                         read-only pill.
     *
     * @return string HTML markup, pre-escaped, ready to print.
     */
    public function render( int $object_id, string $type, bool $can_edit ): string {
        $score = $this->resolve_score( $object_id, $type );
        $band  = $this->score_band( $score );

        $inner_attrs = sprintf(
            'style="background: %1$s; color: %2$s; border-color: color-mix(in oklab, %2$s 28%%, transparent);"',
            esc_attr( $band['soft'] ),
            esc_attr( $band['tone'] )
        );

        $ring_svg = $this->render_score_ring_svg( $score );
        $num      = null !== $score ? (string) $score : '—';

        $chip_inner = sprintf(
            '<span class="statute-seo-score-chip__ring">%1$s</span>'
            . '<span class="statute-seo-score-chip__num">%2$s</span>'
            . '<span class="statute-seo-score-chip__lbl">%3$s</span>',
            $ring_svg,
            esc_html( $num ),
            esc_html( $band['label'] )
        );

        if ( $can_edit ) {
            $aria = null !== $score
                /* translators: %d: SEO score 0-100. */
                ? sprintf( __( 'SEO score %d. Open SEO drawer.', 'statute-seo' ), $score )
                : __( 'Open SEO drawer.', 'statute-seo' );

            return sprintf(
                '<button type="button" class="statute-seo-trigger statute-seo-score-chip" data-id="%1$d" data-type="%2$s" aria-label="%3$s" %4$s>%5$s</button>',
                $object_id,
                esc_attr( $type ),
                esc_attr( $aria ),
                $inner_attrs,
                $chip_inner
            );
        }

        return sprintf(
            '<span class="statute-seo-score-chip" %1$s>%2$s</span>',
            $inner_attrs,
            $chip_inner
        );
    }

    /**
     * Compute the displayable score for an object.
     *
     * Posts have a 0-100 weighted audit score persisted by AuditEngine via
     * `_statute_seo_score` meta. Users and terms have no audit engine, so
     * we surface a simple meta-completeness percentage instead: 100% when
     * both SEO title and meta description are set, 50% when only one is
     * set, 0% when neither.
     *
     * @since 1.0.0 Posts read the audit score; users and terms get a
     *              meta-completeness score so the chip is meaningful for
     *              non-post objects too.
     *
     * @param int    $object_id Object ID.
     * @param string $type      Object type ("post" | "user" | "term").
     *
     * @return int|null Score 0-100, or null when no metric is available.
     */
    public function resolve_score( int $object_id, string $type ): ?int {
        if ( 'post' === $type ) {
            $raw = get_post_meta( $object_id, '_statute_seo_score', true );
            if ( ! is_numeric( $raw ) ) {
                return null;
            }
            return max( 0, min( 100, (int) $raw ) );
        }

        if ( 'user' === $type ) {
            return $this->meta_completeness_score(
                get_user_meta( $object_id, '_statute_seo_title', true ),
                get_user_meta( $object_id, '_statute_seo_meta_description', true )
            );
        }

        if ( 'term' === $type ) {
            return $this->meta_completeness_score(
                get_term_meta( $object_id, '_statute_seo_title', true ),
                get_term_meta( $object_id, '_statute_seo_meta_description', true )
            );
        }

        return null;
    }

    /**
     * Compute a 0-100 meta-completeness percentage.
     *
     * @since 1.0.0
     *
     * @param mixed $title Meta title value.
     * @param mixed $desc  Meta description value.
     *
     * @return int Score in {0, 50, 100}.
     */
    private function meta_completeness_score( $title, $desc ): int {
        $has_title = is_string( $title ) && '' !== trim( $title );
        $has_desc  = is_string( $desc ) && '' !== trim( $desc );
        if ( $has_title && $has_desc ) {
            return 100;
        }
        if ( $has_title || $has_desc ) {
            return 50;
        }
        return 0;
    }

    /**
     * Render the mini progress ring SVG used inside the chip.
     *
     * Matches the ScoreChip.vue primitive: 16px outer dimension, 2.5px
     * stroke, faded track + coloured progress arc starting at 12 o'clock.
     *
     * @since 1.0.0
     *
     * @param int|null $score 0-100 score, or null for the "No data" state.
     *
     * @return string SVG markup with safe-to-output values.
     */
    private function render_score_ring_svg( $score ): string {
        $dim    = 16;
        $stroke = 2.5;
        $radius = ( $dim - $stroke ) / 2;
        $circ   = 2 * M_PI * $radius;
        $value  = null === $score ? 0 : max( 0, min( 100, (int) $score ) );
        $offset = $circ * ( 1 - $value / 100 );
        $center = $dim / 2;

        return sprintf(
            '<svg width="%1$d" height="%1$d" aria-hidden="true">'
            . '<circle cx="%2$s" cy="%2$s" r="%3$s" stroke="currentColor" stroke-opacity="0.18" stroke-width="%4$s" fill="none"/>'
            . '<circle cx="%2$s" cy="%2$s" r="%3$s" stroke="currentColor" stroke-width="%4$s" fill="none" stroke-linecap="round" stroke-dasharray="%5$s" stroke-dashoffset="%6$s" transform="rotate(-90 %2$s %2$s)"/>'
            . '</svg>',
            $dim,
            esc_attr( (string) $center ),
            esc_attr( (string) $radius ),
            esc_attr( (string) $stroke ),
            esc_attr( (string) $circ ),
            esc_attr( (string) $offset )
        );
    }

    /**
     * Map a 0-100 SEO score to its visual band (label + soft bg + ink tone).
     *
     * @since 1.0.0 Unified across posts (audit score) and users/terms
     *              (meta-completeness score); same bands either way.
     *
     * @param int|null $score 0-100 numeric score, null when no metric ran.
     *
     * @return array{label: string, tone: string, soft: string}
     */
    private function score_band( $score ): array {
        if ( null === $score ) {
            return array(
                'label' => __( 'No data', 'statute-seo' ),
                'tone'  => 'var(--ink-3, #7d8290)',
                'soft'  => 'var(--surface-2, #f0f0f1)',
            );
        }
        if ( $score >= 90 ) {
            return array(
                'label' => __( 'Excellent', 'statute-seo' ),
                'tone'  => 'var(--green, #1f8a5b)',
                'soft'  => 'color-mix(in oklab, var(--green, #1f8a5b) 10%, transparent)',
            );
        }
        if ( $score >= 70 ) {
            return array(
                'label' => __( 'Good', 'statute-seo' ),
                'tone'  => 'var(--green, #1f8a5b)',
                'soft'  => 'color-mix(in oklab, var(--green, #1f8a5b) 8%, transparent)',
            );
        }
        if ( $score >= 50 ) {
            return array(
                'label' => __( 'Needs work', 'statute-seo' ),
                'tone'  => 'var(--gold, #c89020)',
                'soft'  => 'color-mix(in oklab, var(--gold, #c89020) 12%, transparent)',
            );
        }
        if ( $score >= 30 ) {
            return array(
                'label' => __( 'Poor', 'statute-seo' ),
                'tone'  => '#d97a2b',
                'soft'  => 'color-mix(in oklab, #d97a2b 12%, transparent)',
            );
        }
        return array(
            'label' => __( 'Critical', 'statute-seo' ),
            'tone'  => 'var(--red, #c83a3a)',
            'soft'  => 'color-mix(in oklab, var(--red, #c83a3a) 12%, transparent)',
        );
    }
}
