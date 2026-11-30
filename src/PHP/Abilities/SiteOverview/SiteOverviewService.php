<?php
/**
 * What the site overview ability reports.
 *
 * @package StatuteSeo\Abilities\SiteOverview
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\SiteOverview;

use StatuteSeo\Abilities\PostSeo\PostSeoAbilityService;
use StatuteSeo\Services\DashboardStats;
use StatuteSeo\Services\SeoFilterQuery;

defined( 'ABSPATH' ) || exit;

/**
 * The Dashboard numbers for an AI agent: the Authority Score, the score
 * distribution, the issue counts and the action items, each item with the
 * `find-posts` filter that lists its posts.
 *
 * Reads {@see DashboardStats}, as the Dashboard does. The action items
 * follow the Dashboard's order (the filter key order) and severity.
 *
 * @since 1.0.0
 */
class SiteOverviewService {

    /**
     * Score bands of the distribution, lowest first.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const BANDS = array( 'critical', 'poor', 'needs_work', 'good', 'excellent' );

    /**
     * Action item severities.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const SEVERITIES = array( 'critical', 'warning', 'info' );

    /**
     * Severity of the action item of each Dashboard filter, as the Dashboard shows it.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private const SEVERITY = array(
        'missing_focus_keyword' => 'critical',
        'missing_meta'          => 'warning',
        'low_score'             => 'warning',
        'not_optimised'         => 'info',
    );

    /**
     * Dashboard numbers.
     *
     * @since 1.0.0
     *
     * @var DashboardStats
     */
    private DashboardStats $stats;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param DashboardStats $stats Dashboard numbers.
     */
    public function __construct( DashboardStats $stats ) {
        $this->stats = $stats;
    }

    /**
     * The overview.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> Output of the site overview ability.
     */
    public function overview(): array {
        $stats  = $this->stats->stats();
        $health = $this->stats->content_health();

        $distribution = array();
        foreach ( array_values( $this->stats->score_distribution() ) as $index => $range ) {
            $distribution[] = array(
                'band'  => self::BANDS[ $index ] ?? (string) $index,
                'min'   => (int) $range['min'],
                'max'   => (int) $range['max'],
                'count' => (int) $range['count'],
            );
        }

        $issues = array(
            'missing_focus_keyword' => (int) $health['noFocusKeyword'],
            'missing_description'   => (int) $health['missingMeta'],
            'low_score'             => (int) $health['lowScore'],
            'missing_title'         => (int) $health['total'] - (int) $health['optimized'],
        );

        $by_type = array();
        foreach ( (array) $health['issuesByType'] as $filter => $counts ) {
            $by_type[ self::issue_name( (string) $filter ) ] = array_map( 'intval', (array) $counts );
        }

        return array(
            'authority_score'    => (int) $stats['avgScore'],
            'published_posts'    => (int) $health['total'],
            'optimized_posts'    => (int) $health['optimized'],
            'score_distribution' => $distribution,
            'issue_counts'       => $issues,
            'issues_by_type'     => (object) $by_type,
            'action_items'       => self::action_items( $issues ),
        );
    }

    /**
     * The action items with a count above zero, in the Dashboard's order.
     *
     * @since 1.0.0
     *
     * @param array<string, int> $issues Issue counts by name.
     *
     * @return array<int, array{issue: string, severity: string, count: int, find_posts: array<string, mixed>}> Items.
     */
    private static function action_items( array $issues ): array {
        $out = array();
        foreach ( SeoFilterQuery::KEYS as $filter ) {
            $issue = self::issue_name( $filter );
            if ( $issues[ $issue ] > 0 ) {
                $out[] = array(
                    'issue'      => $issue,
                    'severity'   => self::SEVERITY[ $filter ],
                    'count'      => $issues[ $issue ],
                    'find_posts' => 'low_score' === $filter ? array( 'score_max' => SeoFilterQuery::LOW_SCORE - 1 ) : array( $issue => true ),
                );
            }
        }

        return $out;
    }

    /**
     * The issue name the overview uses for a Dashboard filter key.
     *
     * @since 1.0.0
     *
     * @param string $filter Filter key from {@see SeoFilterQuery::KEYS}.
     *
     * @return string Issue name, the `find-posts` flag of the filter where it has one.
     */
    private static function issue_name( string $filter ): string {
        $flag = array_search( $filter, PostSeoAbilityService::SEO_FILTER_FLAGS, true );

        return false === $flag ? $filter : $flag;
    }
}
