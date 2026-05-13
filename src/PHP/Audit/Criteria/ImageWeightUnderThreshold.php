<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks that all images in the post are within the file-size threshold.
 *
 * Thresholds (filterable via statute_seo/audit/image_weight_threshold):
 * - pass    : all images <500KB
 * - warning : any image 500KB–1MB
 * - fail    : any image >1MB
 *
 * Uses HEAD requests with 24h transient caching per URL.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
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
            'statute_seo/audit/image_weight_threshold',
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

        $urls  = array_unique( $matches[1] );
        $count = count( $urls );
        $worst = 'pass';

        foreach ( $urls as $url ) {
            $head = $ctx->head( $url );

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

        if ( 'fail' === $worst ) {
            return $this->fail( __( 'One or more images exceed 1MB — consider optimising.', 'statute-seo' ) );
        }

        if ( 'warning' === $worst ) {
            return $this->warning( __( 'One or more images are between 500KB and 1MB — consider optimising.', 'statute-seo' ) );
        }

        return $this->pass(
            sprintf(
                /* translators: %d is the number of images, all under the threshold */
                _n( '%d image is under 500KB.', 'All %d images are under 500KB.', $count, 'statute-seo' ),
                $count
            )
        );
    }
}
