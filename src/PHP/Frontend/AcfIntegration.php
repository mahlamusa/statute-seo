<?php
namespace SeoMaestro\Frontend;

use SeoMaestro\Services\AcfExtractor;
use SeoMaestro\Services\ModuleRegistry;

/**
 * ACF Integration module: appends ACF field text to post content for SEO analysis.
 *
 * Hooks into the `seo_maestro_post_content` filter to add ACF field values to the
 * content string sent to OpenAI for optimization.
 */
class AcfIntegration {

    /**
     * Register hooks — only when module is enabled and ACF is active.
     */
    public function register_hooks(): void {
        if ( ModuleRegistry::is_enabled( 'acf' ) && $this->is_acf_active() ) {
            add_filter( 'seo_maestro_post_content', array( $this, 'filter_content' ), 10, 2 );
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
