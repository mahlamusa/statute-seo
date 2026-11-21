<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;
use StatuteSeo\Frontend\WooCommerce;
use StatuteSeo\Utils\ArchiveCanonical;
use StatuteSeo\Utils\TitleTemplate;
use WP_Post;
use WP_Term;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Frontend meta output: SEO title, meta description, canonical URL, verification tags.
 *
 * @since 1.0.0
 */
class MetaOutput {

    /**
     * Register WordPress hooks for frontend meta output.
     *
     * @return void
     */
    public function register_hooks() {
        add_action( 'statute_seo_head', array( $this, 'output_meta_tags' ), 20 );
        add_filter( 'pre_get_document_title', array( $this, 'filter_pre_get_document_title' ), 999 );
        add_filter( 'document_title_parts', array( $this, 'filter_document_title_parts' ), 999 );
        add_filter( 'document_title_separator', array( $this, 'filter_document_title_separator' ), 999 );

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
     * @since 1.0.0
     *
     * @param string $title Default title.
     *
     * @return string Escaped SEO title, or the default title when there is none.
     */
    public function filter_pre_get_document_title( $title ) {
        $seo_title = $this->get_seo_title();

        // WordPress outputs this title as is, without the escaping it applies to its own titles.
        if ( '' !== $seo_title ) {
            return esc_html( $seo_title );
        }

        return $title;
    }

    /**
     * Filter the document title parts array.
     *
     * @since 1.0.0
     *
     * @param array $title_parts Title parts.
     *
     * @return array Filtered title parts.
     */
    public function filter_document_title_parts( $title_parts ) {
        $seo_title = $this->get_seo_title();

        if ( '' !== $seo_title ) {
            $title_parts['title'] = $seo_title;
            // Remove tagline/site parts since we have a full custom title.
            unset( $title_parts['tagline'] );
            unset( $title_parts['site'] );
        }

        if ( isset( $title_parts['title'] ) ) {
            $title_parts['title'] = PostSeoMeta::capitalize( (string) $title_parts['title'] );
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
     * Singular posts and the static front page take the title
     * PostSeoMeta resolves for the post.
     *
     * @since 1.0.0
     *
     * @return string SEO title or empty string.
     */
    private function get_seo_title() {
        if ( ! Settings::get( 'titles', 'rewrite_title', true ) ) {
            return '';
        }

        // BuddyPress.
        if ( function_exists( 'is_buddypress' ) && is_buddypress() ) {
            if ( bp_is_user() || bp_displayed_user_id() ) {
                $template = Settings::get( 'buddypress', 'member_title', '' );
                if ( ! empty( $template ) ) {
                    return TitleVars::replace( $template );
                }
            }
            if ( ( bp_is_group() || bp_is_group_home() || groups_get_current_group() ) && ! bp_is_groups_directory() ) {
                $template = Settings::get( 'buddypress', 'group_title', '' );
                if ( ! empty( $template ) ) {
                    return TitleVars::replace( $template );
                }
            }
        }

        // Static front page and singular posts: the title the post resolves to.
        if ( is_front_page() || is_singular() ) {
            $post = get_queried_object();
            if ( $post instanceof WP_Post ) {
                return PostSeoMeta::seo_title( $post );
            }
        }

        // Front page showing the latest posts.
        if ( is_front_page() ) {
            $homepage_title = Settings::get( 'titles', 'homepage_title', '' );
            if ( is_string( $homepage_title ) && '' !== $homepage_title ) {
                return TitleVars::replace( $homepage_title );
            }
            return '';
        }

        // Taxonomy term archives.
        if ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();
            if ( $term instanceof WP_Term ) {
                $seo_title = get_term_meta( $term->term_id, '_statute_seo_title', true );
                if ( is_string( $seo_title ) && '' !== $seo_title ) {
                    return TitleVars::replace( $seo_title );
                }
            }

            // WooCommerce product category title format.
            if ( WooCommerce::is_product_taxonomy() ) {
                $template = Settings::get( 'woocommerce', 'category_title_format', '' );
                if ( ! empty( $template ) ) {
                    return TitleVars::replace( $template );
                }
            }

            return '';
        }

        // WooCommerce shop page.
        if ( WooCommerce::is_shop_page() ) {
            $template = Settings::get( 'woocommerce', 'shop_title_format', '' );
            if ( ! empty( $template ) ) {
                return TitleVars::replace( $template );
            }
            return '';
        }

        // Author archives.
        if ( is_author() ) {
            $author = get_queried_object();
            if ( $author instanceof WP_User ) {
                $seo_title = get_user_meta( $author->ID, '_statute_seo_title', true );
                if ( is_string( $seo_title ) && '' !== $seo_title ) {
                    return TitleVars::replace( $seo_title );
                }
            }
            $pattern = Settings::get( 'titles', 'author_archive_title', '' );
            if ( is_string( $pattern ) && '' !== $pattern ) {
                return TitleVars::replace( $pattern );
            }
            return '';
        }

        // Date archive.
        if ( is_date() ) {
            $pattern = Settings::get( 'titles', 'date_archive_title', '' );
            if ( is_string( $pattern ) && '' !== $pattern ) {
                return TitleVars::replace( $pattern );
            }
            return '';
        }

        // Search results.
        if ( is_search() ) {
            $pattern = Settings::get( 'titles', 'search_title', '' );
            if ( is_string( $pattern ) && '' !== $pattern ) {
                return TitleVars::replace( $pattern );
            }
            return '';
        }

        // 404 page.
        if ( is_404() ) {
            $pattern = Settings::get( 'titles', '404_title', '' );
            if ( is_string( $pattern ) && '' !== $pattern ) {
                return TitleVars::replace( $pattern );
            }
            return '';
        }

        return '';
    }

    /**
     * Output meta description tag.
     *
     * Singular posts and the static front page print the description
     * PostSeoMeta resolves for the post.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function output_meta_description() {
        $description = '';

        // BuddyPress.
        if ( function_exists( 'is_buddypress' ) && is_buddypress() ) {
            if ( bp_is_user() || bp_displayed_user_id() ) {
                $description = Settings::get( 'buddypress', 'member_description', '' );
                if ( empty( $description ) ) {
                    $description = sprintf(
                        /* translators: 1: BuddyPress user full name, 2: site name. */
                        __( 'View %1$s profile on %2$s.', 'statute-seo' ),
                        bp_get_displayed_user_fullname(),
                        get_bloginfo( 'name' )
                    );
                }
            } elseif ( ( bp_is_group() || bp_is_group_home() || groups_get_current_group() ) && ! bp_is_groups_directory() ) {
                $description = Settings::get( 'buddypress', 'group_description', '' );
                if ( empty( $description ) ) {
                    $group       = groups_get_current_group();
                    $description = $group ? $group->description : '';
                }
            }
            if ( ! empty( $description ) ) {
                $description = TitleVars::replace( $description );
            }
        }

        if ( empty( $description ) ) {
            $queried = get_queried_object();
            if ( ( is_front_page() || is_singular() ) && $queried instanceof WP_Post ) {
                $description = PostSeoMeta::description( $queried );
            } elseif ( is_front_page() ) {
                $description = Settings::get( 'titles', 'homepage_description', '' );
            } elseif ( is_category() || is_tag() || is_tax() ) {
                if ( $queried instanceof WP_Term ) {
                    $description = get_term_meta( $queried->term_id, '_statute_seo_meta_description', true );
                }
            } elseif ( is_author() ) {
                if ( $queried instanceof WP_User ) {
                    $description = get_user_meta( $queried->ID, '_statute_seo_meta_description', true );
                }
                if ( empty( $description ) ) {
                    $description = Settings::get( 'titles', 'author_archive_description', '' );
                }
            }
        }

        if ( ! is_string( $description ) || '' === $description ) {
            return;
        }

        // Process any template variables (e.g. %tagline%, %sitename%, %user_name%).
        $description = TitleTemplate::resolve_description_template( $description, TitleTemplate::queried_context() );

        printf(
            '<meta name="description" content="%s" />' . "\n",
            esc_attr( $description )
        );
    }

    /**
     * Output canonical URL tag.
     *
     * Page 2 and later of a term or author archive point at themselves rather
     * than page 1, unless the term or author has a custom canonical URL. Every
     * page of the knowledge base archive points at page 1.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function output_canonical_url() {
        $canonical = '';

        // BuddyPress.
        if ( function_exists( 'is_buddypress' ) && is_buddypress() ) {
            if ( bp_is_user() && bp_displayed_user_id() ) {
                $canonical = bp_core_get_user_domain( bp_displayed_user_id() );
            } elseif ( ( bp_is_group() || bp_is_group_home() ) && ! bp_is_groups_directory() ) {
                $group = groups_get_current_group();
                if ( ! empty( $group ) ) {
                    $canonical = bp_get_group_permalink( $group );
                }
            }
        }

        // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedIf -- Intentional no-op; BuddyPress block above already set $canonical and the elseif chain below must not overwrite it.
        if ( ! empty( $canonical ) ) {
            // Intentionally empty.
        } elseif ( is_front_page() ) {
            $canonical = home_url( '/' );
        } elseif ( is_singular() ) {
            $post_id   = get_queried_object_id();
            $canonical = get_post_meta( $post_id, '_statute_seo_canonical_url', true );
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
                $canonical = ArchiveCanonical::term( $term );
            }
        } elseif ( LicensioKb::is_kb_archive() ) {
            $canonical = LicensioKbCollection::archive_url();
        } elseif ( is_author() ) {
            $author_id = get_queried_object_id();
            $custom    = get_user_meta( $author_id, '_statute_seo_canonical_url', true );
            if ( is_string( $custom ) && '' !== $custom ) {
                $canonical = $custom;
            } else {
                $canonical = ArchiveCanonical::paged( get_author_posts_url( $author_id ) );
            }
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
     * @since 1.0.0
     *
     * @return void
     */
    private function output_verification_tags() {
        if ( ! is_front_page() ) {
            return;
        }

        $tags = array(
            'google_verify'    => 'google-site-verification',
            'bing_verify'      => 'msvalidate.01',
            'yandex_verify'    => 'yandex-verification',
            'baidu_verify'     => 'baidu-site-verification',
            'pinterest_verify' => 'p:domain_verify',
        );

        foreach ( $tags as $setting => $name ) {
            $code = Settings::get( 'general', $setting, '' );
            if ( is_string( $code ) && '' !== $code ) {
                printf(
                    '<meta name="%s" content="%s" />' . "\n",
                    esc_attr( $name ),
                    esc_attr( $code )
                );
            }
        }
    }
}
