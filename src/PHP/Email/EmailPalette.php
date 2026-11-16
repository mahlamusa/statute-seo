<?php
/**
 * EmailPalette — design tokens for Statute SEO transactional emails.
 *
 * @package StatuteSeo\Email
 * @since   1.0.0
 */

namespace StatuteSeo\Email;

defined( 'ABSPATH' ) || exit;

/**
 * Mirrors the dashboard's CSS custom properties (--ink, --gold, --surface-2,
 * --line, etc.) as PHP constants. Email HTML cannot use CSS variables because
 * most clients (Outlook desktop, Yahoo, several mobile apps) strip them from
 * inline styles, so the literal hex values have to live somewhere — this
 * class is the single source of truth.
 *
 * Use {@see score_band()} for the green / gold / red colour bands that mirror
 * the dashboard's Ring component (>=75 / 50-74 / <50).
 *
 * @since 1.0.0
 */
final class EmailPalette {

    public const INK        = '#002147';   // --ink (deep navy primary text).
    public const INK_SOFT   = '#2c3e5c';   // --ink-2.
    public const SLATE      = '#708090';   // --ink-3 (muted text).
    public const GOLD       = '#d4af37';   // --gold (eyebrow + CTA text).
    public const LINE       = '#d8d4c8';   // --line (borders).
    public const BG         = '#f0f0f1';   // wp-admin grey page background.
    public const SURFACE    = '#ffffff';   // --surface (card white).
    public const SURFACE_2  = '#ecebe5';   // --surface-2 (inset panels).
    public const GREEN      = '#2d6a4f';   // --green (success).
    public const GREEN_SOFT = '#d4e3d6';   // --green-soft.
    public const RED        = '#8b1a1a';   // --red (danger).
    public const RED_SOFT   = '#f1d5cf';   // --red-soft.
    public const GOLD_SOFT  = '#f3e6b8';   // --gold-soft.
    public const GOLD_INK   = '#8a6a00';   // Readable text on gold-soft.
    public const BLUE       = '#1a3a6e';   // --blue.
    public const BLUE_SOFT  = '#d6dbe4';   // --blue-soft.

    /**
     * Resolve a 0-100 score to its colour band, matching the dashboard ring.
     *
     * @since 1.0.0
     *
     * @param int $score Score in [0, 100].
     *
     * @return array{color:string, soft:string, fg:string} Hex strings:
     *                 - color: solid band colour (use for numbers/rings),
     *                 - soft:  faded variant (use for pill backgrounds),
     *                 - fg:    readable text colour on the soft variant.
     */
    public static function score_band( int $score ): array {
        if ( $score < 50 ) {
            return array(
                'color' => self::RED,
                'soft'  => self::RED_SOFT,
                'fg'    => self::RED,
            );
        }
        if ( $score < 75 ) {
            return array(
                'color' => self::GOLD,
                'soft'  => self::GOLD_SOFT,
                'fg'    => self::GOLD_INK,
            );
        }
        return array(
            'color' => self::GREEN,
            'soft'  => self::GREEN_SOFT,
            'fg'    => '#1f4d3a',
        );
    }

    /**
     * Resolve a signed score-delta to its chip colour set.
     *
     * @since 1.0.0
     *
     * @param int $diff Delta vs the previous report.
     *
     * @return array{label:string, color:string, bg:string} Empty `label`
     *                 when the diff is exactly zero (caller hides the chip).
     */
    public static function diff_chip( int $diff ): array {
        if ( $diff > 0 ) {
            return array(
                'label' => '▲ ' . $diff,
                'color' => self::GREEN,
                'bg'    => self::GREEN_SOFT,
            );
        }
        if ( $diff < 0 ) {
            return array(
                'label' => '▼ ' . abs( $diff ),
                'color' => self::RED,
                'bg'    => self::RED_SOFT,
            );
        }
        return array(
            'label' => '',
            'color' => self::SLATE,
            'bg'    => self::SURFACE_2,
        );
    }

    /**
     * Per-severity badge palette mirroring the dashboard's .issue__sev classes.
     *
     * @since 1.0.0
     *
     * @return array<string, array{badge_bg:string, badge_fg:string, dot:string}>
     */
    public static function severity_palette(): array {
        return array(
            'critical' => array(
                'badge_bg' => self::RED_SOFT,
                'badge_fg' => self::RED,
                'dot'      => self::RED,
            ),
            'warning'  => array(
                'badge_bg' => self::GOLD_SOFT,
                'badge_fg' => self::GOLD_INK,
                'dot'      => self::GOLD,
            ),
            'info'     => array(
                'badge_bg' => self::BLUE_SOFT,
                'badge_fg' => self::BLUE,
                'dot'      => self::BLUE,
            ),
        );
    }
}
