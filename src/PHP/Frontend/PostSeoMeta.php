<?php
/**
 * SEO title and meta description a post prints on the front end.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;
use StatuteSeo\Utils\TitleTemplate;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Works out the SEO title and meta description of a post.
 *
 * The front end prints these, and the SEO audit and the SEO list columns
 * read them, so every score and column matches what the page outputs. Only
 * the post and the settings decide the result, never the current request.
 *
 * @since 1.0.0
 */
final class PostSeoMeta {

    /**
     * Get the SEO title Statute SEO sets for a post.
     *
     * In order: the custom SEO title; on the static front page, the homepage
     * title; the bbPress forum or topic format; the web story format; the
     * WooCommerce product format; the post type title template. The static
     * front page uses only the first two.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The post.
     *
     * @return string The title, or an empty string when WordPress builds the title.
     */
    public static function seo_title( WP_Post $post ): string {
        if ( ! Settings::get( 'titles', 'rewrite_title', true ) ) {
            return '';
        }

        $custom = get_post_meta( $post->ID, '_statute_seo_title', true );
        if ( is_string( $custom ) && '' !== $custom ) {
            return TitleVars::replace( $custom, $post->ID );
        }

        if ( self::is_front_page( $post ) ) {
            $homepage_title = Settings::get( 'titles', 'homepage_title', '' );

            return is_string( $homepage_title ) && '' !== $homepage_title
                ? TitleVars::replace( $homepage_title, $post->ID )
                : '';
        }

        $template = BbPress::get_title_template( $post );
        if ( '' !== $template ) {
            return TitleVars::replace( $template, $post->ID );
        }

        if ( WebStories::is_web_story_post( $post->ID ) ) {
            $template = Settings::get( 'web_stories', 'title_format', '' );
            if ( ! empty( $template ) ) {
                return TitleVars::replace( $template, $post->ID );
            }
        }

        if ( WooCommerce::is_product_page( $post->ID ) ) {
            $template = Settings::get( 'woocommerce', 'product_title_format', '' );
            if ( ! empty( $template ) ) {
                return TitleVars::replace( $template, $post->ID );
            }
        }

        // The post type template replaces the core title parts, so Capitalize titles applies here.
        return self::capitalize( TitleTemplate::resolve_title( $post ) );
    }

    /**
     * Get the title a post's page shows.
     *
     * The SEO title, or the title WordPress builds when Statute SEO sets
     * none: the site name and tagline on the front page, the post title and
     * site name elsewhere.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The post.
     *
     * @return string The title.
     */
    public static function title( WP_Post $post ): string {
        $title = self::seo_title( $post );
        if ( '' !== $title ) {
            return $title;
        }

        $site_name = (string) get_bloginfo( 'name', 'display' );
        $parts     = self::is_front_page( $post )
            ? array( self::capitalize( $site_name ), (string) get_bloginfo( 'description', 'display' ) )
            : array( self::capitalize( $post->post_title ), $site_name );
        $separator = Settings::get( 'titles', 'title_separator', '' );
        $separator = is_string( $separator ) && '' !== $separator ? $separator : '-';

        return implode( ' ' . $separator . ' ', array_filter( $parts, 'strlen' ) );
    }

    /**
     * Get the meta description a post prints.
     *
     * In order: the custom meta description; on the static front page, the
     * homepage description; the web story format; the WooCommerce product
     * format, short description or start of the description; the post type
     * description template. Template variables are resolved.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The post.
     *
     * @return string The description, or an empty string when the page prints none.
     */
    public static function description( WP_Post $post ): string {
        $description = get_post_meta( $post->ID, '_statute_seo_meta_description', true );

        if ( empty( $description ) && self::is_front_page( $post ) ) {
            $description = Settings::get( 'titles', 'homepage_description', '' );
        }

        if ( empty( $description ) && WebStories::is_web_story_post( $post->ID ) ) {
            $template = Settings::get( 'web_stories', 'description_format', '' );
            if ( ! empty( $template ) ) {
                $description = TitleVars::replace( $template, $post->ID );
            }
        }

        if ( empty( $description ) && WooCommerce::is_product_page( $post->ID ) ) {
            $description = self::product_description( $post->ID );
        }

        if ( empty( $description ) ) {
            $description = TitleTemplate::resolve_description( $post );
        }

        if ( ! is_string( $description ) || '' === $description ) {
            return '';
        }

        return TitleTemplate::resolve_description_template( $description, $post );
    }

    /**
     * Capitalize each word of an automatically generated title when Capitalize titles is on.
     *
     * @since 1.0.0
     *
     * @param string $title Title.
     *
     * @return string Title, in title case when the setting is on.
     */
    public static function capitalize( string $title ): string {
        return Settings::get( 'titles', 'capitalize_titles', false ) ? ucwords( $title ) : $title;
    }

    /**
     * Get the WooCommerce product description: the product format, else the
     * short description, else the start of the description. A password
     * protected product gives neither description.
     *
     * @since 1.0.0
     *
     * @param int $post_id Product ID.
     *
     * @return string The description, or an empty string.
     */
    private static function product_description( int $post_id ): string {
        $template = Settings::get( 'woocommerce', 'product_desc_format', '' );
        if ( ! empty( $template ) ) {
            $description = TitleVars::replace( $template, $post_id );
            if ( '' !== $description ) {
                return $description;
            }
        }

        $product = WooCommerce::get_product( $post_id );
        if ( ! $product || ProtectedPost::is_protected_id( $post_id ) ) {
            return '';
        }

        $short_desc = wp_strip_all_tags( $product->get_short_description() );
        if ( ! empty( $short_desc ) ) {
            return $short_desc;
        }

        return mb_substr( wp_strip_all_tags( $product->get_description() ), 0, 156 );
    }

    /**
     * Whether the post is the static front page.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The post.
     *
     * @return bool True when the site shows this page as its front page.
     */
    private static function is_front_page( WP_Post $post ): bool {
        return 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID;
    }
}
