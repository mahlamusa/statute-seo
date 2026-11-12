<?php
/**
 * Tests for UserJobStatus.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Jobs\UserJobStatus;
use StatuteSeo\Cloud\PendingJobs;

/**
 * Covers reporting a per-user run as failed once its pending job is gone.
 *
 * @covers \StatuteSeo\Cloud\Jobs\UserJobStatus
 */
class UserJobStatusTest extends TestCase {

    use StubsPendingJobs;

    /**
     * Set up Brain\Monkey and the transient stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        $this->stub_pending_jobs();
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * A record.
     *
     * @param string $status Record status.
     * @param string $job_id Job the record belongs to.
     *
     * @return array<string, mixed> Record.
     */
    private function record( string $status, string $job_id ): array {
        return array(
            'status'  => $status,
            'job_id'  => $job_id,
            'seed'    => 'shoes',
            'message' => '',
        );
    }

    /**
     * A pending run whose pending job is gone is reported as failed with a message.
     *
     * @return void
     */
    public function test_pending_run_without_pending_job_is_failed(): void {
        $record = UserJobStatus::present( $this->record( 'pending', 'j1' ) );

        $this->assertSame( 'failed', $record['status'] );
        $this->assertNotSame( '', $record['message'] );
        $this->assertSame( 'shoes', $record['seed'] );
        $this->assertSame( 'j1', $record['job_id'] );
    }

    /**
     * A pending run whose pending job is still stored stays pending.
     *
     * @return void
     */
    public function test_pending_run_with_pending_job_stays_pending(): void {
        PendingJobs::add( 'j1', array( 'type' => 'keyword_research' ) );

        $this->assertSame( $this->record( 'pending', 'j1' ), UserJobStatus::present( $this->record( 'pending', 'j1' ) ) );
    }

    /**
     * Finished, idle and job-less records are returned unchanged.
     *
     * @dataProvider unchanged_cases
     *
     * @param string $status Record status.
     * @param string $job_id Job the record belongs to.
     *
     * @return void
     */
    public function test_other_records_are_unchanged( string $status, string $job_id ): void {
        $this->assertSame( $this->record( $status, $job_id ), UserJobStatus::present( $this->record( $status, $job_id ) ) );
    }

    /**
     * Records that are not a pending run with a job.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function unchanged_cases(): array {
        return array(
            'completed'          => array( 'completed', 'j1' ),
            'failed'             => array( 'failed', 'j1' ),
            'idle'               => array( 'idle', '' ),
            'pending without id' => array( 'pending', '' ),
        );
    }
}
