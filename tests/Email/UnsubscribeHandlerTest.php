<?php
/**
 * Tests for the unsubscribe HMAC token generator and verifier.
 *
 * @package StatuteSeo\Tests\Email
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Email;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Email\UnsubscribeHandler;

/**
 * Verifies that token generation is deterministic, address-bound, and that
 * verify_token() rejects every common tampering shape (wrong email, wrong
 * token, empty inputs, casing).
 *
 * @since 1.0.0
 */
class UnsubscribeHandlerTest extends TestCase {

    /**
     * Set up Brain Monkey and stub the wp_salt() WordPress helper.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'wp_salt' )->justReturn( 'test-salt-value' );
    }

    /**
     * Tear down Brain Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Same address should always produce the same token, regardless of casing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_token_is_deterministic_and_case_insensitive(): void {
        $a = UnsubscribeHandler::generate_token( 'alice@example.com' );
        $b = UnsubscribeHandler::generate_token( 'alice@example.com' );
        $c = UnsubscribeHandler::generate_token( 'ALICE@example.com' );

        $this->assertSame( $a, $b );
        $this->assertSame( $a, $c );
    }

    /**
     * Different addresses must produce different tokens.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_token_is_address_bound(): void {
        $a = UnsubscribeHandler::generate_token( 'alice@example.com' );
        $b = UnsubscribeHandler::generate_token( 'bob@example.com' );

        $this->assertNotSame( $a, $b );
    }

    /**
     * Verify_token() should accept the matching token.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_verify_token_accepts_matching_token(): void {
        $email = 'alice@example.com';
        $token = UnsubscribeHandler::generate_token( $email );

        $this->assertTrue( UnsubscribeHandler::verify_token( $email, $token ) );
    }

    /**
     * Verify_token() should reject a token generated for a different email.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_verify_token_rejects_token_from_other_address(): void {
        $token_for_alice = UnsubscribeHandler::generate_token( 'alice@example.com' );

        $this->assertFalse( UnsubscribeHandler::verify_token( 'bob@example.com', $token_for_alice ) );
    }

    /**
     * Verify_token() should reject a tampered token.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_verify_token_rejects_tampered_token(): void {
        $email    = 'alice@example.com';
        $token    = UnsubscribeHandler::generate_token( $email );
        $tampered = substr_replace( $token, '0', 0, 1 );

        $this->assertFalse( UnsubscribeHandler::verify_token( $email, $tampered ) );
    }

    /**
     * Empty inputs must fail closed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_verify_token_rejects_empty_inputs(): void {
        $this->assertFalse( UnsubscribeHandler::verify_token( '', '' ) );
        $this->assertFalse( UnsubscribeHandler::verify_token( 'alice@example.com', '' ) );
        $this->assertFalse( UnsubscribeHandler::verify_token( '', 'some-token' ) );
    }

    /**
     * Build_url() should hand wp's helpers the expected query args.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_build_url_assembles_expected_query_args(): void {
        $captured = array();
        Functions\when( 'home_url' )->alias(
            static function () {
                return 'https://example.test/';
            }
        );
        Functions\when( 'add_query_arg' )->alias(
            static function ( $args, $url ) use ( &$captured ) {
                $captured['args'] = $args;
                $captured['url']  = $url;
                return $url . '?' . http_build_query( $args );
            }
        );

        $result = UnsubscribeHandler::build_url( 'alice@example.com' );

        $this->assertArrayHasKey( 'args', $captured );
        $this->assertSame( '1', $captured['args']['statute_seo_unsubscribe'] );
        $this->assertSame( rawurlencode( 'alice@example.com' ), $captured['args']['email'] );
        $this->assertSame( UnsubscribeHandler::generate_token( 'alice@example.com' ), $captured['args']['token'] );
        $this->assertStringStartsWith( 'https://example.test/?', $result );
    }
}
