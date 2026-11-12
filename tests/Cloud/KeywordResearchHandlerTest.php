<?php
/**
 * Tests for KeywordResearchHandler.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Jobs\KeywordResearchHandler;
use StatuteSeo\Services\KeywordResearch\KeywordResearchStore;
use StatuteSeo\Tests\Services\KeywordResearch\StubsUserMeta;

/**
 * Covers storing keyword research webhook results per user.
 *
 * @covers \StatuteSeo\Cloud\Jobs\KeywordResearchHandler
 * @covers \StatuteSeo\Services\KeywordResearch\KeywordResearchStore
 */
class KeywordResearchHandlerTest extends TestCase {

    use StubsUserMeta;

    /**
     * Set up Brain\Monkey and the meta stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_text_field' )->alias( 'trim' );
        $this->stub_user_meta();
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
     * Mark a run pending for a user, as the service does.
     *
     * @param int    $user_id User ID.
     * @param string $job_id  Job ID.
     * @param string $source  Source.
     *
     * @return void
     */
    private function pending( int $user_id, string $job_id, string $source = 'ai' ): void {
        KeywordResearchStore::save(
            $user_id,
            array(
                'status' => 'pending',
                'source' => $source,
                'seed'   => 'shoes',
                'job_id' => $job_id,
            )
        );
    }

    /**
     * An AI result is stored for the user on the pending job, not the user in the payload.
     *
     * @return void
     */
    public function test_stores_ai_rows_for_the_job_user(): void {
        $this->pending( 7, 'j1' );

        $handled = KeywordResearchHandler::handle(
            array(
                'job_id'  => 'j1',
                'user_id' => 7,
            ),
            array(
                'user_id'  => 1,
                'keywords' => array(
                    array(
                        'term'          => 'running shoes',
                        'search_volume' => 1200,
                        'difficulty'    => 40,
                        'intent'        => 'Commercial',
                        'cpc'           => 1.5,
                        'trend'         => array( 1, 2 ),
                    ),
                ),
            )
        );

        $this->assertTrue( $handled );
        $this->assertArrayNotHasKey( 1, $this->user_meta );
        $record = KeywordResearchStore::get( 7 );
        $this->assertSame( 'completed', $record['status'] );
        $this->assertSame( 'shoes', $record['seed'] );
        $this->assertSame( 'ai', $record['source'] );
        $this->assertSame(
            array(
                array(
                    'term'          => 'running shoes',
                    'search_volume' => 1200,
                    'difficulty'    => 40,
                    'intent'        => 'commercial',
                    'cpc'           => 1.5,
                ),
            ),
            $record['keywords']
        );
    }

    /**
     * DataForSEO rows use `keyword`; they are renamed, de-duplicated and clamped.
     *
     * @return void
     */
    public function test_normalises_dataforseo_rows(): void {
        $this->pending( 3, 'j2', 'dataforseo' );

        KeywordResearchHandler::handle(
            array(
                'job_id'  => 'j2',
                'user_id' => 3,
            ),
            array(
                'seed_keyword' => 'shoes',
                'keywords'     => array(
                    array(
                        'keyword'       => 'Trail shoes',
                        'search_volume' => -5,
                        'difficulty'    => 140,
                        'intent'        => 'unknown',
                    ),
                    array( 'keyword' => 'trail shoes' ),
                    array( 'keyword' => '' ),
                    'junk',
                ),
            )
        );

        $this->assertSame(
            array(
                array(
                    'term'          => 'Trail shoes',
                    'search_volume' => 0,
                    'difficulty'    => 100,
                    'intent'        => '',
                    'cpc'           => 0.0,
                ),
            ),
            KeywordResearchStore::get( 3 )['keywords']
        );
    }

    /**
     * A job without a user cannot be stored and reports failure.
     *
     * @return void
     */
    public function test_job_without_user_fails(): void {
        $this->assertFalse( KeywordResearchHandler::handle( array( 'job_id' => 'j3' ), array( 'keywords' => array() ) ) );
        $this->assertSame( array(), $this->user_meta );
    }

