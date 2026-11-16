<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the IndexNow key verification file at /{api-key}.txt via rewrite rule.
 *
 * @since 1.0.0
 */
class IndexNowKeyFile {

    /**
     * Register all hooks for key file serving.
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
    }

    /**
     * Add rewrite rule for the IndexNow key file.
     * Matches any UUID-format .txt file at the root.
     */
    public function add_rewrite_rules(): void {
        add_rewrite_rule(
            '^([a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12})\.txt$',
            'index.php?statute_seo_indexnow_key=$matches[1]',
            'top'
        );
    }

    /**
     * Register the custom query variable.
     *
     * @param array<string> $vars Existing query vars.
     * @return array<string>
     */
    public function register_query_vars( array $vars ): array {
        $vars[] = 'statute_seo_indexnow_key';
        return $vars;
    }

    /**
     * Stop the canonical redirect for IndexNow key file requests.
     *
     * These requests parse as a home query, so core would append a trailing
     * slash and answer the IndexNow key file URL with a 301.
     *
     * @since 1.0.0
     *
     * @param string|false $redirect_url The URL core wants to redirect to.
     *
     * @return string|false False for IndexNow key file requests, the URL otherwise.
     */
    public function disable_canonical_redirect( $redirect_url ) {
        return get_query_var( 'statute_seo_indexnow_key' ) ? false : $redirect_url;
    }

    /**
     * Handle key file requests on template_redirect.
     */
    public function handle_request(): void {
        $requested_key = get_query_var( 'statute_seo_indexnow_key' );
        if ( empty( $requested_key ) ) {
            return;
        }

        $requested_key = sanitize_text_field( $requested_key );
        $stored_key    = Settings::get( 'instant_indexing', 'api_key', '' );

        if ( empty( $stored_key ) || $requested_key !== $stored_key ) {
            global $wp_query;
            $wp_query->set_404();
            status_header( 404 );
            return;
        }

        header( 'Content-Type: text/plain; charset=UTF-8' );
        header( 'X-Robots-Tag: noindex' );
        echo esc_html( $stored_key );
        exit;
    }
}
