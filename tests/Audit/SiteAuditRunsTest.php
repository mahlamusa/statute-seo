<?php
/**
 * Tests for SiteAuditRuns.
 *
 * @package StatuteSeo\Tests\Audit
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Audit;

use Brain\Monkey;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Audit\SiteAuditEngine;
use StatuteSeo\Audit\SiteAuditRuns;

/**
 * Starting an audit, the state of a run and the shape of the report.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Audit\SiteAuditRuns
 */
class SiteAuditRunsTest extends TestCase {

    /**
     * Set up Brain Monkey.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    /**
     * Tear down Brain Monkey and Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * An engine whose status changes after each start.
     *
     * @param array<int, array<string, mixed>> $statuses Status answers, in order; the last repeats.
     * @param array<string, mixed>|null        $started  Answer of start_audit(), or null when it must not be called.
     * @param array<string, mixed>             $results  Stored results.
     *
     * @return SiteAuditEngine Engine.
     */
    private function engine( array $statuses, ?array $started = null, array $results = array() ): SiteAuditEngine {
        $engine = Mockery::mock( SiteAuditEngine::class );
        $engine->shouldReceive( 'get_status' )->andReturnValues( $statuses );
        $engine->shouldReceive( 'get_results' )->andReturn( $results );
        if ( null === $started ) {
            $engine->shouldNotReceive( 'start_audit' );
        } else {
            $engine->shouldReceive( 'start_audit' )->once()->andReturn( $started );
        }

        return $engine;
    }

    /**
     * A status.
     *
     * @param string $state      State.
     * @param string $started_at Start time.
     * @param int    $completed  Posts done.
     *
     * @return array<string, mixed> Status.
     */
    private static function engine_status( string $state, string $started_at = 't1', int $completed = 0 ): array {
        return array(
            'state'      => $state,
            'total'      => 4,
            'completed'  => $completed,
            'current'    => '',
            'started_at' => $started_at,
        );
    }

    /**
     * Start queues a new run and answers its start time.
     *
     * @return void
     */
    public function test_start_queues_a_run(): void {
        $runs = new SiteAuditRuns( $this->engine( array( self::engine_status( 'complete', 't0' ), self::engine_status( 'running', 't1' ) ), array( 'success' => true ) ) );

        $this->assertSame(
            array(
                'started_at'      => 't1',
                'already_running' => false,
            ),
            $runs->start()
        );
    }

    /**
     * Start while a run is running answers that run and starts nothing.
     *
     * @return void
     */
    public function test_start_follows_the_running_run(): void {
        $runs = new SiteAuditRuns( $this->engine( array( self::engine_status( 'running', 't1' ) ) ) );

        $this->assertSame(
            array(
                'started_at'      => 't1',
                'already_running' => true,
            ),
            $runs->start()
        );
    }

    /**
     * Start answers null when there is nothing to audit.
     *
     * @return void
     */
    public function test_start_without_posts(): void {
        $runs = new SiteAuditRuns( $this->engine( array( self::engine_status( 'idle', '' ) ), array( 'success' => false ) ) );

        $this->assertNull( $runs->start() );
    }

    /**
     * A run reports queued, then running, then complete with the report, or cancelled once replaced.
     *
     * @return void
     */
    public function test_run_status(): void {
        $this->assertSame( 'queued', ( new SiteAuditRuns( $this->engine( array( self::engine_status( 'running' ) ) ) ) )->run_status( 't1' )['status'] );
        $this->assertSame( 'running', ( new SiteAuditRuns( $this->engine( array( self::engine_status( 'running', 't1', 2 ) ) ) ) )->run_status( 't1' )['status'] );

        $results  = array(
            'health_score' => 90,
            'total_posts'  => 4,
            'started_at'   => 't1',
        );
        $complete = ( new SiteAuditRuns( $this->engine( array( self::engine_status( 'complete' ) ), null, $results ) ) )->run_status( 't1' );
        $this->assertSame( 'complete', $complete['status'] );
        $this->assertSame( 90, $complete['result']['health_score'] );
        $this->assertSame( 4, $complete['progress']['total'] );

        $this->assertSame( array( 'status' => 'cancelled' ), ( new SiteAuditRuns( $this->engine( array( self::engine_status( 'running', 't2' ) ), null, $results ) ) )->run_status( 't0' ) );
    }

    /**
     * Before the first audit the report is empty, with null scores.
     *
     * @return void
     */
    public function test_report_before_the_first_audit(): void {
        $report = ( new SiteAuditRuns( $this->engine( array( self::engine_status( 'idle', '' ) ) ) ) )->report( '', 1, 20 );

        $this->assertSame( 'idle', $report['state'] );
        $this->assertNull( $report['health_score'] );
        $this->assertNull( $report['completed_at'] );
        $this->assertSame( array(), $report['issues'] );
    }

    /**
     * Issues name what they affect: users, terms, posts, or the site when they list nothing.
     *
     * @return void
     */
    public function test_report_names_the_object_type(): void {
        $results = array(
            'issues' => array(
                'critical' => array(
                    array(
                        'type'  => 'no_ssl',
                        'posts' => array(),
                    ),
                ),
                'warning'  => array(
                    array(
                        'type'  => 'users_missing_seo_title',
                        'posts' => array( array( 'id' => 2 ) ),
                    ),
                    array(
                        'type'  => 'terms_missing_meta_description',
                        'posts' => array( array( 'id' => 3 ) ),
                    ),
                    array(
                        'type'  => 'thin_content',
                        'posts' => array(
                            array(
                                'id'     => 4,
                                'detail' => '120 words',
                            ),
                        ),
                    ),
                ),
            ),
        );

        $issues = ( new SiteAuditRuns( $this->engine( array( self::engine_status( 'complete' ) ), null, $results ) ) )->report( '', 1, 20 )['issues'];

        $this->assertSame( array( 'site', 'user', 'term', 'post' ), array_column( $issues, 'object_type' ) );
        $this->assertSame( '120 words', $issues[3]['items'][0]['detail'] );
    }
}
