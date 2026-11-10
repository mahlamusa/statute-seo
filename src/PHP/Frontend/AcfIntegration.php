<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Services\AcfExtractor;

/**
 * ACF Integration module: appends ACF field text to post content for SEO analysis.
 *
 * Hooks into the `statute_seo_post_content` filter to add ACF field values to the
 * content string sent to Statute Cloud for optimization.
 *
 * @since 1.0.0
 */
class AcfIntegration {

    /**
     * Register hooks — only when ACF is active. (Module-level gate is applied at the orchestrator.)
     */
    public function register_hooks(): void {
        if ( $this->is_acf_active() ) {
            add_filter( 'statute_seo_post_content', array( $this, 'filter_content' ), 10, 2 );
        }
    }

    /**
     * Append ACF field text to the analysis content string.
     *
     * @param string $content The current post content.
     * @param int    $post_id Post ID.
     * @return string Content with ACF field text appended.
     */
    public function filter_content( string $content, int $post_id ): string {
        $acf_text = AcfExtractor::get_text( $post_id );
        if ( '' !== $acf_text ) {
            $content .= "\n\n[ACF Fields]\n" . $acf_text;
        }
        return $content;
    }

    /**
     * Check whether the ACF plugin is active and usable.
     *
     * @return bool
     */
    private function is_acf_active(): bool {
        return function_exists( 'get_field_objects' ) && class_exists( 'ACF' );
    }
}
