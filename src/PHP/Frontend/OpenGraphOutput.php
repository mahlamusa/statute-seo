<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;
use StatuteSeo\Frontend\WebStories;
use StatuteSeo\Frontend\WooCommerce;
use StatuteSeo\Utils\ArchiveCanonical;
use StatuteSeo\Utils\TitleTemplate;
use WP_Post;
use WP_Term;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Open Graph meta tag output in wp_head.
 *
 * @since 1.0.0
 */
class OpenGraphOutput {

    /**
     * Register WordPress hooks.
     *
     * @return void
     */
    public function register_hooks() {
        add_action( 'statute_seo_head', array( $this, 'output_og_tags' ), 25 );
        add_filter( 'language_attributes', array( $this, 'add_og_namespace' ) );
    }

    /**
     * Add OG namespace to the html tag.
     *
     * @param string $attributes Existing language attributes.
     * @return string
     */
    public function add_og_namespace( $attributes ) {
        if ( false === strpos( $attributes, 'xmlns:og' ) ) {
            $attributes .= ' xmlns:og="http://ogp.me/ns#"';
        }
        if ( is_singular() && WooCommerce::is_product_page( get_queried_object_id() ) && false === strpos( $attributes, 'xmlns:product' ) ) {
            $attributes .= ' xmlns:product="http://ogp.me/ns/product#"';
        }
        return $attributes;
    }

