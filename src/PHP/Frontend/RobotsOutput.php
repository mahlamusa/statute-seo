<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;
use WP_Term;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Robots meta tag output via the wp_robots filter (WP 5.7+).
 */
/**
 * Robots meta output
 *
 * Builds the robots directives for the current request and hands them to
 * WordPress core's wp_robots filter, or prints them directly on older cores.
 *
 * @since 1.0.0
 */
class RobotsOutput {

    /**
     * Restrictive directives mapped to the permissive directive each one cancels.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private const OVERRIDES = array(
        'noindex'  => 'index',
        'nofollow' => 'follow',
    );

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
            add_action( 'statute_seo_head', array( $this, 'output_robots_fallback' ), 1 );
        }
    }

    /**
     * Filter the wp_robots array (WP 5.7+).
     *
     * @param array $robots Existing robots directives.
     * @return array
     */
    /**
     * Add the plugin robots directives to the core wp_robots array
     *
     * Keeps a single value per pair, so a noindex or nofollow from any source
     * (settings, core, integrations) removes the matching index or follow.
     *
     * @since 1.0.0
     *
     * @param array $robots Robots directives keyed by name, from core.
     *
     * @return array Robots directives keyed by name.
     */
    public function filter_wp_robots( $robots ) {
        $directives = $this->get_robots_directives();

        foreach ( $directives as $directive ) {
            $robots[ $directive ] = true;
        }

        // BuddyPress override to ensure we can remove noindex if it was added by WP or BuddyPress core.
        if ( function_exists( 'is_buddypress' ) && is_buddypress() ) {
            if ( bp_is_user() && ! Settings::get( 'buddypress', 'noindex_members', false ) ) {
                unset( $robots['noindex'] );
            } elseif ( ( bp_is_group() || bp_is_group_home() ) && ! bp_is_groups_directory() && ! Settings::get( 'buddypress', 'noindex_groups', false ) ) {
                unset( $robots['noindex'] );
            }
        }

        foreach ( $this->overridden( array_keys( array_filter( $robots ) ) ) as $name ) {
            unset( $robots[ $name ] );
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
     * On the front page the homepage robots setting, when set, replaces the
     * global robots setting; the advanced robots settings add to each other.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    /**
     * Build the robots directives for the current request
     *
     * Not-found pages are always noindex. Knowledge base search results are
     * noindex, follow when their setting is on. A noindex or nofollow removes
     * the matching index or follow, so the output never carries both.
     *
     * @since 1.0.0
     *
     * @return string[] Robots directive names.
     */
    private function get_robots_directives() {
        $directives = array();

        // BuddyPress.
        $is_bp_virtual_page = false;
        if ( function_exists( 'is_buddypress' ) && is_buddypress() ) {
            if ( bp_is_user() ) {
                $is_bp_virtual_page = true;
                if ( Settings::get( 'buddypress', 'noindex_members', false ) ) {
                    $directives[] = 'noindex';
                }
            } elseif ( ( bp_is_group() || bp_is_group_home() ) && ! bp_is_groups_directory() ) {
                $is_bp_virtual_page = true;
                if ( Settings::get( 'buddypress', 'noindex_groups', false ) ) {
                    $directives[] = 'noindex';
                }
            } elseif ( bp_is_activity_component() ) {
                $is_bp_virtual_page = true;
                if ( Settings::get( 'buddypress', 'noindex_activity', true ) ) {
                    $directives[] = 'noindex';
                }
            }
        }

        // Homepage robots replace the global robots directives on the front page.
        $homepage_robots = ! $is_bp_virtual_page && is_front_page() ? Settings::get( 'titles', 'homepage_robots', array() ) : array();
        if ( ! is_array( $homepage_robots ) ) {
            $homepage_robots = array();
        }

        // Global robots directives.
        $global = Settings::get( 'titles', 'robots_global', '' );
        if ( empty( $homepage_robots ) && is_string( $global ) && '' !== $global ) {
            $directives = array_merge( $directives, array_map( 'trim', explode( ',', $global ) ) );
        }

        // Global advanced robots.
        $advanced_global = Settings::get( 'titles', 'advanced_robots_global', array() );
        if ( is_array( $advanced_global ) && ! empty( $advanced_global ) ) {
            $directives = array_merge( $directives, $advanced_global );
        }

        // Skip standard page detection for BuddyPress virtual pages to avoid
        // conflicts — BP handled the directives already in the block above.
        // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedIf -- Intentional no-op; the elseif chain below must not fire when BP is virtual.
        if ( $is_bp_virtual_page ) {
            // Intentionally empty.
        } elseif ( is_front_page() ) {
            $directives = array_merge( $directives, $homepage_robots );

            $homepage_advanced = Settings::get( 'titles', 'homepage_advanced_robots', array() );
            if ( is_array( $homepage_advanced ) && ! empty( $homepage_advanced ) ) {
                $directives = array_merge( $directives, $homepage_advanced );
            }
        } elseif ( is_singular() ) {
            $post_id     = get_queried_object_id();
            $post_robots = get_post_meta( $post_id, '_statute_seo_robots', true );
            if ( is_array( $post_robots ) && ! empty( $post_robots ) ) {
                $directives = array_merge( $directives, $post_robots );
            }

            $post_advanced = get_post_meta( $post_id, '_statute_seo_advanced_robots', true );
            if ( is_array( $post_advanced ) && ! empty( $post_advanced ) ) {
                $directives = array_merge( $directives, $post_advanced );
            }
        } elseif ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();
            if ( $term instanceof WP_Term ) {
                $term_robots = get_term_meta( $term->term_id, '_statute_seo_robots', true );
                if ( is_array( $term_robots ) && ! empty( $term_robots ) ) {
                    $directives = array_merge( $directives, $term_robots );
                }

                $term_advanced = get_term_meta( $term->term_id, '_statute_seo_advanced_robots', true );
                if ( is_array( $term_advanced ) && ! empty( $term_advanced ) ) {
                    $directives = array_merge( $directives, $term_advanced );
                }

                if ( 0 === $term->count && Settings::get( 'titles', 'noindex_empty_taxonomies', false ) ) {
                    $directives[] = 'noindex';
                }
            }
        } elseif ( is_author() ) {
            $author = get_queried_object();
            if ( $author instanceof WP_User ) {
                $user_robots = get_user_meta( $author->ID, '_statute_seo_robots', true );
                if ( is_array( $user_robots ) && ! empty( $user_robots ) ) {
                    $directives = array_merge( $directives, $user_robots );
                }
            }
        }

        // Conditional noindex rules.
        if ( ! $is_bp_virtual_page ) {
            if ( LicensioKb::is_kb_search() ) {
                // Knowledge base search follows its own setting, and keeps its links crawlable.
                if ( Settings::get( 'licensio_kb', 'noindex_search', true ) ) {
                    $directives[] = 'noindex';
                    $directives[] = 'follow';
                }
            } elseif ( is_search() && Settings::get( 'titles', 'noindex_search', true ) ) {
                $directives[] = 'noindex';
            }

            if ( is_404() ) {
                $directives[] = 'noindex';
            }

            if ( is_paged() && Settings::get( 'titles', 'noindex_paginated_pages', false ) ) {
                $directives[] = 'noindex';
            }
        }

        // Clean up: remove empty values and duplicates.
        $directives = array_unique( array_filter( array_map( 'trim', $directives ) ) );

        $directives = (array) apply_filters( 'statute_seo_robots_directives', array_values( $directives ) );

        return array_values( array_diff( $directives, $this->overridden( $directives ) ) );
    }

    /**
     * Permissive directives cancelled by a restrictive one in the list
     *
     * @since 1.0.0
     *
     * @param string[] $names Robots directive names.
     *
     * @return string[] Directive names to drop, such as index when noindex is present.
     */
    private function overridden( array $names ): array {
        $drop = array();
        foreach ( self::OVERRIDES as $restrictive => $permissive ) {
            if ( in_array( $restrictive, $names, true ) ) {
                $drop[] = $permissive;
            }
        }

        return $drop;
    }
}
