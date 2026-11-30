<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;
use StatuteSeo\Frontend\WebStories;
use StatuteSeo\Frontend\LicensioKb;
use StatuteSeo\Frontend\RichSnippet;
use StatuteSeo\Utils\TitleTemplate;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * JSON-LD structured data output in wp_head.
 *
 * @since 1.0.0
 */
class SchemaOutput {

    /**
     * Register WordPress hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks() {
        add_action( 'statute_seo_head', array( $this, 'output_schema' ), 10 );
    }

    /**
     * Output JSON-LD structured data.
     *
     * The graph is built and encoded before anything is printed, and an error
     * while building it drops the JSON-LD block instead of the rest of the page.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function output_schema() {
        echo HeadOutputGuard::capture( array( $this, 'render_schema' ), 'schema' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_schema() prints JSON encoded with JSON_HEX_TAG | JSON_HEX_AMP; the guard only collects it.
    }

    /**
     * Print the JSON-LD script block.
     *
     * Prints nothing when the graph is empty or cannot be encoded.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function render_schema() {
        $graph = $this->build_graph();

        if ( empty( $graph ) ) {
            return;
        }

        $schema = array(
            '@context' => 'https://schema.org',
            '@graph'   => $graph,
        );

        $json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP );

        if ( ! $json ) {
            return;
        }

        echo "\n<!-- Statute SEO: JSON-LD Schema -->\n";
        printf(
            '<script type="application/ld+json">%s</script>' . "\n",
            $json // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD payload is already safely encoded with JSON_HEX_TAG | JSON_HEX_AMP, which escape <, >, and & — the canonical way to embed JSON-LD in <script type="application/ld+json">.
        );
    }

    /**
     * Build the @graph array of schema entities.
     *
     * WebSite, the Organization or Person publisher, WebPage, BreadcrumbList and
     * Article for posts are core output, plus CollectionPage on knowledge base
     * category, tag and archive pages. The Rich Snippet module adds the per-post
     * schema type choice and the complex types through the graph filter.
     * Reads the main query, so {@see SchemaPreview} points it at a post to
     * build that post's graph outside the front end.
     *
     * @since 1.0.0
     *
     * @return array
     */
    public function build_graph() {
        $graph = array();

        // WebSite schema on all pages.
        $graph[] = $this->get_website_schema();

        // Organization or Person.
        $entity = $this->get_publisher_schema();
        if ( ! empty( $entity ) ) {
            $graph[] = $entity;
        }

        if ( is_singular() ) {
            $graph[] = $this->get_webpage_schema();

            $post    = get_queried_object();
            $post_id = $post instanceof WP_Post ? $post->ID : 0;

            if ( $post instanceof WP_Post && $post_id && WebStories::is_web_story_post( $post_id ) ) {
                // Stories follow the Web Stories switch alone, since the module
                // turns off the Article markup Web Stories prints itself.
                if ( Settings::get( 'web_stories', 'enable_schema', true ) ) {
                    $graph[] = $this->get_article_schema( $post );
                }
            } elseif ( $post instanceof WP_Post && $post_id && LicensioKb::POST_TYPE === $post->post_type && LicensioKb::is_schema_article( $post_id ) ) {
                // Knowledge base articles take the Licensio KB module's article type
                // (TechArticle by default) even with the Rich Snippet module off.
                $schema_type = RichSnippet::get_schema_type( $post_id );
                if ( RichSnippet::is_article_type( $schema_type ) ) {
                    $graph[] = $this->get_article_schema( $post, $schema_type );
                }
            } elseif ( $post instanceof WP_Post && $post_id ) {
                // Article schema for posts is core output. The Rich Snippet module only
                // adds the per-post type choice, so without it the resolver gives posts
                // the plain Article and other post types none.
                $schema_type = RichSnippet::get_schema_type( $post_id );

                // Complex types (Recipe, HowTo, FAQ, etc.) are handled by RichSnippet via filter.
                // Article variants override the default Article @type.
                // 'none' skips Article schema entirely.
                if ( RichSnippet::is_article_type( $schema_type ) ) {
                    $graph[] = $this->get_article_schema( $post, $schema_type );
                } elseif ( 'post' === $post->post_type && 'none' === $schema_type ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedElseif -- Intentional no-op: user explicitly chose "none" to suppress Article schema.
                    // Intentionally empty.
                } elseif ( self::prints_article_beside_complex_type( $post ) ) {
                    $graph[] = $this->get_article_schema( $post );
                }
            }
        } elseif ( ( LicensioKb::is_kb_taxonomy() || LicensioKb::is_kb_archive() ) && Settings::get( 'licensio_kb', 'enable_schema', true ) ) {
            $collection = LicensioKbCollection::get_schema();
            if ( ! empty( $collection ) ) {
                $graph[] = $collection;
            }
        }

        // BreadcrumbList on all pages.
        $breadcrumbs = $this->get_breadcrumb_schema();
        if ( ! empty( $breadcrumbs ) ) {
            $graph[] = $breadcrumbs;
        }

        return (array) apply_filters( 'statute_seo_schema_graph', $graph );
    }

