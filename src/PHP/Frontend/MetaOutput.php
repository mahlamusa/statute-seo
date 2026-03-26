<?php
namespace SeoMaestro\Frontend;

use SeoMaestro\Settings;
use WP_Term;
use WP_User;

/**
 * Frontend meta output: SEO title, meta description, canonical URL, verification tags.
 */
class MetaOutput {

    /**
     * Register WordPress hooks for frontend meta output.
     *
     * @return void
     */
    public function register_hooks() {
        add_action( 'seo_maestro_head', array( $this, 'output_meta_tags' ), 1 );
        add_filter( 'pre_get_document_title', array( $this, 'filter_pre_get_document_title' ), 15 );
        add_filter( 'document_title_parts', array( $this, 'filter_document_title_parts' ), 15 );
        add_filter( 'document_title_separator', array( $this, 'filter_document_title_separator' ), 15 );

        // Remove default WordPress canonical to prevent duplicates.
        remove_action( 'wp_head', 'rel_canonical' );
    }

    /**
     * Filter the document title separator.
     *
     * @param string $separator Default separator.
     * @return string
     */
    public function filter_document_title_separator( $separator ) {
        $custom = Settings::get( 'titles', 'title_separator', '' );

        if ( is_string( $custom ) && '' !== $custom ) {
            return $custom;
        }

        return $separator;
    }

    /**
     * Override the document title entirely when a custom SEO title is set.
     *
     * @param string $title Default title.
     * @return string
     */
    public function filter_pre_get_document_title( $title ) {
        $seo_title = $this->get_seo_title();

        if ( '' !== $seo_title ) {
            return $seo_title;
        }

        return $title;
    }

    /**
     * Filter the document title parts array.
     *
     * @param array $title_parts Title parts.
     * @return array
     */
    public function filter_document_title_parts( $title_parts ) {
        $seo_title = $this->get_seo_title();

        if ( '' !== $seo_title ) {
            $title_parts['title'] = $seo_title;
            // Remove tagline/site parts since we have a full custom title.
            unset( $title_parts['tagline'] );
            unset( $title_parts['site'] );
        }

        $capitalize = Settings::get( 'titles', 'capitalize_titles', false );
        if ( $capitalize && isset( $title_parts['title'] ) ) {
            $title_parts['title'] = ucwords( $title_parts['title'] );
        }

        return $title_parts;
    }

    /**
     * Output meta description, canonical URL, and verification tags in wp_head.
     *
     * @return void
     */
    public function output_meta_tags() {
        $this->output_meta_description();
        $this->output_canonical_url();
        $this->output_verification_tags();
    }

    /**
     * Get the SEO title for the current page context.
     *
     * @return string SEO title or empty string.
     */
    private function get_seo_title() {
        if ( ! Settings::get( 'titles', 'rewrite_title', true ) ) {
            return '';
        }

        // Front page.
        if ( is_front_page() ) {
            $homepage_title = Settings::get( 'titles', 'homepage_title', '' );
            if ( is_string( $homepage_title ) && '' !== $homepage_title ) {
                return $this->replace_title_vars( $homepage_title );
            }
            return '';
        }

        // Singular posts/pages.
        if ( is_singular() ) {
            $post_id   = get_queried_object_id();
            $seo_title = get_post_meta( $post_id, '_seo_maestro_title', true );
            if ( is_string( $seo_title ) && '' !== $seo_title ) {
                return $seo_title;
            }
            return '';
        }

        // Taxonomy term archives.
        if ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();
            if ( $term instanceof WP_Term ) {
                $seo_title = get_term_meta( $term->term_id, '_seo_maestro_title', true );
                if ( is_string( $seo_title ) && '' !== $seo_title ) {
                    return $seo_title;
                }
            }
            return '';
        }

        // Author archives.
        if ( is_author() ) {
            $author = get_queried_object();
            if ( $author instanceof WP_User ) {
                $seo_title = get_user_meta( $author->ID, '_seo_maestro_title', true );
                if ( is_string( $seo_title ) && '' !== $seo_title ) {
                    return $seo_title;
                }
            }
            $pattern = Settings::get( 'titles', 'author_archive_title', '' );
            if ( is_string( $pattern ) && '' !== $pattern ) {
                return $this->replace_title_vars( $pattern );
            }
            return '';
        }

        // Date archive.
        if ( is_date() ) {
            $pattern = Settings::get( 'titles', 'date_archive_title', '' );
            if ( is_string( $pattern ) && '' !== $pattern ) {
                return $this->replace_title_vars( $pattern );
            }
            return '';
        }

        // Search results.
        if ( is_search() ) {
            $pattern = Settings::get( 'titles', 'search_title', '' );
            if ( is_string( $pattern ) && '' !== $pattern ) {
                return $this->replace_title_vars( $pattern );
            }
            return '';
        }

