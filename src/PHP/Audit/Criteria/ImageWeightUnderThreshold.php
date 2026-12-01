<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

defined( 'ABSPATH' ) || exit;

/**
 * Checks that all images in the post are within the file-size threshold.
 *
 * Thresholds (filterable via statute_seo_audit_image_weight_threshold),
 * and the result messages name the thresholds in use:
 * - pass    : all images under the pass threshold (default 500KB)
 * - warning : any image between the pass and warn thresholds
 * - fail    : any image over the warn threshold (default 1MB)
 *
 * Uses HEAD requests with 24h transient caching per URL. Images on other
 * sites are only requested once the user turns on checking links and images
 * on other sites; until then a post whose images on this site are all under
 * the pass threshold gets an info result saying which were not checked.
 *
 * @since 1.0.0
 */
final class ImageWeightUnderThreshold extends AbstractCriterion {

    /**
     * Default pass threshold in bytes (500KB).
     *
     * @var int
     */
    private const THRESHOLD_PASS = 512000;

    /**
     * Default warn threshold in bytes (1MB).
     *
     * @var int
     */
    private const THRESHOLD_WARN = 1048576;

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'image_weight_under_threshold';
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
        return 4;
    }

    /**
     * Evaluate whether all inline images are under the size thresholds.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        $thresholds = apply_filters(
            'statute_seo_audit_image_weight_threshold',
            array(
                'pass' => self::THRESHOLD_PASS,
                'warn' => self::THRESHOLD_WARN,
            )
        );
        $pass_bytes = (int) ( is_array( $thresholds ) ? ( $thresholds['pass'] ?? self::THRESHOLD_PASS ) : self::THRESHOLD_PASS );
        $warn_bytes = (int) ( is_array( $thresholds ) ? ( $thresholds['warn'] ?? self::THRESHOLD_WARN ) : self::THRESHOLD_WARN );

        if ( ! preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i', $ctx->content_html, $matches ) ) {
            return $this->info( __( 'No images in content — image-weight check skipped.', 'statute-seo' ) );
        }

        $urls        = array_unique( $matches[1] );
        $count       = count( $urls );
        $worst       = 'pass';
        $not_checked = 0;

        foreach ( $urls as $url ) {
            $head = $ctx->head( $url );

            if ( AuditContext::NOT_CHECKED_OTHER_SITE === $head['code'] ) {
                ++$not_checked;
                continue;
            }

            if ( -1 === $head['code'] ) {
                // Timeout — skip; already returns info from head() caller level.
                continue;
            }

            $size = $head['size'];
            if ( null === $size ) {
                continue;
            }

            if ( $size > $warn_bytes ) {
                $worst = 'fail';
                break;
            }

            if ( $size > $pass_bytes ) {
                $worst = 'warning';
            }
        }

        $pass_size = (string) size_format( $pass_bytes );
        $warn_size = (string) size_format( $warn_bytes );

        if ( 'fail' === $worst ) {
            return $this->fail(
                sprintf(
                    /* translators: %s: largest image file size allowed, for example 1 MB. */
                    __( 'One or more images exceed %s — consider optimising.', 'statute-seo' ),
                    $warn_size
                )
            );
        }

        if ( 'warning' === $worst ) {
            return $this->warning(
                sprintf(
                    /* translators: 1: recommended image file size, for example 500 KB. 2: largest image file size allowed, for example 1 MB. */
                    __( 'One or more images are between %1$s and %2$s — consider optimising.', 'statute-seo' ),
                    $pass_size,
                    $warn_size
                )
            );
        }

        if ( $not_checked === $count ) {
            return $this->not_checked_on_other_site(
                sprintf(
                    /* translators: %d: number of images. */
                    _n( '%d image is on another site, so it was not checked.', 'All %d images are on other sites, so they were not checked.', $count, 'statute-seo' ),
                    $count
                )
            );
        }

        if ( $not_checked > 0 ) {
            return $this->not_checked_on_other_site(
                sprintf(
                    /* translators: 1: number of images on other sites. 2: recommended image file size, for example 500 KB. */
                    _n( '%1$d image is on another site, so it was not checked. The images on this site are under %2$s.', '%1$d images are on other sites, so they were not checked. The images on this site are under %2$s.', $not_checked, 'statute-seo' ),
                    $not_checked,
                    $pass_size
                )
            );
        }

        return $this->pass(
            sprintf(
                /* translators: 1: number of images. 2: recommended image file size, for example 500 KB. */
                _n( '%1$d image is under %2$s.', 'All %1$d images are under %2$s.', $count, 'statute-seo' ),
                $count,
                $pass_size
            )
        );
    }
}
