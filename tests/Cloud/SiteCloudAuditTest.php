<?php
/**
 * Tests for SiteCloudAudit and CloudAuditRun.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\CloudAuditRun;
use StatuteSeo\Cloud\JobReceipt;
use StatuteSeo\Cloud\Jobs\CloudAuditHandler;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Cloud\SiteCloudAudit;
use WP_Error;

/**
 * Covers submitting the site-level cloud audit and reporting its state.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Cloud\SiteCloudAudit
 * @covers \StatuteSeo\Cloud\CloudAuditRun
 */
class SiteCloudAuditTest extends TestCase {

    use StubsPendingJobs;

    /**
     * Options keyed by name.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Set up Brain\Monkey and in-memory options.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->options = array();
        $this->stub_pending_jobs();
        $GLOBALS['wpdb'] = new FakeClaimDb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Holds the start lock.

        Functions\when( '__' )->returnArg();
        Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
        Functions\when( 'current_time' )->justReturn( '2026-11-10 08:30:00' );
        Functions\when( 'sanitize_text_field' )->alias( 'trim' );
        Functions\when( 'esc_url_raw' )->alias(
            function ( $url, $protocols = null ) {
                $allowed = $protocols ?? array( 'http', 'https', 'ftp', 'mailto' );
                $scheme  = strtolower( (string) strtok( $url, ':' ) );
                return in_array( $scheme, $allowed, true ) ? $url : '';
            }
        );
        Functions\when( 'is_wp_error' )->alias(
            function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'get_option' )->alias(
            function ( $key, $fallback = false ) {
                return $this->options[ $key ] ?? $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $key, $value ) {
                $this->options[ $key ] = $value;
                return true;
            }
        );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Holds the start lock.
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * A stored cloud audit webhook payload.
     *
     * @since 1.0.0
     *
     * @param string $job_id Job ID of the payload.
     *
     * @return array<string, mixed>
     */
    private function stored_payload( string $job_id ): array {
        return array(
            'job_id'      => $job_id,
            'type'        => 'cloud_audit',
            'post_id'     => 0,
            'result'      => array(
                'audited_at'   => '2026-11-10T08:31:00Z',
                'site_url'     => 'https://example.test/',
                'summary'      => array(
                    'authority'                 => 42,
                    'backlinks'                 => '1200',
                    'referring_domains'         => null,
                    'organic_traffic_estimate'  => 3400,
                    'organic_keywords_estimate' => 'n/a',
                ),
                'top_pages'    => array(
                    array(
                        'url'               => 'https://example.test/guide',
                        'estimated_traffic' => 900,
                        'top_keyword'       => 'seo guide',
                    ),
                    array( 'url' => 'javascript:alert(1)' ),
                    array( 'url' => 'ftp://example.test/file' ),
                    'not-a-row',
                ),
                'top_keywords' => array(
                    array(
                        'keyword'           => 'seo guide',
                        'position'          => 4,
                        'estimated_traffic' => 800,
                        'url'               => 'https://example.test/guide',
                    ),
                    array( 'position' => 2 ),
                    array(
                        'keyword' => 'mail us',
                        'url'     => 'mailto:hi@example.test',
                    ),
                ),
            ),
            'received_at' => '2026-11-10 08:31:05',
        );
    }

    /**
     * Build the service with a mocked API client.
     *
     * @since 1.0.0
     *
     * @param ApiClient|null $api API client mock.
     *
     * @return SiteCloudAudit
     */
    private function service( ?ApiClient $api = null ): SiteCloudAudit {
        return new SiteCloudAudit( $api ?? Mockery::mock( ApiClient::class ), new CloudAuditRun() );
    }

