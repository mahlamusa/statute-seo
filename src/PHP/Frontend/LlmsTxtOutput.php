<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Meta\RobotsDirectives;
use StatuteSeo\Settings;
use StatuteSeo\Utils\ExcludedIds;
use StatuteSeo\Utils\SiteRoot;
use StatuteSeo\Utils\TitleTemplate;
use WP_Post;
use WP_Query;

/**
 * Generates and serves /llms.txt and /llms-full.txt per the llms.txt specification.
 *
 * @since 1.0.0
 */
class LlmsTxtOutput {

    /**
     * Transient key for llms.txt cache.
     *
     * @var string
     */
    const CACHE_KEY = 'statute_seo_llms_txt';

    /**
     * Transient key for llms-full.txt cache.
     *
     * @var string
     */
    const CACHE_KEY_FULL = 'statute_seo_llms_full_txt';

    /**
     * Cache TTL in seconds (12 hours).
     *
     * @var int
     */
    const CACHE_TTL = 43200;

    /**
     * Whether cache has already been invalidated in this request.
     *
     * @var bool
     */
    private static $invalidated = false;

    /**
     * Whether the /llms.txt resource is currently being served.
     *
     * True when the user has the LLM feature enabled (we generate it
     * virtually via rewrite), or when a physical `llms.txt` sits at the
     * site root and would shadow the virtual handler anyway. The site root
     * is the folder the home URL serves, not ABSPATH when WordPress lives
     * in a subdirectory. Consumers use this to decide whether advertising
     * the URL in robots.txt is meaningful.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public static function is_available(): bool {
        if ( (bool) Settings::get( 'llms_txt', 'enabled', true ) ) {
            return true;
        }
        return file_exists( SiteRoot::path() . 'llms.txt' );
    }

    /**
     * Canonical site-facing URL for the llms.txt resource.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public static function get_llms_url(): string {
        return home_url( '/llms.txt' );
    }

    /**
     * Register all hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'init', array( $this, 'add_rewrite_rules' ) );
        add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
        add_action( 'template_redirect', array( $this, 'handle_request' ) );
        add_filter( 'redirect_canonical', array( $this, 'disable_canonical_redirect' ) );
        add_filter( 'robots_txt', array( $this, 'add_llms_txt_to_robots' ), 11, 2 );

        // Cache invalidation: edits to a published post in an included post type
        // bust the cache (so title/description changes show up promptly). Other
        // saves (drafts, excluded post types) are ignored — the 12-hour TTL
        // handles drift.
        add_action( 'save_post', array( $this, 'maybe_invalidate_on_save' ), 10, 2 );
        add_action( 'delete_post', array( $this, 'invalidate_cache' ) );

        // Robots meta written outside save_post (drawer, REST, bulk edits and
        // importers) can add or drop a noindex post.
        foreach ( array( 'added', 'updated', 'deleted' ) as $verb ) {
            add_action( "{$verb}_post_meta", array( $this, 'on_meta_change' ), 10, 3 );
        }
    }

    /**
     * Invalidate when a post robots meta is added, updated or deleted.
     *
     * The deleted action passes a list of meta IDs as the first argument,
     * which is not used.
     *
     * @since 1.0.0
     *
     * @param int|array<int, int> $meta_id   Meta ID, or list of meta IDs on delete.
     * @param int                 $object_id Post ID.
     * @param string              $meta_key  Meta key that changed.
     *
     * @return void
     */
    public function on_meta_change( $meta_id, $object_id, $meta_key ): void {
        unset( $meta_id, $object_id );
        if ( RobotsDirectives::META_KEY === $meta_key ) {
            $this->invalidate_cache();
        }
    }

