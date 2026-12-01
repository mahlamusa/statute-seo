<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Meta\PrimaryTerm;
use StatuteSeo\Settings;
use WP_Post;
use WP_Post_Type;
use WP_Term;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Breadcrumb trail generator: shortcode, template function, and structured data coordination.
 *
 * @since 1.0.0
 */
class Breadcrumbs {

    /**
     * Trail items of the current request, or null before they are built.
     *
     * @since 1.0.0
     *
     * @var array<int, array{name: string, url: string}>|null
     */
    private static ?array $items = null;

    /**
     * Register WordPress hooks.
     *
     * @return void
     */
    public function register_hooks() {
        add_shortcode( 'statute_seo_breadcrumbs', array( $this, 'shortcode' ) );
    }

    /**
     * Shortcode handler for [statute_seo_breadcrumbs].
     *
     * @return string HTML output.
     */
    public function shortcode() {
        if ( ! Settings::get( 'general', 'breadcrumbs', true ) ) {
            return '';
        }

        return $this->render();
    }

    /**
     * Render the breadcrumb trail HTML.
     *
     * @param bool $print_output Whether to echo or return. Default false (return).
     *
     * @return string HTML output.
     */
    public function render( $print_output = false ) {
        if ( ! Settings::get( 'general', 'breadcrumbs', true ) ) {
            return '';
        }

        $items = self::build_items();

        if ( count( $items ) < 2 ) {
            return '';
        }

        $separator = Settings::get( 'general', 'breadcrumbs_separator', '-' );
        if ( ! is_string( $separator ) || '' === $separator ) {
            $separator = '-';
        }

        $separator_html = ' <span class="statute-seo-breadcrumbs-separator">' . esc_html( $separator ) . '</span> ';

        $parts = array();
        $last  = count( $items ) - 1;
        foreach ( $items as $i => $item ) {
            if ( $i === $last ) {
                $parts[] = '<span class="statute-seo-breadcrumbs-current">' . esc_html( $item['name'] ) . '</span>';
            } else {
                $parts[] = '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['name'] ) . '</a>';
            }
        }

        $html = '<nav class="statute-seo-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumbs', 'statute-seo' ) . '">'
            . implode( $separator_html, $parts )
            . '</nav>';

        if ( $print_output ) {
            echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
        }