    /**
     * Output Open Graph meta tags.
     *
     * Variables in the title and description resolve against the queried
     * post, term or author.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function output_og_tags() {
        $tags = $this->build_og_tags();

        if ( empty( $tags ) ) {
            return;
        }

        echo "\n<!-- Statute SEO: Open Graph -->\n";
        $context_object = TitleTemplate::queried_context();

        foreach ( $tags as $property => $content ) {
            if ( '' === $content || null === $content ) {
                continue;
            }
            if ( 'og:title' === $property ) {
                $content = TitleTemplate::resolve_title_template( $content, $context_object );
            } elseif ( 'og:description' === $property ) {
                $content = TitleTemplate::resolve_description_template( $content, $context_object );
            }
            foreach ( (array) $content as $value ) {
                printf(
                    '<meta property="%s" content="%s" />' . "\n",
                    esc_attr( $property ),
                    esc_attr( $value )
                );
            }
        }
    }

    /**
     * Build the array of OG tags for the current page context.
     *
     * A property with several values, such as `article:tag`, holds a list.
     * Page 2 and later of an author or post type archive name their own page
     * in og:url, as the term archives do. The knowledge base archive always
     * names page 1, like its canonical.
     *
     * @since 1.0.0
     *
     * @return array<string, string|string[]>
     */
    private function build_og_tags() {
        $tags = array();

        $tags['og:locale']    = get_locale();
        $tags['og:site_name'] = $this->get_site_name();

        // BuddyPress.
        if ( function_exists( 'is_buddypress' ) && is_buddypress() ) {
            if ( ( bp_is_user() || bp_displayed_user_id() ) && bp_displayed_user_id() ) {
                $user_name              = bp_get_displayed_user_fullname();
                $tags['og:type']        = 'profile';
                $tags['og:title']       = $user_name;
                $tags['og:description'] = sprintf(
                    /* translators: 1: BuddyPress user full name, 2: site name. */
                    __( 'View %1$s profile on %2$s.', 'statute-seo' ),
                    $user_name,
                    $tags['og:site_name']
                );
                $tags['og:url'] = bp_core_get_user_domain( bp_displayed_user_id() );
                return $tags;
            } elseif ( ( bp_is_group() || bp_is_group_home() || groups_get_current_group() ) && ! bp_is_groups_directory() ) {
                $group = groups_get_current_group();
                if ( ! empty( $group ) ) {
                    $tags['og:type']        = 'website';
                    $tags['og:title']       = $group->name;
                    $tags['og:description'] = $group->description;
                    $tags['og:url']         = bp_get_group_permalink( $group );
                    return $tags;
                }
            }
        }

        if ( is_front_page() ) {
            $tags['og:type'] = 'website';
            $tags['og:url']  = home_url( '/' );

            // For a static front page, per-post meta takes priority over global settings.
            $front_page_id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
            if ( $front_page_id > 0 ) {
                $tags['og:title']       = $this->get_og_title( $front_page_id );
                $tags['og:description'] = $this->get_og_description( $front_page_id );
            }

            // Fall back to the homepage social settings, then the site name and homepage description.
            if ( empty( $tags['og:title'] ) ) {
                $tags['og:title'] = Settings::get( 'social', 'homepage_og_title', '' );
            }
            if ( empty( $tags['og:title'] ) ) {
                $tags['og:title'] = $this->get_site_name();
            }
            if ( empty( $tags['og:description'] ) ) {
                $tags['og:description'] = Settings::get( 'social', 'homepage_og_description', '' );
            }
            if ( empty( $tags['og:description'] ) ) {
                $tags['og:description'] = Settings::get( 'titles', 'homepage_description', '' );
            }
            if ( empty( $tags['og:description'] ) ) {
                $tags['og:description'] = get_bloginfo( 'description' );
            }

            // A static front page shares its post image (Facebook image →
            // featured image → default image → site icon); a latest-posts
            // front page uses the default image, then the site icon.
            if ( $front_page_id > 0 ) {
                $tags = array_merge( $tags, $this->get_og_image_tags( $front_page_id ) );
            } elseif ( '' !== $this->get_default_image_url() ) {
                $tags['og:image'] = $this->get_default_image_url();
            } elseif ( get_site_icon_url() ) {
                $tags['og:image'] = get_site_icon_url();
            }
        } elseif ( is_singular() ) {
            $post_id = get_queried_object_id();
            $post    = get_queried_object();

            // WooCommerce product OG tags.
            if ( WooCommerce::is_product_page( $post_id ) && Settings::get( 'woocommerce', 'enable_og_product', true ) ) {
                $product = WooCommerce::get_product( $post_id );

                $tags['og:type']        = 'product';
                $tags['og:title']       = $this->get_og_title( $post_id );
                $tags['og:description'] = $this->get_og_description( $post_id );
                $tags['og:url']         = $this->get_canonical_url( $post_id );

                // Product-specific OG tags.
                if ( $product && ! $product->is_type( 'variable' ) ) {
                    $tags['product:price:amount']   = (string) $product->get_price();
                    $tags['product:price:currency'] = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD';
                }

                $stock_status                 = $product ? $product->get_stock_status() : '';
                $tags['product:availability'] = 'instock' === $stock_status ? 'instock' : ( 'outofstock' === $stock_status ? 'oos' : 'pending' );

                $brand = WooCommerce::get_brand( $post_id );
                if ( '' !== $brand ) {
                    $tags['product:brand'] = $brand;
                }
            } else {
                $is_kb_article          = LicensioKbSocial::is_article( $post_id );
                $tags['og:type']        = ( 'post' === $post->post_type || WebStories::is_web_story_post( $post_id ) || $is_kb_article ) ? 'article' : 'website';
                $tags['og:title']       = $this->get_og_title( $post_id );
                $tags['og:description'] = $this->get_og_description( $post_id );
                $tags['og:url']         = $this->get_canonical_url( $post_id );

                // Article-specific tags.
                if ( 'article' === $tags['og:type'] ) {
                    $tags['article:published_time'] = get_the_date( 'c', $post_id );
                    $tags['article:modified_time']  = get_the_modified_date( 'c', $post_id );
                    $tags['article:author']         = get_the_author_meta( 'display_name', $post->post_author );
                    $tags['article:publisher']      = SocialProfiles::facebook_url();
                }

                if ( $is_kb_article ) {
                    $tags['article:section'] = LicensioKbSocial::section( $post_id );
                    $tags['article:tag']     = LicensioKbSocial::tags( $post_id );
                }
            }

            $tags = array_merge( $tags, $this->get_og_image_tags( $post_id ) );
        } elseif ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();

            if ( $term instanceof WP_Term ) {
                $tags['og:type']        = 'website';
                $tags['og:title']       = $this->get_term_og_title( $term );
                $tags['og:description'] = $this->get_term_og_description( $term );
                $tags['og:url']         = ArchiveCanonical::term( $term );

                $image_url = get_term_meta( $term->term_id, '_statute_seo_facebook_image', true );
                if ( ! empty( $image_url ) ) {
                    $tags['og:image'] = $image_url;
                }
            }
        } elseif ( is_author() ) {
            $author = get_queried_object();

            if ( $author instanceof WP_User ) {
                $tags['og:type']        = 'profile';
                $tags['og:title']       = $author->display_name;
                $tags['og:description'] = get_user_meta( $author->ID, '_statute_seo_meta_description', true );
                $tags['og:url']         = ArchiveCanonical::author( $author->ID );

                if ( empty( $tags['og:description'] ) ) {
                    $tags['og:description'] = $author->description;
                }
            }
        } elseif ( is_post_type_archive() && ! is_search() ) {
            // Every page of the knowledge base archive lists the same
            // categories, so like its canonical its og:url is page 1.
            $tags['og:url'] = LicensioKb::is_kb_archive() ? LicensioKbCollection::archive_url() : ArchiveCanonical::post_type_archive();
        }

