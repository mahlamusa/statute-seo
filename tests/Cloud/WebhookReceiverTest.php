<?php
/**
 * Tests for WebhookReceiver.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Brain\Monkey\Actions;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;
use StatuteSeo\Cloud\Account;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\CloudContext;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Cloud\JobClaim;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Cloud\WebhookReceiver;
use StatuteSeo\Tests\Optimize\BlockFixtures;
use StatuteSeo\Tests\Writing\FakeRunsDb;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Covers WebhookReceiver's Connect-envelope unwrapping contract and permissions.
 *
 * @covers \StatuteSeo\Cloud\WebhookReceiver
 */
class WebhookReceiverTest extends TestCase {

    use StubsPendingJobs;

    /**
     * Post content the optimize tests start from.
     *
     * @var string
     */
    private const OPTIMIZE_CONTENT = '<!-- wp:paragraph --><p>Old</p><!-- /wp:paragraph -->';

    /**
     * Options table holding the job claims.
     *
     * @var FakeClaimDb
     */
    private FakeClaimDb $db;

    /**
     * Post meta the FAQ tests keep in memory, by post ID.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $post_meta = array();

    /**
     * Set up Brain\Monkey and the claim table.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->db        = new FakeClaimDb();
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
    }

    /**
     * Tear down Brain\Monkey and the claim table.
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Invoke the private unwrap_result() via reflection.
     *
     * @param array<string, mixed> $payload Decoded webhook body.
     *
     * @return array<string, mixed> Unwrapped result.
     */
    private function unwrap( array $payload ): array {
        $receiver = new WebhookReceiver( $this->createMock( CredentialStore::class ) );
        $method   = new ReflectionMethod( WebhookReceiver::class, 'unwrap_result' );
        return $method->invoke( $receiver, $payload );
    }

    /**
     * A bulk optimize post envelope yields its own result, not the batch fields.
     *
     * @return void
     */
    public function test_unwraps_enveloped_batch_post_result(): void {
        $payload = array(
            'job_id'   => 'j1',
            'type'     => 'optimize',
            'post_id'  => 5,
            'batch_id' => 'b1',
            'result'   => array(
                'post_id'   => 5,
                'seo_title' => 'X',
            ),
        );

        $this->assertSame(
            array(
                'post_id'   => 5,
                'seo_title' => 'X',
            ),
            $this->unwrap( $payload )
        );
    }

    /**
     * An optimize envelope yields the inner field map.
     *
     * @return void
     */
    public function test_unwraps_enveloped_optimize_result(): void {
        $payload = array(
            'type'   => 'optimize',
            'result' => array(
                'title'            => 'T',
                'meta_description' => 'D',
            ),
        );

        $this->assertSame(
            array(
                'title'            => 'T',
                'meta_description' => 'D',
            ),
            $this->unwrap( $payload )
        );
    }

    /**
     * A flat payload (no `result` key) is returned unchanged.
     *
     * @return void
     */
    public function test_falls_back_to_full_payload_when_no_envelope(): void {
        $payload = array( 'results' => array( array( 'post_id' => 5 ) ) );

        $this->assertSame( $payload, $this->unwrap( $payload ) );
    }

    /**
     * A non-array `result` falls back to the full payload.
     *
     * @return void
     */
    public function test_falls_back_when_result_not_array(): void {
        $payload = array(
            'type'   => 'optimize',
            'result' => 'oops',
        );

        $this->assertSame( $payload, $this->unwrap( $payload ) );
    }

    /**
     * The check_permission method returns false when disconnected.
     *
     * @return void
     */
    public function test_check_permission_returns_false_when_disconnected(): void {
        $store = $this->createMock( CredentialStore::class );
        $store->method( 'is_connected' )->willReturn( false );

        $receiver = new WebhookReceiver( $store );
        $request  = $this->createMock( WP_REST_Request::class );

        $this->assertFalse( $receiver->check_permission( $request ) );
    }

    /**
     * The check_permission method returns false when headers are missing.
     *
     * @return void
     */
    public function test_check_permission_returns_false_when_headers_missing(): void {
        $store = $this->createMock( CredentialStore::class );
        $store->method( 'is_connected' )->willReturn( true );

        $account = new Account( 'acct-1', 'owner@example.test', 'pro', 'access-token', 'refresh-token', 'my-secret', 12345678, 1 );
        $store->method( 'get_account' )->willReturn( $account );

        $receiver = new WebhookReceiver( $store );
        $request  = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_header' )->willReturn( null );

        $this->assertFalse( $receiver->check_permission( $request ) );
    }

    /**
     * The check_permission method returns WP_Error when nonce is replayed.
     *
     * @return void
     */
    public function test_check_permission_returns_error_on_nonce_replay(): void {
        $store = $this->createMock( CredentialStore::class );
        $store->method( 'is_connected' )->willReturn( true );

        $account = new Account( 'acct-1', 'owner@example.test', 'pro', 'access-token', 'refresh-token', 'my-secret', 12345678, 1 );
        $store->method( 'get_account' )->willReturn( $account );

        $receiver = new WebhookReceiver( $store );
        $request  = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_header' )->willReturnCallback(
            function () {
                return 'header-val';
            }
        );

