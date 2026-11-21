<?php
/**
 * Variables of the title and description formats the front end prints.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

use StatuteSeo\Meta\PrimaryTerm;
use StatuteSeo\Settings;
use StatuteSeo\Utils\TitleTemplate;
use WP_Post;
use WP_Term;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces the variables of a title or description format.
 *
 * The front end and the SEO audit both resolve formats here, so the audit
 * scores the text the page prints.
 *
 * @since 1.0.0
 */
final class TitleVars {

    /**
     * Replace the variables of a title or description format.
     *
     * On term and author archives without an explicit post, %title% is the
     * term name or the author name rather than the title of a post. The
     * excerpt and the WooCommerce product are looked up only when the format
     * uses them, so a site audit does not run the content filters of every
     * post. A password protected post gives no excerpt or short description.
     *
     * @since 1.0.0
     *
     * @param string $pattern Format with variables.
     * @param int    $post_id Post the format is for, or 0 for the queried page.
     *
     * @return string Format with its variables replaced.
     */
    public static function replace( string $pattern, int $post_id = 0 ): string {
        $queried = $post_id ? null : get_queried_object();
        if ( ! $post_id && ! $queried instanceof WP_Term && ! $queried instanceof WP_User ) {
            $post_id = get_queried_object_id();
        }

        $replacements = array(
            '%sitename%'     => TitleTemplate::site_name(),
            '%site_name%'    => TitleTemplate::site_name(),
            '%sitedesc%'     => get_bloginfo( 'description' ),
            '%tagline%'      => get_bloginfo( 'description' ),
            '%sep%'          => Settings::get( 'titles', 'title_separator', '-' ),
            /* translators: %d: pagination number (current page in a paginated archive). */
            '%page%'         => is_paged() ? sprintf( __( 'Page %d', 'statute-seo' ), get_query_var( 'paged' ) ) : '',
            '%searchquery%'  => is_search() ? get_search_query() : '',
            '%search_query%' => is_search() ? get_search_query() : '',
            '%date%'         => is_date() ? self::archive_date() : '',
            '%user_name%'    => is_author() ? self::author_name() : '',
            '%title%'        => $post_id ? self::post_title( $post_id ) : get_the_title( $post_id ),
            // Read only when the pattern uses it, and never for a password protected post.
            '%excerpt%'      => $post_id && false !== strpos( $pattern, '%excerpt%' ) && ! ProtectedPost::is_protected_id( $post_id ) ? get_the_excerpt( $post_id ) : '',
        );

        if ( $queried instanceof WP_Term ) {
            $replacements['%title%']      = $queried->name;
            $replacements['%term_title%'] = $queried->name;
            $replacements['%excerpt%']    = '';
        } elseif ( $queried instanceof WP_User ) {
            $replacements['%title%']   = $queried->display_name;
            $replacements['%excerpt%'] = '';
        }

        // Looked up only when the pattern uses it, so other titles cost no category lookup.
        $replacements['%primary_category%'] = '';
        if ( $post_id && false !== strpos( $pattern, '%primary_category%' ) ) {
            $post = get_post( $post_id );
            if ( $post instanceof WP_Post ) {
                $replacements['%primary_category%'] = PrimaryTerm::category_name( $post );
            }
        }

        if ( WebStories::is_web_story_post( $post_id ) ) {
            $replacements['%poster_url%'] = WebStories::get_poster_url( $post_id );
        }

        $replacements = array_merge( $replacements, self::bbpress_vars( $post_id ) );

        if ( function_exists( 'is_buddypress' ) && is_buddypress() ) {
            if ( bp_is_user() ) {
                $replacements['%user_name%']  = bp_get_displayed_user_fullname();
                $replacements['%user_login%'] = bp_get_displayed_user_username();
            }
            if ( bp_is_group() ) {
                $group = groups_get_current_group();
                if ( $group ) {
                    $replacements['%group_name%']        = $group->name;
                    $replacements['%group_description%'] = $group->description;
                    $replacements['%member_count%']      = bp_get_group_member_count( $group );
                }
            }
        }

        // WooCommerce product variables.
        if ( false !== strpos( $pattern, '%product_' ) && WooCommerce::is_product_page( $post_id ) ) {
            $product = WooCommerce::get_product( $post_id );
            if ( $product ) {
                $replacements['%product_name%']      = $product->get_name();
                $replacements['%product_price%']     = WooCommerce::get_plain_price( $product );
                $replacements['%product_sku%']       = $product->get_sku();
                $replacements['%product_shortdesc%'] = ProtectedPost::is_protected_id( $post_id ) ? '' : wp_strip_all_tags( $product->get_short_description() );

                if ( function_exists( 'wc_get_product_category_list' ) ) {
                    $category_list                      = wc_get_product_category_list( $post_id, ', ' );
                    $replacements['%product_category%'] = $category_list ? wp_strip_all_tags( $category_list ) : '';
                }
            }
        }

        // WooCommerce product category variables.
        if ( WooCommerce::is_product_taxonomy() ) {
            $term = get_queried_object();
            if ( $term instanceof WP_Term ) {
                $replacements['%term_title%'] = $term->name;
            }
        }

        return str_replace( array_keys( $replacements ), array_values( $replacements ), $pattern );
    }

