<?php
namespace StatuteSeo\Audit\Locale;

/**
 * Locale-aware Table of Contents detection.
 *
 * Tries explicit TOC heading phrases first, then falls back to a structural
 * heuristic (≥3 heading tags + ≥2 fragment anchor links) which works for any
 * locale or plugin-generated TOC blocks.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class TocDetector {

    /**
     * Locale-aware heading phrases that indicate a table of contents.
     *
     * Keyed by two-letter language code.
     *
     * @var array<string, string[]>
     */
    private const PHRASES = array(
        'en' => array( 'table of contents', 'contents', 'in this article', 'jump to' ),
        'es' => array( 'tabla de contenidos', 'índice', 'contenidos', 'en este artículo' ),
        'fr' => array( 'table des matières', 'sommaire', 'dans cet article' ),
        'de' => array( 'inhaltsverzeichnis', 'inhalt', 'in diesem artikel' ),
        'pt' => array( 'índice', 'tabela de conteúdos', 'neste artigo' ),
        'it' => array( 'indice', 'sommario', 'in questo articolo' ),
    );

    /**
     * Shortcode patterns that indicate a TOC plugin is in use.
     *
     * @var string[]
     */
    private const SHORTCODES = array( '[toc]', '[table-of-contents]', '[ez-toc]', '[wp_toc]' );

    /**
     * Detect whether post content contains a table of contents.
     *
     * @since 1.0.0
     *
     * @param string $html HTML content to inspect.
     * @param string $lang Two-letter language code from get_locale().
     *
     * @return bool True if a TOC is detected.
     */
    public function detect( string $html, string $lang ): bool {
        // Shortcode-based TOC plugins.
        foreach ( self::SHORTCODES as $shortcode ) {
            if ( stripos( $html, $shortcode ) !== false ) {
                return true;
            }
        }

        // Plugin-generated TOC wrappers (common class names).
        if ( preg_match( '/class=["\'][^"\']*\b(ez-toc|wp-toc|toc-widget|table_of_contents)\b/i', $html ) ) {
            return true;
        }

        // Locale-aware heading phrase match.
        $phrases = self::PHRASES[ $lang ] ?? self::PHRASES['en'];
        $phrases = apply_filters( 'statute_seo/audit/toc_phrases/' . $lang, $phrases );
        foreach ( (array) $phrases as $phrase ) {
            // Match phrase inside any heading tag.
            if ( preg_match( '/<h[1-6][^>]*>[^<]*' . preg_quote( (string) $phrase, '/' ) . '[^<]*<\/h[1-6]>/i', $html ) ) {
                return true;
            }
        }

        // Structural heuristic: ≥3 heading tags AND ≥2 fragment anchor links.
        $heading_count  = preg_match_all( '/<h[2-6][^>]*>/i', $html );
        $fragment_count = preg_match_all( '/<a[^>]+href=["\']#[^"\']+["\'][^>]*>/i', $html );
        if ( $heading_count >= 3 && $fragment_count >= 2 ) {
            return true;
        }

        return false;
    }
}