        // Ensure og:url is a string.
        if ( isset( $tags['og:url'] ) && ! is_string( $tags['og:url'] ) ) {
            $tags['og:url'] = '';
        }

        return $tags;
    }

    /**
     * Get the site name from settings or WordPress.
     *
     * @return string
     */
    private function get_site_name() {
        $name = Settings::get( 'titles', 'website_name', '' );
        if ( is_string( $name ) && '' !== $name ) {
            return $name;
        }
        return get_bloginfo( 'name' );
    }

    /**
     * Get OG title for a singular post. Fallback: facebook_title -> SEO title -> post title.
     *
     * @param int $post_id Post ID.
     * @return string
     */
    private function get_og_title( $post_id ) {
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
     * Get OG description for a singular post. Fallback: facebook_description -> SEO desc -> excerpt.
     *
     * The excerpt of a password protected post is never used.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string
     */
    private function get_og_description( $post_id ) {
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
     * Per-request memoisation cache for `get_og_image()`.
     *
     * @var array<int, array{url:string,width:string,height:string,alt:string}>
     */
    private static $og_image_cache = array();

    /**
     * Open Graph image tags (URL, dimensions and alt text) for a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<string, string> og:image, and og:image:width, og:image:height and og:image:alt when known.
     */
    private function get_og_image_tags( int $post_id ): array {
        $image_data = $this->get_og_image( $post_id );
        if ( empty( $image_data['url'] ) ) {
            return array();
        }

        $tags = array( 'og:image' => $image_data['url'] );
        if ( ! empty( $image_data['width'] ) ) {
            $tags['og:image:width'] = $image_data['width'];
        }
        if ( ! empty( $image_data['height'] ) ) {
            $tags['og:image:height'] = $image_data['height'];
        }
        if ( '' !== $image_data['alt'] ) {
            $tags['og:image:alt'] = $image_data['alt'];
        }
        return $tags;
    }

    /**
     * Get OG image for a singular post with dimensions.
     * Fallback: facebook_image -> featured image -> Web Story poster -> knowledge base
     * article content image and category image -> default image -> site icon.
     * Keep the post-image part of this order in step with SocialImageSource::og_image_url().
     * Alt text is known only for a Media Library image.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array{url: string, width: string, height: string, alt: string}
     */
    private function get_og_image( $post_id ) {
        $post_id = (int) $post_id;
        if ( isset( self::$og_image_cache[ $post_id ] ) ) {
            return self::$og_image_cache[ $post_id ];
        }

        $result = array(
            'url'    => '',
            'width'  => '',
            'height' => '',
            'alt'    => '',
        );

        // 1. Facebook-specific image.
        $fb_image    = get_post_meta( $post_id, '_statute_seo_facebook_image', true );
        $fb_image_id = get_post_meta( $post_id, '_statute_seo_facebook_image_id', true );

        if ( is_string( $fb_image ) && '' !== $fb_image ) {
            $result['url'] = $fb_image;
            if ( $fb_image_id ) {
                $this->set_image_dimensions( $result, (int) $fb_image_id );
                $result['alt'] = SocialImageSource::attachment_alt( (int) $fb_image_id );
            }
            self::$og_image_cache[ $post_id ] = $result;
            return $result;
        }

        // 2. Featured image.
        $thumbnail_id = get_post_thumbnail_id( $post_id );
        if ( $thumbnail_id ) {
            $image_url = wp_get_attachment_url( $thumbnail_id );
            if ( $image_url ) {
                $result['url'] = $image_url;
                $this->set_image_dimensions( $result, (int) $thumbnail_id );
                $result['alt']                    = SocialImageSource::attachment_alt( (int) $thumbnail_id );
                self::$og_image_cache[ $post_id ] = $result;
                return $result;
            }
        }

        // Web Story poster image.
        if ( WebStories::is_web_story_post( $post_id ) ) {
            $image_url = WebStories::get_poster_url( $post_id );
            if ( $image_url ) {
                $result['url']                    = $image_url;
                self::$og_image_cache[ $post_id ] = $result;
                return $result;
            }
        }

        // Knowledge base article: first content image, then category image.
        if ( LicensioKbSocial::is_article( $post_id ) ) {
            $image_url = LicensioKbSocial::image_url( $post_id );
            if ( '' !== $image_url ) {
                $result['url']                    = $image_url;
                self::$og_image_cache[ $post_id ] = $result;
                return $result;
            }
        }

        // 3. Default image from Settings > Social.
        $default = $this->get_default_image_url();
        if ( '' !== $default ) {
            $result['url']                    = $default;
            self::$og_image_cache[ $post_id ] = $result;
            return $result;
        }

        // 4. Site icon.
        $site_icon_id = get_option( 'site_icon' );
        if ( $site_icon_id ) {
            $icon_url = wp_get_attachment_url( $site_icon_id );
            if ( $icon_url ) {
                $result['url'] = $icon_url;
                $this->set_image_dimensions( $result, (int) $site_icon_id );
                $result['alt']                    = SocialImageSource::attachment_alt( (int) $site_icon_id );
                self::$og_image_cache[ $post_id ] = $result;
                return $result;
            }
        }

        self::$og_image_cache[ $post_id ] = $result;
        return $result;
    }

    /**
     * Get the default Open Graph image set in Settings > Social.
     *
     * @since 1.0.0
     *
     * @return string Image URL, or an empty string.
     */
    private function get_default_image_url() {
        return SocialImageSource::default_og_image_url();
    }

    /**
     * Set image dimensions from attachment metadata.
     *
     * @param array $result Result array passed by reference.
     * @param int   $attachment_id Attachment ID.
     * @return void
     */
    private function set_image_dimensions( &$result, $attachment_id ) {
        $meta = wp_get_attachment_metadata( $attachment_id );
        if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
            $result['width']  = (string) $meta['width'];
            $result['height'] = (string) $meta['height'];
        }
    }

    /**
     * Get canonical URL for a post.
     *
     * @param int $post_id Post ID.
     * @return string
     */
    private function get_canonical_url( $post_id ) {
        $canonical = get_post_meta( $post_id, '_statute_seo_canonical_url', true );
        if ( is_string( $canonical ) && '' !== $canonical ) {
            return $canonical;
        }

        $url = wp_get_canonical_url( $post_id );
        return is_string( $url ) ? $url : get_permalink( $post_id );
    }

    /**
     * Get OG title for a term. Fallback: facebook_title -> SEO title -> term name.
     *
     * @since 1.0.0
     *
     * @param WP_Term $term Term object.
     *
     * @return string
     */
    private function get_term_og_title( $term ) {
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
     * Get OG description for a term. Fallback: facebook_description -> SEO desc -> term description.
     *
     * @since 1.0.0
     *
     * @param WP_Term $term Term object.
     *
     * @return string
     */
    private function get_term_og_description( $term ) {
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
