<?php
namespace StatuteSeo\Frontend;

/**
 * Handle AMP compatibility for SEO meta output.
 */
class Amp {

    /**
     * Register WordPress hooks.
     *
     * @return void
     */
    public function register_hooks() {
        // Main entry point for standard web pages.
        add_action( 'wp_head', array( $this, 'trigger_head_output' ), 1 );

        // Support for AMP plugin's "Reader" mode (Legacy).
        add_action( 'amp_post_template_head', array( $this, 'trigger_head_output' ), 10 );

        // Web Stories uses its own head action instead of wp_head.
        add_action( 'web_stories_story_head', array( $this, 'trigger_head_output' ), 99 );
    }

    /**
     * Trigger the consolidated Statute SEO head output.
     *
     * @return void
     */
    public function trigger_head_output() {
        /**
         * Action to output all Statute SEO meta tags in the document head.
         *
         * @since 1.0.0
         */
        do_action( 'statute_seo_head' );
    }

    /**
     * Check if the current request is an AMP endpoint.
     *
     * @return bool
     */
    public static function is_amp() {
        // Modern AMP plugin (v2.0+) detection.
        if ( function_exists( 'amp_is_request' ) ) {
            return amp_is_request();
        }

        // Legacy AMP detection.
        if ( function_exists( 'is_amp_endpoint' ) ) {
            return is_amp_endpoint();
        }

        return false;
    }
}
