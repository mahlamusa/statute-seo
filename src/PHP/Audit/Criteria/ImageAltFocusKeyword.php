<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether any image alt text contains the focus keyword.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class ImageAltFocusKeyword extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'image_alt_focus_keyword';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'additional';
    }

    /**
     * Default weight.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_default_weight(): int {
        return 4;
    }

    /**
     * Evaluate whether any image alt attribute contains the focus keyword.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        if ( '' === $ctx->focus ) {
            return $this->info( __( 'Set a Focus Keyword.', 'statute-seo' ) );
        }

        $has_img_with_alt = (bool) preg_match( '/<img[^>]+alt=["\']([^"\']*)["\'][^>]*>/i', $ctx->content_html );
        $has_focus_in_alt = false;

        if ( preg_match_all( '/<img[^>]+alt=["\']([^"\']*)["\'][^>]*>/i', $ctx->content_html, $alts ) ) {
            foreach ( $alts[1] as $alt ) {
                if ( str_contains( mb_strtolower( $alt ), $ctx->focus_lower ) ) {
                    $has_focus_in_alt = true;
                    break;
                }
            }
        }

        if ( $has_focus_in_alt ) {
            return $this->pass( __( 'Image with Focus Keyword as alt text.', 'statute-seo' ) );
        }

        if ( $has_img_with_alt ) {
            return $this->warning( __( 'Add an image with your Focus Keyword as alt text.', 'statute-seo' ) );
        }

        return $this->fail( __( 'Add an image with your Focus Keyword as alt text.', 'statute-seo' ) );
    }
}
