<?php
/**
 * Tests for OwnershipChallenge.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\Cloud\OAuthClient;
use StatuteSeo\Cloud\OwnershipChallenge;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Covers answering Statute Cloud's site ownership challenge at connect.
 *
 * @covers \StatuteSeo\Cloud\OwnershipChallenge
 */
class OwnershipChallengeTest extends TestCase {

    /**
     * State of the pending connect flow, from the contract's worked example.
     *
     * @var string
     */
    private const STATE = '0123456789abcdef0123456789abcdef';

    /**
     * Code challenge of the pending flow, from the contract's worked example.
     *
     * @var string
     */
    private const CODE_CHALLENGE = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';

    /**
     * Challenge nonce, from the contract's worked example.
     *
     * @var string
     */
    private const NONCE = 'abababababababababababababababababababababababababababababababab';

    /**
     * Set up Brain\Monkey; the challenge must never store or delete anything.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\expect( 'set_transient' )->never();
        Functions\expect( 'delete_transient' )->never();
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * An OAuth client whose only pending flow is the worked example one.
     *
     * @since 1.0.0
     *
     * @return OAuthClient The OAuth client double.
     */
    private function oauth(): OAuthClient {
        $oauth = Mockery::mock( OAuthClient::class );
        $oauth->shouldReceive( 'pending_code_challenge' )->andReturnUsing(
            static function ( string $state ): ?string {
                return self::STATE === $state ? self::CODE_CHALLENGE : null;
            }
        );

        return $oauth;
    }

    /**
     * Build a challenge request signed the way Statute Cloud signs it.
     *
     * @since 1.0.0
     *
     * @param string $body      Raw request body.
     * @param int    $timestamp Unix seconds sent in the timestamp header.
     * @param string $key       Key the signature is made with.
     *
     * @return WP_REST_Request The challenge request.
     */
    private function request( string $body, int $timestamp, string $key = self::CODE_CHALLENGE ): WP_REST_Request {
        $request = new WP_REST_Request();
        $request->set_body( $body );
        $request->set_header( 'X-Statute-Timestamp', (string) $timestamp );
        $request->set_header( 'X-Statute-Nonce', self::NONCE );
        $request->set_header( 'X-Statute-Signature', 'sha256=' . hash_hmac( 'sha256', $timestamp . '.' . self::NONCE . '.' . $body, $key ) );

        return $request;
    }

    /**
     * The body Statute Cloud sends for the pending flow.
     *
     * @since 1.0.0
     *
     * @return string JSON body.
     */
    private function body(): string {
        return '{"state":"' . self::STATE . '"}';
    }

    /**
     * Assert the response is the single refusal answer.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Response $response Response to check.
     *
     * @return void
     */
    private function assert_refused( WP_REST_Response $response ): void {
        $this->assertSame( 403, $response->get_status() );
        $this->assertSame( array( 'error' => 'no_pending_connect' ), $response->get_data() );
    }

    /**
     * The signature matches the contract's worked example.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_signature_matches_contract_worked_example(): void {
        $method = new ReflectionMethod( OwnershipChallenge::class, 'sign' );
        $method->setAccessible( true );

        $this->assertSame(
            'sha256=977c7b258ca54ac0b9e73dfa291f39b9c65501f166c9ef2201d6530ed851341c',
            $method->invoke( new OwnershipChallenge( $this->oauth() ), self::CODE_CHALLENGE, '1700000000', self::NONCE, $this->body() )
        );
    }

    /**
     * A valid challenge for a pending flow is answered with its nonce.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_answers_valid_challenge_with_nonce(): void {
        $response = ( new OwnershipChallenge( $this->oauth() ) )->handle( $this->request( $this->body(), time() ) );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( array( 'nonce' => self::NONCE ), $response->get_data() );
    }

    /**
     * A timestamp at the edge of the window is still accepted.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_answers_timestamp_at_window_edge(): void {
        $response = ( new OwnershipChallenge( $this->oauth() ) )->handle( $this->request( $this->body(), time() - 290 ) );

        $this->assertSame( 200, $response->get_status() );
    }

    /**
     * Every failed check gets the same refusal.
     *
     * @since 1.0.0
     *
     * @dataProvider refused_requests
     *
     * @param callable $build Builds the request from the test case.
     *
     * @return void
     */
    public function test_refuses_invalid_challenge( callable $build ): void {
        $this->assert_refused( ( new OwnershipChallenge( $this->oauth() ) )->handle( $build( $this ) ) );
    }

