<?php
/**
 * Tests for KeywordResearchService.
 *
 * @package StatuteSeo\Tests\Services\KeywordResearch
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services\KeywordResearch;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\JobReceipt;
use StatuteSeo\Services\KeywordResearch\KeywordResearchService;
use StatuteSeo\Services\KeywordResearch\KeywordResearchStore;
use WP_Error;

/**
 * Covers starting keyword research runs.
 *
 * @covers \StatuteSeo\Services\KeywordResearch\KeywordResearchService
 */
class KeywordResearchServiceTest extends TestCase {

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
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        $this->stub_user_meta();
        // The API client stores the pending job when it submits one.
        Functions\when( 'get_option' )->justReturn( '' );
        Functions\when( 'get_transient' )->justReturn(
            array(
                'type'       => 'keyword_research',
                'connection' => '',
            )
        );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * An AI run is submitted for the user and marked pending.
     *
     * @return void
     */
    public function test_ai_run_is_marked_pending(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'keyword_research' )->once()->with( 'running shoes', 4 )->andReturn( new JobReceipt( 'j1', 'queued', 10 ) );

        $record = ( new KeywordResearchService( $api ) )->start( 4, '  running shoes ', 'ai' );

        $this->assertSame( 'pending', $record['status'] );
        $this->assertSame( 'j1', $record['job_id'] );
        $this->assertSame( 'running shoes', $record['seed'] );
        $this->assertSame( 'ai', $record['source'] );
    }

    /**
     * A DataForSEO run goes to the keyword ideas endpoint.
     *
     * @return void
     */
    public function test_dataforseo_run_uses_keyword_ideas(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'dataforseo_keyword_ideas' )->once()->with( 'shoes', 4 )->andReturn( new JobReceipt( 'j2', 'queued', 12 ) );

        $record = ( new KeywordResearchService( $api ) )->start( 4, 'shoes', 'dataforseo' );

        $this->assertSame( 'dataforseo', $record['source'] );
        $this->assertSame( 'pending', $record['status'] );
    }

    /**
     * An empty or too long seed is rejected without calling the cloud.
     *
     * @return void
     */
    public function test_rejects_invalid_seed(): void {
        $api     = Mockery::mock( ApiClient::class );
        $service = new KeywordResearchService( $api );

        $this->assertSame( 'invalid_seed', $service->start( 4, '   ', 'ai' )->get_error_code() );
        $this->assertSame( 'invalid_seed', $service->start( 4, str_repeat( 'a', 81 ), 'ai' )->get_error_code() );
        $this->assertSame( array(), $this->user_meta );
    }

    /**
     * A cloud without the endpoint reports the source as not available yet.
     *
     * @return void
     */
    public function test_missing_endpoint_is_not_available(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'dataforseo_keyword_ideas' )->andReturn( new WP_Error( 'api_error', 'Not Found', array( 'status' => 404 ) ) );

        $result = ( new KeywordResearchService( $api ) )->start( 4, 'shoes', 'dataforseo' );

        $this->assertSame( 'not_available', $result->get_error_code() );
        $this->assertSame( 404, $result->get_error_data()['status'] );
    }

    /**
     * Other cloud errors pass through for the error mapper.
     *
     * @return void
     */
    public function test_plan_gate_passes_through(): void {
        $error = new WP_Error(
            'upgrade_required',
            'Upgrade',
            array(
                'status' => 426,
                'code'   => 'plan_upgrade_required',
            )
        );
        $api   = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'dataforseo_keyword_ideas' )->andReturn( $error );

        $this->assertSame( $error, ( new KeywordResearchService( $api ) )->start( 4, 'shoes', 'dataforseo' ) );
    }

    /**
     * A cached result that arrived before the receipt is kept, not reset to pending.
     *
     * @return void
     */
    public function test_keeps_a_result_that_arrived_first(): void {
        KeywordResearchStore::save(
            4,
            array(
                'status'   => 'completed',
                'job_id'   => 'j1',
                'seed'     => 'shoes',
                'keywords' => array( array( 'term' => 'shoes' ) ),
            )
        );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'keyword_research' )->andReturn( new JobReceipt( 'j1', 'queued', 0 ) );

        $record = ( new KeywordResearchService( $api ) )->start( 4, 'shoes', 'ai' );

        $this->assertSame( 'completed', $record['status'] );
        $this->assertCount( 1, $record['keywords'] );
    }

    /**
     * A run whose pending job is already gone is returned as failed.
     *
     * @return void
     */
    public function test_run_without_pending_job_is_returned_as_failed(): void {
        Functions\when( 'get_transient' )->justReturn( false );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'keyword_research' )->andReturn( new JobReceipt( 'j1', 'queued', 10 ) );

        $record = ( new KeywordResearchService( $api ) )->start( 4, 'shoes', 'ai' );

        $this->assertSame( 'failed', $record['status'] );
        $this->assertSame( 'pending', KeywordResearchStore::get( 4 )['status'] );
    }
}
