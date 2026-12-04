<?php
/**
 * Tests for the site overview ability.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Brain\Monkey\Functions;
use Mockery;
use StatuteSeo\Abilities\AbilityRegistrar;
use StatuteSeo\Abilities\AbilityRunner;
use StatuteSeo\Abilities\Definitions\SiteOverviewAbilities;
use StatuteSeo\Abilities\Log\AbilityLogRepository;
use StatuteSeo\Abilities\SiteOverview\SiteOverviewService;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Abilities\Support\CreditGuard;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Services\DashboardStats;

/**
 * Covers registration, the Dashboard permission check, the overview built
 * from the Dashboard numbers and its output schema.
 *
 * @covers \StatuteSeo\Abilities\Definitions\SiteOverviewAbilities
 * @covers \StatuteSeo\Abilities\SiteOverview\SiteOverviewService
 * @covers \StatuteSeo\Services\DashboardStats::can_view
 */
class SiteOverviewAbilitiesTest extends AbilitiesTestCase {

    use MatchesSchema;

    /**
     * Arguments of the `wp_register_ability()` call.
     *
     * @var array<string, mixed>
     */
    private array $registered = array();

    /**
     * Register the ability over mocked Dashboard numbers.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Functions\when( 'wp_register_ability' )->alias(
            function ( string $name, array $args ) {
                $this->registered = $args + array( 'name' => $name );
                return null;
            }
        );

        $stats = Mockery::mock( DashboardStats::class );
        $stats->shouldReceive( 'stats' )->andReturn(
            array(
                'optimized'  => 6,
                'avgScore'   => 58,
                'activeJobs' => 0,
            )
        );
        $stats->shouldReceive( 'score_distribution' )->andReturn(
            array_map(
                static function ( array $range ): array {
                    return array(
                        'label' => 'Range',
                        'min'   => $range[0],
                        'max'   => $range[1],
                        'count' => $range[2],
                        'color' => '#000',
                    );
                },
                array( array( 0, 20, 1 ), array( 21, 40, 2 ), array( 41, 60, 3 ), array( 61, 80, 4 ), array( 81, 100, 0 ) )
            )
        );
        $stats->shouldReceive( 'content_health' )->andReturn(
            array(
                'total'          => 10,
                'optimized'      => 6,
                'missingMeta'    => 0,
                'lowScore'       => 3,
                'noFocusKeyword' => 5,
                'percentages'    => array(),
                'issuesByType'   => array(
                    'missing_focus_keyword' => array( 'post' => 5 ),
                    'missing_meta'          => array( 'post' => 0 ),
                    'low_score'             => array( 'post' => 3 ),
                    'not_optimised'         => array( 'post' => 4 ),
                ),
            )
        );

        $this->enable_modules( array( 'ai-agent-access' ) );
        ( new AbilityRegistrar(
            array( new SiteOverviewAbilities( new SiteOverviewService( $stats ) ) ),
            new AbilityRunner( new CreditGuard( new CloudRequirement( $this->cloud( null ) ) ), new AbilityLogRepository(), new JobRegistry() ),
            new JobRegistry()
        ) )->register();
    }

    /**
     * The ability reads; the Dashboard capability or manage_options may run it.
     *
     * @return void
     */
    public function test_registration_and_permission(): void {
        $this->assertSame( 'statute-seo/get-site-overview', $this->registered['name'] );
        $this->assertTrue( $this->registered['meta']['annotations']['readonly'] );
        $this->assertSame( array(), $this->registered['input_schema']['default'] );

        $this->assertFalse( $this->registered['permission_callback']( array() ) );
        $this->caps = array( 'read', 'statute_seo_dashboard' );
        $this->assertTrue( $this->registered['permission_callback']( array() ) );
        $this->caps = array( 'read', 'manage_options' );
        $this->assertTrue( $this->registered['permission_callback']( null ) );
    }

    /**
     * The overview carries the Authority Score, the bands, the issue counts and the action items in the Dashboard's order.
     *
     * @return void
     */
    public function test_overview(): void {
        $output = $this->registered['execute_callback']( null );

        $this->assertMatchesSchema( $output, $this->registered['output_schema'] );
        $this->assertSame( 58, $output['authority_score'] );
        $this->assertSame( 10, $output['published_posts'] );
        $this->assertSame( array( 'critical', 'poor', 'needs_work', 'good', 'excellent' ), array_column( $output['score_distribution'], 'band' ) );
        $this->assertSame(
            array(
                'missing_focus_keyword' => 5,
                'missing_description'   => 0,
                'low_score'             => 3,
                'missing_title'         => 4,
            ),
            $output['issue_counts']
        );
        $this->assertSame( array( 'post' => 4 ), ( (array) $output['issues_by_type'] )['missing_title'] );

        // Items with a count above zero only, most severe first, each with its find-posts filter.
        $this->assertSame( array( 'missing_focus_keyword', 'low_score', 'missing_title' ), array_column( $output['action_items'], 'issue' ) );
        $this->assertSame( array( 'critical', 'warning', 'info' ), array_column( $output['action_items'], 'severity' ) );
        $this->assertSame( array( 'score_max' => 39 ), $output['action_items'][1]['find_posts'] );
        $this->assertSame( array(), $this->db->rows );
    }
}
