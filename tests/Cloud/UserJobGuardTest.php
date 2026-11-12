<?php
/**
 * Tests for UserJobGuard.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Jobs\UserJobGuard;

/**
 * Covers the late-result guard shared by per-user cloud job records.
 *
 * @covers \StatuteSeo\Cloud\Jobs\UserJobGuard
 */
class UserJobGuardTest extends TestCase {

    /**
     * A stored record.
     *
     * @param string $job_id     Job the record belongs to.
     * @param string $status     Record status.
     * @param int    $updated_at When the record was saved.
     *
     * @return array<string, mixed> Record.
     */
    private function record( string $job_id, string $status, int $updated_at ): array {
        return array(
            'job_id'     => $job_id,
            'status'     => $status,
            'updated_at' => $updated_at,
        );
    }

    /**
     * Any job may write a record that holds no job yet.
     *
     * @return void
     */
    public function test_empty_record_is_writable(): void {
        $this->assertTrue( UserJobGuard::is_current( $this->record( '', 'idle', 0 ), 'j1', array( 'submitted_at' => 100 ) ) );
    }

    /**
     * A job may write its own record.
     *
     * @return void
     */
    public function test_own_record_is_writable(): void {
        $this->assertTrue( UserJobGuard::is_current( $this->record( 'j1', 'pending', 500 ), 'j1', array( 'submitted_at' => 100 ) ) );
    }

    /**
     * A job may not overwrite another run that is still pending.
     *
     * @return void
     */
    public function test_newer_pending_run_is_kept(): void {
        $this->assertFalse( UserJobGuard::is_current( $this->record( 'j2', 'pending', 50 ), 'j1', array( 'submitted_at' => 100 ) ) );
    }

    /**
     * A job may not overwrite a run saved after it was submitted.
     *
     * @return void
     */
    public function test_run_saved_after_submit_is_kept(): void {
        $this->assertFalse( UserJobGuard::is_current( $this->record( 'j2', 'completed', 200 ), 'j1', array( 'submitted_at' => 100 ) ) );
    }

    /**
     * A job may replace a finished run saved before it was submitted.
     *
     * @return void
     */
    public function test_older_finished_run_is_replaced(): void {
        $this->assertTrue( UserJobGuard::is_current( $this->record( 'j2', 'failed', 100 ), 'j1', array( 'submitted_at' => 100 ) ) );
    }
}
