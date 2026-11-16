<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Services\AcfExtractor;

defined( 'ABSPATH' ) || exit;

/**
 * ACF Integration module: appends ACF field text to post content for SEO analysis.
 *
 * Hooks into the `statute_seo_post_content` filter, which the audit context
 * applies, so ACF field values count in the on-page audit and content analysis.
 *
 * @since 1.0.0
 */
class AcfIntegration {

    /**
     * Register hooks — only when ACF is active. (Module-level gate is applied at the orchestrator.)
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        if ( $this->is_acf_active() ) {
            add_filter( 'statute_seo_post_content', array( $this, 'filter_content' ), 10, 2 );
        }
    }

    /**
     * Append ACF field text to the analysis content string.
     *
     * The field text goes in its own paragraph with no label, so only the
     * site's own words are counted.
     *
     * @since 1.0.0
     *
     * @param string $content The current post content.
     * @param int    $post_id Post ID.
     *
     * @return string Content with ACF field text appended.
     */
    public function filter_content( string $content, int $post_id ): string {
        $acf_text = AcfExtractor::get_text( $post_id );
        if ( '' !== $acf_text ) {
            $content .= "\n<p>" . esc_html( $acf_text ) . '</p>';
        }
        return $content;
    }

    /**
     * Check whether the ACF plugin is active and usable.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    private function is_acf_active(): bool {
        return function_exists( 'get_field_objects' ) && class_exists( 'ACF' );
    }
}
