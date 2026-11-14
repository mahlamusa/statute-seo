<?php
/**
 * Tests that a failing head renderer cannot cut the page short.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use Error;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\Amp;
use StatuteSeo\Frontend\HeadOutputGuard;

/**
 * Head output is printed after the headers are sent, so an error thrown while
 * it is printed used to end the response at that point with a 200 status. The
 * guard must drop the half-built markup, log the error and let the page go on.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\HeadOutputGuard
 * @covers \StatuteSeo\Frontend\Amp
 */
class HeadOutputGuardTest extends TestCase {

    /**
     * Log entries written through update_option().
     *
     * @since 1.0.0
     *
     * @var array<int, array<string, mixed>>
     */
    private $logged = array();

    /**
     * Set up Brain\Monkey and capture log writes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->logged = array();
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'current_time' )->justReturn( '2026-11-14 12:00:00' );
        Functions\when( 'update_option' )->alias(
            function ( $key, $value ) {
                $this->logged[] = end( $value );
                return true;
            }
        );
        Functions\when( 'set_transient' )->justReturn( true );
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
     * A renderer that succeeds has its markup returned unchanged.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_returns_the_markup_of_a_renderer_that_succeeds(): void {
        Functions\when( 'get_transient' )->justReturn( false );

        $markup = HeadOutputGuard::capture(
            static function () {
                echo '<meta name="description" content="x" />';
            },
            'meta'
        );

        $this->assertSame( '<meta name="description" content="x" />', $markup );
        $this->assertSame( array(), $this->logged );
    }

    /**
     * A renderer that throws after printing part of its markup returns nothing and is logged.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_drops_partial_markup_and_logs_when_the_renderer_throws(): void {
        Functions\when( 'get_transient' )->justReturn( false );
        $level = ob_get_level();

        $markup = HeadOutputGuard::capture(
            static function () {
                echo '<script type="application/ld+json">';
                ob_start();
                echo '{"@graph":';
                throw new Error( 'Class "StatuteSeo\Frontend\Breadcrumbs" not found' );
            },
            'schema'
        );

        $this->assertSame( '', $markup );
        $this->assertSame( $level, ob_get_level() );
        $this->assertCount( 1, $this->logged );
        $this->assertSame( HeadOutputGuard::LOG_ACTION, $this->logged[0]['action'] );
        $this->assertSame( 'error', $this->logged[0]['status'] );
        $this->assertSame( 'schema', $this->logged[0]['data']['source'] );
        $this->assertStringContainsString( 'Breadcrumbs', $this->logged[0]['data']['message'] );
    }

    /**
     * The same error is logged once an hour, not on every page view.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_does_not_log_the_same_error_again_within_the_hour(): void {
        Functions\when( 'get_transient' )->justReturn( 1 );

        $markup = HeadOutputGuard::capture(
            static function () {
                throw new Error( 'boom' );
            },
            'schema'
        );

        $this->assertSame( '', $markup );
        $this->assertSame( array(), $this->logged );
    }

    /**
     * An error in a statute_seo_head callback leaves the head tags out and returns normally.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_trigger_survives_a_failing_head_callback(): void {
        Functions\when( 'get_transient' )->justReturn( false );
        Actions\expectDone( 'statute_seo_head' )->once()->whenHappen(
            static function () {
                echo "\n<!-- Statute SEO: JSON-LD Schema -->\n<script type=\"application/ld+json\">";
                throw new Error( 'Call to undefined method' );
            }
        );

        ob_start();
        ( new Amp() )->trigger_head_output();
        echo '<title>Rest of the page</title>';
        $page = ob_get_clean();

        $this->assertSame( '<title>Rest of the page</title>', $page );
        $this->assertCount( 1, $this->logged );
    }

    /**
     * Head output from working callbacks is printed in full.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_trigger_prints_complete_head_output(): void {
        Actions\expectDone( 'statute_seo_head' )->once()->whenHappen(
            static function () {
                echo '<link rel="canonical" href="https://example.test/" />';
            }
        );

        ob_start();
        ( new Amp() )->trigger_head_output();
        $page = ob_get_clean();

        $this->assertSame( '<link rel="canonical" href="https://example.test/" />', $page );
    }
}
