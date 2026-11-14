<?php
/**
 * Tests for GscOAuthReturn.
 *
 * @package StatuteSeo\Tests\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Admin;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Admin\GscOAuthReturn;
use StatuteSeo\Services\GscService;
use WP_Error;

/**
 * The return from Google uses the query arguments Statute Cloud sends, and a
 * failed connection reaches the Search Console page as an error code.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Admin\GscOAuthReturn
 */
class GscOAuthReturnTest extends TestCase {

    /**
     * Search Console page URL.
     *
     * @var string
     */
    private const PAGE = 'https://example.test/wp-admin/admin.php?page=statute-seo-search-console';

    /**
     * Set up Brain\Monkey and the URL helpers.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'admin_url' )->justReturn( self::PAGE );
        Functions\when( 'add_query_arg' )->alias(
            static function ( $key, $value, $url ) {
                return $url . '&' . $key . '=' . $value;
            }
        );
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'sanitize_key' )->alias(
            static function ( $key ) {
                return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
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
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Build the handler around a Search Console service mock.
     *
     * @since 1.0.0
     *
     * @param GscService $service Service mock.
     *
     * @return GscOAuthReturn The handler.
     */
    private function handler( GscService $service ): GscOAuthReturn {
        return new GscOAuthReturn(
            static function () use ( $service ) {
                return $service;
            }
        );
    }

    /**
     * A successful return exchanges the session and reports the connection.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ok_status_exchanges_the_session(): void {
        $service = Mockery::mock( GscService::class );
        $service->shouldReceive( 'handle_oauth_return' )->once()->with( 'sess-1' )->andReturn( array( 'account_email' => 'a@example.test' ) );

        $this->assertSame( self::PAGE . '&gsc_connected=1', $this->handler( $service )->redirect_target( 'ok', 'sess-1', '' ) );
    }

    /**
     * A failed exchange sends its error code, never its message.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_failed_exchange_sends_the_error_code(): void {
        $service = Mockery::mock( GscService::class );
        $service->shouldReceive( 'handle_oauth_return' )->once()->andReturn(
            new WP_Error( 'api_error', 'Session Expired <b>now</b>', array( 'code' => 'session_expired' ) )
        );

        $this->assertSame( self::PAGE . '&gsc_error=session_expired', $this->handler( $service )->redirect_target( 'ok', 'sess-1', '' ) );
    }

    /**
     * A success return without a session token reports the failed exchange.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ok_status_without_session_reports_invalid_session(): void {
        $service = Mockery::mock( GscService::class );
        $service->shouldReceive( 'handle_oauth_return' )->once()->with( '' )->andReturn( new WP_Error( 'invalid_session', 'Missing session token from Statute Cloud.' ) );

        $this->assertSame( self::PAGE . '&gsc_error=invalid_session', $this->handler( $service )->redirect_target( 'ok', '', '' ) );
    }

    /**
     * A refusal on Google's screen sends Google's error code without an exchange.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_error_status_sends_the_error_code(): void {
        $service = Mockery::mock( GscService::class );
        $service->shouldNotReceive( 'handle_oauth_return' );

        $this->assertSame( self::PAGE . '&gsc_error=access_denied', $this->handler( $service )->redirect_target( 'error', '', 'access_denied' ) );
    }

    /**
     * An error return without a code still reports a failure.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_error_status_without_code_reports_a_failure(): void {
        $service = Mockery::mock( GscService::class );

        $this->assertSame( self::PAGE . '&gsc_error=connect_failed', $this->handler( $service )->redirect_target( 'error', '', '' ) );
    }

    /**
     * A page load that is not a return from Google is left alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_requests_are_ignored(): void {
        $_GET = array( 'page' => 'statute-seo-search-console' );
        Functions\expect( 'wp_safe_redirect' )->never();

        $this->handler( Mockery::mock( GscService::class ) )->maybe_handle();

        $_GET = array();
        $this->addToAssertionCount( 1 );
    }
}