    /**
     * Invalidate the cache only when a relevant published post is saved.
     *
     * Skips revisions, autosaves, drafts, and post types not selected in the
     * `llms_txt.post_types` setting.
     *
     * @param int   $post_id The post ID.
     * @param mixed $post   The WP_Post object.
     *
     * @return void
     */
    public function maybe_invalidate_on_save( $post_id, $post ): void {
        if ( ! $post instanceof WP_Post ) {
            return;
        }
        if ( 'publish' !== $post->post_status ) {
            return;
        }
        if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
            return;
        }
        $post_types = Settings::get( 'llms_txt', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $post_types ) || ! in_array( $post->post_type, $post_types, true ) ) {
            return;
        }
        $this->invalidate_cache();
    }

    /**
     * Add rewrite rules for llms.txt endpoints.
     */
    public function add_rewrite_rules(): void {
        add_rewrite_rule( '^llms\.txt$', 'index.php?statute_seo_llms=1', 'top' );
        add_rewrite_rule( '^llms-full\.txt$', 'index.php?statute_seo_llms=full', 'top' );
    }

    /**
     * Register the custom query variable.
     *
     * @param array<string> $vars Existing query vars.
     * @return array<string> Modified query vars.
     */
    public function register_query_vars( array $vars ): array {
        $vars[] = 'statute_seo_llms';
        return $vars;
    }

    /**
     * Stop the canonical redirect for llms.txt and llms-full.txt requests.
     *
     * These requests parse as a home query, so core would append a trailing
     * slash and answer the llms.txt URL with a 301.
     *
     * @since 1.0.0
     *
     * @param string|false $redirect_url The URL core wants to redirect to.
     *
     * @return string|false False for llms.txt requests, the URL otherwise.
     */
    public function disable_canonical_redirect( $redirect_url ) {
        return get_query_var( 'statute_seo_llms' ) ? false : $redirect_url;
    }

    /**
     * Handle llms.txt requests on template_redirect.
     */
    public function handle_request(): void {
        $llms_var = get_query_var( 'statute_seo_llms' );
        if ( ! $llms_var ) {
            return;
        }

        $enabled = (bool) Settings::get( 'llms_txt', 'enabled', true );
        if ( ! $enabled ) {
            global $wp_query;
            $wp_query->set_404();
            status_header( 404 );
            return;
        }

        $is_full = ( 'full' === $llms_var );

        // Check if full version is enabled.
        if ( $is_full && ! (bool) Settings::get( 'llms_txt', 'include_full_txt', true ) ) {
            global $wp_query;
            $wp_query->set_404();
            status_header( 404 );
            return;
        }

        $cache_key = $is_full ? self::CACHE_KEY_FULL : self::CACHE_KEY;
        $content   = get_transient( $cache_key );

        if ( false === $content ) {
            $content = $this->generate_llms_txt( $is_full );
            set_transient( $cache_key, $content, self::CACHE_TTL );
        }

        header( 'Content-Type: text/plain; charset=utf-8' );
        header( 'Cache-Control: public, max-age=43200' );
        echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text output
        exit;
    }

    /**
     * Generate llms.txt content.
     *
     * @param bool $full Whether to generate the full version with content.
     * @return string The generated llms.txt content.
     */
    public function generate_llms_txt( bool $full = false ): string {
        $lines = array();

        // H1: Site name.
        $lines[] = '# ' . get_bloginfo( 'name' );
        $lines[] = '';

        // Blockquote: custom about or site description.
        $custom_about = Settings::get( 'llms_txt', 'custom_about', '' );
        $about_text   = ! empty( $custom_about ) ? $custom_about : get_bloginfo( 'description' );
        if ( ! empty( $about_text ) ) {
            $lines[] = '> ' . $about_text;
            $lines[] = '';
        }

        // Build sections per post type.
        $sections = $this->get_sections( $full );
        foreach ( $sections as $section ) {
            $lines[] = '## ' . $section['heading'];
            $lines[] = '';
            foreach ( $section['entries'] as $entry ) {
                $lines[] = $entry;
            }
            $lines[] = '';
        }

        return implode( "\n", $lines );
    }

    /**
     * Get content sections organized by post type.
     *
     * @param bool $full Whether to include full content.
     * @return array<array{heading: string, entries: array<string>}> Sections with headings and entries.
     */
    private function get_sections( bool $full ): array {
        $post_types         = Settings::get( 'llms_txt', 'post_types', array( 'post', 'page' ) );
        $max_posts_per_type = (int) Settings::get( 'llms_txt', 'max_posts_per_type', 100 );
        $excluded_posts     = $this->get_excluded_post_ids();

        if ( ! is_array( $post_types ) ) {
            $post_types = array( 'post', 'page' );
        }

        $sections = array();

        foreach ( $post_types as $post_type ) {
            if ( ! post_type_exists( $post_type ) ) {
                continue;
            }

            $heading = $this->get_section_heading( $post_type );
            $entries = $this->get_entries_for_post_type( $post_type, $max_posts_per_type, $excluded_posts, $full );

            if ( empty( $entries ) ) {
                continue;
            }

            $sections[] = array(
                'heading' => $heading,
                'entries' => $entries,
            );
        }

        return $sections;
    }

    /**
     * Get the section heading for a post type.
     *
     * @param string $post_type Post type slug.
     * @return string Section heading.
     */
    private function get_section_heading( string $post_type ): string {
        // WooCommerce product gets "Products" label.
        if ( 'product' === $post_type && class_exists( 'WooCommerce' ) ) {
            return 'Products';
        }

        if ( 'post' === $post_type ) {
            return 'Blog Posts';
        }

        if ( 'page' === $post_type ) {
            return 'Pages';
        }

        $pt_object = get_post_type_object( $post_type );
        return $pt_object ? $pt_object->label : ucfirst( $post_type );
    }

    /**
     * Get formatted entries for a post type.
     *
     * Excluded posts are dropped in PHP after the query, which reads enough
     * extra rows to still fill the cap. A cap of 0 means the WordPress
     * posts per page setting, as WP_Query reads it; a negative cap means all
     * posts.
     *
     * @since 1.0.0
     *
     * @param string     $post_type      Post type slug.
     * @param int        $max_posts      Maximum number of posts; 0 for the posts per page setting, below 0 for all.
     * @param array<int> $excluded_posts Post IDs to exclude.
     * @param bool       $full           Whether to include full content.
     *
     * @return array<string> Formatted entry strings.
     */
    private function get_entries_for_post_type( string $post_type, int $max_posts, array $excluded_posts, bool $full ): array {
        if ( 0 === $max_posts ) {
            $max_posts = (int) get_option( 'posts_per_page' );
        }
        $window     = ExcludedIds::window( 1, $max_posts, $excluded_posts );
        $query_args = array(
            'post_type'      => $post_type,
            'post_status'    => 'publish',
            'posts_per_page' => $window['limit'],
            'orderby'        => 'date',
            'order'          => 'DESC',
            'no_found_rows'  => true,
            'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                'relation' => 'OR',
                array(
                    'key'     => '_statute_seo_robots',
                    'compare' => 'NOT EXISTS',
                ),
                array(
                    'key'     => '_statute_seo_robots',
                    'value'   => 'noindex',
                    'compare' => 'NOT LIKE',
                ),
            ),
        );

        $query   = new WP_Query( $query_args );
        $entries = array();

        foreach ( ExcludedIds::page( $query->posts, $excluded_posts, 1, $max_posts ) as $post ) {
            $entries[] = $this->format_entry( $post, $full );
        }

        wp_reset_postdata();

        return $entries;
    }

    /**
     * Format a single post entry as a markdown link with optional full content.
     *
     * The SEO title and meta description can hold template variables such
     * as %sep% and %sitename%; they are resolved with the same resolver the
     * title tag uses, so llms.txt never prints a raw variable.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The post object.
     * @param bool    $full Whether to include full content.
     *
     * @return string Formatted entry.
     */
    private function format_entry( WP_Post $post, bool $full ): string {
        // Title: prefer SEO title, fall back to post_title.
        $title = (string) get_post_meta( $post->ID, '_statute_seo_title', true );
        if ( '' === $title ) {
            $title = $post->post_title;
        } else {
            $title = TitleTemplate::resolve_title_template( $title, $post );
        }

        // Description: prefer SEO meta description, fall back to excerpt.
        $description = (string) get_post_meta( $post->ID, '_statute_seo_meta_description', true );
        if ( '' === $description ) {
            $description = ProtectedPost::excerpt( $post );
        } else {
            $description = TitleTemplate::resolve_description_template( $description, $post );
        }

        $url   = get_permalink( $post->ID );
        $entry = '- [' . $title . '](' . $url . ')';

        if ( ! empty( $description ) ) {
            $entry .= ': ' . $description;
        }

        if ( $full ) {
            $max_words = (int) Settings::get( 'llms_txt', 'max_words_per_entry', 2000 );
            $content   = wp_strip_all_tags( ProtectedPost::content( $post ) );
            $content   = wp_trim_words( $content, $max_words, '' );
            if ( ! empty( $content ) ) {
                $entry .= "\n\n" . $content;
            }
        }

        return $entry;
    }

    /**
     * Append Llms-Txt directive to robots.txt when the resource is available.
     *
     * @since 1.0.0
     *
     * @param string $output    Existing robots.txt content.
     * @param bool   $is_public Whether the site is publicly indexable.
     *
     * @return string Modified robots.txt content.
     */
    public function add_llms_txt_to_robots( string $output, $is_public ): string {
        if ( ! $is_public ) {
            return $output;
        }

        if ( ! self::is_available() ) {
            return $output;
        }

        $output .= "\n# LLM\nLlms-Txt: " . esc_url( self::get_llms_url() ) . "\n";

        return $output;
    }

    /**
     * Invalidate both llms.txt transient caches. Runs once per request.
     */
    public function invalidate_cache(): void {
        if ( self::$invalidated ) {
            return;
        }
        self::$invalidated = true;

        delete_transient( self::CACHE_KEY );
        delete_transient( self::CACHE_KEY_FULL );
    }

    /**
     * Parse comma-separated post IDs from excluded_posts setting.
     *
     * @return array<int>
     */
    private function get_excluded_post_ids(): array {
        $exclude = Settings::get( 'llms_txt', 'excluded_posts', '' );
        if ( ! is_string( $exclude ) || '' === $exclude ) {
            return array();
        }
        return array_filter( array_map( 'absint', explode( ',', $exclude ) ) );
    }
}
