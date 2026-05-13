<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks that all internal links in the post return 2xx or 3xx responses.
 *
 * Uses HEAD requests with 24h transient caching per URL. On timeout, returns
 * info (excluded from score).
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class NoBrokenInternalLinks extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'no_broken_internal_links';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'links';
    }

    /**
     * Default weight.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_default_weight(): int {
        return 8;
    }

    /**
     * Evaluate whether all internal links are functional.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        if ( ! preg_match_all( '/<a[^>]+href=["\']([^"\'#][^"\']*)["\'][^>]*>/i', $ctx->content_html, $matches ) ) {
            return $this->pass( __( 'No internal links found to check.', 'statute-seo' ) );
        }

        $home      = rtrim( home_url(), '/' );
        $urls      = array_unique( $matches[1] );
        $broken    = array();
        $timed_out = false;

        foreach ( $urls as $url ) {
            // Resolve relative URLs.
            if ( str_starts_with( $url, '/' ) ) {
                $url = $home . $url;
            }

            // Only check internal links.
            if ( ! str_starts_with( $url, $home ) ) {
                continue;
            }

            $head = $ctx->head( $url );

            if ( -1 === $head['code'] ) {
                $timed_out = true;
                continue;
            }

            if ( $head['code'] >= 400 ) {
                $broken[] = $url;
            }
        }

        if ( ! empty( $broken ) ) {
            return $this->fail(
                sprintf(
                    /* translators: %d is the number of broken links */
                    __( '%d internal link(s) return a 4xx/5xx error.', 'statute-seo' ),
                    count( $broken )
                )
            );
        }

        if ( $timed_out ) {
            return $this->info( __( 'Some internal links could not be reached within the timeout.', 'statute-seo' ) );
        }

        return $this->pass( __( 'All internal links are functional.', 'statute-seo' ) );
    }
}
