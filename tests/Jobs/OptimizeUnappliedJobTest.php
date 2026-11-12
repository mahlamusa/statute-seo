<?php
/**
 * Tests for the job that reports dropped optimize content edits.
 *
 * @package StatuteSeo\Tests\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Jobs;

use Brain\Monkey;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\OptimizeUnappliedJob;

/**
 * OptimizeUnappliedJob test suite.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Jobs\OptimizeUnappliedJob
 */
class OptimizeUnappliedJobTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * The job is queued in the AI group with the job ID and the post.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_args_are_job_and_post(): void {
        $job = new OptimizeUnappliedJob( 'j1', 4 );

        $this->assertSame( array( 'j1', 4 ), $job->get_args() );
        $this->assertSame( JobDispatcher::GROUP_AI, $job->get_group() );
    }

    /**
     * Nothing is reported without a job ID or a post.
     *
     * The plugin is not booted here, so building the reporter would fail.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_does_nothing_without_job_or_post(): void {
        $job = new OptimizeUnappliedJob();
        $job->handle( '', 4 );
        $job->handle( 'j1', 0 );

        $this->addToAssertionCount( 1 );
    }
}
