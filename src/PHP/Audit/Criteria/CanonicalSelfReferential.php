<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks that the post's canonical URL is self-referential.
 *
 * Fetches the rendered page HTML and extracts the <link rel="canonical"> tag,
 * comparing it to the post's permalink.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class CanonicalSelfReferential extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'canonical_self_referential';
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
        return 6;
    }

    /**
     * Evaluate whether the canonical URL matches the post permalink.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        $permalink = get_permalink( $post->ID );
        if ( ! $permalink ) {
            return $this->info( __( 'Could not determine post URL.', 'statute-seo' ) );
        }

        $url    = add_query_arg( 'statute_seo_audit', '1', $permalink );
        $result = $ctx->get( $url );

        if ( -1 === $result['code'] ) {
            /* translators: %s is the URL */
            return $this->info( sprintf( __( 'Could not reach %s to check', 'statute-seo' ), $permalink ) );
        }

        $body = $result['body'];

        if ( ! preg_match( '/<link[^>]+rel=["\']canonical["\'][^>]+href=["\']([^"\']+)["\'][^>]*>/i', $body, $m )
            && ! preg_match( '/<link[^>]+href=["\']([^"\']+)["\'][^>]+rel=["\']canonical["\'][^>]*>/i', $body, $m )
        ) {
            return $this->fail( __( 'No canonical URL found on this page.', 'statute-seo' ) );
        }

        $canonical = rtrim( $m[1], '/' );
        $expected  = rtrim( strtok( $permalink, '?' ), '/' );

        if ( $canonical === $expected ) {
            return $this->pass( __( 'Canonical URL is self-referential.', 'statute-seo' ) );
        }

        $home = rtrim( home_url(), '/' );
        if ( str_starts_with( $canonical, $home ) ) {
            return $this->warning( __( 'Canonical points to another internal URL (intentional consolidation?).', 'statute-seo' ) );
        }

        return $this->fail( __( 'Canonical URL points off-site or is missing.', 'statute-seo' ) );
    }
}
