<?php
namespace StatuteSeo\Sitemap;

use StatuteSeo\Settings;

/**
 * Routes sitemap requests via WordPress rewrite rules.
 *
 * @since 1.0.0
 * @since 1.0.0 Routes add-on provider sitemaps at their own URLs.
 */
class SitemapRouter {

    /**
     * Version of the rewrite rule set shipped with the plugin.
     *
     * Bumped when rules change so sites upgrading from an older version flush
     * stale rules out of the `rewrite_rules` option on the next request.
     *
     * @since 1.0.0
     * @var string
     */
    const RULES_VERSION = '2';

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
     *
     * Also turns off the core WordPress sitemap while this module is on, so
     * robots.txt lists one sitemap and excluded URLs are not submitted
     * through core's sitemap, and keeps canonical redirects away from the
     * sitemap URLs.
     *
     * @since 1.0.0
     * @since 1.0.0 Flushes stale rewrite rules once for provider sitemaps.
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'init', array( $this, 'add_rewrite_rules' ) );
        add_action( 'init', array( $this, 'maybe_flush_provider_rules' ), 99 );
        add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
        add_action( 'template_redirect', array( $this, 'redirect_core_sitemap' ), 1 );
        add_action( 'template_redirect', array( $this, 'handle_request' ) );
        add_filter( 'redirect_canonical', array( $this, 'disable_canonical_redirect' ) );
        add_filter( 'wp_sitemaps_enabled', '__return_false' );
        add_filter( 'robots_txt', array( $this, 'add_sitemap_to_robots' ), 10, 2 );

        $this->cache->register_hooks();
    }

    /**
     * Add rewrite rules for sitemap URLs.
     *
     * @since 1.0.0
     * @since 1.0.0 Adds the generic rule for add-on provider sitemaps.
     *
     * @return void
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
        // Generic rule for add-on provider sitemaps (e.g. `/news-sitemap.xml`).
        add_rewrite_rule(
            '^([a-z0-9_-]+)-sitemap\.xml$',
            'index.php?statute_seo_sitemap_provider=$matches[1]',
            'top'
        );
    }

    /**
     * Flush rewrite rules once when the ruleset gains provider support.
     *
     * Sites that ran a build without the provider rule keep the old rules in the
     * `rewrite_rules` option until something flushes them, which would leave
     * `/{slug}-sitemap.xml` URLs unrouted. Compares {@see SitemapRouter::RULES_VERSION}
     * against the stored version and flushes a single time.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function maybe_flush_provider_rules(): void {
        if ( (string) get_option( 'statute_seo_sitemap_rules_version', '' ) === self::RULES_VERSION ) {
            return;
        }

        update_option( 'statute_seo_sitemap_rules_version', self::RULES_VERSION );
        flush_rewrite_rules( false );
    }

    /**
     * Register custom query variables.
     *
     * @since 1.0.0
     * @since 1.0.0 Registers the provider sitemap query var.
     *
     * @param array<string> $vars Existing query vars.
     * @return array<string> Modified query vars.
     */
    public function register_query_vars( array $vars ): array {
        $vars[] = 'statute_seo_sitemap';
        $vars[] = 'statute_seo_sitemap_page';
        $vars[] = 'statute_seo_sitemap_provider';
        return $vars;
    }

    /**
     * Stop the canonical redirect for sitemap requests.
     *
     * Sitemap requests parse as a home query, so core would append a
     * trailing slash and answer every advertised sitemap URL with a 301.
     * Covers the built-in sitemaps and the add-on provider sitemaps.
     *
     * @since 1.0.0
     * @since 1.0.0 Also skips the redirect for add-on provider sitemaps.
     *
     * @param string|false $redirect_url The URL core wants to redirect to.
     *
     * @return string|false False for sitemap requests, the URL otherwise.
     */
    public function disable_canonical_redirect( $redirect_url ) {
        if ( get_query_var( 'statute_seo_sitemap' ) || get_query_var( 'statute_seo_sitemap_provider' ) ) {
            return false;
        }

        return $redirect_url;
    }

    /**
     * Send core sitemap requests to the sitemap index with a 301.
     *
     * Core sitemaps are turned off while this module is on, so old links to
     * /wp-sitemap.xml and its sub-sitemaps land on our index instead of a 404.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function redirect_core_sitemap(): void {
        if ( ! get_query_var( 'sitemap' ) ) {
            return;
        }

        wp_safe_redirect( home_url( '/sitemap_index.xml' ), 301 );
        exit;
    }

    /**
     * Handle sitemap requests on template_redirect.
     *
     * @since 1.0.0
     * @since 1.0.0 Dispatches add-on provider sitemap requests.
     *
     * @return void
     */
    public function handle_request(): void {
        $provider_slug = get_query_var( 'statute_seo_sitemap_provider' );
        if ( $provider_slug ) {
            $this->handle_provider_request( sanitize_key( (string) $provider_slug ) );
            return;
        }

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
     * Serve a provider-contributed sitemap (e.g. `/news-sitemap.xml`).
     *
     * Unknown or disabled providers fall through to a 404 so the request does
     * not leak a WordPress template. Provider output is cached like any other
     * sitemap and invalidated by the same save_post hooks. The registry is
     * checked before the cache, so cached output stops being served as soon
     * as its provider is disabled or the add-on is deactivated.
     *
     * @since 1.0.0
     *
     * @param string $slug Provider slug.
     * @return void
     */
    private function handle_provider_request( string $slug ): void {
        $xml = false;

        if ( SitemapProviders::is_available( $slug ) ) {
            $cache_key = 'provider-' . $slug;
            $xml       = $this->cache->get( $cache_key );

            if ( false === $xml ) {
                $xml = SitemapProviders::generate( $slug );

                if ( false !== $xml ) {
                    $this->cache->set( $cache_key, $xml );
                }
            }
        }

        if ( false === $xml ) {
            global $wp_query;
            $wp_query->set_404();
            status_header( 404 );
            return;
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
