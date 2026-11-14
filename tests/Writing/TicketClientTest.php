<?php
/**
 * Tests for the writing ticket client.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use Brain\Monkey\Functions;
use Mockery;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Tests\Cloud\StubsPendingJobs;
use StatuteSeo\Writing\PendingWriteJobs;
use StatuteSeo\Writing\TicketClient;
use WP_Error;

/**
 * Covers the ticket and job requests Statute Cloud receives and how its answers are read.
 *
 * @covers \StatuteSeo\Writing\TicketClient
 */
class TicketClientTest extends WritingTestCase {

    use StubsPendingJobs;

    /**
     * Mocked API client.
     *
     * @var \Mockery\MockInterface
     */
    private $api;

    /**
     * Set up the API client mock, site URLs and pending job stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->stub_pending_jobs();
        Functions\when( 'home_url' )->justReturn( 'https://example.com' );
        Functions\when( 'site_url' )->justReturn( 'https://example.com/wp' );
        $this->api = Mockery::mock( ApiClient::class );
        $this->api->shouldReceive( 'get_base_url' )->andReturn( 'https://api.statute.test' );
    }

    /**
     * A clean run.
     *
     * @return array<string, mixed> Run.
     */
    private function a_run(): array {
        return array(
            'action'        => 'freeform',
            'tool'          => '',
            'tier'          => 'premium',
            'language'      => 'en',
            'max_words'     => 500,
            'post_id'       => 12,
            'voice_id'      => 'voice-1',
            'input'         => array( 'prompt' => 'Write a haiku' ),
            'history_input' => array( 'prompt' => 'Write a haiku' ),
            'voice'         => 'Tone: casual',
        );
    }

    /**
     * The ticket request carries the run, the user and the site origins, once each.
     *
     * @return void
     */
    public function test_ticket_request_body(): void {
        $this->api->shouldReceive( 'write' )
            ->once()
            ->with(
                'tickets',
                array(
                    'action'     => 'freeform',
                    'tier'       => 'premium',
                    'language'   => 'en',
                    'max_words'  => 500,
                    'voice'      => 'Tone: casual',
                    'input'      => array( 'prompt' => 'Write a haiku' ),
                    'origins'    => array( 'https://example.com' ),
                    'wp_user_id' => 3,
                )
            )
            ->andReturn(
                array(
                    'ticket'           => 'abc',
                    'stream_url'       => 'https://api.statute.test/v1/write/stream',
                    'expires_in'       => 60,
                    'run_id'           => 'run-1',
                    'reserved_credits' => 2,
                )
            );

        $ticket = ( new TicketClient( $this->api ) )->create_ticket( $this->a_run(), 3 );

        $this->assertSame( 'abc', $ticket['ticket'] );
        $this->assertSame( 'run-1', $ticket['run_id'] );
        $this->assertSame( 2, $ticket['reserved_credits'] );
    }

    /**
     * Both origins are sent when the editor host differs from the home host.
     *
     * @return void
     */
    public function test_both_origins_are_sent_when_they_differ(): void {
        Functions\when( 'site_url' )->justReturn( 'https://admin.example.com:8443/wp' );
        $this->api->shouldReceive( 'write' )
            ->once()
            ->withArgs(
                function ( $path, $body ) {
                    return array( 'https://example.com', 'https://admin.example.com:8443' ) === $body['origins'] && 3 === $body['wp_user_id'];
                }
            )
            ->andReturn( new WP_Error( 'x', 'y' ) );

        $this->assertInstanceOf( WP_Error::class, ( new TicketClient( $this->api ) )->create_ticket( $this->a_run(), 3 ) );
    }

    /**
     * A cloud error is returned untouched for the error mapper.
     *
     * @return void
     */
    public function test_cloud_errors_pass_through(): void {
        $error = new WP_Error( 'api_error', 'No credits', array( 'status' => 429 ) );
        $this->api->shouldReceive( 'write' )->once()->andReturn( $error );

        $this->assertSame( $error, ( new TicketClient( $this->api ) )->create_ticket( $this->a_run(), 3 ) );
    }

    /**
     * A ticket without a usable stream URL is refused, so the browser never posts it elsewhere.
     *
     * @dataProvider bad_answers
     *
     * @param array<string, mixed> $answer Cloud answer.
     *
     * @return void
     */
    public function test_unusable_tickets_are_refused( array $answer ): void {
        $this->api->shouldReceive( 'write' )->once()->andReturn( $answer );

        $result = ( new TicketClient( $this->api ) )->create_ticket( $this->a_run(), 3 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'invalid_ticket', $result->get_error_code() );
    }

    /**
     * Answers that are not a ticket for the API host.
     *
     * @return array<string, array{0: array<string, mixed>}> Answers.
     */
    public static function bad_answers(): array {
        return array(
            'no ticket'        => array( array( 'stream_url' => 'https://api.statute.test/v1/write/stream' ) ),
            'no stream url'    => array( array( 'ticket' => 'abc' ) ),
            'another host'     => array(
                array(
                    'ticket'     => 'abc',
                    'stream_url' => 'https://evil.test/v1/write/stream',
                ),
            ),
            'another scheme'   => array(
                array(
                    'ticket'     => 'abc',
                    'stream_url' => 'http://api.statute.test/v1/write/stream',
                ),
            ),
            'host as userinfo' => array(
                array(
                    'ticket'     => 'abc',
                    'stream_url' => 'https://api.statute.test@evil.test/x',
                ),
            ),
        );
    }

    /**
     * A job is submitted with the same body and recorded as a pending write job for the user.
     *
     * @return void
     */
    public function test_job_is_recorded_as_pending_for_the_user(): void {
        $this->api->shouldReceive( 'write' )
            ->once()
            ->withArgs(
                function ( $path, $body ) {
                    return 'jobs' === $path && 'freeform' === $body['action'] && 12 === $body['post_id'] && ! isset( $body['origins'] ) && ! isset( $body['wp_user_id'] );
                }
            )
            ->andReturn(
                array(
                    'job_id'      => 'job-1',
                    'status'      => 'queued',
                    'eta_seconds' => 30,
                )
            );

        $run                  = $this->a_run();
        $run['history_input'] = array( 'template_id' => 4 );
        $receipt              = ( new TicketClient( $this->api ) )->submit_job( $run, 3 );

        $this->assertSame(
            array(
                'job_id'      => 'job-1',
                'status'      => 'queued',
                'eta_seconds' => 30,
            ),
            $receipt
        );
        $this->assertSame( 'write', $this->pending_jobs['job-1']['type'] );
        $this->assertSame( 3, $this->pending_jobs['job-1']['user_id'] );
        $this->assertSame( 12, $this->pending_jobs['job-1']['post_id'] );
        $this->assertSame( 'tool', $this->pending_jobs['job-1']['kind'] );
        // The history keeps what the browser sent, never what the site added for Statute Cloud.
        $this->assertSame( array( 'template_id' => 4 ), $this->pending_jobs['job-1']['input'] );
        $this->assertArrayHasKey( 'job-1', $this->user_meta[3][ PendingWriteJobs::META_KEY ] );
    }

    /**
     * An answer without a job ID records nothing.
     *
     * @return void
     */
    public function test_job_without_an_id_is_refused(): void {
        $this->api->shouldReceive( 'write' )->once()->andReturn( array( 'status' => 'queued' ) );

        $result = ( new TicketClient( $this->api ) )->submit_job( $this->a_run(), 3 );

        $this->assertSame( 'invalid_job', $result->get_error_code() );
        $this->assertSame( array(), $this->pending_jobs );
    }
}