    /**
     * Whether the front end prints a plain Article next to a complex type picked on the post.
     *
     * A complex type (Recipe, Course and the like) comes from RichSnippet
     * through the graph filter. Next to it, web stories keep the Article
     * their schema switch prints and posts keep the core Article, while
     * knowledge base articles and other post types print the complex type
     * alone. The drawer's JSON-LD preview reads this to show what is printed.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post object.
     *
     * @return bool True when a plain Article is printed next to a complex type.
     */
    public static function prints_article_beside_complex_type( WP_Post $post ): bool {
        if ( WebStories::is_web_story_post( $post->ID ) ) {
            return (bool) Settings::get( 'web_stories', 'enable_schema', true );
        }

        return 'post' === $post->post_type;
    }

    /**
     * Get WebSite schema.
     *
     * @since 1.0.0
     *
     * @return array
     */
    private function get_website_schema() {
        // No SearchAction: Google retired the sitelinks search box it powered.
        return array(
            '@type' => 'WebSite',
            '@id'   => home_url( '/#website' ),
            'name'  => self::get_site_name(),
            'url'   => home_url( '/' ),
        );
    }

    /**
     * The site name the WebSite and publisher nodes carry.
     *
     * The Website name setting, or the site title when it is empty.
     *
     * @since 1.0.0
     *
     * @return string Plain-text site name.
     */
    public static function get_site_name(): string {
        $name = Settings::get( 'titles', 'website_name', '' );
        if ( ! is_string( $name ) || '' === $name ) {
            $name = get_bloginfo( 'name' );
        }

        return self::plain_text( $name );
    }

    /**
     * The `@id` of the site's Organization or Person node.
     *
     * @since 1.0.0
     *
     * @return string The node `@id`, or an empty string when no knowledge graph type is set.
     */
    public static function get_publisher_id(): string {
        $type = Settings::get( 'titles', 'knowledgegraph_type', '' );

        if ( ! is_string( $type ) || '' === $type ) {
            return '';
        }

        return home_url( '/#' . strtolower( $type ) );
    }

    /**
     * Get Organization or Person schema based on settings.
     *
     * The Facebook page and the X profile from Settings > Social are listed
     * in sameAs.
     *
     * @since 1.0.0
     *
     * @return array
     */
    private function get_publisher_schema() {
        $type = Settings::get( 'titles', 'knowledgegraph_type', '' );

        if ( ! is_string( $type ) || '' === $type ) {
            return array();
        }

        $schema = array(
            '@type' => ucfirst( $type ),
            '@id'   => self::get_publisher_id(),
            'name'  => self::get_site_name(),
            'url'   => home_url( '/' ),
        );

        // Add site icon as logo for Organization.
        if ( 'organization' === strtolower( $type ) ) {
            $site_icon_id = get_option( 'site_icon' );
            if ( $site_icon_id ) {
                $icon_url = wp_get_attachment_url( $site_icon_id );
                if ( $icon_url ) {
                    $schema['logo'] = array(
                        '@type' => 'ImageObject',
                        'url'   => $icon_url,
                    );
                }
            }
        }

        // Social profiles from Settings > Social.
        $same_as  = array();
        $facebook = SocialProfiles::facebook_url();
        if ( '' !== $facebook ) {
            $same_as[] = $facebook;
        }
        $twitter = SocialProfiles::twitter_handle();
        if ( '' !== $twitter ) {
            $same_as[] = 'https://x.com/' . $twitter;
        }
        if ( ! empty( $same_as ) ) {
            $schema['sameAs'] = $same_as;
        }

        return $schema;
    }