        // 404 page.
        if ( is_404() ) {
            $pattern = Settings::get( 'titles', '404_title', '' );
            if ( is_string( $pattern ) && '' !== $pattern ) {
                return $this->replace_title_vars( $pattern );
            }
            return '';
        }

        return '';
    }

    /**
     * Replace common title pattern variables.
     *
     * @param string $pattern Title pattern with variables.
     * @return string
     */
    private function replace_title_vars( $pattern ) {
        $replacements = array(
            '%sitename%'    => get_bloginfo( 'name' ),
            '%sitedesc%'    => get_bloginfo( 'description' ),
            '%sep%'         => Settings::get( 'titles', 'title_separator', '-' ),
            '%page%'        => is_paged() ? sprintf( __( 'Page %d', 'seo-maestro' ), get_query_var( 'paged' ) ) : '',
            '%searchquery%' => is_search() ? get_search_query() : '',
        );

        if ( function_exists( 'is_bbpress' ) && is_bbpress() ) {
            if ( bbp_is_single_forum() ) {
                $replacements['%forum_title%'] = bbp_get_forum_title();
            }
            if ( bbp_is_single_topic() ) {
                $replacements['%topic_title%'] = bbp_get_topic_title();
                $replacements['%forum_title%'] = bbp_get_forum_title( bbp_get_topic_forum_id() );
            }
            if ( bbp_is_single_user() ) {
                $replacements['%user_name%'] = bbp_get_user_display_name( bbp_get_user_id() );
            }
        }

        return str_replace( array_keys( $replacements ), array_values( $replacements ), $pattern );
    }

    /**
     * Output meta description tag.
     *
     * @return void
     */
    private function output_meta_description() {
        $description = '';

        if ( is_front_page() ) {
            $description = Settings::get( 'titles', 'homepage_description', '' );
        } elseif ( is_singular() ) {
            $post_id     = get_queried_object_id();
            $description = get_post_meta( $post_id, '_seo_maestro_meta_description', true );
        } elseif ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();
            if ( $term instanceof WP_Term ) {
                $description = get_term_meta( $term->term_id, '_seo_maestro_meta_description', true );
            }
        } elseif ( is_author() ) {
            $author = get_queried_object();
            if ( $author instanceof WP_User ) {
                $description = get_user_meta( $author->ID, '_seo_maestro_meta_description', true );
            }
            if ( empty( $description ) ) {
                $description = Settings::get( 'titles', 'author_archive_description', '' );
            }
        }

        if ( ! is_string( $description ) || '' === $description ) {
            return;
        }

        printf(
            '<meta name="description" content="%s" />' . "\n",
            esc_attr( $description )
        );
    }

    /**
     * Output canonical URL tag.
     *
     * @return void
     */
    private function output_canonical_url() {
        $canonical = '';

        if ( is_front_page() ) {
            $canonical = home_url( '/' );
        } elseif ( is_singular() ) {
            $post_id   = get_queried_object_id();
            $canonical = get_post_meta( $post_id, '_seo_maestro_canonical_url', true );
            if ( ! is_string( $canonical ) || '' === $canonical ) {
                $canonical = wp_get_canonical_url( $post_id );
            }
            // If in AMP, ensure the canonical doesn't accidentally point to the AMP version.
            if ( Amp::is_amp() && is_string( $canonical ) ) {
                $canonical = remove_query_arg( array( 'amp', 'amp-content' ), $canonical );
            }
        } elseif ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();
            if ( $term instanceof WP_Term ) {
                $custom = get_term_meta( $term->term_id, '_seo_maestro_canonical_url', true );
                if ( is_string( $custom ) && '' !== $custom ) {
                    $canonical = $custom;
                } else {
                    $canonical = get_term_link( $term );
                }
            }
        } elseif ( is_author() ) {
            $canonical = get_author_posts_url( get_queried_object_id() );
        }

        if ( ! is_string( $canonical ) || '' === $canonical ) {
            return;
        }

        printf(
            '<link rel="canonical" href="%s" />' . "\n",
            esc_url( $canonical )
        );
    }

    /**
     * Output webmaster verification meta tags on the front page.
     *
     * @return void
     */
    private function output_verification_tags() {
        if ( ! is_front_page() ) {
            return;
        }

        $google = Settings::get( 'general', 'google_verify', '' );
        if ( is_string( $google ) && '' !== $google ) {
            printf(
                '<meta name="google-site-verification" content="%s" />' . "\n",
                esc_attr( $google )
            );
        }

        $bing = Settings::get( 'general', 'bing_verify', '' );
        if ( is_string( $bing ) && '' !== $bing ) {
            printf(
                '<meta name="msvalidate.01" content="%s" />' . "\n",
                esc_attr( $bing )
            );
        }
    }
}
