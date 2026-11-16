<?php
/**
 * NoBrokenInternalLinks — audit criterion backed by the broken-link table.
 *
 * @package StatuteSeo\Audit\Criteria
 * @since   1.0.0
 */

namespace StatuteSeo\Audit\Criteria;

use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;
use StatuteSeo\Services\BrokenLinkService;
use StatuteSeo\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Checks that the post has no recorded broken links.
 *
 * Reads from the {prefix}statute_seo_broken_links table populated by the
 * broken-link detection service rather than performing live HEAD requests
 * during the audit run — that keeps the audit pipeline fast and gives the
 * editor a single source of truth.
 *
 * The class name and criterion id (`no_broken_internal_links`) are kept for
 * audit-history continuity; under the hood it now reports on both internal
 * and external links when `broken_links.check_external` is enabled.
 *
 * @since 1.0.0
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
     * Report based on persisted broken-link rows for the post.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context (unused; kept for signature compatibility).
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        unset( $ctx );

        if ( ! (bool) Settings::get( 'broken_links', 'enabled', true ) ) {
            return $this->info( __( 'Broken link detection is disabled in Settings.', 'statute-seo' ) );
        }

        $count = ( new BrokenLinkService() )->get_broken_count( (int) $post->ID );

        if ( $count > 0 ) {
            return $this->fail(
                sprintf(
                    /* translators: %d is the number of broken links */
                    _n( '%d link returns a 4xx/5xx error.', '%d links return a 4xx/5xx error.', $count, 'statute-seo' ),
                    $count
                )
            );
        }

        return $this->pass( __( 'All links are functional.', 'statute-seo' ) );
    }
}
