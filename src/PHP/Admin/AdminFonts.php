<?php
/**
 * Self-hosted font faces of the Statute SEO admin.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the @font-face CSS the admin apps and the SEO drawer share.
 *
 * @since 1.0.0
 */
final class AdminFonts {

    /**
     * Build the @font-face CSS block for self-hosted Statute SEO fonts.
     *
     * Emits @font-face declarations with absolute URLs resolved via
     * STATUTE_SEO_URL so the WOFF2 files load correctly regardless of CDN
     * rewrites or plugin install path. Injected via wp_add_inline_style()
     * onto the design-system + drawer stylesheet handles.
     *
     * Three families are bundled (Latin subset, weights per the design system):
     *   - Playfair Display 500/500-italic/600/700  — display headings
     *   - Inter 400/500/600/700                    — body text
     *   - JetBrains Mono 400/500/600               — numbers + code
     *
     * @since 1.0.0
     *
     * @return string Complete @font-face CSS, ready to inject.
     */
    public static function css(): string {
        $base  = STATUTE_SEO_URL . 'assets/fonts/';
        $faces = array(
            array( 'Playfair Display', 500, 'normal', 'playfair-display-500.woff2' ),
            array( 'Playfair Display', 500, 'italic', 'playfair-display-500-italic.woff2' ),
            array( 'Playfair Display', 600, 'normal', 'playfair-display-600.woff2' ),
            array( 'Playfair Display', 700, 'normal', 'playfair-display-700.woff2' ),
            array( 'Inter', 400, 'normal', 'inter-400.woff2' ),
            array( 'Inter', 500, 'normal', 'inter-500.woff2' ),
            array( 'Inter', 600, 'normal', 'inter-600.woff2' ),
            array( 'Inter', 700, 'normal', 'inter-700.woff2' ),
            array( 'JetBrains Mono', 400, 'normal', 'jetbrains-mono-400.woff2' ),
            array( 'JetBrains Mono', 500, 'normal', 'jetbrains-mono-500.woff2' ),
            array( 'JetBrains Mono', 600, 'normal', 'jetbrains-mono-600.woff2' ),
        );

        $css = '';
        foreach ( $faces as $face ) {
            list( $family, $weight, $style, $file ) = $face;
            $css                                   .= sprintf(
                "@font-face{font-family:'%s';font-style:%s;font-weight:%d;font-display:swap;src:url(%s) format('woff2')}",
                $family,
                $style,
                $weight,
                esc_url_raw( $base . $file )
            );
        }

        return $css;
    }
}
