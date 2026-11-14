<?php
/**
 * Tests for the AI run history: sanitizing, storage, job handling, privacy.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use Brain\Monkey\Functions;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Tests\Cloud\StubsPendingJobs;
use StatuteSeo\Writing\HistoryRepository;
use StatuteSeo\Writing\PrivacyEraser;
use StatuteSeo\Writing\PrivacyExporter;
use StatuteSeo\Writing\RunSanitizer;
use StatuteSeo\Writing\WriteJobHandler;
use StatuteSeo\Writing\WriteJobStatus;

/**
 * Covers the run sanitizer, the history repository, the background job handler and status, and the privacy tools.
 *
 * @covers \StatuteSeo\Writing\RunSanitizer
 * @covers \StatuteSeo\Writing\HistoryRepository
 * @covers \StatuteSeo\Writing\WriteJobHandler
 * @covers \StatuteSeo\Writing\WriteJobStatus
 * @covers \StatuteSeo\Writing\PrivacyExporter
 * @covers \StatuteSeo\Writing\PrivacyEraser
 */
class HistoryTest extends WritingTestCase {

    use StubsPendingJobs;

    /**
     * In-memory runs table.
     *
     * @var FakeRunsDb
     */
    private FakeRunsDb $db;

    /**
     * Set up the fake database and the pending job stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->db        = new FakeRunsDb();
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        $this->stub_pending_jobs();
    }

    /**
     * A clean row for a user.
     *
     * @param array<string, mixed> $run Raw run fields.
     * @param int                  $user User ID.
     *
     * @return array<string, mixed> Clean row.
     */
    private function row( array $run, int $user = 4 ): array {
        return ( new RunSanitizer() )->clean( $run, $user );
    }

    /**
     * Output is filtered like post content, counts are bounded and bad values fall back.
     *
     * @return void
     */
    public function test_sanitizer_cleans_a_run(): void {
        $row = $this->row(
            array(
                'cloud_run_id' => 'run_1<script>',
                'kind'         => 'bogus',
                'tool'         => 'Free Form!',
                'tier'         => 'ultra',
                'language'     => 'not a language',
                'status'       => 'weird',
                'output'       => '<p>Hi</p><script>alert(1)</script>',
                'words'        => -5,
                'credits'      => 'many',
                'sources'      => array(
                    array(
                        'url'   => 'https://example.com/a',
                        'title' => '<b>A</b>',
                    ),
                    array( 'url' => 'javascript:alert(1)' ),
                ),
                'input'        => array( 'instruction' => 'Write' ),
            )
        );

        $this->assertSame( 'run_1script', $row['cloud_run_id'] );
        $this->assertSame( 'tool', $row['kind'] );
        $this->assertSame( 'freeform', $row['tool'] );
        $this->assertSame( 'standard', $row['tier'] );
        $this->assertSame( 'auto', $row['language'] );
        $this->assertSame( 'done', $row['status'] );
        $this->assertSame( '<p>Hi</p>', $row['output'] );
        $this->assertSame( 0, $row['words'] );
        $this->assertSame( 0, $row['credits'] );
        $this->assertSame(
            array(
                array(
                    'url'   => 'https://example.com/a',
                    'title' => 'A',
                ),
            ),
            json_decode( $row['sources'], true )
        );
        $this->assertSame( array( 'instruction' => 'Write' ), json_decode( $row['input'], true ) );
        $this->assertSame( 4, $row['user_id'] );
    }

    /**
     * A run with an ID is saved once however many times it is saved.
     *
     * @return void
     */
    public function test_saving_a_run_twice_keeps_one_row(): void {
        $repository = new HistoryRepository();

        $first  = $repository->save(
            $this->row(
                array(
                    'cloud_run_id' => 'run-1',
                    'output'       => 'one',
                    'status'       => 'stopped',
                )
            )
        );
        $second = $repository->save(
            $this->row(
                array(
                    'cloud_run_id' => 'run-1',
                    'output'       => 'one two',
                    'status'       => 'done',
                )
            )
        );

        $this->assertSame( $first, $second );
        $this->assertCount( 1, $this->db->runs );
        $this->assertSame( 'one two', $this->db->runs[ $first ]['output'] );
        $this->assertSame( 'done', $this->db->runs[ $first ]['status'] );
    }

    /**
     * Another user's run with the same ID is a different row.
     *
     * @return void
     */
    public function test_the_same_run_id_for_another_user_is_a_new_row(): void {
        $repository = new HistoryRepository();

        $repository->save( $this->row( array( 'cloud_run_id' => 'run-1' ), 4 ) );
        $repository->save( $this->row( array( 'cloud_run_id' => 'run-1' ), 5 ) );

        $this->assertCount( 2, $this->db->runs );
        $this->assertNull( $repository->find_by_cloud_run_id( 6, 'run-1' ) );
    }

    /**
     * A failed insert saves nothing.
     *
     * @return void
     */
    public function test_a_failed_insert_returns_zero(): void {
        $this->db->fail_insert = true;

        $this->assertSame( 0, ( new HistoryRepository() )->save( $this->row( array() ) ) );
    }

