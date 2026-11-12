<?php
/**
 * Tests for the report of dropped optimize content edits.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Jobs\JobException;
use StatuteSeo\Optimize\OptimizeStatus;
use StatuteSeo\Optimize\UnappliedEditsReporter;
use StatuteSeo\Utils\Logger;
use WP_Error;

/**
 * UnappliedEditsReporter test suite.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Optimize\UnappliedEditsReporter
 */
class UnappliedEditsReporterTest extends TestCase {

    /**
     * Post meta keyed by meta key, for post 4.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Log entries written through Logger.
     *
     * @since 1.0.0
     *
     * @var array<int, array<string, mixed>>
     */
    private array $logged = array();

    /**
     * Set up Brain\Monkey and post meta, option and translation stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->meta   = array();
        $this->logged = array();
        Functions\when( '__' )->returnArg();
        Functions\when( 'esc_html' )->returnArg();
        Functions\when( 'number_format_i18n' )->returnArg();
        Functions\when( '_n' )->alias(
            static function ( $single, $plural, $number ) {
                return 1 === $number ? $single : $plural;
            }
        );
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'get_option' )->justReturn( '' );
        Functions\when( 'update_option' )->alias(
            function ( $name, $value ) {
                if ( Logger::OPTION_KEY === $name ) {
                    $this->logged = $value;
                }
                return true;
            }
        );
        Functions\when( 'current_time' )->justReturn( '2026-11-12 10:00:00' );
        Functions\when( 'update_post_meta' )->alias(
            function ( $post_id, $key, $value ) {
                $this->meta[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                return $this->meta[ $key ] ?? '';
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
     * Build a reporter whose API client answers the unapplied report with the given response.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed>|WP_Error $response Answer from Statute Cloud.
     *
     * @return UnappliedEditsReporter Reporter under test.
     */
    private function reporter( $response ): UnappliedEditsReporter {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'report_unapplied_edits' )->once()->with( 'j1' )->andReturn( $response );

        return new UnappliedEditsReporter( $api );
    }

    /**
     * The post's optimize status message.
     *
     * @since 1.0.0
     *
     * @return string Message.
     */
    private function message(): string {
        return OptimizeStatus::get( 4 )['message'];
    }

    /**
     * A refund is added to the content-kept message.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refund_is_added_to_the_content_kept_message(): void {
        OptimizeStatus::content_kept( 4, 'j1' );

        $this->reporter(
            array(
                'job_id'   => 'j1',
                'refunded' => 3,
            )
        )->report( 'j1', 4 );

        $this->assertSame( OptimizeStatus::content_kept_message( 3 ), $this->message() );
        $this->assertStringEndsWith( '3 credits were refunded.', $this->message() );
    }

    /**
     * A zero refund (repeat call, cached job, no content edits) leaves the message as it was.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_zero_refund_leaves_the_message(): void {
        OptimizeStatus::content_kept( 4, 'j1' );

        $this->reporter(
            array(
                'job_id'   => 'j1',
                'refunded' => 0,
            )
        )->report( 'j1', 4 );

        $this->assertSame( OptimizeStatus::content_kept_message( 0 ), $this->message() );
    }

    /**
     * A post optimized again since the dropped run keeps its newer status.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_newer_run_keeps_its_status(): void {
        OptimizeStatus::set( 4, OptimizeStatus::QUEUED );

        $this->reporter(
            array(
                'job_id'   => 'j1',
                'refunded' => 3,
            )
        )->report( 'j1', 4 );

        $this->assertSame( OptimizeStatus::QUEUED, OptimizeStatus::get( 4 )['status'] );
        $this->assertSame( '', $this->message() );
    }

    /**
     * A refund for an earlier job is not shown on a newer run that also kept the content.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refund_for_an_earlier_job_skips_a_newer_content_kept_run(): void {
        OptimizeStatus::content_kept( 4, 'j2' );

        $this->reporter(
            array(
                'job_id'   => 'j1',
                'refunded' => 3,
            )
        )->report( 'j1', 4 );

        $this->assertSame( OptimizeStatus::content_kept_message( 0 ), $this->message() );
    }

    /**
     * Adding the refund keeps the time the optimize completed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refund_keeps_the_completion_time(): void {
        OptimizeStatus::content_kept( 4, 'j1' );
        $this->meta['_statute_seo_optimize_status']['at'] = 1000;

        $this->reporter(
            array(
                'job_id'   => 'j1',
                'refunded' => 2,
            )
        )->report( 'j1', 4 );

        $this->assertSame( 1000, OptimizeStatus::get( 4 )['at'] );
        $this->assertSame( OptimizeStatus::content_kept_message( 2 ), $this->message() );
    }

    /**
     * A rate limit fails the job so it is retried.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_rate_limit_is_retried(): void {
        $this->expectException( JobException::class );

        $this->reporter(
            new WP_Error(
                'api_error',
                'Too many requests',
                array(
                    'status' => 429,
                    'code'   => 'rate_limited',
                )
            )
        )->report( 'j1', 4 );
    }

    /**
     * A final refusal (not found, not completed, window closed) is logged and not retried.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_final_refusal_is_logged_without_retry(): void {
        OptimizeStatus::content_kept( 4, 'j1' );
        $error = new WP_Error(
            'api_error',
            'Refund window closed',
            array(
                'status' => 409,
                'code'   => 'refund_window_closed',
            )
        );

        $this->reporter( $error )->report( 'j1', 4 );

        $this->assertSame( OptimizeStatus::content_kept_message( 0 ), $this->message() );
        $this->assertSame( 'optimize_unapplied', $this->logged[0]['action'] );
        $this->assertSame( 'refund_window_closed', $this->logged[0]['data']['code'] );
        $this->assertSame( 409, $this->logged[0]['data']['status'] );
    }

    /**
     * An unreachable Statute Cloud fails the job so it is retried.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unreachable_cloud_is_retried(): void {
        $this->expectException( JobException::class );

        $this->reporter( new WP_Error( 'cloud_unreachable', 'Statute Cloud unreachable' ) )->report( 'j1', 4 );
    }

    /**
     * A Statute Cloud server error fails the job so it is retried.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_server_error_is_retried(): void {
        $this->expectException( JobException::class );

        $this->reporter(
            new WP_Error(
                'provider_down',
                'Down',
                array(
                    'status' => 503,
                    'code'   => 'provider_down',
                )
            )
        )->report( 'j1', 4 );
    }
}
