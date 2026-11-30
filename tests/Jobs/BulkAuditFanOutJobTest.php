<?php
/**
 * Tests for the job that queues the audits of a bulk audit.
 *
 * @package StatuteSeo\Tests\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Jobs;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Jobs\BulkAuditFanOutJob;
use StatuteSeo\Jobs\RunAuditJob;

/**
 * BulkAuditFanOutJob test suite.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Jobs\BulkAuditFanOutJob
 */
class BulkAuditFanOutJobTest extends TestCase {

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
     * The job carries the posts as one argument, in the audit group.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_args_are_the_posts(): void {
        $job = new BulkAuditFanOutJob( array( 4, 9 ) );

        $this->assertSame( array( array( 4, 9 ) ), $job->get_args() );
        $this->assertSame( ( new RunAuditJob() )->get_group(), $job->get_group() );
    }

    /**
     * Handling the job queues one audit per post and ignores IDs that are not positive.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_queues_one_audit_per_post(): void {
        $queued = array();
        Functions\when( 'absint' )->alias(
            static function ( $value ): int {
                return abs( (int) $value );
            }
        );
        Functions\when( 'as_enqueue_async_action' )->alias(
            static function ( $hook, $args, $group ) use ( &$queued ) {
                $queued[] = array( $hook, $args, $group );
                return 1;
            }
        );

        ( new BulkAuditFanOutJob() )->handle( array( 4, '9', 0 ) );

        $this->assertSame(
            array(
                array( 'statute_seo_run_audit_post', array( 4 ), 'statute-seo-audit' ),
                array( 'statute_seo_run_audit_post', array( 9 ), 'statute-seo-audit' ),
            ),
            $queued
        );
    }
}
