<?php
/**
 * Tests for HubSigner.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Hub\HubSigner;

/**
 * HubSigner test suite.
 *
 * @covers \StatuteSeo\Cloud\Hub\HubSigner
 */
class HubSignerTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    /**
     * Tear down Brain\Monkey between tests.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Sign() produces the exact cross-codebase contract signature.
     *
     * The receiver's VerifySiteHmac middleware must produce the same result for
     * message = "{timestamp}.{nonce}.{body}" with the same key.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sign_produces_correct_hmac_signature(): void {
        $timestamp = 1700000000;
        $nonce     = 'a1b2c3d4e5f60718';
        $body      = '{"wp_version":"6.5","plugin_version":"1.0.0","data":{"seo_score":75}}';
        $secret    = 'my-shared-secret';

        $signer = new HubSigner( $timestamp, $nonce );
        $result = $signer->sign( $body, $secret );

        $expected_sig = 'sha256=' . hash_hmac(
            'sha256',
            $timestamp . '.' . $nonce . '.' . $body,
            $secret
        );

        $this->assertSame( $timestamp, $result['timestamp'] );
        $this->assertSame( $nonce, $result['nonce'] );
        $this->assertSame( $expected_sig, $result['signature'] );
        $this->assertStringStartsWith( 'sha256=', $result['signature'] );
    }

    /**
     * Sign() returns all three required keys in the output array.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sign_returns_all_required_keys(): void {
        $signer = new HubSigner( 1700000000, 'fixed-nonce-hex' );
        $result = $signer->sign( 'body', 'secret' );

        $this->assertArrayHasKey( 'timestamp', $result );
        $this->assertArrayHasKey( 'nonce', $result );
        $this->assertArrayHasKey( 'signature', $result );
    }

    /**
     * Sign() with the same inputs always produces the same output (deterministic).
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sign_is_deterministic_with_fixed_inputs(): void {
        $signer = new HubSigner( 1700000000, 'fixed-nonce' );
        $first  = $signer->sign( 'payload', 'key' );
        $second = $signer->sign( 'payload', 'key' );

        $this->assertSame( $first, $second );
    }

    /**
     * Sign() with a different body produces a different signature.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sign_different_body_different_signature(): void {
        $signer   = new HubSigner( 1700000000, 'fixed-nonce' );
        $result_a = $signer->sign( 'body-a', 'key' );
        $result_b = $signer->sign( 'body-b', 'key' );

        $this->assertNotSame( $result_a['signature'], $result_b['signature'] );
    }
}
