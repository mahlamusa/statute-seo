<?php
/**
 * Tests for WebhookReceiver dispatch of `cloud_audit` jobs.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Cloud\Jobs\CloudAuditHandler;
use StatuteSeo\Cloud\WebhookReceiver;
use WP_REST_Request;

/**
 * Drives WebhookReceiver::handle() end-to-end through the dispatcher to
 * confirm the routing + cleanup contract.
 *
 * @covers \StatuteSeo\Cloud\WebhookReceiver
 */
class CloudAuditDispatcherTest extends TestCase {

    /**
     * In-memory mirror of the pending-jobs option for the test.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $pending_jobs = array();

    /**
     * Captured post-meta writes during the test.
     *
     * @var array<int, array{post_id:int, key:string, value:mixed}>
     */
    private array $captured_meta = array();

    /**
     * Set up Brain\Monkey and option/meta stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->pending_jobs  = array();
        $this->captured_meta = array();

        $self = $this;

        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'current_time' )->justReturn( '2026-05-29 12:00:00' );

        Functions\when( 'get_option' )->alias(
            function ( $name, $default = array() ) use ( $self ) {
                if ( ApiClient::PENDING_JOBS_OPTION === $name ) {
                    return $self->pending_jobs;
                }
                return $default;
            }
        );

        Functions\when( 'update_option' )->alias(
            function ( $name, $value, $autoload = null ) use ( $self ) {
                if ( ApiClient::PENDING_JOBS_OPTION === $name && is_array( $value ) ) {
                    $self->pending_jobs = $value;
                    return true;
                }
                return true;
            }
        );

        Functions\when( 'update_post_meta' )->alias(
            function ( $post_id, $key, $value ) use ( $self ) {
                $self->captured_meta[] = array(
                    'post_id' => $post_id,
                    'key'     => $key,
                    'value'   => $value,
                );
                return true;
            }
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
     * Build a fake REST request returning the given job_id and JSON body.
     *
     * @param string               $job_id  Job ID to echo on get_param.
     * @param array<string, mixed> $payload JSON payload to return on get_json_params.
     *
     * @return WP_REST_Request
     */
    private function build_request( string $job_id, array $payload ): WP_REST_Request {
        $request = new WP_REST_Request();
        $request->set_param( 'job_id', $job_id );
        // phpstan-wordpress's WP_REST_Request stub omits set_json_params(); the method exists in WP core.
        // @phpstan-ignore-next-line method.notFound
        $request->set_json_params( $payload );
        return $request;
    }