    /**
     * Get WebPage schema for singular pages.
     *
     * Template variables in a custom SEO title and meta description are
     * resolved the way the title and description tags resolve them.
     *
     * @since 1.0.0
     *
     * @return array
     */
    private function get_webpage_schema() {
        $post_id = get_queried_object_id();
        $post    = get_post( $post_id );

        $name = get_post_meta( $post_id, '_statute_seo_title', true );
        if ( is_string( $name ) && '' !== $name ) {
            $name = TitleTemplate::resolve_title_template( $name, $post );
        } else {
            $name = get_the_title( $post_id );
        }

        $description = get_post_meta( $post_id, '_statute_seo_meta_description', true );
        if ( is_string( $description ) && '' !== $description ) {
            $description = TitleTemplate::resolve_description_template( $description, $post );
        } else {
            $description = $post ? wp_strip_all_tags( ProtectedPost::excerpt( $post ) ) : '';
        }

        $canonical = self::get_post_canonical( $post_id );

        // BuddyPress overrides.
        if ( function_exists( 'is_buddypress' ) && is_buddypress() ) {
            if ( bp_is_user() ) {
                $user_id     = bp_displayed_user_id();
                $name        = bp_get_displayed_user_fullname();
                $canonical   = bp_core_get_user_domain( $user_id );
                $description = sprintf(
                    /* translators: 1: BuddyPress user full name, 2: site name. */
                    __( 'View %1$s profile on %2$s.', 'statute-seo' ),
                    $name,
                    get_bloginfo( 'name' )
                );
            } elseif ( bp_is_group() && ! bp_is_groups_directory() ) {
                $group = groups_get_current_group();
                if ( $group ) {
                    $name        = $group->name;
                    $description = $group->description;
                    $canonical   = bp_get_group_permalink( $group );
                }
            }
        }

        return array(
            '@type'         => 'WebPage',
            '@id'           => $canonical . '#webpage',
            'name'          => self::plain_text( $name ),
            'description'   => self::plain_text( $description ),
            'url'           => $canonical,
            'datePublished' => get_the_date( 'c', $post_id ),
            'dateModified'  => get_the_modified_date( 'c', $post_id ),
            'isPartOf'      => array(
                '@id' => home_url( '/#website' ),
            ),
        );
    }

    /**
     * Get Article/BlogPosting schema for single posts.
     *
     * Template variables in a custom SEO title and meta description are
     * resolved the way the title and description tags resolve them.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post object.
     * @param string  $type Optional override for the schema `@type` (e.g. `BlogPosting`, `NewsArticle`).
     *
     * @return array
     */
    private function get_article_schema( $post, $type = '' ) {
        $headline = get_post_meta( $post->ID, '_statute_seo_title', true );
        if ( is_string( $headline ) && '' !== $headline ) {
            $headline = TitleTemplate::resolve_title_template( $headline, $post );
        } else {
            $headline = get_the_title( $post->ID );
        }

        $description = get_post_meta( $post->ID, '_statute_seo_meta_description', true );
        if ( is_string( $description ) && '' !== $description ) {
            $description = TitleTemplate::resolve_description_template( $description, $post );
        } else {
            $description = wp_strip_all_tags( ProtectedPost::excerpt( $post ) );
        }

        $canonical = self::get_post_canonical( $post->ID );

        $schema = array(
            '@type'         => '' !== $type ? $type : 'Article',
            '@id'           => self::get_article_id( $post->ID ),
            'headline'      => self::plain_text( $headline ),
            'description'   => self::plain_text( $description ),
            'datePublished' => get_the_date( 'c', $post->ID ),
            'dateModified'  => get_the_modified_date( 'c', $post->ID ),
            'isPartOf'      => array(
                '@id' => $canonical . '#webpage',
            ),
            'author'        => array(
                '@type' => 'Person',
                'name'  => self::plain_text( get_the_author_meta( 'display_name', $post->post_author ) ),
                'url'   => get_author_posts_url( $post->post_author ),
            ),
        );

        // Image.
        $thumbnail_id = get_post_thumbnail_id( $post->ID );
        $image_url    = '';
        if ( $thumbnail_id ) {
            $image_url = wp_get_attachment_url( $thumbnail_id );
        } elseif ( WebStories::is_web_story_post( $post->ID ) ) {
            $image_url = WebStories::get_poster_url( $post->ID );
        }

        if ( $image_url ) {
            $image_schema = array(
                '@type' => 'ImageObject',
                'url'   => $image_url,
            );
            if ( $thumbnail_id ) {
                $meta = wp_get_attachment_metadata( $thumbnail_id );
                if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
                    $image_schema['width']  = $meta['width'];
                    $image_schema['height'] = $meta['height'];
                }
            }
            $schema['image'] = $image_schema;
        }