        Functions\when( 'sanitize_key' )->returnArg( 1 );
        Functions\when( 'get_transient' )->alias(
            function ( $key ) {
                if ( 'statute_seo_webhook_nonce_header-val' === $key ) {
                    return true;
                }
                return false;
            }
        );
        Functions\when( '__' )->returnArg( 1 );

        $result = $receiver->check_permission( $request );
        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'replay_detected', $result->get_error_code() );
    }

    /**
     * The check_permission method returns false when timestamp is outside tolerance.
     *
     * @return void
     */
    public function test_check_permission_returns_false_on_timestamp_drift(): void {
        $store = $this->createMock( CredentialStore::class );
        $store->method( 'is_connected' )->willReturn( true );

        $account = new Account( 'acct-1', 'owner@example.test', 'pro', 'access-token', 'refresh-token', 'my-secret', 12345678, 1 );
        $store->method( 'get_account' )->willReturn( $account );

        $receiver = new WebhookReceiver( $store );
        $request  = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_header' )->willReturnCallback(
            function ( $header ) {
                if ( 'x-statute-timestamp' === $header ) {
                    return (string) ( time() - 400 ); // More than 5 mins.
                }
                return 'valid-val';
            }
        );

        Functions\when( 'sanitize_key' )->returnArg( 1 );
        Functions\when( 'get_transient' )->justReturn( false );

        $this->assertFalse( $receiver->check_permission( $request ) );
    }

    /**
     * The check_permission method verifies HMAC signature correctly.
     *
     * @return void
     */
    public function test_check_permission_verifies_hmac_signature_correctly(): void {
        $store = $this->createMock( CredentialStore::class );
        $store->method( 'is_connected' )->willReturn( true );

        $account = new Account( 'acct-1', 'owner@example.test', 'pro', 'access-token', 'refresh-token', 'my-secret', 12345678, 1 );
        $store->method( 'get_account' )->willReturn( $account );

        $timestamp = (string) time();
        $nonce     = 'testnonce123';
        $body      = '{"job_id":"job-1"}';
        $expected  = 'sha256=' . hash_hmac( 'sha256', $timestamp . '.' . $nonce . '.' . $body, 'my-secret' );

        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_header' )->willReturnCallback(
            function ( $header ) use ( $expected, $timestamp, $nonce ) {
                if ( 'x-statute-signature' === $header ) {
                    return $expected;
                }
                if ( 'x-statute-timestamp' === $header ) {
                    return $timestamp;
                }
                if ( 'x-statute-nonce' === $header ) {
                    return $nonce;
                }
                return null;
            }
        );
        $request->method( 'get_body' )->willReturn( $body );

        Functions\when( 'sanitize_key' )->returnArg( 1 );
        Functions\when( 'get_transient' )->justReturn( false );

        $set_transient_called = false;
        Functions\when( 'set_transient' )->alias(
            function ( $key, $value, $ttl ) use ( &$set_transient_called, $nonce ) {
                if ( 'statute_seo_webhook_nonce_' . $nonce === $key && 1 === $value && 600 === $ttl ) {
                    $set_transient_called = true;
                }
                return true;
            }
        );

        $receiver = new WebhookReceiver( $store );
        $result   = $receiver->check_permission( $request );

        $this->assertTrue( $result );
        $this->assertTrue( $set_transient_called );
    }

    /**
     * The check_permission method returns false on invalid signature.
     *
     * @return void
     */
    public function test_check_permission_returns_false_on_invalid_signature(): void {
        $store = $this->createMock( CredentialStore::class );
        $store->method( 'is_connected' )->willReturn( true );

        $account = new Account( 'acct-1', 'owner@example.test', 'pro', 'access-token', 'refresh-token', 'my-secret', 12345678, 1 );
        $store->method( 'get_account' )->willReturn( $account );

        $timestamp = (string) time();
        $nonce     = 'testnonce123';
        $body      = '{"job_id":"job-1"}';

        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_header' )->willReturnCallback(
            function ( $header ) use ( $timestamp, $nonce ) {
                if ( 'x-statute-signature' === $header ) {
                    return 'sha256=invalid-signature';
                }
                if ( 'x-statute-timestamp' === $header ) {
                    return $timestamp;
                }
                if ( 'x-statute-nonce' === $header ) {
                    return $nonce;
                }
                return null;
            }
        );
        $request->method( 'get_body' )->willReturn( $body );

        Functions\when( 'sanitize_key' )->returnArg( 1 );
        Functions\when( 'get_transient' )->justReturn( false );

        $set_transient_called = false;
        Functions\when( 'set_transient' )->alias(
            function () use ( &$set_transient_called ) {
                $set_transient_called = true;
                return true;
            }
        );

        $receiver = new WebhookReceiver( $store );
        $result   = $receiver->check_permission( $request );

        $this->assertFalse( $result );
        $this->assertFalse( $set_transient_called );
    }

    /**
     * The handle method rejects non-array payload.
     *
     * @return void
     */
    public function test_handle_rejects_non_array_payload(): void {
        $store    = $this->createMock( CredentialStore::class );
        $receiver = new WebhookReceiver( $store );

        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'job_id' )->willReturn( 'j1' );
        $request->method( 'get_json_params' )->willReturn( null );

        Functions\when( 'sanitize_text_field' )->returnArg( 1 );

        $response = $receiver->handle( $request );
        $this->assertInstanceOf( WP_REST_Response::class, $response );
        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( array( 'error' => 'Invalid payload' ), $response->get_data() );
    }

    /**
     * The handle method rejects job_id mismatch between URI param and payload.
     *
     * @return void
     */
    public function test_handle_rejects_job_id_mismatch(): void {
        $store    = $this->createMock( CredentialStore::class );
        $receiver = new WebhookReceiver( $store );

        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'job_id' )->willReturn( 'j1' );
        $request->method( 'get_json_params' )->willReturn( array( 'job_id' => 'j2' ) );

        Functions\when( 'sanitize_text_field' )->returnArg( 1 );

        $response = $receiver->handle( $request );
        $this->assertInstanceOf( WP_REST_Response::class, $response );
        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( array( 'error' => 'Payload job_id mismatch' ), $response->get_data() );
    }

    /**
     * The handle method sanitizes the error structure when error is present.
     *
     * @return void
     */
    public function test_handle_sanitizes_error_structure(): void {
        $store    = $this->createMock( CredentialStore::class );
        $receiver = new WebhookReceiver( $store );

        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'job_id' )->willReturn( 'j1' );
        $request->method( 'get_json_params' )->willReturn(
            array(
                'job_id' => 'j1',
                'error'  => array(
                    'code'    => 'ERR-123',
                    'message' => 'Something went wrong',
                ),
            )
        );

        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        Functions\when( 'sanitize_key' )->returnArg( 1 );

        $this->stub_pending_jobs();
        Functions\when( 'get_post_field' )->justReturn( 0 );
        PendingJobs::add(
            'j1',
            array(
                'type'    => 'optimize',
                'post_id' => 1,
            )
        );
        Functions\when( 'update_post_meta' )->justReturn( true );

        Actions\expectDone( 'statute_seo_cloud_job_failed' )
            ->once()
            ->with(
                'j1',
                PendingJobs::get( 'j1' ),
                array(
                    'job_id' => 'j1',
                    'error'  => array(
                        'code'    => 'ERR-123',
                        'message' => 'Something went wrong',
                    ),
                )
            );

        $response = $receiver->handle( $request );
        $this->assertInstanceOf( WP_REST_Response::class, $response );
        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( array(), $this->pending_jobs );
    }

    /**
     * An error webhook for a bulk post counts that post as failed in its batch.
     *
     * @return void
     */
    public function test_handle_records_failed_batch_post(): void {
        $receiver = new WebhookReceiver( $this->createMock( CredentialStore::class ) );

        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'job_id' )->willReturn( 'j1' );
        $request->method( 'get_json_params' )->willReturn(
            array(
                'job_id'   => 'j1',
                'batch_id' => 'b1',
                'error'    => array(
                    'code'    => 'ai_failed',
                    'message' => 'Model error',
                ),
            )
        );

        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        Functions\when( 'sanitize_key' )->returnArg( 1 );
        $this->stub_pending_jobs();
        Functions\when( 'get_post_field' )->justReturn( 0 );
        PendingJobs::add(
            'j1',
            array(
                'type'     => 'optimize',
                'post_id'  => 4,
                'batch_id' => 'b1',
                'user_id'  => 2,
            )
        );
        Functions\when( 'rest_url' )->justReturn( '' );
        Functions\when( 'update_post_meta' )->justReturn( true );
        Functions\when( 'get_post_meta' )->justReturn( array() );
        Functions\expect( 'add_post_meta' )
            ->once()
            ->with(
                4,
                '_statute_seo_optimize_batch',
                Mockery::on(
                    static function ( $row ) {
                        return 'b1' === $row['batch_id'] && 'failed' === $row['status'] && is_int( $row['at'] );
                    }
                )
            );

        $response = $receiver->handle( $request );
        $this->assertSame( 200, $response->get_status() );
    }

    /**
     * A handler that throws is logged, recorded as failed and still answered with 200.
     *
     * @return void
     */
    public function test_handle_records_handler_exception_as_failure(): void {
        $receiver = new WebhookReceiver( $this->createMock( CredentialStore::class ) );

        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'job_id' )->willReturn( 'j9' );
        $request->method( 'get_json_params' )->willReturn(
            array(
                'job_id' => 'j9',
                'result' => array( 'post_id' => 4 ),
            )
        );

        $this->stub_pending_jobs();
        PendingJobs::add(
            'j9',
            array(
                'type'     => 'optimize',
                'post_id'  => 4,
                'batch_id' => 'b1',
            )
        );
        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        Functions\when( '__' )->returnArg( 1 );
        Functions\when( 'get_post_field' )->justReturn( 0 );
        Functions\when( 'get_post' )->alias(
            static function () {
                throw new RuntimeException( 'Boom' );
            }
        );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\when( 'current_time' )->justReturn( '2026-11-10 10:00:00' );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'apply_filters' )->returnArg( 2 );
        $meta = array();
        Functions\when( 'update_post_meta' )->alias(
            static function ( $post_id, $key, $value ) use ( &$meta ) {
                $meta[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->justReturn( array() );
        Functions\when( 'add_post_meta' )->alias(
            static function ( $post_id, $key, $value ) use ( &$meta ) {
                $meta[ $key ] = $value;
                return true;
            }
        );
        Actions\expectDone( 'statute_seo_cloud_job_failed' )->once();

        $response = $receiver->handle( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertArrayNotHasKey( 'j9', $this->pending_jobs );
        $this->assertSame( 'b1', $meta['_statute_seo_optimize_batch']['batch_id'] );
        $this->assertSame( 'failed', $meta['_statute_seo_optimize_batch']['status'] );
        $this->assertSame( 'failed', $meta['_statute_seo_optimize_status']['status'] );
    }

    /**
     * A keyword research result is stored for the user on the pending job.
     *
     * @return void
     */
    public function test_handle_stores_keyword_research_for_the_job_user(): void {
        $receiver = new WebhookReceiver( $this->createMock( CredentialStore::class ) );

        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'job_id' )->willReturn( 'k1' );
        $request->method( 'get_json_params' )->willReturn(
            array(
                'job_id' => 'k1',
                'result' => array(
                    'user_id'  => 1,
                    'keywords' => array( array( 'term' => 'shoes' ) ),
                ),
            )
        );

        $this->stub_pending_jobs();
        PendingJobs::add(
            'k1',
            array(
                'type'    => 'keyword_research',
                'post_id' => 0,
                'job_id'  => 'k1',
                'user_id' => 8,
            )
        );
        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        Functions\when( 'get_user_meta' )->justReturn( '' );
        $saved = array();
        Functions\when( 'update_user_meta' )->alias(
            static function ( $user_id, $key, $value ) use ( &$saved ) {
                $saved[ $user_id ] = $value;
                return true;
            }
        );

        $response = $receiver->handle( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( array( 8 ), array_keys( $saved ) );
        $this->assertSame( 'completed', $saved[8]['status'] );
        $this->assertSame( 'shoes', $saved[8]['keywords'][0]['term'] );
        $this->assertArrayNotHasKey( 'k1', $this->pending_jobs );
    }

    /**
     * A DataForSEO keyword ideas result is routed to the same store, for the job user.
     *
     * @return void
     */
    public function test_handle_stores_dataforseo_keyword_ideas_for_the_job_user(): void {
        $receiver = new WebhookReceiver( $this->createMock( CredentialStore::class ) );

        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'job_id' )->willReturn( 'd1' );
        $request->method( 'get_json_params' )->willReturn(
            array(
                'job_id' => 'd1',
                'result' => array(
                    'keywords' => array( array( 'keyword' => 'shoes' ) ),
                ),
            )
        );

        $this->stub_pending_jobs();
        PendingJobs::add(
            'd1',
            array(
                'type'    => 'dataforseo_keyword_ideas',
                'post_id' => 0,
                'job_id'  => 'd1',
                'user_id' => 8,
            )
        );
        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        Functions\when( 'get_user_meta' )->justReturn( '' );
        $saved = array();
        Functions\when( 'update_user_meta' )->alias(
            static function ( $user_id, $key, $value ) use ( &$saved ) {
                $saved[ $user_id ] = $value;
                return true;
            }
        );

        $response = $receiver->handle( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( array( 8 ), array_keys( $saved ) );
        $this->assertSame( 'completed', $saved[8]['status'] );
        $this->assertSame( 'shoes', $saved[8]['keywords'][0]['term'] );
        $this->assertArrayNotHasKey( 'd1', $this->pending_jobs );
    }

    /**
     * A FAQ webhook stores the pairs on the post's FAQ status.
     *
     * @return void
     */
    public function test_handle_stores_faq_result(): void {
        $receiver = new WebhookReceiver( $this->createMock( CredentialStore::class ) );

        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'job_id' )->willReturn( 'j1' );
        $request->method( 'get_json_params' )->willReturn(
            array(
                'job_id'  => 'j1',
                'type'    => 'faq',
                'post_id' => 4,
                'result'  => array(
                    'post_id' => 4,
                    'faqs'    => array(
                        array(
                            'question' => 'Q?',
                            'answer'   => 'A.',
                        ),
                    ),
                ),
            )
        );

        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        Functions\when( 'sanitize_textarea_field' )->returnArg( 1 );
        Functions\when( 'wp_specialchars_decode' )->returnArg( 1 );
        Functions\when( 'get_post_field' )->justReturn( 0 );
        $this->stub_pending_jobs();
        PendingJobs::add(
            'j1',
            array(
                'type'    => 'faq',
                'post_id' => 4,
            )
        );
        $this->stub_faq_post_meta( 'j1' );

        $response = $receiver->handle( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'completed', $this->post_meta[4]['_statute_seo_faq_status']['status'] );
        $this->assertSame(
            array(
                array(
                    'question' => 'Q?',
                    'answer'   => 'A.',
                ),
            ),
            $this->post_meta[4]['_statute_seo_faq_status']['faqs']
        );
        $this->assertSame( array(), $this->pending_jobs );
    }

    /**
     * A result that arrives three hours after its job was submitted is applied, not refused as unknown.
     *
     * @return void
     */
    public function test_handle_applies_result_for_job_submitted_three_hours_ago(): void {
        $receiver = new WebhookReceiver( $this->createMock( CredentialStore::class ) );

        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'job_id' )->willReturn( 'j1' );
        $request->method( 'get_json_params' )->willReturn(
            array(
                'job_id'  => 'j1',
                'type'    => 'faq',
                'post_id' => 4,
                'result'  => array(
                    'post_id' => 4,
                    'faqs'    => array(
                        array(
                            'question' => 'Q?',
                            'answer'   => 'A.',
                        ),
                    ),
                ),
            )
        );

        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        Functions\when( 'sanitize_textarea_field' )->returnArg( 1 );
        Functions\when( 'wp_specialchars_decode' )->returnArg( 1 );
        Functions\when( 'get_post_field' )->justReturn( 0 );
        $this->stub_pending_jobs();
        PendingJobs::add(
            'j1',
            array(
                'type'    => 'faq',
                'post_id' => 4,
            )
        );
        $this->stub_faq_post_meta( 'j1' );

        $this->clock = 3 * HOUR_IN_SECONDS;
        $response    = $receiver->handle( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'completed', $this->post_meta[4]['_statute_seo_faq_status']['status'] );
        $this->assertSame( array(), $this->pending_jobs );
    }

    /**
     * A FAQ webhook for a job a newer FAQ request replaced leaves the post's FAQ status alone.
     *
     * @return void
     */
    public function test_handle_skips_faq_result_of_a_replaced_job(): void {
        $receiver = new WebhookReceiver( $this->createMock( CredentialStore::class ) );

        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'job_id' )->willReturn( 'j1' );
        $request->method( 'get_json_params' )->willReturn(
            array(
                'job_id'  => 'j1',
                'type'    => 'faq',
                'post_id' => 4,
                'result'  => array(
                    'post_id' => 4,
                    'faqs'    => array(
                        array(
                            'question' => 'Old Q?',
                            'answer'   => 'Old A.',
                        ),
                    ),
                ),
            )
        );

        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        Functions\when( 'sanitize_textarea_field' )->returnArg( 1 );
        Functions\when( 'wp_specialchars_decode' )->returnArg( 1 );
        Functions\when( 'get_post_field' )->justReturn( 0 );
        $this->stub_pending_jobs();
        PendingJobs::add(
            'j1',
            array(
                'type'    => 'faq',
                'post_id' => 4,
            )
        );
        $this->stub_faq_post_meta( 'j2' );

        $response = $receiver->handle( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertArrayNotHasKey( '_statute_seo_faq_status', $this->post_meta[4] );
        $this->assertSame( array(), $this->pending_jobs );
    }

    /**
     * Keep post meta in memory, with the given job as the latest FAQ job of post 4.
     *
     * @param string $latest_job_id Job ID remembered as the latest FAQ job of post 4.
     *
     * @return void
     */
    private function stub_faq_post_meta( string $latest_job_id ): void {
        $this->post_meta = array();
        Functions\when( 'update_post_meta' )->alias(
            function ( $post_id, $key, $value ) {
                $this->post_meta[ $post_id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                return $this->post_meta[ $post_id ][ $key ] ?? '';
            }
        );
        LatestPostJob::remember( 4, 'faq', $latest_job_id, 'hash' );
    }

    /**
     * A content brief result is stored for the user on the pending job.
     *
     * @return void
     */
    public function test_handle_stores_content_brief_for_the_job_user(): void {
        $receiver = new WebhookReceiver( $this->createMock( CredentialStore::class ) );

        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'job_id' )->willReturn( 'c1' );
        $request->method( 'get_json_params' )->willReturn(
            array(
                'job_id'  => 'c1',
                'type'    => 'content_brief',
                'post_id' => 0,
                'result'  => array(
                    'keyword'           => 'shoes',
                    'outline'           => array(
                        array(
                            'level' => 2,
                            'text'  => 'Intro',
                        ),
                    ),
                    'target_word_count' => 1200,
                ),
            )
        );

        $this->stub_pending_jobs();
        PendingJobs::add(
            'c1',
            array(
                'type'    => 'content_brief',
                'post_id' => 0,
                'job_id'  => 'c1',
                'user_id' => 8,
            )
        );
        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        Functions\when( 'sanitize_key' )->returnArg( 1 );
        Functions\when( 'get_user_meta' )->justReturn( '' );
        $saved = array();
        Functions\when( 'update_user_meta' )->alias(
            static function ( $user_id, $key, $value ) use ( &$saved ) {
                $saved[ $user_id ] = $value;
                return true;
            }
        );

        $response = $receiver->handle( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( array( 8 ), array_keys( $saved ) );
        $this->assertSame( 'completed', $saved[8]['status'] );
        $this->assertSame( 'Intro', $saved[8]['brief']['outline'][0]['text'] );
        $this->assertSame( 1200, $saved[8]['brief']['target_word_count'] );
        $this->assertArrayNotHasKey( 'c1', $this->pending_jobs );
    }

    /**
     * A background writing result is saved to the history of the user on the pending job, whatever the payload says.
     *
     * @return void
     */
    public function test_handle_saves_a_write_job_to_the_history_of_the_job_user(): void {
        $receiver = new WebhookReceiver( $this->createMock( CredentialStore::class ) );

        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'job_id' )->willReturn( 'w1' );
        $request->method( 'get_json_params' )->willReturn(
            array(
                'job_id'  => 'w1',
                'type'    => 'write',
                'post_id' => 0,
                'user_id' => 99,
                'result'  => array(
                    'text'    => 'Old pond',
                    'words'   => 2,
                    'credits' => 1,
                ),
            )
        );

        $this->stub_pending_jobs();
        PendingJobs::add(
            'w1',
            array(
                'type'    => 'write',
                'post_id' => 0,
                'job_id'  => 'w1',
                'user_id' => 8,
                'kind'    => 'tool',
                'tool'    => 'freeform',
                'tier'    => 'standard',
                'input'   => array( 'instruction' => 'Haiku' ),
            )
        );
        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        Functions\when( 'sanitize_key' )->returnArg( 1 );
        Functions\when( 'wp_kses_post' )->returnArg( 1 );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'esc_url_raw' )->returnArg( 1 );
        Functions\when( '__' )->returnArg( 1 );
        $db              = new FakeRunsDb();
        $GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.

        $response = $receiver->handle( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 8, $db->runs[1]['user_id'] );
        $this->assertSame( 'w1', $db->runs[1]['cloud_run_id'] );
        $this->assertSame( 'Old pond', $db->runs[1]['output'] );
        $this->assertSame( 'done', $db->runs[1]['status'] );
        $this->assertArrayNotHasKey( 'w1', $this->pending_jobs );
    }

    /**
     * An optimize result for a post that changed since the request keeps its content and says why.
     *
     * @return void
     */
    public function test_optimize_result_for_a_changed_post_keeps_the_content_and_says_so(): void {
        $outcome = $this->run_optimize_webhook( false );

        $this->assertSame( self::OPTIMIZE_CONTENT, $outcome['content'] );
        $this->assertSame( 'completed', $outcome['meta']['_statute_seo_optimize_status']['status'] );
        $this->assertStringStartsWith( 'The post changed while the AI worked', $outcome['meta']['_statute_seo_optimize_status']['message'] );
        $this->assertSame( 'New title', $outcome['meta']['_statute_seo_title'] );
        $this->assertSame( 'content_kept', $outcome['batch_row']['status'] );
    }

    /**
     * An optimize result for a changed post queues the report of its dropped edits instead of calling Statute Cloud while it waits.
     *
     * @return void
     */
    public function test_optimize_result_for_a_changed_post_queues_the_refund_report(): void {
        $outcome = $this->run_optimize_webhook( false );

        $this->assertContains( array( 'statute_seo_optimize_unapplied', array( 'j1', 4 ) ), $outcome['queued'] );
        $this->assertSame( 'j1', $outcome['meta']['_statute_seo_optimize_status']['job_id'] );
    }

    /**
     * An optimize result for an unchanged post applies its edits with an empty message.
     *
     * @return void
     */
    public function test_optimize_result_for_an_unchanged_post_applies_the_edits(): void {
        $outcome = $this->run_optimize_webhook( true );

        $this->assertSame( '<!-- wp:paragraph --><p>New</p><!-- /wp:paragraph -->', $outcome['content'] );
        $this->assertSame( 'completed', $outcome['meta']['_statute_seo_optimize_status']['status'] );
        $this->assertSame( '', $outcome['meta']['_statute_seo_optimize_status']['message'] );
        $this->assertSame( 'completed', $outcome['batch_row']['status'] );
    }

    /**
     * An optimize result for a changed post leaves the featured image alone but still writes the SEO fields.
     *
     * The editor page still holds the old featured image, so setting one here
     * would be undone by the next save.
     *
     * @return void
     */
    public function test_optimize_result_for_a_changed_post_does_not_set_the_featured_image(): void {
        $outcome = $this->run_optimize_webhook( false, true );

        $this->assertArrayNotHasKey( '_thumbnail_id', $outcome['meta'] );
        $this->assertSame( 'New title', $outcome['meta']['_statute_seo_title'] );
    }

    /**
     * An optimize result for an unchanged post sets the featured image when the user asked for it.
     *
     * @return void
     */
    public function test_optimize_result_for_an_unchanged_post_sets_the_featured_image(): void {
        $outcome = $this->run_optimize_webhook( true, true );

        $this->assertSame( 20, $outcome['meta']['_thumbnail_id'] );
    }

    /**
     * The optimize webhook queues the re-audit instead of running it while Connect waits.
     *
     * @return void
     */
    public function test_optimize_result_queues_the_re_audit(): void {
        $outcome = $this->run_optimize_webhook( true );

        $this->assertSame( array( array( 'statute_seo_run_audit_post', array( 4 ) ) ), $outcome['queued'] );
        $this->assertArrayNotHasKey( 'statute_seo_audit_lock_4', $this->transients );
    }

    /**
     * A second delivery of a job while the first is still being applied is asked to retry later and changes nothing.
     *
     * @return void
     */
    public function test_second_delivery_while_the_first_runs_is_refused(): void {
        $outcome = $this->run_optimize_webhook( true, false, true );

        $this->assertSame( 429, $outcome['redelivery']->get_status() );
        $this->assertSame( (string) JobClaim::STALE_AFTER, $outcome['redelivery']->get_headers()['Retry-After'] );
        $this->assertSame( 1, $outcome['writes'] );
        $this->assertSame( '<!-- wp:paragraph --><p>New</p><!-- /wp:paragraph -->', $outcome['content'] );
        $this->assertSame( 'completed', $outcome['batch_row']['status'] );
        $this->assertSame( array(), $this->pending_jobs );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * The pending record stays while the result is applied, so status reads keep reporting the job as queued.
     *
     * @return void
     */
    public function test_pending_record_stays_until_the_result_is_applied(): void {
        $outcome = $this->run_optimize_webhook( true );

        $this->assertTrue( $outcome['pending_during_write'] );
        $this->assertSame( array(), $this->pending_jobs );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * A claim left by a delivery that died long ago is taken over, so a retry still applies the result.
     *
     * @return void
     */
    public function test_stale_claim_is_taken_over(): void {
        $this->db->before_insert = function (): void {
            $this->db->before_insert                          = null;
            $this->db->rows[ JobClaim::PREFIX . md5( 'j1' ) ] = (string) ( time() - JobClaim::STALE_AFTER - 1 );
        };

        $outcome = $this->run_optimize_webhook( true );

        $this->assertSame( 1, $outcome['writes'] );
        $this->assertSame( '<!-- wp:paragraph --><p>New</p><!-- /wp:paragraph -->', $outcome['content'] );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * A fresh claim held by another delivery is not taken over.
     *
     * @return void
     */
    public function test_fresh_claim_is_not_taken_over(): void {
        $receiver = new WebhookReceiver( $this->createMock( CredentialStore::class ) );
        $request  = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'job_id' )->willReturn( 'j1' );
        $request->method( 'get_json_params' )->willReturn( array( 'job_id' => 'j1' ) );
        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        $this->stub_pending_jobs();
        $this->pending_jobs['j1'] = array(
            'type'    => 'faq',
            'post_id' => 4,
        );
        $held                     = (string) ( time() - JobClaim::STALE_AFTER + 30 );
        $this->db->rows[ JobClaim::PREFIX . md5( 'j1' ) ] = $held;

        $response = $receiver->handle( $request );

        $this->assertSame( 429, $response->get_status() );
        $this->assertArrayHasKey( 'j1', $this->pending_jobs );
        $this->assertSame( array( JobClaim::PREFIX . md5( 'j1' ) => $held ), $this->db->rows );
    }

    /**
     * A delivery for a job that is already forgotten is refused as unknown and leaves no claim behind.
     *
     * @return void
     */
    public function test_unknown_job_is_refused_without_leaving_a_claim(): void {
        $receiver = new WebhookReceiver( $this->createMock( CredentialStore::class ) );
        $request  = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'job_id' )->willReturn( 'j1' );
        $request->method( 'get_json_params' )->willReturn( array( 'job_id' => 'j1' ) );
        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        $this->stub_pending_jobs();

        $response = $receiver->handle( $request );

        $this->assertSame( 404, $response->get_status() );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * Deliver a bulk optimize webhook for post 4.
     *
     * @param bool $content_matches    Whether the pending job's content hash matches the post content.
     * @param bool $set_featured_image Whether the user asked for a featured image; the post then
     *                                 also holds a media-library image (attachment 20) and has none set.
     * @param bool $redeliver          Whether the same webhook is delivered again while the first delivery saves the post.
     *
     * @return array{content: string, meta: array<string, mixed>, batch_row: array<string, mixed>, queued: array<int, array{0: string, 1: array<int, int>}>, writes: int, redelivery: WP_REST_Response|null, pending_during_write: bool} Post content
     *         afterwards, post meta written (set_post_thumbnail writes `_thumbnail_id`), the post's batch outcome row,
     *         background actions queued (hook and args), how often the content was saved, the response to the second
     *         delivery (null when none), and whether the pending record still existed while the content was saved.
     */
    private function run_optimize_webhook( bool $content_matches, bool $set_featured_image = false, bool $redeliver = false ): array {
        $receiver = new WebhookReceiver( $this->createMock( CredentialStore::class ) );

        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'job_id' )->willReturn( 'j1' );
        $request->method( 'get_json_params' )->willReturn(
            array(
                'job_id' => 'j1',
                'type'   => 'optimize',
                'result' => array(
                    'seo_title' => 'New title',
                    'edits'     => array(
                        array(
                            'op'    => 'replace_text',
                            'index' => 0,
                            'text'  => 'New',
                        ),
                    ),
                ),
            )
        );

        $blocks = array( BlockFixtures::block( 'core/paragraph', '<p>Old</p>' ) );
        if ( $set_featured_image ) {
            $blocks[] = BlockFixtures::block( 'core/image', '<figure><img src="a.jpg" class="wp-image-20"/></figure>', array( 'id' => 20 ) );
        }
        $content    = BlockFixtures::serialize( $blocks );
        $meta       = array();
        $row        = array();
        $queued     = array();
        $writes     = 0;
        $redelivery = null;
        $pending    = false;

        $this->stub_pending_jobs();
        PendingJobs::add(
            'j1',
            array(
                'type'               => 'optimize',
                'post_id'            => 4,
                'batch_id'           => 'b1',
                'content_hash'       => $content_matches ? md5( $content ) : md5( 'content the request was built from' ),
                'set_featured_image' => $set_featured_image,
            )
        );

        Functions\when( 'as_has_scheduled_action' )->justReturn( false );
        Functions\when( 'as_enqueue_async_action' )->alias(
            static function ( $hook, $args ) use ( &$queued ) {
                $queued[] = array( $hook, $args );
                return 1;
            }
        );
        Functions\when( '__' )->returnArg( 1 );
        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        Functions\when( 'get_post' )->alias(
            static function () use ( &$content ) {
                $post               = new WP_Post();
                $post->ID           = 4;
                $post->post_type    = 'post';
                $post->post_content = $content;
                return $post;
            }
        );
        Functions\when( 'has_post_thumbnail' )->justReturn( false );
        Functions\when( 'post_type_supports' )->justReturn( true );
        Functions\when( 'wp_attachment_is_image' )->justReturn( true );
        Functions\when( 'set_post_thumbnail' )->alias(
            static function ( $post, $attachment_id ) use ( &$meta ) {
                $meta['_thumbnail_id'] = $attachment_id;
                return true;
            }
        );
        Functions\when( 'get_post_field' )->alias(
            static function ( $field ) use ( &$content ) {
                return 'post_content' === $field ? $content : 0;
            }
        );
        Functions\when( 'wp_save_post_revision' )->justReturn( 0 );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\when( 'current_time' )->justReturn( '2026-11-10 10:00:00' );
        Functions\when( 'rest_url' )->justReturn( '' );
        Functions\when( 'has_blocks' )->justReturn( true );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'parse_blocks' )->justReturn( $blocks );
        Functions\when( 'serialize_blocks' )->alias( array( BlockFixtures::class, 'serialize' ) );
        Functions\when( 'has_filter' )->justReturn( false );
        Functions\when( 'wp_slash' )->returnArg( 1 );
        Functions\when( 'wp_update_post' )->alias(
            static function ( $data ) use ( &$content, &$writes, &$redelivery, &$pending, $redeliver, $receiver, $request ) {
                $content = $data['post_content'];
                ++$writes;
                $pending = null !== PendingJobs::get( 'j1' );
                if ( $redeliver && null === $redelivery ) {
                    $redelivery = $receiver->handle( $request );
                }
                return $data['ID'];
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            static function ( $post_id, $key, $value ) use ( &$meta ) {
                $meta[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key, $single = false ) use ( &$meta ) {
                if ( $single ) {
                    return $meta[ $key ] ?? '';
                }
                return array();
            }
        );
        Functions\when( 'add_post_meta' )->alias(
            static function ( $post_id, $key, $value ) use ( &$row ) {
                $row = $value;
                return true;
            }
        );

        $response = $receiver->handle( $request );
        $this->assertSame( 200, $response->get_status() );

        return array(
            'content'              => $content,
            'meta'                 => $meta,
            'batch_row'            => $row,
            'queued'               => $queued,
            'writes'               => $writes,
            'redelivery'           => $redelivery,
            'pending_during_write' => $pending,
        );
    }

    /**
     * A finished job forgets the cached cloud context, so the next read shows the balance after the job.
     *
     * @return void
     */
    public function test_handle_forgets_cached_cloud_context(): void {
        $receiver = new WebhookReceiver( $this->createMock( CredentialStore::class ) );

        $request = $this->createMock( WP_REST_Request::class );
        $request->method( 'get_param' )->with( 'job_id' )->willReturn( 'j1' );
        $request->method( 'get_json_params' )->willReturn(
            array(
                'job_id' => 'j1',
                'error'  => array(
                    'code'    => 'ERR-123',
                    'message' => 'Something went wrong',
                ),
            )
        );
        Functions\when( 'sanitize_text_field' )->returnArg( 1 );
        Functions\when( 'sanitize_key' )->returnArg( 1 );
        Functions\when( 'get_post_field' )->justReturn( 0 );
        Functions\when( 'update_post_meta' )->justReturn( true );

        $this->stub_pending_jobs();
        PendingJobs::add(
            'j1',
            array(
                'type'    => 'optimize',
                'post_id' => 1,
            )
        );
        set_transient( CloudContext::CACHE_TRANSIENT, array( 'snapshot' => array( 'credit_balance' => 100 ) ), 300 );

        $receiver->handle( $request );

        $this->assertFalse( get_transient( CloudContext::CACHE_TRANSIENT ) );
    }

    /**
     * A titles and descriptions post whose suggestions wait for review counts as review in its batch; one with nothing waiting counts as saved.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_meta_outcome_is_review_when_suggestions_wait(): void {
        $receiver   = new WebhookReceiver( $this->createMock( CredentialStore::class ) );
        $outcome    = new ReflectionMethod( WebhookReceiver::class, 'bulk_outcome' );
        $job        = array(
            'type'     => 'bulk_meta',
            'post_id'  => 7,
            'batch_id' => 'm1',
            'fields'   => array( 'title', 'description' ),
        );
        $suggestion = array(
            'created_at' => 1,
            'fields'     => array(
                'description' => array(
                    'current' => 'Written by hand.',
                    'options' => array( 'An AI description' ),
                ),
            ),
        );
        $stored     = $suggestion;
        Functions\when( 'get_post_meta' )->alias(
            static function () use ( &$stored ) {
                return $stored;
            }
        );

        $this->assertSame( 'review', $outcome->invoke( $receiver, $job, false ) );

        $stored = '';
        $this->assertSame( 'completed', $outcome->invoke( $receiver, $job, false ) );

        $stored = $suggestion;
        $this->assertSame( 'failed', $outcome->invoke( $receiver, $job, true ) );
    }
}
