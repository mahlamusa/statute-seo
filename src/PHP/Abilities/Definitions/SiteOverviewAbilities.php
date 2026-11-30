<?php
/**
 * The site overview ability.
 *
 * @package StatuteSeo\Abilities\Definitions
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Definitions;

use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\AbilityProvider;
use StatuteSeo\Abilities\SiteOverview\SiteOverviewService;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Services\DashboardStats;

defined( 'ABSPATH' ) || exit;

/**
 * Describes `statute-seo/get-site-overview`, the Dashboard numbers an agent
 * reads at the start of a session.
 *
 * Runs the Dashboard's permission check: the Dashboard capability or
 * manage_options.
 *
 * @since 1.0.0
 */
class SiteOverviewAbilities implements AbilityProvider {

    /**
     * What the ability reports.
     *
     * @since 1.0.0
     *
     * @var SiteOverviewService
     */
    private SiteOverviewService $service;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param SiteOverviewService|null $service What the ability reports; built from the Dashboard numbers when null.
     */
    public function __construct( ?SiteOverviewService $service = null ) {
        $this->service = $service ?? new SiteOverviewService( new DashboardStats() );
    }

    /**
     * The abilities.
     *
     * @since 1.0.0
     *
     * @param JobRegistry $jobs Job registry (unused: this ability starts no job).
     *
     * @return AbilityDefinition[] Definitions.
     */
    public function definitions( JobRegistry $jobs ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Provider signature.
        $service = $this->service;
        $count   = array( 'type' => 'integer' );
        $issues  = array(
            'type'       => 'object',
            'required'   => array( 'missing_focus_keyword', 'missing_description', 'low_score', 'missing_title' ),
            'properties' => array(
                'missing_focus_keyword' => $count,
                'missing_description'   => $count,
                'low_score'             => $count,
                'missing_title'         => $count,
            ),
        );

        return array(
            new AbilityDefinition(
                'statute-seo/get-site-overview',
                __( 'Get site SEO overview', 'statute-seo' ),
                __( 'Returns the Statute SEO Dashboard numbers for the published posts of the tracked post types: the Authority Score (the average SEO score, 0 to 100), how many posts are optimized (have an SEO title), the score distribution in five bands, issue counts in total and by post type (missing focus keyword, missing meta description, score under 40, missing SEO title) and the action items in priority order. Each action item has the statute-seo/find-posts input that lists its posts. A good first call in a session.', 'statute-seo' ),
                array( 'type' => 'object' ),
                array(
                    'type'       => 'object',
                    'required'   => array( 'authority_score', 'published_posts', 'optimized_posts', 'score_distribution', 'issue_counts', 'issues_by_type', 'action_items' ),
                    'properties' => array(
                        'authority_score'    => $count,
                        'published_posts'    => $count,
                        'optimized_posts'    => $count,
                        'score_distribution' => array(
                            'type'  => 'array',
                            'items' => array(
                                'type'       => 'object',
                                'required'   => array( 'band', 'min', 'max', 'count' ),
                                'properties' => array(
                                    'band'  => array(
                                        'type' => 'string',
                                        'enum' => SiteOverviewService::BANDS,
                                    ),
                                    'min'   => $count,
                                    'max'   => $count,
                                    'count' => $count,
                                ),
                            ),
                        ),
                        'issue_counts'       => $issues,
                        'issues_by_type'     => array(
                            'type'                 => 'object',
                            'description'          => __( 'Issue counts by issue name, then by post type.', 'statute-seo' ),
                            'additionalProperties' => array(
                                'type'                 => 'object',
                                'additionalProperties' => $count,
                            ),
                        ),
                        'action_items'       => array(
                            'type'  => 'array',
                            'items' => array(
                                'type'       => 'object',
                                'required'   => array( 'issue', 'severity', 'count', 'find_posts' ),
                                'properties' => array(
                                    'issue'      => array(
                                        'type' => 'string',
                                        'enum' => array_keys( $issues['properties'] ),
                                    ),
                                    'severity'   => array(
                                        'type' => 'string',
                                        'enum' => SiteOverviewService::SEVERITIES,
                                    ),
                                    'count'      => $count,
                                    'find_posts' => array(
                                        'type'        => 'object',
                                        'description' => __( 'Input for statute-seo/find-posts that lists the posts of this item.', 'statute-seo' ),
                                    ),
                                ),
                            ),
                        ),
                    ),
                ),
                AbilityDefinition::READ,
                static function (): bool {
                    return DashboardStats::can_view();
                },
                static function () use ( $service ): AbilityOutcome {
                    return AbilityOutcome::of( $service->overview() );
                }
            ),
        );
    }
}
