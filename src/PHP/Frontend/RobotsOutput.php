<?php
namespace SeoMaestro\Frontend;

use SeoMaestro\Settings;
use WP_Term;
use WP_User;

/**
 * Robots meta tag output via the wp_robots filter (WP 5.7+).
 */
class RobotsOutput {

    /**
     * Register WordPress hooks for robots output.
     *
     * @return void
     */
    public function register_hooks() {
        if ( function_exists( 'wp_robots' ) ) {
            add_filter( 'wp_robots', array( $this, 'filter_wp_robots' ), 10 );
        } else {
            // Fallback for WP < 5.7.
            add_action( 'seo_maestro_head', array( $this, 'output_robots_fallback' ), 1 );
        }
    }

    /**
     * Filter the wp_robots array (WP 5.7+).
     *
     * @param array $robots Existing robots directives.
     * @return array
     */
    public function filter_wp_robots( $robots ) {
        $directives = $this->get_robots_directives();

        foreach ( $directives as $directive ) {
            $robots[ $directive ] = true;
        }

        return $robots;
    }

    /**
     * Fallback direct output for WP < 5.7.
     *
     * @return void
     */
    public function output_robots_fallback() {
        $directives = $this->get_robots_directives();

        if ( empty( $directives ) ) {
            return;
        }

        printf(
            '<meta name="robots" content="%s" />' . "\n",
            esc_attr( implode( ', ', $directives ) )
        );
    }

    /**
     * Build the array of robots directives for the current page.
     *
     * @return array<int, string>
     */
    private function get_robots_directives() {
        $directives = array();

        // Global robots directives.
        $global = Settings::get( 'titles', 'robots_global', '' );
        if ( is_string( $global ) && '' !== $global ) {
            $directives = array_merge( $directives, array_map( 'trim', explode( ',', $global ) ) );
        }

        // Global advanced robots.
        $advanced_global = Settings::get( 'titles', 'advanced_robots_global', array() );
        if ( is_array( $advanced_global ) && ! empty( $advanced_global ) ) {
            $directives = array_merge( $directives, $advanced_global );
        }

        // Front page robots.
        if ( is_front_page() ) {
            $homepage_robots = Settings::get( 'titles', 'homepage_robots', array() );
            if ( is_array( $homepage_robots ) && ! empty( $homepage_robots ) ) {
                $directives = array_merge( $directives, $homepage_robots );
            }

            $homepage_advanced = Settings::get( 'titles', 'homepage_advanced_robots', array() );
            if ( is_array( $homepage_advanced ) && ! empty( $homepage_advanced ) ) {
                $directives = array_merge( $directives, $homepage_advanced );
            }
        }

        // Per-post robots.
        if ( is_singular() ) {
            $post_id     = get_queried_object_id();
            $post_robots = get_post_meta( $post_id, '_seo_maestro_robots', true );
            if ( is_array( $post_robots ) && ! empty( $post_robots ) ) {
                $directives = array_merge( $directives, $post_robots );
            }

            $post_advanced = get_post_meta( $post_id, '_seo_maestro_advanced_robots', true );
            if ( is_array( $post_advanced ) && ! empty( $post_advanced ) ) {
                $directives = array_merge( $directives, $post_advanced );
            }
        }

        // Term archive robots.
        if ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();
            if ( $term instanceof WP_Term ) {
                $term_robots = get_term_meta( $term->term_id, '_seo_maestro_robots', true );
                if ( is_array( $term_robots ) && ! empty( $term_robots ) ) {
                    $directives = array_merge( $directives, $term_robots );
                }

                $term_advanced = get_term_meta( $term->term_id, '_seo_maestro_advanced_robots', true );
                if ( is_array( $term_advanced ) && ! empty( $term_advanced ) ) {
                    $directives = array_merge( $directives, $term_advanced );
                }

                if ( 0 === $term->count && Settings::get( 'titles', 'noindex_empty_taxonomies', false ) ) {
                    $directives[] = 'noindex';
                }
            }
        }

        // Author archive robots.
        if ( is_author() ) {
            $author = get_queried_object();
            if ( $author instanceof WP_User ) {
                $user_robots = get_user_meta( $author->ID, '_seo_maestro_robots', true );
                if ( is_array( $user_robots ) && ! empty( $user_robots ) ) {
                    $directives = array_merge( $directives, $user_robots );
                }
            }
        }

        // Conditional noindex rules.
        if ( is_search() && Settings::get( 'titles', 'noindex_search', true ) ) {
            $directives[] = 'noindex';
        }

        if ( is_paged() && Settings::get( 'titles', 'noindex_paginated_pages', false ) ) {
            $directives[] = 'noindex';
        }

        // Clean up: remove empty values and duplicates.
        $directives = array_unique( array_filter( array_map( 'trim', $directives ) ) );

        return array_values( $directives );
    }
}
