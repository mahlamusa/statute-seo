<?php
/**
 * Builds canonical URLs of archive pages.
 *
 * @package StatuteSeo\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Utils;

use StatuteSeo\Frontend\WooCommerce;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the canonical URLs of term, author, post type and paginated
 * archives, shared by the canonical tag, the Open Graph URL and the
 * structured data so all of them name the same URL.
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
     * Get the canonical URL of the current page of an author archive.
     *
     * A custom canonical URL stored on the author wins on every page.
     * Otherwise page 2 and later point at themselves rather than page 1.
     *
     * @since 1.0.0
     *
     * @param int $author_id Author user ID.
     *
     * @return string Canonical URL.
     */
    public static function author( int $author_id ): string {
        $custom = get_user_meta( $author_id, '_statute_seo_canonical_url', true );
        if ( is_string( $custom ) && '' !== $custom ) {
            return $custom;
        }

        return self::paged( get_author_posts_url( $author_id ) );
    }

    /**
     * Get the URL of the current page of the queried post type archive.
     *
     * The post type comes from {@see queried_post_type()}, so the WooCommerce
     * shop gets the product archive URL. A custom canonical URL an editor
     * set on the shop page wins on every page, as on singular pages.
     *
     * @since 1.0.0
     *
     * @return string Archive URL, or an empty string when the post type has no archive.
     */
    public static function post_type_archive(): string {
        $post_type = self::queried_post_type();
        if ( '' === $post_type ) {
            return '';
        }

        $custom = 'product' === $post_type ? self::shop_custom() : '';
        if ( '' !== $custom ) {
            return $custom;
        }

        $link = get_post_type_archive_link( $post_type );

        return is_string( $link ) ? self::paged( $link ) : '';
    }

    /**
     * Get the custom canonical URL stored on the WooCommerce shop page.
     *
     * @since 1.0.0
     *
     * @return string Custom canonical URL, or an empty string when the request is not the shop or none is set.
     */
    private static function shop_custom(): string {
        if ( ! WooCommerce::is_shop_page() || ! function_exists( 'wc_get_page_id' ) ) {
            return '';
        }

        $shop_id = (int) wc_get_page_id( 'shop' );
        $custom  = $shop_id > 0 ? get_post_meta( $shop_id, '_statute_seo_canonical_url', true ) : '';

        return is_string( $custom ) ? $custom : '';
    }

    /**
     * Get the post type of the queried post type archive.
     *
     * Read from the query rather than the queried object: on the WooCommerce
     * shop the queried object is the shop page, not the product post type.
     *
     * @since 1.0.0
     *
     * @return string Post type slug, or an empty string when the query names none.
     */
    public static function queried_post_type(): string {
        $post_type = get_query_var( 'post_type' );
        $post_type = is_array( $post_type ) ? reset( $post_type ) : $post_type;

        return is_string( $post_type ) ? $post_type : '';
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
