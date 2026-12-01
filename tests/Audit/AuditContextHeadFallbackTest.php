<?php
/**
 * Tests that the audit HEAD probe falls back to GET.
 *
 * @package StatuteSeo\Tests\Audit
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Audit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use StatuteSeo\Audit\AuditContext;
use WP_Error;

/**
 * Image URL checks in the audit use the GET result when HEAD is rejected.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Audit\AuditContext
 */
class AuditContextHeadFallbackTest extends TestCase {

    /**
     * Set up Brain\Monkey and the response helpers.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'get_site_transient' )->justReturn( false );
        Functions\when( 'set_site_transient' )->justReturn( true );
        Functions\when( '__' )->returnArg();
        // The audit requests images on this site; example.test is this site.
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'home_url' )->justReturn( 'https://example.test' );
        Functions\when( 'site_url' )->justReturn( 'https://example.test' );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'wp_remote_retrieve_response_code' )->alias(
            static function ( $response ) {
                return $response['response']['code'];
            }
        );
        Functions\when( 'wp_remote_retrieve_header' )->alias(
            static function ( $response, $header ) {
                return $response['headers'][ $header ] ?? '';
            }
        );
    }

    /**
     * Tear down Brain\Monkey.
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
     * A HEAD 404 followed by a GET 200 reports the GET code and size.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_404_reports_get_result(): void {
        Functions\expect( 'wp_remote_head' )->once()->andReturn( array( 'response' => array( 'code' => 404 ) ) );
        Functions\expect( 'wp_remote_get' )->once()->andReturn(
            array(
                'response' => array( 'code' => 200 ),
                'headers'  => array( 'content-length' => '1234' ),
            )
        );

        $ctx = ( new ReflectionClass( AuditContext::class ) )->newInstanceWithoutConstructor();

        $this->assertSame(
            array(
                'code' => 200,
                'size' => 1234,
            ),
            $ctx->head( 'https://example.test/og.jpg' )
        );
    }
}