    /**
     * Requests that must be refused.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: callable}>
     */
    public static function refused_requests(): array {
        return array(
            'unknown state'         => array(
                static function ( self $test ) {
                    return $test->request( '{"state":"ffffffffffffffffffffffffffffffff"}', time() );
                },
            ),
            'empty state'           => array(
                static function ( self $test ) {
                    return $test->request( '{"state":""}', time() );
                },
            ),
            'missing state'         => array(
                static function ( self $test ) {
                    return $test->request( '{}', time() );
                },
            ),
            'state not a string'    => array(
                static function ( self $test ) {
                    return $test->request( '{"state":["' . self::STATE . '"]}', time() );
                },
            ),
            'body not json'         => array(
                static function ( self $test ) {
                    return $test->request( 'state=' . self::STATE, time() );
                },
            ),
            'timestamp too old'     => array(
                static function ( self $test ) {
                    return $test->request( $test->body(), time() - 301 );
                },
            ),
            'timestamp too new'     => array(
                static function ( self $test ) {
                    return $test->request( $test->body(), time() + 301 );
                },
            ),
            'wrong signing key'     => array(
                static function ( self $test ) {
                    return $test->request( $test->body(), time(), 'not-the-code-challenge' );
                },
            ),
            'signed with state'     => array(
                static function ( self $test ) {
                    return $test->request( $test->body(), time(), self::STATE );
                },
            ),
            'tampered body'         => array(
                static function ( self $test ) {
                    $request = $test->request( $test->body(), time() );
                    $request->set_body( '{"state":"' . self::STATE . '" }' );
                    return $request;
                },
            ),
            'tampered nonce'        => array(
                static function ( self $test ) {
                    $request = $test->request( $test->body(), time() );
                    $request->set_header( 'X-Statute-Nonce', str_repeat( 'cd', 32 ) );
                    return $request;
                },
            ),
            'nonce not hex'         => array(
                static function ( self $test ) {
                    $request = $test->request( $test->body(), time() );
                    $request->set_header( 'X-Statute-Nonce', str_repeat( 'AB', 32 ) );
                    return $request;
                },
            ),
            'missing signature'     => array(
                static function ( self $test ) {
                    $request = $test->request( $test->body(), time() );
                    $request->set_header( 'X-Statute-Signature', '' );
                    return $request;
                },
            ),
            'missing timestamp'     => array(
                static function ( self $test ) {
                    $request = $test->request( $test->body(), time() );
                    $request->set_header( 'X-Statute-Timestamp', '' );
                    return $request;
                },
            ),
            'timestamp not numeric' => array(
                static function ( self $test ) {
                    $request = $test->request( $test->body(), time() );
                    $request->set_header( 'X-Statute-Timestamp', time() . 'x' );
                    return $request;
                },
            ),
        );
    }

    /**
     * The route is the bare callback address, open to unauthenticated server requests.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_registers_bare_callback_route(): void {
        $challenge = new OwnershipChallenge( $this->oauth() );
        Functions\expect( 'register_rest_route' )
            ->once()
            ->with(
                'statute-seo/v1',
                '/cloud-callback',
                array(
                    'methods'             => 'POST',
                    'callback'            => array( $challenge, 'handle' ),
                    'permission_callback' => '__return_true',
                )
            );

        $challenge->register_routes();
        $this->addToAssertionCount( 1 );
    }
}
