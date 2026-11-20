<?php
/**
 * Builds canonical URLs of archive pages.
 *
 * @package StatuteSeo\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Utils;

use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the canonical URLs of term and paginated archives, shared by the
 * canonical tag and the structured data so both name the same URL.
 *
 * @since 1.0.0
 */
final class ArchiveCanonical {

    /**
     * Get the canonical URL of the current page of a term archive.
     *
     * A custom canonical URL stored on the term wins. Otherwise page 2 and
     * later point at themselves rather than page 1.
     *
     * @since 1.0.0
     *
     * @param WP_Term $term Archive term.
     *
     * @return string Canonical URL, or an empty string when the term has no link.
     */
    public static function term( WP_Term $term ) {
        $url = self::term_first_page( $term );

        return '' === $url || '' !== self::term_custom( $term ) ? $url : self::paged( $url );
    }

    /**
     * Get the canonical URL of page 1 of a term archive.
     *
     * A custom canonical URL stored on the term wins, whatever page the
     * current request is on.
     *
     * @since 1.0.0
     *
     * @param WP_Term $term Archive term.
     *
     * @return string Canonical URL, or an empty string when the term has no link.
     */
    public static function term_first_page( WP_Term $term ) {
        $custom = self::term_custom( $term );
        if ( '' !== $custom ) {
            return $custom;
        }

        $link = get_term_link( $term );

        return is_string( $link ) ? $link : '';
    }

    /**
     * Get the custom canonical URL stored on a term.
     *
     * @since 1.0.0
     *
     * @param WP_Term $term Archive term.
     *
     * @return string Custom canonical URL, or an empty string when none is set.
     */
    private static function term_custom( WP_Term $term ) {
        $custom = get_term_meta( $term->term_id, '_statute_seo_canonical_url', true );

        return is_string( $custom ) ? $custom : '';
    }

    /**
     * Build the URL of the current page of a paginated archive.
     *
     * Built from the archive URL rather than the request URI so stray query
     * arguments never end up in the canonical.
     *
     * @since 1.0.0
     *
     * @param string $url Archive URL of page 1.
     *
     * @return string URL of the current page, or the given URL on page 1.
     */
    public static function paged( $url ) {
        global $wp_rewrite;

        $page = is_paged() ? (int) get_query_var( 'paged' ) : 0;
        if ( $page < 2 ) {
            return $url;
        }

        if ( $wp_rewrite && $wp_rewrite->using_permalinks() ) {
            return user_trailingslashit( trailingslashit( $url ) . $wp_rewrite->pagination_base . '/' . $page, 'paged' );
        }

        return add_query_arg( 'paged', $page, $url );
    }
}
