<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;
use StatuteSeo\Utils\TitleTemplate;
use WP_Post;
use WP_Term;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Twitter Card meta tag output in wp_head.
 *
 * @since 1.0.0
 */
class TwitterCardOutput {

    /**
     * Register WordPress hooks.
     *
     * @return void
     */
    public function register_hooks() {
        add_action( 'statute_seo_head', array( $this, 'output_twitter_tags' ), 30 );
    }

    /**
     * Output Twitter Card meta tags.
     *
     * Variables in the title and description resolve against the queried
     * post, term or author.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function output_twitter_tags() {
        $tags = $this->build_twitter_tags();

        if ( empty( $tags ) ) {
            return;
        }

        echo "\n<!-- Statute SEO: Twitter Card -->\n";
        $context_object = TitleTemplate::queried_context();

        foreach ( $tags as $name => $content ) {
            if ( '' === $content || null === $content ) {
                continue;
            }
            if ( 'twitter:title' === $name ) {
                $content = TitleTemplate::resolve_title_template( $content, $context_object );
            } elseif ( 'twitter:description' === $name ) {
                $content = TitleTemplate::resolve_description_template( $content, $context_object );
            }
            printf(
                '<meta name="%s" content="%s" />' . "\n",
                esc_attr( $name ),
                esc_attr( $content )
            );
        }
    }

    /**
     * Build Twitter Card tags for the current page context.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    private function build_twitter_tags() {
        $tags = array();

        $card_type = is_singular() ? TwitterCardType::for_post( get_queried_object_id() ) : TwitterCardType::site_default();

        if ( is_singular() && WebStories::is_web_story_post( get_queried_object_id() ) ) {
            $card_type = 'summary_large_image';
        }
        $tags['twitter:card'] = $card_type;

        $handle = SocialProfiles::twitter_handle();
        if ( '' !== $handle ) {
            $tags['twitter:site'] = '@' . $handle;
        }

        // BuddyPress.
        if ( function_exists( 'is_buddypress' ) && is_buddypress() ) {
            if ( ( bp_is_user() || bp_displayed_user_id() ) && bp_displayed_user_id() ) {
                $user_name                   = bp_get_displayed_user_fullname();
                $tags['twitter:title']       = $user_name;
                $tags['twitter:description'] = sprintf(
                    /* translators: 1: BuddyPress user full name, 2: site name. */
                    __( 'View %1$s profile on %2$s.', 'statute-seo' ),
                    $user_name,
                    get_bloginfo( 'name' )
                );
                return $tags;
            } elseif ( ( bp_is_group() || bp_is_group_home() || groups_get_current_group() ) && ! bp_is_groups_directory() ) {
                $group = groups_get_current_group();
                if ( ! empty( $group ) ) {
                    $tags['twitter:title']       = $group->name;
                    $tags['twitter:description'] = $group->description;
                    return $tags;
                }
            }
        }

        if ( is_front_page() ) {
            $site_name = Settings::get( 'titles', 'website_name', '' );
            if ( ! is_string( $site_name ) || '' === $site_name ) {
                $site_name = get_bloginfo( 'name' );
            }
            $tags['twitter:title'] = $site_name;

            $description = Settings::get( 'titles', 'homepage_description', '' );
            if ( empty( $description ) ) {
                $description = get_bloginfo( 'description' );
            }
            $tags['twitter:description'] = is_string( $description ) ? $description : '';

            // A static front page shares its post image, like any other page.
            $front_page_id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
            if ( $front_page_id > 0 ) {
                $tags['twitter:image']     = SocialImageSource::twitter_image_url( $front_page_id );
                $tags['twitter:image:alt'] = SocialImageSource::twitter_image_alt( $front_page_id );
            }
        } elseif ( is_singular() ) {
            $post_id = get_queried_object_id();
            if ( SocialImageSource::twitter_uses_facebook( $post_id ) ) {
                // Mirror Facebook values.
                $tags['twitter:title']       = $this->get_facebook_title( $post_id );
                $tags['twitter:description'] = $this->get_facebook_description( $post_id );
            } else {
                $tags['twitter:title']       = $this->get_twitter_title( $post_id );
                $tags['twitter:description'] = $this->get_twitter_description( $post_id );
            }
            $tags['twitter:image']     = SocialImageSource::twitter_image_url( $post_id );
            $tags['twitter:image:alt'] = SocialImageSource::twitter_image_alt( $post_id );
        } elseif ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();

            if ( $term instanceof WP_Term ) {
                $tags['twitter:title']       = $this->get_term_twitter_title( $term );
                $tags['twitter:description'] = $this->get_term_twitter_description( $term );

                $image = get_term_meta( $term->term_id, '_statute_seo_twitter_image', true );
                if ( empty( $image ) ) {
                    $image = get_term_meta( $term->term_id, '_statute_seo_facebook_image', true );
                }
                $tags['twitter:image'] = is_string( $image ) ? $image : '';
            }
        } elseif ( is_author() ) {
            $author = get_queried_object();
            if ( $author instanceof WP_User ) {
                $tags['twitter:title'] = $author->display_name;
                $desc                  = get_user_meta( $author->ID, '_statute_seo_meta_description', true );
                if ( empty( $desc ) ) {
                    $desc = $author->description;
                }
                $tags['twitter:description'] = is_string( $desc ) ? $desc : '';
            }
        }

        return $tags;
    }

    /**
     * Get Twitter title for a post. Fallback: twitter_title -> facebook_title -> SEO title -> post title.
     *
     * @param int $post_id Post ID.
     * @return string
     */
    private function get_twitter_title( $post_id ) {
        $twitter_title = get_post_meta( $post_id, '_statute_seo_twitter_title', true );
        if ( is_string( $twitter_title ) && '' !== $twitter_title ) {
            return $twitter_title;
        }

        return $this->get_facebook_title( $post_id );
    }

    /**
     * Get Twitter description for a post. Fallback: twitter_description -> facebook_description -> SEO desc -> excerpt.
     *
     * @param int $post_id Post ID.
     * @return string
     */
    private function get_twitter_description( $post_id ) {
        $twitter_desc = get_post_meta( $post_id, '_statute_seo_twitter_description', true );
        if ( is_string( $twitter_desc ) && '' !== $twitter_desc ) {
            return $twitter_desc;
        }

        return $this->get_facebook_description( $post_id );
    }

    /**
     * Get Facebook title for a post (used as fallback). Fallback: facebook_title -> SEO title -> post title.
     *
     * @param int $post_id Post ID.
     * @return string
     */
    private function get_facebook_title( $post_id ) {
        $fb_title = get_post_meta( $post_id, '_statute_seo_facebook_title', true );
        if ( is_string( $fb_title ) && '' !== $fb_title ) {
            return $fb_title;
        }

        $seo_title = get_post_meta( $post_id, '_statute_seo_title', true );
        if ( is_string( $seo_title ) && '' !== $seo_title ) {
            return $seo_title;
        }

        return get_the_title( $post_id );
    }

    /**
     * Get Facebook description for a post (used as fallback). Fallback: facebook_description -> SEO desc -> excerpt.
     *
     * The excerpt of a password protected post is never used.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string
     */
    private function get_facebook_description( $post_id ) {
        $fb_desc = get_post_meta( $post_id, '_statute_seo_facebook_description', true );
        if ( is_string( $fb_desc ) && '' !== $fb_desc ) {
            return $fb_desc;
        }

        $seo_desc = get_post_meta( $post_id, '_statute_seo_meta_description', true );
        if ( is_string( $seo_desc ) && '' !== $seo_desc ) {
            return $seo_desc;
        }

        $post    = get_post( $post_id );
        $excerpt = $post instanceof WP_Post ? ProtectedPost::excerpt( $post ) : '';

        return '' !== $excerpt ? wp_strip_all_tags( $excerpt ) : '';
    }

    /**
     * Get Twitter title for a term. Fallback: twitter_title -> facebook_title -> SEO title -> term name.
     *
     * @since 1.0.0
     *
     * @param WP_Term $term Term object.
     *
     * @return string
     */
    private function get_term_twitter_title( $term ) {
        $twitter_title = get_term_meta( $term->term_id, '_statute_seo_twitter_title', true );
        if ( is_string( $twitter_title ) && '' !== $twitter_title ) {
            return $twitter_title;
        }

        $fb_title = get_term_meta( $term->term_id, '_statute_seo_facebook_title', true );
        if ( is_string( $fb_title ) && '' !== $fb_title ) {
            return $fb_title;
        }

        $seo_title = get_term_meta( $term->term_id, '_statute_seo_title', true );
        if ( is_string( $seo_title ) && '' !== $seo_title ) {
            return $seo_title;
        }

        return $term->name;
    }

    /**
     * Get Twitter description for a term. Fallback: twitter_description -> facebook_description -> SEO desc -> term desc.
     *
     * @since 1.0.0
     *
     * @param WP_Term $term Term object.
     *
     * @return string
     */
    private function get_term_twitter_description( $term ) {
        $twitter_desc = get_term_meta( $term->term_id, '_statute_seo_twitter_description', true );
        if ( is_string( $twitter_desc ) && '' !== $twitter_desc ) {
            return $twitter_desc;
        }

        $fb_desc = get_term_meta( $term->term_id, '_statute_seo_facebook_description', true );
        if ( is_string( $fb_desc ) && '' !== $fb_desc ) {
            return $fb_desc;
        }

        $seo_desc = get_term_meta( $term->term_id, '_statute_seo_meta_description', true );
        if ( is_string( $seo_desc ) && '' !== $seo_desc ) {
            return $seo_desc;
        }

        return wp_strip_all_tags( $term->description );
    }
}