    /**
     * Nothing stored and nothing started reads as idle.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_state_is_idle_without_a_run_or_result(): void {
        $state = $this->service()->state();

        $this->assertSame( 'idle', $state['status'] );
        $this->assertNull( $state['audit'] );
        $this->assertSame( '', $state['started_at'] );
    }

    /**
     * A stored result is shown with its metrics as integers or null and only usable rows.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_state_presents_the_stored_result(): void {
        $this->options[ CloudAuditHandler::SITE_OPTION_KEY ] = $this->stored_payload( 'job-1' );
        $this->options[ CloudAuditRun::OPTION_KEY ]          = array(
            'job_id'     => 'job-1',
            'started_at' => '2026-11-10 08:30:00',
        );

        $state = $this->service()->state();

        $this->assertSame( 'completed', $state['status'] );
        $this->assertSame( '2026-11-10T08:30:00+00:00', $state['started_at'] );
        $this->assertSame(
            array(
                'authority'                 => 42,
                'backlinks'                 => 1200,
                'referring_domains'         => null,
                'organic_traffic_estimate'  => 3400,
                'organic_keywords_estimate' => null,
            ),
            $state['audit']['summary']
        );
        $this->assertSame( '2026-11-10T08:31:00Z', $state['audit']['audited_at'] );
        $this->assertSame(
            array(
                array(
                    'url'     => 'https://example.test/guide',
                    'traffic' => 900,
                    'keyword' => 'seo guide',
                ),
            ),
            $state['audit']['top_pages']
        );
        $this->assertSame(
            array(
                array(
                    'keyword'  => 'seo guide',
                    'position' => 4,
                    'traffic'  => 800,
                    'url'      => 'https://example.test/guide',
                ),
                array(
                    'keyword'  => 'mail us',
                    'position' => null,
                    'traffic'  => null,
                    'url'      => '',
                ),
            ),
            $state['audit']['top_keywords']
        );
    }

    /**
     * A stored payload without a summary is not shown.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_state_ignores_a_stored_payload_without_summary(): void {
        $this->options[ CloudAuditHandler::SITE_OPTION_KEY ] = array( 'result' => array( 'site_url' => 'https://example.test/' ) );

        $this->assertNull( $this->service()->state()['audit'] );
    }

    /**
     * Starting submits a site-level audit, records the run and reads as pending.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_start_submits_and_reports_pending(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'cloud_audit' )
            ->once()
            ->with(
                array(
                    'site_url' => 'https://example.test/',
                    'post_id'  => 0,
                    'options'  => array(
                        'depth'             => 'site',
                        'include_backlinks' => true,
                    ),
                )
            )
            ->andReturnUsing(
                function () {
                    PendingJobs::add(
                        'job-2',
                        array(
                            'post_id' => 0,
                            'type'    => 'cloud_audit',
                        )
                    );
                    return new JobReceipt( 'job-2', 'queued', 15 );
                }
            );

        $state = $this->service( $api )->start();

        $this->assertSame( 'pending', $state['status'] );
        $this->assertSame( 'job-2', $this->options[ CloudAuditRun::OPTION_KEY ]['job_id'] );
        $this->assertSame( array(), $GLOBALS['wpdb']->rows, 'The start lock is released.' );
    }

    /**
     * The previous result stays visible while a new run is pending.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_pending_run_keeps_the_previous_result(): void {
        $this->options[ CloudAuditHandler::SITE_OPTION_KEY ] = $this->stored_payload( 'job-1' );
        ( new CloudAuditRun() )->begin( 'job-2' );
        PendingJobs::add( 'job-2', array( 'type' => 'cloud_audit' ) );

        $state = $this->service()->state();

        $this->assertSame( 'pending', $state['status'] );
        $this->assertSame( 42, $state['audit']['summary']['authority'] );
    }

    /**
     * A second start while one is pending is refused without calling the cloud.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_start_refuses_while_pending(): void {
        ( new CloudAuditRun() )->begin( 'job-2' );
        PendingJobs::add( 'job-2', array( 'type' => 'cloud_audit' ) );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldNotReceive( 'cloud_audit' );

        $result = $this->service( $api )->start();

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'cloud_audit_running', $result->get_error_code() );
        $this->assertSame( 409, $result->get_error_data()['status'] );
    }

    /**
     * A start while another request is submitting a cloud audit is refused
     * without calling the cloud.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_start_refuses_while_another_request_submits(): void {
        $GLOBALS['wpdb']->rows[ SiteCloudAudit::START_LOCK ] = time() . '-other';
        $api = Mockery::mock( ApiClient::class );
        $api->shouldNotReceive( 'cloud_audit' );

        $result = $this->service( $api )->start();

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'cloud_audit_running', $result->get_error_code() );
        $this->assertSame( 409, $result->get_error_data()['status'] );
    }

    /**
     * A cloud error is returned unchanged for the error mapper.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_start_returns_cloud_errors(): void {
        $error = new WP_Error(
            'upgrade_required',
            'Upgrade',
            array(
                'status' => 426,
                'code'   => 'plan_upgrade_required',
            )
        );
        $api   = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'cloud_audit' )->once()->andReturn( $error );

        $this->assertSame( $error, $this->service( $api )->start() );
        $this->assertArrayNotHasKey( CloudAuditRun::OPTION_KEY, $this->options );
    }

    /**
     * No available authority data provider reads as authority data unavailable.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_start_reports_unavailable_authority_data(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'cloud_audit' )->once()->andReturn(
            new WP_Error(
                'no_provider_available',
                'No provider',
                array(
                    'status' => 503,
                    'code'   => 'no_provider_available',
                )
            )
        );

        $result = $this->service( $api )->start();

        $this->assertSame( 'authority_data_unavailable', $result->get_error_code() );
        $this->assertSame( 503, $result->get_error_data()['status'] );
        $this->assertArrayNotHasKey( CloudAuditRun::OPTION_KEY, $this->options );
    }

    /**
     * An unreachable cloud is passed on unchanged, not read as missing authority data.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_start_passes_on_an_unreachable_cloud(): void {
        $error = new WP_Error(
            'cloud_unreachable',
            'Unreachable',
            array(
                'status' => 503,
                'code'   => '',
            )
        );
        $api   = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'cloud_audit' )->once()->andReturn( $error );

        $this->assertSame( $error, $this->service( $api )->start() );
    }

    /**
     * A cloud without the cloud audit endpoint reads as not available yet.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_start_reports_a_missing_endpoint_as_not_available(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'cloud_audit' )->once()->andReturn(
            new WP_Error( 'api_error', 'Not found', array( 'status' => 404 ) )
        );

        $result = $this->service( $api )->start();

        $this->assertSame( 'cloud_audit_unavailable', $result->get_error_code() );
        $this->assertSame( 501, $result->get_error_data()['status'] );
    }

    /**
     * A failure webhook for the latest site-level run reads as failed with its message.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_failure_webhook_marks_the_run_failed(): void {
        ( new CloudAuditRun() )->begin( 'job-3' );
        PendingJobs::add( 'job-3', array( 'type' => 'cloud_audit' ) );

        CloudAuditRun::on_job_failed(
            'job-3',
            array(
                'type'    => 'cloud_audit',
                'post_id' => 0,
            ),
            array(
                'error' => array(
                    'code'    => 'job_failed',
                    'message' => 'No credits were charged.',
                ),
            )
        );

        $state = $this->service()->state();
        $this->assertSame( 'failed', $state['status'] );
        $this->assertSame( 'No credits were charged.', $state['message'] );
    }

    /**
     * Failures of other job types, post-level audits or older runs are ignored.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_failure_webhook_ignores_other_jobs(): void {
        ( new CloudAuditRun() )->begin( 'job-3' );
        $payload = array( 'error' => array( 'message' => 'Failed' ) );

        CloudAuditRun::on_job_failed( 'job-3', array( 'type' => 'optimize' ), $payload );
        CloudAuditRun::on_job_failed(
            'job-3',
            array(
                'type'    => 'cloud_audit',
                'post_id' => 7,
            ),
            $payload
        );
        CloudAuditRun::on_job_failed( 'job-old', array( 'type' => 'cloud_audit' ), $payload );

        $this->assertSame( '', ( new CloudAuditRun() )->get()['error'] );
    }

    /**
     * A run whose pending job vanished without a result reads as failed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_run_without_result_or_pending_job_reads_as_failed(): void {
        ( new CloudAuditRun() )->begin( 'job-4' );

        $state = $this->service()->state();

        $this->assertSame( 'failed', $state['status'] );
        $this->assertNotSame( '', $state['message'] );
    }
}
