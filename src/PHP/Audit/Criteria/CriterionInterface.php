<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Interface all audit criterion classes must implement.
 *
 * Each class evaluates one criterion against a post and returns a
 * CriterionResult value object.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
interface CriterionInterface {

    /**
     * Evaluate this criterion against a post.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Shared context bag (pre-computed values, cached HTTP responses).
     *
     * @return CriterionResult Evaluation result.
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult;

    /**
     * Return the criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string Criterion ID (e.g. focus_keyword_in_title).
     */
    public function get_id(): string;

    /**
     * Return the section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string Section name: basic_seo|additional|title_readability|content_readability|technical|media|links.
     */
    public function get_section(): string;

    /**
     * Return the default weight for this criterion (1–10).
     *
     * @since 1.0.0
     *
     * @return int Default weight.
     */
    public function get_default_weight(): int;
}