        // Publisher.
        $publisher_id = self::get_publisher_id();
        if ( '' !== $publisher_id ) {
            $schema['publisher'] = array(
                '@id' => $publisher_id,
            );
        }

        return $schema;
    }

    /**
     * The trail the BreadcrumbList lists on this request.
     *
     * Empty when the Breadcrumbs setting is off, so the schema never describes
     * a trail the site does not show, and when the trail has only the home
     * item. Statute SEO prints a BreadcrumbList exactly when this is not empty.
     *
     * @since 1.0.0
     *
     * @return array<int, array{name: string, url: string}> Trail items, or an empty array.
     */
    public static function get_breadcrumb_trail(): array {
        if ( ! Settings::get( 'general', 'breadcrumbs', true ) ) {
            return array();
        }

        $items = Breadcrumbs::build_items();

        return count( $items ) < 2 ? array() : $items;
    }

    /**
     * Get BreadcrumbList schema. Delegates trail building to Breadcrumbs class.
     *
     * @since 1.0.0
     *
     * @return array BreadcrumbList entity, or an empty array.
     */
    private function get_breadcrumb_schema() {
        $items = self::get_breadcrumb_trail();

        if ( empty( $items ) ) {
            return array();
        }

        $list_items = array();
        foreach ( $items as $position => $item ) {
            $list_items[] = array(
                '@type'    => 'ListItem',
                'position' => $position + 1,
                'name'     => self::plain_text( $item['name'] ),
                'item'     => $item['url'],
            );
        }

        // A search trail ends at the search crumb, whose URL names the search
        // page; the request path would name the home page or the searched
        // archive. A search the trail does not show keeps the request path.
        $last     = end( $items );
        $page_url = is_search() && Breadcrumbs::get_search_url() === $last['url'] ? $last['url'] : $this->get_current_url();

        return array(
            '@type'           => 'BreadcrumbList',
            '@id'             => $page_url . '#breadcrumb',
            'itemListElement' => $list_items,
        );
    }

    /**
     * Get the canonical URL a post's structured data names.
     *
     * The post's custom canonical URL wins, then the core canonical URL, then
     * the permalink.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string Canonical URL.
     */
    public static function get_post_canonical( $post_id ) {
        $canonical = get_post_meta( $post_id, '_statute_seo_canonical_url', true );
        if ( is_string( $canonical ) && '' !== $canonical ) {
            return $canonical;
        }

        $canonical = wp_get_canonical_url( $post_id );

        return is_string( $canonical ) ? $canonical : (string) get_permalink( $post_id );
    }

    /**
     * Get the @id of a post's article entity.
     *
     * Shared by the article entity and the collections that reference it, so
     * both name the same node.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string Article @id.
     */
    public static function get_article_id( $post_id ) {
        return self::get_post_canonical( $post_id ) . '#article';
    }

    /**
     * Decode HTML entities in a WordPress-derived string for JSON-LD.
     *
     * WordPress stores the site name, post titles and display names HTML-escaped,
     * and get_the_title() adds texturized entities such as &#8217;. JSON-LD is not
     * HTML, so the graph must carry the plain text; wp_json_encode() with
     * JSON_HEX_TAG and JSON_HEX_AMP keeps the decoded text safe inside the script tag.
     *
     * @since 1.0.0
     *
     * @param mixed $value String that may contain HTML entities.
     *
     * @return string Decoded plain text.
     */
    public static function plain_text( $value ) {
        return html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' );
    }

    /**
     * Get the current page URL.
     *
     * @return string
     */
    private function get_current_url() {
        if ( is_singular() ) {
            return get_permalink( get_queried_object_id() );
        }

        global $wp;
        return home_url( $wp->request ? trailingslashit( $wp->request ) : '/' );
    }
}