        return $html;
    }

    /**
     * Build the breadcrumb trail items array.
     *
     * Each item is [ 'name' => string, 'url' => string ].
     *
     * Memoised per request: callers (`OpenGraphOutput`, `SchemaOutput`, the
     * shortcode, the public render method) hit this multiple times per page.
     * {@see self::reset()} forgets the trail when the queried object changes.
     *
     * Posts use their primary category and other post types their primary
     * term, when one is chosen. Pages and other hierarchical post types list
     * their parent posts. Knowledge base categories and tags sit under the
     * knowledge base archive. A post type archive shown by a page, such as
     * the WooCommerce shop, is named after that page.
     *
     * @since 1.0.0
     *
     * @return array<int, array{name: string, url: string}> Trail items.
     */
    public static function build_items() {
        if ( null !== self::$items ) {
            return self::$items;
        }

        $items = array();

        // Home item.
        $home_url = Settings::get( 'general', 'breadcrumbs_home', '' );
        if ( ! is_string( $home_url ) || '' === $home_url ) {
            $home_url = home_url( '/' );
        }
        $home_label = Settings::get( 'general', 'breadcrumbs_home_label', '' );
        if ( ! is_string( $home_label ) || '' === $home_label ) {
            $home_label = __( 'Home', 'statute-seo' );
        }

        $items[] = array(
            'name' => $home_label,
            'url'  => $home_url,
        );

        if ( is_front_page() ) {
            // Only Home on the front page — no trail needed.
            self::$items = $items;
            return $items;
        }

        if ( is_singular() ) {
            $post_id = get_queried_object_id();
            $post    = get_queried_object();

            if ( $post instanceof WP_Post ) {
                $post_type = $post->post_type;

                if ( 'post' === $post_type ) {
                    // Home > Category > Post.
                    $categories = get_the_category( $post_id );
                    if ( ! empty( $categories ) ) {
                        $primary = PrimaryTerm::pick( $categories, $post_id, 'category' );
                        // Walk parent categories.
                        $ancestors = get_ancestors( $primary->term_id, 'category', 'taxonomy' );
                        $ancestors = array_reverse( $ancestors );
                        foreach ( $ancestors as $ancestor_id ) {
                            $ancestor = get_term( $ancestor_id, 'category' );
                            if ( $ancestor instanceof WP_Term ) {
                                $items[] = array(
                                    'name' => self::get_term_breadcrumb_name( $ancestor ),
                                    'url'  => get_term_link( $ancestor ),
                                );
                            }
                        }
                        $items[] = array(
                            'name' => self::get_term_breadcrumb_name( $primary ),
                            'url'  => get_term_link( $primary ),
                        );
                    }
                } elseif ( 'page' === $post_type ) {
                    // Home > Parent Page(s) > Page.
                    $items = self::add_parent_posts( $items, $post );
                } else {
                    // CPT: Home > CPT Archive > Post.
                    $post_type_obj = get_post_type_object( $post_type );
                    if ( $post_type_obj && $post_type_obj->has_archive ) {
                        $items[] = array(
                            'name' => $post_type_obj->labels->name,
                            'url'  => get_post_type_archive_link( $post_type ),
                        );
                    }

                    // Check for primary taxonomy.
                    $taxonomies = get_object_taxonomies( $post_type, 'objects' );
                    foreach ( $taxonomies as $tax ) {
                        if ( ! $tax->hierarchical || ! $tax->public ) {
                            continue;
                        }
                        $terms = get_the_terms( $post_id, $tax->name );
                        if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
                            $primary   = PrimaryTerm::pick( $terms, $post_id, $tax->name );
                            $ancestors = get_ancestors( $primary->term_id, $tax->name, 'taxonomy' );
                            $ancestors = array_reverse( $ancestors );
                            foreach ( $ancestors as $ancestor_id ) {
                                $ancestor = get_term( $ancestor_id, $tax->name );
                                if ( $ancestor instanceof WP_Term ) {
                                    $items[] = array(
                                        'name' => self::get_term_breadcrumb_name( $ancestor ),
                                        'url'  => get_term_link( $ancestor ),
                                    );
                                }
                            }
                            $items[] = array(
                                'name' => self::get_term_breadcrumb_name( $primary ),
                                'url'  => get_term_link( $primary ),
                            );
                            break; // Only use the first hierarchical taxonomy.
                        }
                    }

                    // Hierarchical post types: parent posts before the current one.
                    if ( is_post_type_hierarchical( $post_type ) ) {
                        $items = self::add_parent_posts( $items, $post );
                    }
                }

                // Current post/page.
                $items[] = array(
                    'name' => self::get_post_breadcrumb_name( $post_id ),
                    'url'  => get_permalink( $post_id ),
                );
            }
        } elseif ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();
            if ( $term instanceof WP_Term ) {
                // Knowledge base terms sit under the knowledge base archive.
                $kb_archive = LicensioKb::is_kb_taxonomy() ? get_post_type_object( LicensioKb::POST_TYPE ) : null;
                if ( $kb_archive && $kb_archive->has_archive ) {
                    $items[] = array(
                        'name' => $kb_archive->labels->name,
                        'url'  => get_post_type_archive_link( LicensioKb::POST_TYPE ),
                    );
                }

                // Parent terms.
                $ancestors = get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' );
                $ancestors = array_reverse( $ancestors );
                foreach ( $ancestors as $ancestor_id ) {
                    $ancestor = get_term( $ancestor_id, $term->taxonomy );
                    if ( $ancestor instanceof WP_Term ) {
                        $url     = get_term_link( $ancestor );
                        $items[] = array(
                            'name' => self::get_term_breadcrumb_name( $ancestor ),
                            'url'  => is_string( $url ) ? $url : '',
                        );
                    }
                }

                $url     = get_term_link( $term );
                $items[] = array(
                    'name' => self::get_term_breadcrumb_name( $term ),
                    'url'  => is_string( $url ) ? $url : '',
                );
            }
        } elseif ( is_post_type_archive() ) {
            $post_type_obj = get_queried_object();
            if ( $post_type_obj instanceof WP_Post_Type ) {
                $items[] = array(
                    'name' => $post_type_obj->labels->name,
                    'url'  => get_post_type_archive_link( $post_type_obj->name ),
                );
            } elseif ( $post_type_obj instanceof WP_Post ) {
                // A page standing in for the archive, such as the WooCommerce shop.
                $items[] = array(
                    'name' => self::get_post_breadcrumb_name( $post_type_obj->ID ),
                    'url'  => get_permalink( $post_type_obj->ID ),
                );
            }

            // A search scoped to the archive is also a post type archive, so it
            // ends with the search crumb after the archive crumb.
            if ( is_search() ) {
                $items[] = self::get_search_item();
            }
        } elseif ( is_author() ) {
            $author = get_queried_object();
            if ( $author instanceof WP_User ) {
                $items[] = array(
                    'name' => $author->display_name,
                    'url'  => get_author_posts_url( $author->ID ),
                );
            }
        } elseif ( is_search() ) {
            $items[] = self::get_search_item();
        } elseif ( is_404() ) {
            $items[] = array(
                'name' => __( 'Not Found', 'statute-seo' ),
                'url'  => '',
            );
        } elseif ( is_date() ) {
            $items[] = array(
                'name' => get_the_date(),
                'url'  => '',
            );
        }

        /**
         * Filter the breadcrumb trail items.
         *
         * @param array $items Breadcrumb items, each with 'name' and 'url' keys.
         */
        $items = apply_filters( 'statute_seo_breadcrumbs_items', $items );

        self::$items = $items;
        return $items;
    }

    /**
     * Forget the trail built for this request.
     *
     * For code that points the main query at another post within one
     * request, such as the schema preview, so the next trail is built for
     * that post.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function reset(): void {
        self::$items = null;
    }

    /**
     * Get the URL of the current search results page.
     *
     * A search scoped to a post type archive keeps its post type, so it never
     * shares its URL with the site-wide search for the same term.
     *
     * @since 1.0.0
     *
     * @return string Search results URL.
     */
    public static function get_search_url(): string {
        $link          = get_search_link();
        $post_type_obj = is_post_type_archive() ? get_queried_object() : null;

        return $post_type_obj instanceof WP_Post_Type ? add_query_arg( 'post_type', $post_type_obj->name, $link ) : $link;
    }

    /**
     * Get the trail item of the current search results page.
     *
     * @since 1.0.0
     *
     * @return array{name: string, url: string} Search trail item.
     */
    private static function get_search_item(): array {
        return array(
            'name' => sprintf(
                /* translators: %s: search query */
                __( 'Search: %s', 'statute-seo' ),
                get_search_query()
            ),
            'url'  => self::get_search_url(),
        );
    }

    /**
     * Add a post's parent posts to the trail, top-level parent first.
     *
     * @since 1.0.0
     *
     * @param array<int, array{name: string, url: string}> $items Trail so far.
     * @param WP_Post                                      $post  Post whose parents to add.
     *
     * @return array<int, array{name: string, url: string}> Trail with the parent posts added.
     */
    private static function add_parent_posts( array $items, WP_Post $post ): array {
        if ( ! $post->post_parent ) {
            return $items;
        }

        foreach ( array_reverse( get_post_ancestors( $post->ID ) ) as $ancestor_id ) {
            $items[] = array(
                'name' => self::get_post_breadcrumb_name( $ancestor_id ),
                'url'  => get_permalink( $ancestor_id ),
            );
        }

        return $items;
    }

    /**
     * Get the breadcrumb display name for a post, using custom meta if set.
     *
     * @param int $post_id Post ID.
     * @return string
     */
    private static function get_post_breadcrumb_name( $post_id ) {
        $name = get_post_meta( $post_id, '_statute_seo_breadcrumb_title', true );
        if ( is_string( $name ) && '' !== $name ) {
            return $name;
        }
        return get_the_title( $post_id );
    }

    /**
     * Get the breadcrumb display name for a term, using custom meta if set.
     *
     * @since 1.0.0
     *
     * @param WP_Term $term Term object.
     *
     * @return string
     */
    public static function get_term_breadcrumb_name( $term ) {
        $name = get_term_meta( $term->term_id, '_statute_seo_breadcrumb_title', true );
        if ( is_string( $name ) && '' !== $name ) {
            return $name;
        }
        return $term->name;
    }
}
