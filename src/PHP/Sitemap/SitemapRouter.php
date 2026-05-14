<?php
namespace StatuteSeo\Sitemap;

use StatuteSeo\Settings;

/**
 * Routes sitemap requests via WordPress rewrite rules.
 */
class SitemapRouter {

    /**
     * Sitemap cache instance.
     *
     * @var SitemapCache
     */
    private $cache;

    /**
     * Constructor.
     */
    public function __construct() {
        $this->cache = new SitemapCache();
    }

    /**
     * Register all sitemap hooks.
     */
    public function register_hooks(): void {
        add_action( 'init', array( $this, 'add_rewrite_rules' ) );
        add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
        add_action( 'template_redirect', array( $this, 'handle_request' ) );
        add_filter( 'robots_txt', array( $this, 'add_sitemap_to_robots' ), 10, 2 );

        $this->cache->register_hooks();
    }

    /**
     * Add rewrite rules for sitemap URLs.
     */
    public function add_rewrite_rules(): void {
        add_rewrite_rule(
            '^sitemap_index\.xml$',
            'index.php?statute_seo_sitemap=index',
            'top'
        );
        add_rewrite_rule(
            '^sitemap-([a-z0-9_-]+)-(\d+)\.xml$',
            'index.php?statute_seo_sitemap=$matches[1]&statute_seo_sitemap_page=$matches[2]',
            'top'
        );
    }

    /**
     * Register custom query variables.
     *
     * @param array<string> $vars Existing query vars.
     * @return array<string> Modified query vars.
     */
    public function register_query_vars( array $vars ): array {
        $vars[] = 'statute_seo_sitemap';
        $vars[] = 'statute_seo_sitemap_page';
        return $vars;
    }

    /**
     * Handle sitemap requests on template_redirect.
     */
    public function handle_request(): void {
        $sitemap_type = get_query_var( 'statute_seo_sitemap' );
        if ( ! $sitemap_type ) {
            return;
        }

        $sitemap_type = sanitize_text_field( $sitemap_type );
        $page         = (int) get_query_var( 'statute_seo_sitemap_page', 1 );
        if ( $page < 1 ) {
            $page = 1;
        }

        $cache_key = $sitemap_type . '-' . $page;
        $xml       = $this->cache->get( $cache_key );

        if ( false === $xml ) {
            $xml = $this->generate_sitemap( $sitemap_type, $page );

            if ( false === $xml ) {
                global $wp_query;
                $wp_query->set_404();
                status_header( 404 );
                return;
            }

            $this->cache->set( $cache_key, $xml );
        }

        $this->send_xml( $xml );
    }

    /**
     * Append Sitemap directive to robots.txt.
     *
     * @param string $output    Existing robots.txt content.
     * @param bool   $is_public Whether the site is public.
     *
     * @return string Modified robots.txt content.
     */
    public function add_sitemap_to_robots( string $output, $is_public ): string {
        if ( $is_public ) {
            $output .= "\nSitemap: " . esc_url( home_url( '/sitemap_index.xml' ) ) . "\n";
        }
        return $output;
    }

    /**
     * Generate sitemap XML for a given type and page.
     *
     * @param string $type Sitemap type ('index', post type slug, taxonomy slug, 'author').
     * @param int    $page Page number.
     * @return string|false XML string or false if invalid type.
     */
    private function generate_sitemap( string $type, int $page ) {
        if ( 'index' === $type ) {
            $index = new SitemapIndex();
            return $index->generate();
        }

        $generator = new SitemapGenerator();

        // Check if it's a post type.
        $post_types = Settings::get( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $post_types ) ) {
            $post_types = array( 'post', 'page' );
        }
        if ( in_array( $type, $post_types, true ) && post_type_exists( $type ) ) {
            return $generator->generate_post_type_sitemap( $type, $page );
        }

        // Check if it's a taxonomy.
        if ( taxonomy_exists( $type ) ) {
            $taxonomy = get_taxonomy( $type );
            if ( $taxonomy && $taxonomy->public ) {
                return $generator->generate_taxonomy_sitemap( $type, $page );
            }
        }

        // Check if it's the author sitemap.
        if ( 'author' === $type ) {
            $authors_enabled   = (bool) Settings::get( 'sitemap', 'authors_sitemap', false );
            $archives_disabled = (bool) Settings::get( 'titles', 'disable_author_archives', false );
            if ( $authors_enabled && ! $archives_disabled ) {
                return $generator->generate_author_sitemap( $page );
            }
        }

        return false;
    }

    /**
     * Send XML response and exit.
     *
     * @param string $xml XML content.
     */
    private function send_xml( string $xml ): void {
        header( 'Content-Type: application/xml; charset=UTF-8' );
        header( 'X-Robots-Tag: noindex, follow' );
        echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped XML
        exit;
    }
}
