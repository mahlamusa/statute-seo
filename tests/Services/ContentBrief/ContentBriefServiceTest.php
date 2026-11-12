<?php
/**
 * Tests for ContentBriefService.
 *
 * @package StatuteSeo\Tests\Services\ContentBrief
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services\ContentBrief;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\JobReceipt;
use StatuteSeo\Services\ContentBrief\ContentBriefService;
use StatuteSeo\Services\ContentBrief\ContentBriefStore;
use StatuteSeo\Tests\Services\KeywordResearch\StubsUserMeta;
use WP_Error;

/**
 * Covers starting content briefs.
 *
 * @covers \StatuteSeo\Services\ContentBrief\ContentBriefService
 * @covers \StatuteSeo\Services\ContentBrief\ContentBriefStore
 */
class ContentBriefServiceTest extends TestCase {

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
                'type'       => 'content_brief',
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
     * A brief is submitted for the user and marked pending.
     *
     * @return void
     */
    public function test_brief_is_marked_pending(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'content_brief' )->once()->with( 'trail shoes', 'GB', 'de', 4 )->andReturn( new JobReceipt( 'j1', 'queued', 30 ) );

        $record = ( new ContentBriefService( $api ) )->start( 4, '  trail shoes ', 'gb', 'DE' );

        $this->assertSame( 'pending', $record['status'] );
        $this->assertSame( 'j1', $record['job_id'] );
        $this->assertSame( 'trail shoes', $record['keyword'] );
        $this->assertSame( 'GB', $record['country'] );
    }

    /**
     * A language that is not two letters falls back to English.
     *
     * @return void
     */
    public function test_unknown_language_falls_back_to_english(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'content_brief' )->once()->with( 'shoes', 'US', 'en', 4 )->andReturn( new JobReceipt( 'j1', 'queued', 30 ) );

        $record = ( new ContentBriefService( $api ) )->start( 4, 'shoes', 'US', '' );

        $this->assertSame( 'pending', $record['status'] );
    }

    /**
     * A cached result stored by webhook before the receipt is not reset to pending.
     *
     * @return void
     */
    public function test_cached_result_is_kept(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'content_brief' )->andReturnUsing(
            static function () {
                ContentBriefStore::save(
                    4,
                    array(
                        'status'  => 'completed',
                        'keyword' => 'shoes',
                        'job_id'  => 'j9',
                        'brief'   => array(
                            'outline' => array(
                                array(
                                    'level' => 2,
                                    'text'  => 'Intro',
                                ),
                            ),
                        ),
                    )
                );
                return new JobReceipt( 'j9', 'completed', 0 );
            }
        );

        $record = ( new ContentBriefService( $api ) )->start( 4, 'shoes', 'US', 'en' );

        $this->assertSame( 'completed', $record['status'] );
        $this->assertSame( 'Intro', $record['brief']['outline'][0]['text'] );
    }

    /**
     * A brief whose pending job is already gone is returned as failed.
     *
     * @return void
     */
    public function test_brief_without_pending_job_is_returned_as_failed(): void {
        Functions\when( 'get_transient' )->justReturn( false );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'content_brief' )->andReturn( new JobReceipt( 'j1', 'queued', 30 ) );

        $record = ( new ContentBriefService( $api ) )->start( 4, 'shoes', 'US', 'en' );

        $this->assertSame( 'failed', $record['status'] );
        $this->assertSame( 'pending', ContentBriefStore::get( 4 )['status'] );
    }

    /**
     * An empty or too long keyword, or a bad country, is rejected without calling the cloud.
     *
     * @return void
     */
    public function test_rejects_invalid_input(): void {
        $service = new ContentBriefService( Mockery::mock( ApiClient::class ) );

        $this->assertSame( 'invalid_keyword', $service->start( 4, '   ', 'US', 'en' )->get_error_code() );
        $this->assertSame( 'invalid_keyword', $service->start( 4, str_repeat( 'a', 81 ), 'US', 'en' )->get_error_code() );
        $this->assertSame( 'invalid_country', $service->start( 4, 'shoes', 'USA', 'en' )->get_error_code() );
        $this->assertSame( array(), $this->user_meta );
    }

    /**
     * A cloud without the endpoint reports the brief as not available yet.
     *
     * @return void
     */
    public function test_missing_endpoint_is_not_available(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'content_brief' )->andReturn( new WP_Error( 'api_error', 'Not Found', array( 'status' => 404 ) ) );

        $result = ( new ContentBriefService( $api ) )->start( 4, 'shoes', 'US', 'en' );

        $this->assertSame( 'not_available', $result->get_error_code() );
        $this->assertSame( 404, $result->get_error_data()['status'] );
    }

    /**
     * Live search data that is not configured gets its own error, not an outage.
     *
     * @return void
     */
    public function test_serp_not_configured_is_explained(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'content_brief' )->andReturn(
            new WP_Error(
                'serp_not_configured',
                'Live search results are not available on Statute Cloud yet.',
                array(
                    'status' => 503,
                    'code'   => 'serp_not_configured',
                )
            )
        );

        $result = ( new ContentBriefService( $api ) )->start( 4, 'shoes', 'US', 'en' );

        $this->assertSame( 'serp_not_configured', $result->get_error_code() );
        $this->assertSame( 503, $result->get_error_data()['status'] );
        $this->assertStringContainsString( 'No credits were charged', $result->get_error_message() );
        $this->assertSame( array(), $this->user_meta );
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
        $api->shouldReceive( 'content_brief' )->andReturn( $error );

        $this->assertSame( $error, ( new ContentBriefService( $api ) )->start( 4, 'shoes', 'US', 'en' ) );
    }
}
