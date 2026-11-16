<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Services\ModuleRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Handle AMP compatibility for SEO meta output.
 *
 * @since 1.0.0
 */
class Amp {

    /**
     * Register WordPress hooks.
     *
     * The `wp_head` and Web Stories triggers always run because every page
     * needs the Statute SEO head output. The AMP Reader classic templates get
     * it only when the AMP module is on.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks() {
        // Main entry point for standard web pages.
        add_action( 'wp_head', array( $this, 'trigger_head_output' ), 1 );

        // Web Stories uses its own head action instead of wp_head.
        add_action( 'web_stories_story_head', array( $this, 'trigger_head_output' ), 99 );

        if ( ModuleRegistry::is_enabled( 'amp' ) ) {
            // AMP Reader mode with the classic templates has its own head action.
            add_action( 'amp_post_template_head', array( $this, 'remove_reader_canonical' ), 0 );
            add_action( 'amp_post_template_head', array( $this, 'trigger_head_output' ), 10 );
        }
    }

    /**
     * Stop the AMP classic Reader templates printing a second canonical link.
     *
     * AMP registers its canonical callback when the Reader template loads,
     * after this class registers its hooks, so it is removed while the head
     * action runs, before it reaches that callback. Statute SEO prints the
     * canonical instead.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function remove_reader_canonical() {
        remove_action( 'amp_post_template_head', 'amp_post_template_add_canonical' );
    }

    /**
     * Trigger the consolidated Statute SEO head output.
     *
     * The head tags are collected before they are printed, so an error in
     * one of them leaves them out instead of ending the page there.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function trigger_head_output() {
        echo HeadOutputGuard::capture( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each statute_seo_head callback escapes its own markup; the guard only collects it.
            static function () {
                /**
                 * Action to output all Statute SEO meta tags in the document head.
                 *
                 * @since 1.0.0
                 */
                do_action( 'statute_seo_head' );
            },
            'head'
        );
    }

    /**
     * Check if the current request is an AMP endpoint.
     *
     * @since 1.0.0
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
