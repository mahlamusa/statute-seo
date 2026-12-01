<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;
use StatuteSeo\Frontend\SocialImageSource;

defined( 'ABSPATH' ) || exit;

/**
 * Checks that an Open Graph image is present and resolves successfully.
 *
 * Image source: {@see SocialImageSource::og_image_url()} (Facebook image →
 * featured image → Web Story poster → knowledge base article content and
 * category image), then the default image from
 * Settings > Social, the same order the head output uses.
 * Uses a HEAD request to check image availability and Content-Length for size.
 * An image on another site is only requested once the user turns on checking
 * links and images on other sites; until then the result is info.
 *
 * @since 1.0.0
 */
final class OgImagePresent extends AbstractCriterion {

    /**
     * 2MB threshold in bytes for social preview warning.
     *
     * @var int
     */
    private const SIZE_WARN = 2097152;

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'og_image_present';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'technical';
    }

    /**
     * Default weight.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_default_weight(): int {
        return 5;
    }

    /**
     * Evaluate whether an OG image is present and accessible.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        // Same source the head output uses, so this passes exactly when an image is output.
        $image_url = SocialImageSource::og_image_url( (int) $post->ID );
        if ( '' === $image_url ) {
            $image_url = SocialImageSource::default_og_image_url();
        }

        if ( '' === $image_url ) {
            return $this->fail( __( 'No Open Graph image is set for this post.', 'statute-seo' ) );
        }

        $head = $ctx->head( $image_url );

        if ( AuditContext::NOT_CHECKED_OTHER_SITE === $head['code'] ) {
            return $this->not_checked_on_other_site(
                /* translators: %s: image URL. */
                sprintf( __( 'The Open Graph image %s is on another site, so it was not checked.', 'statute-seo' ), $image_url )
            );
        }

        if ( -1 === $head['code'] ) {
            /* translators: %s is the URL */
            return $this->info( sprintf( __( 'Could not reach %s to check', 'statute-seo' ), $image_url ) );
        }

        if ( $head['code'] < 200 || $head['code'] >= 300 ) {
            return $this->fail( __( 'Open Graph image URL does not resolve (HTTP error).', 'statute-seo' ) );
        }

        if ( null !== $head['size'] && $head['size'] > self::SIZE_WARN ) {
            return $this->warning( __( 'Open Graph image is larger than 2MB — slow social previews.', 'statute-seo' ) );
        }

        return $this->pass( __( 'Open Graph image is present and accessible.', 'statute-seo' ) );
    }
}
