<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;
use StatuteSeo\Frontend\BbPress;
use StatuteSeo\Frontend\WebStories;
use StatuteSeo\Frontend\WooCommerce;
use StatuteSeo\Meta\PrimaryTerm;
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
            $title_parts['title'] = $this->maybe_capitalize( $title_parts['title'] );
        }

        return $title_parts;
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
    private function maybe_capitalize( $title ) {
        return Settings::get( 'titles', 'capitalize_titles', false ) ? ucwords( $title ) : $title;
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
     * Singular posts without a custom title use their post type title
     * template from Titles & Meta.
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
                    return $this->replace_title_vars( $template );
                }
            }
            if ( ( bp_is_group() || bp_is_group_home() || groups_get_current_group() ) && ! bp_is_groups_directory() ) {
                $template = Settings::get( 'buddypress', 'group_title', '' );
                if ( ! empty( $template ) ) {
                    return $this->replace_title_vars( $template );
                }
            }
        }

        // Front page (static page or blog index).
        if ( is_front_page() ) {
            // Per-post meta set in the SEO editor always takes priority over
            // the global homepage template so manual values are never ignored.
            $front_page_id = (int) get_option( 'page_on_front' );
            if ( $front_page_id > 0 ) {
                $post_meta_title = get_post_meta( $front_page_id, '_statute_seo_title', true );
                if ( is_string( $post_meta_title ) && '' !== $post_meta_title ) {
                    return $this->replace_title_vars( $post_meta_title, $front_page_id );
                }
            }
            $homepage_title = Settings::get( 'titles', 'homepage_title', '' );
            if ( is_string( $homepage_title ) && '' !== $homepage_title ) {
                return $this->replace_title_vars( $homepage_title );
            }
            return '';
        }

        // Singular posts/pages.
        if ( is_singular() ) {
            $post_id = get_queried_object_id();

            $seo_title = get_post_meta( $post_id, '_statute_seo_title', true );
            if ( is_string( $seo_title ) && '' !== $seo_title ) {
                // Run through replace_title_vars so any leftover template tokens
                // (e.g. %site_name%, %sitename%) resolve instead of emitting literally.
                return $this->replace_title_vars( $seo_title, $post_id );
            }

            // bbPress forum and topic title formats.
            $template = BbPress::get_title_template();
            if ( '' !== $template ) {
                return $this->replace_title_vars( $template, $post_id );
            }

            if ( WebStories::is_web_story_post( $post_id ) ) {
                $template = Settings::get( 'web_stories', 'title_format', '' );
                if ( ! empty( $template ) ) {
                    return $this->replace_title_vars( $template, $post_id );
                }
            }

            // WooCommerce product title format.
            if ( WooCommerce::is_product_page( $post_id ) ) {
                $template = Settings::get( 'woocommerce', 'product_title_format', '' );
                if ( ! empty( $template ) ) {
                    return $this->replace_title_vars( $template, $post_id );
                }
            }

            // Post type title template from Titles & Meta. It replaces the core
            // title parts, so Capitalize titles is applied here.
            $post = get_post( $post_id );
            if ( $post instanceof WP_Post ) {
                return $this->maybe_capitalize( TitleTemplate::resolve_title( $post ) );
            }
            return '';
        }

        // Taxonomy term archives.
        if ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();
            if ( $term instanceof WP_Term ) {
                $seo_title = get_term_meta( $term->term_id, '_statute_seo_title', true );
                if ( is_string( $seo_title ) && '' !== $seo_title ) {
                    return $this->replace_title_vars( $seo_title );
                }
            }

            // WooCommerce product category title format.
            if ( WooCommerce::is_product_taxonomy() ) {
                $template = Settings::get( 'woocommerce', 'category_title_format', '' );
                if ( ! empty( $template ) ) {
                    return $this->replace_title_vars( $template );
                }
            }

            return '';
        }

        // WooCommerce shop page.
        if ( WooCommerce::is_shop_page() ) {
            $template = Settings::get( 'woocommerce', 'shop_title_format', '' );
            if ( ! empty( $template ) ) {
                return $this->replace_title_vars( $template );
            }
            return '';
        }

        // Author archives.
        if ( is_author() ) {
            $author = get_queried_object();
            if ( $author instanceof WP_User ) {
                $seo_title = get_user_meta( $author->ID, '_statute_seo_title', true );
                if ( is_string( $seo_title ) && '' !== $seo_title ) {
                    return $this->replace_title_vars( $seo_title );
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
     * On term and author archives without an explicit post, %title% is the
     * term name or the author name rather than the title of a post.
     *
     * @since 1.0.0
     *
     * @param string $pattern Title pattern with variables.
     * @param int    $post_id Optional post ID for context.
     *
     * @return string
     */
    private function replace_title_vars( $pattern, $post_id = 0 ) {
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
            '%date%'         => is_date() ? $this->get_archive_date() : '',
            '%user_name%'    => is_author() ? $this->get_author_name() : '',
            '%title%'        => get_the_title( $post_id ),
            '%excerpt%'      => $post_id ? get_the_excerpt( $post_id ) : '',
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
        if ( WooCommerce::is_product_page( $post_id ) ) {
            $product = WooCommerce::get_product( $post_id );
            if ( $product ) {
                $replacements['%product_name%']      = $product->get_name();
                $replacements['%product_price%']     = WooCommerce::get_plain_price( $product );
                $replacements['%product_sku%']       = $product->get_sku();
                $replacements['%product_shortdesc%'] = wp_strip_all_tags( $product->get_short_description() );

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
     * Get the date shown on a date archive, formatted like WordPress core archive titles.
     *
     * @since 1.0.0
     *
     * @return string Year, month and year, or full date.
     */
    private function get_archive_date() {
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
    private function get_author_name() {
        $author = get_queried_object();

        return $author instanceof WP_User ? $author->display_name : '';
    }

    /**
     * Output meta description tag.
     *
     * A stored custom meta description always wins; the web story and
     * WooCommerce product description templates apply only when none is set.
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
                $description = $this->replace_title_vars( $description );
            }
        }

        if ( empty( $description ) ) {
            if ( is_front_page() ) {
                // Per-post meta takes priority over the global homepage template.
                $front_page_id = (int) get_option( 'page_on_front' );
                if ( $front_page_id > 0 ) {
                    $description = get_post_meta( $front_page_id, '_statute_seo_meta_description', true );
                }
                if ( empty( $description ) ) {
                    $description = Settings::get( 'titles', 'homepage_description', '' );
                }
            } elseif ( is_singular() ) {
                $post_id     = get_queried_object_id();
                $description = get_post_meta( $post_id, '_statute_seo_meta_description', true );
            } elseif ( is_category() || is_tag() || is_tax() ) {
                $term = get_queried_object();
                if ( $term instanceof WP_Term ) {
                    $description = get_term_meta( $term->term_id, '_statute_seo_meta_description', true );
                }
            } elseif ( is_author() ) {
                $author = get_queried_object();
                if ( $author instanceof WP_User ) {
                    $description = get_user_meta( $author->ID, '_statute_seo_meta_description', true );
                }
                if ( empty( $description ) ) {
                    $description = Settings::get( 'titles', 'author_archive_description', '' );
                }
            }

            // Web story description template, used only when no custom description is stored.
            if ( empty( $description ) && is_singular() && WebStories::is_web_story_post( get_queried_object_id() ) ) {
                $template = Settings::get( 'web_stories', 'description_format', '' );
                if ( ! empty( $template ) ) {
                    $description = $this->replace_title_vars( $template, get_queried_object_id() );
                }
            }

            // WooCommerce product description fallback, used only when no custom description is stored.
            if ( empty( $description ) && is_singular() && WooCommerce::is_product_page( get_queried_object_id() ) ) {
                $template = Settings::get( 'woocommerce', 'product_desc_format', '' );
                if ( ! empty( $template ) ) {
                    $description = $this->replace_title_vars( $template, get_queried_object_id() );
                }
                if ( empty( $description ) ) {
                    $product = WooCommerce::get_product( get_queried_object_id() );
                    if ( $product ) {
                        $short_desc = wp_strip_all_tags( $product->get_short_description() );
                        if ( ! empty( $short_desc ) ) {
                            $description = $short_desc;
                        } else {
                            $long_desc   = wp_strip_all_tags( $product->get_description() );
                            $description = mb_substr( $long_desc, 0, 156 );
                        }
                    }
                }
            }

            // Post type description template from Titles & Meta, used only when nothing above produced one.
            if ( empty( $description ) && is_singular() ) {
                $post = get_queried_object();
                if ( $post instanceof WP_Post ) {
                    $description = TitleTemplate::resolve_description( $post );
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
     * than page 1, unless the term or author has a custom canonical URL.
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
                $custom = get_term_meta( $term->term_id, '_statute_seo_canonical_url', true );
                if ( is_string( $custom ) && '' !== $custom ) {
                    $canonical = $custom;
                } else {
                    $canonical = get_term_link( $term );
                    if ( is_string( $canonical ) && is_paged() ) {
                        $canonical = $this->get_paged_url( $canonical, (int) get_query_var( 'paged' ) );
                    }
                }
            }
        } elseif ( is_author() ) {
            $author_id = get_queried_object_id();
            $custom    = get_user_meta( $author_id, '_statute_seo_canonical_url', true );
            if ( is_string( $custom ) && '' !== $custom ) {
                $canonical = $custom;
            } else {
                $canonical = get_author_posts_url( $author_id );
                if ( is_paged() ) {
                    $canonical = $this->get_paged_url( $canonical, (int) get_query_var( 'paged' ) );
                }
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
     * Build the URL of a page of a paginated archive.
     *
     * Built from the archive URL rather than the request URI so stray query
     * arguments never end up in the canonical.
     *
     * @since 1.0.0
     *
     * @param string $url  Archive URL of page 1.
     * @param int    $page Page number.
     *
     * @return string URL of the given page.
     */
    private function get_paged_url( $url, $page ) {
        global $wp_rewrite;

        if ( $page < 2 ) {
            return $url;
        }

        if ( $wp_rewrite && $wp_rewrite->using_permalinks() ) {
            return user_trailingslashit( trailingslashit( $url ) . $wp_rewrite->pagination_base . '/' . $page, 'paged' );
        }

        return add_query_arg( 'paged', $page, $url );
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
