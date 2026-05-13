<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;
use StatuteSeo\Audit\Locale\TocDetector;

/**
 * Checks whether the post appears to use a Table of Contents.
 *
 * Locale-dependent: returns na for unsupported locales when phrase detection
 * is required, but still applies the structural fallback heuristic.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class TableOfContents extends AbstractCriterion {

    /**
     * TOC detector.
     *
     * @var TocDetector
     */
    private TocDetector $detector;

    /**
     * Create a TableOfContents criterion with an injected TocDetector.
     *
     * @since 1.0.0
     *
     * @param TocDetector|null $detector Optional detector instance (injected for testing).
     */
    public function __construct( ?TocDetector $detector = null ) {
        $this->detector = $detector ?? new TocDetector();
    }

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'table_of_contents';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'content_readability';
    }

    /**
     * Default weight.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_default_weight(): int {
        return 3;
    }

    /**
     * Evaluate whether the content includes a table of contents.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        if ( $this->detector->detect( $ctx->content_html, $ctx->lang ) ) {
            return $this->pass( __( 'You appear to be using a Table of Contents.', 'statute-seo' ) );
        }

        return $this->warning( __( "You don't seem to be using a Table of Contents plugin.", 'statute-seo' ) );
    }
}