    /**
     * Get the title of a post as stored.
     *
     * WordPress adds "Private:" or "Protected:" in get_the_title() only
     * outside the admin, so that function would give the SEO audit a different title in an admin request,
     * a REST request and a queued job. The stored title is the same
     * everywhere, and matches the post type title template.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string The post title, or an empty string when there is no post.
     */
    private static function post_title( int $post_id ): string {
        $post = get_post( $post_id );

        return $post instanceof WP_Post ? (string) $post->post_title : '';
    }

    /**
     * Get the bbPress forum, topic and user variables.
     *
     * The forum and topic titles come from the post, so a forum or topic is
     * resolved the same way on its own page and in the SEO audit.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post the format is for, or 0.
     *
     * @return array<string, string> Variables keyed by their tag.
     */
    private static function bbpress_vars( int $post_id ): array {
        if ( ! function_exists( 'bbp_get_forum_post_type' ) ) {
            return array();
        }

        $vars      = array();
        $post_type = $post_id ? get_post_type( $post_id ) : '';
        if ( bbp_get_forum_post_type() === $post_type ) {
            $vars['%forum_title%'] = bbp_get_forum_title( $post_id );
        } elseif ( bbp_get_topic_post_type() === $post_type ) {
            $vars['%topic_title%'] = bbp_get_topic_title( $post_id );
            $vars['%forum_title%'] = bbp_get_forum_title( bbp_get_topic_forum_id( $post_id ) );
        }

        if ( is_bbpress() && bbp_is_single_user() ) {
            $vars['%user_name%'] = bbp_get_user_display_name( bbp_get_user_id() );
        }

        return $vars;
    }

    /**
     * Get the date shown on a date archive, formatted like WordPress core archive titles.
     *
     * @since 1.0.0
     *
     * @return string Year, month and year, or full date.
     */
    private static function archive_date(): string {
        if ( is_year() ) {
            return (string) get_the_date( _x( 'Y', 'yearly archives date format', 'statute-seo' ) );
        }

        if ( is_month() ) {
            return (string) get_the_date( _x( 'F Y', 'monthly archives date format', 'statute-seo' ) );
        }

        return (string) get_the_date();
    }

    /**
     * Get the display name of the author whose archive is being viewed.
     *
     * @since 1.0.0
     *
     * @return string Author display name, or empty when the queried object is not a user.
     */
    private static function author_name(): string {
        $author = get_queried_object();

        return $author instanceof WP_User ? $author->display_name : '';
    }
}