    /**
     * A late result does not overwrite a newer run that is still pending.
     *
     * @return void
     */
    public function test_late_result_does_not_overwrite_a_newer_pending_run(): void {
        $this->pending( 7, 'newer' );

        $handled = KeywordResearchHandler::handle(
            array(
                'job_id'  => 'older',
                'user_id' => 7,
            ),
            array( 'keywords' => array( array( 'term' => 'x' ) ) )
        );

        $this->assertTrue( $handled );
        $this->assertSame( 'pending', KeywordResearchStore::get( 7 )['status'] );
        $this->assertSame( 'newer', KeywordResearchStore::get( 7 )['job_id'] );
    }

    /**
     * A late result does not overwrite a newer run that completed after it was submitted.
     *
     * @return void
     */
    public function test_late_result_does_not_overwrite_a_newer_completed_run(): void {
        $this->user_meta[7][ KeywordResearchStore::META_KEY ] = array(
            'status'     => 'completed',
            'job_id'     => 'newer',
            'keywords'   => array( array( 'term' => 'kept' ) ),
            'updated_at' => 2000,
        );

        KeywordResearchHandler::handle(
            array(
                'job_id'       => 'older',
                'user_id'      => 7,
                'submitted_at' => 1000,
            ),
            array( 'keywords' => array( array( 'term' => 'late' ) ) )
        );

        $this->assertSame( 'kept', KeywordResearchStore::get( 7 )['keywords'][0]['term'] );
    }

    /**
     * A result replaces a run saved before its job was submitted.
     *
     * @return void
     */
    public function test_result_replaces_an_older_run(): void {
        $this->user_meta[7][ KeywordResearchStore::META_KEY ] = array(
            'status'     => 'completed',
            'job_id'     => 'previous',
            'updated_at' => 1000,
        );

        KeywordResearchHandler::handle(
            array(
                'job_id'       => 'cached',
                'user_id'      => 7,
                'submitted_at' => 1500,
            ),
            array( 'keywords' => array( array( 'term' => 'fresh' ) ) )
        );

        $this->assertSame( 'cached', KeywordResearchStore::get( 7 )['job_id'] );
        $this->assertSame( 'fresh', KeywordResearchStore::get( 7 )['keywords'][0]['term'] );
    }

    /**
     * A DataForSEO run that failed on Statute Cloud says no credits were charged.
     *
     * @return void
     */
    public function test_failed_dataforseo_run_is_recorded(): void {
        $this->pending( 5, 'j4', 'dataforseo' );

        KeywordResearchHandler::failed(
            'j4',
            array(
                'type'    => 'dataforseo_keyword_ideas',
                'user_id' => 5,
            ),
            array( 'error' => array( 'code' => 'job_failed' ) )
        );

        $record = KeywordResearchStore::get( 5 );
        $this->assertSame( 'failed', $record['status'] );
        $this->assertStringContainsString( 'No credits were charged', $record['message'] );
        $this->assertSame( 'dataforseo', $record['source'] );
    }

    /**
     * A result this site could not store was charged, so its message makes no credit claim.
     *
     * @return void
     */
    public function test_result_not_stored_makes_no_credit_claim(): void {
        $this->pending( 5, 'j6', 'ai' );

        KeywordResearchHandler::failed(
            'j6',
            array(
                'type'    => 'keyword_research',
                'user_id' => 5,
            ),
            array( 'error' => array( 'code' => 'handler_exception' ) )
        );

        $record = KeywordResearchStore::get( 5 );
        $this->assertSame( 'failed', $record['status'] );
        $this->assertStringContainsString( 'could not save', $record['message'] );
        $this->assertStringNotContainsString( 'credits', $record['message'] );
    }

    /**
     * Failures of other job types are ignored.
     *
     * @return void
     */
    public function test_failed_ignores_other_job_types(): void {
        KeywordResearchHandler::failed(
            'j5',
            array(
                'type'    => 'optimize',
                'user_id' => 5,
            ),
            array( 'error' => array( 'code' => 'job_failed' ) )
        );

        $this->assertSame( array(), $this->user_meta );
    }

    /**
     * A user who never ran research gets an idle record.
     *
     * @return void
     */
    public function test_store_returns_idle_record_by_default(): void {
        $record = KeywordResearchStore::get( 9 );

        $this->assertSame( 'idle', $record['status'] );
        $this->assertSame( array(), $record['keywords'] );
    }
}