    /**
     * A background job result is saved for the user on the pending job, under the job ID.
     *
     * @return void
     */
    public function test_job_result_is_saved_for_the_pending_job_user(): void {
        $job = array(
            'type'     => 'write',
            'job_id'   => 'job-9',
            'user_id'  => 7,
            'post_id'  => 11,
            'kind'     => 'tool',
            'tool'     => 'freeform',
            'tier'     => 'premium',
            'language' => 'en',
            'input'    => array( 'prompt' => 'Write a haiku' ),
        );

        $this->assertTrue(
            WriteJobHandler::handle(
                $job,
                array(
                    'text'    => 'Old pond',
                    'words'   => 2,
                    'credits' => 1,
                    'user_id' => 99,
                )
            )
        );

        $run = ( new HistoryRepository() )->find_by_cloud_run_id( 7, 'job-9' );
        $this->assertSame( 'Old pond', $run['output'] );
        $this->assertSame( 'done', $run['status'] );
        $this->assertSame( 7, $run['user_id'] );
        $this->assertSame( 11, $run['post_id'] );
        $this->assertSame( 'premium', $run['tier'] );
        $this->assertSame( array( 'prompt' => 'Write a haiku' ), $run['input'] );
    }

    /**
     * A job without a user saves nothing.
     *
     * @return void
     */
    public function test_job_without_a_user_saves_nothing(): void {
        $this->assertFalse( WriteJobHandler::handle( array( 'job_id' => 'job-9' ), array( 'text' => 'x' ) ) );
        $this->assertSame( array(), $this->db->runs );
    }

    /**
     * A failed job is saved as failed, only for write jobs.
     *
     * @return void
     */
    public function test_failed_job_is_saved_as_failed(): void {
        WriteJobHandler::failed(
            'job-1',
            array(
                'type'    => 'faq',
                'user_id' => 7,
            )
        );
        $this->assertSame( array(), $this->db->runs );

        WriteJobHandler::failed(
            'job-2',
            array(
                'type'    => 'write',
                'user_id' => 7,
            )
        );

        $run = ( new HistoryRepository() )->find_by_cloud_run_id( 7, 'job-2' );
        $this->assertSame( 'failed', $run['status'] );
        $this->assertSame( '', $run['output'] );
    }

    /**
     * A late failure notice does not wipe a run that already finished.
     *
     * @return void
     */
    public function test_late_failure_keeps_a_finished_run(): void {
        WriteJobHandler::handle(
            array(
                'job_id'  => 'job-5',
                'user_id' => 7,
            ),
            array( 'text' => 'Kept' )
        );

        WriteJobHandler::failed(
            'job-5',
            array(
                'type'    => 'write',
                'user_id' => 7,
            )
        );

        $run = ( new HistoryRepository() )->find_by_cloud_run_id( 7, 'job-5' );
        $this->assertSame( 'done', $run['status'] );
        $this->assertSame( 'Kept', $run['output'] );
    }

    /**
     * The status is pending while the job waits, done or failed after, and unknown for someone else.
     *
     * @return void
     */
    public function test_job_status(): void {
        $status = new WriteJobStatus( new HistoryRepository() );
        PendingJobs::add(
            'job-3',
            array(
                'type'    => 'write',
                'user_id' => 7,
            )
        );

        $this->assertSame( array( 'status' => 'pending' ), $status->for_user( 7, 'job-3' ) );
        $this->assertSame( array( 'status' => 'unknown' ), $status->for_user( 8, 'job-3' ) );

        WriteJobHandler::handle(
            array(
                'job_id'  => 'job-3',
                'user_id' => 7,
            ),
            array( 'text' => 'Done' )
        );
        PendingJobs::delete( 'job-3' );

        $result = $status->for_user( 7, 'job-3' );
        $this->assertSame( 'done', $result['status'] );
        $this->assertSame( 'Done', $result['run']['output'] );
        $this->assertSame( array( 'status' => 'unknown' ), $status->for_user( 8, 'job-3' ) );
    }

    /**
     * The exporter lists the runs of the user with the email address, and nothing for an unknown email.
     *
     * @return void
     */
    public function test_exporter(): void {
        $repository = new HistoryRepository();
        $repository->save(
            $this->row(
                array(
                    'output' => 'Mine',
                    'tool'   => 'freeform',
                ),
                4
            )
        );
        $repository->save( $this->row( array( 'output' => 'Theirs' ), 5 ) );
        Functions\when( 'get_user_by' )->alias(
            static function ( $field, $email ) {
                return 'me@example.com' === $email ? (object) array( 'ID' => 4 ) : false;
            }
        );
        $exporter = new PrivacyExporter( $repository );

        $export = $exporter->export( 'me@example.com', 1 );

        $this->assertTrue( $export['done'] );
        $this->assertCount( 1, $export['data'] );
        $this->assertSame( 'statute-seo-ai-runs', $export['data'][0]['group_id'] );
        $values = array_column( $export['data'][0]['data'], 'value', 'name' );
        $this->assertSame( 'Mine', $values['Output'] );
        $this->assertSame( array(), $exporter->export( 'nobody@example.com', 1 )['data'] );
        $this->assertArrayHasKey( 'statute-seo-ai-runs', $exporter->register( array() ) );
    }

    /**
     * The eraser deletes the user's runs only, and says it is done.
     *
     * @return void
     */
    public function test_eraser(): void {
        $repository = new HistoryRepository();
        $repository->save( $this->row( array( 'output' => 'Mine' ), 4 ) );
        $repository->save( $this->row( array( 'output' => 'Mine too' ), 4 ) );
        $repository->save( $this->row( array( 'output' => 'Theirs' ), 5 ) );
        Functions\when( 'get_user_by' )->justReturn( (object) array( 'ID' => 4 ) );
        $eraser = new PrivacyEraser( $repository );

        $result = $eraser->erase( 'me@example.com', 1 );

        $this->assertTrue( $result['items_removed'] );
        $this->assertTrue( $result['done'] );
        $this->assertCount( 1, $this->db->runs );
        $this->assertSame( 5, array_values( $this->db->runs )[0]['user_id'] );
        $this->assertArrayHasKey( 'statute-seo-ai-runs', $eraser->register( array() ) );
    }
}