    /**
     * A pending `cloud_audit` row + matching webhook routes the payload to
     * CloudAuditHandler (asserted via the side-effect: post meta written
     * under the documented key) and removes the pending row.
     *
     * @return void
     */
    public function test_dispatches_cloud_audit_and_removes_pending_row(): void {
        Functions\when( 'get_post' )->alias(
            function ( $post_id ) {
                return (object) array( 'ID' => $post_id );
            }
        );

        $this->pending_jobs = array(
            'job_xyz' => array(
                'post_id'      => 42,
                'type'         => 'cloud_audit',
                'submitted_at' => time(),
            ),
        );

        $payload = array(
            'audited_at' => '2026-05-29T11:55:00Z',
            'site_url'   => 'https://example.test',
            'summary'    => array( 'authority' => 42 ),
        );

        /** @var CredentialStore&Mockery\MockInterface $store */
        $store    = Mockery::mock( CredentialStore::class );
        $receiver = new WebhookReceiver( $store );
        $request  = $this->build_request( 'job_xyz', $payload );

        $response = $receiver->handle( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( array( 'ok' => true ), $response->get_data() );

        // Handler wrote the post meta under the documented key.
        $this->assertCount( 1, $this->captured_meta );
        $this->assertSame( CloudAuditHandler::POST_META_KEY, $this->captured_meta[0]['key'] );
        $this->assertSame( 42, $this->captured_meta[0]['post_id'] );

        // Pending row was removed.
        $this->assertArrayNotHasKey( 'job_xyz', $this->pending_jobs );

        // Hook fired.
        $this->assertSame( 1, Actions\did( 'statute_seo_cloud_audit_received' ) );
    }

    /**
     * When the target post no longer exists the handler drops the payload
     * but the dispatcher MUST still remove the pending row.
     *
     * @return void
     */
    public function test_pending_row_removed_when_post_missing(): void {
        Functions\when( 'get_post' )->justReturn( null );

        $this->pending_jobs = array(
            'job_missing' => array(
                'post_id'      => 9999,
                'type'         => 'cloud_audit',
                'submitted_at' => time(),
            ),
        );

        /** @var CredentialStore&Mockery\MockInterface $store */
        $store    = Mockery::mock( CredentialStore::class );
        $receiver = new WebhookReceiver( $store );
        $request  = $this->build_request(
            'job_missing',
            array( 'audited_at' => '2026-05-29T11:55:00Z' )
        );

        $response = $receiver->handle( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertCount( 0, $this->captured_meta );
        $this->assertArrayNotHasKey( 'job_missing', $this->pending_jobs );
        $this->assertSame( 0, Actions\did( 'statute_seo_cloud_audit_received' ) );
    }

    /**
     * Forbidden-key payloads are dropped by the handler but the dispatcher
     * still removes the pending row (terminal outcome).
     *
     * @return void
     */
    public function test_pending_row_removed_when_payload_has_forbidden_key(): void {
        Functions\when( 'get_post' )->alias(
            function ( $post_id ) {
                return (object) array( 'ID' => $post_id );
            }
        );

        $this->pending_jobs = array(
            'job_bad' => array(
                'post_id'      => 42,
                'type'         => 'cloud_audit',
                'submitted_at' => time(),
            ),
        );

        /** @var CredentialStore&Mockery\MockInterface $store */
        $store    = Mockery::mock( CredentialStore::class );
        $receiver = new WebhookReceiver( $store );
        $request  = $this->build_request(
            'job_bad',
            array(
                'audited_at'    => '2026-05-29T11:55:00Z',
                'domain_rating' => 60, // Forbidden — Connect normaliser regression marker.
            )
        );

        $response = $receiver->handle( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertCount( 0, $this->captured_meta );
        $this->assertArrayNotHasKey( 'job_bad', $this->pending_jobs );
        $this->assertSame( 0, Actions\did( 'statute_seo_cloud_audit_received' ) );
    }

    /**
     * Regression guard: an existing job type (`audit`) is still routed to
     * its original handler — the new `cloud_audit` arm must not have
     * disturbed sibling branches.
     *
     * The AuditJobHandler is not exercised end-to-end here (it has its own
     * domain-specific dependencies); the assertion is that handle() returns
     * 200 + the pending row is removed, confirming the dispatcher hit the
     * `audit` arm rather than falling through to the default branch.
     *
     * @return void
     */
    public function test_existing_audit_arm_still_resolves(): void {
        Functions\when( 'get_post' )->alias(
            function ( $post_id ) {
                // Return null so AuditJobHandler::handle() early-returns
                // without touching the meta — keeps the test independent
                // of audit-handler internals.
                return null;
            }
        );
        Functions\when( 'get_current_user_id' )->justReturn( 1 );

        $this->pending_jobs = array(
            'job_legacy' => array(
                'post_id'      => 42,
                'type'         => 'audit',
                'submitted_at' => time(),
            ),
        );

        /** @var CredentialStore&Mockery\MockInterface $store */
        $store    = Mockery::mock( CredentialStore::class );
        $receiver = new WebhookReceiver( $store );
        $request  = $this->build_request(
            'job_legacy',
            array( 'technical_audit' => array( 'seo_score' => array( 'score_percent' => 50 ) ) )
        );

        $response = $receiver->handle( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertArrayNotHasKey( 'job_legacy', $this->pending_jobs );

        // cloud_audit hook MUST NOT have fired on this branch.
        $this->assertSame( 0, Actions\did( 'statute_seo_cloud_audit_received' ) );
    }

    /**
     * WebhookReceiver must handle error payloads by firing the failure action
     * and removing the job from the pending option list.
     *
     * @return void
     */
    public function test_handles_error_payload_by_firing_action_and_removing_pending_row(): void {
        $this->pending_jobs = array(
            'job_failed_id' => array(
                'post_id'      => 42,
                'type'         => 'audit',
                'submitted_at' => time(),
            ),
        );

        $payload = array(
            'job_id' => 'job_failed_id',
            'error'  => array(
                'code'    => 'ai_generation_failed',
                'message' => 'The provider failed to generate text.',
            ),
        );

        /* @var CredentialStore&Mockery\MockInterface $store */
        $store    = Mockery::mock( CredentialStore::class );
        $receiver = new WebhookReceiver( $store );
        $request  = $this->build_request( 'job_failed_id', $payload );

        $response = $receiver->handle( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( array( 'ok' => true ), $response->get_data() );
        $this->assertArrayNotHasKey( 'job_failed_id', $this->pending_jobs );

        $this->assertSame( 1, Actions\did( 'statute_seo_cloud_job_failed' ) );
    }
}
