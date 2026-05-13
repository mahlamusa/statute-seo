<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks that all images in the post content have non-empty alt text.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class AllImagesHaveAlt extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'all_images_have_alt';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'media';
    }

    /**
     * Default weight.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_default_weight(): int {
        return 6;
    }

    /**
     * Evaluate whether all images have non-empty alt attributes.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        if ( ! preg_match_all( '/<img\b[^>]*>/i', $ctx->content_html, $img_tags ) ) {
            return $this->info( __( 'No images in content — add visual aids and alt text to boost engagement.', 'statute-seo' ) );
        }

        $total   = count( $img_tags[0] );
        $missing = 0;
        foreach ( $img_tags[0] as $tag ) {
            // Check for missing alt attribute or empty alt value.
            if ( ! preg_match( '/\balt\s*=\s*["\'][^"\']+["\']/i', $tag ) ) {
                ++$missing;
            }
        }

        if ( 0 === $missing ) {
            return $this->pass(
                sprintf(
                    /* translators: %d is the number of images, all with alt text */
                    _n( 'All %d image has alt text.', 'All %d images have alt text.', $total, 'statute-seo' ),
                    $total
                )
            );
        }

        if ( 1 === $missing ) {
            return $this->warning(
                sprintf(
                    /* translators: %d is the number of images missing alt text */
                    __( '%d image is missing alt text.', 'statute-seo' ),
                    $missing
                )
            );
        }

        return $this->fail(
            sprintf(
                /* translators: %d is the number of images missing alt text */
                __( '%d images are missing alt text.', 'statute-seo' ),
                $missing
            )
        );
    }
}
